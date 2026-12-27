<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

/**
 * Since 3.30.0 (audit ZQP-L2): what {@see MultiBoardTaskHierarchyInterface::childrenPage()} returns: the direct sub-tasks
 * of one parent that match the filter or lead to a match, and whether a cap cut the list (`capped`: more than
 * {@see MultiBoardTaskHierarchyInterface::MAX_CHILDREN} such sub-tasks, or more than `MultiBoardQueryContext::MAX_PATHS`
 * matching sub-tasks below the parent, so some may be missing).
 */
final readonly class MultiBoardTaskChildren
{
    /**
     * @param list<MultiBoardTaskRow> $rows
     */
    public function __construct(
        public array $rows = [],
        public bool $capped = false,
    ) {
    }
}
