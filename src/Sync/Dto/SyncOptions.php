<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Dto;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;

/**
 * Since 1.23: the options of one run.
 */
final readonly class SyncOptions
{
    /**
     * @param object $actor the user the writes, the change history and the run are attributed to
     * @param int|null $maxPages a time slice: stop with status Paused after this many task pages
     * @param int|null $timeBudgetSeconds idem, checked between pages
     */
    public function __construct(
        public object $actor,
        public SyncTrigger $trigger = SyncTrigger::Manual,
        public bool $full = false,
        public bool $dryRun = false,
        public bool $createMissingColumns = true,
        public ?string $fallbackColumnId = null,
        public bool $importComments = true,
        public bool $importAttachments = true,
        public bool $archiveRemoteDeletions = true,
        public bool $allowMassArchive = false,
        public ?int $maxPages = null,
        public ?int $timeBudgetSeconds = null,
        /** Since 1.25: refresh the people directory and resolve people through it (when the provider has people). */
        public bool $people = true,
        /** Since 1.25: a first import is refused (`people_mapping_required`) until the People step was saved. */
        public bool $requirePeopleMapping = false,
        /** Since 1.25: run the `time_entries` phase (needs `sync.time_entries.sink`). */
        public bool $timeEntries = false,
        /** Since 1.25: start of the first time window (null = the board's oldest task). */
        public ?DateTimeImmutable $timeFrom = null,
        /** Since 1.25: member token only — read the legacy per-task intervals (explicit action, never automatic). */
        public bool $timeFallbackPerTask = false,
        /** Since 1.25: import watchers in this run (also needs `sync.watchers.enabled` and the provider's data). */
        public bool $watchers = true,
        /** Since 1.25: import checklists as subtasks in this run (also needs `sync.checklists.enabled`). */
        public bool $checklists = true,
        /**
         * Since 3.2.0 (CU-2, Q-CU-8 *Add new only*): only tasks not imported yet are created; tasks already imported are
         * left untouched (counted as unchanged) and remote deletions are not archived.
         */
        public bool $createOnly = false,
        /**
         * Since 3.26.0 (Q-IU-6): tag each task "list:<name>" in this run; null: the global `sync.list_as_tag`. Read from the
         * connection ({@see TaskBoardConnection::listAsTag()}) set by an import plan.
         */
        public ?bool $listAsTag = null,
    ) {
    }

    /**
     * Since 3.35.1: these options for the next slice of a run that was started with its own: *Add new only* and tracked time
     * hold until the run ends, whoever goes on with it. A run of an earlier version did not keep them: nothing changes.
     */
    public function continuing(SyncCursor $run): self
    {
        $createOnly = $run->createOnly === true;

        return new self(
            actor: $this->actor,
            trigger: $this->trigger,
            full: $this->full,
            dryRun: $this->dryRun,
            createMissingColumns: $this->createMissingColumns,
            fallbackColumnId: $this->fallbackColumnId,
            importComments: $this->importComments,
            importAttachments: $this->importAttachments,
            archiveRemoteDeletions: !$createOnly && $this->archiveRemoteDeletions,
            allowMassArchive: $this->allowMassArchive,
            maxPages: $this->maxPages,
            timeBudgetSeconds: $this->timeBudgetSeconds,
            people: $this->people,
            requirePeopleMapping: $this->requirePeopleMapping,
            timeEntries: $run->timeEntries || $this->timeEntries,
            timeFrom: $run->timeFrom ?? $this->timeFrom,
            timeFallbackPerTask: $run->timeFallbackPerTask || $this->timeFallbackPerTask,
            watchers: $this->watchers,
            checklists: $this->checklists,
            createOnly: $createOnly || $this->createOnly,
            listAsTag: $this->listAsTag,
        );
    }
}
