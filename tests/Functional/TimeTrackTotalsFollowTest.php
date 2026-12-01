<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TaskBoardRecomputeTimeTrackTotalsCommand;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeTrackCount;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedSqlFault;
use Nowo\TaskBoardBundle\Tests\Functional\Move\MoveLockFailureTest;
use Nowo\TimeTrackBundle\Entity\TimeEntry;
use Nowo\TimeTrackBundle\Enum\TimeEntrySource;
use Nowo\TimeTrackBundle\Event\TimeEntriesRemovedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryCorrectedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryCreatedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryImportedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryUnvoidedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryVoidedEvent;
use Nowo\TimeTrackBundle\Event\TimerStopEvent;
use Nowo\TimeTrackBundle\Event\TimeTrackEvents;
use Nowo\TimeTrackBundle\Import\ImportedTimeEntryOutcome;
use Nowo\TimeTrackBundle\Import\ImportedTimeEntryRemoval;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;
use Nowo\TimeTrackBundle\Repository\TaskEffortRepositoryInterface;
use Nowo\TransactionContract\TransientStorageFailure;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_flip;
use function array_intersect_key;
use function class_exists;

/**
 * Since 3.9.0 (Beacon D-20261129-07): `Task::$totalTimeSeconds` follows TimeTrack 2.5's voids, unvoids and corrections
 * from every channel, through the per-entry ledger — idempotent (a repeated event moves nothing), late events ignored,
 * entries counted before 3.9.0 (no ledger row) handled from the event's "before", clamped at 0.
 */
final class TimeTrackTotalsFollowTest extends FunctionalTestCase
{
    private const AT = '2026-11-29 10:00:00';

    protected function setUp(): void
    {
        if (!class_exists(TimeEntryVoidedEvent::class)) {
            self::markTestSkipped('nowo-tech/time-track-bundle >= 2.5 is not installed.');
        }
        parent::setUp();
        ScriptedSqlFault::reset();
    }

    protected function tearDown(): void
    {
        ScriptedSqlFault::reset();
        parent::tearDown();
    }

    public function testAVoidTakesTheTimeOffAndAnUnvoidPutsItBackOnce(): void
    {
        $task  = $this->task($this->board(), 'Spec');
        $entry = $this->entry($task->getId(), 600);
        $this->dispatch(new TimeEntryCreatedEvent($entry, 'manual'), TimeTrackEvents::TIME_ENTRY_CREATED);
        $this->dispatch(new TimerStopEvent($this->owner, $this->entry($task->getId(), 300)), TimeTrackEvents::TIMER_STOP);
        // The same creation twice (a retried listener): counted once.
        $this->dispatch(new TimeEntryCreatedEvent($entry, 'manual'), TimeTrackEvents::TIME_ENTRY_CREATED);
        self::assertSame(900, $this->total($task));

        $this->dispatch($this->voided($entry, $task->getId(), 600, '+1 minute'), TimeTrackEvents::TIME_ENTRY_VOIDED);
        self::assertSame(300, $this->total($task));
        // The same void again (a retried listener, a second dispatch): nothing moves.
        $this->dispatch($this->voided($entry, $task->getId(), 600, '+1 minute'), TimeTrackEvents::TIME_ENTRY_VOIDED);
        self::assertSame(300, $this->total($task));

        $this->dispatch($this->unvoided($entry, $task->getId(), 600, '+2 minutes'), TimeTrackEvents::TIME_ENTRY_UNVOIDED);
        $this->dispatch($this->unvoided($entry, $task->getId(), 600, '+2 minutes'), TimeTrackEvents::TIME_ENTRY_UNVOIDED);
        self::assertSame(900, $this->total($task));

        // A late void (older than the unvoid already applied) is ignored.
        $this->dispatch($this->voided($entry, $task->getId(), 600, '+1 minute'), TimeTrackEvents::TIME_ENTRY_VOIDED);
        self::assertSame(900, $this->total($task));
    }

