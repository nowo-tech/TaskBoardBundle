<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\TimeTrackBundle\Timesheet\TimesheetApproverPolicyInterface;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopeActivityInterface;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopePolicyInterface;
use Nowo\TimeTrackBundle\ValueObject\TimeTrackUserRef;

/**
 * Since 3.13.0 (audit ZHA-I1): a host timesheet scope policy that also says which scopes keep timesheets (TimeTrack 2.8's
 * optional activity port); nobody approves (TimeTrack needs an approver policy with timesheets on). Loaded only by the test that runs with TimeTrack >= 2.8 (the interface does not exist before).
 */
final class ActivityTimesheetScopePolicy implements TimesheetScopePolicyInterface, TimesheetScopeActivityInterface, TimesheetApproverPolicyInterface
{
    public function scopeKeyForUserTask(TimeTrackUserRef $user, string $taskId, ?string $boardId): string
    {
        return 'org-' . ($boardId ?? 'none');
    }

    public function scopesOf(TimeTrackUserRef $user): array
    {
        return [];
    }

    public function scopeKeysForEntryViews(array $entries): array
    {
        return [];
    }

    public function hasTimesheets(string $scopeKey): bool
    {
        return $scopeKey === 'org-on';
    }

    public function mayApprove(TimeTrackUserRef $approver, string $ownerId, string $scopeKey): bool
    {
        return false;
    }

    public function reviewableUserIdsFor(TimeTrackUserRef $approver, string $scopeKey): array
    {
        return [];
    }

    public function approverIdsFor(string $ownerId, string $scopeKey): array
    {
        return [];
    }
}
