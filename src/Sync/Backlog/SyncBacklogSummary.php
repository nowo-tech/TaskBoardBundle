<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use DateTimeImmutable;

/**
 * Since 3.31.0 (ClickUp P1): one line of the report's "Still pending" section — the rows of a kind not read yet
 * (pending or unavailable), the oldest of them and the minutes the drain needs at the token's rate.
 */
final readonly class SyncBacklogSummary
{
    public function __construct(
        public SyncBacklogKind $kind,
        public int $count,
        public int $unavailable,
        public string $oldestItem,
        public DateTimeImmutable $oldestAt,
        public int $estimatedMinutes,
    ) {
    }
}
