<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Functional;

use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\LockSource;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackHostFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackImportFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\KernelTestCase;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingLogger;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function substr_count;
use function trim;

/**
 * 1.28 (Beacon D-20261229-14, SlackKit SK-SETTINGS-HOST-FIELDS): `attached_sections: {slack: [slack_import]}` renders
 * and saves the host's `slack_import` fields inside the Slack page. Every attached field keeps its own key, area check,
 * lock, audit line, event and validation; the CSRF token is the page form's; a user who may open the host but not the
 * attached section never sees its fields, and a POST that carries them is refused (deny by default).
 */
final class AttachedSectionsTest extends KernelTestCase
{
    private const HOST  = 'settings_section';
    private const FIELD = 'settings_section[attached:slack_import]';

    public function testTheAttachedFieldsRenderInsideTheHostPageAndTheSectionHasNoTab(): void
    {
        $client  = $this->client($this->kernel());
        $crawler = $client->request('GET', '/admin/settings/sections/slack');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('form[name="' . self::HOST . '"]'), 'one form, one CSRF token');
        self::assertCount(1, $crawler->filter('input[name="' . self::HOST . '[_token]"]'));
        self::assertCount(0, $crawler->filter('input[name="' . self::FIELD . '[_token]"]'), 'no token of its own');
        $fieldset = $crawler->filter('fieldset[data-nowo-instance-settings-attached="slack_import"]');
        self::assertCount(1, $fieldset, 'a native fieldset');
        self::assertSame('Slack import', trim($fieldset->filter('legend')->text()), 'named by its legend');
        self::assertSame($fieldset->attr('id') . '_help', $fieldset->attr('aria-describedby'));
        self::assertSame('How Beacon imports from Slack.', trim($fieldset->filter('[id="' . $fieldset->attr('id') . '_help"]')->text()));
        self::assertCount(1, $fieldset->filter('select[name="' . self::FIELD . '[app_mode]"]'));
        self::assertCount(1, $crawler->filter('input[name="' . self::FIELD . '[_base]"]'), 'its own snapshot token');
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Slack import', $html, 'the attached section label');
        self::assertStringContainsString('How Beacon imports from Slack.', $html, 'its intro');
        self::assertStringContainsString('data-nowo-ui-visible-when-field="' . self::FIELD . '[enabled]"', $html, 'visible_when names the nested field');
        self::assertStringContainsString('data-controller="visible-when"', $html, 'the peer is connected for the nested rows');
        self::assertSame(0, substr_count($html, 'href="/admin/settings/sections/slack_import"'), 'no tab of its own');

        // Its own URL and its own page keep working (hidden from the navigation only).
        $client->request('GET', '/admin/settings/sections/slack_import');
        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testASaveWritesEverySectionUnderItsOwnKeyWithItsOwnAuditAndEvent(): void
    {
        $kernel     = $this->kernel(['logger' => RecordingLogger::class]);
        $events     = [];
        $dispatcher = $this->container($kernel)->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(SettingsChangedEvent::class, static function (SettingsChangedEvent $event) use (&$events): void {
            $events[$event->section] = $event->changedFields;
        });
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/sections/slack');
        $form    = $crawler->filter('form[name="' . self::HOST . '"]')->form();
        self::tick($form, self::FIELD . '[enabled]');
        $client->submit($form, [
            self::HOST . '[workspace]'   => 'Acme',
            self::FIELD . '[app_mode]'   => 'distributed',
            self::FIELD . '[batch_size]' => '120',
        ]);

        self::assertSame(302, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());
        self::assertSame('/admin/settings/sections/slack', $client->getResponse()->headers->get('Location'));
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame('Acme', $settings->get('slack.workspace'));
        self::assertSame('distributed', $settings->get('slack_import.app_mode'), 'read through the normal API by its own key');
        self::assertSame(120, $settings->getInt('slack_import.batch_size'));
        self::assertTrue($settings->getBool('slack_import.enabled'));
        $rows = $this->connection($kernel)->fetchAllAssociative("SELECT section, name FROM instance_setting_value WHERE section IN ('slack', 'slack_import') ORDER BY section, name");
        self::assertSame([
            ['section' => 'slack', 'name' => 'workspace'],
            ['section' => 'slack_import', 'name' => 'app_mode'],
            ['section' => 'slack_import', 'name' => 'batch_size'],
            ['section' => 'slack_import', 'name' => 'enabled'],
        ], $rows, 'no prefix: each field under its own section');
        self::assertSame(['slack' => ['workspace'], 'slack_import' => ['app_mode', 'enabled', 'batch_size']], $events, 'one event per section');

        $logger = $this->container($kernel)->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);
        self::assertStringContainsString('"section":"slack","fields":"workspace"', $logger->dump());
        self::assertStringContainsString('"section":"slack_import","fields":"app_mode,enabled,batch_size"', $logger->dump());

