<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Section;

use LogicException;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTabCheckEvent;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface;
use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;
use Nowo\TaskBoardBundle\Security\NullTaskBoardTeamMembershipResolver;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantResolverInterface;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

use function array_map;
use function http_build_query;

/**
 * Since 3.8.0: the host sections and tabs of the task page — the view check first (and the tenant), then the providers'
 * and the tab visibility checks' own answers; deny by default for the tabs.
 */
final class TaskHostSectionsTest extends TestCase
{
    private TestUser $owner;

    private TestUser $stranger;

    private Task $task;

    /** @var list<array{string, string}> */
    private array $logs = [];

    protected function setUp(): void
    {
        $this->owner    = new TestUser('1', 'owner@example.com');
        $this->stranger = new TestUser('2', 'stranger@example.com');
        $board          = new TaskBoard('Board', 'board', $this->owner);
        $board->setTenantKey('acme');
        $this->task = new Task(board: $board, title: 'Task', creator: $this->owner);
    }

    public function testNothingIsShownToSomeoneWhoCannotViewTheTask(): void
    {
        $provider = $this->provider([new TaskSection('mail', 'mail.html.twig')]);
        $sections = $this->sections(providers: [$provider], visibility: [$this->visibility(true)], sections: [['template' => 'a.html.twig']], tabs: [$this->tab('email')], timeBefore: 'timer.html.twig');

        self::assertSame(['before_time' => [], 'after_subtasks' => [], 'before_relations' => [], 'after_activity' => []], $sections->sections($this->task, $this->stranger));
        self::assertSame(['before_time' => [], 'after_subtasks' => [], 'before_relations' => [], 'after_activity' => []], $sections->sections($this->task, null));
        self::assertSame([], $sections->tabs($this->task, $this->stranger));
        self::assertSame([], $sections->tabs($this->task, null));
        self::assertNull($sections->viewer($this->task, $this->stranger));
        self::assertSame(0, $provider->calls, 'a provider is never asked for a viewer who cannot view the task');
    }

    public function testATaskOfAnotherTenantShowsNothing(): void
    {
        $provider = $this->provider([new TaskSection('mail', 'mail.html.twig')]);
        $sections = $this->sections(providers: [$provider], tenantContext: $this->tenantContext('other'));

        self::assertNull($sections->viewer($this->task, $this->owner));
        self::assertSame([], $sections->sections($this->task, $this->owner)['before_time']);
        self::assertSame(0, $provider->calls);

        $same = $this->sections(providers: [$provider], tenantContext: $this->tenantContext('acme'));
        self::assertSame(['mail'], $this->keys($same->sections($this->task, $this->owner)['before_time']));
    }

    public function testTheViewerCarriesIdsOnly(): void
    {
        $viewer = $this->sections()->viewer($this->task, $this->owner);

        self::assertInstanceOf(TaskSectionViewer::class, $viewer);
        self::assertSame('1', $viewer->userId);
        self::assertSame($this->task->getId(), $viewer->taskId);
        self::assertSame($this->task->getBoard()->getId(), $viewer->boardId);
        self::assertSame('acme', $viewer->tenantKey);
    }

    public function testTheTimeSlotTheConfiguredSectionsAndTheProvidersAreSortedByPosition(): void
    {
        $provider = $this->provider([
            new TaskSection('thread', 'thread.html.twig', TaskSectionPosition::AfterActivity, label: 'thread.title'),
            new TaskSection('notice', 'notice.html.twig', TaskSectionPosition::BeforeTime, -1),
        ]);
        $sections = $this->sections(
            providers: [$provider],
            sections: [
                ['template' => 'first.html.twig'],
                ['key' => 'crm', 'template' => 'crm.html.twig', 'position' => 'before_relations', 'order' => 2, 'label' => 'crm.title', 'label_domain' => 'host', 'icon' => 'link'],
                ['template' => 'subtasks.html.twig', 'position' => 'after_subtasks'],
            ],
            timeBefore: 'timer.html.twig',
        );

        $byPosition = $sections->sections($this->task, $this->owner);

        self::assertSame(['notice', 'task_time_before', 'section_0'], $this->keys($byPosition['before_time']));
        self::assertSame(['section_2'], $this->keys($byPosition['after_subtasks']));
        self::assertSame(['crm'], $this->keys($byPosition['before_relations']));
        self::assertSame(['thread'], $this->keys($byPosition['after_activity']));
        self::assertSame('timer.html.twig', $byPosition['before_time'][1]->template);
        $crm = $byPosition['before_relations'][0];
        self::assertSame('crm.title', $crm->label);
        self::assertSame('host', $crm->labelDomain);
        self::assertSame('link', $crm->icon);
        self::assertSame(2, $crm->order);
        self::assertSame($this->task->getId(), $provider->viewer?->taskId);
        self::assertSame('1', $provider->viewer?->userId);
    }

    public function testAnEmptyTimeSlotAddsNoSection(): void
    {
        self::assertSame([], $this->sections(timeBefore: '')->sections($this->task, $this->owner)['before_time']);
    }

