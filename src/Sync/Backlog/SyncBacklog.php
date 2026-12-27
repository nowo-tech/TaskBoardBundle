<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Sync\Backlog\Entity\TaskSyncBacklogItem;
use Nowo\TaskBoardBundle\ValueObject\Uuid;
use Throwable;

use function array_map;
use function bin2hex;
use function count;
use function implode;
use function is_numeric;
use function is_string;
use function max;
use function random_bytes;
use function strlen;
use function substr;

/**
 * Since 3.31.0 (ClickUp complete import, P1): the `task_board_sync_backlog` rows of a connection, with plain DBAL
 * statements (never the unit of work), so the MySQL / MariaDB rule holds: no locking read before an INSERT.
 *
 * - **Write.** A plain unique-keyed INSERT; on a duplicate (inside a savepoint when a transaction is open, so the
 *   caller's transaction stays usable on PostgreSQL) one UPDATE of that row by its unique key, which locks it and makes it
 *   pending again with the new cursor and marker.
 * - **Cursor and done.** Compare-and-set UPDATEs: `… WHERE id = ? AND cursor_value <=> ? AND remote_marker <=> ?`
 *   written portably (`IS NULL` or `= ?`). A row rewritten meanwhile (a later need of the same item) is left pending.
 * - **Read.** Plain reads, oldest first.
 *
 * Stateless (worker mode).
 *
 * @internal
 */
