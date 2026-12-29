<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\View\BoardCardView;

use function array_pop;
use function array_reverse;

/**
 * Parent / children lookup over tasks already loaded (e.g. every task of a board in one query), so a subtask tree of
 * any depth and its done / total counters render without a query per node (since 1.10).
 */
final readonly class TaskTree implements SubtaskProgressSource
{
    /**
     * @param array<string, list<Task>> $children Task id => its subtasks, in the given order
     * @param list<Task> $roots Tasks whose parent is not among the given tasks
     */
    private function __construct(
        private array $children,
        private array $roots,
    ) {
    }

    /**
     * Builds the tree of `$tasks` (their order is kept among siblings).
     *
     * @param iterable<Task> $tasks
     */
    public static function fromTasks(iterable $tasks): self
    {
        $byId = [];
        foreach ($tasks as $task) {
            // Since 3.15.0 (spec 274): a task in the trash is left out (a caller may pass a loaded collection).
            if (!$task->isTrashed()) {
                $byId[$task->getId()] = $task;
            }
        }

        $children = [];
        $roots    = [];
        foreach ($byId as $task) {
            $parentId = $task->getParent()?->getId();
            if ($parentId !== null && isset($byId[$parentId])) {
                $children[$parentId][] = $task;
            } else {
                $roots[] = $task;
            }
        }

        return new self($children, $roots);
    }

    /**
     * Tasks without a parent among the loaded tasks (top-level tasks for a whole board).
     *
     * @return list<Task>
     */
    public function roots(): array
    {
        return $this->roots;
    }

    /**
     * Since 3.11.0: every loaded task once, depth-first from the roots (siblings in their order), with its depth (0 for a
     * root). Each task has one parent, so it is met once; a loop in the data has no root and is left out.
     *
     * @return list<array{0: Task, 1: int}>
     */
    public function ordered(): array
    {
        $out   = [];
        $stack = [];
        foreach (array_reverse($this->roots) as $root) {
            $stack[] = [$root, 0];
        }
        while (($top = array_pop($stack)) !== null) {
            [$task, $depth] = $top;
            $out[]          = [$task, $depth];
            foreach (array_reverse($this->childrenOf($task)) as $child) {
                $stack[] = [$child, $depth + 1];
            }
        }

        return $out;
    }

    /**
     * The direct subtasks of `$task` among the loaded tasks.
     *
     * @return list<Task>
     */
    public function childrenOf(Task $task): array
    {
        return $this->children[$task->getId()] ?? [];
    }

    /**
     * Since 1.15: `$task`'s subtasks at any depth among the loaded tasks (depth-first, in order).
     *
     * @return list<Task>
     */
    public function descendantsOf(Task $task): array
    {
        // Since 2.20.0 (DoS bound): iterative, each task once (a loop in the data ends the branch), same order as before.
        $descendants = [];
        $seen        = [$task->getId() => true];
        $stack       = array_reverse($this->childrenOf($task));
        while ($stack !== []) {
            $node = array_pop($stack);
            if (isset($seen[$node->getId()])) {
                continue;
            }
            $seen[$node->getId()] = true;
            $descendants[]        = $node;
            foreach (array_reverse($this->childrenOf($node)) as $child) {
                $stack[] = $child;
            }
        }

        return $descendants;
    }

    /**
     * Done / total of `$task`'s subtasks at any depth among the loaded tasks.
     */
    public function progress(Task|BoardCardView $task): SubtaskProgress
    {
        // Since 3.34.0: a read-model card has no node in a tree of entities.
        if (!$task instanceof Task) {
            return new SubtaskProgress();
        }
        $done  = 0;
        $total = 0;
        foreach ($this->descendantsOf($task) as $descendant) {
            ++$total;
            $done += $descendant->isCompleted() ? 1 : 0;
        }

        return new SubtaskProgress($done, $total);
    }
}
