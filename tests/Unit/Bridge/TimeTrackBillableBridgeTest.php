<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Bridge;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackTaskTimeBillableDefaultProvider;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackTaskTimePeriodLock;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TimeTrackBundle\Entity\Timesheet;
use Nowo\TimeTrackBundle\Enum\TimesheetLockReason;
use Nowo\TimeTrackBundle\Enum\TimesheetPeriodKind;
use Nowo\TimeTrackBundle\Integration\TimeEntryBillableDefaultProviderInterface;
use Nowo\TimeTrackBundle\Repository\LockingGuardTimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Repository\TimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Timesheet\Period;
use Nowo\TimeTrackBundle\Timesheet\PeriodLockGuard;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopePolicyInterface;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopeProviderInterface;
use Nowo\TimeTrackBundle\ValueObject\TimeTrackUserRef;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

use function interface_exists;
use function method_exists;

/**
 * Since 2.12.0 (Beacon D-20261111-12): manual entries share TimeTrack's billable default and period lock.
 */
final class TimeTrackBillableBridgeTest extends TestCase
{
    public function testTheDefaultIsTimeTracksWithTheTasksScope(): void
    {
        $user     = new TestUser('7', 'ana@example.com');
        $defaults = $this->createMock(TimeEntryBillableDefaultProviderInterface::class);
        $defaults->expects(self::exactly(3))->method('defaultFor')->willReturnCallback(static fn (string $scope, ?string $task): ?bool => $scope === 'org-a' ? true : null);
        $scopes = $this->scopes($user, 'org-a', 1);

        self::assertTrue((new TimeTrackTaskTimeBillableDefaultProvider($defaults, $scopes))->defaultFor($user, 'task-1', 'board-1'));
        self::assertNull((new TimeTrackTaskTimeBillableDefaultProvider($defaults))->defaultFor($user, 'task-1', 'board-1'), "no scope provider: ''");
        self::assertNull((new TimeTrackTaskTimeBillableDefaultProvider($defaults, $scopes))->defaultFor(new stdClass(), 'task-1', null), 'not a security user');
        self::assertNull((new TimeTrackTaskTimeBillableDefaultProvider())->defaultFor($user, 'task-1', null), 'TimeTrack installed but not enabled');
    }

