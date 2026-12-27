<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

use function max;
use function min;

/**
 * Since 3.29.0: what {@see MultiBoardTaskList} resolved in PHP for one call and {@see DoctrineMultiBoardTaskQuery} puts
 * into SQL: the boards the viewer may read (a parent elsewhere is masked), the columns whose type comes from their
 * position, the assignee order of the `assignee` sort, the boards a `<PREFIX>-<n>` search names, the depth the tree
 * queries follow and (since 3.30.0, tree calls) the boards that hold a cross-board parent. Built per call, never kept
 * (FrankenPHP worker mode).
 *
 * @internal
 */
final readonly class MultiBoardQueryContext
{
    /** The deepest level the tree queries follow (`max_subtask_depth` is capped at it). */
    public const MAX_DEPTH = 10;

    /** The depth without `max_subtask_depth`. */
    public const DEFAULT_DEPTH = 7;

    /** The most users the `assignee` sort ranks by name; the others sort after them, before the unassigned. */
    public const MAX_RANKED_ASSIGNEES = 1000;

    /** The most matching sub-tasks one path query follows (past it the page says `partial`). */
    public const MAX_PATHS = 5000;

    public int $depth;

    public int $pathMax;

    /**
     * @param list<string>|null $readableBoardIds every board the viewer may read (null: the boards of the query)
     * @param list<string> $openColumnIds columns without a stored type that are `open` by position
     * @param list<string> $closedColumnIds columns without a stored type that are `closed` by position
     * @param list<string> $assigneeRank user ids in the order of the `assignee` sort
     * @param list<string> $prefixBoardIds the boards of the query whose prefix the search names
     * @param int|null $prefixNumber the number of a `<PREFIX>-<n>` search
     * @param list<string>|null $crossBoardIds since 3.30.0: the readable boards that hold the parent of a task of the query
     *                                         on another board (null: not read, every readable board is checked)
     */
    public function __construct(
        public ?array $readableBoardIds = null,
        public array $openColumnIds = [],
        public array $closedColumnIds = [],
        public array $assigneeRank = [],
        public array $prefixBoardIds = [],
        public ?int $prefixNumber = null,
        int $depth = self::DEFAULT_DEPTH,
        int $pathMax = self::MAX_PATHS,
        public ?array $crossBoardIds = null,
    ) {
        $this->depth   = max(1, min($depth, self::MAX_DEPTH));
        $this->pathMax = max(1, $pathMax);
    }
}
