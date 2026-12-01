<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestionRecipient;
use Nowo\TaskBoardBundle\Question\TaskQuestionChoiceMode;
use Nowo\TaskBoardBundle\Question\TaskQuestionManager;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChange;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ClientApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;

use function array_column;
use function array_map;
use function array_merge;
use function strtoupper;

/**
 * Since 3.4.0 (client API v1, `task_questions.enabled`): a task's questions with `context` as tokens/1 and
 * `waitingForMe`, the "Waiting for answer" inbox, and the counts on the cards.
 */
final class ClientApiQuestionsTest extends ClientApiTestCase
{
    protected function setUp(): void
    {
        self::$hostConfig = ['task_questions' => ['enabled' => true], 'change_publisher' => 'app.client_host'];
        parent::setUp();
    }

    public function testQuestionsAddressedToTheCaller(): void
    {
        $board = $this->board('Roadmap', tenantKey: 'tenant-a');
        $task  = $this->task($board, 'Decide');
        $other = $this->task($board, 'Quiet');
        $fresh = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $fresh);
        $question = new TaskQuestion($fresh, 'Which **one**?', 'See #[x](issue:1)', TaskQuestionChoiceMode::Single, false, $this->em->find(AppUser::class, $this->owner->getId()), new DateTimeImmutable());
        $question->addRecipient(new TaskQuestionRecipient($question, 'user:' . $this->owner->getId(), 'Owner'));
        $this->em->persist($question);
        $this->em->flush();

        $this->call('GET', '/tasks/' . $task->getId() . '/questions');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        $row = $this->json()['questions'][0];
        self::assertSame(['tokens/1', true], [$row['context']['format'], $row['waitingForMe']]);
        self::assertSame(['type' => 'reference', 'visible' => false, 'text' => 'Content not visible'], $row['context']['blocks'][0]['tokens'][1]);

        $this->call('GET', '/tasks/' . $task->getId() . '/questions?state=answered');
        self::assertSame([], $this->json()['questions']);
        $this->call('GET', '/tasks/' . $task->getId() . '/questions?state=maybe');
        $this->assertError(400, 'invalid_field');

        $this->call('GET', '/questions/waiting');
        self::assertSame([$question->getId()], array_column($this->json()['questions'], 'id'));

        $this->call('GET', '/boards/' . $board->getId() . '/tasks?sort=number');
        $cards = [];
        foreach ($this->json()['tasks'] as $card) {
            $cards[$card['title']] = [$card['openQuestions'], $card['waitingForMe']];
        }
        self::assertSame([1, true], $cards['Decide']);
        self::assertSame([0, false], $cards[$other->getTitle()]);
        $this->call('GET', '/me');
        self::assertTrue($this->json()['features']['questions']);
    }

    /** Since 3.10.0: ask on a task and answer from the client, with the question operations' rules and answers. */
    public function testAskAndAnswerFromTheClient(): void
    {
        $board = $this->board('Roadmap', tenantKey: 'tenant-a');
        $task  = $this->task($board, 'Pick the hosting');
        $bob   = $this->user('bob@example.com');
        $fresh = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $fresh);
        $fresh->addMember(new TaskMember($fresh, $bob, TaskMemberRole::Assignee));
        $this->em->flush();
        $this->clientToken(email: 'bob@example.com', token: 'desk_bob');
        $path = '/tasks/' . $task->getId() . '/questions';

        $this->call('POST', $path, ['text' => 'Which?', 'recipients' => ['user:' . $bob->getId()]]);
        $this->assertError(400, 'invalid_field');
        $this->call('POST', $path, ['text' => 'Which?', 'recipients' => ['user:' . $bob->getId()], 'options' => [['label' => 'Hetzner', 'recommended' => true], ['label' => 'AWS']], 'allowOther' => true, 'context' => '**Why**', 'dueOn' => '2099-01-31'], ['HTTP_IDEMPOTENCY_KEY' => 'ask-1']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $question = $this->json()['question'];
        self::assertSame(['open', '2099-01-31', 'tokens/1', true], [$question['state'], $question['due_date'], $question['context']['format'], $question['allow_other']]);
        [$hetzner, $aws] = array_column($question['options'], 'id');

        foreach ([['dueOn' => 'soon'], ['options' => 'x'], ['choice' => 'many'], ['allowOther' => 'yes'], ['options' => [['label' => 3]]], ['nope' => 1]] as $index => $bad) {
            $this->call('POST', $path, $bad + ['text' => 'Which?', 'recipients' => ['user:' . $bob->getId()]], ['HTTP_IDEMPOTENCY_KEY' => 'bad-' . $index]);
            $this->assertError(400, 'invalid_field');
        }
        self::assertSame('nope', $this->json()['field']);

        $answer = '/questions/' . $question['id'] . '/answer';
        // Audit ZGD-L1: the version is required (an integer), so a newer answer is never replaced unseen.
        foreach ([['options' => [$hetzner]], ['options' => [$hetzner], 'version' => '1'], ['options' => [$hetzner], 'version' => null]] as $body) {
            $this->call('POST', $answer, $body, token: 'desk_bob');
            $this->assertError(400, 'invalid_field');
            self::assertSame('version', $this->json()['field']);
        }
        // The asker is no recipient.
        $this->call('POST', $answer, ['options' => [$hetzner], 'version' => 1]);
        $this->assertError(403, 'forbidden');
        $this->call('POST', $answer, ['options' => [$hetzner], 'version' => 1], token: 'desk_bob');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame('answered', $this->json()['question']['state']);
        $this->call('POST', $answer, ['options' => [$aws], 'version' => 1], token: 'desk_bob');
        $this->assertError(409, 'conflict');
        self::assertSame(2, $this->json()['currentVersion']);
        $this->call('POST', $answer, ['options' => ['bogus'], 'version' => 2], token: 'desk_bob');
        $this->assertError(400, 'invalid_field');
        $this->call('POST', '/questions/' . strtoupper($question['id']) . '/answer', ['options' => [$aws], 'version' => 2], token: 'desk_bob');
        $this->assertError(404, 'not_found');
        $this->call('POST', '/questions/unknown/answer', ['options' => [$aws], 'version' => 2], token: 'desk_bob');
        $this->assertError(404, 'not_found');
        // Another context's question is not found.
        $this->call('POST', $answer, ['options' => [$aws], 'version' => 2], token: 'desk_bob', context: 'org:acme');
        $this->assertError(404, 'not_found');

        // Withdrawn and closed tasks answer in the client's words.
        $entity = $this->em->find(TaskQuestion::class, $question['id']);
        self::assertInstanceOf(TaskQuestion::class, $entity);
        self::getContainer()->get(TaskQuestionManager::class)->withdraw($this->em->find(AppUser::class, $this->owner->getId()) ?? $this->owner, $entity, 'Moot', null);
        $this->call('POST', $answer, ['options' => [$aws], 'version' => 3], token: 'desk_bob');
        $this->assertError(409, 'question_withdrawn');
        // Each question change was announced, ids only.
        self::assertContains(TaskBoardChange::TYPE_QUESTION_CHANGED, array_map(static fn (TaskBoardChange $change): string => $change->type, array_merge(...ClientApiTestHost::$published)));

        // An archived task takes no more questions.
        $archived = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $archived);
        $archived->archive();
        $this->em->flush();
        $this->call('POST', $path, ['text' => 'Late?', 'recipients' => ['user:' . $bob->getId()]], ['HTTP_IDEMPOTENCY_KEY' => 'late']);
        $this->assertError(409, 'task_closed');
    }
}
