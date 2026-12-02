<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\Task;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Since 3.16.0 (TB-GANTT-FOLD, `web_ui.tree_fold`): the Gantt and the List print a fold toggle on every parent row, a
 * spacer on the others, each row's parent, the toolbar (Fold all, Unfold all, one button per level) and the person's
 * opaque key; the folding itself is client side. Off by default: the 3.15 pages.
 */
final class TreeFoldViewsTest extends FunctionalTestCase
{
    private static bool $fold = true;

    protected static function createKernel(array $options = []): KernelInterface
    {
        self::$taskBoardConfig = self::$fold ? ['web_ui' => ['tree_fold' => true]] : [];

        return parent::createKernel($options);
    }

    protected function tearDown(): void
    {
        self::$fold = true;
        parent::tearDown();
    }

    public function testTheGanttPrintsTheTreeAndTheToolbar(): void
    {
        [$epic, $story, $leaf, $other] = $this->tree();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $epic->getBoard()->getId() . '/gantt');
        self::assertResponseIsSuccessful();
        $root = $crawler->filter('.nowo-task-gantt');
        self::assertStringContainsString('nowo-task-board-tree-fold', (string) $root->attr('data-controller'));
        self::assertSame($epic->getBoard()->getId(), $root->attr('data-nowo-task-board-tree-fold-board-value'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string) $root->attr('data-nowo-task-board-tree-fold-user-value'));
        self::assertStringNotContainsString('owner@example.com', (string) $root->attr('data-nowo-task-board-tree-fold-user-value'));
        self::assertStringContainsString('%count%', (string) $root->attr('data-nowo-task-board-tree-fold-hidden-label-value'));

        self::assertCount(2, $crawler->filter('.nowo-task-gantt__label-cell [data-testid="nowo-task-tree-toggle"]'), 'the epic and the story');
        $toggle = $crawler->filter('.nowo-task-gantt__label-cell[data-task-id="' . $epic->getId() . '"] button.nowo-task-tree__toggle');
        self::assertSame('true', $toggle->attr('aria-expanded'));
        self::assertSame($epic->getId(), $toggle->attr('data-tree-id'));
        self::assertStringContainsString('Epic', (string) $toggle->attr('aria-label'));
        self::assertCount(1, $crawler->filter('.nowo-task-gantt__label-cell[data-task-id="' . $leaf->getId() . '"] .nowo-task-tree__spacer'));
        self::assertCount(1, $crawler->filter('.nowo-task-gantt__label-cell[data-task-id="' . $other->getId() . '"] .nowo-task-tree__spacer'));
        self::assertSame($story->getId(), $crawler->filter('.nowo-task-gantt__label-cell[data-task-id="' . $leaf->getId() . '"]')->attr('data-tree-parent'));
        self::assertSame($story->getId(), $crawler->filter('.nowo-task-gantt__track-row[data-task-id="' . $leaf->getId() . '"]')->attr('data-tree-parent'));
        self::assertSame('', $crawler->filter('.nowo-task-gantt__track-row[data-task-id="' . $epic->getId() . '"]')->attr('data-tree-parent'));

        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-tree-fold-all"]'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-tree-unfold-all"]'));
        self::assertCount(2, $crawler->filter('[data-testid="nowo-task-tree-level"]'), 'levels 1 and 2 (the deepest row is at level 3)');
    }

    public function testTheListFoldsTheSubtasksOfTheSameGroup(): void
    {
        [$epic, $story, $leaf, $other] = $this->tree();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $epic->getBoard()->getId() . '/list');
        self::assertResponseIsSuccessful();
        $list = $crawler->filter('.nowo-task-list');
        self::assertStringContainsString('nowo-task-board-tree-fold', (string) $list->attr('data-controller'));
        $row = $crawler->filter('tr[data-task-id="' . $leaf->getId() . '"]');
        self::assertSame('row', $row->attr('data-nowo-task-board-tree-fold-target'));
        self::assertSame($story->getId(), $row->attr('data-tree-parent'));
        self::assertCount(1, $crawler->filter('tr[data-task-id="' . $epic->getId() . '"] button.nowo-task-tree__toggle'));
        self::assertCount(1, $crawler->filter('tr[data-task-id="' . $story->getId() . '"] button.nowo-task-tree__toggle'));
        self::assertCount(1, $crawler->filter('tr[data-task-id="' . $other->getId() . '"] .nowo-task-tree__spacer'));
        self::assertCount(2, $crawler->filter('[data-testid="nowo-task-tree-level"]'));
    }

    public function testOffByDefaultNothingChanges(): void
    {
        self::$fold = false;
        self::ensureKernelShutdown();
        $this->setUp();
        [$epic] = $this->tree();
        $this->login($this->owner);

        foreach (['/gantt', '/list'] as $view) {
            $crawler = $this->client->request('GET', '/tools/task-board/board/' . $epic->getBoard()->getId() . $view);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('.nowo-task-tree__toggle, .nowo-task-tree__spacer, [data-testid="nowo-task-tree-toolbar"], [data-tree-parent]'), $view);
            self::assertStringNotContainsString('nowo-task-board-tree-fold', (string) $this->client->getResponse()->getContent(), $view);
        }
    }

    /**
     * Epic → Story → Leaf, and Other; all in the first column.
     *
     * @return array{0: Task, 1: Task, 2: Task, 3: Task}
     */
    private function tree(): array
    {
        $board = $this->board();
        $epic  = $this->task($board, 'Epic');
        $story = $this->task($board, 'Story', parent: $epic);
        $leaf  = $this->task($board, 'Leaf', parent: $story);
        $other = $this->task($board, 'Other', position: 1);

        return [$epic, $story, $leaf, $other];
    }
}
