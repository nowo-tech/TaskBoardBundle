<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateInterval;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Command\TaskBoardSyncCommand;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Sync\Diagnostics\Entity\TaskSyncCapture;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncDiagnostics;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderAnswerException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonPage;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTimeEntry;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderRegistry;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

use function array_filter;
use function array_replace_recursive;
use function array_values;

/**
 * Since 3.28.0 (ClickUp P0, `sync.diagnostics`): every step of a diagnostic run against a provider that serves it (a
 * folder source, details, threaded comments, status history, people, tracked time, fields), the runs it refuses and how
 * they are said over HTTP and the console, a step that fails inside the adapter, a rate limit, and a connection unlinked
 * while the run reads.
 */
final class SyncDiagnosticsStepsTest extends SyncFunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['diagnostics' => ['enabled' => true, 'samples_per_kind' => 2]]]);
    }

    public function testEveryStepReadsAFolderSourceThatServesIt(): void
    {
        $full = new FullTaskProvider();
        $full->addContainer(new RemoteContainer('w:1', 'Workspace 1', ContainerType::Workspace, null, false, true));
        $full->addContainer(new RemoteContainer('s:1', 'Space 1', ContainerType::Space, 'w:1', false, true));
        $full->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, 's:1', true, false, 3, ['Space 1']));
        $full->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '77'), 'Folder', null, ['Space 1']), [self::LIST]);
        $full->putTask(self::LIST, $this->remote('d1', 'Detail', 1));
        $board = $this->board();
        $this->service()->run($this->freshBoard($board), $full, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), 'f:77', new SyncOptions(actor: $this->owner));
        $this->refreshOwner();

        $now = new DateTimeImmutable();
        $full->setComments('d1', [new RemoteComment('k1', 'First', null, 'Ada', $now)]);
        $full->withWorkspace('9000001');
        $full->detailCalls = 0;
        $full->withTimeEntries([new RemoteTimeEntry('e1', 'd1', new RemotePersonRef('1', 'Ada'), $now->sub(new DateInterval('P1D')), $now->sub(new DateInterval('PT23H')), 3600)]);

        $result = $this->diagnostics($full)->diagnose($this->freshBoard($board), $this->owner);
        self::assertSame(SyncDiagnostics::STATUS_DONE, $result->status);
        self::assertSame([
            'containers'          => SyncDiagnostics::STEP_OK,
            'tasks'               => SyncDiagnostics::STEP_OK,
            'task_detail'         => SyncDiagnostics::STEP_OK,
            'comments'            => SyncDiagnostics::STEP_OK,
            'status_history'      => SyncDiagnostics::STEP_OK,
            'status_history_bulk' => SyncDiagnostics::STEP_NONE,
            'people'              => SyncDiagnostics::STEP_OK,
            'time_entries'        => SyncDiagnostics::STEP_OK,
            'fields'              => SyncDiagnostics::STEP_OK,
        ], $result->steps);
        self::assertSame(1, $full->detailCalls);

        // The run's rows say whose connection they are.
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        $rows = $this->em->getRepository(TaskSyncCapture::class)->findBy(['kind' => TaskSyncCapture::KIND_RUN]);
        self::assertCount(1, $rows);
        self::assertNotSame('', $rows[0]->getId());
        self::assertSame($connection->getId(), $rows[0]->getConnection()->getId());
    }

    public function testAProviderWithoutContainersAndAFailingOrRateLimitedStep(): void
    {
        $board = $this->linkedBoard();

        // No container at all: the step says so; an adapter that breaks is `internal` (logged) and the run goes on.
        $broken = new class extends InMemoryTaskProvider {
            public function fetchPeople(ProviderCredential $credential, string $workspaceId, ?string $cursor = null): RemotePersonPage
            {
                throw new RuntimeException('adapter bug');
            }
        };
        $broken->withWorkspace('9000001');
        $result = $this->diagnostics($broken)->diagnose($this->freshBoard($board), $this->owner);
        self::assertSame(SyncDiagnostics::STEP_NONE, $result->steps['containers']);
        self::assertSame('internal', $result->steps['people']);
        self::assertArrayHasKey('fields', $result->steps, 'the run went on');
        $failed = array_filter($this->logger()->records, static fn (array $record): bool => $record['message'] === 'TaskBoard sync diagnostic step failed');
        self::assertNotSame([], $failed);
        self::assertSame(RuntimeException::class, array_values($failed)[0]['context']['exception']);

        // A rate limit ends the run: the later steps are not tried.
        $this->provider->failOn('fetchTasks:' . self::LIST, new RateLimitedException(30));
        $result = $this->diagnostics($this->provider)->diagnose($this->freshBoard($board), $this->owner);
        self::assertSame(SyncDiagnostics::STATUS_DONE, $result->status);
        self::assertSame(['containers' => SyncDiagnostics::STEP_OK, 'tasks' => SyncDiagnostics::STEP_RATE_LIMITED], $result->steps);
    }

    /** Since 3.35.1: the diagnostic also makes the request the sync makes for many tasks at once, and says how it failed. */
    public function testTheBulkTimeInStatusIsTriedToo(): void
    {
        $board = $this->linkedBoard();
        $bulk  = new BulkTaskProvider();
        $bulk->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 1));
        $bulk->putTask(self::LIST, $this->remote('p1', 'Plan', 1));
        $bulk->history = ['p1' => [new RemoteStatusTime('To do', null, 3, true)]];

        $ok = $this->diagnostics($bulk)->diagnose($this->freshBoard($board), $this->owner);
        self::assertSame(SyncDiagnostics::STEP_OK, $ok->steps['status_history_bulk']);
        self::assertSame([['p1']], $bulk->bulkCalls);

        $bulk->failure = new ProviderAnswerException(ProviderAnswerException::UNEXPECTED_STATUS, 418);
        $failed        = $this->diagnostics($bulk)->diagnose($this->freshBoard($board), $this->owner);
        self::assertSame(SyncDiagnostics::STEP_OK, $failed->steps['status_history'], 'one task works');
        self::assertSame(ProviderAnswerException::UNEXPECTED_STATUS, $failed->steps['status_history_bulk'], 'many at once do not');
    }

    public function testAConnectionUnlinkedWhileTheRunReadsKeepsNothing(): void
    {
        $board = $this->linkedBoard();
        $gone  = new class($this->store()) extends InMemoryTaskProvider {
            public function __construct(private readonly SyncStore $store)
            {
                parent::__construct();
            }

            public function fetchPeople(ProviderCredential $credential, string $workspaceId, ?string $cursor = null): RemotePersonPage
            {
                // Another request unlinks the board meanwhile.
                $em = $this->store->entityManager();
                foreach ($em->getRepository(TaskBoardConnection::class)->findAll() as $connection) {
                    $this->store->deleteConnection($connection);
                }
                $em->clear();

                return parent::fetchPeople($credential, $workspaceId, $cursor);
            }
        };
        $gone->withWorkspace('9000001');
        $result = $this->diagnostics($gone)->diagnose($this->freshBoard($board), $this->owner);
        self::assertSame(SyncDiagnostics::STATUS_DONE, $result->status);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . TaskSyncCapture::TABLE));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_connections'));
    }

    public function testTheRunsItRefusesAndHowTheyAreSaid(): void
    {
        $board      = $this->linkedBoard();
        $unlinked   = $this->board('Unlinked');
        $diagnostic = $this->diagnostics($this->provider);

        self::assertSame('actor_not_allowed', $diagnostic->diagnose($this->freshBoard($board), $this->user('reader@example.com'))->reason);
        self::assertSame('not_linked', $diagnostic->diagnose($this->freshBoard($unlinked), $this->owner)->reason);
        $none = new SyncDiagnostics($this->store(), new TaskProviderRegistry([]), $this->accessChecker(), $this->credentials());
        self::assertSame('provider_unavailable', $none->diagnose($this->freshBoard($board), $this->owner)->reason);
        $result = $this->diagnostics($this->provider)->diagnose($this->freshBoard($board), $this->owner);
        self::assertNull($result->reason);
        TestCredentialResolver::$available = false;
        try {
            $failed = $diagnostic->diagnose($this->freshBoard($board), $this->owner);
            self::assertSame([SyncDiagnostics::STATUS_FAILED, 'credential_unavailable'], [$failed->status, $failed->reason]);

            // Over HTTP: the failure is a flash; an unlinked board is not found (both actions).
            $this->login($this->owner);
            $this->client->request('POST', self::BASE . $board->getId() . '/connection/diagnose', ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnose')]);
            self::assertResponseRedirects();
            $crawler = $this->client->followRedirect();
            self::assertStringContainsString('credential_unavailable', $crawler->filter('body')->text());
        } finally {
            TestCredentialResolver::$available = true;
        }
        $this->client->request('POST', self::BASE . $unlinked->getId() . '/connection/diagnose', ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnose')]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::BASE . $unlinked->getId() . '/connection/diagnostics/delete', ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnostics_delete')]);
        self::assertResponseStatusCodeSame(404);

        // A running sync holds the lock: busy over HTTP (a flash) and on the console (exit 5).
        $this->em->getConnection()->executeStatement("UPDATE task_board_connections SET running_run_id = 'other-run', heartbeat_at = CURRENT_TIMESTAMP");
        $this->client->request('POST', self::BASE . $board->getId() . '/connection/diagnose', ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnose')]);
        self::assertResponseRedirects();
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('nowo:task-board:sync'));
        self::assertSame(TaskBoardSyncCommand::EXIT_BUSY, $tester->execute(['boardId' => $board->getId(), '--diagnose' => true, '--format' => 'json']));
        self::assertStringContainsString('"status": "busy"', $tester->getDisplay());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . TaskSyncCapture::TABLE . " WHERE run_id <> '" . $result->runId . "'"));
    }

    private function linkedBoard(): TaskBoard
    {
        $board = $this->board();
        $this->put($this->remote('p1', 'Plan', 1));
        $this->sync($board);
        $this->provider->calls = [];

        return $this->freshBoard($board);
    }

    private function diagnostics(TaskProviderInterface $provider): SyncDiagnostics
    {
        return new SyncDiagnostics($this->store(), new TaskProviderRegistry([$provider]), $this->accessChecker(), $this->credentials(), logger: $this->logger());
    }

    private function store(): SyncStore
    {
        $store = self::getContainer()->get(SyncStore::class);
        self::assertInstanceOf(SyncStore::class, $store);

        return $store;
    }

    private function accessChecker(): TaskBoardResourceAccessChecker
    {
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);

        return $checker;
    }

    private function credentials(): ProviderCredentialResolverInterface
    {
        $credentials = self::getContainer()->get('app.sync_credentials');
        self::assertInstanceOf(ProviderCredentialResolverInterface::class, $credentials);

        return $credentials;
    }
}
