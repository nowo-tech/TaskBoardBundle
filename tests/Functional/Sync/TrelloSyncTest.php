<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderRegistry;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloTaskProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\FixtureHttpClient;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingAttachmentStorage;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_filter;
use function array_map;
use function file_get_contents;
use function in_array;
use function json_encode;
use function parse_url;
use function preg_match;
use function sort;
use function str_ends_with;
use function strlen;
use function substr;

use const PHP_URL_HOST;

/**
 * Since 3.19.0 (Beacon spec 195 T012): `sync.providers.trello.enabled` — the connect dialog offers Trello with the host's
 * token page, and a run with the real adapter over the provisional fixtures (no network): cards, statuses by list,
 * checklists as sub-tasks, members, comments and an attachment downloaded from Trello's storage without the credential.
 */
final class TrelloSyncTest extends SyncFunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    private const FIXTURES = __DIR__ . '/../../Fixtures/Trello/';

    private const KEY = '0123456789abcdef0123456789abcdef';

    private const TOKEN = 'trello_test_token_0123456789abcdef';

    private const LIST1 = '5f1a2b3c4d5e6f7a8b9c0a01';

    private const LIST2 = '5f1a2b3c4d5e6f7a8b9c0a02';

    private const BOARD = '5f1a2b3c4d5e6f7a8b9c0b01';

    private const CARD = '5f1a2b3c4d5e6f7a8b9c0d01';

    private const STORAGE = 'https://trello-attachments.s3.amazonaws.com/signed/chart.png';

    /** @var list<array{url: string, authorization: string|null}> */
    private array $calls = [];

    protected static function syncConfig(): array
    {
        $config                                  = self::SYNC_CONFIG;
        $config['sync']['providers']['trello']   = ['enabled' => true];
        $config['sync']['max_comments_per_task'] = 50;
        // The shared per-token budget (cache.app, kept between runs) is ClickUp's concern here.
        $config['sync']['rate_limit'] = ['enabled' => false];

        return $config;
    }

    public function testTheConnectDialogOffersTrelloWithTheHostTokenPage(): void
    {
        $board                           = $this->board();
        TestCredentialResolver::$choices = [];
        TestCredentialResolver::$formUrl = '/settings/connections/trello';
        $this->login($this->owner);

        $this->client->request('GET', self::BASE . $board->getId() . '/connection?provider=trello');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav[aria-label="Providers"] a[aria-current="page"]', 'Trello');
        self::assertSelectorExists('[data-testid="nowo-task-sync-no-connection"] a[href="/settings/connections/trello"]');
        self::assertInstanceOf(TrelloTaskProvider::class, self::getContainer()->get(TaskProviderRegistry::class)->get('trello'));
    }

    public function testARunOnAListWithTheTrelloAdapter(): void
    {
        $board    = $this->board('Trello', ['To Do', 'Doing', 'Done']);
        $provider = $this->trelloProvider();

        $report = $this->service()->run($this->freshBoard($board), $provider, $this->credential(), self::LIST1, new SyncOptions(actor: $this->owner));
        $this->refreshOwner();
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->errors));
        self::assertSame(3, $report->created, 'the unnamed card is left out');
        // The card's upload is copied; the description's external image (example.test) is not on the allow-list: refused.
        self::assertSame([1, 1], [$report->files->copied, $report->files->refused]);
        self::assertSame(2, $this->em->getRepository(TaskComment::class)->count([]));
        self::assertCount(1, RecordingAttachmentStorage::$files);

        $this->em->clear();
        $design = $this->taskTitled('Design the board');
        self::assertSame('To Do', $design->getColumn()?->getName(), 'the list is the column');
        self::assertStringNotContainsString('](javascript:', (string) $design->getDescription());
        self::assertSame('trello', $this->connectionOf($board)?->getImportScope());
        self::assertSame(self::LIST1, $this->connectionOf($board)?->getContainerId());
        // Checklist items are sub-tasks of the card.
        self::assertSame('Design the board', $this->taskTitled('Write it')->getParent()?->getTitle());
        self::assertTrue($this->taskTitled('Write it')->isCompleted());
        self::assertFalse($this->taskTitled('Ship it')->isCompleted());

        // The key and the token go to api.trello.com in the Authorization header only: never in an address, never to the
        // storage host, whose download carries no credential.
        $header = 'OAuth oauth_consumer_key="' . self::KEY . '", oauth_token="' . self::TOKEN . '"';
        foreach ($this->calls as $call) {
            self::assertStringNotContainsString(self::KEY, $call['url']);
            self::assertStringNotContainsString(self::TOKEN, $call['url']);
            if (str_ends_with((string) parse_url($call['url'], PHP_URL_HOST), 'api.trello.com')) {
                self::assertSame($header, $call['authorization'], $call['url']);
            } else {
                self::assertSame([self::STORAGE, null], [$call['url'], $call['authorization']]);
            }
        }

        // A second run reads the list again and changes nothing.
        $this->calls = [];
        $again       = $this->service()->run($this->freshBoard($board), $provider, $this->credential(), self::LIST1, new SyncOptions(actor: $this->owner));
        self::assertSame([SyncStatus::Succeeded, 0], [$again->status, $again->created]);
    }

    public function testARunOnABoardFollowsEveryListOfIt(): void
    {
        $board    = $this->board('Whole board', ['To Do', 'Doing', 'Done']);
        $provider = $this->trelloProvider();

        $report = $this->service()->run($this->freshBoard($board), $provider, $this->credential(), 'f:' . self::BOARD, new SyncOptions(actor: $this->owner));
        $this->refreshOwner();
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->errors));
        self::assertSame(['Archived card', 'Design the board', 'Second list card'], $this->titles($board));
        $this->em->clear();
        self::assertSame('Doing', $this->taskTitled('Second list card')->getColumn()?->getName());
        self::assertSame('f:' . self::BOARD, $this->connectionOf($board)?->getContainerId());
    }

    public function testAnInvalidCredentialIsRefusedBeforeAnyRequest(): void
    {
        $board    = $this->board('Refused', ['To Do']);
        $provider = $this->trelloProvider();
        $broken   = new ProviderCredential(self::TOKEN, 'conn-1', [CredentialScheme::OPTION => 'key_token']);
        try {
            $this->service()->run($this->freshBoard($board), $provider, $broken, self::LIST1, new SyncOptions(actor: $this->owner));
            self::fail('refused when linking');
        } catch (ProviderException $exception) {
            self::assertSame(ProviderErrorCode::UnsupportedCredential, $exception->errorCode);
        }
        self::assertSame([], $this->calls);
    }

    /**
     * @return list<string>
     */
    private function titles(TaskBoard $board): array
    {
        $titles = array_map(static fn (Task $task): string => $task->getTitle(), array_filter($this->tasksOf($board), static fn (Task $task): bool => $task->getParent() === null));
        sort($titles);

        return $titles;
    }

    private function credential(): ProviderCredential
    {
        return new ProviderCredential(self::TOKEN, 'conn-1', [CredentialScheme::OPTION => 'key_token', CredentialScheme::OPTION_API_KEY => self::KEY]);
    }

    private function trelloProvider(): TrelloTaskProvider
    {
        $provider = self::getContainer()->get(TaskProviderRegistry::class)->get('trello');
        self::assertInstanceOf(TrelloTaskProvider::class, $provider);
        FixtureHttpClient::$responder = $this->trello(...);

        return $provider;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function trello(string $method, string $url, array $options): MockResponse
    {
        $authorization = null;
        foreach ($options['normalized_headers']['authorization'] ?? [] as $header) {
            $authorization = substr((string) $header, strlen('Authorization: '));
        }
        $this->calls[] = ['url' => $url, 'authorization' => $authorization];
        $parts         = parse_url($url);
        $path          = (string) ($parts['path'] ?? '');
        if (($parts['host'] ?? '') === 'trello-attachments.s3.amazonaws.com') {
            return new MockResponse(FixtureHttpClient::PNG, ['response_headers' => ['content-type' => 'image/png']]);
        }
        $cards = static fn (): MockResponse => new MockResponse((string) file_get_contents(self::FIXTURES . 'cards_page.json'));

        return match (true) {
            $path === '/1/lists/' . self::LIST1                  => new MockResponse((string) json_encode(['id' => self::LIST1, 'name' => 'To Do', 'idBoard' => self::BOARD, 'board' => ['name' => 'Roadmap']])),
            $path === '/1/lists/' . self::LIST1 . '/cards'       => $cards(),
            $path === '/1/boards/' . self::BOARD                 => new MockResponse((string) json_encode(['id' => self::BOARD, 'name' => 'Roadmap', 'closed' => false, 'lists' => [['id' => self::LIST1], ['id' => self::LIST2]]])),
            $path === '/1/boards/' . self::BOARD . '/lists'      => new MockResponse((string) json_encode([['id' => self::LIST1, 'name' => 'To Do', 'pos' => 1], ['id' => self::LIST2, 'name' => 'Doing', 'pos' => 2]])),
            $path === '/1/boards/' . self::BOARD . '/cards/all'  => $cards(),
            $path === '/1/boards/' . self::BOARD . '/cards/open' => $cards(),
            $path === '/1/cards/' . self::CARD . '/actions'      => new MockResponse((string) json_encode([
                ['id' => '5f1a2b3c4d5e6f7a8b9c2001', 'type' => 'commentCard', 'date' => '2026-11-02T09:15:00.000Z', 'data' => ['text' => 'First'], 'memberCreator' => ['id' => '5f1a2b3c4d5e6f7a8b9c0e01', 'fullName' => 'Alex Example']],
                ['id' => '5f1a2b3c4d5e6f7a8b9c2002', 'type' => 'commentCard', 'date' => '2026-11-03T09:15:00.000Z', 'data' => ['text' => 'Second'], 'memberCreator' => ['id' => '5f1a2b3c4d5e6f7a8b9c0e01', 'fullName' => 'Alex Example']],
            ])),
            in_array($path, ['/1/members/me/organizations'], true)                                          => new MockResponse('[]'),
            preg_match('#^/1/cards/[a-f0-9]{24}/actions$#', $path) === 1                                    => new MockResponse('[]'),
            $path === '/1/cards/' . self::CARD . '/attachments/5f1a2b3c4d5e6f7a8b9c1001/download/chart.png' => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => self::STORAGE]]),
            default                                                                                         => new MockResponse('{"message": "not found"}', ['http_code' => 404]),
        };
    }
}
