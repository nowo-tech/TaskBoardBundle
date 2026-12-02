<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.purge_permission`): who may delete a trash batch for good (*Delete for good*).
 * Asked only after the actor may manage the batch's board, so it can only narrow that right. A purge is offered to people
 * on the trash page only: the Task API and the operations a host exposes (MCP) never purge. The default
 * ({@see ManagerTaskBoardTrashPurgePermission}) allows every manager of the board.
 */
interface TaskBoardTrashPurgePermissionInterface
{
    public function canPurge(object $actor, TaskBoardTrashEntry $entry): bool;
}
