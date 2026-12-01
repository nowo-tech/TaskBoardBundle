<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Bridge\TimeTrack;

use Nowo\TaskBoardBundle\Service\TimeTrackEntryState;
use Nowo\TaskBoardBundle\Service\TimeTrackEntryStateReaderInterface;
use Nowo\TimeTrackBundle\Entity\TimeEntry;
use Nowo\TimeTrackBundle\Query\TimeEntryQueryInterface;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;
use Nowo\TimeTrackBundle\Repository\FindableTimeEntryRepositoryInterface;

/**
 * Since 3.9.1 (audit ZFT-L1/L2): the current state of a TimeTrack entry through TimeTrack's public read port
 * (`TimeEntryQueryInterface::find()`, TimeTrack >= 1.35; the void mark since 2.5). The port hydrates arrays, so the
 * answer is what the database holds now, never a stale entity of an identity map (worker mode). It returns no ownerless
 * or anonymised entry: those answer null (and are never reported gone, audit ZFT-v-L1). Registered by the extension with TimeTrack >= 2.5; `$query` is null when the
 * host has no such service. Stateless.
 */
final readonly class TimeTrackEntryStateReader implements TimeTrackEntryStateReaderInterface
{
    public function __construct(
        private ?TimeEntryQueryInterface $query = null,
        // Since 3.9.1 (audit ZFT-v-L1): TimeTrack's entry store (its TimeEntryRepositoryInterface service); used only
        // when it can look an entry up by id (FindableTimeEntryRepositoryInterface), to confirm an entry is gone.
        private ?object $store = null,
    ) {
    }

    public function available(): bool
    {
        return $this->query instanceof TimeEntryQueryInterface;
    }

    public function current(string $entryId): ?TimeTrackEntryState
    {
        $record = $this->query?->find($entryId);
        if (!$record instanceof TimeEntryRecord) {
            return null;
        }

        return new TimeTrackEntryState($record->entry->taskIdOrNull(), $record->entry->durationSeconds, $record->isVoided(), $record->createdAt);
    }

    /**
     * Gone only when the read port does not return it **and** the store finds no row by id (which also sees ownerless
     * and anonymised entries). A store's identity map may still hold an entry deleted by a bulk statement: that answers
     * "not gone", which only keeps a ledger row.
     */
    public function gone(string $entryId): bool
    {
        return $this->query instanceof TimeEntryQueryInterface
            && $this->store instanceof FindableTimeEntryRepositoryInterface
            && !$this->query->find($entryId) instanceof TimeEntryRecord
            && !$this->store->findById($entryId) instanceof TimeEntry;
    }
}
