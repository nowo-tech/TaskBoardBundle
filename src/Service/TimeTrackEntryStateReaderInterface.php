<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

/**
 * Since 3.9.1 (audit ZFT-L1/L2): reads what TimeTrack holds for an entry now, so {@see TaskTimeTrackTotals} reconciles an
 * entry with its current state instead of trusting the order in which TimeTrack's events arrive. The bundle's
 * implementation goes through TimeTrack's public read port (`TimeEntryQueryInterface::find()`), never its tables.
 * Stateless.
 */
interface TimeTrackEntryStateReaderInterface
{
    /** Whether a read port is there at all (false: every {@see self::current()} answers null). */
    public function available(): bool;

    /**
     * The entry as TimeTrack holds it now, or null when the read port does not return it (gone, ownerless or
     * anonymised, or no port): the caller then falls back to the event's own values.
     */
    public function current(string $entryId): ?TimeTrackEntryState;

    /**
     * Since 3.9.1 (audit ZFT-v-L1): true only when TimeTrack's store confirms the entry does not exist. An entry the
     * read port hides (ownerless, anonymised), a store that cannot look one up by id, or no port: false.
     */
    public function gone(string $entryId): bool;
}
