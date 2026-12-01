<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use Nowo\TaskBoardBundle\Service\TaskBoardSettingsEditorInterface;
use RuntimeException;
use Throwable;

/**
 * Since 3.11.0: {@see TaskBoardSettingsEditorInterface::update()} wrote nothing. `$reason` is {@see self::CHANGED} (the
 * board's settings changed, or the board was deleted, since the form was shown: show them again) or
 * {@see self::SLUG_TAKEN} (another board of the same tenant has that slug).
 */
final class TaskBoardSettingsRefusedException extends RuntimeException
{
    public const CHANGED = 'changed';

    public const SLUG_TAKEN = 'slug_taken';

    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct('TaskBoard: the board settings were not saved (' . $reason . ').', 0, $previous);
    }
}
