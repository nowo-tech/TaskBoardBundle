<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiBoardOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTaskOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTrashOperations;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\TaskApiWhere;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashRestoreCheckEvent;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Exception\TaskLinkedToProviderException;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\TaskBoardSyncService;
use Nowo\TaskBoardBundle\Tests\Functional\Api\ApiTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\SyncFunctionalTestCase;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;

/**
 * Since 3.15.0 (Beacon spec 274): with `trash.enabled` the Task API's DELETE of a list or a task moves it to the trash
 * (the answer names the batch), `POST /v2/list/{id}/empty` empties a list, `GET /v2/trash` lists a space's batches and
 * `POST /v2/trash/{id}/restore` brings one back. No purge route. Provider-linked lists and tasks are refused.
 */
final class TrashApiWritesTest extends ApiTestCase
{
    private TaskBoard $board;

    /** Whether the race listener trashes the task behind the API's back. */
    private bool $flip = false;

    protected function setUp(): void
    {
        self::$hostConfig = SyncFunctionalTestCase::SYNC_CONFIG + ['trash' => ['enabled' => true]];
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a', 'tenant-b'];
        $this->board          = $this->board('Roadmap', tenantKey: 'tenant-a');
        $this->issueToken();
    }

    public function testDeletingAListMovesItToTheTrashAndARestoreBringsItBack(): void
    {
        $this->task($this->board, 'Kept');
        $this->send('DELETE', '/api/tasks/v2/list/' . $this->board->getId());
        self::assertResponseIsSuccessful();
        $answer = $this->json();
        self::assertTrue($answer['trashed']);
        self::assertIsString($answer['batch_id']);
        self::assertIsString($answer['purge_on']);
        $batchId = $answer['batch_id'];

        $this->get('/api/tasks/v2/list/' . $this->board->getId());
        $this->assertRefused(404, 'ACCESS_001');
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a');
        self::assertResponseIsSuccessful();
        $rows = $this->listOf('trash');
        self::assertSame([$batchId], array_column($rows, 'id'));
        self::assertSame('board', $rows[0]['kind']);
        self::assertSame($this->board->getId(), $rows[0]['list_id']);
        self::assertSame(1, $rows[0]['task_count']);
        self::assertSame('api', $rows[0]['channel']);
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-b');
        self::assertSame([], $this->listOf('trash'));
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a&page=1');
        self::assertSame([], $this->listOf('trash'));

        $this->send('POST', '/api/tasks/v2/trash/' . $batchId . '/restore');
        self::assertResponseIsSuccessful();
        self::assertSame($batchId, $this->json()['id']);
        $this->get('/api/tasks/v2/list/' . $this->board->getId());
        self::assertResponseIsSuccessful();
        $this->send('POST', '/api/tasks/v2/trash/' . $batchId . '/restore');
        $this->assertRefused(404, 'ACCESS_001');
    }

