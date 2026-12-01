<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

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
