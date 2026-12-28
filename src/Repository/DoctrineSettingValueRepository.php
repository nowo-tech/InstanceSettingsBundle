<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\InstanceSettingsBundle\Cache\CachedSettingRow;
use Nowo\InstanceSettingsBundle\Cache\SettingsCacheInvalidationObserver;
use Nowo\InstanceSettingsBundle\Doctrine\SequenceId;
use Nowo\InstanceSettingsBundle\Doctrine\SettingsEntityManager;
use Nowo\InstanceSettingsBundle\Entity\SettingValue;
use Nowo\InstanceSettingsBundle\Event\SettingsPendingEventsInterface;
use Nowo\InstanceSettingsBundle\Runtime\RuntimeSettingTables;
use Nowo\InstanceSettingsBundle\SectionTest\SectionTestStore;
use Nowo\InstanceSettingsBundle\Transaction\InstanceSettingsTransactionRunner;
use Nowo\TransactionContract\TransientStorageFailure;

use function array_filter;
use function array_values;
use function implode;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_scalar;
use function is_string;
use function sprintf;

/**
 * Doctrine ORM storage of the instance settings.
 *
 * Since 1.11 (architecture bar rule 6) every read and write goes through the bundle's private entity manager
 * ({@see SettingsEntityManager}): a save flushes only the bundle rows, never a change the application left pending in
 * its own entity manager, and no application manager is ever reset. The connection is shared, so a transaction the
 * application opened around the call includes the rows.
 *
 * Worker-safe without `kernel.reset`: the private manager is cleared after every write unit and replaced when closed,
 * and reads use {@see Query::HINT_REFRESH} so rows are re-hydrated (and decrypted again) instead of being served stale
 * from the identity map of an earlier request.
 *
 * 1.19 (Beacon spec 239): {@see self::transactional()} runs through the bundle's own
 * {@see InstanceSettingsTransactionRunner} (a transient storage failure is a {@see TransientStorageFailure}, and a failed
 * unit leaves nothing pending in the private manager), and the writers of a section are serialized by
 * {@see self::lockSection()} ({@see SectionLock}). Every read re-checks the section name byte for byte (a folding
 * collation of an existing table can match a look-alike).
 *
 * 1.27 (`process_cache`): {@see self::loadSnapshotRows()} reads the committed rows as plain data with one DBAL query (no
 * hydration, no decryption), and every flushed write is reported to {@see SettingsCacheInvalidationObserver}, which
 * deletes the shared generation token after the commit.
 */
final class DoctrineSettingValueRepository implements SettingValueRepositoryInterface, SectionLockingRepositoryInterface, StoredSecretStateInterface, SettingsSnapshotReaderInterface
{
    /** Sections that are not settings (1.18 section test state, 1.19 section locks). */
    private const RESERVED_SECTIONS = [SectionTestStore::REPORTS, SectionTestStore::LOCKS, SectionTestStore::RATES, SectionLock::SECTION];

    private readonly SettingsEntityManager $entityManager;

    private readonly InstanceSettingsTransactionRunner $runner;

    /** Open {@see transactional()} levels: the private manager is cleared when the outermost one ends (back to 0 in finally). */
    private int $depth = 0;

    /**
     * @param ManagerRegistry $registry Doctrine registry
     * @param string|null $entityManagerName `doctrine.entity_manager` (null = the manager that maps the entity)
     * @param SettingsEntityManager|null $entityManager the bundle's private manager (shared with the file store)
     * @param SettingsPendingEventsInterface|null $pendingEvents dispatches the events committed by {@see transactional()}
     *                                                           once it returned (1.11.1)
     * @param InstanceSettingsTransactionRunner|null $runner the bundle's runner (1.19; null = one on the private manager)
     * @param SettingsCacheInvalidationObserver|null $cacheInvalidation 1.27: told about every flushed write
     *                                                                  (`process_cache.enabled`)
     */
    public function __construct(
        ManagerRegistry $registry,
        ?string $entityManagerName = null,
        ?SettingsEntityManager $entityManager = null,
        private readonly ?SettingsPendingEventsInterface $pendingEvents = null,
        ?InstanceSettingsTransactionRunner $runner = null,
        private readonly ?RuntimeSettingTables $runtimeSettings = null,
        private readonly ?SettingsCacheInvalidationObserver $cacheInvalidation = null,
    ) {
        $this->entityManager = $entityManager ?? new SettingsEntityManager($registry, $entityManagerName);
        $this->runner        = $runner ?? new InstanceSettingsTransactionRunner($this->entityManager);
    }

    /**
     * Every stored setting row, ordered by section and name (the reserved section test rows left out, 1.18).
     */
    public function findAll(): array
    {
        // 1.18 (audit PU-L6): the section test state (reserved `_section_test_*` sections) is not a setting.
        /** @var list<SettingValue> $rows */
        $rows = $this->query('SELECT s FROM %s s WHERE s.section NOT IN (:reserved) ORDER BY s.section ASC, s.name ASC')
            ->setParameter('reserved', self::RESERVED_SECTIONS)
            ->getResult();

        return $rows;
    }

