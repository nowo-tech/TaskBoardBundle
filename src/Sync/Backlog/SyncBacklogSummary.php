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
        /** From the token's request rate alone; the page shows {@see self::$measuredMinutes} since 3.35.1. */
        public int $estimatedMinutes,
        /** Since 3.35.1: rows (not unavailable) that wait for their next attempt. */
        public int $waiting = 0,
        /** Since 3.35.1: when the first row that waits, or is unavailable, is asked again. */
        public ?DateTimeImmutable $nextAttemptAt = null,
        /** @var array<string, int> since 3.35.1: rows per reason, of those waiting for their next attempt */
        public array $waitingReasons = [],
        /** @var array<string, int> since 3.35.1: rows per reason, of the unavailable ones */
        public array $unavailableReasons = [],
        /** Since 3.35.1: the minutes the rows due now need at the pace the latest run measured; null without a measure. */
        public ?int $measuredMinutes = null,
    ) {
    }
}
