<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\TaskNavigator;
use Nowo\TaskBoardBundle\Support\TaskTree;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): what the task page and panel need of the board, without loading every task of it.
 * Default: {@see DoctrineTaskPageTree}. A host's own {@see TaskRepositoryInterface} that implements this interface is used
 * instead; one that does not keeps the 3.34 queries (every task of the board, through the repository).
 */
interface TaskPageTreeInterface
{
    /**
     * The opened task's family as entities, with their members and the members' users: the task, its parent and the
     * parent's subtasks (the siblings), and the task's live descendants at any depth (a walk stops at an archived or
     * trashed task, as {@see TaskTree} over the board's active tasks did). Archived and trashed tasks are left out, except
     * the task itself. In position order (then creation, then id), each task once.
     *
     * @return list<Task>
     */
    public function familyOf(Task $task): array;

    /**
     * The board's active tasks (completed too) as scalar rows, in position order (then creation, then id) — the input of
     * {@see TaskNavigator::navigateRows()}; no task is hydrated. At most `$limit` rows.
     *
     * @return list<array{id: string, column: string|null, parent: string|null}>
     */
    public function orderRows(TaskBoard $board, int $limit): array;
}
