<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Security;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdicts;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;

use function array_filter;
use function array_unique;
use function array_values;
use function count;
use function in_array;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS, FrankenPHP worker mode with kernel reset off): the board verdicts of one request
 * never answer the next one. One kernel (no reboot between requests) serves two users in a row; the host's listener
 * grants the board to the first and denies it to the second, and each request asks the host once per board, however
 * many rows the page draws.
 */
final class BoardAccessVerdictsWorkerTest extends FunctionalTestCase
{
    private AppUser $denied;

    /** @var list<string> user email per BOARD_ACCESS_CHECK view event */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->denied = $this->user('denied@example.com');
        $deniedId     = $this->denied->getId();
        $dispatcher   = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event) use ($deniedId): void {
            $subject = $event->getSubject();
            if ($event->getAction() !== BoardAccessCheckEvent::ACTION_VIEW || !$subject instanceof AppUser) {
                return;
            }
            $this->asked[] = $subject->getEmail();
            $subject->getId() === $deniedId ? $event->deny() : $event->grant();
        });
    }

    public function testTwoUsersInARowOnOneKernelGetTheirOwnVerdicts(): void
    {
        $board  = $this->boardWith(30);
        $kernel = self::$kernel;

        $this->login($this->owner);
        $this->list($board);
        self::assertResponseIsSuccessful();
        $ownerAsks = $this->asked;
        self::assertNotEmpty($ownerAsks);
        self::assertLessThanOrEqual(3, $this->askedFor('owner@example.com'), 'once per board and default, not once per row');

        $this->asked = [];
        $this->login($this->denied);
        $this->list($board);
        self::assertTrue(in_array($this->client->getResponse()->getStatusCode(), [403, 404], true), 'the first user\'s verdict does not answer the second');
        self::assertContains('denied@example.com', $this->asked);
        self::assertSame($kernel, self::$kernel, 'the same kernel served both requests');

        $this->asked = [];
        $this->login($this->owner);
        $this->list($board);
        self::assertResponseIsSuccessful();
        self::assertSame(['owner@example.com'], array_values(array_unique($this->asked)));

        // Nothing outlives the request: the verdicts live in its attributes only.
        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        self::assertNull($stack->getMainRequest()?->attributes->get(TaskBoardAccessVerdicts::ATTRIBUTE));
    }

    public function testTheRowsDoNotAddEvents(): void
    {
        $small = $this->boardWith(2);
        $big   = $this->boardWith(40);
        $this->login($this->owner);

        $this->list($small);
        $few         = $this->askedFor('owner@example.com');
        $this->asked = [];
        $this->list($big);
        self::assertSame($few, $this->askedFor('owner@example.com'));
    }

    private function boardWith(int $tasks): TaskBoard
    {
        $board = $this->board('Board ' . $tasks);
        for ($i = 0; $i < $tasks; ++$i) {
            $this->task($board, 'Task ' . $i, column: $i % 3, position: $i);
        }

        return $board;
    }

    private function list(TaskBoard $board): void
    {
        $this->em->clear();
        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '/list');
    }

    private function askedFor(string $email): int
    {
        return count(array_filter($this->asked, static fn (string $asked): bool => $asked === $email));
    }
}
