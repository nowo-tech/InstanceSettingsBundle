<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

use Closure;
use Nowo\InstanceSettingsBundle\Repository\SettingsSnapshotReaderInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function bin2hex;
use function hash;
use function is_string;
use function preg_match;
use function random_bytes;

/**
 * The generation token of the settings store in the shared PSR-6 pool (1.27, `process_cache`).
 *
 * The token is a random 128-bit hex string, never a counter. {@see current()} reads it and, when it is missing (never
 * set, evicted, expired, pool cleared), creates and saves a new one **before** any row is loaded, so a snapshot kept
 * under a token was always loaded after that token was seen in the pool. {@see invalidate()} deletes it: a single DEL,
 * no read-modify-write, so no invalidation can be lost; every process then loads its rows once on its next unit.
 *
 * Key: `nowo_instance_settings.gen.v1.<xxh128 of the store identity>` (database, host, port, path and table), so two
 * applications or databases sharing one cache server never share a token. Stateless (no property changes after
 * construction).
 */
final readonly class SettingsGeneration implements InstanceSettingsCacheInvalidatorInterface
{
    /** Prefix of the pool key. */
    public const KEY_PREFIX = 'nowo_instance_settings.gen.v1.';

    /** Shape of a token. */
    private const TOKEN_PATTERN = '/^[0-9a-f]{32}$/';

    /**
     * @param CacheItemPoolInterface|null $pool the pool shared by every process and server (null = `process_cache`
     *                                          disabled: every method is a no-op)
     * @param (Closure(): object)|null $repository the settings repository (lazy: it depends on the invalidation)
     * @param int $tokenTtl lifetime of the token item in seconds (Redis `volatile-*` eviction needs one)
     */
    public function __construct(
        private ?CacheItemPoolInterface $pool = null,
        private ?Closure $repository = null,
        private int $tokenTtl = 86400,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Whether `process_cache` is enabled.
     */
    public function isEnabled(): bool
    {
        return $this->pool instanceof CacheItemPoolInterface;
    }

    /**
     * The pool key of the token; null when disabled or when the repository cannot identify the store.
     */
    public function key(): ?string
    {
        $repository = $this->repository instanceof Closure ? ($this->repository)() : null;
        if (!$this->pool instanceof CacheItemPoolInterface || !$repository instanceof SettingsSnapshotReaderInterface) {
            return null;
        }

        return self::KEY_PREFIX . hash('xxh128', $repository->snapshotIdentity());
    }

    /**
     * The current token, created and saved when missing. Null when disabled or when the pool fails (logged as a
     * warning): the caller then loads the rows for its unit of work only.
     */
    public function current(): ?string
    {
        $key = $this->key();
        if ($key === null || !$this->pool instanceof CacheItemPoolInterface) {
            return null;
        }

        try {
            $item  = $this->pool->getItem($key);
            $token = $item->isHit() ? $item->get() : null;
            if (is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1) {
                return $token;
            }
            $token = bin2hex(random_bytes(16));
            if (!$this->pool->save($item->set($token)->expiresAfter($this->tokenTtl))) {
                $this->logger?->warning('Instance settings: the process cache pool did not save the generation token; the settings are loaded for this unit of work only.', ['bundle' => 'NowoInstanceSettingsBundle']);

                return null;
            }

            return $token;
        } catch (Throwable $e) {
            $this->logger?->warning('Instance settings: the process cache pool is unavailable; the settings are loaded for this unit of work only.', [
                'bundle'    => 'NowoInstanceSettingsBundle',
                'exception' => $e::class,
            ]);

            return null;
        }
    }

    /**
     * Deletes the token (every process reloads on its next unit). A failure is logged as critical.
     */
    public function invalidate(): void
    {
        $this->tryInvalidate();
    }

    /**
     * Deletes the token; false when the pool failed (logged as critical: the other processes keep their snapshot until
     * `max_age`). True when disabled (nothing to invalidate).
     */
    public function tryInvalidate(): bool
    {
        $key = $this->key();
        if ($key === null || !$this->pool instanceof CacheItemPoolInterface) {
            return true;
        }

        try {
            if ($this->pool->deleteItem($key)) {
                return true;
            }
            $exception = null;
        } catch (Throwable $e) {
            $exception = $e::class;
        }
        $this->logger?->critical('Instance settings: the process cache generation token could not be deleted; other processes may serve the previous settings until process_cache.max_age.', [
            'bundle'    => 'NowoInstanceSettingsBundle',
            'exception' => $exception,
        ]);

        return false;
    }
}
