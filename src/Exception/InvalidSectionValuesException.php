<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Exception;

use InvalidArgumentException;
use Nowo\InstanceSettingsBundle\Settings\MultiSectionSettingsWriterInterface;

use function implode;
use function sprintf;

/**
 * The values of one or more sections of a multi-section save were refused (1.28,
 * {@see MultiSectionSettingsWriterInterface::saveAll()}): nothing was saved. One {@see InvalidSettingValueException}
 * per refused section; messages name the fields, never the values.
 */
final class InvalidSectionValuesException extends InvalidArgumentException
{
    /** @var array<string, InvalidSettingValueException> section => its refusal */
    public readonly array $sections;

    /**
     * @param list<InvalidSettingValueException> $refusals one per refused section
     */
    public function __construct(array $refusals)
    {
        $sections = [];
        $messages = [];
        foreach ($refusals as $refusal) {
            $sections[$refusal->section] = $refusal;
            $messages[]                  = $refusal->getMessage();
        }
        $this->sections = $sections;

        parent::__construct(sprintf('Nothing was saved: %s', implode(' | ', $messages)));
    }
}
