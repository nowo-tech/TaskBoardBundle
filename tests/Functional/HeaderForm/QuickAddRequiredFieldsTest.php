<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HeaderForm;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Transition\TransitionField;

use function str_repeat;

/**
 * Since 3.33.0 (TB-HEADER-FORM, item 4): with `column_transition_requirements` set, the quick add of a column whose create
 * requires fields opens the Add task dialog (data-…-dialog-url-value, the hidden opener, the hint); `?taskTitle=` fills
 * the dialog's title without a template; a quick add post refused for required fields answers 303 to the full form.
 * Columns without requirements, and boards without the option, keep the 3.32 quick add.
 */
final class QuickAddRequiredFieldsTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    private TaskBoard $board;

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['column_transition_requirements' => 'app.transition_requirements'];
        ScriptedTransitionRequirements::reset();
        parent::setUp();
        $this->board                            = $this->board('Flow', ['To do', 'Review']);
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::reason()]];
        $this->login($this->owner);
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        parent::tearDown();
    }

    public function testOnlyTheRequiringColumnsQuickAddOpensTheDialog(): void
    {
        foreach (['/board/' . $this->board->getId(), '/board/' . $this->board->getId() . '/list'] as $page) {
            $crawler = $this->client->request('GET', self::BASE . $page);
            self::assertResponseIsSuccessful();

            $todo   = $crawler->filter('form.nowo-task-inline-add[data-nowo-task-board-quick-add-column-value="' . $this->column('To do')->getId() . '"]');
            $review = $crawler->filter('form.nowo-task-inline-add[data-nowo-task-board-quick-add-column-value="' . $this->column('Review')->getId() . '"]');
            self::assertCount(1, $todo);
            self::assertCount(1, $review);

            self::assertNull($todo->attr('data-nowo-task-board-quick-add-dialog-url-value'));
            self::assertCount(0, $todo->filter('[data-nowo-task-board-quick-add-target="dialogOpener"]'));
            self::assertStringContainsString('one task per line', $todo->filter('[data-nowo-task-board-quick-add-target="hint"]')->text());

            $url = self::BASE . '/board/' . $this->board->getId() . '/task/new?column=' . $this->column('Review')->getId();
            self::assertSame($url, $review->attr('data-nowo-task-board-quick-add-dialog-url-value'));
            $opener = $review->filter('[data-nowo-task-board-quick-add-target="dialogOpener"]');
            self::assertCount(1, $opener);
            self::assertSame('nowo-task-board-add-task-modal', $opener->attr('data-nowo-ui-dialog-open'));
            self::assertSame($url, $opener->attr('data-nowo-ui-dialog-src'));
            self::assertNotNull($opener->attr('hidden'));
            $hint = $review->filter('[data-nowo-task-board-quick-add-target="hint"]');
            self::assertSame('This column asks for more details: Enter opens the full form.', $hint->text());
            self::assertSame($hint->attr('id'), $review->filter('textarea')->attr('aria-describedby'));
        }
    }

    public function testTaskTitleFillsTheDialogWithoutATemplate(): void
    {
        $url = self::BASE . '/board/' . $this->board->getId() . '/task/new?column=' . $this->column('Review')->getId() . '&taskTitle=' . rawurlencode("  Fix the login \nsecond line");

        $crawler = $this->client->request('GET', $url, server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertSame('Fix the login', $crawler->filter('input[name="task_form[title]"]')->attr('value'));
        self::assertSame($this->column('Review')->getId(), $crawler->filter('select[name="task_form[columnId]"] option[selected]')->attr('value'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-add-transition-fields"]'), 'the dialog asks for the start column\'s fields');

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/task/new?taskTitle=' . str_repeat('a', 300), server: self::DIALOG);
        self::assertSame(str_repeat('a', 255), $crawler->filter('input[name="task_form[title]"]')->attr('value'));
    }

    public function testARefusedQuickAddPostOpensTheFullFormWithItsFirstLine(): void
    {
        $review = $this->column('Review');
        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create?inline=1', ['task_form' => [
            'title'    => "First\nSecond",
            'columnId' => $review->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        self::assertResponseRedirects(self::BASE . '/board/' . $this->board->getId() . '/task/new?column=' . $review->getId() . '&taskTitle=First', 303);
        self::assertCount(0, $this->em->getRepository(Task::class)->findAll(), 'nothing was written');

        // An empty title still goes to the form, without a title.
        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create?inline=1', ['task_form' => ['title' => "\n", 'columnId' => $review->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertFalse($this->client->getResponse()->isServerError());
    }

    public function testAColumnWithoutRequirementsKeepsTheQuickAdd(): void
    {
        $todo = $this->column('To do');
        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create?inline=1&_target_path=' . rawurlencode(self::BASE . '/board/' . $this->board->getId()), ['task_form' => [
            'title'    => "One\nTwo",
            'columnId' => $todo->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        // Since 3.34.0: back at the last card created.
        $two = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Two']);
        self::assertInstanceOf(Task::class, $two);
        self::assertResponseRedirects(self::BASE . '/board/' . $this->board->getId() . '#nowo-task-card-' . $two->getId());
        self::assertCount(2, $this->em->getRepository(Task::class)->findAll());
    }

    public function testWithoutTheOptionNoColumnIsAsked(): void
    {
        self::$taskBoardConfig = [];
        self::ensureKernelShutdown();
        parent::setUp();
        $board = $this->board('Plain', ['To do']);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-nowo-task-board-quick-add-dialog-url-value]'));
        self::assertCount(0, $crawler->filter('[data-nowo-task-board-quick-add-target="dialogOpener"]'));
    }

    private function column(string $name): BoardColumn
    {
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        foreach ($board->getColumns() as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }
        self::fail('No column ' . $name);
    }
}
