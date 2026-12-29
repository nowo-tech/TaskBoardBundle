<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\SubtaskCountMap;
use Nowo\TaskBoardBundle\Support\TaskTree;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): done / total of the live descendants on the same board (any depth; a walk stops at
 * an archived or trashed descendant) of the given tasks — {@see TaskTree::progress()}
 * without loading a subtask. Default: {@see DoctrineSubtaskCounts}.
 */
interface SubtaskCountsInterface
{
    /** @param list<string> $taskIds */
    public function countsFor(TaskBoard $board, array $taskIds): SubtaskCountMap;
}
