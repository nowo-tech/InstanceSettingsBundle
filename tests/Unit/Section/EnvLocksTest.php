<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Section;

use InvalidArgumentException;
use LogicException;
use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\EnvLocks;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionEnvLocksInterface;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\GeneralFixtureSection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function json_encode;
use function serialize;
use function var_export;

use const JSON_THROW_ON_ERROR;

/**
 * 1.28: env-locks are {@see SettingFallback::locked()} entries of {@see SettingsSectionEnvLocksInterface} with a value, on
 * plain fields only.
 */
final class EnvLocksTest extends TestCase
{
    public function testALockedFallback(): void
    {
        $lock = SettingFallback::locked('mode', 'dark', 'APP_MODE');

        self::assertTrue($lock->isLock());
        self::assertSame('dark', $lock->value());
        self::assertSame('APP_MODE', $lock->lockedBy);
        self::assertFalse($lock->secret);
        self::assertSame('{"field":"mode","value":"dark","secret":false,"lockedBy":"APP_MODE"}', json_encode($lock, JSON_THROW_ON_ERROR));
        self::assertFalse(SettingFallback::locked('mode', null, 'APP_MODE')->isLock(), 'unset: no lock');
        self::assertFalse(SettingFallback::locked('mode', '', 'APP_MODE')->isLock(), 'empty: no lock');
        self::assertTrue(SettingFallback::locked('flag', false, 'app.flag')->isLock(), 'false is a value');
        self::assertFalse(SettingFallback::plain('mode', 'dark')->isLock(), 'an ordinary fallback is never a lock');
        self::assertStringNotContainsString('lockedBy', var_export($lock->__debugInfo() === [] ? null : SettingFallback::plain('a', 'b')->__debugInfo(), true));
    }

    /**
     * @return iterable<string, array{0: bool, 1: string}>
     */
    public static function refusedLocks(): iterable
    {
        yield 'secret' => [true, 'APP_MODE'];
        yield 'bad source' => [false, 'APP MODE'];
        yield 'empty source' => [false, ''];
    }

    #[DataProvider('refusedLocks')]
    public function testOnlyAPlainFallbackWithAValidSourceLocks(bool $secret, string $source): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only a plain fallback can lock its field');
        new SettingFallback('mode', 'dark', $secret, lockedBy: $source);
    }

    public function testALockedFallbackIsNeverSerialized(): void
    {
        $this->expectException(LogicException::class);
        serialize(SettingFallback::locked('mode', 'dark', 'APP_MODE'));
    }

    public function testTheLocksOfASection(): void
    {
        $general = new GeneralFixtureSection();
        $fields  = $this->fields($general);
        self::assertSame([], EnvLocks::of($general, $fields), 'no env-locks');

        $section = $this->section([SettingFallback::locked('mode', 'dark', 'APP_MODE'), SettingFallback::locked('page_size', null, 'APP_PAGE_SIZE')]);
        self::assertSame(['mode'], array_keys(EnvLocks::of($section, $fields)));
        self::assertSame(['mode' => 'APP_MODE'], EnvLocks::sources($section, $fields));
    }

    /**
     * @return iterable<string, array{0: list<SettingFallback>, 1: string}>
     */
    public static function invalidLocks(): iterable
    {
        yield 'not a lock' => [[SettingFallback::plain('footer', 'x')], 'the env-lock of "footer" must be built with SettingFallback::locked()'];
        yield 'unknown field' => [[SettingFallback::locked('nope', 'x', 'APP_NOPE')], 'locks "nope" by APP_NOPE, which is not a plain field of the section'];
        yield 'secret field' => [[SettingFallback::locked('token', 'x', 'APP_TOKEN')], 'locks "token" by APP_TOKEN, which is not a plain field'];
        yield 'image field' => [[SettingFallback::locked('logo', 'x', 'APP_LOGO')], 'locks "logo" by APP_LOGO, which is not a plain field'];
        yield 'colour field' => [[SettingFallback::locked('accent', '#112233', 'APP_ACCENT')], 'locks "accent" by APP_ACCENT, which is not a plain field'];
        yield 'unset source on an unknown field' => [[SettingFallback::locked('nope', null, 'APP_NOPE')], 'locks "nope" by APP_NOPE, which is not a plain field of the section'];
        yield 'twice' => [[SettingFallback::locked('mode', 'dark', 'A'), SettingFallback::locked('mode', 'light', 'B')], 'locks the field "mode" twice.'];
    }

    /**
     * @param list<SettingFallback> $fallbacks
     */
    #[DataProvider('invalidLocks')]
    public function testAnInvalidLockIsADefinitionError(array $fallbacks, string $message): void
    {
        $fields           = $this->fields(new GeneralFixtureSection());
        $fields['token']  = SettingField::secret('token');
        $fields['logo']   = SettingField::image('logo');
        $fields['accent'] = SettingField::color('accent');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        EnvLocks::of($this->section($fallbacks), $fields);
    }

    /**
     * @param list<SettingFallback> $fallbacks
     */
    #[DataProvider('invalidLocks')]
    public function testTheLoadCheckRefusesAnInvalidLockWhateverItsSource(array $fallbacks, string $message): void
    {
        $fields           = $this->fields(new GeneralFixtureSection());
        $fields['token']  = SettingField::secret('token');
        $fields['logo']   = SettingField::image('logo');
        $fields['accent'] = SettingField::color('accent');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        EnvLocks::validate($this->section($fallbacks), $fields);
    }

    public function testTheLoadCheckListsEveryDeclaredLock(): void
    {
        $general = new GeneralFixtureSection();
        $fields  = $this->fields($general);
        self::assertSame([], EnvLocks::validate($general, $fields));
        self::assertSame(['mode' => 'APP_MODE', 'page_size' => 'APP_PAGE_SIZE'], EnvLocks::validate($this->section([SettingFallback::locked('mode', null, 'APP_MODE'), SettingFallback::locked('page_size', 5, 'APP_PAGE_SIZE')]), $fields));
    }

    /**
     * @return array<string, SettingField>
     */
    private function fields(GeneralFixtureSection $section): array
    {
        $fields = [];
        foreach ($section->getFields() as $field) {
            $fields[$field->name] = $field;
        }

        return $fields;
    }

    /**
     * @param list<SettingFallback> $fallbacks
     */
    private function section(array $fallbacks): AbstractSettingsSection&SettingsSectionEnvLocksInterface
    {
        return new class($fallbacks) extends AbstractSettingsSection implements SettingsSectionEnvLocksInterface {
            /**
             * @param list<SettingFallback> $fallbacks
             */
            public function __construct(private readonly array $fallbacks)
            {
            }

            public function getName(): string
            {
                return 'locked';
            }

            public function getFields(): iterable
            {
                return [];
            }

            public function getEnvLocks(): iterable
            {
                return $this->fallbacks;
            }
        };
    }
}
