<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Jira;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Normalizer;
use Nowo\TaskBoardBundle\Sync\Content\RemoteContentSanitizer;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\File\HostAllowlist;
use Nowo\TaskBoardBundle\Sync\Http\ProviderHttpClient;
use Nowo\TaskBoardBundle\Sync\Provider\AttachmentUrlResolverInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerPage;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\FieldCoverageProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\PeopleProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderApiGapsInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCapabilities;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePerson;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonPage;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskPage;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTimeEntry;
use Nowo\TaskBoardBundle\Sync\Provider\SourceProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskTypeProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccess;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccessMode;
use Nowo\TaskBoardBundle\Sync\Provider\TimeEntryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TimeEntryQuery;
use Nowo\TaskBoardBundle\Sync\Provider\WorkspaceScopeProviderInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function array_fill_keys;
use function array_filter;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function class_exists;
use function count;
use function ctype_digit;
use function implode;
use function in_array;
use function intdiv;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function max;
use function mb_strcut;
use function mb_strtolower;
use function min;
use function parse_str;
use function parse_url;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;
use function usort;

use const PHP_URL_HOST;

/**
 * Since 3.12.0 (Beacon spec 195 T012): Jira Cloud, REST API v3 and Agile API 1.0, with an API token
 * ({@see JiraAuthorization}: `basic` credentials). The adapter calls only the credential's site
 * (`https://<name>.atlassian.net`, checked before every request), only with GET, never follows a redirect, and leaves
 * paging, rate limits (429 + `Retry-After`), timeouts and size caps to {@see ProviderHttpClient}. It never writes to Jira.
 * Since 3.18.0 (TB-JIRA-OAUTH) an `oauth` credential is taken too: the same calls go to
 * `https://api.atlassian.com/ex/jira/<cloud id>` with a Bearer token (the site still names links and the workspace).
 *
 * Tree: the site (`w:<name>`) → its projects (`p:<project id>`) → the project's issues (selectable: the plain project
 * id) and its boards (selectable: `board-<board id>`, the issues of the board's filter). A task is an issue by numeric id;
 * its key is the custom id. Every unconfirmed point is marked "unconfirmed against the live API"; Beacon validates them
 * with the owner's test site (spec 195 T012).
 */
