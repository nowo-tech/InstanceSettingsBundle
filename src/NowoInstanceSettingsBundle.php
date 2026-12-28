<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\BrandBridgePass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\EntityManagerMappingPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\ExpiryNoticeChannelPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\FileStoreMiddlewarePass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\FileSupportPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\ProcessCachePoolPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\RuntimeSettingPortsPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\SecretEncryptionPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\SettingsSectionPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\SettingsTesterPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\TwigPathsPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\UnauthenticatedAccessPass;
use Nowo\InstanceSettingsBundle\DependencyInjection\NowoInstanceSettingsExtension;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Runtime instance settings for Symfony apps: one settings store split into tagged sections, encrypted secret fields,
 * admin forms and import / export (portability).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class NowoInstanceSettingsBundle extends Bundle
{
    /** Translation domain of the bundle UI copy (REQ-I18N-003) and Twig namespace (REQ-TWIG-002). */
    public const TRANSLATION_DOMAIN = 'NowoInstanceSettingsBundle';

    /** FormKit profile (`nowo_form_kit.profiles.instance_settings`) of every bundle form type (REQ-TWIG-005 rule 11). */
    public const FORM_KIT_PROFILE = 'instance_settings';

    /** Service tag of the settings sections ({@see Section\SettingsSectionInterface}). */
    public const SECTION_TAG = 'nowo_instance_settings.section';

    /** Service tag of the section testers (1.18, {@see SectionTest\SettingsSectionTesterInterface}, set by {@see Attribute\AsSettingsTester}). */
    public const TESTER_TAG = 'nowo_instance_settings.tester';

    /** Service tag of the portability providers ({@see Portability\PortabilityProviderInterface}). */
    public const PORTABILITY_PROVIDER_TAG = 'nowo_instance_settings.portability_provider';

    /** Tag of the expiry notifier channels (1.21; autoconfigured from Expiry\Notify\ExpiryNoticeChannelInterface). */
    public const EXPIRY_CHANNEL_TAG = 'nowo_instance_settings.expiry_channel';

    /**
     * Registers the compiler passes: Twig paths, CSRF and encryption fail-closed guards, demo-only unauthenticated access, the brand bridge, section tags.
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new TwigPathsPass());
        $container->addCompilerPass(new CsrfProtectionPass());
        $container->addCompilerPass(new UnauthenticatedAccessPass());
        $container->addCompilerPass(new SecretEncryptionPass());
        $container->addCompilerPass(new FileSupportPass());
        // 1.21: the expiry notifier needs at least one channel (built-in or the host's).
        $container->addCompilerPass(new ExpiryNoticeChannelPass());
        // 1.5 brand bridge: takes UiKit's appearance provider over when the host set none (either pass order).
        $container->addCompilerPass(new BrandBridgePass());
        // Before the tagged iterators are resolved (PassConfig::TYPE_BEFORE_OPTIMIZATION, priority 10).
        $container->addCompilerPass(new SettingsSectionPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        // 1.18: the section testers (service locator + the test route), before the service locators are resolved.
        $container->addCompilerPass(new SettingsTesterPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        // Before DoctrineBundle's MiddlewaresPass (priority 0): the middleware follows the bundle's connection only.
        $container->addCompilerPass(new FileStoreMiddlewarePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        // 1.11 (rule 6): with doctrine.entity_manager, the entities are mapped on that manager (not prepended to the
        // default one) and removed from every other manager's chain (auto_mapping), after the mapping passes. An
        // unknown manager fails first, with the option's name in the message.
        $container->addCompilerPass(new EntityManagerMappingPass(true), PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            [EntityManagerMappingPass::ENTITY_NAMESPACE],
            [__DIR__ . '/Entity'],
            [FileStoreMiddlewarePass::ENTITY_MANAGER_PARAMETER],
            NowoInstanceSettingsExtension::DEDICATED_MAPPING_PARAMETER,
        ));
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            [EntityManagerMappingPass::FILE_ENTITY_NAMESPACE],
            [__DIR__ . '/FileEntity'],
            [FileStoreMiddlewarePass::ENTITY_MANAGER_PARAMETER],
            NowoInstanceSettingsExtension::DEDICATED_FILES_MAPPING_PARAMETER,
        ));
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            [EntityManagerMappingPass::EXPIRY_ENTITY_NAMESPACE],
            [__DIR__ . '/ExpiryEntity'],
            [FileStoreMiddlewarePass::ENTITY_MANAGER_PARAMETER],
            NowoInstanceSettingsExtension::DEDICATED_EXPIRY_MAPPING_PARAMETER,
        ));
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            [EntityManagerMappingPass::RUNTIME_ENTITY_NAMESPACE],
            [__DIR__ . '/RuntimeEntity'],
            [FileStoreMiddlewarePass::ENTITY_MANAGER_PARAMETER],
            NowoInstanceSettingsExtension::DEDICATED_RUNTIME_MAPPING_PARAMETER,
        ));
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            [EntityManagerMappingPass::NOTICE_ENTITY_NAMESPACE],
            [__DIR__ . '/ExpiryNoticeEntity'],
            [FileStoreMiddlewarePass::ENTITY_MANAGER_PARAMETER],
            NowoInstanceSettingsExtension::DEDICATED_NOTICE_MAPPING_PARAMETER,
        ));
        // 1.20: runtime-setting-contract ports bound to the instance settings only when nothing else is (before the
        // contract's default-ports pass), and the admin validation of the registered settings.
        $container->addCompilerPass(new RuntimeSettingPortsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, RuntimeSettingPortsPass::PRIORITY);
        // 1.27: the process_cache pool exists (and a local-only pool is reported), before CachePoolPass (priority 32).
        $container->addCompilerPass(new ProcessCachePoolPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, ProcessCachePoolPass::PRIORITY);
        $container->addCompilerPass(new EntityManagerMappingPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
    }

    /**
     * The extension alias is `nowo_instance_settings` (not the default derived from the class name).
     */
    public function getContainerExtension(): ?ExtensionInterface
    {
        if ($this->extension === null) {
            // @igor-ignore - Boot-time Symfony Bundle extension cache (not request state).
            $this->extension = new NowoInstanceSettingsExtension();
        }

        return $this->extension instanceof ExtensionInterface ? $this->extension : null;
    }
}
