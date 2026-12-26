<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Controller\TaskCopyController;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldForm;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldRefusedException;
use Nowo\TaskBoardBundle\Service\TaskManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionPolicy;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;

use function array_fill_keys;
use function array_key_last;
use function array_map;
use function range;
use function str_repeat;
use function str_replace;

/**
 * Since 3.27.0 (audit ZQC): what a transition's input may write — only the fields the transition requires (or the host's
 * policy names), each with a value (M1); a policy's `fieldsRequired()` with nothing the board shows is a plain refusal,
 * and the fields only the policy names are asked for; the edit form's column change takes the values of its own rows
 * (L3); the add task form and Duplicate say why a column refused them (L1).
 */
final class TransitionWritableTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    private TaskBoard $board;

    private TaskCustomField $cause;

    private TaskCustomField $budget;

    protected function setUp(): void
    {
        self::$taskBoardConfig               = ['move' => ['enabled' => true], 'column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements'];
        ScriptedTransitionPolicy::$asked     = [];
        ScriptedTransitionPolicy::$meanwhile = null;
        ScriptedTransitionPolicy::$decider   = null;
        ScriptedTransitionPolicy::$limit     = 2;
        ScriptedTransitionRequirements::reset();
        parent::setUp();
        $this->board                            = $this->board('Flow', ['To do', 'Review', 'Gate']);
        $this->cause                            = $this->fields()->define($this->owner, $this->board, null, 'Root cause', CustomFieldType::Text);
        $this->budget                           = $this->fields()->define($this->owner, $this->board, null, 'Budget', CustomFieldType::Text);
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::customField($this->cause->getId())]];
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        ScriptedTransitionPolicy::$decider = null;
        parent::tearDown();
    }

    public function testAMoveTakesOnlyTheRequiredFieldsEachWithAValue(): void
    {
        $task = $this->task($this->board, 'Fix');
        $this->fields()->setField($task, $this->budget->getId(), '100', $this->owner);
        $review = $this->column('Review')->getId();

        foreach ([
            'another field'          => [$this->cause->getId() => 'Cache', $this->budget->getId() => '0'],
            'another field\'s clear' => [$this->cause->getId() => 'Cache', $this->budget->getId() => null],
            'an empty value'         => [$this->cause->getId() => "\u{00A0}"],
            'too many values'        => array_fill_keys(array_map(static fn (int $i): string => 'f' . $i, range(0, TransitionInput::MAX_FIELDS)), 'x'),
        ] as $case => $values) {
            try {
                $this->manager()->moveToColumn($task, $review, $this->owner, null, new TransitionInput(null, $values));
                self::fail('Refused expected: ' . $case);
            } catch (TaskCustomFieldRefusedException $refused) {
                self::assertSame(TaskCustomFieldRefusedException::NOT_ALLOWED, $refused->reason, $case);
            }
        }
        self::assertSame(['To do', null, '100'], $this->state($task));

        // A reason is a comment, always taken; the required field with a value moves the task.
        $task = $this->reload($task);
        $this->manager()->moveToColumn($task, $review, $this->owner, null, new TransitionInput('Found it', [$this->cause->getId() => 'Cache']));
        self::assertSame(['Review', 'Cache', '100'], $this->state($task));
        self::assertSame(1, $this->em->getRepository(TaskComment::class)->count([]));
    }

    public function testAFieldOnlyThePolicyNamesIsAskedForAndTaken(): void
    {
        $task                              = $this->task($this->board, 'Fix');
        $budget                            = $this->budget->getId();
        ScriptedTransitionPolicy::$decider = static fn (ColumnTransition $transition): ?ColumnTransitionDecision => $transition->to->name !== 'Gate' ? null : ($transition->input->hasValue($budget) ? ColumnTransitionDecision::allow() : ColumnTransitionDecision::fieldsRequired([TransitionField::customField($budget), TransitionField::customField('another-board')]));
        $gate                              = $this->column('Gate');

        $check = $this->manager()->checkTransition($this->board, $task, $gate, $this->owner, ColumnTransitionVia::web());
        self::assertSame([[$budget], [$budget], false], [array_map(static fn (TransitionField $field): string => $field->id, $check->required), array_map(static fn (TransitionField $field): string => $field->id, $check->missing), $check->decision->allowed]);

        // The dialog asks for it.
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/transition?columnId=' . $gate->getId(), server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="task_transition[' . $this->nameOf($budget) . ']"]'));

        // A field neither names: refused; the one the policy names: written.
        $task = $this->reload($task);
        try {
            $this->manager()->moveToColumn($task, $gate->getId(), $this->owner, null, new TransitionInput(null, [$budget => '5', $this->cause->getId() => 'x']));
            self::fail('Refused expected');
        } catch (TaskCustomFieldRefusedException) {
            $this->addToAssertionCount(1);
        }
        $task = $this->reload($task);
        $this->manager()->moveToColumn($task, $gate->getId(), $this->owner, null, new TransitionInput(null, [$budget => '5']));
        self::assertSame(['Gate', null, '5'], $this->state($task));
    }

    public function testAPolicyThatNamesNothingTheBoardShowsIsAPlainRefusal(): void
    {
        $task                              = $this->task($this->board, 'Fix');
        ScriptedTransitionPolicy::$decider = static fn (ColumnTransition $transition): ?ColumnTransitionDecision => $transition->to->name === 'Gate' ? ColumnTransitionDecision::fieldsRequired([TransitionField::customField('another-board')], 'Not now') : null;
        $gate                              = $this->column('Gate');

        $check = $this->manager()->checkTransition($this->board, $task, $gate, $this->owner, ColumnTransitionVia::web());
        self::assertSame([[], ColumnTransitionDecision::CODE_REFUSED, 'Not now'], [$check->required, $check->decision->code, $check->decision->message]);

        try {
            $this->manager()->moveToColumn($task, $gate->getId(), $this->owner);
            self::fail('Refused expected');
        } catch (ColumnTransitionRefusedException $refused) {
            self::assertSame([ColumnTransitionDecision::CODE_REFUSED, []], [$refused->decision->code, $refused->decision->fields]);
        }
    }

    public function testAStoredNumberCountsAsFilled(): void
    {
        $points                                 = $this->fields()->define($this->owner, $this->board, null, 'Points', CustomFieldType::Number);
        ScriptedTransitionRequirements::$fields = ['Gate' => [TransitionField::customField($points->getId())]];
        $task                                   = $this->task($this->board, 'Fix');
        $this->fields()->setField($task, $points->getId(), '3', $this->owner);

        self::assertSame([], $this->manager()->checkTransition($this->board, $task, $this->column('Gate'), $this->owner, ColumnTransitionVia::web())->missing);
    }

    public function testTheEditFormsColumnChangeTakesTheRequiredValuesOfItsOwnRows(): void
    {
        // Audit ZQC L3: the field filled in the same form, so the save is not refused and the other edits are kept.
        $task = $this->task($this->board, 'Fix');
        $this->login($this->owner);

        $crawler                                                         = $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        $form                                                            = $crawler->filter('form[name="task_form"]')->form();
        $form['task_form[title]']                                        = 'Renamed';
        $form['task_form[columnId]']                                     = $this->column('Review')->getId();
        $form['task_form[' . $this->nameOf($this->cause->getId()) . ']'] = 'Cache';
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertSame(['Review', 'Cache', null], $this->state($task));
        self::assertSame('Renamed', $this->reload($task)->getTitle());
        $this->client->followRedirect();
        self::assertStringNotContainsString('someone changed it meanwhile', (string) $this->client->getResponse()->getContent(), 'its row is not written twice');

        // A value the field does not take: nothing saved, the page says why.
        $other                                                           = $this->task($this->board, 'Other');
        $crawler                                                         = $this->client->request('GET', self::BASE . '/task/' . $other->getId());
        $form                                                            = $crawler->filter('form[name="task_form"]')->form();
        $form['task_form[title]']                                        = 'Kept?';
        $form['task_form[columnId]']                                     = $this->column('Review')->getId();
        $form['task_form[' . $this->nameOf($this->cause->getId()) . ']'] = str_repeat('x', TaskCustomFieldManager::TEXT_MAX + 1);
        $this->client->submit($form);
        self::assertResponseRedirects();
        self::assertSame('Other', $this->reload($other)->getTitle());
        self::assertSame(['To do', null, null], $this->state($other));
    }

    public function testTheEditFormsRequiredValuesAreWrittenOnlyIfUnchangedSinceTheFormWasShown(): void
    {
        // Audit ZQC L3-b: an unchanged value is not sent (the stored one counts); a changed one is written only while the
        // stored value is still the one the form showed — someone's change between the checks and the lock wins and
        // nothing of the save is kept.
        $task = $this->task($this->board, 'Fix');
        $this->fields()->setField($task, $this->cause->getId(), 'A', $this->owner);
        $this->login($this->owner);

        $form                                      = $this->client->request('GET', self::BASE . '/task/' . $task->getId())->filter('form[name="task_form"]')->form();
        $form['task_form[title]']                  = 'Renamed';
        $form['task_form[columnId]']               = $this->column('Review')->getId();
        $field                                     = 'task_form[' . $this->nameOf($this->cause->getId()) . ']';
        $form[$field]                              = 'B';
        $fields                                    = $this->fields();
        $owner                                     = $this->owner;
        $causeId                                   = $this->cause->getId();
        ScriptedTransitionRequirements::$meanwhile = static function (ColumnTransition $transition) use ($fields, $owner, $causeId, $task): void {
            ScriptedTransitionRequirements::$meanwhile = null;
            $fields->setField($task, $causeId, 'C', $owner);
        };
        $this->client->submit($form);
        self::assertResponseRedirects();
        self::assertSame(['To do', 'A', null], $this->state($task));
        self::assertSame('Fix', $this->reload($task)->getTitle());
        $this->client->followRedirect();
        self::assertStringContainsString('The task changed meanwhile', (string) $this->client->getResponse()->getContent());

        // Since 3.28.0 (audit ZQC-v2 nit): from the task panel (fetch) the same refusal answers the panel of the task as
        // stored — not the values of the save that was rolled back.
        $form                                      = $this->client->request('GET', self::BASE . '/task/' . $task->getId())->filter('form[name="task_form"]')->form();
        $form['task_form[title]']                  = 'Renamed in the panel';
        $form['task_form[columnId]']               = $this->column('Review')->getId();
        $form[$field]                              = 'B';
        ScriptedTransitionRequirements::$meanwhile = static function (ColumnTransition $transition) use ($fields, $owner, $causeId, $task): void {
            ScriptedTransitionRequirements::$meanwhile = null;
            $fields->setField($task, $causeId, 'C', $owner);
        };
        $this->client->submit($form, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $panel = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Renamed in the panel', $panel);
        self::assertStringContainsString('placeholder="Title">Fix</textarea>', $panel);
        self::assertSame('Fix', $this->reload($task)->getTitle());

        // The value as shown: not sent again, the stored one counts.
        $form                        = $this->client->request('GET', self::BASE . '/task/' . $task->getId())->filter('form[name="task_form"]')->form();
        $form['task_form[columnId]'] = $this->column('Review')->getId();
        $this->client->submit($form);
        self::assertSame(['Review', 'A', null], $this->state($task));
    }

    public function testTheAddTaskDialogSaysWhenARequiredValueIsRefused(): void
    {
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create', ['task_form' => ['title' => 'New one', 'columnId' => $this->column('Review')->getId(), 'priority' => 'normal', $this->nameOf($this->cause->getId()) => str_repeat('x', TaskCustomFieldManager::TEXT_MAX + 1), '_token' => PredictableCsrfTokenManager::value('task_form')]], server: self::DIALOG);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'New one']));
        $this->client->request('GET', self::BASE . '/board/' . $this->board->getId());
        self::assertStringContainsString('A value was not accepted', (string) $this->client->getResponse()->getContent());
    }

    public function testDuplicateSaysWhyTheColumnRefusedTheCopy(): void
    {
        $task = $this->task($this->board, 'Source');
        $this->login($this->owner);
        $url = self::BASE . '/task/' . $task->getId() . '/duplicate';

        // The column the copy enters requires a field a copy cannot fill: the dialog again, 422, nothing copied.
        $crawler                                = $this->client->request('GET', $url, server: self::DIALOG);
        $fingerprint                            = (string) $crawler->filter('input[name="fingerprint"]')->attr('value');
        ScriptedTransitionRequirements::$fields = ['To do' => [TransitionField::reason()]];
        $crawler                                = $this->client->request('POST', $url, ['_token' => PredictableCsrfTokenManager::value(TaskCopyController::DUPLICATE_TOKEN), 'fingerprint' => $fingerprint], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('a copy cannot fill', $crawler->filter('[data-testid="nowo-task-copy-notice"]')->text());

        // The host's policy refuses the column (a full one): its message.
        ScriptedTransitionRequirements::$fields = [];
        ScriptedTransitionPolicy::$decider      = static fn (ColumnTransition $transition): ?ColumnTransitionDecision => $transition->to->name === 'To do' ? ColumnTransitionDecision::wipLimit('This column is full') : null;
        $crawler                                = $this->client->request('POST', $url, ['_token' => PredictableCsrfTokenManager::value(TaskCopyController::DUPLICATE_TOKEN), 'fingerprint' => $fingerprint], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('This column is full', $crawler->filter('[data-testid="nowo-task-copy-notice"]')->text());
        self::assertCount(1, $this->em->getRepository(Task::class)->findAll(), 'nothing copied');
        // Audit ZQC L2: asked as a `create` whose origin is the copy, so a host can exempt it.
        $last = ScriptedTransitionPolicy::$asked[array_key_last(ScriptedTransitionPolicy::$asked)];
        self::assertSame(['create', ColumnTransitionVia::ORIGIN_COPY], [$last->via->operation, $last->via->origin]);
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: string|null} the task's column, its root cause and its budget
     */
    private function state(Task $task): array
    {
        $task   = $this->reload($task);
        $values = [];
        foreach ($this->em->getRepository(TaskCustomFieldValue::class)->findBy(['task' => $task]) as $value) {
            $values[$value->getField()->getId()] = $value->getTextValue();
        }

        return [$task->getColumn()?->getName(), $values[$this->cause->getId()] ?? null, $values[$this->budget->getId()] ?? null];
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
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $this->board = $board;

        return $found;
    }

    private function manager(): TaskManager
    {
        $manager = self::getContainer()->get(TaskManager::class);
        self::assertInstanceOf(TaskManager::class, $manager);

        return $manager;
    }

    private function fields(): TaskCustomFieldManager
    {
        $fields = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);

        return $fields;
    }
}
