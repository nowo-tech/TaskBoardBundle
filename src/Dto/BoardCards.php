<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Service\BoardCardsLoader;
use Nowo\TaskBoardBundle\Support\SubtaskCountMap;
use Nowo\TaskBoardBundle\View\BoardCardView;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): the cards of one board page — in position order, by column, the count of every
 * column, where each column's next batch starts (progressive mode; null = the column is complete), the window
 * ("Showing N of M") and the subtask counters. Built by {@see BoardCardsLoader}.
 */
final readonly class BoardCards
{
    /**
     * @param list<BoardCardView> $cards
     * @param array<string, list<BoardCardView>> $byColumn
     * @param array<string, int> $counts
     * @param array<string, string|null> $cursors
     */
    public function __construct(
        public array $cards,
        public array $byColumn,
        public array $counts,
        public array $cursors,
        public TaskWindow $window,
        public bool $progressive,
        public SubtaskCountMap $subtasks,
    ) {
    }
}
