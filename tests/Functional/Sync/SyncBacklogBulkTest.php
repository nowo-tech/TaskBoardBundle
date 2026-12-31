<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedRandomEngine;

use function array_column;
use function array_fill_keys;
use function array_map;
use function array_replace_recursive;
use function sort;

/**
 * Since 3.31.0 (audit ZQU-M2): the bulk status-history drain settles only what the answer holds, counts an attempt for a
 * task it leaves out, refuses an answer with none of the tasks, settles tasks that left the board before asking, and
 * narrows a refused chunk down by halves to the task that fails.
 */
final class SyncBacklogBulkTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'backlog' => ['enabled' => true, 'max_items_per_run' => 1, 'max_attempts' => 3],
        ]]);
    }

    protected function tearDown(): void
    {
        ScriptedRandomEngine::reset();
        parent::tearDown();
    }

    public function testTheProbeOfEachHalfIsDrawnAtRandom(): void
    {
        // Audit ZQU-v3 (info): the first task of each half refused; with the first tasks as probes the feature would be
        // turned off. Drawn at random (here the second task of each half), the probes are read and the chunk narrows down.
        ScriptedRandomEngine::$next = 1;
        [$board, $provider]         = $this->tasks('t1', 't2', 't3', 't4', 't5', 't6');
        $provider->refuse           = ['t1', 't4'];

        $this->sync($board, $provider);

        self::assertSame([['t1', 't2', 't3', 't4', 't5', 't6'], ['t1', 't2', 't3'], ['t4', 't5', 't6'], ['t2'], ['t5'], ['t1'], ['t3'], ['t4'], ['t6']], $this->calls($provider));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable(), 'two tasks, not the feature');
        self::assertSame(['t1', 't4'], $this->unavailableItems());

    }

    public function testARefusedTaskIsNarrowedDownAndTheOthersAreRead(): void
    {
        [$board, $provider] = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse   = ['t3'];

        $report = $this->sync($board, $provider);

        // [t1..t4] refused, [t1 t2] read, [t3 t4] refused, then [t3] refused and [t4] read.
        self::assertSame([['t1', 't2', 't3', 't4'], ['t1', 't2'], ['t3', 't4'], ['t3'], ['t4']], $this->calls($provider));
        self::assertSame(3, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([[1, 'unavailable', 'bad_request']], $this->states($board));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable(), 'one task, not the feature');
    }

    public function testAnAnswerWithoutTheTasksIsInvalidAndAnAbsentTaskCountsAnAttempt(): void
    {
        [$board, $provider] = $this->tasks('t1', 't2');
        $provider->history  = [];

        $report = $this->sync($board, $provider);
        self::assertSame(0, $report->stat(SyncBacklogDrainer::STAT_DRAINED), 'nothing done');
        // Since 3.35.1: two tasks were asked alone: not served either (the ClickApp is off).
        self::assertSame(2, $provider->singleCalls);
        self::assertSame([[1, 'unavailable', 'not_found']], $this->states($board));
        self::assertTrue($this->connection($board)->isStatusHistoryUnavailable());

        $this->due();
        $provider->history = ['t1' => [new RemoteStatusTime('Done', null, 2, true)]];
        $again             = $this->sync($board, $provider);
        self::assertSame(1, $again->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([[2, 'pending', SyncBacklogDrainer::NOT_ANSWERED]], $this->states($board));
    }

    public function testTasksNotAskedForAreIgnoredAndTheTimeBudgetStopsTheDrain(): void
    {
        [$board, $provider]      = $this->tasks('t1', 't2');
        $provider->history['zz'] = [new RemoteStatusTime('Done', null, 1, true)];
        $provider->answerAll     = true;

        // Audit ZQU-v2-L3: no time left before the drain: the slice pauses with the drain pending.
        $paused = $this->sync($board, $provider, timeBudgetSeconds: 0);
        self::assertSame(SyncStatus::Paused, $paused->status);
        self::assertSame([], $provider->bulkCalls);
        // The next slice drains first; with no time of its own either, the rows wait and the run ends.
        $stopped = $this->sync($board, $provider, timeBudgetSeconds: 0);
        self::assertSame(SyncStatus::Succeeded, $stopped->status);
        self::assertSame([], $provider->bulkCalls, 'the slice has no time left: the rows wait');
        self::assertSame(2, $stopped->stat(SyncBacklogDrainer::STAT_REMAINING));

        $report = $this->sync($board, $provider);
        self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED), 'zz was not asked for: not read');
        self::assertSame([], $this->pendingKinds($board));
    }

    public function testTasksThatLeftTheBoardAreSettledBeforeTheRequest(): void
    {
        [$board, $provider] = $this->tasks('t1');
        $backlog            = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $this->sync($board, $provider);
        $provider->bulkCalls = [];
        $backlog->defer($this->connection($board)->getId(), [new SyncBacklogRequest(SyncBacklogKind::StatusHistory, 'gone1'), new SyncBacklogRequest(SyncBacklogKind::StatusHistory, 'gone2')], new DateTimeImmutable());

        $report = $this->sync($board, $provider);
        self::assertSame([], $provider->bulkCalls, 'no request for tasks that are not here');
        self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([], $this->pendingKinds($board));
    }

    public function testOtherErrorsWhileNarrowingFailTheChunk(): void
    {
        // A timeout on a half: the whole chunk fails with it.
        [$board, $provider]   = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse     = ['t3'];
        $provider->failOnCall = [2 => new ProviderException(ProviderErrorCode::Timeout)];
        $this->sync($board, $provider);
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board));

        // A timeout deeper down, while narrowing: the same.
        $this->due();
        $provider->bulkCalls  = [];
        $provider->failOnCall = [4 => new ProviderException(ProviderErrorCode::Timeout)];
        $this->sync($board, $provider);
        self::assertSame([[2, 'pending', 'timeout']], $this->states($board));

        // Every task refused: both halves refused too, so the feature is off (the whole chunk, the connection marked).
        $this->due();
        $provider->bulkCalls  = [];
        $provider->failOnCall = [];
        $provider->refuse     = ['t1', 't2', 't3', 't4'];
        $this->sync($board, $provider);
        self::assertTrue($this->connection($board)->isStatusHistoryUnavailable(), 'both halves refused: the feature is off');
        self::assertSame([[3, 'unavailable', 'bad_request']], $this->states($board));
        self::assertCount(5, $provider->bulkCalls, 'the chunk, its two halves and one task of each alone, no more');
    }

    public function testBothHalvesRefusedAskOneTaskBeforeTurningTheFeatureOff(): void
    {
        // Audit ZQU-v-L2: one refused task in each half is not the feature off.
        [$board, $provider] = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse   = ['t2', 't3'];

        $report = $this->sync($board, $provider);

        // The chunk, both halves, t1 alone (read), then t2 is the refusal of its half and [t3 t4] narrows down.
        self::assertSame([['t1', 't2', 't3', 't4'], ['t1', 't2'], ['t3', 't4'], ['t1'], ['t3'], ['t4']], $this->calls($provider));
        self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([[1, 'unavailable', 'bad_request']], $this->states($board));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable(), 'two tasks, not the feature');
    }

    public function testARefusedOldestTaskDoesNotTurnTheFeatureOff(): void
    {
        // Audit ZQU-v2-L2: one task of each half is probed; the oldest refused alone is that task, not the feature.
        [$board, $provider] = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse   = ['t1', 't4'];

        $report = $this->sync($board, $provider);

        // The chunk, both halves, t1 alone (refused) and t3 alone (read), then the rest of t1's half: t2 (read); t4 is
        // what refused its half.
        self::assertSame([['t1', 't2', 't3', 't4'], ['t1', 't2'], ['t3', 't4'], ['t1'], ['t3'], ['t2']], $this->calls($provider));
        self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        self::assertSame([[1, 'unavailable', 'bad_request']], $this->states($board));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable(), 'two tasks, not the feature');
    }

    public function testARefusedProbeLeavesTheRestOfItsHalfToAsk(): void
    {
        // Audit ZQU-v2-L2: a refused probe is that task; the rest of its half is asked on its own.
        [$board, $provider] = $this->tasks('t1', 't2', 't3', 't4', 't5', 't6');
        $provider->refuse   = ['t1', 't5'];

        $this->sync($board, $provider);

        // [t1 t2 t3] and [t4 t5 t6] refused; t1 refused alone, t4 read; [t2 t3] asked (read); [t5 t6] narrowed down.
        self::assertSame([['t1', 't2', 't3', 't4', 't5', 't6'], ['t1', 't2', 't3'], ['t4', 't5', 't6'], ['t1'], ['t4'], ['t2', 't3'], ['t5'], ['t6']], $this->calls($provider));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());
        self::assertSame(['t1', 't5'], $this->unavailableItems());
    }

    public function testAHalfOfOneTaskIsItsOwnProbe(): void
    {
        [$board, $provider] = $this->tasks('t1', 't2', 't3');
        $provider->refuse   = ['t2', 't3'];

        $this->sync($board, $provider);

        // [t1 t2] and [t3] refused; t1 alone is read, t3 was already asked alone: t2 and t3 are the refused tasks.
        self::assertSame([['t1', 't2', 't3'], ['t1', 't2'], ['t3'], ['t1']], $this->calls($provider));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());
        self::assertSame(['t2', 't3'], $this->unavailableItems());
    }

    public function testTheRestOfARefusedProbesHalfIsNarrowedDown(): void
    {
        [$board, $provider] = $this->tasks('t1', 't2', 't3', 't4', 't5', 't6');
        $provider->refuse   = ['t1', 't2', 't5'];

        $this->sync($board, $provider);

        self::assertSame([['t1', 't2', 't3', 't4', 't5', 't6'], ['t1', 't2', 't3'], ['t4', 't5', 't6'], ['t1'], ['t4'], ['t2', 't3'], ['t2'], ['t3'], ['t5'], ['t6']], $this->calls($provider));
        self::assertSame(['t1', 't2', 't5'], $this->unavailableItems());
    }

    public function testOtherErrorsWhileProbingFailTheChunk(): void
    {
        // A timeout on a probe: the whole chunk fails with it.
        [$board, $provider]   = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse     = ['t2', 't3'];
        $provider->failOnCall = [4 => new ProviderException(ProviderErrorCode::Timeout)];
        $this->sync($board, $provider);
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board));
    }

    public function testOtherErrorsOnTheRestOfARefusedProbesHalfFailTheChunk(): void
    {
        [$board, $provider]   = $this->tasks('t1', 't2', 't3', 't4', 't5', 't6');
        $provider->refuse     = ['t1', 't2', 't5'];
        $provider->failOnCall = [6 => new ProviderException(ProviderErrorCode::Timeout)];
        $this->sync($board, $provider);
        self::assertSame([[1, 'pending', 'timeout']], $this->states($board));
    }

    public function testASliceWithNoTimeLeftPausesWithTheDrainPending(): void
    {
        // Audit ZQU-v2-L3: the deletions scan spent the slice; the next slice drains without scanning again.
        [$board, $provider] = $this->tasks('t1', 't2');
        $provider->slowScan = 2;

        $first = $this->sync($board, $provider, timeBudgetSeconds: 2);
        self::assertSame(SyncStatus::Paused, $first->status);
        self::assertSame([1, []], [$provider->scans, $provider->bulkCalls], 'scanned once, nothing drained yet');
        $this->em->clear();
        self::assertTrue($this->connectionOf($board)?->getCursor()?->drainPending);

        $provider->slowScan = 0;
        $next               = $this->sync($board, $provider, timeBudgetSeconds: 30);
        self::assertSame(SyncStatus::Succeeded, $next->status);
        self::assertSame(1, $provider->scans, 'no second deletions scan');
        self::assertSame([['t1', 't2']], $this->calls($provider));
        self::assertSame([], $this->pendingKinds($board));
    }

    public function testTwoTasksBothRefusedNeedNoProbe(): void
    {
        // Halves of one task each already are the probe: both refused, the feature is off.
        [$board, $provider] = $this->tasks('t1', 't2');
        $provider->refuse   = ['t1', 't2'];

        $this->sync($board, $provider);

        self::assertSame([['t1', 't2'], ['t1'], ['t2']], $this->calls($provider));
        self::assertTrue($this->connection($board)->isStatusHistoryUnavailable());
        self::assertSame([[1, 'unavailable', 'bad_request']], $this->states($board));
    }

    public function testNarrowingStopsAtItsRequestCap(): void
    {
        // Audit ZQU-v-L3: 16 tasks, every even one refused: at most 2·log2(16) + 4 = 12 narrowing requests.
        $ids = [];
        for ($i = 1; $i <= 16; ++$i) {
            $ids[] = 't' . $i;
        }
        [$board, $provider] = $this->tasks(...$ids);
        $provider->refuse   = ['t2', 't4', 't6', 't8', 't10', 't12', 't14', 't16'];

        $this->sync($board, $provider);

        self::assertCount(13, $provider->bulkCalls, 'the chunk and 12 narrowing requests');
        $codes = array_column($this->states($board), 2);
        self::assertContains(SyncBacklogDrainer::NARROW_STOPPED, $codes, 'the tasks not reached count an attempt');
        self::assertContains('bad_request', $codes);
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());
    }

    public function testNarrowingStopsAtTheSliceDeadline(): void
    {
        // Audit ZQU-v-L3 / v-L4: the chunk's request outlives the slice; the halves are not asked and wait.
        [$board, $provider]  = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse    = ['t3'];
        $provider->slowCalls = [1 => 3];

        $this->sync($board, $provider, timeBudgetSeconds: 3);

        self::assertCount(1, $provider->bulkCalls);
        self::assertSame([[1, 'pending', SyncBacklogDrainer::NARROW_STOPPED]], $this->states($board));
    }

    public function testBothHalvesRefusedAndNoTimeForTheProbeWait(): void
    {
        [$board, $provider]  = $this->tasks('t1', 't2', 't3', 't4');
        $provider->refuse    = ['t1', 't3'];
        $provider->slowCalls = [3 => 3];

        $this->sync($board, $provider, timeBudgetSeconds: 3);

        self::assertCount(3, $provider->bulkCalls, 'no probe after the deadline');
        self::assertSame([[1, 'pending', SyncBacklogDrainer::NARROW_STOPPED]], $this->states($board));
        self::assertFalse($this->connection($board)->isStatusHistoryUnavailable());
    }

    public function testAChunkOfOneRefusedIsThatTask(): void
    {
        [$board, $provider] = $this->tasks('t1');
        $provider->refuse   = ['t1'];

        $this->sync($board, $provider);

        self::assertCount(1, $provider->bulkCalls);
        self::assertSame([[1, 'unavailable', 'bad_request']], $this->states($board));
    }

    /**
     * @return array{0: TaskBoard, 1: BulkTaskProvider}
     */
    private function tasks(string ...$ids): array
    {
        $board    = $this->board();
        $provider = new BulkTaskProvider();
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 3));
        $this->provider = $provider;
        foreach ($ids as $i => $id) {
            $provider->putTask(self::LIST, $this->row($id, $i + 1));
        }
        $provider->history = array_fill_keys($ids, [new RemoteStatusTime('To do', null, 4, true)]);

        return [$board, $provider];
    }

    /**
     * @return list<string>
     */
    private function unavailableItems(): array
    {
        return array_map(strval(...), $this->em->getConnection()->fetchFirstColumn("SELECT item_id FROM task_board_sync_backlog WHERE state = 'unavailable' ORDER BY item_id"));
    }

    /**
     * @return list<list<string>>
     */
    private function calls(BulkTaskProvider $provider): array
    {
        $calls = [];
        foreach ($provider->bulkCalls as $ids) {
            sort($ids);
            $calls[] = $ids;
        }

        return $calls;
    }
}
