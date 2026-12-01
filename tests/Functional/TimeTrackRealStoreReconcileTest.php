<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\ImportedTimeAggregatorListener;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeEntryChangesTotalListener;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackEntryStateReader;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\EventListener\TimeSpentAggregatorListener;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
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
use Nowo\TimeTrackBundle\Query\DoctrineTimeTrackQuery;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;
use Nowo\TimeTrackBundle\Repository\DoctrineOrmTimeEntryRepository;
use ReflectionClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function class_exists;
use function dirname;

/**
 * Since 3.9.2 (audit ZFT-v-I4): the reconcile path read through TimeTrack's **real** Doctrine store — its
 * `TimeEntryQueryInterface::find()` ({@see DoctrineTimeTrackQuery}) and its store's `findById()`
 * ({@see DoctrineOrmTimeEntryRepository}) on TimeTrack's own entity manager over the same connection, as a host wires
 * them — instead of a scripted reader. TimeTrack's rows are written by its entity (or by one statement, as its bulk
 * services do) and committed before the listeners run, as TimeTrack dispatches after its commit. Covers a creation, a
 * correction, a void and an unvoid, a removal (gone) next to an ownerless entry (hidden by `find()`, kept), an entry
 * written before the ledger's epoch (`created_at` against the epoch) and an "Updated" import handled before its
 * "Created" import (audit ZFT-v2-L1). Runs on every database.
 */
final class TimeTrackRealStoreReconcileTest extends FunctionalTestCase
{
    private EntityManagerInterface $timeTrack;

    private AppUser $person;

    protected function setUp(): void
    {
        if (!class_exists(TimeEntryVoidedEvent::class)) {
            self::markTestSkipped('nowo-tech/time-track-bundle >= 2.5 is not installed.');
        }
        parent::setUp();
        // TimeTrack's entity manager on the same connection, its user relation resolved to the host's user class.
        $config = clone $this->em->getConfiguration();
        $config->setMetadataDriverImpl(new AttributeDriver([dirname((string) (new ReflectionClass(TimeEntry::class))->getFileName()), __DIR__ . '/App/Entity']));
        $config->setMetadataCache(new ArrayAdapter());
        $resolve = new ResolveTargetEntityListener();
        $resolve->addResolveTargetEntity(User::class, AppUser::class, []);
        $events = new EventManager();
        $events->addEventSubscriber($resolve);
        $this->timeTrack = new EntityManager($this->em->getConnection(), $config, $events);
        (new SchemaTool($this->timeTrack))->createSchema([$this->timeTrack->getClassMetadata(TimeEntry::class)]);
        $person = $this->timeTrack->find(AppUser::class, $this->owner->getId());
        self::assertInstanceOf(AppUser::class, $person);
        $this->person = $person;
    }

    /** Created, corrected (moved and longer), voided, unvoided: each step ends at what TimeTrack's rows hold. */
    public function testCreateCorrectVoidAndUnvoidFollowTheRows(): void
    {
        $board = $this->board();
        $one   = $this->task($board, 'One');
        $two   = $this->task($board, 'Two');
        $timer = $this->write($one->getId(), 600);
        $this->timers()->__invoke(new TimerStopEvent($this->owner, $timer));
        $manual = $this->write($one->getId(), 120);
        $this->timers()->onTimeEntryCreated(new TimeEntryCreatedEvent($manual, 'manual'));
        self::assertSame([720, 0], [$this->total($one), $this->total($two)]);

        // Corrected in TimeTrack: moved to "Two", 900 seconds.
        $before = TimeEntryRecord::fromEntry($timer);
        $this->timeTrack->getConnection()->executeStatement('UPDATE time_track_entries SET task_id = ?, duration_seconds = ? WHERE id = ?', [$two->getId(), 900, $timer->getId()]);
        $this->timeTrack->refresh($timer);
        $this->changes()->onCorrected(new TimeEntryCorrectedEvent($timer->getId(), 'owner', $before, TimeEntryRecord::fromEntry($timer), ['task_id', 'duration_seconds'], new DateTimeImmutable(), [], 'owner', 'web', 'Fix'));
        self::assertSame([120, 900], [$this->total($one), $this->total($two)]);

        // Voided, then unvoided; a stale void replayed after the unvoid moves nothing.
        $timer->void(new DateTimeImmutable(), 'owner', 'Wrong');
        $this->timeTrack->flush();
        $this->changes()->onVoided($this->voided($timer));
        self::assertSame([120, 0], [$this->total($one), $this->total($two)]);
        $timer->unvoid();
        $this->timeTrack->flush();
        $this->changes()->onUnvoided($this->unvoided($timer));
        $this->changes()->onVoided($this->voided($timer));
        self::assertSame([120, 900], [$this->total($one), $this->total($two)]);
    }

