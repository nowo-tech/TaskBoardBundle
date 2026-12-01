<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;

/**
 * Since 3.9.1 (audit ZFT-L1/L2): what TimeTrack holds for one entry **now** — its task, its seconds, whether it is voided
 * and when it was written — as {@see TimeTrackEntryStateReaderInterface} read it. Framework-free value.
 */
final readonly class TimeTrackEntryState
{
    public function __construct(
        public ?string $taskId,
        public int $durationSeconds,
        public bool $voided,
        public DateTimeImmutable $createdAt,
    ) {
    }

    /** The seconds the entry counts in a task total: 0 while voided, never below 0. */
    public function countedSeconds(): int
    {
        return $this->voided ? 0 : max(0, $this->durationSeconds);
    }
}
