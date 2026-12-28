<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use LogicException;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Repository\DoctrineSettingValueRepository;
use Nowo\InstanceSettingsBundle\Repository\SettingValueRepositoryInterface;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

use function bin2hex;
use function random_bytes;

/**
 * Real Doctrine storage: one query for every read of a request, refreshed rows (worker-safe), transactions, closed
 * entity manager recovery, prefixed table.
 */
final class DoctrineSettingValueRepositoryTest extends KernelTestCase
{
    public function testStorageAndPrefix(): void
    {
        $kernel    = $this->bootKernel(['doctrine' => ['table_prefix' => 'app_']]);
        $container = $this->container($kernel);
        $settings  = $this->settings($kernel);
        /** @var SettingValueRepositoryInterface $repository */
        $repository = $container->get(SettingValueRepositoryInterface::class);

        $settings->save('mailer', ['from' => 'ops@example.test', 'dsn' => 'smtp://REDACTED-TEST']);
        $settings->save('general', ['page_size' => 30]);

        self::assertCount(3, $repository->findAll());
        self::assertSame(['dsn', 'from'], array_map(static fn (SettingValue $r): string => $r->getName(), $repository->findBySection('mailer')));
        $connection = $this->connection($kernel);
        self::assertSame(3, (int) $connection->fetchOne("SELECT COUNT(*) FROM app_instance_setting_value WHERE section IN ('mailer', 'general')"));

        // Another process changes a row: the next request (reset) sees it.
        $connection->executeStatement("UPDATE app_instance_setting_value SET value = '45' WHERE name = 'page_size'");
        $settings->reset();
        self::assertSame(45, $settings->getInt('general.page_size'));

        self::assertSame('done', $repository->transactional(static fn (): string => 'done'));
    }

    public function testAFailedWriteClosesOnlyTheBundleManager(): void
    {
        $kernel    = $this->bootKernel();
        $container = $this->container($kernel);
        /** @var ManagerRegistry $registry */
        $registry   = $container->get('doctrine');
        $repository = new DoctrineSettingValueRepository($registry);
        $host       = $registry->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $host);

        $row = new SettingValue('mailer', 'from', new DateTimeImmutable());
        $repository->apply([$row->storeValue('a@example.test', new DateTimeImmutable())], []);

        $duplicate = (new SettingValue('mailer', 'from', new DateTimeImmutable()))->storeValue('b@example.test', new DateTimeImmutable());
        try {
            $repository->apply([$duplicate], []);
            self::fail('Expected a unique constraint violation');
        } catch (Throwable) {
            $this->addToAssertionCount(1);
        }
        self::assertTrue($host->isOpen(), 'the application manager is neither flushed nor closed by the bundle');

        // The private manager is replaced: the repository works again, also when the host closed its own manager.
        $host->close();
        self::assertCount(1, $repository->findAll());
        $repository->apply([], $repository->findAll());
        self::assertSame([], $repository->findAll());
        self::assertFalse($host->isOpen(), 'never reset by the bundle');

        $failing = new DoctrineSettingValueRepository($registry);
        try {
            $failing->apply([(new SettingValue('x', 'y', new DateTimeImmutable()))->storeValue(1, new DateTimeImmutable()), (new SettingValue('x', 'y', new DateTimeImmutable()))->storeValue(2, new DateTimeImmutable())], []);
        } catch (Throwable) {
        }
        self::assertSame([], $failing->findBySection('x'));

        // A failing transaction closes the private manager too; the next call gets a fresh one.
        try {
            $failing->transactional(static function () use ($failing): never {
                $failing->apply([(new SettingValue('t', 'x', new DateTimeImmutable()))->storeValue(1, new DateTimeImmutable())], []);
                throw new LogicException('host failure');
            });
        } catch (LogicException $e) {
            self::assertSame('host failure', $e->getMessage());
        }
        self::assertSame([], $failing->findBySection('t'), 'rolled back');
    }

    public function testTheSnapshotIdentityOfAPrimaryReplicaConnectionIsThePrimary(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getParams')->willReturn([
            'driver'  => 'pdo_mysql',
            'primary' => ['dbname' => 'app', 'host' => 'db-primary', 'port' => 3306],
            'replica' => [['dbname' => 'app', 'host' => 'db-replica', 'port' => 3306]],
        ]);
        $metadata = $this->createStub(ClassMetadata::class);
        $metadata->method('getTableName')->willReturn('app_instance_setting_value');
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $manager->method('getClassMetadata')->willReturn($metadata);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($manager);

        self::assertSame('app|db-primary|3306||app_instance_setting_value', (new DoctrineSettingValueRepository($registry))->snapshotIdentity());
    }

    public function testTheSnapshotIsReadOnThePrimaryOfAPrimaryReplicaConnection(): void
    {
        $kernel   = $this->bootKernel();
        $doctrine = $this->container($kernel)->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $host = $doctrine->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $host);
        $metadata = $host->getClassMetadata(SettingValue::class);
        $base     = InstanceSettingsTestKernel::baseDir() . '/replica_' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($base);
        // The replica has no table: a snapshot read there would fail.
        $connection = DriverManager::getConnection([
            'wrapperClass' => PrimaryReadReplicaConnection::class,
            'driver'       => 'pdo_sqlite',
            'primary'      => ['path' => $base . '/primary.sqlite'],
            'replica'      => [['path' => $base . '/replica.sqlite']],
        ]);
        self::assertInstanceOf(PrimaryReadReplicaConnection::class, $connection);
        $connection->ensureConnectedToPrimary();
        foreach ((new SchemaTool($host))->getCreateSchemaSql([$metadata]) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->executeStatement('INSERT INTO ' . $metadata->getTableName() . " (section, name, value, secret_value, updated_at) VALUES ('general', 'site_name', '\"Acme\"', NULL, '2026-12-28 10:00:00')");
        $connection->close();
        self::assertFalse($connection->isConnectedToPrimary());

        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $manager->method('getClassMetadata')->willReturn($metadata);
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($manager);

        $rows = (new DoctrineSettingValueRepository($registry))->loadSnapshotRows();
        self::assertCount(1, $rows);
        self::assertSame('Acme', $rows[0]->value);
        self::assertTrue($connection->isConnectedToPrimary());
        $connection->close();
    }

    public function testNonOrmManagerIsRefused(): void
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->createStub(ObjectManager::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Entity manager "default" is not a Doctrine ORM entity manager that maps');
        (new DoctrineSettingValueRepository($registry))->findAll();
    }
}
