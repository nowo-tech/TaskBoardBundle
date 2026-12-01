<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Service\TaskChangeContext;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Since 3.9.0 (owner D-20261129-21): a manual time entry of a task was voided or unvoided — ids and scalars only
 * (REQ-ARCH-001 rule 4), dispatched once per real change after the write is committed (after the host's commit inside a
 * deferred write, {@see TaskBoardEvents::TASK_TIME_VOIDED} / {@see TaskBoardEvents::TASK_TIME_UNVOIDED}). `userId` is whose
 * time it is, `actorId` who made the change, `reason` the reason they gave, `occurredAt` when; `minutes` and `loggedOn`
 * describe the entry. `cause` is {@see TaskChangeContext::current()} at the write. An audit listener stores it as is.
 */
abstract class AbstractTaskTimeVoidEvent extends Event
{
    final public function __construct(
        public readonly string $entryId,
        public readonly string $taskId,
        public readonly string $boardId,
        public readonly ?string $tenantKey,
        public readonly ?string $userId,
        public readonly int $minutes,
        public readonly string $loggedOn,
        public readonly ?string $actorId,
        public readonly string $reason,
        public readonly DateTimeImmutable $occurredAt,
        public readonly ?string $cause = null,
    ) {
    }
}