    public function testTheLockIsTimeTracksTimesheetLock(): void
    {
        $user   = new TestUser('7', 'ana@example.com');
        $repo   = $this->repository([$this->lockedWeek($user, 'UTC')]);
        $scopes = $this->scopes($user, 'org-a');
        $lock   = new TimeTrackTaskTimePeriodLock(new PeriodLockGuard($repo), $scopes, $repo);

        self::assertTrue($lock->isLocked($user, 'task-1', 'board-1', new DateTimeImmutable('2026-11-10')), 'inside the locked week');
        self::assertFalse($lock->isLocked($user, 'task-1', 'board-1', new DateTimeImmutable('2026-11-17')), 'the next week');
        self::assertFalse($lock->isLocked(new TestUser('8', 'bob@example.com'), 'task-1', null, new DateTimeImmutable('2026-11-10')), 'another person');
        self::assertTrue($lock->isLocked(new stdClass(), 'task-1', null, new DateTimeImmutable('2026-11-10')), 'no id: fail closed');
        self::assertFalse((new TimeTrackTaskTimePeriodLock(new PeriodLockGuard($repo, false), null, $repo))->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-10')), 'timesheets off');
        self::assertFalse((new TimeTrackTaskTimePeriodLock())->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-10')), 'TimeTrack installed but not enabled');
    }

    /**
     * Since 3.13.0 (Beacon spec 273, TT-6; audit ZHA-L1): a user without an id follows TimeTrack's own ownerless rule
     * (`PeriodLockGuard::isOwnerlessBlocked()`, TimeTrack >= 2.8), asked with the task's scope and the entry's day.
     */
    public function testAnOwnerlessEntryAsksTimeTracksOwnRule(): void
    {
        $day  = new DateTimeImmutable('2026-11-10');
        $open = new class {
            /** @var list<array{?string, string}> */
            public array $asked = [];

            public function isOwnerlessBlocked(?string $scopeKey, DateTimeInterface $startedAt): bool
            {
                $this->asked[] = [$scopeKey, $startedAt->format('Y-m-d')];

                return $scopeKey === 'org-on';
            }
        };
        self::assertFalse(TimeTrackTaskTimePeriodLock::ownerlessBlocked($open, 'org-off', $day), 'TimeTrack says open');
        self::assertTrue(TimeTrackTaskTimePeriodLock::ownerlessBlocked($open, 'org-on', $day), 'TimeTrack says blocked');
        self::assertSame([['org-off', '2026-11-10'], ['org-on', '2026-11-10']], $open->asked, 'the scope and the entry day are passed');

        $oneArgument = new class {
            public function isOwnerlessBlocked(?string $scopeKey): bool
            {
                return false;
            }
        };
        $optional = new class {
            public function isOwnerlessBlocked(?string $scopeKey, ?DateTimeInterface $startedAt = null): bool
            {
                return false;
            }
        };
        self::assertTrue(TimeTrackTaskTimePeriodLock::ownerlessBlocked($oneArgument, 'org-off', $day), 'another signature: fail closed');
        self::assertTrue(TimeTrackTaskTimePeriodLock::ownerlessBlocked($optional, 'org-off', $day), 'not the 2.8 signature: fail closed');
        self::assertTrue(TimeTrackTaskTimePeriodLock::ownerlessBlocked(new stdClass(), 'org-off', $day), 'TimeTrack < 2.8: fail closed');
    }

    /** Audit ZHA-L1: with the installed TimeTrack, and when asking fails, an ownerless entry stays locked. */
    public function testAnOwnerlessEntryFailsClosed(): void
    {
        $ownerless = new TestUser('', 'imported');
        $repo      = $this->repository([]);
        $guard     = new PeriodLockGuard($repo);
        $policy    = $this->createMock(TimesheetScopePolicyInterface::class);
        $policy->method('scopeKeyForUserTask')->willThrowException(new RuntimeException('policy down'));
        if (method_exists($guard, 'isOwnerlessBlocked')) {
            self::assertTrue((new TimeTrackTaskTimePeriodLock($guard, $policy, $repo))->isLocked($ownerless, 'task-1', null, new DateTimeImmutable('2026-11-10')), 'a throw: blocked');

            return;
        }
        self::assertTrue((new TimeTrackTaskTimePeriodLock($guard, null, $repo))->isLocked($ownerless, 'task-1', null, new DateTimeImmutable('2026-11-10')), 'TimeTrack < 2.8: blocked');
        self::assertTrue((new TimeTrackTaskTimePeriodLock($guard, $policy, $repo))->isLocked($ownerless, 'task-1', null, new DateTimeImmutable('2026-11-10')), 'a throw: blocked');
    }

    /** Audit MV-B-L1: the entry's calendar day against the period, whatever the timesheet's zone (UTC+13 here). */
    public function testTheDayIsComparedInEveryTimeZone(): void
    {
        $user = new TestUser('7', 'ana@example.com');
        $repo = $this->repository([$this->lockedWeek($user, 'Pacific/Auckland')]);
        $lock = new TimeTrackTaskTimePeriodLock(new PeriodLockGuard($repo), null, $repo);

        self::assertTrue($lock->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-15 00:00', new DateTimeZone('UTC'))), 'the Sunday of the locked week');
        self::assertTrue($lock->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-09 00:00', new DateTimeZone('Pacific/Kiritimati'))), 'its Monday, logged in UTC+14');
        self::assertFalse($lock->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-16 00:00', new DateTimeZone('UTC'))), 'the next Monday');
        self::assertFalse($lock->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-08 00:00', new DateTimeZone('Pacific/Auckland'))), 'the Sunday before');
    }

    /** Audit MV-B-L2: with a store that has one, the timesheets are read with the locking read of a move. */
    public function testALockingStoreIsReadWithItsLockingRead(): void
    {
        $user = new TestUser('7', 'ana@example.com');
        $repo = $this->createMockForIntersectionOfInterfaces([TimesheetRepositoryInterface::class, LockingGuardTimesheetRepositoryInterface::class]);
        $repo->expects(self::never())->method('findGuarding');
        $repo->expects(self::once())->method('findGuardingForMove')->with('7', null, '2026-11-10', '2026-11-10')->willReturn([$this->lockedWeek($user, 'UTC')]);

        self::assertTrue((new TimeTrackTaskTimePeriodLock(new PeriodLockGuard($repo), null, $repo))->isLocked($user, 'task-1', null, new DateTimeImmutable('2026-11-10')));
    }

    private function lockedWeek(TestUser $user, string $timezone): Timesheet
    {
        $timesheet = new Timesheet($user, '7', 'org-a', Period::fromKey(TimesheetPeriodKind::Week, '2026-W46'), $timezone, new DateTimeImmutable('2026-11-09'));
        $timesheet->applyLock(new DateTimeImmutable('2026-11-16'), TimesheetLockReason::Manual);

        return $timesheet;
    }

    /**
     * @param list<Timesheet> $timesheets
     */
    private function repository(array $timesheets): TimesheetRepositoryInterface
    {
        $repo = $this->createMock(TimesheetRepositoryInterface::class);
        $repo->method('findGuarding')->willReturnCallback(static fn (string $ownerId): array => $ownerId === '7' ? $timesheets : []);

        return $repo;
    }

    /**
     * TimeTrack's scope port of the installed TimeTrack: its 1.x service (TimeTrack ^1.23) or the framework-free policy
     * (TimeTrack 2.0), answering `$scope` for `$user`.
     */
    private function scopes(TestUser $user, string $scope, ?int $calls = null): TimesheetScopeProviderInterface|TimesheetScopePolicyInterface
    {
        if (interface_exists(TimesheetScopeProviderInterface::class)) {
            $scopes = $this->createMock(TimesheetScopeProviderInterface::class);
            ($calls === null ? $scopes->method('scopeKeyForTask') : $scopes->expects(self::exactly($calls))->method('scopeKeyForTask'))
                ->willReturnCallback(static fn (object $who): ?string => $who === $user ? $scope : null);

            return $scopes;
        }
        $scopes = $this->createMock(TimesheetScopePolicyInterface::class);
        ($calls === null ? $scopes->method('scopeKeyForUserTask') : $scopes->expects(self::exactly($calls))->method('scopeKeyForUserTask'))
            ->willReturnCallback(static fn (TimeTrackUserRef $who): ?string => $who->user() === $user ? $scope : null);

        return $scopes;
    }
}
