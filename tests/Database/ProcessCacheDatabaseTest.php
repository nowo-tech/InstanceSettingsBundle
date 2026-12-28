<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Database;

use Doctrine\DBAL\TransactionIsolationLevel;
use Nowo\InstanceSettingsBundle\Tests\Integration\Repository\ProcessCacheSnapshotScenarios;
use Throwable;

use function getenv;
use function is_string;

/**
 * 1.27: the process cache snapshot scenarios (the DBAL snapshot query, the after-commit invalidation across kernels) on a
 * real database (`IS_TEST_DATABASE_URL`: MySQL / MariaDB / PostgreSQL), skipped without it (the CI job runs with
 * `--fail-on-skipped`).
 */
final class ProcessCacheDatabaseTest extends ProcessCacheSnapshotScenarios
{
    protected function setUp(): void
    {
        $url = getenv('IS_TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('IS_TEST_DATABASE_URL is not set (a MySQL / MariaDB / PostgreSQL database).');
        }
        parent::setUp();
    }

    /**
     * Audit ZRL-H1 (1): a REPEATABLE READ reader resolves inside a long transaction while another process commits. With
     * the live generation token as version, it recreated the token and cached its old snapshot under it for everyone.
     * Real databases only: SQLite has no REPEATABLE READ snapshot (a reader there blocks the writer).
     */
    public function testAnOldSnapshotReadInsideATransactionIsNeverShared(): void
    {
        $a      = $this->kernel(true, self::GENERATION, true);
        $b      = $this->kernel(false, self::GENERATION, true);
        $reader = $this->connection($b);
        $this->updater($a)->set('chat.retention_days', '10', 'cli:test');

        $isolation = $reader->getTransactionIsolation();
        $reader->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);
        $reader->beginTransaction();
        try {
            self::assertSame(10, $this->resolve($b), 'the snapshot starts here');
            $this->settings($a)->save('chat', ['retention_days' => 20]);
            self::assertSame(10, $this->resolve($b), 'the transaction keeps its snapshot');
            $reader->commit();
        } finally {
            if ($reader->isTransactionActive()) {
                try {
                    $reader->rollBack();
                } catch (Throwable) {
                    $reader->close();
                }
            }
            $reader->setTransactionIsolation($isolation);
        }

        self::assertSame(20, $this->resolve($a), 'never the old snapshot');
        self::assertSame(20, $this->resolve($b));
    }

    protected function databaseUrl(string $run): string
    {
        return (string) getenv('IS_TEST_DATABASE_URL');
    }
}
