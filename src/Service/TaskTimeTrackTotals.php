<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\TaskBoardBundle\Doctrine\LockConflict;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeTrackCount;
use Nowo\TransactionContract\TransientStorageFailure;
use Throwable;

use function array_chunk;
use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function date_default_timezone_get;
use function in_array;
use function is_string;
use function max;
use function sort;
use function spl_object_id;
use function strval;
use function time;

/**
 * Since 3.9.0 (Beacon D-20261129-07): keeps `Task::$totalTimeSeconds` in step with what each TimeTrack entry counts —
 * created, imported, voided, unvoided or corrected — through the per-entry ledger {@see TaskTimeTrackCount}.
 *
 * Since 3.9.1 (audit ZFT-L1/L2) every change is a **reconcile of one entry**: under the locks, the entry's current state
 * is read from TimeTrack ({@see TimeTrackEntryStateReaderInterface}: its task, seconds and void mark, through TimeTrack's
 * public read port) and the totals move from what the ledger row says the entry counts to what it counts now. The order
 * in which TimeTrack's events arrive no longer matters: a void and an unvoid of the same second handled the other way
 * round, a void handled before the entry's creation, a correction racing a void, a replay — each leaves the totals at
 * what TimeTrack holds. An entry the ledger does not know counted nothing yet when it was written after the ledger's epoch
 * (its creation event is still to come), and its event's "before" when it was written earlier (counted by TaskBoard <=
 * 3.8). The epoch is a reserved ledger row ({@see self::EPOCH_ENTRY}), written on first use and moved by
 * {@see self::recompute()}.
 *
 * An import's "before" is authoritative for an unknown entry written before the epoch (audit ZFT-v-L1); since 3.9.2 an
 * entry written after it starts from nothing whatever its import says (audit ZFT-v2-L1).
 *
 * Without a read port (TimeTrack < 2.5), or for an entry the port does not return (ownerless, anonymised, gone),
 * {@see self::follow()} keeps the 3.9.0 rule: the event says what the entry counts **now** and, for an entry the ledger
 * does not know, what it counted before; a change older than the one the ledger holds (`occurredAt` before `applied_at`)
 * is ignored, and a repeated creation moves nothing.
 *
 * Concurrency (REQ-RUNTIME-003): one write unit at the connection's level (a savepoint inside a host's transaction).
 * Inside it the TaskBoard task rows involved are locked first, in ascending id (`SELECT … FOR UPDATE`, the bundle's lock
 * order), then the entry's ledger row, then TimeTrack's state is read (TimeTrack dispatches its events after its commit,
 * so the handler of the last change reads that change); the totals move by one
 * `UPDATE … SET total_time_seconds = total_time_seconds + ?` each (clamped at 0 in the same unit), never from a value
 * read in PHP. When the ledger row or TimeTrack names a task the unit did not lock (it changed after the unlocked read),
 * the unit is rolled back and run again with it locked (at most {@see self::ATTEMPTS} times, then
 * {@see TransientStorageFailure}). Two first changes that race on inserting the ledger row end with one unique key
 * violation, and that unit is replayed once (it then reads the row). A deadlock or lock wait timeout is rolled back and
 * thrown as {@see TransientStorageFailure}. Stateless.
 */
