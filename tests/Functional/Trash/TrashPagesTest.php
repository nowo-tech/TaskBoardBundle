<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;

/**
 * Since 3.15.0 (spec 274): the pages never show a board or task in the trash — the index, the board's views, the task
 * page (its subtasks and its dependencies on either side) — and the URL of one answers 404.
 */
final class TrashPagesTest extends FunctionalTestCase
{
    use TrashesRows;

    private TaskBoard $live;

    private TaskBoard $gone;

    private Task $kept;

    private Task $binned;

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['calendar' => ['enabled' => true]];
        parent::setUp();
        $this->live   = $this->board('Live board');
        $this->gone   = $this->board('Gone board');
        $this->kept   = $this->task($this->live, 'Kept task');
        $this->binned = $this->task($this->live, 'Binned task', position: 1);
        $this->task($this->gone, 'Task of the gone board');
        foreach ([$this->kept, $this->binned] as $task) {
            $task->setStartAt(new DateTimeImmutable('2030-03-02'))->setDueAt(new DateTimeImmutable('2030-03-06'));
        }
        $this->em->flush();
        $this->login($this->owner);
    }

    public function testTheIndexListsNoTrashedBoardAndItsUrlIsNotFound(): void
    {
        $this->trashBoard($this->gone);

        $this->client->request('GET', '/tools/task-board');
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Live board', $html);
        self::assertStringNotContainsString('Gone board', $html);

        foreach (['', '/list', '/gantt', '/calendar'] as $view) {
            $this->client->request('GET', '/tools/task-board/board/' . $this->gone->getId() . $view);
            self::assertResponseStatusCodeSame(404, $view);
        }
    }

    public function testEveryBoardViewLeavesTrashedTasksOut(): void
    {
        $this->trashTask($this->binned);

        foreach (['', '/list', '/gantt', '/calendar?date=2030-03-04'] as $view) {
            $this->client->request('GET', '/tools/task-board/board/' . $this->live->getId() . $view);
            self::assertResponseIsSuccessful($view);
            $html = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString('Kept task', $html, $view);
            self::assertStringNotContainsString('Binned task', $html, $view);
        }
    }

    public function testTheTaskPageShowsNoTrashedSubtaskOrDependencyAndATrashedTaskIsNotFound(): void
    {
        $this->task($this->live, 'Live subtask', parent: $this->kept);
        $this->task($this->live, 'Binned subtask', parent: $this->kept, position: 1);
        $blocker   = $this->task($this->live, 'Binned blocker');
        $dependent = $this->task($this->live, 'Binned dependent');
        $related   = $this->task($this->live, 'Live related');
        $this->em->persist(new TaskDependency($blocker, $this->kept, TaskDependencyType::Blocks));
        $this->em->persist(new TaskDependency($this->kept, $dependent, TaskDependencyType::Blocks));
        $this->em->persist(new TaskDependency($this->kept, $related, TaskDependencyType::Related));
        $this->em->flush();
        $subtask = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Binned subtask']);
        self::assertInstanceOf(Task::class, $subtask);
        $this->trashTask($subtask);
        $this->trashTask($blocker);
        $this->trashTask($dependent);

        $this->client->request('GET', '/tools/task-board/task/' . $this->kept->getId());
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Live subtask', $html);
        self::assertStringContainsString('Live related', $html);
        foreach (['Binned subtask', 'Binned blocker', 'Binned dependent'] as $title) {
            self::assertStringNotContainsString($title, $html);
        }
        self::assertSelectorCount(1, '.nowo-task-dependencies__item');

        $this->client->request('GET', '/tools/task-board/task/' . $blocker->getId());
        self::assertResponseStatusCodeSame(404);
    }
}
