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
use Symfony\Component\Clock\NativeClock;

use function array_chunk;
use function array_filter;
use function array_map;
use function array_values;
use function ceil;
use function count;
use function in_array;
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
 * (the rows stay pending; `backlog_rate_limited`). The drain never fails the run. Stateless (worker mode): the run state
 * is the {@see SyncRunContext}.
 *
 * @internal
 */
final readonly class SyncBacklogDrainer
{
    public const STAT_DRAINED = 'backlog.drained';

    public const STAT_REMAINING = 'backlog.remaining';

    /** Revisits between two entity manager clears. */
    private const CLEAR_EVERY = 20;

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
    ) {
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
     */
    public function drain(SyncRunContext $ctx, Closure $clear): void
    {
        if ($ctx->options->dryRun || !$ctx->backlogOn) {
            return;
        }
        $this->flush($ctx);
        $units = max(0, $this->maxItemsPerRun);
        try {
            $units = $this->revisitTasks($ctx, $units, $clear);
            // What the revisits deferred (a task's threads past the run's budget) is written before the next step.
            $this->flush($ctx);
            $this->statusHistories($ctx, $units);
        } catch (RateLimitedException) {
            $ctx->warn('backlog_rate_limited');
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
     * @param Closure(): void $clear
     *
     * @return int the units left
     */
    private function revisitTasks(SyncRunContext $ctx, int $units, Closure $clear): int
    {
        $kinds = array_values(array_filter(SyncBacklogKind::live(), static fn (SyncBacklogKind $kind): bool => $kind->revisitsTask()));
        $rows  = $units > 0 ? $this->backlog->due($ctx->connection->getId(), $kinds, $this->clock->now(), $units * 5) : [];
        /** @var array<string, list<SyncBacklogRow>> $byTask */
        $byTask = [];
        foreach ($rows as $row) {
            $byTask[$row->itemId][] = $row;
        }
        $done = 0;
        foreach ($byTask as $taskId => $taskRows) {
            if ($units <= 0 || $this->store->isCancelRequested($ctx->runId)) {
                break;
            }
            --$units;
            $this->revisit($ctx, (string) $taskId, $taskRows);
            if (++$done % self::CLEAR_EVERY === 0) {
                $clear();
            }
        }
        $clear();

        return $units;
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
        foreach ($rows as $row) {
            if ($row->kind === SyncBacklogKind::Comments && $row->cursor !== null) {
                $ctx->commentCursors[$taskId] = $row->cursor;
            }
        }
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
        $this->settle($ctx, $rows);
    }

    /**
     * The rows read: each one is done, unless the run deferred the same need again (then its cursor moves).
     *
     * @param list<SyncBacklogRow> $rows
     */
    private function settle(SyncRunContext $ctx, array $rows): void
    {
        $now = $this->clock->now();
        foreach ($rows as $row) {
            $again = $ctx->deferred[$row->key()] ?? null;
            if ($again instanceof SyncBacklogRequest) {
                unset($ctx->deferred[$row->key()]);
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
     * @throws RateLimitedException
     */
    private function statusHistories(SyncRunContext $ctx, int $units): void
    {
        $provider = $ctx->provider;
        if ($units <= 0 || !$provider instanceof StatusHistoryProviderInterface) {
            return;
        }
        $batch = $provider instanceof BulkStatusHistoryProviderInterface ? BulkStatusHistoryProviderInterface::MAX_TASKS : 1;
        $rows  = $this->backlog->due($ctx->connection->getId(), [SyncBacklogKind::StatusHistory], $this->clock->now(), $units * $batch);
        // At most `$units` chunks: the read above is capped at `$units * $batch` rows.
        foreach (array_chunk($rows, $batch) as $chunk) {
            $ids = array_map(static fn (SyncBacklogRow $row): string => $row->itemId, $chunk);
            try {
                $histories = $provider instanceof BulkStatusHistoryProviderInterface
                    ? $provider->fetchStatusHistories($ctx->credential, $ids)
                    : [$ids[0] => $provider->fetchStatusHistory($ctx->credential, $ids[0]) ?? []];
            } catch (RateLimitedException $exception) {
                throw $exception;
            } catch (ProviderException $exception) {
                if ($exception->errorCode === ProviderErrorCode::Forbidden || $exception instanceof ProviderBadRequestException) {
                    // The token may not read it, or the Time in Status ClickApp is off: said on the connection.
                    $ctx->connection->setStatusHistoryUnavailable(true);
                }
                $this->failAll($chunk, $exception->errorCode->value, $this->refused($exception));
                $this->store->entityManager()->flush();
                continue;
            }
            $ctx->connection->setStatusHistoryUnavailable(false);
            $items = $this->store->itemsByExternalIds($ctx->connection, $ids);
            foreach ($histories as $taskId => $statuses) {
                $item = $items[(string) $taskId] ?? null;
                if ($item instanceof TaskSyncItem && $this->details->applyHistory($item, $statuses)) {
                    $ctx->count('details.updated');
                }
            }
            $ctx->count(SyncTaskDetailsWriter::STAT_STATUS_CALLS);
            $this->store->entityManager()->flush();
            // A task the provider left out of the answer has nothing to read: done too.
            $this->settle($ctx, $chunk);
        }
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
