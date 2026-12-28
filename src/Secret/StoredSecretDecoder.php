<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Secret;

use Nowo\DoctrineEncryptBundle\Util\EncryptUtil;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeSource;
use SensitiveParameter;
use Throwable;

use function str_ends_with;
use function strlen;
use function substr;

/**
 * Decrypts the secret column as stored (1.27): DoctrineEncrypt's default profile plus the {@see SettingValue}
 * terminator check. Shared by the settings read path over a {@see CachedSettingRow} (a failure is no secret, like
 * {@see SettingValue::getSecret()}) and {@see InstanceSettingsRuntimeSource} (a failure throws, so the runtime-setting
 * resolver applies its `on_error` policy). Without DoctrineEncrypt the column holds the plaintext. Stateless; the
 * plaintext is returned, never kept.
 */
final readonly class StoredSecretDecoder
{
    /**
     * @param EncryptUtil|null $encryptUtil DoctrineEncrypt (default profile); null = the column is not encrypted
     */
    public function __construct(
        private ?EncryptUtil $encryptUtil = null,
    ) {
    }

    /**
     * The secret without its terminator; null when the decrypted value has no terminator (not decrypted: wrong or lost
     * key). A ciphertext that does not decrypt throws the cipher's exception.
     */
    public function decrypt(#[SensitiveParameter] string $stored): ?string
    {
        $plain = $this->plain($stored);
        if ($plain === null || !str_ends_with($plain, SettingValue::SECRET_TERMINATOR)) {
            return null;
        }

        return substr($plain, 0, -strlen(SettingValue::SECRET_TERMINATOR));
    }

    /**
     * The secret of a stored column, null for none or for one that does not decrypt (never throws).
     */
    public function secret(#[SensitiveParameter] ?string $stored): ?string
    {
        if ($stored === null) {
            return null;
        }

        try {
            return $this->decrypt($stored);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The decrypted column, terminator included, as a loaded entity holds it; null when it does not decrypt.
     */
    public function decryptedColumn(#[SensitiveParameter] string $stored): ?string
    {
        try {
            return $this->plain($stored);
        } catch (Throwable) {
            return null;
        }
    }

    private function plain(#[SensitiveParameter] string $stored): ?string
    {
        return $this->encryptUtil instanceof EncryptUtil ? $this->encryptUtil->decrypt($stored) : $stored;
    }
}
