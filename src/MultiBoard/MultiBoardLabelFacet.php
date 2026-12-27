<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

/**
 * Since 3.32.0 (Beacon spec 326 B, FR-049): what {@see MultiBoardLabelFacetInterface::labelFacet()} returns: the labels
 * {@see MultiBoardTaskHierarchyInterface::labels()} gives, how many tasks were read for them, and whether the list may
 * be short.
 *
 * `partial` is true when the scan stopped at `multi_board.scan_max_rows` with more matching tasks left (the same rule as
 * {@see MultiBoardTaskPage::$partial}), or when `$limit` cut the list. `scanned` counts the tasks read, within the boards
 * the viewer may read only.
 */
final readonly class MultiBoardLabelFacet
{
    /**
     * @param list<string> $labels sorted, merged case-insensitively
     * @param bool $partial the scan stopped with matching tasks left, or the limit cut the list
     * @param int $scanned the tasks read (at most `multi_board.scan_max_rows`)
     */
    public function __construct(
        public array $labels = [],
        public bool $partial = false,
        public int $scanned = 0,
    ) {
    }
}
