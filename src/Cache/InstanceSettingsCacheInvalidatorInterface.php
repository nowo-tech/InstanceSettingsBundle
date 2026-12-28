<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

/**
 * Invalidates the process-level settings snapshots of every process and server (1.27, `process_cache`): the next unit
 * of work of each process loads the rows again. The bundle calls it after every committed write of its own; call it
 * after a change it cannot see (raw SQL, a Doctrine migration, a database restore). A no-op while
 * `process_cache.enabled` is false. Also available as `nowo:instance-settings:cache:invalidate`.
 */
interface InstanceSettingsCacheInvalidatorInterface
{
    /**
     * Deletes the shared generation token (a failure is logged as critical; the snapshots then expire after `max_age`).
     */
    public function invalidate(): void;
}
