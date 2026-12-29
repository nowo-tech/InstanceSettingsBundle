<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Functional;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Nowo\InstanceSettingsBundle\Cache\InstanceSettingsCacheInvalidatorInterface;
use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Cache\SettingsProcessCache;
use Nowo\InstanceSettingsBundle\Cache\SiteBackupRestoreListener;
use Nowo\InstanceSettingsBundle\Command\InvalidateCacheCommand;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Portability\ConfigPortability;
use Nowo\InstanceSettingsBundle\Portability\ImportResult;
use Nowo\InstanceSettingsBundle\Repository\SettingRowWriterInterface;
use Nowo\InstanceSettingsBundle\Repository\SettingValueRepositoryInterface;
use Nowo\InstanceSettingsBundle\Repository\StoredSettingRow;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeSource;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Seed\FallbackSeeder;
use Nowo\InstanceSettingsBundle\Seed\SeedFileSeeder;
use Nowo\InstanceSettingsBundle\Seed\SeedReport;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Settings\SectionSave;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SeedFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SettingsReadProbeController;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Support\ProcessCacheKernelFactory;
use Nowo\InstanceSettingsBundle\Tests\Support\QueryCounter;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingChange;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingUpdater;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\Event;

use function bin2hex;
use function count;
use function gc_collect_cycles;
use function is_string;
use function json_encode;
use function memory_get_usage;
use function print_r;
use function random_bytes;
use function serialize;

use const JSON_THROW_ON_ERROR;

/**
 * 1.27 (`process_cache`): kernels on one SQLite file, one encryption key and one shared filesystem pool, i.e. several
 * processes / servers of one application. Each kernel is a kept-alive worker without services resetter unless said
 * otherwise; units of work are real main requests ({@see SettingsReadProbeController}) and Messenger message cycles.
 */
final class ProcessCacheTest extends TestCase
{
    private const SECRET = 'REDACTED-TEST-process-cache-dsn';

    /** @var list<InstanceSettingsTestKernel> */
    private array $kernels = [];

    private string $run;