    public function testATakenKeyIsLeftOutAndLogged(): void
    {
        $sections = $this->sections(
            providers: [$this->provider([new TaskSection('task_time_before', 'x.html.twig'), new TaskSection('mail', 'mail.html.twig')]), $this->provider([new TaskSection('mail', 'other.html.twig')])],
            timeBefore: 'timer.html.twig',
        );

        $before = $sections->sections($this->task, $this->owner)['before_time'];

        self::assertSame(['task_time_before', 'mail'], $this->keys($before));
        self::assertSame('timer.html.twig', $before[0]->template);
        self::assertSame('mail.html.twig', $before[1]->template);
        self::assertCount(2, $this->logs);
        self::assertSame('warning', $this->logs[0][0]);
    }

    public function testAFailingProviderIsLeftOutAndTheOthersStay(): void
    {
        $failing = new class implements TaskSectionProviderInterface {
            public function sections(TaskSectionViewer $viewer): iterable
            {
                yield new TaskSection('half', 'half.html.twig');

                throw new LogicException('secret detail');
            }
        };
        $wrong = new class implements TaskSectionProviderInterface {
            public function sections(TaskSectionViewer $viewer): iterable
            {
                return ['not a section'];
            }
        };
        $sections = $this->sections(providers: [$failing, $wrong, $this->provider([new TaskSection('mail', 'mail.html.twig')])]);

        self::assertSame(['mail'], $this->keys($sections->sections($this->task, $this->owner)['before_time']));
        $levels = array_map(static fn (array $log): string => $log[0], $this->logs);
        self::assertSame(['warning', 'debug', 'warning', 'debug'], $levels);
        self::assertStringNotContainsString('secret detail', $this->logs[0][1]);
    }

    public function testATabIsDeniedByDefault(): void
    {
        $sections = $this->sections(tabs: [$this->tab('email')]);

        self::assertSame([], $sections->tabs($this->task, $this->owner));
    }

    public function testNoTabsConfiguredAsksNothing(): void
    {
        $visibility = $this->visibility(true);
        self::assertSame([], $this->sections(visibility: [$visibility])->tabs($this->task, $this->owner));
        self::assertSame([], $visibility->asked);
    }

    public function testAVisibilityCheckAllowsATabAndItsLinkIsBuilt(): void
    {
        $visibility = $this->visibility(false, ['email']);
        $sections   = $this->sections(
            visibility: [$this->visibility(false), $visibility],
            tabs: [
                $this->tab('files', order: 5),
                $this->tab('email', ['taskId' => '{taskId}', 'boardId' => '{boardId}', 'tenant' => '{tenantKey}', 'mode' => 'thread'], -1) + ['label_domain' => 'host', 'icon' => 'mail'],
            ],
        );

        $tabs = $sections->tabs($this->task, $this->owner);

        self::assertCount(1, $tabs);
        self::assertSame('email', $tabs[0]['key']);
        self::assertSame('tab.email', $tabs[0]['label']);
        self::assertSame('host', $tabs[0]['label_domain']);
        self::assertSame('mail', $tabs[0]['icon']);
        self::assertSame('/route/app_email?' . http_build_query(['taskId' => $this->task->getId(), 'boardId' => $this->task->getBoard()->getId(), 'tenant' => 'acme', 'mode' => 'thread']), $tabs[0]['href']);
        self::assertSame(['email', 'files'], $visibility->asked, 'by order');
    }

