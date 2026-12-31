<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Import\Dto\ImportedTaskDto;
use Nowo\TaskBoardBundle\Sync\Backlog\Entity\TaskSyncBacklogItem;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_filter;
use function array_map;
use function array_replace_recursive;
use function array_unique;
use function array_values;

/**
 * Since 3.31.0 (ClickUp P1): the drain with room for many units — threads and older comments resumed, rows of tasks that
 * left the board, the unlink.
 */
final class SyncBacklogWideTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'backlog'  => ['enabled' => true, 'max_items_per_run' => 30],
            'comments' => ['max_reply_calls_per_run' => 3],
        ]]);
    }

    public function testOlderCommentsAndThreadsResumeWhereTheBudgetStopped(): void
    {
        $board             = $this->board();
        $provider          = $this->full();
        $provider->threads = 2;
        foreach (['t1', 't2'] as $i => $id) {
            $provider->putTask(self::LIST, $this->row($id, $i + 1));
            $provider->details[$id] = $this->row($id, $i + 1);
        }
        $provider->commentNext['t1'][''] = '1790000000000:c25';

        $report = $this->sync($board, $provider);
        // t1: two threads and older comments left (its cursor); t2: one thread past the run's three.
        // Audit ZQU-L2: the drain does not revisit t2 (its only row waits for the reply budget the run spent).
        self::assertSame([3, 1], [$report->stat('comments.reply_calls'), $report->stat('comments.replies_unread')]);
        self::assertContains('1790000000000:c25', $provider->commentFrom, 'the drain resumed t1 from its cursor');
        self::assertSame(['replies'], $this->pendingKinds($board), 't2 waits: the run had no thread left');
        self::assertTrue($this->item($board, 't2')->hasPendingRead(TaskSyncItem::PENDING_REPLIES));

        $again = $this->sync($board, $provider);
        self::assertSame(0, $again->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertSame([], $this->pendingKinds($board));
        self::assertFalse($this->item($board, 't2')->hasPendingRead(TaskSyncItem::PENDING_REPLIES));
    }

    public function testRowsOfTasksThatLeftTheBoardAreDoneAndUnlinkRemovesEverything(): void
    {
        $board    = $this->board();
        $provider = $this->full();
        $provider->putTask(self::LIST, $this->row('t1', 1));
        $this->sync($board, $provider);
        $connection = $this->connection($board);
        $backlog    = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $requests = [];
        for ($i = 0; $i < 21; ++$i) {
            $requests[] = new SyncBacklogRequest(SyncBacklogKind::Detail, 'gone' . $i);
        }
        self::assertSame(21, $backlog->defer($connection->getId(), $requests, new DateTimeImmutable()));

        $report = $this->sync($board, $provider);
        self::assertSame(21, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame(0, $provider->detailCalls);
        self::assertSame(21, $this->em->getRepository(TaskSyncBacklogItem::class)->count(['state' => 'done']));

        $this->service()->unlink($this->freshBoard($board), $this->owner);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_sync_backlog'));
    }

    public function testARevisitedDetailWithoutFilesAndATaskArchivedHere(): void
    {
        $board    = $this->board();
        $provider = $this->full();
        // The list row and the detail both leave the files out: ClickUp documents the key only for tasks with files.
        $provider->putTask(self::LIST, $this->row('t1', 1, attachmentsKnown: false));
        $provider->details['t1'] = $this->row('t1', 1, attachmentsKnown: false);
        $provider->putTask(self::LIST, $this->row('t2', 2));
        $provider->details['t2'] = $this->row('t2', 2);

        $report = $this->sync($board, $provider);
        self::assertSame(1, $report->stat('backlog.revisited'));
        self::assertFalse($this->item($board, 't1')->hasPendingRead(TaskSyncItem::PENDING_ATTACHMENTS), 'read twice, no key: no files');
        self::assertSame([], $this->pendingKinds($board));

        // A task archived here is not revisited: its row is done, nothing is read for it.
        $this->taskTitled('Task t2')->archive();
        $this->em->flush();
        $backlog = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $backlog->defer($this->connection($board)->getId(), [new SyncBacklogRequest(SyncBacklogKind::Detail, 't2')], new DateTimeImmutable());
        $calls = $provider->detailCalls;
        $again = $this->sync($board, $provider);
        self::assertSame($calls + 1, $provider->detailCalls);
        self::assertSame(0, $again->stat('backlog.revisited'));
        self::assertSame(1, $again->stat(SyncBacklogDrainer::STAT_DRAINED));
    }

    /**
     * Audit ZQU-M3: the drain heartbeats the run every ten units and stops at the slice's time budget (rows stay pending).
     */
    public function testTheDrainHeartbeatsAndStopsAtTheTimeBudget(): void
    {
        [$board, $provider] = $this->twelveDetailRows();
        $beats              = 0;
        $dispatcher         = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::SYNC_PAGE_DONE, static function () use (&$beats): void {
            ++$beats;
        });

        self::assertSame(SyncStatus::Paused, $this->sync($board, $provider, timeBudgetSeconds: 0)->status, 'drain pending');
        $stopped = $this->sync($board, $provider, timeBudgetSeconds: 0);
        self::assertSame(0, $stopped->stat(SyncBacklogDrainer::STAT_DRAINED), 'the budget is spent: nothing drained');
        self::assertSame(12, $stopped->stat(SyncBacklogDrainer::STAT_REMAINING));
        self::assertSame(SyncStatus::Succeeded, $stopped->status);

        $report = $this->sync($board, $provider);
        self::assertSame(12, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame(1, $beats, 'one heartbeat after ten units');
    }

    /** Audit ZQU-L4: an error that is not the provider's ends the drain (`backlog_failed`), never the run. */
    public function testAnUnexpectedErrorEndsTheDrainNotTheRun(): void
    {
        [$board, $provider]             = $this->twelveDetailRows();
        $provider->detailFailures['t3'] = new RuntimeException('boom secret-body');

        $report = $this->sync($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertContains('backlog_failed', $this->codes($report));
        // Oldest first, then by task id: t1, t10, t11, t12 and t2 were read before t3.
        self::assertSame(5, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame(7, $report->stat(SyncBacklogDrainer::STAT_REMAINING));
    }

    /**
     * Audit ZQU-L3: a revisit that reads older comments from a cursor leaves the task's replies row (and its "replies
     * read" mark) for a revisit from the newest comments.
     */
    public function testReadingOlderCommentsLeavesTheRepliesRow(): void
    {
        $board             = $this->board();
        $provider          = $this->full();
        $provider->threads = 1;
        $task              = new RemoteTask(
            task: new ImportedTaskDto(title: 'Task t1', externalId: 't1', status: 'To do', priority: TaskPriority::Normal, hasPriority: false),
            remoteUpdatedAt: new DateTimeImmutable('@1790000001'),
            watchersKnown: true,
            checklistsKnown: true,
            presentKeys: ['comments'],
        );
        $provider->putTask(self::LIST, $task);
        $provider->details['t1'] = $task;
        $this->sync($board, $provider);
        $backlog = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $backlog->defer($this->connection($board)->getId(), [
            new SyncBacklogRequest(SyncBacklogKind::Comments, 't1', '', '1790000000000:c25'),
            new SyncBacklogRequest(SyncBacklogKind::Replies, 't1'),
        ], new DateTimeImmutable());
        $provider->commentNext['t1']['1790000000000:c25'] = '1789000000000:c10';

        // Older comments again past the cap: the cursor moves; the replies row is left as it is.
        $this->sync($board, $provider);
        self::assertSame(['comments', 'replies'], $this->pendingKinds($board));
        self::assertSame([[0, 'pending', null]], $this->states($board));
        // Audit ZQU-L6: a key read so far ("not imported yet" here) reads "Still pending" while the backlog holds it.
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::$base . 'board/' . $board->getId() . '/connection');
        self::assertSame('still_pending', $crawler->filter('[data-completeness-key="comments"]')->attr('data-completeness-status'));

        $this->sync($board, $provider);
        self::assertSame(['replies'], $this->pendingKinds($board), 'the last older comments: still not the newest threads');

        $provider->commentFrom = [];
        $this->sync($board, $provider);
        self::assertSame([null], $provider->commentFrom, 'read from the newest comments');
        self::assertSame([], $this->pendingKinds($board));
    }

    public function testThreadsPastTheTaskCapAreReportedNotDeferred(): void
    {
        // Audit ZQU-v-L1: `max_comments_per_task` is a total; the threads it leaves out would be left out again.
        $board                   = $this->board();
        $provider                = $this->full();
        $provider->cappedThreads = 2;
        $provider->putTask(self::LIST, $this->row('t1', 1));
        $provider->details['t1'] = $this->row('t1', 1);

        $report = $this->sync($board, $provider);

        self::assertSame([2, 0], [$report->stat('comments.replies_capped'), $report->stat('comments.replies_unread')]);
        self::assertContains('comments_capped', array_map(static fn (SyncError $warning): string => $warning->code, $report->warnings));
        self::assertSame([], $this->pendingKinds($board), 'nothing deferred');
        self::assertFalse($this->item($board, 't1')->hasPendingRead(TaskSyncItem::PENDING_REPLIES));
    }

    public function testARepliesRowThatGotNoFurtherCountsAnAttempt(): void
    {
        // Since 3.35.1: this adapter never says which thread it reads: the same three each time, whatever it asked for.
        $board             = $this->board();
        $provider          = $this->full();
        $provider->threads = 5;
        $provider->putTask(self::LIST, $this->row('t1', 1));
        $provider->details['t1'] = $this->row('t1', 1);
        $this->sync($board, $provider);
        self::assertSame(['replies'], $this->pendingKinds($board));

        $again = $this->sync($board, $provider);
        self::assertSame(1, $again->stat('backlog.revisited'), 'the drain revisited t1');
        self::assertSame(3, $again->stat('comments.reply_calls'), 'the revisit read threads');
        self::assertSame([[1, 'pending', SyncBacklogDrainer::NO_PROGRESS]], $this->states($board), 'as many unread as before');

        // Two threads fewer are left: it moved, and the attempts of the row stay as they are.
        $this->due();
        $provider->threads = 4;
        $this->sync($board, $provider);
        self::assertSame([[1, 'pending', null]], $this->states($board));
    }

    public function testARowDeferredAgainUnchangedCountsNoProgress(): void
    {
        // Audit ZQU-v-L1 safety net: read again and deferred with the same cursor and remote date, the row ends.
        $board    = $this->board();
        $provider = $this->full();
        $task     = new RemoteTask(
            task: new ImportedTaskDto(title: 'Task t1', externalId: 't1', status: 'To do', priority: TaskPriority::Normal, hasPriority: false),
            remoteUpdatedAt: new DateTimeImmutable('@1790000001'),
            watchersKnown: true,
            checklistsKnown: true,
            presentKeys: ['comments'],
        );
        $provider->putTask(self::LIST, $task);
        $provider->details['t1'] = $task;
        $this->sync($board, $provider);
        $backlog = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $backlog->defer($this->connection($board)->getId(), [new SyncBacklogRequest(SyncBacklogKind::Comments, 't1', '', 'c:25', '1790000001')], new DateTimeImmutable());
        $provider->commentNext['t1']['c:25'] = 'c:25';

        $this->sync($board, $provider);
        self::assertSame([[1, 'pending', SyncBacklogDrainer::NO_PROGRESS]], $this->states($board));
        for ($run = 2; $run <= 5; ++$run) {
            $this->em->getConnection()->executeStatement('UPDATE task_board_sync_backlog SET next_attempt_at = NULL');
            $this->sync($board, $provider);
        }
        self::assertSame([[5, 'unavailable', SyncBacklogDrainer::NO_PROGRESS]], $this->states($board), 'max_attempts ends it');
        self::assertSame(['c:25'], array_values(array_unique(array_filter($provider->commentFrom))), 'always the same cursor');
    }

    /**
     * Twelve linked tasks, each with a `detail` row due.
     *
     * @return array{0: TaskBoard, 1: FullTaskProvider}
     */
    private function twelveDetailRows(): array
    {
        $board    = $this->board();
        $provider = $this->full();
        $requests = [];
        for ($i = 1; $i <= 12; ++$i) {
            $provider->putTask(self::LIST, $this->row('t' . $i, $i));
            $provider->details['t' . $i] = $this->row('t' . $i, $i);
            $requests[]                  = new SyncBacklogRequest(SyncBacklogKind::Detail, 't' . $i);
        }
        $this->sync($board, $provider);
        $backlog = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $backlog->defer($this->connection($board)->getId(), $requests, new DateTimeImmutable());

        return [$board, $provider];
    }
}
