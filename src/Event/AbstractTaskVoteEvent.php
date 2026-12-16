<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Entity\Task;

/**
 * Since 3.21.0: a person's vote on a task changed. Carries the task (see {@see AbstractTaskEvent}, the ids and the
 * snapshot the host needs for its audit), the voter as the actor and the task's vote count after the change.
 */
abstract class AbstractTaskVoteEvent extends AbstractTaskEvent
{
    public function __construct(Task $task, object $voter, private readonly int $votes)
    {
        parent::__construct($task, $voter);
    }

    /** The voter: the same person as {@see AbstractTaskEvent::getActor()}. */
    public function getVoterId(): ?string
    {
        return $this->getActorId();
    }

    /** The task's vote count after this change. */
    public function getVotes(): int
    {
        return $this->votes;
    }
}
