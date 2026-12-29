<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Section;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;

/**
 * Optional interface of a {@see SettingsSectionInterface} (1.28, env-lock, REQ-RUNTIME-004): the plain fields whose
 * value comes from the environment (or the bundle configuration) right now.
 *
 * Each entry is a {@see SettingFallback::locked()} fallback: while its value is set (not null, not ''), it is the
 * field's effective value ({@see InstanceSettingsInterface::get()}), the settings form shows the row read-only with the
 * source named, and a save that changes it is refused; an empty value is no lock (the stored value applies). Called on
 * every read of the section: return the configured values only (no I/O, never the settings store itself). Must be
 * stateless (worker-safe). To let `nowo:instance-settings:seed-from-fallbacks` copy a locked value into the store, also
 * yield it from {@see SectionFallbackProviderInterface::getFallbacks()}.
 */
interface SettingsSectionEnvLocksInterface
{
    /**
     * The env-locks of the section's fields (one per field at most), built with {@see SettingFallback::locked()}.
     *
     * @return iterable<SettingFallback>
     */
    public function getEnvLocks(): iterable;
}
