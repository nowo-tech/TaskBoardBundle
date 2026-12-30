<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Closure;
use Nowo\TaskBoardBundle\Dto\TaskNavigation;
use Nowo\TaskBoardBundle\Dto\TaskPosition;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;

use function array_filter;
use function array_search;
use function array_values;
use function count;
use function in_array;
use function is_int;

/**
 * Since 1.20: the previous / next task of a task page, computed from the board's tasks already loaded (one query).
 *
 * The board order is the one the board draws: its columns by position, then each column's cards by position (only
 * top-level cards with `board.top_level_only`); tasks without a column are not on the board. The list order is the
 * list view's: the same column groups with every task (subtasks too), then the tasks without a column. A subtask also
 * steps through its parent's subtasks, and a task with subtasks opens its first one.
 */
final class TaskNavigator
{
    /**
     * @param list<Task> $boardTasks every task of the board, by position (TaskRepositoryInterface::findByBoard)
     * @param Closure(Task): bool|null $visible since 3.34.1: the tasks the person may read. The others are stepped over
     *                                          and not counted; under a parent they may not read there are no subtask steps
     */
    public static function navigate(Task $task, array $boardTasks, TaskTree $tree, ?string $order = null, bool $topLevelOnly = false, ?Closure $visible = null): TaskNavigation
    {
        $order    = $order === TaskNavigation::ORDER_LIST ? TaskNavigation::ORDER_LIST : TaskNavigation::ORDER_BOARD;
        $parent   = $task->getParent();
        $siblings = $parent instanceof Task && (!$visible instanceof Closure || $visible($parent)) ? self::position($task, self::shown($task, $tree->childrenOf($parent), $visible), false) : null;
        $children = self::shown($task, $tree->childrenOf($task), $visible);

        return new TaskNavigation(
            $order,
            self::position($task, self::shown($task, self::sequence($task, $boardTasks, $tree, $order, $topLevelOnly), $visible), true),
            $siblings,
            $siblings instanceof TaskPosition ? $parent : null,
            $children[0] ?? null,
        );
    }

    /**
     * The tasks of the view in the order it shows them.
     *
     * @param list<Task> $boardTasks
     *
     * @return list<Task>
     */
    public static function sequence(Task $task, array $boardTasks, TaskTree $tree, string $order, bool $topLevelOnly = false): array
    {
        $roots    = $tree->roots();
        $sequence = [];
        foreach ($task->getBoard()->getColumns() as $column) {
            foreach ($boardTasks as $candidate) {
                if ($candidate->getColumn()?->getId() !== $column->getId()) {
                    continue;
                }

                if ($order === TaskNavigation::ORDER_BOARD && $topLevelOnly && !in_array($candidate, $roots, true)) {
                    continue;
                }

                $sequence[] = $candidate;
            }
        }

        if ($order === TaskNavigation::ORDER_LIST) {
            foreach ($boardTasks as $candidate) {
                if ($candidate->getColumn() === null) {
                    $sequence[] = $candidate;
                }
            }
        }

        return $sequence;
    }

    /**
     * The task itself and the tasks `$visible` accepts.
     *
     * @param list<Task> $tasks
     * @param Closure(Task): bool|null $visible
     *
     * @return list<Task>
     */
    private static function shown(Task $task, array $tasks, ?Closure $visible): array
    {
        return $visible instanceof Closure ? array_values(array_filter($tasks, static fn (Task $other): bool => $other === $task || $visible($other))) : $tasks;
    }

    /**
     * @param list<Task> $sequence
     * @param bool $withColumn the position names the task's column ("3/14 · In progress")
     */
    private static function position(Task $task, array $sequence, bool $withColumn): ?TaskPosition
    {
        $index = array_search($task, $sequence, true);
        if (!is_int($index)) {
            return null;
        }

        return new TaskPosition(
            $index + 1,
            count($sequence),
            $sequence[$index - 1] ?? null,
            $sequence[$index + 1] ?? null,
            $withColumn ? $task->getColumn()?->getName() : null,
        );
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): {@see self::navigate()} from the board's order as scalar rows
     * ({@see TaskPageTreeInterface::orderRows()}) and the task's family ({@see TaskPageTreeInterface::familyOf()}) instead
     * of every task of the board: the same sequence (the columns by position, each column's tasks in order — only the
     * top-level ones in the board order with `$topLevelOnly`, a task whose parent is not among the rows counting as
     * top-level — then, in the list order, the tasks without a column). Only the two neighbours are loaded, by `$find`.
     *
     * @param list<array{id: string, column: string|null, parent: string|null}> $rows
     * @param Closure(string): ?Task $find
     * @param Closure(string|Task): bool|null $visible the tasks the person may read, as in {@see self::navigate()}
     */
    public static function navigateRows(Task $task, array $rows, TaskTree $tree, Closure $find, ?string $order = null, bool $topLevelOnly = false, ?Closure $visible = null): TaskNavigation
    {
        $order    = $order === TaskNavigation::ORDER_LIST ? TaskNavigation::ORDER_LIST : TaskNavigation::ORDER_BOARD;
        $parent   = $task->getParent();
        $siblings = $parent instanceof Task && (!$visible instanceof Closure || $visible($parent)) ? self::position($task, self::shown($task, $tree->childrenOf($parent), $visible), false) : null;
        $children = self::shown($task, $tree->childrenOf($task), $visible);

        $present = [];
        foreach ($rows as $row) {
            $present[$row['id']] = true;
        }
        $sequence = [];
        foreach ($task->getBoard()->getColumns() as $column) {
            foreach ($rows as $row) {
                $root = $row['parent'] === null || !isset($present[$row['parent']]);
                if ($row['column'] === $column->getId() && ($order === TaskNavigation::ORDER_LIST || !$topLevelOnly || $root)) {
                    $sequence[] = $row['id'];
                }
            }
        }
        if ($order === TaskNavigation::ORDER_LIST) {
            foreach ($rows as $row) {
                if ($row['column'] === null) {
                    $sequence[] = $row['id'];
                }
            }
        }

        if ($visible instanceof Closure) {
            $sequence = array_values(array_filter($sequence, static fn (string $id): bool => $id === $task->getId() || $visible($id)));
        }

        $index    = array_search($task->getId(), $sequence, true);
        $position = is_int($index) ? new TaskPosition(
            $index + 1,
            count($sequence),
            isset($sequence[$index - 1]) ? $find($sequence[$index - 1]) : null,
            isset($sequence[$index + 1]) ? $find($sequence[$index + 1]) : null,
            $task->getColumn()?->getName(),
        ) : null;

        return new TaskNavigation(
            $order,
            $position,
            $siblings,
            $siblings instanceof TaskPosition ? $parent : null,
            $children[0] ?? null,
        );
    }
}
