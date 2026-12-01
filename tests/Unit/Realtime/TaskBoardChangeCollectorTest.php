<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Realtime;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\ColumnDeletedEvent;
use Nowo\TaskBoardBundle\Event\TaskArchivedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardChangedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskCommentDeletedEvent;
use Nowo\TaskBoardBundle\Event\TaskErasedEvent;
use Nowo\TaskBoardBundle\Event\TaskLinkAddedEvent;
use Nowo\TaskBoardBundle\Event\TaskStatusChangedEvent;
use Nowo\TaskBoardBundle\Event\TaskTimeLoggedEvent;
use Nowo\TaskBoardBundle\Event\TaskUpdatedEvent;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChange;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangeCollector;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangePublisherInterface;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteArchivedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteRestoredEvent;
use Nowo\TaskBoardBundle\Tests\Stub\RecordingLogger;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;

use function array_map;
use function array_slice;
use function count;

/**
 * Since 3.10.0 (Beacon spec 267 FR-010 – FR-012): ids only, one change per type and task, published after the unit of
 * work in batches of 500, never failing it, nothing kept between requests.
 */
final class TaskBoardChangeCollectorTest extends TestCase
{
    /** @var list<list<TaskBoardChange>> */
    private array $batches = [];

    private bool $fails = false;

    private RecordingLogger $logger;

    private TaskBoardChangeCollector $collector;

    protected function setUp(): void
    {
        $this->logger    = new RecordingLogger();
        $this->collector = new TaskBoardChangeCollector($this->publisher(), $this->logger, new MockClock('2026-12-01 10:00:00 UTC'));
    }

    public function testItListensAfterEveryOtherListener(): void
    {
        $events = TaskBoardChangeCollector::getSubscribedEvents();
        self::assertSame(['onCommentAdded', -1024], $events[TaskBoardEvents::TASK_COMMENT]);
        self::assertSame(['onTaskDeleted', -1024], $events[TaskBoardEvents::TASK_ERASED]);
        self::assertSame(['flush', -1024], $events['console.terminate']);
        self::assertArrayNotHasKey(TaskBoardEvents::TASK_MENTION, $events);
    }

    public function testEachKindOfEventIsOneIdsOnlyChange(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $task  = new Task(board: $board, title: 'Secret title', creator: null);
        $this->collector->onTaskChanged(new TaskUpdatedEvent($task, new stdClass(), ['title']));
        $this->collector->onTaskChanged(new TaskArchivedEvent('t-2', 'b-1', null, 2, null));
        $this->collector->onTaskChanged(new TaskLinkAddedEvent('l-1', 't-3', 'b-1', null, 'url', null, null, null));
        $this->collector->onTaskChanged(new TaskTimeLoggedEvent('e-1', 't-4', 'b-1', null, null, 30, '2026-12-01', null));
        $this->collector->onTaskChanged(new TaskCommentDeletedEvent('c-1', 't-2', 'b-1', null, null));
        $this->collector->onTaskChanged(new TaskBoardChangedEvent($task, new stdClass(), 'b-1', 'b-2', ['t-5', 't-6']));
        $this->collector->onTaskChanged(new stdClass());
        $this->collector->onTaskDeleted(new TaskErasedEvent('t-3', 'b-1', 'Secret', [], 0));
        $this->collector->flush();

        self::assertCount(1, $this->batches);
        $rows = array_map(static fn (TaskBoardChange $change): array => $change->toArray(), $this->batches[0]);
        self::assertSame(['type' => 'task.changed', 'taskId' => $task->getId(), 'boardId' => $board->getId(), 'at' => '2026-12-01T10:00:00Z'], $rows[0]);
        self::assertSame([['task.changed', 't-2', 'b-1'], ['task.changed', 't-4', 'b-1'], ['task.changed', 't-5', 'b-2'], ['task.changed', 't-5', 'b-1'], ['task.changed', 't-6', 'b-2'], ['task.changed', 't-6', 'b-1'], ['task.deleted', 't-3', 'b-1']], array_map(static fn (array $row): array => [$row['type'], $row['taskId'], $row['boardId']], array_slice($rows, 1)));

        // Emptied: a second flush publishes nothing.
        $this->collector->flush();
        self::assertCount(1, $this->batches);
    }

