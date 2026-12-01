<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\ValueObject\TaskSnapshot;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1, owner D-20261201-25): the host's own store of the time the task page's *Log time*
 * form and the Task API's `ManualTaskApiTimeEntries::log()` write, instead of the bundle's `task_board_task_time_entries`
 * (config `time_entries.host_store`: this service's id; null keeps {@see TaskTimeLogger}). Framework-free
 * (REQ-ARCH-001 rules 1 and 3): the task is a {@see TaskSnapshot}, the users are the host's user objects.
 *
 * The bundle checks access as before it calls the store (the edit right on the task for the page, the time-tracking
 * decision for the API, CSRF, tenant scoping); the store applies its own rules (access, overlap, age, period lock) and
 * refuses with a {@see TaskTimeLogRefusedException} code. After an accepted log the bundle records `time_logged` in the
 * task's history and dispatches `TASK_TIME_LOGGED` with the host's entry id; it never adds the minutes to the task's
 * total itself: a store over TimeTrackBundle has them counted by TaskBoard's TimeTrack ledger (the entry's TimeTrack
 * `taskId` must be the TaskBoard task's id). Implementations must be stateless between requests (REQ-RUNTIME-003).
 */
interface TaskTimeHostStoreInterface
{
    /**
     * Logs `$minutes` on the calendar day `$day` (its date part) for `$user` on the task, with the note and the billable
     * flag (null: the host's default), in the host's own store.
     *
     * @throws TaskTimeLogRefusedException code: period_locked | period_submitted | not_trackable | overlap | too_old |
     *                                     future | too_long | invalid
     *
     * @return string the host's entry id
     */
    public function log(TaskSnapshot $task, object $user, int $minutes, DateTimeImmutable $day, ?string $note, ?bool $billable): string;

    /**
     * The host's entries of the task the viewer may see, newest first, at most `$limit` (the task's Time section lists
     * them with the bundle's own manual rows, by day).
     *
     * @return list<TaskTimeHostRow>
     */
    public function rows(TaskSnapshot $task, object $viewer, int $limit): array;
}