    public function testDeletingATaskAndEmptyingAList(): void
    {
        $task = $this->task($this->board, 'Gone');
        $this->task($this->board, 'Also gone');
        $this->send('DELETE', '/api/tasks/v2/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertTrue($this->json()['trashed']);
        $this->send('DELETE', '/api/tasks/v2/task/' . $task->getId());
        $this->assertRefused(404, 'ACCESS_001');

        $this->send('POST', '/api/tasks/v2/list/' . $this->board->getId() . '/empty');
        self::assertResponseIsSuccessful();
        self::assertSame('board_tasks', $this->json()['kind']);
        self::assertSame(1, $this->json()['task_count']);
        $this->send('POST', '/api/tasks/v2/list/' . $this->board->getId() . '/empty');
        $this->assertRefused(409, 'TRASH_002');

        // The task's batch waits for nothing; a batch of a trashed list waits for the list.
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a');
        $first = $this->listOf('trash')[1]['id'];
        $this->send('DELETE', '/api/tasks/v2/list/' . $this->board->getId());
        $this->send('POST', '/api/tasks/v2/trash/' . $first . '/restore');
        $this->assertRefused(409, 'TRASH_003');
    }

    public function testAHostRefusalAndTheBadRequests(): void
    {
        $task  = $this->task($this->board, 'Refused');
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $entry      = $trash->trashTasks([$task], $this->owner);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::RESTORE_CHECK, static function (TaskBoardTrashRestoreCheckEvent $event): void {
            $event->refuse('Your plan allows 10 tasks.');
        });
        $this->send('POST', '/api/tasks/v2/trash/' . $entry->getId() . '/restore');
        $this->assertRefused(409, 'TRASH_004');
        self::assertSame('Your plan allows 10 tasks.', $this->json()['err']);

        $this->get('/api/tasks/v2/trash');
        $this->assertRefused(400, 'TRASH_000');
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a&page=x');
        $this->assertRefused(400, 'TRASH_000');
        $this->send('POST', '/api/tasks/v2/trash/unknown/restore');
        $this->assertRefused(404, 'ACCESS_001');
        $this->send('DELETE', '/api/tasks/v2/trash/' . $entry->getId());
        self::assertResponseStatusCodeSame(404, 'no purge in the API');

        // The answers of every refusal reason.
        self::assertSame(404, TaskApiTrashOperations::refused(TaskBoardTrashException::notFound())->status);
        self::assertSame('TRASH_001', TaskApiTrashOperations::refused(TaskBoardTrashException::alreadyTrashed())->ecode);
        self::assertSame('The restore was refused', TaskApiTrashOperations::refused(TaskBoardTrashException::refused(''))->getMessage());
        self::assertInstanceOf(TaskApiRefusal::class, TaskApiTrashOperations::refused(TaskBoardTrashException::nothing()));
    }

    public function testLinkedListsAndTasksAreRefused(): void
    {
        $task       = $this->task($this->board, 'Synced');
        $connection = new TaskBoardConnection($this->board, 'clickup', 'list', 'conn-1', 'L1', 'Backlog');
        $this->em->persist($connection);
        $this->em->persist(new TaskSyncItem($connection, $this->board->getId(), $task, 'remote-1', new DateTimeImmutable('@1790000000')));
        $this->em->flush();

        $this->send('DELETE', '/api/tasks/v2/list/' . $this->board->getId());
        $this->assertRefused(409, 'LIST_002');
        $this->send('POST', '/api/tasks/v2/list/' . $this->board->getId() . '/empty');
        $this->assertRefused(409, 'LIST_002');
        $this->send('DELETE', '/api/tasks/v2/task/' . $task->getId());
        $this->assertRefused(409, 'TASK_002');

        // The service refuses them as well, whoever calls it.
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        foreach ([fn (): TaskBoardTrashEntry => $trash->trashBoard($this->board, $this->owner), fn (): TaskBoardTrashEntry => $trash->trashBoardTasks($this->board, $this->owner), fn (): TaskBoardTrashEntry => $trash->trashTasks([$task], $this->owner)] as $call) {
            try {
                $call();
                self::fail('Linked.');
            } catch (TaskLinkedToProviderException) {
            }
        }
        self::assertSame([], $trash->entries(['tenant-a']));
    }

