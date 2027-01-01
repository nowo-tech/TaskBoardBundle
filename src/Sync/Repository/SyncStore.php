<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Repository;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\Sync\Backlog\Entity\TaskSyncBacklogItem;
use Nowo\TaskBoardBundle\Sync\Diagnostics\Entity\TaskSyncCapture;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncAttachment;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncComment;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncMember;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use SortDirection;

use function array_chunk;
use function array_flip;
use function array_map;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function max;

/**
 * Since 1.23: the queries of the provider sync (connection, run lock, items, history).
 */
final readonly class SyncStore
{
    private const CHUNK = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function entityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    public function findConnection(TaskBoard $board): ?TaskBoardConnection
    {
        return $this->entityManager->getRepository(TaskBoardConnection::class)->findOneBy(['board' => $board]);
    }

    /**
     * Takes the run lock of a connection (one run per board) when it is free or stale (no heartbeat since
     * `$staleBefore`). Since audit EG-L1 never when the same run holds it: a second slice of a running run is Busy.
     */
    public function acquireLock(TaskBoardConnection $connection, string $runId, DateTimeImmutable $now, DateTimeImmutable $staleBefore): bool
    {
        $updated = $this->entityManager->createQuery(
            'UPDATE ' . TaskBoardConnection::class . ' c SET c.runningRunId = :run, c.heartbeatAt = :now
             WHERE c.id = :id AND (c.runningRunId IS NULL OR c.heartbeatAt IS NULL OR c.heartbeatAt < :stale)',
        )
            ->setParameter('run', $runId)
            ->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('stale', $staleBefore, 'datetime_immutable')
            ->setParameter('id', $connection->getId())
            ->execute();

        return (int) $updated === 1;
    }

    public function heartbeat(string $connectionId, string $runId, DateTimeImmutable $now): void
    {
        $this->entityManager->createQuery('UPDATE ' . TaskBoardConnection::class . ' c SET c.heartbeatAt = :now WHERE c.id = :id AND c.runningRunId = :run')
            ->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('id', $connectionId)
            ->setParameter('run', $runId)
            ->execute();
    }

    /**
     * Since 3.35.1: the report of a running run, as one statement of its own (no unit of work, so nothing else the caller
     * has pending is written). A run that ended or was taken over meanwhile keeps what it has.
     */
    public function recordProgress(string $runId, SyncReport $report, DateTimeImmutable $now): void
    {
        $this->entityManager->createQuery('UPDATE ' . TaskSyncRun::class . ' r SET r.report = :report, r.heartbeatAt = :now WHERE r.id = :id AND r.status = :running')
            ->setParameter('report', $report->toArray(), 'json')
            ->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('id', $runId)
            ->setParameter('running', SyncStatus::Running->value)
            ->execute();
    }

    /**
     * Since 3.35.1: the run each of these connections is running now, by connection id, as the database holds it.
     *
     * @param list<string> $connectionIds
     *
     * @return array<string, TaskSyncRun>
     */
    public function runningRuns(array $connectionIds): array
    {
        if ($connectionIds === []) {
            return [];
        }
        /** @var list<TaskSyncRun> $runs */
        $runs = $this->entityManager->createQuery('SELECT r FROM ' . TaskSyncRun::class . ' r JOIN r.connection c WHERE c.id IN (:ids) AND r.id = c.runningRunId')
            ->setParameter('ids', $connectionIds)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
        $running = [];
        foreach ($runs as $run) {
            $running[$run->getConnection()->getId()] = $run;
        }

        return $running;
    }

    public function releaseLock(string $connectionId, string $runId): void
    {
        $this->entityManager->createQuery('UPDATE ' . TaskBoardConnection::class . ' c SET c.runningRunId = NULL, c.heartbeatAt = NULL WHERE c.id = :id AND c.runningRunId = :run')
            ->setParameter('id', $connectionId)
            ->setParameter('run', $runId)
            ->execute();
        // The UPDATE bypasses the identity map: a connection already loaded shows the free lock too.
        $loadedConnections = $this->entityManager->isOpen() ? $this->entityManager->getUnitOfWork()->getIdentityMap()[TaskBoardConnection::class] ?? [] : [];
        foreach ($loadedConnections as $loaded) {
            if ($loaded instanceof TaskBoardConnection && $loaded->getId() === $connectionId) {
                $this->entityManager->refresh($loaded);
            }
        }
    }

    /**
     * Since 2.15.1 (REQ-SEC-006, audit OM TB-M1): only the items whose external id is exactly one asked. An asked id that
     * the database matched only through a look-alike item (`ABC-1` for `abc-1`, before the UPGRADING ALTER) goes to
     * `$lookAlikes`: the caller skips it, since a new item would break the folding unique key and close the manager.
     *
     * @param list<string> $externalIds
     * @param array<string, true> $lookAlikes filled with the asked ids matched only through a look-alike
     *
     * @return array<string, TaskSyncItem>
     */
    public function itemsByExternalIds(TaskBoardConnection $connection, array $externalIds, array &$lookAlikes = []): array
    {
        $folded = [];
        $items  = [];
        foreach (array_chunk(array_values($externalIds), self::CHUNK) as $chunk) {
            /** @var list<TaskSyncItem> $found */
            $found = $this->entityManager->createQueryBuilder()
                ->select('i', 't')
                ->from(TaskSyncItem::class, 'i')
                ->leftJoin('i.task', 't')
                ->where('i.boardId = :board')
                ->andWhere('i.externalId IN (:ids)')
                ->setParameter('board', $connection->getBoard()->getId())
                ->setParameter('ids', $chunk)
                ->getQuery()
                ->getResult();
            foreach ($found as $item) {
                // Since 2.15.1 (REQ-SEC-006): the database may fold the id; only exact items count.
                if (ExactKey::oneOf($item->getExternalId(), $chunk)) {
                    $items[$item->getExternalId()] = $item;
                } else {
                    $folded[] = $chunk;
                }
            }
        }
        // Rare (a look-alike item exists): ask the database which of the chunk's other ids it takes for one.
        foreach ($folded === [] ? [] : array_unique(array_merge(...$folded)) as $id) {
            if (!isset($items[$id]) && $this->hasItemLike($connection, $id)) {
                $lookAlikes[$id] = true;
            }
        }

        return $items;
    }

    /** Whether the board has an item the database takes for `$externalId` (its collation may fold it). */
    private function hasItemLike(TaskBoardConnection $connection, string $externalId): bool
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(TaskSyncItem::class, 'i')
            ->where('i.boardId = :board')
            ->andWhere('i.externalId = :id')
            ->setParameter('board', $connection->getBoard()->getId())
            ->setParameter('id', $externalId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * The items of the connection that point to a task, as [item id, external id, task archived, archive reason,
     * remote archived] — scalars only, for the deletions phase.
     *
     * @return list<array{id: string, externalId: string, archived: bool, completed: bool, reason: string|null, remoteArchived: bool}>
     */
    public function linkedItems(TaskBoardConnection $connection): array
    {
        /** @var list<array{id: string, externalId: string, archivedAt: DateTimeImmutable|null, completedAt: DateTimeImmutable|null, reason: string|null, remoteArchivedAt: DateTimeImmutable|null}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('i.id AS id', 'i.externalId AS externalId', 't.archivedAt AS archivedAt', 't.archiveReason AS reason', 't.completedAt AS completedAt', 'i.remoteArchivedAt AS remoteArchivedAt')
            ->from(TaskSyncItem::class, 'i')
            ->innerJoin('i.task', 't')
            ->where('i.connection = :connection')
            ->setParameter('connection', $connection)
            ->getQuery()
            ->getArrayResult();
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id'             => $row['id'],
                'externalId'     => $row['externalId'],
                'archived'       => $row['archivedAt'] !== null,
                'completed'      => $row['completedAt'] !== null,
                'reason'         => $row['reason'],
                'remoteArchived' => $row['remoteArchivedAt'] !== null,
            ];
        }

        return $items;
    }

    /**
     * Since 1.25: the board's tasks (archived ones excluded) per column id ("" = no column), one grouped query.
     *
     * @return array<string, int>
     */
    public function tasksPerColumn(TaskBoard $board): array
    {
        /** @var list<array{column: string|null, n: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(t.column) AS column', 'COUNT(t.id) AS n')
            ->from(Task::class, 't')
            ->where('t.board = :board')->andWhere('t.archivedAt IS NULL')
            // Since 3.15.0 (spec 274): a task in the trash is not counted.
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board)
            ->groupBy('t.column')
            ->getQuery()
            ->getArrayResult();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['column']] = (int) $row['n'];
        }

        return $counts;
    }

    public function findItem(string $id): ?TaskSyncItem
    {
        return $this->entityManager->find(TaskSyncItem::class, $id);
    }

    /**
     * @return array<string, TaskSyncComment>
     */
    public function commentsOf(TaskSyncItem $item): array
    {
        $comments = [];
        foreach ($this->entityManager->getRepository(TaskSyncComment::class)->findBy(['item' => $item]) as $comment) {
            $comments[$comment->getRemoteId()] = $comment;
        }

        return $comments;
    }

    /**
     * @return array<string, TaskSyncAttachment>
     */
    public function attachmentsOf(Task $task): array
    {
        $files = [];
        foreach ($this->entityManager->getRepository(TaskSyncAttachment::class)->findBy(['task' => $task]) as $file) {
            $files[$file->getRemoteId()] = $file;
        }

        return $files;
    }

    /**
     * Since 1.27.0 (audit GWd-L3): how many tasks of the connection still have something unread, per
     * `TaskSyncItem::PENDING_*` bit. The report reads this, so it does not depend on the latest run.
     *
     * @return array<int, int>
     */
    public function pendingReads(TaskBoardConnection $connection): array
    {
        /** @var list<array{pending: int|string, tasks: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()->select('i.pendingReads AS pending', 'COUNT(i.id) AS tasks')->from(TaskSyncItem::class, 'i')
            ->where('i.connection = :connection')->andWhere('i.pendingReads > 0')->setParameter('connection', $connection)
            ->groupBy('i.pendingReads')->getQuery()->getArrayResult();
        $counts = [];
        foreach ([TaskSyncItem::PENDING_ATTACHMENTS, TaskSyncItem::PENDING_REPLIES, TaskSyncItem::PENDING_DETAIL, TaskSyncItem::PENDING_DETAIL_REFUSED] as $bit) {
            foreach ($rows as $row) {
                if (((int) $row['pending'] & $bit) !== 0) {
                    $counts[$bit] = ($counts[$bit] ?? 0) + (int) $row['tasks'];
                }
            }
        }

        return $counts;
    }

    public function findRun(string $id): ?TaskSyncRun
    {
        return $this->entityManager->find(TaskSyncRun::class, $id);
    }

    /**
     * Since 3.35.1: the runs of these ids, by id, in one query.
     *
     * @param list<string> $ids
     *
     * @return array<string, TaskSyncRun>
     */
    public function findRuns(array $ids): array
    {
        $runs = [];
        foreach ($ids === [] ? [] : $this->entityManager->getRepository(TaskSyncRun::class)->findBy(['id' => $ids]) as $run) {
            $runs[$run->getId()] = $run;
        }

        return $runs;
    }

    public function isCancelRequested(string $runId): bool
    {
        $value = $this->entityManager->createQueryBuilder()
            ->select('r.cancelRequested')
            ->from(TaskSyncRun::class, 'r')
            ->where('r.id = :id')
            ->setParameter('id', $runId)
            ->getQuery()
            ->getOneOrNullResult();

        return ($value['cancelRequested'] ?? false) === true;
    }

    /**
     * @return list<TaskSyncRun>
     */
    public function latestRuns(TaskBoardConnection $connection, int $limit): array
    {
        /** @var list<TaskSyncRun> $runs */
        $runs = $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(TaskSyncRun::class, 'r')
            ->where('r.connection = :connection')
            ->setParameter('connection', $connection)
            ->orderBy('r.runOrder', SortDirection::Descending)
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();

        return $runs;
    }

    /**
     * Since 3.35.1: the run that says how the connection is, the same one on every page: the one that holds the lock, the one
     * that waits for its next slice, else the one that changed last.
     */
    public function currentRun(TaskBoardConnection $connection, ?TaskSyncRun $latest = null): ?TaskSyncRun
    {
        $lock = $connection->getRunningRunId();
        $run  = $lock === null ? null : $this->findRun($lock);
        if ($run instanceof TaskSyncRun) {
            return $run;
        }
        // The lock may be of something else that is no run (a diagnosis, people mapped again): it hides nothing.
        $id  = $connection->getCursor()?->runId;
        $run = $id === null ? null : $this->findRun($id);
        if ($run?->getStatus()->isTerminal() === false) {
            return $run;
        }
        $latest ??= $this->latestRuns($connection, 1)[0] ?? null;

        return $run instanceof TaskSyncRun && (!$latest instanceof TaskSyncRun || $run->getHeartbeatAt() > $latest->getHeartbeatAt()) ? $run : $latest;
    }

    /** Keeps the `$keep` most recent runs of the connection. */
    public function prune(TaskBoardConnection $connection, int $keep): void
    {
        $runs = $this->latestRuns($connection, $keep + 200);
        if (count($runs) <= $keep) {
            return;
        }
        foreach (array_slice($runs, $keep) as $run) {
            $this->entityManager->remove($run);
        }
        $this->entityManager->flush();
    }

    /** Removes the connection and its sync state (runs, items, comment and file maps); tasks are kept. */
    public function deleteConnection(TaskBoardConnection $connection): void
    {
        // Since 2.15.0: in a savepoint inside the host's transaction with the private entity manager (no-op otherwise).
        TaskBoardSavepoint::write($this->entityManager, function () use ($connection): void {
            $this->deleteConnectionNow($connection);
        });
    }

    private function deleteConnectionNow(TaskBoardConnection $connection): void
    {
        $items = $this->entityManager->createQueryBuilder()->select('i.id')->from(TaskSyncItem::class, 'i')->where('i.connection = :c')->setParameter('c', $connection)->getQuery()->getSingleColumnResult();
        foreach (array_chunk($items, self::CHUNK) as $chunk) {
            $this->entityManager->createQuery('DELETE FROM ' . TaskSyncComment::class . ' x WHERE x.item IN (:items)')->setParameter('items', $chunk)->execute();
            // Audit GWd-M1: kept, so that a later deletion of the task or board names the stored files.
            $this->entityManager->createQuery('UPDATE ' . TaskSyncAttachment::class . ' x SET x.item = NULL WHERE x.item IN (:items)')->setParameter('items', $chunk)->execute();
        }
        $this->entityManager->createQuery('DELETE FROM ' . TaskSyncItem::class . ' x WHERE x.connection = :c')->setParameter('c', $connection)->execute();
        $this->entityManager->createQuery('DELETE FROM ' . TaskSyncRun::class . ' x WHERE x.connection = :c')->setParameter('c', $connection)->execute();
        // Since 3.28.0 (ClickUp P0): the diagnostic samples, when `sync.diagnostics` maps them (a database that does not
        // enforce the foreign key keeps nothing either).
        if (!$this->entityManager->getMetadataFactory()->isTransient(TaskSyncCapture::class)) {
            $this->entityManager->createQuery('DELETE FROM ' . TaskSyncCapture::class . ' x WHERE x.connection = :c')->setParameter('c', $connection)->execute();
        }
        // Since 3.31.0 (ClickUp P1): the backlog rows, when `sync.backlog` maps them (same reason).
        if (!$this->entityManager->getMetadataFactory()->isTransient(TaskSyncBacklogItem::class)) {
            $this->entityManager->createQuery('DELETE FROM ' . TaskSyncBacklogItem::class . ' x WHERE x.connection = :c')->setParameter('c', $connection)->execute();
        }
        $this->entityManager->createQuery('DELETE FROM ' . TaskBoardConnection::class . ' x WHERE x.id = :id')->setParameter('id', $connection->getId())->execute();
        // Audit FP-L5: the DQL deletes bypass the identity map. Rows of this connection that are still loaded would make
        // the next flush (the directory prune) fail after the deletes: they leave the entity manager too.
        $this->forgetLoaded($connection, $items);
        $this->entityManager->detach($connection);
    }

    /**
     * @param array<mixed> $itemIds the ids of the connection's items (already deleted)
     */
    private function forgetLoaded(TaskBoardConnection $connection, array $itemIds): void
    {
        $items = array_flip(array_map(strval(...), $itemIds));
        $map   = $this->entityManager->getUnitOfWork()->getIdentityMap();
        foreach ([TaskSyncComment::class, TaskSyncAttachment::class, TaskSyncMember::class] as $class) {
            foreach ($map[$class] ?? [] as $row) {
                // getId() on the item reference never loads it (the row is gone).
                if (($row instanceof TaskSyncComment || $row instanceof TaskSyncAttachment || $row instanceof TaskSyncMember) && isset($items[$row->getItem()?->getId() ?? ''])) {
                    $this->entityManager->detach($row);
                }
            }
        }
        foreach ([TaskSyncItem::class, TaskSyncRun::class] as $class) {
            foreach ($map[$class] ?? [] as $row) {
                if (($row instanceof TaskSyncItem || $row instanceof TaskSyncRun) && $row->getConnection()->getId() === $connection->getId()) {
                    $this->entityManager->detach($row);
                }
            }
        }
    }
}
