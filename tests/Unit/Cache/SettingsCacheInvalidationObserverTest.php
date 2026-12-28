<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Cache;

use Nowo\InstanceSettingsBundle\Cache\SettingsCacheInvalidationObserver;
use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Cache\SettingsProcessCache;
use Nowo\InstanceSettingsBundle\Tests\Support\FailingCachePool;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeSnapshotReader;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SettingsCacheInvalidationObserverTest extends TestCase
{
    private FailingCachePool $pool;

    private SettingsGeneration $generation;

    private ?SettingsProcessCache $processCache = null;

    private SettingsCacheInvalidationObserver $observer;

    protected function setUp(): void
    {
        $this->pool       = new FailingCachePool();
        $reader           = new FakeSnapshotReader();
        $this->generation = new SettingsGeneration($this->pool, static fn (): object => $reader);
        $this->observer   = new SettingsCacheInvalidationObserver($this->generation, fn (): ?SettingsProcessCache => $this->processCache);
    }

    public function testOutsideATransactionTheTokenIsDeletedAtOnce(): void
    {
        $this->observer->rowsWritten(false);

        self::assertSame(1, $this->pool->deletes);
        self::assertFalse($this->observer->isPending());
    }

    public function testInsideATransactionTheTokenIsDeletedAfterTheCommitOnly(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);

        self::assertSame(0, $this->pool->deletes, 'never before the commit');
        self::assertTrue($this->observer->isPending());

        $this->observer->transactionEnded($connection, true);
        self::assertSame(1, $this->pool->deletes);
        self::assertFalse($this->observer->isPending());
    }

    public function testTheEndOfAUnitFlushesAnUntrackedWrite(): void
    {
        $this->observer->rowsWritten(true);
        self::assertSame(1, $this->pool->deletes, 'untracked: at once');

        $this->observer->onUnitEnd();
        self::assertSame(2, $this->pool->deletes, 'and once more at the end of the unit (no kernel.reset needed)');

        $this->observer->onUnitEnd();
        $this->observer->reset();
        self::assertSame(2, $this->pool->deletes, 'consumed');
    }

    public function testTheEndOfAUnitKeepsTheMarksOfAnOpenTransaction(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);

        $this->observer->onUnitEnd();
        self::assertSame(1, $this->pool->deletes, 'an extra early delete is harmless');
        self::assertTrue($this->observer->isPending(), 'the outer commit still invalidates');

        $this->observer->transactionEnded($connection, true);
        self::assertSame(2, $this->pool->deletes);
        $this->observer->onUnitEnd();
        self::assertSame(2, $this->pool->deletes, 'nothing left');
    }

    public function testACommitWithoutWritesDeletesNothing(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->transactionEnded($connection, true);

        self::assertSame(0, $this->pool->deletes);
    }

    public function testARollbackDropsThePendingWrite(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);
        $this->observer->transactionEnded($connection, false);

        self::assertSame(0, $this->pool->deletes);
        self::assertFalse($this->observer->isPending());
    }

    public function testARolledBackSavepointDropsItsWriteOnly(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->savepointCreated($connection, 'DOCTRINE_2');
        $this->observer->rowsWritten(true);
        $this->observer->savepointRolledBack($connection, 'doctrine_2');
        self::assertFalse($this->observer->isPending());
        $this->observer->transactionEnded($connection, true);
        self::assertSame(0, $this->pool->deletes, 'the only write was rolled back');

        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);
        $this->observer->savepointCreated($connection, 'DOCTRINE_2');
        $this->observer->savepointRolledBack($connection, 'DOCTRINE_2');
        $this->observer->transactionEnded($connection, true);
        self::assertSame(1, $this->pool->deletes, 'the outer write stays');
    }

    public function testNestedSavepointsReleasedIntoTheOuterLevelDeleteOnceAtTheOutermostCommit(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->savepointCreated($connection, 'DOCTRINE_2');
        $this->observer->savepointCreated($connection, 'DOCTRINE_3');
        $this->observer->rowsWritten(true);
        $this->observer->rowsWritten(true);
        $this->observer->savepointReleased($connection, 'DOCTRINE_3');
        $this->observer->savepointReleased($connection, 'DOCTRINE_2');
        self::assertSame(0, $this->pool->deletes);
        self::assertTrue($this->observer->isPending());

        // A savepoint name reused while still open closes the previous one (released), unknown names are ignored.
        $this->observer->savepointCreated($connection, 'DOCTRINE_2');
        $this->observer->savepointCreated($connection, 'DOCTRINE_2');
        $this->observer->savepointReleased($connection, 'UNKNOWN');
        $this->observer->savepointCreated(new stdClass(), 'DOCTRINE_9');

        $this->observer->transactionEnded($connection, true);
        self::assertSame(1, $this->pool->deletes, 'one DEL at the outermost commit');
    }

    public function testAWriteInAnUntrackedTransactionIsInvalidatedNowAndAgainOnReset(): void
    {
        $this->observer->rowsWritten(true);
        self::assertSame(1, $this->pool->deletes);

        $this->observer->reset();
        self::assertSame(2, $this->pool->deletes);
        $this->observer->reset();
        self::assertSame(2, $this->pool->deletes, 'consumed');
    }

    public function testResetInvalidatesAPendingWriteOfADeadTransaction(): void
    {
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);

        $this->observer->reset();
        self::assertSame(1, $this->pool->deletes, 'an extra reload is harmless, a lost invalidation is not');
        self::assertFalse($this->observer->isPending());
        $this->observer->transactionEnded($connection, true);
        self::assertSame(1, $this->pool->deletes);
    }

    public function testAWriteDropsTheProcessSnapshotAtOnce(): void
    {
        $reader             = new FakeSnapshotReader();
        $this->processCache = new SettingsProcessCache($this->generation, $this->observer);
        $this->processCache->rows($reader);
        self::assertNotNull($this->processCache->held());

        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);
        self::assertNull($this->processCache->held());

        $observer = new SettingsCacheInvalidationObserver($this->generation);
        $observer->rowsWritten(false);
        self::assertSame(1, $this->pool->deletes);
    }
}
