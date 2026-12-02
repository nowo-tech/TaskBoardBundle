<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Move;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructurer;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use SortDirection;

use function array_unique;
use function array_values;
use function count;
use function sort;

/**
 * Since 3.15.0 (audit ZHJ-L3): inside a move's transaction, before any task row, the write lock of every board the move
 * touches (sources and target), ordered by id — the order the trash, a restore and a purge take (board row first). A
 * board another request moved to the trash (or deleted) meanwhile makes the move stale instead of landing live tasks on
 * it. Stateless (FrankenPHP worker mode).
 *
 * @internal for {@see TaskMover} and {@see TaskBoardRestructurer}
 */
final class MoveBoardLock
{
    /**
     * @param list<string> $boardIds
     *
     * @return bool false when one of the boards is gone or in the trash
     */
    public static function lockLive(EntityManagerInterface $entityManager, array $boardIds): bool
    {
        $ids = array_values(array_unique($boardIds));
        sort($ids);

        $locked = $entityManager->createQueryBuilder()
            ->select('b.id')
            ->from(TaskBoard::class, 'b')
            ->where('b.id IN (:ids)')
            ->andWhere(TrashedRows::live($entityManager, 'b'))
            ->setParameter('ids', $ids)
            ->orderBy('b.id', SortDirection::Ascending)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getSingleColumnResult();

        return count($locked) === count($ids);
    }
}