    /** Audit ZHJ-L2: a subtask that joins the tree after the first check, and follows a provider, is refused under the board's lock. */
    public function testASubtaskLinkedMeanwhileIsRefusedUnderTheLock(): void
    {
        $parent  = $this->task($this->board, 'Parent');
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        $events  = self::getContainer()->get('event_dispatcher');
        $sync    = self::getContainer()->get(TaskBoardSyncService::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $eraser = new TaskBoardEraser($this->em, $checker, $events, cursorSecret: 'trash-test');
        self::assertInstanceOf(TaskBoardSyncService::class, $sync);
        $board  = $this->board;
        $arrive = function () use ($parent, $board): void {
            $late       = $this->task($board, 'Late child', 0, $parent);
            $connection = new TaskBoardConnection($board, 'clickup', 'list', 'conn-late', 'L2', 'Late');
            $this->em->persist($connection);
            $this->em->persist(new TaskSyncItem($connection, $board->getId(), $late, 'remote-late', new DateTimeImmutable('@1790000000')));
            $this->em->flush();
        };
        // The first read of the clock comes after the first tree check and before the lock: the subtask arrives there.
        $clock = new class($arrive) implements ClockInterface {
            private bool $done = false;

            public function __construct(private readonly Closure $arrive)
            {
            }

            public function now(): DateTimeImmutable
            {
                if (!$this->done) {
                    $this->done = true;
                    ($this->arrive)();
                }

                return new DateTimeImmutable('@1790000000');
            }
        };
        $trash = new TaskBoardTrash($this->em, $checker, $eraser, syncService: $sync, clock: $clock);
        $this->expectException(TaskLinkedToProviderException::class);
        $trash->trashTasks([$parent], $this->owner);
    }

    public function testTheOperationsForAHostOfTheirOwn(): void
    {
        $task       = $this->task($this->board, 'Through MCP');
        $operations = self::getContainer()->get(TaskApiTrashOperations::class);
        self::assertInstanceOf(TaskApiTrashOperations::class, $operations);
        $tasks = self::getContainer()->get(TaskApiTaskOperations::class);
        self::assertInstanceOf(TaskApiTaskOperations::class, $tasks);
        $boards = self::getContainer()->get(TaskApiBoardOperations::class);
        self::assertInstanceOf(TaskApiBoardOperations::class, $boards);
        $principal = $this->principal();

        // deleteTask() / deleteBoard() of a host trash as well (delete is "move to trash" everywhere).
        self::assertSame($this->board->getId(), $tasks->deleteTask($principal, $task->getId())->getId());
        self::assertTrue($boards->deleteBoard($principal, $this->board->getId()));
        $entries = $operations->list($principal, 'space-tenant-a');
        self::assertCount(2, $entries);
        self::assertSame('mcp', $entries[0]->getChannel());
        self::assertSame('mcp', TaskApiTrashOperations::channel($principal));
        $board    = $entries[0]->getKind() === 'board' ? $entries[0] : $entries[1];
        $restored = $operations->restore($principal, $board->getId());
        self::assertSame('board', $restored->getKind());
        self::assertInstanceOf(Task::class, $this->em->find(Task::class, $task->getId()));
    }

    public function testRacesAndAListTheTokenDoesNotReach(): void
    {
        $task   = $this->task($this->board, 'Raced');
        $taskId = $task->getId();
        $other  = $this->board('Other list', tenantKey: 'tenant-a');
        $trash  = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $hidden     = $trash->trashTasks([$this->task($other, 'Elsewhere')], $this->owner);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        // A token for one list only does not list the other list's batches.
        $this->issueToken(where: TaskApiWhere::limitedTo([], [$this->board->getId()]), token: 'one-list');
        $this->get('/api/tasks/v2/trash?space_id=space-tenant-a', 'one-list');
        self::assertResponseIsSuccessful();
        self::assertNotContains($hidden->getId(), array_column($this->listOf('trash'), 'id'));

        // Another request trashed the task after the API read it.
        $this->flip = true;
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event) use ($taskId): void {
            if ($this->flip && $event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE) {
                $this->em->getConnection()->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$taskId]);
            }
        });
        $this->send('DELETE', '/api/tasks/v2/task/' . $taskId, ['unknown_field' => 1]);
        $this->assertRefused(409, 'TRASH_001');
        $this->flip = false;

        // The manage decision changed between the API's check and the restore.
        $checks = 0;
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use (&$checks): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE && ++$checks > 1) {
                $event->deny();
            }
        });
        $this->send('POST', '/api/tasks/v2/trash/' . $hidden->getId() . '/restore', ['unknown_field' => 1]);
        $this->assertRefused(403, 'ACCESS_002');
    }

    public function testAnUnknownFieldIsWarned(): void
    {
        $this->task($this->board, 'Warned');
        $this->send('POST', '/api/tasks/v2/list/' . $this->board->getId() . '/empty', ['unknown_field' => 1]);
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('warnings', $this->json());
    }

    private function principal(): TaskApiPrincipal
    {
        return new TaskApiPrincipal($this->owner, TaskApiLevel::Full, TaskApiWhere::everything(), 'token-1', 'MCP token', TaskApiPrincipal::CHANNEL_MCP);
    }
}
