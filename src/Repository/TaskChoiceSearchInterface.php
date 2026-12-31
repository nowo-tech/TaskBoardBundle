<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the tasks the remote pickers of a board offer (the parent of a new task, the other
 * task of a dependency), searched on demand instead of a `<select>` of every task of the board. Default:
 * {@see DoctrineTaskChoiceSearch}. The caller applies the access rules (view or edit) to what it gets and asks for the next
 * matches (`$offset`) until it has enough: answer fewer than `$limit` only when there are no more, in the same order for
 * every offset. A host's own {@see TaskRepositoryInterface} that implements this interface is used instead of the default.
 */
interface TaskChoiceSearchInterface
{
    /**
     * The board's active tasks (completed ones too) whose title contains `$term` (case-insensitive, `%` and `_` literal) or,
     * with `$number`, whose number is `$number` (that task first); in position order (then creation, then id),
     * at most `$limit` after the first `$offset`, without the ids of `$exclude`. An empty term (and no number) matches every task.
     *
     * @param list<string> $exclude
     *
     * @return list<Task>
     */
    public function search(TaskBoard $board, string $term, ?int $number, int $limit, array $exclude = [], int $offset = 0): array;

    /**
     * The board's active tasks whose title is `$title` (whole; letter case as the database folds it), in the order of
     * {@see self::search()}, at most `$limit` after the first `$offset` — the answer of a picker submitted without JavaScript
     * (the typed text).
     *
     * @return list<Task>
     */
    public function findByTitle(TaskBoard $board, string $title, int $limit, int $offset = 0): array;
}
