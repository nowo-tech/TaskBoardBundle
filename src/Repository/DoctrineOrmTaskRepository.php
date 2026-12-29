<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Dto\BoardCardCursor;
use Nowo\TaskBoardBundle\Dto\BoardCardScope;
use Nowo\TaskBoardBundle\Dto\TaskCalendarFilter;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TeamMember;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Member\MemberCard;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\Support\Like;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Nowo\TaskBoardBundle\View\BoardCardMemberView;
use Nowo\TaskBoardBundle\View\BoardCardView;
use SortDirection;
use Stringable;

use function array_chunk;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_object;
use function is_string;
use function max;
use function mb_strtolower;
use function uksort;

final readonly class DoctrineOrmTaskRepository implements TaskRepositoryInterface, BoundedTaskRepositoryInterface, BoardCardRepositoryInterface, ArchiveAwareTaskRepositoryInterface, TaskCalendarRepositoryInterface, ReloadableTaskRepositoryInterface
{
    /** Since 1.23: ids per query of {@see self::findImportedByExternalIds()}. */
    private const ID_CHUNK = 500;

    /** Collections of the task page => the to-one relation of each element fetched with it. */
    private const DETAIL_RELATIONS = [
        'members'              => 'user',
        'links'                => null,
        'documents'            => null,
        'outgoingDependencies' => 'targetTask',
        'incomingDependencies' => 'sourceTask',
        'changeHistory'        => 'user',
        'timeEntries'          => 'user',
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?ManagerRegistry $managerRegistry = null,
        // Since 2.15.0 (database.user_reference).
        private ?TaskBoardUsers $users = null,
    ) {
    }

    public function save(Task $task): void
    {
        $this->entityManager->persist($task);
        RecoveringFlusher::flush($this->entityManager, $this->managerRegistry);
    }

    public function reload(Task $task): ?Task
    {
        if ($this->entityManager->isOpen() && $this->entityManager->contains($task)) {
            $this->entityManager->refresh($task);

            return $task;
        }

        return $this->entityManager->isOpen() ? $this->entityManager->find(Task::class, $task->getId()) : null;
    }

    public function findById(string $id): ?Task
    {
        $task = $this->entityManager->find(Task::class, $id);

        // Since 3.15.0 (spec 274): a task in the trash is not found.
        // Since 3.15.0: a task in the trash, or of a board in the trash (audit ZHF-L-1), is not found.
        return $task instanceof Task && !$task->isTrashed() && !$task->getBoard()->isTrashed() ? $task : null;
    }

    public function findByBoard(TaskBoard $board, bool $includeCompleted = false): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board)
            // Since 3.20.0: a stable order among tasks that share a position (subtasks and checklist items in the UI).
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending);

        if (!$includeCompleted) {
            $qb->andWhere('t.completedAt IS NULL');
        }

        /** @var list<Task> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    public function findByBoardWithin(TaskBoard $board, bool $includeCompleted, int $limit): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board)
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->setMaxResults(max(1, $limit));

        if (!$includeCompleted) {
            $qb->andWhere('t.completedAt IS NULL');
        }

        /** @var list<Task> $result */
        $result = $qb->getQuery()->getResult();
        if ($result !== []) {
            // Members and their users of the loaded tasks in one query (the cards show the assignees).
            $builder = $this->entityManager->createQueryBuilder()
                ->select('t', 'taskMember')
                ->from(Task::class, 't')
                ->leftJoin('t.members', 'taskMember');
            ($this->users ?? new TaskBoardUsers())->eager($builder, 'taskMember.user', 'memberUser');
            $builder->where('t IN (:tasks)')
                ->setParameter('tasks', $result)
                ->getQuery()
                ->getResult();
        }

        return $result;
    }

    public function countByBoard(TaskBoard $board, bool $includeCompleted = false): int
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board);

        if (!$includeCompleted) {
            $qb->andWhere('t.completedAt IS NULL');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function findForDetail(string $id): ?Task
    {
        $task = $this->entityManager->createQueryBuilder()
            ->select('t', 'board', 'col', 'parent')
            ->from(Task::class, 't')
            ->innerJoin('t.board', 'board')
            ->leftJoin('t.column', 'col')
            ->leftJoin('t.parent', 'parent')
            ->where('t.id = :id')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
        if (!$task instanceof Task) {
            return null;
        }

        // One query per collection (no cartesian product): each one fills the collection of the same managed task.
        foreach (self::DETAIL_RELATIONS as $relation => $nested) {
            $qb = $this->entityManager->createQueryBuilder()
                ->select('t', 'rel')
                ->from(Task::class, 't')
                ->leftJoin('t.' . $relation, 'rel')
                ->where('t = :task')
                ->setParameter('task', $task);
            // Since 2.15.0: no user to join with user_reference: id (the rows keep the id).
            if ($nested !== null && !($nested === 'user' && $this->users instanceof TaskBoardUsers && $this->users->idMode())) {
                $qb->addSelect('nested')->leftJoin('rel.' . $nested, 'nested');
            }

            $qb->getQuery()->getResult();
        }

        return $task;
    }

    public function findTrackableForUser(string $userId, ?string $search, int $limit, int $offset): array
    {
        // Since 1.25: the joins only select ids (a subquery), so no DISTINCT runs over the task row: PostgreSQL has no
        // equality operator for its json columns (tags), and `SELECT DISTINCT t` failed there.
        $ids = $this->entityManager->createQueryBuilder()
            ->select('t2.id')
            ->from(Task::class, 't2')
            ->leftJoin('t2.members', 'taskMember', 'WITH', 'taskMember.memberRole = :assigneeRole')
            ->leftJoin('t2.board', 'board')
            ->leftJoin('board.team', 'team')
            ->leftJoin(TeamMember::class, 'tm', 'WITH', 'tm.team = team');
        $qb = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->andWhere('t.completedAt IS NULL')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->orderBy('t.createdAt', SortDirection::Descending)
            ->setMaxResults(max(1, $limit))
            ->setFirstResult(max(0, $offset));
        if ($this->users instanceof TaskBoardUsers && $this->users->idMode()) {
            // Since 2.15.0 (database.user_reference: id; audit OC-M2): the candidates the database finds through the id
            // columns, kept only when a member's id is exactly the user's (a collation may fold case, accents or
            // trailing spaces), then the tasks of those ids.
            if (!TaskBoardUserRef::isValid($userId)) {
                return [];
            }
            /** @var list<array{id: string, assignee: mixed, teamMember: mixed}> $rows */
            $rows = $ids->select('t2.id AS id', 'taskMember.user AS assignee', 'tm.user AS teamMember')
                ->where('taskMember.user = :userId OR tm.user = :userId')
                ->setParameter('assigneeRole', TaskMemberRole::Assignee)
                ->setParameter('userId', $userId)
                ->getQuery()
                ->getArrayResult();
            $exact = [];
            foreach ($rows as $row) {
                if (TaskBoardUsers::same(is_object($row['assignee']) ? $row['assignee'] : null, $userId) || TaskBoardUsers::same(is_object($row['teamMember']) ? $row['teamMember'] : null, $userId)) {
                    $exact[$row['id']] = true;
                }
            }
            if ($exact === []) {
                return [];
            }
            $qb->andWhere('t.id IN (:exact)')->setParameter('exact', array_keys($exact));
        } else {
            $ids->leftJoin('taskMember.user', 'assignee')
                ->leftJoin('tm.user', 'tmUser')
                ->where('assignee.id = :userId OR tmUser.id = :userId');
            $qb->andWhere('t.id IN (' . $ids->getDQL() . ')')
                ->setParameter('assigneeRole', TaskMemberRole::Assignee)
                ->setParameter('userId', $userId);
        }

        if ($search !== null && $search !== '') {
            // Since 1.25 (audit FP-I12): `%`, `_` and `!` in the search match literally (ESCAPE '!').
            $qb->andWhere("LOWER(t.title) LIKE :search ESCAPE '!'")
                ->setParameter('search', '%' . Like::literal(mb_strtolower($search)) . '%');
        }

        /** @var list<Task> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    public function findByHostObject(string $objectType, string $objectId): array
    {
        /** @var list<Task> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            // Since 1.25: a subquery instead of `SELECT DISTINCT t` (PostgreSQL cannot compare the json columns).
            ->where('t.id IN (SELECT IDENTITY(link.task) FROM ' . TaskLink::class . ' link WHERE link.linkType = :linkType AND link.objectType = :objectType AND link.objectId = :objectId)')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('linkType', TaskLinkType::HostObject)
            ->setParameter('objectType', $objectType)
            ->setParameter('objectId', $objectId)
            ->orderBy('t.createdAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findByBoardIncludingArchived(TaskBoard $board): array
    {
        /** @var list<Task> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            // Since 3.15.0 (audit ZHF-L-3): a task in the trash is not matched — a re-import creates the row again.
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board)
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findArchivedByBoard(TaskBoard $board, int $limit): array
    {
        /** @var list<Task> $result */
        $result = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NOT NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board)
            ->orderBy('t.archivedAt', SortDirection::Descending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findImportedByExternalIds(TaskBoard $board, string $scope, array $externalIds): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($externalIds)), self::ID_CHUNK) as $chunk) {
            /** @var list<TaskLink> $links */
            $links = $this->entityManager->createQueryBuilder()
                ->select('l', 't')
                ->from(TaskLink::class, 'l')
                ->innerJoin('l.task', 't')
                ->where('t.board = :board')
                ->andWhere('l.importSource = :scope')
                ->andWhere('l.externalId IN (:ids)')
                ->setParameter('board', $board)
                ->setParameter('scope', $scope)
                ->setParameter('ids', $chunk)
                ->orderBy('l.createdAt', SortDirection::Ascending)
                ->getQuery()
                ->getResult();
            foreach ($links as $link) {
                // Since 2.15.1 (REQ-SEC-006): the database may fold the id and the scope; only exact rows count.
                if ($link->getImportSource() === $scope && ExactKey::oneOf($link->getExternalId(), $chunk)) {
                    $found[(string) $link->getExternalId()] ??= [$link->getTask(), $link];
                }
            }
        }

        return $found;
    }

    public function findForCalendar(TaskBoard $board, DateTimeImmutable $from, DateTimeImmutable $to, TaskCalendarFilter $filter, int $limit): array
    {
        $qb = $this->inRange($this->calendarQuery($board, $filter), $from, $to)
            ->select('t', 'col', 'COALESCE(t.startAt, t.dueAt) AS HIDDEN firstDay')
            ->leftJoin('t.column', 'col')
            ->orderBy('firstDay', SortDirection::Ascending)
            ->addOrderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->setMaxResults(max(1, $limit));

        if ($filter->tag !== null) {
            $ids = $this->idsWithTag($this->inRange($this->calendarQuery($board, $filter), $from, $to), $filter->tag);
            if ($ids === []) {
                return [];
            }
            // @igor-ignore - A query builder made for this call, not a shared service.
            $qb->andWhere('t.id IN (:taggedIds)')->setParameter('taggedIds', $ids);
        }

        /** @var list<Task> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    public function countForCalendar(TaskBoard $board, DateTimeImmutable $from, DateTimeImmutable $to, TaskCalendarFilter $filter): int
    {
        return $this->countOf($this->inRange($this->calendarQuery($board, $filter), $from, $to), $filter);
    }

    public function countUndated(TaskBoard $board, TaskCalendarFilter $filter): int
    {
        return $this->countOf($this->calendarQuery($board, $filter)->andWhere('t.startAt IS NULL')->andWhere('t.dueAt IS NULL'), $filter);
    }

    public function findCalendarAssignees(TaskBoard $board): array
    {
        $idMode  = $this->users instanceof TaskBoardUsers && $this->users->idMode();
        $builder = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(TaskMember::class, 'm')
            ->innerJoin('m.task', 't');
        if (!$idMode) {
            $builder->addSelect('u')->innerJoin('m.user', 'u');
        }
        /** @var list<TaskMember> $members */
        $members = $builder
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->andWhere('m.memberRole = :role')
            ->setParameter('board', $board)
            ->setParameter('role', TaskMemberRole::Assignee)
            ->getQuery()
            ->getResult();

        $people = [];
        foreach ($members as $member) {
            $user = $member->getUser();
            // Since 2.15.0 (user_reference: id): the reference's id, and the host user for the label.
            $id = $idMode ? ActorId::of($user) : $this->entityManager->getUnitOfWork()->getSingleIdentifierValue($user);
            if ($id !== null) {
                $people[(string) $id] = $idMode && $this->users instanceof TaskBoardUsers ? ($this->users->resolve($user) ?? $user) : $user;
            }
        }

        // Since 2.14.1 (audit NN-I2): a deterministic order, by label then id (the database order of the join differs
        // between MySQL, PostgreSQL and SQLite, and from one schema to the next).
        uksort($people, static fn (int|string $a, int|string $b): int => [UserLabel::of($people[$a]), (string) $a] <=> [UserLabel::of($people[$b]), (string) $b]);

        return $people;
    }

    private function calendarQuery(TaskBoard $board, TaskCalendarFilter $filter): QueryBuilder
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board);

        if (!$filter->completed) {
            $qb->andWhere('t.completedAt IS NULL');
        }
        if (!$filter->subtasks) {
            $qb->andWhere('t.parent IS NULL');
        }
        if ($filter->priority instanceof TaskPriority) {
            $qb->andWhere('t.priority = :priority')->setParameter('priority', $filter->priority);
        }
        if ($filter->columnId !== null) {
            $qb->andWhere('IDENTITY(t.column) = :columnId')->setParameter('columnId', $filter->columnId);
        }
        if ($filter->assignee !== null) {
            $qb->andWhere('t.id IN (SELECT IDENTITY(am.task) FROM ' . TaskMember::class . ' am WHERE am.memberRole = :assigneeRole AND ' . $this->userValue('am.user') . ' = :assignee)')
                ->setParameter('assigneeRole', TaskMemberRole::Assignee)
                ->setParameter('assignee', $filter->assignee);
        }

        return $qb;
    }

    /** Tasks with a date overlapping the days from `$from` up to, not including, `$to`. */
    private function inRange(QueryBuilder $qb, DateTimeImmutable $from, DateTimeImmutable $to): QueryBuilder
    {
        return $qb
            ->andWhere('t.startAt IS NOT NULL OR t.dueAt IS NOT NULL')
            ->andWhere('COALESCE(t.startAt, t.dueAt) < :calendarTo')
            ->andWhere('COALESCE(t.dueAt, t.startAt) >= :calendarFrom')
            ->setParameter('calendarFrom', $from, 'datetime_immutable')
            ->setParameter('calendarTo', $to, 'datetime_immutable');
    }

    private function countOf(QueryBuilder $qb, TaskCalendarFilter $filter): int
    {
        if ($filter->tag !== null) {
            return count($this->idsWithTag($qb, $filter->tag));
        }

        return (int) $qb->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * The ids of the matching tasks with a tag. Tags are a JSON column, which no portable query can search, so they are compared
     * here; the query reads two columns of tasks the date range already bounds.
     *
     * @return list<string>
     */
    private function idsWithTag(QueryBuilder $qb, string $tag): array
    {
        $wanted = mb_strtolower($tag);
        $ids    = [];
        /** @var list<array{id: string, tags: mixed}> $rows */
        $rows = $qb->select('t.id', 't.tags')->getQuery()->getArrayResult();
        foreach ($rows as $row) {
            $tags = is_array($row['tags']) ? array_map(static fn (mixed $value): string => mb_strtolower((string) $value), $row['tags']) : [];
            if (in_array($wanted, $tags, true)) {
                $ids[] = $row['id'];
            }
        }

        return $ids;
    }

    public function findBoardCards(TaskBoard $board, BoardCardScope $scope, int $limit): array
    {
        return $this->cardsOf($board, $this->cardQuery($board, $scope)->setMaxResults(max(1, $limit)));
    }

    public function findFirstCardsPerColumn(TaskBoard $board, BoardCardScope $scope, int $perColumn): array
    {
        $cards = [];
        foreach ($board->getColumns() as $column) {
            foreach ($this->cardRows($board, $this->cardQuery($board, $scope)->andWhere('t.column = :column')->setParameter('column', $column->getId())->setMaxResults(max(1, $perColumn))) as $card) {
                $cards[] = $card;
            }
        }

        return $this->withMemberRows($cards);
    }

    public function findColumnCards(TaskBoard $board, BoardColumn $column, BoardCardScope $scope, ?BoardCardCursor $after, int $limit): array
    {
        $qb = $this->cardQuery($board, $scope)
            ->andWhere('t.column = :column')
            ->setParameter('column', $column->getId())
            ->setMaxResults(max(1, $limit));

        return $this->cardsOf($board, $after instanceof BoardCardCursor ? $this->afterCursor($qb, $after) : $qb);
    }

    /** Keyset, no OFFSET: the cards whose (position, createdAt, id) come after the cursor's. */
    private function afterCursor(QueryBuilder $qb, BoardCardCursor $after): QueryBuilder
    {
        return $qb->andWhere('t.position > :afterPosition OR (t.position = :afterPosition AND t.createdAt > :afterCreated) OR (t.position = :afterPosition AND t.createdAt = :afterCreated AND t.id > :afterId)')
            ->setParameter('afterPosition', $after->position)
            ->setParameter('afterCreated', $after->createdAt, 'datetime_immutable')
            ->setParameter('afterId', $after->id);
    }

    public function countCardsByColumn(TaskBoard $board, BoardCardScope $scope): array
    {
        /** @var list<array{columnId: mixed, cards: mixed}> $rows */
        $rows = $this->cardQuery($board, $scope)
            ->select('IDENTITY(t.column) AS columnId', 'COUNT(t.id) AS cards')
            ->resetDQLPart('orderBy')
            ->groupBy('t.column')
            ->getQuery()
            ->getArrayResult();
        $counts = [];
        foreach ($rows as $row) {
            if (is_string($row['columnId']) || is_int($row['columnId'])) {
                $counts[(string) $row['columnId']] = (int) $row['cards'];
            }
        }

        return $counts;
    }

    /**
     * Since 3.34.0: the card predicate — live tasks of the board in a column; with `topLevelOnly`, only those whose parent
     * the board does not show (none, on another board, archived or in the trash). The OR is PostgreSQL's anti-join guard
     * (as the multi-board query).
     */
    private function cardQuery(TaskBoard $board, BoardCardScope $scope): QueryBuilder
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select(
                't.id AS id',
                't.title AS title',
                'IDENTITY(t.column) AS columnId',
                'IDENTITY(t.parent) AS parentId',
                't.position AS position',
                't.createdAt AS createdAt',
                't.updatedAt AS updatedAt',
                't.completedAt AS completedAt',
                't.archivedAt AS archivedAt',
                't.priority AS priority',
                't.color AS color',
                't.startAt AS startAt',
                't.dueAt AS dueAt',
                't.estimatedMinutes AS estimatedMinutes',
                't.tags AS tags',
                't.number AS number',
                $this->userValue('t.creator') . ' AS creatorId',
                't.creatorName AS creatorName',
            )
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.column IS NOT NULL')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board->getId())
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending);
        if ($scope->topLevelOnly) {
            $qb->leftJoin('t.parent', 'p', 'WITH', 'p.board = t.board AND p.archivedAt IS NULL AND ' . TrashedRows::live($this->entityManager, 'p'))
                ->andWhere('t.parent IS NULL OR p.id IS NULL');
        }
        if (!$scope->includeCompleted) {
            $qb->andWhere('t.completedAt IS NULL');
        }

        return $qb;
    }

    /**
     * @return list<BoardCardView>
     */
    private function cardsOf(TaskBoard $board, QueryBuilder $qb): array
    {
        return $this->withMemberRows($this->cardRows($board, $qb));
    }

    /**
     * The cards of the rows (array hydration; no entity), the column taken from the board already loaded.
     *
     * @return list<BoardCardView>
     */
    private function cardRows(TaskBoard $board, QueryBuilder $qb): array
    {
        $columns = [];
        foreach ($board->getColumns() as $column) {
            $columns[$column->getId()] = $column;
        }
        /** @var list<array{id: string, title: string, columnId: mixed, parentId: mixed, position: int, createdAt: DateTimeImmutable, updatedAt: DateTimeImmutable, completedAt: ?DateTimeImmutable, archivedAt: ?DateTimeImmutable, priority: TaskPriority, color: ?string, startAt: ?DateTimeImmutable, dueAt: ?DateTimeImmutable, estimatedMinutes: ?int, tags: mixed, number: ?int, creatorId: mixed, creatorName: ?string}> $rows */
        $rows  = $qb->getQuery()->getArrayResult();
        $cards = [];
        foreach ($rows as $row) {
            $columnId = $this->idOf($row['columnId']);
            $cards[]  = new BoardCardView(
                id: $row['id'],
                board: $board,
                title: $row['title'],
                column: $columnId === null ? null : ($columns[$columnId] ?? null),
                parentId: $this->idOf($row['parentId']),
                position: (int) $row['position'],
                createdAt: $row['createdAt'],
                updatedAt: $row['updatedAt'],
                completedAt: $row['completedAt'],
                archivedAt: $row['archivedAt'],
                priority: $row['priority'],
                color: $row['color'],
                startAt: $row['startAt'],
                dueAt: $row['dueAt'],
                estimatedMinutes: $row['estimatedMinutes'],
                tags: is_array($row['tags']) ? array_values(array_map(static fn (mixed $tag): string => (string) $tag, $row['tags'])) : [],
                number: $row['number'],
                creatorId: $this->userIdOf($row['creatorId'], 'creator'),
                creatorName: $row['creatorName'],
            );
        }

        return $cards;
    }

    /**
     * The member rows of the cards: one scalar query per 500 cards, no join to the user table (the caller adds the
     * people's labels through the member card directory; here each row holds a neutral {@see MemberCard}).
     *
     * @param list<BoardCardView> $cards
     *
     * @return list<BoardCardView>
     */
    private function withMemberRows(array $cards): array
    {
        if ($cards === []) {
            return [];
        }
        $members = [];
        foreach (array_chunk(array_map(static fn (BoardCardView $card): string => $card->id, $cards), self::ID_CHUNK) as $chunk) {
            /** @var list<array{id: string, taskId: mixed, userId: mixed, role: TaskMemberRole}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('m.id AS id', 'IDENTITY(m.task) AS taskId', $this->userValue('m.user') . ' AS userId', 'm.memberRole AS role')
                ->from(TaskMember::class, 'm')
                ->where('m.task IN (:ids)')
                ->setParameter('ids', $chunk)
                // No ORDER BY: the members in the order the database gives them, as the entity path's collection.
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as $row) {
                $taskId = $this->idOf($row['taskId']);
                $userId = $this->userIdOf($row['userId'], 'user', TaskMember::class);
                if ($taskId !== null && $userId !== null) {
                    $members[$taskId][] = new BoardCardMemberView($row['id'], $taskId, $userId, $row['role'], new MemberCard($userId, ''));
                }
            }
        }

        return array_map(static fn (BoardCardView $card): BoardCardView => isset($members[$card->id]) ? $card->withMembers($members[$card->id]) : $card, $cards);
    }

    private function idOf(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    /**
     * A user value read as a scalar: the reference object of `user_reference: id`, else the foreign key converted through
     * the Doctrine type of the user's id (a binary uuid gives the same string as the entity's getId()).
     *
     * @param class-string $class
     */
    private function userIdOf(mixed $value, string $association, string $class = Task::class): ?string
    {
        if ($value === null) {
            return null;
        }
        // An object (the reference of `user_reference: id`, converted by its Doctrine type), or the id-mode string as is.
        if (is_object($value) || ($this->users instanceof TaskBoardUsers && $this->users->idMode())) {
            return is_object($value) ? ActorId::of($value) : (is_string($value) && $value !== '' ? $value : null);
        }
        $users = $this->entityManager->getClassMetadata($this->entityManager->getClassMetadata($class)->getAssociationTargetClass($association));
        $ids   = $users->getIdentifierFieldNames();
        $type  = count($ids) === 1 ? $users->getTypeOfField($ids[0]) : null;
        $id    = $type === null ? $value : Type::getType($type)->convertToPHPValue($value, $this->entityManager->getConnection()->getDatabasePlatform());
        $id    = is_int($id) || $id instanceof Stringable ? (string) $id : $id;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** Since 2.15.0: the DQL of a user field's value (`IDENTITY()` for a relation, the column itself with user_reference: id). */
    private function userValue(string $path): string
    {
        return $this->users instanceof TaskBoardUsers ? $this->users->identity($path) : 'IDENTITY(' . $path . ')';
    }
}
