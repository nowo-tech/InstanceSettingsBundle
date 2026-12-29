<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Database;

use Nowo\InstanceSettingsBundle\Exception\SettingsConflictException;
use Nowo\InstanceSettingsBundle\Repository\SectionLock;
use Nowo\InstanceSettingsBundle\Settings\SectionSave;
use Nowo\InstanceSettingsBundle\Settings\SectionSnapshot;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackHostFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\SlackImportFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;

/**
 * 1.28 (attached sections) on a real database (`IS_TEST_DATABASE_URL`: MySQL 8.4 / 9.7, MariaDB 11.4, PostgreSQL 16):
 * one unit writes the host and the attached section under both section locks (insert-first sentinel rows, ascending
 * names), and a conflict in either rolls both back.
 */
final class AttachedSectionsDatabaseTest extends DatabaseTestCase
{
    public function testBothSectionsAreWrittenInOneUnitUnderBothLocks(): void
    {
        $kernel   = $this->kernel();
        $settings = $this->settings($kernel);

        // First writers of both sections: the sentinel rows do not exist yet (no gap lock, no locking read before them).
        $saved = $settings->saveAll([
            new SectionSave('slack', ['workspace' => 'Acme', 'bot_token' => 'xoxb-test']),
            new SectionSave('slack_import', ['app_mode' => 'distributed', 'enabled' => true, 'batch_size' => 120]),
        ]);
        self::assertSame(['slack' => ['workspace', 'bot_token'], 'slack_import' => ['app_mode', 'enabled', 'batch_size']], $saved);

        // A second save of both (the sentinels exist now) and a single-section save still pass.
        $settings->saveAll([new SectionSave('slack', ['workspace' => 'Acme 2']), new SectionSave('slack_import', ['batch_size' => 130])]);
        $settings->save('slack_import', ['batch_size' => 140]);

        $settings->reset();
        self::assertSame('Acme 2', $settings->get('slack.workspace'));
        self::assertSame('xoxb-test', $settings->getSecret('slack.bot_token'));
        self::assertSame('distributed', $settings->get('slack_import.app_mode'));
        self::assertSame(140, $settings->getInt('slack_import.batch_size'));
        $locks = $this->connection($kernel)->fetchFirstColumn('SELECT name FROM instance_setting_value WHERE section = ? ORDER BY name', [SectionLock::SECTION]);
        self::assertSame(['slack', 'slack_import'], $locks, 'one sentinel per section');
    }

    public function testAConflictInTheAttachedSectionRollsTheHostBack(): void
    {
        $kernel   = $this->kernel();
        $other    = $this->kernel();
        $settings = $this->settings($kernel);
        $base     = $settings->snapshot('slack_import');
        self::assertInstanceOf(SectionSnapshot::class, $base);
        $this->settings($other)->save('slack_import', ['batch_size' => 60]);

        try {
            $settings->saveAll([new SectionSave('slack', ['workspace' => 'Mine']), new SectionSave('slack_import', ['batch_size' => 70], $base)]);
            self::fail('conflict');
        } catch (SettingsConflictException $e) {
            self::assertSame('slack_import', $e->section);
        }

        $settings->reset();
        self::assertFalse($settings->isOverridden('slack.workspace'), 'rolled back');
        self::assertSame(60, $settings->get('slack_import.batch_size'));
    }

    private function kernel(): InstanceSettingsTestKernel
    {
        return $this->boot(['attached_sections' => ['slack' => ['slack_import']]], [SlackHostFixtureSection::class => SlackHostFixtureSection::class, SlackImportFixtureSection::class => SlackImportFixtureSection::class]);
    }
}
