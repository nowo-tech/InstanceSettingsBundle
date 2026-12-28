<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Secret;

use Nowo\DoctrineEncryptBundle\Exception\DecryptionFailedException;
use Nowo\DoctrineEncryptBundle\Util\EncryptUtil;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeSource;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Throwable;

use function str_ends_with;
use function strlen;
use function substr;

/**
 * Decrypts the secret column as stored (1.27): DoctrineEncrypt's default profile plus the {@see SettingValue}
 * terminator check. Shared by the settings read path over a {@see CachedSettingRow} and
 * {@see InstanceSettingsRuntimeSource} (a failure throws, so the runtime-setting resolver applies its `on_error` policy).
 * On the settings read path a ciphertext that does not decrypt follows DoctrineEncrypt's `on_decrypt_failure`
 * (audit ZRL-L2): `keep` / `null` read as no secret, like {@see SettingValue::getSecret()}, with a warning (exception
 * class only, never the value); `throw` throws {@see DecryptionFailedException} for that secret. Without
 * DoctrineEncrypt the column holds the plaintext. Stateless; the plaintext is returned, never kept.
 */
final readonly class StoredSecretDecoder
{
    /** DoctrineEncrypt `on_decrypt_failure: keep` (the default): no secret, with a warning. */
    public const ON_FAILURE_KEEP = 'keep';

    /** `on_decrypt_failure: null`: no secret, with a warning. */
    public const ON_FAILURE_NULL = 'null';

    /** `on_decrypt_failure: throw`: {@see DecryptionFailedException}. */
    public const ON_FAILURE_THROW = 'throw';

    /**
     * @param EncryptUtil|null $encryptUtil DoctrineEncrypt (default profile); null = the column is not encrypted
     * @param string $onFailure DoctrineEncrypt's `on_decrypt_failure` (keep | null | throw), for {@see secret()}
     * @param LoggerInterface|null $logger warned when a secret does not decrypt (exception class only)
     */
    public function __construct(
        private ?EncryptUtil $encryptUtil = null,
        private string $onFailure = self::ON_FAILURE_KEEP,
        private ?LoggerInterface $logger = null,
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
     * The secret of a stored column, null for none; one that does not decrypt is null with a warning, or throws
     * {@see DecryptionFailedException} under `on_decrypt_failure: throw`.
     *
     * @throws DecryptionFailedException under `on_decrypt_failure: throw`
     */
    public function secret(#[SensitiveParameter] ?string $stored): ?string
    {
        if ($stored === null) {
            return null;
        }

        try {
            return $this->decrypt($stored);
        } catch (Throwable $e) {
            if ($this->onFailure === self::ON_FAILURE_THROW) {
                throw DecryptionFailedException::forProperty(SettingValue::class, 'secretValue', 'default', $e);
            }
            $this->logger?->warning('Instance settings: a stored secret could not be decrypted and reads as unset ({exception}).', [
                'exception' => $e::class,
            ]);

            return null;
        }
    }

    /**
     * The decrypted column, terminator included, as a loaded entity holds it; null when it does not decrypt (used for
     * the stored / not stored state of a field only, never throws: {@see secret()} reports the failure).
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
