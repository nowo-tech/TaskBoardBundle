<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Backlog\Entity\TaskSyncBacklogItem;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;

use function array_replace_recursive;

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
        // The drain counts what it could not read too (t2's two threads: the run's budget was spent).
        self::assertSame([3, 3], [$report->stat('comments.reply_calls'), $report->stat('comments.replies_unread')]);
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
}
