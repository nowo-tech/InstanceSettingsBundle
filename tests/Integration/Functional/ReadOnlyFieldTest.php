<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Functional;

use Nowo\InstanceSettingsBundle\Command\ImportSettingsCommand;
use Nowo\InstanceSettingsBundle\Portability\ConfigPortability;
use Nowo\InstanceSettingsBundle\Portability\JsonUploadReader;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\AttachedReadOnlyFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\ConnectedAppFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\EmbedHostController;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\ReadOnlyGroupsFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackHostFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function array_replace_recursive;
use function file_put_contents;
use function json_encode;
use function preg_replace;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * 1.29 ({@see SettingField::withReadOnly()}): the value is text in the page, no form
 * and no import writes it, and application code still does.
 */
final class ReadOnlyFieldTest extends KernelTestCase
{
    private const PAGE = '/admin/settings/sections/connected';

    /** The fixture has an expiring secret. */
    private const EXPIRY = ['expiring_secrets' => ['enabled' => true, 'timezone' => 'UTC']];

    private const POSTED = ['workspace' => 'Forged', 'team' => 'Forged', 'plan' => 'paid', 'verified' => '1'];

    private const STORED = ['workspace' => 'Acme', 'team' => 'Core', 'plan' => 'free', 'verified' => false];

    public function testThePageShowsTextInsteadOfAControl(): void
    {
        $kernel = $this->kernel();
        $client = $this->client($kernel);

        $crawler = $client->request('GET', self::PAGE);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertCount(0, self::row($crawler, 'workspace'), 'left out while empty');
        self::assertCount(0, self::row($crawler, 'plan'));
        $team = self::row($crawler, 'team');
        self::assertSame(['group', $team->filter('.nowo-instance-settings-read-only__label')->attr('id')], [$team->attr('role'), $team->attr('aria-labelledby')]);
        self::assertSame('Not connected yet', trim(self::row($crawler, 'team')->filter('.nowo-instance-settings-read-only__value--empty')->text()));
        self::assertSame('No', trim(self::row($crawler, 'verified')->filter('.nowo-instance-settings-read-only__value')->text()));

        $this->settings($kernel)->save('connected', ['workspace' => 'Acme <script>', 'team' => 'Core', 'plan' => 'paid', 'verified' => true]);
        $crawler = $client->request('GET', self::PAGE);
        $row     = self::row($crawler, 'workspace');
        self::assertSame('Connected workspace', trim($row->filter('span')->text()));
        self::assertSame('Acme <script>', trim($row->filter('#settings_section_workspace')->text()), 'escaped');
        self::assertStringContainsString('Filled in by the connection test.', $row->text());
        self::assertSame('Paid plan', trim(self::row($crawler, 'plan')->filter('.nowo-instance-settings-read-only__value')->text()), 'the label of the choice');
        self::assertSame('Yes', trim(self::row($crawler, 'verified')->filter('.nowo-instance-settings-read-only__value')->text()));
        self::assertCount(0, $crawler->filter('.nowo-instance-settings-read-only__value--empty'));
        foreach (['workspace', 'team', 'plan', 'verified'] as $name) {
            self::assertCount(0, $crawler->filter('[name="settings_section[' . $name . ']"]'), $name . ': no control');
            self::assertCount(0, self::row($crawler, $name)->filter('input, select, textarea, button'), $name);
        }
        self::assertSame('#112233', trim(self::row($crawler, 'accent')->filter('p')->first()->text()), 'a read-only colour shows its effective value');
        self::assertCount(1, $crawler->filter('link[href*="nowo-instance-settings"]'), 'the bundle stylesheet');
    }

