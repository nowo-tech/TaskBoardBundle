<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Support\Like;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use SortDirection;

use function array_chunk;
use function array_intersect;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function ctype_digit;
use function implode;
use function in_array;
use function is_numeric;
use function is_string;
use function ltrim;
use function mb_strtolower;
use function strlen;
use function strval;

/**
 * Since 2.13.0: the queries of the multi-board list. Every task query is ONE bounded query over an IN-list of board ids
 * the caller already checked (no per-board or per-task query): plain values, no entity hydration, so a page or an export
 * batch never fills the identity map with tasks. Indexes used: `task_board_tasks_board_archived_idx` (board_id,
 * archived_at) and `task_board_tasks_board_open_due_idx` (board_id, completed_at, due_at); the assignees come from the
 * member table's task foreign-key index.
 *
 * It checks nothing: {@see MultiBoardTaskList} passes only boards the viewer may read.
 *
 * Since 3.29.0 (task hierarchy) the tree queries follow a task's ancestors with at most
 * {@see MultiBoardQueryContext::MAX_DEPTH} self-joins on the primary key (no recursive CTE, portable DQL); a parent is
 * "live" when it is a task of one of the boards of the query, not archived and not in the trash. The sub-task counts use
 * the foreign-key index of `parent_id`.
 *
 * @internal
 */
