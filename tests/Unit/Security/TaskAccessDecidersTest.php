<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Security;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskAccessDeciders;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessBatchInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskBoardTeamMembershipResolverInterface;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function array_map;
use function array_slice;
use function count;
use function range;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the view / edit decisions of a page's tasks — one call of the host's
 * TaskBoardAccessBatchInterface per 500 tasks (final for them, deny by default), the checker for any other task.
 */
final class TaskAccessDecidersTest extends TestCase
{
    private TestUser $owner;

    private TaskBoard $board;

    protected function setUp(): void
    {
        $this->owner = new TestUser('1', 'owner@example.com');
        $this->board = new TaskBoard('Board', 'board', $this->owner);
    }

    public function testWithoutTheHookEveryTaskGoesThroughTheChecker(): void
    {
        $denied     = new Task($this->board, 'Denied', $this->owner);
        $open       = new Task($this->board, 'Open', $this->owner);
        $dispatcher = new EventDispatcher();
        $events     = 0;
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use ($denied, &$events): void {
            ++$events;
            if ($event->getTaskId() === $denied->getId()) {
                $event->deny();
            }
        });
        $deciders = new TaskAccessDeciders($this->checker($dispatcher));

        $edit = $deciders->edit($this->owner, $this->board, [$denied, $open]);
        self::assertSame([false, true], [$edit($denied), $edit($open)]);
        $view = $deciders->view($this->owner, $this->board, [$denied, $open]);
        self::assertSame([false, true], [$view($denied), $view($open)]);
        self::assertSame(4, $events);
        self::assertFalse($deciders->hasHook());
        self::assertNull($deciders->viewIds($this->owner, $this->board, [$open->getId()]));
    }

    public function testTheHookDecidesThePageInChunksAndIsFinalForIt(): void
    {
        $tasks   = array_map(fn (int $i): Task => new Task($this->board, 'T' . $i, $this->owner), range(1, 501));
        $allowed = [$tasks[0]->getId(), $tasks[500]->getId(), 'unknown-id'];
        $batch   = new class($allowed) implements TaskBoardAccessBatchInterface {
            /** @var list<int> */
            public array $calls = [];

            /** @param list<string> $allowed */
            public function __construct(private readonly array $allowed)
            {
            }

            public function canViewMany(object $user, TaskBoard $board, array $taskIds): array
            {
                $this->calls[] = count($taskIds);

                return array_slice($this->allowed, 0, 1);
            }

            public function canEditMany(object $user, TaskBoard $board, array $taskIds): array
            {
                $this->calls[] = count($taskIds);

                return $this->allowed;
            }
        };
        $dispatcher = new EventDispatcher();
        $events     = 0;
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function () use (&$events): void {
            ++$events;
        });
        $deciders = new TaskAccessDeciders($this->checker($dispatcher), $batch);

        $edit = $deciders->edit($this->owner, $this->board, $tasks);
        self::assertSame([500, 1], $batch->calls);
        self::assertTrue($edit($tasks[0]));
        self::assertFalse($edit($tasks[1]), 'left out by the hook: refused');
        self::assertTrue($edit($tasks[500]));
        self::assertSame(0, $events, 'the hook is final for the page');
        // A task outside the page goes through the checker.
        self::assertTrue($edit(new Task($this->board, 'Elsewhere', $this->owner)));
        self::assertSame(1, $events);

        $view = $deciders->view($this->owner, $this->board, [$tasks[0], $tasks[1]]);
        self::assertSame([true, false], [$view($tasks[0]), $view($tasks[1])]);
        self::assertTrue($view(new Task($this->board, 'Other', $this->owner)));
        self::assertSame(2, $events);
        self::assertTrue($deciders->hasHook());

        // On a board the person may not view the hook is not asked: each task by the checker.
        $guest = new TestUser('2', 'guest@example.com');
        $calls = $batch->calls;
        self::assertNull($deciders->viewIds($guest, $this->board, [$tasks[0]->getId()]));
        self::assertFalse($deciders->view($guest, $this->board, [$tasks[0]])($tasks[0]));
        self::assertFalse($deciders->edit($guest, $this->board, [$tasks[0]])($tasks[0]));
        self::assertSame($calls, $batch->calls);
    }

    private function checker(EventDispatcher $dispatcher): TaskBoardResourceAccessChecker
    {
        return new TaskBoardResourceAccessChecker(
            $this->createStub(TeamMemberRepositoryInterface::class),
            $this->createStub(TaskBoardTeamMembershipResolverInterface::class),
            null,
            $dispatcher,
        );
    }
}
