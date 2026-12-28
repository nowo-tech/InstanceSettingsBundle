<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Cache;

use Closure;
use Nowo\InstanceSettingsBundle\Doctrine\FileStoreTransactionMiddleware;
use Nowo\InstanceSettingsBundle\Doctrine\TransactionObserverInterface;
use Nowo\InstanceSettingsBundle\EventListener\WorkerBoundaryResetListener;
use Nowo\InstanceSettingsBundle\Repository\DoctrineSettingValueRepository;
use Symfony\Contracts\Service\ResetInterface;
use WeakMap;

use function array_slice;
use function count;
use function strcasecmp;

/**
 * Invalidates the shared generation token **after** a write commits (1.27, `process_cache`), never before.
 *
 * {@see DoctrineSettingValueRepository::apply()} reports every flushed write through {@see rowsWritten()}: outside a
 * transaction the token is deleted at once; inside one the innermost level is marked pending, and the outermost commit
 * of the bundle's connection (told by {@see FileStoreTransactionMiddleware}) deletes it. A rollback, or a rollback to
 * the savepoint that holds the write, drops the pending mark (nothing changed). The process's own snapshot is dropped
 * at once in every case.
 *
 * State is per open transaction, keyed weakly by the driver connection (a dropped connection takes its state with it):
 * a mark lives only while its transaction is open and is consumed by its commit or rollback. At the end of every unit
 * of work ({@see onUnitEnd()}, the end events of {@see WorkerBoundaryResetListener}, also where `kernel.reset` never
 * runs) a write of an untracked transaction, or one still pending, is invalidated once more and the untracked flag is
 * cleared; the marks of a transaction still open are kept, so that a nested console command inside an outer command's
 * transaction does not lose the outer commit's invalidation. `kernel.reset` does the same and clears everything. An
 * extra reload is harmless, a lost invalidation is not.
 */
final class SettingsCacheInvalidationObserver implements TransactionObserverInterface, ResetInterface
{
    /**
     * Open transactions by driver connection: one level for the real transaction, then one per savepoint, each with its
     * pending mark.
     *
     * @var WeakMap<object, list<array{0: string|null, 1: bool}>>
     */
    private WeakMap $transactions;

    /** A write reported inside a transaction this observer was not told about: invalidated again at the end of the unit. */
    private bool $untracked = false;

    /**
     * @param SettingsGeneration $generation the shared token
     * @param (Closure(): (SettingsProcessCache|null))|null $processCache the process snapshot, when already built (lazy:
     *                                                                    the connection's middleware is built first)
     */
    public function __construct(
        private readonly SettingsGeneration $generation,
        private readonly ?Closure $processCache = null,
    ) {
        $this->transactions = new WeakMap();
    }

    /**
     * Rows were flushed: invalidate now (no transaction open) or after the outermost commit.
     */
    public function rowsWritten(bool $inTransaction): void
    {
        $processCache = $this->processCache instanceof Closure ? ($this->processCache)() : null;
        $processCache?->reset();
        if (!$inTransaction) {
            $this->generation->invalidate();

            return;
        }
        $connection = null;
        foreach ($this->transactions as $open => $levels) {
            // The most recently started live transaction.
            $connection = $open;
        }
        if ($connection === null) {
            // Not told about this transaction (another connection): invalidate now and once more at the end of the unit.
            // @igor-ignore - Pending invalidation of an untracked transaction; consumed at the end of the unit and on kernel.reset (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
            $this->untracked = true;
            $this->generation->invalidate();

            return;
        }
        $levels        = $this->transactions[$connection];
        $last          = count($levels) - 1;
        $levels[$last] = [$levels[$last][0], true];
        // @igor-ignore - Pending invalidation of the open transaction; consumed on commit / rollback and on kernel.reset (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
        $this->transactions[$connection] = $levels;
    }

    /**
     * Whether a write of an open transaction waits for its commit (the unit's reads then bypass the process snapshot).
     */
    public function isPending(): bool
    {
        foreach ($this->transactions as $levels) {
            if (self::anyPending($levels)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A real transaction started: one level, nothing pending.
     */
    public function transactionStarted(object $connection): void
    {
        // @igor-ignore - Pending invalidation of the open transaction; consumed on commit / rollback and on kernel.reset (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
        $this->transactions[$connection] = [[null, false]];
    }

    /**
     * The real transaction ended: a commit with a pending write deletes the token; a rollback drops the mark.
     */
    public function transactionEnded(object $connection, bool $committed): void
    {
        $levels = $this->transactions[$connection] ?? [];
        unset($this->transactions[$connection]);
        if ($committed && self::anyPending($levels)) {
            $this->generation->invalidate();
        }
    }

    /**
     * A savepoint was created: a new innermost level (a still open level of the same name was implicitly released).
     */
    public function savepointCreated(object $connection, string $name): void
    {
        if (!isset($this->transactions[$connection])) {
            return;
        }
        $this->closeSavepoint($connection, $name, true);
        $levels   = $this->transactions[$connection];
        $levels[] = [$name, false];
        // @igor-ignore - Pending invalidation of the open transaction; consumed on commit / rollback and on kernel.reset (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
        $this->transactions[$connection] = $levels;
    }

    /**
     * A savepoint was released: its pending mark goes to the enclosing level.
     */
    public function savepointReleased(object $connection, string $name): void
    {
        $this->closeSavepoint($connection, $name, true);
    }

    /**
     * Rolled back to a savepoint: the marks of that level (and of the levels inside it) are dropped.
     */
    public function savepointRolledBack(object $connection, string $name): void
    {
        $this->closeSavepoint($connection, $name, false);
    }

    /**
     * End of a unit of work (request terminate, Messenger handled / failed, console terminate): invalidates once more
     * after a write of an untracked transaction (likely committed by now) or one still pending, and clears the untracked
     * flag. The marks of a transaction still open stay: its commit invalidates again.
     */
    public function onUnitEnd(): void
    {
        $pending = $this->untracked || $this->isPending();
        // @igor-ignore - Pending invalidation of an untracked transaction; consumed at the end of the unit and on kernel.reset (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
        $this->untracked = false;
        if ($pending) {
            $this->generation->invalidate();
        }
    }

    /**
     * kernel.reset: a pending mark still held (a request that died mid-transaction) is invalidated, then cleared.
     */
    public function reset(): void
    {
        $pending = $this->untracked || $this->isPending();
        // Reset every property here (not only through a helper) so the worker-state audit can see it.
        $this->transactions = new WeakMap();
        $this->untracked    = false;
        if ($pending) {
            $this->generation->invalidate();
        }
    }

    private function closeSavepoint(object $connection, string $name, bool $released): void
    {
        $levels = $this->transactions[$connection] ?? [];
        foreach ($levels as $index => [$level]) {
            if ($index > 0 && $level !== null && strcasecmp($level, $name) === 0) {
                $pending = self::anyPending(array_slice($levels, $index));
                $levels  = array_slice($levels, 0, $index);
                if ($released && $pending) {
                    $parent          = count($levels) - 1;
                    $levels[$parent] = [$levels[$parent][0], true];
                }
                // @igor-ignore - Pending invalidation of the open transaction; consumed on commit / rollback and on kernel.reset (REQ-RUNTIME-002 exception, owner OK 2026-12-28).
                $this->transactions[$connection] = $levels;

                return;
            }
        }
    }

    /**
     * @param list<array{0: string|null, 1: bool}> $levels
     */
    private static function anyPending(array $levels): bool
    {
        foreach ($levels as [, $pending]) {
            if ($pending) {
                return true;
            }
        }

        return false;
    }
}
