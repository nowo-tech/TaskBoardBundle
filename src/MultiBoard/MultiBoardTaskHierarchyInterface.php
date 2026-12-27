<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

/**
 * Since 3.29.0 (Beacon spec 326 §1): the multi-board list as a task tree. A new port that extends
 * {@see MultiBoardTaskListInterface}, so a host that implements only the 2.13 port keeps working. The bundle's
 * {@see MultiBoardTaskList} implements both; inject this interface to use the tree.
 *
 * Access is the list's: every call asks `multi_board.scope_provider`, re-checks each board with `canViewBoard()` (and the
 * tenant with tenancy) and reads only those boards; a `boardId` in the filter narrows them. Per-task rules
 * (`TASK_ACCESS_CHECK`) are not applied, as in the list.
 *
 * With {@see MultiBoardTaskFilter::$topLevelOnly}, `page()` lists top-level tasks only: a task whose parent is not a live
 * task of a board the list reads (a parent the viewer cannot read, archived or in the trash makes its child top level).
 * A top-level task whose sub-tasks (followed at most `min(max_subtask_depth ?? 7, 10)` levels down) match the filter
 * while it does not comes back as a context row (`matches: false`). Every condition of the filter but the board narrows
 * the matches; the board narrows the tree. Since 3.30.0 a match deeper than that sets the page's `partial`.
 */
interface MultiBoardTaskHierarchyInterface extends MultiBoardTaskListInterface
{
    /** The most rows {@see self::children()} returns. */
    public const MAX_CHILDREN = 500;

    /** The default and the most labels {@see self::labels()} returns. */
    public const DEFAULT_LABELS = 200;

    public const MAX_LABELS = 1000;

    /**
     * The direct sub-tasks of `$parentId` that match the filter or lead to a sub-task that does (all of them with
     * `status: all` and no other condition), in the filter's sort, at most {@see self::MAX_CHILDREN}. Each row carries
     * its own hierarchy fields, so the tree can be opened level by level. A parent the viewer cannot read (or that does
     * not exist) gives `[]`; it never throws.
     *
     * @return list<MultiBoardTaskRow>
     */
    public function children(MultiBoardViewer $viewer, string $parentId, MultiBoardTaskFilter $filter): array;

    /**
     * Since 3.30.0 (audit ZQP-L2): {@see self::children()} with `capped`, true when the list may be missing sub-tasks
     * (more than {@see self::MAX_CHILDREN} of them, or more than `MultiBoardQueryContext::MAX_PATHS` matching sub-tasks
     * followed below the parent), or, with a `label` filter, when the label scan stopped (`scan_max_rows` read, or more
     * than 1000 label matches; audit ZQV-L2). The same queries as `children()`.
     */
    public function childrenPage(MultiBoardViewer $viewer, string $parentId, MultiBoardTaskFilter $filter): MultiBoardTaskChildren;

    /**
     * The distinct labels of the tasks that match the filter (its own `label` ignored) on the boards the viewer may read,
     * merged case-insensitively (the first spelling met is kept), sorted, at most `$limit` (1 to
     * {@see self::MAX_LABELS}). `$contains` keeps those that contain it (case-insensitive). Tags are a JSON column no
     * portable query can search: at most `multi_board.scan_max_rows` tasks are read.
     *
     * @return list<string>
     */
    public function labels(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter, ?string $contains = null, int $limit = self::DEFAULT_LABELS): array;
}