    public function testACorrectionMovesTheDifferenceOrTheEntryToItsNewTask(): void
    {
        $board = $this->board();
        $from  = $this->task($board, 'From');
        $to    = $this->task($board, 'To');
        $entry = $this->entry($from->getId(), 600);
        $this->dispatch(new TimeEntryCreatedEvent($entry, 'manual'), TimeTrackEvents::TIME_ENTRY_CREATED);

        // Longer, same task (channel web: TaskBoard owns every channel since 3.9.0).
        $this->dispatch($this->corrected($entry, [$from->getId(), 600, false], [$from->getId(), 900, false], '+1 minute', 'web'), TimeTrackEvents::TIME_ENTRY_CORRECTED);
        self::assertSame([900, 0], [$this->total($from), $this->total($to)]);

        // Moved to another task, and shorter.
        $this->dispatch($this->corrected($entry, [$from->getId(), 900, false], [$to->getId(), 120, false], '+2 minutes', 'desktop'), TimeTrackEvents::TIME_ENTRY_CORRECTED);
        $this->dispatch($this->corrected($entry, [$from->getId(), 900, false], [$to->getId(), 120, false], '+2 minutes', 'desktop'), TimeTrackEvents::TIME_ENTRY_CORRECTED);
        self::assertSame([0, 120], [$this->total($from), $this->total($to)]);

        // A voided entry counts nothing before or after its correction.
        $this->dispatch($this->voided($entry, $to->getId(), 120, '+3 minutes'), TimeTrackEvents::TIME_ENTRY_VOIDED);
        $this->dispatch($this->corrected($entry, [$to->getId(), 120, true], [$from->getId(), 3000, true], '+4 minutes', 'api'), TimeTrackEvents::TIME_ENTRY_CORRECTED);
        self::assertSame([0, 0], [$this->total($from), $this->total($to)]);

        // Taken off every task (an entry without a task), then the unvoid brings nothing back to a task.
        $this->dispatch($this->unvoided($entry, $from->getId(), 3000, '+5 minutes'), TimeTrackEvents::TIME_ENTRY_UNVOIDED);
        self::assertSame([3000, 0], [$this->total($from), $this->total($to)]);
        $this->dispatch($this->corrected($entry, [$from->getId(), 3000, false], [null, 3000, false], '+6 minutes', 'mcp'), TimeTrackEvents::TIME_ENTRY_CORRECTED);
        self::assertSame([0, 0], [$this->total($from), $this->total($to)]);
    }

    public function testAnEntryCountedBeforeTheLedgerFollowsItsEventsBefore(): void
    {
        $task = $this->task($this->board(), 'Legacy');
        // Counted by TaskBoard < 3.9 (no ledger row): 1500 tracked, of which this entry's 600.
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET total_time_seconds = 1500 WHERE id = ?', [$task->getId()]);
        $legacy = $this->entry($task->getId(), 600);

        $this->dispatch($this->voided($legacy, $task->getId(), 600, '+1 minute'), TimeTrackEvents::TIME_ENTRY_VOIDED);
        self::assertSame(900, $this->total($task));

        // Voided before 3.9 (Beacon's bridge took it off): its unvoid puts it back once.
        $older = $this->entry($task->getId(), 200);
        $this->dispatch($this->unvoided($older, $task->getId(), 200, '+1 minute'), TimeTrackEvents::TIME_ENTRY_UNVOIDED);
        self::assertSame(1100, $this->total($task));

        // Corrected before 3.9: the event's "before" is what it counted.
        $third = $this->entry($task->getId(), 100);
        $this->dispatch($this->corrected($third, [$task->getId(), 100, false], [$task->getId(), 160, false], '+1 minute', 'extension'), TimeTrackEvents::TIME_ENTRY_CORRECTED);
        self::assertSame(1160, $this->total($task));
    }

    public function testForeignTasksTotalsClampedAtZeroAndImports(): void
    {
        $task  = $this->task($this->board(), 'Imports');
        $other = $this->entry('PROJ-42', 600);
        self::assertFalse($this->totals()->follow($other->getId(), 'PROJ-42', 0, 'PROJ-42', 600));
        self::assertFalse($this->totals()->follow($other->getId(), null, 0, null, 600));

        // A total that was lower than the entry (drift): clamped at 0.
        $entry = $this->entry($task->getId(), 600);
        $this->dispatch($this->voided($entry, $task->getId(), 600, '+1 minute'), TimeTrackEvents::TIME_ENTRY_VOIDED);
        self::assertSame(0, $this->total($task));

        // Imported entries: once, re-imported with a new duration, then removed by sums.
        $imported = $this->entry($task->getId(), 400);
        $this->dispatch(new TimeEntryImportedEvent($imported, ImportedTimeEntryOutcome::Created, 0), TimeTrackEvents::TIME_ENTRY_IMPORTED);
        $this->dispatch(new TimeEntryImportedEvent($imported, ImportedTimeEntryOutcome::Created, 0), TimeTrackEvents::TIME_ENTRY_IMPORTED);
        self::assertSame(400, $this->total($task));
        $this->dispatch(new TimeEntriesRemovedEvent('csv', 'all', new ImportedTimeEntryRemoval(1, [$task->getId() => 150])), TimeTrackEvents::TIME_ENTRIES_REMOVED);
        self::assertSame(250, $this->total($task));
        self::assertFalse($this->totals()->adjust('missing-task', 60));
        self::assertFalse($this->totals()->adjust($task->getId(), 0));
    }

