<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Question;

use Nowo\TaskBoardBundle\Question\TaskQuestionView;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;

use function str_replace;

/**
 * Since 3.16.0 (TB-DRAWER-STAY, `web_ui.drawer_stay`): the questions' dialogs opened from the task panel keep the
 * marker, and their writes name the task and the `questions` section to the page behind.
 */
final class TaskQuestionDrawerStayTest extends QuestionTestCase
{
    protected function setUp(): void
    {
        self::$taskBoardConfig = ['task_questions' => ['enabled' => true], 'web_ui' => ['drawer_stay' => true]];
        parent::setUp();
    }

    public function testAnAnswerFromThePanelStaysOnTheTask(): void
    {
        $question = $this->ask();
        $name     = 'qa_' . str_replace('-', '', $question->getId());
        $path     = '/tools/task-board/task/' . $this->task->getId() . '/question/' . $question->getId() . '/answer';
        $target   = '/tools/task-board/board/' . $this->roadmap->getId() . '/list';
        $this->login($this->bob);

        // The panel's answer link carries the marker, and so does the dialog's form.
        $crawler = $this->client->request('GET', '/tools/task-board/task/' . $this->task->getId() . '/panel?_target_path=' . $target, server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertStringContainsString('_drawer=1', (string) $crawler->filter('a[data-testid="nowo-task-question-answer-toggle"]')->attr('href'));
        self::assertCount(1, $crawler->filter('[data-nowo-task-section="questions"]'));
        $crawler = $this->client->request('GET', $path . '?version=1&_drawer=1&_target_path=' . $target, server: ['HTTP_X_NOWO_DIALOG' => '1']);
        self::assertStringContainsString('_drawer=1', (string) $crawler->filter('[data-testid="nowo-task-question-answer-form"]')->attr('action'));

        $dialog = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
        $this->client->request('POST', $path . '?_drawer=1&_target_path=' . $target, [$name => ['options' => $question->getOptions()[0]->getId(), 'version' => '1', '_token' => PredictableCsrfTokenManager::value(TaskQuestionView::csrfId('answer', $question->getId()))]], [], $dialog);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($target . '?nowo_task=' . $this->task->getId() . '&nowo_task_section=questions', $this->client->getResponse()->headers->get('X-Nowo-Redirect'));

        // A native post comes back with the section anchor after the drawer parameters; a drawer's fetch to the panel.
        $this->client->request('POST', $path . '?_drawer=1&_target_path=' . $target, [$name => ['options' => $question->getOptions()[0]->getId(), 'version' => '2', '_token' => PredictableCsrfTokenManager::value(TaskQuestionView::csrfId('answer', $question->getId()))]]);
        self::assertResponseRedirects($target . '?nowo_task=' . $this->task->getId() . '&nowo_task_section=questions#nowo-task-questions');
        $this->client->request('POST', $path . '?_drawer=1&_target_path=' . $target, [$name => ['options' => $question->getOptions()[0]->getId(), 'version' => '3', '_token' => PredictableCsrfTokenManager::value(TaskQuestionView::csrfId('answer', $question->getId()))]], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseRedirects('/tools/task-board/task/' . $this->task->getId() . '/panel?_target_path=' . $target . '&_drawer=1');
    }
}
