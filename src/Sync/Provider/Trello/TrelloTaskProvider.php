<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Trello;

use DateTimeImmutable;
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
use Nowo\TaskBoardBundle\Sync\Provider\RemoteRole;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskPage;
use Nowo\TaskBoardBundle\Sync\Provider\SourceProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccess;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccessMode;
use Nowo\TaskBoardBundle\Sync\Provider\WorkspaceScopeProviderInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function array_filter;
use function array_is_list;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function class_exists;
use function count;
use function in_array;
use function intdiv;
use function is_array;
use function is_numeric;
use function is_string;
use function max;
use function mb_strcut;
use function mb_strtolower;
use function min;
use function parse_url;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strcmp;
use function strlen;
use function strtolower;
use function substr;
use function trim;
use function usort;

use const INF;
use const PHP_URL_HOST;

/**
 * Since 3.19.0 (Beacon spec 195 T012, block TB-PROVIDERS 1): Trello, REST API v1 (`https://api.trello.com/1`), with an
 * API key and a user token ({@see TrelloAuthorization}: `key_token` credentials only). The adapter calls only the
 * constant base address, only with GET, never follows a redirect, and leaves paging, rate limits (429 + `Retry-After`),
 * timeouts and size caps to {@see ProviderHttpClient}. It never writes to Trello.
 *
 * The key and the token travel in the `Authorization` header only, never as the `key` / `token` query parameters of
 * Trello's documentation: no request address, exception message, log line, stored address or redirect target holds them.
 *
 * Tree: the user's workspaces (a 24-hex id) → each workspace's boards (`f:<board id>`, selectable: every list of the
 * board, as a ClickUp folder) → each board's open lists (selectable: the plain list id). A task is a card by id; its list
 * is its status (the column), its checklists give the sub-tasks, its uploaded files the attachments, its members the
 * assignees. Boards outside any workspace are not listed. Every unconfirmed point is marked "unconfirmed against the live
 * API"; Beacon validates them with the owner's test account (spec 195 T012).
 */
