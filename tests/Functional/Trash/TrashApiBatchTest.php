<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTaskOperations;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\TaskApiWhere;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Tests\Functional\Api\ApiTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\SyncFunctionalTestCase;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function array_fill;
use function array_keys;
use function array_map;
use function count;
use function strtoupper;

/**
 * Since 3.17.0 (TB-TRASH-BATCH): `POST /v2/task/trash` moves up to 50 tasks of one list to the trash in one batch, all
 * or nothing — every id is checked (exact ids, REQ-SEC-006), any refusal moves nothing, and under the board's lock a
 * task another request trashed meanwhile refuses the whole batch.
 */
final class TrashApiBatchTest extends ApiTestCase
{
    private TaskBoard $board;

    protected function setUp(): void
    {
        self::$hostConfig = SyncFunctionalTestCase::SYNC_CONFIG + ['trash' => ['enabled' => true]];
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a', 'tenant-b'];
        $this->board          = $this->board('Roadmap', tenantKey: 'tenant-a');
        $this->issueToken();
    }

    public function testTheTasksMoveTogetherInOneBatchAndComeBackTogether(): void
    {
        $parent = $this->task($this->board, 'Parent');
        $child  = $this->task($this->board, 'Child', 0, $parent);
        $second = $this->task($this->board, 'Second');
        $kept   = $this->task($this->board, 'Kept');

        // The parent and its subtask named together count the tree once.
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$second->getId(), $parent->getId(), $child->getId()]]);
        self::assertResponseIsSuccessful();
        $answer = $this->json();
        self::assertSame('task', $answer['kind']);
        self::assertSame(3, $answer['task_count']);
        self::assertSame($this->board->getId(), $answer['list_id']);
        self::assertSame('api', $answer['channel']);

        foreach ([$parent, $child, $second] as $task) {
            $this->get('/api/tasks/v2/task/' . $task->getId());
            $this->assertRefused(404, 'ACCESS_001');
        }
        $this->get('/api/tasks/v2/task/' . $kept->getId());
        self::assertResponseIsSuccessful();

        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a');
        self::assertSame([$answer['id']], array_column($this->listOf('trash'), 'id'));
        $this->send('POST', '/api/tasks/v2/trash/' . $answer['id'] . '/restore');
        self::assertResponseIsSuccessful();
        foreach ([$parent, $child, $second] as $task) {
            $this->get('/api/tasks/v2/task/' . $task->getId());
            self::assertResponseIsSuccessful();
        }
    }

    public function testAnyRefusedIdMovesNothing(): void
    {
        $task    = $this->task($this->board, 'Live');
        $foreign = $this->task($this->board('Other tenant', tenantKey: 'tenant-c'), 'Foreign');

        // An unknown id, a task of another tenant, an id that differs only by case, an empty id and a duplicate.
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$task->getId(), 'unknown', $foreign->getId(), strtoupper($task->getId()), '', $task->getId()]]);
        $this->assertBatchRefused();
        $failures = $this->json()['failures'];
        self::assertSame([1, 2, 3, 4, 5], array_column($failures, 'index'));
        self::assertSame(['ACCESS_001', 'ACCESS_001', 'ACCESS_001', 'INPUT_002', 'INPUT_002'], array_column($failures, 'ECODE'));
        self::assertSame($foreign->getId(), $failures[1]['id']);
        self::assertStringContainsString('nothing was moved', $this->json()['err']);

        $this->get('/api/tasks/v2/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a');
        self::assertSame([], $this->listOf('trash'));
    }

    public function testTheBadRequests(): void
    {
        $task  = $this->task($this->board, 'One');
        $other = $this->task($this->board('Second list', tenantKey: 'tenant-a'), 'Two');

        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => []]);
        $this->assertRefused(400, 'INPUT_002');
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => array_fill(0, TaskApiTaskOperations::TRASH_MAX + 1, $task->getId())]);
        $this->assertRefused(400, 'BULK_003');
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$task->getId(), $other->getId()]]);
        $this->assertRefused(400, 'BULK_004');
        $this->get('/api/tasks/v2/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        $this->get('/api/tasks/v2/task/' . $other->getId());
        self::assertResponseIsSuccessful();
    }

    public function testATaskAlreadyInTheTrashOrLinkedRefusesTheBatch(): void
    {
        $first  = $this->task($this->board, 'First');
        $second = $this->task($this->board, 'Second');
        $trash  = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $trash->trashTasks([$second], $this->owner);

        // A trashed task is not found (it is not live): the batch names it as a failure.
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$first->getId(), $second->getId()]]);
        $this->assertBatchRefused();

        $synced = $this->task($this->board, 'Synced');
        $board  = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $connection = new TaskBoardConnection($board, 'clickup', 'list', 'conn-1', 'L1', 'Backlog');
        $this->em->persist($connection);
        $this->em->persist(new TaskSyncItem($connection, $board->getId(), $synced, 'remote-1', new DateTimeImmutable('@1790000000')));
        $this->em->flush();
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$first->getId(), $synced->getId()]]);
        $this->assertRefused(409, 'TASK_002');
        $this->get('/api/tasks/v2/task/' . $first->getId());
        self::assertResponseIsSuccessful();
    }

    /** Another request trashed one of the tasks after the API checked them: under the board's lock nothing moves. */
    public function testARaceUnderTheLockRefusesTheWholeBatch(): void
    {
        $first      = $this->task($this->board, 'First');
        $second     = $this->task($this->board, 'Second');
        $secondId   = $second->getId();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $checks = 0;
        // The trash service checks the manage right once, after the API's checks and before it takes the board's lock.
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event) use ($secondId, &$checks): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE && ++$checks === 3) {
                $this->em->getConnection()->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$secondId]);
            }
        });
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$first->getId(), $secondId]]);
        $this->assertRefused(409, 'TRASH_001');
        self::assertSame(3, $checks);
        $this->get('/api/tasks/v2/task/' . $first->getId());
        self::assertResponseIsSuccessful();
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a');
        self::assertSame([], $this->listOf('trash'));
    }

    public function testAReadTokenAndATokenForAnotherListAreRefused(): void
    {
        $task = $this->task($this->board, 'Guarded');
        $this->issueToken(TaskApiLevel::Read, token: 'reader');
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$task->getId()]], token: 'reader');
        $this->assertBatchRefused();

        $other = $this->board('Other list', tenantKey: 'tenant-a');
        $this->issueToken(where: TaskApiWhere::limitedTo([], [$other->getId()]), token: 'other-list');
        $this->send('POST', '/api/tasks/v2/task/trash', ['task_ids' => [$task->getId()]], token: 'other-list');
        $this->assertBatchRefused();
        self::assertSame('ACCESS_001', $this->json()['failures'][0]['ECODE']);
        $this->get('/api/tasks/v2/task/' . $task->getId());
        self::assertResponseIsSuccessful();
    }

    public function testTheOperationForAHostOfItsOwn(): void
    {
        $tasks      = array_map(fn (int $i): Task => $this->task($this->board, 'Task ' . $i), [1, 2, 3]);
        $operations = self::getContainer()->get(TaskApiTaskOperations::class);
        self::assertInstanceOf(TaskApiTaskOperations::class, $operations);
        $principal = new TaskApiPrincipal($this->owner, TaskApiLevel::Full, TaskApiWhere::everything(), 'token-1', 'MCP token', TaskApiPrincipal::CHANNEL_MCP);
        $entry     = $operations->trashMany($principal, array_map(static fn (Task $task): string => $task->getId(), $tasks));
        self::assertSame(count($tasks), $entry->getTaskCount());
        self::assertSame('mcp', $entry->getChannel());

        try {
            $operations->trashMany($principal, [$tasks[0]->getId()]);
            self::fail('Already in the trash.');
        } catch (TaskApiRefusal $refusal) {
            self::assertSame('BULK_001', $refusal->ecode);
        }
    }

    private function assertBatchRefused(): void
    {
        self::assertResponseStatusCodeSame(409);
        self::assertSame('BULK_001', $this->json()['ECODE'] ?? null);
        self::assertSame(['err', 'ECODE', 'failures'], array_keys($this->json()));
    }
}
