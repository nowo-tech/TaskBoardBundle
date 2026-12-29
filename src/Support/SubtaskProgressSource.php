<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\View\BoardCardView;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): what a card's subtask counter reads (`taskTree.progress(task)` in the card template):
 * the loaded {@see TaskTree} (3.33) or the counts of one query ({@see SubtaskCountMap}).
 */
interface SubtaskProgressSource
{
    public function progress(Task|BoardCardView $task): SubtaskProgress;
}
