<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SectionFallbackProviderInterface;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionEnvLocksInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Range;

/**
 * 1.28: the attached section of the tests (Beacon's `slack_import`): the app mode, locked by the "environment variable"
 * `IS_TEST_SLACK_APP_MODE` ({@see LockSource}) while it is set (read on every call: no state), the import switch locked by
 * `IS_TEST_SLACK_IMPORT_ENABLED`, and a batch size (with an ordinary seed fallback) shown only while the import is enabled.
 */
final class SlackImportFixtureSection extends AbstractSettingsSection implements SectionFallbackProviderInterface, SettingsSectionEnvLocksInterface
{
    public const ENV = 'IS_TEST_SLACK_APP_MODE';

    /** Locks the `enabled` switch (the visible_when controller of `batch_size`) while set. */
    public const ENABLED_ENV = 'IS_TEST_SLACK_IMPORT_ENABLED';

    public function getName(): string
    {
        return 'slack_import';
    }

    public function getTranslationDomain(): string
    {
        return 'app';
    }

    public function getIntro(): TranslatableMessage
    {
        return new TranslatableMessage('slack_import.intro');
    }

    public function getFields(): iterable
    {
        yield SettingField::choice('app_mode', ['slack_import.internal' => 'internal', 'slack_import.distributed' => 'distributed'], 'internal', 'slack_import.app_mode', required: true);
        yield SettingField::bool('enabled', false, 'slack_import.enabled');
        yield SettingField::int('batch_size', 50, 'slack_import.batch_size', constraints: [new Range(min: 1, max: 500)])
            ->withVisibleWhen('enabled', [true]);
    }

    public function getEnvLocks(): iterable
    {
        $mode    = LockSource::get(self::ENV);
        $enabled = LockSource::get(self::ENABLED_ENV);

        yield SettingFallback::locked('app_mode', $mode, self::ENV);
        yield SettingFallback::locked('enabled', $enabled, self::ENABLED_ENV);
    }

    public function getFallbacks(): iterable
    {
        $mode = LockSource::get(self::ENV);

        yield SettingFallback::locked('app_mode', $mode, self::ENV);
        yield SettingFallback::plain('batch_size', 75);
    }
}
