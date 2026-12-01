<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientFileUrl;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientRealtimeSubscription;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChange;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ClientApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingLogger;

use function array_keys;
use function array_map;
use function base64_encode;
use function json_encode;
use function rtrim;
use function str_repeat;
use function strtr;
use function time;

/**
 * Since 3.10.0 (Beacon Desktop BD-4, Beacon spec 267 blocks B–E): `GET realtime` (a subscribe-only token checked claim
 * by claim), `GET tasks/{id}/files/{fileId}` (a short signed URL after the task check), comments, the change publisher
 * (ids only, after the request, never failing it), per-kind budgets and `request_id` on every error.
 */
final class ClientApiBd4Test extends ClientApiTestCase
{
    private const TOPIC = '/nowo-task-board/users/uuid-';

    private TaskBoard $roadmap;

    protected function setUp(): void
    {
        self::$hostConfig = ['change_publisher' => 'app.client_host'];
        parent::setUp();
        $this->roadmap = $this->board('Roadmap', tenantKey: 'tenant-a');
    }

    public function testRealtimeAnswersOnlyASubscribeOnlyTokenForTheCallersTopic(): void
    {
        $topic                           = self::TOPIC . $this->owner->getId();
        $token                           = $this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900]);
        ClientApiTestHost::$subscription = new TaskClientRealtimeSubscription('https://hub.example.com/.well-known/mercure', $token, 900);
        $this->call('GET', '/realtime');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['hubUrl' => 'https://hub.example.com/.well-known/mercure', 'topic' => $topic, 'token' => $token, 'expiresIn' => 900], $this->json());
        self::assertSame([$topic], ClientApiTestHost::$topics);
        // A local development hub may be plain http; an empty publish list is no publish right.
        ClientApiTestHost::$subscription = new TaskClientRealtimeSubscription('http://localhost:3000/.well-known/mercure', $this->jwt(['mercure' => ['subscribe' => [$topic], 'publish' => []], 'exp' => time() + 60]), 60);
        $this->call('GET', '/realtime');
        self::assertResponseIsSuccessful();

        $wider = [
            'wildcard'       => [$this->jwt(['mercure' => ['subscribe' => ['*']], 'exp' => time() + 900]), 900, 'https://hub.example.com/'],
            'two topics'     => [$this->jwt(['mercure' => ['subscribe' => [$topic, '/other']], 'exp' => time() + 900]), 900, 'https://hub.example.com/'],
            'publish'        => [$this->jwt(['mercure' => ['subscribe' => [$topic], 'publish' => [$topic]], 'exp' => time() + 900]), 900, 'https://hub.example.com/'],
            'too long'       => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 3600]), 900, 'https://hub.example.com/'],
            'expired'        => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() - 1]), 900, 'https://hub.example.com/'],
            'no exp'         => [$this->jwt(['mercure' => ['subscribe' => [$topic]]]), 900, 'https://hub.example.com/'],
            'no mercure'     => [$this->jwt(['exp' => time() + 900]), 900, 'https://hub.example.com/'],
            'alg none'       => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900], 'none'), 900, 'https://hub.example.com/'],
            'unsigned'       => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900], 'HS256', ''), 900, 'https://hub.example.com/'],
            'not a jwt'      => ['opaque-token', 900, 'https://hub.example.com/'],
            'bad segment'    => ['e30.!!!.sig', 900, 'https://hub.example.com/'],
            'not json'       => [$this->b64('x') . '.' . $this->b64('y') . '.sig', 900, 'https://hub.example.com/'],
            'expiresIn'      => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900]), 1800, 'https://hub.example.com/'],
            'expiresIn zero' => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900]), 0, 'https://hub.example.com/'],
            'http hub'       => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900]), 900, 'http://hub.example.com/'],
            'not a url'      => [$this->jwt(['mercure' => ['subscribe' => [$topic]], 'exp' => time() + 900]), 900, 'hub'],
        ];
        foreach ($wider as $case => [$jwt, $expiresIn, $hub]) {
            ClientApiTestHost::$subscription = new TaskClientRealtimeSubscription($hub, $jwt, $expiresIn);
            $this->call('GET', '/realtime');
            $this->assertError(500, 'server_error');
            self::assertArrayNotHasKey('token', $this->json(), $case);
        }
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);
        self::assertNotSame([], $logger->records);

        ClientApiTestHost::$subscription = null;
        $this->call('GET', '/realtime');
        $this->assertError(404, 'not_found');
    }

    public function testAFileUrlIsGivenOnlyForAReadableTaskAndOnlyWhenShortAndHttps(): void
    {
        $task                                                    = $this->task($this->roadmap, 'With a file');
        $foreign                                                 = $this->task($this->board('Acme', tenantKey: 'tenant-b'), 'Other context');
        $expires                                                 = new DateTimeImmutable('+300 seconds');
        ClientApiTestHost::$fileUrls[$task->getId() . '|f-1']    = new TaskClientFileUrl('https://files.example.com/f-1?sig=x', $expires, "Report\u{0007}.pdf", 12345, 'Application/PDF');
        ClientApiTestHost::$fileUrls[$foreign->getId() . '|f-2'] = new TaskClientFileUrl('https://files.example.com/f-2', $expires, 'x', 1, 'text/plain');

        $this->call('GET', '/tasks/' . $task->getId() . '/files/f-1');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['url' => 'https://files.example.com/f-1?sig=x', 'expiresAt' => $expires->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), 'name' => 'Report.pdf', 'size' => 12345, 'mime' => 'application/pdf'], $this->json());
        self::assertSame(['file'], ApiTestHost::$kinds);

        // Another context's task, an unknown file, a malformed task id: one 404.
        $this->call('GET', '/tasks/' . $foreign->getId() . '/files/f-2');
        $this->assertError(404, 'not_found');
        $this->call('GET', '/tasks/' . $task->getId() . '/files/f-9');
        $this->assertError(404, 'not_found');
        $this->call('GET', '/tasks/1x%23/files/f-1');
        $this->assertError(404, 'not_found');

        $wrong = [
            new TaskClientFileUrl('http://files.example.com/f-1', $expires, 'a', 1, 'text/plain'),
            new TaskClientFileUrl('https://files.example.com/f-1', new DateTimeImmutable('+1 hour'), 'a', 1, 'text/plain'),
            new TaskClientFileUrl('https://files.example.com/f-1', new DateTimeImmutable('-1 second'), 'a', 1, 'text/plain'),
            new TaskClientFileUrl('https://files.example.com/f 1', $expires, 'a', 1, 'text/plain'),
            new TaskClientFileUrl('https://files.example.com/f-1', $expires, 'a', -1, 'text/plain'),
        ];
        foreach ($wrong as $file) {
            ClientApiTestHost::$fileUrls[$task->getId() . '|f-1'] = $file;
            $this->call('GET', '/tasks/' . $task->getId() . '/files/f-1');
            $this->assertError(500, 'server_error');
        }
        // A media type that is not one is sent as application/octet-stream.
        ClientApiTestHost::$fileUrls[$task->getId() . '|f-1'] = new TaskClientFileUrl('https://files.example.com/f-1', $expires, 'a', 1, '<script>');
        $this->call('GET', '/tasks/' . $task->getId() . '/files/f-1');
        self::assertSame('application/octet-stream', $this->json()['mime']);
    }

    public function testACommentIsWrittenOnceWithItsBudgetsAndAnnouncedIdsOnly(): void
    {
        $task = $this->task($this->roadmap, 'Discuss');
        $path = '/tasks/' . $task->getId() . '/comments';
        $this->call('POST', $path, ['text' => 'Looks good']);
        $this->assertError(400, 'invalid_field');
        self::assertSame('Idempotency-Key', $this->json()['field']);
        ClientApiTestHost::$published = [];
        ApiTestHost::$kinds           = [];

        $this->call('POST', $path, ['text' => 'Looks **good**'], ['HTTP_IDEMPOTENCY_KEY' => 'c-1']);
        self::assertResponseStatusCodeSame(201, (string) $this->client->getResponse()->getContent());
        $comment = $this->json()['comment'];
        self::assertSame(['tokens/1', 'uuid-' . $this->owner->getId()], [$comment['body']['format'], $comment['author']['id']]);
        self::assertSame(['write', 'comment'], ApiTestHost::$kinds);
        self::assertCount(1, $this->em->getRepository(TaskComment::class)->findBy(['task' => $task->getId()]));
        $this->call('POST', $path, ['text' => 'Looks **good**'], ['HTTP_IDEMPOTENCY_KEY' => 'c-1']);
        self::assertResponseHeaderSame('Idempotency-Replayed', 'true');
        self::assertCount(1, $this->em->getRepository(TaskComment::class)->findBy(['task' => $task->getId()]));

        // The change went out after the request, ids only.
        self::assertCount(1, ClientApiTestHost::$published);
        $change = ClientApiTestHost::$published[0][0];
        self::assertSame(['type', 'taskId', 'boardId', 'at'], array_keys($change->toArray()));
        self::assertSame([TaskBoardChange::TYPE_COMMENT_ADDED, $task->getId(), $this->roadmap->getId()], [$change->type, $change->taskId, $change->boardId]);

        foreach ([['text' => ''], ['text' => 3], ['text' => 'x', 'other' => 1], []] as $index => $body) {
            $this->call('POST', $path, $body, ['HTTP_IDEMPOTENCY_KEY' => 'bad-' . $index]);
            $this->assertError(400, 'invalid_field');
        }
        $this->call('POST', $path, ['text' => str_repeat('a', 5001)], ['HTTP_IDEMPOTENCY_KEY' => 'too-long']);
        $this->assertError(400, 'invalid_field');
        self::assertSame('text', $this->json()['field']);
        $this->call('POST', '/tasks/unknown/comments', ['text' => 'x'], ['HTTP_IDEMPOTENCY_KEY' => 'nf']);
        $this->assertError(404, 'not_found');
    }

    public function testWritesAreAnnouncedAfterTheRequestAndAFailingPublisherNeverFailsIt(): void
    {
        $task                            = $this->task($this->roadmap, 'Edit me');
        ClientApiTestHost::$published    = [];
        ClientApiTestHost::$publishFails = true;
        $this->call('PATCH', '/tasks/' . $task->getId(), ['title' => 'Edited'], ['HTTP_IF_MATCH' => '"' . $task->getRevision() . '"']);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame([], ClientApiTestHost::$published);
        self::assertSame('Edited', $this->em->find(Task::class, $task->getId())?->getTitle());

        ClientApiTestHost::$publishFails = false;
        $this->call('POST', '/tasks', ['boardId' => $this->roadmap->getId(), 'title' => 'New'], ['HTTP_IDEMPOTENCY_KEY' => 'n-1']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([[TaskBoardChange::TYPE_TASK_CHANGED, $this->json()['task']['id']]], array_map(static fn (TaskBoardChange $change): array => [$change->type, $change->taskId], ClientApiTestHost::$published[0]));
        // A read announces nothing.
        ClientApiTestHost::$published = [];
        $this->call('GET', '/tasks/' . $task->getId());
        self::assertSame([], ClientApiTestHost::$published);
    }

    public function testBudgetsPerKindAndTheRateLimitedBody(): void
    {
        $task = $this->task($this->roadmap, 'Busy');
        $this->call('GET', '/boards/' . $this->roadmap->getId() . '/tasks?q=Busy');
        self::assertResponseIsSuccessful();
        $this->call('GET', '/boards/' . $this->roadmap->getId() . '/tasks?q=%20');
        $this->call('GET', '/boards/' . $this->roadmap->getId() . '/tasks?q[]=x');
        self::assertSame(['search'], ApiTestHost::$kinds);

        ApiTestHost::$kinds      = [];
        ApiTestHost::$refuseKind = 'create';
        $this->call('POST', '/tasks', ['boardId' => $this->roadmap->getId(), 'title' => 'Refused'], ['HTTP_IDEMPOTENCY_KEY' => 'r-1']);
        $this->assertError(429, 'rate_limited');
        self::assertSame(['ok' => false, 'error' => 'rate_limited', 'request_id' => null], $this->json());
        self::assertResponseHeaderSame('X-RateLimit-Limit', '30');
        self::assertGreaterThanOrEqual(1, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSame(['write', 'create'], ApiTestHost::$kinds);
        self::assertSame([], $this->em->getRepository(Task::class)->findBy(['title' => 'Refused']));

        // A host route names its own kinds; an unknown one is skipped; a heartbeat spends only its own budget.
        ApiTestHost::$refuseKind = null;
        ApiTestHost::$kinds      = [];
        $consumed                = ApiTestHost::$consumed;
        $this->call('GET', '/notifications/preview/n-1');
        self::assertResponseIsSuccessful();
        $this->call('POST', '/host/heartbeat');
        self::assertResponseIsSuccessful();
        self::assertSame(['preview', 'heartbeat'], ApiTestHost::$kinds);
        self::assertSame($consumed + 1, ApiTestHost::$consumed);
        ApiTestHost::$refuseKind = 'heartbeat';
        $this->call('POST', '/host/heartbeat');
        $this->assertError(429, 'rate_limited');
        self::assertSame($task->getId(), $this->em->find(Task::class, $task->getId())?->getId());
    }

    public function testTheTaskApiSpendsTheSameKinds(): void
    {
        $this->issueToken();
        $task = $this->task($this->roadmap, 'Shared budget');
        $this->send('POST', '/api/tasks/v2/task/' . $task->getId() . '/comment', ['comment_text' => 'From a script']);
        self::assertResponseIsSuccessful();
        $this->send('GET', '/api/tasks/v2/task/' . $task->getId());
        self::assertSame(['write', 'comment'], ApiTestHost::$kinds);
        ApiTestHost::$refuseKind = 'write';
        $this->send('PUT', '/api/tasks/v2/task/' . $task->getId(), ['name' => 'Nope']);
        self::assertResponseStatusCodeSame(429);
        self::assertSame('RATE_001', $this->json()['ECODE']);
    }

    public function testEveryErrorCarriesTheRequestId(): void
    {
        $this->call('GET', '/tasks/unknown');
        $this->assertError(404, 'not_found');
        self::assertArrayHasKey('request_id', $this->json());
        $this->call('GET', '/me', token: null);
        $this->assertError(401, 'invalid_token');
        self::assertArrayHasKey('request_id', $this->json());
        $this->call('GET', '/no-such-route');
        self::assertArrayHasKey('request_id', $this->json());
        // A success answer is left alone, and so is a host's error that names its own id.
        $this->call('GET', '/me');
        self::assertArrayNotHasKey('request_id', $this->json());
        $this->call('GET', '/notifications/preview/n-1?fail=1');
        self::assertSame('host-id', $this->json()['request_id']);
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function jwt(array $claims, string $alg = 'HS256', string $signature = 'c2ln'): string
    {
        return $this->b64((string) json_encode(['alg' => $alg, 'typ' => 'JWT'])) . '.' . $this->b64((string) json_encode($claims)) . '.' . $signature;
    }

    private function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
