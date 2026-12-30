<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the outgoing dependencies of many tasks in one query, for the Gantt's links
 * ({@see TaskGanttBuilder}) instead of one lazy `outgoingDependencies` load per task. A dependency whose target is in the
 * trash is left out. Implemented by {@see DoctrineOrmTaskDependencyRepository}.
 */
interface TaskDependencyLinksInterface
{
    /**
     * @param list<string> $sourceTaskIds
     *
     * @return list<array{source: string, target: string, type: TaskDependencyType}> in a fixed order (the same ids and data give the same list)
     */
    public function outgoingOf(array $sourceTaskIds): array;
}
