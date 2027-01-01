<?php

declare(strict_types=1);

namespace App\Settings;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SectionActionContext;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsNotice;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionNoticesInterface;

/**
 * What a chat bundle contributes (1.29): the workspace name is read-only, because its connection test fills it
 * ({@see \App\Command\DemoSeedCommand} plays that part here), one notice per tone, and two secrets whose Remove, Replace
 * and expiry date rows stay under their input.
 */
final class ChatSettingsSection extends AbstractSettingsSection implements SettingsSectionNoticesInterface
{
    public function getName(): string
    {
        return 'chat';
    }

    public function getIntro(): ?string
    {
        return 'chat.intro';
    }

    public function getFields(): iterable
    {
        // Text with a sentence of its own while it is empty; without the argument the row would be left out.
        yield SettingField::string('workspace', null, 'chat.workspace', 'chat.workspace_help')->withReadOnly('chat.workspace_empty');
        // Never filled in the demo and without an empty text: not in the page.
        yield SettingField::string('bot_user', null, 'chat.bot_user')->withReadOnly();
        yield SettingField::string('channel', null, 'chat.channel');
        yield SettingField::secret('bot_token', 'chat.bot_token');
        yield SettingField::secret('signing_secret', 'chat.signing_secret', expires: true);
    }

    public function getNotices(SectionActionContext $context): iterable
    {
        yield SettingsNotice::success('chat.notice.connected');
        yield SettingsNotice::info('chat.notice.scopes');
        yield 'chat.notice.channel';
    }
}
