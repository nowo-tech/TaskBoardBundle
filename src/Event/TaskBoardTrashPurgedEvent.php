<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Since 3.15.0 (Beacon spec 274): {@see TaskBoardEvents::PURGED}, after each slice of a purge. The host drops what it keeps
 * for the erased tasks and documents (stored files, search entries); tracked time is kept, detached, and must not be
 * deleted. `done` on the last slice (the entry is then gone; with `boardDeleted` the board, its columns and every task).
 */
final class TaskBoardTrashPurgedEvent extends Event
{
    /**
     * @param list<string> $taskIds the tasks this slice erased
     * @param list<string> $documentIds the documents of those tasks
     */
    public function __construct(
        public readonly TaskBoardTrashEntry $entry,
        /** The person's id (`getId()` as a string); null for the retention purge. */
        public readonly ?string $actorId,
        /** `web` for a person; `retention` for {@see TaskBoardEvents::PURGED} from purgeExpired(). */
        public readonly string $channel,
        public readonly string $boardId,
        public readonly array $taskIds,
        public readonly array $documentIds,
        public readonly bool $done,
        public readonly bool $boardDeleted,
    ) {
    }
}
