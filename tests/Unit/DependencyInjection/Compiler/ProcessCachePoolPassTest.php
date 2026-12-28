<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\DependencyInjection\Compiler;

use LogicException;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\ProcessCachePoolPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

use function implode;

final class ProcessCachePoolPassTest extends TestCase
{
    public function testNothingToCheckWhileDisabled(): void
    {
        $container = new ContainerBuilder();
        (new ProcessCachePoolPass())->process($container);
        $container->setParameter(ProcessCachePoolPass::PARAMETER, null);
        (new ProcessCachePoolPass())->process($container);

        self::assertSame([], $container->getCompiler()->getLog());
    }

    public function testAMissingPoolFailsTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(ProcessCachePoolPass::PARAMETER, 'cache.missing');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('process_cache.pool "cache.missing" is not a service');
        (new ProcessCachePoolPass())->process($container);
    }

    public function testALocalOnlyPoolIsReported(): void
    {
        foreach (ProcessCachePoolPass::LOCAL_ADAPTERS as $adapter) {
            $container = $this->container('cache.settings');
            $container->setDefinition($adapter, new Definition('stdClass'));
            $container->setDefinition('cache.settings_base', new ChildDefinition($adapter));
            $container->setDefinition('cache.settings', new ChildDefinition('cache.settings_base'));
            $container->setAlias('cache.settings_alias', 'cache.settings');
            $container->setParameter(ProcessCachePoolPass::PARAMETER, 'cache.settings_alias');
            (new ProcessCachePoolPass())->process($container);

            self::assertStringContainsString('uses ' . $adapter, implode("\n", $container->getCompiler()->getLog()));
        }
    }

    public function testASharedPoolIsAccepted(): void
    {
        $container = $this->container('cache.settings');
        $container->setDefinition('cache.adapter.redis', new Definition('stdClass'));
        $container->setDefinition('cache.settings', new ChildDefinition('cache.adapter.redis'));
        (new ProcessCachePoolPass())->process($container);

        $orphan = $this->container('cache.orphan');
        $orphan->setDefinition('cache.orphan', new ChildDefinition('cache.undefined_parent'));
        (new ProcessCachePoolPass())->process($orphan);

        $plain = $this->container('cache.plain');
        $plain->setDefinition('cache.plain', new Definition('stdClass'));
        (new ProcessCachePoolPass())->process($plain);

        self::assertSame([], [...$container->getCompiler()->getLog(), ...$orphan->getCompiler()->getLog(), ...$plain->getCompiler()->getLog()]);
    }

    private function container(string $pool): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(ProcessCachePoolPass::PARAMETER, $pool);

        return $container;
    }
}
