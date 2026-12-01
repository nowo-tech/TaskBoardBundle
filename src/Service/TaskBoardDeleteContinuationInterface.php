<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Entity\TaskBoard;

/**
 * Since 3.11.0 (Beacon 2026-12-01): finishes a *Delete board* of the web UI that the request could not finish within the
 * eraser's time budget (a big board). The bundle's {@see TerminateTaskBoardDeleteContinuation} goes on after the
 * response was sent, with the same person; a host sets `board.delete_continuation` to its own (e.g. a Messenger message
 * that resolves the actor again and calls {@see TaskBoardEraserInterface::deleteBoard()} with the cursor until `done`).
 *
 * The cursor is the eraser's signed cursor of that board, actor and operation: keep it server-side, never hand it to a
 * browser. The eraser checks the manage decision again on every slice.
 */
interface TaskBoardDeleteContinuationInterface
{
    public function schedule(TaskBoard $board, object $actor, EraseCursor $cursor): void;
}
