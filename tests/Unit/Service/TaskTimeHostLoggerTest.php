<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Service;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTimeLoggedEvent;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Service\TaskChangeRecorder;
use Nowo\TaskBoardBundle\Service\TaskTimeHostLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeHostRow;
use Nowo\TaskBoardBundle\Service\TaskTimeHostStoreInterface;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\ValueObject\TaskSnapshot;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function array_fill;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): Log time into the host's store.
 */
final class TaskTimeHostLoggerTest extends TestCase
{
    public function testALogGoesToTheStoreWithHistoryAndTheEventOfTheHostId(): void
    {
        $user  = new TestUser('7', 'ana');
        $board = new TaskBoard('Board', 'board', $user);
        $board->setTenantKey('tenant-a');
        $task  = new Task($board, 'Task', $user);
        $store = $this->createMock(TaskTimeHostStoreInterface::class);
        $store->expects(self::once())->method('log')
            ->with(self::callback(static fn (TaskSnapshot $s): bool => $s->id === $task->getId() && $s->tenantKey === 'tenant-a'), $user, 45, self::callback(static fn (DateTimeImmutable $d): bool => $d->format('Y-m-d H:i:s') === '2026-11-04 00:00:00'), 'Pairing', false)
            ->willReturn('tt-9');
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->expects(self::once())->method('save')->with($task);
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(self::once())->method('dispatch')
            ->with(self::callback(static fn (TaskTimeLoggedEvent $e): bool => [$e->entryId, $e->taskId, $e->boardId, $e->tenantKey, $e->userId, $e->actorId, $e->minutes, $e->loggedOn] === ['tt-9', $task->getId(), $board->getId(), 'tenant-a', '7', '7', 45, '2026-11-04']), TaskBoardEvents::TASK_TIME_LOGGED)
            ->willReturnArgument(0);

        $logger = new TaskTimeHostLogger($store, $repo, new TaskChangeRecorder(), $dispatcher);
        self::assertSame('tt-9', $logger->log($task, $user, 45, new DateTimeImmutable('2026-11-04 15:30'), '  Pairing ', false));
        $row = $task->getChangeHistory()->last();
        self::assertNotFalse($row);
        self::assertSame([TaskChangeType::TimeLogged, '45', '2026-11-04'], [$row->getChangeType(), $row->getNewValue(), $row->getContext()]);
        self::assertSame(0, $task->getLoggedMinutes(), 'the bundle adds nothing to the task total');
        self::assertCount(0, $task->getTimeEntries());
    }

    public function testABlankNoteIsNoneAndNoDispatcherIsFine(): void
    {
        $user  = new stdClass();
        $task  = new Task(new TaskBoard('Board', 'board', $user), 'Task', $user);
        $store = $this->createMock(TaskTimeHostStoreInterface::class);
        $store->expects(self::exactly(2))->method('log')->with(self::anything(), $user, 10, self::anything(), null, null)->willReturn('x');
        $logger = new TaskTimeHostLogger($store, $this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder());

        self::assertSame('x', $logger->log($task, $user, 10, new DateTimeImmutable('2026-11-04'), '   '));
        self::assertSame('x', $logger->log($task, $user, 10, new DateTimeImmutable('2026-11-04')));
    }

    public function testARefusalWritesNothing(): void
    {
        $user  = new stdClass();
        $task  = new Task(new TaskBoard('Board', 'board', $user), 'Task', $user);
        $store = $this->createMock(TaskTimeHostStoreInterface::class);
        $store->method('log')->willThrowException(new TaskTimeLogRefusedException(TaskTimeLogRefusedException::TOO_OLD));
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->expects(self::never())->method('save');
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(self::never())->method('dispatch');
        $history = $task->getChangeHistory()->count();

        try {
            (new TaskTimeHostLogger($store, $repo, new TaskChangeRecorder(), $dispatcher))->log($task, $user, 10, new DateTimeImmutable('2026-01-01'));
            self::fail('refused');
        } catch (TaskTimeLogRefusedException $e) {
            self::assertSame('too_old', $e->errorCode);
        }
        self::assertSame($history, $task->getChangeHistory()->count());
    }

