<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Security;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\PersistentCollection;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Repository\TaskReferenceLookupInterface;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskAccessDeciders;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskBoardTeamMembershipResolverInterface;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantResolverInterface;
use Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch\ListedTasksBatch;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

use function array_keys;

/**
 * Since 3.34.1: which related tasks a person may read, without a database.
 */
final class TaskRelationAccessTest extends TestCase
{
    private stdClass $user;

    private TaskBoard $board;

    protected function setUp(): void
    {
        $this->user  = new stdClass();
        $this->board = new TaskBoard('Home', 'home', $this->user);
    }

    public function testATaskInTheTrashOrOnABoardInTheTrashIsNotReadable(): void
    {
        $live    = new Task($this->board, 'Live', $this->user);
        $trashed = new Task($this->board, 'Trashed', $this->user);
        (new ReflectionProperty(Task::class, 'trashedAt'))->setValue($trashed, new DateTimeImmutable());
        $away = new TaskBoard('Away', 'away', $this->user);
        (new ReflectionProperty(TaskBoard::class, 'trashedAt'))->setValue($away, new DateTimeImmutable());

        self::assertSame([$live->getId()], array_keys($this->access()->readable($this->user, [$live, $trashed, new Task($away, 'Away', $this->user)])));
        self::assertSame([], $this->access()->readable($this->user, []));
    }

    public function testATaskOfAnotherTenantIsNotReadable(): void
    {
        $this->board->setTenantKey('42');
        $other = new TaskBoard('Other', 'other', $this->user);
        $other->setTenantKey('43');
        $request = new Request();
        $request->attributes->set(TaskBoardTenantContext::ATTRIBUTE, new TaskBoardTenant('42', 'acme', 'Acme'));
        $stack = new RequestStack();
        $stack->push($request);
        $access = new TaskRelationAccess($this->checker(), null, new TaskBoardTenantContext($stack, $this->createStub(TaskBoardTenantResolverInterface::class), true));

        $own = new Task($this->board, 'Own', $this->user);
        self::assertSame([$own->getId()], array_keys($access->readable($this->user, [$own, new Task($other, 'Other', $this->user)])));
        self::assertFalse($access->seesEverything($this->user));
    }

    public function testTheReaderOfAPageLoadsTogetherAndAsksOnce(): void
    {
        $asked      = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use (&$asked): void {
            $asked[] = $event->getTaskId();
            $event->grant();
        });
        $loaded = new Task($this->board, 'Loaded', $this->user);
        $lazy   = new Task($this->board, 'Lazy', $this->user);
        (new ReflectionProperty(Task::class, 'members'))->setValue($lazy, new PersistentCollection($this->createStub(EntityManagerInterface::class), new ClassMetadata(TaskMember::class), new ArrayCollection()));
        $lazy->getMembers()->setInitialized(false);

        $lookup = $this->createMock(TaskReferenceLookupInterface::class);
        $lookup->expects(self::once())->method('load')->with([$lazy->getId()])->willReturn([]);
        $reader = (new TaskRelationAccess($this->checker($dispatcher), $lookup))->reader($this->user, [$loaded, $lazy]);
        self::assertSame([], $asked, 'nothing is asked before it is needed');
        self::assertTrue($reader($loaded) && $reader($loaded) && $reader($lazy));
        $trashed = new Task($this->board, 'Trashed', $this->user);
        (new ReflectionProperty(Task::class, 'trashedAt'))->setValue($trashed, new DateTimeImmutable());
        self::assertFalse($reader($trashed));
        self::assertSame([$loaded->getId(), $lazy->getId()], $asked);

