<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Bridge;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackTaskTimePeriodLock;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TimeTrackBundle\Timesheet\PeriodLockGuard;
use ReflectionProperty;

use function method_exists;

/**
 * Since 3.13.0 (audit ZHA-I1): with TimeTrack >= 2.8 (`scope_mode: provider`, a host policy that implements the activity
 * port), TaskBoard's period lock asks the host's own policy, and TimeTrack's ownerless rule is reachable through its guard.
 * Skipped while the installed TimeTrack is older (the require-dev floor is ^2.5).
 */
final class TimeTrackScopePolicyContainerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        if (!method_exists(PeriodLockGuard::class, 'isOwnerlessBlocked')) {
            self::markTestSkipped('TimeTrack >= 2.8 (PeriodLockGuard::isOwnerlessBlocked()) is not installed.');
        }
        self::$taskBoardConfig = ['__time_track' => ['timesheets' => ['enabled' => true, 'scope_mode' => 'provider', 'scope_provider' => 'app.timesheet_policy', 'approver_provider' => 'app.timesheet_policy']]];
        parent::setUp();
    }

    public function testThePeriodLockAsksTheHostPolicy(): void
    {
        $container = self::getContainer();
        $lock      = $container->get(TaskTimePeriodLockInterface::class);
        self::assertInstanceOf(TimeTrackTaskTimePeriodLock::class, $lock);
        $scopes = (new ReflectionProperty($lock, 'scopes'))->getValue($lock);
        self::assertSame($container->get('app.timesheet_policy'), $scopes, "the host's policy itself");
        // An ownerless entry in a scope that keeps timesheets: TimeTrack's own rule blocks it.
        self::assertTrue($lock->isLocked(new TestUser('', 'imported'), 'task-1', 'on', new DateTimeImmutable('2026-11-10')));
    }
}
