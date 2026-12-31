<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Security;

use Closure;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\View\BoardCardView;

use function array_chunk;
use function array_fill_keys;
use function array_keys;
use function array_map;
use function array_values;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the view / edit decisions of the tasks of one page of a board. With the host's
 * {@see TaskBoardAccessBatchInterface} the page's tasks are decided in one call per 500 (its answer is final for them),
 * on a board the user may view; a task outside them, on any other board or without the hook, is decided by
 * {@see TaskBoardResourceAccessChecker} as before, the board's own decision taken once. Build the closures per page; they
 * hold nothing beyond it.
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

    /** Whether the host decides many tasks at once (`security.access_batch`). */
    public function hasHook(): bool
    {
        return $this->batch instanceof TaskBoardAccessBatchInterface;
    }

    /**
     * @param iterable<BoardCardView|Task> $tasks the page's tasks of `$board`
     *
     * @return Closure(BoardCardView|Task): bool
     */
    public function edit(object $user, TaskBoard $board, iterable $tasks): Closure
    {
        $fallback = $this->access->taskEditDecider($user, $board);
        $batch    = $this->batch;
        $decided  = $batch instanceof TaskBoardAccessBatchInterface && $this->access->canViewBoard($user, $board)
            ? $this->decided(self::idsOf($tasks), static fn (array $ids): array => $batch->canEditMany($user, $board, $ids))
            : [];

        return static fn (Task|BoardCardView $task): bool => $decided[$task->getId()] ?? $fallback($task);
    }

    /**
     * @param iterable<Task> $tasks the page's tasks of `$board`
     *
     * @return Closure(Task): bool
     */
    public function view(object $user, TaskBoard $board, iterable $tasks): Closure
    {
        $decided  = $this->viewIds($user, $board, self::idsOf($tasks)) ?? [];
        $fallback = $this->access->taskViewDecider($user, fn (TaskBoard $of): bool => $this->access->canViewBoard($user, $of));

        return static fn (Task $task): bool => $decided[$task->getId()] ?? $fallback($task);
    }

    /**
     * The hook's view decision of many tasks of `$board` by id, without loading them.
     *
     * @param list<string> $ids
     *
     * @return array<string, bool>|null task id => decision; null without the hook, or on a board `$user` may not view
     */
    public function viewIds(object $user, TaskBoard $board, array $ids): ?array
    {
        $batch = $this->batch;
        if (!$batch instanceof TaskBoardAccessBatchInterface || !$this->access->canViewBoard($user, $board)) {
            return null;
        }

        return $this->decided($ids, static fn (array $chunk): array => $batch->canViewMany($user, $board, $chunk));
    }

    /**
     * @param iterable<BoardCardView|Task> $tasks
     *
     * @return list<string>
     */
    private static function idsOf(iterable $tasks): array
    {
        $ids = [];
        foreach ($tasks as $task) {
            $ids[$task->getId()] = true;
        }

        return array_map(strval(...), array_keys($ids));
    }

    /**
     * @param list<string> $ids
     * @param Closure(list<string>): list<string> $allowed
     *
     * @return array<string, bool> task id => decision
     */
    private function decided(array $ids, Closure $allowed): array
    {
        $decided = array_fill_keys($ids, false);
        foreach (array_chunk($ids, self::ID_CHUNK) as $chunk) {
            foreach (array_values($allowed($chunk)) as $id) {
                if (isset($decided[$id])) {
                    $decided[$id] = true;
                }
            }
        }

        return $decided;
    }
}
