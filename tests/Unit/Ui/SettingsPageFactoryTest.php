<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Ui;

use Nowo\InstanceSettingsBundle\Section\SettingsNotice;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\GeneralFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\IntroFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\MailerFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Support\PageFixtures;
use Nowo\InstanceSettingsBundle\Ui\SectionNavigation;
use Nowo\InstanceSettingsBundle\Ui\SettingsPageFactory;
use Nowo\InstanceSettingsBundle\Ui\SettingsPages;
use Nowo\UiKitBundle\Form\VisibleWhen;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\SettingsSection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormView;
use Symfony\Component\Translation\TranslatableMessage;

final class SettingsPageFactoryTest extends TestCase
{
    public function testSectionPage(): void
    {
        $form   = new FormView();
        $action = Action::view('/x', 'Test');
        $page   = PageFixtures::factory()->section(['mailer' => new MailerFixtureSection(), 'general' => new GeneralFixtureSection()], 'mailer', $form, [$action], true);

        self::assertSame('mailer', $page->current);
        self::assertTrue($page->hasTabs());
        self::assertSame('/nowo_instance_settings_section?section=general', $page->sections[1]->href);
        self::assertSame($form, $page->sections[0]->form);
        self::assertNull($page->sections[1]->form);
        self::assertSame([$action], $page->sections[0]->actions);
        self::assertSame([], $page->sections[1]->actions);
        self::assertInstanceOf(Label::class, $page->sections[0]->intro);
        self::assertSame('mailer.intro', $page->sections[0]->intro->key);
        self::assertNull($page->sections[1]->intro);
        self::assertSame('config', $page->sections[0]->icon);
        self::assertInstanceOf(Label::class, $page->sections[0]->label);
        self::assertSame('app', $page->sections[0]->label->domain);
        self::assertSame('export', $page->header->actions[0]->kind);
        self::assertSame('NowoInstanceSettingsBundle', $page->bundle);

        self::assertSame([], PageFixtures::factory()->section(['mailer' => new MailerFixtureSection()], 'mailer', $form)->header->actions);
    }

    public function testVisibleWhenPeerIsScopedToTheSectionNotThePageRoot(): void
    {
        // 1.25.1: the peer is connected inside the section (the template), never on the page root: a host embedding only
        // `#nowo-ui-settings-<id>` keeps the toggles and the peer is never bound twice.
        $row                    = new FormView();
        $row->vars['row_attr']  = VisibleWhen::attributes('settings[provider]', ['smtp']);
        $form                   = new FormView();
        $form->children['host'] = $row;

        self::assertSame(['data-controller' => 'visible-when'], SettingsPageFactory::visibleWhenContainer($form));
        self::assertSame([], SettingsPageFactory::visibleWhenContainer(new FormView()));

        $sections = ['mailer' => new MailerFixtureSection()];
        $page     = PageFixtures::factory()->section($sections, 'mailer', $form);
        self::assertArrayNotHasKey('data-controller', $page->attributes);
        $embedded = PageFixtures::factory()->embeddedSection(['mailer' => ['section' => $sections['mailer'], 'href' => '/host/mailer']], 'mailer', $form);
        self::assertArrayNotHasKey('data-controller', $embedded->attributes);
    }

    public function testHiddenSectionsLeaveTheTabBarButKeepTheirOwnPage(): void
    {
        // 1.16: web_ui.navigation_hidden is presentation only; the current page of a hidden section still renders.
        $sections = ['mailer' => new MailerFixtureSection(), 'general' => new GeneralFixtureSection()];
        $factory  = new SettingsPageFactory(PageFixtures::urlGeneratorForTests(), new SettingsPages(), new SectionNavigation(hidden: ['mailer']));
        $form     = new FormView();

        $page = $factory->section($sections, 'general', $form);
        self::assertSame(['general'], array_map(static fn (SettingsSection $s): string => $s->id, $page->sections), 'no tab for the hidden section');
        self::assertFalse($page->hasTabs());

        $own = $factory->section($sections, 'mailer', $form);
        self::assertSame(['mailer', 'general'], array_map(static fn (SettingsSection $s): string => $s->id, $own->sections), 'its own page keeps it as the current tab');
        self::assertSame($form, $own->sections[0]->form);

        // Embeds choose their tabs with their own allowlist: hiding does not apply there.
        $embedded = $factory->embeddedSection(['mailer' => ['section' => $sections['mailer'], 'href' => '/host/mailer'], 'general' => ['section' => $sections['general'], 'href' => '/host/general']], 'general', $form);
        self::assertSame(['mailer', 'general'], array_map(static fn (SettingsSection $s): string => $s->id, $embedded->sections));
        self::assertSame('general', $factory->navigation()->firstSection($sections));
    }

