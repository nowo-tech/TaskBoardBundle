<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\TenantCredentialResolverInterface;
use Nowo\TaskBoardBundle\Sync\Http\ProviderHttpClient;
use Nowo\TaskBoardBundle\Sync\Http\ProviderRateBudget;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpApiVersion;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReader;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReadResult;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReadStatus;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\ValueObject\TenantRef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_filter;
use function array_keys;
use function array_map;
use function array_shift;
use function iterator_to_array;
use function json_encode;
use function range;
use function str_repeat;
use function strval;

/**
 * Since 3.31.0 (ClickUp complete import, hooks beyond tasks): the GET-only read port — the tenant's connection, the
 * token only in the header to the fixed base URI, the shared budget key, path and query validation, the v3 "feature off"
 * flag kept a day, rate limits and cursor paging.
 */
final class ClickUpReaderTest extends TestCase
{
    private const SECRET = 'pk_fake_reader_0001';

    /** @var list<array{method: string, url: string, headers: list<string>}> */
    private array $requests = [];

    private RecordingSleeper $sleeper;

    public function testAGetGoesToTheVersionBaseUriWithTheHeaderAndTheSharedBudget(): void
    {
        $pool   = new ArrayAdapter();
        $budget = new ProviderRateBudget($pool, 'app-secret', new MockClock('2026-12-27 10:00:00'));
        $reader = $this->reader([new MockResponse('{"goals": [{"id": "g1"}]}', ['response_headers' => ['x-ratelimit-limit' => '200']])], budget: $budget);

        $result = $reader->get(new TenantRef('t1'), 'conn-1', 'v2', 'team/123/goal', ['include_completed' => true, 'statuses[]' => ['open', 'done'], 'page' => 0]);

        self::assertTrue($result->isOk());
        self::assertSame('ok', $result->code());
        self::assertSame(['goals' => [['id' => 'g1']]], $result->data);
        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame('https://api.clickup.com/api/v2/team/123/goal?statuses%5B%5D=open&statuses%5B%5D=done&include_completed=true&page=0', $this->requests[0]['url']);
        self::assertContains('Authorization: ' . self::SECRET, $this->requests[0]['headers']);
        // The same budget as the board syncs of the connection (`clickup:<ref>`), sized by the answer.
        self::assertSame(200, $budget->limit('clickup:conn-1'));
        self::assertStringNotContainsString(self::SECRET, (string) json_encode($result));
    }

