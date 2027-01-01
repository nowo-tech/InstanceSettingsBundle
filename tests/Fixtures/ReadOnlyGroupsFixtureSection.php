<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;

/**
 * 1.29: subtabs, one of them holding only a read-only field that is left out while it is empty.
 */
final class ReadOnlyGroupsFixtureSection extends AbstractSettingsSection
{
    public function getName(): string
    {
        return 'connected';
    }

    public function getTranslationDomain(): string
    {
        return 'app';
    }

    public function getFields(): iterable
    {
        yield SettingField::string('channel', null, 'connected.channel')->withGroup('general');
        yield SettingField::secret('signing_key', 'connected.signing_key', expires: true)->withGroup('keys');
        yield SettingField::string('workspace', null, 'connected.workspace')->withReadOnly()->withGroup('state');
    }
}
