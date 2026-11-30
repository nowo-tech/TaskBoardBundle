<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;
use RuntimeException;

/**
 * Since 3.9.0 (owner D-20261129-21): a void or unvoid of a manual time entry was refused by {@see TaskTimeVoidService}.
 * The message is the stable code: `not_found` (the task has no such entry), `forbidden` (neither its author nor a manager
 * of the board, or no edit right on the task), `anonymised` (the entry's user was deleted: it never changes),
 * `period_locked` (its period is locked or waiting for approval, {@see TaskTimePeriodLockInterface}), `reason_required`
 * (a blank reason, or one longer than 500 characters).
 */
final class TaskTimeVoidRefusedException extends RuntimeException
{
    public const NOT_FOUND       = 'not_found';
    public const FORBIDDEN       = 'forbidden';
    public const ANONYMISED      = 'anonymised';
    public const PERIOD_LOCKED   = 'period_locked';
    public const REASON_REQUIRED = 'reason_required';

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
