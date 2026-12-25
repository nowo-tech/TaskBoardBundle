<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\RecordingTransitionPolicy;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;

/**
 * Since 3.27.0 (Beacon minor B): the client API's answers to a column whose transition requires fields — `422
 * fields_required` with the fields (a dropdown's options inline, Q-B-7) and `409 wip_limit` — the `transition` input of
 * `POST tasks` and `POST tasks/{id}/move`, and `GET tasks/{id}/move-requirements` with the access of the move (S-1).
 */
final class ClientApiTransitionTest extends ClientApiTestCase
{
    private TaskBoard $roadmap;

    private TaskCustomField $severity;

    protected function setUp(): void
    {
        self::$hostConfig = ['column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements'];
        parent::setUp();
        ScriptedTransitionRequirements::reset();
        $this->roadmap = $this->board('Roadmap', ['To do', 'Doing', 'Review'], tenantKey: 'tenant-a');
        $fields        = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $this->severity                         = $fields->define($this->owner, $this->roadmap, null, 'Severity', CustomFieldType::Dropdown, [['name' => 'Low'], ['name' => 'High']]);
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::reason(), TransitionField::customField($this->severity->getId())]];
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        parent::tearDown();
    }

    public function testAMoveWithoutTheFieldsIs422WithThemAndTheDropdownsOptions(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);

        $this->call('POST', '/tasks/' . $task->getId() . '/move', ['columnId' => $this->column('Review')->getId()], ['HTTP_IF_MATCH' => '"1"']);

        $this->assertError(422, 'fields_required');
        $body = $this->json();
        self::assertSame('STATUS_FIELDS_REQUIRED', $body['code']);
        self::assertSame(['kind' => 'reason', 'id' => 'reason', 'name' => 'Reason', 'type' => null], $body['fields'][0]);
        self::assertSame(['kind', 'id', 'name', 'type', 'options'], array_keys($body['fields'][1]));
        self::assertSame(['Low', 'High'], array_column($body['fields'][1]['options'], 'name'));
        self::assertSame('Doing', $this->reloaded($task)->getColumn()?->getName());
    }

    public function testAMoveWithTheFieldsWritesThemAndTheReason(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);
        $high = $this->severity->getOptions()[1]['id'];

        $this->call('POST', '/tasks/' . $task->getId() . '/move', ['columnId' => $this->column('Review')->getId(), 'transition' => ['reason' => 'Checked', 'customFields' => [$this->severity->getId() => $high]]], ['HTTP_IF_MATCH' => '"1"']);

        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame('Review', $this->json()['task']['column']['name']);
        self::assertSame(1, $this->em->getRepository(TaskComment::class)->count([]));

        foreach (['x', [1], ['other' => 1], ['reason' => 1], ['customFields' => [1]], ['customFields' => ['bad id!' => 'x']], ['customFields' => [$this->severity->getId() => [1]]]] as $transition) {
            $this->call('POST', '/tasks/' . $task->getId() . '/move', ['columnId' => $this->column('Doing')->getId(), 'transition' => $transition], ['HTTP_IF_MATCH' => '*']);
            $this->assertError(400, 'invalid_field');
            self::assertSame('transition', $this->json()['field']);
        }
    }

    public function testAMoveWithinItsColumnRefusesATransitionInsteadOfIgnoringIt(): void
    {
        // Audit ZQC: as the Task API, `transition` only with a column change.
        $task  = $this->task($this->roadmap, 'Fix', 1);
        $other = $this->task($this->roadmap, 'Other', 1);
        $high  = $this->severity->getOptions()[1]['id'];

        foreach ([['reason' => 'Why'], ['customFields' => [$this->severity->getId() => $high]]] as $transition) {
            $this->call('POST', '/tasks/' . $task->getId() . '/move', ['columnId' => $this->column('Doing')->getId(), 'afterTaskId' => $other->getId(), 'transition' => $transition], ['HTTP_IF_MATCH' => '*']);
            $this->assertError(400, 'invalid_field');
            self::assertSame('transition', $this->json()['field']);
        }
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));

        // An empty one is no transition: the reorder goes through.
        $this->call('POST', '/tasks/' . $task->getId() . '/move', ['columnId' => $this->column('Doing')->getId(), 'afterTaskId' => $other->getId(), 'transition' => []], ['HTTP_IF_MATCH' => '*']);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
    }

    public function testACreateIntoTheColumnTakesTheTransition(): void
    {
        $body = ['boardId' => $this->roadmap->getId(), 'columnId' => $this->column('Review')->getId(), 'title' => 'From the desk'];
        $this->call('POST', '/tasks', $body, ['HTTP_IDEMPOTENCY_KEY' => 'create-fields-1']);
        $this->assertError(422, 'fields_required');
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'From the desk']));

        $this->call('POST', '/tasks', $body + ['transition' => ['reason' => 'New', 'customFields' => [$this->severity->getId() => 'Low']]], ['HTTP_IDEMPOTENCY_KEY' => 'create-fields-2']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        self::assertSame('Review', $this->json()['task']['column']['name']);

        // A value the field does not take is the transition's 400, nothing created.
        $this->call('POST', '/tasks', ['title' => 'Bad'] + $body + ['transition' => ['reason' => 'New', 'customFields' => [$this->severity->getId() => 'Unknown option']]], ['HTTP_IDEMPOTENCY_KEY' => 'create-fields-3']);
        $this->assertError(400, 'invalid_field');
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'Bad']));
    }

    public function testAFullColumnIs409WipLimit(): void
    {
        $task                               = $this->task($this->roadmap, 'Fix', 0);
        RecordingTransitionPolicy::$decider = static fn (): ColumnTransitionDecision => ColumnTransitionDecision::wipLimit('Doing is full', 4);

        $this->call('POST', '/tasks/' . $task->getId() . '/move', ['columnId' => $this->column('Doing')->getId()], ['HTTP_IF_MATCH' => '"1"']);

        $this->assertError(409, 'wip_limit');
        self::assertSame(['ok' => false, 'error' => 'wip_limit', 'code' => 'WIP_LIMIT', 'message' => 'Doing is full', 'limit' => 4, 'request_id' => null], $this->json());
    }

    public function testTheMoveRequirementsReadAnswersWhatTheColumnNeeds(): void
    {
        $task = $this->task($this->roadmap, 'Fix', 1);

        $this->call('GET', '/tasks/' . $task->getId() . '/move-requirements?columnId=' . $this->column('Review')->getId());
        self::assertResponseIsSuccessful();
        $body = $this->json();
        self::assertSame([true, null], [$body['allowed'], $body['code']]);
        self::assertCount(2, $body['required']);
        self::assertCount(2, $body['missing']);
        self::assertSame(['Low', 'High'], array_column($body['required'][1]['options'], 'name'));

        $this->call('GET', '/tasks/' . $task->getId() . '/move-requirements?columnId=' . $this->column('Doing')->getId());
        self::assertSame(['required' => [], 'missing' => [], 'allowed' => true, 'code' => null], $this->json());
    }

    public function testTheMoveRequirementsReadIsDeniedAsTheMoveIs(): void
    {
        $task  = $this->task($this->roadmap, 'Fix', 1);
        $other = $this->board('Other', ['To do'], tenantKey: 'tenant-a');
        $first = $other->getColumns()->first();
        self::assertInstanceOf(BoardColumn::class, $first);

        foreach (['/tasks/' . $task->getId() . '/move-requirements?columnId=' . $first->getId(), '/tasks/' . $task->getId() . '/move-requirements', '/tasks/' . $task->getId() . '/move-requirements?columnId=nope', '/tasks/nope/move-requirements?columnId=' . $this->column('Review')->getId()] as $path) {
            $this->call('GET', $path);
            $this->assertError(404, 'not_found');
        }

        // Another tenant's task (a context the token does not reach): 404, nothing about its board.
        $foreign = $this->board('Foreign', ['To do', 'Review'], tenantKey: 'tenant-c');
        $hidden  = $this->task($foreign, 'Hidden', 0);
        $this->call('GET', '/tasks/' . $hidden->getId() . '/move-requirements?columnId=' . $foreign->getColumns()->get(1)?->getId());
        $this->assertError(404, 'not_found');
        self::assertStringNotContainsString('Severity', (string) $this->client->getResponse()->getContent());

        // A token without the write scope may not move, so it may not read what the move needs.
        $this->clientToken([TaskClientPrincipal::SCOPE_READ]);
        $this->call('GET', '/tasks/' . $task->getId() . '/move-requirements?columnId=' . $this->column('Review')->getId());
        self::assertResponseStatusCodeSame(403);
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
