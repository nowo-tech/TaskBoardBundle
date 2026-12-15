<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Tests\Functional\App\HeaderSlotTestProvider;
use Nowo\TaskBoardBundle\Ui\TaskBoardHeaderSubjects;

/**
 * Since 3.20.0 (Beacon 2026-12-14): the board pages and the task page / panel render the host's header actions (UiKit
 * 2.84 header slot) for their subject — `TaskBoardHeaderSubjects::BOARD` / `::TASK` — asked for the signed-in viewer,
 * after the bundle's own actions; an unsafe action is dropped by UiKit's filter.
 */
final class HeaderSlotTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    protected function setUp(): void
    {
        HeaderSlotTestProvider::reset();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        HeaderSlotTestProvider::reset();
        parent::tearDown();
    }

    public function testTheBoardPagesShowTheHostsBoardActions(): void
    {
        $board = $this->board('Roadmap');
        $this->login($this->owner);
        HeaderSlotTestProvider::$subjects = [TaskBoardHeaderSubjects::BOARD];

        foreach (['?view=board', '/list', '/gantt'] as $suffix) {
            $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . $suffix);
            self::assertResponseIsSuccessful($suffix);
            self::assertSame('/chat/share/task_board/' . $board->getId(), $crawler->filter('[data-testid="host-share"]')->attr('href'), $suffix);
            self::assertCount(0, $crawler->filter('[data-testid="host-bad"]'), $suffix);
        }
        self::assertContains([TaskBoardHeaderSubjects::BOARD, $board->getId(), 'owner@example.com'], HeaderSlotTestProvider::$calls);
    }

    public function testTheTaskPageAndPanelShowTheHostsTaskActions(): void
    {
        $board = $this->board('Roadmap');
        $task  = $this->task($board, 'Shared');
        $this->login($this->owner);

        // Nothing for a subject the host does not answer: the slot stays empty.
        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-testid="host-share"]'));

        HeaderSlotTestProvider::$subjects = [TaskBoardHeaderSubjects::TASK];
        foreach (['', '/panel'] as $suffix) {
            $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . $suffix, server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            self::assertResponseIsSuccessful($suffix);
            $slot = $crawler->filter('[data-testid="nowo-task-header-slot"]');
            self::assertSame('/chat/share/task/' . $task->getId(), $slot->filter('[data-testid="host-share"]')->attr('href'), $suffix);
            self::assertCount(0, $crawler->filter('[data-testid="host-bad"]'), $suffix);
        }
        self::assertContains([TaskBoardHeaderSubjects::TASK, $task->getId(), 'owner@example.com'], HeaderSlotTestProvider::$calls);
        self::assertSame(['task', 'task_board'], TaskBoardHeaderSubjects::ALL);
    }
}
