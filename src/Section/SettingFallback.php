<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Section;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;
use Nowo\InstanceSettingsBundle\Expiry\ExpiryDate;
use Nowo\InstanceSettingsBundle\Seed\FallbackSeeder;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use SensitiveParameter;

use function preg_match;
use function sprintf;

/**
 * The bootstrap value a section exposes for one of its fields (typically the `%env(...)%` / YAML value the section
 * used while nothing was stored), read by {@see FallbackSeeder}.
 *
 * Immutable. A secret fallback is never printed: the value is held in an opaque {@see FallbackValue}, so `var_export`,
 * `(array)`, `json_encode` ({@see self::jsonSerialize()}) and dumps ({@see self::__debugInfo()}) never show it,
 * serialization is refused, and the seeder reports field names only. Read it with {@see self::value()}. Build it with
 * {@see self::plain()}, {@see self::secret()} or (1.28) {@see self::locked()}.
 *
 * 1.28 (env-lock, REQ-RUNTIME-004): a plain fallback built with {@see self::locked()} names its source (`$lockedBy`,
 * e.g. the environment variable `SLACK_APP_MODE`). Yielded by {@see SettingsSectionEnvLocksInterface::getEnvLocks()}
 * while its value is set (not null, not ''), it LOCKS the field: the value is the field's effective value
 * ({@see InstanceSettingsInterface::get()}), the settings form shows the field read-only with the reason "Set by
 * <source> in the server environment", and a save that changes it is refused. A stored row is kept as it is and applies
 * again once the source is unset. Yielded by {@see SectionFallbackProviderInterface::getFallbacks()} it is an ordinary
 * seed fallback. See {@see EnvLocks}.
 */
final readonly class SettingFallback implements JsonSerializable
{
    /**
     * Allowed source names of a locked fallback (1.28): an environment variable (`SLACK_APP_MODE`) or a configuration
     * path (`slack_kit.app_mode`). Printed in the settings form (escaped), never a value.
     */
    public const SOURCE_PATTERN = '/^[A-Za-z_][A-Za-z0-9_.\-]{0,127}$/D';

    private FallbackValue $value;

    /**
     * @param string $field field name of the section ({@see SettingField::NAME_PATTERN})
     * @param bool|float|int|string|null $value bootstrap value (null or '' = no fallback)
     * @param bool $secret whether the value is a secret (must match the field: a secret is never stored in clear)
     * @param string|null $expiresOn 1.17: expiry date `YYYY-MM-DD` of a secret fallback, seeded with the secret into a
     *                               field declaring `expires: true` (ignored for any other field)
     * @param string|null $lockedBy 1.28: the source of a plain fallback that locks the field while its value is set
     *                              ({@see self::SOURCE_PATTERN}); null = an ordinary fallback (seeding only)
     */
    public function __construct(
        public string $field,
        #[SensitiveParameter]
        bool|float|int|string|null $value,
        public bool $secret = false,
        public ?string $expiresOn = null,
        public ?string $lockedBy = null,
    ) {
        if (preg_match(SettingField::NAME_PATTERN, $field) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid setting fallback field name "%s".', $field));
        }
        if ($lockedBy !== null && ($secret || preg_match(self::SOURCE_PATTERN, $lockedBy) !== 1)) {
            throw new InvalidArgumentException(sprintf('Setting fallback "%s": only a plain fallback can lock its field, and its source must match %s.', $field, self::SOURCE_PATTERN));
        }
        if ($expiresOn !== null && (!$secret || !ExpiryDate::fromStrict($expiresOn) instanceof DateTimeImmutable)) {
            throw new InvalidArgumentException(sprintf('Setting fallback "%s": an expiry date is a YYYY-MM-DD date of a secret fallback.', $field));
        }
        $this->value = new FallbackValue($value);
    }

    /**
     * The bootstrap value (null or '' = no fallback).
     */
    public function value(): bool|float|int|string|null
    {
        return $this->value->get();
    }

    /**
     * JSON representation with a secret value masked.
     *
     * @return array<string, bool|float|int|string|null>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * Refused: a fallback may hold a secret and must not be persisted or queued.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('A setting fallback cannot be serialized.');
    }

    /**
     * Plain (non-secret) fallback.
     */
    public static function plain(string $field, bool|float|int|string|null $value): self
    {
        return new self($field, $value);
    }

    /**
     * 1.28: plain fallback that, yielded by {@see SettingsSectionEnvLocksInterface::getEnvLocks()}, LOCKS the field
     * while `$value` is set (not null, not ''): the value comes from
     * `$source` (an environment variable such as `SLACK_APP_MODE`, or a configuration path), the settings form shows the
     * field read-only with that source name (never the value of another field), and a save that changes it is refused.
     * A null or '' value is no lock (the stored value, else the default, applies), so a section can yield it on every
     * call and let the source decide. Only plain fields can be locked: a secret stays encrypted in the database.
     */
    public static function locked(string $field, bool|float|int|string|null $value, string $source): self
    {
        return new self($field, $value, lockedBy: $source);
    }

    /**
     * Whether this fallback locks its field now (1.28): a {@see self::locked()} fallback whose value is set.
     */
    public function isLock(): bool
    {
        $value = $this->value();

        return $this->lockedBy !== null && $value !== null && $value !== '';
    }

    /**
     * Secret fallback (API key, token, DSN): stored encrypted, never printed. With `$expiresOn` (1.17, `YYYY-MM-DD`) the
     * seeder also stores its expiry date when the field declares `expires: true`.
     */
    public static function secret(string $field, #[SensitiveParameter] ?string $value, ?string $expiresOn = null): self
    {
        return new self($field, $value, true, $expiresOn);
    }

    /**
     * Debug representation with a secret value masked.
     *
     * @return array<string, bool|float|int|string|null>
     */
    public function __debugInfo(): array
    {
        return [
            'field'  => $this->field,
            'value'  => $this->secret && $this->value() !== null ? '***' : $this->value(),
            'secret' => $this->secret,
        ] + ($this->expiresOn === null ? [] : ['expiresOn' => $this->expiresOn]) + ($this->lockedBy === null ? [] : ['lockedBy' => $this->lockedBy]);
    }
}