final readonly class TrelloTaskProvider implements TaskProviderInterface, PeopleProviderInterface, SourceProviderInterface, TaskDetailProviderInterface, FieldCoverageProviderInterface, ProviderApiGapsInterface, WorkspaceScopeProviderInterface, AttachmentUrlResolverInterface
{
    public const ID = 'trello';

    /** The only address the adapter calls. */
    public const BASE_URL = 'https://api.trello.com/1';

    /** Trello's own hosts and its attachment CDN: the download carries no credential, so it must be on this list. */
    public const DEFAULT_ATTACHMENT_HOSTS = ['trello.com', 'api.trello.com', 'trello-attachments.s3.amazonaws.com', 'd2k1ftgv7pobq7.cloudfront.net'];

    /** Cards per page of a task read (they carry files, checklists and members). */
    public const PAGE_SIZE = 200;

    /** Cards per page of the deletions scan (fields `closed` only), and the most pages it reads (100 000 cards). */
    public const ID_PAGE_SIZE = 1000;

    public const MAX_ID_PAGES = 100;

    /** Comments per page of `GET cards/{id}/actions`. */
    public const COMMENT_PAGE_SIZE = 100;

    /** Rows of one tree level (workspaces, boards or lists); Trello does not page them. */
    public const MAX_CONTAINERS = 500;

    private const BOARD_PREFIX = 'f:';

    private const ID_PATTERN = TrelloCardMapper::ID_PATTERN;

    /** What the adapter does with each card field it asks for (the completeness report): `imported`, or why not. */
    private const COVERAGE = [
        'name'    => 'imported', 'desc' => 'imported', 'due' => 'imported', 'start' => 'imported', 'closed' => 'imported',
        'idList'  => 'imported', 'idBoard' => 'imported', 'idMembers' => 'imported', 'idShort' => 'imported', 'shortLink' => 'imported',
        'labels'  => 'imported', 'dateLastActivity' => 'imported', 'attachments' => 'imported', 'checklists' => 'imported',
        'members' => 'imported', 'dueComplete' => 'not_supported',
    ];

    /** What Trello has and the adapter does not keep (listed on every run). */
    private const API_GAPS = [
        'custom_fields'     => 'not_supported',
        'link_attachments'  => 'not_supported',
        'due_complete'      => 'not_supported',
        'stickers'          => 'not_supported',
        'votes'             => 'not_supported',
        'card_cover'        => 'not_supported',
        'comment_reactions' => 'not_supported',
        'inline_images'     => 'not_supported',
        'status_history'    => 'not_supported',
        'incremental_reads' => 'not_exposed',
        'watchers'          => 'not_exposed',
        'time_tracking'     => 'not_exposed',
        'priority'          => 'not_exposed',
        'estimates'         => 'not_exposed',
        'dependencies'      => 'not_exposed',
        'personal_boards'   => 'not_exposed',
    ];

    /**
     * @param list<string> $attachmentHosts
     */
    public function __construct(
        private ProviderHttpClient $http,
        private RemoteContentSanitizer $sanitizer = new RemoteContentSanitizer(),
        private TrelloCardMapper $mapper = new TrelloCardMapper(),
        private array $attachmentHosts = self::DEFAULT_ATTACHMENT_HOSTS,
        private int $maxComments = 500,
        // Archived cards of a board source are read too (`sync.import_archived`); a list source reads open cards only.
        private bool $includeArchived = true,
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
        return 'task_board.sync.provider.trello';
    }

    public function capabilities(): ProviderCapabilities
    {
        return new ProviderCapabilities(
            comments: true,
            attachments: true,
            attachmentHosts: $this->attachmentHosts,
            people: true,
            checklists: true,
        );
    }

    /**
     * `trello`, the scope the Trello JSON import writes too: a card id is the same 24-hex object id in the export and in
     * the API, and unique across Trello, so a sync adopts the cards a board was filled with from an export. The credential
     * is checked first (an invalid one is refused with the provider's code before any request).
     */
    public function importScope(ProviderCredential $credential): string
    {
        TrelloAuthorization::header($credential);

        return self::ID;
    }

    /**
     * One tree level: the workspaces (`$parentId` null), a workspace's boards (its id), a board's open lists (`f:<id>`).
     * A list has no children. Trello does not page these answers: the first {@see self::MAX_CONTAINERS} rows are read.
     */
    public function listContainers(ProviderCredential $credential, ?string $parentId = null, ?string $cursor = null): ContainerPage
    {
        if ($parentId === null) {
            $items = [];
            foreach ($this->rows($this->get($credential, 'members/me/organizations', ['fields' => 'displayName,name']), 'organizations') as $row) {
                $id = $this->mapper->id($row['id'] ?? null);
                if ($id !== null && count($items) < self::MAX_CONTAINERS) {
                    $items[] = new RemoteContainer($id, $this->name($row, 'displayName', 'name', $id), ContainerType::Workspace, null, false, true);
                }
            }

            return new ContainerPage($items);
        }
        if (preg_match(self::ID_PATTERN, $parentId) === 1) {
            $items = [];
            foreach ($this->rows($this->get($credential, sprintf('organizations/%s/boards', $parentId), ['filter' => 'open', 'fields' => 'name']), 'boards') as $row) {
                $id = $this->mapper->id($row['id'] ?? null);
                if ($id !== null && count($items) < self::MAX_CONTAINERS) {
                    $items[] = new RemoteContainer(self::BOARD_PREFIX . $id, $this->name($row, 'name', 'name', $id), ContainerType::Folder, $parentId, true, true);
                }
            }

            return new ContainerPage($items);
        }
        $board = $this->boardOf($parentId);
        if ($board === null) {
            throw new ProviderException(ProviderErrorCode::NotFound);
        }
        $items = [];
        foreach ($this->boardLists($credential, $board, 'open') as $list) {
            $items[] = new RemoteContainer($list['id'], $list['name'], ContainerType::List, $parentId, true, false);
        }

        return new ContainerPage($items);
    }

    /**
     * A list (its id) or a board (`f:<id>`, or `f:<short link>`), or a trello.com board address, with its breadcrumb; null
     * when it does not exist, the token cannot see it, a list is archived or the address is not a board's.
     */
    public function findContainer(ProviderCredential $credential, string $containerId): ?RemoteContainer
    {
        $containerId = trim($containerId);
        if (str_starts_with(strtolower($containerId), 'https://')) {
            $containerId = $this->resolveListFromUrl($containerId) ?? '';
        }
        if (str_starts_with($containerId, self::BOARD_PREFIX)) {
            $board = $this->board($credential, substr($containerId, strlen(self::BOARD_PREFIX)));

            return $board === null ? null : new RemoteContainer(self::BOARD_PREFIX . $board['id'], $board['name'], ContainerType::Folder, null, true, true, null, $board['path'], $board['description']);
        }
        $list = $this->list($credential, $containerId);

        return $list === null ? null : new RemoteContainer($list['id'], $list['name'], ContainerType::List, self::BOARD_PREFIX . $list['boardId'], true, false, null, $list['path']);
    }

    /**
     * Cards of a list or a board, newest id first, {@see self::PAGE_SIZE} a page: `$cursor` is the smallest card id of the
     * previous page (`before=`). Trello has no change filter on card lists, so `$updatedSince` is not used: every run
     * reads the whole source and the sync's upsert skips what did not move (`dateLastActivity`). A board source reads
     * archived cards too when `$includeArchived`, as archived tasks. Unconfirmed against the live API: `limit` and
     * `before` on `lists/{id}/cards` and `boards/{id}/cards/{filter}`; a page that does not advance is reported by the sync
     * (`paging_stopped`), never taken for the end.
     */
    public function fetchTasks(ProviderCredential $credential, string $listId, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        [$kind, $id] = $this->target($listId);
        $lists       = $this->statusLists($credential, $kind, $id);
        $query       = TrelloCardMapper::CARD_QUERY + ['limit' => self::PAGE_SIZE];
        if ($cursor !== null) {
            $query['before'] = $this->cursor($cursor);
        }
        $rows  = $this->rows($this->get($credential, $this->cardsPath($kind, $id, $this->includeArchived), $query), 'cards');
        $tasks = [];
        $min   = null;
        foreach ($rows as $card) {
            $task = $this->mapper->task($card, $lists);
            if ($task instanceof RemoteTask) {
                $tasks[] = $task;
            }
            $cardId = $this->mapper->id($card['id'] ?? null);
            if ($cardId !== null && ($min === null || strcmp($cardId, $min) < 0)) {
                $min = $cardId;
            }
        }
        $next = count($rows) >= self::PAGE_SIZE && $min !== null ? $min : null; // min === cursor: `before` was ignored, the sync sees no new task and reports paging_stopped

        return new RemoteTaskPage($tasks, $next, $next === null);
    }

    /**
     * Every comment, oldest first: `GET cards/{id}/actions?filter=commentCard`, newest first, paged by `before=<action id>`
     * until a short page or the caps. Unconfirmed against the live API: an action id as `before`.
     */
    public function fetchComments(ProviderCredential $credential, string $taskId): iterable
    {
        $path     = sprintf('cards/%s/actions', $this->checkId($taskId));
        $comments = [];
        $before   = null;
        $pageCap  = intdiv($this->maxComments + self::COMMENT_PAGE_SIZE - 1, self::COMMENT_PAGE_SIZE) + 1;
        for ($page = 0; $page < $pageCap && count($comments) < $this->maxComments; ++$page) {
            $query = ['filter' => 'commentCard', 'limit' => self::COMMENT_PAGE_SIZE];
            if ($before !== null) {
                $query['before'] = $before;
            }
            $rows = $this->rows($this->get($credential, $path, $query), 'actions');
            $min  = null;
            foreach ($rows as $row) {
                $comment = $this->mapper->comment($row);
                if ($comment instanceof RemoteComment && count($comments) < $this->maxComments) {
                    $comments[$comment->id] = $comment;
                }
                $actionId = $this->mapper->id($row['id'] ?? null);
                if ($actionId !== null && ($min === null || strcmp($actionId, $min) < 0)) {
                    $min = $actionId;
                }
            }
            if (count($rows) < self::COMMENT_PAGE_SIZE || $min === null || $min === $before) {
                break;
            }
            $before = $min;
        }
        $comments = array_values($comments);
        usort($comments, static fn (RemoteComment $a, RemoteComment $b): int => [$a->createdAt, $a->id] <=> [$b->createdAt, $b->id]);

        return $comments;
    }

    /**
     * Ids of every open card of the list or board; throws on any failure, an answer that is not a list, or a paging that
     * does not advance, so a partial answer never looks complete (an archived card is not "still in the list").
     */
    public function existingTaskIds(ProviderCredential $credential, string $listId): iterable
    {
        [$kind, $id] = $this->target($listId);
        $query       = ['fields' => 'closed', 'limit' => self::ID_PAGE_SIZE];
        $seen        = [];
        for ($page = 0;; ++$page) {
            if ($page >= self::MAX_ID_PAGES) {
                throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
            }
            $data  = $this->rows($this->get($credential, $this->cardsPath($kind, $id, false), $query), 'cards');
            $fresh = 0;
            $min   = null;
            foreach ($data as $row) {
                $cardId = $this->mapper->id($row['id'] ?? null);
                if ($cardId === null) {
                    continue;
                }
                if (!isset($seen[$cardId])) {
                    $seen[$cardId] = true;
                    ++$fresh;
                    yield $cardId;
                }
                if ($min === null || strcmp($cardId, $min) < 0) {
                    $min = $cardId;
                }
            }
            if (count($data) < self::ID_PAGE_SIZE) {
                return;
            }
            if ($fresh === 0 || $min === null) {
                // A full page with nothing new: the paging does not advance, the scan would never end.
                throw new ProviderException(ProviderErrorCode::InvalidResponse);
            }
            $query['before'] = $min;
        }
    }

    /** The workspace id when the list or board is visible to the token and belongs to one; null otherwise. */
    public function workspaceOf(ProviderCredential $credential, string $containerId): ?string
    {
        $location = RemoteLocation::fromContainerId($containerId);
        if (!$location instanceof RemoteLocation || $location->kind === RemoteLocationKind::Space || preg_match(self::ID_PATTERN, $location->id) !== 1) {
            return null;
        }
        $boardId = $location->id;
        if ($location->kind === RemoteLocationKind::List) {
            $list = $this->list($credential, $location->id);
            if ($list === null) {
                return null;
            }
            $boardId = $list['boardId'];
        }
        $board = $this->board($credential, $boardId);

        return $board['workspaceId'] ?? null;
    }

    /**
     * The chosen containers outside the workspace: those not found, or on another workspace.
     *
     * @param list<string> $containerIds
     *
     * @return list<string>
     */
    public function foreignContainers(ProviderCredential $credential, string $workspaceId, array $containerIds): array
    {
        return array_values(array_filter($containerIds, fn (string $id): bool => $this->workspaceOf($credential, $id) !== $workspaceId));
    }

    /**
     * The workspace's active members with their role (`memberships`: admin, normal, observer). Trello gives no e-mail
     * address, so people are matched by name and by their Trello id. One call: Trello does not page memberships.
     */
    public function fetchPeople(ProviderCredential $credential, string $workspaceId, ?string $cursor = null): RemotePersonPage
    {
        if ($cursor !== null) {
            return new RemotePersonPage([]);
        }
        $data   = $this->get($credential, sprintf('organizations/%s/memberships', $this->checkId($workspaceId)), ['filter' => 'active', 'member' => 'true', 'member_fields' => 'fullName,username']);
        $people = [];
        foreach ($this->rows($data, 'memberships') as $row) {
            $ref = $this->mapper->person($row['member'] ?? null);
            if (!$ref instanceof RemotePersonRef) {
                continue;
            }
            $role = match ($this->string($row['memberType'] ?? null)) {
                'admin'    => RemoteRole::Admin,
                'observer' => RemoteRole::Guest,
                default    => RemoteRole::Member,
            };
            $people[$ref->providerUserId] = new RemotePerson($ref->providerUserId, $ref->name, null, $role);
        }

        return new RemotePersonPage(array_values($people));
    }

    /** Trello has no tracked time: the token reads its own (member mode), with the token user's id. */
    public function timeAccess(ProviderCredential $credential, string $workspaceId): TimeAccess
    {
        $me = $this->get($credential, 'members/me', ['fields' => 'id']);

        return new TimeAccess(TimeAccessMode::Member, $this->mapper->id($me['id'] ?? null));
    }

    /** One card with its files, checklists and members (`GET cards/{id}`); null when it is gone. */
    public function fetchTaskDetail(ProviderCredential $credential, string $taskId): ?RemoteTask
    {
        $card = $this->getOrNull($credential, sprintf('cards/%s', $this->checkId($taskId)), TrelloCardMapper::CARD_QUERY);
        if ($card === null) {
            return null;
        }
        $listId = $this->mapper->id($card['idList'] ?? null);
        $list   = $listId === null ? null : $this->list($credential, $listId);

        return $this->mapper->task($card, $list === null ? [] : [$list['id'] => ['name' => $list['name'], 'position' => 0]]);
    }

    /** A board (`f:<id>`) or a list (its id) as a source; null for anything else. */
    public function findSource(ProviderCredential $credential, string $containerId): ?RemoteSource
    {
        $location = RemoteLocation::fromContainerId($containerId);
        if (!$location instanceof RemoteLocation || $location->kind === RemoteLocationKind::Space) {
            return null;
        }
        if ($location->kind === RemoteLocationKind::Folder) {
            $board = $this->board($credential, $location->id);

            return $board === null ? null : new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, $board['id']), $board['name'], $board['workspaceId'], $board['path'], $board['listCount'], null, $board['description']);
        }
        $list = $this->list($credential, $location->id);

        return $list === null ? null : new RemoteSource(RemoteLocation::list($list['id']), $list['name'], null, $list['path'], 1);
    }

    public function fetchSourceTasks(ProviderCredential $credential, RemoteSource $source, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        return $this->fetchTasks($credential, $this->sourceId($source), $updatedSince, $cursor);
    }

    public function existingSourceTaskIds(ProviderCredential $credential, RemoteSource $source): iterable
    {
        return $this->existingTaskIds($credential, $this->sourceId($source));
    }

    /** The statuses of the source: a board's open lists in Trello's order; a list is its own status. */
    public function listStatuses(ProviderCredential $credential, RemoteSource $source): array
    {
        $id             = $this->sourceId($source);
        [$kind, $plain] = $this->target($id);
        if ($kind === 'list') {
            $list = $this->list($credential, $plain);

            return $list === null ? [] : [new RemoteStatus($list['name'], null, null, 0)];
        }
        $statuses = [];
        foreach ($this->boardLists($credential, $plain, 'open') as $index => $list) {
            $statuses[] = new RemoteStatus($list['name'], null, null, $index);
        }

        return $statuses;
    }

    /**
     * The board of a pasted Trello address (no network call; `https://trello.com/b/<short link>[/name]` only, no
     * credentials or port) as `f:<short link>`; a card or any other address gives null.
     */
    public function resolveListFromUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || !in_array(strtolower($parts['host'] ?? ''), ['trello.com', 'www.trello.com'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        if (preg_match('#^/b/([A-Za-z0-9]{8})(?:/[^/]*)?/?$#D', $parts['path'] ?? '', $match) === 1) {
            return self::BOARD_PREFIX . $match[1];
        }

        return null;
    }

    /**
     * Boards whose name contains the query (`GET search`, one call), selectable as `f:<id>`.
     */
    public function searchLists(ProviderCredential $credential, string $query, int $limit = 20): array
    {
        $needle = $this->fold($query);
        $data   = $this->get($credential, 'search', ['query' => mb_strcut(trim($query), 0, 100, 'UTF-8'), 'modelTypes' => 'boards', 'board_fields' => 'name,closed', 'boards_limit' => max(1, min(50, $limit)), 'partial' => 'true']);
        $found  = [];
        foreach ($this->rows($data['boards'] ?? null, 'boards') as $board) {
            $id = $this->mapper->id($board['id'] ?? null);
            if ($id !== null && ($board['closed'] ?? false) !== true && ($needle === '' || str_contains($this->fold($this->name($board, 'name', 'name', $id)), $needle))) {
                $found[] = new RemoteContainer(self::BOARD_PREFIX . $id, $this->name($board, 'name', 'name', $id), ContainerType::Folder, null, true, true);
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

    /**
     * The download address of an uploaded file: the card's own download path on `api.trello.com`, read with the credential
     * and without following the redirect — its `Location` is returned when it is an https address on the attachment
     * allow-list; an answer without a redirect, or to another host, gives null. Any other address (an external image of a
     * description) is returned unchanged and downloaded without the credential. The path is built from the validated card
     * and attachment ids; the answer's address is never called with the credential.
     * Unconfirmed against the live API (the redirect to Trello's attachment storage); validated by Beacon (spec 195 T012).
     */
    public function resolveAttachmentUrl(ProviderCredential $credential, RemoteAttachment $attachment): ?string
    {
        if (preg_match(TrelloCardMapper::UPLOAD_URL_PATTERN, $attachment->url, $match) !== 1 || $match[2] !== $attachment->id || $match[3] === '.' || $match[3] === '..') {
            return $attachment->url;
        }
        $location = $this->http->redirectLocation(sprintf('%s/cards/%s/attachments/%s/download/%s', self::BASE_URL, $match[1], $match[2], $match[3]), [], ['Authorization' => TrelloAuthorization::header($credential)], $this->budgetKey($credential));
        $host     = $location === null ? null : parse_url($location, PHP_URL_HOST);
        if (!is_string($host) || !str_starts_with((string) $location, 'https://') || !HostAllowlist::allows($this->attachmentHosts, $host)) {
            return null;
        }

        return $location;
    }

    /**
     * A board by id or short link: id, name, workspace id, breadcrumb (the workspace's name), open list count, description.
     *
     * @return array{id: string, name: string, workspaceId: string|null, path: list<string>, listCount: int|null, description: string|null}|null
     */
    private function board(ProviderCredential $credential, string $boardId): ?array
    {
        if (preg_match(self::ID_PATTERN, $boardId) !== 1 && preg_match(TrelloCardMapper::SHORT_LINK_PATTERN, $boardId) !== 1) {
            return null;
        }
        $board = $this->getOrNull($credential, sprintf('boards/%s', $boardId), ['fields' => 'name,desc,closed,idOrganization', 'lists' => 'open', 'list_fields' => 'name']);
        $id    = $board === null ? null : $this->mapper->id($board['id'] ?? null);
        if ($board === null || $id === null || ($board['closed'] ?? false) === true) {
            return null;
        }
        $workspace   = $this->mapper->id($board['idOrganization'] ?? null);
        $description = $this->sanitizer->markdown($this->string($board['desc'] ?? null), 2000);

        return [
            'id'          => $id,
            'name'        => $this->name($board, 'name', 'name', $id),
            'workspaceId' => $workspace,
            'path'        => $this->workspacePath($credential, $workspace),
            'listCount'   => is_array($board['lists'] ?? null) ? count($board['lists']) : null,
            'description' => $description !== '' ? $description : null,
        ];
    }

    /**
     * An open list by id, with its board: id, name, board id, breadcrumb (the board's name); null when it is gone or
     * archived.
     *
     * @return array{id: string, name: string, boardId: string, path: list<string>}|null
     */
    private function list(ProviderCredential $credential, string $listId): ?array
    {
        if (preg_match(self::ID_PATTERN, $listId) !== 1) {
            return null;
        }
        $list    = $this->getOrNull($credential, sprintf('lists/%s', $listId), ['fields' => 'name,closed,idBoard', 'board' => 'true', 'board_fields' => 'name']);
        $id      = $list === null ? null : $this->mapper->id($list['id'] ?? null);
        $boardId = $list === null ? null : $this->mapper->id($list['idBoard'] ?? null);
        if ($list === null || $id === null || $boardId === null || ($list['closed'] ?? false) === true) {
            return null;
        }
        $board = is_array($list['board'] ?? null) ? $this->line($list['board']['name'] ?? null, 255) : '';

        return ['id' => $id, 'name' => $this->name($list, 'name', 'name', $id), 'boardId' => $boardId, 'path' => $board !== '' ? [$board] : []];
    }

    /**
     * The lists of a board in Trello's order (`pos`), as `{id, name}`; `$filter` is `open` or `all`.
     *
     * @return list<array{id: string, name: string}>
     */
    private function boardLists(ProviderCredential $credential, string $boardId, string $filter): array
    {
        $rows = $this->rows($this->get($credential, sprintf('boards/%s/lists', $this->checkId($boardId)), ['filter' => $filter, 'fields' => 'name,pos']), 'lists');
        usort($rows, static fn (array $a, array $b): int => (is_numeric($a['pos'] ?? null) ? (float) $a['pos'] : INF) <=> (is_numeric($b['pos'] ?? null) ? (float) $b['pos'] : INF));
        $lists = [];
        foreach ($rows as $row) {
            $id = $this->mapper->id($row['id'] ?? null);
            if ($id !== null && count($lists) < self::MAX_CONTAINERS) {
                $lists[] = ['id' => $id, 'name' => $this->name($row, 'name', 'name', $id)];
            }
        }

        return $lists;
    }

    /**
     * The lists a card read gives as statuses: id => name and position (a board's lists in order, archived ones too; a
     * list source: the list itself).
     *
     * @return array<string, array{name: string, position: int}>
     */
    private function statusLists(ProviderCredential $credential, string $kind, string $id): array
    {
        $lists = [];
        if ($kind === 'board') {
            foreach ($this->boardLists($credential, $id, 'all') as $index => $list) {
                $lists[$list['id']] = ['name' => $list['name'], 'position' => $index];
            }

            return $lists;
        }
        $list = $this->list($credential, $id);
        if ($list !== null) {
            $lists[$list['id']] = ['name' => $list['name'], 'position' => 0];
        }

        return $lists;
    }

    /**
     * @return list<string> the workspace's name as a breadcrumb; empty without a workspace or when it cannot be read
     */
    private function workspacePath(ProviderCredential $credential, ?string $workspaceId): array
    {
        if ($workspaceId === null) {
            return [];
        }
        $workspace = $this->getOrNull($credential, sprintf('organizations/%s', $workspaceId), ['fields' => 'displayName,name']);
        $name      = $workspace === null ? '' : $this->name($workspace, 'displayName', 'name', '');

        return $name !== '' ? [$name] : [];
    }

    /**
     * `board` or `list` and the plain id of a container id the sync stores (`f:<24 hex>` or `<24 hex>`).
     *
     * @return array{0: 'board'|'list', 1: string}
     */
    private function target(string $containerId): array
    {
        $board = $this->boardOf($containerId);
        if ($board !== null) {
            return ['board', $board];
        }
        if (preg_match(self::ID_PATTERN, $containerId) === 1) {
            return ['list', $containerId];
        }

        throw new ProviderException(ProviderErrorCode::NotFound);
    }

    private function boardOf(string $containerId): ?string
    {
        if (str_starts_with($containerId, self::BOARD_PREFIX) && preg_match(self::ID_PATTERN, substr($containerId, 2)) === 1) {
            return substr($containerId, 2);
        }

        return null;
    }

    private function cardsPath(string $kind, string $id, bool $archivedToo): string
    {
        return $kind === 'board' ? sprintf('boards/%s/cards/%s', $id, $archivedToo ? 'all' : 'open') : sprintf('lists/%s/cards', $id);
    }

    private function sourceId(RemoteSource $source): string
    {
        return match ($source->location->kind) {
            RemoteLocationKind::List   => $source->location->id,
            RemoteLocationKind::Folder => self::BOARD_PREFIX . $source->location->id,
            RemoteLocationKind::Space  => throw new ProviderException(ProviderErrorCode::NotFound),
        };
    }

    /** A stored cursor (a card id): anything else is refused. */
    private function cursor(string $cursor): string
    {
        if (preg_match(self::ID_PATTERN, $cursor) !== 1) {
            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }

        return $cursor;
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
     * An answer, or null when Trello says the resource is gone (404 / 410) or the token may not see it (a board it cannot
     * read answers 401 / 404; 403 stays an error).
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
     * One GET on the constant base address, with the Authorization header and the token's shared budget. The key and the
     * token are never part of the address or its query.
     *
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    private function get(ProviderCredential $credential, string $path, array $query = []): array
    {
        return $this->http->getJson(self::BASE_URL . '/' . $path, $query, ['Authorization' => TrelloAuthorization::header($credential)], $this->budgetKey($credential));
    }

    /** The token's budget key: the connection reference, never the token or the key. */
    private function budgetKey(ProviderCredential $credential): string
    {
        return self::ID . ':' . $credential->connectionRef;
    }

    /**
     * The array rows of a list answer (Trello answers collections with a JSON list). An answer that is not a list (an
     * error body with a 2xx status, a missing collection) is refused, so a partial answer never looks complete; a row
     * that is not an object is skipped and logged.
     *
     * @return list<array<mixed>>
     */
    private function rows(mixed $data, string $what): array
    {
        if (!is_array($data) || !array_is_list($data)) {
            $this->unexpected($what, is_array($data) ? $data : []);

            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }
        $rows = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            } else {
                $this->unexpected($what . '[]', $data);
            }
        }

        return $rows;
    }

    /**
     * An answer that does not have the expected shape: logged at debug level with its keys only (control characters
     * removed, each cut to 64 bytes, at most 30), never a value.
     *
     * @param array<mixed> $data
     */
    private function unexpected(string $what, array $data): void
    {
        $this->logger->debug('TaskBoard sync: unexpected Trello answer shape', [
            'bundle'   => 'nowo_task_board',
            'provider' => self::ID,
            'field'    => $what,
            'keys'     => array_map(
                static fn (int|string $key): string => mb_strcut((string) preg_replace('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', '', (string) $key), 0, 64, 'UTF-8'),
                array_slice(array_keys($data), 0, 30),
            ),
        ]);
    }

    /**
     * One clean line of `$row[$key]`, else `$row[$fallbackKey]`, else `$default`.
     *
     * @param array<mixed> $row
     */
    private function name(array $row, string $key, string $fallbackKey, string $default): string
    {
        return $this->line($row[$key] ?? null, 255) ?: $this->line($row[$fallbackKey] ?? null, 255) ?: $default;
    }

    private function checkId(string $id): string
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new ProviderException(ProviderErrorCode::NotFound);
        }

        return $id;
    }

    private function line(mixed $value, int $maxBytes): string
    {
        return $this->sanitizer->line($this->string($value), $maxBytes);
    }

    private function string(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }
}
