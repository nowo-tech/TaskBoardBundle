<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use PHPUnit\Framework\TestCase;

use function basename;
use function file_get_contents;
use function glob;
use function implode;
use function preg_match_all;

/**
 * Since 3.12.0: the Jira fixtures (recorded or provisional) never hold a token, a real site, e-mail, person name, avatar
 * or signed address, and only use the fixture hosts.
 */
final class ScrubbedJiraFixturesTest extends TestCase
{
    private const DIR = __DIR__ . '/../../Fixtures/Jira/';

    private const HOSTS = ['example.atlassian.net', 'api.media.atlassian.com', 'example.test'];

    /** The fixed labels of the fixtures that are not people. */
    private const LABELS = ['No id', 'Broken', 'App user'];

    public function testTheFixturesAreScrubbed(): void
    {
        $files = [...(glob(self::DIR . '*.json') ?: []), ...(glob(self::DIR . '*.headers') ?: [])];
        foreach (['myself.json', 'search_jql_page0.json', 'search_jql_page1.json', 'issue_10001_comment.json', 'users_search.json', 'issue_10001_worklog.json', 'search_worklog.json', 'rate_limited_429.headers'] as $required) {
            self::assertContains(self::DIR . $required, $files, $required . ' is covered');
        }
        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('/ATATT[A-Za-z0-9_=-]{8,}/', $text, basename($file) . ': an Atlassian API token');
            self::assertDoesNotMatchRegularExpression('/(Basic|Bearer)\s+[A-Za-z0-9+\/=]{8,}/i', $text, basename($file) . ': a credential');
            preg_match_all('/[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+)/', $text, $emails);
            foreach ($emails[1] as $domain) {
                self::assertSame('example.test', $domain, basename($file) . ': a real e-mail domain');
            }
            preg_match_all('#https?://([^/\s"?]+)[^\s"]*#', $text, $urls);
            foreach ($urls[1] as $index => $host) {
                self::assertContains($host, self::HOSTS, basename($file) . ': an unexpected host');
                self::assertStringNotContainsString('?', $urls[0][$index], basename($file) . ': a query string (signature?)');
            }
            self::assertDoesNotMatchRegularExpression('/"avatarUrls"\s*:/', $text, basename($file) . ': an avatar');
            preg_match_all('/"displayName"\s*:\s*"([^"]*)"/', $text, $names);
            foreach ($names[1] as $name) {
                self::assertMatchesRegularExpression('/^(User \d+|' . implode('|', self::LABELS) . '|.+ \([A-Z]+\))$/', $name, basename($file) . ': a person name');
            }
            preg_match_all('/"accountId"\s*:\s*"([^"]*)"/', $text, $accounts);
            foreach ($accounts[1] as $account) {
                self::assertMatchesRegularExpression('/^(557058:00000000-0000-4000-8000-0000000000[0-9a-f]{2}|bad id!)$/', $account, basename($file) . ': a fake account id');
            }
        }
    }
}
