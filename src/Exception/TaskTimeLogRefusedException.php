<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use Nowo\TaskBoardBundle\Service\TaskTimeHostStoreInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use RuntimeException;
use Throwable;

use function in_array;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): *Log time* was refused, by the host's store ({@see TaskTimeHostStoreInterface})
 * or by {@see TaskTimeLogger} (`period_locked`, {@see TaskTimePeriodLockInterface}). The message is the stable code:
 *
 * - `period_locked`: the day's period is locked (approved);
 * - `period_submitted`: the day's period is waiting for approval;
 * - `not_trackable`: time cannot be tracked on this task (or by this person) in the host;
 * - `overlap`: the day has no room left for that much time;
 * - `too_old` / `future`: the day is before the host's oldest writable day, or after today;
 * - `too_long`: more minutes than the host takes for one entry or one day;
 * - `invalid`: anything else the host refuses (also any code not in this list).
 *
 * The task page shows `task_board.time.error.<code>`; the Task API answers 409 (`TIME_004` for a locked or submitted
 * period, `TIME_005` for an overlap) or 422 (`TIME_006`, the others), with the code as `reason`.
 */
final class TaskTimeLogRefusedException extends RuntimeException
{
    public const PERIOD_LOCKED    = 'period_locked';
    public const PERIOD_SUBMITTED = 'period_submitted';
    public const NOT_TRACKABLE    = 'not_trackable';
    public const OVERLAP          = 'overlap';
    public const TOO_OLD          = 'too_old';
    public const FUTURE           = 'future';
    public const TOO_LONG         = 'too_long';
    public const INVALID          = 'invalid';

    /** Every code, in the order of the documentation. */
    public const CODES = [self::PERIOD_LOCKED, self::PERIOD_SUBMITTED, self::NOT_TRACKABLE, self::OVERLAP, self::TOO_OLD, self::FUTURE, self::TOO_LONG, self::INVALID];

    /** The code: one of {@see self::CODES} (an unknown code given to the constructor reads `invalid`). */
    public readonly string $errorCode;

    public function __construct(string $errorCode, ?Throwable $previous = null)
    {
        $this->errorCode = in_array($errorCode, self::CODES, true) ? $errorCode : self::INVALID;
        parent::__construct($this->errorCode, 0, $previous);
    }

    /** Whether the refusal is about the period (a locked or submitted timesheet). */
    public function isPeriod(): bool
    {
        return $this->errorCode === self::PERIOD_LOCKED || $this->errorCode === self::PERIOD_SUBMITTED;
    }
}
