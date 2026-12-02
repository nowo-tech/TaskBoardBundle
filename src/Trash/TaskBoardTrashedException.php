<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.show_trashed_page`): the board or task asked for is in the trash. Still a 404;
 * {@see TaskBoardTrashedPageListener} answers it with the "In the trash" page (Restore for whoever may manage the board).
 */
final class TaskBoardTrashedException extends NotFoundHttpException
{
    public function __construct(
        public readonly TaskBoardTrashEntry $entry,
        /** The board's name or the task's title. */
        public readonly string $name,
        public readonly bool $canRestore,
    ) {
        parent::__construct('In the trash.');
    }
}
