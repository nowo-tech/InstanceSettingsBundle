<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SectionActionContext;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionNoticesInterface;
use Nowo\UiKitBundle\View\Label;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A section written before 1.29: notices without a tone and a stored secret (with its "clear" box), no newer option.
 */
final class PlainNoticesFixtureSection extends AbstractSettingsSection implements SettingsSectionNoticesInterface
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
        yield SettingField::string('channel', null, 'connected.channel');
        yield SettingField::secret('bot_token', 'connected.bot_token');
    }

    public function getNotices(SectionActionContext $context): iterable
    {
        yield 'connected.notice_plain';
        yield new Label('connected.notice_done', 'app', ['%name%' => 'Acme <b>']);
        yield new TranslatableMessage('connected.notice_info');
    }
}
