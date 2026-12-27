<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

/**
 * Since 3.32.0 (Beacon spec 326 B, FR-049): the label facet of the multi-board list with its truncation flag. A new port
 * that extends {@see MultiBoardTaskHierarchyInterface}, so a host that implements only the 3.29 port keeps working; the
 * bundle's {@see MultiBoardTaskList} implements it, and its `labels()` returns the facet's labels.
 *
 * Access is the list's: the scope provider, `canViewBoard()` and tenancy decide the boards; only live tasks of those
 * boards (not archived, not in the trash) are read, and `$contains` is applied after that scoping. With
 * {@see MultiBoardTaskFilter::$topLevelOnly}, the labels come from the matching tasks at any level, as `labels()`.
 */
interface MultiBoardLabelFacetInterface extends MultiBoardTaskHierarchyInterface
{
    /**
     * {@see self::labels()} with `partial` (the scan stopped at `multi_board.scan_max_rows` with more matching tasks left,
     * or `$limit` cut the list) and `scanned` (the tasks read). The same queries as `labels()`.
     */
    public function labelFacet(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter, ?string $contains = null, int $limit = self::DEFAULT_LABELS): MultiBoardLabelFacet;
}
