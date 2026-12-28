<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Support;

use Closure;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Repository\SettingsSnapshotReaderInterface;

/**
 * Snapshot reader of the process cache tests: serves {@see self::$rows}, counts the loads and runs {@see self::$onLoad}
 * first (an order spy: what the pool holds when the rows are read).
 */
final class FakeSnapshotReader implements SettingsSnapshotReaderInterface
{
    /** @var list<CachedSettingRow> */
    public array $rows = [];

    public int $loads = 0;

    public bool $transaction = false;

    /** @var (Closure(): void)|null */
    public ?Closure $onLoad = null;

    public function __construct(
        public string $identity = 'db|host|3306||instance_setting_value',
    ) {
    }

    public function loadSnapshotRows(): array
    {
        if ($this->onLoad instanceof Closure) {
            ($this->onLoad)();
        }
        ++$this->loads;

        return $this->rows;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function snapshotIdentity(): string
    {
        return $this->identity;
    }
}
