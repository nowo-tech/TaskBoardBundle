<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPerson;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\People\PeopleSession;
use Nowo\TaskBoardBundle\Sync\People\PersonToken;
use Nowo\TaskBoardBundle\Sync\Provider\BulkStatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskDetails;
use Nowo\TaskBoardBundle\Sync\Provider\StatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskTypeProviderInterface;

use function array_map;
use function is_array;
use function is_string;

use const DATE_ATOM;

/**
 * Since 1.27.0 (TB-SYNC-3): the rest of a provider task, read-only on the synced task — custom id, points, done /
 * closed dates (the done date also becomes the task's completion date), start / due time flags, location path,
 * estimates per assignee (people as references: names stay in the people directory, so forgetting a person is enough),
 * recurrence and the status history ("time in status", at most `sync.status_history.max_calls_per_run` requests per
 * run) — plus the completeness counters (`keys.<answer key>`, at most {@see self::MAX_KEYS} keys per run).
 */
final readonly class SyncTaskDetailsWriter
{
    public const STAT_STATUS_CALLS = 'statusHistory.calls';

    public const STAT_STATUS_FAILED = 'statusHistory.failed';

    public const STAT_STATUS_FORBIDDEN = 'statusHistory.forbidden';

    public const STAT_STATUS_SKIPPED = 'statusHistory.skipped';

    public const STAT_TYPES_UNAVAILABLE = 'taskTypes.unavailable';

    /** The remote date of the task when its detail was last read: a later run spends no request on this version. */
    public const META_DETAIL_READ = 'detailRead';

    /** The remote date of the task when all its threads were last read. */
    public const META_REPLIES_READ = 'repliesRead';

    /** Since 3.35.1: how far the threads of a version are read while the reply budget leaves some (gone once all are). */
    public const META_REPLIES_PROGRESS = 'repliesProgress';

    private const BASELINE_COMPLETED = 'completed';

    /** Remote keys are untrusted: the stats of a run stay bounded. */
    public const MAX_KEYS = 200;

    public function __construct(private int $maxStatusCalls = 200)
    {
    }

    /** Counts the answer keys of a task the run read. */
    public function countKeys(SyncRunContext $ctx, RemoteTask $remote): void
    {
        foreach ($remote->presentKeys as $key) {
            if (isset($ctx->stats['keys.' . $key])) {
                $ctx->count('keys.' . $key);
            } elseif (($ctx->stats['completeness.keys'] ?? 0) < self::MAX_KEYS) {
                $ctx->count('completeness.keys');
                $ctx->count('keys.' . $key);
            }
        }
    }

    /**
     * @throws ProviderException a passing error of the status history
     */
    public function write(SyncRunContext $ctx, TaskSyncItem $item, Task $task, RemoteTask $remote, ?PeopleSession $session = null, bool $detailRead = false, bool $repliesRead = false): void
    {
        $details   = $remote->details ?? new RemoteTaskDetails();
        $meta      = $details->toArray();
        $estimates = array_map(static fn (array $estimate): array => [
            'person'  => PersonToken::of($session, $estimate['person'], TaskSyncPerson::KIND_ASSIGNEE),
            'minutes' => $estimate['minutes'],
        ], $details->estimates);
        if ($estimates !== []) {
            $meta['estimates'] = $estimates;
        }
        $type = $this->taskType($ctx, $item, $details);
        if ($type !== null) {
            $meta['taskType'] = $type;
        }
        $history = $this->history($ctx, $item);
        if ($history !== null && $history !== []) {
            $meta['statusHistory'] = $history;
        }
        foreach ([self::META_DETAIL_READ => $detailRead, self::META_REPLIES_READ => $repliesRead] as $key => $read) {
            $marker = $read ? $remote->remoteUpdatedAt->getTimestamp() : ($item->getRemoteMeta()[$key] ?? null);
            if ($marker !== null) {
                $meta[$key] = $marker;
            }
        }
        $progress = $item->getRemoteMeta()[self::META_REPLIES_PROGRESS] ?? null;
        if (!$repliesRead && is_array($progress) && ($progress['version'] ?? null) === $remote->remoteUpdatedAt->getTimestamp()) {
            $meta[self::META_REPLIES_PROGRESS] = $progress;
        }
        $changedId   = $item->setCustomId($details->customId);
        $changedMeta = $item->setRemoteMeta($meta);
        if ($changedId || $changedMeta) {
            $ctx->count('details.updated');
        }
        $this->completion($ctx, $item, $task, $details->doneAt ?? $details->closedAt);
    }

    /**
     * Since 1.28.0: the name of the task's type: ClickUp's type 0 is its default and has no row in the workspace's types.
     * One request per run; a refusal keeps what the task had and is said in the report, it does not fail the run.
     *
     * @throws RateLimitedException
     */
    private function taskType(SyncRunContext $ctx, TaskSyncItem $item, RemoteTaskDetails $details): ?string
    {
        $id = $details->taskTypeId;
        if ($id === null) {
            return null;
        }
        if ($id === '0') {
            return 'Task';
        }
        if ($ctx->taskTypes === null) {
            $ctx->taskTypes = [];
            if ($ctx->provider instanceof TaskTypeProviderInterface && $details->workspaceId !== null) {
                try {
                    $ctx->taskTypes = $ctx->provider->fetchTaskTypes($ctx->credential, $details->workspaceId);
                } catch (RateLimitedException $exception) {
                    $ctx->taskTypes = null;

                    throw $exception;
                } catch (ProviderException) {
                    $ctx->count(self::STAT_TYPES_UNAVAILABLE);
                }
            }
        }
        $last = $item->getRemoteMeta()['taskType'] ?? null;

        return $ctx->taskTypes[$id] ?? (is_string($last) ? $last : '#' . $id);
    }

    /**
     * The provider's done (else closed) date is when the task was completed — unless the date here was set here (audit
     * GW-L5): applied only to a task the sync completed, or whose date has not changed since the last time.
     */
    private function completion(SyncRunContext $ctx, TaskSyncItem $item, Task $task, ?DateTimeImmutable $doneAt): void
    {
        if (!$doneAt instanceof DateTimeImmutable || !$task->isCompleted()) {
            return;
        }
        $local = (string) $task->getCompletedAt()?->getTimestamp();
        $base  = $item->baseline(self::BASELINE_COMPLETED);
        if (!isset($ctx->completedBySync[$task->getId()]) && ($base === null || $base[1] !== $local)) {
            $ctx->count('details.completionKept');

            return;
        }
        if ($local !== (string) $doneAt->getTimestamp()) {
            $task->markCompleted($doneAt);
        }
        $item->setBaseline(self::BASELINE_COMPLETED, (string) $doneAt->getTimestamp(), (string) $doneAt->getTimestamp());
    }

    /**
     * The history to keep: fresh when the budget allows and the provider serves it, else the last one.
     *
     * @return array<mixed>|null
     */
    private function history(SyncRunContext $ctx, TaskSyncItem $item): ?array
    {
        $last     = $item->getRemoteMeta()['statusHistory'] ?? null;
        $last     = is_array($last) ? $last : null;
        $provider = $ctx->provider;
        // Since 3.31.0 (ClickUp P1): a backlog revisit leaves the history to its own rows (no request, nothing deferred).
        if (!$provider instanceof StatusHistoryProviderInterface || $ctx->revisiting) {
            return $last;
        }
        // A token that may not read it never will: one refusal stops the requests of the whole run.
        if ($ctx->stat(self::STAT_STATUS_FORBIDDEN) > 0) {
            $ctx->count(self::STAT_STATUS_SKIPPED);

            return $last;
        }
        // Since 3.31.0 (ClickUp P1): with the backlog, a bulk provider is asked 100 tasks per request at the end of the run,
        // and a task past the per-run budget waits in the backlog instead of being left out.
        if ($ctx->backlogOn && ($provider instanceof BulkStatusHistoryProviderInterface || $ctx->spent(self::STAT_STATUS_CALLS) >= $this->maxStatusCalls)) {
            $ctx->defer(SyncBacklogKind::StatusHistory, $item->getExternalId());

            return $last;
        }
        if ($ctx->spent(self::STAT_STATUS_CALLS) >= $this->maxStatusCalls) {
            return $last;
        }
        $ctx->count(self::STAT_STATUS_CALLS);
        try {
            $statuses = $provider->fetchStatusHistory($ctx->credential, $item->getExternalId());
        } catch (ProviderException $exception) {
            if ($exception->errorCode->isPassing()) {
                throw $exception;
            }
            if ($exception->errorCode === ProviderErrorCode::Forbidden) {
                $ctx->count(self::STAT_STATUS_FORBIDDEN);
                // Since 1.28.0: said until a later run reads it (a run that writes nothing does not ask again).
                $ctx->connection->setStatusHistoryUnavailable(true);

                return $last;
            }
            // Read-only extra (e.g. ClickUp answers 400 when the ClickApp is off): never fails a run.
            $ctx->count(self::STAT_STATUS_FAILED);

            return $last;
        }

        // Since 1.28.0: the provider answered: nothing to say any more.
        $ctx->connection->setStatusHistoryUnavailable(false);

        return $statuses === null ? $last : self::historyMeta($statuses);
    }

    /**
     * Since 3.31.0 (ClickUp P1): the status history the backlog drain read for a task, kept as {@see self::write()} keeps
     * it (the rest of the task's details stays as it is). True when it changed.
     *
     * @param list<RemoteStatusTime> $statuses
     */
    public function applyHistory(TaskSyncItem $item, array $statuses): bool
    {
        if ($statuses === []) {
            return false;
        }
        $meta                  = $item->getRemoteMeta();
        $meta['statusHistory'] = self::historyMeta($statuses);

        return $item->setRemoteMeta($meta);
    }

    /**
     * @param list<RemoteStatusTime> $statuses
     *
     * @return list<array{status: string, since: string|null, minutes: int, current: bool}>
     */
    private static function historyMeta(array $statuses): array
    {
        return array_map(static fn (RemoteStatusTime $status): array => [
            'status'  => $status->status,
            'since'   => $status->since?->format(DATE_ATOM),
            'minutes' => $status->minutes,
            'current' => $status->current,
        ], $statuses);
    }
}
