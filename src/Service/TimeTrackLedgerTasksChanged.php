<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use RuntimeException;

/**
 * Since 3.9.1: thrown inside a {@see TaskTimeTrackTotals} write unit when, under the locks, the entry's ledger row or its
 * current TimeTrack state names a task whose row the unit did not lock (it changed after the unlocked read). The unit is
 * rolled back and run again with that task locked too, so the lock order (task rows in ascending id, then the ledger
 * row) is never broken.
 *
 * @internal
 */
final class TimeTrackLedgerTasksChanged extends RuntimeException
{
    /** @param list<string> $taskIds the tasks to lock as well */
    public function __construct(public readonly array $taskIds)
    {
        parent::__construct('The TimeTrack entry names a task whose row was not locked.');
    }
}
