<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

/**
 * Every GET page of the manage UI renders for the board's creator.
 */
final class ManagePagesTest extends FunctionalTestCase
{
    public function testTheBoardPagesRender(): void
    {
        $board = $this->board();
        $task  = $this->task($board, 'Write the spec');
        $this->task($board, 'Child', parent: $task);
        $this->login($this->owner);

        foreach (['/tools/task-board', '/tools/task-board/board/' . $board->getId(), '/tools/task-board/board/' . $board->getId() . '/list', '/tools/task-board/board/' . $board->getId() . '/gantt', '/tools/task-board/board/' . $board->getId() . '/import', '/tools/task-board/task/' . $task->getId(), '/tools/task-board/task/' . $task->getId() . '/panel'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
    }

    public function testABoardOverTheCapShowsHowManyTasksThePageLoaded(): void
    {
        self::$taskBoardConfig = ['board' => ['max_tasks' => 2]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        foreach (['One', 'Two', 'Three'] as $position => $title) {
            $this->task($board, $title, position: $position);
        }
        $this->login($this->owner);

        foreach (['/list', '/gantt'] as $view) {
            $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . $view);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('[data-testid="task-board-window-notice"]', 'Showing 2 of 3 tasks');
            self::assertSelectorTextNotContains('main, body', 'Three');
        }
        // Since 3.34.0 the board page is capped by board.cards.max, not board.max_tasks.
        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '?view=board');
        self::assertSelectorNotExists('[data-testid="task-board-window-notice"]');
        self::assertSelectorTextContains('main, body', 'Three');

        foreach ([['cards' => ['max' => 2]], ['max_tasks' => 2, 'cards' => ['query' => 'legacy']], ['cards' => ['max' => 2, 'model' => 'entity']]] as $config) {
            self::$taskBoardConfig = ['board' => $config];
            self::ensureKernelShutdown();
            $this->setUp();
            $board = $this->board();
            foreach (['One', 'Two', 'Three'] as $position => $title) {
                $this->task($board, $title, position: $position);
            }
            $this->login($this->owner);
            $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '?view=board');
            self::assertSelectorTextContains('[data-testid="task-board-window-notice"]', ($config['cards']['model'] ?? 'view') === 'view' && !isset($config['max_tasks']) ? 'Showing 2 of 3 cards' : 'Showing 2 of 3 tasks');
            self::assertSelectorTextNotContains('main, body', 'Three');
        }

        self::$taskBoardConfig = [];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $this->task($board, 'Alone');
        $this->login($this->owner);
        $this->client->request('GET', '/tools/task-board/board/' . $board->getId());
        self::assertSelectorNotExists('[data-testid="task-board-window-notice"]');
    }
}
