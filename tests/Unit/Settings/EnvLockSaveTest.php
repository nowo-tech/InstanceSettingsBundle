<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Settings;

use Nowo\InstanceSettingsBundle\Exception\InvalidSettingValueException;
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionEnvLocksInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionSaveFilterInterface;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Settings\ValueNormalizer;
use Nowo\InstanceSettingsBundle\Tests\Support\InMemorySettingValueRepository;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

use function sprintf;

/**
 * 1.28 (audit ZRU-L1 / L4 / I2): env-locks on the save path of {@see InstanceSettings}.
 */
final class EnvLockSaveTest extends TestCase
{
    public function testARequiredFieldVisibleUnderALockedControllerIsRequired(): void
    {
        // ZRU-L1: the stored switch is off, the locked one is on: the dependent required field is visible, so required.
        $settings = $this->settings($this->section(['enabled' => true]));

        try {
            $settings->save('import', ['channel' => '']);
            self::fail('the visible required field is required');
        } catch (InvalidSettingValueException $e) {
            self::assertSame(['channel'], array_keys($e->violations));
        }
        self::assertSame(['channel'], $settings->save('import', ['channel' => 'general']));
    }

    public function testASaveFilterNeverBringsALockedFieldBack(): void
    {
        // ZRU-I2: the lock check runs after the section's save filter.
        $settings = $this->settings($this->section(['mode' => 'internal'], ['mode' => 'distributed']));

        try {
            $settings->save('import', ['channel' => 'general']);
            self::fail('the filtered locked value is refused');
        } catch (InvalidSettingValueException $e) {
            self::assertSame(['mode' => [sprintf(InstanceSettings::LOCKED_MESSAGE, 'IMPORT_MODE')]], $e->violations);
        }
        self::assertFalse($settings->isOverridden('import.mode'), 'nothing written');
    }

    public function testALockValueTheFieldRefusesOnlyAffectsItsKey(): void
    {
        // ZRU-L4: an error naming the key and the source (never the value); the key reads its stored value or default,
        // stays locked, and the other fields keep working.
        $logger   = new RecordingLogger();
        $settings = $this->settings($this->section(['mode' => 's3cr3t-looking']), logger: $logger);

        self::assertSame('internal', $settings->get('import.mode'), 'the default applies');
        self::assertSame(['mode' => 'internal', 'enabled' => false, 'channel' => null], $settings->getSection('import'));
        self::assertSame(['channel'], $settings->save('import', ['mode' => 'internal', 'channel' => 'general']), 'the same value: dropped');

        try {
            $settings->save('import', ['mode' => 'distributed']);
            self::fail('the field stays locked');
        } catch (InvalidSettingValueException $e) {
            self::assertSame(['mode' => [sprintf(InstanceSettings::LOCKED_MESSAGE, 'IMPORT_MODE')]], $e->violations);
        }
        self::assertSame('general', $settings->get('import.channel'));

        $errors = array_values(array_filter($logger->records, static fn (array $record): bool => $record['level'] === 'error'));
        self::assertNotSame([], $errors);
        self::assertSame(['bundle' => 'NowoInstanceSettingsBundle', 'setting' => 'import.mode', 'source' => 'IMPORT_MODE'], $errors[0]['context']);
        self::assertStringNotContainsString('s3cr3t', $logger->dump());
    }

    /**
     * @param array{mode?: string, enabled?: bool} $locks
     * @param array<string, string> $filtered values the save filter adds
     */
    private function section(array $locks, array $filtered = []): AbstractSettingsSection
    {
        return new class($locks, $filtered) extends AbstractSettingsSection implements SettingsSectionEnvLocksInterface, SettingsSectionSaveFilterInterface {
            /**
             * @param array{mode?: string, enabled?: bool} $locks
             * @param array<string, string> $filtered
             */
            public function __construct(private readonly array $locks, private readonly array $filtered)
            {
            }

            public function getName(): string
            {
                return 'import';
            }

            public function getFields(): iterable
            {
                yield SettingField::choice('mode', ['internal' => 'internal', 'distributed' => 'distributed'], 'internal', 'import.mode');
                yield SettingField::bool('enabled', false, 'import.enabled');
                yield SettingField::string('channel', null, 'import.channel', required: true)->withVisibleWhen('enabled', [true]);
            }

            public function getEnvLocks(): iterable
            {
                yield SettingFallback::locked('mode', $this->locks['mode'] ?? null, 'IMPORT_MODE');
                yield SettingFallback::locked('enabled', $this->locks['enabled'] ?? null, 'IMPORT_ENABLED');
            }

            public function filterValues(array $values, array $current): array
            {
                return $this->filtered + $values;
            }
        };
    }

    private function settings(AbstractSettingsSection $section, ?RecordingLogger $logger = null): InstanceSettings
    {
        return new InstanceSettings(new InMemorySettingValueRepository(), new SettingsSectionRegistry([$section]), new ValueNormalizer(), logger: $logger);
    }
}