    public function testRowsAreOnlyRowsAndCutToTheLimit(): void
    {
        $user  = new stdClass();
        $task  = new Task(new TaskBoard('Board', 'board', $user), 'Task', $user);
        $row   = new TaskTimeHostRow('r', 'Ana', new DateTimeImmutable('2026-11-04'), 30, null, null, false, false, null, null);
        $rows  = [new stdClass(), ...array_fill(0, TaskTimeHostLogger::ROWS_LIMIT + 5, $row)];
        $store = $this->createMock(TaskTimeHostStoreInterface::class);
        $store->expects(self::once())->method('rows')->with(self::isInstanceOf(TaskSnapshot::class), $user, TaskTimeHostLogger::ROWS_LIMIT)->willReturn($rows);

        $listed = (new TaskTimeHostLogger($store, $this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->rows($task, $user);
        self::assertCount(TaskTimeHostLogger::ROWS_LIMIT, $listed);
        self::assertSame($row, $listed[0]);
    }

    /** Audit ZHA-L4: a row's action links stay only when local. */
    public function testOnlyLocalLinksAreKept(): void
    {
        $origin = 'https://app.example.com';
        foreach (['/time/1/void', '/time/1/void?x=1', 'https://app.example.com/time/1', 'HTTPS://APP.EXAMPLE.COM', 'https://app.example.com?x', 'https://app.example.com#x'] as $url) {
            self::assertSame($url, TaskTimeHostLogger::safeUrl($url, $origin), $url);
        }
        foreach ([null, '', '//evil.example/x', '/\\evil.example', '/a b', "/a\tb", 'javascript:alert(1)', 'relative/path', 'https://app.example.com.evil.example/x', 'https://app.example.com:8443/x', 'http://app.example.com/x', 'ftp://app.example.com/x'] as $url) {
            self::assertNull(TaskTimeHostLogger::safeUrl($url, $origin), (string) $url);
        }
        self::assertNull(TaskTimeHostLogger::safeUrl('https://app.example.com/x', null), 'no origin: only paths');

        $user  = new stdClass();
        $task  = new Task(new TaskBoard('Board', 'board', $user), 'Task', $user);
        $safe  = new TaskTimeHostRow('a', 'Ana', new DateTimeImmutable('2026-11-04'), 30, null, null, false, false, '/void/a', 'https://app.example.com/billable/a');
        $other = new TaskTimeHostRow('b', 'Ana', new DateTimeImmutable('2026-11-04'), 30, 'n', true, true, true, '//evil.example/void', 'javascript:alert(1)');
        $store = $this->createMock(TaskTimeHostStoreInterface::class);
        $store->method('rows')->willReturn([$safe, $other]);

        [$first, $second] = (new TaskTimeHostLogger($store, $this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->rows($task, $user, $origin);
        self::assertSame($safe, $first, 'a row with local links is kept as it is');
        self::assertSame(['b', null, null, 'n', true, true, true], [$second->id, $second->voidUrl, $second->billableUrl, $second->note, $second->billable, $second->voided, $second->locked]);
    }

    public function testTheRefusalCodes(): void
    {
        self::assertSame('invalid', (new TaskTimeLogRefusedException('made_up'))->errorCode);
        self::assertSame('invalid', (new TaskTimeLogRefusedException('made_up'))->getMessage());
        self::assertTrue((new TaskTimeLogRefusedException('period_locked'))->isPeriod());
        self::assertTrue((new TaskTimeLogRefusedException('period_submitted'))->isPeriod());
        self::assertFalse((new TaskTimeLogRefusedException('overlap'))->isPeriod());
        self::assertCount(8, TaskTimeLogRefusedException::CODES);
    }
}
