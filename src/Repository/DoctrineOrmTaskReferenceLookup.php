<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;

use function array_chunk;
use function array_unique;
use function array_values;

/**
 * Since 3.34.1: one query per {@see ExactKey::CHUNK} ids; none without ids.
 */
final readonly class DoctrineOrmTaskReferenceLookup implements TaskReferenceLookupInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUsers $users = new TaskBoardUsers(),
    ) {
    }

    public function load(array $ids): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($ids)), ExactKey::CHUNK) as $chunk) {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('t', 'b', 'm')
                ->from(Task::class, 't')
                ->join('t.board', 'b')
                ->leftJoin('t.members', 'm');
            $this->users->eager($builder, 'm.user', 'mu');
            $this->users->eager($builder, 't.creator', 'tc');
            $this->users->eager($builder, 'b.creator', 'bc');
            /** @var list<Task> $tasks */
            $tasks = $builder->where('t.id IN (:ids)')->setParameter('ids', $chunk)->getQuery()->getResult();
            foreach ($tasks as $task) {
                $found[$task->getId()] = $task;
            }
        }

        return $found;
    }
}