    protected function setUp(): void
    {
        $this->run = 'pc_' . bin2hex(random_bytes(4));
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

    public function testDisabledKeepsOneLoadPerUnitOfWork(): void
    {
        $kernel = $this->kernel(['process_cache' => ['enabled' => false]]);
        $this->seed($kernel);
        $counter = $this->counter($kernel);
        $before  = $counter->loads;

        for ($i = 0; $i < 20; ++$i) {
            self::assertSame('Acme', $this->probe($kernel, 'general.site_name'));
            $this->message($kernel, fn (): mixed => $this->settings($kernel)->getString('mailer.from_name'));
        }
        self::assertSame(40, $counter->loads - $before, '1.26 behaviour');
        self::assertFalse($this->container($kernel)->has(SettingsProcessCache::class));
    }

    public function testAKeptAliveWorkerLoadsOnceAndReloadsOnceAfterAWrite(): void
    {
        $kernel  = $this->kernel();
        $counter = $this->counter($kernel);
        $this->seed($kernel);
        $start  = $counter->loads;
        $memory = 0;

        // 2 000 alternating main requests and Messenger message cycles, no services resetter.
        for ($i = 0; $i < 2000; ++$i) {
            if ($i % 2 === 0) {
                self::assertSame('Acme', $this->probe($kernel, 'general.site_name'), 'request #' . $i);
            } else {
                self::assertSame('Mailer', $this->message($kernel, fn (): ?string => $this->settings($kernel)->getString('mailer.from_name')), 'message #' . $i);
            }
            if ($i === 199) {
                gc_collect_cycles();
                $memory = memory_get_usage();
            }
        }
        self::assertSame(1, $counter->loads - $start, 'one load, then 0 SQL per unit');
        gc_collect_cycles();
        self::assertLessThan(4 * 1024 * 1024, memory_get_usage() - $memory, 'memory stays flat over 1 800 units');

        $this->message($kernel, fn (): array => $this->settings($kernel)->save('general', ['site_name' => 'Renamed']));
        for ($i = 0; $i < 100; ++$i) {
            self::assertSame('Renamed', $this->probe($kernel, 'general.site_name'));
        }
        self::assertSame(2, $this->counter($kernel)->loads - $start, 'exactly one reload after the save');
    }

    public function testTheSnapshotSurvivesTheServicesResetter(): void
    {
        $kernel  = $this->kernel(workerNoReset: false);
        $counter = $this->counter($kernel);
        $this->seed($kernel);
        $start = $counter->loads;

        for ($i = 0; $i < 50; ++$i) {
            self::assertSame('Acme', $this->probe($kernel, 'general.site_name'));
        }
        self::assertSame(1, $counter->loads - $start, 'not a kernel.reset service (REQ-RUNTIME-002 exception)');
    }

    public function testAWriteOfAnotherProcessIsSeenOnTheNextUnit(): void
    {
        $a = $this->kernel();
        $b = $this->kernel(createSchema: false);
        $this->seed($a);

        self::assertSame('Acme', $this->probe($b, 'general.site_name'));
        $this->message($a, fn (): array => $this->settings($a)->save('general', ['site_name' => 'From A']));
        self::assertSame('From A', $this->probe($b, 'general.site_name'), 'B reloads on its next unit');

        $this->message($a, fn (): array => $this->settings($a)->save('mailer', ['dsn' => self::SECRET]));
        self::assertSame(self::SECRET, $this->probe($b, null, 'mailer.dsn'), 'a secret written by A, decrypted by B');
    }

    public function testAMultiSectionSaveIsSeenForEverySectionByAnotherProcess(): void
    {
        // 1.28: one unit writes two sections; the generation token is deleted once, after the commit, for both.
        $a = $this->kernel();
        $b = $this->kernel(createSchema: false);
        $this->seed($a);
        self::assertSame('Acme', $this->probe($b, 'general.site_name'));
        self::assertSame('Mailer', $this->probe($b, 'mailer.from_name'));

        $this->message($a, fn (): array => $this->settings($a)->saveAll([
            new SectionSave('general', ['site_name' => 'Both A']),
            new SectionSave('mailer', ['from_name' => 'Both B']),
        ]));

        self::assertSame('Both A', $this->probe($b, 'general.site_name'));
        self::assertSame('Both B', $this->probe($b, 'mailer.from_name'));
        self::assertSame('Both B', $this->probe($a, 'mailer.from_name'), 'the writer\'s own snapshot too');
    }

    public function testARawSqlChangeIsBoundedByMaxAgeOrSeenAfterTheCommand(): void
    {
        $a = $this->kernel();
        $b = $this->kernel(createSchema: false);
        $this->seed($a);
        self::assertSame('Acme', $this->probe($b, 'general.site_name'));

        $this->rawUpdate($a, 'general', 'site_name', 'Raw 1');
        self::assertSame('Acme', $this->probe($b, 'general.site_name'), 'not seen: no invalidation');
        $this->clock($b)->sleep(299);
        self::assertSame('Acme', $this->probe($b, 'general.site_name'));
        $this->clock($b)->sleep(1);
        self::assertSame('Raw 1', $this->probe($b, 'general.site_name'), 'max_age (300 s) reached');

        $this->rawUpdate($a, 'general', 'site_name', 'Raw 2');
        self::assertSame('Raw 1', $this->probe($b, 'general.site_name'));
        $tester = new CommandTester((new Application($a))->find(InvalidateCacheCommand::NAME));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('Raw 2', $this->probe($b, 'general.site_name'), 'fresh at the next unit after the command');

        $this->rawUpdate($a, 'general', 'site_name', 'Raw 3');
        $invalidator = $this->container($a)->get(InstanceSettingsCacheInvalidatorInterface::class);
        self::assertInstanceOf(InstanceSettingsCacheInvalidatorInterface::class, $invalidator);
        $invalidator->invalidate();
        self::assertSame('Raw 3', $this->probe($b, 'general.site_name'), 'the public invalidator');
    }

    public function testAWriteInsideAHostTransactionIsInvalidatedAfterTheCommitOnly(): void
    {
        $a = $this->kernel();
        $b = $this->kernel(createSchema: false);
        $this->seed($a);
        $token = $this->token($a);
        self::assertSame('Acme', $this->probe($b, 'general.site_name'));

        $connection = $this->connection($a);
        $connection->beginTransaction();
        $this->settings($a)->save('general', ['site_name' => 'In transaction']);
        self::assertSame($token, $this->storedToken($a), 'never deleted before the commit');
        self::assertSame('In transaction', $this->settings($a)->getString('general.site_name'), 'the unit reads its own write');
        $connection->commit();
        self::assertNull($this->storedToken($a), 'deleted after the commit');
        self::assertSame('In transaction', $this->probe($b, 'general.site_name'));

        $token = $this->token($a);
        $connection->beginTransaction();
        $this->settings($a)->save('general', ['site_name' => 'Rolled back']);
        $connection->rollBack();
        self::assertSame($token, $this->storedToken($a), 'a rollback deletes nothing');
        self::assertSame('In transaction', $this->settings($a)->getString('general.site_name'));

        // A rolled-back savepoint (DBAL nests with savepoints) inside a committed transaction.
        $connection->beginTransaction();
        $connection->beginTransaction();
        $this->settings($a)->save('general', ['site_name' => 'Savepoint']);
        $connection->rollBack();
        $connection->commit();
        self::assertSame($token, $this->storedToken($a), 'the only write was rolled back with its savepoint');
        self::assertSame('In transaction', $this->probe($b, 'general.site_name'));

        // Nested units: one DEL at the outermost commit.
        $connection->beginTransaction();
        $this->settings($a)->save('general', ['site_name' => 'Nested 1']);
        $this->repository($a)->transactional(fn (): array => $this->settings($a)->save('general', ['footer' => 'Nested 2']));
        self::assertSame($token, $this->storedToken($a));
        $connection->commit();
        self::assertNull($this->storedToken($a));
        self::assertSame('Nested 1', $this->probe($b, 'general.site_name'));
    }

    public function testEveryWritePathInvalidates(): void
    {
        $kernel = $this->kernel(services: ['relay_section' => SeedFixtureSection::class]);
        $this->seed($kernel);
        $settings = $this->settings($kernel);

        $this->assertInvalidatedBy($kernel, static fn (): array => $settings->save('general', ['site_name' => 'Saved']));
        $this->assertInvalidatedBy($kernel, static fn (): array => $settings->saveSince('general', ['footer' => 'Form'], $settings->snapshot('general') ?? throw new LogicException('no snapshot')));
        $writer = $this->container($kernel)->get(SettingRowWriterInterface::class);
        self::assertInstanceOf(SettingRowWriterInterface::class, $writer);
        $this->assertInvalidatedBy($kernel, static fn () => $writer->writeRows([new StoredSettingRow('general', 'footer', 'Row', false, null, new DateTimeImmutable())]));

        $portability = $this->container($kernel)->get(ConfigPortability::class);
        self::assertInstanceOf(ConfigPortability::class, $portability);
        $payload             = $portability->export(['general']);
        $payload['settings'] = ['general' => ['footer' => 'Imported']];
        $this->assertInvalidatedBy($kernel, static fn (): ImportResult => $portability->import($payload));
        self::assertSame('Imported', $this->probe($kernel, 'general.footer'));

        $seeder = $this->container($kernel)->get(SeedFileSeeder::class);
        self::assertInstanceOf(SeedFileSeeder::class, $seeder);
        $this->assertInvalidatedBy($kernel, static fn (): SeedReport => $seeder->seed(['settings' => ['general' => ['homepage' => 'https://seed.example.test']]], $kernel->getProjectDir()));

        $section = $this->container($kernel)->get('relay_section');
        self::assertInstanceOf(SeedFixtureSection::class, $section);
        $section->fallbacks = [SettingFallback::plain('host', 'relay.example.test')];
        $fallbacks          = $this->container($kernel)->get(FallbackSeeder::class);
        self::assertInstanceOf(FallbackSeeder::class, $fallbacks);
        $this->assertInvalidatedBy($kernel, static fn (): SeedReport => $fallbacks->seed(['relay']));
        self::assertSame('relay.example.test', $this->probe($kernel, 'relay.host'));
    }

    public function testRuntimeSettingWritesInvalidateAndTheGenerationIsTheVersionToken(): void
    {
        $kernel  = $this->kernel(['runtime_setting' => ['enabled' => true, 'version_token' => 'generation']], runtime: true);
        $updater = $this->container($kernel)->get(RuntimeSettingUpdater::class);
        self::assertInstanceOf(RuntimeSettingUpdater::class, $updater);
        $source = $this->container($kernel)->get(InstanceSettingsRuntimeSource::class);
        self::assertInstanceOf(InstanceSettingsRuntimeSource::class, $source);

        $token = $this->token($kernel);
        self::assertSame('g:' . $token, $source->namespaceVersion('chat'), 'the generation token, no SQL');
        $counter    = $this->counter($kernel);
        $statements = $counter->statements;
        $source->namespaceVersion('chat');
        self::assertSame($statements, $counter->statements);

        $this->assertInvalidatedBy($kernel, static fn (): RuntimeSettingChange => $updater->set('chat.retention_days', '45', 'cli:test'));
        $this->assertInvalidatedBy($kernel, static fn (): RuntimeSettingChange => $updater->set('chat.webhook_secret', 'REDACTED-TEST-OLD', 'cli:test'));
        $this->assertInvalidatedBy($kernel, static fn (): RuntimeSettingChange => $updater->rotate('chat.webhook_secret', 'REDACTED-TEST-NEW', new DateInterval('PT1H'), 'cli:test'));
        $this->assertInvalidatedBy($kernel, static fn (): RuntimeSettingChange => $updater->unset('chat.retention_days', 'cli:test'));
        self::assertNotSame('g:' . $token, $source->namespaceVersion('chat'));

        $token = $this->token($kernel);
        self::assertSame(0, $updater->purgeExpired());
        self::assertSame($token, $this->storedToken($kernel), 'nothing purged: nothing invalidated');
        $this->clock($kernel)->modify('+1 hour');
        $this->assertInvalidatedBy($kernel, static fn (): int => $updater->purgeExpired());
    }

    public function testTheSectionVersionTokenStaysTheDefault(): void
    {
        $kernel = $this->kernel(['runtime_setting' => ['enabled' => true]], runtime: true);
        $source = $this->container($kernel)->get(InstanceSettingsRuntimeSource::class);
        self::assertInstanceOf(InstanceSettingsRuntimeSource::class, $source);

        self::assertStringStartsNotWith('g:', $source->namespaceVersion('chat'));
    }

    public function testSecretsAreDecryptedPerReadAndNeverHeldInTheClear(): void
    {
        $kernel = $this->kernel();
        $this->seed($kernel);
        $this->message($kernel, fn (): array => $this->settings($kernel)->save('mailer', ['dsn' => self::SECRET]));

        self::assertSame(self::SECRET, $this->probe($kernel, null, 'mailer.dsn'));
        self::assertTrue($this->settings($kernel)->hasSecret('mailer.dsn'));
        $cache = $this->container($kernel)->get(SettingsProcessCache::class);
        self::assertInstanceOf(SettingsProcessCache::class, $cache);
        $held = $cache->held();
        self::assertNotNull($held);
        foreach ([serialize($held), print_r($held, true), json_encode($held, JSON_THROW_ON_ERROR)] as $dump) {
            self::assertStringNotContainsString(self::SECRET, $dump);
        }

        // The secret stored with another key does not decrypt: no secret, like the entity read path.
        $this->connection($kernel)->executeStatement('UPDATE ' . SettingValue::TABLE . " SET secret_value = 'garbage<ENC>' WHERE section = 'mailer' AND name = 'dsn'");
        $this->invalidator($kernel)->invalidate();
        self::assertSame('', $this->probe($kernel, null, 'mailer.dsn'));
        self::assertFalse($this->settings($kernel)->hasSecret('mailer.dsn'));
    }

    public function testTheFormFingerprintsAreTheSameAsWithoutTheCache(): void
    {
        $kernel = $this->kernel();
        $this->seed($kernel);
        $this->message($kernel, fn (): array => $this->settings($kernel)->save('mailer', ['dsn' => self::SECRET, 'from' => 'ops@example.test']));
        $repository = $this->repository($kernel);
        $registry   = $this->container($kernel)->get(SettingsSectionRegistry::class);
        self::assertInstanceOf(SettingsSectionRegistry::class, $registry);
        $plain = new InstanceSettings($repository, $registry, snapshotKey: 'test-secret');

        foreach (['mailer', 'general'] as $section) {
            $cached   = $this->settings($kernel)->snapshot($section);
            $uncached = $plain->snapshot($section);
            self::assertNotNull($cached);
            self::assertNotNull($uncached);
            self::assertSame($uncached->token(), $cached->token(), $section . ': same fingerprints as 1.26');
        }

        // The form round trip still works on the cached snapshot (no false conflict).
        $snapshot = $this->settings($kernel)->snapshot('mailer');
        self::assertNotNull($snapshot);
        self::assertSame(['from_name'], $this->settings($kernel)->saveSince('mailer', ['from_name' => 'Ops', 'dsn' => self::SECRET], $snapshot));
    }

    public function testTheSiteBackupListenerIsRegisteredOnlyWhenSiteBackupIsInstalled(): void
    {
        $kernel = $this->kernel();
        self::assertFalse($this->container($kernel)->has(SiteBackupRestoreListener::class), 'nowo-tech/site-backup-bundle is not installed here');
        $generation = $this->container($kernel)->get(SettingsGeneration::class);
        self::assertInstanceOf(SettingsGeneration::class, $generation);
        self::assertTrue($generation->isEnabled());
    }

    private function assertInvalidatedBy(InstanceSettingsTestKernel $kernel, Closure $write): void
    {
        $token = $this->token($kernel);
        $write();
        self::assertNotSame($token, $this->storedToken($kernel), 'the write deleted the generation token');
    }

    private function token(InstanceSettingsTestKernel $kernel): string
    {
        $generation = $this->container($kernel)->get(SettingsGeneration::class);
        self::assertInstanceOf(SettingsGeneration::class, $generation);
        $token = $generation->current();
        self::assertIsString($token);

        return $token;
    }

    private function storedToken(InstanceSettingsTestKernel $kernel): ?string
    {
        $generation = $this->container($kernel)->get(SettingsGeneration::class);
        self::assertInstanceOf(SettingsGeneration::class, $generation);
        $item = (new FilesystemAdapter('is_process_cache', 0, $this->poolDirectory()))->getItem((string) $generation->key());

        return $item->isHit() && is_string($item->get()) ? $item->get() : null;
    }

    private function seed(InstanceSettingsTestKernel $kernel): void
    {
        $writer = $this->container($kernel)->get(SettingRowWriterInterface::class);
        self::assertInstanceOf(SettingRowWriterInterface::class, $writer);
        $at = new DateTimeImmutable('2026-12-28 10:00:00');
        $writer->writeRows([
            new StoredSettingRow('general', 'site_name', 'Acme', false, null, $at),
            new StoredSettingRow('mailer', 'from_name', 'Mailer', false, null, $at),
        ]);
    }

    private function rawUpdate(InstanceSettingsTestKernel $kernel, string $section, string $name, string $value): void
    {
        self::assertSame(1, $this->connection($kernel)->executeStatement(
            'UPDATE ' . SettingValue::TABLE . ' SET value = ? WHERE section = ? AND name = ?',
            [json_encode($value, JSON_THROW_ON_ERROR), $section, $name],
        ));
    }

    /**
     * A main request of the worker reading one setting.
     */
    private function probe(InstanceSettingsTestKernel $kernel, ?string $key, ?string $secret = null): string
    {
        $request  = Request::create('/t/read', 'GET', $secret === null ? ['key' => $key] : ['secret' => $secret]);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return (string) $response->getContent();
    }

    /**
     * A Messenger message cycle (the worker events by name: symfony/messenger is not a dependency).
     */
    private function message(InstanceSettingsTestKernel $kernel, Closure $handler): mixed
    {
        $dispatcher = $this->container($kernel)->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new Event(), WorkerBoundaryResetListener::MESSENGER_RECEIVED);
        $result = $handler();
        $dispatcher->dispatch(new Event(), WorkerBoundaryResetListener::MESSENGER_HANDLED);

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $services
     */
    private function kernel(array $config = [], bool $createSchema = true, bool $runtime = false, bool $workerNoReset = true, array $services = []): InstanceSettingsTestKernel
    {
        $kernel          = ProcessCacheKernelFactory::create($this->run, count($this->kernels), $config, $runtime, $workerNoReset, $services);
        $this->kernels[] = $kernel;
        $kernel->boot();

        if ($createSchema) {
            $doctrine = $this->container($kernel)->get('doctrine');
            self::assertInstanceOf(ManagerRegistry::class, $doctrine);
            $manager = $doctrine->getManager();
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tool = new SchemaTool($manager);
            $tool->dropDatabase();
            $tool->createSchema($manager->getMetadataFactory()->getAllMetadata());
        }

        return $kernel;
    }

    private function poolDirectory(): string
    {
        return ProcessCacheKernelFactory::poolDirectory($this->run);
    }

    private function container(InstanceSettingsTestKernel $kernel): ContainerInterface
    {
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    private function settings(InstanceSettingsTestKernel $kernel): InstanceSettings
    {
        $settings = $this->container($kernel)->get(InstanceSettings::class);
        self::assertInstanceOf(InstanceSettings::class, $settings);

        return $settings;
    }

    private function repository(InstanceSettingsTestKernel $kernel): SettingValueRepositoryInterface
    {
        $repository = $this->container($kernel)->get(SettingValueRepositoryInterface::class);
        self::assertInstanceOf(SettingValueRepositoryInterface::class, $repository);

        return $repository;
    }

    private function invalidator(InstanceSettingsTestKernel $kernel): InstanceSettingsCacheInvalidatorInterface
    {
        $invalidator = $this->container($kernel)->get(InstanceSettingsCacheInvalidatorInterface::class);
        self::assertInstanceOf(InstanceSettingsCacheInvalidatorInterface::class, $invalidator);

        return $invalidator;
    }

    private function connection(InstanceSettingsTestKernel $kernel): Connection
    {
        $connection = $this->container($kernel)->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function counter(InstanceSettingsTestKernel $kernel): QueryCounter
    {
        $counter = $this->container($kernel)->get(QueryCounter::class);
        self::assertInstanceOf(QueryCounter::class, $counter);

        return $counter;
    }

    private function clock(InstanceSettingsTestKernel $kernel): MockClock
    {
        $clock = $this->container($kernel)->get('test.clock');
        self::assertInstanceOf(MockClock::class, $clock);

        return $clock;
    }
}
