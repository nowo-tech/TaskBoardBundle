<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Votes;

use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\Api\ApiTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;

use function array_column;

/**
 * Since 3.21.0: votes through the Task API — `PUT` / `DELETE /v2/task/{id}/vote`, `votes` and `voted` on the task, and
 * `order_by=votes` (with `reverse=true`: most votes first). The same tokens as the other writes: a token that may comment
 * may vote; a board with votes off and an archived task answer 409.
 */
final class TaskVoteApiTest extends ApiTestCase
{
    private TaskBoard $board;

    private Task $first;

    private Task $second;

    protected function setUp(): void
    {
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $this->board          = $this->board('Feedback', tenantKey: 'tenant-a');
        $this->board->setVotesEnabled(true);
        $this->em->flush();
        $this->first  = $this->task($this->board, 'Dark mode');
        $this->second = $this->task($this->board, 'Export to CSV');
        $this->issueToken();
    }

    public function testVoteAndTakeTheVoteBackAreIdempotent(): void
    {
        $this->send('PUT', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        self::assertResponseIsSuccessful();
        self::assertSame(['votes' => 1, 'voted' => true], $this->json());
        $this->send('PUT', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        self::assertSame(['votes' => 1, 'voted' => true], $this->json(), 'voting twice is the same answer');

        $this->send('DELETE', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        self::assertSame(['votes' => 0, 'voted' => false], $this->json());
        $this->send('DELETE', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        self::assertSame(['votes' => 0, 'voted' => false], $this->json(), 'taking back a vote there is none is the same answer');
    }

    public function testTheTaskCarriesItsVotesAndTheListSortsByThem(): void
    {
        $this->send('PUT', '/api/tasks/v2/task/' . $this->second->getId() . '/vote');
        $this->get('/api/tasks/v2/task/' . $this->second->getId());
        self::assertSame([1, true], [$this->json()['votes'], $this->json()['voted']]);
        $this->get('/api/tasks/v2/task/' . $this->first->getId());
        self::assertSame([0, false], [$this->json()['votes'], $this->json()['voted']]);

        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?order_by=votes&reverse=true');
        self::assertResponseIsSuccessful();
        self::assertSame(['Export to CSV', 'Dark mode'], array_column($this->listOf('tasks'), 'name'));
        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?order_by=votes');
        self::assertSame(['Dark mode', 'Export to CSV'], array_column($this->listOf('tasks'), 'name'));
        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?order_by=nonsense');
        $this->assertRefused(400, 'INPUT_002');
    }

    /** Audit ZLG-I-1: votes cast before a board switched voting off no longer order it. */
    public function testOrderByVotesIgnoresTheVotesOfABoardWithVotesOff(): void
    {
        $this->send('PUT', '/api/tasks/v2/task/' . $this->second->getId() . '/vote');
        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?order_by=votes&reverse=true');
        self::assertSame(['Export to CSV', 'Dark mode'], array_column($this->listOf('tasks'), 'name'));

        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $board->setVotesEnabled(false);
        $this->em->flush();
        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?order_by=votes&reverse=true');
        $byVotes = array_column($this->listOf('tasks'), 'name');
        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?order_by=id&reverse=true');
        self::assertSame(array_column($this->listOf('tasks'), 'name'), $byVotes, 'with votes off the order is the default one');
    }

    public function testABoardWithVotesOffShowsNoVotesAndTakesNone(): void
    {
        $other = $this->board('Plain', tenantKey: 'tenant-a');
        $task  = $this->task($other, 'Plain task');

        $this->get('/api/tasks/v2/task/' . $task->getId());
        self::assertArrayNotHasKey('votes', $this->json());
        self::assertArrayNotHasKey('voted', $this->json());
        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId() . '/vote');
        $this->assertRefused(409, 'VOTE_001');
    }

    public function testAnArchivedTaskKeepsItsVotes(): void
    {
        $this->send('PUT', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        $task = $this->em->find(Task::class, $this->first->getId());
        self::assertInstanceOf(Task::class, $task);
        $task->archive();
        $this->em->flush();

        $this->send('DELETE', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        $this->assertRefused(409, 'VOTE_002');
        $this->get('/api/tasks/v2/task/' . $this->first->getId());
        self::assertSame(1, $this->json()['votes']);
    }

    public function testAReadTokenCannotVoteAndAnotherProjectIsNotFound(): void
    {
        $this->issueToken(TaskApiLevel::Read);
        $this->send('PUT', '/api/tasks/v2/task/' . $this->first->getId() . '/vote');
        $this->assertRefused(403, 'TOKEN_001');

        $this->issueToken(TaskApiLevel::Tasks);
        $this->send('PUT', '/api/tasks/v2/task/no-such-task/vote');
        $this->assertRefused(404, 'ACCESS_001');
    }
}
