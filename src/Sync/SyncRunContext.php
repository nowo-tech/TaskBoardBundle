<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Sync\Dto\FileCounts;
use Nowo\TaskBoardBundle\Sync\Dto\PeopleCounts;
use Nowo\TaskBoardBundle\Sync\Dto\SkipCounts;
use Nowo\TaskBoardBundle\Sync\Dto\SyncConflict;
use Nowo\TaskBoardBundle\Sync\Dto\SyncCursor;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncMode;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncPhase;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Dto\TimeCounts;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncField;
use Nowo\TaskBoardBundle\Sync\Hook\StoredAttachment;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface;

use function array_filter;
use function array_values;
use function in_array;
use function str_starts_with;

use const ARRAY_FILTER_USE_KEY;

/**
 * @internal since 1.23: the mutable state of one run slice (the service itself is stateless)
 */
final class SyncRunContext
{
    public int $created             = 0;
    public int $updated             = 0;
    public int $unchanged           = 0;
    public int $archived            = 0;
    public int $restored            = 0;
    public int $columnsCreated      = 0;
    public int $dependenciesCreated = 0;
    public int $commentsCreated     = 0;
    public int $commentsUpdated     = 0;
    public int $skipReadOnly        = 0;
    public int $skipElsewhere       = 0;
    public int $skipLocallyDeleted  = 0;
    public int $skipLocallyArchived = 0;
    public int $skipRepeated        = 0;
    public int $filesCopied         = 0;
    public int $filesReused         = 0;
    public int $filesRefused        = 0;
    public int $bytes               = 0;
    public int $pagesDone           = 0;
    public int $tasksSeen           = 0;
    /** Since audit EG-L2: the most task pages of the run (0: the configured default). */
    public int $pageCap = 0;
    /** Since audit EG-I11: the task list stopped advancing; the watermark must not move past unseen tasks. */
    public bool $pagingStopped = false;
    /** Since 3.35.1: the run failed because it, or this slice, has read its most task pages. */
    public bool $pageCapped = false;

    /**
     * Since 1.27.0: tasks the sync itself completed on this page (a provider's done date may be applied to them).
     *
     * @var array<string, true>
     */
    public array $completedBySync            = [];
    public bool $filesBlocked                = false;
    public ?string $refusalCode              = null;
    public ?int $retryAfter                  = null;
    public ?int $total                       = null;
    public ?string $providerCursor           = null;
    public SyncPhase $phase                  = SyncPhase::Tasks;
    public ?DateTimeImmutable $highWatermark = null;

    /** @var list<SyncConflict> */
    public array $conflicts = [];

    /** @var list<SyncError> */
    public array $warnings = [];

    /** @var list<SyncError> */
    public array $errors = [];

    /** @var array<string, true> external ids seen by this slice */
    public array $seen = [];

    /** @var list<array{0: string, 1: string, 2: string}> [task id, other external id, type or "parent"] */
    public array $pending = [];

    /** @var list<array{0: string, 1: string, 2: string}> [event, task id, external id] dispatched after commit */
    public array $taskEvents = [];

    /** @var array<string, StoredAttachment> inline images stored by this slice, by task id and key (not yet flushed) */
    public array $images = [];

    /** @var array<string, int> highest position per column id ('' = no column) */
    public array $positions = [];

    /** @var list<array{0: Task, 1: StoredAttachment}> files to delete from the host's storage once the page is flushed */
    public array $fileDeletes = [];

    /** @var array<string, int> since 1.25: people / checklist / time counters (split into {@see SyncReport::$people}, {@see SyncReport::$time} and {@see SyncReport::$stats}) */
    public array $stats = [];

    /** @var array<string, int> since 1.25: tasks per column after the run */
    public array $perColumn = [];

    /** Since 1.25: the run's people directory id (null = no people phase). */
    public ?string $directoryId = null;

    /** Since 1.25: time phase state. */
    public ?DateTimeImmutable $timeWindowStart = null;

    public int $timeChunk = 0;

    /** Since 1.25 (audit FP-L4): the split position inside the current window and chunk. */
    public ?DateTimeImmutable $timeSplitStart = null;

    public int $timeSplitSeconds = 0;

    public ?string $timeMode = null;

    /** Since 3.31.1 (audit ZQU-v2-L3): the slice paused before the backlog drain; the next one drains first. */
    public bool $drainPending = false;

    /** Since 3.35.1: {@see SyncCursor::$drainStalls}. */
    public int $drainStalls = 0;

    /** Since 3.35.1: {@see SyncCursor::$drainLeast}. */
    public ?int $drainLeast = null;

    /** Since 3.35.1: {@see SyncCursor::$drainStored}. */
    public int $drainStored = 0;

    /** Since 3.35.1: {@see SyncCursor::$caughtUp}. */
    public bool $caughtUp = false;

