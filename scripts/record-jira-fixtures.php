#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Since 3.12.0: records the Jira Cloud fixtures of tests/Fixtures/Jira from a throwaway site, redacted.
 *
 *   JIRA_RECORD_SITE=https://<name>.atlassian.net JIRA_RECORD_EMAIL=… JIRA_RECORD_TOKEN=… JIRA_RECORD_PROJECT=<KEY> \
 *     php scripts/record-jira-fixtures.php        # or: make record-jira-fixtures
 *
 * The site, e-mail and token are read from the environment only (never from argv, never from a file of the repository)
 * and are never written or printed. Before anything is written, the site becomes https://example.atlassian.net, every
 * account id a fake one, every person name "User <n>", every e-mail user<n>@example.test; avatars and query strings
 * (signatures) are dropped. At most 40 requests, GET only, no redirect followed. Only the file names are printed.
 */

use Symfony\Component\HttpClient\HttpClient;

require dirname(__DIR__) . '/vendor/autoload.php';

const OUT    = __DIR__ . '/../tests/Fixtures/Jira/';
const BUDGET = 40;

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/token|atatt|basic|@/i', $argument) === 1) {
        fwrite(\STDERR, "Refused: pass the credential in JIRA_RECORD_* variables, never as an argument.\n");
        exit(2);
    }
}
$site    = strtolower(rtrim((string) getenv('JIRA_RECORD_SITE'), '/'));
$email   = (string) getenv('JIRA_RECORD_EMAIL');
$token   = (string) getenv('JIRA_RECORD_TOKEN');
$project = strtoupper((string) getenv('JIRA_RECORD_PROJECT'));
if (preg_match('/^https:\/\/[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.atlassian\.net$/D', $site) !== 1 || $email === '' || $token === '' || preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D', $project) !== 1) {
    fwrite(\STDERR, "Set JIRA_RECORD_SITE (https://<name>.atlassian.net), JIRA_RECORD_EMAIL, JIRA_RECORD_TOKEN and JIRA_RECORD_PROJECT (a key) of a throwaway site.\n");
    exit(2);
}

$client   = HttpClient::create(['timeout' => 10, 'max_duration' => 30, 'max_redirects' => 0]);
$requests = 0;
$get      = static function (string $path, array $query = []) use ($client, $site, $email, $token, &$requests): array {
    if (++$requests > BUDGET) {
        throw new RuntimeException('Request budget exhausted.');
    }
    $response = $client->request('GET', $site . '/' . $path, ['query' => $query, 'headers' => ['Authorization' => 'Basic ' . base64_encode($email . ':' . $token), 'Accept' => 'application/json']]);
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException(sprintf('GET %s answered %d.', preg_replace('/\d{3,}/', '<id>', $path), $response->getStatusCode()));
    }

    return $response->toArray();
};

