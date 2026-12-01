<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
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

use function array_map;
use function base64_encode;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function parse_str;
use function parse_url;
use function preg_match;
use function preg_replace;
use function sort;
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

    private const OTHER_SITE = 'https://other.atlassian.net';

    /** @var list<array{url: string, authorization: string|null}> */
    private array $calls = [];

    /** Since audit ZGV-M1: the request is for the second site, whose issues have the same ids and other summaries. */
    private bool $otherSite = false;

    protected static function syncConfig(): array
    {
        $config                                  = self::SYNC_CONFIG;
        $config['sync']['providers']['jira']     = ['enabled' => true];
        $config['sync']['max_comments_per_task'] = 50;
        // The shared per-token budget (cache.app, kept between runs) is ClickUp's concern here: these runs make many calls.
        $config['sync']['rate_limit'] = ['enabled' => false];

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
     * Audit ZGV-M1: two sites of one tenant with the same issue ids are two sets of tasks — each board gets its own, none
     * is skipped as "imported elsewhere", none is updated from the other site.
     */
    public function testTwoSitesWithTheSameIssueIdsStayApart(): void
    {
        $provider = $this->jiraProvider();
        $first    = $this->board('Site A', ['To Do', 'In Progress', 'Done']);
        $second   = $this->board('Site B', ['To Do', 'In Progress', 'Done']);

        $a = $this->service()->run($this->freshBoard($first), $provider, $this->credentialFor(self::SITE), '10000', new SyncOptions(actor: $this->owner));
        $this->refreshOwner();
        $b = $this->service()->run($this->freshBoard($second), $provider, $this->credentialFor(self::OTHER_SITE, 'conn-2'), '10000', new SyncOptions(actor: $this->owner));
        $this->refreshOwner();
        self::assertSame([SyncStatus::Succeeded, 3, SyncStatus::Succeeded, 3, 0], [$a->status, $a->created, $b->status, $b->created, $b->skips->elsewhere]);
        self::assertNotSame($this->connectionOf($first)?->getImportScope(), $this->connectionOf($second)?->getImportScope());

        $this->em->clear();
        self::assertSame(['Build the API', 'Design the board', 'Write the tests'], $this->titles($first));
        self::assertSame(['B Build the API', 'B Design the board', 'B Write the tests'], $this->titles($second));
    }

    /**
     * Audit ZGV-M1: a board unlinked from one site and linked to another never updates the first site's tasks with the
     * second site's issues of the same ids: the second site's issues are new tasks.
     */
    public function testARelinkToAnotherSiteNeverUpdatesTheFirstSitesTasks(): void
    {
        $provider = $this->jiraProvider();
        $board    = $this->board('Relinked', ['To Do', 'In Progress', 'Done']);
        self::assertSame(3, $this->service()->run($this->freshBoard($board), $provider, $this->credentialFor(self::SITE), '10000', new SyncOptions(actor: $this->owner))->created);
        $this->refreshOwner();
        $this->service()->unlink($this->freshBoard($board), $this->owner);
        $this->refreshOwner();

        $again = $this->service()->run($this->freshBoard($board), $provider, $this->credentialFor(self::OTHER_SITE, 'conn-2'), '10000', new SyncOptions(actor: $this->owner));
        self::assertSame([SyncStatus::Succeeded, 3, 0], [$again->status, $again->created, $again->updated]);
        $this->em->clear();
        self::assertSame(['B Build the API', 'B Design the board', 'B Write the tests', 'Build the API', 'Design the board', 'Write the tests'], $this->titles($board));

        // Back to the first site: its tasks are adopted again (same scope), nothing duplicated.
        $this->refreshOwner();
        $this->service()->unlink($this->freshBoard($board), $this->owner);
        $this->refreshOwner();
        $back = $this->service()->run($this->freshBoard($board), $provider, $this->credentialFor(self::SITE), '10000', new SyncOptions(actor: $this->owner));
        self::assertSame([SyncStatus::Succeeded, 0], [$back->status, $back->created]);
    }

    /**
     * Audit ZGW-L1: a connection whose site changed under the same reference is refused before any request (a new site
     * needs a new connection); a credential that is no longer valid is refused with its own code.
     */
    public function testASiteChangedUnderTheSameConnectionIsRefused(): void
    {
        $provider = $this->jiraProvider();
        $board    = $this->board('Moved', ['To Do', 'In Progress', 'Done']);
        self::assertSame(3, $this->service()->run($this->freshBoard($board), $provider, $this->credentialFor(self::SITE), '10000', new SyncOptions(actor: $this->owner))->created);
        $this->refreshOwner();

        $this->calls = [];
        $moved       = $this->service()->run($this->freshBoard($board), $provider, $this->credentialFor(self::OTHER_SITE), '10000', new SyncOptions(actor: $this->owner));
        self::assertSame([SyncStatus::Failed, 'foreign_workspace'], [$moved->status, $moved->errors[0]->code ?? null]);
        self::assertSame([], $this->calls, 'no request at all');
        $this->refreshOwner();
        $broken = $this->service()->run($this->freshBoard($board), $provider, $this->credentialFor('https://evil.test'), '10000', new SyncOptions(actor: $this->owner));
        self::assertSame([SyncStatus::Failed, 'unsafe_url'], [$broken->status, $broken->errors[0]->code ?? null]);
        self::assertSame([], $this->calls);
        $this->em->clear();
        self::assertSame(['Build the API', 'Design the board', 'Write the tests'], $this->titles($board), 'nothing archived or changed');
    }

    /**
     * @return list<string>
     */
    private function titles(TaskBoard $board): array
    {
        $titles = array_map(static fn (Task $task): string => $task->getTitle(), $this->tasksOf($board));
        sort($titles);

        return $titles;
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
        $this->calls[]   = ['url' => $url, 'authorization' => $authorization];
        $parts           = parse_url($url);
        $path            = (string) ($parts['path'] ?? '');
        $this->otherSite = ($parts['host'] ?? '') === 'other.atlassian.net';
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
                    return new MockResponse($this->onSite((string) json_encode($issue)));
                }
            }
        }

        return new MockResponse('{}', ['http_code' => 404]);
    }

    private function fixture(string $file): MockResponse
    {
        return new MockResponse($this->onSite((string) file_get_contents(self::FIXTURES . $file)));
    }

    /** The second site's answers: the same ids, summaries starting with "B ". */
    private function onSite(string $json): string
    {
        return $this->otherSite ? (string) preg_replace('/"summary":\s*"(?=[^"])/', '"summary": "B ', $json) : $json;
    }

    private function credentialFor(string $site, string $ref = 'conn-1'): ProviderCredential
    {
        return new ProviderCredential('jira_test_token', $ref, [CredentialScheme::OPTION => 'basic', CredentialScheme::OPTION_SITE => $site, CredentialScheme::OPTION_EMAIL => 'user1@example.test']);
    }

    private function jiraProvider(): JiraTaskProvider
    {
        $provider = self::getContainer()->get(TaskProviderRegistry::class)->get('jira');
        self::assertInstanceOf(JiraTaskProvider::class, $provider);
        FixtureHttpClient::$responder = $this->jira(...);

        return $provider;
    }
}
