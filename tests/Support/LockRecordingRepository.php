<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Support;

use Nowo\InstanceSettingsBundle\Repository\SectionLockingRepositoryInterface;
use Nowo\InstanceSettingsBundle\Repository\SettingValueRepositoryInterface;

/**
 * In-memory repository with the section lock capability: records the lock calls and the units (a failed unit is rolled
 * back by the inner repository).
 */
final class LockRecordingRepository implements SettingValueRepositoryInterface, SectionLockingRepositoryInterface
{
    /** @var list<string> */
    public array $locks = [];

    public int $units = 0;

    private InMemorySettingValueRepository $inner;

    public function __construct()
    {
        $this->inner = new InMemorySettingValueRepository();
    }

    public function findAll(): array
    {
        return $this->inner->findAll();
    }

    public function findBySection(string $section): array
    {
        return $this->inner->findBySection($section);
    }

    public function apply(array $save, array $remove): void
    {
        $this->inner->apply($save, $remove);
    }

    public function transactional(callable $callback): mixed
    {
        ++$this->units;

        return $this->inner->transactional($callback);
    }

    public function lockSection(string $section): void
    {
        $this->locks[] = $section;
    }

    public function findBySectionForUpdate(string $section): array
    {
        return $this->inner->findBySection($section);
    }
}
