<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

use DateTimeImmutable;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;

use function is_string;
use function strlen;

/**
 * One committed setting row of a {@see SettingsSnapshot} (1.27, `process_cache`): plain data only, never an ORM entity.
 *
 * A secret row holds its column **as stored** (the DoctrineEncrypt ciphertext, terminator inside it), never the
 * plaintext: there is no plaintext property, so a snapshot kept by the process across units of work never holds a
 * decrypted secret. {@see StoredSecretDecoder} decrypts it on every read. The getters mirror {@see SettingValue}.
 */
final readonly class CachedSettingRow
{
    /** Rough per-row overhead (object, array slots) counted by {@see self::bytes()}. */
    private const ROW_OVERHEAD = 128;

    /**
     * @param string $section section name
     * @param string $name field name inside the section
     * @param int $id database id
     * @param bool|float|int|string|null $value plain value (decoded JSON scalar; null for secrets)
     * @param string|null $storedSecret the secret column as stored (ciphertext); null for plain settings
     * @param DateTimeImmutable $updatedAt last change
     */
    public function __construct(
        public string $section,
        public string $name,
        public int $id,
        public bool|float|int|string|null $value,
        public ?string $storedSecret,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Section name.
     */
    public function getSection(): string
    {
        return $this->section;
    }

    /**
     * Field name inside the section.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Database id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Plain value (null for secrets).
     */
    public function getValue(): bool|float|int|string|null
    {
        return $this->value;
    }

    /**
     * The secret column as stored (ciphertext), null for plain settings.
     */
    public function getStoredSecret(): ?string
    {
        return $this->storedSecret;
    }

    /**
     * Last change.
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Approximate memory held by the row (the `process_cache.max_bytes` bound).
     */
    public function bytes(): int
    {
        return self::ROW_OVERHEAD + strlen($this->section) + strlen($this->name) + strlen($this->storedSecret ?? '') + (is_string($this->value) ? strlen($this->value) : 8);
    }
}
