<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Section;

use Nowo\UiKitBundle\View\Label;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A section notice with a tone (1.29): an item of {@see SettingsSectionNoticesInterface::getNotices()}, next to the plain
 * keys, {@see Label}s and {@see TranslatableMessage}s, which stay warnings.
 *
 *     yield SettingsNotice::success(new Label('chat.notice.connected', 'app', ['%workspace%' => $name]));
 *     yield SettingsNotice::info('chat.notice.scopes');
 *
 * The page template gets the text as a {@see Label}, like any other notice, and the tone apart. The tone is only a colour:
 * say in the text what it means. Never put a secret in a notice.
 */
final readonly class SettingsNotice
{
    /**
     * @param Label|string|TranslatableMessage $text a translation key of the section domain, or a label / message with its
     *                                               own domain and parameters
     */
    public function __construct(
        public Label|string|TranslatableMessage $text,
        public NoticeTone $tone = NoticeTone::Warning,
    ) {
    }

    /**
     * Something is set up and works.
     */
    public static function success(Label|string|TranslatableMessage $text): self
    {
        return new self($text, NoticeTone::Success);
    }

    /**
     * Plain information.
     */
    public static function info(Label|string|TranslatableMessage $text): self
    {
        return new self($text, NoticeTone::Info);
    }

    /**
     * Something needs attention (the tone of a notice that names none).
     */
    public static function warning(Label|string|TranslatableMessage $text): self
    {
        return new self($text, NoticeTone::Warning);
    }
}
