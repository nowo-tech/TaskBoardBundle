<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;

/**
 * Since 3.9.0 (Beacon D-20261129-07, REQ-RUNTIME-003): what one TimeTrack entry counts in `Task::$totalTimeSeconds` now —
 * its task and seconds (0 while voided), as {@see TaskTimeTrackTotals} last applied it, with the time of the change it
 * applied. The ledger makes every TimeTrack change idempotent: the next change moves the total by the difference between
 * what the entry should count and what this row says it counts, so a repeated or late event moves nothing.
 *
 * Written and read by id with DBAL statements under the task rows' locks; never loaded as an entity. No foreign key: the
 * entry lives in TimeTrack's tables, and a deleted task leaves a row that moves nothing.
 */
#[ORM\Entity]
#[ORM\Table(name: 'task_board_time_track_counts')]
#[ORM\Index(name: 'idx_task_board_time_track_counts_task', columns: ['task_id'])]
class TaskTimeTrackCount
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'entry_id', type: 'string', length: 64)]
        private string $entryId,
        #[ORM\Column(name: 'task_id', type: 'string', length: 36, nullable: true)]
        private ?string $taskId,
        #[ORM\Column(type: 'integer')]
        private int $seconds,
        #[ORM\Column(name: 'applied_at', type: 'datetime_immutable')]
        private DateTimeImmutable $appliedAt,
    ) {
    }

    public function getEntryId(): string
    {
        return $this->entryId;
    }

    public function getTaskId(): ?string
    {
        return $this->taskId;
    }

    public function getSeconds(): int
    {
        return $this->seconds;
    }

    public function getAppliedAt(): DateTimeImmutable
    {
        return $this->appliedAt;
    }
}
