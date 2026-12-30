<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the tasks the remote pickers of a board offer (the parent of a new task, the other
 * task of a dependency), searched on demand instead of a `<select>` of every task of the board. Default:
 * {@see DoctrineTaskChoiceSearch}. The caller applies the access rules (view or edit) to what it gets.
 */
interface TaskChoiceSearchInterface
{
    /**
     * The board's active tasks (completed ones too) whose title contains `$term` (case-insensitive, `%` and `_` literal) or,
     * with `$number`, whose number is `$number` (that task first); in position order (then creation, then id), at most `$limit`, without the
     * ids of `$exclude`. An empty term (and no number) matches every task.
     *
     * @param list<string> $exclude
     *
     * @return list<Task>
     */
    public function search(TaskBoard $board, string $term, ?int $number, int $limit, array $exclude = []): array;

    /**
     * The board's active tasks whose title is `$title` (case-insensitive, whole), at most `$limit` — the answer of a picker
     * submitted without JavaScript (the typed text).
     *
     * @return list<Task>
     */
    public function findByTitle(TaskBoard $board, string $title, int $limit): array;
}
