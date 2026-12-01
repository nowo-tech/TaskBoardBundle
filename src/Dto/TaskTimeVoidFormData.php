<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

/**
 * Since 3.9.0 (owner D-20261129-21): form payload of the "Void time entry" / "Restore time entry" dialog — the required reason.
 */
final class TaskTimeVoidFormData
{
    public function __construct(
        public ?string $reason = null,
    ) {
    }
}