        $unused = $this->createMock(TaskReferenceLookupInterface::class);
        $unused->expects(self::never())->method('load');
        self::assertTrue((new TaskRelationAccess($this->checker(), $unused))->reader($this->user, [$lazy])($lazy), 'nothing hides a task');
    }

    /** Since 3.35.0: the previous / next steps know the board's tasks by id only. */
    public function testTheReaderOfABoardDecidesIdsWithoutLoadingThemWhereOneDecisionCoversThem(): void
    {
        $task   = new Task($this->board, 'Held', $this->user);
        $lookup = $this->createMock(TaskReferenceLookupInterface::class);
        $lookup->expects(self::never())->method('load');

        // Nothing hides a task.
        $open = (new TaskRelationAccess($this->checker(), $lookup))->boardReader($this->user, $this->board, ['a'], [$task]);
        self::assertTrue($open('a') && $open($task));
        // The board's creator, no listener: the board's own decision.
        $scoped = (new TaskRelationAccess($this->checker(scoping: true), $lookup))->boardReader($this->user, $this->board, ['a'], [$task]);
        self::assertTrue($scoped('a') && $scoped($task));
        self::assertFalse($scoped('b'), 'an id it was not given');
    }

    public function testTheReaderOfABoardAsksEachTaskOnceWhenAListenerMayAnswer(): void
    {
        $asked      = [];
        $dispatcher = new EventDispatcher();
        $hidden     = new Task($this->board, 'Hidden', $this->user);
        $shown      = new Task($this->board, 'Shown', $this->user);
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use (&$asked, $hidden): void {
            $asked[] = $event->getTaskId();
            $event->getTaskId() === $hidden->getId() ? $event->deny() : $event->grant();
        });
        $lookup = $this->createMock(TaskReferenceLookupInterface::class);
        $lookup->expects(self::once())->method('load')->willReturn([$hidden->getId() => $hidden, $shown->getId() => $shown]);
        $reader = (new TaskRelationAccess($this->checker($dispatcher), $lookup))->boardReader($this->user, $this->board, [$hidden->getId(), $shown->getId()], [$shown]);

        self::assertSame([false, true, true, false], [$reader($hidden->getId()), $reader($shown->getId()), $reader($shown), $reader($hidden)]);
        self::assertSame([$hidden->getId(), $shown->getId()], $asked);
    }

    /** Since 3.35.0: `security.access_batch` decides the live tasks of a board together, in the request's tenant only. */
    public function testTheHostHookDecidesTheTasksOfABoardTogether(): void
    {
        $shown   = new Task($this->board, 'Shown', $this->user);
        $hidden  = new Task($this->board, 'Hidden', $this->user);
        $trashed = new Task($this->board, 'Trashed', $this->user);
        (new ReflectionProperty(Task::class, 'trashedAt'))->setValue($trashed, new DateTimeImmutable());
        $foreign = new TaskBoard('Foreign', 'foreign', $this->user);
        $foreign->setTenantKey('43');
        $away = new Task($foreign, 'Away', $this->user);
        $this->board->setTenantKey('42');
        $request = new Request();
        $request->attributes->set(TaskBoardTenantContext::ATTRIBUTE, new TaskBoardTenant('42', 'acme', 'Acme'));
        $stack = new RequestStack();
        $stack->push($request);
        $tenants                   = new TaskBoardTenantContext($stack, $this->createStub(TaskBoardTenantResolverInterface::class), true);
        ListedTasksBatch::$allowed = [$shown->getId(), $trashed->getId(), $away->getId()];
        ListedTasksBatch::$calls   = 0;
        $dispatcher                = new EventDispatcher();
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use ($shown, $hidden): void {
            self::assertNotContains($event->getTaskId(), [$shown->getId(), $hidden->getId()]);
        });
        $checker = $this->checker($dispatcher);
        $access  = new TaskRelationAccess($checker, null, $tenants, new TaskAccessDeciders($checker, new ListedTasksBatch()));

        self::assertFalse($access->seesEverything($this->user));
        self::assertSame([$shown->getId()], array_keys($access->readable($this->user, [$shown, $hidden, $trashed, $away])));
        self::assertSame(1, ListedTasksBatch::$calls);
        $reader = $access->boardReader($this->user, $this->board, [$shown->getId(), $hidden->getId()], [$hidden]);
        self::assertSame([true, false, false], [$reader($shown->getId()), $reader($hidden), $reader($away)]);
        self::assertFalse($access->boardReader($this->user, $foreign, [$away->getId()], [])($away->getId()), 'a board of another tenant');
        self::assertSame(2, ListedTasksBatch::$calls);
        self::assertFalse((new TaskRelationAccess($checker, null, null, new TaskAccessDeciders($checker, new ListedTasksBatch())))->seesEverything($this->user));
        ListedTasksBatch::$allowed = [];
    }

    public function testStoredNamesAreKeptOnlyWhereNothingHidesATask(): void
    {
        $task = new Task($this->board, 'Main', $this->user);
        $rows = [
            'removed' => [TaskChangeType::DependencyRemoved, 'Deleted', null, 'blocks', new DateTimeImmutable()],
            'title'   => [TaskChangeType::Title, 'A', 'B', null, new DateTimeImmutable()],
        ];

        $open = $this->access()->history($task, $this->user, $rows);
        self::assertSame(['removed'], array_keys($open), 'the rows that name another task');
        self::assertSame(['Deleted', false, null, false, 'blocks'], [$open['removed']->old, $open['removed']->oldHidden, $open['removed']->new, $open['removed']->newHidden, $open['removed']->relation]);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event): void {});
        $hidden = (new TaskRelationAccess($this->checker($dispatcher)))->history($task, $this->user, $rows);
        self::assertSame([null, true], [$hidden['removed']->old, $hidden['removed']->oldHidden]);
        self::assertFalse((new TaskRelationAccess($this->checker(scoping: true)))->seesEverything($this->user), 'the default rule scopes the boards');
    }

    /** A row of before 3.34.1 is read through the dependency the task still has. */
    public function testAnOlderRowGivenOnItsOwnFindsTheDependencyOfItsWrite(): void
    {
        $task = new Task($this->board, 'Main', $this->user);
        $task->addOutgoingDependency(new TaskDependency($task, new Task($this->board, 'Other', $this->user), TaskDependencyType::Blocks));
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event): void {});

        $shown = (new TaskRelationAccess($this->checker($dispatcher)))->history($task, $this->user, [
            'same'    => [TaskChangeType::DependencyAdded, null, 'Other', 'blocks', new DateTimeImmutable()],
            'earlier' => [TaskChangeType::DependencyAdded, null, 'Other', 'blocks', new DateTimeImmutable('-1 day')],
        ]);

        self::assertSame(['Other', null], [$shown['same']->new, $shown['earlier']->new]);
    }

    public function testWithoutAPersonNothingIsNamed(): void
    {
        $task  = new Task($this->board, 'Main', $this->user);
        $other = new Task($this->board, 'Other', $this->user);
        $task->addOutgoingDependency($dependency = new TaskDependency($task, $other, TaskDependencyType::Blocks));

        self::assertSame([], $this->access()->of($task, null)->dependencies);
        self::assertSame($other, $this->access()->of($task, $this->user)->dependencies[0]->other);
        self::assertSame(['blocked_by', $task], [$this->access()->of($other, $this->user)->dependencies[0]->relation, $this->access()->of($other, $this->user)->dependencies[0]->other]);
        self::assertTrue($this->access()->mayName($other, $dependency->getId(), $this->user));
        self::assertFalse($this->access()->mayName($task, 'unknown', $this->user));
    }

    private function access(): TaskRelationAccess
    {
        return new TaskRelationAccess($this->checker());
    }

    private function checker(?EventDispatcher $dispatcher = null, bool $scoping = false): TaskBoardResourceAccessChecker
    {
        return new TaskBoardResourceAccessChecker($this->createStub(TeamMemberRepositoryInterface::class), $this->createStub(TaskBoardTeamMembershipResolverInterface::class), eventDispatcher: $dispatcher, scopingEnabled: $scoping);
    }
}
