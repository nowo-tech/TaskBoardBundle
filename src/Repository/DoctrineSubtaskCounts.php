<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\SubtaskCountMap;
use Nowo\TaskBoardBundle\Support\SubtaskProgress;
use Nowo\TaskBoardBundle\Trash\TrashedRows;

use function array_chunk;
use function array_unique;
use function array_values;
use function is_scalar;
use function sprintf;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): the default {@see SubtaskCountsInterface} — one recursive CTE (native SQL through
 * DBAL) per 500 ids. `WITH RECURSIVE` runs on MySQL >= 8.0, MariaDB >= 10.2.2, PostgreSQL and SQLite >= 3.8.3. Table and
 * column names come from the mapping (a host naming strategy keeps working); the trash condition only when `trashed_at`
 * is mapped. The depth bound (a literal) stays under MySQL's `cte_max_recursion_depth` and ends a parent cycle in corrupt
 * data. Plain SELECTs, no lock; it keeps nothing between calls (worker safe).
 */
final readonly class DoctrineSubtaskCounts implements SubtaskCountsInterface
{
    public const MAX_DEPTH = 64;

    /** Ids per query (the SQLite parameter limit), as the repository's other id lists. */
    public const ID_CHUNK = 500;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function countsFor(TaskBoard $board, array $taskIds): SubtaskCountMap
    {
        $map = new SubtaskCountMap();
        $ids = array_values(array_unique($taskIds));
        if ($ids === []) {
            return $map;
        }

        $sql        = $this->sql();
        $connection = $this->entityManager->getConnection();
        foreach (array_chunk($ids, self::ID_CHUNK) as $chunk) {
            $counts = [];
            foreach ($connection->fetchAllAssociative($sql, ['ids' => $chunk, 'board' => $board->getId()], ['ids' => ArrayParameterType::STRING]) as $row) {
                $root = $row['root_id'] ?? null;
                if (is_scalar($root)) {
                    $counts[(string) $root] = new SubtaskProgress((int) ($row['done'] ?? 0), (int) ($row['total'] ?? 0));
                }
            }
            $map = $map->merge(new SubtaskCountMap($counts));
        }

        return $map;
    }

    private function sql(): string
    {
        $meta      = $this->entityManager->getClassMetadata(Task::class);
        $platform  = $this->entityManager->getConnection()->getDatabasePlatform();
        $quotes    = $this->entityManager->getConfiguration()->getQuoteStrategy();
        $table     = $quotes->getTableName($meta, $platform);
        $id        = $quotes->getColumnName('id', $meta, $platform);
        $parent    = $meta->getSingleAssociationJoinColumnName('parent');
        $boardCol  = $meta->getSingleAssociationJoinColumnName('board');
        $archived  = $quotes->getColumnName('archivedAt', $meta, $platform);
        $completed = $quotes->getColumnName('completedAt', $meta, $platform);
        $live      = TrashedRows::mapped($this->entityManager) ? sprintf(' AND c.%s IS NULL', $quotes->getColumnName('trashedAt', $meta, $platform)) : '';

        return sprintf(
            'WITH RECURSIVE nowo_tb_tree (root_id, id, done, depth) AS ('
            . 'SELECT c.%2$s, c.%1$s, CASE WHEN c.%5$s IS NULL THEN 0 ELSE 1 END, 1 FROM %6$s c'
            . ' WHERE c.%2$s IN (:ids) AND c.%3$s = :board AND c.%4$s IS NULL%7$s'
            . ' UNION ALL '
            . 'SELECT nowo_tb_tree.root_id, c.%1$s, CASE WHEN c.%5$s IS NULL THEN 0 ELSE 1 END, nowo_tb_tree.depth + 1 FROM nowo_tb_tree'
            . ' INNER JOIN %6$s c ON c.%2$s = nowo_tb_tree.id'
            . ' WHERE c.%3$s = :board AND c.%4$s IS NULL%7$s AND nowo_tb_tree.depth < %8$d'
            . ') SELECT root_id, SUM(done) AS done, COUNT(*) AS total FROM nowo_tb_tree GROUP BY root_id',
            $id,
            $parent,
            $boardCol,
            $archived,
            $completed,
            $table,
            $live,
            self::MAX_DEPTH,
        );
    }
}
