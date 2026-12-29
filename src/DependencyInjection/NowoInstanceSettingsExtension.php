<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\DependencyInjection;

use InvalidArgumentException;
use LogicException;
use Nowo\Brand\Contract\BrandAssetReaderInterface;
use Nowo\Brand\Contract\BrandAssetSlot;
use Nowo\Brand\Contract\BrandProviderInterface;
use Nowo\DoctrineEncryptBundle\Encryptors\EncryptorRegistry;
use Nowo\DoctrineEncryptBundle\Util\EncryptUtil;
use Nowo\InstanceSettingsBundle\Attribute\AsSettingsSection;
use Nowo\InstanceSettingsBundle\Attribute\AsSettingsTester;
use Nowo\InstanceSettingsBundle\Brand\AppearanceSection;
use Nowo\InstanceSettingsBundle\Brand\BrandDefaults;
use Nowo\InstanceSettingsBundle\Brand\BrandErrorIllustrationProvider;
use Nowo\InstanceSettingsBundle\Brand\BrandPalettes;
use Nowo\InstanceSettingsBundle\Brand\BrandSection;
use Nowo\InstanceSettingsBundle\Brand\BrandTwigExtension;
use Nowo\InstanceSettingsBundle\Brand\DefaultAsset;
use Nowo\InstanceSettingsBundle\Brand\InstanceBrandAssetReader;
use Nowo\InstanceSettingsBundle\Brand\InstanceBrandProvider;
use Nowo\InstanceSettingsBundle\Cache\InstanceSettingsCacheInvalidatorInterface;
use Nowo\InstanceSettingsBundle\Cache\SettingsCacheInvalidationObserver;
use Nowo\InstanceSettingsBundle\Cache\SettingsGeneration;
use Nowo\InstanceSettingsBundle\Cache\SettingsProcessCache;
use Nowo\InstanceSettingsBundle\Cache\SiteBackupRestoreListener;
use Nowo\InstanceSettingsBundle\Command\CheckExpiringSecretsCommand;
use Nowo\InstanceSettingsBundle\Command\ExportSettingsCommand;
use Nowo\InstanceSettingsBundle\Command\ImportSettingsCommand;
use Nowo\InstanceSettingsBundle\Command\InvalidateCacheCommand;
use Nowo\InstanceSettingsBundle\Command\PurgeExpiryNoticesCommand;
use Nowo\InstanceSettingsBundle\Command\PurgeFilesCommand;
use Nowo\InstanceSettingsBundle\Command\SeedCommand;
use Nowo\InstanceSettingsBundle\Command\SeedFromFallbacksCommand;
use Nowo\InstanceSettingsBundle\Controller\SettingsController;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\BrandBridgePass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\FileStoreMiddlewarePass;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\ProcessCachePoolPass;
use Nowo\InstanceSettingsBundle\Doctrine\FileStoreTransactionMiddleware;
use Nowo\InstanceSettingsBundle\Doctrine\KeyCollationListener;
use Nowo\InstanceSettingsBundle\Doctrine\SettingsEntityManager;
use Nowo\InstanceSettingsBundle\Doctrine\TablePrefixListener;
use Nowo\InstanceSettingsBundle\Embed\SettingsSectionEmbedder;
use Nowo\InstanceSettingsBundle\Event\AfterCommitEventDispatcher;
use Nowo\InstanceSettingsBundle\Event\SecretExpiryThresholdReachedEvent;
use Nowo\InstanceSettingsBundle\Event\SettingsPendingEventsInterface;
use Nowo\InstanceSettingsBundle\EventListener\InstanceSettingsAccessListener;
use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Expiry\DoctrineSecretExpiryStore;
use Nowo\InstanceSettingsBundle\Expiry\ExpiringSecrets;
use Nowo\InstanceSettingsBundle\Expiry\ExpiringSecretSourceInterface;
use Nowo\InstanceSettingsBundle\Expiry\Notify\DoctrineExpiryNoticeStore;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryNoticeChannelInterface;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryNoticeConfigurationCheck;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryNoticeLinks;
use Nowo\InstanceSettingsBundle\Expiry\Notify\ExpiryNoticeStoreInterface;
use Nowo\InstanceSettingsBundle\Expiry\Notify\MailExpiryNoticeChannel;
use Nowo\InstanceSettingsBundle\Expiry\Notify\NotifyKitExpiryNoticeChannel;
use Nowo\InstanceSettingsBundle\Expiry\Notify\NotifyKitExpiryTypeProvider;
use Nowo\InstanceSettingsBundle\Expiry\Notify\SecretExpiryNotifier;
use Nowo\InstanceSettingsBundle\Expiry\SecretExpiryChecker;
use Nowo\InstanceSettingsBundle\Expiry\SecretExpiryStoreInterface;
use Nowo\InstanceSettingsBundle\File\DoctrineSettingFileStore;
use Nowo\InstanceSettingsBundle\File\FilesystemSettingFileStore;
use Nowo\InstanceSettingsBundle\File\ImageProcessor;
use Nowo\InstanceSettingsBundle\File\PathGuard;
use Nowo\InstanceSettingsBundle\File\SettingFileController;
use Nowo\InstanceSettingsBundle\File\SettingFileStoreInterface;
use Nowo\InstanceSettingsBundle\File\SettingFileUrls;
use Nowo\InstanceSettingsBundle\Form\PortabilityExportType;
use Nowo\InstanceSettingsBundle\Form\PortabilityImportType;
use Nowo\InstanceSettingsBundle\Form\SettingColorType;
use Nowo\InstanceSettingsBundle\Form\SettingImageCrop;
use Nowo\InstanceSettingsBundle\Form\SettingImageType;
use Nowo\InstanceSettingsBundle\Form\SettingsSectionType;
use Nowo\InstanceSettingsBundle\Form\ThemeCardsType;
use Nowo\InstanceSettingsBundle\NowoInstanceSettingsBundle;
use Nowo\InstanceSettingsBundle\Portability\ConfigPortability;
use Nowo\InstanceSettingsBundle\Portability\JsonUploadReader;
use Nowo\InstanceSettingsBundle\Portability\PortabilityProviderInterface;
use Nowo\InstanceSettingsBundle\Repository\DoctrineSettingValueRepository;
use Nowo\InstanceSettingsBundle\Repository\RepositorySettingRowReader;
use Nowo\InstanceSettingsBundle\Repository\RepositorySettingRowWriter;
use Nowo\InstanceSettingsBundle\Repository\SettingRowReaderInterface;
use Nowo\InstanceSettingsBundle\Repository\SettingRowWriterInterface;
use Nowo\InstanceSettingsBundle\Repository\SettingValueRepositoryInterface;
use Nowo\InstanceSettingsBundle\Routing\InstanceSettingsRouteLoader;
use Nowo\InstanceSettingsBundle\Routing\InstanceSettingsRoutes;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeSource;
use Nowo\InstanceSettingsBundle\Runtime\InstanceSettingsRuntimeWriter;
use Nowo\InstanceSettingsBundle\Runtime\RuntimeSettingTables;
use Nowo\InstanceSettingsBundle\Secret\DoctrineEncryptSecretSealer;
use Nowo\InstanceSettingsBundle\Secret\RevealRefusalLog;
use Nowo\InstanceSettingsBundle\Secret\SecretRevealer;
use Nowo\InstanceSettingsBundle\Secret\SecretSealerInterface;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Nowo\InstanceSettingsBundle\Section\HiddenSecrets;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\SectionTest\DoctrineSectionTestStateStorage;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTesterRegistry;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTestRunner;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTestStateStorageInterface;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTestStore;
use Nowo\InstanceSettingsBundle\Security\AccessGuard;
use Nowo\InstanceSettingsBundle\Security\AllowAllInstanceSettingsAccessChecker;
use Nowo\InstanceSettingsBundle\Security\ConfigurableInstanceSettingsAccessChecker;
use Nowo\InstanceSettingsBundle\Security\InstanceSettingsAccessCheckerInterface;
use Nowo\InstanceSettingsBundle\Seed\FallbackSeeder;
use Nowo\InstanceSettingsBundle\Seed\SeedFileSeeder;
use Nowo\InstanceSettingsBundle\Seed\TransactionStateGuard;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\InstanceSettingsBundle\Settings\SettingsMemoObserver;
use Nowo\InstanceSettingsBundle\Settings\ValueNormalizer;
use Nowo\InstanceSettingsBundle\Transaction\InstanceSettingsTransactionRunner;
use Nowo\InstanceSettingsBundle\Transaction\StorageFailureListener;
use Nowo\InstanceSettingsBundle\Twig\InstanceSettingsTwigExtension;
use Nowo\InstanceSettingsBundle\Ui\SectionGroupTabs;
use Nowo\InstanceSettingsBundle\Ui\SectionLayout;
use Nowo\InstanceSettingsBundle\Ui\SectionNavigation;
use Nowo\InstanceSettingsBundle\Ui\SettingsPageFactory;
use Nowo\InstanceSettingsBundle\Ui\SettingsPages;
use Nowo\NotifyKitBundle\Contract\NotifierInterface;
use Nowo\RuntimeSettingContract\Contract\RuntimeValueSourceInterface;
use Nowo\TransactionDoctrine\Symfony\Conflict\ConflictResponsePolicy;
use Nowo\TransactionDoctrine\WriteUnit\CommitLedger;
use Nowo\UiKitBundle\Date\DateFormatterInterface;
use Nowo\UiKitBundle\View\ErrorIllustrationProviderInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Throwable;

use function array_diff;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_values;
use function class_exists;
use function implode;
use function in_array;
use function interface_exists;
use function is_array;
use function is_bool;
use function is_string;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function trim;

/**
 * Loads `nowo_instance_settings`: the settings store, sections registry, fallback seeder, portability, CLI, and (when enabled) the
 * admin UI with its access checker, route loader and FormKit profile.
 */
final class NowoInstanceSettingsExtension extends Extension implements PrependExtensionInterface
{
    /** Doctrine mapping name of the opt-in file entity (`files.enabled: true`). */
    public const FILES_MAPPING = 'NowoInstanceSettingsFiles';

    /** Parameter set by prepend(): whether the file entity mapping was prepended (audit IO-I10). */
    public const FILES_MAPPED_PARAMETER = 'nowo_instance_settings.files.mapped';

    /** Parameter set by prepend() with `doctrine.entity_manager` (1.11): the entities are mapped on that manager only. */
    public const DEDICATED_MAPPING_PARAMETER = 'nowo_instance_settings.doctrine.dedicated_mapping';

    /** Parameter set by prepend() with `doctrine.entity_manager` and the files enabled (1.11): the file entity too. */
    public const DEDICATED_FILES_MAPPING_PARAMETER = 'nowo_instance_settings.doctrine.dedicated_files_mapping';

    /** Doctrine mapping name of the opt-in expiry entity (1.17, `expiring_secrets.enabled: true`). */
    public const EXPIRY_MAPPING = 'NowoInstanceSettingsExpiry';

    /** Parameter set by prepend() (1.17): whether the expiry entity mapping was prepended. */
    public const EXPIRY_MAPPED_PARAMETER = 'nowo_instance_settings.expiring_secrets.mapped';

    /** Parameter set by prepend() with `doctrine.entity_manager` and the expiring secrets enabled (1.17). */
    public const DEDICATED_EXPIRY_MAPPING_PARAMETER = 'nowo_instance_settings.doctrine.dedicated_expiry_mapping';

    /** Doctrine mapping name of the opt-in sent-marker entity (1.21, `expiring_secrets.notify.enabled: true`). */
    public const NOTICE_MAPPING = 'NowoInstanceSettingsExpiryNotice';

