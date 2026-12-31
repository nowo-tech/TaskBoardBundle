<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncPhase;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderAnswerException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function array_filter;
use function array_replace_recursive;
use function array_unique;
use function array_values;
use function count;
use function json_decode;

/**
 * Since 3.35.1: a run with a time budget goes on, slice after slice, until the details its budgets left are read. The
 * tasks count as synced from the first slice that has them all; a slice that makes no progress ends the run; the pages
 * say what is left, at the pace the run measured.
 */
final class SyncDetailsSlicesTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;
    use ClockSensitiveTrait;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'runner'         => 'app.sync_runner',
            'backlog'        => ['enabled' => true, 'max_items_per_run' => 200, 'max_attempts' => 3, 'retry_seconds' => 3600],
            'watchers'       => ['max_detail_calls_per_run' => 0],
            'status_history' => ['max_calls_per_run' => 0],
        ]]);
    }

    public function testThreeHundredTasksCompleteTheirDetailsInSlicesOfAMinute(): void
    {
        [$board, $provider] = $this->tasks(300, 2);

        $first = $this->sync($board, $provider, timeBudgetSeconds: 60);

        self::assertSame(SyncStatus::Paused, $first->status);
        self::assertTrue($first->completingDetails());
        self::assertGreaterThan(0, count($provider->detailCalls), 'the revisits advanced');
        self::assertGreaterThan(0, count($provider->bulkCalls), 'and so did the time in status');
        self::assertLessThanOrEqual(31, count($provider->detailCalls), 'the slice kept to its time');
        // The board counts as synced now: it does not wait for the details.
        $connection = $this->connection($board);
        self::assertNotNull($connection->getLastSuccessAt());
        self::assertNotNull($connection->getWatermark());
        self::assertSame([SyncPhase::Done, true], [$connection->getCursor()?->phase, $connection->getCursor()?->drainPending]);
        $succeeded = $connection->getLastSuccessAt();
        // Two seconds a request: the time left is the measured one.
        $requests = $first->stat(SyncReport::DETAILS_DUE_UNITS);
        self::assertEqualsWithDelta($requests * 2 / 60, $first->detailsMinutes(), 1.5);

        // The connection page, its JSON and the strip say it: not "Completed".
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        $line    = $crawler->filter('[data-testid="nowo-task-sync-line"]')->text();
        self::assertStringContainsString('Tasks imported; completing details (' . $first->detailsPending() . ' pending)', $line);
        self::assertStringContainsString('minutes left', $line);
        $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection/progress/' . $first->runId);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);
        self::assertSame([SyncProgress::DETAILS, false, 'active', $first->detailsPending()], [$json['phase'], $json['terminal'], $json['state'], $json['details']['pending']]);

        $slices = 1;
        $report = $first;
        while ($report->status === SyncStatus::Paused && $slices < 40) {
            $before = [count($provider->detailCalls), count($provider->bulkCalls)];
            $report = $this->sync($board, $provider, timeBudgetSeconds: 60);
            ++$slices;
            self::assertSame($first->runId, $report->runId, 'the same run');
            self::assertGreaterThan($before[0] + $before[1], count($provider->detailCalls) + count($provider->bulkCalls), 'every slice advances');
        }

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame(0, $report->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertSame([], $this->pendingKinds($board));
        self::assertCount(300, array_unique($provider->detailCalls));
        self::assertCount(300, $provider->detailCalls, 'no task twice');
        self::assertNotContains('backlog_pending', $this->codes($report));
        self::assertNull($this->connection($board)->getCursor());
        self::assertEquals($succeeded, $this->connection($board)->getLastSuccessAt(), 'the date the tasks were synced');
    }

    public function testBothKindsAdvanceInOneSliceWhenOneAloneWouldTakeIt(): void
    {
        // One request each per 20 s: three requests a minute, revisits for a hundred tasks and time in status due.
        [$board, $provider] = $this->tasks(100, 20);

        $this->sync($board, $provider, timeBudgetSeconds: 60);

        self::assertCount(1, $provider->bulkCalls);
        self::assertGreaterThan(0, count($provider->detailCalls));
    }

    public function testRowsWaitingForARetryDoNotHoldTheRun(): void
    {
        [$board, $provider] = $this->tasks(3, 1);
        $provider->onDetail = static fn (): never => throw new ProviderException(ProviderErrorCode::Timeout);

        $report = $this->sync($board, $provider, timeBudgetSeconds: 60);

        self::assertSame(SyncStatus::Succeeded, $report->status, 'nothing to read now');
        self::assertContains('backlog_pending', $this->codes($report));
        self::assertNotContains('backlog_unavailable', $this->codes($report));

        // The page says how many wait, for what and until when; no time left is made up.
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        $row     = $crawler->filter('tr[data-backlog-kind="detail"]');
        self::assertStringContainsString('3 wait for a retry, from 2031-', $row->filter('[data-testid="nowo-task-sync-backlog-waiting"]')->text());
        self::assertStringContainsString('(3)', $row->filter('[data-testid="nowo-task-sync-backlog-waiting"]')->text());
        self::assertStringContainsString('not known yet', $row->text());
    }

    public function testRowsTheProviderRefusesAreNotPromised(): void
    {
        [$board, $provider] = $this->tasks(2, 1);
        $provider->onDetail = static fn (): never => throw new ProviderException(ProviderErrorCode::NotFound);
        $provider->failure  = new ProviderAnswerException(ProviderAnswerException::NOTHING_ASKED_FOR);
        $provider->history  = [];

        $report = $this->sync($board, $provider, timeBudgetSeconds: 60);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertContains('backlog_unavailable', $this->codes($report));
        self::assertNotContains('backlog_pending', $this->codes($report), 'no later run reads them soon: not promised');

        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        $history = $crawler->filter('tr[data-backlog-kind="status_history"]');
        self::assertStringContainsString('the provider does not find it (2)', $history->filter('[data-testid="nowo-task-sync-backlog-unavailable"]')->text());
        self::assertStringContainsString('Total time in Status', $history->filter('[data-testid="nowo-task-sync-backlog-hint"]')->text());
        self::assertCount(0, $crawler->filter('tr[data-backlog-kind="detail"] [data-testid="nowo-task-sync-backlog-hint"]'));
    }

    public function testARunThatMakesNoProgressEnds(): void
    {
        [$board, $provider] = $this->tasks(3, 1);
        $provider->onDetail = static fn (): never => throw new RateLimitedException(30);
        $provider->failure  = new RateLimitedException(30);

        $statuses = [];
        do {
            $report     = $this->sync($board, $provider, timeBudgetSeconds: 60);
            $statuses[] = $report->status;
        } while ($report->status->isResumable() && count($statuses) < 10);

        self::assertSame([SyncStatus::RateLimited, SyncStatus::RateLimited, SyncStatus::Succeeded], $statuses);
        self::assertContains('backlog_rate_limited', $this->codes($report));
        self::assertContains('backlog_pending', $this->codes($report));
    }

    public function testTasksChangedWhileTheDetailsAreReadAreCaughtUp(): void
    {
        [$board, $provider] = $this->tasks(60, 2);
        $clock              = Clock::get();
        $first              = $this->sync($board, $provider, timeBudgetSeconds: 60);
        self::assertSame(SyncStatus::Paused, $first->status);
        $synced = $this->connection($board)->getLastSuccessAt();

        $clock->sleep(16 * 60);
        $provider->putTask(self::LIST, $this->remote('t1', 'Renamed at the source', 5000));
        $provider->onDetail = static fn () => $clock->sleep(3);
        $second             = $this->sync($board, $provider, timeBudgetSeconds: 60);

        self::assertSame($first->runId, $second->runId);
        self::assertSame(0, $provider->scans - 1, 'the deletions wait for the next run');
        $this->em->clear();
        self::assertNotNull($this->em->getRepository(Task::class)->findOneBy(['title' => 'Renamed at the source']));
        self::assertGreaterThan($synced, $this->connection($board)->getLastSuccessAt());
        self::assertSame(SyncStatus::Paused, $second->status, 'and the details go on');
    }

    public function testCancellingWhileTheDetailsAreReadEndsTheRun(): void
    {
        [$board, $provider] = $this->tasks(60, 2);
        $first              = $this->sync($board, $provider, timeBudgetSeconds: 60);
        $board              = $this->freshBoard($board);
        self::assertTrue($this->service()->requestCancel($board, $first->runId));
        self::assertNull($this->connection($board)->getCursor());
        self::assertNotNull($this->connection($board)->getLastSuccessAt(), 'the tasks stay synced');
    }

    public function testCancellingDuringASliceOfDetailsEndsTheRunWithThatSlice(): void
    {
        [$board, $provider] = $this->tasks(100, 5);
        $provider->onDetail = function (): void {
            // Another request, while this slice reads.
            $this->em->getConnection()->executeStatement('UPDATE task_board_sync_runs SET cancel_requested = ?', [1]);
            Clock::get()->sleep(5);
        };

        $report = $this->sync($board, $provider, timeBudgetSeconds: 60);

        self::assertSame(SyncStatus::Cancelled, $report->status);
        self::assertNull($this->connection($board)->getCursor(), 'no other slice');
        self::assertNotNull($this->connection($board)->getLastSuccessAt(), 'its tasks were in');
    }

    public function testWithoutATimeBudgetTheRunEndsAsBefore(): void
    {
        [$board, $provider] = $this->tasks(205, 0);

        $report = $this->sync($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertGreaterThan(0, $report->stat(SyncBacklogDrainer::STAT_REMAINING), 'the next run goes on');
        self::assertContains('backlog_pending', $this->codes($report));
    }

    public function testAnUnusableBulkAnswerIsReadTaskByTaskWithinTheBudget(): void
    {
        [$board, $provider] = $this->tasks(5, 0, details: false);
        $provider->failure  = new ProviderAnswerException(ProviderAnswerException::UNREADABLE, 200, ['type' => 'not_json', 'bytes' => 12]);

        $report = $this->sync($board, $provider);

        self::assertCount(1, $provider->bulkCalls, 'asked in bulk once');
        $logged = array_values(array_filter($this->logger()->records, static fn (array $record): bool => $record['message'] === 'TaskBoard sync bulk time in status not usable'));
        self::assertCount(1, $logged);
        self::assertSame(['unreadable_answer', 200, ['type' => 'not_json', 'bytes' => 12], 5], [$logged[0]['context']['reason'], $logged[0]['context']['http_status'], $logged[0]['context']['answer'], $logged[0]['context']['tasks']]);
        self::assertSame(6, $provider->singleCalls, 'the probe, then every task');
        self::assertSame(5, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([], $this->pendingKinds($board));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());
        self::assertSame(4, $this->item($board, 't4')->getRemoteMeta()['statusHistory'][0]['minutes'] ?? null);
    }

    public function testAFailureOfTheOneTaskRequestKeepsTheRowsForLater(): void
    {
        [$board, $provider]      = $this->tasks(2, 0, details: false);
        $provider->failure       = new ProviderAnswerException(ProviderAnswerException::UNEXPECTED_STATUS, 418);
        $provider->singleFailure = new ProviderException(ProviderErrorCode::Timeout);

        $this->sync($board, $provider);
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());

        // The provider's limit on it is a limit, not an attempt.
        $this->due();
        $provider->singleFailure = new RateLimitedException(30);
        $limited                 = $this->sync($board, $provider);
        self::assertContains('backlog_rate_limited', $this->codes($limited));
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board));
    }

    public function testATaskThatIsGoneDoesNotTurnTheTimeInStatusOff(): void
    {
        [$board, $provider] = $this->tasks(4, 0, details: false);
        $provider->failure  = new ProviderAnswerException(ProviderAnswerException::UNREADABLE);
        unset($provider->history['t1']);

        $report = $this->sync($board, $provider);

        self::assertSame(3, $report->stat(SyncBacklogDrainer::STAT_DRAINED), 'the others are read');
        self::assertSame([[1, 'unavailable', 'not_found']], $this->states($board), 'and only that one is not');
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());

        // Neither the first nor the second is found: that is the feature.
        $provider->history = [];
        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_backlog SET state = 'pending', attempts = 0, next_attempt_at = NULL");
        $calls = $provider->singleCalls;
        $this->sync($board, $provider);
        self::assertSame($calls + 2, $provider->singleCalls, 'two tasks were asked');
        self::assertTrue($this->connection($board)->isStatusHistoryUnavailable());
    }

    public function testASliceThatKeepsNothingNewIsCountedWhateverItSaysItDid(): void
    {
        // One detail per slice; something puts its row back each time (the slices report a row read, and keep nothing).
        [$board, $provider] = $this->tasks(3, 60);
        $statuses           = [];
        do {
            $report     = $this->sync($board, $provider, timeBudgetSeconds: 60);
            $statuses[] = $report->status;
            $this->em->getConnection()->executeStatement("UPDATE task_board_sync_backlog SET state = 'pending'");
        } while ($report->status->isResumable() && count($statuses) < 20);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertLessThanOrEqual(5, count($statuses));
        self::assertContains('backlog_pending', $this->codes($report));
        self::assertNull($this->connection($board)->getCursor());
    }

    public function testRowsAnOlderVersionGaveUpOnAreReadAtOnce(): void
    {
        [$board, $provider] = $this->tasks(3, 0, details: false);
        $provider->failure  = new ProviderException(ProviderErrorCode::Timeout);
        $this->sync($board, $provider);
        // What 3.35.0 left: unavailable for a day, all for the same code.
        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_backlog SET state = 'unavailable', attempts = 5, last_error_code = 'invalid_response', next_attempt_at = '2031-01-02 10:00:00'");
        $provider->failure = null;

        $report = $this->sync($board, $provider);

        self::assertSame(3, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([], $this->pendingKinds($board));
    }

    /**
     * Tasks whose detail (with `$details`) and time in status are left to the backlog; each detail and each bulk request
     * takes `$seconds` of the mocked clock.
     *
     * @return array{0: TaskBoard, 1: BulkTaskProvider}
     */
    private function tasks(int $count, int $seconds, bool $details = true): array
    {
        $clock    = self::mockTime('2031-01-01 10:00:00 UTC');
        $board    = $this->board();
        $provider = new BulkTaskProvider();
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, $count));
        $this->provider = $provider;
        for ($i = 1; $i <= $count; ++$i) {
            $provider->putTask(self::LIST, $this->row('t' . $i, $i, attachmentsKnown: !$details));
            $provider->history['t' . $i] = [new RemoteStatusTime('To do', null, $i, true)];
        }
        $provider->onDetail = $provider->onBulk = static fn () => $clock->sleep($seconds);

        return [$board, $provider];
    }
}