    /** Audit ZGD-L2: status changes, provider archive / restore and a column deletion's moves are changes too. */
    public function testStatusRemoteAndColumnDeletionChanges(): void
    {
        $board  = new TaskBoard('Demo', 'demo', new stdClass());
        $task   = new Task(board: $board, title: 'Synced', creator: null);
        $column = new BoardColumn($board, 'Done');
        $this->collector->onTaskChanged(new TaskStatusChangedEvent(Snapshots::task($task), null, Snapshots::column($column, true), null, new ColumnTransitionVia(ColumnTransitionVia::WEB)));
        $this->collector->onTaskChanged(new TaskRemoteArchivedEvent($task, 'clickup', 'x-1', 'run-1'));
        $this->collector->onTaskChanged(new TaskRemoteRestoredEvent($task, 'clickup', 'x-1', 'run-1'));
        $this->collector->onTaskChanged(new ColumnDeletedEvent('b-9', null, 'c-1', 'Doing', 'c-2', ['t-7', 't-8'], null));
        $this->collector->flush();
        self::assertSame([[$task->getId(), $board->getId()], ['t-7', 'b-9'], ['t-8', 'b-9']], array_map(static fn (TaskBoardChange $change): array => [$change->taskId, $change->boardId], $this->batches[0]));
        $events = TaskBoardChangeCollector::getSubscribedEvents();
        foreach ([TaskBoardEvents::TASK_STATUS_CHANGED, TaskBoardEvents::TASK_REMOTE_ARCHIVED, TaskBoardEvents::TASK_REMOTE_RESTORED, TaskBoardEvents::COLUMN_DELETED] as $name) {
            self::assertSame(['onTaskChanged', -1024], $events[$name]);
        }
    }

    /** Audit ZGD-L3: a failed Messenger message drops its changes (its writes may be rolled back); a handled one publishes. */
    public function testAFailedMessageDropsItsChanges(): void
    {
        $events = TaskBoardChangeCollector::getSubscribedEvents();
        self::assertSame(['onMessageFailed', -1024], $events[WorkerMessageFailedEvent::class]);
        self::assertSame(['flush', -1024], $events[WorkerMessageHandledEvent::class]);
        $this->collector->onTaskChanged(new TaskArchivedEvent('t-1', 'b', null, null, null));
        $this->collector->onMessageFailed();
        $this->collector->flush();
        self::assertSame([], $this->batches);
    }

    /** Since 3.11.0 (audit ZGI-L1): with `events.after_host_commit` only committed changes arrive: a failed message publishes them. */
    public function testAFailedMessagePublishesWhenOnlyCommittedChangesArrive(): void
    {
        $collector = new TaskBoardChangeCollector($this->publisher(), $this->logger, new MockClock('2026-12-01 10:00:00 UTC'), true);
        $collector->onTaskChanged(new TaskArchivedEvent('t-1', 'b', null, null, null));
        $collector->onMessageFailed();
        self::assertCount(1, $this->batches);
        self::assertSame('t-1', $this->batches[0][0]->taskId);
    }

