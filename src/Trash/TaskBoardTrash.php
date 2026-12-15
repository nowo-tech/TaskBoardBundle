<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Doctrine\LockConflict;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Dto\EraseProgress;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashPurgedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashRestoreCheckEvent;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Exception\TaskLinkedToProviderException;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Service\TaskEventDeferral;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\TaskBoardSyncService;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\ValueObject\Uuid;
use Nowo\TransactionContract\TransientStorageFailure;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SortDirection;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function array_chunk;
use function array_diff;
use function array_fill_keys;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function max;
use function min;
use function sort;
use function spl_object_id;
use function usort;

use const SORT_STRING;

/**
 * Since 3.15.0 (Beacon spec 274 block A): the bundle's {@see TaskBoardTrashInterface}, registered with `trash.enabled`.
 *
 * Trash and restore: one transaction each (the house lost-savepoint pattern: roll back to the entry level, close the
 * connection when that fails at the outermost level, rethrow the original failure; a lock conflict becomes a
 * {@see TransientStorageFailure}), holding the board row's write lock, with set-based UPDATEs bounded by the board or the
 * batch id (chunks of {@see self::CHUNK} ids) — never a loop over tasks. Events are dispatched after the commit. The
 * copies of the changed rows already loaded in the entity manager are brought in step without a write.
 *
 * Purge: through {@see TaskBoardEraser::purgeTrashed()} (signed slices, time detached). Stateless: the retention resolver
 * is asked on every run (FrankenPHP worker mode, kernel reset off).
 */
