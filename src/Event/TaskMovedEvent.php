<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;

/**
 * A task changed column — {@see TaskBoardEvents::TASK_MOVED} (a reorder inside the same column is not a move).
 */
final class TaskMovedEvent extends AbstractTaskEvent
{
    /**
     * @param BoardColumn|null $fromColumn Column before the move (null: none)
     * @param BoardColumn|null $toColumn Column after the move (null: none)
     */
    public function __construct(
        Task $task,
        object $actor,
        private readonly ?BoardColumn $fromColumn,
        private readonly ?BoardColumn $toColumn,
    ) {
        parent::__construct($task, $actor);
    }

    /**
     * Since 3.25.0 (Beacon spec 235): `{column: {from, to}}` with the column ids (null: none).
     */
    public function getChanges(): array
    {
        return ['column' => TaskChangeMap::entry('column', $this->fromColumn, $this->toColumn)];
    }

    /** Since 2.10.0 (DDD audit G2). */
    public function getFromColumnId(): ?string
    {
        return $this->fromColumn?->getId();
    }

    /** Since 2.10.0 (DDD audit G2). */
    public function getToColumnId(): ?string
    {
        return $this->toColumn?->getId();
    }
}
