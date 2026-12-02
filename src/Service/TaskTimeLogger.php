<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTimeLoggedEvent;
use Nowo\TaskBoardBundle\Event\TaskTimeRemovedEvent;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeEntryRepositoryInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function trim;

/**
 * Since 1.15: manual time entries (minutes, date, note; since 2.12.0 the `billable` flag) logged from the task detail; they add to the task's spent
 * time ({@see Task::getLoggedMinutes()}) beside the TimeTrack timers. Each change is recorded in the task's history.
 * Since 2.11.0 (DDD audit G3): after each saved change it dispatches {@see TaskBoardEvents::TASK_TIME_LOGGED} /
 * {@see TaskBoardEvents::TASK_TIME_REMOVED} (ids only), through {@see TaskEventDeferral}.
 * Since 3.13.0 (Beacon spec 273, TB-1) {@see self::log()} asks {@see TaskTimePeriodLockInterface} for the entry's user and
 * day, as the void and billable services do, and refuses a locked or submitted period ({@see TaskTimeLogRefusedException}
 * `period_locked`); the check and the save run in one transaction of the bundle's entity manager when it is wired.
 */
final readonly class TaskTimeLogger implements TaskTimeLoggerInterface
{
    public function __construct(
        private TaskRepositoryInterface $taskRepository,
        private TaskChangeRecorder $changeRecorder,
        private TaskTimeEntryRepositoryInterface $timeEntryRepository,
        // Since 2.11.0 (DDD audit G3): dispatches TASK_TIME_LOGGED / TASK_TIME_REMOVED (none: no event).
        private ?EventDispatcherInterface $eventDispatcher = null,
        // Since 2.12.0: the default `billable` of an entry logged without one (none: the flag stays unset).
        private TaskTimeBillableDefaultProviderInterface $billableDefaults = new NullTaskTimeBillableDefaultProvider(),
        // Since 3.0.0 (audit ZAS-1 / ZAS-2): TaskBoard rows the application's manager holds are read again by id at
        // each write entry (none: a service built by hand works on the rows it is given, as in 2.x).
        private ?TaskBoardEntityManager $rows = null,
        // Since 3.13.0 (TB-1): the period lock of the new entry's day (none: nothing is locked, as before).
        private TaskTimePeriodLockInterface $periodLock = new NoTaskTimePeriodLock(),
        // Since 3.13.0: the lock check and the save in one transaction (null: one after the other).
        private ?EntityManagerInterface $entityManager = null,
    ) {
    }

    /**
     * Logs a manual entry. Since 2.12.0 `$billable` sets its flag; null asks {@see TaskTimeBillableDefaultProviderInterface}
     * (unset when it has no default). Since 3.13.0 refused in a locked or submitted period.
     *
     * @throws TaskTimeLogRefusedException `period_locked`
     */
    public function log(Task $task, object $user, int $minutes, DateTimeImmutable $date, ?string $note = null, ?bool $billable = null): TaskTimeEntry
    {
        $task    = $this->own($task);
        $note    = $note !== null && trim($note) !== '' ? trim($note) : null;
        $default = $billable ?? $this->billableDefaults->defaultFor($user, $task->getId(), $task->getBoard()->getId());
        // @igor-ignore - The closure runs at once (inside wrapInTransaction() or directly) and is never stored.
        $write = function () use ($task, $user, $minutes, $date, $note, $default): ?TaskTimeEntry {
            // Inside the transaction: the lock port reads the guarding timesheets with a locking read when it can. A
            // refusal is returned, not thrown, so the entity manager is not closed by a rollback.
            if ($this->periodLock->isLocked($user, $task->getId(), $task->getBoard()->getId(), $date)) {
                return null;
            }
            $entry = new TaskTimeEntry($task, $user, $minutes, $date, $note);
            $entry->markBillable($default);
            // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
            $task->addTimeEntry($entry);
            $this->changeRecorder->record($task, $user, TaskChangeType::TimeLogged, null, (string) $minutes, $date->format('Y-m-d'));
            $this->taskRepository->save($task);

            return $entry;
        };
        $entry = $this->entityManager instanceof EntityManagerInterface ? $this->entityManager->wrapInTransaction($write) : $write();
        if (!$entry instanceof TaskTimeEntry) {
            throw new TaskTimeLogRefusedException(TaskTimeLogRefusedException::PERIOD_LOCKED);
        }
        $this->dispatchSaved(TaskTimeLoggedEvent::of($task, $entry, $user, $this->changeRecorder->currentCause()), TaskBoardEvents::TASK_TIME_LOGGED);

        return $entry;
    }

    /**
     * Removes a manual entry of the task; false when the task has none with that id. Since 1.23.2 the entry is deleted
     * explicitly (no orphan removal on the task any more: deleting a task keeps its time).
     *
     * @deprecated since 3.9.0 (owner D-20261129-21): use {@see TaskTimeVoidService::void()}; removed in 4.0
     */
    public function remove(Task $task, string $entryId, object $user): bool
    {
        $task = $this->own($task);
        foreach ($task->getTimeEntries() as $entry) {
            if ($entry->getId() !== $entryId) {
                continue;
            }

            $event = TaskTimeRemovedEvent::of($task, $entry, $user, $this->changeRecorder->currentCause());
            // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
            $task->removeTimeEntry($entry);
            // @igor-ignore - Repository write of this request's entry; the repository keeps no state of its own.
            $this->timeEntryRepository->remove($entry);
            $this->changeRecorder->record($task, $user, TaskChangeType::TimeRemoved, (string) $entry->getMinutes(), null, $entry->getLoggedAt()->format('Y-m-d'));
            $this->taskRepository->save($task);
            $this->dispatchSaved($event, TaskBoardEvents::TASK_TIME_REMOVED);

            return true;
        }

        return false;
    }

    /** Since 2.11.0: the event of a saved write; a listener failure is logged, not rethrown (audit KO-T-L2). */
    private function dispatchSaved(object $event, string $eventName): void
    {
        if ($this->eventDispatcher instanceof TaskEventDeferral) {
            $this->eventDispatcher->dispatchSaved($event, $eventName);

            return;
        }
        $this->eventDispatcher?->dispatch($event, $eventName);
    }

    /**
     * Since 3.0.0 (audit ZAS-1 / ZAS-2): TaskBoard's own copy of a row the application's manager holds (read again by id),
     * else the row itself. The row is request data handed in by the caller, never service state.
     *
     * @template T of object
     *
     * @param T $row
     *
     * @return T
     */
    private function own(object $row): object
    {
        return $this->rows instanceof TaskBoardEntityManager ? $this->rows->attach($row) : $row;
    }
}
