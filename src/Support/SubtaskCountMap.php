<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Repository\SubtaskCountsInterface;
use Nowo\TaskBoardBundle\View\BoardCardView;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): done / total of the live subtasks (any depth, same board) of the cards of a page, by
 * task id, as {@see SubtaskCountsInterface} counted them. A task without subtasks is 0 / 0.
 */
final readonly class SubtaskCountMap implements SubtaskProgressSource
{
    /**
     * @param array<string, SubtaskProgress> $counts
     */
    public function __construct(private array $counts = [])
    {
    }

    public function progress(Task|BoardCardView $task): SubtaskProgress
    {
        return $this->of($task->getId());
    }

    public function of(string $id): SubtaskProgress
    {
        return $this->counts[$id] ?? new SubtaskProgress();
    }

    /**
     * Both maps in one (the counts of several chunks).
     */
    public function merge(self $other): self
    {
        return new self($other->counts + $this->counts);
    }
}
