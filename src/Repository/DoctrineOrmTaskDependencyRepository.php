<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use SortDirection;

use function array_chunk;
use function array_unique;
use function array_values;
use function is_scalar;

final readonly class DoctrineOrmTaskDependencyRepository implements TaskDependencyRepositoryInterface, TaskDependentsLookupInterface, TaskDependencyLinksInterface
{
    /** Since 3.35.0: source ids per query of {@see self::outgoingOf()} (the SQLite parameter limit). */
    public const ID_CHUNK = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Expose the manager for future persistence methods (keeps DI wiring valid).
     */
    public function getEntityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    /**
     * Since 2.16.0 (spec 234): one query by the task's id; only tasks of the task's tenant (compared byte for byte in
     * PHP, REQ-SEC-006), so a relation that crossed tenants never answers.
     */
    public function dependentsOf(Task $task): array
    {
        /** @var list<TaskDependency> $dependencies */
        $dependencies = $this->entityManager->createQueryBuilder()
            ->select('d', 's', 't', 'sb', 'tb')
            ->from(TaskDependency::class, 'd')
            ->join('d.sourceTask', 's')
            ->join('d.targetTask', 't')
            ->join('s.board', 'sb')
            ->join('t.board', 'tb')
            ->where('(d.targetTask = :task AND d.dependencyType = :blockedBy) OR (d.sourceTask = :task AND d.dependencyType = :blocks)')
            ->setParameter('task', $task->getId())
            ->setParameter('blockedBy', TaskDependencyType::BlockedBy)
            ->setParameter('blocks', TaskDependencyType::Blocks)
            ->getQuery()
            ->getResult();

        $tenant     = $task->getBoard()->getTenantKey();
        $dependents = [];
        foreach ($dependencies as $dependency) {
            $other = $dependency->getTargetTask()->getId() === $task->getId() ? $dependency->getSourceTask() : $dependency->getTargetTask();
            // Since 3.15.0 (spec 274): a dependent in the trash is not listed.
            if ($other->getId() !== $task->getId() && !$other->isTrashed() && $other->getBoard()->getTenantKey() === $tenant) {
                $dependents[$other->getId()] = $other;
            }
        }

        return array_values($dependents);
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): plain SELECTs of three scalars per 500 source ids (no task is hydrated), the target
     * joined for its trash state; in the order of the dependencies' ids within each 500.
     */
    public function outgoingOf(array $sourceTaskIds): array
    {
        $links = [];
        foreach (array_chunk(array_values(array_unique($sourceTaskIds)), self::ID_CHUNK) as $chunk) {
            /** @var list<array{source: mixed, target: mixed, type: mixed}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(d.sourceTask) AS source', 'IDENTITY(d.targetTask) AS target', 'd.dependencyType AS type')
                ->from(TaskDependency::class, 'd')
                ->join('d.targetTask', 't')
                ->where('d.sourceTask IN (:ids)')
                ->andWhere(TrashedRows::live($this->entityManager, 't'))
                ->setParameter('ids', $chunk)
                // Audit ZRZ-I5: a fixed order (the page draws the same links in the same order).
                ->orderBy('d.id', SortDirection::Ascending)
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as $row) {
                $type = $row['type'] instanceof TaskDependencyType ? $row['type'] : (is_scalar($row['type']) ? TaskDependencyType::tryFrom((string) $row['type']) : null);
                if ($type instanceof TaskDependencyType && is_scalar($row['source']) && is_scalar($row['target'])) {
                    $links[] = ['source' => (string) $row['source'], 'target' => (string) $row['target'], 'type' => $type];
                }
            }
        }

        return $links;
    }
}
