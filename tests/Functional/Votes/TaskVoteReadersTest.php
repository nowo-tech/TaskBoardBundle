<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Votes;

use Nowo\TaskBoardBundle\Controller\TaskVoteController;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Audit ZLG (3.21.0): voting takes the comment right, as the Task API does — a reader of a host that turned
 * `comments.readers_can_comment` off sees the button disabled and the vote route answers 403 — and a board that switches
 * votes off between the check and the vote says so (not "archived").
 */
final class TaskVoteReadersTest extends FunctionalTestCase
{
    private TaskBoard $board;

    private Task $task;

    private AppUser $reader;

    protected function tearDown(): void
    {
        PredictableCsrfTokenManager::$onValidate = null;
        parent::tearDown();
    }

    public function testAReaderWhoMayNotCommentSeesTheButtonDisabledAndCannotVote(): void
    {
        self::$taskBoardConfig = ['comments' => ['readers_can_comment' => false]];
        $this->start();

        $this->login($this->reader);
        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $this->board->getId() . '?view=board');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-vote"][disabled]'));
        $this->post();
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));

        // An editor of the board still votes.
        $this->login($this->owner);
        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $this->board->getId() . '?view=board');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-vote"]:not([disabled])'));
        $this->post();
        self::assertResponseRedirects();
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));
    }

    public function testAReaderVotesWhenReadersMayComment(): void
    {
        $this->start();

        $this->login($this->reader);
        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $this->board->getId() . '?view=board');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-vote"]:not([disabled])'));
        $this->post();
        self::assertResponseRedirects();
    }

    public function testVotesSwitchedOffBetweenTheCheckAndTheVoteSayVotingIsOff(): void
    {
        $this->start();
        $this->login($this->owner);
        $em      = $this->em;
        $boardId = $this->board->getId();
        // The board's state changes after the controller's checks and before its write (another request, another worker).
        PredictableCsrfTokenManager::$onValidate = static function () use ($em, $boardId): void {
            $board = $em->find(TaskBoard::class, $boardId);
            if ($board instanceof TaskBoard) {
                $board->setVotesEnabled(false);
            }
        };

        $this->post();
        self::assertResponseRedirects();
        $session = $this->client->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        self::assertSame(['error' => ['task_board.vote.flash.disabled']], $session->getFlashBag()->all());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));
    }

    private function start(): void
    {
        self::ensureKernelShutdown();
        $this->setUp();
        $this->reader = $this->user('reader@example.com');
        $this->board  = $this->board('Feedback');
        $this->board->setVotesEnabled(true);
        $this->em->flush();
        $this->task = $this->task($this->board, 'Dark mode');
        $readerId   = $this->reader->getId();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($readerId): void {
            $subject = $event->getSubject();
            if ($subject instanceof AppUser && $subject->getId() === $readerId) {
                $event->grant();
                $event->markReadOnly();
            }
        });
    }

    private function post(): void
    {
        $this->client->request('POST', '/tools/task-board/task/' . $this->task->getId() . '/vote', ['_token' => PredictableCsrfTokenManager::value(TaskVoteController::CSRF_TOKEN_ID), 'vote' => 'up']);
    }
}
