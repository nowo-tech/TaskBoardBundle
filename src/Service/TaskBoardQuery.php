<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Dto\BoardCriteria;
use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Enum\TaskSort;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Nowo\TaskBoardBundle\View\BoardPage;
use Nowo\TaskBoardBundle\View\BoardView;
use Nowo\TaskBoardBundle\View\TaskPage;
use Nowo\TaskBoardBundle\View\TaskView;
use Nowo\TaskBoardBundle\View\Views;
use Stringable;

use function array_fill_keys;
use function array_filter;
use function array_key_last;
use function array_map;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_scalar;
use function is_string;
use function sprintf;
use function str_starts_with;
use function strcmp;
use function uksort;

/**
 * Since 2.29.0 (DDD-host checklist B7): the bundle's {@see TaskBoardQueryInterface}. Reads only, on the bundle's entity
 * manager; stateless (FrankenPHP worker mode, kernel reset off: nothing is kept between calls, and the entities it loads
 * live in the manager the bundle drops at every unit-of-work boundary).
 */
final readonly class TaskBoardQuery implements TaskBoardQueryInterface
{
    /** Rows per batch of the tag histogram scan. */
    private const BATCH = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUsers $users = new TaskBoardUsers(),
        // Rows per batch of the tag histogram scan (a test sets a small one to cross a batch).
        private int $batchSize = self::BATCH,
    ) {
    }

    public function findBoards(BoardCriteria $criteria): BoardPage
    {
        if ($criteria->tenantKeys === []) {
            return new BoardPage([], 0, $criteria->offset, $criteria->limit);
        }
        /** @var list<TaskBoard> $boards */
        $boards = $this->boardScope($criteria->tenantKeys, $criteria->archived)
            ->select('b')
            ->orderBy('b.name', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->setFirstResult($criteria->offset)
            ->setMaxResults($criteria->limit)
            ->getQuery()
            ->getResult();
        $items = [];
        foreach ($boards as $board) {
            if (ExactKey::oneOf($board->getTenantKey(), $criteria->tenantKeys)) {
                $items[] = Views::board($board);
            }
        }
        /** @var list<array{tenantKey: mixed, n: mixed}> $rows */
        $rows = $this->boardScope($criteria->tenantKeys, $criteria->archived)
            ->select('b.tenantKey AS tenantKey', 'COUNT(b.id) AS n')
            // Per board, not per key: a folding collation would merge ACME's group into acme's.
            ->groupBy('b.id')
            ->addGroupBy('b.tenantKey')
            ->getQuery()
            ->getArrayResult();

        return new BoardPage($items, $this->exactSum($rows, 'tenantKey', $criteria->tenantKeys), $criteria->offset, $criteria->limit);
    }

    public function findBoardById(string $boardId): ?BoardView
    {
        $board = $boardId === '' ? null : $this->entityManager->find(TaskBoard::class, $boardId);

        return $board instanceof TaskBoard && $board->getId() === $boardId && !$board->isTrashed() ? Views::board($board) : null;
    }

    public function countActiveBoards(array $tenantKeys): array
    {
        $keys = $this->keys($tenantKeys, BoardCriteria::MAX_LIMIT);
        if ($keys === []) {
            return [];
        }
        /** @var list<array{tenantKey: mixed, n: mixed}> $rows */
        $rows = $this->boardScope($keys, false)
            ->select('b.tenantKey AS tenantKey', 'COUNT(b.id) AS n')
            // Per board, not per key: a folding collation would merge ACME's group into acme's.
            ->groupBy('b.id')
            ->addGroupBy('b.tenantKey')
            ->getQuery()
            ->getArrayResult();

        return $this->perKey($rows, $keys);
    }

    public function findTasks(TaskCriteria $criteria): TaskPage
    {
        if ($criteria->isEmpty()) {
            return new TaskPage([], 0, $criteria->offset, $criteria->limit);
        }
        // Since 3.16.0 (ZHU-I3): a person filter is a sub-query here, so a task with several sync rows of that person is
        // one row of the page (no DISTINCT: PostgreSQL has no equality for the task's JSON columns).
        // Since 3.34.0: scalars only (no task or board entity hydrated; the description only when asked).
        $builder = $this->selectTaskRows($this->taskScope($criteria, false), $criteria->withDescription);
        match ($criteria->sort) {
            // @igor-ignore - A query builder created in this call; nothing is kept on the service.
            TaskSort::CreatedDesc => $builder->orderBy('t.createdAt', 'DESC')->addOrderBy('t.id', 'DESC'),
            // @igor-ignore - A query builder created in this call; nothing is kept on the service.
            TaskSort::CreatedAsc => $builder->orderBy('t.createdAt', 'ASC')->addOrderBy('t.id', 'ASC'),
            // @igor-ignore - A query builder created in this call; nothing is kept on the service.
            TaskSort::UpdatedDesc => $builder->orderBy('t.updatedAt', 'DESC')->addOrderBy('t.id', 'DESC'),
            // Since 3.21.0: most votes first.
            // @igor-ignore - A query builder created in this call; nothing is kept on the service.
            TaskSort::VotesDesc => $builder->addSelect(TaskVoteManager::countDql() . ' AS HIDDEN voteCount')->orderBy('voteCount', 'DESC')->addOrderBy('t.createdAt', 'DESC')->addOrderBy('t.id', 'DESC'),
            // Tasks without a due date last on every platform.
            // @igor-ignore - A query builder created in this call; nothing is kept on the service.
            TaskSort::DueAsc => $builder->addSelect('CASE WHEN t.dueAt IS NULL THEN 1 ELSE 0 END AS HIDDEN noDue')->orderBy('noDue', 'ASC')->addOrderBy('t.dueAt', 'ASC')->addOrderBy('t.id', 'ASC'),
        };
        // @igor-ignore - A query builder created in this call; nothing is kept on the service.
        $rows  = $this->taskRows($builder->setFirstResult($criteria->offset)->setMaxResults($criteria->limit));
        $items = [];
        // Since 3.16.0 (TB-SYNC-CREATOR): the exact remote creators of the page's tasks, for a `person:<id>` filter.
        $people = $this->isPersonFilter($criteria) ? $this->creatorPeople(array_map(static fn (array $row): string => $row['id'], $rows)) : [];
        foreach ($rows as $row) {
            if ($this->matchesExactly($row, $criteria, $people)) {
                $items[] = Views::taskFromRow($row);
            }
        }

        return new TaskPage($items, $this->countTasks($criteria), $criteria->offset, $criteria->limit);
    }

    public function countTasks(TaskCriteria $criteria): int
    {
        if ($criteria->isEmpty()) {
            return 0;
        }
        $person = $this->isPersonFilter($criteria);
        if ($person && ($criteria->creatorPersonId() === null || $this->entityManager->getMetadataFactory()->isTransient(TaskSyncItem::class))) {
            // Since 3.16.0: a person filter that can match nothing (an empty id, or no sync mapping).
            return 0;
        }
        $byTenant = $criteria->tenantKeys !== [];
        $creator  = $criteria->creatorId !== null ? ($person ? 'IDENTITY(si.creatorPerson)' : $this->users->identity('t.creator')) : null;
        $builder  = $this->taskScope($criteria)
            ->select(($byTenant ? 'b.tenantKey' : 'b.id') . ' AS scopeKey', ($person ? 'COUNT(DISTINCT t.id)' : 'COUNT(t.id)') . ' AS n')
            // Per board, not per key: a folding collation would merge ACME's group into acme's.
            ->groupBy('b.id')
            ->addGroupBy('b.tenantKey');
        if ($creator !== null) {
            // @igor-ignore - A query builder created in this call; nothing is kept on the service.
            $builder->addSelect($creator . ' AS creatorKey')->addGroupBy('creatorKey');
        }
        /** @var list<array{scopeKey: mixed, n: mixed, creatorKey?: mixed}> $rows */
        $rows  = $builder->getQuery()->getArrayResult();
        $total = 0;
        foreach ($rows as $row) {
            if (!ExactKey::oneOf($row['scopeKey'], $byTenant ? $criteria->tenantKeys : $criteria->boardIds)) {
                continue;
            }
            if ($creator !== null && !$this->sameUserId($row['creatorKey'] ?? null, $person ? (string) $criteria->creatorPersonId() : (string) $criteria->creatorId)) {
                continue;
            }
            $total += (int) $row['n'];
        }

        return $total;
    }

    public function findTaskById(string $taskId): ?TaskView
    {
        $task = $taskId === '' ? null : $this->entityManager->find(Task::class, $taskId);

        return $task instanceof Task && $task->getId() === $taskId && !$task->isTrashed() ? Views::task($task) : null;
    }

    public function findTasksByIds(array $taskIds): array
    {
        if (count($taskIds) > TaskCriteria::MAX_LIMIT) {
            throw new InvalidArgumentException(sprintf('TaskBoard: at most %d task ids per call.', TaskCriteria::MAX_LIMIT));
        }
        $ids = array_values(array_filter($taskIds, static fn (string $id): bool => $id !== ''));
        if ($ids === []) {
            return [];
        }
        // Since 3.34.0: scalars only (no task or board entity hydrated).
        $builder = $this->entityManager->createQueryBuilder()
            ->from(Task::class, 't')
            ->join('t.board', 'b')
            ->where('t.id IN (:ids)')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('ids', $ids);
        $byId = [];
        foreach ($this->taskRows($this->selectTaskRows($builder, true)) as $row) {
            $byId[$row['id']] = $row;
        }
        $views = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $views[] = Views::taskFromRow($byId[$id]);
            }
        }

        return $views;
    }

    public function countOpenTasks(array $tenantKeys): array
    {
        $keys = $this->keys($tenantKeys, TaskCriteria::MAX_LIMIT);
        if ($keys === []) {
            return [];
        }
        /** @var list<array{tenantKey: mixed, n: mixed}> $rows */
        $rows = $this->boardScope($keys, false)
            ->join(Task::class, 't', 'WITH', 't.board = b')
            ->select('b.tenantKey AS tenantKey', 'COUNT(t.id) AS n')
            ->andWhere('t.completedAt IS NULL')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            // Per board, not per key: a folding collation would merge ACME's group into acme's.
            ->groupBy('b.id')
            ->addGroupBy('b.tenantKey')
            ->getQuery()
            ->getArrayResult();

        return $this->perKey($rows, $keys);
    }

    public function tagCounts(array $tenantKeys, bool $openOnly = true): array
    {
        $keys = $this->keys($tenantKeys, TaskCriteria::MAX_LIMIT);
        if ($keys === []) {
            return [];
        }
        $counts = [];
        $after  = null;
        do {
            // Keyset batches by task id: memory stays bounded whatever the number of tasks.
            $builder = $this->boardScope($keys, false)
                ->join(Task::class, 't', 'WITH', 't.board = b')
                ->select('t.id AS id', 't.tags AS tags', 'b.tenantKey AS tenantKey')
                ->andWhere('t.archivedAt IS NULL')
                ->andWhere(TrashedRows::live($this->entityManager, 't'))
                ->orderBy('t.id', 'ASC')
                ->setMaxResults($this->batchSize);
            if ($openOnly) {
                $builder->andWhere('t.completedAt IS NULL');
            }
            if ($after !== null) {
                // @igor-ignore - A query builder created in this call; nothing is kept on the service.
                $builder->andWhere('t.id > :after')->setParameter('after', $after);
            }
            /** @var list<array{id: mixed, tags: mixed, tenantKey: mixed}> $rows */
            $rows = $builder->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                if (!ExactKey::oneOf($row['tenantKey'], $keys) || !is_array($row['tags'])) {
                    continue;
                }
                $seen = [];
                foreach ($row['tags'] as $tag) {
                    if (is_string($tag) && $tag !== '' && !isset($seen[$tag])) {
                        $seen[$tag]   = true;
                        $counts[$tag] = ($counts[$tag] ?? 0) + 1;
                    }
                }
            }
            $last  = $rows === [] ? null : $rows[array_key_last($rows)]['id'];
            $after = is_scalar($last) ? (string) $last : null;
        } while (count($rows) === $this->batchSize);

        uksort($counts, static fn (string $a, string $b): int => [$counts[$b], $a] <=> [$counts[$a], $b] ?: strcmp($a, $b));

        return $counts;
    }

    /**
     * Boards of these tenants (candidates: PHP keeps the exact keys), active (false), archived (true) or both (null).
     *
     * @param list<string> $keys
     */
    private function boardScope(array $keys, ?bool $archived): QueryBuilder
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->from(TaskBoard::class, 'b')
            ->where('b.tenantKey IN (:keys)')
            // Since 3.15.0 (spec 274): never a board in the trash.
            ->andWhere(TrashedRows::live($this->entityManager, 'b'))
            ->setParameter('keys', $keys);
        if ($archived === false) {
            $builder->andWhere('b.archivedAt IS NULL');
        } elseif ($archived === true) {
            $builder->andWhere('b.archivedAt IS NOT NULL');
        }

        return $builder;
    }

    /**
     * @param bool $joinPerson since 3.16.0: a person filter joins the sync rows (the count groups by their creator), or
     *                         reads them in a sub-query (one row per task, for a page)
     */
    private function taskScope(TaskCriteria $criteria, bool $joinPerson = true): QueryBuilder
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->from(Task::class, 't')
            ->join('t.board', 'b');
        if ($criteria->tenantKeys !== []) {
            $builder->where('b.tenantKey IN (:keys)')->setParameter('keys', $criteria->tenantKeys);
        } else {
            $builder->where('b.id IN (:boards)')->setParameter('boards', $criteria->boardIds);
        }
        // Since 3.15.0 (spec 274): never a task in the trash (a board in the trash has all its tasks there too).
        $builder->andWhere(TrashedRows::live($this->entityManager, 't'));
        if ($criteria->completed !== null) {
            $builder->andWhere($criteria->completed ? 't.completedAt IS NOT NULL' : 't.completedAt IS NULL');
        }
        if ($criteria->archived !== null) {
            $builder->andWhere($criteria->archived ? 't.archivedAt IS NOT NULL' : 't.archivedAt IS NULL');
        }
        if ($criteria->dueFrom instanceof DateTimeImmutable || $criteria->dueTo instanceof DateTimeImmutable) {
            $builder->andWhere('t.dueAt IS NOT NULL');
        }
        if ($criteria->dueFrom instanceof DateTimeImmutable) {
            $builder->andWhere('t.dueAt >= :dueFrom')->setParameter('dueFrom', $criteria->dueFrom, 'datetime_immutable');
        }
        if ($criteria->dueTo instanceof DateTimeImmutable) {
            $builder->andWhere('t.dueAt <= :dueTo')->setParameter('dueTo', $criteria->dueTo, 'datetime_immutable');
        }
        if ($criteria->columnId !== null) {
            $builder->andWhere('IDENTITY(t.column) = :column')->setParameter('column', $criteria->columnId);
        }
        if ($this->isPersonFilter($criteria)) {
            // Since 3.16.0 (TB-SYNC-CREATOR): an imported task whose remote creator is that person; nothing without sync
            // (the sync rows are not mapped) or for an empty id.
            $personId = $criteria->creatorPersonId();
            if ($personId === null || $this->entityManager->getMetadataFactory()->isTransient(TaskSyncItem::class)) {
                $builder->andWhere('1 = 0');
            } elseif ($joinPerson) {
                $builder->join(TaskSyncItem::class, 'si', 'WITH', 'si.task = t')
                    ->andWhere('IDENTITY(si.creatorPerson) = :creatorPerson')->setParameter('creatorPerson', $personId);
            } else {
                $builder->andWhere('t.id IN (SELECT IDENTITY(sp.task) FROM ' . TaskSyncItem::class . ' sp WHERE IDENTITY(sp.creatorPerson) = :creatorPerson)')
                    ->setParameter('creatorPerson', $personId);
            }
        } elseif ($criteria->creatorId !== null) {
            $builder->andWhere($this->users->identity('t.creator') . ' = :creator')->setParameter('creator', $criteria->creatorId);
        }
        if ($criteria->topLevelOnly) {
            $builder->andWhere('t.parent IS NULL');
        }

        return $builder;
    }

    /**
     * Since 3.34.0: the scalar columns of a {@see TaskView} (Views::taskFromRow()), the description only when asked.
     */
    private function selectTaskRows(QueryBuilder $builder, bool $withDescription): QueryBuilder
    {
        $builder->select(
            't.id AS id',
            'b.id AS boardId',
            'b.tenantKey AS tenantKey',
            't.title AS title',
            't.number AS number',
            'IDENTITY(t.column) AS columnId',
            'IDENTITY(t.parent) AS parentId',
            $this->users->identity('t.creator') . ' AS creatorId',
            't.priority AS priority',
            't.estimatedMinutes AS estimatedMinutes',
            't.color AS color',
            't.tags AS tags',
            't.startAt AS startAt',
            't.dueAt AS dueAt',
            't.completedAt AS completedAt',
            't.archivedAt AS archivedAt',
            't.totalTimeSeconds AS totalTimeSeconds',
            't.revision AS revision',
            't.createdAt AS createdAt',
            't.updatedAt AS updatedAt',
        );
        if ($withDescription) {
            $builder->addSelect('t.description AS description');
        }

        return $builder;
    }

    /**
     * Since 3.34.0: the rows of a {@see self::selectTaskRows()} query, the creator id as {@see ActorId::of()} reads it
     * from the user: in entity mode the foreign key goes through the type of the user's id (an int, a Symfony `Uuid`, ...)
     * and is then turned into a string; in id mode the column holds a {@see TaskBoardUserRef}.
     *
     * @return list<array{id: string, boardId: string, tenantKey: ?string, title: string, description?: ?string, number: ?int, columnId: ?string, parentId: ?string, creatorId: ?string, priority: TaskPriority, estimatedMinutes: ?int, color: ?string, tags: array<array-key, string>, startAt: ?DateTimeImmutable, dueAt: ?DateTimeImmutable, completedAt: ?DateTimeImmutable, archivedAt: ?DateTimeImmutable, totalTimeSeconds: int, revision: int, createdAt: DateTimeImmutable, updatedAt: DateTimeImmutable}>
     */
    private function taskRows(QueryBuilder $builder): array
    {
        /** @var list<array{id: string, boardId: string, tenantKey: ?string, title: string, description?: ?string, number: ?int, columnId: ?string, parentId: ?string, creatorId: mixed, priority: TaskPriority, estimatedMinutes: ?int, color: ?string, tags: array<array-key, string>, startAt: ?DateTimeImmutable, dueAt: ?DateTimeImmutable, completedAt: ?DateTimeImmutable, archivedAt: ?DateTimeImmutable, totalTimeSeconds: int, revision: int, createdAt: DateTimeImmutable, updatedAt: DateTimeImmutable}> $rows */
        $rows = $builder->getQuery()->getArrayResult();
        if ($rows === []) {
            return [];
        }
        $type     = $this->creatorIdType();
        $platform = $this->entityManager->getConnection()->getDatabasePlatform();
        foreach ($rows as $i => $row) {
            $id                    = $type instanceof Type && $row['creatorId'] !== null ? $type->convertToPHPValue($row['creatorId'], $platform) : $row['creatorId'];
            $id                    = is_int($id) || $id instanceof Stringable ? (string) $id : $id;
            $rows[$i]['creatorId'] = is_string($id) && $id !== '' ? $id : null;
        }

        return $rows;
    }

    /** Since 3.34.0: the Doctrine type of the user's id in entity mode (null in id mode or without a single typed id). */
    private function creatorIdType(): ?Type
    {
        if ($this->users->idMode()) {
            return null;
        }
        $users = $this->entityManager->getClassMetadata($this->entityManager->getClassMetadata(Task::class)->getAssociationTargetClass('creator'));
        $ids   = $users->getIdentifierFieldNames();
        $type  = count($ids) === 1 ? $users->getTypeOfField($ids[0]) : null;

        return $type === null ? null : Type::getType($type);
    }

    /**
     * The PHP side of the exact match of a task row (the database may fold the keys it compared).
     *
     * @param array{id: string, boardId: string, tenantKey: ?string, creatorId: ?string} $row
     * @param array<string, list<string>> $people since 3.16.0: the remote creator ids of each task, for a person filter
     */
    private function matchesExactly(array $row, TaskCriteria $criteria, array $people = []): bool
    {
        if ($criteria->tenantKeys !== [] ? !ExactKey::oneOf($row['tenantKey'], $criteria->tenantKeys) : !ExactKey::oneOf($row['boardId'], $criteria->boardIds)) {
            return false;
        }
        if ($this->isPersonFilter($criteria)) {
            return in_array($criteria->creatorPersonId(), $people[$row['id']] ?? [], true);
        }

        return $criteria->creatorId === null || $row['creatorId'] === $criteria->creatorId;
    }

    /** Since 3.16.0 (TB-SYNC-CREATOR): the creator filter names a provider person (`person:<id>`). */
    private function isPersonFilter(TaskCriteria $criteria): bool
    {
        return $criteria->creatorId !== null && str_starts_with($criteria->creatorId, TaskCriteria::PERSON_PREFIX);
    }

    /**
     * Since 3.16.0: the remote creator ids of the tasks `$taskIds` (task id => person ids of its sync items), in one
     * query. Since 3.34.0 it takes the ids.
     *
     * @param list<string> $taskIds
     *
     * @return array<string, list<string>>
     */
    private function creatorPeople(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }
        /** @var list<array{task: mixed, person: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(si.task) AS task', 'IDENTITY(si.creatorPerson) AS person')
            ->from(TaskSyncItem::class, 'si')
            ->where('si.task IN (:tasks)')->andWhere('si.creatorPerson IS NOT NULL')
            ->setParameter('tasks', $taskIds)
            ->getQuery()->getArrayResult();
        $people = [];
        foreach ($rows as $row) {
            if (is_scalar($row['task']) && is_scalar($row['person'])) {
                $people[(string) $row['task']][] = (string) $row['person'];
            }
        }

        return $people;
    }

    private function sameUserId(mixed $stored, string $id): bool
    {
        $stored = $stored instanceof TaskBoardUserRef ? $stored->id : $stored;

        return is_scalar($stored) && (string) $stored === $id;
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private function keys(array $keys, int $max): array
    {
        if (count($keys) > $max) {
            throw new InvalidArgumentException(sprintf('TaskBoard: at most %d tenant keys per call.', $max));
        }

        return BoardCriteria::forTenants($keys)->tenantKeys;
    }

    /**
     * @param list<array{tenantKey: mixed, n: mixed}> $rows
     * @param list<string> $keys
     *
     * @return array<string, int>
     */
    private function perKey(array $rows, array $keys): array
    {
        $counts = array_fill_keys($keys, 0);
        foreach ($rows as $row) {
            $key = $row['tenantKey'];
            if (is_string($key) && ExactKey::oneOf($key, $keys)) {
                $counts[$key] += (int) $row['n'];
            }
        }

        return $counts;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $keys
     */
    private function exactSum(array $rows, string $column, array $keys): int
    {
        $total = 0;
        foreach ($rows as $row) {
            if (ExactKey::oneOf($row[$column] ?? null, $keys)) {
                $total += (int) ($row['n'] ?? 0);
            }
        }

        return $total;
    }
}
