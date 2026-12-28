<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Secret;

use Nowo\DoctrineEncryptBundle\Encryptors\EncryptorRegistry;
use Nowo\DoctrineEncryptBundle\Exception\DecryptionFailedException;
use Nowo\DoctrineEncryptBundle\Util\EncryptUtil;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeEncryptor;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\ErrorHandler\BufferingLogger;

use function array_keys;
use function print_r;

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

    public function testAFailureIsLoggedWithTheExceptionClassOnly(): void
    {
        $sealed  = (string) (new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k1')])))->encrypt('REDACTED-TEST-dsn|');
        $logger  = new BufferingLogger();
        $decoder = new StoredSecretDecoder(new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k2')])), StoredSecretDecoder::ON_FAILURE_NULL, $logger);

        self::assertNull($decoder->secret($sealed));
        $logs = $logger->cleanLogs();
        self::assertCount(1, $logs);
        self::assertSame('warning', $logs[0][0]);
        self::assertSame(['exception'], array_keys($logs[0][2]));
        self::assertIsString($logs[0][2]['exception']);
        self::assertStringNotContainsString('REDACTED-TEST', print_r($logs, true));
    }

    public function testOnDecryptFailureThrowIsHonoured(): void
    {
        $sealed  = (string) (new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k1')])))->encrypt('REDACTED-TEST-dsn|');
        $decoder = new StoredSecretDecoder(new EncryptUtil(new EncryptorRegistry(['default' => new FakeEncryptor('k2')])), StoredSecretDecoder::ON_FAILURE_THROW);

        self::assertNull($decoder->decryptedColumn($sealed), 'the stored state never throws');
        try {
            $decoder->secret($sealed);
            self::fail('Expected a DecryptionFailedException');
        } catch (DecryptionFailedException $e) {
            self::assertStringNotContainsString('REDACTED-TEST', $e->getMessage());
            self::assertStringContainsString('secretValue', $e->getMessage());
        }
    }

    public function testWithoutDoctrineEncryptTheColumnIsThePlaintext(): void
    {
        $decoder = new StoredSecretDecoder();

        self::assertSame('plain', $decoder->secret('plain|'));
        self::assertSame('plain|', $decoder->decryptedColumn('plain|'));
    }
}
