<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Support\TaskDeviation;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the minutes logged on many tasks at once, the same number as
 * {@see Task::getLoggedMinutes()} (TimeTrack seconds plus the manual entries, a voided entry counting 0), without walking
 * each task's `timeEntries`. Used by the List, the Gantt and the task page's subtask sum ({@see TaskDeviation}).
 * Default: {@see DoctrineTaskTimeTotals}.
 */
interface TaskTimeTotalsInterface
{
    /**
     * @param iterable<Task> $tasks
     *
     * @return array<string, int> task id => logged minutes (every given task, 0 when nothing is logged)
     */
    public function loggedMinutes(iterable $tasks): array;
}
