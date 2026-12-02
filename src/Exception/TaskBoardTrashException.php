<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use Nowo\TaskBoardBundle\Trash\TaskBoardTrashInterface;
use RuntimeException;

/**
 * Since 3.15.0 (Beacon spec 274): {@see TaskBoardTrashInterface} refused a trash, restore or purge; nothing was changed.
 * `reason` is one of the constants (the Task API's error code and the translation key follow it).
 */
final class TaskBoardTrashException extends RuntimeException
{
    /** No trash batch with that id (or not one the caller may see). */
    public const NOT_FOUND = 'not_found';

    /** The board or a task is in the trash already. */
    public const ALREADY_TRASHED = 'already_trashed';

    /** Nothing to move: the board has no live task. */
    public const NOTHING = 'nothing';

    /** The batch's board is in the trash itself: restore the board first. */
    public const BOARD_TRASHED = 'board_trashed';

    /** A host listener of RESTORE_CHECK refused the restore (`refusal` holds its text, '' for none). */
    public const REFUSED = 'refused';

    private function __construct(public readonly string $reason, string $message, public readonly string $refusal = '')
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND, 'No such trash batch.');
    }

    public static function alreadyTrashed(): self
    {
        return new self(self::ALREADY_TRASHED, 'The board or task is in the trash already.');
    }

    public static function nothing(): self
    {
        return new self(self::NOTHING, 'The board has no task to move to the trash.');
    }

    public static function boardTrashed(): self
    {
        return new self(self::BOARD_TRASHED, 'The board of the batch is in the trash: restore the board first.');
    }

    public static function refused(string $refusal): self
    {
        return new self(self::REFUSED, 'The restore was refused.', $refusal);
    }
}
