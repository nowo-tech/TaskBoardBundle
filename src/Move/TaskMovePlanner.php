<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Copy\TaskColumnRule;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Exception\TaskCopyRefusedException;
use Nowo\TaskBoardBundle\Number\TaskNumberScope;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Nowo\TaskBoardBundle\Service\TaskMemberAssigner;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncFieldValue;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\People\SyncUser;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\Tree\TaskTreeLimits;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_pop;
use function array_unique;
use function array_values;
use function count;
use function hash;
use function in_array;
use function json_encode;
use function sort;
use function spl_object_id;

use const JSON_THROW_ON_ERROR;

/**
 * Since 2.3.0 (spec 217, FR-001): plans a move of a task and its whole subtree to another board. Read-only: it writes
 * nothing, and {@see TaskMover} applies exactly what it returns.
 *
 * Column: {@see TaskColumnRule} (a completed task goes to the last column and stays completed; `$columnMap` maps a source
 * column id to a target column). Members not assignable on the target are removed, and so is every dependency between a
 * moved task and one that stays (dependencies are same-board only). A synced task is detached from its provider for good.
 */
final readonly class TaskMovePlanner
{
    /** `move.max_subtasks`. */
    public const DEFAULT_MAX_SUBTASKS = 200;

    /** The sync items' table ({@see TaskSyncItem}), read through DBAL when the sync entities are not mapped. */
    private const SYNC_ITEMS = 'task_board_sync_items';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskMemberAssigner $members,
        private ?TaskNumberScope $numberScope = null,
        private int $maxSubtasks = self::DEFAULT_MAX_SUBTASKS,
        private bool $syncEnabled = false,
        // Since audit IC-L1: with an actor, every task of the subtree must be one they may edit.
        private ?TaskBoardResourceAccessChecker $access = null,
        // Since 3.34.1: with an actor, only the tasks they may read are named among the dependencies a move removes.
        private ?TaskRelationAccess $relations = null,
    ) {
    }

    /**
     * @param array<string, string> $columnMap source column id => target column id (an open column of the target)
     * @param object|null $actor since audit IC-L1: who moves; every task of the subtree must pass `canEditTask()` for them
     *
     * @throws TaskCopyRefusedException `same_board`, `board_archived`, `subtree_too_large`, `subtask_not_editable` (with
     *                                  `%task%`, the task's title), `subtask_hidden` (a task they cannot view, unnamed)
     */
    public function plan(Task $task, TaskBoard $target, array $columnMap = [], ?object $actor = null): TaskMovePlan
    {
        $source = $task->getBoard();
        if ($target->getId() === $source->getId()) {
            throw new TaskCopyRefusedException('same_board');
        }
        if ($target->isArchived()) {
            throw new TaskCopyRefusedException('board_archived');
        }
        $tree = self::subtree($task);
        if (count($tree) - 1 > $this->maxSubtasks) {
            throw new TaskCopyRefusedException('subtree_too_large', ['%count%' => count($tree) - 1, '%max%' => $this->maxSubtasks]);
        }
        if ($actor !== null && $this->access instanceof TaskBoardResourceAccessChecker) {
            $this->refuseLocked($this->access, $actor, $tree);
        }

        $ids     = array_map(static fn (Task $node): string => $node->getId(), $tree);
        $columns = [];
        $applied = [];
        $members = [];
        $labels  = [];
        $deps    = [];
        $others  = [];
        $people  = [];
        $open    = 0;
        $counts  = ['documents' => 0, 'links' => 0, 'reimport' => 0, 'entries' => 0, 'seconds' => 0];
        foreach ($tree as $node) {
            $from = $node->getColumn();
            $to   = self::targetColumn($node, $target, $columnMap);
            $key  = ($from?->getId() ?? '') . '>' . ($to?->getId() ?? '');
            $columns[$key] ??= ['source' => $from?->getName() ?? '', 'sourceId' => $from?->getId(), 'target' => $to?->getName(), 'targetId' => $to?->getId(), 'tasks' => 0];
            ++$columns[$key]['tasks'];
            if ($from instanceof BoardColumn && $to instanceof BoardColumn && !$node->isCompleted()) {
                $applied[$from->getId()] = $to->getId();
            }
            $open += (int) (!$node->isCompleted() && !$node->isArchived());

            foreach ($node->getMembers() as $member) {
                if (!$this->members->canBeAssigned($target, $member->getUser())) {
                    $members[] = $member->getId();
                    $labels[]  = UserLabel::display($member->getUser());
                }
            }
            foreach ([...$node->getOutgoingDependencies(), ...$node->getIncomingDependencies()] as $dependency) {
                $other = $dependency->getSourceTask() === $node ? $dependency->getTargetTask() : $dependency->getSourceTask();
                if (!in_array($other->getId(), $ids, true) && !in_array($dependency->getId(), $deps, true)) {
                    $deps[]   = $dependency->getId();
                    $others[] = $other;
                }
            }
            $counts['documents'] += $node->getDocuments()->count();
            foreach ($node->getLinks() as $link) {
                ++$counts['links'];
                $counts['reimport'] += (int) ($link->getImportSource() !== null && $link->getExternalId() !== null);
            }
            $counts['seconds'] += $node->getTotalTimeSeconds();
            foreach ($node->getTimeEntries() as $entry) {
                ++$counts['entries'];
                $counts['seconds'] += 60 * $entry->getCountedMinutes();
                $people[SyncUser::id($entry->getUser()) ?? 'name:' . $entry->getUserName()] = true;
            }
        }
        // Since 3.34.1: the others are only told as "a task you cannot see".
        $named     = $others;
        $relations = $this->relations ?? ($this->access instanceof TaskBoardResourceAccessChecker ? new TaskRelationAccess($this->access) : null);
        if ($actor !== null && $relations instanceof TaskRelationAccess && !$relations->seesEverything($actor)) {
            $readable = $relations->readable($actor, $others);
            $named    = array_values(array_filter($others, static fn (Task $other): bool => isset($readable[$other->getId()])));
        }
        $labels = array_values(array_unique($labels));
        sort($labels);
        $comments = $this->entityManager->getRepository(TaskComment::class)->count(['task' => $ids]);
        $synced   = $this->syncMapped() ? $this->entityManager->getRepository(TaskSyncItem::class)->count(['task' => $ids]) : $this->unmappedItems($ids);
        $fields   = $this->syncMapped() ? $this->importedFields($ids) : [];
        $number   = $this->numberScope instanceof TaskNumberScope && $this->numberScope->keyOf($source) !== $this->numberScope->keyOf($target);
        $columns  = array_values($columns);

        $snapshot = $this->snapshot($task);
        $facts    = [$ids, $target->getId(), $task->getParent()?->getId(), $columns, $members, $deps, $open, $comments, $counts, count($people), $synced, $number, $fields, $snapshot];

        return new TaskMovePlan(
            task: $task,
            sourceBoard: $source,
            targetBoard: $target,
            taskIds: $ids,
            becomesTopLevel: $task->getParent() instanceof Task,
            columns: $columns,
            columnMap: $applied,
            membersRemoved: $labels,
            memberIds: $members,
            dependenciesRemoved: array_map(static fn (Task $other): string => $other->getTitle(), $named),
            dependencyIds: $deps,
            openTasks: $open,
            comments: $comments,
            documents: $counts['documents'],
            links: $counts['links'],
            timeEntries: $counts['entries'],
            timePeople: count(array_keys($people)),
            trackedSeconds: $counts['seconds'],
            syncDetached: $synced,
            reimportKeys: $counts['reimport'],
            numberChanges: $number,
            fingerprint: hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR)),
            importedFields: $fields,
            snapshot: $snapshot,
            unnamedDependencies: count($named) < count($others),
        );
    }

    /**
     * Audit IC-L1: every task that would move must be one `$actor` may edit. A task they can see is named; one they cannot
     * see is not.
     *
     * @param list<Task> $tree
     *
     * @throws TaskCopyRefusedException
     */
    private function refuseLocked(TaskBoardResourceAccessChecker $access, object $actor, array $tree): void
    {
        foreach ($tree as $node) {
            if (!$access->canEditTask($actor, $node)) {
                throw $access->canViewTask($actor, $node) ? new TaskCopyRefusedException('subtask_not_editable', ['%task%' => $node->getTitle()]) : new TaskCopyRefusedException('subtask_hidden');
            }
        }
    }

    /**
     * Audit IC-L2: the facts of the tree as the database holds them now — its tasks with their completion and archive state
     * (since 3.15.0, audit ZHJ-L1, their trash state and the task's board too),
     * every dependency touching them and every member — read with queries, not from loaded collections. The mover compares
     * it again inside its transaction, so a write made since the plan refuses the move instead of slipping through it.
     */
    public function snapshot(Task $task): string
    {
        $rows   = [];
        $trash  = TrashedRows::mapped($this->entityManager);
        $ids    = [$task->getId()];
        $level  = $ids;
        $seen   = [$task->getId() => true];
        $levels = 0;
        while ($level !== []) {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('t.id AS id', 't.completedAt AS c', 't.archivedAt AS a')->from(Task::class, 't')
                ->where('IDENTITY(t.parent) IN (:ids)')->setParameter('ids', $level);
            if ($trash) {
                $builder->addSelect('t.trashedAt AS x');
            }
            /** @var list<array{id: string, c: mixed, a: mixed, x?: mixed}> $children */
            $children = $builder->getQuery()->getArrayResult();
            // Since 2.20.0 (audit PX-M2): bounded, and a loop in the data fails closed.
            $level = self::nextLevel(array_map(static fn (array $child): string => (string) $child['id'], $children), $seen, ++$levels);
            foreach ($children as $child) {
                // Since 3.15.0 (audit ZHJ-L1): a subtask that went to the trash since the plan changes the snapshot.
                $rows[] = [(string) $child['id'], $child['c'] !== null, $child['a'] !== null, ($child['x'] ?? null) !== null];
            }
            $ids = [...$ids, ...$level];
        }
        $self = $this->entityManager->createQueryBuilder()
            ->select('t.completedAt AS c', 't.archivedAt AS a', 'IDENTITY(t.parent) AS p', 'IDENTITY(t.board) AS b')->from(Task::class, 't')
            ->where('t.id = :id')->setParameter('id', $task->getId());
        if ($trash) {
            $self->addSelect('t.trashedAt AS x');
        }
        $self = $self->getQuery()->getArrayResult()[0] ?? [];
        $deps = $this->entityManager->createQueryBuilder()
            ->select('d.id AS id')->from(TaskDependency::class, 'd')
            ->where('IDENTITY(d.sourceTask) IN (:ids) OR IDENTITY(d.targetTask) IN (:ids)')->setParameter('ids', $ids)
            ->getQuery()->getSingleColumnResult();
        $members = $this->entityManager->createQueryBuilder()
            ->select('m.id AS id')->from(TaskMember::class, 'm')
            ->where('IDENTITY(m.task) IN (:ids)')->setParameter('ids', $ids)
            ->getQuery()->getSingleColumnResult();
        sort($rows);
        sort($deps);
        sort($members);

        // Since 3.15.0 (audit ZHJ-L1): the task's own trash state and board as well.
        return hash('sha256', json_encode([$rows, ($self['c'] ?? null) !== null, ($self['a'] ?? null) !== null, $self['p'] ?? null, $deps, $members, ($self['x'] ?? null) !== null, $self['b'] ?? null], JSON_THROW_ON_ERROR));
    }

    /**
     * Since 2.20.0 (audit PX-M2): {@see TaskTreeLimits::nextLevel()} for a move or a copy: a loop in the data is refused as
     * `tree_loop`, a walk past the safety cap as `too_deep`.
     *
     * @param list<int|string> $ids
     * @param array<string, true> $seen
     *
     * @throws TaskCopyRefusedException
     *
     * @return list<string>
     */
    public static function nextLevel(array $ids, array &$seen, int $levels): array
    {
        try {
            return TaskTreeLimits::nextLevel($ids, $seen, $levels);
        } catch (TaskTreeRefusedException $refused) {
            throw $refused->reason === TaskTreeRefusedException::DESCENDANT ? new TaskCopyRefusedException('tree_loop') : new TaskCopyRefusedException('too_deep', ['%max%' => TaskTreeLimits::SAFETY_CAP]);
        }
    }

    /**
     * Audit IC-I5: the sync tables exist (mapped), whatever `sync.enabled` says now: items a move must tombstone may be there.
     */
    public function syncMapped(): bool
    {
        return $this->syncEnabled || !$this->entityManager->getMetadataFactory()->isTransient(TaskSyncItem::class);
    }

    /**
     * Audit IC-I5: with sync off the sync tables are not mapped, but a host that used sync still has them. How many live
     * items point at these tasks, read with DBAL; 0 without the table.
     *
     * @param list<string> $ids
     */
    public function unmappedItems(array $ids): int
    {
        $connection = $this->entityManager->getConnection();
        if ($ids === [] || !$connection->createSchemaManager()->tablesExist([self::SYNC_ITEMS])) {
            return 0;
        }

        return (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . self::SYNC_ITEMS . ' WHERE task_id IN (?)', [$ids], [ArrayParameterType::STRING]);
    }

    /**
     * Audit IC-I5: the tombstone of {@see TaskSyncItem::detach()} through DBAL, for items whose table exists but is not mapped
     * (sync turned off). Without the `detached_task_id` column (not migrated yet) the items still become tombstones.
     *
     * @param list<string> $ids
     */
    public function detachUnmappedItems(array $ids): int
    {
        if ($this->unmappedItems($ids) === 0) {
            return 0;
        }
        $connection = $this->entityManager->getConnection();
        $columns    = $connection->createSchemaManager()->listTableColumns(self::SYNC_ITEMS);
        $detached   = isset($columns['detached_task_id']) ? 'detached_task_id = task_id, ' : '';

        return (int) $connection->executeStatement('UPDATE ' . self::SYNC_ITEMS . ' SET ' . $detached . 'task_id = NULL WHERE task_id IN (?)', [$ids], [ArrayParameterType::STRING]);
    }

    /**
     * Audit IC-I4: the names of the imported fields with a value on these tasks. Values point at the task, so they stay on
     * the moved task as read-only data.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function importedFields(array $ids): array
    {
        /** @var list<string> $names */
        $names = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT f.name')->from(TaskSyncFieldValue::class, 'v')->join('v.field', 'f')
            ->where('IDENTITY(v.task) IN (:ids)')->setParameter('ids', $ids)
            ->orderBy('f.name')->getQuery()->getSingleColumnResult();

        return array_values(array_map(strval(...), $names));
    }

    /**
     * The task and every descendant (archived ones included: the whole tree moves), the task first. Since 3.15.0 (audit
     * ZHF-M-1) without the subtasks in the trash (nor what hangs under them): a move lifts them first
     * ({@see self::liftTrashedSubtasks()}), and a copy, a recurrence, the previews, limits and quotas never count them.
     *
     * @return list<Task>
     */
    public static function subtree(Task $task): array
    {
        $tree = [];
        // Since 2.20.0 (audit PX-M2, DoS bound): a task met twice (a loop in the data) or a tree deeper than the safety cap
        // fails closed: nothing that walks it (a move, a copy, a recurrence) writes anything.
        $seen  = [spl_object_id($task) => true];
        $stack = [[$task, 0]];
        while ($stack !== []) {
            [$node, $depth] = array_pop($stack);
            $tree[]         = $node;
            foreach ($node->getSubtasks() as $child) {
                if ($child->isTrashed()) {
                    // Since 3.15.0 (audit ZHF-M-1): a subtask in the trash is not part of the tree (it stays behind).
                    continue;
                }
                if (isset($seen[spl_object_id($child)])) {
                    throw new TaskCopyRefusedException('tree_loop');
                }
                if ($depth >= TaskTreeLimits::SAFETY_CAP) {
                    throw new TaskCopyRefusedException('too_deep', ['%max%' => TaskTreeLimits::SAFETY_CAP]);
                }
                $seen[spl_object_id($child)] = true;
                $stack[]                     = [$child, $depth + 1];
            }
        }

        return $tree;
    }

    /**
     * Since 3.15.0 (audit ZHF-M-1): inside a move's transaction, the subtasks in the trash of the moving tree go to the top
     * level where they are (their board), so they never follow the tree to another board; a restore keeps them there.
     *
     * @param list<Task> $tree
     */
    public static function liftTrashedSubtasks(array $tree): void
    {
        foreach ($tree as $node) {
            foreach ($node->getSubtasks()->toArray() as $child) {
                if ($child->isTrashed()) {
                    $child->setParent(null);
                }
            }
        }
    }

    /**
     * @param array<string, string> $columnMap
     */
    public static function targetColumn(Task $task, TaskBoard $target, array $columnMap): ?BoardColumn
    {
        $chosen = $task->getColumn() instanceof BoardColumn ? ($columnMap[$task->getColumn()->getId()] ?? null) : null;

        return TaskColumnRule::target($target, $task->getColumn(), $task->isCompleted(), $chosen);
    }
}
