<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Symfony\Component\Validator\Constraints\Length;

/**
 * 1.28: the host section of the attached-sections tests (the SlackKit `slack` section's shape: a plain field and a
 * secret).
 */
final class SlackHostFixtureSection extends AbstractSettingsSection
{
    public function getName(): string
    {
        return 'slack';
    }

    public function getTranslationDomain(): string
    {
        return 'app';
    }

    public function getFields(): iterable
    {
        yield SettingField::string('workspace', null, 'slack.workspace', constraints: [new Length(max: 20)]);
        yield SettingField::secret('bot_token', 'slack.bot_token');
    }
}