final readonly class TaskBoardTrash implements TaskBoardTrashInterface
{
    /** The most ids one UPDATE names. */
    public const CHUNK = 500;

    /** The most entries one page of {@see self::entries()} returns. */
    public const MAX_PAGE = 200;

    /** The channel of the retention purge's events. */
    public const CHANNEL_RETENTION = 'retention';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardResourceAccessChecker $accessChecker,
        private TaskBoardEraser $eraser,
        private TaskBoardTrashRetentionInterface $retention = new ConfiguredTaskBoardTrashRetention(),
        private TaskBoardTrashPurgePermissionInterface $purgePermission = new ManagerTaskBoardTrashPurgePermission(),
        private ?EventDispatcherInterface $eventDispatcher = null,
        // With `sync.enabled`: linked boards and tasks are refused.
        private ?TaskBoardSyncService $syncService = null,
        private ?ManagerRegistry $managerRegistry = null,
        private ClockInterface $clock = new NativeClock(),
        private LoggerInterface $logger = new NullLogger(),
        // The events of a saved write (TRASHED, RESTORED, PURGED): held while a caller defers its events, and a listener's
        // failure is logged, never reported as a failed write. RESTORE_CHECK always goes straight to $eventDispatcher.
        private ?TaskEventDeferral $savedEvents = null,
    ) {
    }

    public function trashBoard(TaskBoard $board, object $actor, string $channel = 'web'): TaskBoardTrashEntry
    {
        $board = $this->own($board);
        $this->requireManage($actor, $board);
        $channel = $this->channel($channel);
        $this->refuseTrashedOrLinked($board);
        $now     = $this->now();
        $batchId = $this->newBatchId();

        $entry = $this->unit(function () use ($board, $actor, $channel, $now, $batchId): TaskBoardTrashEntry {
            $this->lockBoard($board, true);
            $count = $this->flagTasks($this->boardTasks($board), $now, $batchId);
            $this->entityManager->createQueryBuilder()
                ->update(TaskBoard::class, 'b')
                ->set('b.trashedAt', ':now')
                ->set('b.trashBatchId', ':batch')
                ->where('b.id = :id')
                ->andWhere('b.trashedAt IS NULL')
                ->setParameter('now', $now)
                ->setParameter('batch', $batchId)
                ->setParameter('id', $board->getId())
                ->getQuery()
                ->execute();

            return $this->store(new TaskBoardTrashEntry($batchId, $board, $board->getTenantKey(), TaskBoardTrashEntry::KIND_BOARD, $board->getName(), $count, $now, $channel, null, ActorId::of($actor)));
        });
        $this->syncLoaded($board->getId(), null, null, $now, $batchId);
        $this->sync($board, $now, $batchId);

        return $this->trashed($entry, $actor, $channel);
    }

    public function trashBoardTasks(TaskBoard $board, object $actor, string $channel = 'web'): TaskBoardTrashEntry
    {
        $board = $this->own($board);
        $this->requireManage($actor, $board);
        $channel = $this->channel($channel);
        $this->refuseTrashedOrLinked($board);
        $now     = $this->now();
        $batchId = $this->newBatchId();

        $entry = $this->unit(function () use ($board, $actor, $channel, $now, $batchId): TaskBoardTrashEntry {
            $this->lockBoard($board, true);
            $count = $this->flagTasks($this->boardTasks($board), $now, $batchId);
            if ($count === 0) {
                throw TaskBoardTrashException::nothing();
            }

            return $this->store(new TaskBoardTrashEntry($batchId, $board, $board->getTenantKey(), TaskBoardTrashEntry::KIND_BOARD_TASKS, $board->getName(), $count, $now, $channel, null, ActorId::of($actor)));
        });
        $this->syncLoaded($board->getId(), null, null, $now, $batchId);

        return $this->trashed($entry, $actor, $channel);
    }

    public function trashTasks(array $tasks, object $actor, string $channel = 'web'): TaskBoardTrashEntry
    {
        if ($tasks === []) {
            throw new InvalidArgumentException('No task to move to the trash.');
        }
        $tasks = array_map($this->own(...), array_values($tasks));
        $board = $tasks[0]->getBoard();
        foreach ($tasks as $task) {
            if ($task->getBoard()->getId() !== $board->getId()) {
                throw new InvalidArgumentException('The tasks moved to the trash together belong to one board.');
            }
        }
        $this->requireManage($actor, $board);
        $channel = $this->channel($channel);
        if ($board->isTrashed()) {
            throw TaskBoardTrashException::alreadyTrashed();
        }
        foreach ($tasks as $task) {
            if ($task->isTrashed()) {
                throw TaskBoardTrashException::alreadyTrashed();
            }
        }
        // Since 3.17.0 (TB-TRASH-BATCH): a task named twice counts once.
        $rootIds = array_values(array_unique(array_map(static fn (Task $task): string => $task->getId(), $tasks)));
        $checked = $this->withLiveSubtasks($rootIds, $board);
        $this->refuseLinkedTasks($checked);
        $now     = $this->now();
        $batchId = $this->newBatchId();
        $root    = $tasks[0];
        $ids     = [];

        $entry = $this->unit(function () use ($board, $actor, $channel, $now, $batchId, $rootIds, $checked, $root, &$ids): TaskBoardTrashEntry {
            $this->lockBoard($board, true);
            // Since 3.17.0 (TB-TRASH-BATCH): all or nothing — under the board's lock every task named is still live on this
            // board, or nothing moves (another request trashed, erased or moved one of them meanwhile).
            if ($this->liveRoots($rootIds, $board) !== count($rootIds)) {
                throw TaskBoardTrashException::alreadyTrashed();
            }
            // Since 3.15.0 (audit ZHJ-L2): the tree as it is under the board's lock (a move locks the board too), on this
            // board only; a subtask that joined it meanwhile is checked for provider links as well.
            $ids = $this->withLiveSubtasks($rootIds, $board);
            if (array_diff($ids, $checked) !== []) {
                $this->refuseLinkedTasks($ids);
            }
            // Since 3.17.0: the rows in id order, the same order in every request (REQ-RUNTIME-003, deadlock-safe).
            sort($ids, SORT_STRING);
            $count = 0;
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $count += $this->flagTasks($this->entityManager->createQueryBuilder()->update(Task::class, 't')->where('t.id IN (:ids)')->andWhere('t.board = :board')->setParameter('ids', $chunk)->setParameter('board', $board->getId()), $now, $batchId);
            }
            // Since 3.17.0 every root was checked live under the lock above: the count is at least one per root.

            return $this->store(new TaskBoardTrashEntry($batchId, $board, $board->getTenantKey(), TaskBoardTrashEntry::KIND_TASK, $root->getTitle(), $count, $now, $channel, $root->getId(), ActorId::of($actor)));
        });
        $this->syncLoaded(null, array_fill_keys($ids, true), null, $now, $batchId);

        return $this->trashed($entry, $actor, $channel);
    }

    public function restore(string $batchId, object $actor, string $channel = 'web'): TaskBoardTrashEntry
    {
        $entry = $this->entry($batchId);
        $board = $this->own($entry->getBoard());
        $this->requireManage($actor, $board);
        $channel = $this->channel($channel);
        if ($entry->getKind() !== TaskBoardTrashEntry::KIND_BOARD && $board->isTrashed()) {
            throw TaskBoardTrashException::boardTrashed();
        }
        $check = new TaskBoardTrashRestoreCheckEvent($entry, $actor, $channel);
        $this->eventDispatcher?->dispatch($check, TaskBoardEvents::RESTORE_CHECK);
        if ($check->isRefused()) {
            throw TaskBoardTrashException::refused((string) $check->getRefusal());
        }

        $restored = $this->unit(function () use ($entry, $board, $batchId): int {
            // Audit ZHF-L-1: the tasks of a batch come back only to a live board (it may have gone to the trash meanwhile).
            $this->lockBoard($board, $entry->getKind() !== TaskBoardTrashEntry::KIND_BOARD, TaskBoardTrashException::boardTrashed(...));
            // The claim: a second restore (or a purge) of the same batch finds nothing to delete.
            $claimed = $this->entityManager->createQueryBuilder()
                ->delete(TaskBoardTrashEntry::class, 'e')
                ->where('e.id = :id')
                ->setParameter('id', $batchId)
                ->getQuery()
                ->execute();
            if ($claimed !== 1) {
                throw TaskBoardTrashException::notFound();
            }
            if ($entry->getKind() === TaskBoardTrashEntry::KIND_BOARD) {
                $this->entityManager->createQueryBuilder()
                    ->update(TaskBoard::class, 'b')
                    ->set('b.trashedAt', ':none')
                    ->set('b.trashBatchId', ':none')
                    ->where('b.id = :id')
                    ->andWhere('b.trashBatchId = :batch')
                    ->setParameter('none', null)
                    ->setParameter('id', $board->getId())
                    ->setParameter('batch', $batchId)
                    ->getQuery()
                    ->execute();
            }
            $this->landColumnless($board, $batchId);
            $this->liftOrphans($board, $batchId);

            // Audit ZHF-M-1: bounded by the entry's board — a task of the batch on another board stays where it is.
            return (int) $this->entityManager->createQueryBuilder()
                ->update(Task::class, 't')
                ->set('t.trashedAt', ':none')
                ->set('t.trashBatchId', ':none')
                ->where('t.trashBatchId = :batch')
                ->andWhere('t.board = :board')
                ->setParameter('none', null)
                ->setParameter('batch', $batchId)
                ->setParameter('board', $board->getId())
                ->getQuery()
                ->execute();
        });
        $this->syncLoaded(null, null, $batchId, null, null);
        if ($restored === 0 && $entry->getKind() !== TaskBoardTrashEntry::KIND_BOARD) {
            // Audit ZHJ-I2: the batch's tasks are gone (purged after the last slice, or no longer on its board): the empty
            // row is removed, and nothing is announced as restored.
            $this->entityManager->detach($entry);
            $this->logger->info('TaskBoard trash restore found nothing', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'batch_id' => $batchId]);

            throw TaskBoardTrashException::notFound();
        }
        if ($entry->getKind() === TaskBoardTrashEntry::KIND_BOARD) {
            $this->sync($board, null, null);
        }
        $this->entityManager->detach($entry);
        $this->saved(new TaskBoardTrashEvent($entry, $actor, $channel), TaskBoardEvents::RESTORED);
        $this->logger->info('TaskBoard trash restored', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'batch_id' => $batchId, 'kind' => $entry->getKind(), 'channel' => $channel]);

        return $entry;
    }

    public function purge(string $batchId, object $actor, int $batchSize = 200, ?EraseCursor $cursor = null): EraseProgress
    {
        $entry = $this->entry($batchId);
        $board = $this->own($entry->getBoard());
        $this->requireManage($actor, $board);
        if (!$this->purgePermission->canPurge($actor, $entry)) {
            throw new AccessDeniedException('The trash batch may not be deleted for good.');
        }

        $progress = $this->purgeSlice($entry, $board, $actor, $batchSize, $cursor);
        if ($progress->aborted) {
            // Audit ZHF-H-1: restored (or purged) by another request meanwhile.
            throw TaskBoardTrashException::notFound();
        }

        return $progress;
    }

    public function purgeExpired(DateTimeImmutable $now, int $maxBatches = 50, bool $dryRun = false): array
    {
        $maxBatches = max(0, $maxBatches);
        $batches    = 0;
        $tasks      = 0;
        foreach ($this->tenantsInTrash() as $tenantKey) {
            if ($batches >= $maxBatches) {
                break;
            }
            // Asked on every run, never kept (FrankenPHP worker mode).
            $days = $this->retentionDays($tenantKey);
            foreach ($this->expired($tenantKey, $now->modify('-' . $days . ' days'), max(1, $maxBatches - $batches)) as $entry) {
                ++$batches;
                if ($dryRun) {
                    $tasks += $entry->getTaskCount();

                    continue;
                }
                $board  = $entry->getBoard();
                $cursor = null;
                do {
                    $progress = $this->purgeSlice($entry, $board, null, TaskBoardEraser::MAX_BATCH, $cursor);
                    $tasks += $progress->deleted;
                    $cursor = $progress->cursor;
                } while (!$progress->done);
                if ($progress->aborted) {
                    // Audit ZHF-H-1: restored meanwhile: not a purged batch.
                    --$batches;
                }
            }
        }
        $this->logger->info('TaskBoard trash retention purge', ['bundle' => 'nowo_task_board', 'batches' => $batches, 'tasks' => $tasks, 'dry_run' => $dryRun]);

        return ['batches' => $batches, 'tasks' => $tasks];
    }

    public function entries(array $tenantKeys, int $offset = 0, int $limit = 50): array
    {
        $keys = [];
        $none = false;
        foreach ($tenantKeys as $key) {
            if ($key === '') {
                $none = true;
            } elseif (ExactKey::isUsable($key)) {
                $keys[$key] = true;
            }
        }
        if ($keys === [] && !$none) {
            return [];
        }
        // Since 3.20.0: the boards come with the batches (the callers check access on each one's board).
        $builder = $this->entityManager->createQueryBuilder()->select('e', 'b')->from(TaskBoardTrashEntry::class, 'e')->join('e.board', 'b');
        $or      = [];
        if ($keys !== []) {
            $or[] = 'e.tenantKey IN (:keys)';
            $builder->setParameter('keys', array_keys($keys));
        }
        if ($none) {
            $or[] = 'e.tenantKey IS NULL';
        }
        /** @var list<TaskBoardTrashEntry> $entries */
        $entries = $builder->where(implode(' OR ', $or))
            ->orderBy('e.trashedAt', SortDirection::Descending)
            ->addOrderBy('e.id', SortDirection::Descending)
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, min($limit, self::MAX_PAGE)))
            ->getQuery()
            ->getResult();

        // Exactly the keys asked (REQ-SEC-006): a database that folds keys never hands another tenant's batch over.
        return array_values(array_filter($entries, static fn (TaskBoardTrashEntry $entry): bool => $entry->getTenantKey() === null ? $none : isset($keys[$entry->getTenantKey()])));
    }

    /**
     * The stored batch with that id, or null. The caller checks access (the batch's board) and the tenant.
     */
    public function find(string $batchId): ?TaskBoardTrashEntry
    {
        if ($batchId === '' || !ExactKey::isUsable($batchId)) {
            return null;
        }
        $entry = $this->entityManager->find(TaskBoardTrashEntry::class, $batchId);

        return $entry instanceof TaskBoardTrashEntry && $entry->getId() === $batchId ? $entry : null;
    }

    /**
     * The batch the trashed board or task went with, or null when it is live (for the *In the trash* page).
     */
    public function entryOf(TaskBoard|Task $row): ?TaskBoardTrashEntry
    {
        $batchId = $row->getTrashBatchId();
        $entry   = $batchId === null ? null : $this->find($batchId);
        if (!$entry instanceof TaskBoardTrashEntry && $row instanceof Task && $row->getBoard()->getTrashBatchId() !== null) {
            return $this->find($row->getBoard()->getTrashBatchId());
        }

        return $entry;
    }

    /** The board of that id when it is in the trash; null when it is live or unknown. */
    public function trashedBoard(string $boardId): ?TaskBoard
    {
        $board = $boardId === '' ? null : $this->entityManager->find(TaskBoard::class, $boardId);

        return $board instanceof TaskBoard && $board->isTrashed() && $board->getId() === $boardId ? $board : null;
    }

    /** The task of that id when it is in the trash; null when it is live or unknown. */
    public function trashedTask(string $taskId): ?Task
    {
        $task = $taskId === '' ? null : $this->entityManager->find(Task::class, $taskId);

        return $task instanceof Task && $task->isTrashed() && $task->getId() === $taskId ? $task : null;
    }

    /** The live tasks of the board (what *Empty board* moves), archived ones included. */
    public function liveTaskCount(TaskBoard $board): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.trashedAt IS NULL')
            ->setParameter('board', $board->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** The retention days of a tenant (null: outside any tenant), clamped to 1 – 3650. Asked on every call. */
    public function retentionDays(?string $tenantKey): int
    {
        return max(self::MIN_RETENTION_DAYS, min(self::MAX_RETENTION_DAYS, $this->retention->retentionDays($tenantKey ?? '')));
    }

    /** Whether the actor may delete the batch for good (manage the board, and the purge permission). */
    public function canPurge(object $actor, TaskBoardTrashEntry $entry): bool
    {
        return $this->accessChecker->canManageBoard($actor, $entry->getBoard()) && $this->purgePermission->canPurge($actor, $entry);
    }

    /**
     * Personal data: the batches the user trashed lose the user's id (the batches stay until restored or purged). Call it
     * with the bundle's other erasure helpers before deleting the account. Returns the batches changed.
     */
    public function forgetActor(object $user): int
    {
        $id = ActorId::of($user);
        if ($id === null || !ExactKey::isUsable($id)) {
            return 0;
        }

        return (int) $this->entityManager->createQueryBuilder()
            ->update(TaskBoardTrashEntry::class, 'e')
            ->set('e.trashedById', ':none')
            ->where('e.trashedById = :id')
            ->setParameter('none', null)
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }

    private function purgeSlice(TaskBoardTrashEntry $entry, TaskBoard $board, ?object $actor, int $batchSize, ?EraseCursor $cursor): EraseProgress
    {
        $wholeBoard = $entry->getKind() === TaskBoardTrashEntry::KIND_BOARD;
        $boardId    = $board->getId();
        $claimed    = null;
        try {
            $progress = $this->eraser->purgeTrashed($board, $entry->getId(), $wholeBoard, $actor, $batchSize, $cursor);
        } catch (Throwable $failure) {
            // Audit ZHF-L-2: a lock conflict of a slice (rolled back by the eraser) is transient, as for a trash or restore.
            if (LockConflict::is($failure)) {
                RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);

                throw TransientStorageFailure::fromPrevious($failure);
            }

            throw $failure;
        }
        if ($progress->aborted) {
            // Audit ZHF-H-1: restored (or purged) meanwhile — no deletion of the entry, no PURGED.
            $this->logger->info('TaskBoard trash purge stopped: the batch is gone', ['bundle' => 'nowo_task_board', 'board_id' => $boardId, 'batch_id' => $entry->getId()]);

            return $progress;
        }
        if ($progress->done) {
            // With the board, every batch of it goes (the database cascade does it too where it is enforced).
            $builder = $this->entityManager->createQueryBuilder()->delete(TaskBoardTrashEntry::class, 'e');
            if ($wholeBoard) {
                $builder->where('e.board = :board')->setParameter('board', $boardId);
            } else {
                $builder->where('e.id = :id')->setParameter('id', $entry->getId());
            }
            $claimed = (int) $builder->getQuery()->execute();
            // The loaded copies of the deleted rows go too, so a later find() does not answer them.
            foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[TaskBoardTrashEntry::class] ?? [] as $loaded) {
                if ($loaded instanceof TaskBoardTrashEntry && ($loaded === $entry || ($wholeBoard && $loaded->getBoardId() === $boardId))) {
                    $this->entityManager->detach($loaded);
                }
            }
        }
        // Audit ZHF-H-1: a task batch another request claimed after its last slice (a restore of nothing left) is not
        // announced as purged; the tasks this slice erased still are.
        $done = $progress->done && ($wholeBoard || $claimed === 1);
        if (!$done && $progress->done && $progress->taskIds === []) {
            return $progress;
        }
        $actorId = $actor === null ? null : ActorId::of($actor);
        $this->saved(new TaskBoardTrashPurgedEvent($entry, $actorId, $actor === null ? self::CHANNEL_RETENTION : TaskBoardTrashEntry::CHANNEL_WEB, $boardId, $progress->taskIds, $progress->documentIds, $done, $done && $wholeBoard, $progress->attachments), TaskBoardEvents::PURGED);
        $this->logger->info('TaskBoard trash purge', ['bundle' => 'nowo_task_board', 'board_id' => $boardId, 'batch_id' => $entry->getId(), 'tasks' => $progress->deleted, 'done' => $progress->done]);

        return $progress;
    }

    /**
     * @return list<string|null>
     */
    private function tenantsInTrash(): array
    {
        /** @var list<array{tenantKey: string|null}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT e.tenantKey AS tenantKey')
            ->from(TaskBoardTrashEntry::class, 'e')
            ->getQuery()
            ->getArrayResult();

        $keys = array_map(static fn (array $row): ?string => $row['tenantKey'], $rows);
        // The same order on every platform (they sort NULL apart): the boards outside any tenant first, then by key.
        usort($keys, static fn (?string $a, ?string $b): int => [$a !== null, (string) $a] <=> [$b !== null, (string) $b]);

        return $keys;
    }

    /**
     * @param int<1, max> $limit
     *
     * @return list<TaskBoardTrashEntry>
     */
    private function expired(?string $tenantKey, DateTimeImmutable $cutoff, int $limit): array
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(TaskBoardTrashEntry::class, 'e')
            ->where('e.trashedAt <= :cutoff')
            ->setParameter('cutoff', $cutoff);
        if ($tenantKey === null) {
            $builder->andWhere('e.tenantKey IS NULL');
        } else {
            $builder->andWhere('e.tenantKey = :tenant')->setParameter('tenant', $tenantKey);
        }
        /** @var list<TaskBoardTrashEntry> $entries */
        $entries = $builder->orderBy('e.trashedAt', SortDirection::Ascending)
            ->addOrderBy('e.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        // Exact keys: a database that folds them never applies one tenant's retention to another's batches.
        return array_values(array_filter($entries, static fn (TaskBoardTrashEntry $entry): bool => $entry->getTenantKey() === $tenantKey));
    }

    private function entry(string $batchId): TaskBoardTrashEntry
    {
        return $this->find($batchId) ?? throw TaskBoardTrashException::notFound();
    }

    private function requireManage(object $actor, TaskBoard $board): void
    {
        if (!$this->accessChecker->canManageBoard($actor, $board)) {
            throw new AccessDeniedException('The board may not be managed.');
        }
    }

    private function channel(string $channel): string
    {
        if (!in_array($channel, TaskBoardTrashEntry::CHANNELS, true)) {
            throw new InvalidArgumentException('Unknown trash channel "' . $channel . '".');
        }

        return $channel;
    }

    private function refuseTrashedOrLinked(TaskBoard $board): void
    {
        if ($board->isTrashed()) {
            throw TaskBoardTrashException::alreadyTrashed();
        }
        if ($this->syncService?->isLinked($board) === true) {
            throw TaskLinkedToProviderException::forBoard($board->getId());
        }
    }

    /**
     * @param list<string> $ids
     */
    private function refuseLinkedTasks(array $ids): void
    {
        if (!$this->syncService instanceof TaskBoardSyncService) {
            return;
        }
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            /** @var list<array{id: string}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(i.task) AS id')
                ->from(TaskSyncItem::class, 'i')
                ->where('i.task IN (:tasks)')
                ->setParameter('tasks', $chunk)
                ->setMaxResults(1)
                ->getQuery()
                ->getArrayResult();
            if (isset($rows[0])) {
                throw TaskLinkedToProviderException::forTask((string) $rows[0]['id']);
            }
        }
    }

    /**
     * The tasks with every live subtask on `$board` (since 3.15.0, audit ZHJ-L2), level by level (a task met again is not
     * taken twice, so a loop in the data ends).
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function withLiveSubtasks(array $ids, TaskBoard $board): array
    {
        $seen  = array_fill_keys($ids, true);
        $level = $ids;
        while ($level !== []) {
            $next = [];
            foreach (array_chunk($level, self::CHUNK) as $chunk) {
                /** @var list<array{id: string}> $rows */
                $rows = $this->entityManager->createQueryBuilder()
                    ->select('t.id AS id')
                    ->from(Task::class, 't')
                    ->where('IDENTITY(t.parent) IN (:parents)')
                    ->andWhere('t.trashedAt IS NULL')
                    ->andWhere('t.board = :board')
                    ->setParameter('parents', $chunk)
                    ->setParameter('board', $board->getId())
                    ->getQuery()
                    ->getArrayResult();
                foreach ($rows as $row) {
                    $id = (string) $row['id'];
                    if (!isset($seen[$id])) {
                        $seen[$id] = true;
                        $next[]    = $id;
                    }
                }
            }
            $level = $next;
        }

        return array_keys($seen);
    }

    /**
     * Since 3.17.0 (TB-TRASH-BATCH): how many of the ids are live tasks of the board, compared exactly (REQ-SEC-006: a
     * folding collation never makes a look-alike id count).
     *
     * @param list<string> $ids distinct
     */
    private function liveRoots(array $ids, TaskBoard $board): int
    {
        $live = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            /** @var list<array{id: string}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('t.id AS id')
                ->from(Task::class, 't')
                ->where('t.id IN (:ids)')
                ->andWhere('t.board = :board')
                ->andWhere('t.trashedAt IS NULL')
                ->setParameter('ids', $chunk)
                ->setParameter('board', $board->getId())
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as $row) {
                if (in_array((string) $row['id'], $chunk, true)) {
                    $live[(string) $row['id']] = true;
                }
            }
        }

        return count($live);
    }

    /** An UPDATE of the board's live tasks. */
    private function boardTasks(TaskBoard $board): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->update(Task::class, 't')->where('t.board = :board')->setParameter('board', $board->getId());
    }

    /**
     * Flags the live tasks the UPDATE names; returns how many.
     */
    private function flagTasks(QueryBuilder $update, DateTimeImmutable $now, string $batchId): int
    {
        return (int) $update
            ->set('t.trashedAt', ':now')
            ->set('t.trashBatchId', ':batch')
            ->andWhere('t.trashedAt IS NULL')
            ->setParameter('now', $now)
            ->setParameter('batch', $batchId)
            ->getQuery()
            ->execute();
    }

    /** A task of the batch whose column is gone lands in the board's first column. */
    private function landColumnless(TaskBoard $board, string $batchId): void
    {
        /** @var list<BoardColumn> $first */
        $first = $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(BoardColumn::class, 'c')
            ->where('c.board = :board')
            ->setParameter('board', $board->getId())
            ->orderBy('c.position', SortDirection::Ascending)
            ->addOrderBy('c.id', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();
        if ($first === []) {
            return;
        }
        $this->entityManager->createQueryBuilder()
            ->update(Task::class, 't')
            ->set('t.column', ':column')
            ->where('t.trashBatchId = :batch')
            ->andWhere('t.board = :board')
            ->andWhere('t.column IS NULL')
            ->setParameter('board', $board->getId())
            ->setParameter('column', $first[0]->getId())
            ->setParameter('batch', $batchId)
            ->getQuery()
            ->execute();
    }

    /** A task of the batch whose parent is not live (in another batch) goes to the top level. */
    private function liftOrphans(TaskBoard $board, string $batchId): void
    {
        /** @var list<array{id: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('t.id AS id')
            ->from(Task::class, 't')
            ->join('t.parent', 'p')
            ->where('t.trashBatchId = :batch')
            ->andWhere('t.board = :board')
            ->andWhere('p.trashedAt IS NOT NULL')
            ->setParameter('board', $board->getId())
            ->andWhere('p.trashBatchId <> :batch')
            ->setParameter('batch', $batchId)
            ->getQuery()
            ->getArrayResult();
        foreach (array_chunk(array_map(static fn (array $row): string => (string) $row['id'], $rows), self::CHUNK) as $chunk) {
            $this->entityManager->createQueryBuilder()
                ->update(Task::class, 't')
                ->set('t.parent', ':none')
                ->where('t.id IN (:ids)')
                ->setParameter('none', null)
                ->setParameter('ids', $chunk)
                ->getQuery()
                ->execute();
        }
    }

    /**
     * The board row's write lock (a trash and a restore of one board take turns); `$live`: refused when the board went to
     * the trash meanwhile.
     */
    /**
     * @param (Closure(): TaskBoardTrashException)|null $refusal the refusal when `$live` fails (default: in the trash already)
     */
    private function lockBoard(TaskBoard $board, bool $live, ?Closure $refusal = null): void
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->select('b.id')
            ->from(TaskBoard::class, 'b')
            ->where('b.id = :id')
            ->setParameter('id', $board->getId());
        if ($live) {
            $builder->andWhere('b.trashedAt IS NULL');
        }
        if ($builder->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult() === null) {
            throw $live ? ($refusal ?? TaskBoardTrashException::alreadyTrashed(...))() : TaskBoardTrashException::notFound();
        }
    }

    private function store(TaskBoardTrashEntry $entry): TaskBoardTrashEntry
    {
        $this->entityManager->persist($entry);
        $this->entityManager->flush();

        return $entry;
    }

    private function trashed(TaskBoardTrashEntry $entry, object $actor, string $channel): TaskBoardTrashEntry
    {
        $this->saved(new TaskBoardTrashEvent($entry, $actor, $channel), TaskBoardEvents::TRASHED);
        $this->logger->info('TaskBoard trash', ['bundle' => 'nowo_task_board', 'board_id' => $entry->getBoardId(), 'batch_id' => $entry->getId(), 'kind' => $entry->getKind(), 'tasks' => $entry->getTaskCount(), 'channel' => $channel]);

        return $entry;
    }

    private function saved(object $event, string $name): void
    {
        if ($this->savedEvents instanceof TaskEventDeferral) {
            $this->savedEvents->dispatchSaved($event, $name);

            return;
        }
        $this->eventDispatcher?->dispatch($event, $name);
    }

    /**
     * One transaction: the house lost-savepoint pattern (TaskCommands::unit()).
     *
     * @template T
     *
     * @param Closure(): T $write
     *
     * @return T
     */
    private function unit(Closure $write): mixed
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
     * The loaded copies of the tasks a set-based UPDATE changed take the stored values, as their original data too (so the
     * next flush writes nothing for them): the tasks of a board, of an id set, or of a batch.
     *
     * @param array<string, true>|null $ids
     */
    private function syncLoaded(?string $boardId, ?array $ids, ?string $batchId, ?DateTimeImmutable $trashedAt, ?string $newBatch): void
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        foreach ($unitOfWork->getIdentityMap()[Task::class] ?? [] as $task) {
            /** @var Task $task the identity map of the Task class holds tasks only */
            $match = match (true) {
                $batchId !== null => $task->getTrashBatchId() === $batchId,
                $ids !== null     => isset($ids[$task->getId()]) && !$task->isTrashed(),
                default           => $task->getBoard()->getId() === $boardId && !$task->isTrashed(),
            };
            if ($match) {
                $task->syncTrashState($trashedAt, $newBatch);
                // @igor-ignore - Unit-of-work data of a row this request loaded (the private manager is dropped at every request boundary); no service state.
                $unitOfWork->setOriginalEntityProperty(spl_object_id($task), 'trashedAt', $trashedAt);
                // @igor-ignore - Unit-of-work data of a row this request loaded (the private manager is dropped at every request boundary); no service state.
                $unitOfWork->setOriginalEntityProperty(spl_object_id($task), 'trashBatchId', $newBatch);
            }
        }
    }

    private function sync(TaskBoard $board, ?DateTimeImmutable $trashedAt, ?string $batchId): void
    {
        $board->syncTrashState($trashedAt, $batchId);
        if ($this->entityManager->contains($board)) {
            $unitOfWork = $this->entityManager->getUnitOfWork();
            // @igor-ignore - Unit-of-work data of a row this request loaded (the private manager is dropped at every request boundary); no service state.
            $unitOfWork->setOriginalEntityProperty(spl_object_id($board), 'trashedAt', $trashedAt);
            // @igor-ignore - Unit-of-work data of a row this request loaded (the private manager is dropped at every request boundary); no service state.
            $unitOfWork->setOriginalEntityProperty(spl_object_id($board), 'trashBatchId', $batchId);
        }
    }

    private function now(): DateTimeImmutable
    {
        // Whole seconds: the value the database keeps (DATETIME), so a loaded copy and a reread compare equal.
        $now = $this->clock->now();

        // @igor-ignore - A DateTimeImmutable of this call (setTime() returns a copy); no service state.
        return $now->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'));
    }

    private function newBatchId(): string
    {
        return Uuid::generate()->toString();
    }

    /**
     * A TaskBoard row the application's manager holds is read again by id (the private manager only), as the eraser does.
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
}