    /** Since 3.11.0 (audits ZGI-I1 – I3): one row per type, task and board; a deletion drops every row of the task. */
    public function testRowsAreKeptPerBoardAndADeletionDropsThemAll(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $task  = new Task(board: $board, title: 'Moved', creator: null);
        // I1: changed on the old board, then moved: the new board's row is kept.
        $this->collector->onTaskChanged(new TaskArchivedEvent('t-1', 'b-1', null, null, null));
        $this->collector->onTaskChanged(new TaskBoardChangedEvent($task, new stdClass(), 'b-1', 'b-2', ['t-1']));
        // I3: a restructure inside one board is one row.
        $this->collector->onTaskChanged(new TaskBoardChangedEvent($task, new stdClass(), 'b-3', 'b-3', ['t-2']));
        // I2: a deleted task keeps none of its task.changed rows.
        $this->collector->onTaskChanged(new TaskBoardChangedEvent($task, new stdClass(), 'b-1', 'b-2', ['t-3']));
        $this->collector->onTaskDeleted(new TaskErasedEvent('t-3', 'b-2', 'Gone', [], 0));
        $this->collector->flush();

        self::assertSame([['task.changed', 't-1', 'b-1'], ['task.changed', 't-1', 'b-2'], ['task.changed', 't-2', 'b-3'], ['task.deleted', 't-3', 'b-2']], array_map(static fn (TaskBoardChange $change): array => [$change->type, $change->taskId, $change->boardId], $this->batches[0]));
    }

    public function testBatchesOf500AndACapPerUnitOfWork(): void
    {
        for ($index = 0; $index <= TaskBoardChangeCollector::MAX_PENDING; ++$index) {
            $this->collector->onTaskChanged(new TaskArchivedEvent('t-' . $index, 'b', null, null, null));
        }
        $this->collector->flush();
        self::assertCount(TaskBoardChangeCollector::MAX_PENDING / TaskBoardChangeCollector::BATCH_SIZE, $this->batches);
        self::assertSame(TaskBoardChangeCollector::BATCH_SIZE, count($this->batches[0]));
        self::assertSame(['warning TaskBoard realtime: more than {max} changes in one unit of work; the rest is only in GET changes.'], $this->logger->lines());
    }

    public function testAFailingPublisherIsLoggedAndDropped(): void
    {
        $this->fails = true;
        $this->collector->onTaskChanged(new TaskArchivedEvent('t-1', 'b', null, null, null));
        $this->collector->flush();
        self::assertSame('error', $this->logger->records[0]['level']);
        self::assertSame(RuntimeException::class, $this->logger->records[0]['context']['exception_class']);

        $this->fails = false;
        $this->collector->flush();
        self::assertSame([], $this->batches);
    }

    public function testOnlyTheMainRequestFlushesAndResetForgets(): void
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $this->collector->onTaskChanged(new TaskArchivedEvent('t-1', 'b', null, null, null));
        $sub = new TerminateEvent($kernel, new Request(), new Response());
        // A TerminateEvent is always the main request; the guard is for a host that dispatches one by hand.
        $this->collector->onTerminate($sub);
        self::assertCount(1, $this->batches);

        $this->collector->onTaskChanged(new TaskArchivedEvent('t-1', 'b', null, null, null));
        $this->collector->reset();
        $this->collector->flush();
        self::assertCount(1, $this->batches);
    }

    private function publisher(): TaskBoardChangePublisherInterface
    {
        return new class($this) implements TaskBoardChangePublisherInterface {
            public function __construct(private readonly TaskBoardChangeCollectorTest $test)
            {
            }

            public function publish(array $changes): void
            {
                $this->test->published($changes);
            }
        };
    }

    /**
     * @param list<TaskBoardChange> $changes
     *
     * @internal
     */
    public function published(array $changes): void
    {
        if ($this->fails) {
            throw new RuntimeException('hub down');
        }
        $this->batches[] = $changes;
    }

    public function testTheChangeCarriesAUtcTime(): void
    {
        $change = new TaskBoardChange(TaskBoardChange::TYPE_QUESTION_CHANGED, 't', 'b', new DateTimeImmutable('2026-12-01 12:00:00+02:00'));
        self::assertSame('2026-12-01T10:00:00Z', $change->toArray()['at']);
        self::assertContains($change->type, TaskBoardChange::TYPES);
    }
}
