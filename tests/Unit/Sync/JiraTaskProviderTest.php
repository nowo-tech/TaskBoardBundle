<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Http\ProviderHttpClient;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerPage;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePerson;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskPage;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTimeEntry;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccess;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccessMode;
use Nowo\TaskBoardBundle\Sync\Provider\TimeEntryQuery;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_map;
use function array_search;
use function base64_encode;
use function count;
use function file_get_contents;
use function hash;
use function iterator_to_array;
use function json_encode;
use function parse_str;
use function parse_url;
use function preg_replace;
use function range;
use function sha1;
use function str_repeat;
use function str_replace;
use function strlen;
use function strtoupper;
use function substr;

use const DATE_ATOM;

/**
 * Since 3.12.0: the Jira Cloud adapter against the (provisional) fixtures of tests/Fixtures/Jira — the site guard, the
 * Basic header only to the credential's site, paths and queries, mapping and sanitizing, paging bounds.
 */
final class JiraTaskProviderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../Fixtures/Jira/';

    private const SITE = 'https://example.atlassian.net';

    private const CLOUD_ID = '11111111-2222-4333-8444-555555555555';

    /** @var list<array{url: string, path: string, query: array<string, mixed>, headers: array<string, string>}> */
    private array $requests = [];

    /** @var array<string, Closure(array<string, mixed>): MockResponse|MockResponse|string> */
    private array $routes = [];

    public function testTheCredentialAndTheSiteGuard(): void
    {
        $provider = $this->provider(['rest/api/3/myself' => 'myself.json']);
        self::assertSame('jira', $provider->id());
        self::assertSame('task_board.sync.provider.jira', $provider->labelKey());
        // Audit ZGV-M1: the scope names the site (issue ids repeat across sites), the same for the same site however written.
        $scope = $provider->importScope($this->credential());
        self::assertSame('jira:' . substr(hash('sha256', self::SITE), 0, 16), $scope);
        self::assertSame($scope, $provider->importScope($this->credential(site: 'https://EXAMPLE.atlassian.net/')));
        self::assertNotSame($scope, $provider->importScope($this->credential(site: 'https://other.atlassian.net')));
        self::assertLessThanOrEqual(64, strlen($scope));
        $capabilities = $provider->capabilities();
        self::assertTrue($capabilities->comments && $capabilities->attachments && $capabilities->dependencies && $capabilities->subtasks && $capabilities->incremental && $capabilities->people && $capabilities->timeEntries && $capabilities->watchers);
        self::assertFalse($capabilities->customFields || $capabilities->checklists);
        self::assertSame(['*.atlassian.net', 'api.media.atlassian.com'], $capabilities->attachmentHosts);

        // A trailing slash and upper case are tolerated; the header is Basic base64(email:token), to the site only.
        $access = $provider->timeAccess($this->credential(site: 'HTTPS://Example.atlassian.net/'), 'example');
        self::assertSame([TimeAccessMode::Admin, '557058:00000000-0000-4000-8000-000000000001'], [$access->mode, $access->tokenUserId]);
        self::assertSame(self::SITE . '/rest/api/3/myself', $this->requests[0]['url']);
        self::assertSame('Basic ' . base64_encode('user1@example.test:jira_test_token'), $this->requests[0]['headers']['authorization']);

        foreach ([
            'http://example.atlassian.net', 'https://example.atlassian.net.evil.test', 'https://evil.test/https://example.atlassian.net', 'https://-x.atlassian.net',
            'https://example.atlassian.net:8443', 'https://user@example.atlassian.net', 'https://a.b.atlassian.net', 'https://example.atlassian.net/path', '', 'https://' . str_repeat('a', 64) . '.atlassian.net',
        ] as $site) {
            $this->assertRefused(ProviderErrorCode::UnsafeUrl, fn (): ContainerPage => $provider->listContainers($this->credential(site: $site)), $site);
        }
        $this->assertRefused(ProviderErrorCode::UnsafeUrl, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'basic', 'email' => 'user1@example.test'])), 'no site');
        $this->assertRefused(ProviderErrorCode::UnsafeUrl, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'basic', 'site' => 7])), 'not a string');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c')), 'a personal token');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'oauth', 'site' => self::SITE])), 'oauth');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'key_token', 'api_key' => 'placeholderkey0001', 'site' => self::SITE])), 'a Trello credential');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'key_token', 'api_key' => 'placeholderkey0001', 'site' => self::SITE, CredentialScheme::OPTION_CLOUD_ID => '11111111-2222-3333-4444-555555555555'])), 'a Trello credential with site and cloud id');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): ContainerPage => $provider->listContainers(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'nope'])), 'unknown');
        foreach (['', 'not-an-email', 'a:b@example.test', str_repeat('a', 250) . '@example.test'] as $email) {
            $this->assertRefused(ProviderErrorCode::UnsupportedCredential, fn (): TimeAccess => $provider->timeAccess($this->credential(email: $email), 'example'), $email);
        }
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, fn (): TimeAccess => $provider->timeAccess($this->credential(token: ''), 'example'), 'empty token');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, fn (): TimeAccess => $provider->timeAccess($this->credential(token: "a\nb"), 'example'), 'header injection');
        self::assertCount(1, $this->requests, 'nothing refused was sent');
    }

    public function testTheTreeLevelByLevel(): void
    {
        $provider = $this->provider([
            'rest/api/3/project/search'  => 'project_search.json',
            'rest/api/3/project/10000'   => 'project_10000.json',
            'rest/agile/1.0/board'       => 'board_project_10000.json',
            'rest/api/3/project/10001'   => new MockResponse('{"id": "10001", "key": "OPS", "name": "Operations"}'),
            'rest/agile/1.0/board?10001' => new MockResponse('{}', ['http_code' => 404]),
            'rest/api/3/project/10002'   => new MockResponse('{"id": "10002", "name": "Locked"}'),
            'rest/agile/1.0/board?10002' => new MockResponse('{}', ['http_code' => 500]),
        ]);
        $credential = $this->credential();

        $top = $provider->listContainers($credential);
        self::assertSame([['w:example', 'example.atlassian.net', ContainerType::Workspace, false]], array_map(static fn (RemoteContainer $c): array => [$c->id, $c->name, $c->type, $c->selectable], $top->items));
        self::assertSame([], $this->requests, 'the top level costs nothing');

        $projects = $provider->listContainers($credential, 'w:example');
        self::assertSame([['p:10000', 'Development (DEV)', ContainerType::Folder, false, true], ['p:10001', 'Operations (OPS)', ContainerType::Folder, false, true]], array_map(static fn (RemoteContainer $c): array => [$c->id, $c->name, $c->type, $c->selectable, $c->hasChildren], $projects->items));
        self::assertNull($projects->nextCursor);
        self::assertSame(['0', '100', 'name'], [(string) $this->requests[0]['query']['startAt'], (string) $this->requests[0]['query']['maxResults'], $this->requests[0]['query']['orderBy']]);

        $level = $provider->listContainers($credential, 'p:10000');
        self::assertSame([['10000', 'Development (DEV)', true], ['board-42', 'DEV board', true]], array_map(static fn (RemoteContainer $c): array => [$c->id, $c->name, $c->selectable], $level->items));
        self::assertSame('10000', $this->requests[count($this->requests) - 1]['query']['projectKeyOrId']);
        self::assertCount(1, $provider->listContainers($credential, 'p:10001')->items, 'no Jira Software: no boards');
        $this->assertRefused(ProviderErrorCode::ServerError, static fn (): ContainerPage => $provider->listContainers($credential, 'p:10002'), 'other errors fail');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, 'p:404'), 'a missing project');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, 'w:other'), 'another site');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, 'x:1'), 'unknown level');
        foreach ($this->requests as $request) {
            self::assertStringStartsWith(self::SITE . '/rest/', $request['url']);
        }
    }

    public function testProjectsArePagedWithinALevel(): void
    {
        $pages = static function (array $query): MockResponse {
            $start = (int) $query['startAt'];

            return new MockResponse((string) json_encode(['isLast' => false, 'values' => [['id' => (string) (20000 + $start), 'key' => 'K' . $start, 'name' => 'P']]]));
        };
        $provider = $this->provider(['rest/api/3/project/search' => $pages]);
        $page     = $provider->listContainers($this->credential(), 'w:example', '7');
        self::assertCount(JiraTaskProvider::PROJECT_PAGES_PER_LEVEL, $page->items);
        self::assertSame('12', $page->nextCursor);
        self::assertSame('7', (string) $this->requests[0]['query']['startAt']);
    }

    public function testFindAProjectABoardOrAnAddress(): void
    {
        $provider = $this->provider([
            'rest/api/3/project/10000' => 'project_10000.json',
            'rest/api/3/project/DEV'   => 'project_10000.json',
            'rest/agile/1.0/board/42'  => 'board_42.json',
            'rest/agile/1.0/board/43'  => new MockResponse('{"id": 43, "location": {"displayName": "Elsewhere"}}'),
            'rest/agile/1.0/board/44'  => new MockResponse('{"id": 45}'),
            'rest/api/3/project/BAD'   => new MockResponse('{"id": "x"}'),
            'rest/api/3/project/FAIL'  => new MockResponse('{}', ['http_code' => 403]),
        ]);
        $credential = $this->credential();

        $project = $provider->findContainer($credential, '10000');
        self::assertSame(['10000', 'Development (DEV)', ContainerType::List, true, ['example.atlassian.net']], [$project?->id, $project?->name, $project?->type, $project?->selectable, $project?->path]);
        self::assertStringContainsString('\\<b\\>backlog', (string) $project?->description, 'the description is escaped');
        self::assertStringNotContainsString('](javascript:', (string) $project?->description);
        self::assertSame('10000', $provider->findContainer($credential, 'dev')?->id, 'a key, any case');
        self::assertSame('10000', $provider->findContainer($credential, 'https://example.atlassian.net/browse/DEV-12')?->id);
        $board = $provider->findContainer($credential, 'board-42');
        self::assertSame(['board-42', 'DEV board', ['Development']], [$board?->id, $board?->name, $board?->path]);
        self::assertSame(['board-43', 'board-43', ['Elsewhere']], [$provider->findContainer($credential, 'board-43')?->id, $provider->findContainer($credential, 'board-43')?->name, $provider->findContainer($credential, 'board-43')?->path]);
        self::assertSame('board-42', $provider->findContainer($credential, 'https://example.atlassian.net/jira/software/projects/DEV/boards/42')?->id);

        self::assertNull($provider->findContainer($credential, 'board-44'), 'another board answered');
        self::assertNull($provider->findContainer($credential, 'board-x'));
        self::assertNull($provider->findContainer($credential, 'board-404'));
        self::assertNull($provider->findContainer($credential, 'BAD'), 'an answer without a valid id');
        self::assertNull($provider->findContainer($credential, '404'));
        self::assertNull($provider->findContainer($credential, 'bad id!'));
        self::assertNull($provider->findContainer($credential, 'https://other.atlassian.net/browse/DEV'), "another site's address");
        self::assertNull($provider->findContainer($credential, 'https://example.atlassian.net/wiki'));
        $this->assertRefused(ProviderErrorCode::Forbidden, static fn (): ?\Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer => $provider->findContainer($credential, 'FAIL'), 'other errors are thrown');
    }

    public function testAddressesResolveWithoutACall(): void
    {
        $provider = $this->provider([]);
        $cases    = [
            'https://example.atlassian.net/browse/DEV'                                      => 'DEV',
            'https://example.atlassian.net/browse/dev-123/'                                 => 'DEV',
            ' https://example.atlassian.net/jira/software/c/projects/DEV/boards/42/backlog' => 'board-42',
            'https://example.atlassian.net/jira/software/projects/DEV/boards/7'             => 'board-7',
            'https://example.atlassian.net/jira/core/projects/ops/board'                    => 'OPS',
            'https://example.atlassian.net/jira/software/c/projects/DEV'                    => 'DEV',
            'https://example.atlassian.net/secure/RapidBoard.jspa?rapidView=9'              => 'board-9',
            'https://example.atlassian.net/secure/RapidBoard.jspa?rapidView=x'              => null,
            'https://example.atlassian.net/secure/RapidBoard.jspa'                          => null,
            'http://example.atlassian.net/browse/DEV'                                       => null,
            'https://example.atlassian.net:444/browse/DEV'                                  => null,
            'https://u:p@example.atlassian.net/browse/DEV'                                  => null,
            'https://example.atlassian.net.evil.test/browse/DEV'                            => null,
            'https://example.atlassian.net/browse/DEV/x'                                    => null,
            'not a url'                                                                     => null,
            'https:///browse/DEV'                                                           => null,
        ];
        foreach ($cases as $url => $expected) {
            self::assertSame($expected, $provider->resolveListFromUrl($url), $url);
        }
        self::assertSame([], $this->requests);
    }

    public function testTasksAreMappedSanitizedAndPaged(): void
    {
        $provider   = $this->provider(['rest/api/3/search/jql' => static fn (array $query): MockResponse => new MockResponse((string) file_get_contents(self::FIXTURES . (isset($query['nextPageToken']) ? 'search_jql_page1.json' : 'search_jql_page0.json')))]);
        $credential = $this->credential();
        $page       = $provider->fetchTasks($credential, '10000', new DateTimeImmutable('2026-11-02 08:00:00 UTC'), null);

        $query = $this->requests[0]['query'];
        self::assertSame('project = 10000 AND updated >= "2026/11/01 20:00" ORDER BY updated ASC, id ASC', $query['jql'], '12 hours earlier: JQL reads the user\'s time zone');
        self::assertSame('100', (string) $query['maxResults']);
        self::assertStringContainsString('summary,status,priority,duedate,labels,description,issuelinks', $query['fields']);
        self::assertArrayNotHasKey('nextPageToken', $query);
        self::assertSame(['CAEaAggD', false], [$page->nextCursor, $page->lastPage]);
        self::assertCount(2, $page->tasks);

        $design = $page->tasks[0];
        self::assertSame('10001', $design->externalId());
        self::assertSame(['Design the board', 'To Do', TaskPriority::High, true], [$design->task->title, $design->task->status, $design->task->priority, $design->task->hasPriority]);
        self::assertSame([RemoteStatusType::Open, 'To Do'], [$design->status?->type, $design->status?->name]);
        self::assertSame(['user2@example.test', ['user2@example.test'], []], [$design->task->assigneeEmail, $design->task->assigneeEmails, $design->task->assigneeNames]);
        self::assertSame('557058:00000000-0000-4000-8000-000000000002', $design->task->assigneeRefs[0]->providerUserId);
        self::assertSame('User 1', $design->task->creator?->name);
        self::assertSame(['2026-11-20', 60, ['ux', 'backend']], [$design->task->dueAt?->format('Y-m-d'), $design->task->estimatedMinutes, $design->task->tags]);
        self::assertSame(self::SITE . '/browse/DEV-1', $design->task->sourceUrl);
        self::assertSame('2026-11-01T09:00:00+00:00', $design->task->createdAt?->format(DATE_ATOM));
        self::assertSame('2026-11-02T09:30:00+00:00', $design->remoteUpdatedAt->format(DATE_ATOM), 'in UTC');
        self::assertSame([['10002', TaskDependencyType::Blocks], ['10003', TaskDependencyType::Related]], $design->task->dependsOn);
        self::assertSame(1800, $design->timeSpentSeconds);
        self::assertSame(['10000', 'Development'], [$design->listId, $design->listName]);
        self::assertSame(['DEV-1', ['Development'], '10001', 'example', null], [$design->details?->customId, $design->details?->path, $design->details?->taskTypeId, $design->details?->workspaceId, $design->details?->doneAt]);
        self::assertSame([false, true, true], [$design->watchersKnown, $design->checklistsKnown, $design->attachmentsKnown]);
        self::assertContains('description', $design->presentKeys);
        self::assertNotContains('resolutiondate', $design->presentKeys);
        self::assertCount(1, $design->attachments, 'an attachment without a valid id is left out');
        self::assertSame(['20001', 'spec.pdf', 1234, 'application/pdf', self::SITE . '/rest/api/3/attachment/content/20001'], [$design->attachments[0]->id, $design->attachments[0]->name, $design->attachments[0]->size, $design->attachments[0]->mime, $design->attachments[0]->url]);

        $description = (string) $design->task->description;
        self::assertStringContainsString('Build the **board** — see [spec](https://example.test/spec) and this', $description);
        self::assertDoesNotMatchRegularExpression('/(?<!\\\\)<script/', $description, 'raw HTML is escaped');
        self::assertStringNotContainsString('javascript:', $description, 'an unsafe link keeps its label only');
        self::assertStringContainsString("- first\n- second", $description);
        self::assertStringContainsString("```php\necho \"<b>\";\n```", $description, 'code keeps its text');
        self::assertStringContainsString('\\[shot.png\\]', $description, 'a Jira media file is named, not fetched');
        self::assertSame([], $design->inlineImageUrls);

        $api = $page->tasks[1];
        self::assertSame([TaskPriority::Urgent, RemoteStatusType::Custom, [['10001', TaskDependencyType::BlockedBy]]], [$api->task->priority, $api->status?->type, $api->task->dependsOn]);
        self::assertSame([null, [], ['User 3']], [$api->task->assigneeEmail, $api->task->assigneeEmails, $api->task->assigneeNames], 'no e-mail shown: the name');

        $last = $provider->fetchTasks($credential, '10000', null, 'CAEaAggD');
        self::assertSame('CAEaAggD', $this->requests[1]['query']['nextPageToken']);
        self::assertSame('project = 10000 ORDER BY updated ASC, id ASC', $this->requests[1]['query']['jql']);
        self::assertSame([null, true], [$last->nextCursor, $last->lastPage]);
        self::assertCount(1, $last->tasks, 'a row without a summary is left out');
        $subtask = $last->tasks[0];
        self::assertSame(['10002', RemoteStatusType::Done, TaskPriority::Normal, false, [], null], [$subtask->task->parentExternalId, $subtask->status?->type, $subtask->task->priority, $subtask->task->hasPriority, $subtask->task->tags, $subtask->task->dueAt]);
        self::assertSame('2026-11-03', $subtask->details?->doneAt?->format('Y-m-d'));

        $this->assertRefused(ProviderErrorCode::InvalidResponse, static fn (): RemoteTaskPage => $provider->fetchTasks($credential, '10000', null, 'bad token!'), 'a cursor that is not a token');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): RemoteTaskPage => $provider->fetchTasks($credential, 'DEV', null, null), 'a list id is a project id');
    }

    public function testABoardReadsItsFilter(): void
    {
        $provider = $this->provider([
            'rest/agile/1.0/board/42/configuration' => 'board_42_configuration.json',
            'rest/agile/1.0/board/43/configuration' => new MockResponse('{"filter": {}}'),
            'rest/api/3/search/jql'                 => new MockResponse('{"issues": [], "isLast": true}'),
        ], $logger = new RecordingLogger());
        $page = $provider->fetchTasks($this->credential(), 'board-42', null, null);
        self::assertSame('filter = 10100 ORDER BY updated ASC, id ASC', $this->requests[1]['query']['jql']);
        self::assertSame([[], null, true], [$page->tasks, $page->nextCursor, $page->lastPage]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): RemoteTaskPage => $provider->fetchTasks($this->credential(), 'board-43', null, null), 'no filter');
        self::assertSame('filter', $logger->records[0]['context']['field'] ?? null);
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): RemoteTaskPage => $provider->fetchTasks($this->credential(), 'board-x', null, null), 'a bad board id');
    }

    public function testPagingNeverLoops(): void
    {
        $provider = $this->provider(['rest/api/3/search/jql' => new MockResponse('{"issues": [], "nextPageToken": "same"}')]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): RemoteTaskPage => $provider->fetchTasks($this->credential(), '10000', null, 'same'), 'the same token again');
        $provider = $this->provider(['rest/api/3/search/jql' => new MockResponse('{"issues": [], "nextPageToken": 12}')]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): RemoteTaskPage => $provider->fetchTasks($this->credential(), '10000', null, null), 'a token that is not one');
        $provider = $this->provider(['rest/api/3/search/jql' => new MockResponse('{"issues": "x", "nextPageToken": ""}')], $logger = new RecordingLogger());
        self::assertTrue($provider->fetchTasks($this->credential(), '10000', null, null)->lastPage, 'an empty token ends');
        self::assertSame('issues', $logger->records[0]['context']['field'] ?? null);
        $provider = $this->provider(['rest/api/3/search/jql' => new MockResponse('{"issues": [7], "isLast": true}')], $items = new RecordingLogger());
        self::assertSame([], $provider->fetchTasks($this->credential(), '10000', null, null)->tasks, 'an item that is not an object');
        self::assertSame('issues[]', $items->records[0]['context']['field'] ?? null);
        self::assertSame(['provider' => 'jira'], ['provider' => $logger->records[0]['context']['provider'] ?? null]);
    }

    public function testExistingIdsScanEveryPageOrThrow(): void
    {
        $tokens   = ['', 'T1', 'T2'];
        $provider = $this->provider(['rest/api/3/search/jql' => static function (array $query) use ($tokens): MockResponse {
            $index = (int) array_search($query['nextPageToken'] ?? '', $tokens, true);

            return new MockResponse((string) json_encode(['issues' => [['id' => (string) (10 + $index)], ['id' => 'bad']], 'nextPageToken' => $tokens[$index + 1] ?? null, 'isLast' => $index === 2]));
        }]);
        self::assertSame(['10', '11', '12'], iterator_to_array($provider->existingTaskIds($this->credential(), '10000'), false));
        self::assertSame(['project = 10000 ORDER BY id ASC', 'id', '1000'], [$this->requests[0]['query']['jql'], $this->requests[0]['query']['fields'], (string) $this->requests[0]['query']['maxResults']]);

        $cycle    = ['A' => 'B', 'B' => 'A'];
        $provider = $this->provider(['rest/api/3/search/jql' => static fn (array $query): MockResponse => new MockResponse((string) json_encode(['issues' => [], 'nextPageToken' => $cycle[$query['nextPageToken'] ?? 'B']]))]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => iterator_to_array($provider->existingTaskIds($this->credential(), '10000')), 'a token that comes back');

        $count    = 0;
        $provider = $this->provider(['rest/api/3/search/jql' => static function () use (&$count): MockResponse {
            ++$count;

            return new MockResponse((string) json_encode(['issues' => [], 'nextPageToken' => 'P' . $count]));
        }]);
        $this->assertRefused(ProviderErrorCode::ResponseTooLarge, fn (): array => iterator_to_array($provider->existingTaskIds($this->credential(), '10000')), 'a paging that never ends');
        self::assertSame(JiraTaskProvider::MAX_ID_PAGES, $count);
    }

    /** Audit ZGV-L2: a 200 answer without `issues` never makes a scan look complete. */
    public function testScansRefuseAnAnswerWithoutIssues(): void
    {
        $provider = $this->provider(['rest/api/3/search/jql' => new MockResponse('{"errorMessages": []}'), 'rest/api/3/myself' => 'myself.json'], $logger = new RecordingLogger());
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => iterator_to_array($provider->existingTaskIds($this->credential(), '10000')), 'deletions scan');
        self::assertSame('issues', $logger->records[0]['context']['field'] ?? null);
        $query = new TimeEntryQuery('example', RemoteLocation::list('10000'), new DateTimeImmutable('@1790000000'), new DateTimeImmutable('@1790086400'));
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => [...$provider->fetchTimeEntries($this->credential(), $query)], 'time window');
    }

    public function testCommentsArePagedAndCapped(): void
    {
        $provider = $this->provider(['rest/api/3/issue/10001/comment' => 'issue_10001_comment.json']);
        $comments = [...$provider->fetchComments($this->credential(), '10001')];
        self::assertSame(['0', '100', 'created'], [(string) $this->requests[0]['query']['startAt'], (string) $this->requests[0]['query']['maxResults'], $this->requests[0]['query']['orderBy']]);
        self::assertCount(1, $this->requests, 'total reached');
        self::assertSame(['40001', '40002'], [$comments[0]->id, $comments[1]->id]);
        self::assertSame(['user1@example.test', 'User 1', '557058:00000000-0000-4000-8000-000000000001'], [$comments[0]->authorEmail, $comments[0]->authorName, $comments[0]->author?->providerUserId]);
        self::assertStringStartsWith('Looks good @User 2', $comments[0]->body);
        self::assertStringNotContainsString('](javascript:', $comments[0]->body, 'text that looks like a link stays text');
        self::assertSame(['2026-11-01T10:00:00+00:00', '2026-11-01T11:00:00+00:00'], [$comments[0]->createdAt->format(DATE_ATOM), $comments[0]->updatedAt?->format(DATE_ATOM)]);
        self::assertNull($comments[1]->authorEmail);

        $rows     = static fn (int $from, int $n): array => array_map(static fn (int $i): array => ['id' => (string) $i, 'body' => 'x'], $n > 0 ? range($from, $from + $n - 1) : []);
        $provider = $this->provider(['rest/api/3/issue/7/comment' => static fn (array $query): MockResponse => new MockResponse((string) json_encode(['total' => 1000, 'comments' => [...$rows((int) $query['startAt'] + 1, 100), ['id' => 'bad']]]))], maxComments: 150);
        self::assertCount(150, [...$provider->fetchComments($this->credential(), '7')]);
        self::assertSame(['0', '101'], [(string) $this->requests[0]['query']['startAt'], (string) $this->requests[1]['query']['startAt']]);
        self::assertCount(2, $this->requests);

        $provider = $this->provider(['rest/api/3/issue/8/comment' => new MockResponse('{"comments": [{"id": "1", "body": "plain"}]}')]);
        $comments = [...$provider->fetchComments($this->credential(), '8')];
        self::assertSame(['plain', '1970-01-01'], [$comments[0]->body, $comments[0]->createdAt->format('Y-m-d')], 'no total: one page; no date: the epoch');
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): iterable => $provider->fetchComments($this->credential(), 'DEV-1'), 'an issue is its numeric id');
    }

    public function testTheDetailAddsTheWatchers(): void
    {
        $issue    = (string) json_encode(['id' => '10001', 'key' => 'DEV-1', 'fields' => ['summary' => 'One', 'updated' => '2026-11-02T10:30:00.000+0000']]);
        $provider = $this->provider([
            'rest/api/3/issue/10001'          => new MockResponse($issue),
            'rest/api/3/issue/10001/watchers' => 'issue_10001_watchers.json',
            'rest/api/3/issue/10002'          => new MockResponse(str_replace('10001', '10002', $issue)),
            'rest/api/3/issue/10003'          => new MockResponse('{"id": "10003", "fields": {}}'),
        ]);
        $detail = $provider->fetchTaskDetail($this->credential(), '10001');
        self::assertSame([true, true], [$detail?->watchersKnown, $detail?->checklistsKnown]);
        self::assertSame(['User 1', 'User 2'], array_map(static fn (RemotePersonRef $p): string => $p->name, $detail->watchers ?? []));
        self::assertContains('watches', $detail?->presentKeys ?? []);
        self::assertSame('summary,status,priority,duedate,labels,description,issuelinks,timeoriginalestimate,timespent,assignee,reporter,creator,created,updated,parent,issuetype,attachment,resolutiondate,project', $this->requests[0]['query']['fields']);
        $gone = $provider->fetchTaskDetail($this->credential(), '10002');
        self::assertSame([false, []], [$gone?->watchersKnown, $gone?->watchers], 'no watchers answer: unknown');
        self::assertNull($provider->fetchTaskDetail($this->credential(), '10003'), 'no summary');
        self::assertNull($provider->fetchTaskDetail($this->credential(), '404'));
    }

    public function testPeoplePageUntilAnEmptyPage(): void
    {
        $provider = $this->provider(['rest/api/3/users/search' => static fn (array $query): MockResponse => new MockResponse((int) $query['startAt'] === 0 ? (string) file_get_contents(self::FIXTURES . 'users_search.json') : '[]')]);
        $page     = $provider->fetchPeople($this->credential(), 'example');
        self::assertSame([['557058:00000000-0000-4000-8000-000000000001', 'User 1', 'user1@example.test'], ['557058:00000000-0000-4000-8000-000000000002', 'User 2', null]], array_map(static fn (RemotePerson $p): array => [$p->providerUserId, $p->name, $p->email], $page->people), 'apps and invalid ids are left out');
        self::assertNull($page->people[0]->avatarUrl);
        self::assertSame('4', $page->nextCursor);
        $last = $provider->fetchPeople($this->credential(), 'example', '4');
        self::assertSame([[], null], [$last->people, $last->nextCursor]);
        self::assertSame('4', (string) $this->requests[1]['query']['startAt']);
        self::assertSame([], $provider->fetchPeople($this->credential(), 'other')->people, 'another site');
        self::assertNull($provider->fetchPeople($this->credential(), 'example', (string) (JiraTaskProvider::PEOPLE_PAGE_SIZE * JiraTaskProvider::MAX_PEOPLE_PAGES - 1))->nextCursor, 'the page cap');
    }

    public function testWorkspaceScope(): void
    {
        $provider = $this->provider([
            'rest/api/3/project/10000' => 'project_10000.json',
            'rest/agile/1.0/board/42'  => 'board_42.json',
        ]);
        $credential = $this->credential();
        self::assertSame('example', $provider->workspaceOf($credential, '10000'));
        self::assertSame('example', $provider->workspaceOf($credential, 'board-42'));
        self::assertNull($provider->workspaceOf($credential, '404'));
        self::assertNull($provider->workspaceOf($credential, 's:1'));
        self::assertNull($provider->workspaceOf($credential, 'p:1'));
        self::assertSame(['404'], $provider->foreignContainers($credential, 'example', ['10000', '404', 'board-42']));
        self::assertSame(['10000'], $provider->foreignContainers($credential, 'other', ['10000']));
    }

    public function testSourcesAndStatuses(): void
    {
        $provider = $this->provider([
            'rest/api/3/project/10000'          => 'project_10000.json',
            'rest/agile/1.0/board/42'           => 'board_42.json',
            'rest/agile/1.0/board/43'           => new MockResponse('{"id": 43, "name": "Loose"}'),
            'rest/api/3/project/10000/statuses' => 'project_10000_statuses.json',
            'rest/api/3/search/jql'             => new MockResponse('{"issues": [{"id": "5"}], "isLast": true}'),
        ]);
        $credential = $this->credential();
        $source     = $provider->findSource($credential, '10000');
        self::assertSame(['10000', 'Development (DEV)', 'example', ['example.atlassian.net'], 1], [$source?->location->id, $source?->name, $source?->workspaceId, $source?->path, $source?->listCount]);
        self::assertNull($provider->findSource($credential, 's:1'));
        self::assertNull($provider->findSource($credential, '404'));
        self::assertInstanceOf(RemoteSource::class, $source);

        $statuses = $provider->listStatuses($credential, $source);
        self::assertSame([['To Do', RemoteStatusType::Open, 0], ['In Progress', RemoteStatusType::Custom, 1], ['In Review', RemoteStatusType::Custom, 2], ['Done', RemoteStatusType::Done, 3]], array_map(static fn (RemoteStatus $s): array => [$s->name, $s->type, $s->position], $statuses));
        $board = $provider->findSource($credential, 'board-42');
        self::assertInstanceOf(RemoteSource::class, $board);
        self::assertCount(4, $provider->listStatuses($credential, $board), "a board: its project's statuses");
        self::assertSame([], $provider->listStatuses($credential, new RemoteSource(RemoteLocation::list('board-43'), 'Loose')), 'a board without a project');

        self::assertSame([], $provider->fetchSourceTasks($credential, $source, null, null)->tasks, 'no summary');
        self::assertSame(['5'], iterator_to_array($provider->existingSourceTaskIds($credential, $source), false));
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): RemoteTaskPage => $provider->fetchSourceTasks($credential, new RemoteSource(new RemoteLocation(RemoteLocationKind::Space, '1'), 'S'), null, null), 'no spaces in Jira');
    }

    public function testSearchTypesCoverageAndGaps(): void
    {
        $provider = $this->provider([
            'rest/api/3/project/search' => 'project_search.json',
            'rest/api/3/issuetype'      => 'issuetype.json',
        ]);
        $credential = $this->credential();
        self::assertSame(['10000'], array_map(static fn (RemoteContainer $c): string => $c->id, $provider->searchLists($credential, ' Devélopment ', 5)));
        self::assertSame(['Devélopment', '5'], [$this->requests[0]['query']['query'], (string) $this->requests[0]['query']['maxResults']]);
        self::assertCount(1, $provider->searchLists($credential, '', 1), 'the limit');
        self::assertSame(['10001' => 'Task', '10003' => 'Sub-task'], $provider->fetchTaskTypes($credential, 'example'));
        self::assertSame([], $provider->fetchTaskTypes($credential, 'other'));
        self::assertSame('imported', $provider->fieldCoverage()['description']);
        self::assertSame('not_supported', $provider->apiGaps()['custom_fields']);
    }

    public function testTimeEntriesOfAWindow(): void
    {
        $provider = $this->provider([
            'rest/api/3/myself'              => 'myself.json',
            'rest/api/3/search/jql'          => 'search_worklog.json',
            'rest/api/3/issue/10001/worklog' => 'issue_10001_worklog.json',
        ]);
        $credential = $this->credential();
        $from       = new DateTimeImmutable('2026-11-01 00:00:00 UTC');
        $to         = new DateTimeImmutable('2026-11-05 00:00:00 UTC');

        $everyone = [...$provider->fetchTimeEntries($credential, new TimeEntryQuery('example', RemoteLocation::list('10000'), $from, $to, ['557058:00000000-0000-4000-8000-000000000001', '557058:00000000-0000-4000-8000-000000000002', 'bad id!']))];
        self::assertSame('project = 10000 AND worklogDate >= "2026/10/31" AND worklogDate <= "2026/11/06" AND worklogAuthor in ("557058:00000000-0000-4000-8000-000000000001", "557058:00000000-0000-4000-8000-000000000002") ORDER BY id ASC', $this->requests[0]['query']['jql']);
        self::assertSame('worklog', $this->requests[0]['query']['fields']);
        self::assertSame([(string) ($from->getTimestamp() * 1000 - 1), (string) ($to->getTimestamp() * 1000)], [(string) $this->requests[1]['query']['startedAfter'], (string) $this->requests[1]['query']['startedBefore']], 'an issue with more worklogs than embedded');
        self::assertSame(['50001', '50002', '50010'], array_map(static fn (RemoteTimeEntry $e): string => $e->id, $everyone), 'User 3 is not asked for');
        $first = $everyone[0];
        self::assertSame(['10001', 3600, false, null, 'Pairing on the board'], [$first->taskId, $first->durationSeconds, $first->running, $first->billable, $first->description]);
        self::assertSame(['2026-11-02T09:00:00+00:00', '2026-11-02T10:00:00+00:00'], [$first->start->format(DATE_ATOM), $first->end?->format(DATE_ATOM)]);
        self::assertSame('10002', $everyone[2]->taskId);
        self::assertNull($everyone[1]->description);

        $this->requests = [];
        $mine           = [...$provider->fetchTimeEntries($credential, new TimeEntryQuery('example', RemoteLocation::list('10000'), $from, new DateTimeImmutable('2026-11-03 00:00:00 UTC')))];
        self::assertStringContainsString('worklogAuthor = currentUser()', $this->requests[1]['query']['jql']);
        self::assertSame(['50001'], array_map(static fn (RemoteTimeEntry $e): string => $e->id, $mine), 'the token user only, inside the window (exact)');
        self::assertSame([], [...$provider->fetchTimeEntries($credential, new TimeEntryQuery('example', new RemoteLocation(RemoteLocationKind::Space, '1'), $from, $to))]);
    }

    public function testTimeWindowsAreBounded(): void
    {
        $count    = 0;
        $provider = $this->provider([
            'rest/api/3/myself'     => new MockResponse('{"accountId": "bad id!"}'),
            'rest/api/3/search/jql' => static function () use (&$count): MockResponse {
                ++$count;

                return new MockResponse((string) json_encode(['issues' => [], 'nextPageToken' => 'P' . $count]));
            },
        ], $logger = new RecordingLogger());
        $query = new TimeEntryQuery('example', RemoteLocation::list('10000'), new DateTimeImmutable('@1790000000'), new DateTimeImmutable('@1790086400'));
        $this->assertRefused(ProviderErrorCode::ResponseTooLarge, fn (): array => [...$provider->fetchTimeEntries($this->credential(), $query)], 'too many issues');
        self::assertSame(JiraTaskProvider::MAX_WORKLOG_ISSUE_PAGES, $count);
        self::assertSame('accountId', $logger->records[0]['context']['field'] ?? null);
        self::assertNull($provider->timeAccess($this->credential(), 'example')->tokenUserId);

        $provider = $this->provider(['rest/api/3/issue/10001' => new MockResponse('{"id": "10001"}'), 'rest/api/3/issue/10001/worklog' => new MockResponse((string) json_encode(['total' => 999_999, 'worklogs' => [['id' => '1']]]))]);
        $this->assertRefused(ProviderErrorCode::ResponseTooLarge, fn (): ?iterable => $provider->fetchTaskTimeIntervals($this->credential(), '10001'), 'too many worklogs');
        self::assertCount(1 + JiraTaskProvider::MAX_WORKLOG_PAGES, $this->requests);
    }

    public function testTaskIntervals(): void
    {
        $provider = $this->provider([
            'rest/api/3/issue/10001'         => new MockResponse('{"id": "10001"}'),
            'rest/api/3/issue/10001/worklog' => 'issue_10001_worklog.json',
            'rest/api/3/issue/10002'         => new MockResponse('{"id": "10002"}'),
            'rest/api/3/issue/10002/worklog' => new MockResponse('{"worklogs": []}'),
        ]);
        $entries = [...((array) $provider->fetchTaskTimeIntervals($this->credential(), '10001'))];
        self::assertSame(['50001', '50002'], array_map(static fn (RemoteTimeEntry $e): string => $e->id, $entries), 'every author; a worklog without an author is left out');
        self::assertSame('id', $this->requests[0]['query']['fields']);
        self::assertSame([], [...((array) $provider->fetchTaskTimeIntervals($this->credential(), '10002'))]);
        self::assertNull($provider->fetchTaskTimeIntervals($this->credential(), '404'), 'the issue is gone');
    }

    public function testAttachmentAddressesAreResolvedOnTheSiteOnly(): void
    {
        $redirect = static fn (string $to): MockResponse => new MockResponse('', ['http_code' => 303, 'response_headers' => ['location' => $to]]);
        $provider = $this->provider([
            'rest/api/3/attachment/content/20001' => $redirect('https://api.media.atlassian.com/file/00000000-0000-4000-8000-0000000000aa/binary'),
            'rest/api/3/attachment/content/20002' => $redirect('https://evil.test/file'),
            'rest/api/3/attachment/content/20003' => new MockResponse('%PDF-1.4'),
            'rest/api/3/attachment/content/20004' => $redirect('http://api.media.atlassian.com/file'),
        ]);
        $credential = $this->credential();
        $file       = static fn (string $id, string $url = self::SITE . '/rest/api/3/attachment/content/'): RemoteAttachment => new RemoteAttachment($id, 'spec.pdf', 4, 'application/pdf', $url . $id);
        self::assertSame('https://api.media.atlassian.com/file/00000000-0000-4000-8000-0000000000aa/binary', $provider->resolveAttachmentUrl($credential, $file('20001')));
        self::assertSame(['true', 'Basic ' . base64_encode('user1@example.test:jira_test_token')], [$this->requests[0]['query']['redirect'], $this->requests[0]['headers']['authorization']]);
        self::assertNull($provider->resolveAttachmentUrl($credential, $file('20002')), 'a host outside the allowlist');
        self::assertNull($provider->resolveAttachmentUrl($credential, $file('20003')), 'no redirect');
        self::assertNull($provider->resolveAttachmentUrl($credential, $file('20004')), 'not https');
        self::assertCount(4, $this->requests);
        // Audit ZGV-L1: anything but a file of the site keeps its address (no call, no credential): another site's file,
        // an inline image of a description (`img:<sha1>`), a file with a bad id.
        self::assertSame('https://other.atlassian.net/rest/api/3/attachment/content/20001', $provider->resolveAttachmentUrl($credential, $file('20001', 'https://other.atlassian.net/rest/api/3/attachment/content/')));
        $image = new RemoteAttachment('img:' . sha1('https://example.test/i.png'), 'image', null, null, 'https://example.test/i.png');
        self::assertSame('https://example.test/i.png', $provider->resolveAttachmentUrl($credential, $image));
        self::assertSame(self::SITE . '/rest/api/3/attachment/content/x', $provider->resolveAttachmentUrl($credential, $file('x')));
        self::assertCount(4, $this->requests);
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ?string => $provider->resolveAttachmentUrl($credential, $file('20009')), 'a missing file');
    }

    /**
     * Since 3.18.0 (TB-JIRA-OAUTH): an `oauth` credential sends a Bearer token to Atlassian's API gateway of its cloud id
     * only; links, the workspace and the import scope still name the site; `basic` is unchanged.
     */
    public function testAnOAuthCredentialCallsTheGatewayOfItsCloudIdWithABearerToken(): void
    {
        $provider = $this->provider([
            'rest/api/3/myself'     => 'myself.json',
            'rest/api/3/search/jql' => static fn (array $query): MockResponse => new MockResponse((string) file_get_contents(self::FIXTURES . 'search_jql_page0.json')),
        ]);
        $oauth = $this->oauthCredential();

        self::assertSame($provider->importScope($this->credential()), $provider->importScope($oauth), 'the same site keeps its tasks when it moves to OAuth');
        self::assertSame('w:example', $provider->listContainers($oauth)->items[0]->id);
        self::assertSame([], $this->requests, 'the site level needs no call');

        $provider->timeAccess($oauth, 'example');
        self::assertSame('https://api.atlassian.com/ex/jira/' . self::CLOUD_ID . '/rest/api/3/myself', $this->requests[0]['url']);
        self::assertSame('Bearer jira_oauth_access', $this->requests[0]['headers']['authorization']);

        $page = $provider->fetchTasks($oauth, '10000', null, null);
        self::assertStringStartsWith('https://api.atlassian.com/ex/jira/' . self::CLOUD_ID . '/rest/api/3/search/jql?', $this->requests[1]['url']);
        self::assertSame(self::SITE . '/browse/DEV-1', $page->tasks[0]->task->sourceUrl, 'links name the site, never the gateway');
        foreach ($this->requests as $request) {
            self::assertStringStartsWith('https://api.atlassian.com/ex/jira/' . self::CLOUD_ID . '/', $request['url']);
        }

        // A cloud id is upper-case tolerant; a missing or malformed one, a token that cannot be sent and a foreign site
        // are refused before a request.
        $this->requests = [];
        self::assertSame(TimeAccessMode::Admin, $provider->timeAccess($this->oauthCredential(cloudId: strtoupper(self::CLOUD_ID)), 'example')->mode);
        self::assertSame('https://api.atlassian.com/ex/jira/' . self::CLOUD_ID . '/rest/api/3/myself', $this->requests[0]['url']);
        $this->requests = [];
        foreach (['', 'not-a-uuid', self::CLOUD_ID . '/../x', '../' . self::CLOUD_ID] as $cloudId) {
            $this->assertRefused(ProviderErrorCode::UnsupportedCredential, fn (): TimeAccess => $provider->timeAccess($this->oauthCredential(cloudId: $cloudId), 'example'), 'cloud id ' . $cloudId);
        }
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): TimeAccess => $provider->timeAccess(new ProviderCredential('t', 'c', [CredentialScheme::OPTION => 'oauth', 'site' => self::SITE, 'cloud_id' => 7]), 'example'), 'not a string');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, fn (): TimeAccess => $provider->timeAccess($this->oauthCredential(token: "a\nb"), 'example'), 'header injection');
        $this->assertRefused(ProviderErrorCode::UnsupportedCredential, fn (): TimeAccess => $provider->timeAccess($this->oauthCredential(token: ''), 'example'), 'empty token');
        $this->assertRefused(ProviderErrorCode::UnsafeUrl, fn (): TimeAccess => $provider->timeAccess($this->oauthCredential(site: 'https://evil.test'), 'example'), 'foreign site');
        self::assertSame([], $this->requests, 'nothing refused was sent');
    }

    public function testOAuthAttachmentsAreResolvedOnTheGateway(): void
    {
        $provider = $this->provider([
            'rest/api/3/attachment/content/20001' => new MockResponse('', ['http_code' => 303, 'response_headers' => ['location' => 'https://api.media.atlassian.com/file/00000000-0000-4000-8000-0000000000aa/binary']]),
        ]);
        $oauth   = $this->oauthCredential();
        $gateway = 'https://api.atlassian.com/ex/jira/' . self::CLOUD_ID . '/rest/api/3/attachment/content/';
        foreach ([self::SITE . '/rest/api/3/attachment/content/', $gateway] as $prefix) {
            $this->requests = [];
            self::assertSame('https://api.media.atlassian.com/file/00000000-0000-4000-8000-0000000000aa/binary', $provider->resolveAttachmentUrl($oauth, new RemoteAttachment('20001', 'spec.pdf', 4, 'application/pdf', $prefix . '20001')));
            self::assertSame($gateway . '20001?redirect=true', $this->requests[0]['url']);
            self::assertSame('Bearer jira_oauth_access', $this->requests[0]['headers']['authorization']);
        }
        // Another cloud id's file keeps its address: no call, no credential (and the gateway is not an attachment host).
        $this->requests = [];
        $foreign        = 'https://api.atlassian.com/ex/jira/66666666-7777-4888-9999-aaaaaaaaaaaa/rest/api/3/attachment/content/20001';
        self::assertSame($foreign, $provider->resolveAttachmentUrl($oauth, new RemoteAttachment('20001', 'spec.pdf', 4, 'application/pdf', $foreign)));
        self::assertSame([], $this->requests);
        // Basic keeps the 3.12 rule: a gateway address is not the site's file.
        self::assertSame($gateway . '20001', $provider->resolveAttachmentUrl($this->credential(), new RemoteAttachment('20001', 'spec.pdf', 4, 'application/pdf', $gateway . '20001')));
        self::assertSame([], $this->requests);
    }

    public function testRateLimitsPauseTheRun(): void
    {
        $provider = $this->provider(['rest/api/3/myself' => new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '120', 'x-ratelimit-limit' => '350']])]);
        try {
            $provider->timeAccess($this->credential(), 'example');
            self::fail('rate limited');
        } catch (RateLimitedException $exception) {
            self::assertSame(120, $exception->retryAfterSeconds);
            self::assertStringNotContainsString('jira_test_token', $exception->getMessage());
        }
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertRefused(ProviderErrorCode $code, callable $call, string $case): void
    {
        try {
            $call();
            self::fail('refused: ' . $case);
        } catch (ProviderException $exception) {
            self::assertSame($code, $exception->errorCode, $case);
        }
    }

    private function oauthCredential(string $site = self::SITE, string $cloudId = self::CLOUD_ID, string $token = 'jira_oauth_access'): ProviderCredential
    {
        return new ProviderCredential($token, 'conn-jira', [CredentialScheme::OPTION => CredentialScheme::OAuth->value, CredentialScheme::OPTION_SITE => $site, CredentialScheme::OPTION_CLOUD_ID => $cloudId]);
    }

    private function credential(string $site = self::SITE, string $email = 'user1@example.test', string $token = 'jira_test_token'): ProviderCredential
    {
        return new ProviderCredential($token, 'conn-jira', [CredentialScheme::OPTION => CredentialScheme::Basic->value, CredentialScheme::OPTION_SITE => $site, CredentialScheme::OPTION_EMAIL => $email]);
    }

    /**
     * @param array<string, Closure(array<string, mixed>): MockResponse|MockResponse|string> $routes path (or "path?<projectKeyOrId>") => answer
     */
    private function provider(array $routes, ?RecordingLogger $logger = null, int $maxComments = 500): JiraTaskProvider
    {
        $this->routes   = $routes;
        $this->requests = [];
        $client         = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $parts = parse_url($url);
            // Since 3.18.0: an OAuth credential's calls carry the gateway prefix; routes name the API path only.
            $path = (string) preg_replace('#^ex/jira/[0-9a-f-]{36}/#', '', substr((string) ($parts['path'] ?? ''), 1));
            parse_str((string) ($parts['query'] ?? ''), $query);
            $headers = [];
            foreach ($options['normalized_headers'] ?? [] as $name => $values) {
                $headers[$name] = substr((string) $values[0], strlen($name) + 2);
            }
            $this->requests[] = ['url' => $url, 'path' => $path, 'query' => $query, 'headers' => $headers];
            $route            = $this->routes[$path . '?' . ($query['projectKeyOrId'] ?? '')] ?? $this->routes[$path] ?? null;
            if ($route === null) {
                return new MockResponse('{"errorMessages": ["not found"]}', ['http_code' => 404]);
            }
            if ($route instanceof Closure) {
                return $route($query);
            }

            return $route instanceof MockResponse ? clone $route : new MockResponse((string) file_get_contents(self::FIXTURES . $route));
        });

        return new JiraTaskProvider(
            new ProviderHttpClient($client, new RecordingSleeper(), new MockClock()),
            maxComments: $maxComments,
            logger: $logger ?? new RecordingLogger(),
        );
    }
}
