<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Functional;

use Nowo\InstanceSettingsBundle\Tests\Fixtures\ConnectedAppFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\PlainNoticesFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\ReadOnlyGroupsFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

use function array_map;
use function array_merge;
use function dirname;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function preg_replace;
use function substr;

/**
 * 1.29: tones of the section notices, and one group per secret for its Remove, Replace and expiry date rows.
 */
final class SectionPageLayoutTest extends KernelTestCase
{
    private const PAGE = '/admin/settings/sections/connected';

    private const EXPIRY = ['expiring_secrets' => ['enabled' => true, 'timezone' => 'UTC']];

    private const LOCKING = ['web_ui' => ['reveal_on_toggle' => true, 'reveal_in_input' => true]] + self::EXPIRY;

    public function testEachNoticeHasTheAlertAndRoleOfItsTone(): void
    {
        $client  = $this->client($this->bootKernel(self::EXPIRY, ['connected' => ConnectedAppFixtureSection::class]));
        $crawler = $client->request('GET', self::PAGE);

        $notices = $crawler->filter('[data-testid="instance-settings-notice"]')->each(static fn (Crawler $notice): array => [$notice->attr('role'), $notice->text()]);
        self::assertSame([
            ['alert', 'Something is missing.'],
            ['status', 'Connected to Acme <b>.'],
            ['status', 'Good to know.'],
            ['alert', 'Look at this.'],
        ], $notices);
        $classes = $crawler->filter('[data-testid="instance-settings-notice"]')->each(static fn (Crawler $notice): string => (string) $notice->attr('class'));
        self::assertStringContainsString('success', $classes[1]);
        self::assertStringContainsString('info', $classes[2]);
        self::assertSame($classes[0], $classes[3], 'without a tone = warning');
        self::assertStringContainsString('warning', $classes[0]);
    }

    /**
     * The golden page was rendered by the code before 1.29 (`5204885`): a section that uses none of the 1.29 options is
     * byte-identical, but for the attributes that name the input of a secret ({@see self::testEverySecretInputIsNamedByItsField()}).
     */
    public function testASectionWithoutTheNewOptionsIsUnchanged(): void
    {
        $kernel = $this->bootKernel([], ['connected' => PlainNoticesFixtureSection::class]);
        $this->settings($kernel)->save('connected', ['bot_token' => 'xoxb-placeholder']);
        $client = $this->client($kernel);
        $client->request('GET', self::PAGE);
        $html = (string) preg_replace('/(name="[a-z_]+\[_(?:token|base)\]"[^>]*value=")[^"]*"/', '$1MASKED"', (string) $client->getResponse()->getContent());
        $html = (string) preg_replace('/ (?:id|aria-labelledby)="settings_section_bot_token_[a-z_ ]*label"/', '', $html);
        $path = dirname(__DIR__, 2) . '/Fixtures/golden/section-plain-notices.html';
        if (getenv('UPDATE_GOLDEN') === '1') {
            file_put_contents($path, $html);
        }
        self::assertSame((string) file_get_contents($path), $html);
    }

    /**
     * The name of each secret input is the label of its field and its own ("Bot token New value"), grouped or not.
     */
    public function testEverySecretInputIsNamedByItsField(): void
    {
        foreach ([[self::LOCKING, ConnectedAppFixtureSection::class], [[], PlainNoticesFixtureSection::class]] as [$config, $section]) {
            $kernel = $this->bootKernel($config, ['connected' => $section]);
            $this->settings($kernel)->save('connected', ['bot_token' => 'xoxb-placeholder']);
            $crawler = $this->client($kernel)->request('GET', self::PAGE);

            $input = $crawler->filter('[name="settings_section[bot_token][value]"]');
            $name  = array_map(static fn (string $id): string => $crawler->filter('label#' . $id . ', legend#' . $id)->text(), explode(' ', (string) $input->attr('aria-labelledby')));
            self::assertSame(['Bot token', 'New value'], $name);
        }
    }

