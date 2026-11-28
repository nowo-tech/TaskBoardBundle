<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;
use Nowo\TaskBoardBundle\Security\NullTaskBoardTeamMembershipResolver;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\Twig\TaskHostSectionsTwigExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

use function array_column;
use function array_map;

/**
 * Since 3.8.0: the Twig functions of the host sections and tabs read the signed-in user per call.
 */
final class TaskHostSectionsTwigExtensionTest extends TestCase
{
    public function testTheFunctionsAnswerForTheSignedInUserOnly(): void
    {
        $owner = new TestUser('1', 'owner@example.com');
        $task  = new Task(board: new TaskBoard('Board', 'board', $owner), title: 'Task', creator: $owner);

        $repository = $this->createStub(TeamMemberRepositoryInterface::class);
        $repository->method('findByUserId')->willReturn([]);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/email');
        $visibility = new class implements TaskTabVisibilityInterface {
            public function isTabVisible(string $tabKey, TaskSectionViewer $viewer): bool
            {
                return true;
            }
        };
        $hostSections = new TaskHostSections(
            new TaskBoardResourceAccessChecker($repository, new NullTaskBoardTeamMembershipResolver()),
            $urls,
            tabVisibility: [$visibility],
            tabs: [['key' => 'email', 'label' => 'tab.email', 'route' => 'app_email']],
            timeBefore: 'timer.html.twig',
        );

        $tokens    = new TokenStorage();
        $extension = new TaskHostSectionsTwigExtension($hostSections, $tokens);

        self::assertSame(['nowo_task_board_task_sections', 'nowo_task_board_task_tabs', 'nowo_task_board_host_section'], array_map(static fn (TwigFunction $function): string => $function->getName(), $extension->getFunctions()));
        self::assertSame([], $extension->sections($task)['before_time'], 'no token: nothing');
        self::assertSame([], $extension->tabs($task));

        $tokens->setToken(new UsernamePasswordToken($owner, 'main', $owner->getRoles()));
        self::assertSame('timer.html.twig', $extension->sections($task)['before_time'][0]->template);
        self::assertSame('/email', $extension->tabs($task)[0]['href']);

        $withoutStorage = new TaskHostSectionsTwigExtension($hostSections);
        self::assertSame([], $withoutStorage->tabs($task));

        $withoutService = new TaskHostSectionsTwigExtension();
        self::assertSame(['before_time' => [], 'after_subtasks' => [], 'before_relations' => [], 'after_activity' => []], $withoutService->sections($task));
        self::assertSame([], $withoutService->tabs($task));
    }

    public function testAHostSectionThatFailsToRenderIsDroppedAndLogged(): void
    {
        $twig = new Environment(new ArrayLoader([
            TaskHostSectionsTwigExtension::SECTION_TEMPLATE => '{{ include(hostSection.template) }}|{{ position }}|{{ page }}',
            'ok.html.twig'                                  => 'ok:{{ hostSection.key }}',
        ]));
        $logger    = new TestLogger();
        $extension = new TaskHostSectionsTwigExtension(logger: $logger);

        self::assertSame('ok:fine|before_time|P', $extension->hostSection($twig, ['page' => 'P'], new TaskSection('fine', 'ok.html.twig'), 'before_time'));
        self::assertSame('', $extension->hostSection($twig, ['page' => 'P'], new TaskSection('missing', 'missing.html.twig'), 'after_activity'));
        self::assertSame(['warning', 'debug'], array_column($logger->records, 0));
        self::assertSame('missing', $logger->records[0][1]['section']);
        self::assertSame('missing.html.twig', $logger->records[0][1]['template']);
        self::assertArrayNotHasKey('message', $logger->records[0][1]);

        // Without a logger, the section is dropped all the same.
        self::assertSame('', (new TaskHostSectionsTwigExtension())->hostSection($twig, [], new TaskSection('missing', 'missing.html.twig'), 'before_time'));
    }
}
