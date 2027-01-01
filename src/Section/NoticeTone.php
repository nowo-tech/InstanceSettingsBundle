<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Section;

/**
 * Tone of a section notice (1.29, {@see SettingsNotice}): the UiKit alert it is drawn as and the ARIA role it carries.
 */
enum NoticeTone: string
{
    /** Something is set up and works. */
    case Success = 'success';

    /** Plain information: nothing to do. */
    case Info = 'info';

    /** Something needs attention: the tone of a notice that names none, as before 1.29. */
    case Warning = 'warning';
}
