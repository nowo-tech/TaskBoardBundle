<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

/**
 * Since 3.26.0 (Beacon minor B): form payload of the "Move task" dialog of a column that requires fields — the reason
 * (when required). The custom field rows are unmapped (`cf_<id>`, as on the task form); the column and the position
 * are in the form's action URL, built from the route.
 */
final class TaskTransitionFormData
{
    public function __construct(
        public ?string $reason = null,
    ) {
    }
}
