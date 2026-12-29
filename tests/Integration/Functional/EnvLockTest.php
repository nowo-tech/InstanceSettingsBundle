<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Functional;

use Nowo\InstanceSettingsBundle\Command\ImportSettingsCommand;
use Nowo\InstanceSettingsBundle\Exception\InvalidSettingValueException;
use Nowo\InstanceSettingsBundle\Portability\ConfigPortability;
use Nowo\InstanceSettingsBundle\Portability\JsonUploadReader;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Seed\FallbackSeeder;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\LockSource;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackImportFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function file_put_contents;
use function json_encode;
use function preg_replace;
use function sprintf;

use const JSON_THROW_ON_ERROR;

/**
 * 1.28 (REQ-RUNTIME-004 env-lock): a plain field whose section yields a {@see SettingFallback::locked()}
 * fallback with a value takes that value, is shown read-only with the source named (never another value), and a save
 * that changes it is refused; the stored row is kept and applies again once the source is unset.
 */
final class EnvLockTest extends KernelTestCase
{
    private const PAGE = '/admin/settings/sections/slack_import';

    public function testTheLockedValueIsTheEffectiveValueAndTheStoredRowIsKept(): void
    {
        $kernel   = $this->kernel();
        $settings = $this->settings($kernel);
        $settings->save('slack_import', ['app_mode' => 'distributed']);

        LockSource::set(SlackImportFixtureSection::ENV, 'internal');
        self::assertSame('internal', $settings->get('slack_import.app_mode'));
        self::assertSame('internal', $settings->getSection('slack_import')['app_mode']);
        self::assertTrue($settings->isOverridden('slack_import.app_mode'), 'the stored row is untouched');

        LockSource::set(SlackImportFixtureSection::ENV, '');
        self::assertSame('distributed', $settings->get('slack_import.app_mode'), 'an empty source is no lock');
        LockSource::clear(SlackImportFixtureSection::ENV);
        self::assertSame('distributed', $settings->get('slack_import.app_mode'));
    }

    public function testTheFormShowsALockedRowReadOnlyWithItsSourceAndIgnoresAPostedValue(): void
    {
        $kernel = $this->kernel();
        $this->settings($kernel)->save('slack_import', ['app_mode' => 'distributed']);
        LockSource::set(SlackImportFixtureSection::ENV, 'internal');

        $client  = $this->client($kernel);
        $crawler = $client->request('GET', self::PAGE);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $row = $crawler->filter('[data-nowo-instance-settings-env-locked="app_mode"]');
        self::assertCount(1, $row);
        self::assertCount(1, $row->filter('select[name="settings_section[app_mode]"][disabled]'));
        self::assertCount(1, $row->filter('option[value="internal"][selected]'), 'the locked value is shown');
        self::assertStringContainsString('Set by IS_TEST_SLACK_APP_MODE in the server environment: change it there.', $row->html());
        self::assertCount(0, $crawler->filter('[data-nowo-instance-settings-env-locked="batch_size"]'), 'an ordinary fallback locks nothing');

        $token = $crawler->filter('input[name="settings_section[_token]"]')->attr('value');
        $client->request('POST', self::PAGE, ['settings_section' => ['_token' => $token, 'app_mode' => 'distributed', 'enabled' => '1', 'batch_size' => '80']]);
        self::assertSame(302, $client->getResponse()->getStatusCode());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame(80, $settings->getInt('slack_import.batch_size'), 'the other fields save');
        LockSource::clear(SlackImportFixtureSection::ENV);
        self::assertSame('distributed', $settings->get('slack_import.app_mode'), 'the tampered value was ignored, the row kept');
    }

    public function testAnApiSaveDropsTheLockedValueAndRefusesAnyOther(): void
    {
        $kernel   = $this->kernel();
        $settings = $this->settings($kernel);
        LockSource::set(SlackImportFixtureSection::ENV, 'distributed');

        self::assertSame(['batch_size'], $settings->save('slack_import', ['app_mode' => 'distributed', 'batch_size' => 60]), 'the same value: dropped, never written');
        self::assertFalse($settings->isOverridden('slack_import.app_mode'));

        try {
            $settings->save('slack_import', ['app_mode' => 'internal', 'batch_size' => 70]);
            self::fail('a change of a locked field is refused');
        } catch (InvalidSettingValueException $e) {
            self::assertSame(['app_mode' => [sprintf(InstanceSettings::LOCKED_MESSAGE, 'IS_TEST_SLACK_APP_MODE')]], $e->violations);
        }
        $settings->reset();
        self::assertSame(60, $settings->getInt('slack_import.batch_size'), 'nothing of a refused save');
        self::assertFalse($settings->isOverridden('slack_import.app_mode'));
    }

    public function testALockedControllerDecidesTheVisibilityOfItsDependentRow(): void
    {
        $kernel = $this->kernel();
        LockSource::set(SlackImportFixtureSection::ENABLED_ENV, '1');
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', self::PAGE);
        self::assertCount(1, $crawler->filter('input[name="settings_section[enabled]"][disabled][checked]'));

        // The switch is not submitted (disabled): the batch size stays visible, so its typed value is validated and saved.
        $token = $crawler->filter('input[name="settings_section[_token]"]')->attr('value');
        $client->request('POST', self::PAGE, ['settings_section' => ['_token' => $token, 'app_mode' => 'internal', 'batch_size' => '9999']]);
        self::assertSame(422, $client->getResponse()->getStatusCode(), 'visible for the locked value, so validated');
        $client->request('POST', self::PAGE, ['settings_section' => ['_token' => $token, 'app_mode' => 'internal', 'batch_size' => '90']]);
        self::assertSame(302, $client->getResponse()->getStatusCode());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame(90, $settings->getInt('slack_import.batch_size'));
        self::assertTrue($settings->getBool('slack_import.enabled'));
        self::assertFalse($settings->isOverridden('slack_import.enabled'), 'the locked switch is never written');
    }

