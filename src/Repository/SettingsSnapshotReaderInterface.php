<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Repository;

use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Cache\SettingsProcessCache;

/**
 * Optional capability of a {@see SettingValueRepositoryInterface} (1.27, `process_cache`): the committed rows as plain
 * data, for the process-level snapshot of {@see SettingsProcessCache}. Implemented by the bundle's Doctrine repository;
 * a custom repository without it keeps the 1.26 read path (one load per unit of work).
 */
interface SettingsSnapshotReaderInterface
{
    /**
     * Every stored setting row (the reserved sections left out), ordered by section and name, with one DBAL query: no
     * ORM hydration, no decryption (a secret row carries its column as stored).
     *
     * @return list<CachedSettingRow>
     */
    public function loadSnapshotRows(): array;

    /**
     * Whether a transaction is open on the storage connection (rows read inside it may be older than the token, or the
     * transaction's own uncommitted writes): such a load is never kept beyond the unit of work.
     */
    public function inTransaction(): bool;

    /**
     * What identifies the store across processes and servers (database, host, port, path and table): hashed into the
     * key of the shared generation token, so two applications or databases on one cache server never share a token.
     */
    public function snapshotIdentity(): string;
}