    /**
     * A removal prunes the ledger row of an entry gone from TimeTrack's table; an ownerless entry (`find()` hides it,
     * `findById()` sees it) keeps its row, so its later mapping and re-import count it once.
     */
    public function testARemovedEntryIsGoneAndAnOwnerlessEntryIsKept(): void
    {
        $task      = $this->task($this->board(), 'Imports');
        $ownerless = $this->write($task->getId(), 600, TimeEntrySource::Import, ownerless: true);
        $removed   = $this->write($task->getId(), 100, TimeEntrySource::Import);
        $reader    = $this->reader();
        self::assertNull($reader->current($ownerless->getId()), 'the read port hides an ownerless entry');
        self::assertFalse($reader->gone($ownerless->getId()));
        $this->imports()->onImported(new TimeEntryImportedEvent($ownerless, ImportedTimeEntryOutcome::Created, 0));
        $this->imports()->onImported(new TimeEntryImportedEvent($removed, ImportedTimeEntryOutcome::Created, 0));
        self::assertSame(700, $this->total($task));

        // TimeTrack deletes the second one, commits, then dispatches the removal.
        $removedId = $removed->getId();
        $this->timeTrack->remove($removed);
        $this->timeTrack->flush();
        self::assertTrue($reader->gone($removedId));
        $this->imports()->onRemoved(new TimeEntriesRemovedEvent('csv', 'all', new ImportedTimeEntryRemoval(1, [$task->getId() => 100])));
        self::assertSame([600, 1, 0], [$this->total($task), $this->rows($ownerless->getId()), $this->rows($removedId)]);

        // The person is mapped (one statement, as TimeTrack's owner mapping) and the entry re-imported unchanged.
        $this->timeTrack->getConnection()->executeStatement('UPDATE time_track_entries SET user_id = ? WHERE id = ?', [$this->owner->getId(), $ownerless->getId()]);
        self::assertNotNull($reader->current($ownerless->getId()));
        $this->imports()->onImported(new TimeEntryImportedEvent($ownerless, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(600, $this->total($task));
    }

    /**
     * Out of order: a void handled before the creation event of an entry written after the epoch takes off nothing; an
     * entry written before the epoch (TaskBoard <= 3.8 counted it) is taken from its event's "before" (`created_at` read
     * back from TimeTrack's column); an "Updated" import handled before its "Created" import ends at TimeTrack's 900.
     */
    public function testOutOfOrderEventsEndAtTheRows(): void
    {
        $task = $this->task($this->board(), 'Order');
        $this->setTotal($task, 1500);
        $legacy = $this->write($task->getId(), 600, created: new DateTimeImmutable('-2 days'));
        // The ledger's epoch is written on first use: now.
        $this->totals()->follow('warm-up', null, 0);

        $legacy->void(new DateTimeImmutable(), 'owner', 'Wrong');
        $this->timeTrack->flush();
        $this->changes()->onVoided($this->voided($legacy));
        self::assertSame(900, $this->total($task), 'the legacy entry counted 600 before');

        $late = $this->write($task->getId(), 300, created: new DateTimeImmutable('+1 minute'));
        $late->void(new DateTimeImmutable('+1 minute'), 'owner', 'Discarded');
        $this->timeTrack->flush();
        $this->changes()->onVoided($this->voided($late));
        $this->timers()->onTimeEntryCreated(new TimeEntryCreatedEvent($late, 'manual'));
        self::assertSame(900, $this->total($task), 'never counted, never taken off');

        // Imported at 600 after the epoch, re-imported at 900; the "Updated" import is handled first (audit ZFT-v2-L1).
        $imported = $this->write($task->getId(), 900, TimeEntrySource::Import, created: new DateTimeImmutable('+1 minute'));
        $this->imports()->onImported(new TimeEntryImportedEvent($imported, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        $this->imports()->onImported(new TimeEntryImportedEvent($imported, ImportedTimeEntryOutcome::Created, 0));
        $this->imports()->onImported(new TimeEntryImportedEvent($imported, ImportedTimeEntryOutcome::Updated, 600, $task->getId()));
        self::assertSame(1800, $this->total($task));
    }

    private function write(string $taskId, int $seconds, TimeEntrySource $source = TimeEntrySource::Manual, bool $ownerless = false, ?DateTimeImmutable $created = null): TimeEntry
    {
        $entry = new TimeEntry($ownerless ? null : $this->person, $taskId, 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), $seconds, $source, null, $created);
        $this->timeTrack->persist($entry);
        $this->timeTrack->flush();

        return $entry;
    }

    private function reader(): TimeTrackEntryStateReader
    {
        return new TimeTrackEntryStateReader(new DoctrineTimeTrackQuery($this->timeTrack), new DoctrineOrmTimeEntryRepository($this->timeTrack));
    }

    private function totals(): TaskTimeTrackTotals
    {
        return new TaskTimeTrackTotals($this->em, null, $this->reader());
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

    private function voided(TimeEntry $entry): TimeEntryVoidedEvent
    {
        return new TimeEntryVoidedEvent($entry->getId(), 'owner', 'owner', ['voided' => ['from' => false, 'to' => true]], 'web', 'Wrong', null, new DateTimeImmutable(), $entry->getStartedAt(), $entry->getEndedAt(), $entry->getDurationSeconds(), $entry->getTaskId());
    }

    private function unvoided(TimeEntry $entry): TimeEntryUnvoidedEvent
    {
        return new TimeEntryUnvoidedEvent($entry->getId(), 'owner', 'owner', ['voided' => ['from' => true, 'to' => false]], 'web', 'Right', null, new DateTimeImmutable(), $entry->getStartedAt(), $entry->getEndedAt(), $entry->getDurationSeconds(), $entry->getTaskId());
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
}