    public function testALockedValueTheFieldRefusesOnlyBreaksItsKey(): void
    {
        // Audit ZRU-L4: the page still renders, the key reads its stored value and stays locked, the others save.
        $kernel = $this->kernel();
        $this->settings($kernel)->save('slack_import', ['app_mode' => 'distributed']);
        LockSource::set(SlackImportFixtureSection::ENV, 's3cr3t-looking');

        $client  = $this->client($kernel);
        $crawler = $client->request('GET', self::PAGE);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('[data-nowo-instance-settings-env-locked="app_mode"] select[disabled] option[value="distributed"][selected]'));
        self::assertStringNotContainsString('s3cr3t', (string) $client->getResponse()->getContent());

        $token = $crawler->filter('input[name="settings_section[_token]"]')->attr('value');
        $client->request('POST', self::PAGE, ['settings_section' => ['_token' => $token, 'app_mode' => 'internal', 'enabled' => '1', 'batch_size' => '85']]);
        self::assertSame(302, $client->getResponse()->getStatusCode());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame('distributed', $settings->get('slack_import.app_mode'));
        self::assertSame(85, $settings->getInt('slack_import.batch_size'));
    }

    public function testExportLeavesALockedFieldOutAndImportSkipsIt(): void
    {
        // Audit ZRU-L2: the file never carries the environment's value, and a file that carries a locked field imports
        // the other fields and reports the locked one (key and source only).
        $kernel = $this->kernel();
        $this->settings($kernel)->save('slack_import', ['app_mode' => 'distributed', 'batch_size' => 60]);
        LockSource::set(SlackImportFixtureSection::ENV, 'internal');
        $portability = $this->container($kernel)->get(ConfigPortability::class);
        self::assertInstanceOf(ConfigPortability::class, $portability);

        $export = $portability->export(['slack_import']);
        self::assertIsArray($export['settings']);
        self::assertSame(['enabled' => false, 'batch_size' => 60], $export['settings']['slack_import']);

        $payload = ['schema' => 'nowo-instance-settings', 'version' => 1, 'settings' => ['slack_import' => ['app_mode' => 'distributed', 'batch_size' => 99]]];
        $result  = $portability->import($payload, true);
        self::assertSame(['slack_import' => ['batch_size']], $result->changes);
        self::assertSame(['slack_import.app_mode' => SlackImportFixtureSection::ENV], $result->skipped);
        $result = $portability->import($payload);
        self::assertSame(['slack_import' => ['batch_size']], $result->changes);
        self::assertSame(['slack_import.app_mode' => SlackImportFixtureSection::ENV], $result->skipped);

        $only = $portability->import(['schema' => 'nowo-instance-settings', 'version' => 1, 'settings' => ['slack_import' => ['app_mode' => 'distributed']]]);
        self::assertFalse($only->hasChanges());
        self::assertSame(['slack_import.app_mode' => SlackImportFixtureSection::ENV], $only->skipped);

        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame(99, $settings->getInt('slack_import.batch_size'));
        LockSource::clear(SlackImportFixtureSection::ENV);
        self::assertSame('distributed', $settings->get('slack_import.app_mode'), 'the stored row was never touched');
    }

    public function testTheImportCommandAndPageReportTheSkippedKeys(): void
    {
        $kernel = $this->kernel();
        LockSource::set(SlackImportFixtureSection::ENV, 'internal');
        $portability = $this->container($kernel)->get(ConfigPortability::class);
        self::assertInstanceOf(ConfigPortability::class, $portability);
        $file = InstanceSettingsTestKernel::baseDir() . '/locked-import.json';
        file_put_contents($file, json_encode(['schema' => 'nowo-instance-settings', 'version' => 1, 'settings' => ['slack_import' => ['app_mode' => 'distributed', 'batch_size' => 70]]], JSON_THROW_ON_ERROR));

        $tester = new CommandTester(new ImportSettingsCommand($portability, new JsonUploadReader()));
        self::assertSame(Command::SUCCESS, $tester->execute(['file' => $file]));
        self::assertStringContainsString('slack_import.app_mode (set by IS_TEST_SLACK_APP_MODE)', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
        self::assertStringNotContainsString('distributed', $tester->getDisplay());

        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/portability');
        $form    = $crawler->filter('form[name="portability_import"]')->form();
        self::upload($form, 'portability_import[file]', $file);
        $client->submit($form);
        self::assertSame(302, $client->getResponse()->getStatusCode());
        $client->followRedirect();
        self::assertStringContainsString('Not imported, set by the server environment: slack_import.app_mode.', (string) $client->getResponse()->getContent());
    }

    public function testTheSeederStillCopiesALockedValue(): void
    {
        // DB-only migration path: seed while the environment is set, then unset it; the stored copy applies.
        $kernel = $this->kernel();
        LockSource::set(SlackImportFixtureSection::ENV, 'distributed');
        $seeder = $this->container($kernel)->get(FallbackSeeder::class);
        self::assertInstanceOf(FallbackSeeder::class, $seeder);
        $seeder->seed();
        LockSource::clear(SlackImportFixtureSection::ENV);
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame('distributed', $settings->get('slack_import.app_mode'));
        self::assertSame(75, $settings->getInt('slack_import.batch_size'));
    }

    private function kernel(): InstanceSettingsTestKernel
    {
        return $this->bootKernel([], [SlackImportFixtureSection::class => SlackImportFixtureSection::class]);
    }
}
