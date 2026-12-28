<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Secret;

use Nowo\DoctrineEncryptBundle\Encryptors\EncryptorRegistry;
use Nowo\DoctrineEncryptBundle\Util\EncryptUtil;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeEncryptor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StoredSecretDecoderTest extends TestCase
{
    public function testDecryptsAndStripsTheTerminator(): void
    {
        $util    = new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor()]));
        $decoder = new StoredSecretDecoder($util);
        $stored  = (string) $util->encrypt('REDACTED-TEST-dsn|');

        self::assertSame('REDACTED-TEST-dsn', $decoder->decrypt($stored));
        self::assertSame('REDACTED-TEST-dsn', $decoder->secret($stored));
        self::assertSame('REDACTED-TEST-dsn|', $decoder->decryptedColumn($stored));
        self::assertNull($decoder->secret(null));
        self::assertNull($decoder->decrypt((string) $util->encrypt('no terminator')), 'not decrypted: no secret');
    }

    public function testAFailureThrowsOnTheStrictPathOnly(): void
    {
        $sealed  = (string) (new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k1')])))->encrypt('REDACTED-TEST-dsn|');
        $decoder = new StoredSecretDecoder(new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k2')])));

        self::assertNull($decoder->secret($sealed));
        self::assertNull($decoder->decryptedColumn($sealed));
        $this->expectException(RuntimeException::class);
        $decoder->decrypt($sealed);
    }

    public function testWithoutDoctrineEncryptTheColumnIsThePlaintext(): void
    {
        $decoder = new StoredSecretDecoder();

        self::assertSame('plain', $decoder->secret('plain|'));
        self::assertSame('plain|', $decoder->decryptedColumn('plain|'));
    }
}
