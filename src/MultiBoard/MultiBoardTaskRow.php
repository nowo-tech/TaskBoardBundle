<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;

/**
 * Since 2.13.0: one task of the multi-board list or export, as plain values read in one query (no entity, nothing lazy).
 *
 * Since 3.29.0 (task hierarchy): `parentId` is null unless the parent is a live task of a board the viewer may read. The
 * hierarchy fields (`subtaskCount`, `subtaskMatchCount`, `matches`, `matchingChildIds`) are filled by
 * {@see MultiBoardTaskHierarchyInterface}: a page with `topLevelOnly` and `children()`; elsewhere they keep their
 * defaults. `columnType` and `columnColor` are filled everywhere (export included).
 *
 * Since 3.32.0 (Beacon spec 326 B, G2): a flat `page()` fills `subtaskCount` too (the other hierarchy fields keep their
 * defaults there), and `hierarchyFilled` says the counts were computed, so a 0 is never mistaken for "not computed"
 * (false in the export).
 */
final readonly class MultiBoardTaskRow
{
    /** Since 3.29.0: the most ids in {@see self::$matchingChildIds}. */
    public const MAX_MATCHING_CHILD_IDS = 100;

    /**
     * @param list<string> $labels the task's tags
     * @param list<MultiBoardPerson> $assignees
     * @param list<array{name: string, value: string}> $customFields since 3.3.0: the task's native custom field values, in
     *                                                               the board's field order
     * @param int $subtaskCount since 3.29.0: the task's direct sub-tasks on the boards the list reads
     * @param int $subtaskMatchCount since 3.29.0: those of them that match the filter or lead to a sub-task that does
     * @param bool $matches since 3.29.0: false for a context row (a parent shown only because sub-tasks match)
     * @param list<string> $matchingChildIds since 3.29.0: the ids of those direct sub-tasks, at most
     *                                       {@see self::MAX_MATCHING_CHILD_IDS}
     * @param ColumnType|null $columnType since 3.29.0: the column's type as the board resolves it (null: no column)
     * @param string|null $columnColor since 3.29.0: the column's colour
     * @param bool $hierarchyFilled since 3.32.0: true when `subtaskCount` was computed (flat and tree pages, `children()`)
     */
    public function __construct(
        public string $taskId,
        public ?int $number,
        public string $title,
        public MultiBoardBoard $board,
        public ?string $columnName,
        public TaskPriority $priority,
        public ?DateTimeImmutable $startAt,
        public ?DateTimeImmutable $dueAt,
        public ?DateTimeImmutable $completedAt,
        public ?int $estimatedMinutes,
        public int $loggedMinutes,
        public array $labels,
        public array $assignees,
        public ?string $parentId,
        public bool $overdue,
        public array $customFields = [],
        public int $subtaskCount = 0,
        public int $subtaskMatchCount = 0,
        public bool $matches = true,
        public array $matchingChildIds = [],
        public ?ColumnType $columnType = null,
        public ?string $columnColor = null,
        public bool $hierarchyFilled = false,
    ) {
    }

    public function isCompleted(): bool
    {
        return $this->completedAt instanceof DateTimeImmutable;
    }
}
