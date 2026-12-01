<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

/**
 * Since 3.9.0 (owner D-20261129-21): {@see TaskBoardEvents::TASK_TIME_UNVOIDED} — a manual time entry was unvoided, after the
 * commit. See {@see AbstractTaskTimeVoidEvent}.
 */
final class TaskTimeUnvoidedEvent extends AbstractTaskTimeVoidEvent
{
}
