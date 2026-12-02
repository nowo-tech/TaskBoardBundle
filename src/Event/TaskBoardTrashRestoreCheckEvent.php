<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Symfony\Contracts\EventDispatcher\Event;

use function trim;

/**
 * Since 3.15.0 (Beacon spec 274): {@see TaskBoardEvents::RESTORE_CHECK}, before a batch is restored by someone who may
 * manage its board. A listener refuses the restore with the reason shown to the person (a plan limit: "Your plan allows
 * 10 boards"); nothing is restored then. Access stays the board's manage decision. A refusal sticks: the first reason
 * given is kept. Plain text (escaped).
 */
final class TaskBoardTrashRestoreCheckEvent extends Event
{
    private ?string $refusal = null;

    public function __construct(
        public readonly TaskBoardTrashEntry $entry,
        public readonly object $actor,
        /** `web`, `api` or `mcp`. */
        public readonly string $channel,
    ) {
    }

    /** The actor's id (`getId()` as a string); null without a usable id. */
    public function getActorId(): ?string
    {
        return ActorId::of($this->actor);
    }

    /** Refuses the restore; a blank reason refuses with the bundle's own text. */
    public function refuse(string $reason = ''): void
    {
        if ($this->refusal === null || $this->refusal === '') {
            // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
            $this->refusal = trim($reason);
        }
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }

    /** The reason of a refusal ('' = none given), null when not refused. */
    public function getRefusal(): ?string
    {
        return $this->refusal;
    }
}
