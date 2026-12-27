<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateInterval;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTimeEntry;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccess;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccessMode;
use Nowo\TaskBoardBundle\Sync\Time\TimeEntryPhase;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingTimeSink;

use function array_map;
use function array_replace_recursive;

/**
 * Since 3.31.0 (ClickUp P1): with the backlog, the member fallback's `fallback_max_tasks_per_run` is a per-run budget —
 * each run goes on from the task after the last one read (a `time_fallback` scope row) and starts over once every task
 * was read; no `time_fallback_partial` warning.
 */
final class SyncBacklogTimeFallbackTest extends SyncPeopleFunctionalTestCase
{
    use MapsTimePeople;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['backlog' => ['enabled' => true]]]);
    }

    public function testTheFallbackRollsOverTheTasksRunAfterRun(): void
    {
        $board = $this->boardWithColumns('To do', 'Done');
        $this->provider->withWorkspace(self::WORKSPACE, [self::member('9001')], new TimeAccess(TimeAccessMode::Member, '9001'));
        $this->provider->withTimeEntries([]);
        $this->put($this->row('t1', 'One', 1), $this->row('t2', 'Two', 2), $this->row('t3', 'Three', 3), $this->row('t4', 'Four', 4), $this->row('t5', 'Five', 5));
        foreach (['t1', 't2', 't3', 't4', 't5'] as $task) {
            $this->provider->withTaskIntervals($task, [new RemoteTimeEntry('i' . $task, $task, self::ref('9001'), new DateTimeImmutable('-3 days'), (new DateTimeImmutable('-3 days'))->add(new DateInterval('PT1H')), 3600, false)]);
        }

        $first = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        self::assertSame(SyncStatus::Succeeded, $first->status);
        self::assertNotContains('time_fallback_partial', array_map(static fn (SyncError $w): string => $w->code, $first->warnings));
        self::assertSame(2, $first->time->fallbackTasks);
        self::assertSame(['pending', true], $this->scope());

        RecordingTimeSink::reset();
        $second = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        self::assertSame(2, $second->time->fallbackTasks, 'the tasks after the last one read');
        self::assertSame(['pending', true], $this->scope());

        RecordingTimeSink::reset();
        $last = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        self::assertSame(1, $last->time->fallbackTasks);
        self::assertSame(['done', true], $this->scope(), 'the cycle is complete');

        RecordingTimeSink::reset();
        $third = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        self::assertSame(2, $third->time->fallbackTasks, 'a new cycle starts over');
        self::assertSame(['pending', true], $this->scope());
    }

    /** Audit ZQU-L5: a run cut short keeps the tasks it read; the next one goes on after them. */
    public function testARunCutShortKeepsWhatItRead(): void
    {
        $board = $this->boardWithColumns('To do', 'Done');
        $this->provider->withWorkspace(self::WORKSPACE, [self::member('9001')], new TimeAccess(TimeAccessMode::Member, '9001'));
        $this->provider->withTimeEntries([]);
        $this->put($this->row('t1', 'One', 1), $this->row('t2', 'Two', 2), $this->row('t3', 'Three', 3));
        $this->sync($board);
        // The fallback reads the tasks in the order of their sync row ids: the second one is not served.
        $order  = array_map(strval(...), $this->em->getConnection()->fetchFirstColumn("SELECT external_id FROM task_board_sync_items WHERE item_kind = 'task' ORDER BY id"));
        $second = $order[1];
        $this->provider->withTaskIntervals($second, null);

        $first = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        self::assertSame(1, $first->time->fallbackTasks, 'the first read, then the second is not served');
        self::assertContains('time_fallback_unavailable', array_map(static fn (SyncError $w): string => $w->code, $first->warnings));
        self::assertSame(['pending', true], $this->scope(), 't1 is kept');

        RecordingTimeSink::reset();
        $this->provider->withTaskIntervals($second, []);
        $again = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        self::assertSame(2, $again->time->fallbackTasks, 'the second and the third, not the first again');
        self::assertSame(['done', true], $this->scope());
    }

    public function testAFailedPositionWriteDoesNotHideTheErrorThatCutTheRunShort(): void
    {
        // Audit ZQU-v nit: the run is cut short by a provider error, then the position cannot be written either.
        $board = $this->boardWithColumns('To do', 'Done');
        $this->provider->withWorkspace(self::WORKSPACE, [self::member('9001')], new TimeAccess(TimeAccessMode::Member, '9001'));
        $this->provider->withTimeEntries([]);
        $this->put($this->row('t1', 'One', 1), $this->row('t2', 'Two', 2), $this->row('t3', 'Three', 3));
        $this->sync($board);
        $db = $this->em->getConnection();
        RecordingTimeSink::reset();
        RecordingTimeSink::$before = static function (int $call) use ($db): void {
            if ($call === 2) {
                $db->executeStatement('ALTER TABLE task_board_sync_backlog RENAME TO task_board_sync_backlog_gone');

                throw new ProviderException(ProviderErrorCode::Timeout);
            }
        };

        try {
            $report = $this->sync($board, timeEntries: true, timeFallbackPerTask: true);
        } finally {
            RecordingTimeSink::reset();
            $db->executeStatement('ALTER TABLE task_board_sync_backlog_gone RENAME TO task_board_sync_backlog');
        }

        self::assertSame(SyncStatus::Failed, $report->status);
        self::assertSame(['timeout'], array_map(static fn (SyncError $e): string => $e->code, $report->errors), 'the provider error, not the table');
    }

    /**
     * @return array{0: string, 1: bool} the state of the fallback's row and whether it has a position
     */
    private function scope(): array
    {
        $row = $this->em->getConnection()->fetchAssociative('SELECT state, cursor_value FROM task_board_sync_backlog WHERE kind = ? AND scope_key = ?', ['time_fallback', TimeEntryPhase::FALLBACK_SCOPE]);
        self::assertIsArray($row);

        return [(string) $row['state'], $row['cursor_value'] !== null];
    }
}