    public function testAPostedValueIsIgnoredOnThePage(): void
    {
        $kernel = $this->kernel();
        $client = $this->client($kernel);

        // Empty and required, and nothing blocks the save of the other field.
        $client->request('POST', self::PAGE, ['settings_section' => ['channel' => 'general'] + self::POSTED + $this->formValues($client->request('GET', self::PAGE))]);
        self::assertSame(302, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertValues($kernel, ['channel' => 'general', 'workspace' => null, 'team' => null, 'plan' => null, 'verified' => false]);
        self::assertFalse($this->settings($kernel)->isOverridden('connected.verified'), 'not even written with its default');

        $this->settings($kernel)->save('connected', self::STORED);
        $client->request('POST', self::PAGE, ['settings_section' => ['channel' => 'random'] + self::POSTED + $this->formValues($client->request('GET', self::PAGE))]);
        self::assertSame(302, $client->getResponse()->getStatusCode());
        $this->assertValues($kernel, ['channel' => 'random'] + self::STORED);
    }

    public function testAValueTheApplicationWritesMeanwhileIsNoConflict(): void
    {
        $kernel = $this->kernel();
        $client = $this->client($kernel);
        $values = $this->formValues($client->request('GET', self::PAGE));

        $this->settings($kernel)->save('connected', self::STORED);
        $client->request('POST', self::PAGE, ['settings_section' => ['channel' => 'general'] + self::POSTED + $values]);

        self::assertSame(302, $client->getResponse()->getStatusCode(), 'no "changed by somebody else"');
        $this->assertValues($kernel, ['channel' => 'general'] + self::STORED);
    }

    public function testARefusedFormStillShowsTheStoredValue(): void
    {
        $kernel = $this->kernel();
        $this->settings($kernel)->save('connected', self::STORED);
        $client = $this->client($kernel);

        $crawler = $client->request('POST', self::PAGE, ['settings_section' => ['_token' => 'forged', 'channel' => 'general'] + self::POSTED]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertSame('Acme', trim(self::row($crawler, 'workspace')->filter('p')->first()->text()));
        self::assertStringNotContainsString('Forged', (string) $client->getResponse()->getContent());
    }

    public function testAPostedValueIsIgnoredInAnAttachedSection(): void
    {
        $kernel = $this->bootKernel(['attached_sections' => ['slack' => ['slack_state']]], [SlackHostFixtureSection::class => SlackHostFixtureSection::class, AttachedReadOnlyFixtureSection::class => AttachedReadOnlyFixtureSection::class]);
        $client = $this->client($kernel);
        $page   = '/admin/settings/sections/slack';

        $crawler = $client->request('GET', $page);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('Not connected yet', trim(self::row($crawler, 'workspace')->filter('p')->first()->text()), 'the theme reaches the fieldset');
        self::assertCount(0, $crawler->filter('[name="settings_section[attached:slack_state][workspace]"]'));
        $values = array_replace_recursive($this->formValues($crawler), ['attached:slack_state' => ['note' => 'typed', 'workspace' => 'Forged']]);
        $client->request('POST', $page, ['settings_section' => $values]);

        self::assertSame(302, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame('typed', $settings->get('slack_state.note'));
        self::assertNull($settings->get('slack_state.workspace'));
    }

    public function testAPostedValueIsIgnoredInAnEmbeddedSection(): void
    {
        $kernel = $this->bootKernel(self::EXPIRY, [ConnectedAppFixtureSection::class => ConnectedAppFixtureSection::class, EmbedHostController::class => EmbedHostController::class], routes: static function (RoutingConfigurator $routes): void {
            $routes->import('.', 'nowo_instance_settings');
            $routes->add('host_connected', '/host/connected')->controller([EmbedHostController::class, 'connected'])->methods(['GET', 'POST']);
        });
        $this->settings($kernel)->save('connected', self::STORED);
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/host/connected');
        self::assertSame('Acme', trim(self::row($crawler, 'workspace')->filter('p')->first()->text()));
        $client->request('POST', '/host/connected', ['settings_section' => ['channel' => 'general'] + self::POSTED + $this->formValues($crawler)]);

        self::assertSame(302, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        $this->assertValues($kernel, ['channel' => 'general'] + self::STORED);
    }

    public function testAnExportLeavesItOutAndAnImportSkipsAndReportsIt(): void
    {
        $kernel = $this->kernel();
        $this->settings($kernel)->save('connected', ['channel' => 'general'] + self::STORED);
        $portability = $this->container($kernel)->get(ConfigPortability::class);
        self::assertInstanceOf(ConfigPortability::class, $portability);
        $export = $portability->export(['connected']);
        self::assertIsArray($export['settings']);
        self::assertSame(['channel' => 'general'], $export['settings']['connected']);

        $skipped = ['connected.workspace', 'connected.plan'];
        // An invalid value for a read-only field is skipped like any other: it is never read.
        $payload = self::payload(['channel' => 'random', 'workspace' => 'Forged', 'plan' => 'nope']);
        foreach ([true, false] as $dryRun) {
            $result = $portability->import($payload, $dryRun);
            self::assertSame(['connected' => ['channel']], $result->changes);
            self::assertSame($skipped, $result->readOnly);
            self::assertSame([], $result->skipped);
        }
        $only = $portability->import(self::payload(['workspace' => 'Forged']));
        self::assertFalse($only->hasChanges());
        self::assertSame(['connected.workspace'], $only->readOnly);
        $this->assertValues($kernel, ['channel' => 'random'] + self::STORED);
    }

    public function testTheImportCommandAndPageReportIt(): void
    {
        $kernel      = $this->kernel();
        $portability = $this->container($kernel)->get(ConfigPortability::class);
        self::assertInstanceOf(ConfigPortability::class, $portability);
        $file = InstanceSettingsTestKernel::baseDir() . '/read-only-import.json';
        file_put_contents($file, json_encode(self::payload(['channel' => 'general', 'workspace' => 'Forged']), JSON_THROW_ON_ERROR));

        $tester = new CommandTester(new ImportSettingsCommand($portability, new JsonUploadReader()));
        self::assertSame(Command::SUCCESS, $tester->execute(['file' => $file]));
        self::assertStringContainsString('Not imported, filled in by the application: connected.workspace.', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
        self::assertStringNotContainsString('Forged', $tester->getDisplay());

        $client = $this->client($kernel);
        $form   = $client->request('GET', '/admin/settings/portability')->filter('form[name="portability_import"]')->form();
        self::upload($form, 'portability_import[file]', $file);
        $client->submit($form);
        self::assertSame(302, $client->getResponse()->getStatusCode());
        $client->followRedirect();
        self::assertStringContainsString('Not imported, filled in by the application: connected.workspace.', (string) $client->getResponse()->getContent());
        $this->assertValues($kernel, ['channel' => 'general', 'workspace' => null]);
    }

    public function testASubtabWithOnlyLeftOutFieldsIsNotShown(): void
    {
        $kernel = $this->kernel(['web_ui' => ['section_layout' => 'tabs']], ReadOnlyGroupsFixtureSection::class);
        $client = $this->client($kernel);

        $crawler = $client->request('GET', self::PAGE);
        self::assertCount(2, $crawler->filter('[data-nowo-instance-settings-group-panel]'));
        self::assertCount(0, $crawler->filter('[data-nowo-instance-settings-group-panel="state"]'));

        $this->settings($kernel)->save('connected', ['workspace' => 'Acme']);
        $crawler = $client->request('GET', self::PAGE);
        self::assertCount(1, self::row($crawler->filter('[data-nowo-instance-settings-group-panel="state"]'), 'workspace'));
    }

    private static function row(Crawler $crawler, string $field): Crawler
    {
        return $crawler->filter('[data-nowo-instance-settings-read-only="' . $field . '"]');
    }

    /**
     * @return array<string, mixed>
     */
    private function formValues(Crawler $crawler): array
    {
        $values = $crawler->filter('form[name="settings_section"]')->form()->getPhpValues()['settings_section'];
        self::assertIsArray($values);

        return $values;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function payload(array $values): array
    {
        return ['schema' => 'nowo-instance-settings', 'version' => 1, 'settings' => ['connected' => $values]];
    }

    /**
     * @param array<string, mixed> $expected
     */
    private function assertValues(InstanceSettingsTestKernel $kernel, array $expected): void
    {
        $settings = $this->settings($kernel);
        $settings->reset();
        foreach ($expected as $name => $value) {
            self::assertSame($value, $settings->get('connected.' . $name), $name);
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param class-string $section
     */
    private function kernel(array $config = [], string $section = ConnectedAppFixtureSection::class): InstanceSettingsTestKernel
    {
        return $this->bootKernel($config + self::EXPIRY, [$section => $section]);
    }
}
