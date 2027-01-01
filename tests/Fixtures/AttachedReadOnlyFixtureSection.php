<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;

/**
 * 1.29: a section attached to the Slack host page, with a read-only field.
 */
final class AttachedReadOnlyFixtureSection extends AbstractSettingsSection
{
    public function getName(): string
    {
        return 'slack_state';
    }

    public function getTranslationDomain(): string
    {
        return 'app';
    }

    public function getFields(): iterable
    {
        yield SettingField::string('note', null, 'connected.channel');
        yield SettingField::string('workspace', null, 'connected.workspace')->withReadOnly('connected.team_empty');
    }
}