        $client->followRedirect();
        self::assertStringContainsString('Settings saved.', (string) $client->getResponse()->getContent());
    }

    public function testAnAttachedSectionTheUserMayNotOpenIsNeitherRenderedNorAccepted(): void
    {
        $kernel = $this->kernel(config: ['security' => ['area_roles' => ['slack_import' => ['ROLE_SUPER_ADMIN'], '_portability' => ['ROLE_SUPER_ADMIN']]]]);

        $admin   = $this->client($kernel, 'admin');
        $crawler = $admin->request('GET', '/admin/settings/sections/slack');
        self::assertSame(200, $admin->getResponse()->getStatusCode(), 'the host stays open');
        self::assertCount(0, $crawler->filter('[data-nowo-instance-settings-attached]'), 'no fieldset');
        self::assertStringNotContainsString('slack_import', (string) $admin->getResponse()->getContent());
        $token = $crawler->filter('input[name="' . self::HOST . '[_token]"]')->attr('value');

        // A forged POST carrying the attached fields (with the page's valid CSRF token): refused, nothing saved.
        $admin->request('POST', '/admin/settings/sections/slack', [self::HOST => [
            '_token'                => $token,
            'workspace'             => 'Forged',
            'attached:slack_import' => ['_present' => '1', 'app_mode' => 'distributed'],
        ]]);
        self::assertSame(422, $admin->getResponse()->getStatusCode());
        self::assertStringContainsString('This form should not contain extra fields.', (string) $admin->getResponse()->getContent());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertFalse($settings->isOverridden('slack.workspace'), 'deny by default: not even the host field');
        self::assertFalse($settings->isOverridden('slack_import.app_mode'));

        // Its own page keeps its own area check.
        $admin->request('GET', '/admin/settings/sections/slack_import');
        self::assertSame(403, $admin->getResponse()->getStatusCode());

        // A user holding both areas sees and saves both.
        $super   = $this->client($kernel, 'super');
        $crawler = $super->request('GET', '/admin/settings/sections/slack');
        self::assertCount(1, $crawler->filter('[data-nowo-instance-settings-attached="slack_import"]'));
        $super->submit($crawler->filter('form[name="' . self::HOST . '"]')->form(), [self::FIELD . '[app_mode]' => 'distributed']);
        self::assertSame(302, $super->getResponse()->getStatusCode());
        $settings->reset();
        self::assertSame('distributed', $settings->get('slack_import.app_mode'));
    }

    public function testARefusedAttachedValueSavesNothingAndShowsTheErrorInItsFieldset(): void
    {
        $kernel  = $this->kernel();
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/sections/slack');
        $form    = $crawler->filter('form[name="' . self::HOST . '"]')->form();
        self::tick($form, self::FIELD . '[enabled]');
        $client->submit($form, [self::HOST . '[workspace]' => 'Acme', self::FIELD . '[batch_size]' => '9999']);

        self::assertSame(422, $client->getResponse()->getStatusCode());
        $crawler = $client->getCrawler();
        self::assertStringContainsString('This value should be between 1 and 500.', $crawler->filter('[data-nowo-instance-settings-attached="slack_import"]')->html());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertFalse($settings->isOverridden('slack.workspace'), 'all or nothing');
        self::assertFalse($settings->isOverridden('slack_import.enabled'));
    }

    public function testARefusedHostValueSavesNothingOfTheAttachedSection(): void
    {
        $kernel  = $this->kernel();
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/sections/slack');
        $client->submit($crawler->filter('form[name="' . self::HOST . '"]')->form(), [self::HOST . '[workspace]' => 'A workspace name far too long', self::FIELD . '[app_mode]' => 'distributed']);

        self::assertSame(422, $client->getResponse()->getStatusCode());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertFalse($settings->isOverridden('slack_import.app_mode'));
    }

    public function testALockSetAfterThePageOpenedIgnoresThePostedValue(): void
    {
        $kernel  = $this->kernel();
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/sections/slack');
        $form    = $crawler->filter('form[name="' . self::HOST . '"]')->form();
        // The form accepts the choice; the environment locks it meanwhile, so the store refuses the attached section.
        LockSource::set(SlackImportFixtureSection::ENV, 'internal');
        $client->submit($form, [self::HOST . '[workspace]' => 'Acme', self::FIELD . '[app_mode]' => 'distributed']);

        self::assertSame(302, $client->getResponse()->getStatusCode(), 'the row is disabled now: the posted value is ignored, not refused');
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame('Acme', $settings->get('slack.workspace'));
        self::assertFalse($settings->isOverridden('slack_import.app_mode'), 'a locked field is never written');
        self::assertSame('internal', $settings->get('slack_import.app_mode'));
    }

    public function testAConflictInTheAttachedSectionIsA409AndSavesNothing(): void
    {
        $kernel  = $this->kernel();
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/sections/slack');
        $form    = $crawler->filter('form[name="' . self::HOST . '"]')->form();

        // Another editor changes the batch size after the page was opened; this editor changes it too.
        $this->settings($kernel)->save('slack_import', ['batch_size' => 200]);
        self::tick($form, self::FIELD . '[enabled]');
        $client->submit($form, [self::HOST . '[workspace]' => 'Acme', self::FIELD . '[batch_size]' => '300']);

        self::assertSame(409, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('changed this setting after you opened the page', $client->getCrawler()->filter('[data-nowo-instance-settings-attached="slack_import"]')->html());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame(200, $settings->getInt('slack_import.batch_size'), 'the other editor\'s value stays');
        self::assertFalse($settings->isOverridden('slack_import.enabled'));
        self::assertFalse($settings->isOverridden('slack.workspace'), 'the host section is rolled back with it');
    }

    public function testAPostWithoutTheFieldsetLeavesTheAttachedSectionAsStored(): void
    {
        $kernel = $this->kernel();
        $this->settings($kernel)->save('slack_import', ['app_mode' => 'distributed', 'enabled' => true]);
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', '/admin/settings/sections/slack');
        $form    = $crawler->filter('form[name="' . self::HOST . '"]')->form();
        foreach (['_present', '_base', 'app_mode', 'enabled', 'batch_size'] as $name) {
            $form->remove(self::FIELD . '[' . $name . ']');
        }
        $client->submit($form, [self::HOST . '[workspace]' => 'Acme']);

        self::assertSame(302, $client->getResponse()->getStatusCode());
        $settings = $this->settings($kernel);
        $settings->reset();
        self::assertSame('Acme', $settings->get('slack.workspace'));
        self::assertSame('distributed', $settings->get('slack_import.app_mode'), 'never cleared by an older page');
        self::assertTrue($settings->getBool('slack_import.enabled'));
    }

    public function testWorkerModeTwoRequestsOfTwoUsersShareNothing(): void
    {
        $kernel = $this->kernel(config: ['security' => ['area_roles' => ['slack_import' => ['ROLE_SUPER_ADMIN'], '_portability' => ['ROLE_SUPER_ADMIN']]]], workerNoReset: true);

        $super = $this->client($kernel, 'super');
        $page  = $super->request('GET', '/admin/settings/sections/slack');
        $super->submit($page->filter('form[name="' . self::HOST . '"]')->form(), [self::FIELD . '[app_mode]' => 'distributed']);
        self::assertSame(302, $super->getResponse()->getStatusCode());

        // Same kernel, no services resetter between the requests: the next user's page is built for that user only.
        $admin   = $this->client($kernel, 'admin');
        $crawler = $admin->request('GET', '/admin/settings/sections/slack');
        self::assertSame(200, $admin->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('[data-nowo-instance-settings-attached]'));

        LockSource::set(SlackImportFixtureSection::ENV, 'internal');
        $crawler = $super->request('GET', '/admin/settings/sections/slack');
        self::assertCount(1, $crawler->filter('select[name="' . self::FIELD . '[app_mode]"][disabled]'), 'the lock is read per request, never kept');
        LockSource::clear(SlackImportFixtureSection::ENV);
        $crawler = $super->request('GET', '/admin/settings/sections/slack');
        self::assertCount(0, $crawler->filter('select[name="' . self::FIELD . '[app_mode]"][disabled]'));
        self::assertCount(1, $crawler->filter('select[name="' . self::FIELD . '[app_mode]"] option[value="distributed"][selected]'), 'the stored value applies again');
    }

    /**
     * @param array<string, string> $services
     * @param array<string, mixed> $config
     */
    private function kernel(array $services = [], array $config = [], bool $workerNoReset = false): InstanceSettingsTestKernel
    {
        return $this->bootKernel(
            ['attached_sections' => ['slack' => ['slack_import']]] + $config,
            [SlackHostFixtureSection::class => SlackHostFixtureSection::class, SlackImportFixtureSection::class => SlackImportFixtureSection::class] + $services,
            workerNoReset: $workerNoReset,
        );
    }
}
