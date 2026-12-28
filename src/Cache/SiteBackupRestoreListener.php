<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

/**
 * Invalidates the process-level settings snapshots when nowo-tech/site-backup-bundle finishes a restore (1.27,
 * `process_cache`): a restore rewrites the settings table with raw SQL, which the bundle cannot see. Registered only
 * when `process_cache.enabled` is true and SiteBackup is installed, on its `RestoreCompletedEvent` and
 * `RestoreFailedEvent` (a failed restore may have written part of the database). The events are referenced by name
 * only: SiteBackup stays optional. Stateless.
 */
final readonly class SiteBackupRestoreListener
{
    /** SiteBackup's restore events (by name; the bundle is optional). */
    public const RESTORE_COMPLETED = 'Nowo\\SiteBackupBundle\\Event\\RestoreCompletedEvent';

    public const RESTORE_FAILED = 'Nowo\\SiteBackupBundle\\Event\\RestoreFailedEvent';

    /**
     * @param InstanceSettingsCacheInvalidatorInterface $invalidator deletes the shared generation token
     */
    public function __construct(
        private InstanceSettingsCacheInvalidatorInterface $invalidator,
    ) {
    }

    /**
     * A restore ended (completed or failed): every process reloads the settings on its next unit of work.
     */
    public function onRestoreEnded(): void
    {
        $this->invalidator->invalidate();
    }
}