    public function testAnOauthTokenGoesAsBearerAndV3ToItsOwnBase(): void
    {
        $reader = $this->reader([new MockResponse('{"docs": []}')], new ProviderCredential(self::SECRET, 'conn-1', [CredentialScheme::OPTION => CredentialScheme::OAuth->value]));

        self::assertTrue($reader->get(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs')->isOk());
        self::assertSame('https://api.clickup.com/api/v3/workspaces/9/docs', $this->requests[0]['url']);
        self::assertContains('Authorization: Bearer ' . self::SECRET, $this->requests[0]['headers']);
        self::assertSame('https://api.clickup.com/api/v2/', ClickUpApiVersion::V2->baseUri());
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function badPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'absolute URL' => ['https://evil.test/x'];
        yield 'protocol relative' => ['//evil.test/x'];
        yield 'leading slash' => ['/team/1'];
        yield 'traversal' => ['team/../../oauth/token'];
        yield 'dot segment' => ['team/./1'];
        yield 'encoded traversal' => ['team/%2e%2e/1'];
        yield 'query in the path' => ['team/1?x=1'];
        yield 'fragment' => ['team/1#x'];
        yield 'backslash' => ['team\\1'];
        yield 'host override' => ['user@evil.test/x'];
        yield 'space' => ['team/1 2'];
        yield 'too many segments' => [str_repeat('a/', 16) . 'a'];
        yield 'too long' => [str_repeat('a', 513)];
    }

    #[DataProvider('badPaths')]
    public function testPathsThatLeaveTheApiAreRefusedBeforeAnyRequest(string $path): void
    {
        $result = $this->reader([])->get(new TenantRef('t1'), 'conn-1', 'v2', $path);

        self::assertSame(ClickUpReadStatus::Refused, $result->status);
        self::assertSame('refused:path', $result->code());
        self::assertSame([], $this->requests);
    }

    public function testVersionsQueriesAndConnectionsAreChecked(): void
    {
        $reader = $this->reader([]);
        $tenant = new TenantRef('t1');

        self::assertSame('refused:version', $reader->get($tenant, 'conn-1', 'v1', 'team')->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['bad key' => 1])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', [0 => 'x'])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['a' => ['k' => 'v']])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['a' => [['nested']]])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['a' => new RuntimeException()])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['a' => "line\nfeed"])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['a' => str_repeat('x', 1025)])->code());
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', ['a' => array_map(strval(...), range(0, 100))])->code());
        $many = [];
        for ($i = 0; $i < 51; ++$i) {
            $many['k' . $i] = 1;
        }
        self::assertSame('refused:query', $reader->get($tenant, 'conn-1', 'v2', 'team', $many)->code());
        // Another tenant's (or an unknown) connection: refused before any request.
        self::assertSame('refused:connection', $reader->get($tenant, 'conn-2', 'v2', 'team')->code());
        self::assertSame('refused:connection', $this->reader([], new ProviderCredential(self::SECRET, 'conn-other'))->get($tenant, 'conn-1', 'v2', 'team')->code());
        self::assertSame('refused:connection', $this->reader([], tenants: false)->get($tenant, 'conn-1', 'v2', 'team')->code());
        $plain = new ClickUpReader($this->http([]), $this->createStub(ProviderCredentialResolverInterface::class));
        self::assertSame('refused:connection', $plain->get($tenant, 'conn-1', 'v2', 'team')->code());
        self::assertSame([], $this->requests);
        // Audit ZQU-I3: a credential ClickUp does not take (Jira, Trello) is refused before any request too.
        $basic = $this->reader([], new ProviderCredential(self::SECRET, 'conn-1', [CredentialScheme::OPTION => CredentialScheme::Basic->value]));
        self::assertSame('refused:connection', $basic->get($tenant, 'conn-1', 'v2', 'team')->code());
        $trello = $this->reader([], new ProviderCredential(self::SECRET, 'conn-1', [CredentialScheme::OPTION => CredentialScheme::KeyToken->value]));
        self::assertSame('refused:connection', $trello->get($tenant, 'conn-1', 'v2', 'team')->code());
        self::assertSame([], $this->requests);
    }

    public function testAV3FeatureOffIsUnavailableAndAskedAgainOnlyAfterADay(): void
    {
        $pool   = new ArrayAdapter();
        $reader = $this->reader([new MockResponse('{"err": "Feature not enabled", "ECODE": "X"}', ['http_code' => 400]), new MockResponse('{"channels": []}')], pool: $pool);
        $tenant = new TenantRef('t1');

        $first = $reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/chat/channels');
        self::assertSame(ClickUpReadStatus::Unavailable, $first->status);
        self::assertSame('unavailable:chat', $first->code());
        self::assertSame('chat', $first->kind);
        self::assertSame('X', $first->providerCode, 'the bounded ECODE, never the body');
        // Cached: no second request for the same kind; another kind is asked.
        self::assertSame('unavailable:chat', $reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/chat/channels/c1/messages')->code());
        self::assertCount(1, $this->requests);
        self::assertTrue($reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/docs')->isOk());
        self::assertCount(2, $this->requests);
        // ArrayAdapter also tracks misses (null): only the kept flags count.
        $keys = array_keys(array_filter($pool->getValues(), static fn (mixed $value): bool => $value !== null));
        self::assertCount(1, $keys);
        self::assertStringNotContainsString('conn-1', $keys[0]);
        self::assertStringNotContainsString(self::SECRET, $keys[0]);
    }

    /**
     * Audit ZQU-M1: a v3 400 on a later page (a cursor) is a failure, not "feature off"; nothing is kept.
     */
    public function testAV3BadRequestWithACursorIsAFailure(): void
    {
        $reader = $this->reader([
            new MockResponse('{"err": "Invalid cursor", "ECODE": "CURSOR_001"}', ['http_code' => 400]),
            new MockResponse('{"err": "Invalid cursor"}', ['http_code' => 400]),
            new MockResponse('{"docs": []}'),
        ]);
        $tenant = new TenantRef('t1');

        $failed = $reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/docs', ['cursor' => 'c9']);
        self::assertSame('failed:invalid_response', $failed->code());
        self::assertSame('CURSOR_001', $failed->providerCode);
        $pages = iterator_to_array($reader->pages($tenant, 'conn-1', 'v3', 'workspaces/9/docs', [], 'c10'), false);
        self::assertSame(['failed:invalid_response'], array_map(static fn (ClickUpReadResult $page): string => $page->code(), $pages));
        self::assertNull($pages[0]->providerCode);
        self::assertTrue($reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/docs')->isOk(), 'nothing was kept');
        self::assertCount(3, $this->requests);
    }

    /**
     * Audit ZQU-M1: one flag per connection, workspace and kind (no shared bucket), dropped by forget().
     */
    public function testFlagsArePerWorkspaceAndKindAndForgetDropsThem(): void
    {
        $off    = static fn (): MockResponse => new MockResponse('{}', ['http_code' => 400]);
        $reader = $this->reader([$off(), new MockResponse('{}'), $off(), new MockResponse('{}'), new MockResponse('{}')]);
        $tenant = new TenantRef('t1');

        self::assertSame('unavailable:docs', $reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/docs')->code());
        self::assertTrue($reader->get($tenant, 'conn-1', 'v3', 'workspaces/8/docs')->isOk(), 'another workspace is asked');
        self::assertSame('unavailable:Weird-Kind', $reader->get($tenant, 'conn-1', 'v3', 'Weird-Kind/1')->code());
        self::assertTrue($reader->get($tenant, 'conn-1', 'v3', 'Other.Kind')->isOk(), 'another unusual kind is its own');
        self::assertSame('unavailable:docs', $reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/docs')->code());
        self::assertCount(4, $this->requests);

        $reader->forget('conn-1');
        self::assertTrue($reader->get($tenant, 'conn-1', 'v3', 'workspaces/9/docs')->isOk(), 'asked again after forget()');
        self::assertCount(5, $this->requests);

        // A workspace path without a feature segment is its own kind.
        $bare = $this->reader([$off()]);
        self::assertSame('unavailable:workspaces', $bare->get($tenant, 'conn-1', 'v3', 'workspaces/9')->code());

        // Without a pool, or with a failing one, forget() is a no-op.
        $this->reader([], noPool: true)->forget('conn-1');
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willThrowException(new RuntimeException('down'));
        $this->reader([], pool: $pool)->forget('conn-1');
    }

    /**
     * Audit ZQU-I4: an answer equal to the previous page (an API that ignores the cursor) ends the listing.
     */
    public function testAPageEqualToThePreviousEndsTheListing(): void
    {
        $full   = (string) json_encode(['tasks' => range(1, 100)]);
        $reader = $this->reader([new MockResponse($full), new MockResponse($full), new MockResponse($full)]);

        $pages = iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v2', 'team/1/task'), false);

        self::assertCount(1, $pages);
        self::assertSame('1', $pages[0]->nextCursor);
        self::assertCount(2, $this->requests);
    }

    public function testAV2BadRequestAndOtherErrorsAreFailures(): void
    {
        $reader = $this->reader([new MockResponse('', ['http_code' => 400]), new MockResponse('', ['http_code' => 404]), new MockResponse('', ['http_code' => 403])]);
        $tenant = new TenantRef('t1');

        self::assertSame('failed:invalid_response', $reader->get($tenant, 'conn-1', 'v2', 'team/1/goal')->code());
        self::assertSame('failed:not_found', $reader->get($tenant, 'conn-1', 'v2', 'goal/1')->code());
        $forbidden = $reader->get($tenant, 'conn-1', 'v3', 'Weird-Kind');
        self::assertSame(ClickUpReadStatus::Failed, $forbidden->status);
        self::assertSame('forbidden', $forbidden->reason);
    }

    public function testRateLimitsWaitInlineOrAnswerTheWait(): void
    {
        $limited = static fn (array $headers): MockResponse => new MockResponse('', ['http_code' => 429, 'response_headers' => $headers]);
        $reader  = $this->reader([$limited(['retry-after' => '2']), new MockResponse('{}'), $limited(['retry-after' => '900'])]);

        self::assertTrue($reader->get(new TenantRef('t1'), 'conn-1', 'v2', 'team')->isOk());
        self::assertSame([2], $this->sleeper->waits);
        $result = $reader->get(new TenantRef('t1'), 'conn-1', 'v2', 'team');
        self::assertSame(ClickUpReadStatus::RateLimited, $result->status);
        self::assertSame('rate_limited', $result->code());
        self::assertSame(900, $result->retryAfterSeconds);
    }

    public function testV3PagesFollowTheCursorUntilItEnds(): void
    {
        $reader = $this->reader([
            new MockResponse('{"data": [1], "next_cursor": "c2"}'),
            new MockResponse('{"data": [2], "cursor": 3}'),
            new MockResponse('{"data": [3], "next_cursor": "3"}'),
        ]);

        $pages = iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs', ['limit' => 10]), false);

        self::assertSame(['c2', '3', null], array_map(static fn (ClickUpReadResult $page): ?string => $page->nextCursor, $pages));
        self::assertSame('https://api.clickup.com/api/v3/workspaces/9/docs?limit=10', $this->requests[0]['url']);
        self::assertSame('https://api.clickup.com/api/v3/workspaces/9/docs?limit=10&cursor=c2', $this->requests[1]['url']);
        self::assertSame('https://api.clickup.com/api/v3/workspaces/9/docs?limit=10&cursor=3', $this->requests[2]['url']);
    }

    public function testV2PagesFollowThePageNumberAndStopOnErrorsOrTheCap(): void
    {
        $full   = json_encode(['tasks' => range(1, 100)]);
        $reader = $this->reader([
            new MockResponse('{"tasks": [1], "last_page": false}'),
            new MockResponse((string) $full),
            new MockResponse('{"tasks": [1]}'),
        ]);
        $pages = iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v2', 'team/1/task'), false);
        self::assertSame(['1', '2', null], array_map(static fn (ClickUpReadResult $page): ?string => $page->nextCursor, $pages));
        self::assertSame('https://api.clickup.com/api/v2/team/1/task?page=2', $this->requests[2]['url']);

        $this->requests = [];
        $reader         = $this->reader([new MockResponse('{"last_page": true}'), new MockResponse('{"x": 1}')]);
        self::assertNull(iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v2', 'team', [], '4'), false)[0]->nextCursor);
        self::assertSame('https://api.clickup.com/api/v2/team?page=4', $this->requests[0]['url']);
        self::assertNull(iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v2', 'team'), false)[0]->nextCursor);

        // An error ends the listing (yielded); the cap ends it too.
        $reader = $this->reader([new MockResponse('', ['http_code' => 404])]);
        $pages  = iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v2', 'team'), false);
        self::assertSame(['failed:not_found'], array_map(static fn (ClickUpReadResult $page): string => $page->code(), $pages));
        $reader = $this->reader([new MockResponse('{"next_cursor": "a"}'), new MockResponse('{"next_cursor": "b"}')]);
        self::assertCount(1, iterator_to_array($reader->pages(new TenantRef('t1'), 'conn-1', 'v3', 'x', maxPages: 0), false));
    }

    public function testAFailingPoolNeitherHidesNorBreaksTheRead(): void
    {
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willThrowException(new RuntimeException('down'));
        $reader = $this->reader([new MockResponse('', ['http_code' => 400]), new MockResponse('{}')], pool: $pool);

        self::assertSame('unavailable:docs', $reader->get(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs')->code());
        self::assertTrue($reader->get(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs')->isOk(), 'asked again: nothing was kept');

        // Without a pool: the same, nothing kept.
        $reader = $this->reader([new MockResponse('', ['http_code' => 400]), new MockResponse('{}')], noPool: true);
        self::assertSame('unavailable:docs', $reader->get(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs')->code());
        self::assertTrue($reader->get(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs')->isOk());

        $item = $this->createStub(CacheItemInterface::class);
        $item->method('isHit')->willReturn(false);
        $item->method('set')->willThrowException(new RuntimeException('read-only'));
        $saving = $this->createStub(CacheItemPoolInterface::class);
        $saving->method('getItem')->willReturn($item);
        $reader = $this->reader([new MockResponse('', ['http_code' => 400])], pool: $saving);
        self::assertSame('unavailable:docs', $reader->get(new TenantRef('t1'), 'conn-1', 'v3', 'workspaces/9/docs')->code());
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function reader(array $responses, ?ProviderCredential $credential = null, bool $tenants = true, ?ProviderRateBudget $budget = null, ?CacheItemPoolInterface $pool = null, bool $noPool = false): ClickUpReader
    {
        $credential ??= new ProviderCredential(self::SECRET, 'conn-1');
        $resolver = new class($credential, $tenants) implements ProviderCredentialResolverInterface, TenantCredentialResolverInterface {
            public function __construct(private readonly ProviderCredential $credential, private readonly bool $tenants)
            {
            }

            public function connectionsFor(TaskBoard $board, object $user, string $provider): array
            {
                return [];
            }

            public function credentialFor(TaskBoard $board, string $connectionRef): ?ProviderCredential
            {
                return null;
            }

            public function credentialFormUrl(TaskBoard $board, string $provider): ?string
            {
                return null;
            }

            public function supportsTenants(): bool
            {
                return $this->tenants;
            }

            public function tenantConnectionsFor(TenantRef $tenant, object $user, string $provider): array
            {
                return [];
            }

            public function tenantCredentialFor(TenantRef $tenant, string $connectionRef): ?ProviderCredential
            {
                return $tenant->key === 't1' && $connectionRef === 'conn-1' ? $this->credential : null;
            }

            public function tenantCredentialFormUrl(TenantRef $tenant, string $provider): ?string
            {
                return null;
            }

            public function tenantConnectUrl(TenantRef $tenant, string $provider, string $returnTo): ?string
            {
                return null;
            }
        };

        return new ClickUpReader($this->http($responses, $budget), $resolver, $noPool ? null : ($pool ?? new ArrayAdapter()), 'app-secret');
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function http(array $responses, ?ProviderRateBudget $budget = null): ProviderHttpClient
    {
        $this->sleeper = new RecordingSleeper();
        $client        = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $options['headers']];

            return array_shift($responses) ?? new MockResponse('{}');
        });

        return new ProviderHttpClient($client, $this->sleeper, new MockClock('2026-12-27 10:00:00'), maxInlineWait: 30, budget: $budget);
    }
}
