<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Http\ProviderHttpClient;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerPage;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklist;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklistItem;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePerson;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteRole;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccessMode;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloTaskProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_map;
use function count;
use function explode;
use function file_get_contents;
use function hexdec;
use function json_encode;
use function parse_str;
use function parse_url;
use function range;
use function sprintf;
use function strlen;
use function substr;

/**
 * Since 3.19.0: the Trello adapter against the (provisional) fixtures of tests/Fixtures/Trello — the constant base
 * address, the credential only in the Authorization header (never in a query, an exception or a log), paths and queries,
 * mapping, paging bounds, attachment resolution.
 */
final class TrelloTaskProviderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../Fixtures/Trello/';

    private const KEY = 'placeholderkey0001';

    private const TOKEN = 'placeholder-token-0001';

    private const ORG = '5f1a2b3c0000000000000c01';

    private const BOARD = '5f1a2b3c0000000000000b01';

    private const LIST1 = '5f1a2b3c0000000000000a01';

    private const LIST2 = '5f1a2b3c0000000000000a02';

    private const CARD = '5f1a2b3c0000000000000d01';

    private const HEADER = 'OAuth oauth_consumer_key="' . self::KEY . '", oauth_token="' . self::TOKEN . '"';

    /** @var list<array{url: string, path: string, query: array<string, mixed>, headers: array<string, string>}> */
    private array $requests = [];

    /** @var array<string, Closure(array<string, mixed>): MockResponse|MockResponse|string> */
    private array $routes = [];

    public function testTheContractAndTheConstantBaseAddress(): void
    {
        $provider = $this->provider(['members/me' => new MockResponse('{"id": "' . self::ORG . '"}')]);
        self::assertSame(['trello', 'task_board.sync.provider.trello', 'trello'], [$provider->id(), $provider->labelKey(), $provider->importScope($this->credential())]);
        $capabilities = $provider->capabilities();
        self::assertTrue($capabilities->comments && $capabilities->attachments && $capabilities->people && $capabilities->checklists);
        self::assertFalse($capabilities->dependencies || $capabilities->customFields || $capabilities->subtasks || $capabilities->incremental || $capabilities->timeEntries || $capabilities->watchers);
        self::assertSame(['trello.com', 'api.trello.com', 'trello-attachments.s3.amazonaws.com', 'd2k1ftgv7pobq7.cloudfront.net'], $capabilities->attachmentHosts);

        $access = $provider->timeAccess($this->credential(), self::ORG);
        self::assertSame([TimeAccessMode::Member, self::ORG], [$access->mode, $access->tokenUserId]);
        self::assertSame(TrelloTaskProvider::BASE_URL . '/members/me', substr($this->requests[0]['url'], 0, strlen(TrelloTaskProvider::BASE_URL . '/members/me')));
        // The credential travels in the Authorization header only: no key or token in the address or the query.
        self::assertSame(self::HEADER, $this->requests[0]['headers']['authorization']);
        foreach ($this->requests as $request) {
            self::assertStringNotContainsString(self::KEY, $request['url']);
            self::assertStringNotContainsString(self::TOKEN, $request['url']);
            self::assertArrayNotHasKey('key', $request['query']);
            self::assertArrayNotHasKey('token', $request['query']);
        }
        self::assertNull($this->provider(['members/me' => new MockResponse('{"id": "x"}')])->timeAccess($this->credential(), self::ORG)->tokenUserId);

        foreach ([
            'a personal token'       => new ProviderCredential(self::TOKEN, 'c'),
            'oauth'                  => new ProviderCredential(self::TOKEN, 'c', [CredentialScheme::OPTION => 'oauth', CredentialScheme::OPTION_API_KEY => self::KEY]),
            'oauth with a Jira site' => new ProviderCredential(self::TOKEN, 'c', [CredentialScheme::OPTION => 'oauth', CredentialScheme::OPTION_API_KEY => self::KEY, 'site' => 'https://x.atlassian.net', CredentialScheme::OPTION_CLOUD_ID => '11111111-2222-3333-4444-555555555555']),
            'basic'                  => new ProviderCredential(self::TOKEN, 'c', [CredentialScheme::OPTION => 'basic', CredentialScheme::OPTION_API_KEY => self::KEY]),
            'unknown'                => new ProviderCredential(self::TOKEN, 'c', [CredentialScheme::OPTION => 'nope']),
            'no key'                 => new ProviderCredential(self::TOKEN, 'c', [CredentialScheme::OPTION => 'key_token']),
            'key not string'         => $this->credential(key: null),
            'short key'              => $this->credential(key: 'abc'),
            'key with quote'         => $this->credential(key: 'placeholderkey0001"placeholderkey0001'),
            'short token'            => $this->credential(token: 'abc'),
            'empty token'            => $this->credential(token: ''),
            'header injection'       => $this->credential(token: "placeholder-token-00\r\nX-Evil: 1"),
            'token with space'       => $this->credential(token: 'placeholder token 0001'),
        ] as $case => $credential) {
            $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): ContainerPage => $provider->listContainers($credential), $case);
            $this->assertRefused(ProviderErrorCode::UnsupportedCredential, static fn (): string => $provider->importScope($credential), $case);
        }
        self::assertCount(1, $this->requests, 'nothing refused was sent');
        // A key with surrounding blanks is trimmed.
        self::assertSame(self::HEADER, $this->headerOf($this->credential(key: '  ' . self::KEY . ' ')));
    }

    public function testTheTreeLevelByLevel(): void
    {
        $provider = $this->provider([
            'members/me/organizations'               => new MockResponse((string) json_encode([['id' => self::ORG, 'displayName' => 'Acme Team', 'name' => 'acme'], ['id' => '5f1a2b3c0000000000000c02', 'displayName' => '', 'name' => 'slug-only'], ['id' => '5f1a2b3c0000000000000c03'], ['id' => 'bad', 'displayName' => 'Bad'], 'not a row'])),
            'organizations/' . self::ORG . '/boards' => new MockResponse((string) json_encode([['id' => self::BOARD, 'name' => 'Roadmap'], ['id' => 'bad', 'name' => 'Bad']])),
            'boards/' . self::BOARD . '/lists'       => new MockResponse((string) json_encode([['id' => self::LIST2, 'name' => 'Doing', 'pos' => 20000], ['id' => self::LIST1, 'name' => 'To Do', 'pos' => 10000], ['id' => '5f1a2b3c0000000000000a03', 'name' => 'Last', 'pos' => null], ['id' => 'bad']])),
        ]);
        $credential = $this->credential();
        $shape      = static fn (RemoteContainer $c): array => [$c->id, $c->name, $c->type, $c->parentId, $c->selectable, $c->hasChildren];

        $top = $provider->listContainers($credential);
        self::assertSame([
            [self::ORG, 'Acme Team', ContainerType::Workspace, null, false, true],
            ['5f1a2b3c0000000000000c02', 'slug-only', ContainerType::Workspace, null, false, true],
            ['5f1a2b3c0000000000000c03', '5f1a2b3c0000000000000c03', ContainerType::Workspace, null, false, true],
        ], array_map($shape, $top->items));
        self::assertNull($top->nextCursor);

        $boards = $provider->listContainers($credential, self::ORG);
        self::assertSame([['f:' . self::BOARD, 'Roadmap', ContainerType::Folder, self::ORG, true, true]], array_map($shape, $boards->items));
        self::assertSame(['open', 'name'], [$this->requests[1]['query']['filter'], $this->requests[1]['query']['fields']]);

        $lists = $provider->listContainers($credential, 'f:' . self::BOARD);
        self::assertSame([
            [self::LIST1, 'To Do', ContainerType::List, 'f:' . self::BOARD, true, false],
            [self::LIST2, 'Doing', ContainerType::List, 'f:' . self::BOARD, true, false],
            ['5f1a2b3c0000000000000a03', 'Last', ContainerType::List, 'f:' . self::BOARD, true, false],
        ], array_map($shape, $lists->items), 'in Trello\'s order, a list without a position last');
        self::assertSame('open', $this->requests[2]['query']['filter']);

        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, 'f:bad'), 'a bad board');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, 'x:1'), 'unknown level');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, self::LIST1 . 'x'), 'not an id');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): ContainerPage => $provider->listContainers($credential, '5f1a2b3c0000000000000c09'), 'a workspace that is gone');
        foreach ($this->requests as $request) {
            self::assertStringStartsWith(TrelloTaskProvider::BASE_URL . '/', $request['url']);
        }
    }

    public function testEveryLevelIsBounded(): void
    {
        $many     = static fn (int $count): MockResponse => new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', $i), 'name' => 'n' . $i, 'pos' => $i], range(1, $count))));
        $provider = $this->provider(['members/me/organizations' => $many(600), 'organizations/' . self::ORG . '/boards' => $many(600), 'boards/' . self::BOARD . '/lists' => $many(600)]);
        self::assertCount(TrelloTaskProvider::MAX_CONTAINERS, $provider->listContainers($this->credential())->items);
        self::assertCount(TrelloTaskProvider::MAX_CONTAINERS, $provider->listContainers($this->credential(), self::ORG)->items);
        self::assertCount(TrelloTaskProvider::MAX_CONTAINERS, $provider->listContainers($this->credential(), 'f:' . self::BOARD)->items);
    }

    public function testFindAListABoardOrAnAddress(): void
    {
        $board    = static fn (array $extra = []): MockResponse => new MockResponse((string) json_encode($extra + ['id' => self::BOARD, 'name' => 'Roadmap', 'desc' => "Plans\n\n[x](javascript:alert(1))", 'closed' => false, 'idOrganization' => self::ORG, 'lists' => [['id' => self::LIST1], ['id' => self::LIST2]]]));
        $provider = $this->provider([
            'boards/' . self::BOARD          => $board(),
            'boards/AbCd1234'                => $board(),
            'boards/ClosedBd'                => $board(['closed' => true]),
            'boards/NoWorksp'                => $board(['idOrganization' => null, 'desc' => '', 'lists' => 'x']),
            'boards/NoName00'                => $board(['name' => '']),
            'boards/BadAnswr'                => new MockResponse('{"id": "x"}'),
            'boards/Forbidd1'                => new MockResponse('{}', ['http_code' => 403]),
            'organizations/' . self::ORG     => new MockResponse('{"displayName": "Acme Team"}'),
            'lists/' . self::LIST1           => new MockResponse((string) json_encode(['id' => self::LIST1, 'name' => 'To Do', 'closed' => false, 'idBoard' => self::BOARD, 'board' => ['name' => 'Roadmap']])),
            'lists/' . self::LIST2           => new MockResponse((string) json_encode(['id' => self::LIST2, 'name' => 'Doing', 'closed' => true, 'idBoard' => self::BOARD])),
            'lists/5f1a2b3c0000000000000a03' => new MockResponse((string) json_encode(['id' => '5f1a2b3c0000000000000a03', 'name' => 'Loose', 'idBoard' => self::BOARD, 'board' => 'x'])),
            'lists/5f1a2b3c0000000000000a04' => new MockResponse('{"id": "5f1a2b3c0000000000000a04", "name": "No board"}'),
        ]);
        $credential = $this->credential();

        $found = $provider->findContainer($credential, 'f:' . self::BOARD);
        self::assertSame(['f:' . self::BOARD, 'Roadmap', ContainerType::Folder, true, true, ['Acme Team']], [$found?->id, $found?->name, $found?->type, $found?->selectable, $found?->hasChildren, $found?->path]);
        self::assertStringContainsString('Plans', (string) $found?->description);
        self::assertStringNotContainsString('](javascript:', (string) $found?->description);
        self::assertSame(['name,desc,closed,idOrganization', 'open'], [$this->requests[0]['query']['fields'], $this->requests[0]['query']['lists']]);
        self::assertSame('f:' . self::BOARD, $provider->findContainer($credential, 'f:AbCd1234')?->id, 'a short link gives the real id');
        self::assertSame('f:' . self::BOARD, $provider->findContainer($credential, ' https://trello.com/b/AbCd1234/roadmap ')?->id);
        $loose = $provider->findContainer($credential, 'f:NoWorksp');
        self::assertSame([[], null], [$loose?->path, $loose?->description]);
        self::assertSame('f:' . self::BOARD, $provider->findContainer($credential, 'f:NoName00')?->id);

        $list = $provider->findContainer($credential, self::LIST1);
        self::assertSame([self::LIST1, 'To Do', ContainerType::List, 'f:' . self::BOARD, true, false, ['Roadmap']], [$list?->id, $list?->name, $list?->type, $list?->parentId, $list?->selectable, $list?->hasChildren, $list?->path]);
        self::assertSame([], $provider->findContainer($credential, '5f1a2b3c0000000000000a03')?->path);

        foreach (['f:ClosedBd', 'f:BadAnswr', 'f:nothere1', 'f:bad id', self::LIST2, '5f1a2b3c0000000000000a04', '5f1a2b3c0000000000000a09', 'bad id!', 'https://trello.com/c/AbCd1234', 'https://evil.test/b/AbCd1234', ''] as $id) {
            self::assertNull($provider->findContainer($credential, $id), $id);
        }
        $this->assertRefused(ProviderErrorCode::Forbidden, static fn (): ?RemoteContainer => $provider->findContainer($credential, 'f:Forbidd1'), 'other errors are thrown');
    }

    public function testAddressesResolveWithoutACall(): void
    {
        $provider = $this->provider([]);
        $cases    = [
            'https://trello.com/b/AbCd1234/roadmap'   => 'f:AbCd1234',
            ' https://www.trello.com/b/AbCd1234 '     => 'f:AbCd1234',
            'https://trello.com/b/AbCd1234/'          => 'f:AbCd1234',
            'https://TRELLO.com/b/AbCd1234/my-board'  => 'f:AbCd1234',
            'https://trello.com/c/AbCd1234/1-a-card'  => null,
            'https://trello.com/b/short'              => null,
            'https://trello.com/b/AbCd1234/x/y'       => null,
            'http://trello.com/b/AbCd1234'            => null,
            'https://trello.com:444/b/AbCd1234'       => null,
            'https://u:p@trello.com/b/AbCd1234'       => null,
            'https://trello.com.evil.test/b/AbCd1234' => null,
            'https://trello.com'                      => null,
            'not a url'                               => null,
            'https:///b/AbCd1234'                     => null,
        ];
        foreach ($cases as $url => $expected) {
            self::assertSame($expected, $provider->resolveListFromUrl($url), $url);
        }
        self::assertSame([], $this->requests);
    }

    public function testTasksAreMappedSanitizedAndStatusedByList(): void
    {
        $provider = $this->provider([
            'lists/' . self::LIST1 . '/cards' => 'cards_page.json',
            'lists/' . self::LIST1            => new MockResponse((string) json_encode(['id' => self::LIST1, 'name' => 'To Do', 'idBoard' => self::BOARD])),
        ]);
        $page = $provider->fetchTasks($this->credential(), self::LIST1, new DateTimeImmutable('2026-11-02 08:00:00 UTC'), null);

        $query = $this->requests[1]['query'];
        self::assertSame(self::LIST1, substr($this->requests[1]['path'], strlen('1/lists/'), 24));
        self::assertSame(['200', 'true', 'all', 'true'], [(string) $query['limit'], $query['attachments'], $query['checklists'], $query['members']]);
        self::assertArrayNotHasKey('before', $query);
        self::assertArrayNotHasKey('since', $query, 'Trello has no change filter on card lists: the whole list is read');
        self::assertSame([null, true], [$page->nextCursor, $page->lastPage], 'a short page is the last');
        self::assertCount(3, $page->tasks, 'the unnamed card and the row that is not a card are left out');

        $first = $page->tasks[0];
        self::assertInstanceOf(RemoteTask::class, $first);
        self::assertSame(self::CARD, $first->externalId());
        self::assertSame(['Design the board', 'To Do', 'https://trello.com/c/AbCd1234', '#12'], [$first->task->title, $first->task->status, $first->task->sourceUrl, $first->details?->customId]);
        self::assertFalse($first->task->hasPriority);
        self::assertSame(['bug', 'green'], $first->task->tags, 'an unnamed label is its colour; one without either is left out');
        self::assertStringContainsString('Plan **everything**.', (string) $first->task->description);
        self::assertStringNotContainsString('](javascript:', (string) $first->task->description);
        self::assertSame(['https://example.test/chart.png'], $first->inlineImageUrls);
        self::assertSame('2026-11-20T12:00:00+00:00', $first->task->dueAt?->format('c'));
        self::assertSame('2026-11-10T08:00:00+00:00', $first->task->startAt?->format('c'));
        self::assertSame('2026-11-02T09:15:00+00:00', $first->remoteUpdatedAt->format('c'));
        self::assertSame($this->created(self::CARD), $first->task->createdAt?->format('c'), 'from the first eight hex characters of the id');
        self::assertFalse($first->archived);
        self::assertSame(['Alex Example', 'second_user'], $first->task->assigneeNames);
        self::assertSame(['5f1a2b3c0000000000000e01', '5f1a2b3c0000000000000e02'], array_map(static fn (RemotePersonRef $ref): string => $ref->providerUserId, $first->task->assigneeRefs));
        self::assertNull($first->task->assigneeRefs[0]->email, 'Trello gives no e-mail');
        self::assertTrue($first->watchersKnown && $first->checklistsKnown && $first->attachmentsKnown);
        self::assertSame([], $first->watchers);
        self::assertSame([['id' => self::LIST1, 'name' => 'To Do']], $first->details?->locations);
        self::assertSame(['To Do'], $first->details?->path);
        self::assertTrue($first->details?->dueHasTime ?? false);
        self::assertEquals(new RemoteStatus('To Do', null, null, 0), $first->status);
        self::assertNotContains('id', $first->presentKeys);
        self::assertContains('labels', $first->presentKeys);

        // Only the card's own uploaded file is an attachment (a link, a forged host and a bad id are not).
        self::assertSame([['5f1a2b3c0000000000001001', 'chart.png', null, 'image/png']], array_map(static fn (RemoteAttachment $a): array => [$a->id, $a->name, $a->size, $a->mime], $first->attachments));
        self::assertSame('2026-11-01T10:00:00+00:00', $first->attachments[0]->updatedAt?->format('c'));

        // Checklists in `pos` order, items in `pos` order (a missing position last), the member named by the card's members.
        self::assertSame([['5f1a2b3c0000000000001101', 'Checklist', 0], ['5f1a2b3c0000000000001102', 'Second', 1]], array_map(static fn (RemoteChecklist $c): array => [$c->id, $c->name, $c->position], $first->checklists));
        $items = $first->checklists[0]->items;
        self::assertSame([['Write it', true, null], ['Ship it', false, '5f1a2b3c0000000000000e01'], ['No position', false, null]], array_map(static fn (RemoteChecklistItem $i): array => [$i->name, $i->resolved, $i->assignee?->providerUserId], $items), 'a bad id and an empty name are left out');
        self::assertSame([0, 1, 2], array_map(static fn (RemoteChecklistItem $i): int => $i->position, $items));

        $archived = $page->tasks[1];
        self::assertTrue($archived->archived);
        self::assertSame([null, null, null, 'Archived card'], [$archived->task->status, $archived->status, $archived->task->sourceUrl, $archived->task->title]);
        self::assertNull($archived->details?->customId);
        self::assertSame($this->created('5f1a2b3c0000000000000d02'), $archived->remoteUpdatedAt->format('c'), 'an out-of-range activity date falls back to the creation time');
        self::assertSame([], $archived->checklists);
        self::assertFalse($archived->checklistsKnown);
        self::assertFalse($archived->attachmentsKnown);
        self::assertNull($page->tasks[2]->status, 'a card of a list this source does not read has no status');
    }

    public function testABoardSourceReadsEveryListAndArchivedCards(): void
    {
        $cards    = static fn (array $query): MockResponse => new MockResponse((string) file_get_contents(self::FIXTURES . 'cards_page.json'));
        $provider = $this->provider([
            'boards/' . self::BOARD . '/cards/all'  => $cards,
            'boards/' . self::BOARD . '/cards/open' => $cards,
            'boards/' . self::BOARD . '/lists'      => new MockResponse((string) json_encode([['id' => self::LIST2, 'name' => 'Doing', 'pos' => 2], ['id' => self::LIST1, 'name' => 'To Do', 'pos' => 1]])),
        ]);
        $page = $provider->fetchTasks($this->credential(), 'f:' . self::BOARD, null, null);
        self::assertSame('all', $this->requests[0]['query']['filter'], 'the lists include archived ones (statuses of archived cards)');
        self::assertStringEndsWith('/cards/all', $this->requests[1]['path']);
        self::assertSame(['To Do', 'Doing'], [$page->tasks[0]->listName, $page->tasks[2]->listName]);
        self::assertSame([0, 1], [$page->tasks[0]->status?->position, $page->tasks[2]->status?->position]);

        $open = $this->provider([
            'boards/' . self::BOARD . '/cards/open' => $cards,
            'boards/' . self::BOARD . '/lists'      => new MockResponse('[]'),
        ], includeArchived: false);
        $open->fetchTasks($this->credential(), 'f:' . self::BOARD, null, null);
        self::assertStringEndsWith('/cards/open', $this->requests[1]['path']);
    }

    public function testCardPagingIsByTheSmallestIdAndBounded(): void
    {
        $page = static function (array $query): MockResponse {
            $rows = [];
            for ($i = 0; $i < TrelloTaskProvider::PAGE_SIZE; ++$i) {
                $rows[] = ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', 0xFFFFF - $i - (isset($query['before']) ? 1000 : 0)), 'name' => 'Card ' . $i, 'idList' => self::LIST1];
            }

            return new MockResponse((string) json_encode($rows));
        };
        $provider = $this->provider(['lists/' . self::LIST1 . '/cards' => $page, 'lists/' . self::LIST1 => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '"}')]);
        $first    = $provider->fetchTasks($this->credential(), self::LIST1, null, null);
        self::assertCount(TrelloTaskProvider::PAGE_SIZE, $first->tasks);
        self::assertSame(['5f1a2b3c4d5e6f7a8b' . sprintf('%06x', 0xFFFFF - 199), false], [$first->nextCursor, $first->lastPage]);
        $second = $provider->fetchTasks($this->credential(), self::LIST1, null, $first->nextCursor);
        self::assertSame($first->nextCursor, $this->requests[count($this->requests) - 1]['query']['before']);
        self::assertNotNull($second->nextCursor);
        // A page whose smallest id is the cursor itself does not advance: no next page (the sync reports it).
        $stuck  = $this->provider(['lists/' . self::LIST1 . '/cards' => static fn (): MockResponse => new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', 0xFFFFF - $i), 'name' => 'c', 'idList' => self::LIST1], range(0, 199)))), 'lists/' . self::LIST1 => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '"}')]);
        $cursor = '5f1a2b3c4d5e6f7a8b' . sprintf('%06x', 0xFFFFF - 199);
        $same   = $stuck->fetchTasks($this->credential(), self::LIST1, null, $cursor);
        self::assertSame([$cursor, false], [$same->nextCursor, $same->lastPage], 'Trello ignored `before`: the cursor is handed back so the sync reports paging_stopped');
        // Without any valid id on a full page there is no cursor either.
        $blank = $this->provider(['lists/' . self::LIST1 . '/cards' => new MockResponse((string) json_encode(array_fill(0, 200, ['id' => 'x', 'name' => 'c']))), 'lists/' . self::LIST1 => new MockResponse('{}', ['http_code' => 404])]);
        self::assertNull($blank->fetchTasks($this->credential(), self::LIST1, null, null)->nextCursor);

        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): mixed => $provider->fetchTasks($this->credential(), self::LIST1, null, 'not-a-cursor'), 'a stored cursor is checked');
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): mixed => $provider->fetchTasks($this->credential(), 'bad', null, null), 'a bad container id');
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): mixed => $provider->fetchTasks($this->credential(), 'f:bad', null, null), 'a bad board id');
    }

    /** Audit ZIE-3: ids are compared as strings; all-digit and `\d+e\d+` ids are numeric strings for `<`. */
    public function testIdsAreComparedAsStringsNotNumbers(): void
    {
        $small = '000000000000000000001e10';
        $other = '000000000000000000002e01';
        $ids   = static function (int $count) use ($small, $other): array {
            $ids = [$small, $other];
            for ($i = 0; count($ids) < $count; ++$i) {
                $ids[] = sprintf('ffffffff%016x', $i);
            }

            return $ids;
        };
        $calls    = [];
        $provider = $this->provider([
            'lists/' . self::LIST1 . '/cards'  => static fn (): MockResponse => new MockResponse((string) json_encode(array_map(static fn (string $id): array => ['id' => $id, 'name' => 'c', 'idList' => self::LIST1], $ids(TrelloTaskProvider::PAGE_SIZE)))),
            'lists/' . self::LIST1             => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '"}'),
            'cards/' . self::CARD . '/actions' => static function (array $query) use ($ids, &$calls): MockResponse {
                $calls[] = $query;

                return new MockResponse((string) json_encode(isset($query['before']) ? [] : array_map(static fn (string $id): array => ['id' => $id, 'type' => 'commentCard', 'date' => '2026-11-02T09:15:00.000Z', 'data' => ['text' => 'c']], $ids(TrelloTaskProvider::COMMENT_PAGE_SIZE))));
            },
        ]);
        self::assertSame($small, $provider->fetchTasks($this->credential(), self::LIST1, null, null)->nextCursor);
        [...$provider->fetchComments($this->credential(), self::CARD)];
        self::assertSame($small, $calls[1]['before']);

        $all = $this->provider(['lists/' . self::LIST1 . '/cards' => static fn (array $query): MockResponse => new MockResponse((string) json_encode(isset($query['before']) ? [] : array_map(static fn (string $id): array => ['id' => $id, 'name' => 'c'], $ids(TrelloTaskProvider::ID_PAGE_SIZE))))]);
        self::assertCount(TrelloTaskProvider::ID_PAGE_SIZE, [...$all->existingTaskIds($this->credential(), self::LIST1)]);
        self::assertSame($small, $this->requests[count($this->requests) - 1]['query']['before']);
    }

    public function testAnAnswerThatIsNoListIsRefusedAndLoggedByKeysOnly(): void
    {
        $logger   = new RecordingLogger();
        $provider = $this->provider([
            'lists/' . self::LIST1 . '/cards' => new MockResponse('{"message": "secret-looking value", "bad\\nkey": 1}'),
            'lists/' . self::LIST1            => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '"}'),
            'members/me/organizations'        => new MockResponse('["text", {"id": "' . self::ORG . '", "displayName": "Acme"}]'),
        ], $logger);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): mixed => $provider->fetchTasks($this->credential(), self::LIST1, null, null), 'an object where a list is due');
        self::assertCount(1, $provider->listContainers($this->credential())->items, 'a row that is not an object is skipped');
        $contexts = array_map(static fn (array $record): array => $record['context'], $logger->records);
        self::assertSame(['bundle' => 'nowo_task_board', 'provider' => 'trello', 'field' => 'cards', 'keys' => ['message', 'badkey']], $contexts[0]);
        self::assertSame('organizations[]', $contexts[1]['field']);
        self::assertStringNotContainsString('secret-looking', (string) json_encode($contexts));
    }

    public function testDeletionScanIsCompleteOrFails(): void
    {
        $provider = $this->provider(['lists/' . self::LIST1 . '/cards' => new MockResponse((string) json_encode([['id' => self::CARD, 'closed' => false], ['id' => 'bad'], 'x', ['id' => '5f1a2b3c0000000000000d02']]))]);
        self::assertSame([self::CARD, '5f1a2b3c0000000000000d02'], [...$provider->existingTaskIds($this->credential(), self::LIST1)]);
        self::assertSame(['closed', '1000'], [$this->requests[0]['query']['fields'], (string) $this->requests[0]['query']['limit']]);

        $board = $this->provider(['boards/' . self::BOARD . '/cards/open' => new MockResponse('[]')]);
        self::assertSame([], [...$board->existingTaskIds($this->credential(), 'f:' . self::BOARD)], 'an archived card is not "still there": open cards only');

        // Pages of 1 000 are followed by the smallest id; a page that brings nothing new would never end: refused.
        $calls = 0;
        $paged = $this->provider(['lists/' . self::LIST1 . '/cards' => static function (array $query) use (&$calls): MockResponse {
            ++$calls;
            $base = isset($query['before']) ? 5000 : 10000;

            return new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', $base - $i)], range(0, 999 - ($calls === 2 ? 500 : 0)))));
        }]);
        self::assertCount(1000 + 500, [...$paged->existingTaskIds($this->credential(), self::LIST1)]);
        self::assertSame(2, $calls);
        self::assertSame(sprintf('5f1a2b3c4d5e6f7a8b%06x', 10000 - 999), $this->requests[1]['query']['before']);

        $stuck = $this->provider(['lists/' . self::LIST1 . '/cards' => static fn (): MockResponse => new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', 10000 - $i)], range(0, 999))))]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, static fn (): array => [...$stuck->existingTaskIds(self::credentialStatic(), self::LIST1)], 'the same page again');
        $blank = $this->provider(['lists/' . self::LIST1 . '/cards' => new MockResponse((string) json_encode(array_fill(0, 1000, ['id' => 'x'])))]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => [...$blank->existingTaskIds($this->credential(), self::LIST1)], 'a full page without ids');
        $object = $this->provider(['lists/' . self::LIST1 . '/cards' => new MockResponse('{"message": "x"}')]);
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => [...$object->existingTaskIds($this->credential(), self::LIST1)], 'an answer that is no list');
        $endless = $this->provider(['lists/' . self::LIST1 . '/cards' => static function (array $query): MockResponse {
            static $page = 0;
            ++$page;

            return new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('%08x%016x', 0x5F000000, 0xFFFFFFFFFF - $page * 1000 - $i)], range(0, 999))));
        }]);
        $this->assertRefused(ProviderErrorCode::ResponseTooLarge, fn (): array => [...$endless->existingTaskIds($this->credential(), self::LIST1)], 'a scan that does not end');
        self::assertCount(TrelloTaskProvider::MAX_ID_PAGES, $this->requests);
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): array => [...$board->existingTaskIds($this->credential(), 'bad')], 'a bad container id');
    }

    public function testCommentsOldestFirstPagedByTheSmallestActionId(): void
    {
        $action   = static fn (string $id, string $date, string $text, string $type = 'commentCard', array $extra = []): array => ['id' => $id, 'type' => $type, 'date' => $date, 'data' => ['text' => $text] + $extra, 'memberCreator' => ['id' => '5f1a2b3c0000000000000e01', 'fullName' => 'Alex Example', 'username' => 'alex']];
        $calls    = [];
        $provider = $this->provider(['cards/' . self::CARD . '/actions' => static function (array $query) use ($action, &$calls): MockResponse {
            $calls[] = $query;
            if (!isset($query['before'])) {
                $rows = [];
                for ($i = 0; $i < TrelloTaskProvider::COMMENT_PAGE_SIZE; ++$i) {
                    $rows[] = $action(sprintf('5f1a2b3c4d5e6f7a8b%06x', 0xFFFFF - $i), '2026-11-02T09:15:00.000Z', 'Comment ' . $i);
                }

                return new MockResponse((string) json_encode($rows));
            }

            return new MockResponse((string) json_encode([
                $action('5f1a2b3c00000000b0000001', '2026-10-01T09:15:00.000Z', "Old [x](javascript:alert(1))\n![i](https://example.test/i.png)", 'commentCard', ['dateLastEdited' => '2026-10-02T09:15:00.000Z']),
                $action('5f1a2b3c00000000b0000002', '2026-10-02T09:15:00.000Z', 'Not a comment', 'updateCard'),
                ['id' => 'bad', 'data' => ['text' => 'x']],
                ['id' => '5f1a2b3c00000000b0000003', 'data' => 'x', 'date' => 'nonsense'],
                'not an action',
            ]));
        }]);

        $comments = [...$provider->fetchComments($this->credential(), self::CARD)];
        self::assertCount(2, $calls);
        self::assertSame(['commentCard', '100'], [$calls[0]['filter'], (string) $calls[0]['limit']]);
        self::assertSame(sprintf('5f1a2b3c4d5e6f7a8b%06x', 0xFFFFF - 99), $calls[1]['before']);
        self::assertCount(100 + 2, $comments);
        self::assertSame(['5f1a2b3c00000000b0000003', '5f1a2b3c00000000b0000001'], [$comments[0]->id, $comments[1]->id], 'oldest first');
        self::assertSame($this->created('5f1a2b3c00000000b0000003'), $comments[0]->createdAt->format('c'), 'no valid date: the id\'s time');
        self::assertSame('', $comments[0]->body);
        self::assertNull($comments[0]->author);
        self::assertInstanceOf(RemoteComment::class, $comments[1]);
        self::assertSame(['Alex Example', null, '2026-10-02T09:15:00+00:00'], [$comments[1]->authorName, $comments[1]->authorEmail, $comments[1]->updatedAt?->format('c')]);
        self::assertSame('5f1a2b3c0000000000000e01', $comments[1]->author?->providerUserId);
        self::assertStringNotContainsString('](javascript:', $comments[1]->body);
        self::assertSame(['https://example.test/i.png'], $comments[1]->inlineImageUrls);

        // The cap bounds the answer and the pages read.
        $capped = $this->provider(['cards/' . self::CARD . '/actions' => static fn (array $query): MockResponse => new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', 0xFFFFF - $i - (isset($query['before']) ? 100 : 0)), 'date' => '2026-11-02T09:15:00.000Z', 'data' => ['text' => 'c']], range(0, 99))))], maxComments: 150);
        self::assertCount(150, [...$capped->fetchComments($this->credential(), self::CARD)]);
        self::assertCount(2, $this->requests);
        // A page that does not advance (the same smallest id) ends the read.
        $stuck = $this->provider(['cards/' . self::CARD . '/actions' => static fn (): MockResponse => new MockResponse((string) json_encode(array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', 0xFFFFF - $i), 'date' => '2026-11-02T09:15:00.000Z', 'data' => ['text' => 'c']], range(0, 99))))]);
        self::assertCount(100, [...$stuck->fetchComments($this->credential(), self::CARD)]);
        self::assertCount(2, $this->requests);
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): array => [...$stuck->fetchComments($this->credential(), 'bad')], 'a bad card id');
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => [...$this->provider(['cards/' . self::CARD . '/actions' => new MockResponse('{"message": "x"}')])->fetchComments($this->credential(), self::CARD)], 'no list');
        self::assertSame([], [...$this->provider(['cards/' . self::CARD . '/actions' => new MockResponse('[]')])->fetchComments($this->credential(), self::CARD)]);
    }

    public function testPeopleWithTheirRole(): void
    {
        $provider = $this->provider(['organizations/' . self::ORG . '/memberships' => new MockResponse((string) json_encode([
            ['memberType' => 'admin', 'member' => ['id' => '5f1a2b3c0000000000000e01', 'fullName' => 'Alex Example', 'username' => 'alex']],
            ['memberType' => 'normal', 'member' => ['id' => '5f1a2b3c0000000000000e02', 'fullName' => '', 'username' => 'second']],
            ['memberType' => 'observer', 'member' => ['id' => '5f1a2b3c0000000000000e03', 'fullName' => 'Guest']],
            ['memberType' => 'other', 'member' => ['id' => '5f1a2b3c0000000000000e04', 'username' => 'plain']],
            ['memberType' => 'admin', 'member' => ['id' => '5f1a2b3c0000000000000e01', 'fullName' => 'Alex Example']],
            ['memberType' => 'normal', 'member' => 'x'],
        ]))]);
        $page = $provider->fetchPeople($this->credential(), self::ORG);
        self::assertSame([['5f1a2b3c0000000000000e01', 'Alex Example', RemoteRole::Admin], ['5f1a2b3c0000000000000e02', 'second', RemoteRole::Member], ['5f1a2b3c0000000000000e03', 'Guest', RemoteRole::Guest], ['5f1a2b3c0000000000000e04', 'plain', RemoteRole::Member]], array_map(static fn (RemotePerson $p): array => [$p->providerUserId, $p->name, $p->role], $page->people));
        self::assertNull($page->people[0]->email);
        self::assertNull($page->nextCursor);
        self::assertSame(['active', 'true'], [$this->requests[0]['query']['filter'], $this->requests[0]['query']['member']]);
        self::assertSame([], $provider->fetchPeople($this->credential(), self::ORG, '1')->people, 'one page only');
        self::assertCount(1, $this->requests);
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): mixed => $provider->fetchPeople($this->credential(), 'bad'), 'a bad workspace id');
    }

    public function testWorkspaceOfAndForeignContainers(): void
    {
        $board    = static fn (?string $org): MockResponse => new MockResponse((string) json_encode(['id' => self::BOARD, 'name' => 'Roadmap', 'idOrganization' => $org]));
        $provider = $this->provider([
            'boards/' . self::BOARD           => $board(self::ORG),
            'boards/5f1a2b3c0000000000000b02' => $board(null),
            'organizations/' . self::ORG      => new MockResponse('{"displayName": "Acme"}'),
            'lists/' . self::LIST1            => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '"}'),
            'lists/' . self::LIST2            => new MockResponse('{"id": "' . self::LIST2 . '", "name": "Doing", "idBoard": "5f1a2b3c0000000000000b02"}'),
        ]);
        $credential = $this->credential();
        self::assertSame(self::ORG, $provider->workspaceOf($credential, 'f:' . self::BOARD));
        self::assertSame(self::ORG, $provider->workspaceOf($credential, self::LIST1));
        self::assertNull($provider->workspaceOf($credential, self::LIST2), 'a board outside any workspace');
        self::assertNull($provider->workspaceOf($credential, 's:' . self::BOARD), 'a space is not a Trello thing');
        self::assertNull($provider->workspaceOf($credential, 'f:5f1a2b3c0000000000000bff'), 'a board that is gone');
        self::assertNull($provider->workspaceOf($credential, '5f1a2b3c0000000000000aff'), 'a list that is gone');
        self::assertNull($provider->workspaceOf($credential, 'f:AbCd1234'), 'a short link is not an id');
        self::assertNull($provider->workspaceOf($credential, 'bad id'));
        self::assertSame(['f:5f1a2b3c0000000000000bff', self::LIST2], $provider->foreignContainers($credential, self::ORG, ['f:' . self::BOARD, 'f:5f1a2b3c0000000000000bff', self::LIST1, self::LIST2]));
        self::assertSame(['f:' . self::BOARD], $provider->foreignContainers($credential, '5f1a2b3c0000000000000c09', ['f:' . self::BOARD]));
    }

    public function testSourcesAndStatuses(): void
    {
        $provider = $this->provider([
            'boards/' . self::BOARD                 => new MockResponse((string) json_encode(['id' => self::BOARD, 'name' => 'Roadmap', 'desc' => 'Plans', 'idOrganization' => self::ORG, 'lists' => [['id' => self::LIST1], ['id' => self::LIST2]]])),
            'boards/' . self::BOARD . '/lists'      => new MockResponse((string) json_encode([['id' => self::LIST2, 'name' => 'Doing', 'pos' => 2], ['id' => self::LIST1, 'name' => 'To Do', 'pos' => 1]])),
            'boards/' . self::BOARD . '/cards/open' => new MockResponse('[]'),
            'boards/' . self::BOARD . '/cards/all'  => new MockResponse((string) json_encode([['id' => self::CARD, 'name' => 'A', 'idList' => self::LIST1]])),
            'organizations/' . self::ORG            => new MockResponse('{"displayName": "Acme"}'),
            'lists/' . self::LIST1                  => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '", "board": {"name": "Roadmap"}}'),
            'lists/' . self::LIST1 . '/cards'       => new MockResponse('[]'),
        ]);
        $credential = $this->credential();

        $board = $provider->findSource($credential, 'f:' . self::BOARD);
        self::assertInstanceOf(RemoteSource::class, $board);
        self::assertSame([RemoteLocationKind::Folder, self::BOARD, 'Roadmap', self::ORG, ['Acme'], 2, 'Plans'], [$board->location->kind, $board->location->id, $board->name, $board->workspaceId, $board->path, $board->listCount, $board->description]);
        self::assertSame(ContainerType::Folder, $board->container()->type);
        $list = $provider->findSource($credential, self::LIST1);
        self::assertSame([RemoteLocationKind::List, self::LIST1, 'To Do', ['Roadmap'], 1], [$list?->location->kind, $list?->location->id, $list?->name, $list?->path, $list?->listCount]);
        self::assertNull($provider->findSource($credential, 's:' . self::BOARD));
        self::assertNull($provider->findSource($credential, 'f:5f1a2b3c0000000000000bff'));
        self::assertNull($provider->findSource($credential, '5f1a2b3c0000000000000aff'));
        self::assertNull($provider->findSource($credential, 'bad id'));

        self::assertSame([[0, 'To Do'], [1, 'Doing']], array_map(static fn (RemoteStatus $s): array => [$s->position, $s->name], $provider->listStatuses($credential, $board)));
        self::assertSame(['To Do'], array_map(static fn (RemoteStatus $s): string => $s->name, $provider->listStatuses($credential, $list ?? $board)));
        $gone = new RemoteSource(RemoteLocation::list('5f1a2b3c0000000000000aff'), 'Gone');
        self::assertSame([], $provider->listStatuses($credential, $gone));

        $page = $provider->fetchSourceTasks($credential, $board, null, null);
        self::assertCount(1, $page->tasks);
        self::assertSame('To Do', $page->tasks[0]->listName);
        self::assertSame([], [...$provider->existingSourceTaskIds($credential, $board)]);
        self::assertSame([], [...$provider->existingSourceTaskIds($credential, $list ?? $board)]);
        $space = new RemoteSource(new RemoteLocation(RemoteLocationKind::Space, 'x'), 'Space');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): mixed => $provider->fetchSourceTasks($credential, $space, null, null), 'a space');
        $this->assertRefused(ProviderErrorCode::NotFound, static fn (): mixed => [...$provider->existingSourceTaskIds($credential, $space)], 'a space');
    }

    public function testSearchBoards(): void
    {
        $provider = $this->provider(['search' => new MockResponse((string) json_encode(['boards' => [
            ['id' => self::BOARD, 'name' => 'Road map', 'closed' => false],
            ['id' => '5f1a2b3c0000000000000b02', 'name' => 'Roadmap archived', 'closed' => true],
            ['id' => '5f1a2b3c0000000000000b03', 'name' => 'Planning'],
            ['id' => '5f1a2b3c0000000000000b04', 'name' => 'Ráodmap Ñ'],
            ['id' => 'bad', 'name' => 'Roadmap bad'],
        ]]))]);
        $found = $provider->searchLists($this->credential(), 'road');
        self::assertSame([['f:' . self::BOARD, 'Road map', ContainerType::Folder]], array_map(static fn (RemoteContainer $c): array => [$c->id, $c->name, $c->type], $found));
        self::assertSame(['road', 'boards', '20', 'true'], [$this->requests[0]['query']['query'], $this->requests[0]['query']['modelTypes'], (string) $this->requests[0]['query']['boards_limit'], $this->requests[0]['query']['partial']]);
        self::assertCount(1, $provider->searchLists($this->credential(), 'planning', 99));
        self::assertSame('50', (string) $this->requests[1]['query']['boards_limit']);
        self::assertCount(1, $provider->searchLists($this->credential(), 'raodmap n', 5), 'case and accents are ignored');
        self::assertCount(2, $provider->searchLists($this->credential(), '', 2), 'an empty query lists the first boards');
        $this->assertRefused(ProviderErrorCode::InvalidResponse, fn (): array => $this->provider(['search' => new MockResponse('{"cards": []}')])->searchLists($this->credential(), 'x'), 'no boards');
    }

    public function testTheCardDetail(): void
    {
        $provider = $this->provider([
            'cards/' . self::CARD            => 'card.json',
            'cards/5f1a2b3c0000000000000d05' => new MockResponse('{"id": "5f1a2b3c0000000000000d05", "name": "Loose"}'),
            'cards/5f1a2b3c0000000000000d06' => new MockResponse('{"id": "5f1a2b3c0000000000000d06", "name": "Gone list", "idList": "5f1a2b3c0000000000000aff"}'),
            'cards/5f1a2b3c0000000000000d07' => new MockResponse('{"id": "x"}'),
            'cards/5f1a2b3c0000000000000d08' => new MockResponse('{}', ['http_code' => 500]),
            'lists/' . self::LIST1           => new MockResponse('{"id": "' . self::LIST1 . '", "name": "To Do", "idBoard": "' . self::BOARD . '"}'),
        ]);
        $detail = $provider->fetchTaskDetail($this->credential(), self::CARD);
        self::assertSame(['Design the board', 'To Do'], [$detail?->task->title, $detail?->listName]);
        self::assertTrue($detail?->checklistsKnown ?? false);
        self::assertSame('name,desc,due,dueComplete,start,closed,idList,idBoard,idMembers,idShort,shortLink,labels,dateLastActivity', $this->requests[0]['query']['fields']);
        self::assertNull($provider->fetchTaskDetail($this->credential(), '5f1a2b3c0000000000000dff'), 'the card is gone');
        self::assertNull($provider->fetchTaskDetail($this->credential(), '5f1a2b3c0000000000000d07'), 'an answer without a card');
        self::assertNull($provider->fetchTaskDetail($this->credential(), '5f1a2b3c0000000000000d05')?->status);
        self::assertNull($provider->fetchTaskDetail($this->credential(), '5f1a2b3c0000000000000d06')?->status, 'its list is not readable');
        $this->assertRefused(ProviderErrorCode::ServerError, fn (): mixed => $provider->fetchTaskDetail($this->credential(), '5f1a2b3c0000000000000d08'), 'other errors are thrown');
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): mixed => $provider->fetchTaskDetail($this->credential(), 'bad'), 'a bad id');
    }

    public function testAttachmentAddressesAreResolvedFromTheCardsOwnDownloadPath(): void
    {
        $redirect = static fn (string $to): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => $to]]);
        $provider = $this->provider([
            'cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001001/download/spec.pdf'   => $redirect('https://trello-attachments.s3.amazonaws.com/signed/spec.pdf'),
            'cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001002/download/evil.pdf'   => $redirect('https://evil.test/file'),
            'cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001003/download/direct.pdf' => new MockResponse('%PDF-1.4'),
            'cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001004/download/http.pdf'   => $redirect('http://trello-attachments.s3.amazonaws.com/file'),
        ]);
        $credential = $this->credential();
        $file       = static fn (string $id, string $name, string $host = 'trello.com'): RemoteAttachment => new RemoteAttachment($id, $name, 4, 'application/pdf', sprintf('https://%s/1/cards/%s/attachments/%s/download/%s', $host, self::CARD, $id, $name));
        self::assertSame('https://trello-attachments.s3.amazonaws.com/signed/spec.pdf', $provider->resolveAttachmentUrl($credential, $file('5f1a2b3c0000000000001001', 'spec.pdf')));
        self::assertSame(TrelloTaskProvider::BASE_URL . '/cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001001/download/spec.pdf', substr($this->requests[0]['url'], 0, strlen(TrelloTaskProvider::BASE_URL . '/cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001001/download/spec.pdf')));
        self::assertSame(self::HEADER, $this->requests[0]['headers']['authorization']);
        self::assertSame('https://trello-attachments.s3.amazonaws.com/signed/spec.pdf', $provider->resolveAttachmentUrl($credential, $file('5f1a2b3c0000000000001001', 'spec.pdf', 'api.trello.com')));
        self::assertNull($provider->resolveAttachmentUrl($credential, $file('5f1a2b3c0000000000001002', 'evil.pdf')), 'a host outside the allowlist');
        self::assertNull($provider->resolveAttachmentUrl($credential, $file('5f1a2b3c0000000000001003', 'direct.pdf')), 'no redirect');
        self::assertNull($provider->resolveAttachmentUrl($credential, $file('5f1a2b3c0000000000001004', 'http.pdf')), 'not https');
        self::assertCount(5, $this->requests);
        // Anything but the card's own download path keeps its address: no call, no credential.
        foreach ([
            new RemoteAttachment('img:abc', 'image', null, null, 'https://example.test/i.png'),
            $file('5f1a2b3c0000000000001001', 'spec.pdf', 'evil.test'),
            new RemoteAttachment('5f1a2b3c0000000000001009', 'x', null, null, 'https://trello.com/1/cards/' . self::CARD . '/attachments/5f1a2b3c0000000000001001/download/spec.pdf'),
            $file('5f1a2b3c0000000000001001', '..'),
            $file('5f1a2b3c0000000000001001', '.'),
        ] as $other) {
            self::assertSame($other->url, $provider->resolveAttachmentUrl($credential, $other));
        }
        self::assertCount(5, $this->requests, 'no call for another address');
        $this->assertRefused(ProviderErrorCode::NotFound, fn (): ?string => $this->provider([])->resolveAttachmentUrl($credential, $file('5f1a2b3c0000000000001001', 'spec.pdf')), 'a missing file');
    }

    public function testRateLimitsAndErrorsNeverCarryTheCredential(): void
    {
        $provider = $this->provider(['members/me' => new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '120']])]);
        try {
            $provider->timeAccess($this->credential(), self::ORG);
            self::fail('rate limited');
        } catch (RateLimitedException $exception) {
            self::assertSame(120, $exception->retryAfterSeconds);
            self::assertStringNotContainsString(self::TOKEN, $exception->getMessage());
            self::assertStringNotContainsString(self::KEY, $exception->getMessage());
        }
        foreach ([401 => ProviderErrorCode::AuthFailed, 403 => ProviderErrorCode::Forbidden, 404 => ProviderErrorCode::NotFound] as $status => $code) {
            $failing = $this->provider(['members/me' => new MockResponse('invalid token ' . self::TOKEN, ['http_code' => $status])]);
            try {
                $failing->timeAccess($this->credential(), self::ORG);
                self::fail((string) $status);
            } catch (ProviderException $exception) {
                self::assertSame($code, $exception->errorCode);
                self::assertStringNotContainsString(self::TOKEN, $exception->getMessage());
                self::assertNull($exception->getPrevious());
                self::assertStringNotContainsString(self::TOKEN, (string) $exception);
            }
        }
    }

    public function testTheCompletenessReportAndTheGaps(): void
    {
        $provider = $this->provider([]);
        self::assertSame('imported', $provider->fieldCoverage()['labels']);
        self::assertSame('not_supported', $provider->fieldCoverage()['dueComplete']);
        self::assertSame('not_supported', $provider->apiGaps()['custom_fields']);
        self::assertSame('not_exposed', $provider->apiGaps()['watchers']);
        foreach ($provider->apiGaps() as $reason) {
            self::assertContains($reason, ['not_exposed', 'not_supported']);
        }
        // Every card field the adapter asks for is accounted for in the completeness report.
        foreach (explode(',', 'name,desc,due,start,closed,idList,idBoard,idMembers,idShort,shortLink,labels,dateLastActivity') as $field) {
            self::assertArrayHasKey($field, $provider->fieldCoverage());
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

    private function created(string $id): string
    {
        return (new DateTimeImmutable('@' . hexdec(substr($id, 0, 8))))->format('c');
    }

    private function headerOf(ProviderCredential $credential): string
    {
        $this->provider(['members/me' => new MockResponse('{}')])->timeAccess($credential, self::ORG);

        return $this->requests[0]['headers']['authorization'];
    }

    private static function credentialStatic(): ProviderCredential
    {
        return new ProviderCredential(self::TOKEN, 'conn-trello', [CredentialScheme::OPTION => CredentialScheme::KeyToken->value, CredentialScheme::OPTION_API_KEY => self::KEY]);
    }

    private function credential(?string $key = self::KEY, string $token = self::TOKEN): ProviderCredential
    {
        return new ProviderCredential($token, 'conn-trello', [CredentialScheme::OPTION => CredentialScheme::KeyToken->value] + ($key === null ? [CredentialScheme::OPTION_API_KEY => 7] : [CredentialScheme::OPTION_API_KEY => $key]));
    }

    /**
     * @param array<string, Closure(array<string, mixed>): MockResponse|MockResponse|string> $routes path below `1/` => answer
     */
    private function provider(array $routes, ?RecordingLogger $logger = null, int $maxComments = 500, bool $includeArchived = true): TrelloTaskProvider
    {
        $this->routes   = $routes;
        $this->requests = [];
        $client         = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('GET', $method);
            $parts = parse_url($url);
            $path  = substr((string) ($parts['path'] ?? ''), 1);
            parse_str((string) ($parts['query'] ?? ''), $query);
            $headers = [];
            foreach ($options['normalized_headers'] ?? [] as $name => $values) {
                $headers[$name] = substr((string) $values[0], strlen($name) + 2);
            }
            $this->requests[] = ['url' => $url, 'path' => $path, 'query' => $query, 'headers' => $headers];
            $route            = $this->routes[substr($path, 2)] ?? null;
            if ($route === null) {
                return new MockResponse('{"message": "not found"}', ['http_code' => 404]);
            }
            if ($route instanceof Closure) {
                return $route($query);
            }

            return $route instanceof MockResponse ? clone $route : new MockResponse((string) file_get_contents(self::FIXTURES . $route));
        });

        return new TrelloTaskProvider(
            new ProviderHttpClient($client, new RecordingSleeper(), new MockClock()),
            maxComments: $maxComments,
            includeArchived: $includeArchived,
            logger: $logger ?? new RecordingLogger(),
        );
    }
}
