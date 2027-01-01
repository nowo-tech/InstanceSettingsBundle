<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Section;

use InvalidArgumentException;
use LogicException;
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionSaveFilterInterface;
use Nowo\InstanceSettingsBundle\Section\SettingType;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Tests\Support\InMemorySettingValueRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 1.29 {@see SettingField::withReadOnly()}: the definition and its refusals.
 */
final class ReadOnlyFieldDefinitionTest extends TestCase
{
    public function testTheOptionIsCarriedByCopies(): void
    {
        $plain = SettingField::string('workspace');
        self::assertFalse($plain->readOnly);
        self::assertNull($plain->withReadOnly()->emptyText);

        $field = SettingField::string('workspace', required: true)->withReadOnly('app.empty')->notPortable()->withGroup('state')->withFormOptions(['help' => 'x'])->withVisibleWhen('mode', ['a']);
        self::assertTrue($field->readOnly);
        self::assertSame('app.empty', $field->emptyText);
        self::assertTrue($field->required);
        self::assertSame('state', $field->withReadOnly()->group, 'the other options stay');
    }

    public function testSecretsAndImagesAreRefused(): void
    {
        foreach ([SettingField::secret('token'), SettingField::image('logo')] as $field) {
            try {
                $field->withReadOnly();
                self::fail($field->name . ' was accepted');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('"' . $field->name . '": a secret or an image field cannot be read-only', $e->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function invalidEmptyTexts(): iterable
    {
        yield 'blank' => [true, ' '];
        yield 'not read-only' => [false, 'app.empty'];
    }

    #[DataProvider('invalidEmptyTexts')]
    public function testAnEmptyTextNeedsAKeyAndAReadOnlyField(bool $readOnly, string $emptyText): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('the empty text is a non-empty translation key of a read-only field');
        new SettingField('workspace', SettingType::String, readOnly: $readOnly, emptyText: $emptyText);
    }

    public function testItCannotControlAnotherField(): void
    {
        $registry = self::registry(
            SettingField::string('mode')->withReadOnly(),
            SettingField::string('host')->withVisibleWhen('mode', ['smtp']),
        );
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('visible_when.field "mode" is read-only');
        $registry->fields('state');
    }

    public function testItCannotBeAPresetColourSource(): void
    {
        $registry = self::registry(
            SettingField::string('theme')->withReadOnly(),
            SettingField::color('primary')->withPresetFrom('theme', ['a' => '#112233']),
        );
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('the preset colour source "theme" is read-only');
        $registry->fields('state');
    }

    public function testAValueASaveFilterAddsNeverConflicts(): void
    {
        $section = new class extends AbstractSettingsSection implements SettingsSectionSaveFilterInterface {
            public function getName(): string
            {
                return 'state';
            }

            public function getFields(): iterable
            {
                yield SettingField::string('channel');
                yield SettingField::string('workspace')->withReadOnly();
            }

            public function filterValues(array $values, array $current): array
            {
                return $values + ['workspace' => 'from the filter'];
            }
        };
        $settings = new InstanceSettings(new InMemorySettingValueRepository(), new SettingsSectionRegistry([$section]), snapshotKey: 'test');
        $base     = $settings->snapshot('state');
        self::assertNotNull($base);
        $settings->save('state', ['workspace' => 'from the application']);

        self::assertSame(['channel', 'workspace'], $settings->saveSince('state', ['channel' => 'general'], $base));
    }

    private static function registry(SettingField ...$fields): SettingsSectionRegistry
    {
        return new SettingsSectionRegistry([new class($fields) extends AbstractSettingsSection {
            /** @param array<SettingField> $fields */
            public function __construct(private readonly array $fields)
            {
            }

            public function getName(): string
            {
                return 'state';
            }

            public function getFields(): iterable
            {
                return $this->fields;
            }
        }]);
    }
}
