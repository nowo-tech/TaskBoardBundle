<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

use DateInterval;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Sync\Diagnostics\Entity\TaskSyncCapture;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderAnswerException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\BulkStatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\CustomFieldListProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\PeopleProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\ReplyBudget;
use Nowo\TaskBoardBundle\Sync\Provider\SourceProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\StatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderRegistry;
use Nowo\TaskBoardBundle\Sync\Provider\ThreadedCommentProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TimeEntryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TimeEntryQuery;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Sync\TaskBoardSyncService;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Throwable;

use function array_map;
use function array_slice;
use function count;
use function is_array;
use function is_string;

use const DATE_ATOM;

/**
 * Since 3.28.0 (ClickUp P0, `sync.diagnostics`): the diagnostic run of a linked board — a few read-only provider calls
 * (the container tree, the first page of the source's tasks, then for some of them the detail, the comments with their
 * replies and the status history, the workspace's people, a week of tracked time and the source's fields) whose answers
 * are kept as samples ({@see SyncCapture}) for the Verification panel and its JSON download. It writes no task, comment
 * or file and moves no cursor; it holds the board's sync lock while it reads (a running sync makes it busy). Every call
 * goes through the adapter, so the HTTP client and the token's rate budget are the sync's own. A connection keeps only
 * its latest run (since 3.28.0); the samples are removed after `ttl_days` (by the next sync or diagnostic run), with the
 * connection, by a manager's "Delete samples" and when a person of its directory is forgotten. Stateless (worker mode).
 */
