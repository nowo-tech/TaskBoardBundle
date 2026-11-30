<?php

declare(strict_types=1);

namespace Nowo\TimeTrackBundle\Timesheet;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * PHPStan stub (since TaskBoard 3.9.0): TimeTrack 1.x's deprecated scope port, removed in TimeTrack 2.0. The dev
 * dependency is TimeTrack ^2.5, while the bridge still serves a host on TimeTrack 1.23+ through it (TimeTrackScopeKeys).
 */
interface TimesheetScopeProviderInterface
{
    public function scopeKeyForTask(UserInterface $user, string $taskId, ?string $boardId): ?string;
}
