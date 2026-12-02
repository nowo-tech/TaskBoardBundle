<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Nowo\TaskBoardBundle\Controller\TaskBoardSettingsController;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashRestoreCheckEvent;
use Nowo\TaskBoardBundle\Form\TaskBoardDeleteFormType;
use Nowo\TaskBoardBundle\Menu\TaskMenuOperation;
use Nowo\TaskBoardBundle\Service\TaskCommandsInterface;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedSqlFault;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Move\MoveLockFailureTest;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\SyncFunctionalTestCase;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function count;
use function rawurlencode;

/**
 * Since 3.15.0 (Beacon spec 274): with `trash.enabled` the pages move to the trash instead of deleting — Delete board
 * (no name to type), Empty board (the name typed), the task menu's Delete with Undo on the next page — and the trash page
 * restores or deletes for good (the name typed, the purge permission). A trashed board or task URL is a 404, or the
 * "In the trash" page with `trash.show_trashed_page`.
 */
final class TrashWebTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    /** Whether the race listener trashes the board behind the request's back. */
    private bool $flip = false;

    protected function setUp(): void
    {
        self::$taskBoardConfig = self::$taskBoardConfig !== [] ? self::$taskBoardConfig : ['trash' => ['enabled' => true]];
        parent::setUp();
    }

    public function testDeleteBoardMovesItToTheTrashAndTheNextPageOffersUndo(): void
    {
        $board = $this->board('Launch');
        $this->task($board, 'One');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Move to trash', $crawler->filter('[data-testid="nowo-task-board-delete"]')->text());
        self::assertSame(self::BASE . '/board/' . $board->getId() . '/empty', $crawler->filter('[data-testid="nowo-task-board-empty"]')->attr('data-nowo-ui-dialog-src'));

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $crawler->filter('input[name="task_board_delete[confirmName]"]')->count(), 'no name to type');
        self::assertStringContainsString('restore them for 30 days', $crawler->text());
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Move board “Launch” to the trash', $crawler->text());

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/delete', ['task_board_delete' => ['_token' => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID)]]);
        self::assertResponseRedirects(self::BASE . '?boards=1');
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('“Launch” is in the trash.', $crawler->text());
        self::assertSame(1, $crawler->filter('[data-testid="nowo-task-board-trash-undo"]')->count());
        self::assertSame(self::BASE . '/trash', $crawler->filter('[data-testid="nowo-task-board-trash-link"]')->attr('href'));
        $entry = $this->onlyEntry();
        self::assertSame(TaskBoardTrashEntry::KIND_BOARD, $entry->getKind());

        // Undo once: the next page has no notice.
        $form = $crawler->filter('[data-testid="nowo-task-board-trash-undo"] form');
        self::assertStringContainsString('/trash/' . $entry->getId() . '/restore', (string) $form->attr('action'));
        $crawler = $this->client->request('GET', self::BASE . '?boards=1');
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-trash-undo"]')->count());

        // The board is gone from its address.
        $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', self::BASE . '/trash/' . $entry->getId() . '/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseRedirects(self::BASE . '/board/' . $board->getId());
        self::assertStringContainsString('“Launch” is back.', $this->client->followRedirect()->text());
        self::assertSame([], $this->entries());
    }

    public function testEmptyBoardNeedsTheNameAndKeepsTheBoard(): void
    {
        $board = $this->board('Inbox');
        $this->task($board, 'One');
        $this->task($board, 'Two');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/empty', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('All 2 tasks of “Inbox” go to the trash', $crawler->text());
        self::assertSame(1, $crawler->filter('input[name="task_board_delete[confirmName]"]')->count());
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/empty');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Empty board “Inbox”', $crawler->text());

        $url = self::BASE . '/board/' . $board->getId() . '/empty';
        $this->client->request('POST', $url, ['task_board_delete' => ['confirmName' => 'Wrong', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::EMPTY_TOKEN)]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', $url, ['task_board_delete' => ['confirmName' => 'Inbox', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::EMPTY_TOKEN)]]);
        self::assertResponseRedirects(self::BASE . '/board/' . $board->getId());
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('2 tasks of “Inbox” moved to the trash.', $crawler->text());
        self::assertSame(1, $crawler->filter('[data-testid="nowo-task-board-trash-undo"]')->count());
        self::assertSame(TaskBoardTrashEntry::KIND_BOARD_TASKS, $this->onlyEntry()->getKind());

        // Nothing left to move.
        $this->client->request('POST', $url, ['task_board_delete' => ['confirmName' => 'Inbox', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::EMPTY_TOKEN)]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('no task to move', (string) $this->client->getResponse()->getContent());
    }

    public function testTheTaskMenuMovesATaskToTheTrash(): void
    {
        $board = $this->board('Menu');
        $task  = $this->task($board, 'Ship it');
        $this->login($this->owner);
        $this->menuDelete($board, $task);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('task_board.menu.flash.trashed', $crawler->text());
        self::assertSame(1, $crawler->filter('[data-testid="nowo-task-board-trash-undo"]')->count());
        self::assertSame(TaskBoardTrashEntry::KIND_TASK, $this->onlyEntry()->getKind());

        // The menu of a task trashed meanwhile: not found (it is gone from the board).
        $this->menuDelete($board, $task);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheMenuAndTheCommandsReportARaceAndALinkedTask(): void
    {
        $board = $this->board('Race');
        $task  = $this->task($board, 'Twice');
        $this->login($this->owner);
        // Another request trashed it between the lookup and the write.
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $taskId = $task->getId();
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event) use ($taskId): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE) {
                $this->em->getConnection()->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$taskId]);
            }
        });
        $this->menuDelete($board, $task);
        self::assertResponseRedirects();
        self::assertStringContainsString('task_board.trash.refused.already_trashed', $this->client->followRedirect()->text());
    }

    public function testTaskCommandsDeleteTaskMovesItToTheTrash(): void
    {
        $board  = $this->board('Commands');
        $parent = $this->task($board, 'Parent');
        $this->task($board, 'Child', 0, $parent);
        $commands = self::getContainer()->get(TaskCommandsInterface::class);
        self::assertInstanceOf(TaskCommandsInterface::class, $commands);
        self::assertSame(2, $commands->deleteTask(UserRef::of($this->owner), $parent->getId()));
        self::assertSame(2, $this->onlyEntry()->getTaskCount());
    }

    public function testTheTrashPageRestoresAndDeletesForGood(): void
    {
        $board = $this->board('Page');
        $keep  = $this->task($board, 'Keep');
        $drop  = $this->task($board, 'Drop');
        $trash = $this->trash();
        $first = $trash->trashTasks([$keep], $this->owner);
        $other = $trash->trashTasks([$drop], $this->owner);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/trash');
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('[data-testid="nowo-task-board-trash-row"]'));
        self::assertSame(2, $crawler->filter('[data-testid="nowo-task-board-trash-purge"]')->count());
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-trash-older"]')->count());

        $purge   = self::BASE . '/trash/' . $other->getId() . '/purge?_target_path=' . rawurlencode(self::BASE . '/trash');
        $crawler = $this->client->request('GET', $purge, server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('“Drop” and its 1 tasks are deleted for good', $crawler->text());
        $crawler = $this->client->request('GET', $purge);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Delete “Drop” for good', $crawler->text());
        $this->client->request('POST', $purge, ['task_board_delete' => ['confirmName' => 'Wrong', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::PURGE_TOKEN)]]);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', $purge, ['task_board_delete' => ['confirmName' => 'Drop', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::PURGE_TOKEN)]]);
        self::assertResponseRedirects(self::BASE . '/trash');
        self::assertStringContainsString('“Drop” was deleted for good.', $this->client->followRedirect()->text());
        self::assertNull($this->em->find(Task::class, $drop->getId()));

        // A restore refused by the host goes back to the trash page with its reason.
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::RESTORE_CHECK, static function (TaskBoardTrashRestoreCheckEvent $event): void {
            $event->refuse('Your plan is full.');
        });
        $this->client->request('POST', self::BASE . '/trash/' . $first->getId() . '/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseRedirects(self::BASE . '/trash');
        self::assertStringContainsString('Your plan is full.', $this->client->followRedirect()->text());

        // A forged token, an unknown batch.
        $this->client->request('POST', self::BASE . '/trash/' . $first->getId() . '/restore', ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', self::BASE . '/trash/unknown/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::BASE . '/trash/unknown/purge');
        self::assertResponseStatusCodeSame(404);
    }

    public function testARestoreWithoutAHostReasonAndTheTrashPagePages(): void
    {
        $board = $this->board('Many');
        $trash = $this->trash();
        $last  = null;
        for ($i = 0; $i < TaskBoardSettingsController::TRASH_PAGE_SIZE + 1; ++$i) {
            $last = $trash->trashTasks([$this->task($board, 'Task ' . $i)], $this->owner);
        }
        self::assertInstanceOf(TaskBoardTrashEntry::class, $last);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . '/trash');
        self::assertCount(TaskBoardSettingsController::TRASH_PAGE_SIZE, $crawler->filter('[data-testid="nowo-task-board-trash-row"]'));
        $older   = (string) $crawler->filter('[data-testid="nowo-task-board-trash-older"]')->attr('href');
        $crawler = $this->client->request('GET', $older);
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-trash-row"]'));
        self::assertSame(self::BASE . '/trash', $crawler->filter('[data-testid="nowo-task-board-trash-newer"]')->attr('href'));
        $this->client->request('GET', self::BASE . '/trash?page=2');
        self::assertResponseIsSuccessful();

        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::RESTORE_CHECK, static function (TaskBoardTrashRestoreCheckEvent $event): void {
            $event->refuse();
        });
        $this->client->request('POST', self::BASE . '/trash/' . $last->getId() . '/restore?_target_path=' . rawurlencode(self::BASE . '?boards=1'), ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseRedirects(self::BASE . '?boards=1');
        self::assertStringContainsString('It cannot be restored right now.', $this->client->followRedirect()->text());
    }

    public function testWithoutTheManageDecisionTheTrashIsClosed(): void
    {
        $board      = $this->board('Closed');
        $entry      = $this->trash()->trashTasks([$this->task($board, 'Hidden')], $this->owner);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE) {
                $event->deny();
            }
        });
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . '/trash');
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-trash-row"]'));
        $this->client->request('POST', self::BASE . '/trash/' . $entry->getId() . '/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/empty', server: self::DIALOG);
        self::assertResponseStatusCodeSame(403);
    }

    public function testThePurgePermissionHidesDeleteForGood(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true, 'purge_permission' => 'app.trash_purge_never']];
        self::ensureKernelShutdown();
        $this->setUp();
        $entry = $this->trash()->trashTasks([$this->task($this->board('Kept'), 'Kept')], $this->owner);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . '/trash');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-trash-row"]'));
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-trash-purge"]')->count());
        $this->client->request('GET', self::BASE . '/trash/' . $entry->getId() . '/purge');
        self::assertResponseStatusCodeSame(403);
    }

    public function testATrashedBoardOrTaskShowsTheInTheTrashPage(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true, 'show_trashed_page' => true, 'page' => false]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board('Shown');
        $task  = $this->task($board, 'Shown task');
        $other = $this->task($this->board('Live'), 'Gone task');
        $this->trash()->trashBoard($board, $this->owner);
        $taskEntry = $this->trash()->trashTasks([$other], $this->owner);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertResponseStatusCodeSame(404);
        self::assertStringContainsString('“Shown” is in the trash', $crawler->text());
        self::assertSame(1, $crawler->filter('[data-testid="nowo-task-board-trashed-restore"]')->count());
        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertResponseStatusCodeSame(404);
        self::assertStringContainsString('“Shown task” is in the trash', $crawler->text());
        // A write to it stays a plain 404, and so does an unknown id.
        $this->client->request('POST', self::BASE . '/task/' . $other->getId());
        self::assertResponseStatusCodeSame(404);
        $crawler = $this->client->request('GET', self::BASE . '/board/missing?view=board');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-trashed"]')->count());

        // Without the trash page, the index offers no link and a restore goes back to the board.
        $crawler = $this->client->request('GET', self::BASE . '?boards=1');
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-trash-link"]')->count());
        $this->client->request('GET', self::BASE . '/trash');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::BASE . '/trash/' . $taskEntry->getId() . '/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseRedirects();
    }

    public function testWithoutTheTrashNothingChanges(): void
    {
        self::$taskBoardConfig = ['tenancy' => ['enabled' => false]];
        self::ensureKernelShutdown();
        $this->setUp();
        self::assertFalse(self::getContainer()->has(TaskBoardTrash::class));
        // No schema change without the trash: the columns are not mapped and the reads' condition is a no-op.
        self::assertFalse($this->em->getClassMetadata(Task::class)->hasField('trashedAt'));
        self::assertFalse($this->em->getClassMetadata(TaskBoard::class)->hasField('trashBatchId'));
        self::assertSame('1 = 1', TrashedRows::live($this->em, 't'));
        $columns = array_map(static fn (Column $column): string => $column->getName(), $this->em->getConnection()->createSchemaManager()->listTableColumns('task_board_tasks'));
        self::assertNotContains('trashed_at', $columns);
        self::assertArrayNotHasKey('task_board_tasks_trash_batch_idx', $this->em->getClassMetadata(Task::class)->table['indexes'] ?? []);
        $board = $this->board('Plain');
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertStringContainsString('Delete board', $crawler->filter('[data-testid="nowo-task-board-delete"]')->text());
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-empty"]')->count());
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete', server: self::DIALOG);
        self::assertSame(1, $crawler->filter('input[name="task_board_delete[confirmName]"]')->count());
        foreach (['/board/' . $board->getId() . '/empty', '/trash', '/trash/x/restore', '/trash/x/purge'] as $path) {
            $this->client->request('GET', self::BASE . $path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testTheTrashPageOfATenantShowsItsOwnBatchesOnly(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true], 'tenancy' => ['enabled' => true, 'tenant_paths' => [['path' => '/t/{tenantSlug}', 'name_prefix' => 't_']]]];
        self::ensureKernelShutdown();
        $this->setUp();
        $acme  = $this->trash()->trashTasks([$this->task($this->board('Acme', tenantKey: 'acme'), 'Acme task')], $this->owner);
        $other = $this->trash()->trashTasks([$this->task($this->board('Other', tenantKey: 'other'), 'Other task')], $this->owner);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', '/t/acme/trash');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-trash-row"]'));
        self::assertStringContainsString('Acme task', $crawler->text());
        self::assertStringNotContainsString('Other task', $crawler->text());
        // No tenant in the URL: none to show.
        $this->client->request('GET', self::BASE . '/trash');
        self::assertResponseStatusCodeSame(404);
        // Another tenant's batch is not found from this one.
        $this->client->request('POST', '/t/acme/trash/' . $other->getId() . '/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseStatusCodeSame(404);
        self::assertNotSame($acme->getId(), $other->getId());
    }

    public function testABoardMovedMeanwhileIsGoneAndAHiddenBoardKeepsThePlain404(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true, 'show_trashed_page' => true]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board   = $this->board('Raced');
        $boardId = $board->getId();
        $this->login($this->owner);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $this->flip = true;
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event) use ($boardId): void {
            if ($this->flip && $event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE) {
                $this->em->getConnection()->executeStatement("UPDATE task_board_boards SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$boardId]);
            }
        });
        $this->client->request('POST', self::BASE . '/board/' . $boardId . '/delete', ['task_board_delete' => ['_token' => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID)]]);
        self::assertResponseStatusCodeSame(404);

        // A trashed board the person may not see: the plain 404.
        $this->flip = false;
        $hidden     = $this->board('Hidden');
        $this->trash()->trashBoard($hidden, $this->owner);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_VIEW) {
                $event->deny();
            }
        });
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $hidden->getId() . '?view=board');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $crawler->filter('[data-testid="nowo-task-board-trashed"]')->count());
    }

    public function testLinkedBoardsAndTasksStayOutOfTheTrash(): void
    {
        self::$taskBoardConfig = SyncFunctionalTestCase::SYNC_CONFIG + ['trash' => ['enabled' => true]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board      = $this->board('Linked');
        $task       = $this->task($board, 'Synced');
        $connection = new TaskBoardConnection($board, 'clickup', 'list', 'conn-1', 'L1', 'Backlog');
        $this->em->persist($connection);
        $this->em->persist(new TaskSyncItem($connection, $board->getId(), $task, 'remote-1', new DateTimeImmutable('@1790000000')));
        $this->em->flush();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/empty', server: self::DIALOG);
        self::assertStringContainsString('unlink it before emptying it', $crawler->text());
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/empty', ['task_board_delete' => ['confirmName' => 'Linked', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::EMPTY_TOKEN)]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(409);
        $this->menuDelete($board, $task);
        self::assertResponseRedirects();
        self::assertStringContainsString('task_board.menu.flash.delete_linked', $this->client->followRedirect()->text());
        self::assertSame([], $this->entries());
    }

    public function testAPurgeOrRestoreOfABatchGoneOrBusyAnswersWithAFlash(): void
    {
        $board = $this->board('Gone meanwhile');
        $entry = $this->trash()->trashTasks([$this->task($board, 'Twice')], $this->owner);
        $this->login($this->owner);
        $entryId    = $entry->getId();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $this->flip = true;
        // Another request restores the batch while this one purges it.
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event) use ($entryId): void {
            if ($this->flip && $event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE) {
                $this->em->getConnection()->executeStatement('DELETE FROM task_board_trash WHERE id = ?', [$entryId]);
            }
        });
        $purge = self::BASE . '/trash/' . $entryId . '/purge?_target_path=' . rawurlencode(self::BASE . '?boards=1');
        $this->client->request('POST', $purge, ['task_board_delete' => ['confirmName' => 'Twice', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::PURGE_TOKEN)]]);
        self::assertResponseRedirects(self::BASE . '?boards=1');
        self::assertStringContainsString('That item is no longer in the trash.', $this->client->followRedirect()->text());
        $this->flip = false;

        if (!$this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            return;
        }
        // A lock conflict on a restore (simulated on SQLite).
        $other = $this->trash()->trashTasks([$this->task($board, 'Busy')], $this->owner);
        ScriptedSqlFault::failNext('DELETE FROM task_board_trash', MoveLockFailureTest::driverException('database is locked', 'HY000', 5));
        $this->client->request('POST', self::BASE . '/trash/' . $other->getId() . '/restore', ['_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::TRASH_TOKEN)]);
        self::assertResponseRedirects(self::BASE . '/trash');
        self::assertStringContainsString('Someone else was changing it at the same moment', $this->client->followRedirect()->text());

        // And on a purge slice.
        ScriptedSqlFault::failNext('DELETE FROM task_board_tasks', MoveLockFailureTest::driverException('database is locked', 'HY000', 5));
        $this->client->request('POST', self::BASE . '/trash/' . $other->getId() . '/purge', ['task_board_delete' => ['confirmName' => 'Busy', '_token' => PredictableCsrfTokenManager::value(TaskBoardSettingsController::PURGE_TOKEN)]]);
        self::assertResponseRedirects(self::BASE . '/trash');
        self::assertStringContainsString('Someone else was changing it at the same moment', $this->client->followRedirect()->text());
        self::assertNotNull($this->trash()->find($other->getId()));
    }

    private function menuDelete(TaskBoard $board, Task $task): void
    {
        $this->client->request('POST', '/tools/task-board/menu/task?_target_path=' . rawurlencode(self::BASE . '/board/' . $board->getId() . '/list'), [
            'action' => TaskMenuOperation::value($task->getId(), TaskMenuOperation::DELETE),
            '_token' => PredictableCsrfTokenManager::value(TaskMenuOperation::CSRF_TOKEN_ID),
        ]);
    }

    private function trash(): TaskBoardTrash
    {
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);

        return $trash;
    }

    /**
     * @return list<TaskBoardTrashEntry>
     */
    private function entries(): array
    {
        $this->em->clear();

        return $this->trash()->entries(['']);
    }

    private function onlyEntry(): TaskBoardTrashEntry
    {
        $entries = $this->entries();
        self::assertSame(1, count($entries));

        return $entries[0];
    }
}
