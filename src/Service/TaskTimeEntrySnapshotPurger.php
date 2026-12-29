<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\People\SyncUser;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;

use function array_chunk;
use function array_unique;
use function array_values;
use function count;
use function is_string;
use function spl_object_id;

/**
 * Since 1.25 (audit FA-L2 / EX-D2): erasure helper for the task snapshots of **detached** manual time entries.
 *
 * Since 1.23.2 deleting a task keeps its time entries, detached, with a copy of the task title, board id and external
 * id. The title is free text and may hold personal data, so a host with retention or erasure duties clears it here.
 * The time itself (minutes, date, description, user) is never deleted and the board id snapshot stays (reports and
 * access checks of the host rely on it); only `task_title_snapshot` and `task_external_id` are cleared. Entries still
 * attached to a live task are never touched (the live title is the task's own).
 */
final readonly class TaskTimeEntrySnapshotPurger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        // Since 2.15.0 (database.user_reference).
        private ?TaskBoardUsers $users = null,
    ) {
    }

    /** Detached entries (of one board when given) that still carry a title or external id snapshot. */
    public function countWithSnapshots(?string $boardId = null, ?DateTimeImmutable $loggedBefore = null): int
    {
        return (int) $this->scoped($this->entityManager->createQueryBuilder()->select('COUNT(e.id)')->from(TaskTimeEntry::class, 'e'), $boardId, $loggedBefore)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Clears the title and external id snapshots of detached entries (of one board, logged before a date, when given);
     * returns the number of entries changed. One bulk UPDATE: entries already loaded in the entity manager keep their
     * old values until they are reloaded.
     */
    public function purge(?string $boardId = null, ?DateTimeImmutable $loggedBefore = null): int
    {
        $query = $this->scoped(
            $this->entityManager->createQueryBuilder()->update(TaskTimeEntry::class, 'e')->set('e.taskTitleSnapshot', ':none')->set('e.taskExternalId', ':none')->setParameter('none', null),
            $boardId,
            $loggedBefore,
        );

        // Since 2.15.0: in a savepoint inside the host's transaction with the private entity manager (no-op otherwise).
        return (int) TaskBoardSavepoint::write($this->entityManager, static fn (): mixed => $query->getQuery()->execute());
    }

    /**
     * Since 1.27.0 (owner rule): call before deleting a user. Their manual time stays; the entries keep their name, or
     * lose it with `$forgetName` (erasure). Deleting the user without this keeps the name stored at logging time.
     *
     * @return int the entries detached
     */
    public function detachUser(object $user, bool $forgetName = false): int
    {
        // Since 2.15.0: in a savepoint inside the host's transaction with the private entity manager (no-op otherwise).
        return TaskBoardSavepoint::write($this->entityManager, fn (): int => $this->detachUserNow($user, $forgetName));
    }

    private function detachUserNow(object $user, bool $forgetName): int
    {
        $label = Text::cut(UserLabel::display($user), Task::USER_NAME_MAX);
        // Since 2.15.0 (audit OC-M2, user_reference: id): the rows of exactly this id (refused when it cannot be matched
        // exactly), selected first and updated by primary key; a relation (the default) is matched as 2.14 did.
        // Since 2.15.1 (audit OC Low): the primary keys go 500 per statement, far below PostgreSQL's 65,535 parameters.
        [$where, $batches] = $this->users instanceof TaskBoardUsers && $this->users->idMode()
            ? ['e.id IN (:match)', array_chunk(TaskBoardUsers::exactRowIds($this->entityManager, TaskTimeEntry::class, 'user', TaskBoardUsers::exactId($user)), ExactKey::CHUNK)]
            : ['e.user = :match', [$user]];
        $count = 0;
        foreach ($batches as $match) {
            // Rows written before 1.27 have no name yet: they get the current one first.
            $this->entityManager->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.userName = :label WHERE ' . $where . ' AND e.userName IS NULL')
                ->setParameter('label', $label)->setParameter('match', $match)->execute();
            $count += (int) $this->entityManager->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.user = NULL' . ($forgetName ? ', e.userName = NULL' : '') . ' WHERE ' . $where)
                ->setParameter('match', $match)->execute();
        }
        $this->detachVoider($user, $forgetName);
        if ($batches === []) {
            return 0;
        }
        // The bulk updates bypass the identity map: loaded entries follow.
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[TaskTimeEntry::class] ?? [] as $entry) {
            if ($entry instanceof TaskTimeEntry && SyncUser::same($entry->getUser(), $user)) {
                $entry->detachUser($forgetName);
            }
        }
        $this->entityManager->flush();

        return $count;
    }

    /**
     * Since 3.9.0: the entries this person voided keep the void, without their id (and without their name on erasure).
     * Audit ZFT-L4 (REQ-SEC-006): only the rows whose `voided_by_id` is equal byte for byte (a look-alike id a `*_ci` or
     * PAD SPACE column also matches is left alone), by primary key in chunks; loaded entries follow.
     */
    private function detachVoider(object $user, bool $forgetName): void
    {
        // A user without an id voided nothing: '' matches no row (a void always stores an id or null).
        $voider = ActorId::of($user) ?? '';
        foreach (array_chunk(TaskBoardUsers::exactRowIds($this->entityManager, TaskTimeEntry::class, 'voidedById', $voider), ExactKey::CHUNK) as $ids) {
            $this->entityManager->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.voidedById = NULL' . ($forgetName ? ', e.voidedByName = NULL' : '') . ' WHERE e.id IN (:ids)')
                ->setParameter('ids', $ids)->execute();
        }
        $metadata = $this->entityManager->getClassMetadata(TaskTimeEntry::class);
        $unit     = $this->entityManager->getUnitOfWork();
        foreach ($unit->getIdentityMap()[TaskTimeEntry::class] ?? [] as $entry) {
            if (!$entry instanceof TaskTimeEntry || $entry->getVoidedById() !== $voider) {
                continue;
            }
            $fields = $forgetName ? ['voidedById', 'voidedByName'] : ['voidedById'];
            foreach ($fields as $field) {
                // @igor-ignore - Request data: a row this call already cleared in the database, loaded in the manager; not service state.
                $metadata->setFieldValue($entry, $field, null);
                // @igor-ignore - The unit of work's copy of the same row follows, so a flush writes nothing back.
                $unit->setOriginalEntityProperty(spl_object_id($entry), $field, null);
            }
        }
    }

    /**
     * Since 1.27.0: clears the kept name after the user is gone (the row no longer leads to them). Since 3.34.0 (audit
     * ZRO-L5) it also takes the user object (read before the account is deleted): then both labels a row can hold are
     * cleared, the name stored since 3.34.0 ({@see UserLabel::display()}) and the label stored before
     * ({@see UserLabel::of()}, the e-mail of a user without a name). A string clears that name only.
     *
     * @return int the entries changed
     */
    public function forgetUserName(string|object $nameOrUser): int
    {
        $names = is_string($nameOrUser) ? [$nameOrUser] : array_values(array_unique([Text::cut(UserLabel::display($nameOrUser), Task::USER_NAME_MAX), Text::cut(UserLabel::of($nameOrUser), Task::USER_NAME_MAX)]));

        // Since 2.15.0: in a savepoint inside the host's transaction with the private entity manager (no-op otherwise).
        return TaskBoardSavepoint::write($this->entityManager, fn (): int => $this->forgetUserNameNow($names));
    }

    /**
     * @param list<string> $names
     */
    private function forgetUserNameNow(array $names): int
    {
        // Since 1.28.0: the task history keeps the same name.
        $this->entityManager->createQuery('UPDATE ' . TaskChangeHistory::class . ' h SET h.userName = NULL WHERE h.user IS NULL AND h.userName IN (:names)')
            ->setParameter('names', $names)->execute();

        return (int) $this->entityManager->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.userName = NULL WHERE e.user IS NULL AND e.userName IN (:names)')
            ->setParameter('names', $names)->execute();
    }

    /**
     * Since 1.27.0: fills the name of entries logged before 1.27, a page at a time; run it after the upgrade (repeat
     * until it returns 0). Until then, deleting such a user leaves the entry without a name.
     *
     * @return int the entries filled
     */
    public function backfillUserNames(int $batchSize = 500): int
    {
        /** @var list<TaskTimeEntry> $entries */
        $entries = $this->entityManager->createQueryBuilder()->select('e')->from(TaskTimeEntry::class, 'e')
            ->where('e.user IS NOT NULL')->andWhere('e.userName IS NULL')->setMaxResults($batchSize)->getQuery()->getResult();
        foreach ($entries as $entry) {
            $entry->backfillUserName();
        }
        // Since 1.28.0 (audit GWf-L1): the task history keeps a name the same way.
        /** @var list<TaskChangeHistory> $history */
        $history = $this->entityManager->createQueryBuilder()->select('h')->from(TaskChangeHistory::class, 'h')
            ->where('h.user IS NOT NULL')->andWhere('h.userName IS NULL')->setMaxResults($batchSize)->getQuery()->getResult();
        foreach ($history as $entry) {
            $entry->backfillUserName();
        }
        $this->entityManager->flush();

        return count($entries) + count($history);
    }

    private function scoped(QueryBuilder $builder, ?string $boardId, ?DateTimeImmutable $loggedBefore): QueryBuilder
    {
        $builder->where('e.task IS NULL')->andWhere('(e.taskTitleSnapshot IS NOT NULL OR e.taskExternalId IS NOT NULL)');
        if ($boardId !== null) {
            $builder->andWhere('e.boardIdSnapshot = :board')->setParameter('board', $boardId);
        }
        if ($loggedBefore instanceof DateTimeImmutable) {
            $builder->andWhere('e.loggedAt < :before')->setParameter('before', $loggedBefore);
        }

        return $builder;
    }
}