    /**
     * Rows of one section, ordered by name (the section name re-checked byte for byte).
     */
    public function findBySection(string $section): array
    {
        /** @var list<SettingValue> $rows */
        $rows = $this->query('SELECT s FROM %s s WHERE s.section = :section ORDER BY s.name ASC')
            ->setParameter('section', $section)
            ->getResult();

        return $this->exactly($rows, $section);
    }

    /**
     * Rows of one section as last committed: a locking read inside the open unit (1.19).
     */
    public function findBySectionForUpdate(string $section): array
    {
        /** @var list<SettingValue> $rows */
        $rows = $this->query('SELECT s FROM %s s WHERE s.section = :section ORDER BY s.name ASC')
            ->setParameter('section', $section)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return $this->exactly($rows, $section);
    }

    /**
     * The stored (encrypted) secret column of each secret row of a section (1.19, audit QQ-L-1): read with DBAL, never
     * decrypted. With `$forUpdate` a locking read on MySQL / MariaDB / PostgreSQL (audit QQ-D-M-1; SQLite locks the
     * database for a writing transaction).
     */
    public function storedSecretStates(string $section, bool $forUpdate = false): array
    {
        $entityManager = $this->entityManager->get();
        $metadata      = $entityManager->getClassMetadata(SettingValue::class);
        $connection    = $entityManager->getConnection();
        $platform      = $connection->getDatabasePlatform();
        $rows          = $connection->fetchAllAssociative(sprintf(
            'SELECT %1$s AS section, %2$s AS name, %3$s AS secret FROM %4$s WHERE %1$s = ? AND %3$s IS NOT NULL%5$s',
            $metadata->getColumnName('section'),
            $metadata->getColumnName('name'),
            $metadata->getColumnName('secretValue'),
            $metadata->getTableName(),
            $forUpdate && ($platform instanceof AbstractMySQLPlatform || $platform instanceof PostgreSQLPlatform) ? ' FOR UPDATE' : '',
        ), [$section]);
        $states = [];
        foreach (array_filter($rows, static fn (array $row): bool => (string) $row['section'] === $section) as $row) {
            $states[(string) $row['name']] = (string) $row['secret'];
        }

        return $states;
    }

    /**
     * Every stored setting row as plain data (1.27, `process_cache`): one DBAL query on the connection of the manager that
     * maps the entity (no private manager is built, no row is hydrated, no secret is decrypted), on the primary of a
     * primary / read-replica connection (the connection then stays on the primary, DBAL's rule). The reserved sections (lock
     * sentinels) are left out by the query; a value that is not a JSON scalar reads as null (the field default).
     */
    public function loadSnapshotRows(): array
    {
        $source     = $this->entityManager->source();
        $metadata   = $source->getClassMetadata(SettingValue::class);
        $connection = $source->getConnection();
        if ($connection instanceof PrimaryReadReplicaConnection) {
            // Audit ZRL-L3: the snapshot is shared through the token for every process; a lagging replica would publish
            // rows older than the commit that deleted the token.
            $connection->ensureConnectedToPrimary();
        }
        $platform = $connection->getDatabasePlatform();
        $section  = $metadata->getColumnName('section');
        $name     = $metadata->getColumnName('name');
        $records  = $connection->fetchAllAssociative(sprintf(
            'SELECT %1$s AS id, %2$s AS section, %3$s AS name, %4$s AS value, %5$s AS secret, %6$s AS updated_at FROM %7$s WHERE %2$s NOT IN (?, ?, ?, ?) ORDER BY %2$s ASC, %3$s ASC',
            $metadata->getSingleIdentifierColumnName(),
            $section,
            $name,
            $metadata->getColumnName('value'),
            $metadata->getColumnName('secretValue'),
            $metadata->getColumnName('updatedAt'),
            $metadata->getTableName(),
        ), self::RESERVED_SECTIONS);
        $json  = Type::getType(Types::JSON);
        $dates = Type::getType(Types::DATETIME_IMMUTABLE);
        $rows  = [];
        foreach ($records as $record) {
            $value     = $json->convertToPHPValue($record['value'], $platform);
            $updatedAt = $dates->convertToPHPValue($record['updated_at'], $platform);
            $rows[]    = new CachedSettingRow(
                (string) $record['section'],
                (string) $record['name'],
                (int) $record['id'],
                is_bool($value) || is_int($value) || is_float($value) || is_string($value) ? $value : null,
                is_string($record['secret']) ? $record['secret'] : null,
                $updatedAt instanceof DateTimeImmutable ? $updatedAt : new DateTimeImmutable('@0'),
            );
        }

        return $rows;
    }

