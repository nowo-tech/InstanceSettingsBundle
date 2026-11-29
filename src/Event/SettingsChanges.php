<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Event;

use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingType;

use function in_array;
use function is_finite;
use function is_float;
use function is_string;
use function json_encode;
use function mb_scrub;
use function mb_strlen;
use function preg_match;
use function strlen;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * 1.25 (traceability): builds {@see SettingsChangedEvent::$changes}, what one save changed, as a plain array in the
 * common change-set shape `{field: entry}`, from the field definitions and the before / after values of the save:
 *
 * - `{from, to}`: a plain field, as the form shows it (the effective value: the stored one, else the default; a colour
 *   lower-cased; an image field as the SHA-256 of its stored file, null for none);
 * - `{changed: true}`: a secret field (the fixed mask: never the value, a hash or a length);
 * - `{changed: true, from_len, to_len}`: a long text field ({@see SettingType::Text}), or any string longer than
 *   {@see MAX_STRING_LENGTH} characters, in characters (null for a value that is no string);
 * - `{changed: true, truncated: true}`: a field cut because the whole set went over {@see MAX_BYTES} of unescaped UTF-8
 *   JSON; when even the cut entries do not fit the remaining fields are left out and {@see TRUNCATED_KEY} is `true`.
 *
 * A field is masked when its definition is a secret ({@see SettingField::secret()}), when the caller names it in
 * `$masked` (a stored row that still holds a secret, a secret runtime setting), when it is not defined at all, when its
 * name looks like a secret ({@see SECRET_NAME_PATTERN}: a plain `smtp_password` defined by mistake) or when it is a URL
 * field whose old or new value carries credentials (`scheme://user:pass@host`). A field
 * whose presented values are equal is left out. Strings are made storable (`mb_scrub()`), NaN / INF floats become the
 * strings `NaN`, `INF`, `-INF`.
 *
 * Stateless (static, no memo): safe in a long-running worker.
 */
final readonly class SettingsChanges
{
    /** A string longer than this (in characters) is stored as its lengths. */
    public const MAX_STRING_LENGTH = 500;

    /** Size cap of one set, in bytes of unescaped UTF-8 JSON. */
    public const MAX_BYTES = 16384;

    /** Reserved key set when fields had to be left out to fit {@see MAX_BYTES}. */
    public const TRUNCATED_KEY = '_truncated';

    /**
     * Field names masked even when defined as plain (the guard of the common change set): the set is stored as is by
     * audit logs, so a secret defined without {@see SettingField::secret()} must not land there in clear.
     */
    public const SECRET_NAME_PATTERN = '/password|passwd|secret|token|key|dsn|credential/i';

    /** A URL with a user-info part (`scheme://user[:pass]@…`), checked without parsing so a malformed one matches too. */
    private const URL_CREDENTIALS_PATTERN = '#^\s*[a-z][a-z0-9+.-]*:/*[^/?\#]*@#i';

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * The change set of the `$changed` fields of one save.
     *
     * @param array<string, SettingField> $fields the section's field definitions
     * @param list<string> $changed the changed field names, in order
     * @param array<string, bool|float|int|string|null> $before plain values before the save, as the form showed them
     * @param array<string, bool|float|int|string|null> $after plain values after the save, as the form shows them
     * @param list<string> $masked further field names stored only as changed
     *
     * @return array<string, array<string, bool|float|int|string|null>|true>
     */
    public static function build(array $fields, array $changed, array $before, array $after, array $masked = []): array
    {
        $entries = [];
        foreach ($changed as $name) {
            $field = $fields[$name] ?? null;
            if (!$field instanceof SettingField || $field->secret || in_array($name, $masked, true) || preg_match(self::SECRET_NAME_PATTERN, $name) === 1) {
                $entries[$name] = ['changed' => true];

                continue;
            }
            $from = self::present($before[$name] ?? null);
            $to   = self::present($after[$name] ?? null);
            if ($from === $to) {
                continue;
            }
            if ($field->type === SettingType::Url && (self::hasCredentials($from) || self::hasCredentials($to))) {
                $entries[$name] = ['changed' => true];

                continue;
            }
            $entries[$name] = $field->type === SettingType::Text || self::isLong($from) || self::isLong($to)
                ? ['changed' => true, 'from_len' => self::length($from), 'to_len' => self::length($to)]
                : ['from' => $from, 'to' => $to];
        }

        return self::bounded($entries);
    }

    /** A value as stored: strings scrubbed to valid UTF-8, non-finite floats as their markers, other scalars as is. */
    private static function present(bool|float|int|string|null $value): bool|float|int|string|null
    {
        if (is_string($value)) {
            return mb_scrub($value, 'UTF-8');
        }
        if (is_float($value) && !is_finite($value)) {
            return match (true) {
                $value > 0 => 'INF',
                $value < 0 => '-INF',
                default    => 'NaN',
            };
        }

        return $value;
    }

    private static function hasCredentials(bool|float|int|string|null $value): bool
    {
        return is_string($value) && preg_match(self::URL_CREDENTIALS_PATTERN, $value) === 1;
    }

    private static function isLong(bool|float|int|string|null $value): bool
    {
        return is_string($value) && mb_strlen($value, 'UTF-8') > self::MAX_STRING_LENGTH;
    }

    private static function length(bool|float|int|string|null $value): ?int
    {
        return is_string($value) ? mb_strlen($value, 'UTF-8') : null;
    }

    /**
     * Keeps entries while the JSON of the set fits {@see MAX_BYTES}; then cuts each remaining one to
     * `{changed, truncated}`, and leaves out what does not fit even so ({@see TRUNCATED_KEY}).
     *
     * @param array<string, array<string, bool|float|int|string|null>> $entries
     *
     * @return array<string, array<string, bool|float|int|string|null>|true>
     */
    private static function bounded(array $entries): array
    {
        // `{}` plus room for `,"_truncated":true`.
        $budget = self::MAX_BYTES - 2 - strlen(',"' . self::TRUNCATED_KEY . '":true');
        $used   = 0;
        $kept   = [];
        $cut    = false;
        $left   = false;
        foreach ($entries as $field => $entry) {
            $name = (string) json_encode((string) $field, self::JSON_FLAGS);
            if (!$cut) {
                $size = strlen($name) + 1 + strlen((string) json_encode($entry, self::JSON_FLAGS)) + ($kept === [] ? 0 : 1);
                if ($used + $size <= $budget) {
                    $kept[$field] = $entry;
                    $used += $size;

                    continue;
                }
                $cut = true;
            }

            $stub = ['changed' => true, 'truncated' => true];
            $size = strlen($name) + 1 + strlen((string) json_encode($stub, self::JSON_FLAGS)) + ($kept === [] ? 0 : 1);
            if ($used + $size > $budget) {
                $left = true;

                continue;
            }
            $kept[$field] = $stub;
            $used += $size;
        }

        if ($left) {
            $kept[self::TRUNCATED_KEY] = true;
        }

        return $kept;
    }
}
