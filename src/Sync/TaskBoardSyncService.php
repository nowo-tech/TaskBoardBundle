<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;
use Nowo\TaskBoardBundle\Doctrine\BundleEntityDetacher;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Dto\BoardColumnFormData;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\BoardColumnManager;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiver;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrain;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncDiagnostics;
use Nowo\TaskBoardBundle\Sync\Dto\SyncCursor;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncMode;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncPhase;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Event\BoardConnectionEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncFailedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncFinishedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPageDoneEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncStartedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteArchivedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteRestoredEvent;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Exception\SyncBusyException;
use Nowo\TaskBoardBundle\Sync\Field\SyncNativeFieldReread;
use Nowo\TaskBoardBundle\Sync\Field\SyncNativeFieldWriter;
use Nowo\TaskBoardBundle\Sync\Hook\LimitRefusal;
use Nowo\TaskBoardBundle\Sync\People\PeopleMappingService;
use Nowo\TaskBoardBundle\Sync\People\TaskSyncPeopleDirectoryService;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\ClickUpTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReadInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\PeopleProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\SourceProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderRegistry;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Sync\Status\FirstImportFinisher;
use Nowo\TaskBoardBundle\Sync\Status\StatusColumns;
use Nowo\TaskBoardBundle\Sync\Status\UnmatchedColumnsCleaner;
use Nowo\TaskBoardBundle\Sync\Time\TimeEntryPhase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function basename;
use function in_array;
use function intdiv;
use function max;
use function min;

use const PHP_INT_MAX;

/**
 * Since 1.23: links a board to a remote list and keeps it in sync — an idempotent upsert keyed by the same
 * (import scope, external id) the file imports use, resumable from a cursor, one run per board.
 *
 * Every run clears the entity manager after each page (memory stays flat): entities loaded before the call are
 * detached afterwards. Nothing here stores, logs or dispatches the credential.
 */
