<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Support;

use Nowo\InstanceSettingsBundle\Tests\Fixtures\ChatFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\GeneralFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\MailerFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SettingsReadProbeController;
use Nowo\InstanceSettingsBundle\Tests\Integration\Functional\ProcessCacheTest;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\RuntimeSettingContract\Bridge\Symfony\DependencyInjection\RuntimeSettingsConfiguration;
use Nowo\RuntimeSettingContract\Bridge\Symfony\NowoRuntimeSettingBundle;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingDefinition;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingErrorPolicy;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingSource;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingType;
use Nowo\RuntimeSettingContract\Contract\Validator\IntRange;
use Nowo\RuntimeSettingContract\Contract\Validator\SingleLineString;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function array_replace_recursive;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * 1.27: the kernels of the process cache tests, in this PHP process ({@see ProcessCacheTest})
 * and in real child processes (`tests/Fixtures/bin/process-cache-worker.php`): one SQLite file, one encryption key and
 * one filesystem pool per run, i.e. several processes / servers of one application. Not booted.
 */
final class ProcessCacheKernelFactory
{
    /**
     * @param array<string, mixed> $config nowo_instance_settings configuration (merged over process_cache enabled on the shared pool)
     * @param array<string, string> $services extra public services (id => class)
     * @param string|null $databaseUrl a real database (tests/Database); null = the run's SQLite file
     */
    public static function create(string $run, int $index, array $config = [], bool $runtime = false, bool $workerNoReset = true, array $services = [], ?string $databaseUrl = null): InstanceSettingsTestKernel
    {
        $pool   = self::poolDirectory($run);
        $config = array_replace_recursive(['process_cache' => ['enabled' => true, 'pool' => 'test.shared_pool']], $config);

        return new InstanceSettingsTestKernel(
            $run . '_' . $index,
            static function (ContainerConfigurator $container) use ($pool, $config, $runtime, $services): void {
                $container->extension('nowo_instance_settings', $config);
                $defaults = $container->services()->defaults()->autowire()->autoconfigure();
                $defaults->set(MailerFixtureSection::class);
                $defaults->set(GeneralFixtureSection::class);
                $defaults->set(SettingsReadProbeController::class)->public();
                $defaults->set(QueryCounter::class)->public();
                $defaults->set(QueryCountingMiddleware::class);
                foreach ($services as $id => $class) {
                    $defaults->set($id, $class)->public();
                }
                $defaults->set('test.shared_pool', FilesystemAdapter::class)->args(['is_process_cache', 0, $pool])->public();
                $defaults->set('test.clock', MockClock::class)->args(['2026-12-28 10:00:00', 'UTC'])->public();
                $defaults->alias('clock', 'test.clock')->public();
                if ($runtime) {
                    $container->extension('nowo_runtime_setting', ['cache_pool' => 'test.shared_pool', 'version_ttl' => 0, 'fingerprint_key' => 'test-fingerprint-key-0123456789', 'command' => ['enabled' => true]]);
                    $defaults->alias('nowo_runtime_setting.clock', 'test.clock')->public();
                    $defaults->set(ChatFixtureSection::class);
                    $defaults->set('test.retention_range', IntRange::class)->args([1, 1000]);
                    $defaults->set('test.single_line', SingleLineString::class)->args([128]);
                    $defaults->set('test.definition.retention', RuntimeSettingDefinition::class)
                        ->args(['chat.retention_days', RuntimeSettingType::Int, RuntimeSettingSource::DbThenEnv, RuntimeSettingErrorPolicy::FailClosed, false, service('test.retention_range'), 30])
                        ->tag(RuntimeSettingsConfiguration::DEFINITION_TAG);
                    $defaults->set('test.definition.webhook', RuntimeSettingDefinition::class)
                        ->args(['chat.webhook_secret', RuntimeSettingType::String, RuntimeSettingSource::Db, RuntimeSettingErrorPolicy::FailClosed, true, service('test.single_line')])
                        ->tag(RuntimeSettingsConfiguration::DEFINITION_TAG);
                }
            },
            static function (RoutingConfigurator $routes): void {
                $routes->add('t_read', '/t/read')->controller(SettingsReadProbeController::class);
            },
            [],
            false,
            false,
            $databaseUrl ?? 'sqlite:///' . InstanceSettingsTestKernel::baseDir() . '/' . $run . '.sqlite',
            $run,
            $runtime ? [new NowoRuntimeSettingBundle()] : [],
            $workerNoReset,
        );
    }

    public static function poolDirectory(string $run): string
    {
        return InstanceSettingsTestKernel::baseDir() . '/' . $run . '/pool';
    }
}
