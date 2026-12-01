<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Hook;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Api\Security\TaskApiGuard;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiNewTimeEntry;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimeEntry;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimePage;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimeQuery;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Exception\TaskTimeBillableRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskTimeVoidRefusedException;
use Nowo\TaskBoardBundle\Port\Internal\TaskApiTimeEntriesInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeBillableService;
use Nowo\TaskBoardBundle\Service\TaskTimeHostLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use SortDirection;

use function trim;

/**
 * Since 2.2.0 (spec 213): a time store over the bundle's own manual entries, through {@see TaskTimeLogger} as the task page
 * logs them. For a host without its own time store: `api.hooks.time_entries: Nowo\TaskBoardBundle\Api\Hook\ManualTaskApiTimeEntries`.
 * It lists the token's own person's entries on tasks the token may open, and logs on a task only.
 *
 * Since 3.13.0 (Beacon spec 273, TB-1): with `time_entries.host_store` a log goes into the host's store
 * ({@see TaskTimeHostLogger}; the answer carries the host's entry id) and no bundle row is written; the list, billable
 * and void routes keep serving the bundle's own (older) entries. A refused log ({@see TaskTimeLogRefusedException}, from
 * the host's store or from the bundle's period lock) answers 409 `TIME_004` (locked or submitted period), 409 `TIME_005`
 * (overlap) or 422 `TIME_006` (the other codes), with the code as `reason`.
 */
