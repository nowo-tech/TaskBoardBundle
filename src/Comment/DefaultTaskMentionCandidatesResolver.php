<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Comment;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Port\Internal\TaskAssigneeProviderInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskMentionCandidatesResolverInterface;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;

use function is_scalar;
use function method_exists;
use function strcasecmp;
use function usort;

/**
 * Since 1.16: the default mention candidates — the board's assignable users when an assignee provider is configured,
 * else the board's creator and the members of the board's tasks. Hosts with their own read rules replace it.
 */
final readonly class DefaultTaskMentionCandidatesResolver implements TaskMentionCandidatesResolverInterface
{
    public function __construct(
        private ?TaskAssigneeProviderInterface $assigneeProvider = null,
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the members of the board's tasks in one query when the board's tasks are not
        // loaded (the task page no longer loads them); null walks the board's tasks as before.
        private ?EntityManagerInterface $entityManager = null,
        private TaskBoardUsers $users = new TaskBoardUsers(),
    ) {
    }

    public function candidates(Task $task): array
    {
        $board = $task->getBoard();
        $users = $this->assigneeProvider?->assignableUsers($board);
        if ($users === null) {
            $users = $board->getCreator() === null ? [] : [$board->getCreator()]; // since 1.25: an erased creator is null
            $tasks = $board->getTasks();
            if ($this->entityManager instanceof EntityManagerInterface && $tasks instanceof PersistentCollection && !$tasks->isInitialized()) {
                $builder = $this->entityManager->createQueryBuilder()
                    ->select('m')
                    ->from(TaskMember::class, 'm')
                    ->join('m.task', 't')
                    ->where('t.board = :board')
                    ->andWhere(TrashedRows::live($this->entityManager, 't'))
                    ->setParameter('board', $board->getId());
                $this->users->eager($builder, 'm.user', 'memberUser');
                /** @var list<TaskMember> $members */
                $members = $builder->getQuery()->getResult();
                foreach ($members as $member) {
                    $users[] = $member->getUser();
                }
                $tasks = [];
            }
            foreach ($tasks as $boardTask) {
                // Since 3.15.0 (spec 274): the people of a task in the trash are not offered.
                if ($boardTask->isTrashed()) {
                    continue;
                }
                foreach ($boardTask->getMembers() as $member) {
                    $users[] = $member->getUser();
                }
            }
        }

        $candidates = [];
        foreach ($users as $user) {
            $id = method_exists($user, 'getId') ? $user->getId() : null;
            if (is_scalar($id) && !isset($candidates[(string) $id])) {
                $candidates[(string) $id] = new MentionCandidate((string) $id, UserLabel::display($user), $user);
            }
        }

        $list = array_values($candidates);
        usort($list, static fn (MentionCandidate $a, MentionCandidate $b): int => strcasecmp($a->label, $b->label));

        return $list;
    }
}
