<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Since 3.15.0 (Beacon spec 274): {@see TaskBoardEvents::TRASHED} and {@see TaskBoardEvents::RESTORED}, after the commit. The
 * entry names the batch (kind, board, root task, count); for RESTORED it is no longer stored. Listeners must not log the
 * title.
 */
final class TaskBoardTrashEvent extends Event
{
    public function __construct(
        public readonly TaskBoardTrashEntry $entry,
        /** The person who trashed or restored the batch. */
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
}
