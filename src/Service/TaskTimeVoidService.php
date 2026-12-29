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
use Nowo\TaskBoardBundle\Event\TaskTimeUnvoidedEvent;
use Nowo\TaskBoardBundle\Event\TaskTimeVoidedEvent;
use Nowo\TaskBoardBundle\Exception\TaskTimeVoidRefusedException;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function mb_strlen;
use function trim;

/**
 * Since 3.9.0 (owner D-20261129-21): manual time entries are voided, never deleted. A voided entry stays listed (marked
 * "voided", with who voided it, when and why) and counts in no total ({@see TaskTimeEntry::getCountedMinutes()}); an
 * unvoid makes it count again. Both need a reason (1–500 characters) and are authorised like the billable switch: the
 * entry's author or a manager of the board, with the edit right on the task, never in a locked or submitted period
 * ({@see TaskTimePeriodLockInterface}), never on an entry whose person was deleted.
 *
 * Concurrency (REQ-RUNTIME-003): the change is one conditional `UPDATE … WHERE id = ? AND voided_at IS [NOT] NULL` inside
 * one transaction with the period-lock check, so of two concurrent voids (or a void and an unvoid) exactly one changes
 * the row and the other finds it already in that state: no lost update, nothing written twice. A void of a voided entry
 * (and an unvoid of a counting one) writes nothing and dispatches nothing: the call is idempotent.
 *
 * Each real change is recorded in the task's history (`time_voided` / `time_unvoided`: the minutes, the reason, the day)
 * and dispatches {@see TaskTimeVoidedEvent} / {@see TaskTimeUnvoidedEvent} after the commit (after the host's commit
 * through {@see TaskEventDeferral}).
 */
final readonly class TaskTimeVoidService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskRepositoryInterface $taskRepository,
        private TaskChangeRecorder $changeRecorder,
        private TaskBoardResourceAccessChecker $accessChecker,
        private TaskTimePeriodLockInterface $periodLock = new NoTaskTimePeriodLock(),
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ClockInterface $clock = new NativeClock(),
        // TaskBoard rows the application's manager holds are read again by id at each write entry (as the billable service).
        private ?TaskBoardEntityManager $rows = null,
    ) {
    }

    /**
     * Voids the task's entry as the actor, with a reason; returns the entry (already voided: unchanged).
     *
     * @throws TaskTimeVoidRefusedException
     */
    public function void(Task $task, string $entryId, object $actor, string $reason): TaskTimeEntry
    {
        return $this->change($task, $entryId, $actor, $reason, true);
    }

    /**
     * Makes a voided entry of the task count again, with a reason; returns the entry (not voided: unchanged).
     *
     * @throws TaskTimeVoidRefusedException
     */
    public function unvoid(Task $task, string $entryId, object $actor, string $reason): TaskTimeEntry
    {
        return $this->change($task, $entryId, $actor, $reason, false);
    }

    /** @throws TaskTimeVoidRefusedException */
    private function change(Task $task, string $entryId, object $actor, string $reason, bool $void): TaskTimeEntry
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > TaskTimeEntry::VOID_REASON_MAX) {
            throw new TaskTimeVoidRefusedException(TaskTimeVoidRefusedException::REASON_REQUIRED);
        }
        $task  = $this->own($task);
        $entry = null;
        foreach ($task->getTimeEntries() as $candidate) {
            if ($candidate->getId() === $entryId) {
                $entry = $candidate;
                break;
            }
        }
        if (!$entry instanceof TaskTimeEntry) {
            throw new TaskTimeVoidRefusedException(TaskTimeVoidRefusedException::NOT_FOUND);
        }
        $owner = $entry->getUser();
        if ($owner === null) {
            throw new TaskTimeVoidRefusedException(TaskTimeVoidRefusedException::ANONYMISED);
        }
        if (!$this->accessChecker->canEditTimeEntry($actor, $entry, $task)) {
            throw new TaskTimeVoidRefusedException(TaskTimeVoidRefusedException::FORBIDDEN);
        }
        $now = $this->clock->now();
        // @igor-ignore - The closure runs at once inside wrapInTransaction() and is never stored.
        $write = function () use ($task, $entry, $owner, $actor, $reason, $void, $now): ?bool {
            // A refusal is returned, not thrown, so the entity manager is not closed by a rollback.
            if ($this->periodLock->isLocked($owner, $task->getId(), $task->getBoard()->getId(), $entry->getLoggedAt())) {
                return null;
            }
            if (!$this->write($entry->getId(), $actor, $reason, $void, $now)) {
                return false;
            }
            $this->changeRecorder->record($task, $actor, $void ? TaskChangeType::TimeVoided : TaskChangeType::TimeUnvoided, (string) $entry->getMinutes(), $reason, $entry->getLoggedAt()->format('Y-m-d'));
            $this->taskRepository->save($task);

            return true;
        };
        $changed = $this->entityManager->wrapInTransaction($write);
        // The conditional UPDATE bypasses the unit of work: the loaded entry follows the database.
        if ($this->entityManager->contains($entry)) {
            $this->entityManager->refresh($entry);
        }
        if ($changed === null) {
            throw new TaskTimeVoidRefusedException(TaskTimeVoidRefusedException::PERIOD_LOCKED);
        }
        if ($changed) {
            $this->dispatch($task, $entry, $actor, $reason, $now, $void);
        }

        return $entry;
    }

    /** One conditional UPDATE: true when this call changed the row (the other concurrent writer finds it done). */
    private function write(string $entryId, object $actor, string $reason, bool $void, DateTimeImmutable $now): bool
    {
        $query = $void
            ? $this->entityManager->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.voidedAt = :at, e.voidedById = :actor, e.voidedByName = :name, e.voidReason = :reason WHERE e.id = :id AND e.voidedAt IS NULL')
                ->setParameter('at', $now)
                ->setParameter('actor', ActorId::of($actor))
                ->setParameter('name', Text::cut(UserLabel::display($actor), Task::USER_NAME_MAX))
                ->setParameter('reason', $reason)
            : $this->entityManager->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.voidedAt = NULL, e.voidedById = NULL, e.voidedByName = NULL, e.voidReason = NULL WHERE e.id = :id AND e.voidedAt IS NOT NULL');

        return (int) $query->setParameter('id', $entryId)->execute() === 1;
    }

    private function dispatch(Task $task, TaskTimeEntry $entry, object $actor, string $reason, DateTimeImmutable $now, bool $void): void
    {
        $board = $task->getBoard();
        $args  = [$entry->getId(), $task->getId(), $board->getId(), $board->getTenantKey(), ActorId::of($entry->getUser()), $entry->getMinutes(), $entry->getLoggedAt()->format('Y-m-d'), ActorId::of($actor), $reason, $now, $this->changeRecorder->currentCause()];
        $event = $void ? new TaskTimeVoidedEvent(...$args) : new TaskTimeUnvoidedEvent(...$args);
        $name  = $void ? TaskBoardEvents::TASK_TIME_VOIDED : TaskBoardEvents::TASK_TIME_UNVOIDED;
        if ($this->eventDispatcher instanceof TaskEventDeferral) {
            $this->eventDispatcher->dispatchSaved($event, $name);

            return;
        }
        $this->eventDispatcher?->dispatch($event, $name);
    }

    /**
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
