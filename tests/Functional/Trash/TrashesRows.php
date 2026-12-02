<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;

use function bin2hex;
use function random_bytes;

/**
 * Since 3.15.0 (spec 274): puts rows in the trash as the trash service leaves them (a set-based UPDATE of `trashedAt` and
 * `trashBatchId`), without the service, then refreshes the instances the manager holds.
 *
 * @property EntityManagerInterface $em
 */
trait TrashesRows
{
    /** The trash columns are mapped only with `trash.enabled`. */
    protected static function trashColumns(): bool
    {
        return true;
    }

    protected function trashTask(Task $task): void
    {
        $this->trashed(Task::class, 't.id = :id', $task->getId());
    }

    /** The board and every one of its tasks (as the trash does for a board). */
    protected function trashBoard(TaskBoard $board): void
    {
        $this->trashed(TaskBoard::class, 't.id = :id', $board->getId());
        $this->trashed(Task::class, 'IDENTITY(t.board) = :id', $board->getId());
    }

    /**
     * @param class-string $class
     */
    private function trashed(string $class, string $where, string $id): void
    {
        $this->em->createQuery('UPDATE ' . $class . ' t SET t.trashedAt = :at, t.trashBatchId = :batch WHERE ' . $where . ' AND t.trashedAt IS NULL')
            ->setParameter('at', new DateTimeImmutable('2026-12-01 10:00:00'), 'datetime_immutable')
            ->setParameter('batch', bin2hex(random_bytes(16)))
            ->setParameter('id', $id)
            ->execute();
        foreach ($this->em->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $row) {
            $this->em->refresh($row);
        }
    }
}
