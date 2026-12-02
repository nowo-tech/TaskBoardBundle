<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;

/**
 * Since 3.15.0 (spec 274): the default purge permission — whoever may manage the board (checked before) may purge.
 */
final readonly class ManagerTaskBoardTrashPurgePermission implements TaskBoardTrashPurgePermissionInterface
{
    public function canPurge(object $actor, TaskBoardTrashEntry $entry): bool
    {
        return true;
    }
}
