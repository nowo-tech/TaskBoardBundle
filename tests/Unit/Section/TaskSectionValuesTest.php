<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Section;

use InvalidArgumentException;
use Nowo\TaskBoardBundle\Event\TaskTabCheckEvent;
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Nowo\TaskBoardBundle\Section\TaskTab;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

/**
 * Since 3.8.0: the values of the host sections and tabs of the task page.
 */
final class TaskSectionValuesTest extends TestCase
{
    public function testThePositionsAreInPageOrder(): void
    {
        self::assertSame(['before_time', 'after_subtasks', 'before_relations', 'after_activity'], TaskSectionPosition::values());
    }

    public function testASectionKeepsItsValues(): void
    {
        $section = new TaskSection('crm.links', 'host/crm.html.twig', TaskSectionPosition::AfterActivity, -5, 'crm.title', 'host', 'link', ['a' => 1]);

        self::assertSame('crm.links', $section->key);
        self::assertSame('host/crm.html.twig', $section->template);
        self::assertSame(TaskSectionPosition::AfterActivity, $section->position);
        self::assertSame(-5, $section->order);
        self::assertSame('crm.title', $section->label);
        self::assertSame('host', $section->labelDomain);
        self::assertSame('link', $section->icon);
        self::assertSame(['a' => 1], $section->variables);

        $plain = new TaskSection('timer', 'timer.html.twig');
        self::assertSame(TaskSectionPosition::BeforeTime, $plain->position);
        self::assertSame(0, $plain->order);
        self::assertNull($plain->label);
        self::assertSame('messages', $plain->labelDomain);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Mail'];
        yield 'leading _' => ['_mail'];
        yield 'space' => ['e mail'];
        yield 'too long' => [str_repeat('a', 65)];
    }

    #[DataProvider('invalidKeys')]
    public function testASectionRefusesAnInvalidKey(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TaskSection($key, 'x.html.twig');
    }

    public function testASectionNeedsATemplate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no template');
        new TaskSection('mail', '');
    }

    public function testATabKeepsItsValues(): void
    {
        $tab = new TaskTab('email', 'tab.email', 'app_task_email', ['taskId' => '{taskId}'], 'host', 'mail', 3);

        self::assertSame('email', $tab->key);
        self::assertSame('tab.email', $tab->label);
        self::assertSame('app_task_email', $tab->route);
        self::assertSame(['taskId' => '{taskId}'], $tab->routeParameters);
        self::assertSame('host', $tab->labelDomain);
        self::assertSame('mail', $tab->icon);
        self::assertSame(3, $tab->order);
    }

    public function testATabRefusesTheTaskKeyAndAnInvalidKey(): void
    {
        foreach (['task', 'E-mail'] as $key) {
            try {
                new TaskTab($key, 'label', 'route');
                self::fail($key);
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('Invalid task tab key', $exception->getMessage());
            }
        }
    }

    public function testATabNeedsALabelAndARoute(): void
    {
        foreach ([['', 'route'], ['label', '']] as [$label, $route]) {
            try {
                new TaskTab('email', $label, $route);
                self::fail($label . '|' . $route);
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('needs a label and a route', $exception->getMessage());
            }
        }
    }

    public function testTheTabCheckEventDeniesByDefaultAndTheLastCallWins(): void
    {
        $viewer = new TaskSectionViewer('7', 'task-1', 'board-1', 'acme');
        $event  = new TaskTabCheckEvent('email', $viewer);

        self::assertSame('email', $event->getTabKey());
        self::assertSame($viewer, $event->getViewer());
        self::assertSame('task-1', $event->getTaskId());
        self::assertSame('7', $event->getUserId());
        self::assertFalse($event->isDefaultGranted());
        self::assertFalse($event->isAllowed());

        $event->grant();
        self::assertTrue($event->isGranted());
        self::assertFalse($event->isDenied());
        self::assertTrue($event->isAllowed());
        $event->deny();
        self::assertTrue($event->isDenied());
        self::assertFalse($event->isGranted());
        self::assertFalse($event->isAllowed());

        $allowed = new TaskTabCheckEvent('email', $viewer, true);
        self::assertTrue($allowed->isDefaultGranted());
        self::assertTrue($allowed->isAllowed());
        $allowed->deny();
        self::assertFalse($allowed->isAllowed());
    }
}
