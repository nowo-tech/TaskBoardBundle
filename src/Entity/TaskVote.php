<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Service\TaskVoteManager;
use Nowo\TaskBoardBundle\ValueObject\Uuid;

/**
 * Since 3.21.0: one person's vote on one task. A board turns votes on with `TaskBoard::setVotesEnabled()`. The unique
 * index on (task, user) is what keeps a vote single under concurrent requests; the task's vote count is the number of
 * rows ({@see TaskVoteManager}), never a stored counter. Deleting the task or the user
 * deletes the vote (`ON DELETE CASCADE`).
 */
#[ORM\Entity]
#[ORM\Table(name: 'task_board_task_votes')]
#[ORM\UniqueConstraint(name: 'task_board_vote_unique', columns: ['task_id', 'user_id'])]
#[ORM\Index(name: 'task_board_vote_user_idx', columns: ['user_id'])]
class TaskVote
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Task::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Task $task,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private object $user,
    ) {
        $this->id        = Uuid::generate()->toString();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getTask(): Task
    {
        return $this->task;
    }

    public function getUser(): object
    {
        return $this->user;
    }
}
