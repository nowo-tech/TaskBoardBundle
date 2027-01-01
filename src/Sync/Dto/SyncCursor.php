<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Dto;

use DateTimeImmutable;
use DateTimeInterface;

use function array_slice;
use function is_array;

/**
 * Since 1.23: where a run stopped — stored on the connection and the run row, never user input, no secret.
 */
final readonly class SyncCursor
{
    /** The most pending dependencies a cursor carries. */
    public const MAX_PENDING = 1000;

    /**
     * @param list<array{0: string, 1: string, 2: string}> $pendingDependencies [task id, other external id, type] of
     *                                                                          relations whose other task was not synced yet
     */
    public function __construct(
        public string $runId,
        public SyncPhase $phase = SyncPhase::Tasks,
        public ?string $providerCursor = null,
        public ?DateTimeImmutable $updatedSince = null,
        public ?DateTimeImmutable $highWatermark = null,
        public int $pagesDone = 0,
        public SyncMode $mode = SyncMode::Initial,
        public array $pendingDependencies = [],
        /** Since audit EG-L2: tasks seen by the run so far (across its slices). */
        public int $tasksSeen = 0,
        /** Since audit EG-L2: the most task pages this run reads (0: the configured default). */
        public int $pageCap = 0,
        /** Since 1.25: start of the next time window to read (time phase). */
        public ?DateTimeImmutable $timeWindowStart = null,
        /** Since 1.25: the assignee chunk of that window. */
        public int $timeChunk = 0,
        /** Since 1.25: the time mode chosen at the start of the time phase. */
        public ?string $timeMode = null,
        /** Since 1.25 (audit FP-L4): where the current window and chunk continue (after its last delivered split). */
        public ?DateTimeImmutable $timeSplitStart = null,
        /** Since 1.25 (audit FP-L4): the split length in seconds the window was halved to (0 = the whole window). */
        public int $timeSplitSeconds = 0,
        /**
         * Since 3.31.1 (audit ZQU-v2-L3): the slice ended before the backlog drain (its time was spent): the next slice
         * drains without scanning for deletions again. Since 3.35.1 also with the phase `done`: the run's tasks and
         * tracked time are in, and the next slice goes on with the details left.
         */
        public bool $drainPending = false,
        /** Since 3.35.1: slices of details in a row that kept nothing new (the run ends after a few of them). */
        public int $drainStalls = 0,
        /** Since 3.35.1: the least the backlog could still ask for so far; null before the first drain. */
        public ?int $drainLeast = null,
        /** Since 3.35.1: comments, files and checklist subtasks the run had stored when its last drain ended. */
        public int $drainStored = 0,
        /** Since 3.35.1: the last slices read the tasks changed since the import; the next one is for the details. */
        public bool $caughtUp = false,
        /**
         * Since 3.35.1: what the run was asked for, so that whoever goes on with it does the same ({@see SyncOptions::continuing()});
         * null: a run of an earlier version, which did not keep it.
         */
        public ?bool $createOnly = null,
        public bool $timeEntries = false,
        public ?DateTimeImmutable $timeFrom = null,
        public bool $timeFallbackPerTask = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'runId'               => $this->runId,
            'phase'               => $this->phase->value,
            'providerCursor'      => $this->providerCursor,
            'updatedSince'        => $this->updatedSince?->format(DateTimeInterface::ATOM),
            'highWatermark'       => $this->highWatermark?->format(DateTimeInterface::ATOM),
            'pagesDone'           => $this->pagesDone,
            'mode'                => $this->mode->value,
            'pendingDependencies' => array_slice($this->pendingDependencies, 0, self::MAX_PENDING),
            'tasksSeen'           => $this->tasksSeen,
            'pageCap'             => $this->pageCap,
            'timeWindowStart'     => $this->timeWindowStart?->format(DateTimeInterface::ATOM),
            'timeChunk'           => $this->timeChunk,
            'timeMode'            => $this->timeMode,
            'timeSplitStart'      => $this->timeSplitStart?->format(DateTimeInterface::ATOM),
            'timeSplitSeconds'    => $this->timeSplitSeconds,
            'drainPending'        => $this->drainPending,
            'drainStalls'         => $this->drainStalls,
            'drainLeast'          => $this->drainLeast,
            'drainStored'         => $this->drainStored,
            'caughtUp'            => $this->caughtUp,
            'createOnly'          => $this->createOnly,
            'timeEntries'         => $this->timeEntries,
            'timeFrom'            => $this->timeFrom?->format(DateTimeInterface::ATOM),
            'timeFallbackPerTask' => $this->timeFallbackPerTask,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $pending = [];
        foreach (is_array($data['pendingDependencies'] ?? null) ? $data['pendingDependencies'] : [] as $item) {
            if (is_array($item) && isset($item[0], $item[1], $item[2])) {
                $pending[] = [SyncValues::string($item[0]), SyncValues::string($item[1]), SyncValues::string($item[2])];
            }
        }
        $cursor = $data['providerCursor'] ?? null;

        return new self(
            runId: SyncValues::string($data['runId'] ?? ''),
            phase: SyncPhase::tryFrom(SyncValues::string($data['phase'] ?? '')) ?? SyncPhase::Tasks,
            providerCursor: $cursor === null ? null : SyncValues::string($cursor),
            updatedSince: SyncValues::date($data['updatedSince'] ?? null),
            highWatermark: SyncValues::date($data['highWatermark'] ?? null),
            pagesDone: SyncValues::int($data['pagesDone'] ?? 0),
            mode: SyncMode::tryFrom(SyncValues::string($data['mode'] ?? '')) ?? SyncMode::Initial,
            pendingDependencies: array_slice($pending, 0, self::MAX_PENDING),
            tasksSeen: SyncValues::int($data['tasksSeen'] ?? 0),
            pageCap: SyncValues::int($data['pageCap'] ?? 0),
            timeWindowStart: SyncValues::date($data['timeWindowStart'] ?? null),
            timeChunk: SyncValues::int($data['timeChunk'] ?? 0),
            timeMode: isset($data['timeMode']) ? SyncValues::string($data['timeMode']) : null,
            timeSplitStart: SyncValues::date($data['timeSplitStart'] ?? null),
            timeSplitSeconds: SyncValues::int($data['timeSplitSeconds'] ?? 0),
            drainPending: ($data['drainPending'] ?? false) === true,
            drainStalls: SyncValues::int($data['drainStalls'] ?? 0),
            drainLeast: isset($data['drainLeast']) ? SyncValues::int($data['drainLeast']) : null,
            drainStored: SyncValues::int($data['drainStored'] ?? 0),
            caughtUp: ($data['caughtUp'] ?? false) === true,
            createOnly: isset($data['createOnly']) ? $data['createOnly'] === true : null,
            timeEntries: ($data['timeEntries'] ?? false) === true,
            timeFrom: SyncValues::date($data['timeFrom'] ?? null),
            timeFallbackPerTask: ($data['timeFallbackPerTask'] ?? false) === true,
        );
    }
}
