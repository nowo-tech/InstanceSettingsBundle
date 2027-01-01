<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SectionActionContext;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsNotice;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionNoticesInterface;
use Nowo\UiKitBundle\View\Label;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * 1.29: a connected third-party application: read-only fields the application fills itself (with and without an empty
 * text, a required one, a choice, a boolean), notices of every tone and secrets with a Replace box and an expiry date.
 */
final class ConnectedAppFixtureSection extends AbstractSettingsSection implements SettingsSectionNoticesInterface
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
        yield SettingField::string('workspace', null, 'connected.workspace', 'connected.workspace_help', required: true)->withReadOnly();
        yield SettingField::string('team', null, 'connected.team')->withReadOnly('connected.team_empty');
        yield SettingField::choice('plan', ['connected.plan_free' => 'free', 'connected.plan_paid' => 'paid'], null, 'connected.plan')->withReadOnly();
        yield SettingField::bool('verified', false, 'connected.verified')->withReadOnly();
        yield SettingField::color('accent', '#112233', 'connected.accent')->withReadOnly();
        yield SettingField::secret('bot_token', 'connected.bot_token');
        yield SettingField::secret('signing_key', 'connected.signing_key', expires: true)
            ->withFormOptions(['row_attr' => ['class' => 'host-wide']])
            ->withVisibleWhen('channel', ['', 'general'])
            ->withGroup('keys');
    }

    public function getNotices(SectionActionContext $context): iterable
    {
        yield 'connected.notice_plain';
        yield SettingsNotice::success(new Label('connected.notice_done', 'app', ['%name%' => 'Acme <b>']));
        yield SettingsNotice::info(new TranslatableMessage('connected.notice_info'));
        yield SettingsNotice::warning('connected.notice_warning');
    }
}
