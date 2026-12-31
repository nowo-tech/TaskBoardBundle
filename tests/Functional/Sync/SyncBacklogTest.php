<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DOMElement;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderBadRequestException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;

use function array_replace_recursive;
use function sort;

/**
 * Since 3.31.0 (ClickUp complete import, P1): with `sync.backlog.enabled`, what the per-run budgets leave (task detail,
 * files, older comments, threads, time in status) is kept in `task_board_sync_backlog` and drained by every run, oldest
 * first, within `max_items_per_run`; the connection page says what is still pending.
 */
final class SyncBacklogTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'backlog'        => ['enabled' => true, 'max_items_per_run' => 1, 'max_attempts' => 2, 'retry_seconds' => 60],
            'comments'       => ['max_reply_calls_per_run' => 3],
            'watchers'       => ['max_detail_calls_per_run' => 0],
            'status_history' => ['max_calls_per_run' => 1],
        ]]);
    }

    public function testDetailAndFilesLeftByTheBudgetAreReadByTheNextRuns(): void
    {
        $board    = $this->board();
        $provider = $this->full();
        foreach (['t1', 't2'] as $i => $id) {
            $provider->putTask(self::LIST, $this->row($id, $i + 1, attachmentsKnown: false));
            $provider->details[$id] = $this->row($id, $i + 1);
        }

        $report = $this->sync($board, $provider);
        self::assertSame(0, $report->stat('detail.calls'), 'no detail budget in the page');
        self::assertSame(1, $provider->detailCalls, 'one unit: one task revisited');
        self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        // t2's detail and files, and its time in status (past `status_history.max_calls_per_run`).
        self::assertSame(3, $report->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertContains('backlog_pending', $this->codes($report));
        self::assertSame(['attachments_detail', 'detail', 'status_history'], $this->pendingKinds($board));

        // The connection page: the "Still pending" section and the completeness rows.
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        self::assertResponseIsSuccessful();
        $section = $crawler->filter('[data-testid="nowo-task-sync-backlog"]');
        self::assertCount(3, $section->filter('tr[data-backlog-kind]'));
        // Since 3.35.1: every table of the page is read whole on a phone (a card per row, each cell with its label), and
        // reached with the keyboard where it scrolls.
        self::assertGreaterThanOrEqual(3, $crawler->filter('table')->count());
        foreach ($crawler->filter('table') as $table) {
            $wrap = $table->parentNode;
            self::assertInstanceOf(DOMElement::class, $wrap);
            self::assertSame(['cards', '0', 'region'], [$wrap->getAttribute('data-nowo-ui-responsive'), $wrap->getAttribute('tabindex'), $wrap->getAttribute('role')]);
            self::assertCount(1, $crawler->filter('#' . $wrap->getAttribute('aria-labelledby')));
            self::assertStringContainsString('nowo-ui-table--cards', $table->getAttribute('class'));
        }
        self::assertCount(0, $crawler->filter('table tbody td:not([data-label])'));
        self::assertStringContainsString('Task detail', $section->text());
        // Audit ZQU-L6: a reason (here "not read", from the task's pending bits) stays; one row per key.
        self::assertSame('not_read', $crawler->filter('[data-completeness-key="task_detail"]')->attr('data-completeness-status'));
        self::assertCount(1, $crawler->filter('[data-completeness-key="task_detail"]'));
        self::assertSame('not_read', $crawler->filter('[data-completeness-key="attachments"]')->attr('data-completeness-status'));
        // A key the backlog holds with no row of its own reads "Still pending".
        self::assertSame('still_pending', $crawler->filter('[data-completeness-key="time_in_status"]')->attr('data-completeness-status'));
        self::assertStringContainsString('Still pending', $crawler->filter('[data-completeness-key="time_in_status"]')->text());

        // Incremental runs with no change drain the rest (one unit each); nothing is pending any more.
        $this->sync($board, $provider);
        self::assertSame(2, $provider->detailCalls);
        self::assertSame(['status_history'], $this->pendingKinds($board));
        $again = $this->sync($board, $provider);
        self::assertSame(0, $again->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertNotContains('backlog_pending', $this->codes($again));
        self::assertSame([], $this->pendingKinds($board));
        foreach (['t1', 't2'] as $id) {
            self::assertFalse($this->item($board, $id)->hasPendingRead(TaskSyncItem::PENDING_ATTACHMENTS), $id);
            self::assertFalse($this->item($board, $id)->hasPendingRead(TaskSyncItem::PENDING_DETAIL), $id);
        }
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-backlog"]'));
    }

    public function testStatusHistoryPastTheBudgetIsReadOneTaskPerRequest(): void
    {
        $board    = $this->board();
        $provider = $this->full();
        foreach (['t1', 't2'] as $i => $id) {
            $provider->putTask(self::LIST, $this->row($id, $i + 1));
            $provider->history[$id] = [new RemoteStatusTime('To do', null, 5 + $i, true)];
        }

        $report = $this->sync($board, $provider);
        self::assertSame(2, $report->stat('statusHistory.calls'), 'one in the page, one in the drain');
        self::assertSame(0, $report->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertSame(6, $this->item($board, 't2')->getRemoteMeta()['statusHistory'][0]['minutes'] ?? null);
    }

    public function testABulkProviderReadsTheHistoriesAHundredTasksPerRequest(): void
    {
        $board    = $this->board();
        $provider = new BulkTaskProvider();
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 3));
        $this->provider = $provider;
        foreach (['t1', 't2', 't3'] as $i => $id) {
            $provider->putTask(self::LIST, $this->row($id, $i + 1));
        }
        $provider->history = ['t1' => [new RemoteStatusTime('To do', null, 7, true)], 't2' => [new RemoteStatusTime('Done', null, 1, true)]];

        $report = $this->sync($board, $provider);
        self::assertSame(0, $provider->singleCalls);
        self::assertCount(1, $provider->bulkCalls);
        $ids = $provider->bulkCalls[0];
        sort($ids);
        self::assertSame(['t1', 't2', 't3'], $ids);
        // Audit ZQU-M2: only the tasks the answer holds are done; t3, left out, counts an attempt.
        self::assertSame(1, $report->stat(SyncBacklogDrainer::STAT_REMAINING), 't3 is not in the answer: one more attempt');
        self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame(7, $this->item($board, 't1')->getRemoteMeta()['statusHistory'][0]['minutes'] ?? null);
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne("SELECT attempts FROM task_board_sync_backlog WHERE item_id = 't3' AND state = 'pending' AND last_error_code = 'not_answered'"));

        // The Time in Status ClickApp switched off: said on the connection, the rows wait a day.
        foreach (['t1', 't2', 't3'] as $i => $id) {
            $provider->putTask(self::LIST, $this->row($id, $i + 10));
        }
        // A rate limit stops the drain: the rows wait.
        $provider->failure = new RateLimitedException(30);
        $limited           = $this->sync($board, $provider);
        self::assertContains('backlog_rate_limited', $this->codes($limited));
        self::assertSame(3, $limited->stat(SyncBacklogDrainer::STAT_REMAINING));

        $this->due();
        $provider->failure = new ProviderBadRequestException();
        $failed            = $this->sync($board, $provider);
        self::assertSame(3, $failed->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertTrue($this->connection($board)->isStatusHistoryUnavailable());
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        self::assertStringContainsString('3 unavailable', $crawler->filter('tr[data-backlog-kind="status_history"]')->text());
        self::assertSame(3, (int) $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM task_board_sync_backlog WHERE state = 'unavailable' AND last_error_code = 'bad_request'"));
    }

    public function testFailuresCountAttemptsRateLimitsStopAndNothingBreaksTheRun(): void
    {
        $board    = $this->board();
        $provider = $this->full();
        $provider->putTask(self::LIST, $this->row('t1', 1, attachmentsKnown: false));
        $provider->detailFailures['t1'] = new ProviderException(ProviderErrorCode::Timeout);

        $report = $this->sync($board, $provider);
        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board));
        // Not due before its retry time.
        $this->sync($board, $provider);
        self::assertSame(1, $provider->detailCalls);

        $this->due();
        $provider->detailFailures['t1'] = new RateLimitedException(30);
        $limited                        = $this->sync($board, $provider);
        self::assertContains('backlog_rate_limited', $this->codes($limited));
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board), 'a rate limit is not an attempt');

        $provider->detailFailures['t1'] = new ProviderException(ProviderErrorCode::Timeout);
        $this->sync($board, $provider);
        self::assertSame([[2, 'unavailable', 'timeout']], $this->states($board), 'max_attempts reached');

        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_backlog SET state = 'pending', attempts = 0, next_attempt_at = NULL");
        $provider->detailFailures['t1'] = new ProviderException(ProviderErrorCode::NotFound);
        $this->sync($board, $provider);
        self::assertSame([[1, 'unavailable', 'not_found']], $this->states($board), 'a refusal: unavailable at once');

        // A provider without a task detail cannot drain a task's rows.
        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_backlog SET state = 'pending', attempts = 0, next_attempt_at = NULL");
        $this->provider->putTask(self::LIST, $this->row('t1', 1, attachmentsKnown: false));
        $this->sync($board, $this->provider);
        self::assertSame([[1, 'unavailable', 'not_supported']], $this->states($board));

        // A dry run neither drains nor writes.
        $this->due();
        $dry = $this->sync($board, $provider, dryRun: true);
        self::assertNull($dry->stats[SyncBacklogDrainer::STAT_REMAINING] ?? null);
        self::assertSame([[1, 'unavailable', 'not_supported']], $this->states($board));
    }
}
