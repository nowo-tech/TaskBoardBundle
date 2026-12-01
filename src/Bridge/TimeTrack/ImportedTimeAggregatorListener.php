<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Bridge\TimeTrack;

use Nowo\TaskBoardBundle\EventListener\TimeSpentAggregatorListener;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TimeTrackBundle\Event\TimeEntriesRemovedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryImportedEvent;

use function method_exists;

/**
 * Since 1.25: keeps `Task::$totalTimeSeconds` in step with **imported** TimeTrack entries (TimeTrack ≥ 1.11).
 *
 * - `TIME_ENTRY_IMPORTED` counts the entry's duration on its task; before it, the entry counted its previous duration
 *   on its previous task (an entry moved to another task leaves the old one and lands on the new one);
 * - `TIME_ENTRIES_REMOVED` subtracts the per-task sums the event carries (clamped at 0).
 *
 * Since 3.9.0 (REQ-RUNTIME-003) through {@see TaskTimeTrackTotals}: atomic UPDATEs under the task rows' locks, and for an
 * import the entry's ledger row (a re-import with nothing new moves nothing; a voided entry counts 0). A removal names no
 * entry, so it moves the totals by its sums without the ledger.
 *
 * Registered by the extension only when `Nowo\TimeTrackBundle\Event\TimeEntryImportedEvent` exists, so TaskBoard keeps
 * working with TimeTrack 1.10 (no listener). Imported entries never fire timer events, so the
 * {@see TimeSpentAggregatorListener} never counts them twice.
 */
final readonly class ImportedTimeAggregatorListener
{
    public function __construct(
        private TaskTimeTrackTotals $totals,
    ) {
    }

    public function onImported(TimeEntryImportedEvent $event): void
    {
        $entry  = $event->getEntry();
        $taskId = $entry->getTaskId();
        // TimeTrack < 2.5 has no voids.
        // @phpstan-ignore function.alreadyNarrowedType
        $voided  = method_exists($entry, 'isVoided') && $entry->isVoided();
        $seconds = $voided ? 0 : $entry->getDurationSeconds();

        $this->totals->follow($entry->getId(), $taskId, $seconds, $event->getPreviousTaskId() ?? $taskId, $event->getPreviousDurationSeconds());
    }

    public function onRemoved(TimeEntriesRemovedEvent $event): void
    {
        foreach ($event->getSecondsByTask() as $taskId => $seconds) {
            $this->totals->adjust((string) $taskId, -$seconds);
        }
    }
}
