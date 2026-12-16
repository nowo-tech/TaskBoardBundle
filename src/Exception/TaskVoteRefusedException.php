<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use RuntimeException;

/**
 * Since 3.21.0: a vote or an unvote the task cannot take. Nothing was written.
 */
final class TaskVoteRefusedException extends RuntimeException
{
    /** The task's board has votes off. */
    public const DISABLED = 'disabled';

    /** The task is archived: its votes stay, no one adds or removes one. */
    public const ARCHIVED = 'archived';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('TaskBoard: the task takes no vote (' . $reason . ').');
    }
}
