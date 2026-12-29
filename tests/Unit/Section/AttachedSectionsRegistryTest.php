<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Section;

use LogicException;
use Nowo\InstanceSettingsBundle\Exception\UnknownSettingException;
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\GeneralFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\MailerFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackHostFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackImportFixtureSection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 1.28: the registry side of `attached_sections`: lookups, and the checks that need the section definitions (every
 * name registered, plain fields only in an attached section).
 */
final class AttachedSectionsRegistryTest extends TestCase
{
    public function testLookups(): void
    {
        $registry = new SettingsSectionRegistry([new SlackHostFixtureSection(), new SlackImportFixtureSection(), new GeneralFixtureSection()], attachments: ['slack' => ['slack_import']]);

        self::assertSame(['slack_import'], $registry->attachedTo('slack'));
        self::assertSame([], $registry->attachedTo('general'));
        self::assertSame('slack', $registry->hostOf('slack_import'));
        self::assertNull($registry->hostOf('general'));

        $this->expectException(UnknownSettingException::class);
        $registry->attachedTo('nope');
    }

    public function testAnUnknownHostFailsWhenTheDefinitionsLoad(): void
    {
        $registry = new SettingsSectionRegistry([new GeneralFixtureSection()], attachments: ['slack' => ['general']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('nowo_instance_settings.attached_sections: the host section "slack" is not a registered instance settings section.');
        $registry->names();
    }

    public function testAnUnknownAttachedSectionFailsWhenTheDefinitionsLoad(): void
    {
        $registry = new SettingsSectionRegistry([new GeneralFixtureSection()], attachments: ['general' => ['slack_import']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('the section "slack_import" attached to "general" is not a registered instance settings section.');
        $registry->hostOf('general');
    }

    /**
     * @return iterable<string, array{0: SettingField, 1: string}>
     */
    public static function notAttachable(): iterable
    {
        yield 'secret' => [SettingField::secret('token'), '"token" is a secret field'];
        yield 'image' => [SettingField::image('logo'), '"logo" is a image field'];
        yield 'colour' => [SettingField::color('accent'), '"accent" is a color field'];
    }

    #[DataProvider('notAttachable')]
    public function testAnAttachedSectionDeclaresPlainFieldsOnly(SettingField $field, string $message): void
    {
        $attached = new class($field) extends AbstractSettingsSection {
            public function __construct(private readonly SettingField $field)
            {
            }

            public function getName(): string
            {
                return 'extra';
            }

            public function getFields(): iterable
            {
                yield $this->field;
            }
        };
        $registry = new SettingsSectionRegistry([new MailerFixtureSection(), $attached], gdInfo: ['PNG Support' => true, 'JPEG Support' => true, 'WebP Support' => true], attachments: ['mailer' => ['extra']]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Instance settings section "extra" is attached to another section (nowo_instance_settings.attached_sections), so it can only declare plain fields: ' . $message . '.');
        $registry->all();
    }
}
