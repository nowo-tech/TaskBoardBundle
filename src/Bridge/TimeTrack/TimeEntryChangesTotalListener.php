<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Bridge\TimeTrack;

use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TimeTrackBundle\Event\TimeEntryCorrectedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryUnvoidedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryVoidedEvent;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;

/**
 * Since 3.9.0 (Beacon D-20261129-07, request 2026-11-29 "task total follows void"): `Task::$totalTimeSeconds` follows
 * TimeTrack 2.5's later changes of an entry, from every channel (web, desktop, extension, api, mcp, cli, system):
 *
 * - `TIME_ENTRY_VOIDED`: the entry counts 0 on its task;
 * - `TIME_ENTRY_UNVOIDED`: it counts its seconds again;
 * - `TIME_ENTRY_CORRECTED`: it counts its new seconds on its new task (the old task loses what it counted); a voided
 *   entry counts 0 before and after, so its correction moves nothing.
 *
 * Each change goes through {@see TaskTimeTrackTotals::follow()}: per-entry ledger, task rows locked in id order, atomic
 * clamped UPDATEs, idempotent (a repeated or older event moves nothing). Entries without a task, and tasks that are not
 * TaskBoard's, are skipped. TaskBoard owns these totals from 3.9.0 on: a host must not move them itself for TimeTrack's
 * changes (Beacon's bridging listener and its correction page's `adjustTotalTime()` go).
 *
 * Registered by the extension only when `TimeEntryVoidedEvent` exists (TimeTrack >= 2.5). Stateless.
 */
final readonly class TimeEntryChangesTotalListener
{
    public function __construct(
        private TaskTimeTrackTotals $totals,
    ) {
    }

    public function onVoided(TimeEntryVoidedEvent $event): void
    {
        // Before the void the entry counted its seconds on its task.
        $this->totals->follow($event->entryId, $event->taskId, 0, $event->taskId, $event->durationSeconds, $event->occurredAt);
    }

    public function onUnvoided(TimeEntryUnvoidedEvent $event): void
    {
        $this->totals->follow($event->entryId, $event->taskId, $event->durationSeconds, $event->taskId, 0, $event->occurredAt);
    }

    public function onCorrected(TimeEntryCorrectedEvent $event): void
    {
        $this->totals->follow(
            $event->entryId,
            $event->after->entry->taskIdOrNull(),
            $this->counted($event->after),
            $event->before->entry->taskIdOrNull(),
            $this->counted($event->before),
            $event->occurredAt,
        );
    }

    /** The seconds a record counts in a task total (0 while voided). */
    private function counted(TimeEntryRecord $record): int
    {
        return $record->isVoided() ? 0 : $record->entry->durationSeconds;
    }
}