    /**
     * Whether a transaction is open on the storage connection (1.27).
     */
    public function inTransaction(): bool
    {
        return $this->entityManager->source()->getConnection()->isTransactionActive();
    }

    /**
     * Database, host, port, path and table of the store (1.27): the key of the shared generation token.
     */
    public function snapshotIdentity(): string
    {
        $source = $this->entityManager->source();
        $params = $source->getConnection()->getParams();
        if (!isset($params['dbname']) && isset($params['primary']) && is_array($params['primary'])) {
            // A primary / read-replica connection: the primary's parameters.
            $params = $params['primary'];
        }
        $parts = [];
        foreach (['dbname', 'host', 'port', 'path'] as $key) {
            $parts[] = isset($params[$key]) && is_scalar($params[$key]) ? (string) $params[$key] : '';
        }
        $parts[] = $source->getClassMetadata(SettingValue::class)->getTableName();

        return implode('|', $parts);
    }

    /**
     * Takes the write lock of a section in the open unit (1.19, {@see SectionLock}).
     */
    public function lockSection(string $section): void
    {
        $entityManager = $this->entityManager->get();
        $metadata      = $entityManager->getClassMetadata(SettingValue::class);
        $connection    = $entityManager->getConnection();
        $id            = $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? null : SequenceId::next($connection, $metadata);
        SectionLock::acquire($connection, $metadata->getTableName(), [
            'section'    => $metadata->getColumnName('section'),
            'name'       => $metadata->getColumnName('name'),
            'updated_at' => $metadata->getColumnName('updatedAt'),
            'id'         => $metadata->getSingleIdentifierColumnName(),
        ], $section, new DateTimeImmutable(), $id);
    }

    /**
     * Persists and removes rows with a single flush of the bundle's private entity manager (never the application's).
     * A failed flush closes only that private manager; the next call gets a fresh one.
     */
    public function apply(array $save, array $remove): void
    {
        $entityManager = $this->entityManager->get();
        foreach ($save as $row) {
            $entityManager->persist($row);
        }
        foreach ($remove as $row) {
            // @igor-ignore - Unit-of-work scheduling on the bundle's private entity manager, cleared after the write unit.
            $entityManager->remove($row);
        }

        try {
            $entityManager->flush();
            // 1.20 (runtime_setting.enabled): every write path (form, API, import, seed) changes the section version
            // token in the same unit of work, and drops the previous value of a rotation of the written fields.
            if ($this->runtimeSettings instanceof RuntimeSettingTables) {
                $rows = [];
                foreach ([...$save, ...$remove] as $row) {
                    $rows[] = [$row->getSection(), $row->getName()];
                }
                $this->runtimeSettings->rowsWritten($rows);
            }
            // 1.27: the shared generation token is deleted after the commit (at once outside a transaction).
            if ($this->cacheInvalidation instanceof SettingsCacheInvalidationObserver && ($save !== [] || $remove !== [])) {
                $this->cacheInvalidation->rowsWritten($entityManager->getConnection()->isTransactionActive());
            }
        } finally {
            if ($this->depth === 0) {
                // @igor-ignore - Clears the bundle's own private unit of work at the end of the write unit (rule 6).
                $this->entityManager->clear();
            }
        }
    }

    /**
     * Runs the callback in one transaction of the private entity manager (on the shared connection), through the bundle's
     * runner (1.19): one attempt; a transient failure is a {@see TransientStorageFailure}.
     */
    public function transactional(callable $callback): mixed
    {
        // @igor-ignore - Nesting counter of the running call, back to 0 in finally (never spans requests).
        ++$this->depth;
        try {
            $result = $this->runner->run($callback);
        } finally {
            // @igor-ignore - Nesting counter of the running call, back to 0 in finally (never spans requests).
            if (--$this->depth === 0) {
                // @igor-ignore - Clears the bundle's own private unit of work at the end of the write unit (rule 6).
                $this->entityManager->clear();
            }
        }
        $this->afterTransactional();

        return $result;
    }

    /**
     * After the outermost {@see transactional()} returned: its committed events, when no transaction is open any more.
     */
    private function afterTransactional(): void
    {
        if ($this->depth === 0) {
            $this->pendingEvents?->dispatchPending();
        }
    }

    /**
     * The rows whose section is exactly `$section` (a folding or PAD SPACE collation matches look-alikes).
     *
     * @param list<SettingValue> $rows
     *
     * @return list<SettingValue>
     */
    private function exactly(array $rows, string $section): array
    {
        return array_values(array_filter($rows, static fn (SettingValue $row): bool => $row->getSection() === $section));
    }

    private function query(string $dql): Query
    {
        return $this->entityManager->get()
            ->createQuery(sprintf($dql, SettingValue::class))
            ->setHint(Query::HINT_REFRESH, true);
    }
}