    public function testALoadedTaskFollowsWithoutLosingItsPendingChanges(): void
    {
        $task  = $this->task($this->board(), 'Loaded');
        $entry = $this->entry($task->getId(), 600);
        $task->setTitle('Renamed, not flushed yet');

        $this->dispatch(new TimeEntryCreatedEvent($entry, 'manual'), TimeTrackEvents::TIME_ENTRY_CREATED);

        self::assertSame(600, $task->getTotalTimeSeconds(), 'the loaded task follows the database');
        $this->em->flush();
        $this->em->clear();
        $reloaded = $this->em->find(Task::class, $task->getId());
        self::assertSame(['Renamed, not flushed yet', 600], [$reloaded?->getTitle(), $reloaded?->getTotalTimeSeconds()]);
    }

    /** Simulated on SQLite (one connection): a unique key race on the ledger row is replayed once. */
    public function testAFirstChangeThatLosesTheLedgerInsertRaceIsReplayedOnce(): void
    {
        $this->requireSqlite();
        $task  = $this->task($this->board(), 'Race');
        $entry = $this->entry($task->getId(), 600);
        ScriptedSqlFault::failNext('INSERT INTO task_board_time_track_counts', MoveLockFailureTest::driverException('UNIQUE constraint failed: task_board_time_track_counts.entry_id', '23000', 19));

        self::assertTrue($this->totals()->follow($entry->getId(), $task->getId(), 600));

        self::assertSame(600, $this->total($task));
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel());
    }

    /** Simulated on SQLite: a lock conflict rolls the unit back and is a transient failure; another failure is rethrown. */
    public function testALockConflictWritesNothingAndIsTransient(): void
    {
        $this->requireSqlite();
        $task  = $this->task($this->board(), 'Conflict');
        $entry = $this->entry($task->getId(), 600);
        // SQLite's converter turns "database is locked" into a lock wait timeout.
        ScriptedSqlFault::failNext('UPDATE task_board_tasks', MoveLockFailureTest::driverException('database is locked', 'HY000', 5));
        try {
            $this->totals()->follow($entry->getId(), $task->getId(), 600);
            self::fail('A lock wait timeout is transient.');
        } catch (TransientStorageFailure $failure) {
            self::assertInstanceOf(LockWaitTimeoutException::class, $failure->getPrevious());
        }
        self::assertSame(0, $this->total($task));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_time_track_counts'), 'the ledger row was rolled back');

        ScriptedSqlFault::failNext('UPDATE task_board_tasks', new RuntimeException('disk full'));
        try {
            $this->totals()->adjust($task->getId(), 60);
            self::fail('Another failure is rethrown.');
        } catch (RuntimeException $failure) {
            self::assertSame('disk full', $failure->getMessage());
        }
        ScriptedSqlFault::reset();
        self::assertTrue($this->totals()->follow($entry->getId(), $task->getId(), 600), 'the retry succeeds');
        self::assertSame(600, $this->total($task));
    }

    /** Audit ZFT-I1: the one-off recompute sets each total to what TimeTrack counts (dry run first, then idempotent). */
    public function testTheRecomputeCommandSetsTotalsToWhatTimeTrackCounts(): void
    {
        $board = $this->board();
        $one   = $this->task($board, 'One');
        $two   = $this->task($this->board('Other'), 'Two');
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET total_time_seconds = 900 WHERE id = ?', [$one->getId()]);
        $effort = new class([$one->getId() => 300, $two->getId() => 60]) implements TaskEffortRepositoryInterface {
            /** @param array<string, int> $seconds */
            public function __construct(private readonly array $seconds)
            {
            }

            public function loggedSecondsByTask(array $taskIds, ?string $userId = null): array
            {
                return array_intersect_key($this->seconds, array_flip($taskIds));
            }
        };
        $command = new CommandTester(new TaskBoardRecomputeTimeTrackTotalsCommand($this->em, $this->totals(), $effort));

        self::assertSame(0, $command->execute(['--dry-run' => true]));
        self::assertStringContainsString('2 of 2 task totals differ', $command->getDisplay());
        self::assertSame([900, 0], [$this->total($one), $this->total($two)]);
        self::assertSame(0, $command->execute(['--board' => $board->getId()]));
        self::assertStringContainsString('1 of 1 task totals set', $command->getDisplay());
        self::assertSame([300, 0], [$this->total($one), $this->total($two)]);
        $command->execute([]);
        self::assertSame([300, 60], [$this->total($one), $this->total($two)]);
        $command->execute([]);
        self::assertStringContainsString('0 of 2 task totals set', $command->getDisplay());
        self::assertSame([], $this->totals()->recompute([], []));
        $command->execute(['--board' => 'no-such-board']);
        self::assertStringContainsString('0 of 0 task totals set', $command->getDisplay());

        $without = new CommandTester(new TaskBoardRecomputeTimeTrackTotalsCommand($this->em, $this->totals()));
        self::assertSame(1, $without->execute([]));
        self::assertStringContainsString('TaskEffortRepositoryInterface', $without->getDisplay());
    }

    private function requireSqlite(): void
    {
        if (!$this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Simulated on SQLite; the servers run TimeRaceTest.');
        }
    }

    public function testTheLedgerRowSaysWhatTheEntryCountsAndAnUnloadedTaskIsLeftAlone(): void
    {
        $task  = $this->task($this->board(), 'Ledger');
        $entry = $this->entry($task->getId(), 600);
        $this->em->clear();

        self::assertTrue($this->totals()->follow($entry->getId(), $task->getId(), 0, $task->getId(), 600, new DateTimeImmutable(self::AT)));

        $row = $this->em->find(TaskTimeTrackCount::class, $entry->getId());
        self::assertInstanceOf(TaskTimeTrackCount::class, $row);
        self::assertSame([$entry->getId(), $task->getId(), 0, self::AT], [$row->getEntryId(), $row->getTaskId(), $row->getSeconds(), $row->getAppliedAt()->format('Y-m-d H:i:s')]);
        $built = new TaskTimeTrackCount('e-1', null, 0, new DateTimeImmutable(self::AT));
        self::assertSame(['e-1', null, 0], [$built->getEntryId(), $built->getTaskId(), $built->getSeconds()]);
        self::assertTrue($this->totals()->adjust($task->getId(), 60));
        self::assertSame(60, $this->total($task));
    }

    private function dispatch(object $event, string $name): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch($event, $name);
    }

    private function total(Task $task): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT total_time_seconds FROM task_board_tasks WHERE id = ?', [$task->getId()]);
    }

    private function totals(): TaskTimeTrackTotals
    {
        $totals = self::getContainer()->get(TaskTimeTrackTotals::class);
        self::assertInstanceOf(TaskTimeTrackTotals::class, $totals);

        return $totals;
    }

    private function entry(string $taskId, int $seconds): TimeEntry
    {
        return new TimeEntry($this->owner, $taskId, 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), $seconds, TimeEntrySource::Manual);
    }

    private function voided(TimeEntry $entry, ?string $taskId, int $seconds, string $when): TimeEntryVoidedEvent
    {
        return new TimeEntryVoidedEvent($entry->getId(), 'owner', 'owner', ['voided' => ['from' => false, 'to' => true]], 'desktop', 'Wrong', null, new DateTimeImmutable(self::AT . ' ' . $when), new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), $seconds, $taskId);
    }

    private function unvoided(TimeEntry $entry, ?string $taskId, int $seconds, string $when): TimeEntryUnvoidedEvent
    {
        return new TimeEntryUnvoidedEvent($entry->getId(), 'owner', 'owner', ['voided' => ['from' => true, 'to' => false]], 'web', 'Right', null, new DateTimeImmutable(self::AT . ' ' . $when), new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), $seconds, $taskId);
    }

    /**
     * @param array{0: ?string, 1: int, 2: bool} $before
     * @param array{0: ?string, 1: int, 2: bool} $after
     */
    private function corrected(TimeEntry $entry, array $before, array $after, string $when, string $channel): TimeEntryCorrectedEvent
    {
        return new TimeEntryCorrectedEvent($entry->getId(), 'owner', $this->record($before), $this->record($after), ['duration_seconds'], new DateTimeImmutable(self::AT . ' ' . $when), [], 'owner', $channel, 'Fix');
    }

    /** @param array{0: ?string, 1: int, 2: bool} $state */
    private function record(array $state): TimeEntryRecord
    {
        [$taskId, $seconds, $voided] = $state;
        $record                      = TimeEntryRecord::fromEntry(new TimeEntry($this->owner, $taskId, 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), $seconds, TimeEntrySource::Manual));

        return new TimeEntryRecord($record->entry, $record->note, $record->description, $record->billable, $record->metadata, $record->createdAt, $voided ? new DateTimeImmutable('-30 minutes') : null);
    }
}
