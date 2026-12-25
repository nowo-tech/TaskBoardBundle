<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskStatusChangedEvent;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\RecordingTransitionPolicy;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Since 3.27.0 (Beacon minor B): the fields a status's transition requires through the Task API — 422
 * `STATUS_FIELDS_REQUIRED` with `fields`, 409 `WIP_LIMIT` (it was 403), the `transition` input of create, update and
 * bulk, `GET /v2/task/{id}/status/{status_id}/requirements` with the access of a status change (Beacon S-1), and the
 * reason stored as a comment through the comment pipeline (Beacon S-2).
 */
final class ApiTransitionRequirementsTest extends ApiTestCase
{
    private TaskBoard $roadmap;

    private TaskCustomField $cause;

    /** @var list<TaskStatusChangedEvent> */
    private array $statusEvents = [];

    protected function setUp(): void
    {
        self::$hostConfig = ['column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements'];
        parent::setUp();
        ScriptedTransitionRequirements::reset();
        ApiTestHost::$tenants                   = ['tenant-a', 'tenant-b'];
        $this->roadmap                          = $this->board('Roadmap', ['To do', 'Doing', 'Review', 'Done'], tenantKey: 'tenant-a');
        $this->cause                            = $this->fields()->define($this->owner, $this->roadmap, null, 'Root cause', CustomFieldType::Text);
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::reason(), TransitionField::customField($this->cause->getId())]];
        $this->issueToken();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_STATUS_CHANGED, function (TaskStatusChangedEvent $event): void {
            $this->statusEvents[] = $event;
        });
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        parent::tearDown();
    }

    public function testAStatusChangeWithoutTheRequiredFieldsIs422WithThemAndChangesNothing(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);

        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Review']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([
            'err'    => 'Fill in the fields this status requires',
            'ECODE'  => 'STATUS_FIELDS_REQUIRED',
            'fields' => [
                ['kind' => 'reason', 'id' => 'reason', 'name' => 'Reason', 'type' => null],
                ['kind' => 'custom_field', 'id' => $this->cause->getId(), 'name' => 'Root cause', 'type' => 'text'],
            ],
        ], $this->json());
        self::assertSame('Doing', $this->reloaded($task)->getColumn()?->getName());
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));
    }

    public function testAStatusChangeWithTheFieldsWritesThemTheReasonAsACommentAndTheEvent(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);

        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Review', 'transition' => ['reason' => '  Ready, <b>see</b> @owner  ', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'Cache']]]]);

        self::assertResponseIsSuccessful();
        $task = $this->reloaded($task);
        self::assertSame('Review', $task->getColumn()?->getName());
        $comments = $this->em->getRepository(TaskComment::class)->findBy(['task' => $task]);
        self::assertCount(1, $comments);
        // The comment pipeline (normalised plain text, escaped wherever it is shown), never raw HTML.
        self::assertSame('Ready, <b>see</b> @owner', $comments[0]->getBody());
        self::assertSame($this->owner->getId(), $comments[0]->getAuthor()?->getId());
        $values = $this->em->getRepository(TaskCustomFieldValue::class)->findBy(['task' => $task]);
        self::assertCount(1, $values);
        self::assertSame('Cache', $values[0]->getTextValue());
        self::assertCount(1, $this->statusEvents);
        self::assertSame('Ready, <b>see</b> @owner', $this->statusEvents[0]->reason);
    }

    public function testAStoredValueCountsAndATransitionOfAnotherShapeIs400(): void
    {
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::customField($this->cause->getId())]];
        $task                                   = $this->task($this->roadmap, 'Fix', 1);
        $this->fields()->setField($task, $this->cause->getId(), 'Known', $this->owner);

        foreach ([['transition' => 'x'], ['transition' => [1]], ['transition' => ['extra' => 1]], ['transition' => ['reason' => 5]], ['transition' => ['reason' => str_repeat('a', 1001)]], ['transition' => ['custom_fields' => 'x']], ['transition' => ['custom_fields' => [['id' => '']]]], ['transition' => ['custom_fields' => [['id' => 'a', 'value' => [1]]]]], ['transition' => ['custom_fields' => [['id' => 'a', 'value' => 'b', 'more' => 1]]]], ['transition' => ['custom_fields' => [['id' => 'unknown', 'value' => 'b']]]]] as $body) {
            $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Review'] + $body);
            $this->assertRefused(400, 'INPUT_002');
        }

        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Review', 'transition' => null]);
        self::assertResponseIsSuccessful();
        self::assertSame('Review', $this->reloaded($task)->getColumn()?->getName());
    }

    public function testACreateIntoTheStatusAndABulkItemTakeTheTransition(): void
    {
        $this->send('POST', '/api/tasks/v2/list/' . $this->roadmap->getId() . '/task', ['name' => 'New', 'status' => 'Review']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('STATUS_FIELDS_REQUIRED', $this->json()['ECODE']);
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'New']));

        $this->send('POST', '/api/tasks/v2/list/' . $this->roadmap->getId() . '/task', ['name' => 'New', 'status' => 'Review', 'transition' => ['reason' => 'Imported', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'Cache']]]]);
        self::assertResponseIsSuccessful();
        $created = $this->em->getRepository(Task::class)->findOneBy(['title' => 'New']);
        self::assertInstanceOf(Task::class, $created);
        self::assertSame(1, $this->em->getRepository(TaskComment::class)->count(['task' => $created]));

        $a = $this->task($this->roadmap, 'A', 1);
        $b = $this->task($this->roadmap, 'B', 1);
        $this->send('POST', '/api/tasks/v2/task/bulk', ['tasks' => [['id' => $a->getId(), 'status' => 'Review', 'transition' => ['reason' => 'Done', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'X']]]], ['id' => $b->getId(), 'status' => 'Review']]]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('BULK_001', $this->json()['ECODE']);
        self::assertSame([1, 422, 'STATUS_FIELDS_REQUIRED'], [$this->json()['failures'][0]['index'] ?? null, $this->json()['failures'][0]['status'] ?? null, $this->json()['failures'][0]['ECODE'] ?? null]);
        self::assertSame('Doing', $this->reloaded($a)->getColumn()?->getName(), 'all or none');

        $this->send('POST', '/api/tasks/v2/task/bulk', ['tasks' => [['id' => $a->getId(), 'status' => 'Review', 'transition' => ['reason' => 'Done', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'X']]]]]]);
        self::assertResponseIsSuccessful();
        self::assertSame('Review', $this->reloaded($a)->getColumn()?->getName());
    }

    public function testAWipLimitIs409WithTheLimitWhenThePolicyGivesIt(): void
    {
        $task                               = $this->task($this->roadmap, 'Fix', 0);
        RecordingTransitionPolicy::$wipFull = ['Doing'];

        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Doing']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['err' => 'Only one task per repository in Doing', 'ECODE' => 'WIP_LIMIT'], $this->json());

        RecordingTransitionPolicy::$wipFull = [];
        RecordingTransitionPolicy::$decider = static fn (): ColumnTransitionDecision => ColumnTransitionDecision::wipLimit(limit: 3);
        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Doing']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(['err' => 'This status holds as many tasks as it may', 'ECODE' => 'WIP_LIMIT', 'limit' => 3], $this->json());
        self::assertSame('To do', $this->reloaded($task)->getColumn()?->getName());
    }

    public function testAPolicysFieldsNameOnlyWhatTheBoardShows(): void
    {
        $other                              = $this->board('Other', ['To do'], tenantKey: 'tenant-b');
        $alien                              = $this->fields()->define($this->owner, $other, null, 'Secret field', CustomFieldType::Text);
        $task                               = $this->task($this->roadmap, 'Fix', 0);
        RecordingTransitionPolicy::$decider = static fn (): ColumnTransitionDecision => ColumnTransitionDecision::fieldsRequired([TransitionField::customField($alien->getId(), 'Secret field'), TransitionField::reason('Why')]);

        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Doing']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['kind' => 'reason', 'id' => 'reason', 'name' => 'Why', 'type' => null]], $this->json()['fields']);
        self::assertStringNotContainsString('Secret', (string) $this->client->getResponse()->getContent());
    }

    public function testTheRequirementsReadAnswersWhatTheStatusNeeds(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);
        $this->fields()->setField($task, $this->cause->getId(), 'Known', $this->owner);

        $this->get('/api/tasks/v2/task/' . $task->getId() . '/status/' . $this->column('Review')->getId() . '/requirements');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'required' => [
                ['kind' => 'reason', 'id' => 'reason', 'name' => 'Reason', 'type' => null],
                ['kind' => 'custom_field', 'id' => $this->cause->getId(), 'name' => 'Root cause', 'type' => 'text'],
            ],
            'missing' => [['kind' => 'reason', 'id' => 'reason', 'name' => 'Reason', 'type' => null]],
            'allowed' => true,
            'ECODE'   => null,
        ], $this->json());

        RecordingTransitionPolicy::$wipFull = ['Doing'];
        $this->get('/api/tasks/v2/task/' . $task->getId() . '/status/' . $this->column('Doing')->getId() . '/requirements');
        self::assertSame(['required' => [], 'missing' => [], 'allowed' => false, 'ECODE' => 'WIP_LIMIT'], $this->json());
    }

    public function testTheRequirementsReadIsDeniedAsAStatusChangeIs(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);
        $path = '/api/tasks/v2/task/' . $task->getId() . '/status/' . $this->column('Review')->getId() . '/requirements';

        // A status of another board, an unknown one, an unknown task: 404 alike.
        $other = $this->board('Other', ['To do'], tenantKey: 'tenant-a');
        foreach (['/api/tasks/v2/task/' . $task->getId() . '/status/' . $other->getColumns()->first()->getId() . '/requirements', '/api/tasks/v2/task/' . $task->getId() . '/status/nope/requirements', '/api/tasks/v2/task/nope/status/' . $this->column('Review')->getId() . '/requirements'] as $missing) {
            $this->get($missing);
            self::assertResponseStatusCodeSame(404);
        }

        // Another tenant's task: 404 (never confirms it exists).
        $foreign = $this->board('Foreign', ['To do', 'Review'], tenantKey: 'tenant-c');
        $hidden  = $this->task($foreign, 'Hidden', 0);
        $this->get('/api/tasks/v2/task/' . $hidden->getId() . '/status/' . $foreign->getColumns()->get(1)?->getId() . '/requirements');
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Root cause', (string) $this->client->getResponse()->getContent());

        // A read-only token may not change a status, so it may not read what the change needs.
        $this->issueToken(TaskApiLevel::Read);
        $this->get($path);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAMyTasksTokenFillsOnlyTheRequiredFieldsOfASingleUpdate(): void
    {
        // Audit ZQC M1: a My-tasks token may not edit fields (a direct field write is 403); `transition` takes only the
        // fields the status requires, with a value: another field id, a null clear, or values without a status change
        // are 400 INPUT_002, and nothing is written.
        $budget = $this->fields()->define($this->owner, $this->roadmap, null, 'Budget', CustomFieldType::Text);
        $task   = $this->task($this->roadmap, 'Fix', 1);
        $this->fields()->setField($task, $this->cause->getId(), 'Known', $this->owner);
        $this->fields()->setField($task, $budget->getId(), '100', $this->owner);
        $this->issueToken(TaskApiLevel::MyTasks);

        $this->send('POST', '/api/tasks/v2/task/' . $task->getId() . '/field/' . $budget->getId(), ['value' => '0']);
        $this->assertRefused(403, 'TOKEN_001');

        foreach ([
            ['status' => 'Review', 'transition' => ['reason' => 'Why', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'Cache'], ['id' => $budget->getId(), 'value' => '0']]]],
            ['status' => 'Review', 'transition' => ['reason' => 'Why', 'custom_fields' => [['id' => $budget->getId(), 'value' => null]]]],
            ['status' => 'Review', 'transition' => ['reason' => 'Why', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => null]]]],
            ['status' => 'Review', 'transition' => ['reason' => 'Why', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => "\u{00A0} "]]]],
            ['transition' => ['custom_fields' => [['id' => $budget->getId(), 'value' => '0']]]],
            ['status' => 'Doing', 'transition' => ['custom_fields' => [['id' => $budget->getId(), 'value' => '0']]]],
        ] as $body) {
            $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), $body);
            $this->assertRefused(400, 'INPUT_002');
        }
        self::assertSame(['Doing', 'Known', '100'], $this->state($task, $budget));
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));

        // The required field only: taken.
        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['status' => 'Review', 'transition' => ['reason' => 'Why', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'Cache']]]]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Review', 'Cache', '100'], $this->state($task, $budget));
    }

    public function testAMyTasksTokenFillsOnlyTheRequiredFieldsOfABulkUpdate(): void
    {
        $budget = $this->fields()->define($this->owner, $this->roadmap, null, 'Budget', CustomFieldType::Text);
        $a      = $this->task($this->roadmap, 'A', 1);
        $b      = $this->task($this->roadmap, 'B', 1);
        $this->fields()->setField($a, $this->cause->getId(), 'Known', $this->owner);
        $this->fields()->setField($a, $budget->getId(), '100', $this->owner);
        $this->issueToken(TaskApiLevel::MyTasks);
        $ok = ['id' => $b->getId(), 'status' => 'Review', 'transition' => ['reason' => 'Why', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => 'Cache']]]];

        foreach ([
            ['reason' => 'Why', 'custom_fields' => [['id' => $budget->getId(), 'value' => '0']]],
            ['reason' => 'Why', 'custom_fields' => [['id' => $budget->getId(), 'value' => null]]],
            ['reason' => 'Why', 'custom_fields' => [['id' => $this->cause->getId(), 'value' => null]]],
        ] as $transition) {
            $this->send('POST', '/api/tasks/v2/task/bulk', ['tasks' => [['id' => $a->getId(), 'status' => 'Review', 'transition' => $transition], $ok]]);
            self::assertResponseStatusCodeSame(409);
            self::assertSame('BULK_001', $this->json()['ECODE']);
            self::assertSame([0, 400, 'INPUT_002'], [$this->json()['failures'][0]['index'] ?? null, $this->json()['failures'][0]['status'] ?? null, $this->json()['failures'][0]['ECODE'] ?? null]);
        }
        // Values without a status change.
        $this->send('POST', '/api/tasks/v2/task/bulk', ['tasks' => [['id' => $a->getId(), 'transition' => ['custom_fields' => [['id' => $budget->getId(), 'value' => '0']]]], $ok]]);
        self::assertSame([0, 400, 'INPUT_002'], [$this->json()['failures'][0]['index'] ?? null, $this->json()['failures'][0]['status'] ?? null, $this->json()['failures'][0]['ECODE'] ?? null]);
        self::assertSame(['Doing', 'Known', '100'], $this->state($a, $budget));
        self::assertSame(['Doing', null, null], $this->state($b, $budget), 'all or none');

        $this->send('POST', '/api/tasks/v2/task/bulk', ['tasks' => [$ok]]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Review', 'Cache', null], $this->state($b, $budget));
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: string|null} the task's column, its root cause and its budget
     */
    private function state(Task $task, TaskCustomField $budget): array
    {
        $task   = $this->reloaded($task);
        $values = [];
        foreach ($this->em->getRepository(TaskCustomFieldValue::class)->findBy(['task' => $task]) as $value) {
            $values[$value->getField()->getId()] = $value->getTextValue();
        }

        return [$task->getColumn()?->getName(), $values[$this->cause->getId()] ?? null, $values[$budget->getId()] ?? null];
    }

    private function fields(): TaskCustomFieldManager
    {
        $fields = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);

        return $fields;
    }

    private function column(string $name): BoardColumn
    {
        foreach ($this->roadmap->getColumns() as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }
        self::fail('No column ' . $name);
    }

    private function reloaded(Task $task): Task
    {
        $this->em->clear();
        $found = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $found);
        $board = $this->em->find(TaskBoard::class, $this->roadmap->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $this->roadmap = $board;

        return $found;
    }
}
