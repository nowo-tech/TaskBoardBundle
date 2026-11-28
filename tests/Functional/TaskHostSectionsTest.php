<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTabCheckEvent;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedHostSections;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function strpos;
use function trim;

/**
 * Since 3.8.0: host sections (templates.task_sections, tagged providers) and host tabs (templates.task_tabs) of the task
 * page and panel, beside the kept templates.task_time_before.
 */
final class TaskHostSectionsTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const TABS = [
        ['key' => 'email', 'label' => 'E-mail', 'icon' => 'mail', 'route' => 'nowo_task_board_board', 'route_parameters' => ['boardId' => '{boardId}']],
        ['key' => 'files', 'label' => 'Files', 'route' => 'nowo_task_board_board', 'route_parameters' => ['boardId' => '{boardId}'], 'order' => 5],
    ];

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config): void
    {
        ScriptedHostSections::reset();
        self::$taskBoardConfig = $config;
        self::ensureKernelShutdown();
        $this->setUp();
        $this->login($this->owner);
    }

    protected function tearDown(): void
    {
        ScriptedHostSections::reset();
        parent::tearDown();
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    public function testWithoutConfigurationNothingChanges(): void
    {
        $this->boot([]);
        $task = $this->task($this->board(), 'Plain');

        foreach (['', '/panel'] as $suffix) {
            $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . $suffix);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('[data-testid="nowo-task-tabs"]'), $suffix);
            self::assertCount(0, $crawler->filter('[data-nowo-task-host-section]'), $suffix);
            self::assertCount(0, $crawler->filter('[data-testid="host-section"]'), $suffix);
        }
    }

    public function testTheConfiguredSectionsRenderAtTheirPositionsWithTheTimeSlotFirst(): void
    {
        $this->boot(['templates' => [
            'task_time_before' => 'host_timer.html.twig',
            'task_sections'    => [
                ['key' => 'activity', 'template' => 'host_section.html.twig', 'position' => 'after_activity'],
                ['key' => 'relations', 'template' => 'host_section.html.twig', 'position' => 'before_relations'],
                ['key' => 'time', 'template' => 'host_section.html.twig'],
                ['key' => 'subtasks', 'template' => 'host_section.html.twig', 'position' => 'after_subtasks'],
            ],
        ]]);
        $task = $this->task($this->board(), 'Sectioned');

        foreach (['', '/panel'] as $suffix) {
            $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . $suffix);
            self::assertResponseIsSuccessful();
            self::assertCount(1, $crawler->filter('[data-testid="host-timer"]'), 'templates.task_time_before is kept' . $suffix);
            self::assertSame(['subtasks', 'time', 'relations', 'activity'], $crawler->filter('[data-testid="host-section"]')->each(static fn (Crawler $node): string => $node->text()), 'page order' . $suffix);
            self::assertSame(['after_subtasks', 'before_time', 'before_relations', 'after_activity'], $crawler->filter('[data-testid="host-section"]')->each(static fn (Crawler $node): string => (string) $node->attr('data-position')));
            // The timer comes before the before_time sections, both before the Time section.
            $html = $crawler->filter('body')->html();
            self::assertLessThan(strpos($html, '>time</div>'), strpos($html, 'data-testid="host-timer"'));
            self::assertCount(0, $crawler->filter('[data-nowo-task-host-section]'), 'unlabelled sections have no bundle wrapper');
        }
    }

    public function testAProviderSectionAndTheTabsFollowTheirChecks(): void
    {
        $this->boot(['__host_sections' => true, 'templates' => ['task_tabs' => self::TABS]]);
        $board                              = $this->board();
        $task                               = $this->task($board, 'Client work');
        ScriptedHostSections::$sectionUsers = [(string) $this->owner->getId()];
        ScriptedHostSections::$visibleTabs  = ['email'];

        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertResponseIsSuccessful();

        $section = $crawler->filter('section[data-nowo-task-host-section="crm"]');
        self::assertCount(1, $section);
        self::assertSame('after_activity', $section->attr('data-nowo-task-host-section-position'));
        self::assertSame('Client', trim($section->filter('h2')->text()));
        self::assertSame($section->filter('h2')->attr('id'), $section->attr('aria-labelledby'));
        self::assertSame('Acme', $section->filter('[data-testid="host-crm"]')->attr('data-client'));
        self::assertSame('crm', $section->filter('[data-testid="host-crm"]')->attr('data-section'));
        self::assertSame('Client work', $section->filter('[data-testid="host-crm"]')->text());

        $tabs = $crawler->filter('nav[data-testid="nowo-task-tabs"]');
        self::assertCount(1, $tabs);
        self::assertSame('Task sections', $tabs->attr('aria-label'));
        self::assertSame(['task', 'email'], $tabs->filter('a')->each(static fn (Crawler $link): string => (string) $link->attr('data-nowo-task-tab')), 'files is denied by default');
        self::assertSame('page', $tabs->filter('a[data-nowo-task-tab="task"]')->attr('aria-current'));
        self::assertNull($tabs->filter('a[data-nowo-task-tab="email"]')->attr('aria-current'));
        self::assertSame(self::BASE . '/task/' . $task->getId(), $tabs->filter('a[data-nowo-task-tab="task"]')->attr('href'));
        self::assertSame(self::BASE . '/board/' . $board->getId(), $tabs->filter('a[data-nowo-task-tab="email"]')->attr('href'));
        self::assertStringContainsString('E-mail', $tabs->filter('a[data-nowo-task-tab="email"]')->text());

        $viewer = ScriptedHostSections::$viewers[0];
        self::assertSame($task->getId(), $viewer->taskId);
        self::assertSame($board->getId(), $viewer->boardId);
        self::assertSame((string) $this->owner->getId(), $viewer->userId);

        // The panel has the section, not the tab row.
        $panel = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/panel');
        self::assertCount(1, $panel->filter('section[data-nowo-task-host-section="crm"]'));
        self::assertCount(0, $panel->filter('[data-testid="nowo-task-tabs"]'));
    }

    public function testAViewerTheProviderRefusesSeesNoSectionAndATabListenerDecides(): void
    {
        $this->boot(['__host_sections' => true, 'templates' => ['task_tabs' => self::TABS]]);
        $task   = $this->task($this->board(), 'Shared');
        $reader = $this->user('reader@example.com');
        $this->dispatcher()->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use ($reader): void {
            if ($event->getSubject() === $reader || $event->getSubjectId() === (string) $reader->getId()) {
                $event->grant();
            }
        });
        $this->dispatcher()->addListener(TaskBoardEvents::TASK_TAB_CHECK, static function (TaskTabCheckEvent $event): void {
            $event->getTabKey() === 'files' ? $event->grant() : $event->deny();
        });
        ScriptedHostSections::$sectionUsers = [(string) $this->owner->getId()];
        ScriptedHostSections::$visibleTabs  = ['email'];
        $this->login($reader);

        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-nowo-task-host-section]'));
        self::assertSame(['task', 'files'], $crawler->filter('nav[data-testid="nowo-task-tabs"] a')->each(static fn (Crawler $link): string => (string) $link->attr('data-nowo-task-tab')));
    }

    public function testABrokenSectionOrTabRouteIsDroppedAndThePageStillRenders(): void
    {
        $this->boot(['__host_sections' => true, 'templates' => [
            'task_sections' => [
                ['key' => 'missing', 'template' => 'does_not_exist.html.twig', 'label' => 'Missing'],
                ['key' => 'fine', 'template' => 'host_section.html.twig'],
            ],
            'task_tabs' => [
                ['key' => 'broken', 'label' => 'Broken', 'route' => 'app_no_such_route'],
                self::TABS[0],
            ],
        ]]);
        $task                              = $this->task($this->board(), 'Robust');
        ScriptedHostSections::$visibleTabs = ['broken', 'email'];

        foreach (['', '/panel'] as $suffix) {
            $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . $suffix);
            self::assertResponseIsSuccessful($suffix);
            self::assertCount(0, $crawler->filter('[data-nowo-task-host-section="missing"]'), $suffix);
            self::assertSame(['fine'], $crawler->filter('[data-testid="host-section"]')->each(static fn (Crawler $node): string => $node->text()), $suffix);
        }
        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertSame(['task', 'email'], $crawler->filter('nav[data-testid="nowo-task-tabs"] a')->each(static fn (Crawler $link): string => (string) $link->attr('data-nowo-task-tab')));
    }

    public function testSomeoneWhoCannotViewTheTaskGetsNoPageAndTheProviderIsNotAsked(): void
    {
        $this->boot(['__host_sections' => true]);
        $task = $this->task($this->board(), 'Private');
        $this->login($this->user('stranger@example.com'));

        $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], ScriptedHostSections::$viewers);
    }
}
