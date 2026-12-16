<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Support\BoardColumnWidth;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;

/**
 * Form payload for creating or editing a task board.
 */
final class TaskBoardFormData
{
    /**
     * Since 3.11.0: the settings digest of the board the settings form showed ({@see BoardSettingsDigest});
     * a save whose board changed meanwhile is refused. Null on a create.
     */
    public ?string $baseDigest = null;

    /**
     * Since 3.14.0 (TB-WIDTH): true when the form carries the columns' width; the settings editor then writes it. False (a
     * caller from before 3.14) leaves the board's width as it is.
     */
    public bool $withColumnWidth = false;

    /**
     * Since 3.21.0: whether the board's cards take votes; null (a caller from before, or a settings template without the
     * field) leaves the board's setting as it is.
     */
    public ?bool $votesEnabled = null;

    /** Since 3.14.0: a {@see BoardColumnWidth} preset (`narrow`, `normal`, `wide`), or null for the default. */
    public ?string $columnWidth = null;

    /** Since 3.14.0: a custom width in pixels (224 to 480); wins over the preset. */
    public ?int $columnWidthPx = null;

    /** Since 3.14.0: the value to store as posted (validate it with {@see BoardColumnWidth}): the custom pixels, else the preset. */
    public function storedColumnWidth(): ?string
    {
        if ($this->columnWidthPx !== null) {
            return (string) $this->columnWidthPx;
        }

        return $this->columnWidth;
    }

    /** Since 3.14.0: fills the width fields from a board's stored value. */
    public function showColumnWidth(?string $stored): void
    {
        // @igor-ignore - Form payload (one request's data), not a shared service.
        $this->withColumnWidth = true;
        // @igor-ignore - Form payload (one request's data), not a shared service.
        $this->columnWidthPx = BoardColumnWidth::pixels($stored);
        // @igor-ignore - Form payload (one request's data), not a shared service.
        $this->columnWidth = $this->columnWidthPx === null ? BoardColumnWidth::normalize($stored) : null;
    }

    public function __construct(
        public string $name = '',
        public string $slug = '',
        public ?string $description = null,
        /** Column set whose columns the new board gets instead of `board.default_columns` (since 1.11). */
        public ?string $columnSetId = null,
        /** Since 1.30.0 (spec 211): one emoji. */
        public ?string $icon = null,
        /** Since 1.30.0 (spec 211): the scope step's choice. */
        public ?string $scope = null,
    ) {
    }
}
