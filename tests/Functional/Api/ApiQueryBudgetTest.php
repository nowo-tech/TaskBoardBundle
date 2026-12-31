<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Entity\Team;
use Nowo\TaskBoardBundle\Entity\TeamMember;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TeamRole;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch\ListedTasksBatch;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function count;
use function sprintf;

use const STDERR;

/**
 * Spec 213 SC-003 and FR-010: a list costs the same number of queries with 25 tasks as with 100, each task with members,
 * subtasks, a dependency, time and a comment. The budget counts every query of the request, the user's included.
 */
final class ApiQueryBudgetTest extends ApiTestCase
{
    /** The most queries a list endpoint may make, whatever the page holds. */
    private const BUDGET = 12;

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function endpoints(): iterable
    {
        yield 'list tasks' => ['/api/tasks/v2/list/{board}/task?subtasks=true&include_closed=true'];
        yield 'team tasks' => ['/api/tasks/v2/team/team-1/task?subtasks=true'];
        yield 'list tasks for my tasks' => ['my:/api/tasks/v2/list/{board}/task'];
        yield 'lists of a space' => ['/api/tasks/v2/space/space-tenant-a/list'];
        yield 'tags of a space' => ['/api/tasks/v2/space/space-tenant-a/tag'];
        yield 'comments' => ['/api/tasks/v2/task/{first}/comment'];
        yield 'list tasks by tag' => ['/api/tasks/v2/list/{board}/task?tags[]=tag-1&subtasks=true'];
        yield 'team tasks by tag' => ['/api/tasks/v2/team/team-1/task?tags[]=tag-2'];
    }

    #[DataProvider('endpoints')]
    public function testTheSameQueriesFor25And100Tasks(string $endpoint): void
    {
        $small = $this->queriesFor($endpoint, 25);
        $large = $this->queriesFor($endpoint, 100);

        self::assertSame($small, $large, 'no query per task');
        self::assertLessThanOrEqual(self::BUDGET, $large);
        fwrite(STDERR, sprintf("\n[budget] %s: %d queries at 25 tasks, %d at 100\n", $endpoint, $small, $large));
    }

    /**
     * Audit IA-I8: each board a team request reaches costs its access decision (an event, in the host often a voter), not a
     * query of the bundle's: the same queries with 1 board as with 10.
     */
    public function testTeamTasksCostTheSameQueriesForOneBoardOrTen(): void
    {
        $one = $this->teamQueriesFor(1);
        $ten = $this->teamQueriesFor(10);

        self::assertSame($one, $ten);
        fwrite(STDERR, sprintf("\n[budget] team tasks: %d queries with 1 board, %d with 10\n", $one, $ten));
    }

    /**
     * Since 3.35.0: a page of tasks that each have a parent of their own, read by a person who opens the board through
     * their team (security.resource_scoping on): the same queries, and each parent is asked about once.
     */
    public function testTheParentsOfAPageCostATeamMemberTheSameQueries(): void
    {
        $small = $this->parentQueriesFor(5);
        $large = $this->parentQueriesFor(60);

        self::assertSame($small, $large);
        self::assertLessThanOrEqual(self::BUDGET, $large);
        fwrite(STDERR, sprintf("\n[budget] tasks with a parent each, team member: %d queries with 5, %d with 60\n", $small, $large));
    }

    /** `security.access_batch`: one call names the parents, subtasks and dependencies of the page; what it leaves out is not named. */
    public function testTheHostHookDecidesTheTasksAPageNames(): void
    {
        self::ensureKernelShutdown();
        self::$hostConfig = ['security' => ['access_batch' => ListedTasksBatch::class]];
        $this->setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $board                = $this->board('Board', tenantKey: 'tenant-a');
        $seen                 = $this->task($board, 'Seen');
        $veiled               = $this->task($board, 'Veiled', position: 1);
        $one                  = $this->task($board, 'One', parent: $seen, position: 2);
        $two                  = $this->task($board, 'Two', parent: $veiled, position: 3);
        foreach ([$one, $two] as $child) {
            $child->setTags(['child']);
            foreach ([$seen, $veiled] as $other) {
                $this->em->persist(new TaskDependency($child, $other, TaskDependencyType::Blocks));
            }
        }
        $this->em->flush();
        $this->issueToken();
        ListedTasksBatch::$allowed = [$seen->getId()];
        ListedTasksBatch::$calls   = 0;

        $this->get('/api/tasks/v2/list/' . $board->getId() . '/task?subtasks=true&tags[]=child');
        self::assertResponseIsSuccessful();
        self::assertEquals(['One' => $seen->getId(), 'Two' => null], array_column($this->listOf('tasks'), 'parent', 'name'));
        self::assertSame(1, ListedTasksBatch::$calls);
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString($seen->getId(), $body);
        self::assertStringNotContainsString($veiled->getId(), $body);
        ListedTasksBatch::$allowed = [];
    }

