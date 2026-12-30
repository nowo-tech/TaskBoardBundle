<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Security;

use Nowo\TaskBoardBundle\Dto\BoardAccessVerdictMemo;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdicts;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdictsFlushListener;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskBoardTeamMembershipResolverInterface;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the BOARD_ACCESS_CHECK view verdicts kept in the main request's attributes — one
 * event per user and board for a page of many cards, dropped on a new token and after a flush; nothing without a request
 * or for a user without an id, and the manage / column / import / connection decisions are never kept.
 */
final class TaskBoardAccessVerdictsTest extends TestCase
{
    private TestUser $owner;

    private TaskBoard $board;

    private EventDispatcher $dispatcher;

    private int $events = 0;

    private bool $readOnly = true;

    protected function setUp(): void
    {
        $this->owner      = new TestUser('1', 'owner@example.com');
        $this->board      = new TaskBoard('Board', 'board', $this->owner);
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event): void {
            ++$this->events;
            if ($this->readOnly && $event->getAction() === BoardAccessCheckEvent::ACTION_VIEW) {
                $event->markReadOnly();
            }
        });
    }

    public function testTheMemoAnswersOnlyForItsToken(): void
    {
        $token = new UsernamePasswordToken($this->owner, 'main');
        $memo  = new BoardAccessVerdictMemo($token);
        self::assertTrue($memo->isFor($token));
        self::assertFalse($memo->isFor(null));
        self::assertFalse($memo->isFor(new UsernamePasswordToken($this->owner, 'main')));
        self::assertNull($memo->get('k'));
        self::assertSame([true, false], $memo->set('k', [true, false]));
        self::assertSame([true, false], $memo->get('k'));

        $anonymous = new BoardAccessVerdictMemo(null);
        self::assertTrue($anonymous->isFor(null));
        self::assertFalse($anonymous->isFor($token));
    }

    public function testOneViewEventPerRequestForManyCards(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());
        $tokens   = new TokenStorage();
        $verdicts = new TaskBoardAccessVerdicts($stack, $tokens);
        $checker  = $this->checker($verdicts);
        $tasks    = [new Task($this->board, 'A', $this->owner), new Task($this->board, 'B', $this->owner), new Task($this->board, 'C', $this->owner)];

        foreach ($tasks as $task) {
            self::assertTrue($checker->canViewTask($this->owner, $task));
            self::assertFalse($checker->canEditTask($this->owner, $task), 'the read-only verdict is kept too');
        }
        self::assertTrue($checker->canViewBoard($this->owner, $this->board));
        self::assertSame(1, $this->events);
        // The board view decider keeps its own verdict (its own default), once.
        $decide = $checker->boardViewDecider($this->owner);
        self::assertTrue($decide($this->board));
        self::assertTrue($decide($this->board));
        self::assertSame(2, $this->events);

        // A flush drops them.
        (new TaskBoardAccessVerdictsFlushListener($verdicts))->postFlush();
        self::assertTrue($checker->canViewBoard($this->owner, $this->board));
        self::assertSame(3, $this->events);

        // A new token (log in, switch user) drops them.
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main'));
        self::assertTrue($checker->canViewBoard($this->owner, $this->board));
        self::assertTrue($checker->canViewBoard($this->owner, $this->board));
        self::assertSame(4, $this->events);

        // Another user, another verdict.
        self::assertFalse($checker->canViewBoard(new TestUser('2', 'other@example.com'), $this->board));
        self::assertSame(5, $this->events);

        // The manage decisions are asked every time (a write asks them again under its lock).
        $this->readOnly = false;
        (new TaskBoardAccessVerdictsFlushListener($verdicts))->postFlush();
        self::assertTrue($checker->canManageBoard($this->owner, $this->board));
        self::assertTrue($checker->canManageBoard($this->owner, $this->board));
        self::assertSame(8, $this->events);
    }

    /** Audit ZRZ-L1: person 1 and service account 1 are two users. */
    public function testTwoKindsOfUserWithTheSameIdDoNotShareAVerdict(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());
        $checker = $this->checker(new TaskBoardAccessVerdicts($stack));
        $account = new class {
            public function getId(): string
            {
                return '1';
            }
        };
        $this->dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($account): void {
            if ($event->getSubject() === $account) {
                $event->deny();
            }
        });

        self::assertTrue($checker->canViewBoard($this->owner, $this->board));
        self::assertFalse($checker->canViewBoard($account, $this->board));
        self::assertTrue($checker->canViewBoard($this->owner, $this->board));
        self::assertSame(2, $this->events);
    }

    public function testNothingIsKeptWithoutARequestOrForAUserWithoutAnId(): void
    {
        $stack    = new RequestStack();
        $verdicts = new TaskBoardAccessVerdicts($stack);
        $checker  = $this->checker($verdicts);

        $checker->canViewBoard($this->owner, $this->board);
        $checker->canViewBoard($this->owner, $this->board);
        self::assertSame(2, $this->events);
        self::assertSame([false, true], $verdicts->remember('k', static fn (): array => [false, true]));
        $verdicts->forget();

        $stack->push(new Request());
        $checker->canViewBoard(new stdClass(), $this->board);
        $checker->canViewBoard(new stdClass(), $this->board);
        self::assertSame(4, $this->events);

        // Without the verdicts service, as before 3.35.0.
        $plain = $this->checker(null);
        $plain->canViewBoard($this->owner, $this->board);
        $plain->canViewBoard($this->owner, $this->board);
        self::assertSame(6, $this->events);
    }

    public function testTheMemoLivesInTheMainRequest(): void
    {
        $stack = new RequestStack();
        $main  = new Request();
        $stack->push($main);
        $stack->push(new Request());
        $verdicts = new TaskBoardAccessVerdicts($stack);

        self::assertSame([true, true], $verdicts->remember('k', static fn (): array => [true, true]));
        self::assertSame([true, true], $verdicts->remember('k', static fn (): array => [false, false]));
        self::assertInstanceOf(BoardAccessVerdictMemo::class, $main->attributes->get(TaskBoardAccessVerdicts::ATTRIBUTE));
        $verdicts->forget();
        self::assertFalse($main->attributes->has(TaskBoardAccessVerdicts::ATTRIBUTE));
        self::assertSame([false, false], $verdicts->remember('k', static fn (): array => [false, false]));
    }

    private function checker(?TaskBoardAccessVerdicts $verdicts): TaskBoardResourceAccessChecker
    {
        return new TaskBoardResourceAccessChecker(
            $this->createStub(TeamMemberRepositoryInterface::class),
            $this->createStub(TaskBoardTeamMembershipResolverInterface::class),
            null,
            $this->dispatcher,
            verdicts: $verdicts,
        );
    }
}
