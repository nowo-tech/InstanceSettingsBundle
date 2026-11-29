<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Settings;

use DateTimeImmutable;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\Runtime\RuntimeSettingAdminGuard;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Settings\ValueNormalizer;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\GeneralFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\MailerFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Support\InMemorySettingValueRepository;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingDispatcher;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingLogger;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingDefinition;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingRegistry;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingSource;
use Nowo\RuntimeSettingContract\Contract\RuntimeSettingType;
use Nowo\RuntimeSettingContract\Contract\Validator\SingleLineString;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Validator\Validation;

use function array_map;
use function json_encode;
use function print_r;
use function spl_object_id;
use function str_repeat;

use const JSON_THROW_ON_ERROR;

/**
 * 1.25 (traceability): the change set of {@see SettingsChangedEvent::$changes} built by a save.
 */
final class SettingsChangesSaveTest extends TestCase
{
    private const SECRET = 'smtp://REDACTED-TEST@localhost';

    private InMemorySettingValueRepository $repository;

    private RecordingDispatcher $dispatcher;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->repository = new InMemorySettingValueRepository();
        $this->dispatcher = new RecordingDispatcher();
        $this->logger     = new RecordingLogger();
    }

    public function testPlainFieldsShowFromToAndSecretsAreMasked(): void
    {
        $settings = $this->settings();
        $settings->save('mailer', ['from' => 'ops@example.test', 'dsn' => self::SECRET, 'enabled' => '1', 'test_recipient' => null], SettingsChangedEvent::ORIGIN_FORM);

        self::assertSame([
            'from'    => ['from' => 'noreply@example.test', 'to' => 'ops@example.test'],
            'dsn'     => ['changed' => true],
            'enabled' => ['from' => false, 'to' => true],
        ], $this->event(0)->changes, 'the untouched test_recipient is absent');

        // Removing a value shows the default it falls back to; a removed secret is still only "changed".
        $settings->save('mailer', ['from' => null, 'dsn' => '']);
        self::assertSame([
            'from' => ['from' => 'ops@example.test', 'to' => 'noreply@example.test'],
            'dsn'  => ['changed' => true],
        ], $this->event(1)->changes);

        $this->assertNoSecretLeaked(self::SECRET);
    }

    public function testUnchangedEffectiveValuesAreAbsent(): void
    {
        // Storing the default explicitly writes a row (a changed field) but the form shows the same value.
        $this->settings()->save('general', ['page_size' => 20, 'mode' => 'dark']);

        $event = $this->event(0);
        self::assertSame(['page_size', 'mode'], $event->changedFields);
        self::assertSame(['mode' => ['from' => 'light', 'to' => 'dark']], $event->changes);
    }

    public function testLongTextIsShownAsLengths(): void
    {
        $long = str_repeat('é', 501);
        $this->settings()->save('general', ['footer' => 'Short footer', 'site_name' => $long, 'ratio' => 2]);

        self::assertSame([
            'footer'    => ['changed' => true, 'from_len' => null, 'to_len' => 12],
            'site_name' => ['changed' => true, 'from_len' => 4, 'to_len' => 501],
            'ratio'     => ['from' => 1.5, 'to' => 2.0],
        ], $this->event(0)->changes);
        self::assertStringNotContainsString('Short footer', json_encode($this->event(0)->changes, JSON_THROW_ON_ERROR));
    }

    public function testEnvBackedSecretRuntimeSettingIsMasked(): void
    {
        $guard = new RuntimeSettingAdminGuard(new RuntimeSettingRegistry([
            new RuntimeSettingDefinition('general.site_name', RuntimeSettingType::String, RuntimeSettingSource::DbThenEnv, secret: true, validator: new SingleLineString()),
            new RuntimeSettingDefinition('general.homepage', RuntimeSettingType::String, RuntimeSettingSource::DbThenEnv, validator: new SingleLineString()),
        ]));
        $this->settings($guard)->save('general', ['site_name' => 'env-backed-value', 'homepage' => 'https://example.test']);

        self::assertSame([
            'site_name' => ['changed' => true],
            'homepage'  => ['from' => null, 'to' => 'https://example.test'],
        ], $this->event(0)->changes);
        $this->assertNoSecretLeaked('env-backed-value');
    }

    public function testRowsThatHoldASecretStayMasked(): void
    {
        $at = new DateTimeImmutable('2026-11-01');
        // A field switched from secret to plain in code: its row still holds the old secret.
        $this->store((new SettingValue('mailer', 'from_name', $at))->storeSecret('old-secret-value', $at));
        // An encrypted value that could not be decrypted, on a plain field.
        $encrypted = new SettingValue('mailer', 'test_recipient', $at);
        $encrypted->setSecretValue('ENC:ciphertext-that-does-not-decrypt');
        $this->store($encrypted);
        // A field switched from plain to secret: its row still holds the old plain value.
        $this->store((new SettingValue('mailer', 'dsn', $at))->storeValue('plain-old-value', $at));

        $this->settings()->save('mailer', ['from_name' => 'New name', 'test_recipient' => 'ops@example.test', 'dsn' => self::SECRET]);

        self::assertSame([
            'from_name'      => ['changed' => true],
            'test_recipient' => ['changed' => true],
            'dsn'            => ['changed' => true],
        ], $this->event(0)->changes);
        foreach (['old-secret-value', 'ciphertext-that-does-not-decrypt', 'plain-old-value', self::SECRET] as $value) {
            $this->assertNoSecretLeaked($value);
        }
    }

    public function testNoStateIsKeptBetweenSavesOfALongRunningWorker(): void
    {
        $settings = $this->settings();
        $settings->save('mailer', ['from' => 'ops@example.test', 'dsn' => self::SECRET]);
        $settings->reset();
        $settings->save('general', ['mode' => 'dark']);
        $settings->save('general', ['mode' => 'light']);

        self::assertSame(['mode' => ['from' => 'light', 'to' => 'dark']], $this->event(1)->changes);
        self::assertSame(['mode' => ['from' => 'dark', 'to' => 'light']], $this->event(2)->changes);
        // Nothing of the first save stays on the service once the saves are done.
        foreach ((new ReflectionObject($settings))->getProperties() as $property) {
            if (!$property->isReadOnly()) {
                $dump = print_r($property->getValue($settings), true);
                self::assertStringNotContainsString('REDACTED', $dump, $property->getName());
                self::assertStringNotContainsString('ops@example.test', $dump, $property->getName());
            }
        }
    }

    private function store(SettingValue $row): void
    {
        $this->repository->rows[spl_object_id($row)] = $row;
    }

    private function assertNoSecretLeaked(string $value): void
    {
        $events = json_encode(array_map(static fn (object $e): array => (array) $e, $this->dispatcher->events), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($value, $events);
        self::assertStringNotContainsString($value, json_encode($this->logger->records, JSON_THROW_ON_ERROR));
    }

    private function event(int $index): SettingsChangedEvent
    {
        $event = $this->dispatcher->events[$index];
        self::assertInstanceOf(SettingsChangedEvent::class, $event);

        return $event;
    }

    private function settings(?RuntimeSettingAdminGuard $guard = null): InstanceSettings
    {
        return new InstanceSettings(
            $this->repository,
            new SettingsSectionRegistry([new MailerFixtureSection(), new GeneralFixtureSection()]),
            new ValueNormalizer(Validation::createValidator()),
            $this->dispatcher,
            logger: $this->logger,
            runtimeSettings: $guard,
        );
    }
}
