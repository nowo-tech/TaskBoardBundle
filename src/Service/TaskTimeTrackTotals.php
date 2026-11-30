<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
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

use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function in_array;
use function is_string;
use function max;
use function sort;
use function spl_object_id;
use function strval;

/**
 * Since 3.9.0 (Beacon D-20261129-07): keeps `Task::$totalTimeSeconds` in step with what each TimeTrack entry counts —
 * created, imported, voided, unvoided or corrected — through the per-entry ledger {@see TaskTimeTrackCount}.
 *
 * {@see self::follow()} is told what the entry counts **now** (its task and seconds; a voided entry counts 0) and, for an
 * entry the ledger does not know yet (counted before 3.9.0, or by an older listener), what it counted before the change.
 * It moves the totals by the difference only, so it is idempotent: the same change applied twice moves nothing, and a
 * change older than the one the ledger holds (`occurredAt` before `applied_at`) is ignored. A change without a time of its
 * own (a new or imported entry: the timer and import events carry none) is never judged late and keeps the row's time
 * (the oldest time for a new row), so the servers' clocks never decide whether a TimeTrack change applies.
 *
 * Concurrency (REQ-RUNTIME-003): one write unit at the connection's level (a savepoint inside a host's transaction).
 * Inside it the TaskBoard task rows involved are locked first, in ascending id (`SELECT … FOR UPDATE`, the bundle's lock
 * order), then the entry's ledger row; the totals move by one `UPDATE … SET total_time_seconds = total_time_seconds + ?`
 * each (clamped at 0 in the same unit), never from a value read in PHP. Two concurrent changes of one entry wait for each
 * other and the second sees the first's ledger row; two first changes that race on inserting it end with one unique key
 * violation, and that unit is replayed once (it then reads the row). A deadlock or lock wait timeout is rolled back and
 * thrown as {@see TransientStorageFailure}. Stateless.
 */
final readonly class TaskTimeTrackTotals
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?ManagerRegistry $managerRegistry = null,
    ) {
    }

    /**
     * The entry `$entryId` now counts `$seconds` on `$taskId` (null or '': on no task; a voided entry counts 0). When the
     * ledger has no row for it, `$beforeTaskId` / `$beforeSeconds` are what it counted before this change (0 for a new
     * entry). Tasks that are not TaskBoard tasks are skipped. `$newEntry` (a timer stop or a created entry): an entry the
     * ledger already knows moves nothing (a repeated creation never counts it again). True when a total moved.
     *
     * @throws TransientStorageFailure on a deadlock or lock wait timeout (nothing was written)
     */
    public function follow(string $entryId, ?string $taskId, int $seconds, ?string $beforeTaskId = null, int $beforeSeconds = 0, ?DateTimeImmutable $occurredAt = null, bool $newEntry = false): bool
    {
        $taskId       = $taskId === '' ? null : $taskId;
        $beforeTaskId = $beforeTaskId === '' ? null : $beforeTaskId;
        // The task the ledger names may be neither of the two (a late event): it is locked too.
        $known      = $this->ledgerTask($entryId);
        $candidates = array_values(array_unique(array_filter([$taskId, $beforeTaskId, $known], is_string(...))));
        if ($candidates === []) {
            return false;
        }

        $write = fn (): array => $this->apply($entryId, $candidates, $taskId, max(0, $seconds), $beforeTaskId, max(0, $beforeSeconds), $occurredAt, $newEntry);
        try {
            $moved = $this->unit($write);
        } catch (UniqueConstraintViolationException) {
            // Another first change of the same entry inserted its ledger row meanwhile: replay once, reading that row.
            $moved = $this->unit($write);
        }
        // After the commit: loaded tasks follow the database.
        foreach ($moved as $id) {
            $this->follows($id);
        }

        return $moved !== [];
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
        $changed = $this->unit(function () use ($taskIds, $secondsByTask): array {
            $changed = [];
            foreach ($this->lockTasks($taskIds) as $id) {
                $changed[] = (int) $this->entityManager->createQuery('UPDATE ' . Task::class . ' t SET t.totalTimeSeconds = :total WHERE t.id = :id AND t.totalTimeSeconds <> :total')
                    ->setParameter('total', max(0, $secondsByTask[$id] ?? 0))
                    ->setParameter('id', $id)
                    ->execute() === 1 ? $id : null;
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
     * @return list<string> the tasks whose total moved
     */
    private function apply(string $entryId, array $candidates, ?string $taskId, int $seconds, ?string $beforeTaskId, int $beforeSeconds, ?DateTimeImmutable $occurredAt, bool $newEntry): array
    {
        $existing = $this->lockTasks($candidates);
        $row      = $this->lockLedger($entryId);
        if ($row !== null && ($newEntry || ($occurredAt instanceof DateTimeImmutable && $row['appliedAt'] > $occurredAt))) {
            // A change older than the one already applied: the ledger is newer, nothing moves.
            return [];
        }
        [$fromTask, $fromSeconds] = $row !== null ? [$row['taskId'], $row['seconds']] : [$beforeTaskId, $beforeSeconds];
        $toTask                   = $taskId !== null && in_array($taskId, $existing, true) ? $taskId : null;
        $toSeconds                = $toTask === null ? 0 : $seconds;
        $deltas                   = [];
        if ($fromTask !== null && in_array($fromTask, $existing, true)) {
            $deltas[$fromTask] = -$fromSeconds;
        }
        if ($toTask !== null) {
            $deltas[$toTask] = ($deltas[$toTask] ?? 0) + $toSeconds;
        }
        $this->writeLedger($entryId, $row !== null, $toTask, $toSeconds, $occurredAt ?? $row['appliedAt'] ?? new DateTimeImmutable('@0'));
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
