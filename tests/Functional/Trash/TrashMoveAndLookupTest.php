<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Exception\TaskCopyRefusedException;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructureInterface;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructureRefusedException;
use Nowo\TaskBoardBundle\Import\Dto\TaskImportResult;
use Nowo\TaskBoardBundle\Import\TaskImportOrchestrator;
use Nowo\TaskBoardBundle\Import\TaskImportSource;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardIdAccessChecker;
use Nowo\TaskBoardBundle\Tests\Functional\Copy\CopyTestCase;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Since 3.15.0 (audit ZHF-M-1, ZHF-L-1, ZHF-L-3): a move (or a board restructure) leaves the moving tree's subtasks in the trash behind, at the top level of
 * the source board (out of the plan's counts), a restore only touches its own board, a batch comes back only onto a live
 * board, a task of a board in the trash is not found, and a re-import never matches a task in the trash.
 */
final class TrashMoveAndLookupTest extends CopyTestCase
{
    protected function setUp(): void
    {
        self::$taskBoardConfig = ['move' => ['enabled' => true], 'trash' => ['enabled' => true]];
        parent::setUp();
    }

    public function testAMoveLeavesTheTrashedSubtasksOnTheSourceBoard(): void
    {
        $source = $this->board('Source');
        $target = $this->board('Target');
        $parent = $this->task($source, 'Parent');
        $this->task($source, 'Live child', 0, $parent);
        $binned = $this->task($source, 'Binned child', 0, $parent);
        $entry  = $this->trash()->trashTasks([$binned], $this->owner);
        // A request of its own: the tree as the database holds it.
        $this->em->clear();
        $parent = $this->em->find(Task::class, $parent->getId()) ?? throw new RuntimeException('No parent.');
        $target = $this->em->find(TaskBoard::class, $target->getId()) ?? throw new RuntimeException('No board.');

        $plan = $this->planner()->plan($parent, $target);
        self::assertCount(2, $plan->taskIds, 'the trashed subtask is not part of the move');
        $this->mover()->move($parent, $target, [], $plan->fingerprint, $this->owner);

        $this->em->clear();
        $stayed = $this->em->find(Task::class, $binned->getId()) ?? throw new RuntimeException('No task.');
        self::assertSame($source->getId(), $stayed->getBoard()->getId());
        self::assertNull($stayed->getParent());
        self::assertTrue($stayed->isTrashed());

        // Restored where it is: on the source board, at the top level.
        $this->trash()->restore($entry->getId(), $this->owner);
        $this->em->clear();
        $back = $this->em->find(Task::class, $binned->getId()) ?? throw new RuntimeException('No task.');
        self::assertFalse($back->isTrashed());
        self::assertSame($source->getId(), $back->getBoard()->getId());
    }

    public function testARestructureMoveLeavesTheTrashedSubtasksOnTheSourceBoard(): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $source = $this->board('Pilot', tenantKey: 'acme');
        $target = $this->board('Story', tenantKey: 'acme');
        $parent = $this->task($source, 'Parent');
        $live   = $this->task($source, 'Live child', 0, $parent);
        $binned = $this->task($source, 'Binned child', 0, $parent);
        $this->trashTasks($binned);
        $this->em->clear();

        $service = self::getContainer()->get(TaskBoardRestructureInterface::class);
        self::assertInstanceOf(TaskBoardRestructureInterface::class, $service);
        $service->moveTasks($this->owner, [$parent->getId()], $target->getId());

        $this->em->clear();
        self::assertSame($target->getId(), ($this->em->find(Task::class, $live->getId()) ?? throw new RuntimeException('No task.'))->getBoard()->getId());
        $stayed = $this->em->find(Task::class, $binned->getId()) ?? throw new RuntimeException('No task.');
        self::assertSame($source->getId(), $stayed->getBoard()->getId());
        self::assertNull($stayed->getParent());
        self::assertTrue($stayed->isTrashed());
    }

    public function testAReimportCreatesAgainATaskInTheTrashAndHangsItsSubtasksOnTheLiveOne(): void
    {
        $board = $this->board('Import');
        $csv   = "id;parent;title;status\napi;;Build the API;To do\napi-auth;api;Authentication endpoints;To do\n";
        $first = $this->import($board, $csv);
        self::assertSame(2, $first->created);
        $api = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Build the API']) ?? throw new RuntimeException('No task.');
        $this->trashTasks($api);
        $this->em->clear();

        $again = $this->import($board, $csv);
        self::assertSame(2, $again->created, 'the rows in the trash are not matched');
        self::assertSame(0, $again->updated);
        $connection = $this->em->getConnection();
        self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE trashed_at IS NOT NULL'), 'the trash is untouched');
        $parentOfLive = $connection->fetchOne("SELECT p.trashed_at FROM task_board_tasks t JOIN task_board_tasks p ON p.id = t.parent_id WHERE t.title = 'Authentication endpoints' AND t.trashed_at IS NULL");
        self::assertNull($parentOfLive, 'the live subtask hangs on the live parent');
    }

    /** Audit ZHJ-L1 / ZHJ-L3: what goes to the trash between the plan and the move makes the move stale. */
    public function testAMoveIsStaleWhenASubtaskTheTaskOrTheTargetBoardWentToTheTrashSinceThePlan(): void
    {
        foreach (['child', 'self', 'target'] as $what) {
            $source = $this->board('Source ' . $what);
            $target = $this->board('Target ' . $what);
            $parent = $this->task($source, 'Parent');
            $child  = $this->task($source, 'Child', 0, $parent);
            $this->em->clear();
            $parent = $this->em->find(Task::class, $parent->getId()) ?? throw new RuntimeException('No parent.');
            $target = $this->em->find(TaskBoard::class, $target->getId()) ?? throw new RuntimeException('No board.');
            $plan   = $this->planner()->plan($parent, $target);

            // Another request, after the plan: set-based, as the trash writes it.
            $connection = $this->em->getConnection();
            match ($what) {
                'child'  => $connection->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-02 10:00:00', trash_batch_id = 'other' WHERE id = ?", [$child->getId()]),
                'self'   => $connection->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-02 10:00:00', trash_batch_id = 'other' WHERE id = ?", [$parent->getId()]),
                'target' => $connection->executeStatement("UPDATE task_board_boards SET trashed_at = '2026-12-02 10:00:00', trash_batch_id = 'other' WHERE id = ?", [$target->getId()]),
            };
            try {
                $this->mover()->move($parent, $target, [], $plan->fingerprint, $this->owner);
                self::fail('Stale: ' . $what);
            } catch (TaskCopyRefusedException $refused) {
                self::assertSame('stale', $refused->reason, $what);
            }
            self::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE board_id = ?', [$source->getId()]), $what);
            $this->em->clear();
        }
    }

    /** Audit ZHJ-L1 / ZHJ-L3: the restructure move, with the change made while the move is checked (quota). */
    public function testARestructureMoveIsStaleWhenARootOrTheTargetBoardWentToTheTrashMeanwhile(): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $flip = null;
        $dispatcher->addListener(TaskBoardEvents::QUOTA_CHECK, function () use (&$flip): void {
            if ($flip !== null) {
                $this->em->getConnection()->executeStatement($flip[0], [$flip[1]]);
                $flip = null;
            }
        });
        $service = self::getContainer()->get(TaskBoardRestructureInterface::class);
        self::assertInstanceOf(TaskBoardRestructureInterface::class, $service);
        foreach (['root', 'target'] as $what) {
            $source = $this->board('Pilot ' . $what, tenantKey: 'acme');
            $target = $this->board('Story ' . $what, tenantKey: 'acme');
            $root   = $this->task($source, 'Leaf');
            $flip   = $what === 'root'
                ? ["UPDATE task_board_tasks SET trashed_at = '2026-12-02 10:00:00', trash_batch_id = 'other' WHERE id = ?", $root->getId()]
                : ["UPDATE task_board_boards SET trashed_at = '2026-12-02 10:00:00', trash_batch_id = 'other' WHERE id = ?", $target->getId()];
            $this->em->clear();
            try {
                $service->moveTasks($this->owner, [$root->getId()], $target->getId());
                self::fail('Stale: ' . $what);
            } catch (TaskBoardRestructureRefusedException $refused) {
                self::assertSame(TaskBoardRestructureRefusedException::STALE, $refused->reason, $what);
            }
            self::assertSame($source->getId(), $this->em->getConnection()->fetchOne('SELECT board_id FROM task_board_tasks WHERE id = ?', [$root->getId()]), $what);
            $this->em->clear();
        }
    }

    /** Audit ZHJ-L2: moving tasks to the trash flags only rows on the batch's board. */
    public function testTrashingTasksFlagsOnlyTheRowsOnTheirBoard(): void
    {
        $board   = $this->board('Here');
        $other   = $this->board('There');
        $parent  = $this->task($board, 'Parent');
        $strayed = $this->task($board, 'Strayed child', 0, $parent);
        // A subtask another request moved to another board (its parent link not cut yet).
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET board_id = ? WHERE id = ?', [$other->getId(), $strayed->getId()]);
        $this->em->clear();
        $parent = $this->em->find(Task::class, $parent->getId()) ?? throw new RuntimeException('No parent.');

        $entry = $this->trash()->trashTasks([$parent], $this->owner);
        self::assertSame(1, $entry->getTaskCount());
        self::assertNull($this->em->getConnection()->fetchOne('SELECT trashed_at FROM task_board_tasks WHERE id = ?', [$strayed->getId()]));
    }

    /** Audit ZHJ-I2: a task batch whose rows are gone is not announced as restored. */
    public function testARestoreThatFindsNothingIsRefusedAndAnnouncesNothing(): void
    {
        $board = $this->board('Emptied');
        $entry = $this->trash()->trashTasks([$this->task($board, 'Gone')], $this->owner);
        $this->em->getConnection()->executeStatement('DELETE FROM task_board_tasks WHERE trash_batch_id = ?', [$entry->getId()]);
        $restored   = 0;
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::RESTORED, static function () use (&$restored): void {
            ++$restored;
        });
        try {
            $this->trash()->restore($entry->getId(), $this->owner);
            self::fail('Nothing to restore.');
        } catch (TaskBoardTrashException $refused) {
            self::assertSame(TaskBoardTrashException::NOT_FOUND, $refused->reason);
        }
        self::assertSame(0, $restored);
        self::assertNull($this->trash()->find($entry->getId()), 'the empty row is gone');
    }

    public function testARestoreTouchesOnlyTheTasksOnItsBoard(): void
    {
        $board = $this->board('Home');
        $other = $this->board('Away');
        $task  = $this->task($board, 'Strayed');
        $entry = $this->trash()->trashTasks([$task], $this->owner);
        // A row of the batch on another board (data from before the move fix): it stays in the trash.
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET board_id = ? WHERE id = ?', [$other->getId(), $task->getId()]);
        try {
            $this->trash()->restore($entry->getId(), $this->owner);
            self::fail('Nothing of the batch is on its board.');
        } catch (TaskBoardTrashException $refused) {
            // Audit ZHJ-I2: nothing came back, so the restore is refused.
            self::assertSame(TaskBoardTrashException::NOT_FOUND, $refused->reason);
        }
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE trashed_at IS NOT NULL'));
    }

    public function testABatchComesBackOnlyOntoALiveBoardAndATaskOfATrashedBoardIsNotFound(): void
    {
        $board      = $this->board('Live');
        $task       = $this->task($board, 'Batch');
        $kept       = $this->task($board, 'Kept');
        $entry      = $this->trash()->trashTasks([$task], $this->owner);
        $boardId    = $board->getId();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        // Another request moves the board to the trash between the check and the lock.
        $dispatcher->addListener(TaskBoardEvents::RESTORE_CHECK, function () use ($boardId): void {
            $this->em->getConnection()->executeStatement("UPDATE task_board_boards SET trashed_at = '2026-12-01 10:00:00', trash_batch_id = 'other' WHERE id = ?", [$boardId]);
        });
        try {
            $this->trash()->restore($entry->getId(), $this->owner);
            self::fail('The board went to the trash meanwhile.');
        } catch (TaskBoardTrashException $refused) {
            self::assertSame(TaskBoardTrashException::BOARD_TRASHED, $refused->reason);
        }

        $this->em->clear();
        $tasks = self::getContainer()->get(TaskRepositoryInterface::class);
        self::assertInstanceOf(TaskRepositoryInterface::class, $tasks);
        self::assertNull($tasks->findById($kept->getId()), 'a live task of a board in the trash');
        $checker = self::getContainer()->get(TaskBoardIdAccessChecker::class);
        self::assertInstanceOf(TaskBoardIdAccessChecker::class, $checker);
        self::assertNull($checker->task($kept->getId()));
        self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $boardId));
    }

    private function trashTasks(Task $task): void
    {
        $this->trash()->trashTasks([$task], $this->owner);
    }

    private function import(TaskBoard $board, string $csv): TaskImportResult
    {
        $this->em->clear();
        $board        = $this->em->find(TaskBoard::class, $board->getId()) ?? throw new RuntimeException('No board.');
        $orchestrator = self::getContainer()->get(TaskImportOrchestrator::class);
        self::assertInstanceOf(TaskImportOrchestrator::class, $orchestrator);
        $result = $orchestrator->import($board, TaskImportSource::TaskBoardCsv, $csv, 'export', $this->em->find($this->owner::class, $this->owner->getId()) ?? $this->owner);
        self::assertFalse($result->hasErrors());
        $this->em->clear();

        return $result;
    }

    private function trash(): TaskBoardTrash
    {
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);

        return $trash;
    }
}
