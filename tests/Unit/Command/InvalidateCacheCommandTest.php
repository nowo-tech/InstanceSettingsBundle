<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Command;

use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Command\InvalidateCacheCommand;
use Nowo\InstanceSettingsBundle\Tests\Support\FailingCachePool;
use Nowo\InstanceSettingsBundle\Tests\Support\FakeSnapshotReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class InvalidateCacheCommandTest extends TestCase
{
    public function testDisabledIsANoOp(): void
    {
        $tester = new CommandTester(new InvalidateCacheCommand(new SettingsGeneration()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('process_cache is disabled', $tester->getDisplay());
    }

    public function testDeletesTheToken(): void
    {
        $pool       = new FailingCachePool();
        $generation = new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader());
        $token      = $generation->current();
        $tester     = new CommandTester(new InvalidateCacheCommand($generation));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('invalidated', $tester->getDisplay());
        self::assertSame(1, $pool->deletes);
        self::assertNotSame($token, $generation->current());
    }

    public function testFailsWhenThePoolDoesNotDelete(): void
    {
        $pool         = new FailingCachePool();
        $pool->refuse = true;
        $tester       = new CommandTester(new InvalidateCacheCommand(new SettingsGeneration($pool, static fn (): object => new FakeSnapshotReader())));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('did not delete', $tester->getDisplay());
    }
}
