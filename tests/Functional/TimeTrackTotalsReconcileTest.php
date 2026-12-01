<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\ImportedTimeAggregatorListener;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TaskBoardRecomputeTimeTrackTotalsCommand;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeEntryChangesTotalListener;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\EventListener\TimeSpentAggregatorListener;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TaskBoardBundle\Service\TimeTrackEntryState;
use Nowo\TaskBoardBundle\Service\TimeTrackLedgerTasksChanged;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedSqlFault;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeTrackEntryStates;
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
use Nowo\TimeTrackBundle\Import\ImportedTimeEntryOutcome;
use Nowo\TimeTrackBundle\Import\ImportedTimeEntryRemoval;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;
use Nowo\TimeTrackBundle\Repository\TaskEffortRepositoryInterface;
use Nowo\TransactionContract\TransientStorageFailure;
use Symfony\Component\Console\Tester\CommandTester;

use function array_flip;
use function array_intersect_key;
use function array_values;
use function class_exists;

/**
 * Since 3.9.1 (audit ZFT-L1/L2/I2): with TimeTrack's current state at hand, every event reconciles one entry — the
 * auditor's out-of-order probes as tests. Each case ends at what "TimeTrack" holds, whatever order the events arrive in:
 * a void and an unvoid of the same second handled the other way round (P1), a void handled before the entry's creation
 * event (P2), a correction racing a void, replays. Runs on every database (the race variants: TimeRaceTest).
 */
final class TimeTrackTotalsReconcileTest extends FunctionalTestCase
{
    private const AT = '2026-11-29 10:00:00';

    private ScriptedTimeTrackEntryStates $states;

    protected function setUp(): void
    {
        if (!class_exists(TimeEntryVoidedEvent::class)) {
            self::markTestSkipped('nowo-tech/time-track-bundle >= 2.5 is not installed.');
        }
        parent::setUp();
        ScriptedSqlFault::reset();
        $this->states = new ScriptedTimeTrackEntryStates();
    }

    protected function tearDown(): void
    {
        ScriptedSqlFault::reset();
        parent::tearDown();
    }

