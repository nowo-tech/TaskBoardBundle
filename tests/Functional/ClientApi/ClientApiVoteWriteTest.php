<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;

/**
 * Since 3.22.0 (Beacon Desktop): `PUT` / `DELETE /api/task-board/v1/tasks/{id}/vote` (scope `task-board:write`, the right
 * to vote, idempotent, the write budget), their refusals in the client's shape, `votesEnabled` on the board,
 * `permissions.canVote` on cards and detail, and `sort=votes` (alias `order_by=votes`).
 */
final class ClientApiVoteWriteTest extends ClientApiTestCase
{
    private TaskBoard $board;

    private Task $first;

    private Task $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->board = $this->board('Feedback', tenantKey: 'tenant-a');
        $this->board->setVotesEnabled(true);
        $this->em->flush();
        $this->first  = $this->task($this->board, 'Dark mode');
        $this->second = $this->task($this->board, 'Export to CSV');
    }

    private function archive(Task $task): void
    {
        $fresh = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $fresh);
        $fresh->archive();
        $this->em->flush();
    }

    public function testVoteAndTakeTheVoteBackAreIdempotent(): void
    {
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['ok' => true, 'votes' => 1, 'voted' => true], $this->json());
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['ok' => true, 'votes' => 1, 'voted' => true], $this->json(), 'voting twice is the same answer');

        $this->call('DELETE', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['ok' => true, 'votes' => 0, 'voted' => false], $this->json());
        $this->call('DELETE', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['ok' => true, 'votes' => 0, 'voted' => false], $this->json(), 'taking back a vote there is none is the same answer');
    }

    public function testAnIdempotencyKeyReplaysTheAnswerAndAnotherRequestWithTheKeyIsRefused(): void
    {
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote', null, ['HTTP_IDEMPOTENCY_KEY' => 'vote-1']);
        self::assertSame(['ok' => true, 'votes' => 1, 'voted' => true], $this->json());
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote', null, ['HTTP_IDEMPOTENCY_KEY' => 'vote-1']);
        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Idempotency-Replayed', 'true');
        self::assertSame(['ok' => true, 'votes' => 1, 'voted' => true], $this->json());

        $this->call('PUT', '/tasks/' . $this->second->getId() . '/vote', null, ['HTTP_IDEMPOTENCY_KEY' => 'vote-1']);
        $this->assertError(409, 'idempotency_mismatch');
    }

    public function testTheWriteBudgetAndThePersonsBudgetAnswer429(): void
    {
        ApiTestHost::$refuseKind = 'write';
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(429, 'rate_limited');
        self::assertSame(['ok' => false, 'error' => 'rate_limited', 'request_id' => null], $this->json());
        $this->call('DELETE', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(429, 'rate_limited');
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));

        ApiTestHost::$refuseKind = null;
        ApiTestHost::$kinds      = [];
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseIsSuccessful();
        self::assertSame(['write'], ApiTestHost::$kinds);

        ApiTestHost::$tokenLimitAccepts = false;
        $this->call('PUT', '/tasks/' . $this->second->getId() . '/vote');
        $this->assertError(429, 'rate_limited');
    }

    public function testAReadTokenMayNotVote(): void
    {
        $this->clientToken([TaskClientPrincipal::SCOPE_READ]);
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(403, 'insufficient_scope');
        self::assertSame('Bearer error="insufficient_scope", scope="task-board:write"', $this->client->getResponse()->headers->get('WWW-Authenticate'));
        $this->call('DELETE', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(403, 'insufficient_scope');
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));

        // A write-only token may vote (the scope is the route's).
        $this->clientToken([TaskClientPrincipal::SCOPE_WRITE]);
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseIsSuccessful();
    }

    public function testACardTheTokenCannotSeeIsNotFoundWhateverItsState(): void
    {
        $this->call('PUT', '/tasks/no-such-task/vote');
        $this->assertError(404, 'not_found');
        $this->call('PUT', '/tasks/bad%20id/vote');
        $this->assertError(404, 'not_found');
        $this->call('DELETE', '/tasks/' . $this->first->getId() . '/vote', context: 'org:acme');
        $this->assertError(404, 'not_found');

        // A card of another person's board: the same answer as an unknown one, also with votes off.
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $events->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            $event->deny();
        });
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(404, 'not_found');
        self::assertSame(['ok' => false, 'error' => 'not_found', 'request_id' => null], $this->json());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));
    }

    public function testABoardWithVotesOffAndAnArchivedCardAreRefusedWith409(): void
    {
        $plain = $this->task($this->board('Plain', tenantKey: 'tenant-a'), 'Plain task');
        $this->call('PUT', '/tasks/' . $plain->getId() . '/vote');
        $this->assertError(409, 'votes_disabled');
        $this->call('DELETE', '/tasks/' . $plain->getId() . '/vote');
        $this->assertError(409, 'votes_disabled');
        self::assertSame(['ok' => false, 'error' => 'votes_disabled', 'request_id' => null], $this->json());

        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        self::assertResponseIsSuccessful();
        $this->archive($this->first);
        $this->call('PUT', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(409, 'task_archived');
        $this->call('DELETE', '/tasks/' . $this->first->getId() . '/vote');
        $this->assertError(409, 'task_archived');
        self::assertSame(['ok' => false, 'error' => 'task_archived', 'request_id' => null], $this->json());
        // An archived card keeps its vote.
        $this->call('GET', '/tasks/' . $this->first->getId());
        self::assertSame([1, true], [$this->json()['task']['votes'], $this->json()['task']['voted']]);
    }

    public function testTheBoardCarriesVotesEnabledAndTheCardsAndDetailCanVote(): void
    {
        $plain = $this->board('Plain', tenantKey: 'tenant-a');
        $off   = $this->task($plain, 'Plain task');

        $this->call('GET', '/boards/' . $this->board->getId());
        self::assertTrue($this->json()['board']['votesEnabled']);
        $this->call('GET', '/boards/' . $plain->getId());
        self::assertFalse($this->json()['board']['votesEnabled']);
        $this->call('GET', '/boards');
        self::assertSame(['Feedback' => true, 'Plain' => false], array_column(array_map(static fn (array $board): array => ['t' => $board['title'], 'v' => $board['votesEnabled']], $this->json()['boards']), 'v', 't'));

        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks');
        foreach ($this->json()['tasks'] as $card) {
            self::assertTrue($card['permissions']['canVote']);
        }
        $this->call('GET', '/tasks/' . $this->first->getId());
        self::assertTrue($this->json()['task']['permissions']['canVote']);
        self::assertArrayHasKey('canEdit', $this->json()['task']['permissions']);
        $this->call('GET', '/tasks/' . $off->getId());
        self::assertFalse($this->json()['task']['permissions']['canVote']);
        self::assertSame([null, false], [$this->json()['task']['votes'], $this->json()['task']['voted']]);

        $this->archive($this->first);
        $this->call('GET', '/tasks/' . $this->first->getId());
        self::assertFalse($this->json()['task']['permissions']['canVote']);

        // A read-only token sees no vote button: it cannot write.
        $this->clientToken([TaskClientPrincipal::SCOPE_READ]);
        $this->call('GET', '/tasks/' . $this->second->getId());
        self::assertFalse($this->json()['task']['permissions']['canVote']);
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks');
        self::assertSame([false], array_column(array_column($this->json()['tasks'], 'permissions'), 'canVote'));
    }

    public function testTheListSortsByVotesAndOnlyCountsBoardsWithVotesOn(): void
    {
        $third = $this->task($this->board, 'Third');
        foreach ([$this->second, $third] as $task) {
            $this->call('PUT', '/tasks/' . $task->getId() . '/vote');
        }
        $this->clientToken(email: 'second@example.com', token: 'second-token');
        $this->user('second@example.com');
        $this->call('PUT', '/tasks/' . $third->getId() . '/vote', token: 'second-token');
        self::assertSame(2, $this->json()['votes']);

        foreach (['sort', 'order_by'] as $parameter) {
            $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?' . $parameter . '=votes');
            self::assertResponseIsSuccessful();
            self::assertSame(['Third', 'Export to CSV', 'Dark mode'], array_column($this->json()['tasks'], 'title'));
        }
        // Paged by a cursor of the same sort.
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?sort=votes&limit=1');
        self::assertSame(['Third'], array_column($this->json()['tasks'], 'title'));
        $cursor = $this->json()['nextCursor'];
        self::assertIsString($cursor);
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?sort=votes&limit=2&cursor=' . rawurlencode($cursor));
        self::assertSame(['Export to CSV', 'Dark mode'], array_column($this->json()['tasks'], 'title'));
        self::assertNull($this->json()['nextCursor']);

        // Both given must agree; an unknown value is refused.
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?sort=votes&order_by=due');
        $this->assertError(400, 'invalid_field');
        self::assertSame('order_by', $this->json()['field']);
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?sort=votes&order_by=votes');
        self::assertResponseIsSuccessful();
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?order_by=nonsense');
        $this->assertError(400, 'invalid_field');

        // Votes cast before a board switched voting off no longer order it: the default order (by id) applies.
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $board->setVotesEnabled(false);
        $this->em->flush();
        $this->call('GET', '/boards/' . $this->board->getId() . '/tasks?sort=votes');
        $ids    = array_column($this->json()['tasks'], 'id');
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids);
    }
}
