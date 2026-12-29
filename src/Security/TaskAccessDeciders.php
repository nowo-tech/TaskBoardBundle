<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Security;

use Closure;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\View\BoardCardView;

use function array_chunk;
use function array_keys;
use function array_map;
use function array_values;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the view / edit decisions of the tasks of one page of a board. With the host's
 * {@see TaskBoardAccessBatchInterface} the page's tasks are decided in one call per 500 (its answer is final for them);
 * a task outside them, or without the hook, is decided by {@see TaskBoardResourceAccessChecker} as before. Build the
 * closures per page; they hold nothing beyond it.
 */
final readonly class TaskAccessDeciders
{
    /** Ids per call of the hook. */
    public const ID_CHUNK = 500;

    public function __construct(
        private TaskBoardResourceAccessChecker $access,
        private ?TaskBoardAccessBatchInterface $batch = null,
    ) {
    }

    /**
     * @param iterable<BoardCardView|Task> $tasks the page's tasks of `$board`
     *
     * @return Closure(BoardCardView|Task): bool
     */
    public function edit(object $user, TaskBoard $board, iterable $tasks): Closure
    {
        $fallback = $this->access->taskEditDecider($user, $board);
        $decided  = $this->decided($tasks, fn (array $ids): array => $this->batch?->canEditMany($user, $board, $ids) ?? []);

        return static fn (Task|BoardCardView $task): bool => $decided[$task->getId()] ?? $fallback($task);
    }

    /**
     * @param iterable<BoardCardView|Task> $tasks the page's tasks of `$board`
     *
     * @return Closure(BoardCardView|Task): bool
     */
    public function view(object $user, TaskBoard $board, iterable $tasks): Closure
    {
        $decided = $this->decided($tasks, fn (array $ids): array => $this->batch?->canViewMany($user, $board, $ids) ?? []);

        return fn (Task|BoardCardView $task): bool => $decided[$task->getId()] ?? $this->access->canViewTask($user, $task);
    }

    /**
     * @param iterable<BoardCardView|Task> $tasks
     * @param Closure(list<string>): list<string> $allowed
     *
     * @return array<string, bool> task id => decision ([] without the hook)
     */
    private function decided(iterable $tasks, Closure $allowed): array
    {
        if (!$this->batch instanceof TaskBoardAccessBatchInterface) {
            return [];
        }
        $ids = [];
        foreach ($tasks as $task) {
            $ids[$task->getId()] = false;
        }
        foreach (array_chunk(array_keys($ids), self::ID_CHUNK) as $chunk) {
            foreach ($allowed(array_values(array_map(strval(...), $chunk))) as $id) {
                if (isset($ids[$id])) {
                    $ids[$id] = true;
                }
            }
        }

        return $ids;
    }
}