final readonly class JiraTaskProvider implements TaskProviderInterface, PeopleProviderInterface, TimeEntryProviderInterface, SourceProviderInterface, TaskDetailProviderInterface, FieldCoverageProviderInterface, ProviderApiGapsInterface, TaskTypeProviderInterface, WorkspaceScopeProviderInterface, AttachmentUrlResolverInterface
{
    public const ID = 'jira';

    /** Jira Cloud attachment content is served by the site, then redirected to the media host. */
    public const DEFAULT_ATTACHMENT_HOSTS = ['*.atlassian.net', 'api.media.atlassian.com'];

    /** Issues per page of `GET search/jql` with fields (Jira's maximum is 100). */
    public const PAGE_SIZE = 100;

    /** Issue ids per page of the deletions scan (fields `id` only). */
    public const ID_PAGE_SIZE = 1000;

    /** Projects per page of `GET project/search`, and the pages one tree level reads. */
    public const PROJECT_PAGE_SIZE = 100;

    public const PROJECT_PAGES_PER_LEVEL = 5;

    /** Comments per page of `GET issue/{id}/comment`. */
    public const COMMENT_PAGE_SIZE = 100;

    /** People per page of `GET users/search`, and the most pages read (Jira may answer short pages before the end). */
    public const PEOPLE_PAGE_SIZE = 100;

    public const MAX_PEOPLE_PAGES = 200;

    /** The most pages the id scan of the deletions phase reads (1 000 000 issues). */
    public const MAX_ID_PAGES = 1000;

    /** The issues with worklogs one time window reads (pages of 100), and the worklog pages of one issue. */
    public const MAX_WORKLOG_ISSUE_PAGES = 20;

    public const MAX_WORKLOG_PAGES = 20;

    public const WORKLOG_PAGE_SIZE = 1000;

    /**
     * JQL dates are read in the token user's time zone, which the adapter does not know: an `updated >=` bound is moved 12
     * hours earlier (the most a zone lags UTC), so no change is missed; the run's own overlap re-reads the edge anyway.
     */
    public const JQL_ZONE_MARGIN_SECONDS = 43_200;

    /** A `nextPageToken` (opaque, URL-safe base64 in practice). */
    private const TOKEN_PATTERN = '/^[A-Za-z0-9+\/=_.~-]{1,4096}$/D';

    private const BOARD_PREFIX = 'board-';

    private const ID_PATTERN = JiraIssueMapper::ID_PATTERN;

    /** A project key (the browse address and `findContainer()` accept it). */
    private const PROJECT_KEY = '/^[A-Za-z][A-Za-z0-9_]{0,63}$/D';

    /**
     * What the adapter does with each issue field it asks for (the completeness report): `imported`, or why not.
     */
    private const COVERAGE = [
        'summary'              => 'imported', 'status' => 'imported', 'priority' => 'imported', 'duedate' => 'imported',
        'labels'               => 'imported', 'description' => 'imported', 'issuelinks' => 'imported',
        'timeoriginalestimate' => 'imported', 'timespent' => 'imported', 'assignee' => 'imported', 'reporter' => 'imported',
        'creator'              => 'imported', 'created' => 'imported', 'updated' => 'imported', 'parent' => 'imported',
        'issuetype'            => 'imported', 'attachment' => 'imported', 'resolutiondate' => 'imported', 'project' => 'imported',
        'comment'              => 'imported', 'worklog' => 'imported', 'watches' => 'imported',
    ];

    /** What Jira has and the adapter does not keep (listed on every run). */
    private const API_GAPS = [
        'custom_fields'   => 'not_supported',
        'start_date'      => 'not_supported',
        'sprints'         => 'not_supported',
        'components'      => 'not_supported',
        'fix_versions'    => 'not_supported',
        'status_history'  => 'not_supported',
        'comment_threads' => 'not_exposed',
        'checklists'      => 'not_exposed',
        'inline_images'   => 'not_supported',
        'epic_parent'     => 'not_supported',
    ];

    /** The order of status categories in a source's statuses (to do, in progress, done). */
    private const CATEGORY_ORDER = ['open' => 0, 'custom' => 1, 'closed' => 2, 'done' => 2, '' => 3];

    /**
     * @param list<string> $attachmentHosts
     */
    public function __construct(
        private ProviderHttpClient $http,
        private RemoteContentSanitizer $sanitizer = new RemoteContentSanitizer(),
        private JiraIssueMapper $mapper = new JiraIssueMapper(),
        private array $attachmentHosts = self::DEFAULT_ATTACHMENT_HOSTS,
        private int $maxComments = 500,
        // Unexpected answer shapes are logged at debug level (keys only).
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function labelKey(): string
    {
        return 'task_board.sync.provider.jira';
    }

    public function capabilities(): ProviderCapabilities
    {
        return new ProviderCapabilities(
            comments: true,
            attachments: true,
            dependencies: true,
            subtasks: true,
            incremental: true,
            attachmentHosts: $this->attachmentHosts,
            people: true,
            timeEntries: true,
            watchers: true,
        );
    }

    /**
     * Since 3.12.0 (audit ZGV-M1): `jira:<16 hex of the site's SHA-256>`. Issue ids are numeric and only unique within a
     * site (every site starts at 10000), so the scope of `TaskLink.import_source` names the site: two sites never match
     * each other's tasks, a board relinked to another site never updates the first site's tasks, and the Jira CSV
     * import (scope `jira`, issue keys) never collides with a sync.
     */
    public function importScope(ProviderCredential $credential): string
    {
        return JiraAuthorization::importScope($credential);
    }

    public function listContainers(ProviderCredential $credential, ?string $parentId = null, ?string $cursor = null): ContainerPage
    {
        $site = JiraAuthorization::site($credential);
        $name = JiraAuthorization::siteName($credential);
        if ($parentId === null) {
            return new ContainerPage([new RemoteContainer('w:' . $name, substr($site, strlen('https://')), ContainerType::Workspace, null, false, true)]);
        }
        if ($parentId === 'w:' . $name) {
            return $this->projects($credential, $parentId, $cursor);
        }
        if (preg_match('/^p:(\d{1,20})$/D', $parentId, $match) === 1) {
            return new ContainerPage($this->projectLevel($credential, $match[1], $parentId));
        }

        throw new ProviderException(ProviderErrorCode::NotFound);
    }

    /**
     * A project (by id or key, or a browse address of the credential's site) or a board (`board-<id>`), with its
     * breadcrumb; null when it does not exist, the token cannot see it or the address is another site's.
     */
    public function findContainer(ProviderCredential $credential, string $containerId): ?RemoteContainer
    {
        $site = JiraAuthorization::site($credential);
        if (str_starts_with(strtolower(trim($containerId)), 'https://')) {
            $resolved = $this->resolveListFromUrl($containerId);
            $host     = parse_url(trim($containerId), PHP_URL_HOST);
            if ($resolved === null || !is_string($host) || 'https://' . strtolower($host) !== $site) {
                return null;
            }
            $containerId = $resolved;
        }
        if (str_starts_with($containerId, self::BOARD_PREFIX)) {
            $board = $this->board($credential, substr($containerId, strlen(self::BOARD_PREFIX)));

            return $board === null ? null : new RemoteContainer(self::BOARD_PREFIX . $board['id'], $board['name'], ContainerType::List, null, true, false, null, $board['project'] !== '' ? [$board['project']] : []);
        }
        if (preg_match(self::ID_PATTERN, $containerId) !== 1 && preg_match(self::PROJECT_KEY, $containerId) !== 1) {
            return null;
        }
        $project = $this->getOrNull($credential, sprintf('rest/api/3/project/%s', ctype_digit($containerId) ? $containerId : strtoupper($containerId)));
        $id      = $project === null ? '' : $this->stringOf($project['id'] ?? null);
        if ($project === null || preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        $description = $this->sanitizer->markdown((new JiraAdfRenderer($this->sanitizer))->markdown($this->stringOf($project['description'] ?? null)), 2000);

        return new RemoteContainer($id, $this->projectName($project), ContainerType::List, null, true, false, null, [substr($site, strlen('https://'))], $description !== '' ? $description : null);
    }

    public function fetchTasks(ProviderCredential $credential, string $listId, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        $query = [
            'jql'        => $this->jql($credential, $listId, $updatedSince) . ' ORDER BY updated ASC, id ASC',
            'maxResults' => self::PAGE_SIZE,
            'fields'     => implode(',', JiraIssueMapper::FIELDS),
        ];
        if ($cursor !== null) {
            $query['nextPageToken'] = $this->token($cursor);
        }
        $data  = $this->get($credential, 'rest/api/3/search/jql', $query);
        $tasks = [];
        foreach ($this->items($data, 'issues') as $issue) {
            $task = $this->mapper->task($issue, JiraAuthorization::site($credential), JiraAuthorization::siteName($credential));
            if ($task instanceof RemoteTask) {
                $tasks[] = $task;
            }
        }
        $next = $this->nextToken($data, $cursor);

        return new RemoteTaskPage($tasks, $next, $next === null);
    }

    /**
     * Every comment, oldest first (`orderBy=created`), paged by `startAt` until `total`, a short page or the caps.
     */
    public function fetchComments(ProviderCredential $credential, string $taskId): iterable
    {
        $path     = sprintf('rest/api/3/issue/%s/comment', $this->checkId($taskId));
        $comments = [];
        $pageCap  = intdiv($this->maxComments + self::COMMENT_PAGE_SIZE - 1, self::COMMENT_PAGE_SIZE) + 1;
        for ($page = 0, $startAt = 0; $page < $pageCap && count($comments) < $this->maxComments; ++$page) {
            $data = $this->get($credential, $path, ['startAt' => $startAt, 'maxResults' => self::COMMENT_PAGE_SIZE, 'orderBy' => 'created']);
            $rows = $this->items($data, 'comments');
            foreach ($rows as $row) {
                $comment = $this->mapper->comment($row);
                if ($comment instanceof RemoteComment && count($comments) < $this->maxComments) {
                    $comments[] = $comment;
                }
            }
            $startAt += count($rows);
            if ($rows === [] || !is_int($data['total'] ?? null) || $startAt >= $data['total']) {
                break;
            }
        }

        return $comments;
    }

    /**
     * Ids of every issue of the project or board (fields `id` only); throws on any failure or a paging that does not end,
     * so a partial answer never looks complete.
     */
    public function existingTaskIds(ProviderCredential $credential, string $listId): iterable
    {
        $query = ['jql' => $this->jql($credential, $listId, null) . ' ORDER BY id ASC', 'maxResults' => self::ID_PAGE_SIZE, 'fields' => 'id'];
        $seen  = [];
        for ($page = 0;; ++$page) {
            if ($page >= self::MAX_ID_PAGES) {
                throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
            }
            $data = $this->get($credential, 'rest/api/3/search/jql', $query);
            foreach ($this->requiredItems($data, 'issues') as $issue) {
                $id = $this->stringOf($issue['id'] ?? null);
                if (preg_match(self::ID_PATTERN, $id) === 1) {
                    yield $id;
                }
            }
            $next = $this->nextToken($data, $query['nextPageToken'] ?? null);
            if ($next === null) {
                return;
            }
            if (isset($seen[$next])) {
                // A token that comes back: the scan would never end.
                throw new ProviderException(ProviderErrorCode::InvalidResponse);
            }
            $seen[$next]            = true;
            $query['nextPageToken'] = $next;
        }
    }

    /** The site's name when the project or board exists on the credential's site; null otherwise. */
    public function workspaceOf(ProviderCredential $credential, string $containerId): ?string
    {
        $location = RemoteLocation::fromContainerId($containerId);
        if (!$location instanceof RemoteLocation || $location->kind !== RemoteLocationKind::List) {
            return null;
        }

        return $this->findContainer($credential, $location->id) instanceof RemoteContainer ? JiraAuthorization::siteName($credential) : null;
    }

    /**
     * The chosen containers outside the workspace: all of them for another site, else those not found on the site.
     *
     * @param list<string> $containerIds
     *
     * @return list<string>
     */
    public function foreignContainers(ProviderCredential $credential, string $workspaceId, array $containerIds): array
    {
        if ($workspaceId !== JiraAuthorization::siteName($credential)) {
            return $containerIds;
        }

        return array_values(array_filter($containerIds, fn (string $id): bool => $this->workspaceOf($credential, $id) === null));
    }

    /**
     * The site's people (`GET users/search`): Atlassian accounts only (apps and customers are left out), active or not.
     * The e-mail is there only when the site's privacy settings show it. Paged by `startAt` until an empty page.
     */
    public function fetchPeople(ProviderCredential $credential, string $workspaceId, ?string $cursor = null): RemotePersonPage
    {
        if ($workspaceId !== JiraAuthorization::siteName($credential)) {
            return new RemotePersonPage([]);
        }
        $startAt = $cursor !== null && ctype_digit($cursor) ? (int) $cursor : 0;
        $rows    = $this->get($credential, 'rest/api/3/users/search', ['startAt' => $startAt, 'maxResults' => self::PEOPLE_PAGE_SIZE]);
        $people  = [];
        $read    = 0;
        foreach ($rows as $row) {
            ++$read;
            if (!is_array($row) || ($row['accountType'] ?? 'atlassian') !== 'atlassian') {
                continue;
            }
            $ref = $this->mapper->person($row);
            if ($ref instanceof RemotePersonRef) {
                $people[] = new RemotePerson($ref->providerUserId, $ref->name, $ref->email);
            }
        }
        $next = $startAt + $read;

        return new RemotePersonPage($people, $read > 0 && $next < self::PEOPLE_PAGE_SIZE * self::MAX_PEOPLE_PAGES ? (string) $next : null);
    }

    /**
     * Worklogs are visible to whoever may see the issue (unless a worklog restricts its own visibility), so the token reads
     * everyone's: admin mode, with the token user's account id.
     */
    public function timeAccess(ProviderCredential $credential, string $workspaceId): TimeAccess
    {
        return new TimeAccess(TimeAccessMode::Admin, $this->myself($credential));
    }

    /**
     * Worklogs started in the window, of the project or board: the issues with a worklog dated in the window (JQL
     * `worklogDate`, one day wider on each side for the time zone), their embedded worklogs, and `issue/{id}/worklog`
     * for an issue with more than Jira embeds. `assigneeIds` (directory ids) filter the authors; null = the token user's
     * own. Too many issues or worklogs throw (a partial window must never look complete).
     */
    public function fetchTimeEntries(ProviderCredential $credential, TimeEntryQuery $query): iterable
    {
        if ($query->location->kind !== RemoteLocationKind::List) {
            return [];
        }
        $authors = array_values(array_filter($query->assigneeIds ?? [], static fn (string $id): bool => preg_match(JiraIssueMapper::ACCOUNT_PATTERN, $id) === 1));
        $mine    = $authors === [] ? $this->myself($credential) : null;
        $jql     = sprintf(
            '%s AND worklogDate >= "%s" AND worklogDate <= "%s" AND %s ORDER BY id ASC',
            $this->jql($credential, $query->location->id, null),
            $query->from->setTimezone(new DateTimeZone('UTC'))->sub(new DateInterval('P1D'))->format('Y/m/d'),
            $query->to->setTimezone(new DateTimeZone('UTC'))->add(new DateInterval('P1D'))->format('Y/m/d'),
            $authors === [] ? 'worklogAuthor = currentUser()' : 'worklogAuthor in (' . implode(', ', array_map(static fn (string $id): string => '"' . $id . '"', $authors)) . ')',
        );
        $wanted  = $authors === [] ? [(string) $mine => true] : array_fill_keys($authors, true);
        $params  = ['jql' => $jql, 'maxResults' => self::PAGE_SIZE, 'fields' => 'worklog'];
        $entries = [];
        for ($page = 0;; ++$page) {
            if ($page >= self::MAX_WORKLOG_ISSUE_PAGES) {
                throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
            }
            $data = $this->get($credential, 'rest/api/3/search/jql', $params);
            foreach ($this->requiredItems($data, 'issues') as $issue) {
                $issueId = $this->stringOf($issue['id'] ?? null);
                if (preg_match(self::ID_PATTERN, $issueId) !== 1) {
                    continue;
                }
                foreach ($this->issueWorklogs($credential, $issueId, $issue, $query) as $entry) {
                    if (isset($wanted[$entry->person->providerUserId]) && $entry->start >= $query->from && $entry->start < $query->to) {
                        $entries[] = $entry;
                    }
                }
            }
            $next = $this->nextToken($data, $params['nextPageToken'] ?? null);
            if ($next === null) {
                return $entries;
            }
            $params['nextPageToken'] = $next;
        }
    }

    /** Every worklog of one issue (all authors); null when the issue is gone. */
    public function fetchTaskTimeIntervals(ProviderCredential $credential, string $taskId): ?iterable
    {
        $id = $this->checkId($taskId);
        if ($this->getOrNull($credential, sprintf('rest/api/3/issue/%s', $id), ['fields' => 'id']) === null) {
            return null;
        }

        return $this->worklogPages($credential, $id, []);
    }

    /** One issue with its watchers (`GET issue/{id}` + `GET issue/{id}/watchers`); null when it is gone. */
    public function fetchTaskDetail(ProviderCredential $credential, string $taskId): ?RemoteTask
    {
        $id    = $this->checkId($taskId);
        $issue = $this->getOrNull($credential, sprintf('rest/api/3/issue/%s', $id), ['fields' => implode(',', JiraIssueMapper::FIELDS)]);
        $task  = $issue === null ? null : $this->mapper->task($issue, JiraAuthorization::site($credential), JiraAuthorization::siteName($credential));
        if (!$task instanceof RemoteTask) {
            return null;
        }
        $watchers = $this->getOrNull($credential, sprintf('rest/api/3/issue/%s/watchers', $id));
        if ($watchers === null) {
            return $task;
        }
        $refs = [];
        foreach (array_slice($this->items($watchers, 'watchers'), 0, 200) as $user) {
            $ref = $this->mapper->person($user);
            if ($ref instanceof RemotePersonRef) {
                $refs[$ref->providerUserId] = $ref;
            }
        }

        return new RemoteTask(
            task: $task->task,
            remoteUpdatedAt: $task->remoteUpdatedAt,
            attachments: $task->attachments,
            inlineImageUrls: $task->inlineImageUrls,
            watchers: array_values($refs),
            watchersKnown: true,
            checklistsKnown: true,
            timeSpentSeconds: $task->timeSpentSeconds,
            status: $task->status,
            listId: $task->listId,
            listName: $task->listName,
            details: $task->details,
            presentKeys: [...$task->presentKeys, 'watches'],
            attachmentsKnown: $task->attachmentsKnown,
        );
    }

    /** A project or board source (a plain project id or `board-<id>`); null for anything else. */
    public function findSource(ProviderCredential $credential, string $containerId): ?RemoteSource
    {
        $location  = RemoteLocation::fromContainerId($containerId);
        $container = $location instanceof RemoteLocation && $location->kind === RemoteLocationKind::List ? $this->findContainer($credential, $location->id) : null;
        if (!$container instanceof RemoteContainer || !$location instanceof RemoteLocation) {
            return null;
        }

        return new RemoteSource(RemoteLocation::list($container->id), $container->name, JiraAuthorization::siteName($credential), $container->path, 1, null, $container->description);
    }

    public function fetchSourceTasks(ProviderCredential $credential, RemoteSource $source, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        return $this->fetchTasks($credential, $this->sourceId($source), $updatedSince, $cursor);
    }

    public function existingSourceTaskIds(ProviderCredential $credential, RemoteSource $source): iterable
    {
        return $this->existingTaskIds($credential, $this->sourceId($source));
    }

    /**
     * The statuses of the project (a board: of its project), from `GET project/{id}/statuses` — every issue type's
     * statuses, each name once, to do first, then in progress, then done.
     */
    public function listStatuses(ProviderCredential $credential, RemoteSource $source): array
    {
        $id = $this->sourceId($source);
        if (str_starts_with($id, self::BOARD_PREFIX)) {
            $board = $this->board($credential, substr($id, strlen(self::BOARD_PREFIX)));
            $id    = $board['projectId'] ?? '';
            if ($id === '') {
                return [];
            }
        }
        $union = [];
        foreach ($this->get($credential, sprintf('rest/api/3/project/%s/statuses', $this->checkId($id))) as $type) {
            foreach (is_array($type) ? $this->items($type, 'statuses') : [] as $row) {
                $status = $this->mapper->status($row, count($union));
                if ($status instanceof RemoteStatus) {
                    $union[mb_strtolower($status->name)] ??= $status;
                }
            }
        }
        $statuses = array_values($union);
        usort($statuses, static fn (RemoteStatus $a, RemoteStatus $b): int => [self::CATEGORY_ORDER[$a->type->value ?? ''], $a->position] <=> [self::CATEGORY_ORDER[$b->type->value ?? ''], $b->position]);

        return array_map(static fn (RemoteStatus $status, int $position): RemoteStatus => new RemoteStatus($status->name, $status->type, null, $position), $statuses, array_keys($statuses));
    }

    /**
     * The project key or board of a pasted Jira Cloud address (no network call; `https://<name>.atlassian.net` only, no
     * credentials or port): `/browse/KEY` or `/browse/KEY-123` → `KEY`; `/jira/<product>/[c/]projects/KEY/boards/42…` and
     * `/secure/RapidBoard.jspa?rapidView=42` → `board-42`; `/jira/<product>/[c/]projects/KEY…` → `KEY`.
     */
    public function resolveListFromUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || preg_match(JiraAuthorization::SITE_PATTERN, 'https://' . strtolower($parts['host'] ?? '')) !== 1
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $path = $parts['path'] ?? '';
        if (preg_match('#^/browse/([A-Za-z][A-Za-z0-9_]{0,63})(?:-\d{1,15})?/?$#D', $path, $match) === 1) {
            return strtoupper($match[1]);
        }
        if (preg_match('#^/jira/[a-z]{1,32}/(?:c/)?projects/[A-Za-z][A-Za-z0-9_]{0,63}/boards/(\d{1,20})(?:/[A-Za-z0-9/_-]*)?$#D', $path, $match) === 1) {
            return self::BOARD_PREFIX . $match[1];
        }
        if (preg_match('#^/jira/[a-z]{1,32}/(?:c/)?projects/([A-Za-z][A-Za-z0-9_]{0,63})(?:/[A-Za-z0-9/_-]*)?$#D', $path, $match) === 1) {
            return strtoupper($match[1]);
        }
        parse_str($parts['query'] ?? '', $query);
        if ($path === '/secure/RapidBoard.jspa' && is_string($query['rapidView'] ?? null) && preg_match(self::ID_PATTERN, $query['rapidView']) === 1) {
            return self::BOARD_PREFIX . $query['rapidView'];
        }

        return null;
    }

    /**
     * Projects whose name or key contains the query (`GET project/search?query=`, one call).
     */
    public function searchLists(ProviderCredential $credential, string $query, int $limit = 20): array
    {
        $needle = $this->fold($query);
        $data   = $this->get($credential, 'rest/api/3/project/search', ['query' => mb_strcut(trim($query), 0, 100, 'UTF-8'), 'maxResults' => max(1, min(50, $limit))]);
        $found  = [];
        foreach ($this->items($data, 'values') as $project) {
            $id = $this->stringOf($project['id'] ?? null);
            if (preg_match(self::ID_PATTERN, $id) === 1 && ($needle === '' || str_contains($this->fold($this->projectName($project)), $needle))) {
                $found[] = new RemoteContainer($id, $this->projectName($project), ContainerType::List, null, true, false, null, [substr(JiraAuthorization::site($credential), strlen('https://'))]);
            }
        }

        return array_slice($found, 0, max(1, $limit));
    }

    public function fieldCoverage(): array
    {
        return self::COVERAGE;
    }

    public function apiGaps(): array
    {
        return self::API_GAPS;
    }

    /** The site's issue types by id (`GET issuetype`). */
    public function fetchTaskTypes(ProviderCredential $credential, string $workspaceId): array
    {
        $types = [];
        if ($workspaceId !== JiraAuthorization::siteName($credential)) {
            return $types;
        }
        foreach ($this->get($credential, 'rest/api/3/issuetype') as $row) {
            $id   = is_array($row) ? $this->stringOf($row['id'] ?? null) : '';
            $name = is_array($row) ? $this->sanitizer->line($this->stringOf($row['name'] ?? null), 255) : '';
            if ($name !== '' && preg_match(self::ID_PATTERN, $id) === 1) {
                $types[$id] = $name;
            }
        }

        return $types;
    }

    /**
     * The download address of an attachment: `GET attachment/content/{id}` on the site, with the credential and without
     * following the redirect — its `Location` (the media host's short-lived address) is returned when the host is on the
     * attachment allowlist; an answer without a redirect, or to another host, gives null. Any other address (another
     * site's, an external image) is returned unchanged and downloaded without the credential.
     * Unconfirmed against the live API (the 303 to api.media.atlassian.com); validated by Beacon (spec 195 T012).
     */
    public function resolveAttachmentUrl(ProviderCredential $credential, RemoteAttachment $attachment): ?string
    {
        $site = JiraAuthorization::site($credential);
        $base = JiraAuthorization::apiBase($credential);
        // Audit ZGV-L1: only a file of the site needs the credential; any other address (an external inline image of a
        // description) is downloaded as it is, through the allowlist, without it. Since 3.18.0 an OAuth credential's
        // answers name the file on its API base (`https://api.atlassian.com/ex/jira/<cloud id>`; unconfirmed against
        // the live API which of the two Jira writes): both are the site's file, read on the API base.
        $path = '/rest/api/3/attachment/content/';
        if (preg_match(self::ID_PATTERN, $attachment->id) !== 1 || (!str_starts_with($attachment->url, $site . $path) && !str_starts_with($attachment->url, $base . $path))) {
            return $attachment->url;
        }
        $location = $this->http->redirectLocation($base . $path . $attachment->id, ['redirect' => 'true'], ['Authorization' => JiraAuthorization::header($credential)], $this->budgetKey($credential));
        $host     = $location === null ? null : parse_url($location, PHP_URL_HOST);
        if (!is_string($host) || !str_starts_with((string) $location, 'https://') || !HostAllowlist::allows($this->attachmentHosts, $host)) {
            return null;
        }

        return $location;
    }

    /**
     * The JQL clause of a project (`project = <id>`) or a board (`filter = <the board's filter id>`), with the `updated`
     * bound of a refresh.
     */
    private function jql(ProviderCredential $credential, string $listId, ?DateTimeImmutable $updatedSince): string
    {
        if (str_starts_with($listId, self::BOARD_PREFIX)) {
            $boardId = $this->checkId(substr($listId, strlen(self::BOARD_PREFIX)));
            $config  = $this->get($credential, sprintf('rest/agile/1.0/board/%s/configuration', $boardId));
            $filter  = is_array($config['filter'] ?? null) ? $this->stringOf($config['filter']['id'] ?? null) : '';
            if (preg_match(self::ID_PATTERN, $filter) !== 1) {
                $this->unexpected('filter', $config);

                throw new ProviderException(ProviderErrorCode::InvalidResponse);
            }
            $clause = 'filter = ' . $filter;
        } else {
            $clause = 'project = ' . $this->checkId($listId);
        }
        if ($updatedSince instanceof DateTimeImmutable) {
            $since = $updatedSince->setTimezone(new DateTimeZone('UTC'))->sub(new DateInterval('PT' . self::JQL_ZONE_MARGIN_SECONDS . 'S'));
            $clause .= ' AND updated >= "' . $since->format('Y/m/d H:i') . '"';
        }

        return $clause;
    }

    /**
     * One level of projects, up to {@see self::PROJECT_PAGES_PER_LEVEL} pages; `nextCursor` = the next `startAt`.
     */
    private function projects(ProviderCredential $credential, string $parentId, ?string $cursor): ContainerPage
    {
        $startAt = $cursor !== null && ctype_digit($cursor) ? (int) $cursor : 0;
        $items   = [];
        for ($page = 0; $page < self::PROJECT_PAGES_PER_LEVEL; ++$page) {
            $data = $this->get($credential, 'rest/api/3/project/search', ['startAt' => $startAt, 'maxResults' => self::PROJECT_PAGE_SIZE, 'orderBy' => 'name']);
            $rows = $this->items($data, 'values');
            foreach ($rows as $project) {
                $id = $this->stringOf($project['id'] ?? null);
                if (preg_match(self::ID_PATTERN, $id) === 1) {
                    $items[] = new RemoteContainer('p:' . $id, $this->projectName($project), ContainerType::Folder, $parentId, false, true);
                }
            }
            $startAt += count($rows);
            if ($rows === [] || ($data['isLast'] ?? true) === true) {
                return new ContainerPage($items);
            }
        }

        return new ContainerPage($items, (string) $startAt);
    }

    /**
     * Inside a project: its issues (selectable) and its boards (selectable; none when the site has no Jira Software or
     * the token may not read boards).
     *
     * @return list<RemoteContainer>
     */
    private function projectLevel(ProviderCredential $credential, string $projectId, string $parentId): array
    {
        $project = $this->findContainer($credential, $projectId);
        if (!$project instanceof RemoteContainer) {
            throw new ProviderException(ProviderErrorCode::NotFound);
        }
        $items = [new RemoteContainer($project->id, $project->name, ContainerType::List, $parentId, true, false)];
        try {
            $boards = $this->get($credential, 'rest/agile/1.0/board', ['projectKeyOrId' => $projectId, 'maxResults' => 50]);
        } catch (ProviderException $exception) {
            if (in_array($exception->errorCode, [ProviderErrorCode::NotFound, ProviderErrorCode::Forbidden], true)) {
                return $items;
            }

            throw $exception;
        }
        foreach ($this->items($boards, 'values') as $board) {
            $id = $this->stringOf($board['id'] ?? null);
            if (preg_match(self::ID_PATTERN, $id) === 1) {
                $items[] = new RemoteContainer(self::BOARD_PREFIX . $id, $this->sanitizer->line($this->stringOf($board['name'] ?? null), 255) ?: self::BOARD_PREFIX . $id, ContainerType::List, $parentId, true, false);
            }
        }

        return $items;
    }

    /**
     * A board (`GET rest/agile/1.0/board/{id}`): id, name, its project's id and name; null when it is gone.
     *
     * @return array{id: string, name: string, projectId: string, project: string}|null
     */
    private function board(ProviderCredential $credential, string $boardId): ?array
    {
        if (preg_match(self::ID_PATTERN, $boardId) !== 1) {
            return null;
        }
        $board = $this->getOrNull($credential, sprintf('rest/agile/1.0/board/%s', $boardId));
        if ($board === null || $this->stringOf($board['id'] ?? null) !== $boardId) {
            return null;
        }
        $location  = is_array($board['location'] ?? null) ? $board['location'] : [];
        $projectId = $this->stringOf($location['projectId'] ?? null);

        return [
            'id'        => $boardId,
            'name'      => $this->sanitizer->line($this->stringOf($board['name'] ?? null), 255) ?: self::BOARD_PREFIX . $boardId,
            'projectId' => preg_match(self::ID_PATTERN, $projectId) === 1 ? $projectId : '',
            'project'   => $this->sanitizer->line($this->stringOf($location['projectName'] ?? $location['displayName'] ?? null), 255),
        ];
    }

    /**
     * An issue's worklogs in the window: the embedded ones when Jira embedded them all, else the worklog endpoint.
     *
     * @param array<mixed> $issue
     *
     * @return list<RemoteTimeEntry>
     */
    private function issueWorklogs(ProviderCredential $credential, string $issueId, array $issue, TimeEntryQuery $query): array
    {
        $fields   = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $embedded = is_array($fields['worklog'] ?? null) ? $fields['worklog'] : [];
        $rows     = $this->items($embedded, 'worklogs');
        if (is_int($embedded['total'] ?? null) && $embedded['total'] <= count($rows)) {
            $entries = [];
            foreach ($rows as $row) {
                $entry = $this->mapper->worklog($row, $issueId);
                if ($entry instanceof RemoteTimeEntry) {
                    $entries[] = $entry;
                }
            }

            return $entries;
        }

        return $this->worklogPages($credential, $issueId, ['startedAfter' => $query->from->getTimestamp() * 1000 - 1, 'startedBefore' => $query->to->getTimestamp() * 1000]);
    }

    /**
     * `GET issue/{id}/worklog`, page by page (`startAt` until `total`); too many pages throw.
     *
     * @param array<string, scalar> $filter
     *
     * @return list<RemoteTimeEntry>
     */
    private function worklogPages(ProviderCredential $credential, string $issueId, array $filter): array
    {
        $entries = [];
        for ($page = 0, $startAt = 0;; ++$page) {
            if ($page >= self::MAX_WORKLOG_PAGES) {
                throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
            }
            $data = $this->get($credential, sprintf('rest/api/3/issue/%s/worklog', $issueId), $filter + ['startAt' => $startAt, 'maxResults' => self::WORKLOG_PAGE_SIZE]);
            $rows = $this->items($data, 'worklogs');
            foreach ($rows as $row) {
                $entry = $this->mapper->worklog($row, $issueId);
                if ($entry instanceof RemoteTimeEntry) {
                    $entries[] = $entry;
                }
            }
            $startAt += count($rows);
            if ($rows === [] || !is_int($data['total'] ?? null) || $startAt >= $data['total']) {
                return $entries;
            }
        }
    }

    /** The token user's account id (`GET myself`). */
    private function myself(ProviderCredential $credential): ?string
    {
        $me = $this->get($credential, 'rest/api/3/myself');
        $id = $this->stringOf($me['accountId'] ?? null);
        if (preg_match(JiraIssueMapper::ACCOUNT_PATTERN, $id) !== 1) {
            $this->unexpected('accountId', $me);

            return null;
        }

        return $id;
    }

    /**
     * "Name (KEY)" of a project answer.
     *
     * @param array<mixed> $project
     */
    private function projectName(array $project): string
    {
        $name = $this->sanitizer->line($this->stringOf($project['name'] ?? null), 200);
        $key  = $this->stringOf($project['key'] ?? null);

        return preg_match(self::PROJECT_KEY, $key) === 1 ? trim($name . ' (' . $key . ')') : $name;
    }

    /**
     * The `nextPageToken` of a search answer; null on the last page. A token that does not look like one, or the same
     * token again, is an answer that cannot be read.
     *
     * @param array<mixed> $data
     */
    private function nextToken(array $data, ?string $previous): ?string
    {
        $token = $data['nextPageToken'] ?? null;
        if (($data['isLast'] ?? false) === true || $token === null || $token === '') {
            return null;
        }
        if (!is_string($token) || preg_match(self::TOKEN_PATTERN, $token) !== 1 || $token === $previous) {
            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }

        return $token;
    }

    /** A stored cursor (a `nextPageToken`): anything else is refused. */
    private function token(string $cursor): string
    {
        if (preg_match(self::TOKEN_PATTERN, $cursor) !== 1) {
            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }

        return $cursor;
    }

    private function sourceId(RemoteSource $source): string
    {
        if ($source->location->kind !== RemoteLocationKind::List) {
            throw new ProviderException(ProviderErrorCode::NotFound);
        }

        return $source->location->id;
    }

    /** Lower case without accents (search matching). */
    private function fold(string $text): string
    {
        $text = mb_strtolower(trim($text));
        if (class_exists(Normalizer::class)) {
            $text = (string) preg_replace('/\p{Mn}+/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D));
        }

        return $text;
    }

    /**
     * An answer, or null when Jira says the resource is gone (404 / 410).
     *
     * @param array<string, scalar> $query
     *
     * @return array<mixed>|null
     */
    private function getOrNull(ProviderCredential $credential, string $path, array $query = []): ?array
    {
        try {
            return $this->get($credential, $path, $query);
        } catch (ProviderException $exception) {
            if ($exception->errorCode === ProviderErrorCode::NotFound) {
                return null;
            }

            throw $exception;
        }
    }

    /**
     * One GET on the credential's site (checked first), with its Basic header and the token's shared budget; since
     * 3.18.0 an OAuth credential's GET goes to its API base with a Bearer header.
     *
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    private function get(ProviderCredential $credential, string $path, array $query = []): array
    {
        return $this->http->getJson(JiraAuthorization::apiBase($credential) . '/' . $path, $query, ['Authorization' => JiraAuthorization::header($credential)], $this->budgetKey($credential));
    }

    /** The token's budget key: the connection reference, never the token. */
    private function budgetKey(ProviderCredential $credential): string
    {
        return self::ID . ':' . $credential->connectionRef;
    }

    /**
     * The array items of `$data[$key]` (anything else is skipped).
     *
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    private function items(array $data, string $key): array
    {
        if (!is_array($data[$key] ?? null)) {
            $this->unexpected($key, $data);

            return [];
        }
        $items = [];
        foreach ($data[$key] as $item) {
            if (is_array($item)) {
                $items[] = $item;
            } else {
                $this->unexpected($key . '[]', $data);
            }
        }

        return $items;
    }

    /**
     * Audit ZGV-L2: the items of an answer that must have them (a scan that must not look complete on a bad answer).
     *
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    private function requiredItems(array $data, string $key): array
    {
        if (!is_array($data[$key] ?? null)) {
            $this->unexpected($key, $data);

            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }

        return $this->items($data, $key);
    }

    /**
     * An answer that does not have the expected shape: logged at debug level with its keys only (control characters
     * removed, each cut to 64 bytes, at most 30), never a value.
     *
     * @param array<mixed> $data
     */
    private function unexpected(string $what, array $data): void
    {
        $this->logger->debug('TaskBoard sync: unexpected Jira answer shape', [
            'bundle'   => 'nowo_task_board',
            'provider' => self::ID,
            'field'    => $what,
            'keys'     => array_map(
                static fn (int|string $key): string => mb_strcut((string) preg_replace('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', '', (string) $key), 0, 64, 'UTF-8'),
                array_slice(array_keys($data), 0, 30),
            ),
        ]);
    }

    private function checkId(string $id): string
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new ProviderException(ProviderErrorCode::NotFound);
        }

        return $id;
    }

    private function stringOf(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }
}
