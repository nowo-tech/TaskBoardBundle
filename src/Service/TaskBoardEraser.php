<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Dto\EraseProgress;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Event\BoardErasedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskErasedEvent;
use Nowo\TaskBoardBundle\Exception\InvalidEraseCursorException;
use Nowo\TaskBoardBundle\Exception\TaskLinkedToProviderException;
use Nowo\TaskBoardBundle\Security\EraseCursorSigner;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncAttachment;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\TaskBoardSyncService;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardPurgedAttachment;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SensitiveParameter;
use SortDirection;
use Stringable;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function array_chunk;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function bin2hex;
use function count;
use function is_scalar;
use function max;
use function method_exists;
use function min;
use function random_bytes;

/**
 * Since 1.25: empties or deletes a board in resumable slices (Beacon "vaciar tablero" / delete board).
 *
 * Owner rule: **deleting tasks, boards or users keeps all tracked time**. The manual `TaskTimeEntry` rows are detached
 * (`task` = null, snapshots kept, since 1.23.2) and TimeTrack entries are never touched: they keep their task id and
 * snapshots. Imported time is deleted only by an explicit manager action in TimeTrack, never here.
 *
 * Order: the provider connection is unlinked first (a running sync is refused by its lock and the next one cannot
 * bring tasks back), then the tasks go leaf-first (subtasks before their parents) in batches flushed one by one, each
 * announced by {@see TaskErasedEvent}; `deleteBoard()` then removes the columns and the board. A call stops after its
 * time budget and returns a cursor: call again until `done`. {@see BoardErasedEvent} is dispatched once at the end.
 *
 * The returned cursor is signed ({@see EraseCursorSigner}, audit FP-L3) for the board, the actor and the operation with
 * the application secret (`%kernel.secret%` in the container). On resume an unsigned or altered cursor, or one of
 * another board, actor or operation, is refused with {@see InvalidEraseCursorException} before anything is touched.
 * Keep the cursor server-side (e.g. a Messenger message) all the same.
 *
 * Run id, expiry and replay (audit FP-I9). The first call (`$cursor` = null) creates a random run id, kept by every
 * cursor of the run and reported by {@see BoardErasedEvent::$runId}. Each cursor carries its issue time (the eraser's
 * clock) and is refused once older than `$cursorTtlSeconds` (default 1 hour). A cursor of a finished run is refused
 * without keeping state: a call never returns an unfinished cursor while the board has no task left, and every cursor
 * of the task phase names an anchor task that was still on the board when it was issued. Once the run is over the
 * anchor is gone (or, after `deleteBoard()`, the board is gone), so a replayed cursor cannot add its old counts to a
 * new run's {@see BoardErasedEvent}. A host that deletes the anchor task between two slices only has to start again.
 *
 * The HMAC key is a subkey derived from the secret, never the raw `kernel.secret` (audit FP-I10).
 */
