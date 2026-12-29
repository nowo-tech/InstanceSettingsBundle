<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;

/**
 * 1.28: the "environment" of the env-lock fixtures, without touching the process environment: a JSON file of the test
 * base directory (removed with it after each test), read on every call, so a test can set or clear a variable between
 * two requests of the same kernel.
 */
final class LockSource
{
    public static function set(string $name, string $value): void
    {
        self::write([$name => $value] + self::read());
    }

    public static function clear(string $name): void
    {
        $vars = self::read();
        unset($vars[$name]);
        self::write($vars);
    }

    public static function get(string $name): ?string
    {
        return self::read()[$name] ?? null;
    }

    /**
     * @param array<string, string> $vars
     */
    private static function write(array $vars): void
    {
        if (!is_dir(dirname(self::file()))) {
            mkdir(dirname(self::file()), 0o755, true);
        }
        file_put_contents(self::file(), (string) json_encode($vars));
    }

    /**
     * @return array<string, string>
     */
    private static function read(): array
    {
        $vars = is_file(self::file()) ? json_decode((string) file_get_contents(self::file()), true) : [];
        $out  = [];
        foreach (is_array($vars) ? $vars : [] as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    private static function file(): string
    {
        return InstanceSettingsTestKernel::baseDir() . '/lock-source.json';
    }
}
