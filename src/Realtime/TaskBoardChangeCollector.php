<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Realtime;

use Nowo\TaskBoardBundle\Event\AbstractTaskDependencyEvent;
use Nowo\TaskBoardBundle\Event\AbstractTaskEvent;
use Nowo\TaskBoardBundle\Event\AbstractTaskLifecycleEvent;
use Nowo\TaskBoardBundle\Event\AbstractTaskLinkEvent;
use Nowo\TaskBoardBundle\Event\AbstractTaskQuestionEvent;
use Nowo\TaskBoardBundle\Event\AbstractTaskTimeEntryEvent;
use Nowo\TaskBoardBundle\Event\AbstractTaskTimeVoidEvent;
use Nowo\TaskBoardBundle\Event\ColumnDeletedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardChangedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskCommentDeletedEvent;
use Nowo\TaskBoardBundle\Event\TaskCommentEvent;
use Nowo\TaskBoardBundle\Event\TaskErasedEvent;
use Nowo\TaskBoardBundle\Event\TaskMemberRemovedEvent;
use Nowo\TaskBoardBundle\Event\TaskStatusChangedEvent;
use Nowo\TaskBoardBundle\Event\TaskTimeBillableChangedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteArchivedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteRestoredEvent;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

use function array_chunk;
use function array_values;
use function count;

/**
 * Since 3.10.0 (Beacon spec 267 FR-010 – FR-012): gathers the bundle's task events of one request, console command or
 * Messenger message as {@see TaskBoardChange} rows (ids only, one per type and task) and hands them to the host's
 * {@see TaskBoardChangePublisherInterface} once the unit of work is over: at `kernel.terminate` (after the response was
 * sent), `console.terminate`, and after each Messenger message that was handled (a failed one's changes are dropped,
 * audit ZGD-L3). A task moved to another board gives a row for each board (audit ZGD-L2). Registered only with
 * `change_publisher`.
 *
 * Since 3.11.0 (audit ZGI-I1 – I3): one row per type, task **and board** (a move keeps its row for the new board even when
 * the task changed on the old one earlier in the unit of work); a task deleted drops every `task.changed` row of it; a
 * restructure inside one board gives one row, not two. Since 3.11.0 (audit ZGI-L1): with `events.after_host_commit` the
 * events reach the collector only once committed (a rolled-back write's events are dropped by the relay), so a failed
 * Messenger message publishes what it collected; without it a failed message still drops them (its last writes may be
 * rolled back), and what an earlier handler of that message committed is only in `GET changes`.
 *
 * The events it reads are dispatched after the write is flushed (and after the commit when the write holds its events:
 * the Task API, the client API, copies, occurrences), and the batch goes out only after the unit of work ended, so a
 * change is never announced before it is committed; a change rolled back by a host transaction around a flush may still
 * be announced (ids only: the client reloads and finds nothing new). A failing publisher is logged by class and dropped
 * (clients fall back to `GET changes`): it never fails the request. At most {@see self::MAX_PENDING} distinct changes are
 * kept per unit of work (a larger bulk write is announced partly; the rest is in `GET changes`).
 *
 * Worker mode (REQ-RUNTIME-002/003): the pending rows belong to the running unit of work only; they are emptied when it
 * is published and by {@see self::reset()} between requests.
 */
final class TaskBoardChangeCollector implements EventSubscriberInterface, ResetInterface
{
    /** Changes per publish call (FR-012). */
    public const BATCH_SIZE = 500;

    /** Distinct changes kept per unit of work. */
    public const MAX_PENDING = 10000;

