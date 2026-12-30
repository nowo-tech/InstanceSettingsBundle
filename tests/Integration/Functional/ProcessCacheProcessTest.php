<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\InstanceSettingsBundle\Command\InvalidateCacheCommand;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Repository\SettingRowWriterInterface;
use Nowo\InstanceSettingsBundle\Repository\StoredSettingRow;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Support\ProcessCacheKernelFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

use function bin2hex;
use function dirname;
use function fclose;
use function fflush;
use function fgets;
use function fwrite;
use function is_resource;
use function json_encode;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function random_bytes;
use function stream_get_contents;
use function stream_select;
use function stream_set_blocking;
use function trim;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * 1.27 (`process_cache`): the same contract as {@see ProcessCacheTest} with a real second process (proc_open): a worker
 * keeps its snapshot across messages, sees a committed write of this process on its next message, keeps a raw SQL change
 * until max_age, and sees it at once after `nowo:instance-settings:cache:invalidate`.
 */
final class ProcessCacheProcessTest extends TestCase
{
    private string $run;

    private ?InstanceSettingsTestKernel $kernel = null;

    protected function setUp(): void
    {
        $this->run = 'pp_' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir(InstanceSettingsTestKernel::baseDir());
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        (new Filesystem())->remove(InstanceSettingsTestKernel::baseDir());
    }

    public function testARealWorkerProcessFollowsTheGenerationToken(): void
    {
        $kernel = ProcessCacheKernelFactory::create($this->run, 0);
        $kernel->boot();
        $this->kernel = $kernel;
        $doctrine     = $this->container()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $manager = $doctrine->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $writer = $this->container()->get(SettingRowWriterInterface::class);
        self::assertInstanceOf(SettingRowWriterInterface::class, $writer);
        $writer->writeRows([new StoredSettingRow('general', 'site_name', 'Acme', false, null, new DateTimeImmutable())]);

        // A deadline per answer (stream_select, 60 s) and proc_terminate() on timeout bound the child.
        // @phpstan-ignore frankenphp.classic.noUnlimitedIoTimeout (test only, each answer to a command has a deadline)
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/Fixtures/bin/process-cache-worker.php', $this->run, '1'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertTrue(is_resource($process));
        // Never block on the worker's stderr: it is read (non-blocking) only to explain a failure.
        stream_set_blocking($pipes[2], false);
        $ready = trim((string) fgets($pipes[1]));
        self::assertSame('ready', $ready, $ready === 'ready' ? '' : (string) stream_get_contents($pipes[2]));
        $ask = static function (string $command) use ($pipes, $process): string {
            fwrite($pipes[0], $command . "\n");
            fflush($pipes[0]);
            $read   = [$pipes[1]];
            $write  = null;
            $except = null;
            if (stream_select($read, $write, $except, 60) !== 1) {
                proc_terminate($process);
                self::fail('the worker did not answer "' . $command . '": ' . stream_get_contents($pipes[2]));
            }

            return trim((string) fgets($pipes[1]));
        };

        self::assertSame("Acme\t1", $ask('read general.site_name'));
        self::assertSame("Acme\t1", $ask('read general.site_name'), 'kept across messages: 0 SQL');

        $settings = $this->container()->get(InstanceSettings::class);
        self::assertInstanceOf(InstanceSettings::class, $settings);
        $settings->save('general', ['site_name' => 'Saved here']);
        self::assertSame("Saved here\t2", $ask('read general.site_name'), 'the other process reloads once');
        self::assertSame("Saved here\t2", $ask('read general.site_name'));

        $this->rawUpdate('Raw 1');
        self::assertSame("Saved here\t2", $ask('read general.site_name'), 'a raw change is not seen');
        self::assertSame('slept', $ask('sleep 300'));
        self::assertSame("Raw 1\t3", $ask('read general.site_name'), 'until max_age');

        $this->rawUpdate('Raw 2');
        $tester = new CommandTester((new Application($kernel))->find(InvalidateCacheCommand::NAME));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("Raw 2\t4", $ask('read general.site_name'), 'or at once after the command');

        fwrite($pipes[0], "quit\n");
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process));
    }

    private function rawUpdate(string $value): void
    {
        $connection = $this->container()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        self::assertSame(1, $connection->executeStatement('UPDATE ' . SettingValue::TABLE . " SET value = ? WHERE section = 'general' AND name = 'site_name'", [json_encode($value, JSON_THROW_ON_ERROR)]));
    }

    private function container(): ContainerInterface
    {
        $container = $this->kernel?->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
