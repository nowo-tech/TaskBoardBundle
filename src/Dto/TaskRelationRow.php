<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskDependency;

/**
 * Since 3.34.1: one row of a task's Dependencies section: the dependency, the task at its other end and the relation as
 * the shown task reads it (`task_board.dependency.relation.*`).
 */
final readonly class TaskRelationRow
{
    public function __construct(
        public TaskDependency $dependency,
        public Task $other,
        public string $relation,
    ) {
    }
}
