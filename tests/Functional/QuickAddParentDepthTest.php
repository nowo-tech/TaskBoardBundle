<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;

/**
 * Since 3.11.0 (Beacon 2026-12-01): a parent chosen in the add task dialog at `max_subtask_depth` is refused with the
 * subtask message; nothing is created.
 */
final class QuickAddParentDepthTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        self::$taskBoardConfig = ['max_subtask_depth' => 1];
        parent::setUp();
    }

    public function testAParentAtTheDepthLimitIsRefused(): void
    {
        $board = $this->board();
        $epic  = $this->task($board, 'Epic');
        $story = $this->task($board, 'Story', parent: $epic);
        $this->login($this->owner);

        $this->client->request('POST', '/tools/task-board/board/' . $board->getId() . '/create', ['task_form' => ['title' => 'Too deep', 'priority' => 'normal', 'parentId' => $story->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertNull($this->em->getRepository(Task::class)->findOneBy(['title' => 'Too deep']));
        $this->client->followRedirect();
        self::assertStringContainsString('subtask', (string) $this->client->getResponse()->getContent());
    }
}