final readonly class SyncBacklog
{
    /** An unavailable row is asked again after this long. */
    public const UNAVAILABLE_RETRY = 'P1D';

    private const TABLE = TaskSyncBacklogItem::TABLE;

    private const PENDING = SyncBacklogState::Pending->value;

    private const UNAVAILABLE = SyncBacklogState::Unavailable->value;

    private const DONE = SyncBacklogState::Done->value;

    public function __construct(private EntityManagerInterface|Connection $db)
    {
    }

    /**
     * Writes the requests (new rows, or rows made pending again). Returns how many rows were inserted.
     *
     * @param iterable<SyncBacklogRequest> $requests
     */
    public function defer(string $connectionId, iterable $requests, DateTimeImmutable $now): int
    {
        $inserted = 0;
        foreach ($requests as $request) {
            $inserted += $this->upsert($connectionId, $request, $now) ? 1 : 0;
        }

        return $inserted;
    }

    /**
     * The rows of `$kinds` due now (pending, or unavailable past their retry), oldest first.
     *
     * @param list<SyncBacklogKind> $kinds
     *
     * @return list<SyncBacklogRow>
     */
    public function due(string $connectionId, array $kinds, DateTimeImmutable $now, int $limit): array
    {
        if ($kinds === [] || $limit < 1) {
            return [];
        }
        $rows = $this->connection()->createQueryBuilder()
            ->select('id', 'kind', 'item_id', 'scope_key', 'cursor_value', 'remote_marker', 'state', 'attempts', 'created_at')
            ->from(self::TABLE)
            ->where('connection_id = :connection')
            ->andWhere('kind IN (:kinds)')
            ->andWhere('state IN (:states)')
            ->andWhere('(next_attempt_at IS NULL OR next_attempt_at <= :now)')
            ->setParameter('connection', $connectionId)
            ->setParameter('kinds', array_map(static fn (SyncBacklogKind $kind): string => $kind->value, $kinds), ArrayParameterType::STRING)
            ->setParameter('states', [self::PENDING, self::UNAVAILABLE], ArrayParameterType::STRING)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            // A task's rows written together stay together (one revisit reads them all).
            ->orderBy('created_at', 'ASC')->addOrderBy('item_id', 'ASC')->addOrderBy('id', 'ASC')
            ->setMaxResults($limit)
            ->executeQuery()->fetchAllAssociative();

        return array_map($this->row(...), $rows);
    }

    /** The row of a scope (e.g. the time fallback's position), whatever its state; null when none. */
    public function scope(string $connectionId, SyncBacklogKind $kind, string $scopeKey): ?SyncBacklogRow
    {
        $row = $this->connection()->createQueryBuilder()
            ->select('id', 'kind', 'item_id', 'scope_key', 'cursor_value', 'remote_marker', 'state', 'attempts', 'created_at')
            ->from(self::TABLE)
            ->where('connection_id = :connection')->andWhere('kind = :kind')->andWhere('item_id = :item')->andWhere('scope_key = :scope')
            ->setParameter('connection', $connectionId)->setParameter('kind', $kind->value)->setParameter('item', '')->setParameter('scope', $scopeKey)
            ->executeQuery()->fetchAssociative();

        return $row === false ? null : $this->row($row);
    }

    /**
     * Compare-and-set: moves the row's cursor from what it had when it was read to `$cursor`, still pending. False when
     * the row changed meanwhile (another process moved it, or a later need rewrote it).
     */
    public function advance(SyncBacklogRow $row, ?string $cursor, DateTimeImmutable $now): bool
    {
        return $this->compareAndSet($row, ['cursor_value' => $this->cut($cursor, 255), 'state' => self::PENDING, 'last_error_code' => null, 'next_attempt_at' => null], $now);
    }

    /** Compare-and-set: the row is read (done). False when it changed meanwhile: it stays as the other writer left it. */
    public function complete(SyncBacklogRow $row, DateTimeImmutable $now): bool
    {
        return $this->compareAndSet($row, ['state' => self::DONE, 'last_error_code' => null, 'next_attempt_at' => null], $now);
    }

    /**
     * Compare-and-set: one more failed attempt. The row stays pending until `$maxAttempts` (then unavailable, asked again
     * a day later); `$unavailable` makes it unavailable at once (the provider refused the feature or the access).
     */
    public function fail(SyncBacklogRow $row, string $errorCode, DateTimeImmutable $now, int $maxAttempts, int $retrySeconds, bool $unavailable = false): bool
    {
        $attempts    = $row->attempts + 1;
        $unavailable = $unavailable || $attempts >= max(1, $maxAttempts);

        return $this->compareAndSet($row, [
            'state'           => $unavailable ? self::UNAVAILABLE : self::PENDING,
            'attempts'        => $attempts,
            'last_error_code' => $this->cut($errorCode, 32),
            'next_attempt_at' => $unavailable ? $now->add(new DateInterval(self::UNAVAILABLE_RETRY)) : $now->add(new DateInterval('PT' . max(1, $retrySeconds) . 'S')),
        ], $now);
    }

    /** Rows of the connection not read yet (pending or unavailable), every kind. */
    public function remaining(string $connectionId): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE connection_id = ? AND state IN (?, ?)',
            [$connectionId, self::PENDING, self::UNAVAILABLE],
        );
    }

    /**
     * Per kind: the rows not read yet, how many of them are unavailable, and the oldest one.
     *
     * @return list<array{kind: SyncBacklogKind, count: int, unavailable: int, oldestItem: string, oldestAt: DateTimeImmutable}>
     */
    public function counts(string $connectionId): array
    {
        $db   = $this->connection();
        $rows = $db->fetchAllAssociative(
            'SELECT kind, state, COUNT(*) AS n, MIN(created_at) AS oldest FROM ' . self::TABLE . ' WHERE connection_id = ? AND state IN (?, ?) GROUP BY kind, state',
            [$connectionId, self::PENDING, self::UNAVAILABLE],
        );
        $counts = [];
        foreach ($rows as $row) {
            $kind = SyncBacklogKind::tryFrom((string) $row['kind']);
            if (!$kind instanceof SyncBacklogKind) {
                continue;
            }
            $oldest = new DateTimeImmutable((string) $row['oldest']);
            $entry  = $counts[$kind->value] ?? ['kind' => $kind, 'count' => 0, 'unavailable' => 0, 'oldestAt' => $oldest];
            $entry['count'] += (int) $row['n'];
            $entry['unavailable'] += $row['state'] === self::UNAVAILABLE ? (int) $row['n'] : 0;
            $entry['oldestAt']    = $oldest < $entry['oldestAt'] ? $oldest : $entry['oldestAt'];
            $counts[$kind->value] = $entry;
        }
        $result = [];
        foreach ($counts as $entry) {
            $item = $db->fetchOne(
                'SELECT CASE WHEN item_id = ? THEN scope_key ELSE item_id END FROM ' . self::TABLE . ' WHERE connection_id = ? AND kind = ? AND state IN (?, ?) ORDER BY created_at ASC, id ASC',
                ['', $connectionId, $entry['kind']->value, self::PENDING, self::UNAVAILABLE],
            );
            $result[] = $entry + ['oldestItem' => is_string($item) ? $item : ''];
        }

        return $result;
    }

    /** Removes every row of the connection (unlink). Returns the rows removed. */
    public function forgetConnection(string $connectionId): int
    {
        return (int) $this->connection()->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE connection_id = ?', [$connectionId]);
    }

    /** True when this call inserted the row; false when it made an existing one pending again. */
    private function upsert(string $connectionId, SyncBacklogRequest $request, DateTimeImmutable $now): bool
    {
        $db     = $this->connection();
        $itemId = $this->cut($request->itemId, 128) ?? '';
        $scope  = $this->cut($request->scopeKey, 128) ?? '';
        $cursor = $this->cut($request->cursor, 255);
        $marker = $this->cut($request->remoteMarker, 64);
        try {
            $this->inSavepoint($db, static fn (): int => (int) $db->insert(self::TABLE, [
                'id'              => Uuid::generate()->toString(),
                'connection_id'   => $connectionId,
                'kind'            => $request->kind->value,
                'item_id'         => $itemId,
                'scope_key'       => $scope,
                'cursor_value'    => $cursor,
                'remote_marker'   => $marker,
                'state'           => self::PENDING,
                'attempts'        => 0,
                'last_error_code' => null,
                'next_attempt_at' => null,
                'created_at'      => $now,
                'updated_at'      => $now,
            ], ['created_at' => Types::DATETIME_IMMUTABLE, 'updated_at' => Types::DATETIME_IMMUTABLE, 'attempts' => Types::INTEGER]));

            return true;
        } catch (UniqueConstraintViolationException) {
            // The row exists: one UPDATE by its unique key (it locks the row). A done row is a new need: it queues as new.
            // `created_at` is assigned first: MySQL reads the columns a SET list already assigned.
            $db->executeStatement(
                'UPDATE ' . self::TABLE . ' SET created_at = CASE WHEN state = ? THEN ? ELSE created_at END, state = ?, cursor_value = ?, remote_marker = ?, attempts = 0, last_error_code = NULL, next_attempt_at = NULL, updated_at = ?'
                . ' WHERE connection_id = ? AND kind = ? AND item_id = ? AND scope_key = ?',
                [self::DONE, $now, self::PENDING, $cursor, $marker, $now, $connectionId, $request->kind->value, $itemId, $scope],
                [1 => Types::DATETIME_IMMUTABLE, 5 => Types::DATETIME_IMMUTABLE],
            );

            return false;
        }
    }

    /**
     * @param array<string, DateTimeImmutable|int|string|null> $set
     */
    private function compareAndSet(SyncBacklogRow $row, array $set, DateTimeImmutable $now): bool
    {
        $set['updated_at'] = $now;
        $assignments       = [];
        $params            = [];
        $types             = [];
        foreach ($set as $column => $value) {
            $assignments[] = $column . ' = ?';
            if ($value instanceof DateTimeImmutable) {
                $types[count($params)] = Types::DATETIME_IMMUTABLE;
            }
            $params[] = $value;
        }
        $where    = ['id = ?'];
        $params[] = $row->id;
        // `<=>` (NULL-safe equality), written portably.
        foreach (['cursor_value' => $row->cursor, 'remote_marker' => $row->remoteMarker] as $column => $expected) {
            if ($expected === null) {
                $where[] = $column . ' IS NULL';
            } else {
                $where[]  = $column . ' = ?';
                $params[] = $expected;
            }
        }
        $where[]  = 'state = ?';
        $params[] = $row->state->value;

        return $this->connection()->executeStatement('UPDATE ' . self::TABLE . ' SET ' . implode(', ', $assignments) . ' WHERE ' . implode(' AND ', $where), $params, $types) === 1;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function row(array $row): SyncBacklogRow
    {
        return new SyncBacklogRow(
            (string) $row['id'],
            SyncBacklogKind::from((string) $row['kind']),
            (string) $row['item_id'],
            (string) $row['scope_key'],
            is_string($row['cursor_value']) ? $row['cursor_value'] : null,
            is_string($row['remote_marker']) ? $row['remote_marker'] : null,
            SyncBacklogState::from((string) $row['state']),
            is_numeric($row['attempts']) ? (int) $row['attempts'] : 0,
            new DateTimeImmutable((string) $row['created_at']),
        );
    }

    /**
     * @template T
     *
     * @param callable(): T $write
     *
     * @return T
     */
    private function inSavepoint(Connection $db, callable $write): mixed
    {
        if (!$db->isTransactionActive()) {
            return $write();
        }
        $name = TaskBoardSavepoint::PREFIX . bin2hex(random_bytes(6));
        $db->createSavepoint($name);
        try {
            $result = $write();
        } catch (Throwable $exception) {
            $db->rollbackSavepoint($name);

            throw $exception;
        }
        if ($db->getDatabasePlatform()->supportsReleaseSavepoints()) {
            $db->releaseSavepoint($name);
        }

        return $result;
    }

    private function cut(?string $value, int $length): ?string
    {
        return $value === null || strlen($value) <= $length ? $value : substr($value, 0, $length);
    }

    private function connection(): Connection
    {
        return $this->db instanceof Connection ? $this->db : $this->db->getConnection();
    }
}
