<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Sync\SyncProgressRecorder;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function array_column;
use function array_filter;
use function array_unique;
use function array_values;
use function count;
use function intdiv;
use function json_decode;
use function range;

/**
 * Since 3.35.1: the numbers of a run move while one of its pages is still being read — written by time, never per task,
 * outside the page's transaction.
 */
final class SyncLiveProgressTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;
    use ClockSensitiveTrait;

    /** @var list<array{processed: int, phase: string|null, at: string|null, kind: string, level: int}> */
    private array $reads = [];

    public function testTwoReadsDuringASlowPageDiffer(): void
    {
        $this->slowPage(12, 1, 12);

        // The page has one end: every read below was made before it.
        self::assertCount(12, $this->reads);
        $processed = array_column($this->reads, 'processed');
        self::assertSame(0, $processed[0]);
        self::assertGreaterThan($processed[4], $processed[8], 'two reads a few seconds apart differ');
        self::assertLessThan(12, $processed[11], 'and never say more than is done');
        self::assertSame([SyncProgress::CONTENTS], array_values(array_unique(array_filter(array_column($this->reads, 'phase')))));
        self::assertSame([0], array_values(array_unique(array_column($this->reads, 'level'))), 'no transaction open around the reads');
    }

    public function testTheNumbersAreWrittenByTimeNotByTask(): void
    {
        // 24 tasks of one second: a write at most every SyncProgressRecorder::EVERY_SECONDS.
        $this->slowPage(24, 1, 24);
        $advances = array_values(array_unique(array_filter(array_column($this->reads, 'at'))));
        self::assertLessThanOrEqual(intdiv(24, SyncProgressRecorder::EVERY_SECONDS) + 1, count($advances));
        for ($i = 1, $n = count($advances); $i < $n; ++$i) {
            self::assertGreaterThanOrEqual(SyncProgressRecorder::EVERY_SECONDS, (new DateTimeImmutable($advances[$i]))->getTimestamp() - (new DateTimeImmutable($advances[$i - 1]))->getTimestamp());
        }
    }

    public function testAPageThatTakesNoTimeWritesNothingInBetween(): void
    {
        $this->slowPage(24, 0, 24);
        self::assertCount(1, array_unique(array_column($this->reads, 'processed')));
    }

    public function testAnUnknownTotalShowsNoBarValue(): void
    {
        $this->slowPage(6, 2, null);

        self::assertSame(['unknown'], array_values(array_unique(array_column($this->reads, 'kind'))));
    }

    public function testAStatementOfItsOwnThatNeverTouchesARunThatEnded(): void
    {
        $board = $this->board();
        $this->put($this->remote('a', 'A'));
        $done  = $this->sync($board);
        $store = self::getContainer()->get(SyncStore::class);
        self::assertInstanceOf(SyncStore::class, $store);
        $board = $this->freshBoard($board);
        $board->setName('Not flushed');

        $store->recordProgress($done->runId, SyncReport::fromArray(['status' => 'running'] + $done->toArray()), new DateTimeImmutable());

        $row = $this->em->getConnection()->fetchAssociative('SELECT r.report, b.name FROM task_board_sync_runs r JOIN task_board_boards b ON b.id = r.board_id WHERE r.id = ?', [$done->runId]);
        self::assertIsArray($row);
        self::assertSame('succeeded', json_decode((string) $row['report'], true)['status']);
        self::assertNotSame('Not flushed', $row['name'], 'nothing else is written with it');
        $run = $this->em->getRepository(TaskSyncRun::class)->find($done->runId);
        self::assertSame(SyncStatus::Succeeded, $run?->getStatus());
    }

    /** One page of `$tasks` tasks, `$seconds` of comments each, read by "another request" at each of them. */
    private function slowPage(int $tasks, int $seconds, ?int $total): void
    {
        self::mockTime('2031-01-01 10:00:00 UTC');
        $board    = $this->board();
        $provider = new FullTaskProvider();
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, $total));
        foreach (range(1, $tasks) as $i) {
            $provider->putTask(self::LIST, $this->row('t' . $i, $i));
        }
        $db                   = $this->em->getConnection();
        $provider->onComments = function () use ($db, $seconds): void {
            $report        = SyncReport::fromArray((array) json_decode((string) $db->fetchOne("SELECT report FROM task_board_sync_runs WHERE status = 'running'"), true));
            $this->reads[] = ['processed' => $report->processed(), 'phase' => $report->processed() > 0 ? $report->progress?->phase : null, 'at' => $report->processed() > 0 ? $report->progress?->toArray()['at'] : null, 'kind' => $report->totalKind(), 'level' => $db->getTransactionNestingLevel()];
            Clock::get()->sleep($seconds);
        };
        $report = $this->sync($board, $provider);
        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame($tasks, $report->processed());
        self::assertSame(SyncProgress::DONE, $report->progress?->phase);
    }
}
