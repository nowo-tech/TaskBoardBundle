<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Exception\TaskLinkedToProviderException;
use Nowo\TaskBoardBundle\Form\TaskBoardDeleteFormType;
use Nowo\TaskBoardBundle\Service\TaskBoardDeleteContinuationInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Service\TerminateTaskBoardDeleteContinuation;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;

use function array_map;

/**
 * Since 3.11.0 (Beacon 2026-12-01): *Delete board* refuses a board that follows a provider (unlink it first), as the Task
 * API's `LIST_002`: the dialog says so and a posted confirmation erases nothing (409).
 */
final class BoardDeleteFollowsProviderTest extends SyncFunctionalTestCase
{
    public function testALinkedBoardIsNotDeleted(): void
    {
        $board = $this->board();
        $this->em->persist(new TaskBoardConnection($board, 'clickup', 'clickup', 'ref', self::LIST, 'Backlog', $this->owner));
        $this->em->flush();
        $this->login($this->owner);
        $path = '/tools/task-board/board/' . $board->getId() . '/delete';

        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Unlink it', $crawler->filter('[data-testid="nowo-task-board-delete-refused"]')->text());

        $this->client->request('POST', $path, ['task_board_delete' => ['confirmName' => 'Roadmap', '_token' => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID)]]);
        self::assertResponseStatusCodeSame(409);
        self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $board->getId()));
    }

    /**
     * Since 3.11.1 (audit ZGS-L2): a resumed eraser run (the host's `board.delete_continuation`, a Messenger handler) whose
     * board was linked to a provider meanwhile is refused before anything is touched; it never unlinks it silently.
     */
    public function testAResumedErasureOfABoardLinkedMeanwhileIsRefused(): void
    {
        $board = $this->board();
        $this->task($board, 'Kept');
        $this->em->persist(new TaskBoardConnection($board, 'clickup', 'clickup', 'ref', self::LIST, 'Backlog', $this->owner));
        $this->em->flush();
        $eraser = self::getContainer()->get(TaskBoardEraser::class);
        self::assertInstanceOf(TaskBoardEraser::class, $eraser);

        foreach ([true, false] as $deleteBoard) {
            try {
                $deleteBoard ? $eraser->deleteBoard($board, $this->owner, 200, new EraseCursor()) : $eraser->emptyBoard($board, $this->owner, 200, new EraseCursor());
                self::fail('A resumed run of a linked board is refused.');
            } catch (TaskLinkedToProviderException $refused) {
                self::assertSame('Board ' . $board->getId() . ' was linked to a provider after its erasure started.', $refused->getMessage());
            }
        }
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(Task::class)->findAll());
        self::assertInstanceOf(TaskBoardConnection::class, $this->connectionOf($board));
    }

    /**
     * Since 3.11.1 (audit ZGN-L4): a board linked to a provider after the delete was confirmed stops the continuation
     * before its next slice (which would unlink it silently): a warning, the tasks and the link stay.
     */
    public function testTheContinuationStopsWhenTheBoardWasLinkedMeanwhile(): void
    {
        $board = $this->board();
        $this->task($board, 'Kept');
        $continuation = self::getContainer()->get(TaskBoardDeleteContinuationInterface::class);
        self::assertInstanceOf(TerminateTaskBoardDeleteContinuation::class, $continuation);
        $continuation->schedule($board, $this->owner, new EraseCursor());
        $this->em->persist(new TaskBoardConnection($board, 'clickup', 'clickup', 'ref', self::LIST, 'Backlog', $this->owner));
        $this->em->flush();

        $continuation->onTerminate();
        $lines = array_map(static fn (array $record): string => $record['level'] . ' ' . $record['message'], $this->logger()->records);
        self::assertContains('warning TaskBoard: a board deletion stopped after the response: the board was linked to a provider meanwhile; unlink it and delete it again.', $lines);
        $this->em->clear();
        self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $board->getId()));
        self::assertCount(1, $this->em->getRepository(Task::class)->findAll());
        self::assertInstanceOf(TaskBoardConnection::class, $this->connectionOf($board));
    }
}
