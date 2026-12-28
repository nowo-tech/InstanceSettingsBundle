<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\DependencyInjection\Compiler;

use LogicException;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\ChainAdapter;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

use function in_array;
use function is_array;
use function is_string;
use function reset;
use function sprintf;

/**
 * Build-time checks and wiring of `process_cache` (1.27):
 *
 * - the configured pool must exist;
 * - a pool built on APCu or the array adapter, directly or as the front tier of a chain (one copy per process or
 *   server: the invalidation of one process never reaches the others, audit ZRL-L4), gets a container build warning;
 * - DoctrineEncrypt's `on_decrypt_failure` is copied to the secret decoder of the snapshot (audit ZRL-L2).
 *
 * Runs before FrameworkBundle's CachePoolPass (priority 32), while the pools still name their adapter as parent.
 */
final class ProcessCachePoolPass implements CompilerPassInterface
{
    /** Priority (PassConfig::TYPE_BEFORE_OPTIMIZATION): before CachePoolPass. */
    public const PRIORITY = 33;

    /** Container parameter set by the extension: the pool service id, null while `process_cache` is disabled. */
    public const PARAMETER = 'nowo_instance_settings.process_cache.pool_id';

    /** Adapters that are never shared across processes or servers. */
    public const LOCAL_ADAPTERS = ['cache.adapter.apcu', 'cache.adapter.array'];

    /** DoctrineEncrypt's ORM listener; its argument 2 is `on_decrypt_failure`. */
    public const ENCRYPT_SUBSCRIBER = 'nowo_doctrine_encrypt.orm_subscriber';

    /** Chained pools and parents followed before giving up. */
    private const MAX_DEPTH = 16;

    /**
     * Throws when the pool is missing; logs a warning for a local-only pool; copies the decrypt failure policy.
     */
    public function process(ContainerBuilder $container): void
    {
        $pool = $container->hasParameter(self::PARAMETER) ? $container->getParameter(self::PARAMETER) : null;
        if (!is_string($pool)) {
            return;
        }
        if (!$container->has($pool)) {
            throw new LogicException(sprintf('NowoInstanceSettingsBundle: process_cache.pool "%s" is not a service. Configure a PSR-6 pool shared by every process and server (e.g. a framework.cache.pools entry on Redis).', $pool));
        }
        self::copyDecryptFailurePolicy($container);

        $local = self::localAdapter($container, $pool, 0);
        if ($local !== null) {
            $container->log($this, sprintf('NowoInstanceSettingsBundle: process_cache.pool "%s" uses %s, which is local to one process or server (APCu is not shared with CLI workers either): a settings change reaches the other processes only after process_cache.max_age.', $pool, $local));
        }
    }

    /**
     * The local adapter a pool is built on (its own, or its chain's front tier), null for a shared or unknown one.
     */
    private static function localAdapter(ContainerBuilder $container, string $id, int $depth): ?string
    {
        if (in_array($id, self::LOCAL_ADAPTERS, true)) {
            return $id;
        }
        $definition = $container->has($id) ? $container->findDefinition($id) : null;
        while ($definition instanceof Definition && $depth < self::MAX_DEPTH) {
            ++$depth;
            $class = $definition->getClass();
            if ($class === ArrayAdapter::class || $class === ApcuAdapter::class) {
                return $class;
            }
            if ($class === ChainAdapter::class) {
                $adapters = $definition->getArguments()[0] ?? null;
                $front    = is_array($adapters) ? reset($adapters) : null;

                return is_string($front) || $front instanceof Reference ? self::localAdapter($container, (string) $front, $depth) : null;
            }
            if (!$definition instanceof ChildDefinition) {
                return null;
            }
            $parent = $definition->getParent();
            if (in_array($parent, self::LOCAL_ADAPTERS, true)) {
                return $parent;
            }
            $definition = $container->hasDefinition($parent) ? $container->getDefinition($parent) : null;
        }

        return null;
    }

    private static function copyDecryptFailurePolicy(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(StoredSecretDecoder::class) || !$container->hasDefinition(self::ENCRYPT_SUBSCRIBER)) {
            return;
        }
        $mode = $container->getDefinition(self::ENCRYPT_SUBSCRIBER)->getArguments()[2] ?? null;
        if (in_array($mode, [StoredSecretDecoder::ON_FAILURE_KEEP, StoredSecretDecoder::ON_FAILURE_NULL, StoredSecretDecoder::ON_FAILURE_THROW], true)) {
            $container->getDefinition(StoredSecretDecoder::class)->replaceArgument(1, $mode);
        }
    }
}