/** Stable placeholders: the n-th distinct value of a kind gets n. */
$seen  = [];
$alias = static function (string $kind, string $value) use (&$seen): int {
    $seen[$kind] ??= [];

    return $seen[$kind][$value] ??= count($seen[$kind]) + 1;
};
$host   = (string) parse_url($site, \PHP_URL_HOST);
$redact = static function (mixed $value, string $key = '') use (&$redact, $alias, $host, $email, $token): mixed {
    if (is_array($value)) {
        $out = [];
        foreach ($value as $k => $v) {
            if (in_array($k, ['avatarUrls', 'avatarUrl', 'self'], true)) {
                continue;
            }
            $out[$k] = $redact($v, (string) $k);
        }

        return $out;
    }
    if (!is_string($value)) {
        return $value;
    }
    $value = str_replace([$token, $email], ['REDACTED', 'user0@example.test'], $value);
    if ($key === 'accountId') {
        return sprintf('557058:00000000-0000-4000-8000-0000000000%02x', $alias('account', $value) % 256);
    }
    if ($key === 'displayName' || $key === 'author' || $key === 'name' && str_contains($value, '@')) {
        return 'User ' . $alias('person', $value);
    }
    if ($key === 'emailAddress') {
        return 'user' . $alias('person-email', $value) . '@example.test';
    }
    $value = (string) preg_replace_callback('#https?://[^\s)"\']+#', static function (array $m) use ($host): string {
        $url = (string) strtok($m[0], '?#');
        $at  = (string) parse_url($url, \PHP_URL_HOST);

        return ($at === $host ? 'https://example.atlassian.net' : ($at === 'api.media.atlassian.com' ? 'https://api.media.atlassian.com' : 'https://example.test')) . (string) parse_url($url, \PHP_URL_PATH);
    }, $value);

    return (string) preg_replace_callback('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', static fn (array $m): string => str_ends_with($m[0], '@example.test') ? $m[0] : 'user' . $alias('person-email', $m[0]) . '@example.test', $value);
};
$write = static function (string $file, array $data) use ($redact): void {
    file_put_contents(OUT . $file, json_encode($redact($data), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n");
    echo $file, "\n";
};

$fields = 'summary,status,priority,duedate,labels,description,issuelinks,timeoriginalestimate,timespent,assignee,reporter,creator,created,updated,parent,issuetype,attachment,resolutiondate,project';
$write('myself.json', $get('rest/api/3/myself'));
$write('project_search.json', $get('rest/api/3/project/search', ['startAt' => 0, 'maxResults' => 100, 'orderBy' => 'name']));
$found     = $get('rest/api/3/project/' . $project);
$projectId = (string) ($found['id'] ?? '');
$write('project_recorded.json', $found);
$write('project_recorded_statuses.json', $get('rest/api/3/project/' . $projectId . '/statuses'));
$write('issuetype_recorded.json', $get('rest/api/3/issuetype'));
$write('users_search_recorded.json', $get('rest/api/3/users/search', ['startAt' => 0, 'maxResults' => 100]));
try {
    $boards = $get('rest/agile/1.0/board', ['projectKeyOrId' => $projectId, 'maxResults' => 50]);
    $write('board_project_recorded.json', $boards);
    $boardId = (string) ($boards['values'][0]['id'] ?? '');
    if ($boardId !== '') {
        $write('board_recorded.json', $get('rest/agile/1.0/board/' . $boardId));
        $write('board_recorded_configuration.json', $get('rest/agile/1.0/board/' . $boardId . '/configuration'));
    }
} catch (RuntimeException $exception) {
    fwrite(\STDERR, 'No boards: ' . $exception->getMessage() . "\n");
}
$page0 = $get('rest/api/3/search/jql', ['jql' => 'project = ' . $projectId . ' ORDER BY updated ASC, id ASC', 'maxResults' => 2, 'fields' => $fields]);
$write('search_jql_recorded_page0.json', $page0);
if (is_string($page0['nextPageToken'] ?? null)) {
    $write('search_jql_recorded_page1.json', $get('rest/api/3/search/jql', ['jql' => 'project = ' . $projectId . ' ORDER BY updated ASC, id ASC', 'maxResults' => 2, 'fields' => $fields, 'nextPageToken' => $page0['nextPageToken']]));
}
$issueId = (string) ($page0['issues'][0]['id'] ?? '');
if (preg_match('/^\d{1,20}$/D', $issueId) === 1) {
    $write('issue_recorded_comment.json', $get('rest/api/3/issue/' . $issueId . '/comment', ['startAt' => 0, 'maxResults' => 100, 'orderBy' => 'created']));
    $write('issue_recorded_watchers.json', $get('rest/api/3/issue/' . $issueId . '/watchers'));
    $write('issue_recorded_worklog.json', $get('rest/api/3/issue/' . $issueId . '/worklog', ['startAt' => 0, 'maxResults' => 1000]));
}
$write('search_worklog_recorded.json', $get('rest/api/3/search/jql', ['jql' => 'project = ' . $projectId . ' AND worklogDate >= -30d ORDER BY id ASC', 'maxResults' => 20, 'fields' => 'worklog']));
fwrite(\STDERR, sprintf("%d requests. Review the files, run ScrubbedJiraFixturesTest, then mark tests/Fixtures/Jira/README.md as RECORDED.\n", $requests));
