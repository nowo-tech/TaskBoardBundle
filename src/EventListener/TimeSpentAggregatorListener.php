<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\EventListener;

use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TimeTrackBundle\Entity\TimeEntry;
use Nowo\TimeTrackBundle\Event\TimeEntryCreatedEvent;
use Nowo\TimeTrackBundle\Event\TimerStopEvent;
use Nowo\TimeTrackBundle\Event\TimeTrackEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds the duration of every new TimeTrack entry to `Task::$totalTimeSeconds`.
 *
 * - `TIMER_STOP`: entries recorded from a timer ({@see __invoke()});
 * - Since 1.26.1, `TIME_ENTRY_CREATED` (TimeTrack ≥ 1.14): entries created without a timer, `manual` or `calendar`
 *   ({@see onTimeEntryCreated()}). Tagged by the extension only when that event exists, so TaskBoard keeps working with
 *   older TimeTrack.
 *
 * TimeTrack dispatches each entry through exactly one of the two events (a timer stop never creates a manual entry and
 * `POST entries` / an accepted calendar suggestion never stops a timer), so no entry is counted twice. Entries whose task
 * is not a TaskBoard task are ignored.
 *
 * Since 3.9.0 (REQ-RUNTIME-003) the total moves through {@see TaskTimeTrackTotals}: one atomic UPDATE under the task's
 * lock (was a refresh and a save from PHP, which could lose a concurrent update) and the entry's ledger row, so a
 * repeated event adds nothing and a later void, unvoid or correction moves the total by the difference.
 */
#[AsEventListener(event: TimeTrackEvents::TIMER_STOP)]
final readonly class TimeSpentAggregatorListener
{
    public function __construct(
        private TaskTimeTrackTotals $totals,
    ) {
    }

    public function __invoke(TimerStopEvent $event): void
    {
        $this->addEntry($event->getEntry());
    }

    /** Since 1.26.1: a manual or calendar entry (TimeTrack ≥ 1.14, dispatched after its commit). */
    public function onTimeEntryCreated(TimeEntryCreatedEvent $event): void
    {
        $this->addEntry($event->getEntry());
    }

    private function addEntry(TimeEntry $entry): void
    {
        $seconds = $entry->getDurationSeconds();
        if ($seconds <= 0 || $entry->getTaskId() === '') {
            return;
        }

        // A new entry counted nothing before.
        $this->totals->follow($entry->getId(), $entry->getTaskId(), $seconds, newEntry: true);
    }
}
