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
 * A lock must name a plain field of the section (not a secret: secrets stay encrypted in the database; not an image
 * or a colour), at most once; anything else is a definition error ({@see LogicException}, the field and the source only, never a
 * value). Stateless: nothing is kept between calls (worker-safe).
 */
final class EnvLocks
{
    /**
     * Every field `$section` declares an env-lock for, whether its source is set now or not (1.28, audit ZRU-L4): checked
     * when the section definitions load ({@see SettingsSectionRegistry}), so a lock on an unknown, secret, image or colour
     * field, an entry not built with {@see SettingFallback::locked()} or two locks on one field fail at boot, even while
     * the environment value is empty. Yield every lock on every call (a null value while the source is unset).
     *
     * @param array<string, SettingField> $fields the section's fields
     *
     * @throws LogicException for a definition error (the field and the source only, never a value)
     *
     * @return array<string, string> field => source name
     */
    public static function validate(SettingsSectionInterface $section, array $fields): array
    {
        if (!$section instanceof SettingsSectionEnvLocksInterface) {
            return [];
        }
        $declared = [];
        foreach ($section->getEnvLocks() as $fallback) {
            self::assertLockable($section, $fields, $fallback, $declared);
            $declared[$fallback->field] = (string) $fallback->lockedBy;
        }

        return $declared;
    }

    /**
     * The locks of `$section` now, keyed by field name (empty for a section without env-locks).
     *
     * @param array<string, SettingField> $fields the section's fields ({@see SettingsSectionRegistry::fields()})
     *
     * @throws LogicException for an entry not built with {@see SettingFallback::locked()}, a lock on an unknown, secret,
     *                        image or colour field, or two locks on one field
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
            self::assertLockable($section, $fields, $fallback, $locks);
            if ($fallback->isLock()) {
                $locks[$fallback->field] = $fallback;
            }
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

    /**
     * @param array<string, SettingField> $fields
     * @param array<string, mixed> $seen the fields locked by the entries before this one
     */
    private static function assertLockable(SettingsSectionInterface $section, array $fields, SettingFallback $fallback, array $seen): void
    {
        if ($fallback->lockedBy === null) {
            throw new LogicException(sprintf('Instance settings section "%s": the env-lock of "%s" must be built with SettingFallback::locked() (it names its source).', $section->getName(), $fallback->field));
        }
        $field = $fields[$fallback->field] ?? null;
        if ($field === null || $field->secret || $field->type === SettingType::Image || $field->type === SettingType::Color) {
            throw new LogicException(sprintf('Instance settings section "%s" locks "%s" by %s, which is not a plain field of the section (only plain fields that are not images or colours can be locked by the environment).', $section->getName(), $fallback->field, $fallback->lockedBy));
        }
        if (array_key_exists($fallback->field, $seen)) {
            throw new LogicException(sprintf('Instance settings section "%s" locks the field "%s" twice.', $section->getName(), $fallback->field));
        }
    }
}