final readonly class TaskTimeTrackTotals
{
    /**
     * Since 3.9.1: the ledger row that holds the epoch in its `applied_at` (no TimeTrack id is this long, so it never
     * names an entry). An unknown entry written before it was counted by TaskBoard <= 3.8; one written after it counted
     * nothing yet.
     */
    public const EPOCH_ENTRY = '#nowo-task-board:time-track-ledger:epoch';

    /** Since 3.9.1: runs of a unit when the entry keeps naming tasks it did not lock. */
    public const ATTEMPTS = 3;

    /** Ids per `IN` list. */
    private const CHUNK = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?ManagerRegistry $managerRegistry = null,
        // Since 3.9.1 (audit ZFT-L1/L2): TimeTrack's current state of an entry (TimeTrack >= 2.5); null: the events only.
        private ?TimeTrackEntryStateReaderInterface $entries = null,
    ) {
    }

    /**
     * The entry `$entryId` now counts `$seconds` on `$taskId` (null or '': on no task; a voided entry counts 0). When the
     * ledger has no row for it, `$beforeTaskId` / `$beforeSeconds` are what it counted before this change (0 for a new
     * entry). Tasks that are not TaskBoard tasks are skipped. `$newEntry` (a timer stop or a created entry): an entry the
     * ledger already knows moves nothing (a repeated creation never counts it again). True when a total moved.
     *
     * Since 3.9.1, with a read port that returns the entry, those values are only the fallback: the entry is reconciled
     * with its current state in TimeTrack (see the class), so any order of its events ends at the same totals.
     * `$beforeIsKnown` (audit ZFT-v-L1): the event's "before" is authoritative (an import carries the entry's previous
     * task and duration), so an entry the ledger does not know, written before the epoch, starts from it even on a
     * creation. Since 3.9.2 (audit ZFT-v2-L1) it is never applied to an entry written after the epoch: that entry counted
     * nothing yet, whatever its import says it counted before (its "Updated" handled before its "Created"). The reserved
     * {@see self::EPOCH_ENTRY} is never an entry (false, nothing written; audit ZFT-v-I1).
     *
     * `$createdAt` (since 3.9.2, audit ZFT-v3-L2): when TimeTrack wrote the entry, from the event's entity; for an entry the
     * read port hides, one written at or after the epoch starts from nothing (as one the port returns).
     *
     * Inside a host's transaction (audit ZFT-v-I2) a task that changes between the unlocked read and the locks is not
     * retried: the savepoint's rollback keeps the locks already taken, so a rerun could break the lock order. It is a
     * {@see TransientStorageFailure} at once (the host retries its own unit).
     *
     * @throws TransientStorageFailure on a deadlock or lock wait timeout (nothing was written)
     */
    public function follow(string $entryId, ?string $taskId, int $seconds, ?string $beforeTaskId = null, int $beforeSeconds = 0, ?DateTimeImmutable $occurredAt = null, bool $newEntry = false, bool $beforeIsKnown = false, ?DateTimeImmutable $createdAt = null): bool
    {
        if ($entryId === self::EPOCH_ENTRY) {
            return false;
        }
        $nested       = $this->entityManager->getConnection()->getTransactionNestingLevel() > 0;
        $taskId       = $taskId === '' ? null : $taskId;
        $beforeTaskId = $beforeTaskId === '' ? null : $beforeTaskId;
        $epoch        = $this->entries?->available() === true ? $this->epoch() : null;
        // Read without a lock, only to know which task rows to lock: the task the ledger names and the entry's task in
        // TimeTrack now may be neither of the event's two (a late event). The unit checks them again under its locks.
        $also = array_filter([$this->ledgerTask($entryId), $epoch instanceof DateTimeImmutable ? $this->entries?->current($entryId)?->taskId : null], is_string(...));
        for ($attempt = 1;; ++$attempt) {
            $candidates = array_values(array_unique(array_filter([$taskId, $beforeTaskId, ...$also], is_string(...))));
            if ($candidates === []) {
                return false;
            }
            $write = fn (): array => $this->apply($entryId, $candidates, $taskId, max(0, $seconds), $beforeTaskId, max(0, $beforeSeconds), $occurredAt, $newEntry, $beforeIsKnown, $epoch, $createdAt);
            try {
                $moved = $this->replayingInsertRace($write);

                break;
            } catch (TimeTrackLedgerTasksChanged $changed) {
                if ($nested || $attempt >= self::ATTEMPTS) {
                    throw TransientStorageFailure::fromPrevious($changed);
                }
                $also = [...$also, ...$changed->taskIds];
            }
        }
        // After the commit: loaded tasks follow the database.
        foreach ($moved as $id) {
            $this->follows($id);
        }

        return $moved !== [];
    }

    /**
     * Since 3.9.1 (audit ZFT-I2): drops the ledger rows of these tasks whose entry TimeTrack says is gone — after
     * `TIME_ENTRIES_REMOVED`, which names no entry. Audit ZFT-v-L1: only an entry TimeTrack's store confirms is gone
     * ({@see TimeTrackEntryStateReaderInterface::gone()}); one the read port hides (ownerless, anonymised) keeps its row.
     * Task rows locked first, then the ledger rows, in one unit. Returns the rows dropped (0 without a read port).
     *
     * @param list<string> $taskIds
     *
     * @throws TransientStorageFailure
     */
    public function prune(array $taskIds): int
    {
        $entries = $this->entries;
        $taskIds = array_values(array_filter($taskIds, static fn (string $id): bool => $id !== ''));
        if ($taskIds === [] || $entries?->available() !== true) {
            return 0;
        }

        return $this->unit(function () use ($taskIds, $entries): int {
            $this->lockTasks($taskIds);
            /** @var list<string> $rows */
            $rows = $this->entityManager->createQuery('SELECT c.entryId FROM ' . TaskTimeTrackCount::class . ' c WHERE c.taskId IN (:ids) ORDER BY c.entryId ASC')
                ->setParameter('ids', $taskIds)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getSingleColumnResult();
            $gone = array_values(array_filter($rows, $entries->gone(...)));
            foreach (array_chunk($gone, self::CHUNK) as $chunk) {
                $this->entityManager->createQuery('DELETE FROM ' . TaskTimeTrackCount::class . ' c WHERE c.entryId IN (:ids)')
                    ->setParameter('ids', $chunk)
                    ->execute();
            }

            return count($gone);
        });
    }

    /**
     * Moves one task's total by `$deltaSeconds` (clamped at 0) without the ledger — for changes that name no entry
     * (TimeTrack's removal of imported entries carries per-task sums only). True when the task exists.
     *
     * @throws TransientStorageFailure
     */
    public function adjust(string $taskId, int $deltaSeconds): bool
    {
        if ($deltaSeconds === 0 || $taskId === '') {
            return false;
        }

        $moved = $this->unit(function () use ($taskId, $deltaSeconds): bool {
            if ($this->lockTasks([$taskId]) === []) {
                return false;
            }
            $this->move($taskId, $deltaSeconds);

            return true;
        });
        if ($moved) {
            $this->follows($taskId);
        }

        return $moved;
    }

    /**
     * Since 3.9.0 (audit ZFT-I1): sets the totals of these tasks to what TimeTrack counts for them now (`$secondsByTask`,
     * task id => seconds of its non-voided entries; a task left out counts 0), each task row locked, in one unit. For the
     * one-off recompute of a host that ran TimeTrack >= 2.5 before TaskBoard 3.9. Returns the tasks whose total changed.
     *
     * Since 3.9.1 the ledger follows: the rows of these tasks are dropped (the totals now hold what each entry counts in
     * TimeTrack) and, with a read port, the epoch moves to now (since 3.9.2 one second after now, audit ZFT-v3-L1), so the
     * next change of any of those entries is taken from its event's "before", as for an entry counted before the ledger.
     *
     * @param list<string> $taskIds
     * @param array<string, int> $secondsByTask
     *
     * @throws TransientStorageFailure
     *
     * @return list<string>
     */
    public function recompute(array $taskIds, array $secondsByTask): array
    {
        if ($taskIds === []) {
            return [];
        }
        $epoch   = $this->entries?->available() === true ? $this->epoch() : null;
        $changed = $this->unit(function () use ($taskIds, $secondsByTask, $epoch): array {
            $changed = [];
            $locked  = $this->lockTasks($taskIds);
            foreach ($locked as $id) {
                $changed[] = (int) $this->entityManager->createQuery('UPDATE ' . Task::class . ' t SET t.totalTimeSeconds = :total WHERE t.id = :id AND t.totalTimeSeconds <> :total')
                    ->setParameter('total', max(0, $secondsByTask[$id] ?? 0))
                    ->setParameter('id', $id)
                    ->execute() === 1 ? $id : null;
            }
            foreach (array_chunk($locked, self::CHUNK) as $chunk) {
                $this->entityManager->createQuery('DELETE FROM ' . TaskTimeTrackCount::class . ' c WHERE c.taskId IN (:ids)')
                    ->setParameter('ids', $chunk)
                    ->execute();
            }
            if ($epoch instanceof DateTimeImmutable) {
                // Audit ZFT-v3-L1: one second after now. TimeTrack stores `created_at` in whole seconds and the rule is
                // strict (`created_at < epoch`), so every entry the sums counted (committed before this call) is before
                // the epoch, also one written in this very second; an epoch of now() would take it as not yet counted
                // and its next import would count it twice.
                $this->writeLedger(self::EPOCH_ENTRY, true, null, 0, $this->now()->modify('+1 second'));
            }

            return array_values(array_filter($changed, is_string(...)));
        });
        foreach ($changed as $id) {
            $this->follows($id);
        }

        return $changed;
    }

    /**
     * @param list<string> $candidates
     *
     * @throws TimeTrackLedgerTasksChanged when the ledger row or TimeTrack names a task not among `$candidates`
     *
     * @return list<string> the tasks whose total moved
     */
    private function apply(string $entryId, array $candidates, ?string $taskId, int $seconds, ?string $beforeTaskId, int $beforeSeconds, ?DateTimeImmutable $occurredAt, bool $newEntry, bool $beforeIsKnown, ?DateTimeImmutable $epoch, ?DateTimeImmutable $createdAt): array
    {
        $existing = $this->lockTasks($candidates);
        $row      = $this->lockLedger($entryId);
        // Read after the locks: the handler of TimeTrack's last change of the entry sees that change.
        $state = $epoch instanceof DateTimeImmutable ? $this->entries?->current($entryId) : null;
        $stray = array_values(array_diff(array_filter([$row['taskId'] ?? null, $state?->taskId], is_string(...)), $candidates));
        if ($stray !== []) {
            throw new TimeTrackLedgerTasksChanged($stray);
        }
        if ($state instanceof TimeTrackEntryState) {
            // Audit ZFT-L1/L2: what the entry counts now, whatever the event; an unknown entry written after the epoch
            // counted nothing yet (its creation is still to come), one written before it what its event says it counted;
            // an authoritative "before" (an import, audit ZFT-v-L1) is what it counted, but only for an entry written
            // before the epoch too (audit ZFT-v2-L1: an import's "Updated" handled before its "Created" names a "before"
            // that was never counted).
            [$toTask, $toSeconds]     = [$state->taskId, $state->countedSeconds()];
            $useBefore                = $epoch instanceof DateTimeImmutable && $state->createdAt < $epoch && ($beforeIsKnown || !$newEntry);
            [$fromTask, $fromSeconds] = $row !== null ? [$row['taskId'], $row['seconds']] : ($useBefore ? [$beforeTaskId, $beforeSeconds] : [null, 0]);
        } else {
            if ($row !== null && ($newEntry || ($occurredAt instanceof DateTimeImmutable && $row['appliedAt'] > $occurredAt))) {
                // No current state: a change older than the one already applied is ignored (the ledger is newer).
                return [];
            }
            // Audit ZFT-v3-L2: an entry the port hides (ownerless, anonymised) whose event names its creation time follows
            // the same epoch rule: written at or after the epoch, it counted nothing yet whatever its "before" says.
            $counted                  = !$epoch instanceof DateTimeImmutable || !$createdAt instanceof DateTimeImmutable || $createdAt < $epoch;
            [$toTask, $toSeconds]     = [$taskId, $seconds];
            [$fromTask, $fromSeconds] = $row !== null ? [$row['taskId'], $row['seconds']] : ($counted ? [$beforeTaskId, $beforeSeconds] : [null, 0]);
        }
        if ($row === null && $existing === []) {
            // Audit ZFT-I2: no TaskBoard task before or now: nothing to count, no ledger row.
            return [];
        }
        $toTask    = $toTask !== null && in_array($toTask, $existing, true) ? $toTask : null;
        $toSeconds = $toTask === null ? 0 : $toSeconds;
        $deltas    = [];
        if ($fromTask !== null && in_array($fromTask, $existing, true)) {
            $deltas[$fromTask] = -$fromSeconds;
        }
        if ($toTask !== null) {
            $deltas[$toTask] = ($deltas[$toTask] ?? 0) + $toSeconds;
        }
        $applied = $row['appliedAt'] ?? null;
        $at      = $occurredAt instanceof DateTimeImmutable && (!$applied instanceof DateTimeImmutable || $occurredAt > $applied) ? $occurredAt : ($applied ?? new DateTimeImmutable('@0'));
        $this->writeLedger($entryId, $row !== null, $toTask, $toSeconds, $at);
        $moved = [];
        $ids   = array_map(strval(...), array_keys($deltas));
        sort($ids);
        foreach ($ids as $id) {
            if ($deltas[$id] !== 0) {
                $this->move($id, $deltas[$id]);
                $moved[] = $id;
            }
        }

        return $moved;
    }

    /**
     * Runs the unit; a unique key violation (another first change of the entry inserted its ledger row meanwhile) is
     * replayed once, reading that row.
     *
     * @param callable(): list<string> $write
     *
     * @return list<string>
     */
    private function replayingInsertRace(callable $write): array
    {
        try {
            return $this->unit($write);
        } catch (UniqueConstraintViolationException) {
            return $this->unit($write);
        }
    }

    /**
     * Since 3.9.1: the ledger's epoch, written now on first use (a concurrent first write keeps the first one).
     *
     * @throws TransientStorageFailure
     */
    private function epoch(): DateTimeImmutable
    {
        $epoch = $this->ledgerTime(self::EPOCH_ENTRY);
        if ($epoch instanceof DateTimeImmutable) {
            return $epoch;
        }
        $now = $this->now();
        try {
            $this->unit(fn () => $this->writeLedger(self::EPOCH_ENTRY, false, null, 0, $now));
        } catch (UniqueConstraintViolationException) {
            // Another process wrote it first: theirs is the epoch.
        }

        return $this->ledgerTime(self::EPOCH_ENTRY) ?? $now;
    }

    /** The `applied_at` of a ledger row, read without a lock. */
    private function ledgerTime(string $entryId): ?DateTimeImmutable
    {
        /** @var list<array{appliedAt: DateTimeImmutable}> $rows */
        $rows = $this->entityManager->createQuery('SELECT c.appliedAt FROM ' . TaskTimeTrackCount::class . ' c WHERE c.entryId = :entry')
            ->setParameter('entry', $entryId)
            ->getArrayResult();

        return $rows[0]['appliedAt'] ?? null;
    }

    /**
     * Now, whole seconds, in the PHP default time zone: Doctrine stores the wall time without its offset, as TimeTrack
     * stores `created_at` (its `StorageTime::normalize()`), so the two compare as instants.
     */
    private function now(): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . time()))->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /**
     * The TaskBoard task rows among `$ids`, locked in ascending id (SQLite: read; one connection).
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function lockTasks(array $ids): array
    {
        sort($ids);

        $locked = $this->entityManager->createQuery('SELECT t.id FROM ' . Task::class . ' t WHERE t.id IN (:ids) ORDER BY t.id ASC')
            ->setParameter('ids', $ids)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getSingleColumnResult();

        return array_values(array_map(strval(...), $locked));
    }

    /** @return array{taskId: ?string, seconds: int, appliedAt: DateTimeImmutable}|null */
    private function lockLedger(string $entryId): ?array
    {
        /** @var list<array{taskId: ?string, seconds: int, appliedAt: DateTimeImmutable}> $rows */
        $rows = $this->entityManager->createQuery('SELECT c.taskId, c.seconds, c.appliedAt FROM ' . TaskTimeTrackCount::class . ' c WHERE c.entryId = :entry')
            ->setParameter('entry', $entryId)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getArrayResult();

        return $rows[0] ?? null;
    }

    /** The ledger's task of an entry, read without a lock (only to know which task rows to lock). */
    private function ledgerTask(string $entryId): ?string
    {
        /** @var list<string|null> $rows */
        $rows = $this->entityManager->createQuery('SELECT c.taskId FROM ' . TaskTimeTrackCount::class . ' c WHERE c.entryId = :entry')
            ->setParameter('entry', $entryId)
            ->getSingleColumnResult();

        return $rows[0] ?? null;
    }

    private function writeLedger(string $entryId, bool $exists, ?string $taskId, int $seconds, DateTimeImmutable $at): void
    {
        if ($exists) {
            $this->entityManager->createQuery('UPDATE ' . TaskTimeTrackCount::class . ' c SET c.taskId = :task, c.seconds = :seconds, c.appliedAt = :at WHERE c.entryId = :entry')
                ->setParameter('task', $taskId)
                ->setParameter('seconds', $seconds)
                ->setParameter('at', $at, Types::DATETIME_IMMUTABLE)
                ->setParameter('entry', $entryId)
                ->execute();

            return;
        }
        $metadata = $this->entityManager->getClassMetadata(TaskTimeTrackCount::class);
        $this->entityManager->getConnection()->insert($metadata->getTableName(), [
            $metadata->getColumnName('entryId')   => $entryId,
            $metadata->getColumnName('taskId')    => $taskId,
            $metadata->getColumnName('seconds')   => $seconds,
            $metadata->getColumnName('appliedAt') => $at,
        ], [Types::STRING, Types::STRING, Types::INTEGER, Types::DATETIME_IMMUTABLE]);
    }

    /** One atomic UPDATE, then the clamp at 0 on the row already locked (as `TaskCommands::adjustTotalTime()`). */
    private function move(string $taskId, int $deltaSeconds): void
    {
        $this->entityManager->createQuery('UPDATE ' . Task::class . ' t SET t.totalTimeSeconds = t.totalTimeSeconds + :delta WHERE t.id = :id')
            ->setParameter('delta', $deltaSeconds)
            ->setParameter('id', $taskId)
            ->execute();
        $this->entityManager->createQuery('UPDATE ' . Task::class . ' t SET t.totalTimeSeconds = 0 WHERE t.id = :id AND t.totalTimeSeconds < 0')
            ->setParameter('id', $taskId)
            ->execute();
    }

    /**
     * @template T
     *
     * @param callable(): T $write
     *
     * @return T
     */
    private function unit(callable $write): mixed
    {
        $connection = $this->entityManager->getConnection();
        $depth      = $connection->getTransactionNestingLevel();
        $connection->beginTransaction();
        try {
            $result = $write();
            $connection->commit();
        } catch (Throwable $failure) {
            try {
                TransactionRollback::toLevel($connection, $depth);
            } finally {
                RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);
            }
            if (LockConflict::is($failure)) {
                throw TransientStorageFailure::fromPrevious($failure);
            }

            throw $failure;
        }

        return $result;
    }

    /**
     * A loaded task follows the database (the bulk UPDATE bypasses the unit of work) without a refresh, which would drop a
     * caller's pending changes: its total and the unit of work's original value both take the stored total.
     */
    private function follows(string $taskId): void
    {
        $task = $this->entityManager->getUnitOfWork()->tryGetById($taskId, Task::class);
        if (!$task instanceof Task) {
            return;
        }
        $total = (int) $this->entityManager->createQuery('SELECT t.totalTimeSeconds FROM ' . Task::class . ' t WHERE t.id = :id')
            ->setParameter('id', $taskId)
            ->getSingleScalarResult();
        $this->entityManager->getClassMetadata(Task::class)->setFieldValue($task, 'totalTimeSeconds', $total);
        $this->entityManager->getUnitOfWork()->setOriginalEntityProperty(spl_object_id($task), 'totalTimeSeconds', $total);
    }
}
