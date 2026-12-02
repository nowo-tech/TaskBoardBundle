<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Dto\EraseProgress;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashPurgedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashRestoreCheckEvent;
use Nowo\TaskBoardBundle\Exception\InvalidEraseCursorException;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\PersonalData\TaskBoardPersonalDataExporterInterface;
use Nowo\TaskBoardBundle\Repository\TaskBoardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedSqlFault;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Move\MoveLockFailureTest;
use Nowo\TaskBoardBundle\Trash\ConfiguredTaskBoardTrashRetention;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\ManagerTaskBoardTrashPurgePermission;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashPurgePermissionInterface;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashRetentionInterface;
use Nowo\TransactionContract\TransientStorageFailure;
use Psr\Clock\ClockInterface;
use RuntimeException;
use stdClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

use function array_filter;
use function array_map;
use function count;
use function sort;

/**
 * Since 3.15.0 (Beacon spec 274 block A): {@see TaskBoardTrash} — trash, restore, purge and the retention purge, with the
 * manage check first, provider-linked rows refused, one transaction each, tracked time kept on a purge, and the tenants
 * of `entries()` kept apart.
 */
final class TrashServiceTest extends FunctionalTestCase
{
    /** @var list<array{0: string, 1: object}> */
    private array $events = [];

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true]];
        parent::setUp();
        ScriptedSqlFault::reset();
        foreach ([TaskBoardEvents::TRASHED, TaskBoardEvents::RESTORE_CHECK, TaskBoardEvents::RESTORED, TaskBoardEvents::PURGED, TaskBoardEvents::TASK_ERASED, TaskBoardEvents::BOARD_DELETED, TaskBoardEvents::BOARD_EMPTIED] as $name) {
            $this->dispatcher()->addListener($name, function (object $event) use ($name): void {
                $this->events[] = [$name, $event];
            });
        }
    }

    protected function tearDown(): void
    {
        ScriptedSqlFault::reset();
        parent::tearDown();
    }

    public function testABoardGoesToTheTrashWithItsTasksAndComesBack(): void
    {
        $board  = $this->board('Launch', tenantKey: 'acme');
        $parent = $this->task($board, 'Parent');
        $child  = $this->task($board, 'Child', 1, $parent);
        $done   = $this->task($board, 'Archived');
        $done->archive();
        $this->em->flush();

        $entry = $this->trash()->trashBoard($board, $this->owner, 'api');
        self::assertSame(TaskBoardTrashEntry::KIND_BOARD, $entry->getKind());
        self::assertSame('Launch', $entry->getTitle());
        self::assertSame(3, $entry->getTaskCount());
        self::assertSame('acme', $entry->getTenantKey());
        self::assertSame($board->getId(), $entry->getBoardId());
        self::assertSame((string) $this->owner->getId(), $entry->getTrashedById());
        self::assertSame('api', $entry->getChannel());
        self::assertNull($entry->getRootTaskId());
        // The loaded copies follow the database, without a write of their own.
        self::assertTrue($board->isTrashed());
        self::assertSame($entry->getId(), $board->getTrashBatchId());
        self::assertTrue($child->isTrashed());
        self::assertSame($entry->getTrashedAt(), $child->getTrashedAt());
        $this->em->flush();

        $this->em->clear();
        self::assertNull($this->boards()->findById($board->getId()));
        self::assertNull($this->tasks()->findById($child->getId()));
        self::assertSame($board->getId(), $this->trash()->trashedBoard($board->getId())?->getId());
        self::assertSame($child->getId(), $this->trash()->trashedTask($child->getId())?->getId());
        self::assertNull($this->trash()->trashedBoard('missing'));
        self::assertNull($this->trash()->trashedTask(''));
        self::assertSame(3, $this->trash()->trashedBoard($board->getId())?->getTasks()->count());
        $trashed = $this->eventsOf(TaskBoardEvents::TRASHED);
        self::assertCount(1, $trashed);
        self::assertInstanceOf(TaskBoardTrashEvent::class, $trashed[0]);
        self::assertSame('api', $trashed[0]->channel);
        self::assertSame((string) $this->owner->getId(), $trashed[0]->getActorId());

        // Already in the trash.
        $again = $this->trash()->trashedBoard($board->getId());
        self::assertInstanceOf(TaskBoard::class, $again);
        $this->assertRefused(TaskBoardTrashException::ALREADY_TRASHED, fn (): TaskBoardTrashEntry => $this->trash()->trashBoard($again, $this->owner));

        $restored = $this->trash()->restore($entry->getId(), $this->owner, 'mcp');
        self::assertSame($entry->getId(), $restored->getId());
        self::assertNull($this->trash()->find($entry->getId()));
        $this->em->clear();
        $live = $this->boards()->findById($board->getId());
        self::assertInstanceOf(TaskBoard::class, $live);
        self::assertFalse($live->isTrashed());
        self::assertNull($live->getTrashBatchId());
        $archived = $this->tasks()->findById($done->getId());
        self::assertInstanceOf(Task::class, $archived);
        self::assertTrue($archived->isArchived(), 'archive and trash are independent');
        self::assertSame($parent->getId(), $this->tasks()->findById($child->getId())?->getParent()?->getId());
        self::assertCount(1, $this->eventsOf(TaskBoardEvents::RESTORE_CHECK));
        $restoredEvents = $this->eventsOf(TaskBoardEvents::RESTORED);
        self::assertCount(1, $restoredEvents);
        self::assertInstanceOf(TaskBoardTrashEvent::class, $restoredEvents[0]);
        self::assertSame('mcp', $restoredEvents[0]->channel);

        // A second restore finds nothing.
        $this->assertRefused(TaskBoardTrashException::NOT_FOUND, fn (): TaskBoardTrashEntry => $this->trash()->restore($entry->getId(), $this->owner));
    }

    public function testTasksGoWithTheirSubtasksAndComeBackWhereTheyCan(): void
    {
        $board   = $this->board('Ops');
        $parent  = $this->task($board, 'Parent', 1);
        $child   = $this->task($board, 'Child', 1, $parent);
        $grand   = $this->task($board, 'Grandchild', 2, $child);
        $sibling = $this->task($board, 'Sibling');

        // The grandchild first (a batch of its own), then the parent with the child.
        $first  = $this->trash()->trashTasks([$grand], $this->owner);
        $second = $this->trash()->trashTasks([$parent], $this->owner);
        self::assertSame(TaskBoardTrashEntry::KIND_TASK, $second->getKind());
        self::assertSame($parent->getId(), $second->getRootTaskId());
        self::assertSame('Parent', $second->getTitle());
        self::assertSame(2, $second->getTaskCount(), 'a subtask already in the trash stays in its own batch');
        self::assertFalse($sibling->isTrashed());

        // The column of the parent's batch is gone: the tasks land in the first column.
        $column = $board->getColumns()->get(1);
        self::assertNotNull($column);
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET column_id = NULL WHERE column_id = ?', [$column->getId()]);

        // The grandchild's parent is still in the trash: it comes back at the top level.
        $this->trash()->restore($first->getId(), $this->owner);
        $this->em->clear();
        $lifted = $this->tasks()->findById($grand->getId());
        self::assertInstanceOf(Task::class, $lifted);
        self::assertNull($lifted->getParent());
        self::assertSame('Done', $lifted->getColumn()?->getName(), 'its own column still exists');

        $this->trash()->restore($second->getId(), $this->owner);
        $this->em->clear();
        $back = $this->tasks()->findById($parent->getId());
        self::assertInstanceOf(Task::class, $back);
        self::assertSame('To do', $back->getColumn()?->getName());
        self::assertSame($parent->getId(), $this->tasks()->findById($child->getId())?->getParent()?->getId());
    }

    public function testTrashingTasksIsRefusedForMixedBoardsTrashedRowsAndRaces(): void
    {
        $board = $this->board('One');
        $other = $this->board('Two');
        $a     = $this->task($board, 'A');
        $b     = $this->task($other, 'B');

        try {
            $this->trash()->trashTasks([], $this->owner);
            self::fail('No task.');
        } catch (InvalidArgumentException) {
        }
        try {
            $this->trash()->trashTasks([$a, $b], $this->owner);
            self::fail('Two boards.');
        } catch (InvalidArgumentException) {
        }
        try {
            $this->trash()->trashTasks([$a], $this->owner, 'fax');
            self::fail('Unknown channel.');
        } catch (InvalidArgumentException) {
        }

        $this->trash()->trashTasks([$a], $this->owner);
        $this->assertRefused(TaskBoardTrashException::ALREADY_TRASHED, fn (): TaskBoardTrashEntry => $this->trash()->trashTasks([$a], $this->owner));

        // Another request trashed the task after it was loaded here: nothing is flagged, nothing stored.
        $c = $this->task($board, 'C');
        $this->em->getConnection()->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-01 10:00:00', trash_batch_id = 'x' WHERE id = ?", [$c->getId()]);
        $this->assertRefused(TaskBoardTrashException::ALREADY_TRASHED, fn (): TaskBoardTrashEntry => $this->trash()->trashTasks([$c], $this->owner));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_trash'));
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel());

        // A board in the trash: its tasks cannot go on their own.
        $d = $this->task($other, 'D');
        $this->trash()->trashBoard($other, $this->owner);
        $this->assertRefused(TaskBoardTrashException::ALREADY_TRASHED, fn (): TaskBoardTrashEntry => $this->trash()->trashTasks([$d], $this->owner));
        // A board another request trashed meanwhile.
        $third = $this->board('Three');
        $this->em->getConnection()->executeStatement("UPDATE task_board_boards SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$third->getId()]);
        $this->assertRefused(TaskBoardTrashException::ALREADY_TRASHED, fn (): TaskBoardTrashEntry => $this->trash()->trashBoard($third, $this->owner));
    }

    public function testEmptyBoardMovesEveryLiveTaskAndKeepsTheBoard(): void
    {
        $board = $this->board('Inbox');
        $this->task($board, 'One');
        $two = $this->task($board, 'Two');
        $this->trash()->trashTasks([$two], $this->owner);
        self::assertSame(1, $this->trash()->liveTaskCount($board));

        $entry = $this->trash()->trashBoardTasks($board, $this->owner);
        self::assertSame(TaskBoardTrashEntry::KIND_BOARD_TASKS, $entry->getKind());
        self::assertSame(1, $entry->getTaskCount());
        self::assertFalse($board->isTrashed());
        self::assertSame(0, $this->trash()->liveTaskCount($board));
        $this->assertRefused(TaskBoardTrashException::NOTHING, fn (): TaskBoardTrashEntry => $this->trash()->trashBoardTasks($board, $this->owner));

        // A task batch whose board went to the trash later waits for the board.
        $this->trash()->trashBoard($board, $this->owner);
        $this->assertRefused(TaskBoardTrashException::BOARD_TRASHED, fn (): TaskBoardTrashEntry => $this->trash()->restore($entry->getId(), $this->owner));
        self::assertSame(3, count($this->trash()->entries([''])));
    }

    public function testEveryMethodChecksTheManageDecisionFirst(): void
    {
        $board    = $this->board('Guarded');
        $task     = $this->task($board, 'Kept');
        $stranger = $this->user('stranger@example.com');
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($stranger): void {
            if ($event->getSubject() === $stranger) {
                $event->deny();
            }
        });

        foreach ([
            fn (): TaskBoardTrashEntry => $this->trash()->trashBoard($board, $stranger),
            fn (): TaskBoardTrashEntry => $this->trash()->trashBoardTasks($board, $stranger),
            fn (): TaskBoardTrashEntry => $this->trash()->trashTasks([$task], $stranger),
        ] as $call) {
            try {
                $call();
                self::fail('A stranger may not trash.');
            } catch (AccessDeniedException) {
            }
        }
        $entry = $this->trash()->trashTasks([$task], $this->owner);
        foreach ([
            fn (): TaskBoardTrashEntry => $this->trash()->restore($entry->getId(), $stranger),
            fn (): EraseProgress => $this->trash()->purge($entry->getId(), $stranger),
        ] as $call) {
            try {
                $call();
                self::fail('A stranger may not restore or purge.');
            } catch (AccessDeniedException) {
            }
        }
        self::assertFalse($this->trash()->canPurge($stranger, $entry));
        self::assertTrue($this->trash()->canPurge($this->owner, $entry));
        self::assertNotNull($this->trash()->find($entry->getId()));
        self::assertSame([], $this->eventsOf(TaskBoardEvents::RESTORE_CHECK));
    }

    public function testAHostRefusesARestoreAndThePurgePermissionNarrowsDeleteForGood(): void
    {
        $board = $this->board('Plan');
        $task  = $this->task($board, 'Over the limit');
        $entry = $this->trash()->trashTasks([$task], $this->owner);
        $this->dispatcher()->addListener(TaskBoardEvents::RESTORE_CHECK, static function (TaskBoardTrashRestoreCheckEvent $event): void {
            self::assertNotNull($event->getActorId());
            self::assertSame('web', $event->channel);
            self::assertFalse($event->isRefused());
            self::assertNull($event->getRefusal());
            $event->refuse('Your plan allows 10 tasks.');
            $event->refuse('Ignored.');
        });
        try {
            $this->trash()->restore($entry->getId(), $this->owner);
            self::fail('Refused by the host.');
        } catch (TaskBoardTrashException $refused) {
            self::assertSame(TaskBoardTrashException::REFUSED, $refused->reason);
            self::assertSame('Your plan allows 10 tasks.', $refused->refusal);
        }
        self::assertNotNull($this->trash()->find($entry->getId()));

        $never = new class implements TaskBoardTrashPurgePermissionInterface {
            public function canPurge(object $actor, TaskBoardTrashEntry $entry): bool
            {
                return false;
            }
        };
        $this->expectException(AccessDeniedException::class);
        $this->trash(purgePermission: $never)->purge($entry->getId(), $this->owner);
    }

    public function testPurgingATaskBatchKeepsTheTimeAndAnnouncesTheIdsSliceBySlice(): void
    {
        $board    = $this->board('Purge');
        $parent   = $this->task($board, 'Parent');
        $child    = $this->task($board, 'Child', 0, $parent);
        $live     = $this->task($board, 'Live');
        $entryIds = array_map(fn (Task $task): string => $this->timeLogger()->log($task, $this->owner, 15, new DateTimeImmutable('2026-11-30'))->getId(), [$parent, $child]);
        $document = new TaskDocument($child, 'Spec', 'Text', $this->owner);
        $this->em->persist($document);
        $this->em->flush();
        // A request of its own: nothing loaded but what the trash reads.
        $this->em->clear();
        $parent = $this->tasks()->findById($parent->getId()) ?? throw new RuntimeException('No parent.');
        $batch  = $this->trash()->trashTasks([$parent], $this->owner);
        // A subtask that went to the trash on its own later, under a task of this batch, is not erased with it.
        $foreign = $this->task($board, 'Foreign', 0, $parent);
        $own     = $this->trash()->trashTasks([$foreign], $this->owner);

        $trash    = $this->trash(new TrashSteppingClock());
        $progress = $trash->purge($batch->getId(), $this->owner, 1);
        self::assertFalse($progress->done);
        self::assertInstanceOf(EraseCursor::class, $progress->cursor);
        $ids = $progress->taskIds;
        while (!$progress->done) {
            $progress = $trash->purge($batch->getId(), $this->owner, 1, $progress->cursor);
            $ids      = [...$ids, ...$progress->taskIds];
        }
        sort($ids);
        $expected = [$parent->getId(), $child->getId()];
        sort($expected);
        self::assertSame($expected, $ids);
        self::assertNull($trash->find($batch->getId()));

        $purged = $this->eventsOf(TaskBoardEvents::PURGED);
        self::assertGreaterThanOrEqual(2, count($purged));
        $last = $purged[count($purged) - 1];
        self::assertInstanceOf(TaskBoardTrashPurgedEvent::class, $last);
        self::assertTrue($last->done);
        self::assertFalse($last->boardDeleted);
        self::assertSame('web', $last->channel);
        self::assertSame($board->getId(), $last->boardId);
        self::assertSame((string) $this->owner->getId(), $last->actorId);
        $documents = [];
        foreach ($purged as $event) {
            self::assertInstanceOf(TaskBoardTrashPurgedEvent::class, $event);
            $documents = [...$documents, ...$event->documentIds];
        }
        self::assertSame([$document->getId()], $documents);
        self::assertCount(2, $this->eventsOf(TaskBoardEvents::TASK_ERASED));
        self::assertSame([], $this->eventsOf(TaskBoardEvents::BOARD_EMPTIED), 'a batch is not the board');

        $this->em->clear();
        foreach ($entryIds as $id) {
            $time = $this->em->find(TaskTimeEntry::class, $id);
            self::assertInstanceOf(TaskTimeEntry::class, $time, 'tracked time is never deleted');
            self::assertTrue($time->isDetached());
            self::assertSame(15, $time->getMinutes());
        }
        self::assertInstanceOf(Task::class, $this->tasks()->findById($live->getId()));
        $lifted = $this->em->find(Task::class, $foreign->getId());
        self::assertInstanceOf(Task::class, $lifted);
        self::assertNull($lifted->getParent());
        self::assertNotNull($this->trash()->find($own->getId()));

        // A cursor of the purge resumes nothing else.
        $other = $this->trash()->trashTasks([$this->task($board, 'Again'), $this->task($board, 'And again')], $this->owner);
        $first = $trash->purge($other->getId(), $this->owner, 1);
        self::assertInstanceOf(EraseCursor::class, $first->cursor);
        $this->expectException(InvalidEraseCursorException::class);
        $this->eraser()->emptyBoard($board, $this->owner, 1, $first->cursor);
    }

    public function testPurgingABoardDeletesItAndEveryBatchOfIt(): void
    {
        $board = $this->board('Gone');
        $task  = $this->task($board, 'Task');
        $this->task($board, 'Other');
        $tasks = $this->trash()->trashTasks([$task], $this->owner);
        $whole = $this->trash()->trashBoard($board, $this->owner);

        $progress = $this->trash()->purge($whole->getId(), $this->owner);
        self::assertTrue($progress->done);
        self::assertSame(2, $progress->deleted);
        self::assertNull($this->em->find(TaskBoard::class, $board->getId()));
        self::assertNull($this->trash()->find($tasks->getId()));
        self::assertNull($this->trash()->find($whole->getId()));
        self::assertCount(1, $this->eventsOf(TaskBoardEvents::BOARD_DELETED));
        $purged = $this->eventsOf(TaskBoardEvents::PURGED);
        self::assertCount(1, $purged);
        self::assertInstanceOf(TaskBoardTrashPurgedEvent::class, $purged[0]);
        self::assertTrue($purged[0]->boardDeleted);
        $this->assertRefused(TaskBoardTrashException::NOT_FOUND, fn (): EraseProgress => $this->trash()->purge($whole->getId(), $this->owner));
    }

    public function testTheRetentionPurgeAsksEachTenantOnEveryRun(): void
    {
        $acme  = $this->board('Acme', tenantKey: 'acme');
        $beta  = $this->board('Beta', tenantKey: 'beta');
        $plain = $this->board('Plain');
        $a1    = $this->trash()->trashTasks([$this->task($acme, 'A1')], $this->owner);
        $a2    = $this->trash()->trashTasks([$this->task($acme, 'A2')], $this->owner);
        $b1    = $this->trash()->trashTasks([$this->task($beta, 'B1')], $this->owner);
        $p1    = $this->trash()->trashBoard($plain, $this->owner);
        $this->em->getConnection()->executeStatement("UPDATE task_board_trash SET trashed_at = '2026-11-01 10:00:00'");

        $retention = new class implements TaskBoardTrashRetentionInterface {
            /** @var list<string> */
            public array $asked = [];

            public function retentionDays(string $tenantKey): int
            {
                $this->asked[] = $tenantKey;

                return match ($tenantKey) {
                    'acme'  => 7,
                    'beta'  => 365,
                    default => 0, // clamped to 1
                };
            }
        };
        $now = new DateTimeImmutable('2026-12-02 10:00:00');
        self::assertSame(['batches' => 3, 'tasks' => 2], $this->trash(retention: $retention)->purgeExpired($now, 10, true));
        self::assertSame(['', 'acme', 'beta'], $retention->asked);
        self::assertNotNull($this->trash()->find($a1->getId()), 'a dry run deletes nothing');

        self::assertSame(['batches' => 1, 'tasks' => 0], $this->trash(retention: $retention)->purgeExpired($now, 1));
        self::assertNull($this->trash()->find($p1->getId()));
        self::assertSame(['batches' => 2, 'tasks' => 2], $this->trash(retention: $retention)->purgeExpired($now, 50));
        self::assertNull($this->trash()->find($a1->getId()));
        self::assertNull($this->trash()->find($a2->getId()));
        self::assertNotNull($this->trash()->find($b1->getId()));
        self::assertSame(['batches' => 0, 'tasks' => 0], $this->trash(retention: $retention)->purgeExpired($now, 0));
        $retentionPurges = array_map(static fn (object $event): string => $event instanceof TaskBoardTrashPurgedEvent ? $event->channel : '', $this->eventsOf(TaskBoardEvents::PURGED));
        self::assertContains(TaskBoardTrash::CHANNEL_RETENTION, $retentionPurges);
        self::assertSame(30, (new ConfiguredTaskBoardTrashRetention())->retentionDays('any'));
        self::assertSame(3650, $this->trash(retention: new ConfiguredTaskBoardTrashRetention(9999))->retentionDays(null));
    }

    public function testEntriesKeepTenantsApartAndForgetTheActor(): void
    {
        $acme  = $this->trash()->trashTasks([$this->task($this->board('Acme', tenantKey: 'acme'), 'A')], $this->owner);
        $beta  = $this->trash()->trashTasks([$this->task($this->board('Beta', tenantKey: 'beta'), 'B')], $this->owner);
        $plain = $this->trash()->trashTasks([$this->task($this->board('Plain'), 'P')], $this->owner);

        self::assertSame([$acme->getId()], $this->ids($this->trash()->entries(['acme'])));
        self::assertSame([$plain->getId()], $this->ids($this->trash()->entries([''])));
        self::assertSame([], $this->trash()->entries([]));
        self::assertSame([], $this->trash()->entries(["acme\0"]));
        self::assertCount(2, $this->trash()->entries(['acme', 'beta']));
        self::assertCount(1, $this->trash()->entries(['acme', 'beta'], 1, 1));
        self::assertNull($this->trash()->find(''));
        self::assertNull($this->trash()->find('unknown'));
        self::assertSame($beta->getId(), $this->trash()->find($beta->getId())?->getId());
        $board = $this->trash()->find($acme->getId())?->getBoard();
        self::assertInstanceOf(TaskBoard::class, $board);
        self::assertNull($this->trash()->entryOf($board));

        self::assertSame(3, $this->trash()->forgetActor($this->owner));
        self::assertSame(0, $this->trash()->forgetActor(new stdClass()));
        $this->em->clear();
        self::assertNull($this->trash()->find($acme->getId())?->getTrashedById());
    }

    public function testEntryOfFindsTheBatchOfATaskOnATrashedBoard(): void
    {
        $board = $this->board('Whole');
        $task  = $this->task($board, 'Inside');
        $entry = $this->trash()->trashBoard($board, $this->owner);
        self::assertSame($entry->getId(), $this->trash()->entryOf($task)?->getId());
        // A task trashed on its own, then the board: the task's own batch.
        $other = $this->board('Twice');
        $own   = $this->task($other, 'Own');
        $first = $this->trash()->trashTasks([$own], $this->owner);
        $this->trash()->trashBoard($other, $this->owner);
        self::assertSame($first->getId(), $this->trash()->entryOf($own)?->getId());
        // A batch purged meanwhile: the board's batch.
        $this->em->getConnection()->executeStatement('DELETE FROM task_board_trash WHERE id = ?', [$first->getId()]);
        $this->em->clear();
        self::assertNotSame($first->getId(), $this->trash()->entryOf($own)?->getId());
        self::assertNotNull($this->trash()->entryOf($own));
    }

    public function testALockConflictIsATransientFailureAndAnyOtherFailureIsRethrown(): void
    {
        if (!$this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Simulated on SQLite (its converter turns "database is locked" into a lock wait timeout).');
        }
        $board = $this->board('Busy');
        $task  = $this->task($board, 'Busy task');
        $other = $this->task($this->board('Other'), 'Other task');
        ScriptedSqlFault::failNext('INSERT INTO task_board_trash', MoveLockFailureTest::driverException('database is locked', 'HY000', 5));
        try {
            $this->trash()->trashTasks([$task], $this->owner);
            self::fail('A lock conflict.');
        } catch (TransientStorageFailure) {
        }
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE trashed_at IS NOT NULL'), 'rolled back');

        ScriptedSqlFault::failNext('INSERT INTO task_board_trash', new RuntimeException('disk full'));
        $this->expectExceptionMessage('disk full');
        // The manager was reset after the failed flush: the task is read again, as the next request would.
        $this->trash()->trashTasks([$this->tasks()->findById($other->getId()) ?? throw new RuntimeException('No task.')], $this->owner);
    }

    public function testThePersonalDataExportMarksTrashedRowsAndListsTheBatches(): void
    {
        $board = $this->board('Mine');
        $task  = $this->task($board, 'Mine too');
        $this->task($board, 'Live');
        $entry    = $this->trash()->trashTasks([$task], $this->owner);
        $exporter = self::getContainer()->get(TaskBoardPersonalDataExporterInterface::class);
        self::assertInstanceOf(TaskBoardPersonalDataExporterInterface::class, $exporter);
        $this->em->clear();
        $export = $exporter->export($this->owner);
        self::assertNull($export['boards'][0]['trashed_at']);
        $trashed = array_filter($export['tasks_created'], static fn (array $row): bool => $row['trashed_at'] !== null);
        self::assertCount(1, $trashed);
        self::assertCount(1, $export['trash']);
        self::assertSame($entry->getId(), $export['trash'][0]['id']);
        self::assertSame('task', $export['trash'][0]['kind']);
        self::assertIsString($export['trash'][0]['trashed_at']);
    }

    public function testARestoreRacedByAnotherOneAndABoardWithoutColumns(): void
    {
        $board = $this->board('Bare', []);
        $task  = $this->task($board, 'Columnless');
        $entry = $this->trash()->trashTasks([$task], $this->owner);
        self::assertNotNull($this->trash()->trashedTask($task->getId())?->getTrashedAt());
        $this->trash()->restore($entry->getId(), $this->owner);
        self::assertNull($this->tasks()->findById($task->getId())?->getColumn());

        $again = $this->trash()->trashTasks([$this->tasks()->findById($task->getId()) ?? throw new RuntimeException('No task.')], $this->owner);
        $this->dispatcher()->addListener(TaskBoardEvents::RESTORE_CHECK, function () use ($again): void {
            // Another request restored (or purged) the batch after this one read it.
            $this->em->getConnection()->executeStatement('DELETE FROM task_board_trash WHERE id = ?', [$again->getId()]);
        });
        $this->assertRefused(TaskBoardTrashException::NOT_FOUND, fn (): TaskBoardTrashEntry => $this->trash()->restore($again->getId(), $this->owner));
        self::assertNull($board->getTrashedAt());
    }

    public function testTheCommandPurgesTheExpiredBatches(): void
    {
        $entry = $this->trash()->trashTasks([$this->task($this->board('Old'), 'Old')], $this->owner);
        $this->em->getConnection()->executeStatement("UPDATE task_board_trash SET trashed_at = '2020-01-01 00:00:00'");
        $application = new Application(self::$kernel ?? throw new RuntimeException('No kernel.'));
        $command     = new CommandTester($application->find('nowo:task-board:trash:purge'));

        self::assertSame(2, $command->execute(['--max-batches' => '0']));
        self::assertStringContainsString('positive integer', $command->getDisplay());
        self::assertSame(0, $command->execute(['--dry-run' => true]));
        self::assertStringContainsString('1 expired batches (1 tasks) would be deleted.', $command->getDisplay());
        self::assertNotNull($this->trash()->find($entry->getId()));
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('1 expired batches deleted (1 tasks).', $command->getDisplay());
        self::assertNull($this->trash()->find($entry->getId()));
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            self::fail('Refused: ' . $reason);
        } catch (TaskBoardTrashException $refused) {
            self::assertSame($reason, $refused->reason);
        }
    }

    /**
     * @param list<TaskBoardTrashEntry> $entries
     *
     * @return list<string>
     */
    private function ids(array $entries): array
    {
        return array_map(static fn (TaskBoardTrashEntry $entry): string => $entry->getId(), $entries);
    }

    /**
     * @return list<object>
     */
    private function eventsOf(string $name): array
    {
        $events = [];
        foreach ($this->events as [$eventName, $event]) {
            if ($eventName === $name) {
                $events[] = $event;
            }
        }

        return $events;
    }

    private function trash(?TrashSteppingClock $clock = null, ?TaskBoardTrashRetentionInterface $retention = null, ?TaskBoardTrashPurgePermissionInterface $purgePermission = null): TaskBoardTrash
    {
        if (!$clock instanceof TrashSteppingClock && !$retention instanceof TaskBoardTrashRetentionInterface && !$purgePermission instanceof TaskBoardTrashPurgePermissionInterface) {
            $trash = self::getContainer()->get(TaskBoardTrash::class);
            self::assertInstanceOf(TaskBoardTrash::class, $trash);

            return $trash;
        }
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);

        return new TaskBoardTrash(
            $this->em,
            $checker,
            $clock instanceof TrashSteppingClock ? new TaskBoardEraser($this->em, $checker, $this->dispatcher(), null, $clock, timeBudgetSeconds: 1, cursorSecret: 'trash-test') : $this->eraser(),
            $retention ?? new ConfiguredTaskBoardTrashRetention(),
            $purgePermission ?? new ManagerTaskBoardTrashPurgePermission(),
            $this->dispatcher(),
        );
    }

    private function eraser(): TaskBoardEraser
    {
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);

        return new TaskBoardEraser($this->em, $checker, $this->dispatcher(), cursorSecret: 'trash-test');
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private function boards(): TaskBoardRepositoryInterface
    {
        $boards = self::getContainer()->get(TaskBoardRepositoryInterface::class);
        self::assertInstanceOf(TaskBoardRepositoryInterface::class, $boards);

        return $boards;
    }

    private function tasks(): TaskRepositoryInterface
    {
        $tasks = self::getContainer()->get(TaskRepositoryInterface::class);
        self::assertInstanceOf(TaskRepositoryInterface::class, $tasks);

        return $tasks;
    }

    private function timeLogger(): TaskTimeLogger
    {
        $logger = self::getContainer()->get(TaskTimeLogger::class);
        self::assertInstanceOf(TaskTimeLogger::class, $logger);

        return $logger;
    }
}

/** A clock that moves 10 minutes forward on every read (each slice of a purge overruns the budget). */
final class TrashSteppingClock implements ClockInterface
{
    private int $now = 1_790_000_000;

    public function now(): DateTimeImmutable
    {
        $this->now += 600;

        return new DateTimeImmutable('@' . $this->now);
    }
}
