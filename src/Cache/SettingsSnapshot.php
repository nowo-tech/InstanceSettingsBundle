<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

/**
 * Every committed setting row of the store, loaded once under one generation token (1.27, `process_cache`): what
 * {@see SettingsProcessCache} keeps for the process. Plain data only ({@see CachedSettingRow}); immutable.
 */
final readonly class SettingsSnapshot
{
    /**
     * @param array<string, array<string, CachedSettingRow>> $rows section => field => row
     * @param int $bytes approximate memory held by the rows
     * @param string $token generation token seen in the shared pool before the rows were loaded ('' = none)
     * @param float $loadedAt load time (Unix seconds with microseconds)
     */
    public function __construct(
        public array $rows,
        public int $bytes,
        public string $token,
        public float $loadedAt,
    ) {
    }

    /**
     * Indexes loaded rows by section and field.
     *
     * @param iterable<CachedSettingRow> $rows
     */
    public static function fromRows(iterable $rows, string $token, float $loadedAt): self
    {
        $indexed = [];
        $bytes   = 0;
        foreach ($rows as $row) {
            $indexed[$row->section][$row->name] = $row;
            $bytes += $row->bytes();
        }

        return new self($indexed, $bytes, $token, $loadedAt);
    }
}
