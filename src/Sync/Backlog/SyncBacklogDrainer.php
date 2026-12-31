<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderAnswerException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderBadRequestException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Http\ProviderRateBudget;
use Nowo\TaskBoardBundle\Sync\Provider\BulkStatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\StatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Sync\SyncProgressRecorder;
use Nowo\TaskBoardBundle\Sync\SyncRunContext;
use Nowo\TaskBoardBundle\Sync\SyncTaskDetailsWriter;
use Nowo\TaskBoardBundle\Sync\SyncTaskWriter;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Random\Randomizer;
use Symfony\Component\Clock\NativeClock;
use Throwable;

use function array_chunk;
use function array_diff;
use function array_filter;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function ceil;
use function count;
use function in_array;
use function log;
use function max;
use function min;
use function usort;

/**
 * Since 3.31.0 (ClickUp complete import, P1): drains a connection's backlog at the end of every run (incremental runs
 * included, never a dry run), oldest first, within `sync.backlog.max_items_per_run` units: one unit is one task
 * revisited (one detail request, then what its comments, threads, files and checklists need within the run's own
 * budgets) or one status-history request (100 tasks with a bulk provider). The per-run budgets are budgets, no longer
 * totals: what a run leaves goes back to the backlog with its cursor (compare-and-set) and the next run goes on.
 *
 * A provider error on a row counts an attempt (`max_attempts`, then unavailable for a day); a rate limit stops the drain
 * (the rows stay pending; `backlog_rate_limited`), and so does the run's time budget (`SyncOptions::$timeBudgetSeconds`,
 * the slice's deadline: the rows stay pending for the next run). The drain heartbeats the run every
 * {@see self::HEARTBEAT_EVERY} units. Any other error ends the drain with `backlog_failed` (the class is logged, never the
 * message): the drain never fails the run. Stateless (worker mode): the run state is the {@see SyncRunContext}.
 *
 * @internal
 */
