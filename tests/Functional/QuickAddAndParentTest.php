<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function implode;
use function str_repeat;
use function strlen;
use function usort;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the quick add of a column takes one task per line (a pasted list adds them all, in
 * order, after one quota check), and the add task dialog chooses the column and a parent among the board's tasks.
 */
final class QuickAddAndParentTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    public function testTheQuickAddIsATextareaWithItsColumn(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form.nowo-task-inline-add--task')->first();
        self::assertSame('nowo-task-board-quick-add', $form->attr('data-controller'));
        self::assertCount(1, $form->filter('textarea.nowo-task-inline-add__input'));
        self::assertSame($this->column($board, 0)->getId(), $form->attr('data-nowo-task-board-quick-add-column-value'));
        self::assertStringContainsString('%count%', (string) $form->attr('data-nowo-task-board-quick-add-count-label-value'));
    }

    public function testAQuickAddOfSeveralLinesAddsOneTaskPerLineInOrder(): void
    {
        $board  = $this->board();
        $column = $this->column($board, 1);
        $this->login($this->owner);
        $target = self::BASE . '/board/' . $board->getId();

        $this->client->request('POST', $target . '/create?inline=1&_target_path=' . rawurlencode($target), ['task_form' => [
            'title'    => "  Buy milk \r\n\n Call Ana\nWrite report  ",
            'columnId' => $column->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        $tasks = $this->tasksOf($board);
        // Since 3.34.0: back at the last card created.
        self::assertResponseRedirects($target . '#nowo-task-card-' . $tasks[2]->getId());
        self::assertSame(['Buy milk', 'Call Ana', 'Write report'], array_map(static fn (Task $task): string => $task->getTitle(), $tasks));
        foreach ($tasks as $task) {
            self::assertSame($column->getId(), $task->getColumn()?->getId());
        }
        $this->client->followRedirect();
        self::assertStringContainsString('3 tasks added.', (string) $this->client->getResponse()->getContent());

        // One line is one task, with no count message.
        $this->client->request('POST', $target . '/create?inline=1', ['task_form' => ['title' => 'Single', 'columnId' => $column->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertCount(4, $this->tasksOf($board));
    }

    public function testAQuickAddRefusesTooManyLinesOrATooLongLine(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $lines = [];
        for ($index = 0; $index <= TaskConstraints::QUICK_ADD_MAX_LINES; ++$index) {
            $lines[] = 'Task ' . $index;
        }

        foreach ([implode("\n", $lines), "Fine\n" . str_repeat('x', TaskConstraints::TITLE_MAX + 1), "\n \n"] as $title) {
            $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create?inline=1', ['task_form' => ['title' => $title, 'columnId' => $this->column($board, 0)->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
            self::assertResponseRedirects();
            self::assertCount(0, $this->tasksOf($board));
        }
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testTheAddTaskDialogOffersTheBoardsTasksAsParents(): void
    {
        // The 3.34 pickers (a list of the board's tasks); the remote ones: TaskRemotePickersTest.
        self::$taskBoardConfig = ['board' => ['views' => ['pickers' => 'choices']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board  = $this->board();
        $parent = $this->task($board, 'Epic');
        $this->task($board, 'Story', parent: $parent);
        $other = $this->board('Other');
        $this->task($other, 'Foreign');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name="task_form[parentId]"] option')->each(static fn ($option): string => $option->text());
        self::assertSame(['None (top-level task)', 'Epic', '— Story'], $options);
        self::assertCount(1, $crawler->filter('select[name="task_form[columnId]"]'));
    }

    public function testTheDialogCreatesTheTaskUnderTheChosenParent(): void
    {
        $board  = $this->board();
        $parent = $this->task($board, 'Epic');
        $column = $this->column($board, 2);
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create', ['task_form' => [
            'title'    => 'Story',
            'priority' => 'normal',
            'columnId' => $column->getId(),
            'parentId' => $parent->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        $this->em->clear();
        $story = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Story']);
        self::assertInstanceOf(Task::class, $story);
        self::assertSame($parent->getId(), $story->getParent()?->getId());
        self::assertSame($column->getId(), $story->getColumn()?->getId());
    }

    public function testAParentOfAnotherBoardOrGoneIsRefused(): void
    {
        $board   = $this->board();
        $other   = $this->board('Other');
        $foreign = $this->task($other, 'Foreign');
        $this->login($this->owner);

        // Not one of the offered choices: the form refuses it, nothing is created.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create', ['task_form' => ['title' => 'Story', 'priority' => 'normal', 'parentId' => $foreign->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        // Since 3.27.0 the add task form answers the refused post again, 422.
        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->tasksOf($board));
    }

    /** Since 3.11.1 (audit ZGN-L1): a parent the host's TASK_ACCESS_CHECK denies or makes read-only is not offered. */
    public function testTheDialogOffersOnlyParentsTheUserMayEdit(): void
    {
        // The 3.34 pickers (a list of the board's tasks); the remote ones: TaskRemotePickersTest.
        self::$taskBoardConfig = ['board' => ['views' => ['pickers' => 'choices']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board    = $this->board();
        $denied   = $this->task($board, 'Locked epic');
        $readOnly = $this->task($board, 'Read-only epic');
        $this->task($board, 'Open epic');
        $this->listen(static function (TaskAccessCheckEvent $event) use ($denied, $readOnly): void {
            if ($event->getTaskId() === $denied->getId()) {
                $event->deny();
            } elseif ($event->getTaskId() === $readOnly->getId()) {
                $event->grant();
                $event->markReadOnly();
            }
        });
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name="task_form[parentId]"] option')->each(static fn ($option): string => $option->text());
        self::assertSame(['None (top-level task)', 'Open epic'], $options);

        // Posting the denied parent's id anyway: not an offered choice, nothing is created.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create', ['task_form' => ['title' => 'Story', 'priority' => 'normal', 'parentId' => $denied->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(3, $this->tasksOf($board));
    }

    /** Since 3.11.1 (audit ZGN-L1): the parent's edit right is checked again at the write (the host changed its answer). */
    public function testTheParentIsCheckedAgainAtTheWrite(): void
    {
        $board  = $this->board();
        $parent = $this->task($board, 'Epic');
        $calls  = 0;
        // Offered while the form is built (the first check of this request), denied at the write (the second).
        $this->listen(static function (TaskAccessCheckEvent $event) use ($parent, &$calls): void {
            if ($event->getTaskId() === $parent->getId() && ++$calls % 2 === 0) {
                $event->deny();
            }
        });
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create', ['task_form' => ['title' => 'Story', 'priority' => 'normal', 'columnId' => $this->column($board, 0)->getId(), 'parentId' => $parent->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertResponseRedirects();
        self::assertSame(2, $calls);
        self::assertCount(1, $this->tasksOf($board));
        $this->client->followRedirect();
        self::assertStringContainsString('you may not edit the chosen parent task', (string) $this->client->getResponse()->getContent());
    }

    /** Since 3.11.1 (audit ZGN-I5): the quick add's raw text is bounded before it is split (blank lines count). */
    public function testAQuickAddRefusesATooLargeText(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertSame((string) TaskConstraints::QUICK_ADD_MAX_LENGTH, $crawler->filter('textarea.nowo-task-inline-add__input')->first()->attr('maxlength'));

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create?inline=1', ['task_form' => ['title' => 'One' . str_repeat("\n", TaskConstraints::QUICK_ADD_MAX_LENGTH) . 'Two', 'columnId' => $this->column($board, 0)->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertResponseRedirects();
        self::assertCount(0, $this->tasksOf($board));
        $this->client->followRedirect();
        self::assertStringContainsString('The quick add holds at most 12800 characters.', (string) $this->client->getResponse()->getContent());
    }

    /** Since 3.11.1 (audit ZGS-I3): a CRLF line break counts once, as the textarea's `maxlength` counts it. */
    public function testAQuickAddCountsACrlfOnce(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $text = 'One' . str_repeat("\r\n", TaskConstraints::QUICK_ADD_MAX_LENGTH / 2) . 'Two';
        self::assertGreaterThan(TaskConstraints::QUICK_ADD_MAX_LENGTH, strlen($text));

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/create?inline=1', ['task_form' => ['title' => $text, 'columnId' => $this->column($board, 0)->getId(), '_token' => PredictableCsrfTokenManager::value('task_form')]]);
        self::assertResponseRedirects();
        self::assertCount(2, $this->tasksOf($board));
    }

    private function listen(callable $listener): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, $listener);
    }

    /**
     * @return list<Task> the board's tasks by position
     */
    private function tasksOf(TaskBoard $board): array
    {
        $this->em->clear();
        $tasks = $this->em->getRepository(Task::class)->findBy(['board' => $board->getId()]);
        usort($tasks, static fn (Task $a, Task $b): int => [$a->getPosition(), $a->getCreatedAt()] <=> [$b->getPosition(), $b->getCreatedAt()]);

        return $tasks;
    }

    private function column(TaskBoard $board, int $index): BoardColumn
    {
        $column = $board->getColumns()->get($index);
        self::assertInstanceOf(BoardColumn::class, $column);

        return $column;
    }
}
