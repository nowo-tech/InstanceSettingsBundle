<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Repository\DoctrineSettingValueRepository;
use Nowo\InstanceSettingsBundle\Repository\SettingRowWriterInterface;
use Nowo\InstanceSettingsBundle\Repository\StoredSettingRow;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Tests\Database\ProcessCacheDatabaseTest;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Support\ProcessCacheKernelFactory;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingRegistry;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingResolver;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingUpdater;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\EventDispatcher\Event;

use function array_map;
use function bin2hex;
use function count;
use function random_bytes;
use function str_contains;

/**
 * 1.27 (`process_cache`): the DBAL snapshot query and the cross-process invalidation on SQLite
 * ({@see ProcessCacheSnapshotSqliteTest}) and on MySQL / MariaDB / PostgreSQL ({@see ProcessCacheDatabaseTest}).
 */
abstract class ProcessCacheSnapshotScenarios extends TestCase
{
    private const SECRET = 'REDACTED-TEST-snapshot-secret';

    /** Runtime settings with the generation token as version token. */
    protected const GENERATION = ['runtime_setting' => ['enabled' => true, 'version_token' => 'generation']];

    /** @var list<InstanceSettingsTestKernel> */
    private array $kernels = [];

    private string $run;

    abstract protected function databaseUrl(string $run): ?string;

