<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\DependencyInjection;

use Nowo\InstanceSettingsBundle\Cache\InstanceSettingsCacheInvalidatorInterface;
use Nowo\InstanceSettingsBundle\Cache\SettingsCacheInvalidationObserver;
use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Cache\SettingsProcessCache;
use Nowo\InstanceSettingsBundle\Cache\SiteBackupRestoreListener;
use Nowo\InstanceSettingsBundle\Command\InvalidateCacheCommand;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\ProcessCachePoolPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\NowoInstanceSettingsExtension;
use Nowo\InstanceSettingsBundle\Doctrine\FileStoreTransactionMiddleware;
use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Repository\DoctrineSettingValueRepository;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeSource;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeWriter;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

use function array_column;
use function array_key_last;
use function array_unique;
use function array_values;

final class ProcessCacheExtensionTest extends TestCase
{
    public function testOffByDefaultWithTheInvalidatorAndCommandAsNoOps(): void
    {
        $container = $this->load([]);

        self::assertNull($container->getParameter(ProcessCachePoolPass::PARAMETER));
        self::assertSame([], $container->getDefinition(SettingsGeneration::class)->getArguments());
        self::assertSame(SettingsGeneration::class, (string) $container->getAlias(InstanceSettingsCacheInvalidatorInterface::class));
        self::assertTrue($container->getAlias(InstanceSettingsCacheInvalidatorInterface::class)->isPublic());
        self::assertSame([['command' => InvalidateCacheCommand::NAME]], $container->getDefinition(InvalidateCacheCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(SettingsProcessCache::class));
        self::assertFalse($container->hasDefinition(SettingsCacheInvalidationObserver::class));
        self::assertFalse($container->hasDefinition(SiteBackupRestoreListener::class));
        self::assertCount(13, $container->getDefinition(InstanceSettings::class)->getArguments() + [12 => null]);
    }

    public function testEnabledWiresTheSnapshotAndTheAfterCommitInvalidation(): void
    {
        $container = $this->load(['process_cache' => ['enabled' => true, 'pool' => 'cache.settings', 'token_ttl' => 600, 'max_age' => 900, 'max_bytes' => 2048]]);

        self::assertSame('cache.settings', $container->getParameter(ProcessCachePoolPass::PARAMETER));
        self::assertSame('cache.settings', (string) $container->getAlias(NowoInstanceSettingsExtension::PROCESS_CACHE_POOL_ID));
        $generation = $container->getDefinition(SettingsGeneration::class);
        self::assertSame(NowoInstanceSettingsExtension::PROCESS_CACHE_POOL_ID, (string) $generation->getArgument(0));
        self::assertSame(600, $generation->getArgument(2));

        $observer = $container->getDefinition(SettingsCacheInvalidationObserver::class);
        self::assertTrue($observer->hasTag('kernel.reset'));
        self::assertSame(WorkerBoundaryResetListener::END_EVENTS, array_column($observer->getTag('kernel.event_listener'), 'event'), 'audit ZRL-L1: flushed at the end of every unit');
        self::assertSame(['onUnitEnd'], array_values(array_unique(array_column($observer->getTag('kernel.event_listener'), 'method'))));
        $middleware = $container->getDefinition(FileStoreTransactionMiddleware::class)->getArguments();
        self::assertEquals(new Reference(SettingsCacheInvalidationObserver::class), $middleware[array_key_last($middleware)]);
        $repository = $container->getDefinition(DoctrineSettingValueRepository::class);
        self::assertNull($repository->getArgument(5));
        self::assertEquals(new Reference(SettingsCacheInvalidationObserver::class), $repository->getArgument(6));

        $cache = $container->getDefinition(SettingsProcessCache::class);
        self::assertFalse($cache->hasTag('kernel.reset'), 'versioned cross-request holder (REQ-RUNTIME-002 exception)');
        self::assertEquals(new Reference(StoredSecretDecoder::class), $cache->getArgument(2));
        self::assertSame(900, $cache->getArgument(3));
        self::assertSame(2048, $cache->getArgument(4));
        $settings = $container->getDefinition(InstanceSettings::class);
        self::assertNull($settings->getArgument(12));
        self::assertEquals(new Reference(SettingsProcessCache::class), $settings->getArgument(13));
    }

    public function testTheFilesystemFileStoreKeepsTheObserverOnTheMiddleware(): void
    {
        $container  = $this->load(['process_cache' => ['enabled' => true], 'files' => ['enabled' => true, 'store' => 'filesystem', 'directory' => '/srv/files']]);
        $middleware = $container->getDefinition(FileStoreTransactionMiddleware::class)->getArguments();

        self::assertCount(4, $middleware);
        self::assertEquals(new Reference(SettingsCacheInvalidationObserver::class), $middleware[3]);
    }

    public function testTheGenerationVersionTokenNeedsTheProcessCache(): void
    {
        $container = $this->load(['process_cache' => ['enabled' => true], 'runtime_setting' => ['enabled' => true, 'version_token' => 'generation']]);
        self::assertEquals(new Reference(SettingsGeneration::class), $container->getDefinition(InstanceSettingsRuntimeSource::class)->getArgument(4));
        self::assertEquals(new Reference(SettingsCacheInvalidationObserver::class), $container->getDefinition(InstanceSettingsRuntimeWriter::class)->getArgument(8));

        $section = $this->load(['process_cache' => ['enabled' => true], 'runtime_setting' => ['enabled' => true]]);
        self::assertCount(4, $section->getDefinition(InstanceSettingsRuntimeSource::class)->getArguments());

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('version_token: generation needs process_cache.enabled');
        $this->load(['runtime_setting' => ['enabled' => true, 'version_token' => 'generation']]);
    }

    public function testTheSiteBackupListenerNeedsTheCacheAndSiteBackup(): void
    {
        foreach ([[false, true], [true, false], [false, false]] as [$enabled, $installed]) {
            $container = new ContainerBuilder();
            NowoInstanceSettingsExtension::registerSiteBackupRestoreListener($container, $enabled, $installed);
            self::assertFalse($container->hasDefinition(SiteBackupRestoreListener::class));
        }

        $container = new ContainerBuilder();
        NowoInstanceSettingsExtension::registerSiteBackupRestoreListener($container, true, true);
        $listener = $container->getDefinition(SiteBackupRestoreListener::class);
        self::assertEquals(new Reference(InstanceSettingsCacheInvalidatorInterface::class), $listener->getArgument(0));
        self::assertSame([
            ['event' => SiteBackupRestoreListener::RESTORE_COMPLETED, 'method' => 'onRestoreEnded'],
            ['event' => SiteBackupRestoreListener::RESTORE_FAILED, 'method' => 'onRestoreEnded'],
        ], $listener->getTag('kernel.event_listener'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new NowoInstanceSettingsExtension())->load([['web_ui' => ['enabled' => false]] + $config], $container);

        return $container;
    }
}
