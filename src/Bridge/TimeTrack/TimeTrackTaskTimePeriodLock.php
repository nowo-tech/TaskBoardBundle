<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Bridge\TimeTrack;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TimeTrackBundle\Repository\LockingGuardTimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Repository\TimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Timesheet\PeriodLockGuard;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopePolicyInterface;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopeProviderInterface;
use ReflectionMethod;
use Throwable;

use function method_exists;

/**
 * Since 2.12.0 (TimeTrackBundle >= 1.13): a manual entry follows TimeTrack's period lock — locked when a timesheet of its
 * user whose period contains the entry's day is locked (approved) or submitted. A manual entry has a calendar day, not an
 * instant, so the day itself is compared with each timesheet's `periodStart` / `periodEnd`, whatever the timesheet's time
 * zone (audit MV-B-L1). The timesheets are read with a locking read when the store has one
 * ({@see LockingGuardTimesheetRepositoryInterface}, as for a move): call it inside the write's transaction (audit
 * MV-B-L2). The scope is the task's TimeTrack scope; without one every scope of the user counts (fail-safe, as TimeTrack
 * does for an unassigned entry). Timesheets off, or TimeTrackBundle installed but not enabled: nothing is locked.
 *
 * A user without an id (an ownerless entry): since 3.13.0 (Beacon spec 273, TT-6; audit ZHA-L1) TaskBoard does not
 * decide it itself: it asks TimeTrack's own rule, `PeriodLockGuard::isOwnerlessBlocked(?string $scopeKey,
 * DateTimeInterface $startedAt)` (TimeTrack >= 2.8: blocked where the scope keeps timesheets, or where a submitted or
 * locked timesheet of the scope covers the instant), with the task's scope and the entry's day. A TimeTrack without that
 * method (or with another signature), or any failure while asking, stays locked (fail closed, as before 3.13.0).
 */
final readonly class TimeTrackTaskTimePeriodLock implements TaskTimePeriodLockInterface
{
    public function __construct(
        private ?PeriodLockGuard $guard = null,
        // Since 2.28.0 also TimeTrack's framework-free scope policy.
        private TimesheetScopeProviderInterface|TimesheetScopePolicyInterface|null $scopes = null,
        private ?TimesheetRepositoryInterface $timesheets = null,
    ) {
    }

    public function isLocked(object $user, string $taskId, ?string $boardId, DateTimeImmutable $loggedAt): bool
    {
        if (!$this->guard instanceof PeriodLockGuard || !$this->guard->isEnabled() || !$this->timesheets instanceof TimesheetRepositoryInterface) {
            return false;
        }
        $userId = ActorId::of($user);
        if ($userId === null) {
            try {
                return self::ownerlessBlocked($this->guard, TimeTrackScopeKeys::forTask($this->scopes, $user, $taskId, $boardId), $loggedAt);
            } catch (Throwable) {
                return true;
            }
        }
        $scopeKey = TimeTrackScopeKeys::forTask($this->scopes, $user, $taskId, $boardId);
        $day      = $loggedAt->format('Y-m-d');
        $guarding = $this->timesheets instanceof LockingGuardTimesheetRepositoryInterface
            ? $this->timesheets->findGuardingForMove($userId, $scopeKey, $day, $day)
            : $this->timesheets->findGuarding($userId, $scopeKey, $day, $day);
        foreach ($guarding as $timesheet) {
            if ($timesheet->getPeriodStart() <= $day && $day <= $timesheet->getPeriodEnd()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Since 3.13.0 (audit ZHA-L1): TimeTrack's ownerless rule when the guard has it with TimeTrack 2.8's signature
     * (`isOwnerlessBlocked(?string $scopeKey, DateTimeInterface $startedAt)`, both required); else blocked (fail closed).
     *
     * @internal public for the tests (the guard is final; a TimeTrack 2.8 guard is not installable before its release)
     */
    public static function ownerlessBlocked(object $guard, ?string $scopeKey, DateTimeImmutable $startedAt): bool
    {
        if (!method_exists($guard, 'isOwnerlessBlocked')) {
            return true;
        }
        $method = new ReflectionMethod($guard, 'isOwnerlessBlocked');
        if ($method->getNumberOfParameters() !== 2 || $method->getNumberOfRequiredParameters() !== 2) {
            return true;
        }

        return $guard->isOwnerlessBlocked($scopeKey, $startedAt) !== false;
    }
}
