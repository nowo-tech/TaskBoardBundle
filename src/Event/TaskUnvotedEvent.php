<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

/**
 * Since 3.21.0: a person took their vote back — {@see TaskBoardEvents::TASK_UNVOTED}, after the vote is deleted. Not
 * dispatched when the person had no vote (the call changed nothing).
 */
final class TaskUnvotedEvent extends AbstractTaskVoteEvent
{
}
