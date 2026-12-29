<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Section;

use LogicException;
use Nowo\InstanceSettingsBundle\Runtime\RuntimeSettingAdminGuard;
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionEnvLocksInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackImportFixtureSection;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingDefinition;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingRegistry;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingSource;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingType;
use Nowo\RuntimeSettingContract\Contract\Validator\Unbounded;
use PHPUnit\Framework\TestCase;

/**
 * 1.28 (audit ZRU-L3 / L4): env-lock definitions are checked when the section definitions load.
 */
final class EnvLocksRegistryTest extends TestCase
{
    public function testALockOnAnUnknownFieldFailsAtLoadWhileItsSourceIsUnset(): void
    {
        $section = new class extends AbstractSettingsSection implements SettingsSectionEnvLocksInterface {
            public function getName(): string
            {
                return 'locked';
            }

            public function getFields(): iterable
            {
                yield SettingField::string('mode', 'a', 'locked.mode');
            }

            public function getEnvLocks(): iterable
            {
                yield SettingFallback::locked('nope', null, 'APP_NOPE');
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Instance settings section "locked" locks "nope" by APP_NOPE, which is not a plain field of the section');
        (new SettingsSectionRegistry([$section]))->names();
    }

    public function testALockOnARuntimeSettingReadFromTheDatabaseFailsAtLoad(): void
    {
        $guard = new RuntimeSettingAdminGuard(new RuntimeSettingRegistry([
            new RuntimeSettingDefinition('slack_import.app_mode', RuntimeSettingType::String, RuntimeSettingSource::DbThenEnv, validator: new Unbounded()),
        ]));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Instance settings section "slack_import" locks "app_mode" by IS_TEST_SLACK_APP_MODE, but "slack_import.app_mode" is also a runtime setting read from the database');
        (new SettingsSectionRegistry([new SlackImportFixtureSection()], runtimeSettings: $guard))->names();
    }

    public function testALockOnAnEnvRuntimeSettingOrAnUnlockedRuntimeSettingLoads(): void
    {
        $guard = new RuntimeSettingAdminGuard(new RuntimeSettingRegistry([
            new RuntimeSettingDefinition('slack_import.app_mode', RuntimeSettingType::String),
            new RuntimeSettingDefinition('slack_import.batch_size', RuntimeSettingType::Int, RuntimeSettingSource::Db, validator: new Unbounded()),
        ]));

        self::assertSame(['slack_import'], (new SettingsSectionRegistry([new SlackImportFixtureSection()], runtimeSettings: $guard))->names());
        self::assertFalse($guard->readsTheStore('slack_import', 'app_mode'));
        self::assertTrue($guard->readsTheStore('slack_import', 'batch_size'));
        self::assertFalse($guard->readsTheStore('slack_import', 'enabled'));
    }
}
