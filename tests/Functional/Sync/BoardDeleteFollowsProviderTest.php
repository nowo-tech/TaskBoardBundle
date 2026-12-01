<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Form\TaskBoardDeleteFormType;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;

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
}
