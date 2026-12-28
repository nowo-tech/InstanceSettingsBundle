<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\DependencyInjection\Compiler;

use LogicException;
use Nowo\InstanceSettingsBundle\DependencyInjection\Compiler\ProcessCachePoolPass;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\ChainAdapter;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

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

    public function testAChainWithALocalFrontTierIsReported(): void
    {
        $chain = $this->container('cache.settings');
        $chain->setDefinition('cache.adapter.array', new Definition(ArrayAdapter::class));
        $chain->setDefinition('cache.adapter.redis', new Definition('stdClass'));
        $chain->setDefinition('cache.settings', new Definition(ChainAdapter::class, [['cache.adapter.array', 'cache.adapter.redis'], 0]));
        (new ProcessCachePoolPass())->process($chain);
        self::assertStringContainsString('uses cache.adapter.array', implode("\n", $chain->getCompiler()->getLog()));

        $apcu = $this->container('cache.settings');
        $apcu->setDefinition('cache.front', new Definition(ApcuAdapter::class));
        $apcu->setDefinition('cache.settings', new Definition(ChainAdapter::class, [[new Reference('cache.front'), 'cache.adapter.redis'], 0]));
        (new ProcessCachePoolPass())->process($apcu);
        self::assertStringContainsString('uses ' . ApcuAdapter::class, implode("\n", $apcu->getCompiler()->getLog()));

        $direct = $this->container('cache.settings');
        $direct->setDefinition('cache.settings', new Definition(ArrayAdapter::class));
        (new ProcessCachePoolPass())->process($direct);
        self::assertStringContainsString('uses ' . ArrayAdapter::class, implode("\n", $direct->getCompiler()->getLog()));
    }

    public function testAChainWithASharedFrontTierIsAccepted(): void
    {
        $shared = $this->container('cache.settings');
        $shared->setDefinition('cache.adapter.redis', new Definition('stdClass'));
        $shared->setDefinition('cache.settings', new Definition(ChainAdapter::class, [['cache.adapter.redis', 'cache.adapter.array'], 0]));
        (new ProcessCachePoolPass())->process($shared);

        $empty = $this->container('cache.settings');
        $empty->setDefinition('cache.settings', new Definition(ChainAdapter::class, [[], 0]));
        (new ProcessCachePoolPass())->process($empty);

        $cycle = $this->container('cache.settings');
        $cycle->setDefinition('cache.settings', new Definition(ChainAdapter::class, [['cache.settings'], 0]));
        (new ProcessCachePoolPass())->process($cycle);

        self::assertSame([], [...$shared->getCompiler()->getLog(), ...$empty->getCompiler()->getLog(), ...$cycle->getCompiler()->getLog()]);
    }

    public function testTheDecryptFailurePolicyIsCopiedFromDoctrineEncrypt(): void
    {
        foreach ([StoredSecretDecoder::ON_FAILURE_THROW => StoredSecretDecoder::ON_FAILURE_THROW, 'unknown' => StoredSecretDecoder::ON_FAILURE_KEEP] as $mode => $expected) {
            $container = $this->container('cache.settings');
            $container->setDefinition('cache.settings', new Definition('stdClass'));
            $container->setDefinition(StoredSecretDecoder::class, new Definition(StoredSecretDecoder::class, [null, StoredSecretDecoder::ON_FAILURE_KEEP, null]));
            $container->setDefinition(ProcessCachePoolPass::ENCRYPT_SUBSCRIBER, new Definition('stdClass', [null, null, $mode]));
            (new ProcessCachePoolPass())->process($container);

            self::assertSame($expected, $container->getDefinition(StoredSecretDecoder::class)->getArgument(1));
        }

        $withoutEncrypt = $this->container('cache.settings');
        $withoutEncrypt->setDefinition('cache.settings', new Definition('stdClass'));
        $withoutEncrypt->setDefinition(StoredSecretDecoder::class, new Definition(StoredSecretDecoder::class, [null, StoredSecretDecoder::ON_FAILURE_KEEP, null]));
        (new ProcessCachePoolPass())->process($withoutEncrypt);
        self::assertSame(StoredSecretDecoder::ON_FAILURE_KEEP, $withoutEncrypt->getDefinition(StoredSecretDecoder::class)->getArgument(1));
    }

    private function container(string $pool): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(ProcessCachePoolPass::PARAMETER, $pool);

        return $container;
    }
}
