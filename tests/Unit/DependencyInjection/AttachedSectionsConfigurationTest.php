<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\DependencyInjection;

use Nowo\InstanceSettingsBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * 1.28: `attached_sections` is checked when the container compiles: lower snake case names, no self-attach, one host
 * per section, one level deep (so no chain and no cycle).
 */
final class AttachedSectionsConfigurationTest extends TestCase
{
    public function testDefaultsAndAValidMap(): void
    {
        self::assertSame([], $this->process([])['attached_sections']);
        self::assertSame(['slack' => ['slack_import'], 'mailer' => ['relay', 'general']], $this->process(['attached_sections' => ['slack' => ['slack_import'], 'mailer' => ['relay', 'general']]])['attached_sections']);
    }

    public function testPrependedMapsMergeByHost(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [
            ['attached_sections' => ['slack' => ['slack_import']]],
            ['attached_sections' => ['mailer' => ['relay']]],
        ]);

        self::assertSame(['slack' => ['slack_import'], 'mailer' => ['relay']], $config['attached_sections']);
    }

    /**
     * @return iterable<string, array{0: array<array-key, mixed>, 1: string}>
     */
    public static function invalid(): iterable
    {
        yield 'invalid host' => [['Slack' => ['slack_import']], 'Invalid nowo_instance_settings.attached_sections entry "Slack"'];
        yield 'invalid attached' => [['slack' => ['slack-import']], 'Invalid nowo_instance_settings.attached_sections entry "slack"'];
        yield 'self' => [['slack' => ['slack']], 'the section "slack" cannot be attached to itself.'];
        yield 'two hosts' => [['slack' => ['slack_import'], 'mailer' => ['slack_import']], 'the section "slack_import" is attached twice (to "slack" and to "mailer")'];
        yield 'twice' => [['slack' => ['slack_import', 'slack_import']], 'is attached twice (to "slack" and to "slack")'];
        yield 'chain' => [['slack' => ['slack_import'], 'slack_import' => ['extra']], 'the section "slack_import" is attached to "slack" and has attached sections itself'];
        yield 'cycle' => [['a' => ['b'], 'b' => ['a']], 'has attached sections itself; attachments are one level deep (no chain, no cycle).'];
    }

    /**
     * @param array<array-key, mixed> $attachments
     */
    #[DataProvider('invalid')]
    public function testInvalidMapsFailAtCompileTime(array $attachments, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        $this->process(['attached_sections' => $attachments]);
    }

    public function testANonListEntryIsRefused(): void
    {
        self::assertStringContainsString('expected lower snake case section names', (string) Configuration::attachmentError(['slack' => 'slack_import']));
        self::assertStringContainsString('entry "int"', (string) Configuration::attachmentError([0 => ['slack_import']]));
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }
}
