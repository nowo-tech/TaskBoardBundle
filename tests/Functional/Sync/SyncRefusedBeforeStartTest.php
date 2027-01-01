<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Doctrine\ORM\Events;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncMode;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Dto\SyncTrigger;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestSyncLimitChecker;
use RuntimeException;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

use function array_column;
use function array_replace_recursive;
use function json_decode;

/**
 * Since 3.35.1: a run the worker refuses before it starts (the connection is gone, its user may no longer manage it)
 * leaves its reason in the history, so the page that said "queued" says it instead of waiting.
 */
final class SyncRefusedBeforeStartTest extends SyncFunctionalTestCase
{
    use ClockSensitiveTrait;

    private const BASE = '/tools/task-board/board/';

    private const GONE = 'The sync failed. The saved connection is gone or no longer allowed for this board.';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['runner' => 'app.sync_runner', 'badge' => ['style' => 'strip', 'progress' => true]]]);
    }

    protected function tearDown(): void
    {
        TestCredentialResolver::$available = true;
        TestSyncLimitChecker::$refuseTasks = false;
        parent::tearDown();
    }

    public function testThePageThatSaidQueuedSaysWhyTheWorkerRefusedIt(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->synced();
        $this->login($this->owner);
        $this->client->request('POST', self::BASE . $board->getId() . '/connection/refresh', ['task_board_sync_refresh' => ['_token' => PredictableCsrfTokenManager::value('task_board_connection_refresh')]]);
        $url = (string) $this->client->getResponse()->headers->get('Location');
        self::assertCount(1, $this->client->request('GET', $url)->filter('[data-testid="nowo-task-sync-queued"]'));

        $clock->sleep(5);
        TestCredentialResolver::$available = false;
        self::assertSame('credential_unavailable', $this->worker($board)->errors[0]->code);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $url);

        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-queued"]'));
        $outcome = $crawler->filter('[data-testid="nowo-task-sync-outcome"]');
        self::assertStringStartsWith(self::GONE, $outcome->text());
        self::assertStringNotContainsString('credential_unavailable', $crawler->filter('body')->text());
        self::assertNotNull($outcome->attr('data-nowo-task-sync-news'), 'an open page brings it and says it');
    }

    public function testTheSameRefusalAgainKeepsOneRowAndADryRunHasItsOwn(): void
    {
        $board                             = $this->synced();
        TestCredentialResolver::$available = false;
        $this->worker($board);
        $this->worker($board);
        self::assertSame([[SyncStatus::Succeeded, null], [SyncStatus::Failed, 'credential_unavailable']], $this->history($board));

        $this->worker($board, dryRun: true);
        self::assertCount(3, $this->history($board));

        // Another reason is another row.
        TestCredentialResolver::$available = true;
        $stranger                          = $this->user('stranger@example.com');
        self::assertSame('actor_not_allowed', $this->worker($board, $stranger)->errors[0]->code);
        self::assertSame([SyncStatus::Failed, 'actor_not_allowed'], $this->history($board)[3]);
        self::assertNull($this->connectionOf($board)?->getRunningRunId());
    }

    public function testARefusedSliceEndsOnItsOwnRunWhichGoesOnLater(): void
    {
        $board                             = $this->board();
        $paused                            = $this->paused($board);
        TestCredentialResolver::$available = false;
        $this->worker($board);

        self::assertSame([[SyncStatus::Failed, 'credential_unavailable']], $this->history($board));
        self::assertSame($paused->runId, $this->connectionOf($board)?->getCursor()?->runId);

        TestCredentialResolver::$available = true;
        $report                            = $this->sync($board);
        self::assertSame([SyncStatus::Succeeded, $paused->runId, 120], [$report->status, $report->runId, $report->created], 'what it had counted stays');
        self::assertSame([[SyncStatus::Succeeded, null]], $this->history($board));
    }

    public function testTheBoardThePageAndTheProgressSayTheSameAfterARefusedSlice(): void
    {
        $board  = $this->board();
        $paused = $this->paused($board);
        $this->login($this->owner);
        self::assertCount(1, $this->strip($board)->filter('[data-testid="nowo-task-sync-badge-progress"]'));

        TestCredentialResolver::$available = false;
        $this->worker($board);
        $this->login($this->owner);

        $strip = $this->strip($board);
        self::assertStringStartsWith(self::GONE, $strip->filter('[data-testid="nowo-task-sync-outcome"]')->text());
        self::assertCount(0, $strip->filter('progress, .is-running, [data-testid="nowo-task-sync-badge-progress"]'));
        self::assertCount(1, $strip->filter('[data-testid="nowo-task-sync-header-refresh"]:not([disabled])'));
        $page = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        self::assertStringStartsWith(self::GONE, $page->filter('[data-testid="nowo-task-sync-outcome"]')->text());
        self::assertCount(1, $page->filter('[data-testid="nowo-task-sync-refresh"]:not([disabled])'));
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/progress/' . $paused->runId);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);
        self::assertSame(['failed', true, 'failed', self::GONE], [$json['status'], $json['terminal'], $json['state'], $json['outcome']]);
    }

    public function testARefusedSliceOfARunALimitStoppedIsNotRunningEither(): void
    {
        $board = $this->board();
        $this->paused($board);
        TestSyncLimitChecker::$refuseTasks = true;
        self::assertSame(SyncStatus::Refused, $this->sync($board)->status);
        TestCredentialResolver::$available = false;
        $this->worker($board);
        $this->login($this->owner);

        $strip = $this->strip($board);
        self::assertCount(0, $strip->filter('progress, .is-running'));
        self::assertStringStartsWith(self::GONE, $strip->filter('[data-testid="nowo-task-sync-outcome"]')->text());
    }

    public function testARunRefusedOnItsConnectionCanBeCancelled(): void
    {
        $board                             = $this->board();
        $paused                            = $this->paused($board);
        TestCredentialResolver::$available = false;
        $this->worker($board);

        self::assertTrue($this->service()->requestCancel($this->freshBoard($board), $paused->runId));

        $this->em->clear();
        self::assertNull($this->connectionOf($board)?->getCursor());
        self::assertSame(SyncStatus::Cancelled, $this->history($board)[0][0]);
        self::assertFalse($this->service()->requestCancel($this->freshBoard($board), $paused->runId), 'it is over');
    }

    public function testARefusalOfOnePersonLeavesTheRunThatWaitsAlone(): void
    {
        $board    = $this->board();
        $paused   = $this->paused($board);
        $stranger = $this->user('stranger@example.com');
        $this->worker($board, $stranger);
        $this->worker($board, $stranger);

        self::assertSame([[SyncStatus::Paused, null], [SyncStatus::Failed, 'actor_not_allowed']], $this->history($board));
        // Every page still follows the run that waits.
        $this->login($this->owner);
        self::assertCount(1, $this->strip($board)->filter('[data-nowo-task-board-sync-progress-url-value$="' . $paused->runId . '"]'));
        $page = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        self::assertCount(1, $page->filter('[data-nowo-task-board-sync-progress-url-value$="' . $paused->runId . '"]'));
        self::assertCount(0, $page->filter('[data-testid="nowo-task-sync-outcome"]'));

        self::assertSame([SyncStatus::Succeeded, $paused->runId], [($report = $this->sync($board))->status, $report->runId]);
    }

    public function testALockOfSomethingElseDoesNotHideTheRunThatWaits(): void
    {
        $board  = $this->board();
        $paused = $this->paused($board);
        $this->em->getConnection()->executeStatement("UPDATE task_board_connections SET running_run_id = 'not-a-run'");
        $this->em->clear();
        $this->refreshOwner();
        $this->login($this->owner);

        $follows = '[data-nowo-task-board-sync-progress-url-value$="' . $paused->runId . '"]';
        self::assertCount(1, $this->strip($board)->filter($follows));
        self::assertCount(1, $this->client->request('GET', self::BASE . $board->getId() . '/connection')->filter($follows));
    }

    public function testAStrangerOnABoardThatIsNotLinkedIsRefusedWithoutAHistory(): void
    {
        $board    = $this->board();
        $stranger = $this->user('stranger@example.com');
        $this->put($this->remote('r1', 'One', 1));
        self::assertNull($this->connectionOf($board));

        $report = $this->sync($board, actor: $stranger);

        self::assertSame([SyncStatus::Failed, 'actor_not_allowed', ''], [$report->status, $report->errors[0]->code ?? null, $report->runId]);
        self::assertNull($this->connectionOf($board), 'nothing is linked');
        self::assertSame([], $this->history($board), 'no run to write the refusal on');
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status, 'its manager links it then');
    }

    public function testTheRunThatHoldsTheLockIsTheOneThePagesFollow(): void
    {
        $board  = $this->board();
        $paused = $this->paused($board);
        // A dry run is going while the run that waits keeps its cursor: the lock names the dry run.
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        $now    = new DateTimeImmutable();
        $dryRun = new TaskSyncRun(TaskSyncRun::newId(), $connection, $board->getId(), null, SyncTrigger::Manual->value, SyncMode::Incremental->value, true, $now);
        $this->em->persist($dryRun);
        $this->em->flush();
        $store = self::getContainer()->get(SyncStore::class);
        self::assertInstanceOf(SyncStore::class, $store);
        self::assertTrue($store->acquireLock($connection, $dryRun->getId(), $now, $now->modify('-10 minutes')));
        $this->em->clear();

        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertSame($paused->runId, $connection->getCursor()?->runId);
        self::assertSame($dryRun->getId(), $store->currentRun($connection)?->getId());
        $this->refreshOwner();
        $this->login($this->owner);
        self::assertCount(1, $this->strip($board)->filter('[data-nowo-task-board-sync-progress-url-value$="' . $dryRun->getId() . '"]'));
        self::assertCount(0, $this->strip($board)->filter('[data-nowo-task-board-sync-progress-url-value$="' . $paused->runId . '"]'));
    }

    public function testARunThatEndedMeanwhileKeepsHowItEnded(): void
    {
        $board  = $this->board();
        $paused = $this->paused($board);
        // Read before the lock; another process ends the run then.
        $own = $this->freshBoard($board);
        self::assertNotNull($this->connectionOf($own)?->getCursor());
        $db = $this->em->getConnection();
        $db->executeStatement("UPDATE task_board_sync_runs SET status = 'succeeded' WHERE id = ?", [$paused->runId]);
        $db->executeStatement('UPDATE task_board_connections SET sync_cursor = NULL');
        TestCredentialResolver::$available = false;

        $this->service()->runLinked($own, new SyncOptions(actor: $this->owner));

        self::assertSame('succeeded', $db->fetchOne('SELECT status FROM task_board_sync_runs WHERE id = ?', [$paused->runId]));
        self::assertCount(2, $this->history($board));
    }

    public function testACursorThatNamesARunThatEndedDoesNotChangeIt(): void
    {
        $board  = $this->board();
        $paused = $this->paused($board);
        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_runs SET status = 'cancelled' WHERE id = ?", [$paused->runId]);
        TestCredentialResolver::$available = false;

        $this->worker($board);

        self::assertSame([SyncStatus::Cancelled, SyncStatus::Failed], array_column($this->history($board), 0));
    }

    public function testADryRunDoesNotHideHowTheLastRunEnded(): void
    {
        $board = $this->board();
        $this->paused($board);
        TestCredentialResolver::$available = false;
        $this->worker($board);
        TestCredentialResolver::$available = true;
        self::assertSame(SyncStatus::Succeeded, $this->sync($board, dryRun: true)->status);
        $this->login($this->owner);

        self::assertStringStartsWith(self::GONE, $this->strip($board)->filter('[data-testid="nowo-task-sync-outcome"]')->text());
    }

    public function testARunThatIsGoingKeepsItsRow(): void
    {
        $board = $this->board();
        $this->paused($board);
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        $store = self::getContainer()->get(SyncStore::class);
        self::assertInstanceOf(SyncStore::class, $store);
        $now = new DateTimeImmutable();
        self::assertTrue($store->acquireLock($connection, (string) $connection->getCursor()?->runId, $now, $now->modify('-10 minutes')));
        TestCredentialResolver::$available = false;

        self::assertSame('credential_unavailable', $this->worker($board)->errors[0]->code);

        self::assertSame([[SyncStatus::Paused, null]], $this->history($board));
    }

    public function testAHistoryThatCannotBeWrittenDoesNotChangeTheAnswer(): void
    {
        $board                             = $this->synced();
        TestCredentialResolver::$available = false;
        $broken                            = new class {
            public function prePersist(): never
            {
                throw new RuntimeException('history not saved');
            }
        };
        $this->em->getEventManager()->addEventListener(Events::prePersist, $broken);
        $report = $this->worker($board);
        $this->em->getEventManager()->removeEventListener(Events::prePersist, $broken);

        self::assertSame([SyncStatus::Failed, 'credential_unavailable'], [$report->status, $report->errors[0]->code]);
        self::assertNull($this->connectionOf($board)?->getRunningRunId(), 'the lock is free');
        self::assertCount(1, $this->history($board));
    }

    private function strip(TaskBoard $board): Crawler
    {
        return $this->client->request('GET', self::BASE . $board->getId() . '?view=board')->filter('[data-nowo-task-sync-region="badge-' . $board->getId() . '"]');
    }

    /** What the host's worker does with the request. */
    private function worker(TaskBoard $board, ?AppUser $actor = null, bool $dryRun = false): SyncReport
    {
        $board  = $this->freshBoard($board);
        $report = $this->service()->runLinked($board, new SyncOptions(actor: $actor ?? $this->owner, dryRun: $dryRun));
        $this->refreshOwner();

        return $report;
    }

    private function synced(): TaskBoard
    {
        $board = $this->board();
        $this->put($this->remote('r1', 'One', 1));
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);

        return $board;
    }

    private function paused(TaskBoard $board): SyncReport
    {
        for ($i = 1; $i <= 120; ++$i) {
            $this->put($this->remote('r' . $i, 'Task ' . $i, $i));
        }
        $report = $this->sync($board, maxPages: 1);
        self::assertSame(SyncStatus::Paused, $report->status);

        return $report;
    }

    /** @return list<array{0: SyncStatus, 1: string|null}> status and first error of each run, oldest first */
    private function history(TaskBoard $board): array
    {
        $this->em->clear();
        $rows = [];
        foreach ($this->em->getRepository(TaskSyncRun::class)->findBy(['boardId' => $board->getId()], ['runOrder' => 'ASC']) as $run) {
            $rows[] = [$run->getStatus(), $run->getReport()->errors[0]->code ?? null];
        }
        $this->refreshOwner();

        return $rows;
    }
}