    public function testReplaceAndTheExpiryDateFollowTheirSecretInOneCell(): void
    {
        $kernel = $this->bootKernel(self::LOCKING, ['connected' => ConnectedAppFixtureSection::class]);
        $this->settings($kernel)->save('connected', ['bot_token' => 'xoxb-placeholder', 'signing_key' => 'sign-placeholder']);
        $client  = $this->client($kernel);
        $crawler = $client->request('GET', self::PAGE);
        self::assertSame(200, $client->getResponse()->getStatusCode(), (string) $client->getResponse()->getContent());

        $bot = $crawler->filter('[data-nowo-instance-settings-secret="bot_token"]');
        self::assertSame(['bot_token][value', 'bot_token][clear', 'bot_token:replace'], self::names($bot));
        self::assertSame(['group', 'Bot token'], [$bot->attr('role'), $bot->attr('aria-label')]);
        $key = $crawler->filter('[data-nowo-instance-settings-secret="signing_key"]');
        self::assertSame(['signing_key][value', 'signing_key][clear', 'signing_key:replace', 'signing_key:expires_on'], self::names($key));

        // The hooks of the reveal script and of the host are where they were.
        self::assertCount(1, $bot->filter('[data-nowo-instance-settings-locked="bot_token"]'));
        self::assertCount(1, $bot->filter('[data-nowo-instance-settings-replace-for="bot_token"] input[type="checkbox"]'));
        self::assertCount(1, $key->filter('[data-nowo-instance-settings-expiry-for="signing_key"]'));
        // The group is the cell of the form: it takes the layout class of the row and the attributes that hide it.
        self::assertStringContainsString('host-wide', (string) $key->attr('class'));
        self::assertCount(0, $key->filter('.host-wide .host-wide'));
        self::assertSame('keys', $key->attr('data-nowo-instance-settings-group'));
        self::assertSame('settings_section[channel]', $key->attr('data-nowo-ui-visible-when-field'));
        // Nothing twice, nothing outside its group.
        foreach (['bot_token:replace', 'signing_key:replace', 'signing_key:expires_on'] as $name) {
            self::assertCount(1, $crawler->filter('[name="settings_section[' . $name . ']"]'), $name);
        }
        self::assertCount(1, $crawler->filter('link[href*="nowo-instance-settings"]'));
        // The stored values never reach the page (the input's own placeholder attribute is allowed).
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('xoxb-placeholder', $content);
        self::assertStringNotContainsString('sign-placeholder', $content);
    }

    public function testTheSavesOfAGroupedSecretAreUnchanged(): void
    {
        $kernel = $this->bootKernel(self::LOCKING, ['connected' => ConnectedAppFixtureSection::class]);
        $this->settings($kernel)->save('connected', ['bot_token' => 'old-token', 'signing_key' => 'old-key']);
        $client = $this->client($kernel);
        $form   = $client->request('GET', self::PAGE)->filter('form[name="settings_section"]')->form();
        self::tick($form, 'settings_section[bot_token:replace]');
        self::tick($form, 'settings_section[signing_key][clear]');
        $client->submit($form, ['settings_section[bot_token][value]' => 'new-token']);

        self::assertSame(302, $client->getResponse()->getStatusCode());
        $this->settings($kernel)->reset();
        self::assertSame('new-token', $this->settings($kernel)->getSecret('connected.bot_token'));
        self::assertNull($this->settings($kernel)->getSecret('connected.signing_key'));
    }

    public function testTheGroupIsInsideTheSubtabOfItsSecret(): void
    {
        $kernel = $this->bootKernel(array_merge(self::LOCKING, ['web_ui' => ['reveal_on_toggle' => true, 'reveal_in_input' => true, 'section_layout' => 'tabs']]), ['connected' => ReadOnlyGroupsFixtureSection::class]);
        $this->settings($kernel)->save('connected', ['signing_key' => 'sign-placeholder']);
        $crawler = $this->client($kernel)->request('GET', self::PAGE);

        $group = $crawler->filter('[data-nowo-instance-settings-group-panel="keys"] [data-nowo-instance-settings-secret="signing_key"]');
        self::assertSame(['signing_key][value', 'signing_key][clear', 'signing_key:replace', 'signing_key:expires_on'], self::names($group));
        self::assertCount(1, $crawler->filter('[name="settings_section[signing_key:replace]"]'));
    }

    public function testASecretWithoutCompanionRowsIsDrawnAsBefore(): void
    {
        $client = $this->client($this->bootKernel(self::EXPIRY, ['connected' => ConnectedAppFixtureSection::class]));
        $client->request('GET', self::PAGE);

        // Nothing stored, so no Replace box, and `bot_token` declares no expiry date.
        self::assertStringNotContainsString('data-nowo-instance-settings-secret="bot_token"', (string) $client->getResponse()->getContent());
    }

    /**
     * Names of the controls of a node, in document order, without the form prefix and suffix.
     *
     * @return list<string>
     */
    private static function names(Crawler $node): array
    {
        return $node->filter('[name]')->each(static fn (Crawler $control): string => substr((string) $control->attr('name'), 17, -1));
    }
}
