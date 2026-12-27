<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

/**
 * Since 3.31.0 (ClickUp P1): the state of a backlog row.
 */
enum SyncBacklogState: string
{
    /** Still to read; drained oldest first when its `next_attempt_at` has passed. */
    case Pending = 'pending';
    /** The provider refused it (feature off, no access, `max_attempts` failures): asked again a day later. */
    case Unavailable = 'unavailable';
    /** Read. A later need of the same item makes it pending again. */
    case Done = 'done';
}
