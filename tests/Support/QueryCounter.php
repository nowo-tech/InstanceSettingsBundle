<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Support;

use function preg_match;

/**
 * Shared state of {@see QueryCountingMiddleware}: how many full loads of the settings rows (the 1.26 ORM `findAll()` or
 * the 1.27 DBAL snapshot query) the kernel's connection ran.
 */
final class QueryCounter
{
    /** A full load of the settings rows, whatever the read path. */
    public const FULL_LOAD = '/FROM instance_setting_value\b.*NOT IN/s';

    public int $loads = 0;

    public int $statements = 0;

    public function seen(string $sql): void
    {
        ++$this->statements;
        if (preg_match(self::FULL_LOAD, $sql) === 1) {
            ++$this->loads;
        }
    }
}
