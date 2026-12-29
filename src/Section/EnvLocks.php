<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Section;

use LogicException;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;

use function array_key_exists;
use function sprintf;

/**
 * The env-locked fields of a section (1.28, REQ-RUNTIME-004): the {@see SettingFallback::locked()} entries its
 * {@see SettingsSectionEnvLocksInterface::getEnvLocks()} yields with a value set ({@see SettingFallback::isLock()}).
 *
 * The section decides on every call (it reads its own configuration, usually a `%env(...)%` placeholder), so the same
 * port serves the per-setting switch of REQ-RUNTIME-004: the source set = the environment wins and the field is
 * read-only; the source empty = the database value applies and the field is editable.
 *
 * A lock must name a plain field of the section (not a secret: secrets stay encrypted in the database; not an image),
 * at most once; anything else is a definition error ({@see LogicException}, the field and the source only, never a
 * value). Stateless: nothing is kept between calls (worker-safe).
 */
final class EnvLocks
{
    /**
     * The locks of `$section` now, keyed by field name (empty for a section without env-locks).
     *
     * @param array<string, SettingField> $fields the section's fields ({@see SettingsSectionRegistry::fields()})
     *
     * @throws LogicException for an entry not built with {@see SettingFallback::locked()}, a lock on an unknown, secret
     *                        or image field, or two locks on one field
     *
     * @return array<string, SettingFallback>
     */
    public static function of(SettingsSectionInterface $section, array $fields): array
    {
        if (!$section instanceof SettingsSectionEnvLocksInterface) {
            return [];
        }
        $locks = [];
        foreach ($section->getEnvLocks() as $fallback) {
            if ($fallback->lockedBy === null) {
                throw new LogicException(sprintf('Instance settings section "%s": the env-lock of "%s" must be built with SettingFallback::locked() (it names its source).', $section->getName(), $fallback->field));
            }
            if (!$fallback->isLock()) {
                continue;
            }
            $field = $fields[$fallback->field] ?? null;
            if ($field === null || $field->secret || $field->type === SettingType::Image) {
                throw new LogicException(sprintf('Instance settings section "%s" locks "%s" by %s, which is not a plain field of the section (only plain, non-image fields can be locked by the environment).', $section->getName(), $fallback->field, (string) $fallback->lockedBy));
            }
            if (array_key_exists($fallback->field, $locks)) {
                throw new LogicException(sprintf('Instance settings section "%s" locks the field "%s" twice.', $section->getName(), $fallback->field));
            }
            $locks[$fallback->field] = $fallback;
        }

        return $locks;
    }

    /**
     * The source of every locked field of `$section` (field => source name), for the form ({@see InstanceSettings}
     * normalizes the values).
     *
     * @param array<string, SettingField> $fields
     *
     * @return array<string, string>
     */
    public static function sources(SettingsSectionInterface $section, array $fields): array
    {
        $sources = [];
        foreach (self::of($section, $fields) as $name => $lock) {
            $sources[$name] = (string) $lock->lockedBy;
        }

        return $sources;
    }
}