    /** The bundle's events that mean "the task changed". */
    private const TASK_CHANGED = [
        TaskBoardEvents::TASK_CREATED, TaskBoardEvents::TASK_UPDATED, TaskBoardEvents::TASK_MOVED, TaskBoardEvents::TASK_COMPLETED,
        TaskBoardEvents::TASK_REOPENED, TaskBoardEvents::TASK_MEMBER_ADDED, TaskBoardEvents::TASK_MEMBER_REMOVED,
        TaskBoardEvents::TASK_VOTED, TaskBoardEvents::TASK_UNVOTED,
        TaskBoardEvents::TASK_ARCHIVED, TaskBoardEvents::TASK_RESTORED, TaskBoardEvents::TASK_BOARD_CHANGED,
        TaskBoardEvents::TASK_DEPENDENCY_ADDED, TaskBoardEvents::TASK_DEPENDENCY_REMOVED, TaskBoardEvents::TASK_LINK_ADDED,
        TaskBoardEvents::TASK_LINK_UPDATED, TaskBoardEvents::TASK_LINK_REMOVED, TaskBoardEvents::TASK_TIME_LOGGED,
        TaskBoardEvents::TASK_TIME_REMOVED, TaskBoardEvents::TASK_TIME_BILLABLE_CHANGED, TaskBoardEvents::TASK_TIME_VOIDED,
        TaskBoardEvents::TASK_TIME_UNVOIDED, TaskBoardEvents::TASK_COMMENT_DELETED,
        // Audit ZGD-L2: a status change of any channel, a provider sync's archive / restore, a column deletion's moves.
        TaskBoardEvents::TASK_STATUS_CHANGED, TaskBoardEvents::TASK_REMOTE_ARCHIVED, TaskBoardEvents::TASK_REMOTE_RESTORED,
        TaskBoardEvents::COLUMN_DELETED,
    ];

    /** @var array<string, TaskBoardChange> by type, task id and board id */
    private array $pending = [];

    /** @var array<string, array<string, true>> since 3.11.0: the `task.changed` keys of each task, for a deletion */
    private array $changedKeys = [];

    private bool $overflow = false;

    public function __construct(
        private readonly TaskBoardChangePublisherInterface $publisher,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ClockInterface $clock = new NativeClock(),
        // Since 3.11.0 (audit ZGI-L1): `events.after_host_commit` is on, so every collected change is committed.
        private readonly bool $afterHostCommit = false,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [];
        foreach (self::TASK_CHANGED as $name) {
            $events[$name] = ['onTaskChanged', -1024];
        }

        return $events + [
            TaskBoardEvents::TASK_COMMENT            => ['onCommentAdded', -1024],
            TaskBoardEvents::TASK_QUESTION_ASKED     => ['onQuestionChanged', -1024],
            TaskBoardEvents::TASK_QUESTION_ANSWERED  => ['onQuestionChanged', -1024],
            TaskBoardEvents::TASK_QUESTION_WITHDRAWN => ['onQuestionChanged', -1024],
            TaskBoardEvents::TASK_ERASED             => ['onTaskDeleted', -1024],
            KernelEvents::TERMINATE                  => ['onTerminate', -1024],
            // Plain names: no dependency on symfony/console or symfony/messenger.
            'console.terminate'              => ['flush', -1024],
            WorkerMessageHandledEvent::class => ['flush', -1024],
            // Audit ZGD-L3: a failed message may have rolled its writes back: its changes are dropped, not announced.
            // Since 3.11.0 (audit ZGI-L1): published instead when only committed changes reach the collector.
            WorkerMessageFailedEvent::class => ['onMessageFailed', -1024],
        ];
    }

    public function onTaskChanged(object $event): void
    {
        if ($event instanceof TaskBoardChangedEvent) {
            foreach ($event->taskIds as $taskId) {
                $this->add(TaskBoardChange::TYPE_TASK_CHANGED, $taskId, $event->targetBoardId);
                // Audit ZGD-L2: a row with the board the task left too, so the host can tell that board's readers. Since
                // 3.11.0 (audit ZGI-I3) none for a restructure inside one board: the row above is that board's.
                if ($event->sourceBoardId !== $event->targetBoardId) {
                    $this->add(TaskBoardChange::TYPE_TASK_CHANGED, $taskId, $event->sourceBoardId);
                }
            }

            return;
        }
        if ($event instanceof ColumnDeletedEvent) {
            foreach ($event->movedTaskIds as $taskId) {
                $this->add(TaskBoardChange::TYPE_TASK_CHANGED, $taskId, $event->boardId);
            }

            return;
        }
        $ids = $this->ids($event);
        if ($ids !== null) {
            $this->add(TaskBoardChange::TYPE_TASK_CHANGED, $ids[0], $ids[1]);
        }
    }

    public function onCommentAdded(TaskCommentEvent $event): void
    {
        $this->add(TaskBoardChange::TYPE_COMMENT_ADDED, $event->getTaskId(), $event->getBoardId());
    }