final readonly class ManualTaskApiTimeEntries implements TaskApiTimeEntriesInterface, TaskApiTimeEntryBillableInterface, TaskApiTimeEntryVoidInterface
{
    /** The most entries one list answers. */
    public const LIMIT = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskTimeLogger $logger,
        private TaskApiGuard $guard,
        private TaskApiUsersInterface $users,
        // Since 2.12.0: the audited billable setter.
        private TaskTimeBillableService $billable,
        // Since 2.15.0 (database.user_reference).
        private ?TaskBoardUsers $userReferences = null,
        // Since 3.9.0 (owner D-20261129-21): the audited void / unvoid (none: both routes answer 403 TIME_003).
        private ?TaskTimeVoidService $voids = null,
        // Since 3.13.0 (TB-1): `time_entries.host_store` (none: the bundle's own entries, through the logger).
        private ?TaskTimeHostLogger $hostLogger = null,
    ) {
    }

    public function list(TaskApiPrincipal $principal, TaskApiTimeQuery $query): TaskApiTimePage
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('e', 't')
            ->from(TaskTimeEntry::class, 'e')
            ->join('e.task', 't')
            ->where('e.user = :user')
            ->setParameter('user', $this->userParameter($principal->user))
            ->orderBy('e.loggedAt', SortDirection::Descending)
            ->setMaxResults(self::LIMIT);
        if ($query->taskId !== null) {
            $qb->andWhere('t.id = :task')->setParameter('task', $query->taskId);
        }
        if ($query->from instanceof DateTimeImmutable) {
            $qb->andWhere('e.loggedAt >= :from')->setParameter('from', $query->from);
        }
        if ($query->to instanceof DateTimeImmutable) {
            $qb->andWhere('e.loggedAt <= :to')->setParameter('to', $query->to);
        }
        $apiId   = $this->users->apiId($principal->user);
        $entries = [];
        /** @var list<TaskTimeEntry> $rows */
        $rows = $qb->getQuery()->getResult();
        foreach ($rows as $entry) {
            $task = $entry->getTask();
            // Since 2.15.0 (user_reference: id; audit OC-M2): only the entries of exactly the token's user.
            if (!$this->exactOwnerMismatch($entry, $principal) && $task instanceof Task && $this->guard->canSeeTask($principal, $task)) {
                $entries[] = $this->entry($entry, $apiId);
            }
        }

        return new TaskApiTimePage($entries);
    }

    public function log(TaskApiPrincipal $principal, ?Task $task, TaskApiNewTimeEntry $entry): TaskApiTimeEntry
    {
        if (!$task instanceof Task) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid tid: manual time is logged on a task');
        }

        $minutes = max(1, intdiv($entry->durationSeconds, 60));
        $apiId   = $this->users->apiId($principal->user);

        try {
            if ($this->hostLogger instanceof TaskTimeHostLogger) {
                // @igor-ignore - Delegates to the host's store; this store keeps nothing.
                $id   = $this->hostLogger->log($task, $principal->user, $minutes, $entry->start, $entry->description, $entry->billable);
                $note = $entry->description !== null && trim($entry->description) !== '' ? trim($entry->description) : null;

                return new TaskApiTimeEntry($id, $apiId, $entry->start->setTime(0, 0), $minutes * 60, $task->getId(), $note, $entry->billable);
            }

            return $this->entry($this->logger->log($task, $principal->user, $minutes, $entry->start, $entry->description, $entry->billable), $apiId);
        } catch (TaskTimeLogRefusedException $e) {
            throw self::refusal($e);
        }
    }

    /** Since 3.13.0 (TB-1): the API answer of a refused log, with the code as `reason`. */
    public static function refusal(TaskTimeLogRefusedException $e): TaskApiRefusal
    {
        return match (true) {
            $e->isPeriod()                                         => new TaskApiRefusal(409, 'TIME_004', 'This time can no longer be logged: its period is locked or awaiting approval', ['reason' => $e->errorCode]),
            $e->errorCode === TaskTimeLogRefusedException::OVERLAP => new TaskApiRefusal(409, 'TIME_005', 'This time overlaps time already tracked that day', ['reason' => $e->errorCode]),
            default                                                => new TaskApiRefusal(422, 'TIME_006', 'This time entry was refused', ['reason' => $e->errorCode]),
        };
    }

    /**
     * Since 2.12.0: one of the token's own entries, on a task it reaches and may work on, through {@see TaskTimeBillableService}
     * (the author or a board manager, no locked period, recorded in the task's history).
     */
    public function setBillable(TaskApiPrincipal $principal, string $entryId, bool $billable): TaskApiTimeEntry
    {
        $own = $this->entityManager->getRepository(TaskTimeEntry::class)->findOneBy(['id' => $entryId, 'user' => $principal->user]);
        // Since 2.15.0 (user_reference: id; audit OC-M2): exactly the token's user's entry.
        $own  = $own instanceof TaskTimeEntry && !$this->exactOwnerMismatch($own, $principal) ? $own : null;
        $task = $own instanceof TaskTimeEntry ? $own->getTask() : null;
        if (!$task instanceof Task) {
            throw TaskApiRefusal::notFound();
        }
        $task = $this->guard->task($principal, $task->getId(), TaskApiCapability::WorkOnTask);

        try {
            $entry = $this->billable->change($task, $entryId, $principal->user, $billable);
        } catch (TaskTimeBillableRefusedException $e) {
            // The entry is the token's own and on this task: only the edit right or the period lock can refuse it.
            throw $e->errorCode === TaskTimeBillableRefusedException::PERIOD_LOCKED ? new TaskApiRefusal(409, 'TIME_004', 'This time entry can no longer change') : TaskApiRefusal::permissionRefused();
        }

        return $this->entry($entry, $this->users->apiId($principal->user));
    }

    /**
     * Since 3.9.0 (owner D-20261129-21): voids one of the token's own entries, on a task it reaches and may work on, through
     * {@see TaskTimeVoidService} (recorded in the task's history, post-commit event, no locked period).
     */
    public function void(TaskApiPrincipal $principal, string $entryId, string $reason): TaskApiTimeEntry
    {
        return $this->changeVoid($principal, $entryId, $reason, true);
    }

    /** Since 3.9.0: a voided own entry counts again (same rules as {@see self::void()}). */
    public function unvoid(TaskApiPrincipal $principal, string $entryId, string $reason): TaskApiTimeEntry
    {
        return $this->changeVoid($principal, $entryId, $reason, false);
    }

    private function changeVoid(TaskApiPrincipal $principal, string $entryId, string $reason, bool $void): TaskApiTimeEntry
    {
        if (!$this->voids instanceof TaskTimeVoidService) {
            throw new TaskApiRefusal(403, 'TIME_003', 'Time entries cannot be changed through this store');
        }
        $own  = $this->entityManager->getRepository(TaskTimeEntry::class)->findOneBy(['id' => $entryId, 'user' => $principal->user]);
        $own  = $own instanceof TaskTimeEntry && !$this->exactOwnerMismatch($own, $principal) ? $own : null;
        $task = $own instanceof TaskTimeEntry ? $own->getTask() : null;
        if (!$task instanceof Task) {
            throw TaskApiRefusal::notFound();
        }
        $task = $this->guard->task($principal, $task->getId(), TaskApiCapability::WorkOnTask);

        try {
            // @igor-ignore - Delegates to the bundle's void service (Doctrine); this store keeps nothing.
            $entry = $void ? $this->voids->void($task, $entryId, $principal->user, $reason) : $this->voids->unvoid($task, $entryId, $principal->user, $reason);
        } catch (TaskTimeVoidRefusedException $e) {
            // The entry is the token's own and on this task: the edit right, the period lock or the reason can refuse it.
            // The reason was checked by the operation (400 INPUT_002) before this store is asked.
            throw $e->errorCode === TaskTimeVoidRefusedException::PERIOD_LOCKED ? new TaskApiRefusal(409, 'TIME_004', 'This time entry can no longer change') : TaskApiRefusal::permissionRefused();
        }

        return $this->entry($entry, $this->users->apiId($principal->user));
    }

    private function entry(TaskTimeEntry $entry, string $apiId): TaskApiTimeEntry
    {
        return new TaskApiTimeEntry($entry->getId(), $apiId, $entry->getLoggedAt(), $entry->getMinutes() * 60, $entry->getTask()?->getId(), $entry->getDescription(), $entry->getBillable(), $entry->getVoidedAt(), $entry->getVoidReason());
    }

    /** Since 2.15.0: a user as a DQL parameter (the object for a relation, its id with user_reference: id). */
    private function userParameter(object $user): object|string|null
    {
        return $this->userReferences instanceof TaskBoardUsers ? $this->userReferences->parameter($user) : $user;
    }

    /** Since 2.15.0 (audit OC-M2): with user_reference: id, an entry whose user id is not exactly the principal's. */
    private function exactOwnerMismatch(TaskTimeEntry $entry, TaskApiPrincipal $principal): bool
    {
        if (!$this->userReferences instanceof TaskBoardUsers || !$this->userReferences->idMode()) {
            return false;
        }
        $id = ActorId::of($principal->user);

        return $id === null || !TaskBoardUsers::same($entry->getUser(), $id);
    }
}
