<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldForm;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Menu\TaskMenuOperation;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionPolicy;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function array_map;
use function json_decode;
use function str_repeat;
use function str_replace;

/**
 * Since 3.27.0 (Beacon minor B): the board UI asks for the fields a column requires in one "Move task" form — the remote
 * dialog the drag opens (422 with its URL) and the same form as a page without JavaScript (the column buttons and the
 * card menu go there) — with the CSRF token kept, every entered value kept on a 422, and a redirect built from the route
 * (Beacon S-4, S-5). The add task dialog asks for the start column's fields and has its own page too.
 */
final class TransitionDialogUiTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    private TaskBoard $board;

    private TaskCustomField $cause;

    protected function setUp(): void
    {
        self::$taskBoardConfig               = ['column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements'];
        ScriptedTransitionPolicy::$asked     = [];
        ScriptedTransitionPolicy::$meanwhile = null;
        ScriptedTransitionPolicy::$limit     = 2;
        ScriptedTransitionRequirements::reset();
        parent::setUp();
        $this->board = $this->board('Flow', ['To do', 'Review', 'Limited']);
        $fields      = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $this->cause                            = $fields->define($this->owner, $this->board, null, 'Root cause', CustomFieldType::Text);
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::reason(), TransitionField::customField($this->cause->getId())]];
        $this->login($this->owner);
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        parent::tearDown();
    }

    public function testTheDragAnswers422WithTheDialogUrlAndAWipLimitStays409(): void
    {
        $task   = $this->task($this->board, 'Fix');
        $review = $this->column('Review');

        $this->client->xmlHttpRequest('POST', self::BASE . '/task/' . $task->getId() . '/move', ['columnId' => $review->getId(), 'position' => 0, '_token' => PredictableCsrfTokenManager::value('task_board_task_move')]);
        self::assertResponseStatusCodeSame(422);
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($body);
        self::assertSame('STATUS_FIELDS_REQUIRED', $body['refused']);
        self::assertSame(['reason', $this->cause->getId()], array_column($body['fields'], 'id'));
        self::assertSame(self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $review->getId() . '&position=0', $body['dialogUrl']);
        self::assertSame('To do', $this->reload($task)->getColumn()?->getName());

        // A page post goes to the dialog's page.
        $this->client->request('POST', self::BASE . '/task/' . $task->getId() . '/move', ['columnId' => $review->getId(), 'position' => 0, '_token' => PredictableCsrfTokenManager::value('task_board_task_move')]);
        self::assertResponseRedirects(self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $review->getId() . '&position=0', 303);

        // A full column: 409 as every other refusal (the board reloads).
        $this->task($this->board, 'One', 2);
        $this->task($this->board, 'Two', 2);
        $this->client->xmlHttpRequest('POST', self::BASE . '/task/' . $task->getId() . '/move', ['columnId' => $this->column('Limited')->getId(), 'position' => 0, '_token' => PredictableCsrfTokenManager::value('task_board_task_move')]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['refused' => 'WIP_LIMIT', 'message' => 'This column is full'], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testTheDialogAndItsPageShowOneFormWithTheTokenAndTheFields(): void
    {
        $task = $this->task($this->board, 'Fix');
        $url  = self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId();

        $crawler = $this->client->request('GET', $url, server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-transition-form"] textarea[name="task_transition[reason]"][maxlength="1000"]'));
        self::assertCount(1, $crawler->filter('input[name="task_transition[' . $this->fieldName() . ']"]'));
        self::assertSame(PredictableCsrfTokenManager::value('task_board_task_transition'), $crawler->filter('input[name="task_transition[_token]"]')->attr('value'));
        self::assertSame($url, $crawler->filter('[data-testid="nowo-task-transition-form"]')->attr('action'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-dialog-page"]'));

        $crawler = $this->client->request('GET', $url . '&_target_path=https://evil.example/');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-dialog-page"] [data-testid="nowo-task-transition-form"]'));
        self::assertSame($url, $crawler->filter('[data-testid="nowo-task-transition-form"]')->attr('action'), 'the action comes from the route, never the request');
    }

    public function testAnIncompletePostIs422WithEveryValueKeptAndAValidOneMovesWithARouteRedirect(): void
    {
        $task = $this->task($this->board, 'Fix');
        $url  = self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId() . '&position=0';

        $crawler = $this->client->request('POST', $url, ['task_transition' => [$this->fieldName() => 'Cache <script>', 'reason' => '', '_token' => PredictableCsrfTokenManager::value('task_board_task_transition')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Cache <script>', $crawler->filter('input[name="task_transition[' . $this->fieldName() . ']"]')->attr('value'));
        self::assertSame(PredictableCsrfTokenManager::value('task_board_task_transition'), $crawler->filter('input[name="task_transition[_token]"]')->attr('value'));
        self::assertStringNotContainsString('<script>', (string) $this->client->getResponse()->getContent());
        self::assertSame('To do', $this->reload($task)->getColumn()?->getName());

        // The page without JavaScript re-renders the same way.
        $this->client->request('POST', $url, ['task_transition' => ['reason' => 'Ready', '_token' => PredictableCsrfTokenManager::value('task_board_task_transition')]]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', $url . '&_target_path=https://evil.example/', ['task_transition' => [$this->fieldName() => 'Cache', 'reason' => 'Ready @owner@example.com', '_token' => PredictableCsrfTokenManager::value('task_board_task_transition')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(self::BASE . '/board/' . $this->board->getId(), $this->client->getResponse()->headers->get('X-Nowo-Redirect'));
        $task = $this->reload($task);
        self::assertSame('Review', $task->getColumn()?->getName());
        $comment = $this->em->getRepository(TaskComment::class)->findOneBy(['task' => $task]);
        self::assertInstanceOf(TaskComment::class, $comment);
        self::assertSame('Ready @owner@example.com', $comment->getBody());
        self::assertSame([(string) $this->owner->getId()], $comment->getMentionedIds(), 'mentions as in any comment');
        self::assertSame(1, $this->em->getRepository(TaskCustomFieldValue::class)->count(['task' => $task]));
    }

    public function testARefusalUnderTheLockOrAValueTheFieldRefusesWritesNothingAndSaysWhy(): void
    {
        $task = $this->task($this->board, 'Fix');
        $url  = self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId();

        // A value the field does not take (over the text limit): nothing written, the board says why.
        $this->client->request('POST', $url, ['task_transition' => [$this->fieldName() => str_repeat('x', TaskCustomFieldManager::TEXT_MAX + 1), 'reason' => 'Ready', '_token' => PredictableCsrfTokenManager::value('task_board_task_transition')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('To do', $this->reload($task)->getColumn()?->getName());
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));

        // The policy refuses under the lock (the column filled meanwhile): the flash, nothing written.
        ScriptedTransitionRequirements::$fields['Limited'] = [TransitionField::reason()];
        ScriptedTransitionPolicy::$meanwhile               = static function (): void {
            ScriptedTransitionPolicy::$limit = 0;
        };
        $this->client->request('POST', self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Limited')->getId(), ['task_transition' => ['reason' => 'Ready', '_token' => PredictableCsrfTokenManager::value('task_board_task_transition')]]);
        self::assertResponseRedirects(self::BASE . '/board/' . $this->board->getId(), 303);
        self::assertSame('To do', $this->reload($task)->getColumn()?->getName());
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));
    }

    public function testNumberAndDropdownFieldsAreAskedWithTheirOwnInputs(): void
    {
        $fields = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $points                                            = $fields->define($this->owner, $this->board, null, 'Points', CustomFieldType::Number);
        $severity                                          = $fields->define($this->owner, $this->board, null, 'Severity', CustomFieldType::Dropdown, [['name' => 'High', 'color' => null], ['name' => 'Low', 'color' => null]]);
        ScriptedTransitionRequirements::$fields['Limited'] = [TransitionField::customField($points->getId()), TransitionField::customField($severity->getId())];
        $task                                              = $this->task($this->board, 'Fix');

        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Limited')->getId(), server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="task_transition[' . $this->nameOf($points->getId()) . ']"]'));
        self::assertCount(2, $crawler->filter('select[name="task_transition[' . $this->nameOf($severity->getId()) . ']"] option:not([value=""])'));
        self::assertCount(0, $crawler->filter('textarea[name="task_transition[reason]"]'), 'no reason asked');
    }

    public function testAFieldRequiredMeanwhileSendsTheAddTaskDialogBackWithWhatWasEntered(): void
    {
        $review                                    = $this->column('Review');
        ScriptedTransitionRequirements::$fields    = ['Review' => [TransitionField::customField($this->cause->getId())]];
        ScriptedTransitionRequirements::$meanwhile = static function (): void {
            ScriptedTransitionRequirements::$fields['Review'] = [TransitionField::reason(), ...ScriptedTransitionRequirements::$fields['Review']];
        };

        $crawler = $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create', ['task_form' => ['title' => 'New one', 'columnId' => $review->getId(), 'priority' => 'normal', $this->fieldName() => 'Known', '_token' => PredictableCsrfTokenManager::value('task_form')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('textarea[name="task_form[transitionReason]"]'));
        self::assertSame('Known', $crawler->filter('input[name="task_form[' . $this->fieldName() . ']"]')->attr('value'));
        self::assertStringContainsString('This column requires this field.', $crawler->text());
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'New one']));
    }

    public function testAPostWithoutTheTokenIsRefusedAndAFieldRequiredMeanwhileShowsTheDialogAgain(): void
    {
        $task = $this->task($this->board, 'Fix');
        $url  = self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId();

        $this->client->request('POST', $url, ['task_transition' => [$this->fieldName() => 'Cache', 'reason' => 'Ready', '_token' => 'wrong']], server: self::DIALOG);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $url, [], server: self::DIALOG);
        self::assertResponseStatusCodeSame(400);

        // The reason only, then the field is asked again under the lock: the dialog again, the reason kept.
        ScriptedTransitionRequirements::$fields    = ['Review' => [TransitionField::reason()]];
        ScriptedTransitionRequirements::$meanwhile = static function (): void {
            ScriptedTransitionRequirements::$fields['Review'][] = TransitionField::customField(self::fieldIdOf());
        };
        self::$fieldId = $this->cause->getId();
        $crawler       = $this->client->request('POST', $url, ['task_transition' => ['reason' => 'Ready', '_token' => PredictableCsrfTokenManager::value('task_board_task_transition')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Ready', $crawler->filter('textarea[name="task_transition[reason]"]')->text());
        self::assertCount(1, $crawler->filter('input[name="task_transition[' . $this->fieldName() . ']"]'));
        self::assertStringContainsString('This column requires this field.', $crawler->text());
        self::assertSame('To do', $this->reload($task)->getColumn()?->getName());
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));
        self::assertContains(true, array_map(static fn (ColumnTransition $transition): bool => $transition->locked, ScriptedTransitionRequirements::$asked), 'refused under the lock');
    }

    public function testTheDialogIsNotFoundOutOfReachAndRefusedReadOnly(): void
    {
        $task  = $this->task($this->board, 'Fix');
        $other = $this->board('Other', ['To do']);
        $first = $other->getColumns()->first();
        self::assertInstanceOf(BoardColumn::class, $first);

        foreach (['?columnId=' . $first->getId(), '?columnId=missing', ''] as $query) {
            $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/transition' . $query, server: self::DIALOG);
            self::assertResponseStatusCodeSame(404, $query);
        }
        $this->client->request('GET', self::BASE . '/task/missing/transition?columnId=' . $this->column('Review')->getId());
        self::assertResponseStatusCodeSame(404);

        // Someone who may not see the task: not found (Beacon S-1), nothing about its fields.
        $this->login($this->user('stranger@example.com'));
        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId(), server: self::DIALOG);
        self::assertResponseStatusCodeSame(404);
        // The name read from the field, not spelled here: on PHP 8.3+ the debug 404 page quotes this file's lines.
        self::assertStringNotContainsString($this->cause->getName(), (string) $this->client->getResponse()->getContent());

        // A read-only task: refused.
        $this->login($this->owner);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event): void {
            $event->markReadOnly();
        });
        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId(), server: self::DIALOG);
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheColumnButtonsAndTheCardMenuGoToTheDialogsPage(): void
    {
        $task = $this->task($this->board, 'Fix');

        $this->client->request('POST', self::BASE . '/task/' . $task->getId() . '/advance', ['_token' => PredictableCsrfTokenManager::value('task_board_task_advance'), 'action' => 'next']);
        self::assertResponseRedirects(self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId(), 303);

        $this->client->request('POST', self::BASE . '/menu/task', ['_token' => PredictableCsrfTokenManager::value(TaskMenuOperation::CSRF_TOKEN_ID), 'action' => $task->getId() . '|status:' . $this->column('Review')->getId()], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseRedirects(self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $this->column('Review')->getId(), 303);
        self::assertSame('To do', $this->reload($task)->getColumn()?->getName());
    }

    public function testTheAddTaskDialogAsksForTheStartColumnsFieldsAndHasAPage(): void
    {
        $review = $this->column('Review');

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/task/new?column=' . $review->getId(), server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-add-transition-fields"] textarea[name="task_form[transitionReason]"]'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-add-transition-fields"] input[name="task_form[' . $this->fieldName() . ']"]'));

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/task/new');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-dialog-page"] form#nowo-task-board-add-task-form'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-add-transition-fields"]'), 'the first column requires nothing');

        // Without the fields: 422 with everything entered; then with them: created, the reason a comment.
        $crawler = $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create', ['task_form' => ['title' => 'New one', 'columnId' => $review->getId(), 'priority' => 'normal', '_token' => PredictableCsrfTokenManager::value('task_form')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('New one', $crawler->filter('[name="task_form[title]"]')->text() !== '' ? $crawler->filter('[name="task_form[title]"]')->text() : $crawler->filter('[name="task_form[title]"]')->attr('value'));
        self::assertCount(1, $crawler->filter('textarea[name="task_form[transitionReason]"]'));
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'New one']));

        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create', ['task_form' => ['title' => 'New one', 'columnId' => $review->getId(), 'priority' => 'normal', 'transitionReason' => 'Arrived reviewed', $this->fieldName() => 'Known', '_token' => PredictableCsrfTokenManager::value('task_form')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        $created = $this->em->getRepository(Task::class)->findOneBy(['title' => 'New one']);
        self::assertInstanceOf(Task::class, $created);
        self::assertSame('Review', $created->getColumn()?->getName());
        self::assertSame(1, $this->em->getRepository(TaskComment::class)->count(['task' => $created]));

        // An invalid post (no title) answers the dialog again too.
        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create', ['task_form' => ['title' => '', 'priority' => 'normal', '_token' => PredictableCsrfTokenManager::value('task_form')]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
    }

    private static ?string $fieldId = null;

    private static function fieldIdOf(): string
    {
        return (string) self::$fieldId;
    }

    private function fieldName(): string
    {
        return $this->nameOf($this->cause->getId());
    }

    private function nameOf(string $fieldId): string
    {
        return TaskCustomFieldForm::PREFIX . str_replace('-', '_', $fieldId);
    }

    private function column(string $name): BoardColumn
    {
        foreach ($this->board->getColumns() as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }
        self::fail('No column ' . $name);
    }

    private function reload(Task $task): Task
    {
        $this->em->clear();
        $found = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $found);
        $this->board = $found->getBoard();

        return $found;
    }
}
