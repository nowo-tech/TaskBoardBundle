<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use RuntimeException;

/**
 * Since 2.2.0 (spec 213): a task that follows a provider, or has a subtask that does, is not erased on its own: the next
 * sync would bring it back. Unlink the board first.
 */
final class TaskLinkedToProviderException extends RuntimeException
{
    public static function forTask(string $taskId): self
    {
        return new self('Task ' . $taskId . ' follows a provider.');
    }

    /**
     * Since 3.11.1 (audit ZGS-L2): a resumed board erasure whose board was linked to a provider after the run started is
     * refused before anything is touched (it would unlink the board silently). Unlink it and start again.
     */
    public static function forBoard(string $boardId): self
    {
        return new self('Board ' . $boardId . ' was linked to a provider after its erasure started.');
    }
}