    /** Since 3.35.1: this slice brought the run to its end (tasks and tracked time), whatever details are left. */
    public bool $completed = false;

    /** Since 3.35.1: the step shown ({@see SyncProgress}), the page's tasks not finished yet and the last advance. */
    public string $step = SyncProgress::TASKS;

    public int $pageLeft = 0;

    public ?DateTimeImmutable $progressAt = null;

    /** Since 3.35.1: the Unix time the progress was last written (at most one write every few seconds). */
    public int $progressWrittenAt = 0;

    /**
     * Since 3.35.1: what the run had spent of its per-run budgets when this slice started, for a slice that only reads
     * pending details (it gets the budgets of a new run, as the next run would).
     *
     * @var array<string, int>
     */
    public array $spentBefore = [];

    /**
     * Since 1.27.0 (TB-SYNC-3): the board's custom field definitions loaded or created on this page (remote id =>
     * entity); cleared with the entity manager after each page.
     *
     * @var array<string, TaskSyncField>
     */
    public array $fields = [];

    /**
     * Since 3.3.0 (CU-3): the native fields of this run's provider fields (remote id => the native field's id, null when
     * it cannot be used, its dropdown option map, whether the field is not imported at all this run, and whether its tasks
     * are deferred to the next run); ids only, kept for the whole run.
     *
     * @var array<string, array{id: string|null, options: array<string, string|null>, skip: bool, defer: bool}>
     */
    public array $nativeFields = [];

    /**
     * Since 1.28.0: the workspace's task types of this slice; null until asked.
     *
     * @var array<string, string>|null
     */
    public ?array $taskTypes = null;

    /**
     * Since 1.28.0: the e-mail path's answer per user, for this slice.
     *
     * @var array<string, bool>
     */
    public array $writableUsers = [];

    /** Since 3.31.0 (ClickUp P1): `sync.backlog.enabled` and not a dry run: what a budget leaves unread is deferred. */
    public bool $backlogOn = false;

    /**
     * Since 3.31.0 (ClickUp P1): what this slice deferred, written to the backlog after each page and after the drain.
     *
     * @var array<string, SyncBacklogRequest>
     */
    public array $deferred = [];

    /**
     * Since 3.31.0 (ClickUp P1): while the backlog is drained, the comments cursor each revisited task resumes from.
     *
     * @var array<string, string>
     */
    public array $commentCursors = [];

    /** Since 3.31.0 (ClickUp P1): a backlog drain is revisiting a task (its status history is not asked again). */
    public bool $revisiting = false;

    public function __construct(
        public string $runId,
        public TaskBoard $board,
        public TaskBoardConnection $connection,
        public TaskProviderInterface $provider,
        public ProviderCredential $credential,
        public SyncOptions $options,
        public object $actor,
        public SyncMode $mode,
        public ?DateTimeImmutable $updatedSince,
        public DateTimeImmutable $startedAt,
        public string $scope,
        public int $budgetBytes,
    ) {
    }

    /**
     * Counters carried over from the earlier slices of the same run.
     */
    public function resumeFrom(SyncReport $previous): void
    {
        // @igor-ignore - Built per sync run, not a shared service.
        $this->created = $previous->created;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->updated = $previous->updated;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->unchanged = $previous->unchanged;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->archived = $previous->archived;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->restored = $previous->restored;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->columnsCreated = $previous->columnsCreated;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->dependenciesCreated = $previous->dependenciesCreated;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->commentsCreated = $previous->commentsCreated;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->commentsUpdated = $previous->commentsUpdated;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->skipReadOnly = $previous->skips->readOnly;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->skipElsewhere = $previous->skips->elsewhere;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->skipLocallyDeleted = $previous->skips->locallyDeleted;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->skipLocallyArchived = $previous->skips->locallyArchived;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->skipRepeated = $previous->skips->repeated;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->filesCopied = $previous->files->copied;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->filesReused = $previous->files->reused;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->filesRefused = $previous->files->refused;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->bytes = $previous->files->bytes;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->conflicts = $previous->conflicts;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->warnings = $previous->warnings;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->total = $previous->total;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->startedAt = $previous->startedAt;
        // @igor-ignore - Built per sync run, not a shared service.
        $this->stats = $previous->stats + $previous->people->toCounters() + $previous->time->toCounters();
    }

    /** Since 1.25: one counter of {@see self::$stats} (0 when absent). */
    public function stat(string $name): int
    {
        return $this->stats[$name] ?? 0;
    }

    /** Since 1.25: adds to a counter of {@see self::$stats}. */
    public function count(string $name, int $by = 1): void
    {
        // @igor-ignore - Built per sync run, not a shared service.
        $this->stats[$name] = ($this->stats[$name] ?? 0) + $by;
    }

