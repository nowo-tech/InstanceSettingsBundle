<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Settings;

use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\Exception\InvalidSectionValuesException;
use Nowo\InstanceSettingsBundle\Exception\SettingsConflictException;
use Nowo\InstanceSettingsBundle\Exception\UnknownSettingException;
use Nowo\InstanceSettingsBundle\Repository\SectionLock;

/**
 * Saves several sections in ONE unit of work (1.28, attached sections): implemented by {@see InstanceSettings}; the
 * section page uses it when the host section has attached sections (`attached_sections`), and refuses to save them
 * without it (never one section after the other).
 *
 * Every section is validated first, outside any lock (each with its own rules: types, constraints, required, its
 * save filter, its runtime-setting validator, its env-locked fields); then, in one transaction, the write locks of all
 * the sections are taken in the lock order (ascending names, {@see SectionLock::lockAll()}),
 * and each section is written as {@see SnapshotSettingsWriterInterface::saveSince()} (with a base) or
 * {@see InstanceSettingsInterface::save()} (without) writes it. Any error rolls the whole unit back: nothing of any
 * section is saved. After the commit each section gets its own audit line and {@see SettingsChangedEvent}.
 */
interface MultiSectionSettingsWriterInterface
{
    /**
     * Saves the sections all together or not at all.
     *
     * @param list<SectionSave> $saves one entry per section (a section listed twice is refused)
     *
     * @throws UnknownSettingException
     * @throws InvalidSectionValuesException every section whose values were refused (nothing saved)
     * @throws SettingsConflictException when a field of one of the sections was changed meanwhile (nothing saved)
     *
     * @return array<string, list<string>> section => saved field names, in the order of `$saves`
     */
    public function saveAll(array $saves, string $origin = SettingsChangedEvent::ORIGIN_FORM): array;
}
