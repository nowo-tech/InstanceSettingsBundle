<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Event;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;

/**
 * Dispatched after a section was saved with at least one changed field (admin form, API or import).
 *
 * Carries field names (image fields add their old / new hashes in {@see self::$fileChanges}) and, since 1.25, the
 * change set of a save in {@see self::$changes}: plain fields as `{from, to}`, secrets as `{changed: true}` only, long
 * texts as lengths (see {@see SettingsChanges}). Listeners that need a current value read it from
 * {@see InstanceSettingsInterface} (for example to reset a cached mailer transport); an audit log can store
 * {@see self::$changes} as is.
 */
final readonly class SettingsChangedEvent
{
    /**
     * @param string $section section name
     * @param list<string> $changedFields changed field names (plain and secret)
     * @param list<string> $secretFields the changed field names that are secrets
     * @param string $origin `form`, `import`, `api` or `seed`
     * @param array<string, array{old: string|null, new: string|null}> $fileChanges image fields (1.4): field => old /
     *                                                                              new SHA-256 (null = none); never content
     * @param array<string, array<string, bool|float|int|string|null>|true> $changes 1.25: what the save changed, built by
     *                                                                               {@see SettingsChanges} (empty for an
     *                                                                               event built without it, such as a seed)
     */
    public function __construct(
        public string $section,
        public array $changedFields,
        public array $secretFields = [],
        public string $origin = self::ORIGIN_API,
        public array $fileChanges = [],
        public array $changes = [],
    ) {
    }

    /** Saved from the admin section form. */
    public const ORIGIN_FORM = 'form';

    /** Saved by an import (admin page or CLI). */
    public const ORIGIN_IMPORT = 'import';

    /** Saved by application code. */
    public const ORIGIN_API = 'api';

    /** Seeded once from the section fallbacks (`nowo:instance-settings:seed-from-fallbacks`, since 1.2.0). */
    public const ORIGIN_SEED = 'seed';

    /** 1.20: written by the runtime-setting writer (`nowo:runtime-setting:*`, RuntimeSettingUpdater). */
    public const ORIGIN_RUNTIME = 'runtime_setting';
}