    public function testATabWhoseRouteFailsIsDroppedAndLogged(): void
    {
        $urls = new class implements UrlGeneratorInterface {
            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                if ($name === 'app_broken') {
                    throw new RouteNotFoundException('secret route detail');
                }

                return '/' . $name;
            }
        };
        $logs   = &$this->logs;
        $logger = new class($logs) extends AbstractLogger {
            /** @param list<array{string, string}> $logs */
            public function __construct(private array &$logs)
            {
            }

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->logs[] = [(string) $level, $message . ' ' . ($context['route'] ?? '') . ' ' . ($context['class'] ?? '')];
            }
        };
        $sections = new TaskHostSections($this->checker(), $urls, [], [$this->visibility(true)], [], [$this->tab('broken'), $this->tab('email')], logger: $logger);

        self::assertSame(['/app_email'], array_map(static fn (array $tab): string => $tab['href'], $sections->tabs($this->task, $this->owner)));
        self::assertCount(1, $this->logs);
        self::assertSame('warning', $this->logs[0][0]);
        self::assertStringContainsString('app_broken', $this->logs[0][1]);
        self::assertStringContainsString(RouteNotFoundException::class, $this->logs[0][1]);
        self::assertStringNotContainsString('secret route detail', $this->logs[0][1]);
    }

    public function testTheTabsAreSortedByOrder(): void
    {
        $sections = $this->sections(visibility: [$this->visibility(true)], tabs: [$this->tab('b', order: 2), $this->tab('a', order: 1)]);

        self::assertSame(['a', 'b'], array_map(static fn (array $tab): string => $tab['key'], $sections->tabs($this->task, $this->owner)));
    }

    public function testATabCheckListenerGrantsOrDenies(): void
    {
        $dispatcher = new EventDispatcher();
        $events     = [];
        $dispatcher->addListener(TaskBoardEvents::TASK_TAB_CHECK, static function (TaskTabCheckEvent $event) use (&$events): void {
            $events[] = [$event->getTabKey(), $event->isDefaultGranted()];
            $event->getTabKey() === 'email' ? $event->grant() : $event->deny();
        });
        $sections = $this->sections(visibility: [$this->visibility(false, ['files'])], tabs: [$this->tab('email'), $this->tab('files')], dispatcher: $dispatcher);

        self::assertSame(['email'], array_map(static fn (array $tab): string => $tab['key'], $sections->tabs($this->task, $this->owner)));
        self::assertSame([['email', false], ['files', true]], $events);
    }

    public function testAFailingVisibilityCheckCountsAsFalse(): void
    {
        $failing = new class implements TaskTabVisibilityInterface {
            public function isTabVisible(string $tabKey, TaskSectionViewer $viewer): bool
            {
                throw new LogicException('boom');
            }
        };
        $sections = $this->sections(visibility: [$failing], tabs: [$this->tab('email')]);

        self::assertSame([], $sections->tabs($this->task, $this->owner));
        self::assertSame('warning', $this->logs[0][0]);
    }

    public function testWithoutALoggerFailuresAreSilent(): void
    {
        $failing = new class implements TaskSectionProviderInterface {
            public function sections(TaskSectionViewer $viewer): iterable
            {
                throw new LogicException('boom');
            }
        };
        $sections = new TaskHostSections($this->checker(), $this->urls(), [$failing]);

        self::assertSame([], $sections->sections($this->task, $this->owner)['before_time']);
    }

    /**
     * @param iterable<TaskSectionProviderInterface> $providers
     * @param iterable<TaskTabVisibilityInterface> $visibility
     * @param list<array{key?: ?string, template: string, position?: string, order?: int, label?: ?string, label_domain?: string, icon?: ?string}> $sections
     * @param list<array{key: string, label: string, route: string, route_parameters?: array<string, scalar|null>, label_domain?: string, icon?: ?string, order?: int}> $tabs
     */
    private function sections(
        iterable $providers = [],
        iterable $visibility = [],
        array $sections = [],
        array $tabs = [],
        ?string $timeBefore = null,
        ?TaskBoardTenantContext $tenantContext = null,
        ?EventDispatcher $dispatcher = null,
    ): TaskHostSections {
        $logs   = &$this->logs;
        $logger = new class($logs) extends AbstractLogger {
            /** @param list<array{string, string}> $logs */
            public function __construct(private array &$logs)
            {
            }

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->logs[] = [(string) $level, (string) $message];
            }
        };

        return new TaskHostSections($this->checker(), $this->urls(), $providers, $visibility, $sections, $tabs, $timeBefore, $tenantContext, $dispatcher, $logger);
    }

    /**
     * @param array<string, scalar|null> $parameters
     *
     * @return array{key: string, label: string, route: string, route_parameters: array<string, scalar|null>, order: int}
     */
    private function tab(string $key, array $parameters = [], int $order = 0): array
    {
        return ['key' => $key, 'label' => 'tab.' . $key, 'route' => 'app_' . $key, 'route_parameters' => $parameters, 'order' => $order];
    }

    /**
     * @param list<TaskSection> $sections
     */
    private function provider(array $sections): RecordingSectionProvider
    {
        return new RecordingSectionProvider($sections);
    }

    /**
     * @param list<string> $allowed
     */
    private function visibility(bool $all, array $allowed = []): RecordingTabVisibility
    {
        return new RecordingTabVisibility($all, $allowed);
    }

    /**
     * @param list<TaskSection> $sections
     *
     * @return list<string>
     */
    private function keys(array $sections): array
    {
        return array_map(static fn (TaskSection $section): string => $section->key, $sections);
    }

    private function checker(): TaskBoardResourceAccessChecker
    {
        $repository = $this->createStub(TeamMemberRepositoryInterface::class);
        $repository->method('findByUserId')->willReturn([]);

        return new TaskBoardResourceAccessChecker($repository, new NullTaskBoardTeamMembershipResolver());
    }

    private function urls(): UrlGeneratorInterface
    {
        return new class implements UrlGeneratorInterface {
            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return '/route/' . $name . ($parameters === [] ? '' : '?' . http_build_query($parameters));
            }
        };
    }

    private function tenantContext(string $tenantKey): TaskBoardTenantContext
    {
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['tenantSlug' => $tenantKey]));
        $resolver = new class implements TaskBoardTenantResolverInterface {
            public function resolve(string $tenantSlug, object $user): TaskBoardTenant
            {
                return new TaskBoardTenant($tenantSlug, $tenantSlug, $tenantSlug);
            }
        };

        return new TaskBoardTenantContext($requests, $resolver, true);
    }
}
