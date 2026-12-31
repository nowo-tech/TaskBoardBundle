<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch\ListedTasksBatch;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

use function array_keys;
use function array_map;
use function array_values;
use function count;
use function fwrite;
use function sprintf;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function substr;

use const STDERR;

/**
 * Since 3.34.1: the steps, the parents and the subtasks of the task page and panel are the tasks the person may read, with
 * the default rule and with the listeners of a host application, at the same number of queries whatever the board holds.
 */
final class TaskPageReadersTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const BY_TASK = 'task listener';

    private const BY_BOARD = 'board listener';

    private const MEMBER = 'a member of some tasks, no listener';

    /** Since 3.35.0: `security.access_batch`. */
    private const BY_HOOK = 'host hook of many tasks';

    /** Since 3.35.0: the same rules with `board.views.query: legacy`. */
    private const LEGACY = 'legacy queries, ';

    private AppUser $colleague;

    private TaskBoard $board;

    /** @var array<string, Task> by title; the "Veiled" ones are not readable */
    private array $tasks = [];

    /** @var array<string, int> how often the host application was asked about a task */
    private array $asked = [];

    protected function setUp(): void
    {
        self::$taskBoardConfig = self::$taskBoardConfig !== [] ? self::$taskBoardConfig : ['move' => ['enabled' => true]];
        parent::setUp();
        ListedTasksBatch::$allowed = [];
        ListedTasksBatch::$calls   = 0;
        $this->tasks               = [];
        $this->asked               = [];
        $this->colleague           = $this->user('colleague@example.com');
        $this->board               = $this->board('Home', creator: $this->colleague);
        $this->login($this->owner);
    }

    /** @return iterable<string, array{string}> */
    public static function rules(): iterable
    {
        foreach ([self::BY_TASK, self::BY_BOARD, self::MEMBER] as $rule) {
            yield $rule => [$rule];
            yield self::LEGACY . $rule => [self::LEGACY . $rule];
        }
        yield self::BY_HOOK => [self::BY_HOOK];
    }

    #[DataProvider('rules')]
    public function testThePageAndThePanelShowReadableTasksOnly(string $rule): void
    {
        $this->start($rule);

        foreach (['', '/panel'] as $view) {
            $crawler = $this->open('Main', $view);
            self::assertSame(['Story'], $this->links($crawler, '.nowo-task-detail__parents a'));
            self::assertSame('Main', $crawler->filter('.nowo-task-detail__parents [aria-current="page"]')->text());
            self::assertSame('Story', $crawler->filter('.nowo-task-nav__parent-title')->text());
            // Main, (veiled), Beside: the second of two.
            $steps = $crawler->filter('[data-nowo-task-nav="subtasks"]');
            self::assertSame('Subtask 1/2', $steps->filter('[data-nowo-task-nav-position]')->text());
            self::assertSame(['Beside'], $steps->filter('a.nowo-task-nav__step')->each(static fn (Crawler $link): string => (string) $link->attr('data-title')));
            self::assertSame('Child', $crawler->filter('.nowo-task-nav__first-subtask')->attr('data-title'));
            self::assertSame(['Child', 'Grandchild', 'Last child'], $this->links($crawler, '.nowo-task-subtree__title'));
            self::assertSame('1/3', $crawler->filter('.nowo-task-detail__subtasks .nowo-task-section__count')->text());
            self::assertSame(['3', '1'], [$crawler->filter('.nowo-task-subtasks__progress')->attr('max'), $crawler->filter('.nowo-task-subtasks__progress')->attr('value')]);
            self::assertStringContainsString('0/1', $crawler->filter('.nowo-task-subtree__progress')->first()->text());
            // The sum of the subtasks shown: 60 + 60 + 60 minutes.
            self::assertStringContainsString('3 h', $crawler->filter('.nowo-task-detail__timesheet')->text());
            $this->assertNothingVeiled();

            // The parent is not readable: a task without parents, and no subtask steps.
            $crawler = $this->open('Story', $view);
            self::assertCount(0, $crawler->filter('.nowo-task-detail__parents, .nowo-task-nav__parent, [data-nowo-task-nav="subtasks"]'));
            $this->assertNothingVeiled();

            // Under a parent out of reach, further down: the readable ones above it stay.
            $crawler = $this->open('Below', $view);
            self::assertSame(['Story', 'Main'], $this->links($crawler, '.nowo-task-detail__parents a'));
            self::assertCount(0, $crawler->filter('.nowo-task-nav__parent, [data-nowo-task-nav="subtasks"]'));
            $this->assertNothingVeiled();

            // No readable subtask: the section of a task without subtasks.
            $crawler = $this->open('Second', $view);
            self::assertCount(0, $crawler->filter('.nowo-task-detail__subtasks .nowo-task-section__count, .nowo-task-nav__first-subtask, .nowo-task-subtree'));
            self::assertStringContainsString('No subtasks.', $crawler->filter('.nowo-task-detail__subtasks')->text());
            $this->assertNothingVeiled();
        }
    }

    #[DataProvider('rules')]
    public function testPreviousAndNextGoToTheNearestReadableTask(string $rule): void
    {
        $this->start($rule);
        foreach (['', '?from=list'] as $query) {
            $crawler = $this->open('Second', $query);
            $steps   = $crawler->filter('[data-nowo-task-nav="view"]');
            self::assertStringStartsWith('2/10', $steps->filter('[data-nowo-task-nav-position]')->text(), 'ten of the eighteen tasks are readable');
            self::assertSame(['First', 'Third'], $steps->filter('a.nowo-task-nav__step')->each(static fn (Crawler $link): string => (string) $link->attr('data-title')));
            $this->assertNothingVeiled();
        }
        // The first of all, and one with three veiled tasks between it and the next readable one.
        self::assertSame(['Second'], $this->open('First', '')->filter('[data-nowo-task-nav="view"] a.nowo-task-nav__step')->each(static fn (Crawler $link): string => (string) $link->attr('data-title')));
        self::assertSame(['Second', 'Story'], $this->open('Third', '')->filter('[data-nowo-task-nav="view"] a.nowo-task-nav__step')->each(static fn (Crawler $link): string => (string) $link->attr('data-title')));
    }

    /** Whoever may read everything sees the whole tree. */
    public function testAReaderOfTheWholeBoardSeesEveryTask(): void
    {
        $this->plant();
        $this->login($this->colleague);
        $crawler = $this->open('Main', '');

        self::assertSame(['Veiled epic', 'Story'], $this->links($crawler, '.nowo-task-detail__parents a'));
        self::assertSame('Subtask 2/4', $crawler->filter('[data-nowo-task-nav="subtasks"] [data-nowo-task-nav-position]')->text());
        self::assertSame(['Child', 'Grandchild', 'Veiled leaf', 'Veiled child', 'Below', 'Last child'], $this->links($crawler, '.nowo-task-subtree__title'));
        self::assertSame('1/6', $crawler->filter('.nowo-task-detail__subtasks .nowo-task-section__count')->text());
    }

    /** The parents the add task dialog offers: no indent under a parent that is not offered. */
    public function testTheParentChoicesDoNotShowTheLevelOfAnUnreadableParent(): void
    {
        $this->restart(['board' => ['views' => ['pickers' => 'choices']]]);
        $this->plant();
        $this->apply(self::BY_TASK);
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/task/new', server: ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseIsSuccessful();
        $labels = $crawler->filter('select[name="task_form[parentId]"] option')->each(static fn (Crawler $option): string => $option->text());

        self::assertContains('Story', $labels);
        self::assertContains('— Main', $labels);
        self::assertContains('Below', $labels);
        $this->assertNothingVeiled();
    }

    /** A copy leaves out the subtasks the person may not read, a move with one of them is refused; neither names them. */
    public function testCopyAndMoveDoNotNameAnUnreadableSubtask(): void
    {
        $this->plant();
        $target = $this->board('Target');
        $this->apply(self::BY_TASK);

        foreach (['duplicate' => '3 subtask(s) you cannot see are left out.', 'move-board' => 'A subtask you cannot see would move with it.'] as $action => $text) {
            $this->client->request('GET', self::BASE . '/task/' . $this->tasks['Main']->getId() . '/' . $action . '?copy[target]=' . $target->getId() . '&copy[subtasks]=1');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString($text, $this->client->getCrawler()->filter('body')->text());
            $this->assertNothingVeiled();
        }
    }

    /** One neutral answer when the cycle goes through a task the person may not read. */
    #[DataProvider('rules')]
    public function testARefusedCycleSaysSoOnlyToTheReadersOfItsTasks(string $rule): void
    {
        $this->prepare($rule);
        $this->relate('First', 'Veiled one');
        $this->relate('Veiled one', 'Second');
        $this->relate('Second', 'Third');
        $this->apply($rule);

        self::assertSame(['Choose another task of this board.'], $this->block('Second', 'First'));
        self::assertSame(['Choose another task of this board.'], $this->block('Third', 'First'));
        self::assertSame(['Not added: this dependency would create a cycle (the other task already depends on this one).'], $this->block('Third', 'Second'), 'both are readable');
        $this->login($this->colleague);
        if ($rule !== self::BY_HOOK && !str_ends_with($rule, self::BY_TASK)) {
            self::assertSame(['Not added: this dependency would create a cycle (the other task already depends on this one).'], $this->block('Third', 'First'));
        }
        self::assertCount(3, $this->em->getRepository(TaskDependency::class)->findAll());
    }

    #[DataProvider('rules')]
    public function testThePageCostsTheSameQueriesWithManySubtasks(string $rule): void
    {
        $this->start($rule);
        $small = $this->queries('Main');
        for ($i = 0; $i < 30; ++$i) {
            $creator = $this->user(sprintf('creator-%d@example.com', $i));
            $child   = $this->grow('Many ' . $i, 'Main', $i % 2 === 0, $creator);
            $this->grow('Veiled many ' . $i, $child->getTitle(), false, $creator);
            $this->grow('Many below ' . $i, 'Veiled many ' . $i, true, $creator);
        }
        $this->asked = [];
        $calls       = ListedTasksBatch::$calls;
        $large       = $this->queries('Main');
        self::assertSame($small, $large);
        if ($rule === self::BY_HOOK) {
            self::assertSame([$this->tasks['Main']->getId()], array_keys($this->asked), 'the hook decides the other tasks');
            self::assertLessThanOrEqual(6, (ListedTasksBatch::$calls - $calls) / 2, 'a call per question, not per task');
        }
        fwrite(STDERR, sprintf("\n[budget] task page, %s: %d queries with 17 tasks around it and with 107\n", $rule, $large));
        foreach ($this->asked as $id => $times) {
            if ($id !== $this->tasks['Main']->getId()) {
                self::assertSame(1, $times, 'each other task is asked once');
            }
        }
    }

    public function testAReaderOfEverythingPaysNoMoreQueries(): void
    {
        $manager = $this->user('manager@example.com', ['ROLE_ADMIN', 'ROLE_TASK_BOARD_MANAGE', 'ROLE_USER']);
        $this->plant();
        $this->login($manager);
        $small = $this->queries('Main');
        for ($i = 0; $i < 30; ++$i) {
            $this->grow('Many ' . $i, 'Main', false);
        }
        $large = $this->queries('Main');
        self::assertSame($small, $large);
        fwrite(STDERR, sprintf("\n[budget] task page, nothing hidden: %d queries\n", $large));
    }

    /** The tree, then the rule that hides the "Veiled" tasks of it. */
    private function start(string $rule): void
    {
        $this->prepare($rule);
        $this->apply($rule);
    }

    /** The tree, on the configuration of the rule. */
    private function prepare(string $rule): void
    {
        if ($rule === self::BY_HOOK) {
            $this->restart(['security' => ['access_batch' => ListedTasksBatch::class], '__register' => [ListedTasksBatch::class]]);
        } elseif (str_starts_with($rule, self::LEGACY)) {
            $this->restart(['board' => ['views' => ['query' => 'legacy']]]);
        }
        $this->plant();
    }

    /** @param array<string, mixed> $config */
    private function restart(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = ['move' => ['enabled' => true]] + $config;
        $this->setUp();
    }

    private function plant(): void
    {
        // In this order in the first column.
        $this->grow('First', null, true);
        $this->grow('Veiled one', null, false);
        $this->grow('Veiled two', null, false);
        $this->grow('Second', null, true);
        $this->grow('Third', null, true);
        $this->grow('Veiled under second', 'Second', false);
        $this->grow('Veiled epic', null, false);
        $this->grow('Story', 'Veiled epic', true);
        $this->grow('Veiled twin', 'Story', false);
        $this->grow('Main', 'Story', true);
        $this->grow('Veiled other twin', 'Story', false);
        $this->grow('Beside', 'Story', true);
        $this->grow('Child', 'Main', true);
        $this->grow('Grandchild', 'Child', true);
        $this->grow('Veiled leaf', 'Child', false);
        $this->grow('Veiled child', 'Main', false);
        $this->grow('Below', 'Veiled child', true);
        $this->grow('Last child', 'Main', true);
    }

    private function grow(string $title, ?string $parent, bool $readable, ?AppUser $creator = null): Task
    {
        $board  = $this->em->find(TaskBoard::class, $this->board->getId()) ?? $this->board;
        $parent = $parent === null ? null : $this->em->find(Task::class, $this->tasks[$parent]->getId());
        $task   = new Task(board: $board, title: $title, creator: $this->em->find(AppUser::class, ($creator ?? $this->colleague)->getId()) ?? $this->colleague, column: $board->getColumns()->get(0), parent: $parent, position: count($this->tasks));
        $task->setEstimatedMinutes(60);
        if ($title === 'Last child') {
            $task->markCompleted();
        }
        if ($readable) {
            $task->addMember(new TaskMember(task: $task, user: $this->em->find(AppUser::class, $this->owner->getId()) ?? $this->owner, memberRole: TaskMemberRole::Assignee));
        }
        $this->em->persist($task);
        $this->em->flush();

        if (!str_starts_with($title, 'Veiled')) {
            ListedTasksBatch::$allowed[] = $task->getId();
        }

        return $this->tasks[$title] = $task;
    }

    private function apply(string $rule): void
    {
        $rule = str_starts_with($rule, self::LEGACY) ? substr($rule, strlen(self::LEGACY)) : $rule;
        if ($rule === self::MEMBER) {
            return;
        }
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        if ($rule === self::BY_BOARD) {
            $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event): void {
                $user = $event->getSubject();
                if ($event->getBoardId() === $this->board->getId() && $user instanceof AppUser && $user->getId() === $this->owner->getId()) {
                    $event->deny();
                }
            });

            return;
        }
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            $event->grant();
        });
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, function (TaskAccessCheckEvent $event): void {
            $this->asked[$event->getTaskId()] = ($this->asked[$event->getTaskId()] ?? 0) + 1;
            foreach ($this->tasks as $title => $task) {
                if ($task->getId() === $event->getTaskId() && str_starts_with($title, 'Veiled')) {
                    $event->deny();
                }
            }
        });
    }

    private function open(string $title, string $view): Crawler
    {
        $crawler = $this->client->request('GET', self::BASE . '/task/' . $this->tasks[$title]->getId() . $view);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function queries(string $title): int
    {
        $this->open($title, '');
        $this->asked = [];
        $holder      = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $holder->reset();
        $this->open($title, '');

        $count = 0;
        foreach ($holder->getData() as $queries) {
            foreach ($queries as $query) {
                // The minutes of each subtask shown are read from its own entries, as before: not part of this budget.
                $count += preg_match('/ FROM task_board_task_time_entries t0 WHERE t0\.task_id = \?$/', (string) $query['sql']) === 1 ? 0 : 1;
            }
        }

        return $count;
    }

    /** @return list<string> */
    private function links(Crawler $crawler, string $selector): array
    {
        return array_values($crawler->filter($selector)->each(static fn (Crawler $link): string => $link->text(null, true)));
    }

    private function assertNothingVeiled(): void
    {
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Veiled', $body);
        foreach ($this->tasks as $title => $task) {
            if (str_starts_with($title, 'Veiled')) {
                self::assertStringNotContainsString($task->getId(), $body, $title);
            }
        }
    }

    private function relate(string $source, string $target): void
    {
        $from = $this->em->find(Task::class, $this->tasks[$source]->getId());
        $to   = $this->em->find(Task::class, $this->tasks[$target]->getId());
        self::assertInstanceOf(Task::class, $from);
        self::assertInstanceOf(Task::class, $to);
        $this->em->persist(new TaskDependency($from, $to, TaskDependencyType::Blocks));
        $this->em->flush();
    }

    /** @return list<string> the flash messages of "`$source` blocks `$target`" */
    private function block(string $source, string $target): array
    {
        $this->client->request('POST', self::BASE . '/task/' . $this->tasks[$source]->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', 'taskId' => $this->tasks[$target]->getId(), '_token' => PredictableCsrfTokenManager::value('task_dependency')]]);
        self::assertResponseRedirects();
        $session = $this->client->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $flashes = $session->getFlashBag()->all();
        $session->save();

        return array_values(array_map(strval(...), array_merge(...array_values($flashes))));
    }
}
