<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

/**
 * Since 3.21.0: a person voted for a task — {@see TaskBoardEvents::TASK_VOTED}, after the vote is stored. Not dispatched
 * when the person had voted already (the call changed nothing).
 */
final class TaskVotedEvent extends AbstractTaskVoteEvent
{
}
