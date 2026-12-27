<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use Closure;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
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
use function array_keys;
use function array_map;
use function array_values;
use function ceil;
use function count;
use function in_array;
use function log;
use function max;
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
     */
    public function drain(SyncRunContext $ctx, Closure $clear, ?Closure $heartbeat = null, ?int $deadline = null): void
    {
        if ($ctx->options->dryRun || !$ctx->backlogOn) {
            return;
        }
        $this->flush($ctx);
        $drain = new SyncBacklogDrain(max(0, $this->maxItemsPerRun), $heartbeat, $deadline);
        try {
            $this->revisitTasks($ctx, $drain, $clear);
            // What the revisits deferred (a task's threads past the run's budget) is written before the next step.
            $this->flush($ctx);
            $this->statusHistories($ctx, $drain);
        } catch (RateLimitedException) {
            $ctx->warn('backlog_rate_limited');
        } catch (Throwable $exception) {
            // Audit ZQU-L4: whatever else goes wrong ends the drain, never the run; the rows stay as they were.
            $ctx->warn('backlog_failed');
            $this->logger->warning('TaskBoard sync backlog drain failed', ['bundle' => 'nowo_task_board', 'board_id' => $ctx->board->getId(), 'exception' => $exception::class]);
            $ctx->deferred = [];
            $clear();
        }
        $ctx->commentCursors = [];
        $this->flush($ctx);
        $remaining                        = $this->backlog->remaining($ctx->connection->getId());
        $ctx->stats[self::STAT_REMAINING] = $remaining;
        if ($remaining > 0) {
            // Nothing is reported as imported while the backlog still holds rows (the report's "Still pending").
            $ctx->warn('backlog_pending', ['%count%' => (string) $remaining]);
        }
    }

    /**
     * The report's "Still pending" section: per kind, the rows not read yet, the oldest one and the minutes the drain
     * needs at the token's rate.
     *
     * @return list<SyncBacklogSummary>
     */
    public function summary(TaskBoardConnection $connection): array
    {
        $perMinute = $this->budget instanceof ProviderRateBudget ? $this->budget->allowed($connection->getProvider() . ':' . $connection->getConnectionRef()) : 90;
        $lines     = [];
        foreach ($this->backlog->counts($connection->getId()) as $entry) {
            $requests = (int) ceil($entry['count'] / $entry['kind']->itemsPerRequest());
            $lines[]  = new SyncBacklogSummary($entry['kind'], $entry['count'], $entry['unavailable'], $entry['oldestItem'], $entry['oldestAt'], max(1, (int) ceil($requests / max(1, $perMinute))));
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
        $kinds = array_values(array_filter(SyncBacklogKind::live(), static fn (SyncBacklogKind $kind): bool => $kind->revisitsTask() || $kind === SyncBacklogKind::StatusHistory));

        return $this->backlog->due($ctx->connection->getId(), $kinds, $this->clock->now(), 1) !== [];
    }

    /**
     * @param Closure(): void $clear
     */
    private function revisitTasks(SyncRunContext $ctx, SyncBacklogDrain $drain, Closure $clear): void
    {
        $kinds = array_values(array_filter(SyncBacklogKind::live(), static fn (SyncBacklogKind $kind): bool => $kind->revisitsTask()));
        $rows  = $drain->units > 0 ? $this->backlog->due($ctx->connection->getId(), $kinds, $this->clock->now(), $drain->units * 5) : [];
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
            $this->revisit($ctx, (string) $taskId, $taskRows);
            if (++$done % self::CLEAR_EVERY === 0) {
                $clear();
            }
        }
        $clear();
    }

    /** Whether one more unit may be spent: units left, no cancel asked, before the deadline (heartbeats on the way). */
    private function next(SyncRunContext $ctx, SyncBacklogDrain $drain): bool
    {
        if ($drain->units <= 0 || $this->store->isCancelRequested($ctx->runId)) {
            return false;
        }
        if ($drain->deadline !== null && $this->clock->now()->getTimestamp() >= $drain->deadline) {
            return false;
        }
        if ($drain->spent > 0 && $drain->spent % self::HEARTBEAT_EVERY === 0 && $drain->beatAt !== $drain->spent) {
            $drain->beatAt = $drain->spent;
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
    private function revisit(SyncRunContext $ctx, string $taskId, array $rows): void
    {
        $provider = $ctx->provider;
        $item     = $this->store->itemsByExternalIds($ctx->connection, [$taskId])[$taskId] ?? null;
        if (!$item instanceof TaskSyncItem || $item->isTombstone()) {
            // The task left the board (or was never kept): nothing to read for it.
            $this->settle($ctx, $rows);

            return;
        }
        if (!$provider instanceof TaskDetailProviderInterface) {
            $this->failAll($rows, 'not_supported', true);

            return;
        }
        $resuming = false;
        foreach ($rows as $row) {
            if ($row->kind === SyncBacklogKind::Comments && $row->cursor !== null) {
                $ctx->commentCursors[$taskId] = $row->cursor;
                $resuming                     = true;
            }
        }
        $before = $this->progressMark($ctx);
        try {
            $detail = $provider->fetchTaskDetail($ctx->credential, $taskId);
            if ($detail instanceof RemoteTask && !$this->writer->revisit($ctx, $item, $detail)) {
                $detail = null;
            }
        } catch (RateLimitedException $exception) {
            throw $exception;
        } catch (ProviderException $exception) {
            $this->failAll($rows, $exception->errorCode->value, $this->refused($exception));

            return;
        } finally {
            unset($ctx->commentCursors[$taskId]);
        }
        $ctx->count('backlog.revisited', $detail instanceof RemoteTask ? 1 : 0);
        // Audit ZQU-L3: a read of older comments (from a cursor) did not read the newest threads: the task's replies row
        // stays as it is, for a revisit from the newest comments.
        $this->settle($ctx, $resuming ? array_values(array_filter($rows, static fn (SyncBacklogRow $row): bool => $row->kind !== SyncBacklogKind::Replies || isset($ctx->deferred[$row->key()]))) : $rows, $this->progressMark($ctx) !== $before);
    }

    /**
     * Since 3.31.1 (audit ZQU-v2-L1): what a revisit moves for rows without a cursor — reply requests, checklist subtasks
     * created, file bytes.
     */
    private function progressMark(SyncRunContext $ctx): string
    {
        return $ctx->stat('comments.reply_calls') . ':' . $ctx->stat('checklist.created') . ':' . $ctx->bytes;
    }

    /**
     * The rows read: each one is done, unless the run deferred the same need again (then its cursor moves). Audit
     * ZQU-v-L1: deferred again with the same cursor and remote date, the read made no progress: one more attempt
     * (`no_progress`), so `max_attempts` ends a row that would come back for ever. Audit ZQU-v2-L1: a row without a
     * cursor (replies, checklist subtasks…) counts it only when the revisit moved nothing (`$moved` false).
     *
     * @param list<SyncBacklogRow> $rows
     */
    private function settle(SyncRunContext $ctx, array $rows, bool $moved = false): void
    {
        $now = $this->clock->now();
        foreach ($rows as $row) {
            $again = $ctx->deferred[$row->key()] ?? null;
            if ($again instanceof SyncBacklogRequest) {
                unset($ctx->deferred[$row->key()]);
                if ($again->cursor === $row->cursor && $again->remoteMarker === $row->remoteMarker && ($row->cursor !== null || !$moved)) {
                    $this->backlog->fail($row, self::NO_PROGRESS, $now, $this->maxAttempts, $this->retrySeconds);
                    continue;
                }
                $this->backlog->advance($row, $again->cursor, $now);
                continue;
            }
            if ($this->backlog->complete($row, $now)) {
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
        if ($drain->units <= 0 || !$provider instanceof StatusHistoryProviderInterface) {
            return;
        }
        $batch = $provider instanceof BulkStatusHistoryProviderInterface ? BulkStatusHistoryProviderInterface::MAX_TASKS : 1;
        $rows  = $this->backlog->due($ctx->connection->getId(), [SyncBacklogKind::StatusHistory], $this->clock->now(), $drain->units * $batch);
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
            $this->settle($ctx, $gone);
            if ($live === []) {
                continue;
            }
            $ids = array_map(strval(...), array_keys($live));
            try {
                [$histories, $failures, $stopped] = $this->histories($ctx, $provider, $ids, $drain);
            } catch (RateLimitedException $exception) {
                throw $exception;
            } catch (ProviderException $exception) {
                if ($exception->errorCode === ProviderErrorCode::Forbidden || $exception instanceof ProviderBadRequestException) {
                    // The token may not read it, or the Time in Status ClickApp is off: said on the connection.
                    $ctx->connection->setStatusHistoryUnavailable(true);
                }
                $this->failAll(array_values($live), $exception->errorCode->value, $this->refused($exception));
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
            if ($answered === [] && $failures === [] && $stopped === []) {
                // None of the tasks asked for: not an answer to this request.
                $this->failAll(array_values($live), ProviderErrorCode::InvalidResponse->value, false);
                $this->store->entityManager()->flush();
                continue;
            }
            $ctx->connection->setStatusHistoryUnavailable(false);
            $this->store->entityManager()->flush();
            $this->settle($ctx, $answered);
            $now = $this->clock->now();
            foreach ($live as $taskId => $row) {
                $failure = $failures[(string) $taskId] ?? null;
                if ($failure instanceof ProviderException) {
                    $this->backlog->fail($row, $failure->errorCode->value, $now, $this->maxAttempts, $this->retrySeconds, $this->refused($failure));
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
    private function failAll(array $rows, string $code, bool $unavailable): void
    {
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
