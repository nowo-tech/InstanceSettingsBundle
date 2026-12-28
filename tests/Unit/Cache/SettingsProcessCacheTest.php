<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Cache;

use DateTimeImmutable;
use Nowo\DoctrineEncryptBundle\Encryptors\EncryptorRegistry;
use Nowo\DoctrineEncryptBundle\Util\EncryptUtil;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Cache\SettingsCacheInvalidationObserver;
use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Cache\SettingsProcessCache;
use Nowo\InstanceSettingsBundle\Cache\SettingsSnapshot;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Nowo\InstanceSettingsBundle\Tests\Support\FailingCachePool;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeEncryptor;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeSnapshotReader;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;

use function get_object_vars;
use function json_encode;
use function print_r;
use function serialize;
use function str_repeat;
use function var_export;

final class SettingsProcessCacheTest extends TestCase
{
    private const SECRET = 'REDACTED-TEST-process-cache-secret';

    private FailingCachePool $pool;

    private FakeSnapshotReader $reader;

    private SettingsGeneration $generation;

    private SettingsCacheInvalidationObserver $observer;

    private MockClock $clock;

    private RecordingLogger $logger;

    private EncryptUtil $encryptUtil;

    protected function setUp(): void
    {
        $this->pool         = new FailingCachePool();
        $this->reader       = new FakeSnapshotReader();
        $reader             = $this->reader;
        $this->generation   = new SettingsGeneration($this->pool, static fn (): object => $reader);
        $this->observer     = new SettingsCacheInvalidationObserver($this->generation);
        $this->clock        = new MockClock('2026-12-28 10:00:00');
        $this->logger       = new RecordingLogger();
        $this->encryptUtil  = new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor()]));
        $this->reader->rows = [
            new CachedSettingRow('general', 'site_name', 1, 'Acme', null, new DateTimeImmutable('2026-12-01')),
            new CachedSettingRow('mailer', 'dsn', 2, null, (string) $this->encryptUtil->encrypt(self::SECRET . '|'), new DateTimeImmutable('2026-12-01')),
        ];
    }

    public function testSameTokenServesTheKeptSnapshotWithoutLoading(): void
    {
        $cache = $this->cache();

        $rows = $cache->rows($this->reader);
        self::assertSame('Acme', $rows['general']['site_name']->getValue());
        for ($i = 0; $i < 100; ++$i) {
            self::assertSame($rows, $cache->rows($this->reader));
        }
        self::assertSame(1, $this->reader->loads);
        self::assertInstanceOf(SettingsSnapshot::class, $cache->held());
    }

    public function testAnotherTokenReloads(): void
    {
        $cache = $this->cache();
        $cache->rows($this->reader);

        $this->generation->invalidate();
        $cache->rows($this->reader);
        $cache->rows($this->reader);
        self::assertSame(2, $this->reader->loads);
    }

    public function testAMissingTokenIsSavedBeforeTheRowsAreLoaded(): void
    {
        $pool                 = $this->pool;
        $key                  = (string) $this->generation->key();
        $seen                 = [];
        $this->reader->onLoad = static function () use ($pool, $key, &$seen): void {
            $seen[] = $pool->hasItem($key);
        };

        $this->cache()->rows($this->reader);
        self::assertSame([true], $seen, 'invariant: a snapshot is loaded after its token was seen in the pool');
    }

    public function testMaxAgeBoundsAKeptSnapshot(): void
    {
        $cache = $this->cache(maxAge: 300);
        $cache->rows($this->reader);
        $this->clock->sleep(299);
        $cache->rows($this->reader);
        self::assertSame(1, $this->reader->loads);
        $this->clock->sleep(1);
        $cache->rows($this->reader);
        self::assertSame(2, $this->reader->loads, 'max_age reached');

        $forever = $this->cache(maxAge: 0);
        $forever->rows($this->reader);
        $this->clock->sleep(86400 * 30);
        $forever->rows($this->reader);
        self::assertSame(3, $this->reader->loads, '0 = no age bound');
    }

    public function testAnOversizedSnapshotIsNotKeptAndWarnsOncePerToken(): void
    {
        $this->reader->rows[] = new CachedSettingRow('general', 'footer', 3, str_repeat('x', 4096), null, new DateTimeImmutable());
        $cache                = $this->cache(maxBytes: 1024);

        $cache->rows($this->reader);
        $cache->rows($this->reader);
        self::assertSame(2, $this->reader->loads, 'loaded per unit (1.26 cost)');
        self::assertNull($cache->held());
        self::assertCount(1, $this->logger->records);
        self::assertSame('warning', $this->logger->records[0]['level']);

        $this->generation->invalidate();
        $cache->rows($this->reader);
        self::assertCount(2, $this->logger->records, 'once more for the new token');
    }

    public function testAPoolThatFailsLoadsPerUnitAndKeepsNothing(): void
    {
        $this->pool->throw = true;
        $cache             = $this->cache();

        $cache->rows($this->reader);
        $cache->rows($this->reader);
        self::assertSame(2, $this->reader->loads);
        self::assertNull($cache->held());
    }

    public function testRowsLoadedInsideATransactionAreNotKept(): void
    {
        $cache                     = $this->cache();
        $this->reader->transaction = true;

        $cache->rows($this->reader);
        self::assertNull($cache->held(), 'may be older than the token');
        $this->reader->transaction = false;
        $cache->rows($this->reader);
        $cache->rows($this->reader);
        self::assertSame(2, $this->reader->loads);
        self::assertNotNull($cache->held());
    }

    public function testAPendingWriteOfThisProcessBypassesTheSnapshot(): void
    {
        $cache = $this->cache();
        $cache->rows($this->reader);
        $connection = new stdClass();
        $this->observer->transactionStarted($connection);
        $this->observer->rowsWritten(true);

        $cache->rows($this->reader);
        $cache->rows($this->reader);
        self::assertSame(3, $this->reader->loads, 'the unit sees its own uncommitted rows');
        self::assertSame(0, $this->pool->deletes);
    }

    public function testTheHolderNeverContainsAPlaintextSecret(): void
    {
        $cache = $this->cache();
        $rows  = $cache->rows($this->reader);
        $held  = $cache->held();
        self::assertNotNull($held);

        foreach ([serialize($held), print_r($cache, true), var_export($held, true), print_r(get_object_vars($held), true), (string) json_encode($held)] as $dump) {
            self::assertStringNotContainsString(self::SECRET, $dump);
        }
        self::assertSame(self::SECRET, $cache->secret($rows['mailer']['dsn']), 'decrypted per read');
        self::assertSame(self::SECRET . '|', $cache->decryptedColumn((string) $rows['mailer']['dsn']->getStoredSecret()));
        self::assertNull($cache->secret($rows['general']['site_name']));
    }

    public function testAnUndecryptableSecretReadsAsNone(): void
    {
        $other = new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k2')]));
        $cache = new SettingsProcessCache($this->generation, $this->observer, new StoredSecretDecoder($other));
        $rows  = $cache->rows($this->reader);

        self::assertNull($cache->secret($rows['mailer']['dsn']));
        self::assertNull($cache->decryptedColumn((string) $rows['mailer']['dsn']->getStoredSecret()));
    }

    public function testResetDropsTheKeptSnapshot(): void
    {
        $cache = $this->cache();
        $cache->rows($this->reader);
        $cache->reset();

        self::assertNull($cache->held());
        $cache->rows($this->reader);
        self::assertSame(2, $this->reader->loads);
    }

    public function testWithoutAClockTheSystemTimeIsUsed(): void
    {
        $cache = new SettingsProcessCache($this->generation, $this->observer);
        $cache->rows($this->reader);
        $cache->rows($this->reader);

        self::assertSame(1, $this->reader->loads);
    }

    private function cache(int $maxAge = 300, int $maxBytes = 1048576): SettingsProcessCache
    {
        return new SettingsProcessCache($this->generation, $this->observer, new StoredSecretDecoder($this->encryptUtil), $maxAge, $maxBytes, $this->clock, $this->logger);
    }
}
