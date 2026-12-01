<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Bridge\TimeTrack;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TimeTrackBundle\Repository\LockingGuardTimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Repository\TimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Timesheet\PeriodLockGuard;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopeActivityInterface;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopePolicyInterface;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopeProviderInterface;

/**
 * Since 2.12.0 (TimeTrackBundle >= 1.13): a manual entry follows TimeTrack's period lock — locked when a timesheet of its
 * user whose period contains the entry's day is locked (approved) or submitted. A manual entry has a calendar day, not an
 * instant, so the day itself is compared with each timesheet's `periodStart` / `periodEnd`, whatever the timesheet's time
 * zone (audit MV-B-L1). The timesheets are read with a locking read when the store has one
 * ({@see LockingGuardTimesheetRepositoryInterface}, as for a move): call it inside the write's transaction (audit
 * MV-B-L2). The scope is the task's TimeTrack scope; without one every scope of the user counts (fail-safe, as TimeTrack
 * does for an unassigned entry). Timesheets off, or TimeTrackBundle installed but not enabled: nothing is locked.
 *
 * A user without an id (an ownerless entry): since 3.13.0 (Beacon spec 273, TT-6) it follows TimeTrack 2.8's rule —
 * locked only where its scope keeps timesheets: when the scope policy implements TimeTrack's optional
 * `TimesheetScopeActivityInterface`, a known scope whose `hasTimesheets()` is false locks nothing. Without a scope, or
 * with a TimeTrack (or a policy) that has no such interface, it stays locked (fail closed, as before 3.13.0).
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
        $userId   = ActorId::of($user);
        $scopeKey = TimeTrackScopeKeys::forTask($this->scopes, $user, $taskId, $boardId);
        if ($userId === null) {
            // instanceof only: on a TimeTrack without the interface (before 2.8) this is false, never an autoload error.
            return $scopeKey === null || !$this->scopes instanceof TimesheetScopeActivityInterface || $this->scopes->hasTimesheets($scopeKey);
        }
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
}