    /** Parameter set by prepend() (1.21): whether the sent-marker entity mapping was prepended. */
    public const NOTICE_MAPPED_PARAMETER = 'nowo_instance_settings.expiring_secrets.notify.mapped';

    /** Parameter set by prepend() with `doctrine.entity_manager` and the expiry notifier enabled (1.21). */
    public const DEDICATED_NOTICE_MAPPING_PARAMETER = 'nowo_instance_settings.doctrine.dedicated_notice_mapping';

    /** Doctrine mapping name of the opt-in runtime-setting entities (1.20, `runtime_setting.enabled: true`). */
    public const RUNTIME_MAPPING = 'NowoInstanceSettingsRuntime';

    /** Parameter set by prepend() (1.20): whether the runtime-setting entity mapping was prepended. */
    public const RUNTIME_MAPPED_PARAMETER = 'nowo_instance_settings.runtime_setting.mapped';

    /** Parameter set by prepend() with `doctrine.entity_manager` and the runtime settings enabled (1.20). */
    public const DEDICATED_RUNTIME_MAPPING_PARAMETER = 'nowo_instance_settings.doctrine.dedicated_runtime_mapping';

    /** The commit ledger of the bundle's runner (1.22): outermost commits, read by difference by the conflict answer. */
    public const COMMIT_LEDGER_ID = 'nowo_instance_settings.commit_ledger';

    /** 1.27: alias of the configured `process_cache.pool`. */
    public const PROCESS_CACHE_POOL_ID = 'nowo_instance_settings.process_cache.pool';

    /** Parameter set by load() (1.20): `runtime_setting.enabled`. */
    public const RUNTIME_ENABLED_PARAMETER = 'nowo_instance_settings.runtime_setting.enabled';

    /**
     * @param bool|null $brandContracts whether nowo-tech/brand-contracts is installed (null = detect; tests)
     * @param bool|null $uiKitErrorIllustrations whether UiKit's error illustration SPI (2.47) is installed (null = detect; tests)
     * @param bool|null $mailer whether symfony/mailer is installed (1.21 expiry notifier; null = detect; tests)
     * @param bool|null $notifyKit whether nowo-tech/notify-kit-bundle is installed (1.21 expiry notifier; null = detect; tests)
     */
    public function __construct(
        private readonly ?bool $brandContracts = null,
        private readonly ?bool $uiKitErrorIllustrations = null,
        private readonly ?bool $mailer = null,
        private readonly ?bool $notifyKit = null,
    ) {
    }

    /**
     * `nowo_instance_settings`.
     */
    public function getAlias(): string
    {
        return Configuration::ALIAS;
    }

    /**
     * Prepends the Doctrine mapping of the bundle entity (plus the file entity with `files.enabled: true`) and the
     * FormKit profile of the bundle forms.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('doctrine')) {
            $mappings = [
                'NowoInstanceSettingsBundle' => [
                    'type'      => 'attribute',
                    'dir'       => __DIR__ . '/../Entity',
                    'prefix'    => 'Nowo\InstanceSettingsBundle\Entity',
                    'is_bundle' => false,
                ],
            ];
            // Opt-in (1.4): hosts without image fields keep the 1.3 schema (no file table, no migration diff).
            // brand.enabled (1.5) implies the files: decided here, in this extension's own prepend (audit IO-I10).
            $rawConfigs  = $container->getExtensionConfig(Configuration::ALIAS);
            $filesMapped = self::filesEnabled($rawConfigs);
            // load() compares with this: a flag another extension prepends after this one fails with a clear message.
            $container->setParameter(self::FILES_MAPPED_PARAMETER, $filesMapped);
            // 1.17: the expiry table, opt-in the same way (hosts without expiring secrets keep the 1.16 schema).
            $expiryMapped = self::rawSwitch($rawConfigs, 'expiring_secrets');
            $container->setParameter(self::EXPIRY_MAPPED_PARAMETER, $expiryMapped);
            // 1.20: the runtime-setting tables, opt-in the same way (with it off, migrations:diff stays empty).
            $runtimeMapped = self::rawSwitch($rawConfigs, 'runtime_setting');
            $container->setParameter(self::RUNTIME_MAPPED_PARAMETER, $runtimeMapped);
            // 1.21: the sent-marker table of the expiry notifier, opt-in the same way.
            $noticeMapped = $this->rawNotifySwitch($rawConfigs);
            $container->setParameter(self::NOTICE_MAPPED_PARAMETER, $noticeMapped);
            // 1.11 (rule 6): with doctrine.entity_manager the bundle maps its entities on that manager only, through
            // DoctrineOrmMappingsPass + EntityManagerMappingPass (registered by the bundle class); nothing is
            // prepended to the default manager.
            if (self::rawEntityManager($rawConfigs) !== null) {
                $container->setParameter(self::DEDICATED_MAPPING_PARAMETER, true);
                if ($filesMapped) {
                    $container->setParameter(self::DEDICATED_FILES_MAPPING_PARAMETER, true);
                }
                if ($expiryMapped) {
                    $container->setParameter(self::DEDICATED_EXPIRY_MAPPING_PARAMETER, true);
                }
                if ($runtimeMapped) {
                    $container->setParameter(self::DEDICATED_RUNTIME_MAPPING_PARAMETER, true);
                }
                if ($noticeMapped) {
                    $container->setParameter(self::DEDICATED_NOTICE_MAPPING_PARAMETER, true);
                }
                $this->prependFormKitProfile($container);

                return;
            }
            if ($filesMapped) {
                $mappings[self::FILES_MAPPING] = [
                    'type'      => 'attribute',
                    'dir'       => __DIR__ . '/../FileEntity',
                    'prefix'    => 'Nowo\InstanceSettingsBundle\FileEntity',
                    'is_bundle' => false,
                ];
            }
            if ($expiryMapped) {
                $mappings[self::EXPIRY_MAPPING] = [
                    'type'      => 'attribute',
                    'dir'       => __DIR__ . '/../ExpiryEntity',
                    'prefix'    => 'Nowo\InstanceSettingsBundle\ExpiryEntity',
                    'is_bundle' => false,
                ];
            }
            if ($runtimeMapped) {
                $mappings[self::RUNTIME_MAPPING] = [
                    'type'      => 'attribute',
                    'dir'       => __DIR__ . '/../RuntimeEntity',
                    'prefix'    => 'Nowo\InstanceSettingsBundle\RuntimeEntity',
                    'is_bundle' => false,
                ];
            }
            if ($noticeMapped) {
                $mappings[self::NOTICE_MAPPING] = [
                    'type'      => 'attribute',
                    'dir'       => __DIR__ . '/../ExpiryNoticeEntity',
                    'prefix'    => 'Nowo\InstanceSettingsBundle\ExpiryNoticeEntity',
                    'is_bundle' => false,
                ];
            }
            $container->prependExtensionConfig('doctrine', ['orm' => ['mappings' => $mappings]]);
        }

        $this->prependFormKitProfile($container);
    }

    /**
     * Registers the services from the processed configuration.
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $this->assertLiteralBooleans($config);

        /** @var array{doctrine: array{table_prefix: string, entity_manager: string|null}, attached_sections: array<string, list<string>>, web_ui: array{enabled: bool, path_prefix: string, layout_template: string|null, templates: array<string, string>, hidden_secrets: string, hidden_secrets_notice: bool, unlayered_styles?: bool, section_layout?: string, section_group_parameter?: string, section_icons?: array<string, string>, navigation_hidden?: list<string>, reveal_on_toggle?: bool, reveal_toggle_only?: bool, reveal_in_input?: bool}, security: array{access_roles: list<string>, area_roles: array<string, list<string>>, reveal_roles: list<string>, reveal_rate_limiter: string|null, test_roles?: list<string>|null, test_rate_limiter?: string|null, access_checker: string|null, allow_unauthenticated: bool}, portability: array{web_ui: bool, schema: string, max_upload_bytes: int, sealed_secrets: bool, max_file_bytes: int}, files: array{enabled: bool, path_prefix: string, orphan_retention: int, store: string, directory: string, crop: array{enabled: bool, shape: string|null, quality: float|null, labels: array<string, string>}}, seed: array{file: string|null, base_dir: string}, brand: array{enabled: bool, public_dir: string, fallback_provider: string|null, defaults: array<string, mixed>, extra_images: array<string, array{label: string|null, help: string|null, max_width: int, max_height: int, max_bytes: int, square: bool, default: string|null}>, error_illustrations: array{base: string|null, per_code: bool}}, expiring_secrets: array{enabled: bool, thresholds: list<int>, warning: bool, warning_days: int, timezone: string|null, notify: array{enabled: bool, days: list<int>, roles: list<string>, recipient_provider: string|null, mail_template: string, mail_from: string|null, link_route: string|null, fallback_link_route: string|null, retention_days: int, channels: array{mail: string, notify_kit: string}, notify_kit: array{recipient_type: string, category: string, declare_category: bool}}}, runtime_setting: array{enabled: bool, version_token: string}, process_cache: array{enabled: bool, pool: string, token_ttl: int, max_age: int, max_bytes: int}, conflict_response: array{status: int|null, retry_after: int|null}} $config */
        $webUi       = $config['web_ui']['enabled'];
        $portability = $config['portability'];

        if ($webUi && !$config['security']['allow_unauthenticated'] && !$this->hasSecurityBundle($container)) {
            throw new LogicException('NowoInstanceSettingsBundle: the admin UI requires symfony/security-bundle (or security.allow_unauthenticated: true in dev / demo only).');
        }

        $this->assertPortabilityArea($config);
        $this->assertFilePrefix($config['files']['path_prefix'], $config['web_ui']['path_prefix']);

        $container->setParameter('nowo_instance_settings.doctrine.table_prefix', $config['doctrine']['table_prefix']);
        $this->assertDedicatedMapping($container, $config['doctrine']['entity_manager']);
        $container->setParameter(FileStoreMiddlewarePass::ENTITY_MANAGER_PARAMETER, $config['doctrine']['entity_manager']);
        $container->setParameter('nowo_instance_settings.web_ui.enabled', $webUi);
        $container->setParameter('nowo_instance_settings.web_ui.path_prefix', $config['web_ui']['path_prefix']);
        $container->setParameter('nowo_instance_settings.web_ui.layout_template', $config['web_ui']['layout_template']);
        $container->setParameter('nowo_instance_settings.web_ui.templates', $config['web_ui']['templates']);
        $container->setParameter('nowo_instance_settings.security.allow_unauthenticated', $config['security']['allow_unauthenticated']);
        $container->setParameter('nowo_instance_settings.portability.schema', $portability['schema']);
        $container->setParameter('nowo_instance_settings.files.path_prefix', $config['files']['path_prefix']);
        $container->setParameter('nowo_instance_settings.files.orphan_retention', $config['files']['orphan_retention']);

        $container->registerForAutoconfiguration(SettingsSectionInterface::class)->addTag(NowoInstanceSettingsBundle::SECTION_TAG);
        $container->registerForAutoconfiguration(PortabilityProviderInterface::class)->addTag(NowoInstanceSettingsBundle::PORTABILITY_PROVIDER_TAG);
        $container->registerAttributeForAutoconfiguration(AsSettingsSection::class, static function (ChildDefinition $definition, AsSettingsSection $attribute): void {
            $definition->addTag(NowoInstanceSettingsBundle::SECTION_TAG, ['priority' => $attribute->priority]);
        });
        // 1.18: #[AsSettingsTester(section:, group:)] registers a section tester (SettingsTesterPass collects them).
        $container->registerAttributeForAutoconfiguration(AsSettingsTester::class, static function (ChildDefinition $definition, AsSettingsTester $attribute): void {
            $definition->addTag(NowoInstanceSettingsBundle::TESTER_TAG, ['section' => $attribute->section, 'group' => $attribute->group]);
        });

