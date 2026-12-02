<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Tests\Functional\Api\ApiTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;

use function array_column;

/**
 * Since 3.15.0 (spec 274): the Task API v2 reads never answer a list or task in the trash — not in the space's lists or
 * their counts, not in a list's or the team's tasks, not as a dependency, linked task or subtask of a live task, not in
 * the search — and the id of one is a 404 like an unknown one.
 */
final class TrashApiReadsTest extends ApiTestCase
{
    use TrashesRows;

    private TaskBoard $live;

    private TaskBoard $gone;

    private Task $kept;

    private Task $binned;

    protected function setUp(): void
    {
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a', 'tenant-b'];
        $this->live           = $this->board('Live', tenantKey: 'tenant-a');
        $this->gone           = $this->board('Gone', tenantKey: 'tenant-a');
        $this->kept           = $this->task($this->live, 'Kept widget');
        $this->binned         = $this->task($this->live, 'Binned widget', position: 1);
        $this->task($this->gone, 'Widget of the gone list');
        $this->kept->setTags(['kept']);
        $this->binned->setTags(['binned']);
        $this->em->flush();
        $this->issueToken();
    }

    public function testTheSpaceListsAndTheirCountsLeaveTheTrashOut(): void
    {
        $this->trashTask($this->binned);
        $this->trashBoard($this->gone);

        $this->get('/api/tasks/v2/space/space-tenant-a/list');
        self::assertResponseIsSuccessful();
        $lists = $this->listOf('lists');
        self::assertSame([$this->live->getId()], array_column($lists, 'id'));
        self::assertSame(1, $lists[0]['task_count']);

        $this->get('/api/tasks/v2/space/space-tenant-a/tag');
        self::assertSame(['kept'], array_column($this->listOf('tags'), 'name'));

        $this->get('/api/tasks/v2/list/' . $this->gone->getId());
        $this->assertRefused(404, 'ACCESS_001');
        $this->get('/api/tasks/v2/list/' . $this->gone->getId() . '/task');
        $this->assertRefused(404, 'ACCESS_001');
    }

    public function testListAndTeamTasksAndTheSearchLeaveTheTrashOut(): void
    {
        $this->trashTask($this->binned);
        $this->trashBoard($this->gone);

        $this->get('/api/tasks/v2/list/' . $this->live->getId() . '/task');
        self::assertSame([$this->kept->getId()], $this->idsOf('tasks'));

        $this->get('/api/tasks/v2/team/team-1/task');
        self::assertSame([$this->kept->getId()], $this->idsOf('tasks'));

        $this->get('/api/tasks/v2/team/team-1/task?query=widget');
        self::assertResponseIsSuccessful();
        self::assertSame([$this->kept->getId()], $this->idsOf('tasks'));
    }

    public function testATrashedTaskIsNotFoundAndALiveOneShowsNoTrashedRelation(): void
    {
        $blocker = $this->task($this->live, 'Binned blocker');
        $related = $this->task($this->live, 'Live related');
        $this->em->persist(new TaskDependency($blocker, $this->kept, TaskDependencyType::Blocks));
        $this->em->persist(new TaskDependency($this->kept, $this->binned, TaskDependencyType::Related));
        $this->em->persist(new TaskDependency($this->kept, $related, TaskDependencyType::Related));
        $this->task($this->live, 'Live subtask', parent: $this->kept);
        $binnedSub = $this->task($this->live, 'Binned subtask', parent: $this->kept, position: 1);
        $this->em->flush();
        $this->trashTask($this->binned);
        $this->trashTask($blocker);
        $this->trashTask($binnedSub);

        $this->get('/api/tasks/v2/task/' . $this->binned->getId());
        $this->assertRefused(404, 'ACCESS_001');
        $this->get('/api/tasks/v2/task/' . $this->binned->getId() . '/comment');
        $this->assertRefused(404, 'ACCESS_001');

        $this->get('/api/tasks/v2/task/' . $this->kept->getId() . '?include_subtasks=true');
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertSame([], $json['dependencies']);
        self::assertSame([$related->getId()], array_column($json['linked_tasks'], 'link_id'));
        self::assertSame(['Live subtask'], array_column($json['subtasks'], 'name'));
    }
}
