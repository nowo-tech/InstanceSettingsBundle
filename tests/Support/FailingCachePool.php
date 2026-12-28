<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Support;

use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * PSR-6 pool of the failure tests: delegates to an {@see ArrayAdapter}; {@see self::$throw} makes every call throw (the
 * cache server is down), {@see self::$refuse} makes save / delete answer false. Counts the deletions.
 */
final class FailingCachePool implements CacheItemPoolInterface
{
    public bool $throw = false;

    public bool $refuse = false;

    public int $deletes = 0;

    private readonly ArrayAdapter $inner;

    public function __construct()
    {
        $this->inner = new ArrayAdapter();
    }

    public function getItem(string $key): CacheItemInterface
    {
        $this->fail();

        return $this->inner->getItem($key);
    }

    /**
     * @param array<string> $keys
     *
     * @return iterable<string, CacheItemInterface>
     */
    public function getItems(array $keys = []): iterable
    {
        $this->fail();

        return $this->inner->getItems($keys);
    }

    public function hasItem(string $key): bool
    {
        $this->fail();

        return $this->inner->hasItem($key);
    }

    public function clear(): bool
    {
        return $this->inner->clear();
    }

    public function deleteItem(string $key): bool
    {
        $this->fail();
        ++$this->deletes;

        return !$this->refuse && $this->inner->deleteItem($key);
    }

    public function deleteItems(array $keys): bool
    {
        $this->fail();

        return $this->inner->deleteItems($keys);
    }

    public function save(CacheItemInterface $item): bool
    {
        $this->fail();

        return !$this->refuse && $this->inner->save($item);
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        return $this->inner->saveDeferred($item);
    }

    public function commit(): bool
    {
        return $this->inner->commit();
    }

    private function fail(): void
    {
        if ($this->throw) {
            throw new RuntimeException('cache server down');
        }
    }
}
