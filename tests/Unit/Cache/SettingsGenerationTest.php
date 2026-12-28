<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Cache;

use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Tests\Support\FailingCachePool;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeSnapshotReader;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use stdClass;

use function hash;

final class SettingsGenerationTest extends TestCase
{
    public function testDisabledIsANoOp(): void
    {
        $generation = new SettingsGeneration();

        self::assertFalse($generation->isEnabled());
        self::assertNull($generation->key());
        self::assertNull($generation->current());
        self::assertTrue($generation->tryInvalidate());
        $generation->invalidate();
    }

    public function testARepositoryWithoutTheSnapshotCapabilityHasNoKey(): void
    {
        $generation = new SettingsGeneration(new FailingCachePool(), static fn (): object => new stdClass());

        self::assertTrue($generation->isEnabled());
        self::assertNull($generation->key());
        self::assertNull($generation->current());
        self::assertTrue($generation->tryInvalidate());
    }

    public function testAMissingTokenIsCreatedSavedAndThenReturned(): void
    {
        $pool       = new FailingCachePool();
        $reader     = new FakeSnapshotReader();
        $generation = new SettingsGeneration($pool, static fn (): object => $reader, 60);

        $key = $generation->key();
        self::assertSame(SettingsGeneration::KEY_PREFIX . hash('xxh128', $reader->identity), $key);
        self::assertFalse($pool->hasItem($key));
        $token = $generation->current();
        self::assertIsString($token);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token, 'random 128-bit hex, never a counter');
        self::assertSame($token, $pool->getItem($key)->get(), 'saved before it is returned');
        self::assertSame($token, $generation->current(), 'a hit');

        $generation->invalidate();
        self::assertFalse($pool->hasItem($key));
        $next = $generation->current();
        self::assertNotSame($token, $next);
    }

    public function testAMalformedStoredTokenIsReplaced(): void
    {
        $pool       = new FailingCachePool();
        $generation = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader());
        $key        = (string) $generation->key();
        $pool->save($pool->getItem($key)->set(42));

        $token = $generation->current();
        self::assertIsString($token);
        self::assertSame($token, $pool->getItem($key)->get());
    }

    public function testTheKeyDependsOnTheStoreIdentity(): void
    {
        $pool  = new FailingCachePool();
        $a     = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader('app_a|db|5432||instance_setting_value'));
        $b     = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader('app_b|db|5432||instance_setting_value'));
        $other = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader('app_a|db|5432||acme_instance_setting_value'));

        self::assertNotSame($a->key(), $b->key(), 'another database');
        self::assertNotSame($a->key(), $other->key(), 'another table prefix');
        self::assertNotSame($a->current(), $b->current());
    }

    public function testAPoolThatThrowsGivesNoTokenAndAWarning(): void
    {
        $pool        = new FailingCachePool();
        $pool->throw = true;
        $logger      = new RecordingLogger();
        $generation  = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader(), 60, $logger);

        self::assertNull($generation->current());
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertSame('RuntimeException', $logger->records[0]['context']['exception']);

        self::assertFalse($generation->tryInvalidate());
        self::assertSame('critical', $logger->records[1]['level']);
        self::assertSame('RuntimeException', $logger->records[1]['context']['exception']);
    }

    public function testAPoolThatRefusesToSaveOrDeleteIsReported(): void
    {
        $pool         = new FailingCachePool();
        $pool->refuse = true;
        $logger       = new RecordingLogger();
        $generation   = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader(), 60, $logger);

        self::assertNull($generation->current());
        self::assertSame('warning', $logger->records[0]['level']);
        $generation->invalidate();
        self::assertSame('critical', $logger->records[1]['level']);
        self::assertNull($logger->records[1]['context']['exception']);
    }
}
