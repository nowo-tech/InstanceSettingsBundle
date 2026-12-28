<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\DependencyInjection\Compiler;

use LogicException;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function in_array;
use function is_string;
use function sprintf;

/**
 * Build-time checks of `process_cache` (1.27): the configured pool must exist, and a pool built only on APCu or the
 * array adapter (one copy per process or server: the invalidation of one process never reaches the others) gets a
 * container build warning. Runs before FrameworkBundle's CachePoolPass (priority 32), while the pools still name their
 * adapter as parent.
 */
final class ProcessCachePoolPass implements CompilerPassInterface
{
    /** Priority (PassConfig::TYPE_BEFORE_OPTIMIZATION): before CachePoolPass. */
    public const PRIORITY = 33;

    /** Container parameter set by the extension: the pool service id, null while `process_cache` is disabled. */
    public const PARAMETER = 'nowo_instance_settings.process_cache.pool_id';

    /** Adapters that are never shared across processes or servers. */
    public const LOCAL_ADAPTERS = ['cache.adapter.apcu', 'cache.adapter.array'];

    /**
     * Throws when the pool is missing; logs a warning for a local-only pool.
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
        $definition = $container->findDefinition($pool);
        while ($definition instanceof ChildDefinition) {
            $parent = $definition->getParent();
            if (in_array($parent, self::LOCAL_ADAPTERS, true)) {
                $container->log($this, sprintf('NowoInstanceSettingsBundle: process_cache.pool "%s" uses %s, which is local to one process or server (APCu is not shared with CLI workers either): a settings change reaches the other processes only after process_cache.max_age.', $pool, $parent));

                return;
            }
            $definition = $container->hasDefinition($parent) ? $container->getDefinition($parent) : null;
        }
    }
}
