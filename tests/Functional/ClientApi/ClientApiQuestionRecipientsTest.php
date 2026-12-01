<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\TaskQuestionManager;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function array_key_exists;
use function count;

/**
 * Since 3.11.1 (Beacon Desktop, CLIENTS 2026-12-01): the client API names question recipients and the people of a
 * question by public id (`user:<public id>`, the test host's `uuid-<id>`), never by the host's internal id.
 */
final class ClientApiQuestionRecipientsTest extends ClientApiTestCase
{
    private AppUser $bob;

    private AppUser $carol;

    private Task $task;

    protected function setUp(): void
    {
        self::$hostConfig = ['task_questions' => ['enabled' => true, 'recipient_resolver' => 'app.question_recipients']];
        parent::setUp();
        $this->bob   = $this->user('bob@example.com');
        $this->carol = $this->user('carol@example.com');
        $this->task  = $this->task($this->board('Roadmap', tenantKey: 'tenant-a'), 'Pick the hosting');
        $this->clientToken(email: 'bob@example.com', token: 'desk_bob');
    }

    public function testTheRecipientsAreThePeopleTheCallerMayAskByPublicId(): void
    {
        ApiTestHost::$unknownEmails = ['carol@example.com'];
        $this->call('GET', $this->path('/recipients'));
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        $recipients = $this->json()['recipients'];
        // Every other user the resolver offers, by public id; carol has none (left out); external contacts are not listed.
        self::assertSame(['user:uuid-' . $this->bob->getId()], array_column($recipients, 'subjectId'));
        self::assertSame('bob@example.com', $recipients[0]['label']);
        self::assertSame('uuid-' . $this->bob->getId(), $recipients[0]['user']['id']);

        // No profile from the host: `user` is absent.
        ApiTestHost::$unknownEmails = [];
        ApiTestHost::$profilesEmpty = true;
        $this->call('GET', $this->path('/recipients'));
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->json()['recipients']);
        self::assertFalse(array_key_exists('user', $this->json()['recipients'][0]));
    }

    public function testRecipientsOfAHiddenTaskOrOneTheCallerMayNotAskOn(): void
    {
        // Another context: one 404.
        $this->call('GET', $this->path('/recipients'), context: 'org:acme');
        $this->assertError(404, 'not_found');
        $this->call('GET', '/tasks/unknown/questions/recipients');
        $this->assertError(404, 'not_found');

        // An archived task takes no question: 403 forbidden.
        $task = $this->em->find(Task::class, $this->task->getId());
        self::assertInstanceOf(Task::class, $task);
        $task->archive();
        $this->em->flush();
        $this->call('GET', $this->path('/recipients'));
        $this->assertError(403, 'forbidden');
    }

    public function testAskWithPublicIdsAndReadThePeopleBackByPublicId(): void
    {
        $bob   = 'user:uuid-' . $this->bob->getId();
        $carol = 'user:uuid-' . $this->carol->getId();
        $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => [$bob, $carol, 'contact:ok'], 'options' => [['label' => 'Hetzner'], ['label' => 'AWS']]], ['HTTP_IDEMPOTENCY_KEY' => 'ask-1']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $question = $this->json()['question'];
        // Stored as the resolver's subjects; shown by public id (an external contact has none: null).
        self::assertSame([$bob, $carol, null], array_column($question['recipients'], 'id'));
        self::assertSame('uuid-' . $this->owner->getId(), $question['asked_by']['id']);
        $stored = $this->em->find(TaskQuestion::class, $question['id']);
        self::assertInstanceOf(TaskQuestion::class, $stored);
        self::assertSame('user:' . $this->bob->getId(), $stored->getRecipients()[0]->getSubjectId());

        $this->call('POST', '/questions/' . $question['id'] . '/answer', ['options' => [$question['options'][1]['id']], 'version' => 1], token: 'desk_bob');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        $answered = $this->json()['question'];
        self::assertSame([$bob, 'uuid-' . $this->bob->getId()], [$answered['answer']['subject_id'], $answered['answer']['answered_by']['id']]);
        self::assertSame($bob, $answered['answers'][0]['subject_id']);

        $manager = self::getContainer()->get(TaskQuestionManager::class);
        $fresh   = $this->em->find(TaskQuestion::class, $question['id']);
        self::assertInstanceOf(TaskQuestion::class, $fresh);
        $manager->withdraw($this->em->find(AppUser::class, $this->owner->getId()) ?? $this->owner, $fresh, 'Moot', null);
        $this->call('GET', $this->path());
        $row = $this->json()['questions'][0];
        self::assertSame('uuid-' . $this->owner->getId(), $row['withdrawn']['by']['id']);
        self::assertSame([$bob, $carol, null], array_column($row['recipients'], 'id'));
    }

    public function testAnUnknownOrNonCandidateRecipientIs422AndNothingIsStored(): void
    {
        $before = count($this->em->getRepository(TaskQuestion::class)->findAll());
        $owner  = 'user:uuid-' . $this->owner->getId();
        // The asker is no candidate of its own question, look-alikes and unknown ids are no one, internal ids of nobody.
        foreach (['user:uuid-999999', 'user:UUID-' . $this->bob->getId(), $owner, 'user:', 'bob@example.com', 'user:' . $this->owner->getId()] as $index => $recipient) {
            $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => ['user:uuid-' . $this->bob->getId(), $recipient]], ['HTTP_IDEMPOTENCY_KEY' => 'bad-' . $index]);
            $this->assertError(422, 'invalid_recipient');
            self::assertSame('recipients', $this->json()['field']);
        }
        self::assertCount($before, $this->em->getRepository(TaskQuestion::class)->findAll());

        // Not a list of strings: the question rules answer it.
        $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => [42]], ['HTTP_IDEMPOTENCY_KEY' => 'typed']);
        $this->assertError(400, 'invalid_field');
        $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => ['a' => 'user:uuid-' . $this->bob->getId()]], ['HTTP_IDEMPOTENCY_KEY' => 'keyed']);
        $this->assertError(400, 'invalid_field');
    }

    public function testA310ClientsResolverIdIsStillAccepted(): void
    {
        $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => ['user:' . $this->bob->getId()]], ['HTTP_IDEMPOTENCY_KEY' => 'legacy']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        self::assertSame(['user:uuid-' . $this->bob->getId()], array_column($this->json()['question']['recipients'], 'id'));
    }

    /** Audit ZGS-L1: a caller who may not ask gets 403 before any recipient is read, candidate or not; nothing stored. */
    public function testACallerWhoMayNotAskIsRefusedBeforeTheRecipients(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event): void {
            if ($event->getAction() === TaskAccessCheckEvent::ACTION_ASK_QUESTION) {
                $event->deny();
            }
        });
        $before = count($this->em->getRepository(TaskQuestion::class)->findAll());
        foreach (['user:uuid-' . $this->bob->getId(), 'user:uuid-999999'] as $index => $recipient) {
            $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => [$recipient]], ['HTTP_IDEMPOTENCY_KEY' => 'denied-' . $index]);
            $this->assertError(403, 'forbidden');
        }
        $this->call('GET', $this->path('/recipients'));
        $this->assertError(403, 'forbidden');
        self::assertCount($before, $this->em->getRepository(TaskQuestion::class)->findAll());
    }

    /**
     * Audit ZGS-L3: a host whose public ids are numbers that overlap internal ids. An entry whose two readings (public id,
     * resolver id) name different candidates is ambiguous (422); one that only one reading makes a candidate is that one.
     */
    public function testAnAmbiguousRecipientIsRefused(): void
    {
        ApiTestHost::$numericApiIdOffset = (int) $this->carol->getId() - (int) $this->bob->getId();
        // `user:<carol's internal id>` is also bob's public id.
        $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => ['user:' . $this->carol->getId()]], ['HTTP_IDEMPOTENCY_KEY' => 'ambiguous']);
        $this->assertError(422, 'invalid_recipient');
        self::assertSame(['recipients', 'ambiguous'], [$this->json()['field'], $this->json()['reason']]);

        // Carol's public id names no candidate by the resolver's ids: carol.
        $carol = (string) ((int) $this->carol->getId() + ApiTestHost::$numericApiIdOffset);
        $this->call('POST', $this->path(), ['text' => 'Which?', 'recipients' => ['user:' . $carol]], ['HTTP_IDEMPOTENCY_KEY' => 'public']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        self::assertSame(['user:' . $carol], array_column($this->json()['question']['recipients'], 'id'));
    }

    private function path(string $suffix = ''): string
    {
        return '/tasks/' . $this->task->getId() . '/questions' . $suffix;
    }
}