final readonly class TaskBoardSyncService
{
    /**
     * A run whose heartbeat is older than this is considered dead and its lock may be taken over. Public since 3.3.0
     * (audit ZCFv3-L1: {@see SyncNativeFieldReread} applies the same rule).
     */
    public const STALE_AFTER = 'PT10M';

    /** Since 3.35.1: the pages of a pass that another one follows, while a run reads what *Add new only* runs left. */
    private const UPDATES_PASSES = 'updates.passes';

    /** The incremental window starts this long before the watermark (clock skew; the upsert is idempotent). */
    private const OVERLAP_SECONDS = 120;

    /**
     * Since 3.35.1: a run that only has details left reads what changed at the provider again after this long, so the
     * board does not wait for the last detail.
     */
    private const CATCH_UP_AFTER = 'PT15M';

    /** Since 3.35.1: slices of details in a row that may end with nothing new kept. */
    private const MAX_DRAIN_STALLS = 3;

    /** The page size the safety cap counts with (contract §4). */
    private const PAGE_SIZE = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SyncStore $store,
        private SyncTaskWriter $writer,
        private TaskProviderRegistry $providers,
        private TaskBoardResourceAccessChecker $accessChecker,
        private ?ProviderCredentialResolverInterface $credentials = null,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private LoggerInterface $logger = new NullLogger(),
        private ClockInterface $clock = new NativeClock(),
        private int $maxTasksPerRun = 5000,
        // Since audit EG-L2: the most task pages one run reads over all its slices (`sync.max_pages_per_run`).
        private int $maxPagesPerRun = 1000,
        private float $maxArchiveRatio = 0.5,
        private int $historyKeep = 50,
        private int $maxBytesPerRun = 1_073_741_824,
        // Since 1.25: people directory, time phase, sources.
        private ?TaskSyncPeopleDirectoryService $people = null,
        private ?TimeEntryPhase $timePhase = null,
        private ?BoardColumnManager $columnManager = null,
        // Since 1.27.0 (TB-SYNC-2): resumes the re-application of changed people mappings after each run.
        private ?PeopleMappingService $peopleMapping = null,
        // Since 1.28.0 (TB-SYNC-4): `unmatchedColumns: delete`.
        private ?UnmatchedColumnsCleaner $unmatchedColumns = null,
        // Since 1.28.0 (TB-SYNC-4): colour, order and the source's description at the end of the first import.
        private ?FirstImportFinisher $createdColumns = null,
        // Since 2.15.1 (audit OM TB-M1): reopens the manager a failed run closed (worker mode).
        private ?ManagerRegistry $managerRegistry = null,
        // Since 3.0.0 (audit ZAS-V1): TaskBoard rows the application's manager holds are read again by id at each write
        // entry (none: a service built by hand works on the rows it is given, as in 2.x).
        private ?TaskBoardEntityManager $rows = null,
        // Since 3.11.1 (audit ZGN-L2): the dispatcher of the task change events (TASK_REMOTE_ARCHIVED / RESTORED), so
        // they reach the host-commit relay with `events.after_host_commit` (null: `$eventDispatcher`, as before).
        private ?EventDispatcherInterface $taskEvents = null,
        // Since 3.28.0 (ClickUp P0): with `sync.diagnostics`, each run also removes the samples past their `ttl_days`.
        private ?SyncDiagnostics $diagnostics = null,
        // Since 3.31.0 (ClickUp P1, `sync.backlog.enabled`): what the per-run budgets leave is kept and drained by every run.
        private ?SyncBacklogDrainer $backlog = null,
        // Since 3.31.0 (ClickUp P5): an unlink also forgets what the host's raw archive keeps for the connection.
        private ?SyncRawArchiver $archiver = null,
        // Since 3.31.0 (audit ZQU-M1): linking or unlinking a ClickUp connection forgets its "feature off" flags.
        private ?ClickUpReadInterface $reader = null,
        // Since 3.35.1: says which step the run is in.
        private ?SyncProgressRecorder $progress = null,
    ) {
    }

    /**
     * Links the board to a remote list (the first step of the connection page); the first run imports it.
     *
     * @param array<string, bool|string|null> $options createMissingColumns, fallbackColumnId, importComments,
     *                                                 importAttachments, archiveRemoteDeletions, since 1.28.0
     *                                                 unmatchedColumns (`keep`, the default, or `delete`)
     * @param iterable<mixed> $statusColumnMap since 1.25: the dialog's `list<{status, column}>`
     */
    public function link(TaskBoard $board, TaskProviderInterface $provider, ProviderCredential $credential, RemoteContainer $container, object $actor, array $options = [], iterable $statusColumnMap = []): TaskBoardConnection
    {
        $board = $this->own($board);
        if ($this->store->findConnection($board) instanceof TaskBoardConnection) {
            throw new LogicException('The board is already linked.');
        }
        $connection = new TaskBoardConnection(
            board: $board,
            provider: $provider->id(),
            importScope: Text::cut($provider->importScope($credential), 64),
            connectionRef: Text::cut($credential->connectionRef, 191),
            containerId: Text::cut($container->id, 128),
            containerLabel: $container->name,
            createdBy: $this->managedUser($actor),
            containerPath: $container->path,
            options: $options,
        );
        // Since 1.25: a folder / space source, and the dialog's status → column map ("__create" columns are created
        // now, when the link is confirmed, in the statuses' order).
        $location = RemoteLocation::fromContainerId($container->id);
        if ($location instanceof RemoteLocation) {
            $connection->setLocation($location);
        }
        $map = StatusColumns::clean($statusColumnMap, $board);
        // Since 2.5.0 (TB-13): "__create" columns only for an actor who may manage the board's columns; otherwise the
        // status stays unresolved and its tasks go where an unmapped status goes.
        $mayCreate = $this->columnManager instanceof BoardColumnManager && $this->accessChecker->canManageColumns($actor, $board);
        foreach ($map as $entry) {
            if ($entry['column'] === StatusColumns::CREATE && $mayCreate && !$this->hasColumnNamed($board, $entry['status'])) {
                $connection->addCreatedColumn($this->columnManager->add($board, new BoardColumnFormData(name: Text::cut($entry['status'], 255)), $actor)->getId()); // @igor-ignore - writes the board, the manager keeps no state
            }
        }
        $connection->setStatusColumnMap($map);
        $this->entityManager->persist($connection);
        $this->entityManager->flush();
        $this->forgetReads($connection);
        $this->eventDispatcher?->dispatch(new BoardConnectionEvent($board, $provider->id(), $connection->getContainerId(), $connection->getContainerLabel(), $connection->getConnectionRef(), $actor), TaskBoardEvents::BOARD_CONNECTION_LINKED);
        $this->logger->info('TaskBoard sync linked', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'provider' => $provider->id()]);

        return $connection;
    }

    /**
     * Since 1.25: replaces the status → column map of a linked board (the connection page); "__create" columns are
     * created now. Since 2.5.0 (TB-13, audit IM-L1) they are created only for an `$actor` who may manage the board's
     * columns; without an actor none is created (fail closed, a warning is logged) and the status stays unresolved.
     *
     * @param iterable<mixed> $statusColumnMap
     */
    public function updateStatusColumnMap(TaskBoard $board, iterable $statusColumnMap, ?object $actor = null): ?TaskBoardConnection
    {
        $board      = $this->own($board);
        $connection = $this->store->findConnection($board);
        if (!$connection instanceof TaskBoardConnection) {
            return null;
        }
        $map = StatusColumns::clean($statusColumnMap, $board);
        // Since 2.5.0 (TB-13, audit IM-L1): "__create" columns only for an actor who may manage the board's columns.
        $mayCreate = $this->columnManager instanceof BoardColumnManager && $actor !== null && $this->accessChecker->canManageColumns($actor, $board);
        if ($actor === null && StatusColumns::hasCreate($map)) {
            $this->logger->warning('TaskBoard status map: no column created without an actor', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId()]);
        }
        foreach ($map as $entry) {
            if ($entry['column'] === StatusColumns::CREATE && $mayCreate && !$this->hasColumnNamed($board, $entry['status'])) {
                $this->columnManager->add($board, new BoardColumnFormData(name: Text::cut($entry['status'], 255)), $actor); // @igor-ignore - writes the board, the manager keeps no state
            }
        }
        $connection->setStatusColumnMap($map);
        $this->entityManager->flush();

        return $connection;
    }

    /** Removes the link and its sync state; the tasks, their import links and the stored files stay. */
    /** Since 3.11.1 (audit ZGS-L2): whether the board follows a provider now. */
    public function isLinked(TaskBoard $board): bool
    {
        return $this->store->findConnection($board) instanceof TaskBoardConnection;
    }

    public function unlink(TaskBoard $board, object $actor): void
    {
        $board      = $this->own($board);
        $connection = $this->store->findConnection($board);
        if (!$connection instanceof TaskBoardConnection) {
            return;
        }
        $event     = new BoardConnectionEvent($board, $connection->getProvider(), $connection->getContainerId(), $connection->getContainerLabel(), $connection->getConnectionRef(), $actor);
        $directory = $connection->getDirectory();
        // Since 1.25 (audit FP-L5): the unlink holds the board's sync lock, so a running sync is refused (and refuses
        // us), and it is one transaction: the connection, its sync rows and the directory prune go together or not at all.
        $now    = $this->clock->now();
        $lockId = TaskSyncRun::newId();
        if (!$this->store->acquireLock($connection, $lockId, $now, $now->sub(new DateInterval(self::STALE_AFTER)))) {
            throw new SyncBusyException($board->getId());
        }
        $connectionId = $connection->getId();
        $db           = $this->entityManager->getConnection();
        $level        = $db->getTransactionNestingLevel();
        $db->beginTransaction();
        try {
            $this->store->deleteConnection($connection);
            // Since 1.25: the people directory goes (anonymised where still referenced) with its last connection.
            if ($directory instanceof TaskSyncDirectory && $this->people instanceof TaskSyncPeopleDirectoryService) {
                $this->people->pruneDirectory($directory);
            }
            $db->commit();
        } catch (Throwable $exception) {
            // Since 2.20.0 (audit PX-L6): a rollback the server made impossible never keeps the lock.
            TransactionRollback::toLevel($db, $level);
            $this->store->releaseLock($connectionId, $lockId);

            throw $exception;
        }
        $this->archiver?->forgetConnection($connectionId);
        $this->forgetReads($connection);
        $this->eventDispatcher?->dispatch($event, TaskBoardEvents::BOARD_CONNECTION_UNLINKED);
        $this->logger->info('TaskBoard sync unlinked', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'provider' => $event->provider]);
    }

    /** Since 3.31.0 (audit ZQU-M1): the read port asks ClickUp again about the features of a (re)linked connection. */
    private function forgetReads(TaskBoardConnection $connection): void
    {
        if ($connection->getProvider() === ClickUpTaskProvider::ID) {
            $this->reader?->forget($connection->getConnectionRef());
        }
    }

    /** Asks a running run of the board to stop after its current page. */
    public function requestCancel(TaskBoard $board, string $runId): bool
    {
        $run = $this->store->findRun($runId);
        if (!$run instanceof TaskSyncRun || $run->getBoardId() !== $board->getId() || ($run->getStatus()->isTerminal() && !$run->getStatus()->isResumable() && $run->getConnection()->getCursor()?->runId !== $runId)) {
            return false;
        }
        $run->requestCancel();
        $connection = $run->getConnection();
        if ($connection->getRunningRunId() === null) {
            // A paused run (nothing running): it ends now.
            $connection->setCursor(null);
            $run->record(SyncReport::fromArray(['status' => SyncStatus::Cancelled->value] + ($run->getReport()?->toArray() ?? [])), $this->clock->now());
        }
        $this->entityManager->flush();

        return true;
    }

    /**
     * The linked board's run: its provider, list, stored options and cursor, with the credential the host gives.
     */
    public function runLinked(TaskBoard $board, SyncOptions $options): SyncReport
    {
        $board      = $this->own($board);
        $connection = $this->store->findConnection($board);
        if (!$connection instanceof TaskBoardConnection) {
            return $this->bare($board, '', SyncStatus::Failed, 'not_linked');
        }
        if (!$this->providers->has($connection->getProvider())) {
            return $this->refuse($board, $connection, $connection->getProvider(), 'provider_unavailable', $options);
        }
        $credential = $this->credentials?->credentialFor($board, $connection->getConnectionRef());
        if (!$credential instanceof ProviderCredential) {
            return $this->refuse($board, $connection, $connection->getProvider(), 'credential_unavailable', $options);
        }

        return $this->run($board, $this->providers->get($connection->getProvider()), $credential, $connection->getContainerId(), new SyncOptions(
            actor: $options->actor,
            trigger: $options->trigger,
            full: $options->full,
            dryRun: $options->dryRun,
            createMissingColumns: $connection->option('createMissingColumns', $options->createMissingColumns),
            fallbackColumnId: $connection->fallbackColumnId() ?? $options->fallbackColumnId,
            importComments: $connection->option('importComments', $options->importComments),
            importAttachments: $connection->option('importAttachments', $options->importAttachments),
            // Since 3.2.0: *Add new only* leaves the imported tasks alone, deletions included.
            archiveRemoteDeletions: !$options->createOnly && $connection->option('archiveRemoteDeletions', $options->archiveRemoteDeletions),
            allowMassArchive: $options->allowMassArchive,
            maxPages: $options->maxPages,
            timeBudgetSeconds: $options->timeBudgetSeconds,
            people: $options->people,
            requirePeopleMapping: $options->requirePeopleMapping,
            timeEntries: $options->timeEntries,
            timeFrom: $options->timeFrom,
            timeFallbackPerTask: $options->timeFallbackPerTask,
            watchers: $options->watchers,
            // Since 3.26.0 (Q-C-2): an import plan's "no checklists" holds for the board's later runs too.
            checklists: $options->checklists && $connection->option(TaskBoardConnection::OPTION_CHECKLISTS, true),
            createOnly: $options->createOnly,
            // Since 3.26.0 (Q-IU-6): an import plan's per-sync choice wins over the global `sync.list_as_tag`.
            listAsTag: $connection->listAsTag() ?? $options->listAsTag,
        ));
    }

    /**
     * One run (or one slice of it). The first use links the board to `$listId`; a board linked to another list or
     * provider is refused. A concurrent run of the board gets status Busy and writes nothing.
     */
    public function run(TaskBoard $board, TaskProviderInterface $provider, ProviderCredential $credential, string $listId, SyncOptions $options, ?SyncCursor $resume = null): SyncReport
    {
        $board = $this->own($board);
        // A caller may pass an actor detached by an earlier clear (e.g. an uninitialised proxy): the access check and
        // its BOARD_ACCESS_CHECK listeners get the managed instance, which they may read safely.
        $actor = $this->attached($options->actor);
        if (!$this->accessChecker->canManageBoardConnection($actor, $board)) {
            return $this->refuse($board, $this->store->findConnection($board), $provider->id(), 'actor_not_allowed', $options);
        }
        $connection = $this->store->findConnection($board);
        if (!$connection instanceof TaskBoardConnection) {
            try {
                $container  = $provider->findContainer($credential, $listId) ?? new RemoteContainer($listId, $listId, ContainerType::List, null, true, false);
                $connection = $this->link($board, $provider, $credential, $container, $actor);
            } catch (RateLimitedException $exception) {
                // Since 3.35.1: nothing is linked yet; the same call goes on after the wait.
                return $this->bare($board, $provider->id(), SyncStatus::RateLimited, null, retryAfter: $exception->retryAfterSeconds);
            }
        } elseif ($connection->getProvider() !== $provider->id() || $connection->getContainerId() !== $listId) {
            return $this->bare($board, $provider->id(), SyncStatus::Failed, 'board_linked_elsewhere');
        } else {
            try {
                $refusal = $this->scopeRefusal($provider, $credential, $connection);
            } catch (RateLimitedException $exception) {
                // Since 3.35.1: an adapter that asks its provider for the scope: the run that would go on waits, as at any request.
                return $this->refuse($board, $connection, $provider->id(), null, $options, $exception->retryAfterSeconds);
            }
            if ($refusal !== null) {
                // Since 3.12.0 (audit ZGW-L1): the credential now names another site or workspace than the one the board was
                // linked with (a host changed a Jira connection's site under the same reference): refused before any request,
                // or the run would mix two sites' tasks and archive the first one's.
                return $this->refuse($board, $connection, $provider->id(), $refusal, $options);
            }
        }

        $now    = $this->clock->now();
        $resume = $options->dryRun ? null : ($resume ?? $connection->getCursor());
        // Since 3.35.1: a run goes on with what it was asked for, whoever asks for the next slice.
        $options = $resume instanceof SyncCursor ? $options->continuing($resume) : $options;
        $runId   = $resume instanceof SyncCursor && $resume->runId !== '' ? $resume->runId : TaskSyncRun::newId();
        if (!$this->store->acquireLock($connection, $runId, $now, $now->sub(new DateInterval(self::STALE_AFTER)))) {
            return $this->bare($board, $provider->id(), SyncStatus::Busy, null, $runId);
        }

        $connectionId = $connection->getId();
        try {
            // Since 3.35.1: as the last run left it (another one may have ended since the connection was read).
            if ($this->entityManager->contains($connection)) {
                $this->entityManager->refresh($connection);
            }
            $ctx = $this->context($board, $connection, $provider, $credential, $options, $resume, $runId, $now);
            $this->attach($ctx);
            $limited = null;
            $run     = $this->store->findRun($runId);
            if ($run instanceof TaskSyncRun && $run->getReport() instanceof SyncReport) {
                $ctx->resumeFrom($run->getReport());
            } else {
                $run = new TaskSyncRun($runId, $connection, $board->getId(), $this->managedUser($options->actor), $options->trigger->value, $ctx->mode->value, $options->dryRun, $now);
                $this->entityManager->persist($run);
                if ($ctx->mode === SyncMode::Initial || $ctx->mode === SyncMode::Full) {
                    try {
                        $ctx->total = $provider->findContainer($credential, $listId)?->taskCount;
                    } catch (RateLimitedException $exception) {
                        // Since 3.35.1: the run waits as at any other request. Its next slice reads the tasks and does without
                        // the total, so a limit that comes back here never keeps it from moving forward.
                        $limited = $exception;
                    }
                }
                // Audit EG-L2: a run reads at most max_pages_per_run task pages. Audit EG-L7: never fewer from the list's
                // task count, which may leave out the subtasks and closed tasks the pages hold.
                $ctx->pageCap = $this->maxPagesPerRun;
            }
            $connection->markRun($now);
            $run->record($ctx->report(SyncStatus::Running), $now);
            $this->entityManager->flush();
            $this->eventDispatcher?->dispatch(new SyncStartedEvent($board, $runId, $provider->id(), $ctx->mode, $options->trigger, $ctx->actor, $options->dryRun), TaskBoardEvents::SYNC_STARTED);
            $this->logger->info('TaskBoard sync started', $this->logContext($ctx));

            if ($limited instanceof RateLimitedException) {
                $ctx->retryAfter = $limited->retryAfterSeconds;
            }
            $status = $limited instanceof RateLimitedException ? SyncStatus::RateLimited : $this->execute($ctx);
            $report = $this->finish($ctx, $status);
        } catch (Throwable $exception) {
            // Anything before the phases (the provider's container lookup, the database): the run fails cleanly.
            $this->logger->error('TaskBoard sync failed', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'run_id' => $runId] + $this->failure($exception));
            $report = $this->bare($board, $provider->id(), SyncStatus::Failed, $exception instanceof ProviderException ? $exception->errorCode->value : 'internal', $runId);
            try {
                $this->store->findRun($runId)?->record($report, $this->clock->now());
                $this->entityManager->flush();
            } catch (Throwable) {
                // The history row stays as it was; the lock is still released.
            }
            RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);
            $this->eventDispatcher?->dispatch(new SyncFailedEvent($board, $report->errors[0], $report), TaskBoardEvents::SYNC_FAILED);

            return $report;
        } finally {
            $this->store->releaseLock($connectionId, $runId);
        }
        // Since 1.27.0 (TB-SYNC-2): mapping changes not yet re-applied to the imported tasks continue after each run
        // (outside the run's lock: the re-association takes each board's lock itself).
        if (!$options->dryRun) {
            $this->resumePeople($connectionId, $options->actor);
        }

        return $report;
    }

    /** Since 1.27.0: continues the directory's unfinished re-associations (each refusal stays pending; see PeopleMappingService::resume()). */
    private function resumePeople(string $connectionId, object $actor): void
    {
        $directory = $this->peopleMapping instanceof PeopleMappingService ? $this->entityManager->find(TaskBoardConnection::class, $connectionId)?->getDirectory() : null;
        if ($directory instanceof TaskSyncDirectory) {
            $this->peopleMapping?->resume($directory, $this->attached($actor));
        }
    }

    private function context(TaskBoard $board, TaskBoardConnection $connection, TaskProviderInterface $provider, ProviderCredential $credential, SyncOptions $options, ?SyncCursor $resume, string $runId, DateTimeImmutable $now): SyncRunContext
    {
        $watermark = $connection->getWatermark();
        $mode      = $resume->mode ?? ($options->full ? SyncMode::Full : ($watermark instanceof DateTimeImmutable ? SyncMode::Incremental : SyncMode::Initial));
        $since     = $resume instanceof SyncCursor ? $resume->updatedSince : ($mode === SyncMode::Incremental ? $this->startOf($connection, $options->createOnly) : null);
        $ctx       = new SyncRunContext($runId, $board, $connection, $provider, $credential, $options, $options->actor, $mode, $since, $now, $connection->getImportScope(), $this->maxBytesPerRun);
        if ($resume instanceof SyncCursor) {
            $ctx->phase            = $resume->phase;
            $ctx->providerCursor   = $resume->providerCursor;
            $ctx->highWatermark    = $resume->highWatermark;
            $ctx->pagesDone        = $resume->pagesDone;
            $ctx->tasksSeen        = $resume->tasksSeen;
            $ctx->pageCap          = $resume->pageCap;
            $ctx->pending          = $resume->pendingDependencies;
            $ctx->timeWindowStart  = $resume->timeWindowStart;
            $ctx->timeChunk        = $resume->timeChunk;
            $ctx->timeSplitStart   = $resume->timeSplitStart;
            $ctx->timeSplitSeconds = $resume->timeSplitSeconds;
            $ctx->timeMode         = $resume->timeMode;
            $ctx->drainPending     = $resume->drainPending;
            $ctx->drainStalls      = $resume->drainStalls;
            $ctx->drainLeast       = $resume->drainLeast;
            $ctx->drainStored      = $resume->drainStored;
            $ctx->caughtUp         = $resume->caughtUp;
        }
        // Since 1.25: people (and so tracked time) go through the directory only when the run asks for them.
        $ctx->directoryId = $options->people ? $connection->getDirectory()?->getId() : null;
        // Since 3.31.0 (ClickUp P1): a dry run keeps nothing, the backlog included.
        $ctx->backlogOn = $this->backlog instanceof SyncBacklogDrainer && !$options->dryRun;

        return $ctx;
    }

    /**
     * The phases; returns how the slice ended. Provider errors, limits and unexpected errors become statuses.
     */
    private function execute(SyncRunContext $ctx): SyncStatus
    {
        // Audit ZQU-v-L4: one deadline for the whole slice (task pages, backlog drain, time phase).
        $deadline = $ctx->options->timeBudgetSeconds !== null ? $this->clock->now()->getTimestamp() + $ctx->options->timeBudgetSeconds : null;
        try {
            // Since 3.35.1: a slice of a run whose tasks are in reads details with the budgets of a new run (each later run
            // would get them). Only such a slice, with nothing else to do first, can be one that made no progress.
            $wasPending  = $ctx->drainPending;
            $detailsOnly = false;
            $drained     = null;
            if ($wasPending) {
                $ctx->renewBudgets();
                if ($this->catchUpIsDue($ctx, $deadline)) {
                    $this->catchUp($ctx);
                }
                $detailsOnly = $ctx->phase === SyncPhase::Deletions || $ctx->phase === SyncPhase::Done;
                // A slice of details between two reads of the changes, however long these take.
                $ctx->caughtUp = !$detailsOnly;
            }
            if ($ctx->phase === SyncPhase::Tasks && $ctx->pagesDone === 0) {
                $this->progress?->enter($ctx, SyncProgress::PEOPLE);
                $this->refreshPeople($ctx);
            }
            $source = $detailsOnly ? null : $this->source($ctx);
            if ($ctx->phase === SyncPhase::Tasks) {
                $ctx->step  = SyncProgress::TASKS;
                $slicePages = 0;
                $sliceSeen  = $ctx->tasksSeen;
                // Audit EG-L2 (contract §4): a slice reads at most ceil(max_tasks_per_run / 100) + 1 pages, and the
                // run (all its slices: the page count is kept in the cursor) at most its page cap.
                $pageCap = intdiv($this->maxTasksPerRun + self::PAGE_SIZE - 1, self::PAGE_SIZE) + 1;
                $runCap  = $ctx->pageCap > 0 ? $ctx->pageCap : $this->maxPagesPerRun;
                while (true) {
                    if ($this->store->isCancelRequested($ctx->runId)) {
                        return SyncStatus::Cancelled;
                    }
                    if ($slicePages >= $pageCap || $ctx->pagesDone >= $runCap) {
                        $ctx->pageCapped = true;
                        throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
                    }
                    $page = $source instanceof RemoteSource && $ctx->provider instanceof SourceProviderInterface
                        ? $ctx->provider->fetchSourceTasks($ctx->credential, $source, $ctx->updatedSince, $ctx->providerCursor)
                        : $ctx->provider->fetchTasks($ctx->credential, $ctx->connection->getContainerId(), $ctx->updatedSince, $ctx->providerCursor);
                    if ($page->morePasses && !$ctx->options->createOnly && $ctx->connection->hasUpdatesLeft()) {
                        $ctx->count(self::UPDATES_PASSES);
                    }
                    $seenWas = $ctx->tasksSeen;
                    $this->writer->writePage($ctx, $page->tasks);
                    $this->dispatchTaskEvents($ctx);
                    $this->backlog?->flush($ctx);
                    $this->reload($ctx);
                    ++$ctx->pagesDone;
                    ++$slicePages;
                    $ctx->providerCursor = $page->nextCursor;
                    if ($page->lastPage || $page->nextCursor === null) {
                        break;
                    }
                    if ($ctx->tasksSeen === $seenWas && !$page->passEnded) {
                        // A page that brings no new task (empty, or only ids already read): the list does not advance.
                        $ctx->warn('paging_stopped');
                        $ctx->pagingStopped = true;
                        break;
                    }
                    $this->progress($ctx);
                    if (($ctx->options->maxPages !== null && $slicePages >= $ctx->options->maxPages)
                        || ($deadline !== null && $this->clock->now()->getTimestamp() >= $deadline)
                        || $ctx->tasksSeen - $sliceSeen >= $this->maxTasksPerRun) {
                        return SyncStatus::Paused;
                    }
                }
                $this->writer->resolvePending($ctx);
                $ctx->phase          = SyncPhase::Deletions;
                $ctx->providerCursor = null;
            }
            if ($ctx->phase === SyncPhase::Deletions && $ctx->options->archiveRemoteDeletions && !$ctx->drainPending) {
                $this->progress?->enter($ctx, SyncProgress::DELETIONS);
                try {
                    $ids      = [];
                    $existing = $source instanceof RemoteSource && $ctx->provider instanceof SourceProviderInterface
                        ? $ctx->provider->existingSourceTaskIds($ctx->credential, $source)
                        : $ctx->provider->existingTaskIds($ctx->credential, $ctx->connection->getContainerId());
                    foreach ($existing as $id) {
                        $ids[Text::cut($id, 128)] = true;
                    }
                    $this->writer->applyDeletions($ctx, $ids, $this->maxArchiveRatio);
                    $this->dispatchTaskEvents($ctx);
                } catch (RateLimitedException $exception) {
                    throw $exception;
                } catch (ProviderException) {
                    // A partial scan never archives anything.
                    $ctx->warn('deletions_skipped');
                }
            }
            if ($ctx->phase === SyncPhase::Deletions) {
                // Since 3.31.0 (ClickUp P1): every run drains the backlog, oldest first, within its budgets (never fails it).
                // Audit ZQU-M3: it heartbeats the run and stops at the slice's time budget (the rows left stay pending).
                // Audit ZQU-v2-L3: a slice whose time is already spent pauses with the drain pending, so the next slice
                // drains (with its own time) without scanning for deletions again.
                if ($ctx->backlogOn && !$ctx->drainPending && $deadline !== null && $this->clock->now()->getTimestamp() >= $deadline && $this->backlog?->hasDue($ctx) === true) {
                    $ctx->drainPending = true;
                    $ctx->step         = SyncProgress::DETAILS;

                    return SyncStatus::Paused;
                }
                $drained    = $this->drain($ctx, $deadline, $detailsOnly);
                $ctx->phase = SyncPhase::TimeEntries;
            }
            // Since 3.35.1: whatever the first drain left, the tracked time comes next and the run's tasks count as synced
            // (`$ctx->completed`): neither waits for the slices the rest of the details may need.
            if ($ctx->phase === SyncPhase::TimeEntries) {
                if (!$ctx->options->dryRun && $this->timePhase instanceof TimeEntryPhase && $this->timePhase->supports($ctx)) {
                    $detailsOnly = false;
                    $this->progress?->enter($ctx, SyncProgress::TIME);
                    if (!$this->timePhase->run($ctx, $deadline)) {
                        return $this->store->isCancelRequested($ctx->runId) ? SyncStatus::Cancelled : SyncStatus::Paused;
                    }
                }
                // Since 1.28.0: the end of the whole first import (every slice, the time phase included), without error.
                if ($ctx->connection->createdColumns() !== [] || !$ctx->connection->getLastSuccessAt() instanceof DateTimeImmutable) {
                    $this->createdColumns?->finish($ctx);
                }
                if ($this->unmatchedColumns?->isDue($ctx) === true) {
                    $this->unmatchedColumns->resolve($ctx);
                }
                $ctx->phase     = SyncPhase::Done;
                $ctx->completed = true;
            }
            if ($ctx->drainPending) {
                $drained ??= $this->drain($ctx, $deadline, $detailsOnly);
            }
            if ($deadline !== null && ($wasPending || $ctx->drainPending) && $this->store->isCancelRequested($ctx->runId)) {
                return SyncStatus::Cancelled;
            }
            if ($ctx->drainPending) {
                $ctx->step = SyncProgress::DETAILS;
                if ($drained?->retryAfter !== null) {
                    $ctx->retryAfter = $drained->retryAfter;

                    return SyncStatus::RateLimited;
                }

                return SyncStatus::Paused;
            }
            if ($ctx->backlogOn) {
                $this->backlog?->conclude($ctx, $drained?->retryAfter !== null);
            }

            return SyncStatus::Succeeded;
        } catch (RateLimitedException $exception) {
            $ctx->retryAfter = $exception->retryAfterSeconds;

            return SyncStatus::RateLimited;
        } catch (SyncRefusedException $exception) {
            $ctx->refusalCode = $exception->refusal->code;

            return SyncStatus::Refused;
        } catch (ProviderException $exception) {
            $ctx->errors[] = new SyncError($exception->errorCode->value);

            return SyncStatus::Failed;
        } catch (Throwable $exception) {
            $this->logger->error('TaskBoard sync error', $this->logContext($ctx) + $this->failure($exception));
            $ctx->errors[] = new SyncError('internal');

            return SyncStatus::Failed;
        }
    }

    /**
     * Since 3.35.1: one drain of the backlog, and whether the run goes on with another slice for what it left
     * (`$ctx->drainPending`). Only a slice with a time budget leaves work to the next one: without it a run ends here, as
     * before, and the next run goes on. The run ends too when nothing is due (rows waiting for their next attempt do not
     * hold it), when a slice that had nothing else to do made no progress, and after {@see self::MAX_DRAIN_STALLS} slices
     * in a row that kept nothing new: those the provider's limit stopped before their first detail and, whatever they
     * say they did, those that store no comment, file or subtask and do not bring what the backlog can still ask for below
     * the least it was. That least only goes down while the run reads details, so no round of cursors or remote versions, of
     * any length, keeps a run going; a read of the changes (at most every {@see self::CATCH_UP_AFTER}) may bring new rows.
     */
    private function drain(SyncRunContext $ctx, ?int $deadline, bool $detailsOnly): ?SyncBacklogDrain
    {
        $ctx->drainPending = false;
        if (!$detailsOnly && $deadline !== null && $ctx->backlogOn) {
            $this->backlog?->flush($ctx);
            $ctx->drainLeast = max($ctx->drainLeast ?? 0, $this->backlog?->left($ctx) ?? 0);
        }
        $drain = $this->backlog?->drain($ctx, fn () => $this->reload($ctx), fn () => $this->progress($ctx), $deadline);
        if (!$drain instanceof SyncBacklogDrain || $deadline === null || $this->backlog?->hasDue($ctx) !== true) {
            $ctx->drainStalls = 0;

            return $drain;
        }
        $limited          = $drain->retryAfter !== null;
        $left             = $this->backlog->left($ctx);
        $stored           = $ctx->commentsCreated + $ctx->stat('checklist.created') + $ctx->filesCopied;
        $still            = $drain->settled === 0 || ($stored <= $ctx->drainStored && $left >= ($ctx->drainLeast ?? PHP_INT_MAX));
        $ctx->drainLeast  = min($left, $ctx->drainLeast ?? $left);
        $ctx->drainStored = $stored;
        if (!$still) {
            $ctx->drainStalls = 0;
        } elseif ($limited || $detailsOnly) {
            ++$ctx->drainStalls;
        }
        $ctx->drainPending = ($limited || $drain->settled > 0 || !$detailsOnly) && $ctx->drainStalls < self::MAX_DRAIN_STALLS;

        return $drain;
    }

    /** Since 3.35.1: the tasks of a run that only has details left were read a while ago. */
    private function catchUpIsDue(SyncRunContext $ctx, ?int $deadline): bool
    {
        $last = $ctx->connection->getLastSuccessAt();

        return $deadline !== null && !$ctx->caughtUp && $ctx->phase === SyncPhase::Done && $ctx->connection->getWatermark() instanceof DateTimeImmutable
            && $last instanceof DateTimeImmutable && $last <= $this->clock->now()->sub(new DateInterval(self::CATCH_UP_AFTER));
    }

    /**
     * Since 3.35.1: the same run reads the tasks changed since the watermark, then the tracked time since its last window,
     * and goes on with the details (the deletions wait for the next run: their scan reads every id).
     */
    private function catchUp(SyncRunContext $ctx): void
    {
        $ctx->phase          = SyncPhase::Tasks;
        $ctx->providerCursor = null;
        $ctx->pagesDone      = 0;
        $ctx->updatedSince   = $this->since($ctx->connection);
    }

    /** The start of an incremental read: the watermark less the overlap. */
    private function since(TaskBoardConnection $connection): ?DateTimeImmutable
    {
        return $connection->getWatermark()?->sub(new DateInterval('PT' . self::OVERLAP_SECONDS . 'S'));
    }

    /**
     * Since 3.35.1: where a new incremental run starts: a run that updates goes back to what *Add new only* runs left (null: the
     * whole list), once; those runs read from the watermark, like any other before.
     */
    private function startOf(TaskBoardConnection $connection, bool $createOnly): ?DateTimeImmutable
    {
        $since = $this->since($connection);
        if ($createOnly || !$connection->hasUpdatesLeft()) {
            return $since;
        }
        $left = $connection->updatesLeftSince();

        return $left instanceof DateTimeImmutable && $since instanceof DateTimeImmutable ? min($left, $since) : null;
    }

    /** Since 3.35.1: with the watermark, what a completed run leaves to update, or that it read all that was left. */
    private function noteUpdatesLeft(SyncRunContext $ctx, bool $hold): void
    {
        $connection = $ctx->connection;
        if ($ctx->options->createOnly) {
            if ($ctx->stat(SyncTaskWriter::UPDATES_LEFT) > 0) {
                $connection->leaveUpdates($ctx->updatedSince);
            }

            return;
        }
        $left = $connection->updatesLeftSince();
        if (!$hold && $connection->hasUpdatesLeft() && (!$ctx->updatedSince instanceof DateTimeImmutable || ($left instanceof DateTimeImmutable && $ctx->updatedSince <= $left))) {
            $connection->clearUpdatesLeft();
        }
    }

    /**
     * Since 3.35.1: what *Add new only* runs left is longer than a run may read (`sync.max_pages_per_run`): the next run goes on
     * from the last change this one read, so that the board is never held by it. Only a list that came oldest change first says
     * that the rest is newer; otherwise, or when that point brings nothing nearer, the mark goes. What may stay unread is
     * said in the report.
     */
    private function shortenUpdatesLeft(SyncRunContext $ctx): void
    {
        $connection = $ctx->connection;
        $left       = $connection->updatesLeftSince();
        $since      = $this->since($connection);
        if ($ctx->updatedSince instanceof DateTimeImmutable && (!$left instanceof DateTimeImmutable || $ctx->updatedSince > $left)) {
            // A run that started later than the mark says nothing about it.
            return;
        }
        $next = $ctx->stat(SyncTaskWriter::UPDATES_UNORDERED) === 0 ? $ctx->highWatermark?->sub(new DateInterval('PT' . self::OVERLAP_SECONDS . 'S')) : null;
        $connection->clearUpdatesLeft();
        // The watermark is as near: the next run starts there, and reads the rest.
        $reached = $next instanceof DateTimeImmutable && $since instanceof DateTimeImmutable && $next >= $since;
        // In whole seconds, as the mark is stored: a part of one would leave it where it was.
        $further = $next instanceof DateTimeImmutable && (!$left instanceof DateTimeImmutable || $next->getTimestamp() > $left->getTimestamp());
        if ($further && !$reached) {
            $connection->leaveUpdates($next);
        }
        // Tasks deferred for a native field wait for a read that starts before them.
        if ((!$further && !$reached) || $ctx->stat(self::UPDATES_PASSES) > 0 || $ctx->stat(SyncNativeFieldWriter::DEFERRED) > 0) {
            $ctx->warn('updates_left_unread');
        }
    }

    private function finish(SyncRunContext $ctx, SyncStatus $status): SyncReport
    {
        $now    = $this->clock->now();
        $report = $ctx->report($status, $status === SyncStatus::Succeeded ? $now : null);
        try {
            $this->reload($ctx);
            if (!$ctx->options->dryRun) {
                $ctx->connection->setCursor($status->isResumable() ? $ctx->cursor() : null);
                // Since 3.35.1: once, when the tasks and the tracked time are in, whatever details are left.
                if ($ctx->completed) {
                    // Audit EG-I11: a list that stopped advancing keeps the previous watermark (the next run reads again
                    // what this one may have missed). Audit ZCFv2-L1: so does a run that deferred tasks because a native
                    // field's definition changed under it (their values come with the next run), and an incremental run
                    // whose watermark *Import it again* cleared meanwhile (the next run reads every task).
                    $rewound = ($ctx->updatedSince instanceof DateTimeImmutable || $ctx->mode === SyncMode::Incremental) && !$ctx->connection->getWatermark() instanceof DateTimeImmutable;
                    $hold    = $ctx->pagingStopped || $rewound || $ctx->stat(SyncNativeFieldWriter::DEFERRED) > 0;
                    $ctx->connection->markSuccess($now, $hold ? null : $ctx->highWatermark);
                    $this->noteUpdatesLeft($ctx, $hold);
                } elseif ($ctx->pageCapped && !$ctx->options->createOnly && $ctx->mode === SyncMode::Incremental && $ctx->connection->hasUpdatesLeft()) {
                    $this->shortenUpdatesLeft($ctx);
                    $report = $ctx->report($status);
                }
            }
            if ($status === SyncStatus::Succeeded) {
                $ctx->perColumn = $this->store->tasksPerColumn($ctx->board);
                $report         = $ctx->report($status, $now);
            }
            $run = $this->store->findRun($ctx->runId);
            $run?->record($report, $now);
            $run?->setTimeMode($ctx->timeMode);
            $this->entityManager->flush();
            $this->store->prune($ctx->connection, $this->historyKeep);
            $this->diagnostics?->purgeExpired();
        } catch (Throwable $exception) {
            $this->logger->error('TaskBoard sync history not saved', $this->logContext($ctx) + $this->failure($exception));
        }

        if ($status === SyncStatus::Failed) {
            $this->logger->warning('TaskBoard sync failed', $this->logContext($ctx) + ['error_code' => $report->errors[0]->code ?? 'internal']);
            $this->eventDispatcher?->dispatch(new SyncFailedEvent($ctx->board, $report->errors[0] ?? new SyncError('internal'), $report), TaskBoardEvents::SYNC_FAILED);
        } else {
            $this->logger->info('TaskBoard sync finished', $this->logContext($ctx) + ['status' => $status->value]);
            $this->eventDispatcher?->dispatch(new SyncFinishedEvent($ctx->board, $report), TaskBoardEvents::SYNC_FINISHED);
        }

        return $report;
    }

    /**
     * Since 1.25: attaches the people directory and refreshes it from the workspace members; refuses a first import
     * whose People step was not saved when the host asks (`requirePeopleMapping`).
     */
    private function refreshPeople(SyncRunContext $ctx): void
    {
        if (!$ctx->options->people || !$this->people instanceof TaskSyncPeopleDirectoryService || !$ctx->provider instanceof PeopleProviderInterface) {
            return;
        }
        $directory = $this->people->directoryFor($ctx->connection, $ctx->provider, $ctx->credential);
        if (!$directory instanceof TaskSyncDirectory) {
            return;
        }
        $ctx->directoryId = $directory->getId();
        if (!$ctx->options->dryRun) {
            $session = $this->people->session($directory, $ctx->board);
            $this->people->refreshMembers($session, $ctx->provider, $ctx->credential);
            foreach ($session->stats as $name => $value) {
                $ctx->count($name, $value);
            }
            foreach ($session->warnings as $code) {
                $ctx->warn($code);
            }
            $this->logger->info('TaskBoard sync people phase done', ['bundle' => 'nowo_task_board', 'board_id' => $ctx->board->getId(), 'directory' => $directory->getId(), 'counts' => $session->stats]);
        }
        // A first import waits for the People step when the host asks and someone is still undecided.
        if ($ctx->options->requirePeopleMapping && !$directory->getReviewedAt() instanceof DateTimeImmutable && $this->store->linkedItems($ctx->connection) === [] && $this->people->unreviewedCount($directory) > 0) {
            throw new SyncRefusedException(new LimitRefusal('people_mapping_required'));
        }
    }

    /** Since 1.25: the folder / space source of the connection (null for a list: the 1.23 calls). */
    private function source(SyncRunContext $ctx): ?RemoteSource
    {
        $location = $ctx->connection->getLocation();
        if ($location->kind === RemoteLocationKind::List || !$ctx->provider instanceof SourceProviderInterface) {
            return null;
        }
        $source = $ctx->provider->findSource($ctx->credential, $location->containerId());
        if (!$source instanceof RemoteSource) {
            throw new ProviderException(ProviderErrorCode::NotFound);
        }

        return $source;
    }

    private function hasColumnNamed(TaskBoard $board, string $name): bool
    {
        foreach ($board->getColumns() as $column) {
            if (StatusColumns::normalize($column->getName()) === StatusColumns::normalize($name)) {
                return true;
            }
        }

        return false;
    }

    /** Progress of a running run: heartbeat, the history row, SYNC_PAGE_DONE. */
    private function progress(SyncRunContext $ctx): void
    {
        $now                    = $this->clock->now();
        $ctx->progressAt        = $now;
        $ctx->progressWrittenAt = $now->getTimestamp();
        $this->store->heartbeat($ctx->connection->getId(), $ctx->runId, $now);
        $report = $ctx->report(SyncStatus::Running);
        $this->store->findRun($ctx->runId)?->record($report, $now);
        $this->entityManager->flush();
        $this->eventDispatcher?->dispatch(new SyncPageDoneEvent($ctx->board, $report), TaskBoardEvents::SYNC_PAGE_DONE);
    }

    private function dispatchTaskEvents(SyncRunContext $ctx): void
    {
        $events          = $ctx->taskEvents;
        $ctx->taskEvents = [];
        if ($ctx->options->dryRun) {
            return;
        }
        foreach ($events as [$kind, $taskId, $externalId]) {
            $task = $this->entityManager->find(Task::class, $taskId);
            if (!$task instanceof Task) {
                continue;
            }
            $taskEvents = $this->taskEvents ?? $this->eventDispatcher;
            if ($kind === 'archived') {
                $taskEvents?->dispatch(new TaskRemoteArchivedEvent($task, $ctx->provider->id(), $externalId, $ctx->runId), TaskBoardEvents::TASK_REMOTE_ARCHIVED);
            } else {
                $taskEvents?->dispatch(new TaskRemoteRestoredEvent($task, $ctx->provider->id(), $externalId, $ctx->runId), TaskBoardEvents::TASK_REMOTE_RESTORED);
            }
        }
    }

    /**
     * Clears the private manager (memory stays flat, REQ-RUNTIME-003 rule 2) and loads the run's board, connection and
     * actor again.
     */
    private function reload(SyncRunContext $ctx): void
    {
        $boardId      = $ctx->board->getId();
        $connectionId = $ctx->connection->getId();
        $actor        = $this->identity($ctx->actor);
        BundleEntityDetacher::detach($this->entityManager);
        $board      = $this->entityManager->find(TaskBoard::class, $boardId);
        $connection = $this->entityManager->find(TaskBoardConnection::class, $connectionId);
        if (!$board instanceof TaskBoard || !$connection instanceof TaskBoardConnection) {
            throw new LogicException('The board or its connection was removed during the sync.');
        }
        $ctx->board      = $board;
        $ctx->connection = $connection;
        if ($actor !== null) {
            $ctx->actor = $this->entityManager->find($actor[0], $actor[1]) ?? $ctx->actor;
        }
        $ctx->positions = [];
        $ctx->fields    = [];
    }

    /** A caller may pass an actor detached by an earlier clear: the run records the managed instance. */
    private function attach(SyncRunContext $ctx): void
    {
        $ctx->actor = $this->attached($ctx->actor);
    }

    /** The managed instance of a mapped entity that is not managed (detached by a clear); else the object itself. */
    private function attached(object $actor): object
    {
        $identity = $this->identity($actor);
        if ($identity === null || $this->entityManager->contains($actor)) {
            return $actor;
        }

        return $this->entityManager->find($identity[0], $identity[1]) ?? $actor;
    }

    /**
     * The class and identifier of a managed entity; null for an object Doctrine does not map.
     *
     * @return array{0: class-string, 1: array<string, mixed>}|null
     */
    private function identity(object $entity): ?array
    {
        try {
            $metadata = $this->entityManager->getClassMetadata($entity::class);
            $id       = $metadata->getIdentifierValues($entity);
        } catch (Throwable) {
            return null;
        }

        return $id === [] ? null : [$metadata->getName(), $id];
    }

    /** The actor as a managed entity for a user association (null when Doctrine does not map it). */
    private function managedUser(object $actor): ?object
    {
        $identity = $this->identity($actor);

        return $identity === null ? null : ($this->entityManager->getReference($identity[0], $identity[1]) ?? null);
    }

    /**
     * Since 2.0.1 (audit HY-B): what a log may say about an unexpected failure: its class and where it was raised. Never its
     * message, which can hold provider data or tokens.
     *
     * @return array{exception: class-string<Throwable>, at: string}
     */
    private function failure(Throwable $exception): array
    {
        return ['exception' => $exception::class, 'at' => basename($exception->getFile()) . ':' . $exception->getLine()];
    }

    /**
     * @return array<string, mixed>
     */
    private function logContext(SyncRunContext $ctx): array
    {
        return [
            'bundle'   => 'nowo_task_board',
            'board_id' => $ctx->board->getId(),
            'run_id'   => $ctx->runId,
            'provider' => $ctx->provider->id(),
            'mode'     => $ctx->mode->value,
            'pages'    => $ctx->pagesDone,
            'created'  => $ctx->created,
            'updated'  => $ctx->updated,
            'archived' => $ctx->archived,
            'restored' => $ctx->restored,
            'skipped'  => $ctx->skipReadOnly + $ctx->skipElsewhere + $ctx->skipLocallyDeleted + $ctx->skipLocallyArchived + $ctx->skipRepeated,
            'files'    => $ctx->filesCopied,
        ];
    }

    /** A report of a run that did not start (no history row). */
    /**
     * Since 3.12.0 (audit ZGW-L1): null when the credential's import scope is the connection's (always for ClickUp, whose
     * scope is the provider id), `foreign_workspace` when it names another one, or the provider's code when the
     * credential itself is refused (no request is made either way).
     */
    private function scopeRefusal(TaskProviderInterface $provider, ProviderCredential $credential, TaskBoardConnection $connection): ?string
    {
        try {
            $scope = Text::cut($provider->importScope($credential), 64);
        } catch (RateLimitedException $exception) {
            throw $exception;
        } catch (ProviderException $exception) {
            return $exception->errorCode->value;
        }

        return $scope === $connection->getImportScope() ? null : 'foreign_workspace';
    }

    /**
     * Since 3.35.1: a linked board's run refused before it started. The refusal is kept in the history, so whoever asked for
     * the run sees why nothing came: on the run it would have resumed when the reason is the connection's (it stays resumable),
     * else on the latest one when it was refused for the same reason (a schedule adds one row, not one per attempt), else on a
     * row of its own. A run that is going, or that ended well or by a cancel, keeps its row, and a history that cannot be
     * written never changes the answer. Without `$code` the provider asked to wait: only a run to resume keeps that.
     */
    private function refuse(TaskBoard $board, ?TaskBoardConnection $connection, string $provider, ?string $code, SyncOptions $options, ?int $retryAfter = null): SyncReport
    {
        $report = $this->bare($board, $provider, $code === null ? SyncStatus::RateLimited : SyncStatus::Failed, $code, retryAfter: $retryAfter);
        if (!$connection instanceof TaskBoardConnection) {
            return $report;
        }
        $now          = $this->clock->now();
        $lockId       = TaskSyncRun::newId();
        $connectionId = $connection->getId();
        $locked       = false;
        try {
            $locked = $this->store->acquireLock($connection, $lockId, $now, $now->sub(new DateInterval(self::STALE_AFTER)));
            if (!$locked) {
                return $report;
            }
            // A run may have ended since the connection was read.
            $this->entityManager->refresh($connection);
            $run = $this->refusedRun($connection, $code, $options->dryRun);
            if (!$run instanceof TaskSyncRun && $code !== null) {
                $run = new TaskSyncRun($lockId, $connection, $board->getId(), $this->managedUser($options->actor), $options->trigger->value, $report->mode->value, $options->dryRun, $now);
                $this->entityManager->persist($run);
            }
            if ($run instanceof TaskSyncRun) {
                $run->record(SyncReport::fromArray([
                    'runId'             => $run->getId(),
                    'status'            => $report->status->value,
                    'dryRun'            => $options->dryRun,
                    'errors'            => $report->toArray()['errors'],
                    'refusalCode'       => null,
                    'retryAfterSeconds' => $retryAfter,
                ] + ($run->getReport() ?? $report)->toArray()), $now);
                $this->entityManager->flush();
                $this->store->prune($connection, $this->historyKeep);
            }
        } catch (Throwable $exception) {
            $this->logger->error('TaskBoard sync refusal not saved', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId()] + $this->failure($exception));
            RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);
        } finally {
            if ($locked) {
                $this->store->releaseLock($connectionId, $lockId);
            }
        }

        return $report;
    }

    /** The run a refusal is written on, or null for one of its own. */
    private function refusedRun(TaskBoardConnection $connection, ?string $code, bool $dryRun): ?TaskSyncRun
    {
        $cursor = $dryRun ? null : $connection->getCursor();
        $run    = $cursor instanceof SyncCursor ? $this->store->findRun($cursor->runId) : null;
        // `actor_not_allowed` is about who asked: the run that waits is somebody else's, and goes on.
        if ($run instanceof TaskSyncRun && $code !== 'actor_not_allowed' && !in_array($run->getStatus(), [SyncStatus::Succeeded, SyncStatus::Cancelled], true)) {
            return $run;
        }
        $latest = $code === null ? null : $this->store->latestRuns($connection, 1)[0] ?? null;
        $report = $latest?->getReport();

        return $latest instanceof TaskSyncRun && $report instanceof SyncReport && $latest->getStatus() === SyncStatus::Failed && $latest->isDryRun() === $dryRun
            && $latest->getId() !== $run?->getId() && $report->pagesDone === 0 && ($report->errors[0]->code ?? null) === $code ? $latest : null;
    }

    private function bare(TaskBoard $board, string $provider, SyncStatus $status, ?string $errorCode, string $runId = '', ?int $retryAfter = null): SyncReport
    {
        $report = new SyncReport(
            runId: $runId,
            boardId: $board->getId(),
            provider: $provider,
            mode: SyncMode::Initial,
            status: $status,
            errors: $errorCode === null ? [] : [new SyncError($errorCode)],
            retryAfterSeconds: $retryAfter,
        );
        if ($status === SyncStatus::Failed && $errorCode !== null && $runId === '') {
            $this->logger->warning('TaskBoard sync refused', ['bundle' => 'nowo_task_board', 'board_id' => $board->getId(), 'error_code' => $errorCode]);
        }

        return $report;
    }

    /**
     * @template T of object
     *
     * @param T $row
     *
     * @return T
     */
    private function own(object $row): object
    {
        return $this->rows instanceof TaskBoardEntityManager ? $this->rows->attach($row) : $row;
    }
}