    /** Since 3.35.1: what counts against a per-run budget (a counter of {@see self::$stats}, or `bytes`). */
    public function spent(string $name): int
    {
        return ($name === 'bytes' ? $this->bytes : $this->stat($name)) - ($this->spentBefore[$name] ?? 0);
    }

    /** Since 3.35.1: the per-run budgets start again. */
    public function renewBudgets(): void
    {
        // @igor-ignore - Built per sync run, not a shared service.
        $this->spentBefore = ['bytes' => $this->bytes] + $this->stats;
    }

    /** Since 3.35.1: takes back warnings that no longer hold (the backlog's, at each drain). */
    public function withdraw(string ...$codes): void
    {
        // @igor-ignore - Built per sync run, not a shared service.
        $this->warnings = array_values(array_filter($this->warnings, static fn (SyncError $warning): bool => !in_array($warning->code, $codes, true)));
    }

    /**
     * Since 3.31.0 (ClickUp P1): something a per-run budget leaves unread goes to the backlog (nothing without
     * `sync.backlog.enabled` or on a dry run: the run then behaves as before 3.31.0).
     */
    public function defer(SyncBacklogKind $kind, string $itemId, ?string $cursor = null, ?string $remoteMarker = null, string $scopeKey = ''): void
    {
        if (!$this->backlogOn) {
            return;
        }
        $request = new SyncBacklogRequest($kind, $itemId, $scopeKey, $cursor, $remoteMarker);
        // @igor-ignore - Built per sync run, not a shared service.
        $this->deferred[$request->key()] = $request;
    }

    /**
     * @param array<string, string> $params
     */
    public function warn(string $code, array $params = []): void
    {
        foreach ($this->warnings as $warning) {
            if ($warning->code === $code && $warning->params === $params) {
                return;
            }
        }
        // @igor-ignore - Built per sync run, not a shared service.
        $this->warnings[] = new SyncError($code, $params);
    }

    public function cursor(): SyncCursor
    {
        return new SyncCursor(
            runId: $this->runId,
            phase: $this->phase,
            providerCursor: $this->providerCursor,
            updatedSince: $this->updatedSince,
            highWatermark: $this->highWatermark,
            pagesDone: $this->pagesDone,
            mode: $this->mode,
            pendingDependencies: $this->pending,
            tasksSeen: $this->tasksSeen,
            pageCap: $this->pageCap,
            timeWindowStart: $this->timeWindowStart,
            timeChunk: $this->timeChunk,
            timeMode: $this->timeMode,
            timeSplitStart: $this->timeSplitStart,
            timeSplitSeconds: $this->timeSplitSeconds,
            drainPending: $this->drainPending,
            drainStalls: $this->drainStalls,
            drainLeast: $this->drainLeast,
            drainStored: $this->drainStored,
            caughtUp: $this->caughtUp,
            createOnly: $this->options->createOnly,
            timeEntries: $this->options->timeEntries,
            timeFrom: $this->options->timeFrom,
            timeFallbackPerTask: $this->options->timeFallbackPerTask,
        );
    }

    public function report(SyncStatus $status, ?DateTimeImmutable $syncedAt = null): SyncReport
    {
        return new SyncReport(
            runId: $this->runId,
            boardId: $this->board->getId(),
            provider: $this->provider->id(),
            mode: $this->mode,
            status: $status,
            dryRun: $this->options->dryRun,
            created: $this->created,
            updated: $this->updated,
            unchanged: $this->unchanged,
            archived: $this->archived,
            restored: $this->restored,
            skips: new SkipCounts($this->skipReadOnly, $this->skipElsewhere, $this->skipLocallyDeleted, $this->skipLocallyArchived, $this->skipRepeated),
            conflicts: $this->conflicts,
            columnsCreated: $this->columnsCreated,
            dependenciesCreated: $this->dependenciesCreated,
            commentsCreated: $this->commentsCreated,
            commentsUpdated: $this->commentsUpdated,
            files: new FileCounts($this->filesCopied, $this->filesReused, $this->filesRefused, $this->bytes),
            warnings: $this->warnings,
            errors: $this->errors,
            cursor: $status->isResumable() ? $this->cursor() : null,
            refusalCode: $this->refusalCode,
            retryAfterSeconds: $this->retryAfter,
            pagesDone: $this->pagesDone,
            total: $this->total,
            startedAt: $this->startedAt,
            syncedAt: $syncedAt,
            stats: array_filter($this->stats, static fn (string $name): bool => !str_starts_with($name, PeopleCounts::PREFIX) && !str_starts_with($name, TimeCounts::PREFIX), ARRAY_FILTER_USE_KEY),
            perColumn: $this->perColumn,
            people: PeopleCounts::fromCounters($this->stats),
            time: TimeCounts::fromCounters($this->timeMode, $this->stats),
            progress: new SyncProgress($status === SyncStatus::Succeeded ? SyncProgress::DONE : $this->step, $this->pageLeft, $this->progressAt),
        );
    }
}