    protected function setUp(): void
    {
        $this->run = 'ps_' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir(InstanceSettingsTestKernel::baseDir());
    }

    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->shutdown();
        }
        $this->kernels = [];
        (new Filesystem())->remove(InstanceSettingsTestKernel::baseDir());
    }

    public function testTheSnapshotQueryReadsTheRowsAsStored(): void
    {
        $kernel = $this->kernel(true);
        $at     = new DateTimeImmutable('2026-12-28 10:11:12');
        $this->writer($kernel)->writeRows([
            new StoredSettingRow('general', 'site_name', 'Ação ✓', false, null, $at),
            new StoredSettingRow('general', 'page_size', 42, false, null, $at),
            new StoredSettingRow('general', 'ratio', 0.25, false, null, $at),
            new StoredSettingRow('general', 'maintenance_lock', true, false, null, $at),
            new StoredSettingRow('mailer', 'dsn', null, true, self::SECRET, $at),
        ]);
        // A section lock sentinel row (reserved section): never part of the snapshot.
        $repository = $this->repository($kernel);
        $repository->transactional(static fn () => $repository->lockSection('general'));

        $rows = $repository->loadSnapshotRows();
        self::assertSame(
            [['general', 'maintenance_lock'], ['general', 'page_size'], ['general', 'ratio'], ['general', 'site_name'], ['mailer', 'dsn']],
            array_map(static fn (CachedSettingRow $row): array => [$row->section, $row->name], $rows),
            'ordered by section and name, reserved sections left out',
        );
        self::assertTrue($rows[0]->value);
        self::assertSame(42, $rows[1]->value);
        self::assertSame(0.25, $rows[2]->value);
        self::assertSame('Ação ✓', $rows[3]->value);
        self::assertNull($rows[3]->storedSecret);
        self::assertSame('2026-12-28 10:11:12', $rows[3]->updatedAt->format('Y-m-d H:i:s'));
        self::assertNull($rows[4]->value);
        $stored = $this->connection($kernel)->fetchOne('SELECT secret_value FROM ' . SettingValue::TABLE . " WHERE section = 'mailer' AND name = 'dsn'");
        self::assertSame($stored, $rows[4]->storedSecret, 'the column as stored');
        self::assertFalse(str_contains((string) $rows[4]->storedSecret, self::SECRET), 'never decrypted');
        $ids = array_map(static fn (CachedSettingRow $row): int => $row->id, $rows);
        self::assertCount(5, $ids);
        self::assertNotContains(0, $ids);

        self::assertFalse($repository->inTransaction());
        $repository->transactional(static fn () => self::assertTrue($repository->inTransaction()));
        self::assertNotSame('', $repository->snapshotIdentity());
        self::assertStringEndsWith('|' . SettingValue::TABLE, $repository->snapshotIdentity());
    }

    public function testAWriteOfOneKernelIsSeenByTheOtherOnItsNextUnit(): void
    {
        $a = $this->kernel(true);
        $b = $this->kernel(false);
        $this->writer($a)->writeRows([new StoredSettingRow('general', 'site_name', 'Acme', false, null, new DateTimeImmutable())]);

        self::assertSame('Acme', $this->read($b, 'general.site_name'));
        $generation = $this->container($a)->get(SettingsGeneration::class);
        self::assertInstanceOf(SettingsGeneration::class, $generation);
        self::assertSame($generation->key(), $this->generation($b)->key(), 'one key for one store');
        $token = $generation->current();

        $connection = $this->connection($a);
        $connection->beginTransaction();
        $this->settings($a)->save('general', ['site_name' => 'Committed']);
        $this->settings($a)->save('mailer', ['dsn' => self::SECRET]);
        self::assertSame($token, $this->generation($b)->current(), 'not invalidated before the commit');
        self::assertSame('Acme', $this->read($b, 'general.site_name'));
        $connection->commit();

        self::assertSame('Committed', $this->read($b, 'general.site_name'));
        self::assertSame(self::SECRET, $this->settings($b)->getSecret('mailer.dsn'));
    }

    /**
     * Audit ZRL-H1 (2): a value written and resolved inside a transaction that then rolls back. With the live generation
     * token as version, the resolver published it in the shared value cache and every process served it.
     */
    public function testARolledBackValueResolvedInsideItsTransactionIsNeverShared(): void
    {
        $a = $this->kernel(true, self::GENERATION, true);
        $b = $this->kernel(false, self::GENERATION, true);
        $this->updater($a)->set('chat.retention_days', '10', 'cli:test');

        $connection = $this->connection($a);
        $connection->beginTransaction();
        $this->settings($a)->save('chat', ['retention_days' => 99]);
        self::assertSame(99, $this->resolve($a), 'the transaction sees its own write');
        $connection->rollBack();

        self::assertSame(10, $this->resolve($b), 'never the rolled-back value');
        self::assertSame(10, $this->resolve($a));
    }

    /**
     * A new unit of work, then the setting through the contract resolver.
     */
    protected function resolve(InstanceSettingsTestKernel $kernel): mixed
    {
        $resolver = $this->container($kernel)->get(RuntimeSettingResolver::class);
        self::assertInstanceOf(RuntimeSettingResolver::class, $resolver);
        $registry = $this->container($kernel)->get('nowo_runtime_setting.registry');
        self::assertInstanceOf(RuntimeSettingRegistry::class, $registry);
        $resolver->clearRuntimeCache();

        return $resolver->get($registry->get('chat.retention_days'));
    }

    protected function updater(InstanceSettingsTestKernel $kernel): RuntimeSettingUpdater
    {
        $updater = $this->container($kernel)->get(RuntimeSettingUpdater::class);
        self::assertInstanceOf(RuntimeSettingUpdater::class, $updater);

        return $updater;
    }

    private function read(InstanceSettingsTestKernel $kernel, string $key): ?string
    {
        $dispatcher = $this->container($kernel)->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new Event(), WorkerBoundaryResetListener::MESSENGER_RECEIVED);
        $value = $this->settings($kernel)->getString($key);
        $dispatcher->dispatch(new Event(), WorkerBoundaryResetListener::MESSENGER_HANDLED);

        return $value;
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function kernel(bool $createSchema, array $config = [], bool $runtime = false): InstanceSettingsTestKernel
    {
        $kernel          = ProcessCacheKernelFactory::create($this->run, count($this->kernels), $config, $runtime, databaseUrl: $this->databaseUrl($this->run));
        $this->kernels[] = $kernel;
        $kernel->boot();
        if ($createSchema) {
            $doctrine = $this->container($kernel)->get('doctrine');
            self::assertInstanceOf(ManagerRegistry::class, $doctrine);
            $manager = $doctrine->getManager();
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tool     = new SchemaTool($manager);
            $metadata = $manager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($metadata);
            $tool->createSchema($metadata);
        }

        return $kernel;
    }

    private function container(InstanceSettingsTestKernel $kernel): ContainerInterface
    {
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    private function generation(InstanceSettingsTestKernel $kernel): SettingsGeneration
    {
        $generation = $this->container($kernel)->get(SettingsGeneration::class);
        self::assertInstanceOf(SettingsGeneration::class, $generation);

        return $generation;
    }

    private function writer(InstanceSettingsTestKernel $kernel): SettingRowWriterInterface
    {
        $writer = $this->container($kernel)->get(SettingRowWriterInterface::class);
        self::assertInstanceOf(SettingRowWriterInterface::class, $writer);

        return $writer;
    }

    private function repository(InstanceSettingsTestKernel $kernel): DoctrineSettingValueRepository
    {
        $repository = $this->container($kernel)->get(DoctrineSettingValueRepository::class);
        self::assertInstanceOf(DoctrineSettingValueRepository::class, $repository);

        return $repository;
    }

    protected function settings(InstanceSettingsTestKernel $kernel): InstanceSettings
    {
        $settings = $this->container($kernel)->get(InstanceSettings::class);
        self::assertInstanceOf(InstanceSettings::class, $settings);

        return $settings;
    }

    protected function connection(InstanceSettingsTestKernel $kernel): Connection
    {
        $connection = $this->container($kernel)->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
