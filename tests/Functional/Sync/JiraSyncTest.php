<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderRegistry;
use Nowo\TaskBoardBundle\Tests\Functional\App\FixtureHttpClient;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingAttachmentStorage;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Symfony\Component\HttpClient\Response\MockResponse;

use function base64_encode;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function parse_str;
use function parse_url;
use function preg_match;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Since 3.12.0 (Beacon spec 195 T012): `sync.providers.jira.enabled` — the connect dialog offers Jira with the host's
 * token page, and a run with the real adapter over the provisional fixtures (no network): issues, sub-tasks, statuses,
 * comments and an attachment downloaded from the media host without the credential.
 */
final class JiraSyncTest extends SyncFunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    private const FIXTURES = __DIR__ . '/../../Fixtures/Jira/';

    private const SITE = 'https://example.atlassian.net';

    private const MEDIA = 'https://api.media.atlassian.com/file/00000000-0000-4000-8000-0000000000aa/binary';

    /** @var list<array{url: string, authorization: string|null}> */
    private array $calls = [];

    protected static function syncConfig(): array
    {
        $config                                  = self::SYNC_CONFIG;
        $config['sync']['providers']['jira']     = ['enabled' => true];
        $config['sync']['max_comments_per_task'] = 50;

        return $config;
    }

    public function testTheConnectDialogOffersJiraWithTheHostTokenPage(): void
    {
        $board                           = $this->board();
        TestCredentialResolver::$choices = [];
        TestCredentialResolver::$formUrl = '/settings/connections/jira';
        $this->login($this->owner);

        $this->client->request('GET', self::BASE . $board->getId() . '/connection?provider=jira');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav[aria-label="Providers"] a[aria-current="page"]', 'Jira');
        self::assertSelectorExists('[data-testid="nowo-task-sync-no-connection"] a[href="/settings/connections/jira"]');
        $registry = self::getContainer()->get(TaskProviderRegistry::class);
        self::assertInstanceOf(TaskProviderRegistry::class, $registry);
        self::assertInstanceOf(JiraTaskProvider::class, $registry->get('jira'));
    }

    public function testARunWithTheJiraAdapter(): void
    {
        $board    = $this->board('Jira', ['To Do', 'In Progress', 'Done']);
        $provider = self::getContainer()->get(TaskProviderRegistry::class)->get('jira');
        self::assertInstanceOf(JiraTaskProvider::class, $provider);
        FixtureHttpClient::$responder = $this->jira(...);
        $credential                   = new ProviderCredential('jira_test_token', 'conn-1', [CredentialScheme::OPTION => 'basic', CredentialScheme::OPTION_SITE => self::SITE, CredentialScheme::OPTION_EMAIL => 'user1@example.test']);

        $report = $this->service()->run($this->em->find($board::class, $board->getId()) ?? $board, $provider, $credential, '10000', new SyncOptions(actor: $this->owner));
        $this->refreshOwner();
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->errors));
        self::assertSame(3, $report->created);
        self::assertSame([1, 0], [$report->files->copied, $report->files->refused]);
        self::assertSame(2, $this->em->getRepository(TaskComment::class)->count([]));
        self::assertCount(1, RecordingAttachmentStorage::$files);

        $this->em->clear();
        $design = $this->taskTitled('Design the board');
        self::assertSame('To Do', $design->getColumn()?->getName());
        self::assertStringNotContainsString('javascript:', (string) $design->getDescription());
        $tests = $this->taskTitled('Write the tests');
        self::assertSame('Build the API', $tests->getParent()?->getTitle(), 'a sub-task is a subtask');
        self::assertTrue($tests->isCompleted());
        self::assertSame('10000', $this->connectionOf($board)?->getContainerId());

        // The credential goes to the site only; the media host gets no credential.
        foreach ($this->calls as $call) {
            if (str_starts_with($call['url'], self::SITE . '/')) {
                self::assertSame('Basic ' . base64_encode('user1@example.test:jira_test_token'), $call['authorization'], $call['url']);
            } else {
                self::assertSame([self::MEDIA, null], [$call['url'], $call['authorization']]);
            }
        }

        // A refresh asks for what changed since the last run.
        $this->calls = [];
        $board       = $this->freshBoard($board);
        $again       = $this->service()->run($board, $provider, $credential, '10000', new SyncOptions(actor: $this->owner));
        self::assertSame(SyncStatus::Succeeded, $again->status);
        self::assertSame(0, $again->created);
        $jql = '';
        foreach ($this->calls as $call) {
            if (preg_match('#/rest/api/3/search/jql\?(.*)$#', $call['url'], $match) === 1) {
                parse_str($match[1], $query);
                $jql = is_string($query['jql'] ?? null) ? $query['jql'] : $jql;
                break;
            }
        }
        self::assertStringContainsString('project = 10000 AND updated >= "', $jql);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function jira(string $method, string $url, array $options): MockResponse
    {
        $authorization = null;
        foreach ($options['normalized_headers']['authorization'] ?? [] as $header) {
            $authorization = substr((string) $header, strlen('Authorization: '));
        }
        $this->calls[] = ['url' => $url, 'authorization' => $authorization];
        $parts         = parse_url($url);
        $path          = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (($parts['host'] ?? '') === 'api.media.atlassian.com') {
            return new MockResponse(FixtureHttpClient::PNG, ['response_headers' => ['content-type' => 'image/png']]);
        }

        return match (true) {
            $path === '/rest/api/3/project/10000'                        => $this->fixture('project_10000.json'),
            $path === '/rest/api/3/search/jql'                           => $this->fixture(isset($query['nextPageToken']) ? 'search_jql_page1.json' : 'search_jql_page0.json'),
            $path === '/rest/api/3/issue/10001/comment'                  => $this->fixture('issue_10001_comment.json'),
            preg_match('#^/rest/api/3/issue/\d+/comment$#', $path) === 1 => new MockResponse('{"total": 0, "comments": []}'),
            $path === '/rest/api/3/issue/10001/watchers'                 => $this->fixture('issue_10001_watchers.json'),
            preg_match('#^/rest/api/3/issue/(\d+)$#', $path, $id) === 1  => $this->issue($id[1]),
            $path === '/rest/api/3/attachment/content/20001'             => new MockResponse('', ['http_code' => 303, 'response_headers' => ['location' => self::MEDIA]]),
            $path === '/rest/api/3/users/search'                         => (int) ($query['startAt'] ?? 0) === 0 ? $this->fixture('users_search.json') : new MockResponse('[]'),
            default                                                      => new MockResponse('{"errorMessages": ["not found"]}', ['http_code' => 404]),
        };
    }

    /** One issue of the search fixtures (`GET issue/{id}`). */
    private function issue(string $id): MockResponse
    {
        foreach (['search_jql_page0.json', 'search_jql_page1.json'] as $file) {
            $page = json_decode((string) file_get_contents(self::FIXTURES . $file), true);
            foreach (is_array($page) && is_array($page['issues'] ?? null) ? $page['issues'] : [] as $issue) {
                if (is_array($issue) && ($issue['id'] ?? null) === $id) {
                    return new MockResponse((string) json_encode($issue));
                }
            }
        }

        return new MockResponse('{}', ['http_code' => 404]);
    }

    private function fixture(string $file): MockResponse
    {
        return new MockResponse((string) file_get_contents(self::FIXTURES . $file));
    }
}
