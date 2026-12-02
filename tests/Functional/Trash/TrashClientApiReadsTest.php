<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Tests\Functional\ClientApi\ClientApiTestCase;

use function array_column;

/**
 * Since 3.15.0 (spec 274): the client API v1 reads never answer a board or task in the trash — the boards, a board's
 * tasks and search, my tasks, the changes, a task's subtasks and dependencies — and the id of one is the same 404 as an
 * unknown one.
 */
final class TrashClientApiReadsTest extends ClientApiTestCase
{
    use TrashesRows;

    private TaskBoard $live;

    private TaskBoard $gone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->live = $this->board('Live', tenantKey: 'tenant-a');
        $this->gone = $this->board('Gone', tenantKey: 'tenant-a');
    }

    public function testBoardsAndTheirTasksLeaveTheTrashOut(): void
    {
        $kept   = $this->mine($this->live, 'Kept widget');
        $binned = $this->mine($this->live, 'Binned widget');
        $this->mine($this->gone, 'Widget of the gone board');
        $this->trashTask($binned);
        $this->trashBoard($this->gone);

        $this->call('GET', '/boards');
        self::assertResponseIsSuccessful();
        self::assertSame(['Live'], array_column($this->json()['boards'], 'title'));
        $this->call('GET', '/boards/' . $this->gone->getId());
        $this->assertError(404, 'not_found');
        $this->call('GET', '/boards/' . $this->gone->getId() . '/tasks');
        $this->assertError(404, 'not_found');

        $this->call('GET', '/boards/' . $this->live->getId() . '/tasks');
        self::assertSame(['Kept widget'], array_column($this->json()['tasks'], 'title'));
        $this->call('GET', '/boards/' . $this->live->getId() . '/tasks?q=widget');
        self::assertSame(['Kept widget'], array_column($this->json()['tasks'], 'title'));

        $this->call('GET', '/my-tasks');
        self::assertSame(['Kept widget'], array_column($this->json()['tasks'], 'title'));

        $this->call('GET', '/tasks/' . $binned->getId());
        $this->assertError(404, 'not_found');
        $this->call('GET', '/tasks/' . $kept->getId());
        self::assertResponseIsSuccessful();
    }

    public function testATaskShowsNoTrashedSubtaskOrDependencyAndTheChangesNoTrashedTask(): void
    {
        $this->call('GET', '/changes');
        $cursor = $this->json()['nextCursor'];
        self::assertIsString($cursor);
        $parent = $this->task($this->live, 'Parent');
        $this->task($this->live, 'Live child', parent: $parent);
        $binnedSub = $this->task($this->live, 'Binned child', parent: $parent, position: 1);
        $blocker   = $this->task($this->live, 'Binned blocker');
        $fresh     = $this->em->find(Task::class, $parent->getId()) ?? self::fail('the parent is there');
        $this->em->persist(new TaskDependency($this->em->find(Task::class, $blocker->getId()) ?? $fresh, $fresh, TaskDependencyType::Blocks));
        $this->em->flush();
        $this->trashTask($binnedSub);
        $this->trashTask($blocker);

        $this->call('GET', '/tasks/' . $parent->getId());
        self::assertResponseIsSuccessful();
        $detail = $this->json()['task'];
        self::assertSame(['total' => 1, 'done' => 0], $detail['subtaskSummary']);
        self::assertSame([], $detail['dependencies']);

        $this->call('GET', '/tasks/' . $parent->getId() . '/subtasks');
        self::assertSame(['Live child'], array_column($this->json()['tasks'], 'title'));

        $this->call('GET', '/changes?since=' . $cursor);
        self::assertResponseIsSuccessful();
        $changed = array_column($this->json()['changes'], 'taskId');
        self::assertContains($parent->getId(), $changed);
        self::assertNotContains($binnedSub->getId(), $changed);
        self::assertNotContains($blocker->getId(), $changed);
    }

    private function mine(TaskBoard $board, string $title): Task
    {
        $task  = $this->task($board, $title);
        $fresh = $this->em->find(Task::class, $task->getId()) ?? $task;
        $fresh->addMember(new TaskMember($fresh, $this->owner, TaskMemberRole::Assignee));
        $this->em->flush();

        return $fresh;
    }
}
