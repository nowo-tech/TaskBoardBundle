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

        // Audit ZFT-v-L1: an import's "before" is what the entry counted; since 3.9.2 (audit ZFT-v2-L1) only for an entry
        // TimeTrack wrote before the ledger's epoch (a later one counted nothing yet, whatever order its imports run in);
        // its creation time also applies that rule to an entry TimeTrack's read port hides (audit ZFT-v3-L2).
        $this->totals->follow($entry->getId(), $taskId, $seconds, $event->getPreviousTaskId() ?? $taskId, $event->getPreviousDurationSeconds(), beforeIsKnown: true, createdAt: $entry->getCreatedAt());
    }

    /**
     * Audit ZFT-I2: subtracting the sums without the ledger is right only because the removed entries are imported ones,
     * and TimeTrack makes every imported entry read-only (`TimeEntrySource::isReadOnly()`: its void and correction
     * services refuse it with `READ_ONLY`): no void,
     * unvoid or correction ever moved one of them, so the sum is what they counted. If TimeTrack ever lets an imported
     * entry be voided or corrected, this must go through the ledger entry by entry.
     */
    public function onRemoved(TimeEntriesRemovedEvent $event): void
    {
        $taskIds = [];
        foreach ($event->getSecondsByTask() as $taskId => $seconds) {
            $taskIds[] = (string) $taskId;
            $this->totals->adjust((string) $taskId, -$seconds);
        }
        // The removed entries' ledger rows go too (a refused removal removes nothing and carries no task).
        $this->totals->prune($taskIds);
    }
}
