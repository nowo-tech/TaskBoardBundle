<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashPurgePermissionInterface;

/** Since 3.15.0: a host purge permission that allows nobody (`trash.purge_permission: app.trash_purge_never`). */
final class NeverTrashPurge implements TaskBoardTrashPurgePermissionInterface
{
    public function canPurge(object $actor, TaskBoardTrashEntry $entry): bool
    {
        return false;
    }
}
