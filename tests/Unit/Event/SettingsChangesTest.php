<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Event;

use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\Event\SettingsChanges;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_fill_keys;
use function array_keys;
use function array_slice;
use function json_encode;
use function sprintf;
use function str_repeat;
use function strlen;

use const INF;
use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const NAN;

/**
 * 1.25: the change set shape (secret mask, lengths, size cap) and the backward-compatible event.
 */
final class SettingsChangesTest extends TestCase
{
    public function testEntriesFollowTheFieldDefinitions(): void
    {
        $fields = [
            'name'   => SettingField::string('name'),
            'token'  => SettingField::secret('token'),
            'notes'  => SettingField::text('notes'),
            'ratio'  => SettingField::float('ratio'),
            'other'  => SettingField::float('other'),
            'minus'  => SettingField::float('minus'),
            'same'   => SettingField::int('same'),
            'hidden' => SettingField::string('hidden'),
            'bad'    => SettingField::string('bad'),
        ];
        $changes = SettingsChanges::build(
            $fields,
            ['name', 'token', 'notes', 'ratio', 'other', 'minus', 'same', 'hidden', 'bad', 'unknown'],
            ['name' => 'a', 'token' => 'old-token', 'notes' => null, 'ratio' => 1.0, 'other' => 1.0, 'minus' => 1.0, 'same' => 3, 'hidden' => 'h1', 'bad' => "\xFF", 'unknown' => 'u1'],
            ['name' => 'b', 'token' => 'new-token', 'notes' => 'four', 'ratio' => NAN, 'other' => INF, 'minus' => -INF, 'same' => 3, 'hidden' => 'h2', 'bad' => 'ok', 'unknown' => 'u2'],
            ['hidden'],
        );

        self::assertSame([
            'name'    => ['from' => 'a', 'to' => 'b'],
            'token'   => ['changed' => true],
            'notes'   => ['changed' => true, 'from_len' => null, 'to_len' => 4],
            'ratio'   => ['from' => 1.0, 'to' => 'NaN'],
            'other'   => ['from' => 1.0, 'to' => 'INF'],
            'minus'   => ['from' => 1.0, 'to' => '-INF'],
            'hidden'  => ['changed' => true],
            'bad'     => ['from' => '?', 'to' => 'ok'],
            'unknown' => ['changed' => true],
        ], $changes);
        $json = (string) json_encode($changes);
        foreach (['old-token', 'new-token', 'h1', 'h2', 'u1', 'u2'] as $value) {
            self::assertStringNotContainsString($value, $json);
        }
    }

    public function testPlainFieldsWithASecretLikeNameAreMasked(): void
    {
        $fields = [
            'smtp_password' => SettingField::string('smtp_password'),
            'maps_api_key'  => SettingField::string('maps_api_key'),
            'mailer_dsn'    => SettingField::string('mailer_dsn'),
            'access_token'  => SettingField::string('access_token'),
            'client_secret' => SettingField::string('client_secret'),
            'credentials'   => SettingField::string('credentials'),
            'company_name'  => SettingField::string('company_name'),
        ];
        $names   = array_keys($fields);
        $before  = array_fill_keys($names, 'old-value');
        $after   = array_fill_keys($names, 'new-value');
        $changes = SettingsChanges::build($fields, $names, $before, $after);

        self::assertSame(['from' => 'old-value', 'to' => 'new-value'], $changes['company_name']);
        unset($changes['company_name']);
        self::assertSame(array_fill_keys(array_slice($names, 0, 6), ['changed' => true]), $changes);
    }

    public function testAUrlWithCredentialsIsMasked(): void
    {
        $fields = ['hook' => SettingField::url('hook')];
        $build  = static fn (?string $from, ?string $to): array => SettingsChanges::build($fields, ['hook'], ['hook' => $from], ['hook' => $to]);

        self::assertSame(['hook' => ['changed' => true]], $build(null, 'https://user:pa55@hooks.example.test/x'));
        self::assertSame(['hook' => ['changed' => true]], $build('ftp://user@files.example.test', 'https://files.example.test'));
        self::assertSame(['hook' => ['changed' => true]], $build('https://a:b@c@broken', null));
        self::assertSame(
            ['hook' => ['from' => 'https://example.test/?mail=a@b.test', 'to' => 'https://example.test/x@y']],
            $build('https://example.test/?mail=a@b.test', 'https://example.test/x@y'),
        );
        // Only URL fields: an e-mail is a plain value.
        self::assertSame(
            ['mail' => ['from' => 'a@b.test', 'to' => 'c@d.test']],
            SettingsChanges::build(['mail' => SettingField::email('mail')], ['mail'], ['mail' => 'a@b.test'], ['mail' => 'c@d.test']),
        );
    }

    public function testAStringOverTheLimitIsShownAsLengths(): void
    {
        $fields = ['name' => SettingField::string('name'), 'id' => SettingField::int('id')];

        self::assertSame(
            ['name' => ['changed' => true, 'from_len' => 501, 'to_len' => 500], 'id' => ['from' => 1, 'to' => 2]],
            SettingsChanges::build($fields, ['name', 'id'], ['name' => str_repeat('x', 501), 'id' => 1], ['name' => str_repeat('y', 500), 'id' => 2]),
        );
        self::assertSame(
            ['name' => ['from' => str_repeat('x', 500), 'to' => 'short']],
            SettingsChanges::build($fields, ['name'], ['name' => str_repeat('x', 500)], ['name' => 'short']),
        );
    }

    public function testTheSetIsCappedAtSixteenKilobytes(): void
    {
        $fields  = [];
        $changed = [];
        $after   = [];
        for ($i = 0; $i < 400; ++$i) {
            $name          = sprintf('field_%s_%03d', str_repeat('n', 50), $i);
            $fields[$name] = SettingField::string($name);
            $changed[]     = $name;
            $after[$name]  = str_repeat('v', 400);
        }
        $changes = SettingsChanges::build($fields, $changed, [], $after);

        $json = (string) json_encode($changes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
        self::assertLessThanOrEqual(SettingsChanges::MAX_BYTES, strlen($json));
        self::assertTrue($changes[SettingsChanges::TRUNCATED_KEY]);
        self::assertSame(['from' => null, 'to' => str_repeat('v', 400)], $changes[$changed[0]]);
        self::assertContains(['changed' => true, 'truncated' => true], $changes);
        self::assertArrayNotHasKey($changed[399], $changes);

        // A set that fits is not marked.
        self::assertArrayNotHasKey(SettingsChanges::TRUNCATED_KEY, SettingsChanges::build($fields, [$changed[0]], [], $after));
    }

    public function testTheBuilderKeepsNoState(): void
    {
        self::assertSame([], (new ReflectionClass(SettingsChanges::class))->getProperties());
    }

    public function testTheEventConstructorIsBackwardCompatible(): void
    {
        $event = new SettingsChangedEvent('mailer', ['from'], [], SettingsChangedEvent::ORIGIN_FORM, []);
        self::assertSame(['mailer', ['from'], [], 'form', [], []], [$event->section, $event->changedFields, $event->secretFields, $event->origin, $event->fileChanges, $event->changes]);

        $event = new SettingsChangedEvent('mailer', ['dsn'], ['dsn'], changes: ['dsn' => ['changed' => true]]);
        self::assertSame(['dsn' => ['changed' => true]], $event->changes);
    }
}