    /** P1: a void and an unvoid of the same second, handled in reverse order, leave the entry counted. */
    public function testAVoidAndAnUnvoidOfTheSameSecondHandledInReverseOrderLeaveTheEntryCounted(): void
    {
        $task  = $this->task($this->board(), 'P1');
        $entry = $this->entry($task->getId(), 600);
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, false));
        $this->timers()->__invoke(new TimerStopEvent($this->owner, $entry));
        self::assertSame(600, $this->total($task));

        // TimeTrack voided then unvoided it within one second; both are committed when the listeners run, in reverse.
        $this->changes()->onUnvoided($this->unvoided($entry, $task->getId(), 600, '+0 seconds'));
        $this->changes()->onVoided($this->voided($entry, $task->getId(), 600, '+0 seconds'));
        self::assertSame(600, $this->total($task), '3.9.0 left 0 here for good');

        // Handled while the void was the last change, then the unvoid: each sees what TimeTrack holds then.
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, true));
        $this->changes()->onVoided($this->voided($entry, $task->getId(), 600, '+1 second'));
        self::assertSame(0, $this->total($task));
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, false));
        $this->changes()->onUnvoided($this->unvoided($entry, $task->getId(), 600, '+1 second'));
        self::assertSame(600, $this->total($task));
        // A stale void replayed later moves nothing: the entry counts in TimeTrack.
        $this->changes()->onVoided($this->voided($entry, $task->getId(), 600, '+1 second'));
        self::assertSame(600, $this->total($task));
    }

    /** P2: a void handled before the entry's TIMER_STOP or creation event never takes off time that was not counted. */
    public function testAVoidHandledBeforeTheCreationEventCountsNothing(): void
    {
        $task = $this->task($this->board(), 'P2');
        $this->setTotal($task, 400);
        $this->totals()->follow('warm-up', null, 0);
        $timer  = $this->entry($task->getId(), 1000);
        $manual = $this->entry($task->getId(), 300);
        // Both written after the ledger's epoch, voided at once (the desktop discard flow), creation events late.
        $this->states->set($timer->getId(), $this->state($task->getId(), 1000, true, '+1 minute'));
        $this->states->set($manual->getId(), $this->state($task->getId(), 300, true, '+1 minute'));

        $this->changes()->onVoided($this->voided($timer, $task->getId(), 1000, '+1 minute'));
        $this->changes()->onVoided($this->voided($manual, $task->getId(), 300, '+1 minute'));
        self::assertSame(400, $this->total($task), '3.9.0 left 0 (400 - 1000 - 300, clamped)');
        $this->timers()->__invoke(new TimerStopEvent($this->owner, $timer));
        $this->timers()->onTimeEntryCreated(new TimeEntryCreatedEvent($manual, 'manual'));
        self::assertSame(400, $this->total($task));

        // Unvoided later: both count.
        $this->states->set($timer->getId(), $this->state($task->getId(), 1000, false, '+1 minute'));
        $this->changes()->onUnvoided($this->unvoided($timer, $task->getId(), 1000, '+2 minutes'));
        self::assertSame(1400, $this->total($task));

        // Before its creation event, an unvoided entry counts once, and its creation adds nothing more.
        $late = $this->entry($task->getId(), 50);
        $this->states->set($late->getId(), $this->state($task->getId(), 50, false, '+1 minute'));
        $this->changes()->onUnvoided($this->unvoided($late, $task->getId(), 50, '+3 minutes'));
        $this->timers()->onTimeEntryCreated(new TimeEntryCreatedEvent($late, 'manual'));
        self::assertSame(1450, $this->total($task));
    }

    /** A correction racing a void: whichever is handled first, the entry ends counted nowhere (voided on its new task). */
    public function testACorrectionRacingAVoidEndsAtTimeTracksState(): void
    {
        $board = $this->board();
        $from  = $this->task($board, 'From');
        $to    = $this->task($board, 'To');
        $this->setTotal($to, 200);
        $entry = $this->entry($from->getId(), 600);
        $this->states->set($entry->getId(), $this->state($from->getId(), 600, false));
        $this->timers()->onTimeEntryCreated(new TimeEntryCreatedEvent($entry, 'manual'));
        self::assertSame([600, 200], [$this->total($from), $this->total($to)]);

        // TimeTrack: voided on "From", then corrected to "To", 900 seconds (a correction keeps the void).
        $this->states->set($entry->getId(), $this->state($to->getId(), 900, true));
        $this->changes()->onVoided($this->voided($entry, $from->getId(), 600, '+1 minute'));
        self::assertSame([0, 200], [$this->total($from), $this->total($to)]);
        $this->changes()->onCorrected($this->corrected($entry, [$from->getId(), 600, true], [$to->getId(), 900, true], '+2 minutes'));
        self::assertSame([0, 200], [$this->total($from), $this->total($to)]);

        // The other way round on a second entry: correction first, then the void (TimeTrack: corrected, then voided).
        $second = $this->entry($from->getId(), 300);
        $this->states->set($second->getId(), $this->state($from->getId(), 300, false));
        $this->timers()->onTimeEntryCreated(new TimeEntryCreatedEvent($second, 'manual'));
        $this->states->set($second->getId(), $this->state($to->getId(), 120, true));
        $this->changes()->onCorrected($this->corrected($second, [$from->getId(), 300, false], [$to->getId(), 120, false], '+3 minutes'));
        $this->changes()->onVoided($this->voided($second, $to->getId(), 120, '+4 minutes'));
        self::assertSame([0, 200], [$this->total($from), $this->total($to)]);

        // Unvoided: it counts on its current task only.
        $this->states->set($entry->getId(), $this->state($to->getId(), 900, false));
        $this->changes()->onUnvoided($this->unvoided($entry, $to->getId(), 900, '+5 minutes'));
        self::assertSame([0, 1100], [$this->total($from), $this->total($to)]);
    }

    /** Replays: every event of an entry delivered again, in any order, moves nothing more. */
    public function testReplaysInAnyOrderMoveNothingMore(): void
    {
        $board = $this->board();
        $one   = $this->task($board, 'One');
        $two   = $this->task($board, 'Two');
        $entry = $this->entry($one->getId(), 600);
        $this->states->set($entry->getId(), $this->state($two->getId(), 900, false));
        $events = [
            fn () => $this->timers()->__invoke(new TimerStopEvent($this->owner, $entry)),
            fn () => $this->changes()->onVoided($this->voided($entry, $one->getId(), 600, '+1 minute')),
            fn () => $this->changes()->onUnvoided($this->unvoided($entry, $one->getId(), 600, '+2 minutes')),
            fn () => $this->changes()->onCorrected($this->corrected($entry, [$one->getId(), 600, false], [$two->getId(), 900, false], '+3 minutes')),
        ];
        foreach ([[0, 1, 2, 3], [3, 2, 1, 0], [1, 3, 0, 2], [2, 0, 3, 1]] as $order) {
            foreach ($order as $index) {
                $events[$index]();
            }
            self::assertSame([0, 900], [$this->total($one), $this->total($two)]);
        }
    }

    /** The task TimeTrack names changes between the unlocked read and the locks: the unit is run again with it locked. */
    public function testATaskChangedBeforeTheLocksIsLockedOnTheNextRun(): void
    {
        $board = $this->board();
        $one   = $this->task($board, 'One');
        $two   = $this->task($board, 'Two');
        $entry = $this->entry($one->getId(), 600);
        $this->states->set($entry->getId(), $this->state($one->getId(), 600, false));
        $this->timers()->__invoke(new TimerStopEvent($this->owner, $entry));
        // Unlocked read: still "One"; under the locks: corrected to "Two" meanwhile.
        $this->states->set($entry->getId(), $this->state($one->getId(), 600, false), $this->state($two->getId(), 600, false));

        self::assertTrue($this->totals()->follow($entry->getId(), $one->getId(), 600, $one->getId(), 600, new DateTimeImmutable(self::AT)));
        self::assertSame([0, 600], [$this->total($one), $this->total($two)]);

        // It keeps changing: after three runs the change is transient (nothing written).
        $this->states->set($entry->getId(), $this->state('t-1', 1, false), $this->state('t-2', 1, false), $this->state('t-3', 1, false), $this->state('t-4', 1, false), $this->state('t-5', 1, false));
        try {
            $this->totals()->follow($entry->getId(), $two->getId(), 600);
            self::fail('A task that keeps changing is a transient failure.');
        } catch (TransientStorageFailure $failure) {
            self::assertInstanceOf(TimeTrackLedgerTasksChanged::class, $failure->getPrevious());
            self::assertSame(['t-4'], $failure->getPrevious()->taskIds);
        }
        self::assertSame([0, 600], [$this->total($one), $this->total($two)]);
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel());
    }

    /** An entry written before the epoch (counted by TaskBoard <= 3.8) is taken from its event's "before". */
    public function testAnEntryWrittenBeforeTheEpochFollowsItsEventsBefore(): void
    {
        $task = $this->task($this->board(), 'Legacy');
        $this->setTotal($task, 1500);
        $legacy = $this->entry($task->getId(), 600);
        $this->states->set($legacy->getId(), $this->state($task->getId(), 600, true, '-2 days'));

        $this->changes()->onVoided($this->voided($legacy, $task->getId(), 600, '+1 minute'));
        self::assertSame(900, $this->total($task));
        $this->changes()->onVoided($this->voided($legacy, $task->getId(), 600, '+1 minute'));
        self::assertSame(900, $this->total($task));
        // The epoch was written on first use and is kept.
        $epoch = $this->em->getConnection()->fetchOne('SELECT applied_at FROM task_board_time_track_counts WHERE entry_id = ?', [TaskTimeTrackTotals::EPOCH_ENTRY]);
        self::assertIsString($epoch);
        $this->totals()->follow($legacy->getId(), $task->getId(), 0);
        self::assertSame($epoch, $this->em->getConnection()->fetchOne('SELECT applied_at FROM task_board_time_track_counts WHERE entry_id = ?', [TaskTimeTrackTotals::EPOCH_ENTRY]));
    }

    /** Another process wrote the epoch first: its insert fails on the unique key and theirs is kept. */
    public function testAnEpochWrittenConcurrentlyIsKept(): void
    {
        if (!$this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Simulated on SQLite.');
        }
        $task  = $this->task($this->board(), 'Epoch');
        $entry = $this->entry($task->getId(), 600);
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, false));
        ScriptedSqlFault::failNext('INSERT INTO task_board_time_track_counts', MoveLockFailureTest::driverException('UNIQUE constraint failed: task_board_time_track_counts.entry_id', '23000', 19));

        self::assertTrue($this->totals()->follow($entry->getId(), $task->getId(), 600, newEntry: true));
        self::assertSame(600, $this->total($task));
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel());
    }

    /** Audit ZFT-I2: no ledger row for an entry that never counted on a TaskBoard task; removed entries' rows are pruned. */
    public function testRowsOnlyForTaskBoardTasksAndRemovedEntriesArePruned(): void
    {
        $task    = $this->task($this->board(), 'Imports');
        $foreign = $this->entry('PROJ-42', 600);
        $this->states->set($foreign->getId(), $this->state('PROJ-42', 600, false));
        self::assertFalse($this->totals()->follow($foreign->getId(), 'PROJ-42', 600, newEntry: true));
        self::assertSame(0, $this->rows($foreign->getId()));

        $kept    = $this->entry($task->getId(), 400);
        $removed = $this->entry($task->getId(), 150);
        foreach ([$kept, $removed] as $imported) {
            $this->states->set($imported->getId(), $this->state($imported->getTaskId(), $imported->getDurationSeconds(), false));
            $this->imports()->onImported(new TimeEntryImportedEvent($imported, ImportedTimeEntryOutcome::Created, 0));
        }
        self::assertSame(550, $this->total($task));

        // TimeTrack deleted one of them: the sums go, then its ledger row (the other entry's stays).
        $this->states->remove($removed->getId());
        $this->imports()->onRemoved(new TimeEntriesRemovedEvent('csv', 'all', new ImportedTimeEntryRemoval(1, [$task->getId() => 150])));
        self::assertSame(400, $this->total($task));
        self::assertSame([1, 0], [$this->rows($kept->getId()), $this->rows($removed->getId())]);
        // A refused removal carries no task; without a read port nothing is pruned.
        $this->imports()->onRemoved(new TimeEntriesRemovedEvent('csv', 'all', new ImportedTimeEntryRemoval(0, [])));
        self::assertSame(0, $this->totals()->prune(['']));
        $this->states->set($kept->getId(), null);
        self::assertSame(0, (new TaskTimeTrackTotals($this->em, null, new ScriptedTimeTrackEntryStates(false)))->prune([$task->getId()]));
        self::assertSame(1, $this->rows($kept->getId()));
    }

    /**
     * Audit ZFT-v-L1 (probe V4): an ownerless imported entry, hidden by the read port, keeps its ledger row through a
     * removal on its task; once its person is mapped, the next re-import counts it once — also when its row was lost.
     */
    public function testAnOwnerlessImportedEntryIsNeverCountedTwice(): void
    {
        $task      = $this->task($this->board(), 'Ownerless');
        $ownerless = $this->entry($task->getId(), 600);
        $other     = $this->entry($task->getId(), 100);
        // Ownerless: the read port does not return it (the event's values apply).
        $this->states->set($ownerless->getId(), null);
        $this->states->set($other->getId(), $this->state($task->getId(), 100, false, '+1 minute'));
        $this->imports()->onImported(new TimeEntryImportedEvent($ownerless, ImportedTimeEntryOutcome::Created, 0));
        $this->imports()->onImported(new TimeEntryImportedEvent($other, ImportedTimeEntryOutcome::Created, 0));
        self::assertSame(700, $this->total($task));

        // Another entry of the task is removed: only its row goes, the hidden entry's row stays.
        $this->states->remove($other->getId());
        $this->imports()->onRemoved(new TimeEntriesRemovedEvent('csv', 'all', new ImportedTimeEntryRemoval(1, [$task->getId() => 100])));
        self::assertSame([600, 1, 0], [$this->total($task), $this->rows($ownerless->getId()), $this->rows($other->getId())]);

        // The person is mapped (the entry is visible now, written after the epoch), then re-imported unchanged.
        $this->states->set($ownerless->getId(), $this->state($task->getId(), 600, false, '+1 minute'));
        $this->imports()->onImported(new TimeEntryImportedEvent($ownerless, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(600, $this->total($task));

        // An entry written before the epoch with no row (counted by TaskBoard <= 3.8): the import's "before" is
        // authoritative, 600, not 1200. (Since 3.9.2, audit ZFT-v2-L1, only before the epoch: see the next test.)
        $this->states->set($ownerless->getId(), $this->state($task->getId(), 600, false, '-1 hour'));
        $this->em->getConnection()->executeStatement('DELETE FROM task_board_time_track_counts WHERE entry_id = ?', [$ownerless->getId()]);
        $this->imports()->onImported(new TimeEntryImportedEvent($ownerless, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(600, $this->total($task));
    }

    /**
     * Audit ZFT-v2-L1 (probe V6): an entry imported after the epoch whose "Updated" import is handled before its
     * "Created" import ends at what TimeTrack holds (900), not at 900 - 600 = 300; replays move nothing more.
     */
    public function testAnUpdatedImportHandledBeforeItsCreatedImportCountsTimeTracksState(): void
    {
        $task  = $this->task($this->board(), 'V6');
        $entry = $this->entry($task->getId(), 900);
        $this->totals()->follow('warm-up', null, 0);
        // TimeTrack: imported at 600 after the epoch, then re-imported at 900; the listeners run the other way round.
        $this->states->set($entry->getId(), $this->state($task->getId(), 900, false, '+1 minute'));

        $this->imports()->onImported(new TimeEntryImportedEvent($entry, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(900, $this->total($task), '3.9.1 left 300 here (900 - the never counted 600)');
        $this->imports()->onImported(new TimeEntryImportedEvent($entry, ImportedTimeEntryOutcome::Created, 0));
        self::assertSame(900, $this->total($task));
        $this->imports()->onImported(new TimeEntryImportedEvent($entry, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(900, $this->total($task));

        // A creation with an authoritative "before" of an entry written before the epoch starts from that "before".
        $legacy = $this->entry($task->getId(), 300);
        $this->setTotal($task, 1100);
        $this->states->set($legacy->getId(), $this->state($task->getId(), 300, false, '-1 hour'));
        self::assertTrue($this->totals()->follow($legacy->getId(), $task->getId(), 300, $task->getId(), 200, newEntry: true, beforeIsKnown: true));
        self::assertSame(1200, $this->total($task));
    }

    /**
     * Audit ZFT-v3-L2: V6 on an entry the read port hides (ownerless): its import's entity says when TimeTrack wrote it,
     * so one written after the epoch counts nothing yet whatever its "Updated" import says; one written before it is
     * taken from that import's "before".
     */
    public function testAnUpdatedImportOfAHiddenEntryFollowsTheEpochRule(): void
    {
        $task = $this->task($this->board(), 'V6 ownerless');
        $this->totals()->follow('warm-up', null, 0);
        $late = new TimeEntry(null, $task->getId(), 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), 900, TimeEntrySource::Import, null, new DateTimeImmutable('+1 minute'));
        $this->states->set($late->getId(), null);

        $this->imports()->onImported(new TimeEntryImportedEvent($late, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(900, $this->total($task), '3.9.1 left 300 here');
        $this->imports()->onImported(new TimeEntryImportedEvent($late, ImportedTimeEntryOutcome::Created, 0));
        $this->imports()->onImported(new TimeEntryImportedEvent($late, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(900, $this->total($task));

        // Written before the epoch (counted at 600 by TaskBoard <= 3.8), re-imported at 900: +300.
        $legacy = new TimeEntry(null, $task->getId(), 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), 900, TimeEntrySource::Import, null, new DateTimeImmutable('-2 days'));
        $this->states->set($legacy->getId(), null);
        $this->setTotal($task, 1500);
        $this->imports()->onImported(new TimeEntryImportedEvent($legacy, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(1800, $this->total($task));
    }

    /**
     * Audit ZFT-v3-L1 (probe P3b): an entry written in the recompute's own second is counted by the sums and is before
     * the epoch the recompute writes (one second after now), so its next import moves nothing: 600, not 1200.
     */
    public function testAnEntryWrittenInTheRecomputesSecondIsNotCountedTwice(): void
    {
        $task  = $this->task($this->board(), 'P3b');
        $entry = $this->entry($task->getId(), 600);
        $this->totals()->follow('warm-up', null, 0);
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, false, '+0 seconds'));

        self::assertSame([$task->getId()], $this->totals()->recompute([$task->getId()], [$task->getId() => 600]));
        self::assertSame(600, $this->total($task));

        $this->imports()->onImported(new TimeEntryImportedEvent($entry, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(600, $this->total($task));
    }

    /** Audit ZFT-v-I1: the epoch's reserved id is never an entry. */
    public function testTheEpochIdIsNeverFollowed(): void
    {
        $task = $this->task($this->board(), 'Epoch id');
        $this->totals()->follow('warm-up', null, 0);
        $epoch = $this->em->getConnection()->fetchOne('SELECT applied_at FROM task_board_time_track_counts WHERE entry_id = ?', [TaskTimeTrackTotals::EPOCH_ENTRY]);

        self::assertFalse($this->totals()->follow(TaskTimeTrackTotals::EPOCH_ENTRY, $task->getId(), 600, occurredAt: new DateTimeImmutable('2030-01-01')));
        self::assertSame(0, $this->total($task));
        self::assertSame([$epoch, null], array_values((array) $this->em->getConnection()->fetchAssociative('SELECT applied_at, task_id FROM task_board_time_track_counts WHERE entry_id = ?', [TaskTimeTrackTotals::EPOCH_ENTRY])));
    }

    /** Audit ZFT-v-I2: inside a host's transaction a task changed before the locks is a transient failure at once. */
    public function testInsideAHostTransactionAChangedTaskIsNotRetried(): void
    {
        $board = $this->board();
        $one   = $this->task($board, 'One');
        $two   = $this->task($board, 'Two');
        $entry = $this->entry($one->getId(), 600);
        $this->states->set($entry->getId(), $this->state($one->getId(), 600, false));
        $this->timers()->__invoke(new TimerStopEvent($this->owner, $entry));
        $this->states->set($entry->getId(), $this->state($one->getId(), 600, false), $this->state($two->getId(), 600, false));
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->totals()->follow($entry->getId(), $one->getId(), 600);
            self::fail('A changed task inside a host transaction is transient.');
        } catch (TransientStorageFailure $failure) {
            self::assertInstanceOf(TimeTrackLedgerTasksChanged::class, $failure->getPrevious());
            self::assertSame(1, $connection->getTransactionNestingLevel(), 'the host transaction is still open');
        } finally {
            $connection->rollBack();
        }
        self::assertSame([600, 0], [$this->total($one), $this->total($two)]);
    }

    /** The recompute drops the ledger rows of the tasks it sets and moves the epoch, so the next change starts from there. */
    public function testTheRecomputeResetsTheLedgerOfItsTasks(): void
    {
        $task  = $this->task($this->board(), 'Recompute');
        $entry = $this->entry($task->getId(), 600);
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, false, '-1 hour'));
        $this->timers()->__invoke(new TimerStopEvent($this->owner, $entry));
        // A drift of 3.9.0 (the ledger says 0 while TimeTrack counts it), then the recompute.
        $this->em->getConnection()->executeStatement('UPDATE task_board_time_track_counts SET seconds = 0 WHERE entry_id = ?', [$entry->getId()]);
        $this->em->getConnection()->executeStatement('UPDATE task_board_time_track_counts SET applied_at = ? WHERE entry_id = ?', ['2020-01-01 00:00:00', TaskTimeTrackTotals::EPOCH_ENTRY]);
        $this->setTotal($task, 0);
        $effort = new class([$task->getId() => 600]) implements TaskEffortRepositoryInterface {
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
        self::assertSame(0, $command->execute([]));

        self::assertSame(600, $this->total($task));
        self::assertSame(0, $this->rows($entry->getId()), 'the stale row is gone');
        self::assertNotSame('2020-01-01 00:00:00', $this->em->getConnection()->fetchOne('SELECT applied_at FROM task_board_time_track_counts WHERE entry_id = ?', [TaskTimeTrackTotals::EPOCH_ENTRY]));
        // Its next change starts from its event's "before" (it was written before the new epoch): no double count.
        $this->states->set($entry->getId(), $this->state($task->getId(), 600, true, '-1 hour'));
        $this->changes()->onVoided($this->voided($entry, $task->getId(), 600, '+1 minute'));
        self::assertSame(0, $this->total($task));
    }

    /** The value read from TimeTrack: a voided entry counts 0, a negative duration never goes below 0. */
    public function testTheStateCountsNothingWhileVoided(): void
    {
        self::assertSame([0, 0, 60], [$this->state('t', 60, true)->countedSeconds(), $this->state('t', -5, false)->countedSeconds(), $this->state(null, 60, false)->countedSeconds()]);
    }

    private function totals(): TaskTimeTrackTotals
    {
        return new TaskTimeTrackTotals($this->em, null, $this->states);
    }

    private function changes(): TimeEntryChangesTotalListener
    {
        return new TimeEntryChangesTotalListener($this->totals());
    }

    private function timers(): TimeSpentAggregatorListener
    {
        return new TimeSpentAggregatorListener($this->totals());
    }

    private function imports(): ImportedTimeAggregatorListener
    {
        return new ImportedTimeAggregatorListener($this->totals());
    }

    private function state(?string $taskId, int $seconds, bool $voided, string $created = '-1 hour'): TimeTrackEntryState
    {
        $now = new DateTimeImmutable('@' . time());

        return new TimeTrackEntryState($taskId, $seconds, $voided, $now->modify($created)->setTimezone((new DateTimeImmutable())->getTimezone()));
    }

    private function setTotal(Task $task, int $seconds): void
    {
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET total_time_seconds = ? WHERE id = ?', [$seconds, $task->getId()]);
    }

    private function total(Task $task): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT total_time_seconds FROM task_board_tasks WHERE id = ?', [$task->getId()]);
    }

    private function rows(string $entryId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_time_track_counts WHERE entry_id = ?', [$entryId]);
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
    private function corrected(TimeEntry $entry, array $before, array $after, string $when): TimeEntryCorrectedEvent
    {
        return new TimeEntryCorrectedEvent($entry->getId(), 'owner', $this->record($before), $this->record($after), ['duration_seconds'], new DateTimeImmutable(self::AT . ' ' . $when), [], 'owner', 'web', 'Fix');
    }

    /** @param array{0: ?string, 1: int, 2: bool} $state */
    private function record(array $state): TimeEntryRecord
    {
        [$taskId, $seconds, $voided] = $state;
        $record                      = TimeEntryRecord::fromEntry(new TimeEntry($this->owner, $taskId, 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), $seconds, TimeEntrySource::Manual));

        return new TimeEntryRecord($record->entry, $record->note, $record->description, $record->billable, $record->metadata, $record->createdAt, $voided ? new DateTimeImmutable('-30 minutes') : null);
    }
}
