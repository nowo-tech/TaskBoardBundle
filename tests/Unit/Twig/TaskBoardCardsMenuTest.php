<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Since 3.34.0 (audit ZRO-v-L2): `board.cards.menu: auto` resolved to `shared` falls back to `inline` when a route the
 * shared menu prints with `__TASK__` (task, task_duplicate, task_move_board) refuses the placeholder — thrown with
 * `strict_requirements: true`, '' with `false`. An explicit value is kept; a route the host did not load refuses nothing.
 */
final class TaskBoardCardsMenuTest extends TestCase
{
    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public function testAutoStaysSharedWhenEveryRouteTakesThePlaceholder(): void
    {
        self::assertSame('shared', $this->extension('shared', true, $this->urls())->cardsMenu());
        self::assertSame('shared', $this->menuGlobal($this->extension('shared', true, $this->urls())));
    }

    public function testAutoFallsBackToInlineWhenAMenuRouteRefusesThePlaceholder(): void
    {
        foreach (['task', 'task_duplicate', 'task_move_board'] as $key) {
            self::assertSame('inline', $this->extension('shared', true, $this->urls($key))->cardsMenu(), $key);
        }
        self::assertSame('inline', $this->menuGlobal($this->extension('shared', true, $this->urls('task'))));
    }

    public function testWithoutStrictRequirementsTheEmptyPathIsARefusal(): void
    {
        $urls = $this->urls('task');
        $urls->setStrictRequirements(false);
        $extension = $this->extension('shared', true, $urls);

        self::assertNull($extension->taskPathTemplate('task'));
        self::assertTrue($extension->taskPathTemplateRefused('task'));
        self::assertSame('inline', $extension->cardsMenu());
    }

    public function testExplicitValuesAreKept(): void
    {
        self::assertSame('shared', $this->extension('shared', false, $this->urls('task'))->cardsMenu(), 'explicit shared');
        self::assertSame('inline', $this->extension('inline', true, $this->urls())->cardsMenu(), 'auto resolved to inline at compile time');
        self::assertSame('inline', $this->extension('inline', false, $this->urls())->cardsMenu());
    }

    public function testARouteTheHostDidNotLoadRefusesNothing(): void
    {
        $routes = new RouteCollection();
        $routes->add('nowo_task_board_task', new Route('/task/{taskId}'));

        self::assertSame('shared', $this->extension('shared', true, new UrlGenerator($routes, new RequestContext()))->cardsMenu());
    }

    private function extension(string $menu, bool $auto, UrlGenerator $urls): TaskBoardTwigExtension
    {
        return new TaskBoardTwigExtension(urls: $urls, boardCardsMenu: $menu, boardCardsMenuAuto: $auto);
    }

    private function urls(?string $strictKey = null): UrlGenerator
    {
        $routes = new RouteCollection();
        foreach (['task' => '/task/{taskId}', 'task_duplicate' => '/task/{taskId}/duplicate', 'task_move_board' => '/task/{taskId}/move-board', 'task_move' => '/task/{taskId}/move'] as $key => $path) {
            $routes->add('nowo_task_board_' . $key, new Route($path, requirements: $key === $strictKey ? ['taskId' => self::UUID] : []));
        }

        return new UrlGenerator($routes, new RequestContext());
    }

    private function menuGlobal(TaskBoardTwigExtension $extension): mixed
    {
        $globals = $extension->getGlobals();
        self::assertIsArray($globals['nowo_task_board_ui'] ?? null);

        return $globals['nowo_task_board_ui']['board_cards']['menu'] ?? null;
    }
}