final readonly class DoctrineMultiBoardTaskQuery
{
    /** Ids per IN-list of the member and user lookups. */
    private const ID_CHUNK = 500;

    /** Sort key => ORDER BY expression (hidden select aliases for the computed ones). */
    private const ORDER = [
        'due'      => ['dueMissing', 't.dueAt'],
        'priority' => ['priorityRank'],
        'title'    => ['t.title'],
        'board'    => ['b.name'],
        'column'   => ['c.name'],
        'number'   => ['t.number'],
        'created'  => ['t.createdAt'],
        'updated'  => ['t.updatedAt'],
        // Since 3.29.0.
        'column_type' => ['columnMissing', 'columnTypeRank'],
        'assignee'    => ['assigneeMissing', 'assigneeRank'],
    ];

    /** Since 3.29.0: the "missing" flags, which sort last in both directions. */
    private const MISSING = ['dueMissing', 'columnMissing', 'assigneeMissing'];

    /** Since 3.29.0: the rank of each column type in the `column_type` sort. */
    private const TYPE_RANK = [
        ColumnType::Open->value   => 0,
        ColumnType::Custom->value => 1,
        ColumnType::Done->value   => 2,
        ColumnType::Closed->value => 3,
    ];

    /**
     * @param class-string $userClass `user_class`
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $userClass,
        // Since 2.15.0 (database.user_reference).
        private ?TaskBoardUsers $users = null,
    ) {
    }

    /**
     * The active boards among `$ids` (one query; `$ids` is never empty).
     *
     * @param list<string> $ids
     *
     * @return list<TaskBoard>
     */
    public function boards(array $ids): array
    {
        /** @var list<TaskBoard> $boards */
        $boards = $this->entityManager->createQueryBuilder()
            ->select('b')
            ->from(TaskBoard::class, 'b')
            ->where('b.id IN (:ids)')
            ->andWhere('b.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 'b'))
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        return $boards;
    }

    /**
     * @param list<string> $boardIds
     */
    public function count(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, ?MultiBoardQueryContext $context = null): int
    {
        return (int) $this->base($boardIds, $filter, $now, true, $context)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * The matching tasks, sorted, as plain values (one query).
     *
     * @param list<string> $boardIds
     *
     * @return list<array<string, mixed>>
     */
    public function rows(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, int $offset, int $limit, ?MultiBoardQueryContext $context = null): array
    {
        return $this->select($this->base($boardIds, $filter, $now, true, $context), $boardIds, $filter, $context, $offset, $limit);
    }

    /**
     * Since 3.29.0: how many rows a `topLevelOnly` list has: the top-level tasks that match, or one of whose sub-tasks
     * (at most `depth` levels down) does (one query).
     *
     * @param list<string> $boardIds
     * @param list<string>|null $matchIds the matching tasks when PHP found them (a label filter); null: the filter's query
     */
    public function countTopLevel(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, ?array $matchIds = null): int
    {
        return (int) $this->topLevel($boardIds, $filter, $now, $context, $matchIds)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * Since 3.29.0: one page of those rows, sorted, as plain values (one query).
     *
     * @param list<string> $boardIds
     * @param list<string>|null $matchIds
     *
     * @return list<array<string, mixed>>
     */
    public function topLevelRows(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, ?array $matchIds, int $offset, int $limit): array
    {
        return $this->select($this->topLevel($boardIds, $filter, $now, $context, $matchIds), $boardIds, $filter, $context, $offset, $limit);
    }

    /**
     * Since 3.29.0: the live tasks of the boards among `$taskIds`, in the filter's sort, at most `$limit` (one query; the
     * filter's conditions do not apply).
     *
     * @param list<string> $boardIds
     * @param list<string> $taskIds never empty
     *
     * @return list<array<string, mixed>>
     */
    public function rowsOf(array $boardIds, array $taskIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, int $limit): array
    {
        $qb = $this->scope($boardIds, $now)->andWhere('t.id IN (:hierarchyRows)')->setParameter('hierarchyRows', $taskIds);

        return $this->select($qb, $boardIds, $filter, $context, 0, $limit);
    }

    /**
     * Since 3.29.0: which of `$taskIds` match the filter (one query).
     *
     * @param list<string> $boardIds
     * @param list<string> $taskIds never empty
     *
     * @return list<string>
     */
    public function matchingIds(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, array $taskIds): array
    {
        /** @var list<array{id: mixed}> $rows */
        $rows = $this->base($boardIds, $filter, $now, true, $context)
            ->select('t.id AS id')
            ->andWhere('t.id IN (:hierarchyRows)')
            ->setParameter('hierarchyRows', $taskIds)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): string => (string) $row['id'], $rows);
    }

    /**
     * Since 3.29.0: the number of live direct sub-tasks of each parent, on the boards of the query only (one grouped
     * query over the `parent_id` index).
     *
     * @param list<string> $boardIds
     * @param list<string> $parentIds never empty
     *
     * @return array<string, int> parent id => sub-tasks
     */
    public function childCounts(array $boardIds, array $parentIds, DateTimeImmutable $now): array
    {
        /** @var list<array{parentId: mixed, children: mixed}> $rows */
        $rows = $this->scope($boardIds, $now)
            ->select('IDENTITY(t.parent) AS parentId', 'COUNT(t.id) AS children')
            ->andWhere('IDENTITY(t.parent) IN (:hierarchyParents)')
            ->setParameter('hierarchyParents', $parentIds)
            ->groupBy('t.parent')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['parentId']] = is_numeric($row['children']) ? (int) $row['children'] : 0;
        }

        return $counts;
    }

    /**
     * Since 3.30.0 (audit ZQP-L1): whether a matching task lies deeper than `depth` levels under the top of its chain (its
     * `depth`-th live ancestor still has a live parent on the boards of the query), so the tree cannot bring that top back
     * (one query, at most one row). A task caught in a legacy parent cycle counts as deep too.
     *
     * With `$matchIds` (the label scan of this call, already narrowed to live tasks of these boards) the tasks are taken
     * by id alone: the answer is a boolean, nothing of them is returned, and MySQL 8 spends seconds planning a query that
     * holds both a long board list and a long id list on the same table.
     *
     * @param list<string> $boardIds
     * @param list<string>|null $matchIds
     */
    public function hasDeepMatch(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, ?array $matchIds = null): bool
    {
        $qb = $matchIds === null
            ? $this->matching($boardIds, $filter, $now, $context, null, 'd')
            : $this->entityManager->createQueryBuilder()->from(Task::class, 'd')->where('d.id IN (:hierarchyMatches)')->setParameter('hierarchyMatches', $matchIds);
        $this->ancestors($qb, 'd', 'da', $context->depth + 1, $boardIds, $context);

        return $qb->select('d.id AS id')
            ->andWhere('da' . ($context->depth + 1) . '.id IS NOT NULL')
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult() !== [];
    }

    /**
     * Since 3.30.0 (audit ZQP-L3): the boards among `$readableBoardIds` that hold the parent of a task of `$boardIds` on
     * another board (one query; every task counted, live or not, so the list is a superset of what the tree meets). The
     * tree queries then check an ancestor's board against the child's board or this list, which is short in practice,
     * instead of binding the whole board list once per ancestor level.
     *
     * @param list<string> $boardIds
     * @param list<string> $readableBoardIds
     *
     * @return list<string>
     */
    public function crossBoardParents(array $boardIds, array $readableBoardIds): array
    {
        /** @var list<array{boardId: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT IDENTITY(p.board) AS boardId')
            ->from(Task::class, 't')
            ->innerJoin('t.parent', 'p')
            ->where('IDENTITY(t.board) IN (:boards)')
            ->andWhere('IDENTITY(p.board) IN (:readableBoards)')
            ->andWhere('p.board <> t.board')
            ->setParameter('boards', $boardIds)
            ->setParameter('readableBoards', $readableBoardIds)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): string => (string) $row['boardId'], $rows);
    }

    /**
     * Since 3.29.0: the matching tasks below `$rowIds` with their live ancestors, nearest first: each chain is
     * `[task id, parent id, grandparent id, ...]`, `depth` ancestors long (null past the first one that is not live). At
     * most `pathMax` chains, by task id (one query).
     *
     * @param list<string> $boardIds
     * @param list<string> $rowIds never empty
     * @param list<string>|null $matchIds
     *
     * @return list<list<string|null>>
     */
    public function paths(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, array $rowIds, ?array $matchIds = null): array
    {
        $qb = $this->matching($boardIds, $filter, $now, $context, $matchIds, 't');
        $this->ancestors($qb, 't', 'pa', $context->depth, $boardIds, $context);
        $select = ['t.id AS taskId'];
        $below  = [];
        for ($level = 1; $level <= $context->depth; ++$level) {
            $select[] = 'pa' . $level . '.id AS a' . $level;
            $below[]  = 'pa' . $level . '.id IN (:hierarchyRows)';
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = $qb->select(...$select)
            ->andWhere('t.parent IS NOT NULL')
            ->andWhere('(' . implode(' OR ', $below) . ')')
            ->setParameter('hierarchyRows', $rowIds)
            ->orderBy('t.id', SortDirection::Ascending)
            ->setMaxResults($context->pathMax)
            ->getQuery()
            ->getArrayResult();

        $chains = [];
        foreach ($rows as $row) {
            $chain = [(string) $row['taskId']];
            for ($level = 1; $level <= $context->depth; ++$level) {
                $id      = $row['a' . $level] ?? null;
                $chain[] = is_string($id) || is_numeric($id) ? (string) $id : null;
            }
            $chains[] = $chain;
        }

        return $chains;
    }

    /**
     * Since 3.29.0: the tags of the matching tasks (the label filter ignored), by task id, as stored (one query).
     *
     * @param list<string> $boardIds
     *
     * @return list<mixed>
     */
    public function tags(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, int $offset, int $limit): array
    {
        /** @var list<array{tags: mixed}> $rows */
        $rows = $this->base($boardIds, $filter->withoutLabel(), $now, true, $context)
            ->select('t.tags AS tags')
            ->orderBy('t.id', SortDirection::Ascending)
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): mixed => $row['tags'], $rows);
    }

    /**
     * The assignee ids of each task (one query per 500 tasks).
     *
     * @param list<string> $taskIds
     *
     * @return array<string, list<string>> task id => user ids
     */
    public function assigneeIds(array $taskIds): array
    {
        $assignees = [];
        foreach (array_chunk($taskIds, self::ID_CHUNK) as $chunk) {
            /** @var list<array{taskId: mixed, userId: mixed}> $members */
            $members = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(m.task) AS taskId', $this->userValue('m.user') . ' AS userId')
                ->from(TaskMember::class, 'm')
                ->where('IDENTITY(m.task) IN (:tasks)')
                ->andWhere('m.memberRole = :role')
                ->setParameter('tasks', $chunk)
                ->setParameter('role', TaskMemberRole::Assignee)
                ->orderBy('m.id', SortDirection::Ascending)
                ->getQuery()
                ->getArrayResult();
            foreach ($members as $member) {
                if ($member['userId'] !== null) {
                    $assignees[(string) $member['taskId']][] = (string) $member['userId'];
                }
            }
        }

        return $assignees;
    }

    /**
     * The labels of the users (one query per 500 users).
     *
     * @param list<string> $userIds
     *
     * @return array<string, string> user id => label
     */
    public function people(array $userIds): array
    {
        // Since 2.15.0 (database.user_reference: id): the host's directory names them (no user table to read).
        if ($this->users instanceof TaskBoardUsers && $this->users->idMode()) {
            $labels = [];
            foreach ($userIds as $id) {
                $user = $this->users->find($id);
                if ($user !== null) {
                    $labels[$id] = UserLabel::display($user);
                }
            }

            return $labels;
        }
        $field  = $this->entityManager->getClassMetadata($this->userClass)->getSingleIdentifierFieldName();
        $labels = [];
        foreach (array_chunk($userIds, self::ID_CHUNK) as $chunk) {
            /** @var list<object> $users */
            $users = $this->entityManager->createQueryBuilder()
                ->select('u')
                ->from($this->userClass, 'u')
                ->where('u.' . $field . ' IN (:ids)')
                ->setParameter('ids', $chunk)
                ->getQuery()
                ->getResult();
            foreach ($users as $user) {
                $id = $this->entityManager->getUnitOfWork()->getSingleIdentifierValue($user);
                if ($id !== null) {
                    $labels[(string) $id] = UserLabel::display($user);
                }
            }
        }

        return $labels;
    }

    /**
     * Every assignee of an active task of the boards (one query).
     *
     * @param list<string> $boardIds
     *
     * @return list<string> user ids
     */
    public function assigneesOf(array $boardIds): array
    {
        /** @var list<array{userId: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT ' . $this->userValue('m.user') . ' AS userId')
            ->from(TaskMember::class, 'm')
            ->innerJoin('m.task', 't')
            ->where('IDENTITY(t.board) IN (:boards)')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere('m.memberRole = :role')
            ->setParameter('boards', $boardIds)
            ->setParameter('role', TaskMemberRole::Assignee)
            ->getQuery()
            ->getArrayResult();

        $ids = [];
        foreach ($rows as $row) {
            if ($row['userId'] !== null) {
                $ids[(string) $row['userId']] = true;
            }
        }

        // Numeric-string keys come back as integers: the ids stay strings.
        return array_map(strval(...), array_keys($ids));
    }

    /**
     * Since 3.29.0 (was `columnNames()`): the columns of the boards, by name then id (one query). The list derives the
     * filter's column names, each column's type ({@see ColumnTypes::ofValues()}) and colour.
     *
     * @param list<string> $boardIds
     *
     * @return list<array{id: string, boardId: string, name: string, position: int, type: ColumnType|null, color: string|null}>
     */
    public function columns(array $boardIds): array
    {
        /** @var list<array{id: mixed, boardId: mixed, name: mixed, position: mixed, columnType: mixed, color: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('c.id AS id', 'IDENTITY(c.board) AS boardId', 'c.name AS name', 'c.position AS position', 'c.type AS columnType', 'c.color AS color')
            ->from(BoardColumn::class, 'c')
            ->where('IDENTITY(c.board) IN (:boards)')
            ->setParameter('boards', $boardIds)
            ->orderBy('c.name', SortDirection::Ascending)
            ->addOrderBy('c.id', SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $columns = [];
        foreach ($rows as $row) {
            $type      = $row['columnType'];
            $columns[] = [
                'id'       => (string) $row['id'],
                'boardId'  => (string) $row['boardId'],
                'name'     => (string) $row['name'],
                'position' => is_numeric($row['position']) ? (int) $row['position'] : 0,
                // Array hydration converts the enum; a driver that hands back the text is converted here.
                'type'  => $type instanceof ColumnType ? $type : ColumnType::tryFrom(is_string($type) ? $type : ''),
                'color' => is_string($row['color']) && $row['color'] !== '' ? $row['color'] : null,
            ];
        }

        return $columns;
    }

    /**
     * The workload per assignee (one grouped query; `userId` null: unassigned). The status filter does not apply: open and
     * completed tasks are counted apart.
     *
     * @param list<string> $boardIds
     *
     * @return list<array{userId: mixed, openCount: mixed, overdueCount: mixed, doneCount: mixed, estimate: mixed, logged: mixed}>
     */
    public function workload(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, ?MultiBoardQueryContext $context = null): array
    {
        $qb = $this->base($boardIds, $filter, $now, false, $context)
            ->select(
                $this->userValue('wm.user') . ' AS userId',
                'SUM(CASE WHEN t.completedAt IS NULL THEN 1 ELSE 0 END) AS openCount',
                'SUM(CASE WHEN t.completedAt IS NULL AND t.dueAt < :workloadNow THEN 1 ELSE 0 END) AS overdueCount',
                'SUM(CASE WHEN t.completedAt IS NOT NULL THEN 1 ELSE 0 END) AS doneCount',
                'SUM(CASE WHEN t.completedAt IS NULL AND t.estimatedMinutes IS NOT NULL THEN t.estimatedMinutes ELSE 0 END) AS estimate',
                'SUM(t.totalTimeSeconds) AS logged',
            )
            ->leftJoin(TaskMember::class, 'wm', 'WITH', 'wm.task = t AND wm.memberRole = :workloadRole')
            ->setParameter('workloadRole', TaskMemberRole::Assignee)
            ->setParameter('workloadNow', $now, 'datetime_immutable')
            ->groupBy('wm.user');

        /** @var list<array{userId: mixed, openCount: mixed, overdueCount: mixed, doneCount: mixed, estimate: mixed, logged: mixed}> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        return $rows;
    }

    /**
     * Since 3.29.0: the select list, the sort and the page of a task query (shared by every row query). `parentId` is the
     * parent's id only when the parent is a live task of a board the viewer may read (`readableBoardIds`; since 3.30.0 its
     * child's board or one of `crossBoardIds`).
     *
     * @param list<string> $boardIds
     *
     * @return list<array<string, mixed>>
     */
    private function select(QueryBuilder $qb, array $boardIds, MultiBoardTaskFilter $filter, ?MultiBoardQueryContext $context, int $offset, int $limit): array
    {
        $sort = isset(self::ORDER[$filter->sort]) ? $filter->sort : MultiBoardTaskFilter::DEFAULT_SORT;
        $qb->select(
            't.id AS taskId',
            't.number AS number',
            't.title AS title',
            't.priority AS priority',
            't.startAt AS startAt',
            't.dueAt AS dueAt',
            't.completedAt AS completedAt',
            't.estimatedMinutes AS estimatedMinutes',
            't.totalTimeSeconds AS totalTimeSeconds',
            't.tags AS tags',
            'rp.id AS parentId',
            'b.id AS boardId',
            'IDENTITY(t.column) AS columnId',
            'c.name AS columnName',
            'CASE WHEN t.dueAt IS NULL THEN 1 ELSE 0 END AS HIDDEN dueMissing',
            "CASE WHEN t.priority = 'urgent' THEN 3 WHEN t.priority = 'high' THEN 2 WHEN t.priority = 'normal' THEN 1 ELSE 0 END AS HIDDEN priorityRank",
        )
            // Since 3.29.0: a parent the viewer may not read (or no longer live) is never named.
            ->leftJoin('t.parent', 'rp', 'WITH', $this->liveUnder('rp', 't', 'readableBoards'))
            // Since 3.30.0 a readable parent is on its child's board or on one of the cross-board parents' boards.
            ->setParameter('readableBoards', $context->crossBoardIds ?? $context->readableBoardIds ?? $boardIds)
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($sort === 'column_type') {
            $this->columnTypeRank($qb, $context ?? new MultiBoardQueryContext());
        } elseif ($sort === 'assignee') {
            $this->assigneeRank($qb, $context ?? new MultiBoardQueryContext());
        }

        $direction = $filter->direction === 'desc' ? SortDirection::Descending : SortDirection::Ascending;
        $first     = true;
        foreach (self::ORDER[$sort] as $expression) {
            // "No due date" (column, assignee) sorts last in both directions.
            $expressionDirection = in_array($expression, self::MISSING, true) ? SortDirection::Ascending : $direction;
            // @igor-ignore - A query builder made for this call, not a shared service.
            $first ? $qb->orderBy($expression, $expressionDirection) : $qb->addOrderBy($expression, $expressionDirection);
            $first = false;
        }
        // @igor-ignore - A query builder made for this call, not a shared service.
        $qb->addOrderBy('t.id', SortDirection::Ascending);

        /** @var list<array<string, mixed>> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        return $rows;
    }

    /**
     * Since 3.29.0: the `column_type` sort keys. The stored type, else the position type the list resolved in PHP for the
     * columns of boards without stored types (at most two per board), else `custom`; no column sorts last.
     */
    private function columnTypeRank(QueryBuilder $qb, MultiBoardQueryContext $context): void
    {
        $rank = 'CASE';
        foreach (self::TYPE_RANK as $type => $value) {
            $rank .= " WHEN c.type = '" . $type . "' THEN " . $value;
        }
        if ($context->openColumnIds !== []) {
            $rank .= ' WHEN c.id IN (:positionOpenColumns) THEN ' . self::TYPE_RANK[ColumnType::Open->value];
            $qb->setParameter('positionOpenColumns', $context->openColumnIds);
        }
        if ($context->closedColumnIds !== []) {
            $rank .= ' WHEN c.id IN (:positionClosedColumns) THEN ' . self::TYPE_RANK[ColumnType::Closed->value];
            $qb->setParameter('positionClosedColumns', $context->closedColumnIds);
        }
        $rank .= ' ELSE ' . self::TYPE_RANK[ColumnType::Custom->value] . ' END';

        $qb->addSelect('CASE WHEN c.id IS NULL THEN 1 ELSE 0 END AS HIDDEN columnMissing', $rank . ' AS HIDDEN columnTypeRank');
    }

    /**
     * Since 3.29.0: the `assignee` sort keys. The first assignee by member id (as {@see self::assigneeIds()} lists them),
     * ranked by the list's order of names (at most {@see MultiBoardQueryContext::MAX_RANKED_ASSIGNEES}; anyone else after
     * them); unassigned sorts last. The join keeps one row per task: the assignee with no earlier assignee.
     */
    private function assigneeRank(QueryBuilder $qb, MultiBoardQueryContext $context): void
    {
        $ranked = array_slice($context->assigneeRank, 0, MultiBoardQueryContext::MAX_RANKED_ASSIGNEES);
        $user   = $this->userValue('fa.user');
        $rank   = 'CASE WHEN fa.id IS NULL THEN ' . (count($ranked) + 1);
        foreach ($ranked as $index => $userId) {
            $rank .= ' WHEN ' . $user . ' = :assigneeRank' . $index . ' THEN ' . $index;
            $qb->setParameter('assigneeRank' . $index, $userId);
        }
        $rank .= ' ELSE ' . count($ranked) . ' END';

        $qb->leftJoin(TaskMember::class, 'fa', 'WITH', 'fa.task = t AND fa.memberRole = :firstAssigneeRole')
            ->andWhere('(fa.id IS NULL OR NOT EXISTS (SELECT fb.id FROM ' . TaskMember::class . ' fb WHERE fb.task = t AND fb.memberRole = :firstAssigneeRole AND fb.id < fa.id))')
            ->setParameter('firstAssigneeRole', TaskMemberRole::Assignee)
            ->addSelect('CASE WHEN fa.id IS NULL THEN 1 ELSE 0 END AS HIDDEN assigneeMissing', $rank . ' AS HIDDEN assigneeRank');
    }

    /**
     * Since 3.29.0: the rows of a `topLevelOnly` list: live top-level tasks (no live parent on the boards of the query)
     * that are the top of a matching task's chain. The top is found by following at most `depth` ancestors of each
     * matching task in ONE subquery (self-joins on the primary key); a match deeper than that is not followed, and a top
     * that is still not top level is dropped by the outer condition.
     *
     * @param list<string> $boardIds
     * @param list<string>|null $matchIds
     */
    private function topLevel(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, ?array $matchIds): QueryBuilder
    {
        $qb = $this->scope($boardIds, $now)
            ->leftJoin('t.parent', 'tp', 'WITH', $this->liveUnder('tp', 't', 'crossBoards'))
            // The same rows as `tp.id IS NULL` alone; the OR keeps PostgreSQL from planning an anti-join it estimates at
            // one row (which re-ran the subquery below once per row: seconds on 10k tasks).
            ->andWhere('t.parent IS NULL OR tp.id IS NULL');

        $sub = $this->matching($boardIds, $filter, $now, $context, $matchIds, 'm');
        $this->ancestors($sub, 'm', 'ma', $context->depth, $boardIds, $context);
        $top = 'CASE WHEN ma1.id IS NULL THEN m.id';
        for ($level = 2; $level <= $context->depth; ++$level) {
            $top .= ' WHEN ma' . $level . '.id IS NULL THEN ma' . ($level - 1) . '.id';
        }
        $top .= ' ELSE ma' . $context->depth . '.id END';
        $sub->select($top);
        // The subquery's parameters carry the same names and values as the outer query's (`boards`), or names of its own.
        // Set by value only: Doctrine infers the type again (an enum becomes its value; a copied type would skip that).
        foreach ($sub->getParameters() as $parameter) {
            $qb->setParameter($parameter->getName(), $parameter->getValue());
        }

        return $qb->andWhere('t.id IN (' . $sub->getDQL() . ')');
    }

    /**
     * Since 3.29.0: the matching tasks under the alias `$t`: the filter's query, or the ids PHP matched (a label filter).
     *
     * @param list<string> $boardIds
     * @param list<string>|null $matchIds
     */
    private function matching(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, ?array $matchIds, string $t): QueryBuilder
    {
        if ($matchIds === null) {
            return $this->base($boardIds, $filter, $now, true, $context, $t);
        }

        return $this->scope($boardIds, $now, $t)->andWhere($t . '.id IN (:hierarchyMatches)')->setParameter('hierarchyMatches', $matchIds);
    }

    /**
     * Since 3.29.0: left-joins `$depth` ancestors of `$from` (`<prefix>1` the parent, `<prefix>2` the grandparent, ...),
     * each only while it is live on the boards of the query: past the first one that is not, all are null. Since 3.30.0
     * the board list is not bound once per level ({@see self::liveUnder()}).
     *
     * @param list<string> $boardIds
     */
    private function ancestors(QueryBuilder $qb, string $from, string $prefix, int $depth, array $boardIds, ?MultiBoardQueryContext $context): void
    {
        $child = $from;
        for ($level = 1; $level <= $depth; ++$level) {
            $qb->leftJoin($child . '.parent', $prefix . $level, 'WITH', $this->liveUnder($prefix . $level, $child, 'crossBoards'));
            $child = $prefix . $level;
        }
        $qb->setParameter('crossBoards', self::crossBoards($boardIds, $context));
    }

    /**
     * Since 3.30.0 (audit ZQP-L3): "the parent `$alias` of the task `$child` is live on the boards of the query" as a join
     * condition, `$child` being a task of those boards. Its board is the child's, or one of the boards of the parameter
     * `$cross`: the boards of the query that hold a parent of a task on another board (computed once per call, see
     * {@see self::crossBoardParents()}), so the board list itself is not bound again for each ancestor level.
     */
    private function liveUnder(string $alias, string $child, string $cross): string
    {
        return '(IDENTITY(' . $alias . '.board) = IDENTITY(' . $child . '.board) OR IDENTITY(' . $alias . '.board) IN (:' . $cross . ')) AND '
            . $alias . '.archivedAt IS NULL AND ' . TrashedRows::live($this->entityManager, $alias);
    }

    /**
     * Since 3.30.0: the boards of the query a parent may be on besides its child's: the context's cross-board parents among
     * them, or (without them) every board of the query, which is the same answer with more parameters.
     *
     * @param list<string> $boardIds
     *
     * @return list<string>
     */
    private static function crossBoards(array $boardIds, ?MultiBoardQueryContext $context): array
    {
        return $context?->crossBoardIds === null ? $boardIds : array_values(array_intersect($context->crossBoardIds, $boardIds));
    }

    /**
     * Since 3.29.0: the live tasks of the boards, no filter.
     *
     * @param list<string> $boardIds
     */
    private function scope(array $boardIds, DateTimeImmutable $now, string $t = 't'): QueryBuilder
    {
        return $this->base($boardIds, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL), $now, true, null, $t);
    }

    /**
     * The filtered tasks of the boards: active tasks of active boards, then each filter as one condition. Since 3.29.0
     * under any task alias `$t` (its board and column are `<t>b` / `<t>c`, `b` / `c` for `t`), so the tree queries can
     * nest it, with the `number` filter and the `<PREFIX>-<n>` search.
     *
     * @param list<string> $boardIds
     */
    private function base(array $boardIds, MultiBoardTaskFilter $filter, DateTimeImmutable $now, bool $withStatus = true, ?MultiBoardQueryContext $context = null, string $t = 't'): QueryBuilder
    {
        $p  = $t === 't' ? '' : $t;
        $b  = $p . 'b';
        $c  = $p . 'c';
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Task::class, $t)
            ->innerJoin($t . '.board', $b)
            ->leftJoin($t . '.column', $c)
            ->where('IDENTITY(' . $t . '.board) IN (:boards)')
            ->andWhere($t . '.archivedAt IS NULL')
            ->andWhere($b . '.archivedAt IS NULL')
            // Since 3.15.0 (spec 274): never a task (nor a board) in the trash.
            ->andWhere(TrashedRows::live($this->entityManager, $t))
            ->andWhere(TrashedRows::live($this->entityManager, $b))
            ->setParameter('boards', $boardIds);

        if ($withStatus && $filter->status === MultiBoardTaskFilter::STATUS_OPEN) {
            $qb->andWhere($t . '.completedAt IS NULL');
        } elseif ($withStatus && $filter->status === MultiBoardTaskFilter::STATUS_DONE) {
            $qb->andWhere($t . '.completedAt IS NOT NULL');
        }
        if ($filter->priority instanceof TaskPriority) {
            $qb->andWhere($t . '.priority = :priority')->setParameter('priority', $filter->priority);
        }
        if ($filter->column !== null) {
            $qb->andWhere('LOWER(' . $c . '.name) = :column')->setParameter('column', mb_strtolower($filter->column));
        }
        if ($filter->number !== null) {
            $qb->andWhere($t . '.number = :number')->setParameter('number', $filter->number);
        }
        if ($filter->assigneeId === MultiBoardTaskFilter::UNASSIGNED) {
            $qb->andWhere($t . '.id NOT IN (SELECT IDENTITY(' . $p . 'na.task) FROM ' . TaskMember::class . ' ' . $p . 'na WHERE ' . $p . 'na.memberRole = :assigneeRole)')
                ->setParameter('assigneeRole', TaskMemberRole::Assignee);
        } elseif ($filter->assigneeId !== null && $this->users instanceof TaskBoardUsers && $this->users->idMode()) {
            // Since 2.15.0 (user_reference: id; audit OC-M2): the tasks whose assignee id is exactly the filter's. Since
            // 2.15.1 (audit OC Low) the candidates stay in SQL and only the tasks matched through a look-alike id alone
            // are dropped (none on PostgreSQL or a NO PAD binary column): no IN list grows with the user's tasks.
            $valid = TaskBoardUserRef::isValid($filter->assigneeId);
            $qb->andWhere($t . '.id IN (SELECT IDENTITY(' . $p . 'am.task) FROM ' . TaskMember::class . ' ' . $p . 'am WHERE ' . $p . 'am.memberRole = :assigneeRole AND ' . $p . 'am.user = :assignee)')
                ->setParameter('assigneeRole', TaskMemberRole::Assignee)
                ->setParameter('assignee', $valid ? $filter->assigneeId : '');
            if ($valid) {
                /** @var list<array{taskId: mixed, ref: mixed}> $rows */
                $rows = $this->entityManager->createQueryBuilder()
                    ->select('IDENTITY(m.task) AS taskId', 'm.user AS ref')
                    ->from(TaskMember::class, 'm')
                    ->where('m.memberRole = :role')
                    ->andWhere('m.user = :id')
                    ->setParameter('role', TaskMemberRole::Assignee)
                    ->setParameter('id', $filter->assigneeId)
                    ->getQuery()
                    ->getArrayResult();
                foreach (array_chunk(TaskBoardUsers::lookAlikeOnlyTasks($rows, [$filter->assigneeId => true]), self::ID_CHUNK) as $index => $chunk) {
                    $qb->andWhere($t . '.id NOT IN (:lookAlikeAssigneeTasks' . $index . ')')->setParameter('lookAlikeAssigneeTasks' . $index, $chunk);
                }
            }
        } elseif ($filter->assigneeId !== null) {
            $qb->andWhere($t . '.id IN (SELECT IDENTITY(' . $p . 'am.task) FROM ' . TaskMember::class . ' ' . $p . 'am WHERE ' . $p . 'am.memberRole = :assigneeRole AND ' . $this->userValue($p . 'am.user') . ' = :assignee)')
                ->setParameter('assigneeRole', TaskMemberRole::Assignee)
                ->setParameter('assignee', $filter->assigneeId);
        }
        if ($filter->dueFrom instanceof DateTimeImmutable) {
            $qb->andWhere($t . '.dueAt >= :dueFrom')->setParameter('dueFrom', $filter->dueFrom, 'datetime_immutable');
        }
        if ($filter->dueTo instanceof DateTimeImmutable) {
            $qb->andWhere($t . '.dueAt < :dueTo')->setParameter('dueTo', $filter->dueTo->add(new DateInterval('P1D')), 'datetime_immutable');
        }
        if ($filter->overdue) {
            $qb->andWhere($t . '.completedAt IS NULL')->andWhere($t . '.dueAt < :overdueNow')->setParameter('overdueNow', $now, 'datetime_immutable');
        }
        if ($filter->search !== null) {
            $like   = 'LOWER(' . $t . ".title) LIKE :search ESCAPE '" . Like::ESCAPE . "'";
            $number = ltrim($filter->search, '#');
            if ($number !== '' && strlen($number) <= MultiBoardTaskFilter::NUMBER_MAX_DIGITS && ctype_digit($number)) {
                $qb->andWhere('(' . $like . ' OR ' . $t . '.number = :searchNumber)')
                    ->setParameter('searchNumber', (int) $number);
            } elseif ($context?->prefixNumber !== null && $context->prefixBoardIds !== []) {
                // Since 3.29.0: `<PREFIX>-<n>` names task n of the boards with that prefix among those of the query (the list
                // matched the prefix in PHP against the boards it loaded; any other prefix leaves the title match only).
                $qb->andWhere('(' . $like . ' OR (' . $t . '.number = :prefixNumber AND IDENTITY(' . $t . '.board) IN (:prefixBoards)))')
                    ->setParameter('prefixNumber', $context->prefixNumber)
                    ->setParameter('prefixBoards', $context->prefixBoardIds);
            } else {
                $qb->andWhere($like);
            }
            $qb->setParameter('search', '%' . Like::literal(mb_strtolower($filter->search)) . '%');
        }

        return $qb;
    }

    /** Since 2.15.0: the DQL of a user field's value (`IDENTITY()` for a relation, the column itself with user_reference: id). */
    private function userValue(string $path): string
    {
        return $this->users instanceof TaskBoardUsers ? $this->users->identity($path) : 'IDENTITY(' . $path . ')';
    }
}
