<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Security;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon 2026-12-29): an optional host hook (`security.access_batch`, a service id)
 * that decides the access to many tasks of one board at once, where a page would otherwise dispatch one
 * TASK_ACCESS_CHECK per task: the task menus of the List and the board (edit), the parent picker (edit), and (view) the
 * dependency picker, the other tasks a task page names (the previous / next and subtask steps, the subtasks and their
 * counters, the relations and the activity) and those of a page of the Task API (parents, subtasks, dependencies).
 *
 * The answer is final for the ids it is asked about: return exactly the tasks {@see TaskBoardResourceAccessChecker}
 * would allow with your TASK_ACCESS_CHECK / BOARD_ACCESS_CHECK listeners (deny by default: an id left out is refused).
 * The ids are tasks of `$board`, which the user may view (the hook is not asked about any other board); at most 500 per
 * call. Keep nothing between calls that
 * outlives the request (FrankenPHP worker mode); a per-request memo must be dropped after a write and on a new token,
 * and must not keep what it reads while a transaction is open (it may be rolled back).
 * Without the hook every task goes through its events (the board's own verdict is kept for the request:
 * {@see TaskBoardAccessVerdicts}).
 *
 * @see TaskBoardEvents::TASK_ACCESS_CHECK
 */
interface TaskBoardAccessBatchInterface
{
    /**
     * Of `$taskIds`, the ids `$user` may view, in any order.
     *
     * @param list<string> $taskIds
     *
     * @return list<string>
     */
    public function canViewMany(object $user, TaskBoard $board, array $taskIds): array;

    /**
     * Of `$taskIds`, the ids `$user` may edit, in any order.
     *
     * @param list<string> $taskIds
     *
     * @return list<string>
     */
    public function canEditMany(object $user, TaskBoard $board, array $taskIds): array;
}