final readonly class SyncBacklogDrainer
{
    public const STAT_DRAINED = 'backlog.drained';

    public const STAT_REMAINING = 'backlog.remaining';

    /** Since 3.35.1: the run reads time in status task by task (the bulk answer could not be used). */
    public const STAT_ONE_BY_ONE = 'statusHistory.oneByOne';

    /** Since 3.35.1: the provider refused the request (HTTP 400). */
    public const BAD_REQUEST = 'bad_request';

    /** Since audit ZQU-M2: the error code of a task the bulk answer left out. */
    public const NOT_ANSWERED = 'not_answered';

    /** Since audit ZQU-v-L1: a row read again that the run deferred with the same cursor and remote date. */
    public const NO_PROGRESS = 'no_progress';

    /** Since audit ZQU-v-L3: a task a narrowed-down chunk did not reach (request cap or deadline). */
    public const NARROW_STOPPED = 'narrow_stopped';

    /** Revisits between two entity manager clears. */
    private const CLEAR_EVERY = 20;

    /** Since audit ZQU-M3: units between two heartbeats of the run (its lock and its progress). */
    public const HEARTBEAT_EVERY = 10;

    private Randomizer $randomizer;

    public function __construct(
        private SyncBacklog $backlog,
        private SyncTaskWriter $writer,
        private SyncTaskDetailsWriter $details,
        private SyncStore $store,
        private ?ProviderRateBudget $budget = null,
        private LoggerInterface $logger = new NullLogger(),
        private ClockInterface $clock = new NativeClock(),
        private int $maxItemsPerRun = 200,
        private int $maxAttempts = 5,
        private int $retrySeconds = 3600,
        // Since 3.32.0 (audit ZQU-v3, info): picks the probe of each refused half (null: a secure randomizer).
        ?Randomizer $randomizer = null,
        // Since 3.35.1: says how many details are left while the drain runs.
        private ?SyncProgressRecorder $progress = null,
    ) {
        $this->randomizer = $randomizer ?? new Randomizer();
    }

    /** Writes what the run deferred so far (after a committed page, and after the drain). Nothing on a dry run. */
    public function flush(SyncRunContext $ctx): void
    {
        if ($ctx->deferred === [] || $ctx->options->dryRun) {
            return;
        }
        $this->backlog->defer($ctx->connection->getId(), array_values($ctx->deferred), $this->clock->now());
        $ctx->deferred = [];
    }

    /**
     * Drains the due rows within the run's units, then writes what the drain deferred and says what remains.
     *
     * @param Closure(): void $clear clears the entity manager and reloads the run's board and connection
     * @param (Closure(): void)|null $heartbeat since audit ZQU-M3: the run's heartbeat (lock and progress), every
     *                                          {@see self::HEARTBEAT_EVERY} units
     * @param int|null $deadline since audit ZQU-M3: the Unix time the drain stops at (the rows left stay pending)
     *
     * @return SyncBacklogDrain|null since 3.35.1: what the drain did; null when there was none to do (a dry run, no backlog)
     */
    public function drain(SyncRunContext $ctx, Closure $clear, ?Closure $heartbeat = null, ?int $deadline = null): ?SyncBacklogDrain
    {
        if ($ctx->options->dryRun || !$ctx->backlogOn) {
            return null;
        }
        $this->flush($ctx);
        $ctx->withdraw('backlog_rate_limited', 'backlog_failed', 'backlog_pending', 'backlog_unavailable');
        $drain        = new SyncBacklogDrain(max(0, $this->maxItemsPerRun), $heartbeat, $deadline);
        $connectionId = $ctx->connection->getId();
        $start        = $this->clock->now();
        // Since 3.35.1: once per row; no version since then writes this code for a time in status.
        $this->backlog->forgive($connectionId, SyncBacklogKind::StatusHistory, ProviderErrorCode::InvalidResponse->value, $start);
        if ($this->measure($ctx, $drain) > 0) {
            $ctx->stats[SyncReport::DETAILS_SINCE] ??= $start->getTimestamp();
            $this->progress?->enter($ctx, SyncProgress::DETAILS);
        }
        try {
            // Since 3.35.1: neither kind of work waits for the other to end: with both due, the time in status gets half of
            // the slice first (100 tasks per request), the revisits the rest, and what they leave goes back to the former.
            $shared = $drain->units > 1 && $this->backlog->due($connectionId, [SyncBacklogKind::StatusHistory], $start, 1) !== []
                && $this->backlog->due($connectionId, $this->revisitKinds(), $start, 1) !== [];
            if ($shared) {
                $drain->halve($start->getTimestamp());
                $this->statusHistories($ctx, $drain);
                $drain->whole();
            }
            $this->revisitTasks($ctx, $drain, $clear);
            // What the revisits deferred (a task's threads past the run's budget) is written before the next step.
            $this->flush($ctx);
            $this->statusHistories($ctx, $drain);
        } catch (RateLimitedException $exception) {
            $drain->retryAfter = $exception->retryAfterSeconds;
        } catch (Throwable $exception) {
            // Audit ZQU-L4: whatever else goes wrong ends the drain, never the run; the rows stay as they were.
            $ctx->warn('backlog_failed');
            $this->logger->warning('TaskBoard sync backlog drain failed', ['bundle' => 'nowo_task_board', 'board_id' => $ctx->board->getId(), 'exception' => $exception::class]);
            $ctx->deferred = [];
            $clear();
        }
        $ctx->commentCursors = [];
        $this->flush($ctx);
        $this->measure($ctx, $drain);

        return $drain;
    }

    /**
     * Since 3.35.1: what the run says when it ends (or waits for nobody) with rows left. Nothing is reported as imported
     * while the backlog still holds rows, and "the next runs continue" is said only of rows a run will read: not of those
     * the provider refuses.
     */
    public function conclude(SyncRunContext $ctx, bool $rateLimited): void
    {
        $unavailable = 0;
        foreach ($this->backlog->waiting($ctx->connection->getId(), $this->clock->now()) as $entry) {
            $unavailable += $entry['unavailable'] ? $entry['count'] : 0;
        }
        $pending = $ctx->stat(self::STAT_REMAINING) - $unavailable;
        if ($rateLimited) {
            $ctx->warn('backlog_rate_limited');
        }
        if ($pending > 0) {
            $ctx->warn('backlog_pending', ['%count%' => (string) $pending]);
        }
        if ($unavailable > 0) {
            $ctx->warn('backlog_unavailable', ['%count%' => (string) $unavailable]);
        }
    }

    /** Since 3.35.1: the counters the progress is read from. Returns the rows due now. */
    private function measure(SyncRunContext $ctx, ?SyncBacklogDrain $drain = null): int
    {
        $now          = $this->clock->now();
        $connectionId = $ctx->connection->getId();
        $revisits     = $this->backlog->load($connectionId, $this->revisitKinds(), $now);
        $histories    = $this->backlog->load($connectionId, [SyncBacklogKind::StatusHistory], $now)['rows'];

        $ctx->stats[self::STAT_REMAINING]          = $this->backlog->remaining($connectionId);
        $ctx->stats[SyncReport::DETAILS_DUE]       = $revisits['rows'] + $histories;
        $ctx->stats[SyncReport::DETAILS_DUE_UNITS] = $revisits['tasks'] + (int) ceil($histories / ($ctx->stat(self::STAT_ONE_BY_ONE) > 0 ? 1 : SyncBacklogKind::StatusHistory->itemsPerRequest()));
        if ($drain instanceof SyncBacklogDrain && $drain->spent > 0) {
            $ctx->count(SyncReport::DETAILS_UNITS, $drain->spent - $drain->counted);
            $drain->counted                        = $drain->spent;
            $ctx->stats[SyncReport::DETAILS_UNTIL] = $now->getTimestamp();
        }

        return $ctx->stats[SyncReport::DETAILS_DUE];
    }

    /**
     * Since 3.35.1: the kinds read by revisiting their task.
     *
     * @return list<SyncBacklogKind>
     */
    private function revisitKinds(): array
    {
        return array_values(array_filter(SyncBacklogKind::live(), static fn (SyncBacklogKind $kind): bool => $kind->revisitsTask()));
    }

    /**
     * The report's "Still pending" section: per kind, the rows not read yet, the oldest one and the minutes the drain
     * needs at the token's rate. Since 3.35.1 also how many wait for their next attempt and when that is, the reasons, and
     * with the latest run's `$report` the minutes at the pace it measured.
     *
     * @return list<SyncBacklogSummary>
     */
    public function summary(TaskBoardConnection $connection, ?SyncReport $report = null): array
    {
        $waiting = [];
        foreach ($this->backlog->waiting($connection->getId(), $this->clock->now()) as $entry) {
            $of = $waiting[$entry['kind']->value] ?? ['waiting' => 0, 'nextAt' => null, 'pending' => [], 'unavailable' => []];
            $of['waiting'] += $entry['unavailable'] ? 0 : $entry['count'];
            $of['nextAt']                                                          = $of['nextAt'] instanceof DateTimeImmutable ? min($of['nextAt'], $entry['nextAt']) : $entry['nextAt'];
            $of[$entry['unavailable'] ? 'unavailable' : 'pending'][$entry['code']] = $entry['count'];
            $waiting[$entry['kind']->value]                                        = $of;
        }
        $perMinute = $this->budget instanceof ProviderRateBudget ? $this->budget->allowed($connection->getProvider() . ':' . $connection->getConnectionRef()) : 90;
        $lines     = [];
        foreach ($this->backlog->counts($connection->getId()) as $entry) {
            $requests = (int) ceil($entry['count'] / $entry['kind']->itemsPerRequest());
            $lines[]  = new SyncBacklogSummary(
                $entry['kind'],
                $entry['count'],
                $entry['unavailable'],
                $entry['oldestItem'],
                $entry['oldestAt'],
                max(1, (int) ceil($requests / max(1, $perMinute))),
                waiting: $waiting[$entry['kind']->value]['waiting'] ?? 0,
                nextAttemptAt: $waiting[$entry['kind']->value]['nextAt'] ?? null,
                waitingReasons: $waiting[$entry['kind']->value]['pending'] ?? [],
                unavailableReasons: $waiting[$entry['kind']->value]['unavailable'] ?? [],
                measuredMinutes: $report?->detailsMinutes($this->unitsOf($entry['kind'], max(0, $entry['count'] - $entry['unavailable'] - ($waiting[$entry['kind']->value]['waiting'] ?? 0)), $report)),
            );
        }
        usort($lines, static fn (SyncBacklogSummary $a, SyncBacklogSummary $b): int => [$a->oldestAt, $a->kind->value] <=> [$b->oldestAt, $b->kind->value]);

        return $lines;
    }

    /**
     * Since 3.31.1 (audit ZQU-v2-L3): whether the drain has rows due now (the run's own deferred needs written first).
     */
    public function hasDue(SyncRunContext $ctx): bool
    {
        $this->flush($ctx);

        return $this->measure($ctx) > 0;
    }

    /** Since 3.35.1: the requests `$rows` rows of a kind take, as the run reads them. */
    private function unitsOf(SyncBacklogKind $kind, int $rows, SyncReport $report): int
    {
        return (int) ceil($rows / ($report->stat(self::STAT_ONE_BY_ONE) > 0 ? 1 : $kind->itemsPerRequest()));
    }

    /**
     * @param Closure(): void $clear
     */
    private function revisitTasks(SyncRunContext $ctx, SyncBacklogDrain $drain, Closure $clear): void
    {
        $rows = $drain->units > 0 ? $this->backlog->due($ctx->connection->getId(), $this->revisitKinds(), $this->clock->now(), $drain->units * 5) : [];
        /** @var array<string, list<SyncBacklogRow>> $byTask */
        $byTask = [];
        foreach ($rows as $row) {
            $byTask[$row->itemId][] = $row;
        }
        $done = 0;
        foreach ($byTask as $taskId => $taskRows) {
            if (!$this->next($ctx, $drain)) {
                break;
            }
            // Audit ZQU-L2: a task whose every row waits for a budget this run already spent is not revisited (its rows
            // are left as they are, no unit spent), so it does not hold up the tasks behind it.
            if ($this->budgetsSpent($ctx, $taskRows)) {
                continue;
            }
            $drain->spend();
            $this->revisit($ctx, $drain, (string) $taskId, $taskRows);
            if (++$done % self::CLEAR_EVERY === 0) {
                $clear();
            }
        }
        $clear();
    }

    /** Whether one more unit may be spent: units left, no cancel asked, before the deadline (heartbeats on the way). */
    private function next(SyncRunContext $ctx, SyncBacklogDrain $drain): bool
    {
        if ($drain->available() <= 0 || $this->store->isCancelRequested($ctx->runId)) {
            return false;
        }
        if ($drain->isOver($this->clock->now()->getTimestamp())) {
            return false;
        }
        // Since 3.35.1: between two heartbeats, how many are left, by time.
        if ($drain->spent > 0 && $this->progress?->isDue($ctx) === true) {
            $this->measure($ctx, $drain);
            $this->progress->write($ctx);
        }
        if ($drain->spent > 0 && $drain->spent % self::HEARTBEAT_EVERY === 0 && $drain->beatAt !== $drain->spent) {
            $drain->beatAt = $drain->spent;
            $this->measure($ctx, $drain);
            $drain->heartbeat?->__invoke();
        }

        return true;
    }

    /**
     * @param list<SyncBacklogRow> $rows
     */
    private function budgetsSpent(SyncRunContext $ctx, array $rows): bool
    {
        foreach ($rows as $row) {
            if (!$this->writer->budgetSpent($ctx, $row->kind)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<SyncBacklogRow> $rows the task's rows
     *
     * @throws RateLimitedException
     */
    private function revisit(SyncRunContext $ctx, SyncBacklogDrain $drain, string $taskId, array $rows): void
    {
        $provider = $ctx->provider;
        $item     = $this->store->itemsByExternalIds($ctx->connection, [$taskId])[$taskId] ?? null;
        if (!$item instanceof TaskSyncItem || $item->isTombstone()) {
            // The task left the board (or was never kept): nothing to read for it.
            $this->settle($ctx, $drain, $rows);

            return;
        }
        if (!$provider instanceof TaskDetailProviderInterface) {
            $this->failAll($drain, $rows, 'not_supported', true);

            return;
        }
        $resuming = false;
        foreach ($rows as $row) {
            if ($row->kind === SyncBacklogKind::Comments && $row->cursor !== null) {
                $ctx->commentCursors[$taskId] = $row->cursor;
                $resuming                     = true;
            }
        }
        $before = [];
        foreach ($rows as $row) {
            $before[$row->key()] = $this->writer->budgetSpent($ctx, $row->kind) ? null : $this->stored($ctx, $row->kind);
        }
        try {
            $detail = $provider->fetchTaskDetail($ctx->credential, $taskId);
            if ($detail instanceof RemoteTask && !$this->writer->revisit($ctx, $item, $detail)) {
                $detail = null;
            }
        } catch (RateLimitedException $exception) {
            throw $exception;
        } catch (ProviderException $exception) {
            $this->failAll($drain, $rows, $exception->errorCode->value, $this->refused($exception));

            return;
        } finally {
            unset($ctx->commentCursors[$taskId]);
        }
        $ctx->count('backlog.revisited', $detail instanceof RemoteTask ? 1 : 0);
        // Audit ZQU-L3: a read of older comments (from a cursor) did not read the newest threads: the task's replies row
        // stays as it is, for a revisit from the newest comments.
        $this->settle($ctx, $drain, $resuming ? array_values(array_filter($rows, static fn (SyncBacklogRow $row): bool => $row->kind !== SyncBacklogKind::Replies || isset($ctx->deferred[$row->key()]))) : $rows, $before);
    }

    /**
     * What the run stored so far of what a row of `$kind` asks for. Since 3.35.1 only what is kept counts, not the requests
     * made for it or the bytes read.
     */
    private function stored(SyncRunContext $ctx, SyncBacklogKind $kind): int
    {
        return match ($kind) {
            SyncBacklogKind::ChecklistItems    => $ctx->stat('checklist.created'),
            SyncBacklogKind::AttachmentsDetail => $ctx->filesCopied,
            default                            => $ctx->commentsCreated,
        };
    }

    /** Since 3.35.1: {@see SyncBacklog::left()} of the run's connection. */
    public function left(SyncRunContext $ctx): int
    {
        return $this->backlog->left($ctx->connection->getId(), $this->maxAttempts);
    }

    /**
     * The rows read: each one is done, unless the run deferred the same need again (then its cursor moves). Audit
     * ZQU-v-L1: deferred again with the same cursor and remote date, the read made no progress: one more attempt
     * (`no_progress`), so `max_attempts` ends a row that would come back for ever, unless the revisit stored something of its
     * kind. Since 3.35.1 a new remote date alone is not progress either (the source may change faster than its threads are read:
     * how far they are read starts again with each version), and a row whose budget was
     * already spent when its task was revisited (for another row) stays as it is: nothing was tried for it.
     *
     * @param list<SyncBacklogRow> $rows
     * @param array<string, int|null> $before row key => {@see self::stored()} before the revisit; null: its budget was spent
     */
    private function settle(SyncRunContext $ctx, SyncBacklogDrain $drain, array $rows, array $before = []): void
    {
        $now             = $this->clock->now();
        $ctx->progressAt = $now;
        foreach ($rows as $row) {
            $again = $ctx->deferred[$row->key()] ?? null;
            if ($again instanceof SyncBacklogRequest) {
                $was = array_key_exists($row->key(), $before) ? $before[$row->key()] : 0;
                if ($was === null) {
                    continue;
                }
                unset($ctx->deferred[$row->key()]);
                $moved = $again->cursor !== $row->cursor && ($row->kind !== SyncBacklogKind::Replies || $again->remoteMarker === $row->remoteMarker);
                if (!$moved && $this->stored($ctx, $row->kind) === $was) {
                    $this->backlog->fail($row, self::NO_PROGRESS, $now, $this->maxAttempts, $this->retrySeconds, again: $again);
                    continue;
                }
                $drain->settled += $this->backlog->advance($row, $again->cursor, $now, $again->remoteMarker) ? 1 : 0;
                continue;
            }
            if ($this->backlog->complete($row, $now)) {
                ++$drain->settled;
                $ctx->count(self::STAT_DRAINED);
            }
        }
    }

    /**
     * Status histories, oldest first: 100 tasks per request with a bulk provider, else one task per request.
     *
     * Audit ZQU-M2: tasks that left the board are settled before the request; only the tasks the answer holds are done,
     * one it leaves out counts a failed attempt, and an answer with none of them is an invalid response (nothing done). A
     * 400 / 404 on a chunk is narrowed down by halves, then the halves that fail split again until the task that fails.
     * Audit ZQU-v-L2 / v2-L2: both halves refused, one task of each half (since 3.32.0 a random one, audit ZQU-v3) is
     * asked alone: both refused, the feature is off (the whole chunk); otherwise a refused probe is that task and the rest
     * of its half is asked again. Audit ZQU-v-L3: narrowing makes at most 2·⌈log2 n⌉ + 4 requests and stops at
     * the deadline; the tasks it did not reach count an attempt (`narrow_stopped`).
     *
     * @throws RateLimitedException
     */
    private function statusHistories(SyncRunContext $ctx, SyncBacklogDrain $drain): void
    {
        $provider = $ctx->provider;
        if ($drain->available() <= 0 || !$provider instanceof StatusHistoryProviderInterface) {
            return;
        }
        // Since 3.35.1: task by task once the run found that it cannot use the bulk answer.
        $oneByOne = $provider instanceof BulkStatusHistoryProviderInterface && $ctx->stat(self::STAT_ONE_BY_ONE) > 0;
        $batch    = $provider instanceof BulkStatusHistoryProviderInterface && !$oneByOne ? BulkStatusHistoryProviderInterface::MAX_TASKS : 1;
        $rows     = $this->backlog->due($ctx->connection->getId(), [SyncBacklogKind::StatusHistory], $this->clock->now(), $drain->available() * $batch);
        // At most `$units` chunks: the read above is capped at `$units * $batch` rows.
        foreach (array_chunk($rows, $batch) as $chunk) {
            if (!$this->next($ctx, $drain)) {
                return;
            }
            $drain->spend();
            $items = $this->store->itemsByExternalIds($ctx->connection, array_map(static fn (SyncBacklogRow $row): string => $row->itemId, $chunk));
            $live  = [];
            $gone  = [];
            foreach ($chunk as $row) {
                $item = $items[$row->itemId] ?? null;
                if ($item instanceof TaskSyncItem && !$item->isTombstone()) {
                    $live[$row->itemId] = $row;
                } else {
                    $gone[] = $row;
                }
            }
            // The task left the board (or was never kept): nothing to read for it.
            $this->settle($ctx, $drain, $gone);
            if ($live === []) {
                continue;
            }
            $ids = array_map(strval(...), array_keys($live));
            try {
                [$histories, $failures, $stopped] = $oneByOne ? $this->history($ctx, $provider, $ids[0]) : $this->histories($ctx, $provider, $ids, $drain);
                if ($batch > 1 && array_intersect_key($histories, $live) === [] && $failures === [] && $stopped === []) {
                    // None of the tasks asked for: not an answer to this request.
                    throw new ProviderAnswerException(ProviderAnswerException::NOTHING_ASKED_FOR);
                }
            } catch (RateLimitedException $exception) {
                throw $exception;
            } catch (ProviderException $exception) {
                if ($batch > 1 && $exception instanceof ProviderAnswerException) {
                    $this->logger->warning('TaskBoard sync bulk time in status not usable', ['bundle' => 'nowo_task_board', 'board_id' => $ctx->board->getId(), 'run_id' => $ctx->runId, 'reason' => $exception->reason, 'http_status' => $exception->status ?? '2xx', 'answer' => $exception->shape, 'tasks' => count($live)]);
                    if ($this->answersOneByOne($ctx, $provider, $ids, $drain, $live)) {
                        // The due rows, this chunk's included, go on one request each, within the units left.
                        $this->statusHistories($ctx, $drain);

                        return;
                    }
                    continue;
                }
                if ($exception->errorCode === ProviderErrorCode::Forbidden || $exception instanceof ProviderBadRequestException) {
                    // The token may not read it, or the Time in Status ClickApp is off: said on the connection.
                    $ctx->connection->setStatusHistoryUnavailable(true);
                }
                $this->failAll($drain, array_values($live), $this->codeOf($exception), $this->refused($exception));
                $this->store->entityManager()->flush();
                continue;
            }
            $ctx->count(SyncTaskDetailsWriter::STAT_STATUS_CALLS);
            $answered = [];
            foreach ($histories as $taskId => $statuses) {
                $taskId = (string) $taskId;
                $item   = $items[$taskId] ?? null;
                if (!isset($live[$taskId]) || !$item instanceof TaskSyncItem) {
                    continue;
                }
                $answered[] = $live[$taskId];
                if ($this->details->applyHistory($item, $statuses)) {
                    $ctx->count('details.updated');
                }
            }
            $ctx->connection->setStatusHistoryUnavailable(false);
            $this->store->entityManager()->flush();
            $this->settle($ctx, $drain, $answered);
            $now = $this->clock->now();
            foreach ($live as $taskId => $row) {
                $failure = $failures[(string) $taskId] ?? null;
                if ($failure instanceof ProviderException) {
                    $this->backlog->fail($row, $this->codeOf($failure), $now, $this->maxAttempts, $this->retrySeconds, $this->refused($failure));
                    $drain->settled += $this->refused($failure) ? 1 : 0;
                } elseif (in_array((string) $taskId, $stopped, true)) {
                    $this->backlog->fail($row, self::NARROW_STOPPED, $now, $this->maxAttempts, $this->retrySeconds);
                } elseif (!in_array($row, $answered, true)) {
                    // Left out of the answer: one more attempt.
                    $this->backlog->fail($row, self::NOT_ANSWERED, $now, $this->maxAttempts, $this->retrySeconds);
                }
            }
        }
    }

    /**
     * Since 3.35.1: the bulk answer cannot be used: whether ONE task's own request can. If it can, the run reads the rest
     * that way. A task the provider does not find may only be deleted there: a second one (the newest row's) is asked
     * before anything is said about the feature. If the provider refuses it, the feature is off (or out of the token's
     * reach): the chunk is unavailable and the connection says so. Any other error leaves the chunk for a later attempt.
     *
     * @param list<string> $ids
     * @param array<array-key, SyncBacklogRow> $live
     *
     * @throws RateLimitedException
     */
    private function answersOneByOne(SyncRunContext $ctx, StatusHistoryProviderInterface $provider, array $ids, SyncBacklogDrain $drain, array $live): bool
    {
        $notFound = ProviderErrorCode::NotFound->value;
        $code     = $notFound;
        $refused  = true;
        foreach (array_unique([$ids[0], $ids[count($ids) - 1]]) as $taskId) {
            $drain->spend();
            $ctx->count(SyncTaskDetailsWriter::STAT_STATUS_CALLS);
            try {
                if ($provider->fetchStatusHistory($ctx->credential, $taskId) !== null) {
                    $ctx->count(self::STAT_ONE_BY_ONE);
                    if ($taskId !== $ids[0]) {
                        $this->failAll($drain, [$live[$ids[0]]], $notFound, true);
                    }

                    return true;
                }
                $code = $notFound;
            } catch (RateLimitedException $exception) {
                throw $exception;
            } catch (ProviderException $exception) {
                $code    = $this->codeOf($exception);
                $refused = $this->refused($exception);
            }
            if ($code !== $notFound) {
                break;
            }
        }
        if ($refused) {
            $ctx->connection->setStatusHistoryUnavailable(true);
        }
        $this->failAll($drain, array_values($live), $code, $refused);
        $this->store->entityManager()->flush();

        return false;
    }

    /**
     * Since 3.35.1: one task's history, in the shape of {@see self::histories()}.
     *
     * @throws ProviderException
     *
     * @return array{0: array<array-key, list<RemoteStatusTime>>, 1: array<string, ProviderException>, 2: list<string>}
     */
    private function history(SyncRunContext $ctx, StatusHistoryProviderInterface $provider, string $taskId): array
    {
        $history = $provider->fetchStatusHistory($ctx->credential, $taskId);

        return $history === null ? [[], [$taskId => new ProviderException(ProviderErrorCode::NotFound)], []] : [[$taskId => $history], [], []];
    }

    /**
     * Since 3.35.1: what is kept as the reason of a time in status that was not read. Never `invalid_response`: one code
     * for four different things, and what {@see SyncBacklog::forgive()} looks for in the rows of an older version.
     */
    private function codeOf(ProviderException $exception): string
    {
        return match (true) {
            $exception instanceof ProviderAnswerException                => $exception->reason,
            $exception instanceof ProviderBadRequestException            => self::BAD_REQUEST,
            $exception->errorCode === ProviderErrorCode::InvalidResponse => ProviderAnswerException::UNREADABLE,
            default                                                      => $exception->errorCode->value,
        };
    }

    /**
     * One chunk's histories, the tasks a narrowed-down 400 / 404 refused, and those narrowing did not reach.
     *
     * @param list<string> $ids
     *
     * @throws ProviderException when the whole chunk is refused
     *
     * @return array{0: array<array-key, list<RemoteStatusTime>>, 1: array<string, ProviderException>, 2: list<string>}
     */
    private function histories(SyncRunContext $ctx, StatusHistoryProviderInterface $provider, array $ids, SyncBacklogDrain $drain): array
    {
        if (!$provider instanceof BulkStatusHistoryProviderInterface) {
            return [[$ids[0] => $provider->fetchStatusHistory($ctx->credential, $ids[0]) ?? []], [], []];
        }
        try {
            return [$provider->fetchStatusHistories($ctx->credential, $ids), [], []];
        } catch (ProviderException $exception) {
            if (count($ids) < 2 || !$this->narrowable($exception)) {
                throw $exception;
            }
        }
        $narrowing = new SyncBacklogNarrowing(2 * (int) ceil(log(count($ids), 2)) + 4, $drain->deadline);
        /** @var list<array{0: list<string>, 1: ProviderException}> $refused */
        $refused = [];
        $halves  = array_chunk($ids, max(1, (int) ceil(count($ids) / 2)));
        foreach ($halves as $half) {
            try {
                $narrowing->histories += $this->ask($ctx, $provider, $half, $narrowing);
            } catch (SyncBacklogNarrowingStopped) {
                $narrowing->stopped = [...$narrowing->stopped, ...$half];
            } catch (ProviderException $exception) {
                if (!$this->narrowable($exception)) {
                    throw $exception;
                }
                $refused[] = [$half, $exception];
            }
        }
        if (count($refused) === count($halves)) {
            // Both halves refused: one task of each, alone, tells a refused request (the feature is off) from refused
            // tasks (audit ZQU-v2-L2: never the same task each time, so one refused task cannot lock the chunk out).
            if (count($halves[0]) === 1) {
                throw $refused[0][1];
            }
            /** @var list<array{0: string, 1: ?ProviderException}> $probes */
            $probes = [];
            foreach ($refused as [$half, $exception]) {
                if (count($half) === 1) {
                    // A half of one task already was asked alone.
                    $probes[] = [$half[0], $exception];
                    continue;
                }
                // Since 3.32.0 (audit ZQU-v3): a random task of the half, so a retried chunk does not ask the same two.
                $probe = $half[$this->randomizer->getInt(0, count($half) - 1)];
                try {
                    $narrowing->histories += $this->ask($ctx, $provider, [$probe], $narrowing);
                    $probes[] = [$probe, null];
                } catch (SyncBacklogNarrowingStopped) {
                    return [$narrowing->histories, [], $ids];
                } catch (ProviderException $exception) {
                    if (!$this->narrowable($exception)) {
                        throw $exception;
                    }
                    $probes[] = [$probe, $exception];
                }
            }
            if ($probes[0][1] instanceof ProviderException && $probes[1][1] instanceof ProviderException) {
                throw $refused[0][1];
            }
            foreach ($refused as $index => [$half, $exception]) {
                [$probe, $probeRefusal] = $probes[$index];
                $rest                   = array_values(array_diff($half, [$probe]));
                if (!$probeRefusal instanceof ProviderException) {
                    // The probe was read: the rest holds the refused task(s).
                    $this->narrow($ctx, $provider, $rest, $exception, $narrowing);
                    continue;
                }
                // The probe is refused itself: the rest is unknown and asked on its own.
                $narrowing->failures[$probe] = $probeRefusal;
                $this->split($ctx, $provider, $rest, $narrowing);
            }

            return [$narrowing->histories, $narrowing->failures, $narrowing->stopped];
        }
        foreach ($refused as [$half, $exception]) {
            $this->narrow($ctx, $provider, $half, $exception, $narrowing);
        }

        return [$narrowing->histories, $narrowing->failures, $narrowing->stopped];
    }

    /**
     * Since 3.31.1 (audit ZQU-v2-L2): asks a part whose state is unknown; refused, it is narrowed down.
     *
     * @param list<string> $ids
     */
    private function split(SyncRunContext $ctx, BulkStatusHistoryProviderInterface $provider, array $ids, SyncBacklogNarrowing $narrowing): void
    {
        if ($ids === []) {
            return;
        }
        try {
            $narrowing->histories += $this->ask($ctx, $provider, $ids, $narrowing);
        } catch (SyncBacklogNarrowingStopped) {
            $narrowing->stopped = [...$narrowing->stopped, ...$ids];
        } catch (ProviderException $exception) {
            if (!$this->narrowable($exception)) {
                throw $exception;
            }
            $this->narrow($ctx, $provider, $ids, $exception, $narrowing);
        }
    }

    /**
     * Splits a refused part until the tasks that fail, within the narrowing's requests and deadline.
     *
     * @param list<string> $ids
     */
    private function narrow(SyncRunContext $ctx, BulkStatusHistoryProviderInterface $provider, array $ids, ProviderException $refusal, SyncBacklogNarrowing $narrowing): void
    {
        if (count($ids) === 1) {
            $narrowing->failures[$ids[0]] = $refusal;

            return;
        }
        foreach (array_chunk($ids, max(1, (int) ceil(count($ids) / 2))) as $half) {
            try {
                $narrowing->histories += $this->ask($ctx, $provider, $half, $narrowing);
            } catch (SyncBacklogNarrowingStopped) {
                $narrowing->stopped = [...$narrowing->stopped, ...$half];
            } catch (ProviderException $exception) {
                if (!$this->narrowable($exception)) {
                    throw $exception;
                }
                $this->narrow($ctx, $provider, $half, $exception, $narrowing);
            }
        }
    }

    /**
     * One bulk request of a narrowing, if its requests and the deadline allow.
     *
     * @param list<string> $ids
     *
     * @throws SyncBacklogNarrowingStopped
     * @throws ProviderException
     *
     * @return array<array-key, list<RemoteStatusTime>>
     */
    private function ask(SyncRunContext $ctx, BulkStatusHistoryProviderInterface $provider, array $ids, SyncBacklogNarrowing $narrowing): array
    {
        if ($narrowing->requestsLeft <= 0 || ($narrowing->deadline !== null && $this->clock->now()->getTimestamp() >= $narrowing->deadline)) {
            throw new SyncBacklogNarrowingStopped();
        }
        $narrowing->take();

        return $provider->fetchStatusHistories($ctx->credential, $ids);
    }

    /** A 400 / 404 on a bulk request may come from one task of it (a bad or deleted id). */
    private function narrowable(ProviderException $exception): bool
    {
        return !$exception instanceof RateLimitedException
            && ($exception instanceof ProviderBadRequestException || $exception->errorCode === ProviderErrorCode::NotFound);
    }

    /**
     * @param list<SyncBacklogRow> $rows
     */
    private function failAll(SyncBacklogDrain $drain, array $rows, string $code, bool $unavailable): void
    {
        // Since 3.35.1: a final refusal is an answer; an error to try again is not progress.
        $drain->settled += $unavailable ? count($rows) : 0;
        $now = $this->clock->now();
        foreach ($rows as $row) {
            $this->backlog->fail($row, $code, $now, $this->maxAttempts, $this->retrySeconds, $unavailable);
        }
        $this->logger->info('TaskBoard sync backlog rows failed', ['bundle' => 'nowo_task_board', 'rows' => count($rows), 'error_code' => $code]);
    }

    /** A refusal the provider will repeat (the feature is off, no access, not found): unavailable at once. */
    private function refused(ProviderException $exception): bool
    {
        return $exception instanceof ProviderBadRequestException
            || in_array($exception->errorCode, [ProviderErrorCode::Forbidden, ProviderErrorCode::NotFound, ProviderErrorCode::UnsupportedCredential], true);
    }
}