    private function parentQueriesFor(int $parents): int
    {
        self::ensureKernelShutdown();
        self::$hostConfig = ['security' => ['resource_scoping' => true]];
        $this->setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $member               = $this->user('member@example.com');
        $team                 = new Team('Crew');
        $board                = $this->board('Board', tenantKey: 'tenant-a');
        $this->em->persist($team);
        $this->em->persist(new TeamMember($team, $member, TeamRole::Member));
        $board->setTeam($team);
        $ids = [];
        for ($i = 0; $i < $parents; ++$i) {
            $parent = new Task(board: $board, title: 'Parent ' . $i, creator: $this->owner, column: $board->getColumns()->get(0), position: $i);
            $parent->addMember(new TaskMember(task: $parent, user: $this->owner, memberRole: TaskMemberRole::Assignee));
            $child = new Task(board: $board, title: 'Child ' . $i, creator: $this->owner, column: $board->getColumns()->get(0), parent: $parent, position: $i, tags: ['child']);
            $this->em->persist($parent);
            $this->em->persist($child);
            $ids['Child ' . $i] = $parent->getId();
        }
        $this->em->flush();
        $this->em->clear();
        $this->issueToken(email: 'member@example.com');
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $asked = [];
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use (&$asked): void {
            $asked[$event->getTaskId()] = ($asked[$event->getTaskId()] ?? 0) + 1;
        });

        $count = $this->counted('/api/tasks/v2/list/' . $board->getId() . '/task?subtasks=true&tags[]=child');
        self::assertEquals($ids, array_column($this->listOf('tasks'), 'parent', 'name'));
        foreach ($ids as $id) {
            self::assertSame(1, $asked[$id]);
        }

        return $count;
    }

    private function teamQueriesFor(int $boards): int
    {
        self::ensureKernelShutdown();
        $this->setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        for ($i = 0; $i < $boards; ++$i) {
            $this->seed($this->board('Board ' . $i, tenantKey: 'tenant-a'), 3);
        }
        $this->issueToken();
        $this->em->clear();

        return $this->counted('/api/tasks/v2/team/team-1/task?subtasks=true');
    }

    private function counted(string $path): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $holder->reset();
        $this->get($path);
        self::assertResponseIsSuccessful();
        $count = 0;
        foreach ($holder->getData() as $queries) {
            $count += count($queries);
        }

        return $count;
    }

    private function queriesFor(string $endpoint, int $tasks): int
    {
        self::ensureKernelShutdown();
        $this->setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $board                = $this->board('Board', tenantKey: 'tenant-a');
        $first                = $this->seed($board, $tasks);
        $level                = str_starts_with($endpoint, 'my:') ? TaskApiLevel::MyTasks : TaskApiLevel::Full;
        $this->issueToken($level);
        $this->em->clear();
        $path = strtr((string) preg_replace('/^my:/', '', $endpoint), ['{board}' => $board->getId(), '{first}' => $first]);

        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $holder->reset();
        $this->get($path);
        self::assertResponseIsSuccessful();
        $count = 0;
        foreach ($holder->getData() as $queries) {
            $count += count($queries);
        }

        return $count;
    }

    private function seed(TaskBoard $board, int $count): string
    {
        $colleague = $this->user('colleague-' . $count . '-' . $board->getId() . '@example.com');
        $previous  = null;
        $first     = null;
        for ($i = 0; $i < $count; ++$i) {
            $task = new Task(board: $board, title: 'Task ' . $i, creator: $this->owner, column: $board->getColumns()->get($i % 3), position: $i, tags: ['tag-' . ($i % 5)]);
            $task->addMember(new TaskMember(task: $task, user: $colleague, memberRole: TaskMemberRole::Assignee));
            $task->addMember(new TaskMember(task: $task, user: $this->owner, memberRole: TaskMemberRole::Watcher));
            $this->em->persist($task);
            $this->em->persist(new Task(board: $board, title: 'Item ' . $i, creator: $this->owner, parent: $task, tags: ['checklist:Steps']));
            $this->em->persist(new TaskTimeEntry($task, $this->owner, 15, new DateTimeImmutable('2026-11-01')));
            $this->em->persist(new TaskComment($task, $colleague, 'Comment ' . $i));
            if ($previous instanceof Task) {
                $this->em->persist(new TaskDependency($previous, $task, TaskDependencyType::Blocks));
            }
            $previous = $task;
            $first ??= $task;
        }
        for ($i = 0; $i < $count; ++$i) {
            $this->em->persist(new TaskComment($first, $colleague, 'On the first ' . $i));
        }
        $this->em->flush();

        return $first->getId();
    }
}
