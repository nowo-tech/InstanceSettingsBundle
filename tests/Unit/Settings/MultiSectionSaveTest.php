<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Unit\Settings;

use LogicException;
use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\Exception\InvalidSectionValuesException;
use Nowo\InstanceSettingsBundle\Exception\InvalidSettingValueException;
use Nowo\InstanceSettingsBundle\Exception\SettingsConflictException;
use Nowo\InstanceSettingsBundle\Repository\SettingValueRepositoryInterface;
use Nowo\InstanceSettingsBundle\Section\SettingsSectionRegistry;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Nowo\InstanceSettingsBundle\Settings\SectionSave;
use Nowo\InstanceSettingsBundle\Settings\SectionSnapshot;
use Nowo\InstanceSettingsBundle\Settings\ValueNormalizer;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\GeneralFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Fixtures\MailerFixtureSection;
use Nowo\InstanceSettingsBundle\Tests\Support\LockRecordingRepository;
use Nowo\InstanceSettingsBundle\Tests\Support\RecordingDispatcher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

use function serialize;

/**
 * 1.28 ({@see InstanceSettings::saveAll()}): several sections validated together, written in one unit under their
 * locks taken in the lock order, all or nothing; one audit line and one event per section.
 */
final class MultiSectionSaveTest extends TestCase
{
    public function testEverySectionIsWrittenInOneUnitUnderLocksTakenInTheLockOrder(): void
    {
        $repository = new LockRecordingRepository();
        $dispatcher = new RecordingDispatcher();
        $settings   = $this->settings($repository, $dispatcher);

        $saved = $settings->saveAll([
            new SectionSave('mailer', ['from_name' => 'Acme']),
            new SectionSave('general', ['site_name' => 'Acme site', 'page_size' => 30]),
        ]);

        self::assertSame(['mailer' => ['from_name'], 'general' => ['site_name', 'page_size']], $saved);
        self::assertSame(1, $repository->units, 'one unit of work');
        self::assertSame(['general', 'mailer', 'mailer', 'general'], $repository->locks, 'every lock first, ascending, then each section under its own');
        self::assertSame('Acme', $settings->get('mailer.from_name'));
        self::assertSame(30, $settings->getInt('general.page_size'));
        self::assertCount(2, $dispatcher->events);
        self::assertInstanceOf(SettingsChangedEvent::class, $dispatcher->events[0]);
        self::assertSame('mailer', $dispatcher->events[0]->section);
        self::assertSame(SettingsChangedEvent::ORIGIN_FORM, $dispatcher->events[0]->origin);
        self::assertSame([], $settings->saveAll([new SectionSave('mailer', ['from_name' => 'Acme'])])['mailer'], 'unchanged');
    }

    public function testEveryRefusedSectionIsReportedAndNothingIsWritten(): void
    {
        $repository = new LockRecordingRepository();
        $settings   = $this->settings($repository);

        try {
            $settings->saveAll([
                new SectionSave('mailer', ['from' => 'not an address']),
                new SectionSave('general', ['page_size' => 1000]),
            ]);
            self::fail('refused');
        } catch (InvalidSectionValuesException $e) {
            self::assertSame(['mailer', 'general'], array_keys($e->sections));
            self::assertInstanceOf(InvalidSettingValueException::class, $e->sections['general']);
            self::assertStringStartsWith('Nothing was saved: Invalid instance settings: mailer.from', $e->getMessage());
        }
        self::assertSame(0, $repository->units);
        self::assertSame([], $repository->findAll());
    }

    public function testAConflictInALaterSectionRollsTheWholeUnitBack(): void
    {
        $repository = new LockRecordingRepository();
        $settings   = $this->settings($repository, snapshotKey: 'k');
        $base       = $settings->snapshot('general');
        self::assertInstanceOf(SectionSnapshot::class, $base);
        $settings->save('general', ['site_name' => 'Theirs']);

        try {
            $settings->saveAll([new SectionSave('mailer', ['from_name' => 'Mine']), new SectionSave('general', ['site_name' => 'Mine too'], $base)]);
            self::fail('conflict');
        } catch (SettingsConflictException $e) {
            self::assertSame('general', $e->section);
        }
        self::assertSame('Example', $settings->get('mailer.from_name'), 'rolled back with the unit');
        self::assertSame('Theirs', $settings->get('general.site_name'));
    }

    public function testASectionListedTwiceIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Instance settings section "general" is listed twice in one save.');
        $this->settings(new LockRecordingRepository())->saveAll([new SectionSave('general', []), new SectionSave('general', [])]);
    }

    public function testASectionSaveIsNeverSerialized(): void
    {
        $this->expectException(LogicException::class);
        serialize(new SectionSave('mailer', ['dsn' => 'smtp://secret']));
    }

    private function settings(SettingValueRepositoryInterface $repository, ?RecordingDispatcher $dispatcher = null, string $snapshotKey = ''): InstanceSettings
    {
        return new InstanceSettings(
            $repository,
            new SettingsSectionRegistry([new MailerFixtureSection(), new GeneralFixtureSection()]),
            new ValueNormalizer(Validation::createValidator()),
            $dispatcher,
            snapshotKey: $snapshotKey,
        );
    }
}