final readonly class SyncDiagnostics
{
    public const STATUS_DONE = 'done';

    public const STATUS_BUSY = 'busy';

    public const STATUS_FAILED = 'failed';

    public const STEP_OK = 'ok';

    public const STEP_NONE = 'none';

    public const STEP_RATE_LIMITED = 'rate_limited';

    /** Days of tracked time read. */
    private const TIME_DAYS = 7;

    public function __construct(
        private SyncStore $store,
        private TaskProviderRegistry $providers,
        private TaskBoardResourceAccessChecker $accessChecker,
        private ?ProviderCredentialResolverInterface $credentials = null,
        private string $mode = CaptureShape::MODE_SHAPE,
        private int $samplesPerKind = 5,
        private int $ttlDays = 7,
        private LoggerInterface $logger = new NullLogger(),
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * The diagnostic run of `$board` as `$actor` (who must manage the board's connection). Returns the outcome and,
     * when done, the checks of the samples kept.
     */
    public function diagnose(TaskBoard $board, object $actor): DiagnosticResult
    {
        if (!$this->accessChecker->canManageBoardConnection($actor, $board)) {
            return DiagnosticResult::failed('actor_not_allowed');
        }
        $connection = $this->connectionOf($board);
        if (!$connection instanceof TaskBoardConnection) {
            return DiagnosticResult::failed('not_linked');
        }
        if (!$this->providers->has($connection->getProvider())) {
            return DiagnosticResult::failed('provider_unavailable');
        }
        $credential = $this->credentials?->credentialFor($board, $connection->getConnectionRef());
        if (!$credential instanceof ProviderCredential) {
            return DiagnosticResult::failed('credential_unavailable');
        }
        $provider = $this->providers->get($connection->getProvider());
        $runId    = TaskSyncRun::newId();
        $now      = $this->clock->now();
        if (!$this->store->acquireLock($connection, $runId, $now, $now->sub(new DateInterval(TaskBoardSyncService::STALE_AFTER)))) {
            return new DiagnosticResult(self::STATUS_BUSY, $runId);
        }
        $capture      = new SyncCapture($this->mode, $this->samplesPerKind);
        $connectionId = $connection->getId();
        try {
            $this->probe($provider, $credential->withCapture($capture), $connection, $capture, $runId);
            $this->purgeExpired();
            // Still under the board's sync lock: one diagnostic run of a connection saves at a time.
            $this->save($connectionId, $runId, $capture);
            $this->dropOtherRuns($connectionId, $runId);
        } finally {
            $this->store->releaseLock($connectionId, $runId);
        }
        $this->logger->info('TaskBoard sync diagnostic run', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'run_id' => $runId, 'steps' => $capture->steps()]);

        return new DiagnosticResult(self::STATUS_DONE, $runId, $capture->steps(), DiagnosticChecks::evaluate($capture->samples()));
    }

    /**
     * The latest diagnostic run of the connection still within `ttl_days`, null when none.
     *
     * @return array{runId: string, capturedAt: DateTimeImmutable, mode: string, steps: array<string, string>, checks: list<array{id: string, status: string, kinds: list<string>, endpoints: list<string>, paths: array<string, list<string>>}>, samples: array<string, list<array{endpoint: string, position: int, truncated: bool, payload: array<string, mixed>}>>}|null
     */
    public function latest(TaskBoardConnection $connection): ?array
    {
        $em  = $this->store->entityManager();
        $run = $em->createQueryBuilder()->select('c')->from(TaskSyncCapture::class, 'c')
            ->where('c.connection = :connection')->andWhere('c.kind = :kind')->andWhere('c.createdAt >= :cutoff')
            ->setParameter('connection', $connection->getId())->setParameter('kind', TaskSyncCapture::KIND_RUN)->setParameter('cutoff', $this->cutoff())
            ->orderBy('c.createdAt', 'DESC')->addOrderBy('c.id', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
        if (!$run instanceof TaskSyncCapture) {
            return null;
        }
        /** @var list<TaskSyncCapture> $rows */
        $rows = $em->createQueryBuilder()->select('c')->from(TaskSyncCapture::class, 'c')
            ->where('c.connection = :connection')->andWhere('c.runId = :run')->andWhere('c.kind <> :kind')
            ->setParameter('connection', $connection->getId())->setParameter('run', $run->getRunId())->setParameter('kind', TaskSyncCapture::KIND_RUN)
            ->orderBy('c.kind', 'ASC')->addOrderBy('c.position', 'ASC')->getQuery()->getResult();
        $samples = [];
        foreach ($rows as $row) {
            $samples[$row->getKind()][] = ['endpoint' => $row->getEndpoint(), 'position' => $row->getPosition(), 'truncated' => $row->isTruncated(), 'payload' => $row->getPayload()];
        }
        $steps = [];
        foreach (is_array($run->getPayload()['steps'] ?? null) ? $run->getPayload()['steps'] : [] as $step => $outcome) {
            if (is_string($step) && is_string($outcome)) {
                $steps[$step] = $outcome;
            }
        }

        return [
            'runId'      => $run->getRunId(),
            'capturedAt' => $run->getCreatedAt(),
            'mode'       => $run->getMode(),
            'steps'      => $steps,
            'checks'     => DiagnosticChecks::evaluate($samples),
            'samples'    => $samples,
        ];
    }

    /**
     * The latest run as the JSON download (no token, no header, no query value; ids and texts as the mode keeps them).
     *
     * @return array<string, mixed>|null
     */
    public function export(TaskBoardConnection $connection): ?array
    {
        $latest = $this->latest($connection);
        if ($latest === null) {
            return null;
        }

        return [
            'format'      => 'nowo_task_board.sync_diagnostics.v1',
            'provider'    => $connection->getProvider(),
            'run_id'      => $latest['runId'],
            'captured_at' => $latest['capturedAt']->format(DATE_ATOM),
            'mode'        => $latest['mode'],
            'steps'       => $latest['steps'],
            'checks'      => $latest['checks'],
            'samples'     => $latest['samples'],
        ];
    }

    /** Removes the samples older than `ttl_days` (every connection). Returns the rows removed. */
    public function purgeExpired(): int
    {
        return (int) $this->store->entityManager()->createQuery('DELETE FROM ' . TaskSyncCapture::class . ' c WHERE c.createdAt < :cutoff')
            ->setParameter('cutoff', $this->cutoff())->execute();
    }

    /**
     * Since 3.28.0: removes every sample of the connection (the manager's "Delete samples"). Returns the rows removed.
     */
    public function forgetConnection(TaskBoardConnection $connection): int
    {
        return (int) $this->store->entityManager()->createQuery('DELETE FROM ' . TaskSyncCapture::class . ' c WHERE c.connection = :connection')
            ->setParameter('connection', $connection->getId())->execute();
    }

    /** Removes every sample of the connections of a people directory (a person of it was forgotten). */
    public function forgetDirectory(string $directoryId): int
    {
        $em  = $this->store->entityManager();
        $ids = $em->createQueryBuilder()->select('c.id')->from(TaskBoardConnection::class, 'c')->where('IDENTITY(c.directory) = :directory')
            ->setParameter('directory', $directoryId)->getQuery()->getSingleColumnResult();
        if ($ids === []) {
            return 0;
        }

        return (int) $em->createQuery('DELETE FROM ' . TaskSyncCapture::class . ' c WHERE IDENTITY(c.connection) IN (:ids)')->setParameter('ids', $ids)->execute();
    }

    /**
     * Since 3.28.0: a connection keeps only its latest diagnostic run. A statement of its own after the run's inserts are
     * committed (no locking read before an insert in the same unit).
     */
    private function dropOtherRuns(string $connectionId, string $runId): void
    {
        $this->store->entityManager()->createQuery('DELETE FROM ' . TaskSyncCapture::class . ' c WHERE c.connection = :connection AND c.runId <> :run')
            ->setParameter('connection', $connectionId)->setParameter('run', $runId)->execute();
    }

    private function cutoff(): DateTimeImmutable
    {
        return $this->clock->now()->sub(new DateInterval('P' . $this->ttlDays . 'D'));
    }

    private function connectionOf(TaskBoard $board): ?TaskBoardConnection
    {
        return $this->store->entityManager()->getRepository(TaskBoardConnection::class)->findOneBy(['board' => $board->getId()]);
    }

    /**
     * The read-only calls. A step the provider refuses records its error code and the next step runs; a rate limit
     * ends the run (what was read is kept).
     */
    private function probe(TaskProviderInterface $provider, ProviderCredential $credential, TaskBoardConnection $connection, SyncCapture $capture, string $runId): void
    {
        $location = $connection->getLocation();
        $source   = null;
        $tasks    = [];
        $steps    = [
            'containers' => static function () use ($provider, $credential): string {
                $top   = $provider->listContainers($credential)->items;
                $child = $top[0] ?? null;
                if ($child === null) {
                    return self::STEP_NONE;
                }
                $level = $provider->listContainers($credential, $child->id)->items;
                foreach ($level as $node) {
                    if ($node->type === ContainerType::Space || $node->type === ContainerType::Folder) {
                        $provider->listContainers($credential, $node->id);
                        break;
                    }
                }

                return self::STEP_OK;
            },
            'tasks' => function () use ($provider, $credential, $connection, $location, &$source, &$tasks): string {
                if ($location->kind !== RemoteLocationKind::List && $provider instanceof SourceProviderInterface) {
                    $source = $provider->findSource($credential, $location->containerId());
                }
                $page = $source instanceof RemoteSource && $provider instanceof SourceProviderInterface
                    ? $provider->fetchSourceTasks($credential, $source, null, null)
                    : $provider->fetchTasks($credential, $connection->getContainerId(), null, null);
                $tasks = array_slice($page->tasks, 0, $this->samplesPerKind);

                return $tasks === [] ? self::STEP_NONE : self::STEP_OK;
            },
            'task_detail' => function () use ($provider, $credential, &$tasks): string {
                if (!$provider instanceof TaskDetailProviderInterface || $tasks === []) {
                    return self::STEP_NONE;
                }
                foreach ($tasks as $task) {
                    $provider->fetchTaskDetail($credential, $this->idOf($task));
                }

                return self::STEP_OK;
            },
            'comments' => function () use ($provider, $credential, &$tasks): string {
                if ($tasks === []) {
                    return self::STEP_NONE;
                }
                $budget = new ReplyBudget($this->samplesPerKind);
                foreach ($tasks as $task) {
                    $comments = $provider instanceof ThreadedCommentProviderInterface ? $provider->fetchCommentsWithin($credential, $this->idOf($task), $budget) : $provider->fetchComments($credential, $this->idOf($task));
                    foreach ($comments as $comment) {
                        // Read to the end: a lazy adapter makes its requests while it is read.
                        unset($comment);
                    }
                }

                return self::STEP_OK;
            },
            'status_history' => function () use ($provider, $credential, &$tasks): string {
                if (!$provider instanceof StatusHistoryProviderInterface || $tasks === []) {
                    return self::STEP_NONE;
                }
                $provider->fetchStatusHistory($credential, $this->idOf($tasks[0]));

                return self::STEP_OK;
            },
            // Since 3.35.1: the request the sync itself makes (many tasks at once), which may fail where the one above works.
            'status_history_bulk' => function () use ($provider, $credential, &$tasks): string {
                if (!$provider instanceof BulkStatusHistoryProviderInterface || $tasks === []) {
                    return self::STEP_NONE;
                }
                $provider->fetchStatusHistories($credential, array_map($this->idOf(...), $tasks));

                return self::STEP_OK;
            },
            'people' => static function () use ($provider, $credential, $location): string {
                $workspace = $provider instanceof PeopleProviderInterface ? $provider->workspaceOf($credential, $location->containerId()) : null;
                if ($workspace === null) {
                    return self::STEP_NONE;
                }
                $provider->fetchPeople($credential, $workspace);

                return self::STEP_OK;
            },
            'time_entries' => function () use ($provider, $credential, $location): string {
                $workspace = $provider instanceof PeopleProviderInterface ? $provider->workspaceOf($credential, $location->containerId()) : null;
                if ($workspace === null || !$provider instanceof TimeEntryProviderInterface) {
                    return self::STEP_NONE;
                }
                $to = $this->clock->now();
                foreach ($provider->fetchTimeEntries($credential, new TimeEntryQuery($workspace, $location, $to->sub(new DateInterval('P' . self::TIME_DAYS . 'D')), $to)) as $entry) {
                    unset($entry);
                }

                return self::STEP_OK;
            },
            'fields' => static function () use ($provider, $credential, &$source): string {
                if (!$source instanceof RemoteSource || !$provider instanceof CustomFieldListProviderInterface) {
                    return self::STEP_NONE;
                }
                $provider->listCustomFields($credential, $source);

                return self::STEP_OK;
            },
        ];
        foreach ($steps as $name => $step) {
            // Since 3.28.0 (audit ZQD N3): the sync lock's heartbeat before each step, so a slow provider never makes the
            // lock look stale to a sync that would take it over.
            $this->store->heartbeat($connection->getId(), $runId, $this->clock->now());
            try {
                $capture->step($name, $step());
            } catch (RateLimitedException) {
                $capture->step($name, self::STEP_RATE_LIMITED);

                return;
            } catch (ProviderException $exception) {
                $capture->step($name, $exception instanceof ProviderAnswerException ? $exception->reason : $exception->errorCode->value);
            } catch (Throwable $exception) {
                $this->logger->error('TaskBoard sync diagnostic step failed', ['bundle' => 'nowo_task_board', 'step' => $name, 'exception' => $exception::class]);
                $capture->step($name, 'internal');
            }
        }
    }

    private function idOf(RemoteTask $task): string
    {
        return (string) $task->task->externalId;
    }

    /**
     * Plain inserts of new rows (a new run id: nothing to read or lock first).
     */
    private function save(string $connectionId, string $runId, SyncCapture $capture): void
    {
        $em         = $this->store->entityManager();
        $connection = $em->find(TaskBoardConnection::class, $connectionId);
        if (!$connection instanceof TaskBoardConnection) {
            // Unlinked while it read: nothing to keep.
            return;
        }
        $now = $this->clock->now();
        $em->persist(new TaskSyncCapture($connection, $runId, TaskSyncCapture::KIND_RUN, 0, '', $this->mode, ['steps' => $capture->steps(), 'samples_per_kind' => $this->samplesPerKind], false, $now));
        foreach ($capture->samples() as $kind => $samples) {
            foreach ($samples as $position => $sample) {
                $em->persist(new TaskSyncCapture($connection, $runId, $kind, $position, $sample['endpoint'], $this->mode, $sample['payload'], $sample['truncated'], $now));
            }
        }
        $em->flush();
        $this->logger->debug('TaskBoard sync diagnostic samples saved', ['bundle' => 'nowo_task_board', 'run_id' => $runId, 'kinds' => count($capture->samples())]);
    }
}