    public function testSectionIconsOverrideAndFill(): void
    {
        $sections = ['mailer' => new MailerFixtureSection(), 'general' => new GeneralFixtureSection()];
        $factory  = new SettingsPageFactory(PageFixtures::urlGeneratorForTests(), new SettingsPages(), new SectionNavigation(['mailer' => 'tabler:mail', 'general' => 'tabler:settings']));
        $form     = new FormView();

        $page = $factory->section($sections, 'mailer', $form);
        self::assertSame(['tabler:mail', 'tabler:settings'], [$page->sections[0]->icon, $page->sections[1]->icon]);
        $embedded = $factory->embeddedSection(['general' => ['section' => $sections['general'], 'href' => '/host/general']], 'general', $form);
        self::assertSame('tabler:settings', $embedded->sections[0]->icon);

        // Default: the section's own icon (none for general).
        $default = PageFixtures::factory()->section($sections, 'mailer', $form);
        self::assertSame(['config', null], [$default->sections[0]->icon, $default->sections[1]->icon]);
    }

    public function testParameterisedIntros(): void
    {
        $sections = [
            'a' => new IntroFixtureSection('a', new TranslatableMessage('mailer.intro_host', ['%host%' => 'smtp.example.test'])),
            'b' => new IntroFixtureSection('b', new TranslatableMessage('x.intro', ['%n%' => 2], 'other')),
            'c' => new IntroFixtureSection('c', new Label('y.intro', 'third', ['%m%' => 3])),
            'd' => new IntroFixtureSection('d', 'plain.intro'),
        ];
        $page = PageFixtures::factory()->section($sections, 'a', new FormView());

        $intros = array_map(static fn (SettingsSection $s): ?Label => $s->intro instanceof Label ? $s->intro : null, $page->sections);
        self::assertSame(['mailer.intro_host', 'app', ['%host%' => 'smtp.example.test']], [$intros[0]?->key, $intros[0]?->domain, $intros[0]?->params]);
        self::assertSame(['x.intro', 'other', ['%n%' => 2]], [$intros[1]?->key, $intros[1]?->domain, $intros[1]?->params]);
        self::assertSame(['y.intro', 'third'], [$intros[2]?->key, $intros[2]?->domain]);
        self::assertSame(['plain.intro', 'app'], [$intros[3]?->key, $intros[3]?->domain]);
    }

    public function testNoticesAreMappedToLabels(): void
    {
        $label   = new Label('z.notice', 'third');
        $notices = PageFixtures::factory()->notices(['a.notice', new TranslatableMessage('b.notice', ['%f%' => 'token']), $label], 'app');

        self::assertSame(['a.notice', 'app'], [$notices[0]->key, $notices[0]->domain]);
        self::assertSame(['b.notice', 'app', ['%f%' => 'token']], [$notices[1]->key, $notices[1]->domain, $notices[1]->params]);
        self::assertSame($label, $notices[2]);
        self::assertSame([], PageFixtures::factory()->notices([], 'app'));
    }

    public function testANoticeWithAToneIsStillALabelAndItsToneComesApart(): void
    {
        $label   = new Label('z.notice', 'third');
        $given   = ['a.notice', SettingsNotice::success($label), SettingsNotice::info('b.notice'), SettingsNotice::warning(new TranslatableMessage('c.notice', [], 'other')), new SettingsNotice('d.notice')];
        $notices = PageFixtures::factory()->notices($given, 'app');

        self::assertSame(['a.notice', 'z.notice', 'b.notice', 'c.notice', 'd.notice'], array_map(static fn (Label $notice): string => $notice->key, $notices));
        self::assertSame($label, $notices[1]);
        self::assertSame(['app', 'other'], [$notices[2]->domain, $notices[3]->domain]);
        self::assertSame(['warning', 'success', 'info', 'warning', 'warning'], SettingsPageFactory::noticeTones($given));
        self::assertSame([], SettingsPageFactory::noticeTones([]));
    }

    public function testEmptyAndPortabilityPages(): void
    {
        $empty = PageFixtures::factory()->empty(true);
        self::assertSame('empty', $empty->sections[0]->id);
        self::assertCount(1, $empty->header->actions);
        self::assertSame([], PageFixtures::factory()->empty()->header->actions);

        $page = PageFixtures::factory(new SettingsPages('layouts/admin.html.twig', ['portability' => 'host/p.html.twig']))->portability(new FormView(), new FormView(), true);
        self::assertSame(['export', 'import'], array_map(static fn (SettingsSection $s): string => $s->id, $page->sections));
        self::assertInstanceOf(Label::class, $page->sections[0]->intro);
        self::assertSame('portability.export.intro_secrets', $page->sections[0]->intro->key);
        self::assertSame('layouts/admin.html.twig', $page->layout);
        $intro = PageFixtures::factory()->portability(new FormView(), new FormView(), false)->sections[0]->intro;
        self::assertInstanceOf(Label::class, $intro);
        self::assertSame('portability.export.intro', $intro->key);
    }

    public function testPagesPlumbing(): void
    {
        $pages = new SettingsPages('', ['section' => 'host/section.html.twig']);
        self::assertNull($pages->layout());
        self::assertSame('host/section.html.twig', $pages->template('section'));
        self::assertSame(SettingsPages::TEMPLATES['portability'], $pages->template('portability'));
        self::assertSame('unknown', $pages->template('unknown'));
        self::assertSame('host/section.html.twig', PageFixtures::factory($pages)->template('section'));
        self::assertSame(['%n%' => 1], SettingsPages::label('k', ['%n%' => 1])->params);
    }
}
