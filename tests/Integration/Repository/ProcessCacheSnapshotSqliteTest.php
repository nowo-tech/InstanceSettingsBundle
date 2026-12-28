<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Repository;

/**
 * 1.27: the process cache snapshot scenarios on an SQLite file shared by the kernels of a test.
 */
final class ProcessCacheSnapshotSqliteTest extends ProcessCacheSnapshotScenarios
{
    protected function databaseUrl(string $run): ?string
    {
        return null;
    }
}