        // brand.enabled (1.5) implies the files (its image fields need the file table).
        $brandEnabled = $config['brand']['enabled'];
        $filesEnabled = $config['files']['enabled'] || $brandEnabled;
        $container->setParameter('nowo_instance_settings.files.enabled', $filesEnabled);
        $container->setParameter(BrandBridgePass::PARAMETER, $brandEnabled);
        $this->assertFilesMapped($container, $filesEnabled);
        $this->assertLocalPath($container, $config['files']['directory'], 'files.directory');
        $this->assertLocalPath($container, $config['seed']['base_dir'], 'seed.base_dir');
        // 1.17: expiring secrets (opt-in, mapped in prepend() like the files).
        $expiry = $config['expiring_secrets'];
        $this->assertExpiryMapped($container, $expiry['enabled']);
        $this->registerStore($container, $config['doctrine'], $filesEnabled, $config['seed'], self::revealNeedsRateLimiter($config), $expiry['enabled'], $config['attached_sections']);
        $this->registerExpiry($container, $expiry);
        $this->assertNoticeMapped($container, $expiry['notify']['enabled']);
        $this->registerExpiryNotifier($container, $expiry, $config['security']['access_roles'], $webUi);
        $this->registerRuntimeSettings($container, $config['runtime_setting']['enabled']);
        $this->registerConflictResponse($container, $config['conflict_response']);
        if ($filesEnabled && $config['files']['store'] === 'filesystem') {
            $this->assertFilesDirectoryNotPublic($container, $config['files']['directory'], $config['brand']['public_dir']);
        }
        $this->registerFiles($container, $config['doctrine'], $filesEnabled, $config['files'] + ['public_dir' => $config['brand']['public_dir']]);
        // 1.27: after registerFiles (the middleware's observers) and registerRuntimeSettings (the version token).
        $this->registerProcessCache($container, $config['process_cache'], $config['runtime_setting']);
        self::registerSiteBackupRestoreListener($container, $config['process_cache']['enabled'], class_exists(SiteBackupRestoreListener::RESTORE_COMPLETED));
        $this->registerPortability($container, $portability, $filesEnabled, $expiry['enabled']);
        // The access checker / guard also serve kits (their own actions, CLI) when the admin UI is off.
        $this->registerAccess($container, $config['security']);
        $this->registerWebUi($container, $config);
        if ($brandEnabled) {
            $this->registerBrand($container, $config['brand']);
            $this->registerErrorIllustrations($container, $config['brand'], $config['files']['store']);
        }
    }

    /**
     * 1.22 (REQ-RUNTIME-003 rule 6): the conflict answer of the bundle's routes ({@see StorageFailureListener}). Without
     * `conflict_response` options it follows nowo-tech/transaction-doctrine's `conflict_response` when that bundle is
     * registered (one status for the whole application), else 409 with `Retry-After: 1`.
     *
     * @param array{status: int|null, retry_after: int|null} $options
     */
    private function registerConflictResponse(ContainerBuilder $container, array $options): void
    {
        $policy = $options['status'] === null && $options['retry_after'] === null
            ? new Reference(ConflictResponsePolicy::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)
            : new Definition(ConflictResponsePolicy::class, [
                $options['status'] ?? ConflictResponsePolicy::STATUS_CONFLICT,
                $options['retry_after'] ?? ConflictResponsePolicy::DEFAULT_RETRY_AFTER,
            ]);
        $container->setDefinition(StorageFailureListener::class, (new Definition(StorageFailureListener::class, [
            $policy,
            new Reference(self::COMMIT_LEDGER_ID),
        ]))
            ->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onRequest', 'priority' => StorageFailureListener::REQUEST_PRIORITY])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::EXCEPTION, 'method' => 'onException', 'priority' => StorageFailureListener::PRIORITY]));
    }

    /**
     * 1.13 (Beacon 1.147): the UiKit error illustration provider over the uploaded brand extra images, registered with
     * UiKit's SPI (2.47). With `files.store: filesystem` it reads the filesystem store directly (an error page needs no
     * database there); 1.26 (Beacon spec 298) with any other store it reads through the settings, like every other
     * brand image, and answers null (UiKit's map) when the store fails. The host points
     * `nowo_ui_kit.error_pages.illustration_provider` at {@see BrandErrorIllustrationProvider::SERVICE_ID}.
     *
     * @param array{extra_images: array<string, mixed>, error_illustrations?: array{base: string|null, per_code: bool}} $brand
     */
    private function registerErrorIllustrations(ContainerBuilder $container, array $brand, string $store): void
    {
        $options = $brand['error_illustrations'] ?? ['base' => null, 'per_code' => true];
        if ($options['base'] !== null && !array_key_exists($options['base'], $brand['extra_images'])) {
            throw new InvalidConfigurationException(sprintf('nowo_instance_settings.brand.error_illustrations.base must be one of the brand.extra_images ids, got "%s".', $options['base']));
        }
        if (!($this->uiKitErrorIllustrations ?? interface_exists(ErrorIllustrationProviderInterface::class))) {
            return;
        }
        $filesystem = $store === 'filesystem';
        $container->setDefinition(BrandErrorIllustrationProvider::class, new Definition(BrandErrorIllustrationProvider::class, [
            $filesystem ? new Reference(FilesystemSettingFileStore::class) : null,
            new Reference(SettingFileUrls::class),
            $options['per_code'] ? BrandErrorIllustrationProvider::codeFields(array_keys($brand['extra_images'])) : [],
            $options['base'] === null ? null : BrandSection::EXTRA_FIELD_PREFIX . $options['base'],
            $filesystem ? null : new Reference(InstanceSettingsInterface::class),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        $container->setAlias(BrandErrorIllustrationProvider::SERVICE_ID, BrandErrorIllustrationProvider::class)->setPublic(true);
    }

    /**
     * The brand bridge (1.5, spec 220 S3): the `brand` and `appearance` sections, the contract provider and asset
     * reader, `nowo_brand()`. UiKit's appearance provider is re-aliased by {@see BrandBridgePass}.
     *
     * @param array{enabled: bool, public_dir: string, fallback_provider: string|null, preset_picker?: string, defaults: array<string, mixed>, extra_images: array<string, array{label: string|null, help: string|null, max_width: int, max_height: int, max_bytes: int, square: bool, default: string|null}>} $brand
     */
    private function registerBrand(ContainerBuilder $container, array $brand): void
    {
        if (!($this->brandContracts ?? interface_exists(BrandProviderInterface::class))) {
            throw new LogicException('NowoInstanceSettingsBundle: brand.enabled needs nowo-tech/brand-contracts (composer require nowo-tech/brand-contracts).');
        }

        /** @var array{name: string, short_name: string|null, eyebrow: array{text: string|null, key: string|null, domain: string}, wordmark: string|null} $defaults */
        $defaults  = $brand['defaults'];
        $publicDir = (string) $container->getParameterBag()->resolveValue($brand['public_dir']);
        $assets    = [];
        $paths     = [];
        foreach (BrandSection::FIXED_SLOTS as $slot) {
            $paths[$slot] = $brand['defaults'][$slot] ?? null;
        }
        $extras = [];
        foreach ($brand['extra_images'] as $id => $rules) {
            $paths[BrandAssetSlot::extra((string) $id)] = $rules['default'];
            unset($rules['default']);
            $extras[(string) $id] = $rules;
        }
        foreach ($paths as $slot => $path) {
            if (!is_string($path) || $path === '') {
                continue;
            }
            try {
                $assets[$slot] = DefaultAsset::fromFile($slot, $path, $publicDir)->toArray();
            } catch (InvalidArgumentException $e) {
                throw new InvalidConfigurationException('nowo_instance_settings.brand: ' . $e->getMessage(), 0, $e);
            }
            $container->addResource(new FileResource($assets[$slot]['path']));
        }

        $container->setDefinition(BrandDefaults::class, new Definition(BrandDefaults::class, [
            $defaults['name'],
            $defaults['short_name'],
            $defaults['eyebrow']['text'],
            $defaults['eyebrow']['key'],
            $defaults['eyebrow']['domain'],
            $defaults['wordmark'],
            $assets,
            $extras,
        ]));
        $container->setDefinition(BrandPalettes::class, new Definition(BrandPalettes::class, [
            // UiKit's private, never-decorated defaults (2.40); absent while UiKit's appearance is disabled.
            new Reference('nowo_ui_kit.appearance.defaults_provider', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('nowo_ui_kit.appearance.preset_registry', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        $container->setDefinition(InstanceBrandProvider::class, (new Definition(InstanceBrandProvider::class, [
            new Reference(InstanceSettingsInterface::class),
            new Reference(BrandDefaults::class),
            new Reference(BrandPalettes::class),
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true));
        // A host alias of the interface in its own services wins (application definitions are applied after the
        // extensions).
        $container->setAlias(BrandProviderInterface::class, InstanceBrandProvider::class)->setPublic(true);

        $container->setDefinition(InstanceBrandAssetReader::class, new Definition(InstanceBrandAssetReader::class, [
            new Reference(BrandDefaults::class),
            new Reference(SettingFileStoreInterface::class),
        ]));
        $container->setAlias(BrandAssetReaderInterface::class, InstanceBrandAssetReader::class)->setPublic(true);

        $fallbacks = is_string($brand['fallback_provider']) && $brand['fallback_provider'] !== '' ? new Reference($brand['fallback_provider']) : null;
        $container->setDefinition(BrandSection::class, (new Definition(BrandSection::class, [
            new Reference(BrandDefaults::class),
            $fallbacks,
        ]))->addTag(NowoInstanceSettingsBundle::SECTION_TAG));
        $container->setDefinition(AppearanceSection::class, (new Definition(AppearanceSection::class, [
            new Reference(BrandPalettes::class),
            new Reference(InstanceBrandProvider::class),
            $fallbacks,
            ($brand['preset_picker'] ?? Configuration::PRESET_PICKER_SELECT) === Configuration::PRESET_PICKER_CARDS,
        ]))->addTag(NowoInstanceSettingsBundle::SECTION_TAG));

        $container->setDefinition(BrandTwigExtension::class, (new Definition(BrandTwigExtension::class, [
            new Reference(InstanceBrandProvider::class),
        ]))->addTag('twig.extension'));
    }

    /**
     * 1.11: the mapping is decided in prepend() from the raw `doctrine.entity_manager`; a value another extension
     * prepends after this one (or a non-literal one) would leave the entities on the wrong manager.
     */
    private function assertDedicatedMapping(ContainerBuilder $container, ?string $entityManager): void
    {
        if (!$container->hasParameter(self::FILES_MAPPED_PARAMETER)) {
            // prepend() did not run with DoctrineBundle registered: nothing was mapped either way.
            return;
        }
        $dedicated = $container->hasParameter(self::DEDICATED_MAPPING_PARAMETER);
        if ($dedicated !== ($entityManager !== null && trim($entityManager) !== '')) {
            throw new LogicException('NowoInstanceSettingsBundle: doctrine.entity_manager must be a literal manager name set in the host configuration (config/packages/nowo_instance_settings.yaml): the entity mapping is decided before the configuration is processed.');
        }
    }

    /**
     * Audit IO-I10: the file table is mapped in prepend() from the raw configs. If another extension prepends
     * `files.enabled` / `brand.enabled` after that, the store would be registered without its entity: refuse at compile
     * time instead of a Doctrine mapping error on the first image save.
     */
    private function assertFilesMapped(ContainerBuilder $container, bool $filesEnabled): void
    {
        if ($filesEnabled && $container->hasParameter(self::FILES_MAPPED_PARAMETER) && $container->getParameter(self::FILES_MAPPED_PARAMETER) === false) {
            throw new LogicException('NowoInstanceSettingsBundle: files.enabled (or brand.enabled) was set by a configuration prepended after this bundle, so the file table is not mapped. Set it in the host configuration (config/packages/nowo_instance_settings.yaml).');
        }
    }

    /**
     * 1.20: the runtime-setting source and writer (`runtime_setting.enabled`). The contract ports are bound to them by
     * RuntimeSettingPortsPass only when nothing else is; the settings repository bumps the section tokens.
     */
    private function registerRuntimeSettings(ContainerBuilder $container, bool $enabled): void
    {
        $container->setParameter(self::RUNTIME_ENABLED_PARAMETER, $enabled);
        if (!$enabled) {
            return;
        }
        self::assertRuntimeSettingContract(interface_exists(RuntimeValueSourceInterface::class));
        if ($container->hasParameter(self::RUNTIME_MAPPED_PARAMETER) && $container->getParameter(self::RUNTIME_MAPPED_PARAMETER) === false) {
            throw new LogicException('NowoInstanceSettingsBundle: runtime_setting.enabled was set by a configuration prepended after this bundle, so the runtime-setting tables are not mapped. Set it in the host configuration (config/packages/nowo_instance_settings.yaml).');
        }

        $container->setDefinition(RuntimeSettingTables::class, new Definition(RuntimeSettingTables::class, [new Reference(SettingsEntityManager::class)]));
        $container->getDefinition(DoctrineSettingValueRepository::class)->setArgument(5, new Reference(RuntimeSettingTables::class));
        $container->setDefinition(InstanceSettingsRuntimeSource::class, new Definition(InstanceSettingsRuntimeSource::class, [
            new Reference(RuntimeSettingTables::class),
            new Reference(EncryptUtil::UTIL_NAME),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        $container->setDefinition(InstanceSettingsRuntimeWriter::class, new Definition(InstanceSettingsRuntimeWriter::class, [
            new Reference(SettingValueRepositoryInterface::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(SettingsSectionRegistry::class),
            new Reference(RuntimeSettingTables::class),
            new Reference(InstanceSettingsRuntimeSource::class),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            // Audit QZ-L-3: a runtime write of an expiring secret keeps its date.
            new Reference(SecretExpiryStoreInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
    }

    /**
     * 1.27: the process-level settings snapshot (`process_cache`, opt-in). The generation service, the public invalidator
     * alias and `nowo:instance-settings:cache:invalidate` always exist (no-ops while disabled); the snapshot, the
     * after-commit invalidation and the `generation` version token only when enabled. The snapshot holder is a
     * versioned cross-request cache (REQ-RUNTIME-002 exception, owner OK 2026-12-28): not tagged `kernel.reset` and not
     * reset at the unit-of-work boundaries.
     *
     * @param array{enabled: bool, pool: string, token_ttl: int, max_age: int, max_bytes: int} $cache
     * @param array{enabled: bool, version_token: string} $runtime
     */
    private function registerProcessCache(ContainerBuilder $container, array $cache, array $runtime): void
    {
        $enabled = $cache['enabled'];
        if ($runtime['enabled'] && $runtime['version_token'] === 'generation' && !$enabled) {
            throw new InvalidConfigurationException('nowo_instance_settings.runtime_setting.version_token: generation needs process_cache.enabled: true.');
        }
        $container->setParameter(ProcessCachePoolPass::PARAMETER, $enabled ? $cache['pool'] : null);
        $container->setDefinition(SettingsGeneration::class, new Definition(SettingsGeneration::class, $enabled ? [
            new Reference(self::PROCESS_CACHE_POOL_ID),
            new ServiceClosureArgument(new Reference(SettingValueRepositoryInterface::class)),
            $cache['token_ttl'],
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ] : []));
        $container->setAlias(InstanceSettingsCacheInvalidatorInterface::class, SettingsGeneration::class)->setPublic(true);
        $container->setDefinition(InvalidateCacheCommand::class, (new Definition(InvalidateCacheCommand::class, [new Reference(SettingsGeneration::class)]))
            ->addTag('console.command', ['command' => InvalidateCacheCommand::NAME]));
        if (!$enabled) {
            return;
        }

        $container->setAlias(self::PROCESS_CACHE_POOL_ID, $cache['pool']);
        // Told by the middleware about the real transactions: the token is deleted after the outermost commit.
        $observer = (new Definition(SettingsCacheInvalidationObserver::class, [
            new Reference(SettingsGeneration::class),
            new ServiceClosureArgument(new Reference(SettingsProcessCache::class, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE)),
        ]))->addTag('kernel.reset', ['method' => 'reset']);
        // Audit ZRL-L1: the end of every unit flushes an untracked write, also where kernel.reset never runs.
        foreach (WorkerBoundaryResetListener::END_EVENTS as $event) {
            $observer->addTag('kernel.event_listener', ['event' => $event, 'method' => 'onUnitEnd', 'priority' => WorkerBoundaryResetListener::END_PRIORITY]);
        }
        $container->setDefinition(SettingsCacheInvalidationObserver::class, $observer);
        $container->getDefinition(FileStoreTransactionMiddleware::class)->addArgument(new Reference(SettingsCacheInvalidationObserver::class));
        self::setTrailingArgument($container->getDefinition(DoctrineSettingValueRepository::class), 6, new Reference(SettingsCacheInvalidationObserver::class));
        // The on_decrypt_failure policy (argument 1) is copied from DoctrineEncrypt by ProcessCachePoolPass.
        $container->setDefinition(StoredSecretDecoder::class, new Definition(StoredSecretDecoder::class, [
            new Reference(EncryptUtil::UTIL_NAME, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            StoredSecretDecoder::ON_FAILURE_KEEP,
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        // Not tagged kernel.reset, not in WorkerBoundaryResetListener (versioned cross-request holder).
        $container->setDefinition(SettingsProcessCache::class, new Definition(SettingsProcessCache::class, [
            new Reference(SettingsGeneration::class),
            new Reference(SettingsCacheInvalidationObserver::class),
            new Reference(StoredSecretDecoder::class),
            $cache['max_age'],
            $cache['max_bytes'],
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        // Index 12 (the runtime-setting guard) may be set later by RuntimeSettingPortsPass.
        self::setTrailingArgument($container->getDefinition(InstanceSettings::class), 13, new Reference(SettingsProcessCache::class));

        if ($runtime['enabled'] && $runtime['version_token'] === 'generation') {
            $container->getDefinition(InstanceSettingsRuntimeSource::class)->setArgument(4, new Reference(SettingsGeneration::class));
            $container->getDefinition(InstanceSettingsRuntimeWriter::class)->setArgument(8, new Reference(SettingsCacheInvalidationObserver::class));
        }
    }

    /**
     * Sets an optional trailing constructor argument; the unset optional ones before it get null.
     */
    private static function setTrailingArgument(Definition $definition, int $index, Reference $value): void
    {
        for ($i = 0; $i < $index; ++$i) {
            if (!array_key_exists($i, $definition->getArguments())) {
                $definition->setArgument($i, null);
            }
        }
        $definition->setArgument($index, $value);
    }

    /**
     * 1.27: with `process_cache` enabled and nowo-tech/site-backup-bundle installed, a restore run through SiteBackup
     * (its panel or its command) invalidates the settings snapshots of every process.
     *
     * @internal
     */
    public static function registerSiteBackupRestoreListener(ContainerBuilder $container, bool $enabled, bool $siteBackupInstalled): void
    {
        if (!$enabled || !$siteBackupInstalled) {
            return;
        }
        $container->setDefinition(SiteBackupRestoreListener::class, (new Definition(SiteBackupRestoreListener::class, [new Reference(InstanceSettingsCacheInvalidatorInterface::class)]))
            ->addTag('kernel.event_listener', ['event' => SiteBackupRestoreListener::RESTORE_COMPLETED, 'method' => 'onRestoreEnded'])
            ->addTag('kernel.event_listener', ['event' => SiteBackupRestoreListener::RESTORE_FAILED, 'method' => 'onRestoreEnded']));
    }

    /**
     * 1.20: `runtime_setting.enabled` needs nowo-tech/runtime-setting-contract (a `suggest` of the bundle).
     *
     * @internal
     */
    public static function assertRuntimeSettingContract(bool $installed): void
    {
        if (!$installed) {
            throw new LogicException('NowoInstanceSettingsBundle: runtime_setting.enabled needs nowo-tech/runtime-setting-contract (composer require nowo-tech/runtime-setting-contract).');
        }
    }

    private function assertExpiryMapped(ContainerBuilder $container, bool $enabled): void
    {
        if ($enabled && $container->hasParameter(self::EXPIRY_MAPPED_PARAMETER) && $container->getParameter(self::EXPIRY_MAPPED_PARAMETER) === false) {
            throw new LogicException('NowoInstanceSettingsBundle: expiring_secrets.enabled was set by a configuration prepended after this bundle, so the expiry table is not mapped. Set it in the host configuration (config/packages/nowo_instance_settings.yaml).');
        }
    }

    /**
     * Expiring secrets (1.17): the store, the read port, the checker and its command, only with
     * `expiring_secrets.enabled: true` (the expiry table is mapped only then).
     *
     * @param array{enabled: bool, thresholds: list<int>, warning: bool, warning_days: int, timezone: string|null} $expiry
     */
    private function registerExpiry(ContainerBuilder $container, array $expiry): void
    {
        $container->setParameter('nowo_instance_settings.expiring_secrets.enabled', $expiry['enabled']);
        if (!$expiry['enabled']) {
            return;
        }

        $container->setDefinition(DoctrineSecretExpiryStore::class, new Definition(DoctrineSecretExpiryStore::class, [
            new Reference(SettingsEntityManager::class),
        ]));
        $container->setAlias(SecretExpiryStoreInterface::class, DoctrineSecretExpiryStore::class)->setPublic(true);

        $container->setDefinition(ExpiringSecrets::class, (new Definition(ExpiringSecrets::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(SecretExpiryStoreInterface::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $expiry['timezone'],
            $expiry['warning'] ? $expiry['warning_days'] : null,
        ]))->setPublic(true));
        $container->setAlias(ExpiringSecretSourceInterface::class, ExpiringSecrets::class)->setPublic(true);

        $container->setDefinition(SecretExpiryChecker::class, (new Definition(SecretExpiryChecker::class, [
            new Reference(ExpiringSecrets::class),
            new Reference(SecretExpiryStoreInterface::class),
            $expiry['thresholds'],
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true));

        $container->setDefinition(CheckExpiringSecretsCommand::class, (new Definition(CheckExpiringSecretsCommand::class, [
            new Reference(SecretExpiryChecker::class),
        ]))->addTag('console.command', ['command' => CheckExpiringSecretsCommand::NAME]));
    }

    /**
     * Fails when `expiring_secrets.notify.enabled` was turned on by a configuration prepended after this extension (the
     * sent-marker table would not be mapped).
     */
    private function assertNoticeMapped(ContainerBuilder $container, bool $enabled): void
    {
        if ($enabled && $container->hasParameter(self::NOTICE_MAPPED_PARAMETER) && $container->getParameter(self::NOTICE_MAPPED_PARAMETER) === false) {
            throw new LogicException('NowoInstanceSettingsBundle: expiring_secrets.notify.enabled was set by a configuration prepended after this bundle, so the sent-marker table is not mapped. Set it in the host configuration (config/packages/nowo_instance_settings.yaml).');
        }
    }

    /**
     * The default expiry notifier (1.21, KIT-88), only with `expiring_secrets.notify.enabled: true`: the sent-marker
     * store, the links, the mail channel (MailKit / symfony/mailer), the NotifyKit channel and its types, the
     * autoconfiguration of host channels and the listener of {@see SecretExpiryThresholdReachedEvent}.
     *
     * @param array{enabled: bool, thresholds: list<int>, timezone: string|null, notify: array{enabled: bool, days: list<int>, roles: list<string>, recipient_provider: string|null, mail_template: string, mail_from: string|null, link_route: string|null, fallback_link_route: string|null, retention_days: int, channels: array{mail: string, notify_kit: string}, notify_kit: array{recipient_type: string, category: string, declare_category: bool}}} $expiry
     * @param list<string> $accessRoles `security.access_roles` (the default recipients' roles)
     */
    private function registerExpiryNotifier(ContainerBuilder $container, array $expiry, array $accessRoles, bool $webUi): void
    {
        $notify = $expiry['notify'];
        if (!$notify['enabled']) {
            return;
        }
        if (!$expiry['enabled']) {
            throw new LogicException('NowoInstanceSettingsBundle: expiring_secrets.notify.enabled needs expiring_secrets.enabled: true (the reminders are sent for the stored expiry dates).');
        }
        if ($notify['recipient_provider'] === null || trim($notify['recipient_provider']) === '') {
            throw new InvalidConfigurationException('nowo_instance_settings.expiring_secrets.notify.recipient_provider must be the id of a service implementing ExpiryRecipientProviderInterface (the bundle has no user model to find the recipients).');
        }
        $unknown = array_diff($notify['days'], $expiry['thresholds']);
        if ($unknown !== []) {
            throw new InvalidConfigurationException(sprintf('nowo_instance_settings.expiring_secrets.notify.days must be among expiring_secrets.thresholds (%s); %s never fire(s).', implode(', ', $expiry['thresholds']), implode(', ', $unknown)));
        }
        $roles = $notify['roles'] !== [] ? $notify['roles'] : $accessRoles;
        if ($roles === []) {
            throw new InvalidConfigurationException('nowo_instance_settings.expiring_secrets.notify.roles is empty and so is security.access_roles: name the roles whose holders receive the reminders.');
        }
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        $bundles = is_array($bundles) ? $bundles : [];
        $mail    = $this->channelOn($notify['channels']['mail'], $this->mailer ?? interface_exists(MailerInterface::class), isset($bundles['NowoMailKitBundle']), 'mail', 'symfony/mailer');
        $bell    = $this->channelOn($notify['channels']['notify_kit'], ($this->notifyKit ?? interface_exists(NotifierInterface::class)) && isset($bundles['NowoNotifyKitBundle']), true, 'notify_kit', 'nowo-tech/notify-kit-bundle (NowoNotifyKitBundle registered)');
        // Host channels (a bell of its own, SMS, chat): any ExpiryNoticeChannelInterface service. ExpiryNoticeChannelPass
        // fails the build when there is none at all.
        $container->registerForAutoconfiguration(ExpiryNoticeChannelInterface::class)->addTag(NowoInstanceSettingsBundle::EXPIRY_CHANNEL_TAG);
        if ($notify['mail_from'] !== null) {
            try {
                Address::create($notify['mail_from']);
            } catch (Throwable $e) {
                throw new InvalidConfigurationException(sprintf('nowo_instance_settings.expiring_secrets.notify.mail_from must be an e-mail address such as "noreply@example.com" or "App <noreply@example.com>" (%s).', $e::class), $e->getCode(), $e);
            }
        }
        $translator = new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $linkRoute  = $notify['link_route'] ?? ($webUi ? InstanceSettingsRoutes::SECTION : null);

        $container->setDefinition(DoctrineExpiryNoticeStore::class, new Definition(DoctrineExpiryNoticeStore::class, [new Reference(SettingsEntityManager::class)]));
        $container->setAlias(ExpiryNoticeStoreInterface::class, DoctrineExpiryNoticeStore::class)->setPublic(true);
        $container->setDefinition(ExpiryNoticeLinks::class, new Definition(ExpiryNoticeLinks::class, [
            new Reference('router'),
            $linkRoute,
            $notify['fallback_link_route'],
        ]));
        // L3: the routes and the template pair are checked when the cache is built (the routes are unknown before).
        $container->setDefinition(ExpiryNoticeConfigurationCheck::class, (new Definition(ExpiryNoticeConfigurationCheck::class, [
            new Reference('router'),
            new Reference('twig', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            array_values(array_filter([$linkRoute, $notify['fallback_link_route']], static fn (?string $route): bool => $route !== null)),
            $mail ? $notify['mail_template'] : null,
        ]))->setPublic(true)->addTag('kernel.cache_warmer'));
        $container->setDefinition(PurgeExpiryNoticesCommand::class, (new Definition(PurgeExpiryNoticesCommand::class, [
            new Reference(ExpiryNoticeStoreInterface::class),
            $notify['retention_days'],
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $expiry['timezone'],
        ]))->addTag('console.command', ['command' => PurgeExpiryNoticesCommand::NAME]));

        if ($mail) {
            $container->setDefinition(MailExpiryNoticeChannel::class, (new Definition(MailExpiryNoticeChannel::class, [
                new Reference(MailerInterface::class),
                new Reference('twig'),
                new Reference(ExpiryNoticeLinks::class),
                $notify['mail_template'],
                $translator,
                $notify['mail_from'],
            ]))->addTag(NowoInstanceSettingsBundle::EXPIRY_CHANNEL_TAG));
        }
        if ($bell) {
            $container->setDefinition(NotifyKitExpiryNoticeChannel::class, (new Definition(NotifyKitExpiryNoticeChannel::class, [
                new Reference(NotifierInterface::class),
                new Reference(ExpiryNoticeLinks::class),
                $notify['notify_kit']['recipient_type'],
                $translator,
            ]))->addTag(NowoInstanceSettingsBundle::EXPIRY_CHANNEL_TAG));
            $container->setDefinition(NotifyKitExpiryTypeProvider::class, (new Definition(NotifyKitExpiryTypeProvider::class, [
                $notify['notify_kit']['category'],
                $notify['notify_kit']['declare_category'],
            ]))->addTag('nowo_notify_kit.type_provider'));
        }

        $container->setDefinition(SecretExpiryNotifier::class, (new Definition(SecretExpiryNotifier::class, [
            new Reference($notify['recipient_provider']),
            new Reference(ExpiryNoticeStoreInterface::class),
            new TaggedIteratorArgument(NowoInstanceSettingsBundle::EXPIRY_CHANNEL_TAG),
            array_values($notify['days']),
            array_values($roles),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true)->addTag('kernel.event_listener', ['event' => SecretExpiryThresholdReachedEvent::class, 'method' => '__invoke']));
    }

    /**
     * Whether a notifier channel is on: `off` never, `on` when installed (else a clear error), `auto` when installed
     * and its bundle is registered.
     */
    private function channelOn(string $mode, bool $installed, bool $registered, string $channel, string $requirement): bool
    {
        if ($mode === 'off') {
            return false;
        }
        if ($mode === 'on' && !$installed) {
            throw new LogicException(sprintf('NowoInstanceSettingsBundle: expiring_secrets.notify.channels.%s is on but %s is not installed.', $channel, $requirement));
        }

        return $installed && ($mode === 'on' || $registered);
    }

    /**
     * Whether the raw configs enable `expiring_secrets.notify` (1.21): the last literal `enabled` wins, like
     * {@see self::rawSwitch()}.
     *
     * @param array<array<string, mixed>> $configs
     */
    private function rawNotifySwitch(array $configs): bool
    {
        $enabled = false;
        foreach ($configs as $config) {
            $notify = is_array($config['expiring_secrets'] ?? null) ? ($config['expiring_secrets']['notify'] ?? null) : null;
            if (is_array($notify) && array_key_exists('enabled', $notify)) {
                $enabled = $notify['enabled'] === true;
            }
        }

        return $enabled;
    }

    /**
     * Default FormKit profile of the bundle forms: bundle translation domain, no auto help / placeholder keys, no
     * framework classes (the UiKit settings scaffold theme paints the fields through its slots, REQ-UI-003).
     *
     * @return array<string, mixed>
     */
    public static function formKitProfile(): array
    {
        return [
            'alias'              => NowoInstanceSettingsBundle::FORM_KIT_PROFILE,
            'translation_domain' => NowoInstanceSettingsBundle::TRANSLATION_DOMAIN,
            'auto_help'          => false,
            'auto_placeholder'   => false,
            'defaults'           => ['attr' => [], 'row_attr' => []],
            'field_types'        => [],
        ];
    }

    /**
     * Whether the raw `nowo_instance_settings` configs enable the files: the last literal `files.enabled` wins, and a
     * literal `brand.enabled: true` (1.5, the last one wins) enables them too. Read in prepend(), before the
     * configuration is processed: a non-boolean value never enables the mapping, and load() refuses it anyway
     * (literal booleans only).
     *
     * @param array<array<string, mixed>> $configs
     */
    public static function filesEnabled(array $configs): bool
    {
        return self::rawSwitch($configs, 'files') || self::rawSwitch($configs, 'brand');
    }

    /**
     * The last literal, non-empty `doctrine.entity_manager` of the raw configs (null = not set: the default manager).
     *
     * @param array<array<string, mixed>> $configs
     */
    public static function rawEntityManager(array $configs): ?string
    {
        $name = null;
        foreach ($configs as $config) {
            $doctrine = $config['doctrine'] ?? null;
            if (is_array($doctrine) && array_key_exists('entity_manager', $doctrine)) {
                $name = is_string($doctrine['entity_manager']) && trim($doctrine['entity_manager']) !== '' ? trim($doctrine['entity_manager']) : null;
            }
        }

        return $name;
    }

    /**
     * The last literal `<node>.enabled` of the raw configs (false when none is set or it is not a boolean).
     *
     * @param array<array<string, mixed>> $configs
     */
    private static function rawSwitch(array $configs, string $node): bool
    {
        $enabled = false;
        foreach ($configs as $config) {
            $branch = $config[$node] ?? null;
            if (is_array($branch) && array_key_exists('enabled', $branch)) {
                $enabled = $branch['enabled'] === true;
            }
        }

        return $enabled;
    }

    /**
     * @param array{table_prefix: string, entity_manager: string|null} $doctrine
     * @param array{file: string|null, base_dir: string} $seed
     * @param bool $revealNeedsRateLimiter 1.15: a revealable secret field fails closed without a reveal rate limiter
     * @param bool $expiryEnabled 1.17 `expiring_secrets.enabled`
     * @param array<string, list<string>> $attachments 1.28 `attached_sections` (host => attached sections)
     */
    private function registerStore(ContainerBuilder $container, array $doctrine, bool $filesEnabled, array $seed, bool $revealNeedsRateLimiter = false, bool $expiryEnabled = false, array $attachments = []): void
    {
        $container->setDefinition(SettingsSectionRegistry::class, new Definition(SettingsSectionRegistry::class, [
            new TaggedIteratorArgument(NowoInstanceSettingsBundle::SECTION_TAG),
            null,
            $filesEnabled,
            $revealNeedsRateLimiter,
            $expiryEnabled,
            $attachments,
        ]));
        $expiryStore = $expiryEnabled ? new Reference(SecretExpiryStoreInterface::class) : null;

        // 1.11 (rule 6): the bundle's private entity manager on the connection of the manager that maps the entities;
        // shared by the repository and the database file store. Never flushes or resets an application manager.
        $container->setDefinition(SettingsEntityManager::class, (new Definition(SettingsEntityManager::class, [
            new Reference('doctrine'),
            $doctrine['entity_manager'],
        ]))->addTag('kernel.reset', ['method' => 'reset']));

        // 1.19 (Beacon spec 239): the bundle's own runner (one attempt; runRetrying() for the outermost console units),
        // injected by its class: never a runner the application binds to the transaction contract.
        // 1.22 (REQ-RUNTIME-003 rule 6): the runner counts its outermost commits, so a lock conflict after a committed
        // unit of the same request answers CONFLICT_002.
        $container->setDefinition(self::COMMIT_LEDGER_ID, new Definition(CommitLedger::class));
        $container->setDefinition(InstanceSettingsTransactionRunner::class, new Definition(InstanceSettingsTransactionRunner::class, [
            new Reference(SettingsEntityManager::class),
            '$ledger' => new Reference(self::COMMIT_LEDGER_ID),
        ]));
        $container->setAlias(InstanceSettingsTransactionRunner::SERVICE_ID, InstanceSettingsTransactionRunner::class);
        $container->setDefinition(KeyCollationListener::class, (new Definition(KeyCollationListener::class, [
            new Reference('doctrine'),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema']));
        $container->setDefinition(SettingsMemoObserver::class, new Definition(SettingsMemoObserver::class, [
            new ServiceClosureArgument(new Reference(InstanceSettings::class, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE)),
        ]));

        $container->setDefinition(DoctrineSettingValueRepository::class, new Definition(DoctrineSettingValueRepository::class, [
            new Reference('doctrine'),
            $doctrine['entity_manager'],
            new Reference(SettingsEntityManager::class),
            new Reference(SettingsPendingEventsInterface::class),
            new Reference(InstanceSettingsTransactionRunner::class),
        ]));
        $container->setAlias(SettingValueRepositoryInterface::class, DoctrineSettingValueRepository::class);

        $container->setDefinition(TablePrefixListener::class, (new Definition(TablePrefixListener::class, [$doctrine['table_prefix']]))
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']));

        $container->setDefinition(ValueNormalizer::class, new Definition(ValueNormalizer::class, [
            new Reference('validator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));

        // 1.10 (DDD P2): SettingsChangedEvent is dispatched after the outermost commit of the bundle's connection,
        // dropped on rollback; the middleware reports the real transactions (the file store joins it, JG-M1).
        // 1.11.1: committed events are dispatched outside the driver commit, at the next safe point (the private manager's
        // connection reports no transaction): the next event, postFlush, the end of the request / command / message.
        $container->setDefinition(AfterCommitEventDispatcher::class, (new Definition(AfterCommitEventDispatcher::class, [
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new ServiceClosureArgument(new Reference(SettingsEntityManager::class)),
        ]))->addTag('kernel.reset', ['method' => 'reset'])
            ->addTag('doctrine.event_listener', ['event' => 'postFlush']));
        foreach (AfterCommitEventDispatcher::BOUNDARY_EVENTS as $boundary) {
            $container->getDefinition(AfterCommitEventDispatcher::class)
                ->addTag('kernel.event_listener', ['event' => $boundary, 'method' => 'onBoundary', 'priority' => 1024]);
        }
        $container->setAlias(SettingsPendingEventsInterface::class, AfterCommitEventDispatcher::class)->setPublic(true);
        // 1.19: the settings memo is dropped when a transaction or a savepoint rolls back (SettingsMemoObserver).
        $container->setDefinition(FileStoreTransactionMiddleware::class, (new Definition(FileStoreTransactionMiddleware::class, [new Reference(AfterCommitEventDispatcher::class), new Reference(SettingsMemoObserver::class)]))
            ->addTag('doctrine.middleware'));

        // 1.10 (DDD P2): persistence-neutral read view of the stored rows, over whichever repository is aliased.
        $container->setDefinition(RepositorySettingRowReader::class, new Definition(RepositorySettingRowReader::class, [
            new Reference(SettingValueRepositoryInterface::class),
        ]));
        $container->setAlias(SettingRowReaderInterface::class, RepositorySettingRowReader::class)->setPublic(true);
        // 1.11 (rule 3): the DTO write counterpart, over the same repository.
        $container->setDefinition(RepositorySettingRowWriter::class, new Definition(RepositorySettingRowWriter::class, [
            new Reference(SettingValueRepositoryInterface::class),
            // 1.17 (audit L3): a secret written or deleted here loses the date of the previous one.
            $expiryStore,
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            // 1.20: the runtime-setting validation (RuntimeSettingPortsPass, audit QZ-L-2).
            null,
        ]));
        $container->setAlias(SettingRowWriterInterface::class, RepositorySettingRowWriter::class)->setPublic(true);

        $container->setDefinition(InstanceSettings::class, (new Definition(InstanceSettings::class, [
            new Reference(SettingValueRepositoryInterface::class),
            new Reference(SettingsSectionRegistry::class),
            new Reference(ValueNormalizer::class),
            new Reference(AfterCommitEventDispatcher::class),
            new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $filesEnabled ? new Reference(SettingFileStoreInterface::class) : null,
            new Reference(ImageProcessor::class),
            new Reference(SettingFileUrls::class),
            $expiryStore,
            // 1.19: keys the fingerprints of the section form snapshot.
            '%kernel.secret%',
        ]))->addTag('kernel.reset', ['method' => 'reset']));
        $container->setAlias(InstanceSettingsInterface::class, InstanceSettings::class)->setPublic(true);

        // 1.13.1 (REQ-RUNTIME-002): the memo and the private manager are also cleared where kernel.reset does not run
        // (no services resetter, `messenger:consume --no-reset`, long console commands). Uninitialized services are
        // skipped, so no boundary builds them.
        $boundary = (new Definition(WorkerBoundaryResetListener::class, [
            new IteratorArgument([
                new Reference(InstanceSettings::class, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE),
                new Reference(SettingsEntityManager::class, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE),
            ]),
        ]))->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onKernelRequest', 'priority' => WorkerBoundaryResetListener::START_PRIORITY]);
        foreach (WorkerBoundaryResetListener::START_EVENTS as $event) {
            $boundary->addTag('kernel.event_listener', ['event' => $event, 'method' => 'onBoundary', 'priority' => WorkerBoundaryResetListener::START_PRIORITY]);
        }
        foreach (WorkerBoundaryResetListener::END_EVENTS as $event) {
            $boundary->addTag('kernel.event_listener', ['event' => $event, 'method' => 'onBoundary', 'priority' => WorkerBoundaryResetListener::END_PRIORITY]);
        }
        $container->setDefinition(WorkerBoundaryResetListener::class, $boundary);

        $container->setDefinition(TransactionStateGuard::class, new Definition(TransactionStateGuard::class, [
            new Reference('doctrine'),
            $doctrine['entity_manager'],
        ]));

        // Public: host upgrade steps and Doctrine migrations may fetch it from the container.
        $container->setDefinition(FallbackSeeder::class, (new Definition(FallbackSeeder::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(SettingValueRepositoryInterface::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(ValueNormalizer::class),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(TransactionStateGuard::class),
            new Reference(AfterCommitEventDispatcher::class),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $expiryStore,
            new Reference(InstanceSettingsTransactionRunner::class),
            // 1.20: the runtime-setting validation (RuntimeSettingPortsPass, audit QZ-L-2).
            null,
        ]))->setPublic(true));

        $container->setDefinition(SeedFromFallbacksCommand::class, (new Definition(SeedFromFallbacksCommand::class, [
            new Reference(FallbackSeeder::class),
        ]))->addTag('console.command', ['command' => SeedFromFallbacksCommand::NAME]));

        // 1.7 (IS-3): the host seed file. Public: host-side importers call seed() / seedImage().
        $container->setDefinition(SeedFileSeeder::class, (new Definition(SeedFileSeeder::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(SettingValueRepositoryInterface::class),
            new Reference(InstanceSettingsInterface::class),
            $seed['base_dir'],
            $seed['file'],
            $filesEnabled ? new Reference(SettingFileStoreInterface::class) : null,
            new Reference(ImageProcessor::class),
            new Reference(ValueNormalizer::class),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(TransactionStateGuard::class),
            new Reference(AfterCommitEventDispatcher::class),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(InstanceSettingsTransactionRunner::class),
            // 1.20: the runtime-setting validation (RuntimeSettingPortsPass, audit QZ-L-2).
            null,
        ]))->setPublic(true));

        $container->setDefinition(SeedCommand::class, (new Definition(SeedCommand::class, [
            new Reference(SeedFileSeeder::class),
        ]))->addTag('console.command', ['command' => SeedCommand::NAME]));

        $container->setDefinition(InstanceSettingsTwigExtension::class, (new Definition(InstanceSettingsTwigExtension::class, [
            new Reference(InstanceSettingsInterface::class),
        ]))->addTag('twig.extension'));
    }

    /**
     * Image field storage (1.4). The GD pipeline and the URL builder are always registered (stateless, no request work).
     * The database store, the anonymous-capable file controller and the purge command exist only with
     * `files.enabled: true` (the file table is mapped only then); the file route exists only when a section declares an
     * image field, which needs the flag.
     *
     * @param array{table_prefix: string, entity_manager: string|null} $doctrine
     * @param array{enabled: bool, path_prefix: string, orphan_retention: int, store: string, directory: string, public_dir: string} $files
     */
    private function registerFiles(ContainerBuilder $container, array $doctrine, bool $enabled, array $files): void
    {
        $retention = $files['orphan_retention'];
        $container->setDefinition(ImageProcessor::class, new Definition(ImageProcessor::class));
        $container->setDefinition(SettingFileUrls::class, new Definition(SettingFileUrls::class, [
            new Reference('router', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        if (!$enabled) {
            return;
        }

        $container->setDefinition(DoctrineSettingFileStore::class, new Definition(DoctrineSettingFileStore::class, [
            new Reference('doctrine'),
            $doctrine['entity_manager'],
            new Reference(SettingsEntityManager::class),
        ]));
        if ($files['store'] === 'filesystem') {
            // 1.7 (owner decision D-20261109-03): stable files per field in files.directory, no database blob.
            $container->setDefinition(FilesystemSettingFileStore::class, (new Definition(FilesystemSettingFileStore::class, [$files['directory'], ['%kernel.project_dir%/public', $files['public_dir']], new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)]))
                ->addTag('kernel.reset', ['method' => 'reset']));
            // Follows the real transactions (a host transaction around a bundle call) for the file changes (JG-M1).
            $container->getDefinition(FileStoreTransactionMiddleware::class)->setArguments([
                new Reference(FilesystemSettingFileStore::class),
                new Reference(AfterCommitEventDispatcher::class),
                new Reference(SettingsMemoObserver::class),
            ]);
            $container->setAlias(SettingFileStoreInterface::class, FilesystemSettingFileStore::class);
        } else {
            $container->setAlias(SettingFileStoreInterface::class, DoctrineSettingFileStore::class);
        }

        // Not autoconfigured and outside the Controller namespace: the admin access listener never guards it; the
        // controller itself checks the section area of non-public fields.
        $container->setDefinition(SettingFileController::class, (new Definition(SettingFileController::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(SettingFileStoreInterface::class),
            new Reference(AccessGuard::class),
            new Reference(InstanceSettingsInterface::class),
        ]))->setPublic(true)->addTag('controller.service_arguments'));

        $container->setDefinition(PurgeFilesCommand::class, (new Definition(PurgeFilesCommand::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(SettingValueRepositoryInterface::class),
            new Reference(SettingFileStoreInterface::class),
            $retention,
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('console.command', ['command' => PurgeFilesCommand::NAME]));
    }

    /**
     * @param array{web_ui: bool, schema: string, max_upload_bytes: int, sealed_secrets: bool, max_file_bytes: int} $portability
     */
    private function registerPortability(ContainerBuilder $container, array $portability, bool $filesEnabled, bool $expiryEnabled = false): void
    {
        $container->setDefinition(DoctrineEncryptSecretSealer::class, new Definition(DoctrineEncryptSecretSealer::class, [
            new Reference(EncryptUtil::class),
            null,
            new Reference(EncryptorRegistry::class),
        ]));
        $container->setAlias(SecretSealerInterface::class, DoctrineEncryptSecretSealer::class);

        $container->setDefinition(JsonUploadReader::class, new Definition(JsonUploadReader::class, [$portability['max_upload_bytes']]));

        $container->setDefinition(ConfigPortability::class, (new Definition(ConfigPortability::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(SettingValueRepositoryInterface::class),
            new Reference(SecretSealerInterface::class),
            new TaggedIteratorArgument(NowoInstanceSettingsBundle::PORTABILITY_PROVIDER_TAG),
            $portability['schema'],
            $portability['sealed_secrets'],
            new Reference(ValueNormalizer::class),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $filesEnabled ? new Reference(SettingFileStoreInterface::class) : null,
            $portability['max_file_bytes'],
            new Reference(ImageProcessor::class),
            $expiryEnabled ? new Reference(SecretExpiryStoreInterface::class) : null,
            // 1.19 (audit QQ-L-2): the import's audit line follows the outermost commit.
            new Reference(AfterCommitEventDispatcher::class),
        ]))->setPublic(true));

        $container->setDefinition(ExportSettingsCommand::class, (new Definition(ExportSettingsCommand::class, [
            new Reference(ConfigPortability::class),
        ]))->addTag('console.command', ['command' => ExportSettingsCommand::NAME]));

        $container->setDefinition(ImportSettingsCommand::class, (new Definition(ImportSettingsCommand::class, [
            new Reference(ConfigPortability::class),
            new Reference(JsonUploadReader::class),
        ]))->addTag('console.command', ['command' => ImportSettingsCommand::NAME]));
    }

    /**
     * @param array{access_roles: list<string>, area_roles: array<string, list<string>>, reveal_roles: list<string>, reveal_rate_limiter: string|null, test_roles?: list<string>|null, test_rate_limiter?: string|null, access_checker: string|null, allow_unauthenticated: bool} $security
     */
    private function registerAccess(ContainerBuilder $container, array $security): void
    {
        $customId = $security['access_checker'];
        if (is_string($customId) && $customId !== '') {
            $container->setAlias(InstanceSettingsAccessCheckerInterface::class, $customId)->setPublic(true);
        } elseif ($security['allow_unauthenticated']) {
            $container->setDefinition(AllowAllInstanceSettingsAccessChecker::class, new Definition(AllowAllInstanceSettingsAccessChecker::class));
            $container->setAlias(InstanceSettingsAccessCheckerInterface::class, AllowAllInstanceSettingsAccessChecker::class)->setPublic(true);
        } else {
            $areaRoles = [];
            foreach ($security['area_roles'] as $area => $roles) {
                $areaRoles[(string) $area] = Configuration::roles($roles);
            }
            // 1.15: the reveal area never falls back to access_roles (the config tree refuses an area_roles._reveal
            // entry), so a secret is revealable only by the roles the host named for it (ROLE_DEVELOPER by default;
            // an empty list refuses every reveal).
            $areaRoles[InstanceSettingsAccessCheckerInterface::AREA_REVEAL] = Configuration::roles($security['reveal_roles']);
            // 1.18: the test area exists only when the host set security.test_roles (else the section's own area decides).
            $testRoles = $security['test_roles'] ?? null;
            if ($testRoles !== null) {
                $areaRoles[InstanceSettingsAccessCheckerInterface::AREA_TEST] = Configuration::roles($testRoles);
            }
            $container->setDefinition(ConfigurableInstanceSettingsAccessChecker::class, new Definition(ConfigurableInstanceSettingsAccessChecker::class, [
                new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                Configuration::roles($security['access_roles']),
                $areaRoles,
            ]));
            $container->setAlias(InstanceSettingsAccessCheckerInterface::class, ConfigurableInstanceSettingsAccessChecker::class)->setPublic(true);
        }

        $container->setDefinition(AccessGuard::class, (new Definition(AccessGuard::class, [
            new Reference(InstanceSettingsAccessCheckerInterface::class),
            $security['allow_unauthenticated'],
            new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('security.firewall.map', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true));
    }

    /**
     * The bundle default of the image crop step (1.8, `files.crop`): false when off, else its set options (shape,
     * quality, labels), checked against UiKit's image crop.
     *
     * @param array{enabled: bool, shape: string|null, quality: float|null, labels: array<string, string>} $crop
     *
     * @return array<string, mixed>|false
     */
    public static function cropDefault(array $crop): array|false
    {
        if (!$crop['enabled']) {
            return false;
        }
        $options = array_filter(['shape' => $crop['shape'], 'quality' => $crop['quality'], 'labels' => $crop['labels']], static fn (mixed $value): bool => $value !== null && $value !== []);
        try {
            return SettingImageCrop::bundleDefault($options);
        } catch (InvalidArgumentException $e) {
            throw new InvalidConfigurationException('nowo_instance_settings.files.crop: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array{attached_sections?: array<string, list<string>>, web_ui: array{enabled: bool, path_prefix: string, layout_template: string|null, templates: array<string, string>, hidden_secrets: string, hidden_secrets_notice: bool, unlayered_styles?: bool, section_layout?: string, section_group_parameter?: string, section_icons?: array<string, string>, navigation_hidden?: list<string>, reveal_on_toggle?: bool, reveal_toggle_only?: bool, reveal_in_input?: bool}, security: array{access_roles: list<string>, area_roles: array<string, list<string>>, reveal_roles: list<string>, reveal_rate_limiter: string|null, test_roles?: list<string>|null, test_rate_limiter?: string|null, access_checker: string|null, allow_unauthenticated: bool}, portability: array{web_ui: bool, schema: string, max_upload_bytes: int, sealed_secrets: bool, max_file_bytes: int}, files: array{enabled: bool, path_prefix: string, orphan_retention: int, store: string, directory: string, crop: array{enabled: bool, shape: string|null, quality: float|null, labels: array<string, string>}}} $config
     */
    private function registerWebUi(ContainerBuilder $container, array $config): void
    {
        $webUi              = $config['web_ui'];
        $portabilityEnabled = $config['portability']['web_ui'];

        $container->setDefinition(InstanceSettingsRouteLoader::class, (new Definition(InstanceSettingsRouteLoader::class, [
            $webUi['enabled'],
            $webUi['path_prefix'],
            $portabilityEnabled,
            null,
            new Reference(SettingsSectionRegistry::class),
            $config['files']['path_prefix'],
            // 1.18: set by SettingsTesterPass (true once a section tester is registered).
            '%' . InstanceSettingsRouteLoader::SECTION_TESTS_PARAMETER . '%',
        ]))->addTag('routing.loader'));

        if (!$webUi['enabled']) {
            return;
        }

        foreach ([ThemeCardsType::class, SettingColorType::class, PortabilityImportType::class, PortabilityExportType::class] as $type) {
            $container->setDefinition($type, (new Definition($type))->addTag('form.type'));
        }
        // 1.24: the expiry warning date through the host's UiKit date formatter (UiKit's ISO default without one).
        $container->setDefinition(SettingsSectionType::class, (new Definition(SettingsSectionType::class, [
            new Reference(DateFormatterInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('form.type'));
        // 1.8: the bundle default of the image crop step (files.crop) and the translator of its dialog texts.
        $container->setDefinition(SettingImageType::class, (new Definition(SettingImageType::class, [
            self::cropDefault($config['files']['crop']),
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('form.type'));

        $container->setDefinition(SettingsPages::class, new Definition(SettingsPages::class, [
            $webUi['layout_template'],
            $webUi['templates'],
        ]));
        // 1.16: section icon overrides and sections hidden from the tab bar (presentation only). 1.28: an attached
        // section renders inside its host's page, so it has no tab of its own (its URL keeps working).
        $hidden = $webUi['navigation_hidden'] ?? [];
        foreach ($config['attached_sections'] ?? [] as $attached) {
            array_push($hidden, ...$attached);
        }
        $container->setDefinition(SectionNavigation::class, new Definition(SectionNavigation::class, [
            $webUi['section_icons'] ?? [],
            $hidden,
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        $container->setDefinition(SettingsPageFactory::class, new Definition(SettingsPageFactory::class, [
            new Reference('router'),
            new Reference(SettingsPages::class),
            new Reference(SectionNavigation::class),
        ]));

        // 1.15.1 (audit N2 / N3): the reveal refusal line of the UI gate and of the revealer — the resolved actor, the
        // declared names only, throttled per caller by the reveal rate limiter (a bucket of its own).
        $container->setDefinition(RevealRefusalLog::class, new Definition(RevealRefusalLog::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(AccessGuard::class),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $this->revealRateLimiter($config['security']['reveal_rate_limiter'] ?? null),
            '%kernel.secret%',
            new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));

        $container->setDefinition(InstanceSettingsAccessListener::class, (new Definition(InstanceSettingsAccessListener::class, [
            new Reference(AccessGuard::class),
            $webUi['path_prefix'],
            // 1.15 (audit F6): a reveal denied by the UI gate still leaves a reveal refusal line.
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(RevealRefusalLog::class),
        ]))->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onKernelRequest', 'priority' => InstanceSettingsAccessListener::PRIORITY]));

        // 1.15: the secret reveal (public: a host action can reveal with the same checks and the same audit entry).
        $container->setDefinition(SecretRevealer::class, (new Definition(SecretRevealer::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(AccessGuard::class),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $this->revealRateLimiter($config['security']['reveal_rate_limiter'] ?? null),
            // Audit F5: the limiter key is salted with the application secret (no plain hash of a user identifier in
            // the limiter storage), and a caller the host cannot name is keyed by its client IP, not shared.
            '%kernel.secret%',
            new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(RevealRefusalLog::class),
        ]))->setPublic(true));

        // 1.18: the section Test button — the testers (filled by SettingsTesterPass), the reports / markers / rate
        // windows in the settings store, and the runner (public: a host action can run a test with the same checks).
        $container->setDefinition(SectionTesterRegistry::class, new Definition(SectionTesterRegistry::class, [
            [],
            null,
            new Reference(SettingsSectionRegistry::class),
        ]));
        // Audit PU-L2 / L3: atomic rows (unique insert, conditional update / delete) on the bundle's private manager.
        $container->setDefinition(DoctrineSectionTestStateStorage::class, new Definition(DoctrineSectionTestStateStorage::class, [
            new Reference(SettingsEntityManager::class),
        ]));
        $container->setAlias(SectionTestStateStorageInterface::class, DoctrineSectionTestStateStorage::class)->setPublic(true);
        $container->setDefinition(SectionTestStore::class, new Definition(SectionTestStore::class, [
            new Reference(SectionTestStateStorageInterface::class),
        ]));
        $testRateLimiter = $config['security']['test_rate_limiter'] ?? null;
        $container->setDefinition(SectionTestRunner::class, (new Definition(SectionTestRunner::class, [
            new Reference(SectionTesterRegistry::class),
            new Reference(SettingsSectionRegistry::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(AccessGuard::class),
            new Reference(SectionTestStore::class),
            ($config['security']['test_roles'] ?? null) !== null,
            $testRateLimiter === null || $testRateLimiter === '' ? null : new Reference($testRateLimiter),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('clock', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            '%kernel.secret%',
            new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            // Audit PU-L1: the leak guard also checks the translated texts.
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            // 1.24: the summary time through the host's UiKit date formatter (UiKit's ISO default without one).
            new Reference(DateFormatterInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true));

        // 1.6 (IS-1): the section page, shared by the bundle route and host embeds (public: hosts fetch it in their
        // own controllers by autowiring).
        $container->setDefinition(SettingsSectionEmbedder::class, (new Definition(SettingsSectionEmbedder::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(AccessGuard::class),
            new Reference(SettingsPageFactory::class),
            new Reference('form.factory'),
            new Reference('twig'),
            new Reference('router'),
            new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            $portabilityEnabled,
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            // 1.9 (Beacon spec 222, owner Q4 = b): secrets typed into hidden provider rows, and the notice while dropped.
            HiddenSecrets::from($webUi['hidden_secrets']),
            $webUi['hidden_secrets_notice'],
            // 1.13 (audit LM29-I1): the layered stylesheet unless the host links UiKit's unlayered build.
            $webUi['unlayered_styles'] ?? false,
            // 1.14: field groups as UiKit subtabs, or stacked (default).
            SectionLayout::from($webUi['section_layout'] ?? SectionLayout::Stacked->value),
            // 1.14 (audit MP-L1): the namespaced query parameter of the open subtab.
            $webUi['section_group_parameter'] ?? SectionGroupTabs::QUERY_PARAMETER,
            // 1.15: the Reveal control of revealable secret rows (rendered only for a user who may reveal).
            new Reference(SecretRevealer::class),
            // 1.16: the PasswordToggle eye of a revealable row reveals the stored secret (opt-in).
            $webUi['reveal_on_toggle'] ?? false,
            $webUi['reveal_toggle_only'] ?? false,
            // 1.17: the expiry date rows and warnings of expiring secrets.
            $container->hasDefinition(ExpiringSecrets::class) ? new Reference(ExpiringSecrets::class) : null,
            // 1.17: stored revealable secrets locked, the eye reveals into the input (needs reveal_on_toggle).
            $webUi['reveal_in_input'] ?? false,
            // 1.18: the Test buttons of a section with a tester (rendered only for a user who may test).
            new Reference(SectionTestRunner::class),
            // 1.24: the expiry notice date through the host's UiKit date formatter (UiKit's ISO default without one).
            new Reference(DateFormatterInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true));

        // REQ-SF-004 rule 7: not autoconfigured (no `routing.controller` tag from #[Route]); the routes come only from
        // the `nowo_instance_settings` loader. Autowired only for AbstractController::setContainer().
        $container->setDefinition(SettingsController::class, (new Definition(SettingsController::class, [
            new Reference(SettingsSectionRegistry::class),
            new Reference(InstanceSettingsInterface::class),
            new Reference(AccessGuard::class),
            new Reference(SettingsPageFactory::class),
            new Reference(ConfigPortability::class),
            new Reference(JsonUploadReader::class),
            $portabilityEnabled,
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(SettingsSectionEmbedder::class),
            new Reference(SecretRevealer::class),
            new Reference(SectionTestRunner::class),
        ]))
            ->setAutowired(true)
            ->setAutoconfigured(false)
            ->setPublic(true)
            ->addTag('controller.service_arguments')
            ->addTag('container.service_subscriber'));
    }

    /**
     * Whether a field declaring `revealable: true` must fail closed because no reveal rate limiter is configured (1.15,
     * owner decision of 2026-11-13).
     *
     * A reveal is possible when the admin UI is on (the endpoint lives with its routes) and reveals are not switched
     * off: with the role-based checker that means a non-empty `security.reveal_roles`, and `allow_unauthenticated`
     * (dev / demo) or a custom `access_checker` always count as possible, because then the bundle cannot tell. A host
     * with no revealable field never reaches the check, so nothing changes for it: no error, no dependency.
     *
     * @param array{web_ui: array{enabled: bool}, security: array{reveal_roles: list<string>, reveal_rate_limiter: string|null, test_roles?: list<string>|null, test_rate_limiter?: string|null, access_checker: string|null, allow_unauthenticated: bool}} $config
     */
    public static function revealNeedsRateLimiter(array $config): bool
    {
        $security = $config['security'];
        $limiter  = $security['reveal_rate_limiter'];
        if (is_string($limiter) && $limiter !== '') {
            return false;
        }
        if (!$config['web_ui']['enabled']) {
            // No admin UI, no reveal endpoint (REQ-UI-001): the flag cannot be reached from the web.
            return false;
        }
        $custom = is_string($security['access_checker']) && $security['access_checker'] !== '';

        // security.reveal_roles: [] is the kill switch: with every reveal refused, a missing limiter blocks nothing
        // (turning the feature off must never be harder than turning it on).
        return $custom || $security['allow_unauthenticated'] || Configuration::roles($security['reveal_roles']) !== [];
    }

    /**
     * Reference to the configured reveal rate limiter (1.15), or null without one. The service must be a
     * `RateLimiterFactory` (`framework.rate_limiter.<name>` registers it as `limiter.<name>`); its storage is the
     * host's, so nothing about the limit is kept in this bundle's services.
     */
    private function revealRateLimiter(?string $serviceId): ?Reference
    {
        return $serviceId === null || $serviceId === '' ? null : new Reference($serviceId);
    }

    /**
     * Registers the FormKit profile {@see NowoInstanceSettingsBundle::FORM_KIT_PROFILE} unless the host defines it.
     */
    private function prependFormKitProfile(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('nowo_form_kit')) {
            return;
        }

        foreach ($container->getExtensionConfig('nowo_form_kit') as $config) {
            $profiles = $config['profiles'] ?? null;
            if (is_array($profiles) && array_key_exists(NowoInstanceSettingsBundle::FORM_KIT_PROFILE, $profiles)) {
                return;
            }
        }

        $container->prependExtensionConfig('nowo_form_kit', [
            'profiles' => [NowoInstanceSettingsBundle::FORM_KIT_PROFILE => self::formKitProfile()],
        ]);
    }

    /**
     * Per-section `area_roles` without an explicit `_portability` list would let every `access_roles` user open the
     * import / export page; the web export / import is area-aware anyway, but the page must be an explicit decision.
     *
     * @param array{web_ui: array{enabled: bool}, security: array{area_roles: array<string, list<string>>, access_checker: string|null, allow_unauthenticated: bool}, portability: array{web_ui: bool}} $config
     */
    private function assertPortabilityArea(array $config): void
    {
        $security = $config['security'];
        if (!$config['web_ui']['enabled'] || !$config['portability']['web_ui'] || $security['allow_unauthenticated'] || (is_string($security['access_checker']) && $security['access_checker'] !== '')) {
            return;
        }

        $areas = array_keys($security['area_roles']);
        if ($areas !== [] && !in_array(InstanceSettingsAccessCheckerInterface::AREA_PORTABILITY, $areas, true)) {
            throw new InvalidConfigurationException('nowo_instance_settings.security.area_roles restricts sections but has no "_portability" entry: set security.area_roles._portability explicitly (the roles allowed to open the import / export page, including sealed secrets of the sections they may open), or set portability.web_ui: false.');
        }
    }

    /**
     * 1.7 (audit JG-L4): the filesystem store's directory must not be under the public web root
     * (`%kernel.project_dir%/public`, or `brand.public_dir`): the web server would serve the files directly, without
     * the file route's access check and headers.
     */
    private function assertFilesDirectoryNotPublic(ContainerBuilder $container, string $directory, string $publicDir): void
    {
        $bag = $container->getParameterBag();
        try {
            $dir   = (string) $bag->resolveValue($directory);
            $roots = [(string) $bag->resolveValue('%kernel.project_dir%/public'), (string) $bag->resolveValue($publicDir)];
        } catch (ParameterNotFoundException) {
            // Built outside a kernel (no kernel.project_dir): the store checks again when it is built.
            return;
        }
        if ($this->usesEnv($container, $dir)) {
            // 1.7.1: an %env(...)% directory is only known at run time; the store applies the same check when it is built.
            return;
        }
        foreach ($roots as $root) {
            if ($this->usesEnv($container, $root)) {
                continue;
            }
            if (PathGuard::isUnder($dir, $root)) {
                throw new LogicException(sprintf('NowoInstanceSettingsBundle: files.directory "%s" is under the public web root "%s": the web server would serve the images without the file route\'s access check and headers. Use a directory outside it, e.g. "%%kernel.project_dir%%/config/instance-files".', $dir, $root));
            }
        }
    }

    /**
     * 1.7.1: a literal `files.directory` / `seed.base_dir` must be a local directory path (not blank, no NUL, no
     * `://`). The tree lets '' through (see {@see Configuration::isPathLike()}); a value with an `%env(...)%` is
     * checked at run time by the store / seeder instead, once the variable is resolved.
     */
    private function assertLocalPath(ContainerBuilder $container, string $value, string $option): void
    {
        if ($this->usesEnv($container, $value)) {
            return;
        }
        if (!PathGuard::isLocalPath($value)) {
            throw new InvalidConfigurationException(sprintf('nowo_instance_settings.%s must be a local directory path, got "%s".', $option, $value));
        }
        try {
            $resolved = (string) $container->getParameterBag()->resolveValue($value);
        } catch (ParameterNotFoundException) {
            // Built outside a kernel: the store / seeder check again when they are built.
            return;
        }
        if (!PathGuard::isAbsolute($resolved)) {
            throw new InvalidConfigurationException(sprintf('nowo_instance_settings.%s must be an absolute path (e.g. "%%kernel.project_dir%%/…"; a relative one depends on the current directory of each process), got "%s".', $option, $value));
        }
    }

    /**
     * Whether `$value` holds an `%env(...)%` placeholder of the container.
     */
    private function usesEnv(ContainerBuilder $container, string $value): bool
    {
        $used = [];
        $container->resolveEnvPlaceholders($value, null, $used);

        return $used !== [];
    }

    /**
     * The file route must not sit under the admin prefix (nor the admin UI under it): public brand images must never
     * depend on the admin firewall, and the admin access listener guards its prefix by path.
     */
    private function assertFilePrefix(string $filePrefix, string $adminPrefix): void
    {
        $file  = rtrim($filePrefix, '/');
        $admin = rtrim($adminPrefix, '/');
        if ($file === $admin || str_starts_with($file . '/', $admin . '/') || str_starts_with($admin . '/', $file . '/')) {
            throw new InvalidConfigurationException(sprintf('nowo_instance_settings.files.path_prefix "%s" must be outside web_ui.path_prefix "%s" (and not contain it).', $filePrefix, $adminPrefix));
        }
    }

    /**
     * Whether SecurityBundle is registered (kernel.bundles; the extension list of the merge container holds only this
     * extension).
     */
    private function hasSecurityBundle(ContainerBuilder $container): bool
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return (is_array($bundles) && array_key_exists('SecurityBundle', $bundles)) || $container->hasExtension('security');
    }

    /**
     * Security switches must be literal booleans: an `%env(bool:…)%` placeholder is a non-empty string while the
     * container is built and would read as true (fail open).
     *
     * @param array<string, mixed> $config
     */
    private function assertLiteralBooleans(array $config): void
    {
        /** @var array<string, array<string, mixed>> $config */
        $switches = [
            'web_ui.enabled'                  => $config['web_ui']['enabled'] ?? null,
            'security.allow_unauthenticated'  => $config['security']['allow_unauthenticated'] ?? null,
            'portability.web_ui'              => $config['portability']['web_ui'] ?? null,
            'portability.sealed_secrets'      => $config['portability']['sealed_secrets'] ?? null,
            'files.enabled'                   => $config['files']['enabled'] ?? null,
            'brand.enabled'                   => $config['brand']['enabled'] ?? null,
            'expiring_secrets.enabled'        => $config['expiring_secrets']['enabled'] ?? null,
            'expiring_secrets.notify.enabled' => $config['expiring_secrets']['notify']['enabled'] ?? null,
            'runtime_setting.enabled'         => $config['runtime_setting']['enabled'] ?? null,
            'process_cache.enabled'           => $config['process_cache']['enabled'] ?? null,
        ];
        foreach ($switches as $path => $value) {
            if (!is_bool($value)) {
                throw new InvalidConfigurationException(sprintf('nowo_instance_settings.%s must be a literal boolean (true or false); environment placeholders such as %%env(bool:...)%% are not supported for security switches.', $path));
            }
        }
    }
}
