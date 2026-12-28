<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Repository\SettingsSnapshotReaderInterface;
use Nowo\InstanceSettingsBundle\Secret\StoredSecretDecoder;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettings;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The process-level settings snapshot (1.27, `process_cache`, opt-in): one {@see SettingsSnapshot} of the committed
 * rows, kept by the process across units of work and re-validated against the shared {@see SettingsGeneration} token
 * at the start of every unit ({@see InstanceSettings} keeps its own per-unit memo on top, exactly as before).
 *
 * Per unit (the first read of the unit):
 *
 * 1. a write of this process waits for its commit ({@see SettingsCacheInvalidationObserver::isPending()}): load for the
 *    unit only;
 * 2. read the token (created and saved first when missing); the pool fails: load for the unit only (1.26 cost);
 * 3. same token and younger than `max_age` (0 = no age bound): the kept snapshot, 0 SQL;
 * 4. else load the rows (one DBAL query, no decryption) and keep them, unless a transaction is open on the connection
 *    (rows read inside it may be older than the token) or they exceed `max_bytes` (warning once per token).
 *
 * It holds plain data only: no ORM entity and no decrypted secret ({@see CachedSettingRow} carries the ciphertext;
 * {@see secret()} decrypts on every call). Memory: one generation per process, replaced, never accumulated, bounded by
 * `max_bytes`.
 *
 * REQ-RUNTIME-002 exception (owner OK 2026-12-28): a versioned cross-request process holder. It is deliberately **not**
 * tagged `kernel.reset` and not reset by {@see WorkerBoundaryResetListener}; {@see reset()} exists for tests and for
 * {@see SettingsCacheInvalidationObserver} (a write of this process drops it at once).
 */
final class SettingsProcessCache implements ResetInterface
{
    // @igor-ignore - Versioned process cache of committed setting rows (ciphertext only), re-validated against the shared generation token at the start of every unit; bounded by max_bytes / max_age (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
    private ?SettingsSnapshot $snapshot = null;

    // @igor-ignore - Versioned process cache of committed setting rows (ciphertext only), re-validated against the shared generation token at the start of every unit; bounded by max_bytes / max_age (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
    private ?string $oversizedToken = null;

    /**
     * @param int $maxAge hard age bound of a kept snapshot in seconds (0 = none)
     * @param int $maxBytes a snapshot larger than this is not kept across units of work
     */
    public function __construct(
        private readonly SettingsGeneration $generation,
        private readonly SettingsCacheInvalidationObserver $observer,
        private readonly StoredSecretDecoder $decoder = new StoredSecretDecoder(),
        private readonly int $maxAge = 300,
        private readonly int $maxBytes = 1048576,
        private readonly ?ClockInterface $clock = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The committed rows for the current unit of work, section => field => row.
     *
     * @return array<string, array<string, CachedSettingRow>>
     */
    public function rows(SettingsSnapshotReaderInterface $reader): array
    {
        $now = $this->now();
        if ($this->observer->isPending()) {
            return $this->load($reader, '', $now)->rows;
        }
        $token = $this->generation->current();
        if ($token === null) {
            return $this->load($reader, '', $now)->rows;
        }
        $held = $this->snapshot;
        if ($held instanceof SettingsSnapshot && $held->token === $token && ($this->maxAge === 0 || $now - $held->loadedAt < $this->maxAge)) {
            return $held->rows;
        }

        $snapshot = $this->load($reader, $token, $now);
        if ($reader->inTransaction()) {
            return $snapshot->rows;
        }
        if ($snapshot->bytes > $this->maxBytes) {
            if ($this->oversizedToken !== $token) {
                $this->logger?->warning('Instance settings: the settings snapshot ({bytes} bytes) exceeds process_cache.max_bytes ({max}); it is loaded once per unit of work.', [
                    'bundle' => 'NowoInstanceSettingsBundle',
                    'bytes'  => $snapshot->bytes,
                    'max'    => $this->maxBytes,
                ]);
            }
            // @igor-ignore - Versioned process cache bookkeeping (warning once per token), REQ-RUNTIME-002 exception, owner OK 2026-12-28.
            $this->oversizedToken = $token;
            // @igor-ignore - Versioned process cache of committed setting rows, REQ-RUNTIME-002 exception, owner OK 2026-12-28.
            $this->snapshot = null;

            return $snapshot->rows;
        }
        // @igor-ignore - Versioned process cache of committed setting rows (ciphertext only), re-validated against the shared generation token at the start of every unit; bounded by max_bytes / max_age (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
        $this->snapshot = $snapshot;

        return $snapshot->rows;
    }

    /**
     * The decrypted secret of a row (null for none or for one that does not decrypt); never kept.
     */
    public function secret(CachedSettingRow $row): ?string
    {
        return $this->decoder->secret($row->storedSecret);
    }

    /**
     * The decrypted column of a secret row, terminator included (what a loaded entity holds); never kept.
     */
    public function decryptedColumn(#[SensitiveParameter] string $stored): ?string
    {
        return $this->decoder->decryptedColumn($stored);
    }

    /**
     * The snapshot kept for the process (tests, diagnostics).
     */
    public function held(): ?SettingsSnapshot
    {
        return $this->snapshot;
    }

    /**
     * Drops the kept snapshot (a write of this process, tests). Not a `kernel.reset` service.
     */
    public function reset(): void
    {
        // Reset every property here (not only through a helper) so the worker-state audit can see it.
        $this->snapshot       = null;
        $this->oversizedToken = null;
    }

    /**
     * @param float $at when the unit started (before the token was read): the age of the snapshot counts from there
     */
    private function load(SettingsSnapshotReaderInterface $reader, string $token, float $at): SettingsSnapshot
    {
        return SettingsSnapshot::fromRows($reader->loadSnapshotRows(), $token, $at);
    }

    private function now(): float
    {
        return (float) ($this->clock ?? new NativeClock())->now()->format('U.u');
    }
}