    public function onQuestionChanged(AbstractTaskQuestionEvent $event): void
    {
        $this->add(TaskBoardChange::TYPE_QUESTION_CHANGED, $event->getTaskId(), $event->getBoardId());
    }

    public function onTaskDeleted(TaskErasedEvent $event): void
    {
        // A deleted task needs no other news. Since 3.11.0 (audit ZGI-I2): none of its rows, whatever the board.
        foreach ($this->changedKeys[$event->taskId] ?? [] as $key => $_) {
            unset($this->pending[$key]);
        }
        unset($this->changedKeys[$event->taskId]);
        $this->add(TaskBoardChange::TYPE_TASK_DELETED, $event->taskId, $event->boardId);
    }

    public function onTerminate(TerminateEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->flush();
        }
    }

    /**
     * Since 3.11.0 (audit ZGI-L1): a failed Messenger message. With `events.after_host_commit` every collected change was
     * committed (the relay drops a rolled-back write's events), so they are published; otherwise they are dropped.
     */
    public function onMessageFailed(): void
    {
        if ($this->afterHostCommit) {
            $this->flush();

            return;
        }
        $this->reset();
    }

    /** Publishes what the unit of work collected, in batches; a failure is logged and dropped. */
    public function flush(): void
    {
        $changes           = array_values($this->pending);
        $overflow          = $this->overflow;
        $this->pending     = [];
        $this->changedKeys = [];
        $this->overflow    = false;
        if ($overflow) {
            $this->logger->warning('TaskBoard realtime: more than {max} changes in one unit of work; the rest is only in GET changes.', ['bundle' => 'nowo_task_board', 'max' => self::MAX_PENDING]);
        }
        foreach (array_chunk($changes, self::BATCH_SIZE) as $batch) {
            try {
                $this->publisher->publish($batch);
            } catch (Throwable $failure) {
                $this->logger->error('TaskBoard realtime: the change publisher failed; clients fall back to polling.', ['bundle' => 'nowo_task_board', 'exception_class' => $failure::class, 'changes' => count($batch)]);
            }
        }
    }

    public function reset(): void
    {
        $this->pending     = [];
        $this->changedKeys = [];
        $this->overflow    = false;
    }

    private function add(string $type, string $taskId, string $boardId): void
    {
        // Since 3.11.0 (audit ZGI-I1): keyed by board too, so a task's rows for two boards are both kept.
        $key = $type . '|' . $taskId . '|' . $boardId;
        if (isset($this->pending[$key])) {
            return;
        }
        if (count($this->pending) >= self::MAX_PENDING) {
            $this->overflow = true;

            return;
        }
        // @igor-ignore - Held for the running unit of work only: emptied by flush() and by reset() between worker requests.
        $this->pending[$key] = new TaskBoardChange($type, $taskId, $boardId, $this->clock->now());
        if ($type === TaskBoardChange::TYPE_TASK_CHANGED) {
            // @igor-ignore - Held for the running unit of work only: emptied by flush() and by reset() between worker requests.
            $this->changedKeys[$taskId][$key] = true;
        }
    }

    /**
     * The task and board ids of a bundle event, null for any other event.
     *
     * @return array{0: string, 1: string}|null
     */
    private function ids(object $event): ?array
    {
        return match (true) {
            $event instanceof AbstractTaskEvent,
            $event instanceof TaskRemoteArchivedEvent,
            $event instanceof TaskRemoteRestoredEvent => [$event->getTaskId(), $event->getBoardId()],
            $event instanceof TaskStatusChangedEvent  => [$event->task->id, $event->task->boardId],
            $event instanceof AbstractTaskLifecycleEvent,
            $event instanceof AbstractTaskLinkEvent,
            $event instanceof AbstractTaskDependencyEvent,
            $event instanceof AbstractTaskTimeEntryEvent,
            $event instanceof AbstractTaskTimeVoidEvent,
            $event instanceof TaskTimeBillableChangedEvent,
            $event instanceof TaskMemberRemovedEvent,
            $event instanceof TaskCommentDeletedEvent => [$event->taskId, $event->boardId],
            default                                   => null,
        };
    }
}
