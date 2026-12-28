<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Cache;

use DateTimeImmutable;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Cache\InstanceSettingsCacheInvalidatorInterface;
use Nowo\InstanceSettingsBundle\Cache\SettingsSnapshot;
use Nowo\InstanceSettingsBundle\Cache\SiteBackupRestoreListener;
use PHPUnit\Framework\TestCase;

final class CacheModelTest extends TestCase
{
    public function testARowMirrorsTheEntityGettersAndCountsItsBytes(): void
    {
        $at    = new DateTimeImmutable('2026-12-28 10:00:00');
        $plain = new CachedSettingRow('general', 'site_name', 7, 'Acme', null, $at);
        $flag  = new CachedSettingRow('general', 'enabled', 8, true, null, $at);
        $sec   = new CachedSettingRow('mailer', 'dsn', 9, null, 'cipher<ENC>', $at);

        self::assertSame('general', $plain->getSection());
        self::assertSame('site_name', $plain->getName());
        self::assertSame(7, $plain->getId());
        self::assertSame('Acme', $plain->getValue());
        self::assertNull($plain->getStoredSecret());
        self::assertSame($at, $plain->getUpdatedAt());
        self::assertSame('cipher<ENC>', $sec->getStoredSecret());
        self::assertSame(128 + 7 + 9 + 4, $plain->bytes());
        self::assertSame(128 + 7 + 7 + 8, $flag->bytes());
        self::assertSame(128 + 6 + 3 + 11 + 8, $sec->bytes());

        $snapshot = SettingsSnapshot::fromRows([$plain, $flag, $sec], 'token', 12.5);
        self::assertSame(['general' => ['site_name' => $plain, 'enabled' => $flag], 'mailer' => ['dsn' => $sec]], $snapshot->rows);
        self::assertSame($plain->bytes() + $flag->bytes() + $sec->bytes(), $snapshot->bytes);
        self::assertSame('token', $snapshot->token);
        self::assertSame(12.5, $snapshot->loadedAt);
    }

    public function testTheSiteBackupListenerInvalidates(): void
    {
        $invalidator = new class implements InstanceSettingsCacheInvalidatorInterface {
            public int $calls = 0;

            public function invalidate(): void
            {
                ++$this->calls;
            }
        };

        (new SiteBackupRestoreListener($invalidator))->onRestoreEnded();
        self::assertSame(1, $invalidator->calls);
    }
}
