<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

/**
 * Since 3.34.1: what a history row that names another task shows to one viewer. `old` and `new` are the names to show;
 * null with `oldHidden` / `newHidden` true stands for a neutral text, and null with it false for a value the row does not
 * have. `relation` is a dependency row's relation; `context` the part of the stored context the viewer may read.
 */
final readonly class TaskHistoryReference
{
    public function __construct(
        public ?string $old,
        public bool $oldHidden,
        public ?string $new,
        public bool $newHidden,
        public ?string $relation = null,
        public ?string $context = null,
    ) {
    }
}
