<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use SortDirection;

use function array_keys;
use function is_scalar;
use function max;
use function sprintf;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the default {@see TaskPageTreeInterface}. {@see self::familyOf()} reads the ids with
 * one recursive CTE (native SQL through DBAL; `WITH RECURSIVE` on MySQL >= 8.0, MariaDB >= 10.2.2, PostgreSQL and SQLite
 * >= 3.8.3; names from the mapping, the trash condition only when `trashed_at` is mapped; the depth bound ends a parent
 * cycle in corrupt data), then hydrates them with their members in two DQL queries. {@see self::orderRows()} is one
 * scalar DQL query. Plain SELECTs, no lock; it keeps nothing between calls (worker safe).
 */
final readonly class DoctrineTaskPageTree implements TaskPageTreeInterface
{
    public const MAX_DEPTH = DoctrineSubtaskCounts::MAX_DEPTH;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUsers $users = new TaskBoardUsers(),
    ) {
    }

    public function familyOf(Task $task): array
    {
        $parent = $task->getParent();
        $ids    = [$task->getId() => true];
        if ($parent instanceof Task) {
            $ids[$parent->getId()] = true;
        }
        $rows = $this->entityManager->getConnection()->fetchFirstColumn($this->sql($parent instanceof Task), [
            'task'  => $task->getId(),
            'board' => $task->getBoard()->getId(),
        ] + ($parent instanceof Task ? ['parent' => $parent->getId()] : []));
        foreach ($rows as $id) {
            if (is_scalar($id)) {
                $ids[(string) $id] = true;
            }
        }

        /** @var list<Task> $family */
        $family = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Task::class, 't')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', array_keys($ids))
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
        // The members and their users of the family in one query (the subtask tree shows the assignees).
        $builder = $this->entityManager->createQueryBuilder()
            ->select('t', 'taskMember')
            ->from(Task::class, 't')
            ->leftJoin('t.members', 'taskMember');
        $this->users->eager($builder, 'taskMember.user', 'memberUser');
        $builder->where('t IN (:tasks)')->setParameter('tasks', $family)->getQuery()->getResult();

        // The parent and the task were read by id: an archived or trashed parent is left out, the task never.
        $kept = [];
        foreach ($family as $member) {
            if ($member === $task || (!$member->isArchived() && !$member->isTrashed())) {
                $kept[] = $member;
            }
        }

        return $kept;
    }

    public function orderRows(TaskBoard $board, int $limit): array
    {
        /** @var list<array{id: mixed, columnId: mixed, parentId: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('t.id AS id', 'IDENTITY(t.column) AS columnId', 'IDENTITY(t.parent) AS parentId')
            ->from(Task::class, 't')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board->getId())
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getArrayResult();

        $order = [];
        foreach ($rows as $row) {
            if (is_scalar($row['id'])) {
                $order[] = [
                    'id'     => (string) $row['id'],
                    'column' => is_scalar($row['columnId']) ? (string) $row['columnId'] : null,
                    'parent' => is_scalar($row['parentId']) ? (string) $row['parentId'] : null,
                ];
            }
        }

        return $order;
    }

    /** The ids of the task's live descendants (any depth) and, with `$siblings`, of its parent's live subtasks. */
    private function sql(bool $siblings): string
    {
        $meta     = $this->entityManager->getClassMetadata(Task::class);
        $platform = $this->entityManager->getConnection()->getDatabasePlatform();
        $quotes   = $this->entityManager->getConfiguration()->getQuoteStrategy();
        $table    = $quotes->getTableName($meta, $platform);
        $id       = $quotes->getColumnName('id', $meta, $platform);
        $parent   = $meta->getSingleAssociationJoinColumnName('parent');
        $boardCol = $meta->getSingleAssociationJoinColumnName('board');
        $archived = $quotes->getColumnName('archivedAt', $meta, $platform);
        $live     = TrashedRows::mapped($this->entityManager) ? sprintf(' AND c.%s IS NULL', $quotes->getColumnName('trashedAt', $meta, $platform)) : '';

        return sprintf(
            'WITH RECURSIVE nowo_tb_family (id, depth) AS ('
            . 'SELECT c.%1$s, 1 FROM %5$s c WHERE c.%2$s = :task AND c.%3$s = :board AND c.%4$s IS NULL%6$s'
            . ' UNION ALL '
            . 'SELECT c.%1$s, nowo_tb_family.depth + 1 FROM nowo_tb_family INNER JOIN %5$s c ON c.%2$s = nowo_tb_family.id'
            . ' WHERE c.%3$s = :board AND c.%4$s IS NULL%6$s AND nowo_tb_family.depth < %7$d'
            . ') SELECT id FROM nowo_tb_family%8$s',
            $id,
            $parent,
            $boardCol,
            $archived,
            $table,
            $live,
            self::MAX_DEPTH,
            $siblings ? sprintf(' UNION SELECT c.%1$s FROM %2$s c WHERE c.%3$s = :parent AND c.%4$s = :board AND c.%5$s IS NULL%6$s', $id, $table, $parent, $boardCol, $archived, $live) : '',
        );
    }
}