final readonly class TaskBoardEraser implements TaskBoardEraserInterface
{
    /** The largest batch a call accepts. */
    public const MAX_BATCH = 1000;

    private EraseCursorSigner $cursorSigner;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardResourceAccessChecker $accessChecker,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ?TaskBoardSyncService $syncService = null,
        private ClockInterface $clock = new NativeClock(),
        private LoggerInterface $logger = new NullLogger(),
        private int $timeBudgetSeconds = 20,
        #[SensitiveParameter]
        ?string $cursorSecret = null,
        private int $cursorTtlSeconds = 3600,
    ) {
        // Without a secret (manual construction), cursors resume only through this instance.
        $this->cursorSigner = new EraseCursorSigner($cursorSecret !== null && $cursorSecret !== '' ? $cursorSecret : bin2hex(random_bytes(32)));
    }

    /**
     * Deletes every task of the board (time kept, detached); the board and its columns stay.
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws InvalidEraseCursorException when `$cursor` is not the signed cursor of this board, actor and operation
     * @throws TaskLinkedToProviderException since 3.11.1, when a resumed run's board was linked to a provider meanwhile
     */
    public function emptyBoard(TaskBoard $board, object $actor, int $batchSize = 200, ?EraseCursor $cursor = null): EraseProgress
    {
        return $this->erase($board, $actor, $batchSize, $cursor, false);
    }

    /**
     * Deletes every task (time kept, detached), then the columns and the board.
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws InvalidEraseCursorException when `$cursor` is not the signed cursor of this board, actor and operation
     * @throws TaskLinkedToProviderException since 3.11.1, when a resumed run's board was linked to a provider meanwhile
     */
    public function deleteBoard(TaskBoard $board, object $actor, int $batchSize = 200, ?EraseCursor $cursor = null): EraseProgress
    {
        return $this->erase($board, $actor, $batchSize, $cursor, true);
    }

    /**
     * Since 2.2.0 (spec 213): deletes one task and its subtasks, leaf-first through Doctrine (a database cascade on the
     * parent would skip the `PreRemove` that keeps their time). Time is kept, detached. Returns how many were deleted.
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws TaskLinkedToProviderException when the task or a subtask follows a provider: nothing is deleted
     */
    public function eraseTask(Task $task, object $actor): int
    {
        $task  = $this->own($task);
        $board = $task->getBoard();
        if (!$this->accessChecker->canManageBoard($actor, $board)) {
            throw new AccessDeniedException('The task may not be erased.');
        }
        $levels = [[$task]];
        // Since 2.20.0 (DoS bound): a task met again (a loop in the data) is not taken twice, so the walk ends.
        $seen = [$task->getId() => true];
        while (($next = $this->unseen($this->subtasksOf($levels[array_key_last($levels)]), $seen)) !== []) {
            $levels[] = $next;
        }
        foreach ($levels as $level) {
            $this->refuseLinked($level);
        }
        // Audit IA-M1: the files a sync stored outlive an unlink (GWd-M1), so the host learns of them here, or never.
        $refs = $this->storedRefsOf(array_merge(...$levels));

        $boardId = $board->getId();
        $deleted = 0;
        foreach (array_reverse($levels) as $level) {
            $events = [];
            foreach ($level as $erased) {
                $events[] = new TaskErasedEvent($erased->getId(), $boardId, $erased->getTitle(), $refs[$erased->getId()] ?? [], count($erased->getTimeEntries()));
                // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-V1); not service state.
                $board->getTasks()->removeElement($erased);
                $erased->getParent()?->getSubtasks()->removeElement($erased);
                $this->entityManager->remove($erased);
                ++$deleted;
            }
            $this->entityManager->flush();
            // Since 3.0.0 (audit ZAS-V1): announced only once the rows are gone, so a failed flush never makes the host
            // delete the files of a task that still exists.
            $this->dispatchErased($events);
        }
        $this->logger->info('TaskBoard task erased', ['bundle' => 'nowo_task_board', 'board_id' => $boardId, 'tasks' => $deleted]);

        return $deleted;
    }

    /**
     * Since 3.15.0 (Beacon spec 274): purges a trash batch in the same signed slices, so tracked time is detached, never
     * deleted. `$batchId` null: the trashed board with all its tasks, then its columns and the board (as
     * {@see self::deleteBoard()}, BOARD_DELETED at the end); otherwise only the tasks of that batch, leaf-first (a subtask
     * of another batch is moved to the top level first), and no board event. Each erased task is announced by
     * {@see TaskErasedEvent}; the progress lists the erased task and document ids. The provider connection is never
     * touched (the trash refuses linked boards and tasks).
     *
     * `$actor` is checked with `canManageBoard()` as in every method; null only for the retention purge of
     * {@see TaskBoardTrash::purgeExpired()} (no person: the expiry is the host's policy). The cursor is signed for the
     * batch as well, so it never resumes another erase.
     *
     * Audit ZHF-H-1: every slice re-reads the batch's trash row FOR UPDATE under the board row's lock (and, for the whole
     * board, that the board is still in the trash with this batch); when a restore (or another purge) got there first the
     * run ends at once, erasing nothing more, with `EraseProgress::$aborted` — the caller then announces no purge.
     *
     * @internal for {@see TaskBoardTrash}
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws InvalidEraseCursorException when `$cursor` is not the signed cursor of this batch, actor and operation
     */
    public function purgeTrashed(TaskBoard $board, string $entryId, bool $wholeBoard, ?object $actor, int $batchSize = 200, ?EraseCursor $cursor = null): EraseProgress
    {
        return $this->erase($board, $actor, $batchSize, $cursor, $wholeBoard, true, $wholeBoard ? null : $entryId, $entryId);
    }

    /**
     * Since 3.11.1 (audit ZGN-L3): every task of the board, archived and completed ones included — what
     * {@see self::emptyBoard()} and {@see self::deleteBoard()} erase.
     */
    public function taskCount(TaskBoard $board): int
    {
        return $this->remaining($this->own($board));
    }

    /**
     * @param list<TaskErasedEvent> $events
     */
    private function dispatchErased(array $events): void
    {
        foreach ($events as $event) {
            $this->eventDispatcher?->dispatch($event, TaskBoardEvents::TASK_ERASED);
        }
    }

    /**
     * Since 3.0.0 (audit ZAS-V1): a TaskBoard row the application's manager holds is read again by id (the private
     * manager only; a hand-built eraser on another manager works on the rows it is given, as in 2.x).
     *
     * @template T of object
     *
     * @param T $row
     *
     * @return T
     */
    private function own(object $row): object
    {
        return $this->entityManager instanceof TaskBoardEntityManager ? $this->entityManager->attach($row) : $row;
    }

    /**
     * Since 2.20.0: the tasks not seen yet, now marked as seen.
     *
     * @param list<Task> $tasks
     * @param array<string, true> $seen
     *
     * @return list<Task>
     */
    private function unseen(array $tasks, array &$seen): array
    {
        $unseen = [];
        foreach ($tasks as $task) {
            if (!isset($seen[$task->getId()])) {
                $seen[$task->getId()] = true;
                $unseen[]             = $task;
            }
        }

        return $unseen;
    }

    /**
     * @param list<Task> $tasks
     *
     * @return list<Task>
     */
    private function subtasksOf(array $tasks): array
    {
        /** @var list<Task> $subtasks */
        $subtasks = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.parent IN (:parents)')
            ->setParameter('parents', $tasks)
            ->getQuery()
            ->getResult();

        return $subtasks;
    }

    /**
     * The storage refs of the files a sync stored for the tasks, per task id, read and their rows removed (a database that
     * does not enforce the foreign key would keep them, with nothing left to name them).
     *
     * @param list<Task> $tasks
     *
     * @return array<string, list<string>>
     */
    private function storedRefsOf(array $tasks): array
    {
        if (!$this->syncService instanceof TaskBoardSyncService) {
            return [];
        }
        /** @var list<array{taskId: string, ref: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(a.task) AS taskId', 'a.storedRef AS ref')
            ->from(TaskSyncAttachment::class, 'a')
            ->where('a.task IN (:tasks)')
            ->setParameter('tasks', $tasks)
            ->getQuery()
            ->getArrayResult();
        $refs = [];
        foreach ($rows as $row) {
            $refs[(string) $row['taskId']][] = (string) $row['ref'];
        }
        if ($refs !== []) {
            // Since 2.15.0: in a savepoint inside the host's transaction with the private entity manager (no-op otherwise).
            TaskBoardSavepoint::write($this->entityManager, fn (): mixed => $this->entityManager->createQueryBuilder()
                ->delete(TaskSyncAttachment::class, 'a')
                ->where('a.task IN (:tasks)')
                ->setParameter('tasks', $tasks)
                ->getQuery()
                ->execute());
        }

        return $refs;
    }

    /**
     * @param list<Task> $tasks
     */
    private function refuseLinked(array $tasks): void
    {
        if (!$this->syncService instanceof TaskBoardSyncService) {
            return;
        }
        /** @var list<array{id: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(i.task) AS id')
            ->from(TaskSyncItem::class, 'i')
            ->where('i.task IN (:tasks)')
            ->setParameter('tasks', $tasks)
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult();
        if (isset($rows[0])) {
            throw TaskLinkedToProviderException::forTask((string) $rows[0]['id']);
        }
    }

    /**
     * @param bool $trash since 3.15.0: a purge of the trash ({@see self::purgeTrashed()}): no unlink, ids collected,
     *                    `$actor` may be null (retention), the cursor signed for the batch
     * @param string|null $batchId since 3.15.0: with `$trash`, only the tasks of that batch
     */
    private function erase(TaskBoard $board, ?object $actor, int $batchSize, ?EraseCursor $cursor, bool $deleteBoard, bool $trash = false, ?string $batchId = null, ?string $trashEntry = null): EraseProgress
    {
        $board = $this->own($board);
        // A null actor only reaches here from purgeTrashed() (the retention purge); every other caller passes a person.
        if (($actor !== null || !$trash) && ($actor === null || !$this->accessChecker->canManageBoard($actor, $board))) {
            throw new AccessDeniedException('The board may not be erased.');
        }
        $batchSize = max(1, min($batchSize, self::MAX_BATCH));
        $boardId   = $board->getId();
        $actorId   = $actor === null ? null : $this->idOf($actor);
        // Since 3.15.0: a purge's cursor is signed for its batch, so it resumes nothing else (and nothing else resumes it).
        // Audit ZHF-H-1: the batch id for the whole board too, so a cursor of a restored and re-trashed board resumes nothing.
        $signedFor = $trash ? $boardId . '#trash:' . $trashEntry : $boardId;
        $now       = $this->clock->now()->getTimestamp();
        // Since 3.11.1 (audit ZGS-L2): a resumed run never unlinks a board linked to a provider after the run started (the
        // first call unlinks it on purpose, with the caller's confirmation): refused before anything is touched.
        if (!$trash && $cursor instanceof EraseCursor && $this->syncService?->isLinked($board) === true) {
            throw TaskLinkedToProviderException::forBoard($board->getId());
        }
        $cursor    = $cursor instanceof EraseCursor ? $this->resume($board, $signedFor, $actorId, $cursor, $deleteBoard, $now, $batchId) : new EraseCursor(runId: bin2hex(random_bytes(16)));
        $runId     = $cursor->runId;
        $refs      = $cursor->attachmentRefs;
        $tasks     = $cursor->tasksDeleted;
        $columns   = $cursor->columnsDeleted;
        $phase     = $cursor->phase;
        $deleted   = 0;
        $deadline  = $now + max(1, $this->timeBudgetSeconds);
        $remaining = 0;
        $taskIds   = [];
        $documents = [];
        // Since 3.17.0 (TB-TRASH-BATCH): the attachments of the tasks a purge of the trash erases.
        $attachments = [];

        if ($phase === EraseCursor::PHASE_TASKS) {
            if (!$trash && $actor !== null) {
                $refs += $this->unlink($board, $actor);
            }
            while (true) {
                // Since 3.11.1 (audit ZGN-I8): each batch reads and deletes its leaves under the board row's write lock, so
                // two runs on one board (a double delete, a delete during a continuation) take turns and never erase or
                // announce the same task twice. A board another run deleted meanwhile ends this run, with no event.
                $batch = $this->locked($board, $trashEntry, $deleteBoard, function () use ($board, $batchSize, $boardId, $trash, $batchId, &$refs, &$taskIds, &$documents, &$attachments): array {
                    if ($batchId !== null) {
                        $this->detachForeignSubtasks($batchId);
                    }
                    $leaves = $this->leaves($board, $batchSize, $batchId);
                    if ($trash && $leaves !== []) {
                        $taskIds   = [...$taskIds, ...array_map(static fn (Task $task): string => $task->getId(), $leaves)];
                        $documents = [...$documents, ...$this->documentIdsOf($leaves)];
                        // Since 3.17.0: read before the rows go (the database cascade removes them with the tasks); the
                        // storage keys of synced files also reach each TASK_ERASED, as for a live erase.
                        foreach ($this->attachmentsOf($leaves) as $attachment) {
                            $attachments[] = $attachment;
                            if ($attachment->storedRef !== null) {
                                $refs[$attachment->taskId][] = $attachment->storedRef;
                            }
                        }
                    }
                    $events = [];
                    foreach ($leaves as $task) {
                        $taskId   = $task->getId();
                        $events[] = new TaskErasedEvent($taskId, $boardId, $task->getTitle(), $refs[$taskId] ?? [], count($task->getTimeEntries()));
                        unset($refs[$taskId]);
                        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-V1); not service state.
                        $board->getTasks()->removeElement($task);
                        $task->getParent()?->getSubtasks()->removeElement($task);
                        // PreRemove detaches the manual time entries (task = null, snapshots refreshed): never deleted.
                        $this->entityManager->remove($task);
                    }
                    if ($leaves !== []) {
                        $this->entityManager->flush();
                    }

                    return $events;
                });
                if ($batch === null) {
                    return new EraseProgress($deleted, 0, true, null, $taskIds, $documents, $trash, $attachments);
                }
                if ($batch === []) {
                    $phase = $deleteBoard ? EraseCursor::PHASE_COLUMNS : EraseCursor::PHASE_BOARD;
                    break;
                }
                // Since 3.0.0 (audit ZAS-V1): after the commit only (see eraseTask()).
                $this->dispatchErased($batch);
                $deleted += count($batch);
                // Out of time: stop, unless the board is empty (finish now: no unfinished cursor of an empty board).
                if ($this->clock->now()->getTimestamp() >= $deadline && ($remaining = $this->remaining($board, $batchId)) > 0) {
                    break;
                }
            }
        }
        $tasks += $deleted;

        if ($phase !== EraseCursor::PHASE_BOARD && $phase !== EraseCursor::PHASE_COLUMNS) {
            $next = new EraseCursor($phase, $tasks, $columns, $refs, null, $runId, $this->clock->now()->getTimestamp(), $this->anchor($board, $batchId));

            return new EraseProgress($deleted, $remaining, false, $this->cursorSigner->sign($next, $signedFor, $actorId, $deleteBoard), $taskIds, $documents, attachments: $attachments);
        }
        if ($batchId !== null) {
            // Since 3.15.0: a batch of the trash is not the board: no board event.
            $this->logger->info('TaskBoard trash batch erased', ['bundle' => 'nowo_task_board', 'board_id' => $boardId, 'tasks' => $tasks, 'run_id' => $runId]);

            return new EraseProgress($deleted, 0, true, null, $taskIds, $documents, attachments: $attachments);
        }

        if ($deleteBoard) {
            // Since 3.11.1 (audit ZGN-I8): the columns and the board in one transaction under the board row's lock; when
            // another run already deleted the board, this one ends without a second BOARD_DELETED.
            $removed = $this->locked($board, $trashEntry, true, function () use ($board): int {
                $count = 0;
                foreach ($board->getColumns()->toArray() as $column) {
                    if ($column instanceof BoardColumn) {
                        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-V1); not service state.
                        $board->getColumns()->removeElement($column);
                        $this->entityManager->remove($column);
                        ++$count;
                    }
                }
                $this->entityManager->remove($board);
                $this->entityManager->flush();

                return $count;
            });
            if ($removed === null) {
                return new EraseProgress($deleted, 0, true, null, $taskIds, $documents, $trash, $attachments);
            }
            $columns += $removed;
        }
        $this->eventDispatcher?->dispatch(new BoardErasedEvent($boardId, $tasks, $columns, $deleteBoard, $actorId, $runId), $deleteBoard ? TaskBoardEvents::BOARD_DELETED : TaskBoardEvents::BOARD_EMPTIED);
        $this->logger->info('TaskBoard board erased', ['bundle' => 'nowo_task_board', 'board_id' => $boardId, 'tasks' => $tasks, 'columns' => $columns, 'board_deleted' => $deleteBoard, 'run_id' => $runId]);

        return new EraseProgress($deleted, 0, true, null, $taskIds, $documents, attachments: $attachments);
    }

    /**
     * Verifies a cursor handed back by the caller (audit FP-L3) and returns the state to resume from:
     * - the signature must match this board, actor and operation, and the cursor's phase, counts and refs;
     * - it must carry its run id and issue time and be at most `$cursorTtlSeconds` old (audit FP-I9);
     * - `emptyBoard()` has no column phase: `PHASE_COLUMNS` resumes as `PHASE_BOARD` (it could never return `done`);
     * - a phase past the tasks is allowed only once the board has no task left and no ref is pending;
     * - a task-phase cursor's anchor task must still be on the board, otherwise its run is over (audit FP-I9);
     * - refs are kept only for task ids that still belong to the board.
     *
     * @throws InvalidEraseCursorException
     */
    private function resume(TaskBoard $board, string $signedFor, ?string $actorId, EraseCursor $cursor, bool $deleteBoard, int $now, ?string $batchId): EraseCursor
    {
        $this->cursorSigner->verify($cursor, $signedFor, $actorId, $deleteBoard);
        if ($cursor->runId === null || $cursor->issuedAt === null) {
            throw InvalidEraseCursorException::incomplete();
        }
        if ($now - $cursor->issuedAt > max(1, $this->cursorTtlSeconds)) {
            throw InvalidEraseCursorException::expired();
        }
        $phase = !$deleteBoard && $cursor->phase === EraseCursor::PHASE_COLUMNS ? EraseCursor::PHASE_BOARD : $cursor->phase;
        if ($phase !== EraseCursor::PHASE_TASKS && ($cursor->attachmentRefs !== [] || $this->remaining($board, $batchId) > 0)) {
            throw InvalidEraseCursorException::phaseNotAllowed($cursor->phase);
        }
        // A trash batch's run ends by its trash row instead (audit ZHF-H-1: gone = restored or purged, see locked()).
        if ($phase === EraseCursor::PHASE_TASKS && $batchId === null && !$this->isOnBoard($board, $cursor->anchorTaskId)) {
            throw InvalidEraseCursorException::finished();
        }

        return new EraseCursor($phase, $cursor->tasksDeleted, $cursor->columnsDeleted, $this->refsOnBoard($board, $cursor->attachmentRefs), null, $cursor->runId);
    }

    /**
     * The id of a task still on the board (the anchor of the next cursor), or null when it has none.
     */
    private function anchor(TaskBoard $board, ?string $batchId): ?string
    {
        /** @var list<array{id: string}> $rows */
        $rows = $this->inBatch($this->entityManager->createQueryBuilder()
            ->select('t.id AS id')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->setParameter('board', $board), $batchId)
            ->orderBy('t.id', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult();

        return isset($rows[0]) ? (string) $rows[0]['id'] : null;
    }

    private function isOnBoard(TaskBoard $board, ?string $taskId): bool
    {
        return $taskId !== null && $this->refsOnBoard($board, [$taskId => []]) !== [];
    }

    /**
     * Keeps the refs of the task ids that still belong to the board.
     *
     * @param array<string, list<string>> $refs
     *
     * @return array<string, list<string>>
     */
    private function refsOnBoard(TaskBoard $board, array $refs): array
    {
        if ($refs === []) {
            return [];
        }
        /** @var list<array{id: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('t.id AS id')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.id IN (:ids)')
            ->setParameter('board', $board)
            ->setParameter('ids', array_keys($refs))
            ->getQuery()
            ->getArrayResult();

        return array_intersect_key($refs, array_flip(array_map(static fn (array $row): string => (string) $row['id'], $rows)));
    }

    /**
     * Unlinks the provider connection (when sync is wired) and returns the storage refs of the files the sync stored,
     * per task id, read before the unlink drops the sync attachment rows.
     *
     * @return array<string, list<string>>
     */
    private function unlink(TaskBoard $board, object $actor): array
    {
        if (!$this->syncService instanceof TaskBoardSyncService) {
            return [];
        }
        /** @var list<array{taskId: string, ref: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(a.task) AS taskId', 'a.storedRef AS ref')
            ->from(TaskSyncAttachment::class, 'a')
            ->join('a.task', 't')
            ->where('t.board = :board')
            ->setParameter('board', $board)
            ->getQuery()
            ->getArrayResult();
        $refs = [];
        foreach ($rows as $row) {
            $refs[(string) $row['taskId']][] = (string) $row['ref'];
        }
        $this->syncService->unlink($board, $actor);

        return $refs;
    }

    /**
     * Since 3.11.1 (audit ZGN-I8): runs `$write` in a transaction holding the board row's write lock; null (nothing run)
     * when the board row is gone. Since 3.15.0 (audit ZHF-H-1), for a purge of the trash, also null when the batch's trash
     * row is gone (restored or purged meanwhile; read FOR UPDATE after the board row, the order a restore takes) or, for
     * the whole board, when the board is no longer in the trash with that batch. A failure rolls back to the entry level (the connection is closed only when the server
     * already ended the transaction) and the original exception is rethrown.
     *
     * @template T
     *
     * @param callable(): T $write
     *
     * @return T|null
     */
    private function locked(TaskBoard $board, ?string $trashEntry, bool $wholeBoard, callable $write): mixed
    {
        $connection = $this->entityManager->getConnection();
        $level      = $connection->getTransactionNestingLevel();
        $connection->beginTransaction();
        try {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('b.id')
                ->from(TaskBoard::class, 'b')
                ->where('b.id = :id')
                ->setParameter('id', $board->getId());
            if ($trashEntry !== null && $wholeBoard) {
                // Since 3.15.0 (audit ZHF-H-1): the board is still in the trash, with this batch.
                $builder->andWhere('b.trashedAt IS NOT NULL')->andWhere('b.trashBatchId = :trashEntry')->setParameter('trashEntry', $trashEntry);
            }
            $row    = $builder->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            $result = $row === null || ($trashEntry !== null && !$this->trashEntryHeld($trashEntry)) ? null : $write();
            $connection->commit();
        } catch (Throwable $failure) {
            TransactionRollback::toLevel($connection, $level);

            throw $failure;
        }

        return $result;
    }

    /** Since 3.15.0 (audit ZHF-H-1): the batch's trash row, locked until the commit; false when it is gone. */
    private function trashEntryHeld(string $entryId): bool
    {
        return $this->entityManager->createQueryBuilder()
            ->select('e.id')
            ->from(TaskBoardTrashEntry::class, 'e')
            ->where('e.id = :entry')
            ->setParameter('entry', $entryId)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult() !== null;
    }

    /**
     * Tasks of the board without subtasks.
     *
     * @return list<Task>
     */
    private function leaves(TaskBoard $board, int $limit, ?string $batchId = null): array
    {
        /** @var list<Task> $tasks */
        $tasks = $this->inBatch($this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('NOT EXISTS (SELECT c.id FROM ' . Task::class . ' c WHERE c.parent = t)')
            ->setParameter('board', $board), $batchId)
            ->orderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $tasks;
    }

    private function remaining(TaskBoard $board, ?string $batchId = null): int
    {
        return (int) $this->inBatch($this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->setParameter('board', $board), $batchId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Since 3.15.0: with a trash batch, only its tasks (`t`). */
    private function inBatch(QueryBuilder $builder, ?string $batchId): QueryBuilder
    {
        return $batchId === null ? $builder : $builder->andWhere('t.trashBatchId = :trashBatch')->setParameter('trashBatch', $batchId);
    }

    /**
     * Since 3.15.0: a task of another batch (or a live one) under a task of this batch goes to the top level first, so the
     * batch's own tasks become leaves and nothing outside the batch is erased with them (a restore would put it there too).
     */
    private function detachForeignSubtasks(string $batchId): void
    {
        /** @var list<array{id: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('c.id AS id')
            ->from(Task::class, 'c')
            ->join('c.parent', 'p')
            ->where('p.trashBatchId = :trashBatch')
            ->andWhere('c.trashBatchId IS NULL OR c.trashBatchId <> :trashBatch')
            ->setParameter('trashBatch', $batchId)
            ->getQuery()
            ->getArrayResult();
        foreach (array_chunk(array_map(static fn (array $row): string => (string) $row['id'], $rows), 500) as $ids) {
            $this->entityManager->createQueryBuilder()
                ->update(Task::class, 't')
                ->set('t.parent', ':none')
                ->where('t.id IN (:ids)')
                ->setParameter('none', null)
                ->setParameter('ids', $ids)
                ->getQuery()
                ->execute();
        }
    }

    /**
     * Since 3.15.0: the ids of the documents of the tasks (removed with them by the database cascade).
     *
     * @param list<Task> $tasks
     *
     * @return list<string>
     */
    private function documentIdsOf(array $tasks): array
    {
        /** @var list<array{id: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('d.id AS id')
            ->from(TaskDocument::class, 'd')
            ->where('d.task IN (:tasks)')
            ->setParameter('tasks', $tasks)
            ->orderBy('d.id')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): string => (string) $row['id'], $rows);
    }

    /**
     * Since 3.17.0 (TB-TRASH-BATCH): the attachments of the tasks — every attachment link (id, URL, name) and, with sync
     * wired, every file a sync stored for them (its storage key, merged into its link when it has one) — in id order. The
     * sync rows are removed as {@see self::storedRefsOf()} does (a database that does not enforce the foreign key keeps them).
     *
     * @param list<Task> $tasks
     *
     * @return list<TaskBoardPurgedAttachment>
     */
    private function attachmentsOf(array $tasks): array
    {
        /** @var list<array{id: string, taskId: string, url: string, label: string|null}> $links */
        $links = $this->entityManager->createQueryBuilder()
            ->select('l.id AS id', 'IDENTITY(l.task) AS taskId', 'l.url AS url', 'l.label AS label')
            ->from(TaskLink::class, 'l')
            ->where('l.task IN (:tasks)')
            ->andWhere('l.linkType = :attachment')
            ->setParameter('tasks', $tasks)
            ->setParameter('attachment', TaskLinkType::Attachment)
            ->orderBy('l.id')
            ->getQuery()
            ->getArrayResult();
        $found = [];
        foreach ($links as $link) {
            $found[(string) $link['id']] = new TaskBoardPurgedAttachment((string) $link['taskId'], (string) $link['id'], (string) $link['url'], null, $link['label']);
        }
        $unlinked = [];
        if ($this->syncService instanceof TaskBoardSyncService) {
            /** @var list<array{taskId: string, ref: string, url: string, name: string, linkId: string|null}> $stored */
            $stored = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(a.task) AS taskId', 'a.storedRef AS ref', 'a.storedUrl AS url', 'a.name AS name', 'IDENTITY(a.link) AS linkId')
                ->from(TaskSyncAttachment::class, 'a')
                ->where('a.task IN (:tasks)')
                ->setParameter('tasks', $tasks)
                ->orderBy('a.id')
                ->getQuery()
                ->getArrayResult();
            foreach ($stored as $row) {
                $linkId = $row['linkId'] === null ? null : (string) $row['linkId'];
                $link   = $linkId === null ? null : ($found[$linkId] ?? null);
                if ($link instanceof TaskBoardPurgedAttachment && $link->taskId === (string) $row['taskId']) {
                    $found[$linkId] = new TaskBoardPurgedAttachment($link->taskId, $link->linkId, $link->url, (string) $row['ref'], $link->name);
                } else {
                    $unlinked[] = new TaskBoardPurgedAttachment((string) $row['taskId'], null, (string) $row['url'], (string) $row['ref'], (string) $row['name']);
                }
            }
            if ($stored !== []) {
                TaskBoardSavepoint::write($this->entityManager, fn (): mixed => $this->entityManager->createQueryBuilder()
                    ->delete(TaskSyncAttachment::class, 'a')
                    ->where('a.task IN (:tasks)')
                    ->setParameter('tasks', $tasks)
                    ->getQuery()
                    ->execute());
            }
        }

        return [...array_values($found), ...$unlinked];
    }

    private function idOf(object $user): ?string
    {
        $id = method_exists($user, 'getId') ? $user->getId() : null;

        return is_scalar($id) || $id instanceof Stringable ? (string) $id : null;
    }
}
