<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskVote;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskUnvotedEvent;
use Nowo\TaskBoardBundle\Event\TaskVotedEvent;
use Nowo\TaskBoardBundle\Exception\TaskVoteRefusedException;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function array_chunk;
use function array_fill_keys;
use function array_map;
use function array_values;
use function count;
use function is_scalar;
use function str_replace;

/**
 * Since 3.21.0: votes on the cards of a board that has them on ({@see TaskBoard::isVotesEnabled()}).
 *
 * - One vote per person and task: the unique index on (task, user) decides, so two concurrent votes of the same person
 *   leave one row and the loser answers "already voted" (a unique violation is an idempotent result: it never closes or
 *   clears the application's manager, which is reopened only when it was the private one that failed — REQ-RUNTIME-003).
 * - The count is the number of rows, read when it is shown: there is no counter to lose or double a vote.
 * - People are matched by their exact id (a `*_ci` collation never merges two people, REQ-SEC-006).
 * - {@see TaskBoardEvents::TASK_VOTED} / {@see TaskBoardEvents::TASK_UNVOTED} follow the change, never a call that changed
 *   nothing.
 *
 * Stateless (FrankenPHP worker mode): nothing is kept between calls.
 */
final readonly class TaskVoteManager
{
    /**
     * Since 3.22.0: the DQL subselect of a task's votes for `t` (the outer task alias), counting only boards with votes on (a
     * board with votes off counts none): the one expression of the web list sort and the client API's `sort=votes`. `{s}`
     * is a suffix of its identification variables, which DQL wants unique in a query ({@see self::countDql()}).
     */
    public const COUNT_DQL = '(SELECT COUNT(v{s}.id) FROM ' . TaskVote::class . ' v{s} JOIN v{s}.task vt{s} JOIN vt{s}.board vb{s} WHERE vt{s}.id = t.id AND vb{s}.votesEnabled = true)';

    /** {@see self::COUNT_DQL} with the given suffix on its variables (one per use in a query). */
    public static function countDql(string $suffix = ''): string
    {
        return str_replace('{s}', $suffix, self::COUNT_DQL);
    }

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUsers $users = new TaskBoardUsers(),
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ?ManagerRegistry $managerRegistry = null,
    ) {
    }

    /**
     * Votes for the task. True when this call stored the vote; false when the person had voted already (also when a
     * concurrent request stored it first).
     *
     * @throws TaskVoteRefusedException when the board has votes off or the task is archived
     */
    public function vote(Task $task, object $voter): bool
    {
        $task = $this->own($task);
        $this->assertVotable($task);
        TaskBoardUsers::exactId($voter);
        if ($this->rows($voter, [$task->getId()]) !== []) {
            return false;
        }

        $connection = $this->entityManager->getConnection();
        $level      = $connection->getTransactionNestingLevel();
        $connection->beginTransaction();
        try {
            $this->entityManager->persist(new TaskVote($task, $voter));
            RecoveringFlusher::flush($this->entityManager, $this->managerRegistry);
            $connection->commit();
        } catch (Throwable $failure) {
            TransactionRollback::toLevel($connection, $level);
            RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);
            if ($failure instanceof UniqueConstraintViolationException) {
                return false;
            }

            throw $failure;
        }
        $this->eventDispatcher?->dispatch(new TaskVotedEvent($task, $voter, $this->count($task->getId())), TaskBoardEvents::TASK_VOTED);

        return true;
    }

    /**
     * Takes the person's vote back. True when this call deleted it; false when there was none (also when a concurrent
     * request deleted it first).
     *
     * @throws TaskVoteRefusedException when the board has votes off or the task is archived
     */
    public function unvote(Task $task, object $voter): bool
    {
        $task = $this->own($task);
        $this->assertVotable($task);
        TaskBoardUsers::exactId($voter);
        $ids = array_map(static fn (array $row): string => $row['id'], $this->rows($voter, [$task->getId()]));
        if ($ids === [] || $this->delete($ids) === 0) {
            return false;
        }
        $this->eventDispatcher?->dispatch(new TaskUnvotedEvent($task, $voter, $this->count($task->getId())), TaskBoardEvents::TASK_UNVOTED);

        return true;
    }

    /** The task's votes (0 for a task without any, or a board with votes off). */
    public function count(string $taskId): int
    {
        return $this->counts([$taskId])[$taskId] ?? 0;
    }

    /**
     * The votes of each task, one query per 500 tasks; a task without a vote is absent.
     *
     * @param list<string> $taskIds
     *
     * @return array<string, int>
     */
    public function counts(array $taskIds): array
    {
        $counts = [];
        foreach (array_chunk(array_values($taskIds), ExactKey::CHUNK) as $chunk) {
            /** @var list<array{taskId: mixed, votes: mixed}> $rows */
            $rows = $this->entityManager->createQuery('SELECT IDENTITY(v.task) AS taskId, COUNT(v.id) AS votes FROM ' . TaskVote::class . ' v WHERE v.task IN (:tasks) GROUP BY v.task')
                ->setParameter('tasks', $chunk)
                ->getArrayResult();
            foreach ($rows as $row) {
                $counts[(string) $row['taskId']] = (int) $row['votes'];
            }
        }

        return $counts;
    }

    /**
     * The tasks among `$taskIds` the person voted for (a person without an exact id voted for none).
     *
     * @param list<string> $taskIds
     *
     * @return array<string, true>
     */
    public function votedBy(object $voter, array $taskIds): array
    {
        if ($taskIds === [] || ActorId::of($voter) === null) {
            return [];
        }

        return array_fill_keys(array_map(static fn (array $row): string => $row['taskId'], $this->rows($voter, $taskIds)), true);
    }

    /**
     * Account erasure: deletes every vote of the person. Returns how many were deleted. Idempotent.
     */
    public function forgetUser(object $user): int
    {
        if (ActorId::of($user) === null) {
            return 0;
        }

        return $this->delete(array_map(static fn (array $row): string => $row['id'], $this->rows($user, null)));
    }

    /**
     * @throws TaskVoteRefusedException
     */
    private function assertVotable(Task $task): void
    {
        if (!$task->getBoard()->isVotesEnabled()) {
            throw new TaskVoteRefusedException(TaskVoteRefusedException::DISABLED);
        }
        if ($task->isArchived()) {
            throw new TaskVoteRefusedException(TaskVoteRefusedException::ARCHIVED);
        }
    }

    /**
     * The person's votes, of these tasks or of every task: the database selects the candidates, PHP keeps the rows whose
     * user id is exactly the person's.
     *
     * @param list<string>|null $taskIds
     *
     * @return list<array{id: string, taskId: string}>
     */
    private function rows(object $voter, ?array $taskIds): array
    {
        $id    = ActorId::of($voter);
        $found = [];
        foreach ($taskIds === null ? [null] : array_chunk(array_values($taskIds), ExactKey::CHUNK) as $chunk) {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('v.id AS id', 'IDENTITY(v.task) AS taskId', $this->users->identity('v.user') . ' AS ref')
                ->from(TaskVote::class, 'v')
                ->where('v.user = :voter')
                ->setParameter('voter', $this->users->parameter($voter));
            if ($chunk !== null) {
                $builder->andWhere('v.task IN (:tasks)')->setParameter('tasks', $chunk);
            }
            /** @var list<array{id: mixed, taskId: mixed, ref: mixed}> $rows */
            $rows = $builder->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                $ref = $row['ref'] instanceof TaskBoardUserRef ? $row['ref']->id : $row['ref'];
                if (is_scalar($ref) && (string) $ref === $id) {
                    $found[] = ['id' => (string) $row['id'], 'taskId' => (string) $row['taskId']];
                }
            }
        }

        return $found;
    }

    /**
     * @param list<string> $ids
     */
    private function delete(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return TaskBoardSavepoint::write($this->entityManager, function () use ($ids): int {
            $deleted = 0;
            foreach (array_chunk($ids, ExactKey::CHUNK) as $chunk) {
                $deleted += (int) $this->entityManager->createQuery('DELETE FROM ' . TaskVote::class . ' v WHERE v.id IN (:ids)')->setParameter('ids', $chunk)->execute();
            }

            return $deleted;
        });
    }

    private function own(Task $task): Task
    {
        return $this->entityManager instanceof TaskBoardEntityManager ? $this->entityManager->attach($task) : $task;
    }
}
