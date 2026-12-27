<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

/**
 * Since 2.13.0: one page of the multi-board list. `total` counts every matching task; with a label filter it counts
 * the matches among the first `multi_board.scan_max_rows` tasks, and `partial` says the scan stopped there.
 *
 * Since 3.29.0: with `topLevelOnly`, `total` counts the rows (matching top-level tasks and context parents) and
 * `matchCount` the matching tasks at any level (for the count shown above the list); without it both are equal.
 */
final readonly class MultiBoardTaskPage
{
    /** Since 3.29.0: the matching tasks at any level (null in the constructor: `total`). */
    public int $matchCount;

    /**
     * @param list<MultiBoardTaskRow> $rows
     * @param list<MultiBoardBoard> $boards the boards of the scope, after the bundle's read check
     * @param list<MultiBoardPerson> $assignees every assignee of a task of those boards (filter choices)
     * @param list<string> $columns the column names of those boards (filter choices)
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $perPage,
        public array $boards,
        public array $assignees,
        public array $columns,
        public bool $partial = false,
        ?int $matchCount = null,
    ) {
        $this->matchCount = $matchCount ?? $total;
    }

    public function isEmptyScope(): bool
    {
        return $this->boards === [];
    }
}
