<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Generator;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use function array_filter;
use function array_flip;
use function array_intersect;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function ceil;
use function count;
use function ctype_digit;
use function in_array;
use function intdiv;
use function is_array;
use function is_int;
use function is_numeric;
use function is_object;
use function is_scalar;
use function is_string;
use function json_decode;
use function ksort;
use function max;
use function mb_strlen;
use function mb_strtolower;
use function mb_substr;
use function method_exists;
use function min;
use function preg_match;
use function sort;
use function str_contains;
use function strcmp;
use function strtoupper;
use function strval;
use function trim;
use function usort;

use const SORT_STRING;

/**
 * Since 2.13.0 (Beacon D-20261112-01): {@see MultiBoardTaskListInterface} over the bundle's tables. Each call asks the
 * provider once, loads the scope's boards in one query, keeps those `canViewBoard()` allows (defense in depth) and then
 * reads the tasks of exactly those boards. Stateless: every value lives in the call (FrankenPHP worker mode).
 *
 * Since 3.29.0 it also implements {@see MultiBoardTaskHierarchyInterface} (the task tree, Beacon spec 326 §1), and
 * since 3.32.0 {@see MultiBoardLabelFacetInterface} (the label facet with its truncation flag, spec 326 B).
 */
final readonly class MultiBoardTaskList implements MultiBoardLabelFacetInterface
{
    /** Tasks per query of an export or a label scan. */
    public const BATCH = 500;

    /**
     * Since 3.29.0: with a label filter and `topLevelOnly`, the most matching tasks whose tree is followed (an IN list);
     * past it the page says `partial`.
     */
    public const LABEL_MATCH_MAX = 1000;

    /** Since 3.29.0: a task code in the search, `<PREFIX>-<n>` (the prefix as `TaskBoard::NUMBER_PREFIX_PATTERN`, any case). */
    private const PREFIX_SEARCH = '/^([A-Za-z][A-Za-z0-9_-]{0,15})-(\d{1,9})$/D';

    /** Since 3.29.0: the longest task id `children()` looks up (the bundle's ids are 36-character UUIDs). */
    private const MAX_TASK_ID_LENGTH = 64;

    /**
     * @param class-string $userClass `user_class`
     * @param int $maxBoards `multi_board.max_boards`: boards of a scope beyond it are left out (logged)
     * @param int $scanMaxRows `multi_board.scan_max_rows`: the most tasks a label filter reads
     * @param int $exportMaxRows `multi_board.export.max_rows`
     */
    public function __construct(
        private MultiBoardScopeProviderInterface $scopeProvider,
        private TaskBoardResourceAccessChecker $resourceAccessChecker,
        private DoctrineMultiBoardTaskQuery $query,
        private EntityManagerInterface $entityManager,
        private string $userClass,
        private int $maxBoards = 500,
        private int $scanMaxRows = 10000,
        private int $exportMaxRows = 5000,
        private ClockInterface $clock = new NativeClock(),
        private LoggerInterface $logger = new NullLogger(),
        // Since audit NI-3: with tenancy, each board's tenant must resolve for the viewer, as the Task API requires.
        private ?TaskBoardTenantContext $tenantContext = null,
        // Since audit NI-4: the signed-in user, whose manage roles apply only when the viewer is that user.
        private ?TokenStorageInterface $tokenStorage = null,
        // Since 2.15.0 (database.user_reference).
        private ?TaskBoardUsers $users = null,
        // Since 3.3.0: the tasks' native custom field values (the export's Custom fields column).
        private ?TaskCustomFieldManager $customFields = null,
        // Since 3.29.0: `max_subtask_depth`; the tree queries follow min(it ?? 7, 10) levels.
        private ?int $maxSubtaskDepth = null,
        // Since 3.29.0: the most matching sub-tasks one page follows up the tree (past it the page says `partial`).
        private int $maxPaths = MultiBoardQueryContext::MAX_PATHS,
    ) {
    }

    public function boards(MultiBoardViewer $viewer): array
    {
        return array_values($this->resolve($viewer));
    }

    public function page(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter, int $page, int $perPage): MultiBoardTaskPage
    {
        $perPage = max(1, $perPage);
        $page    = max(1, $page);
        $boards  = $this->resolve($viewer);
        if ($boards === []) {
            return new MultiBoardTaskPage([], 0, 1, $perPage, [], [], []);
        }

        [$filter, $ids, $assigneeIds] = $this->narrow($filter, $boards);
        $now                          = $this->now();
        $assignees                    = $this->people($assigneeIds);
        $columns                      = $this->columns($boards);
        $context                      = $this->context($boards, $ids, $filter, $columns, $assignees, $filter->topLevelOnly);

        if ($filter->topLevelOnly) {
            return $this->treePage($boards, $ids, $filter, $context, $columns, $assignees, $page, $perPage, $now);
        }

        if ($filter->label === null) {
            $total = $this->query->count($ids, $filter, $now, $context);
            $page  = min($page, max(1, (int) ceil($total / $perPage)));
            $raw   = $this->query->rows($ids, $filter, $now, ($page - 1) * $perPage, $perPage, $context);

            return new MultiBoardTaskPage($this->toRows($raw, $boards, $now, $columns, counts: $this->subtaskCounts($raw, $ids, $now)), $total, $page, $perPage, array_values($boards), $assignees, $columns['names']);
        }

        // A label filter: tags are a JSON column no portable query can search, so the matching tasks are read in batches
        // (at most scan_max_rows) and compared here; the requested page and the last page are kept on the way.
        $window = [];
        $tail   = [];
        $total  = 0;
        $start  = ($page - 1) * $perPage;
        foreach ($this->scan($ids, $filter, $now, true, $context) as $row) {
            if ($start <= $total && $total < $start + $perPage) {
                $window[] = $row;
            }
            $tail[] = $row;
            if (count($tail) > $perPage) {
                $tail = array_slice($tail, 1);
            }
            ++$total;
        }
        $last = max(1, (int) ceil($total / $perPage));
        if ($page > $last) {
            $page   = $last;
            $window = $total === 0 ? [] : array_slice($tail, -(($total - 1) % $perPage + 1));
        }

        return new MultiBoardTaskPage($this->toRows($window, $boards, $now, $columns, counts: $this->subtaskCounts($window, $ids, $now)), $total, $page, $perPage, array_values($boards), $assignees, $columns['names'], $this->query->count($ids, $filter, $now, $context) > $this->scanMaxRows);
    }

    public function children(MultiBoardViewer $viewer, string $parentId, MultiBoardTaskFilter $filter): array
    {
        return $this->childrenPage($viewer, $parentId, $filter)->rows;
    }

    public function childrenPage(MultiBoardViewer $viewer, string $parentId, MultiBoardTaskFilter $filter): MultiBoardTaskChildren
    {
        if ($parentId === '' || mb_strlen($parentId) > self::MAX_TASK_ID_LENGTH) {
            return new MultiBoardTaskChildren();
        }
        $boards = $this->resolve($viewer);
        if ($boards === []) {
            return new MultiBoardTaskChildren();
        }

        [$filter, $ids, $assigneeIds] = $this->narrow($filter, $boards);
        $now                          = $this->now();
        $columns                      = $this->columns($boards);
        $people                       = $filter->sort === 'assignee' ? $this->people($assigneeIds) : [];
        $context                      = $this->context($boards, $ids, $filter, $columns, $people);
        [$matchIds, , $scanPartial]   = $filter->label !== null ? $this->labelMatches($ids, $filter, $now, $context) : [null, 0, false];
        if ($matchIds === []) {
            return new MultiBoardTaskChildren(capped: $scanPartial);
        }
        // The cross-board boards are read only once there is something to follow (audit ZQV-I3).
        $context = $this->context($boards, $ids, $filter, $columns, $people, true);

        // One query: the matching tasks below the parent with their ancestors. A parent the viewer may not read is never
        // a live ancestor (the joins follow the readable boards only), so it has no chain: [] with the same queries as a
        // parent that does not exist.
        $chains   = $this->query->paths($ids, $filter, $now, $context, [$parentId], $matchIds);
        $tree     = $this->tree($chains);
        $childIds = array_map(strval(...), array_keys($tree[$parentId] ?? []));
        if ($childIds === []) {
            return new MultiBoardTaskChildren();
        }

        $raw = $this->query->rowsOf($ids, $childIds, $filter, $now, $context, self::MAX_CHILDREN);

        // Since 3.30.0 (audits ZQP-L2, ZQV-L2): a cap that cut the list, or a label scan that stopped, is said, never silent.
        return new MultiBoardTaskChildren(
            $this->toRows($raw, $boards, $now, $columns, $this->hierarchy($raw, $ids, $filter, $now, $context, $matchIds, $tree)),
            count($childIds) > self::MAX_CHILDREN || count($chains) >= $context->pathMax || $scanPartial,
        );
    }

    public function labels(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter, ?string $contains = null, int $limit = self::DEFAULT_LABELS): array
    {
        return $this->labelFacet($viewer, $filter, $contains, $limit)->labels;
    }

    /**
     * Since 3.32.0: the scan reads at most `scan_max_rows` tasks; its last batch asks for one task more, so a stop with
     * matching tasks left is told without another query.
     */
    public function labelFacet(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter, ?string $contains = null, int $limit = self::DEFAULT_LABELS): MultiBoardLabelFacet
    {
        $limit  = max(1, min($limit, self::MAX_LABELS));
        $boards = $this->resolve($viewer);
        if ($boards === []) {
            return new MultiBoardLabelFacet();
        }

        [$filter, $ids] = $this->narrow($filter, $boards);
        $now            = $this->now();
        $context        = $this->context($boards, $ids, $filter);
        $contains       = $contains !== null ? mb_strtolower(mb_substr(trim($contains), 0, 100)) : '';
        /** @var array<string, string> $labels lower-case => first spelling met */
        $labels  = [];
        $scanned = 0;
        $more    = false;
        for ($offset = 0; $offset < $this->scanMaxRows; $offset += self::BATCH) {
            $size  = min(self::BATCH, $this->scanMaxRows - $offset);
            $last  = $offset + $size >= $this->scanMaxRows;
            $batch = $this->query->tags($ids, $filter, $now, $context, $offset, $last ? $size + 1 : $size);
            if (count($batch) > $size) {
                // The one task past scan_max_rows: matching tasks are left, it is not read.
                $more  = true;
                $batch = array_slice($batch, 0, $size);
            }
            $scanned += count($batch);
            foreach ($batch as $tags) {
                foreach ($this->tagsOf($tags) as $label) {
                    $key = mb_strtolower($label);
                    if ($contains === '' || str_contains($key, $contains)) {
                        $labels[$key] ??= $label;
                    }
                }
            }
            if (count($batch) < $size) {
                break;
            }
        }
        ksort($labels, SORT_STRING);

        return new MultiBoardLabelFacet(array_slice(array_values($labels), 0, $limit), $more || count($labels) > $limit, $scanned);
    }

    /**
     * Since 3.29.0: a `topLevelOnly` page. Two counts (the rows: matching top-level tasks and context parents; the matches
     * at any level), the page, then {@see self::hierarchy()}: a fixed number of queries whatever the page or the scope
     * holds. With a label filter the matches come from the bounded scan (at most {@see self::LABEL_MATCH_MAX} followed).
     *
     * @param array<string, MultiBoardBoard> $boards
     * @param list<string> $ids
     * @param array{names: list<string>, types: array<string, ColumnType>, colors: array<string, string|null>, open: list<string>, closed: list<string>} $columns
     * @param list<MultiBoardPerson> $assignees
     */
    private function treePage(array $boards, array $ids, MultiBoardTaskFilter $filter, MultiBoardQueryContext $context, array $columns, array $assignees, int $page, int $perPage, DateTimeImmutable $now): MultiBoardTaskPage
    {
        $matchIds = null;
        $partial  = false;
        if ($filter->label !== null) {
            [$matchIds, $matchCount, $partial] = $this->labelMatches($ids, $filter, $now, $context);
        } else {
            $matchCount = $this->query->count($ids, $filter, $now, $context);
        }

        // Since 3.30.0 (audit ZQP-L1): a match deeper than the tree follows cannot bring its top-level task back: partial.
        $deep  = $matchCount > 0 && $matchIds !== [] && $this->query->hasDeepMatch($ids, $filter, $now, $context, $matchIds);
        $total = $matchIds === [] ? 0 : $this->query->countTopLevel($ids, $filter, $now, $context, $matchIds);
        $page  = min($page, max(1, (int) ceil($total / $perPage)));
        $raw   = $total === 0 ? [] : $this->query->topLevelRows($ids, $filter, $now, $context, $matchIds, ($page - 1) * $perPage, $perPage);
        $tree  = $raw === [] ? null : $this->hierarchy($raw, $ids, $filter, $now, $context, $matchIds);
        $rows  = $tree === null ? [] : $this->toRows($raw, $boards, $now, $columns, $tree);

        // A short count is never silent: the label cap, a stopped scan, the path cap, or (3.30.0) a match too deep.
        return new MultiBoardTaskPage($rows, $total, $page, $perPage, array_values($boards), $assignees, $columns['names'], $partial || $deep || ($tree['capped'] ?? false), $matchCount);
    }

    /**
     * Since 3.29.0: the hierarchy fields of some rows, in at most three queries: which of them match, their direct
     * sub-tasks (counted on the boards of the query only), and the paths to their matching sub-tasks (reused when the
     * caller already read them).
     *
     * @param list<array<string, mixed>> $raw
     * @param list<string> $ids
     * @param list<string>|null $matchIds
     * @param array<string, array<string, true>>|null $tree
     *
     * @return array{matching: array<string, int>, counts: array<string, int>, tree: array<string, array<string, true>>, capped: bool}
     */
    private function hierarchy(array $raw, array $ids, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context, ?array $matchIds, ?array $tree = null): array
    {
        $rowIds = array_map(static fn (array $row): string => (string) $row['taskId'], $raw);
        $capped = false;
        if ($tree === null) {
            $chains = $this->query->paths($ids, $filter, $now, $context, $rowIds, $matchIds);
            $tree   = $this->tree($chains);
            $capped = count($chains) >= $context->pathMax;
        }

        return [
            'matching' => array_flip($matchIds === null ? $this->query->matchingIds($ids, $filter, $now, $context, $rowIds) : array_values(array_intersect($rowIds, $matchIds))),
            'counts'   => $this->query->childCounts($ids, $rowIds, $now),
            'tree'     => $tree,
            'capped'   => $capped,
        ];
    }

    /**
     * Since 3.32.0 (Beacon spec 326 B, G2): the direct sub-task counts of a flat page's rows, in the one grouped query the
     * tree uses (live sub-tasks on the boards of the query only); none for an empty page.
     *
     * @param list<array<string, mixed>> $raw
     * @param list<string> $ids
     *
     * @return array<string, int>
     */
    private function subtaskCounts(array $raw, array $ids, DateTimeImmutable $now): array
    {
        return $raw === [] ? [] : $this->query->childCounts($ids, array_map(static fn (array $row): string => (string) $row['taskId'], $raw), $now);
    }

    /**
     * Since 3.29.0: from the chains `[task, parent, grandparent, ...]` of the matching tasks, the direct sub-tasks of each
     * ancestor that match or lead to a match.
     *
     * @param list<list<string|null>> $chains
     *
     * @return array<string, array<string, true>> task id => ids of its sub-tasks on a path
     */
    private function tree(array $chains): array
    {
        $tree = [];
        foreach ($chains as $chain) {
            $levels = count($chain);
            for ($level = 1; $level < $levels && $chain[$level] !== null; ++$level) {
                $tree[$chain[$level]][(string) $chain[$level - 1]] = true;
            }
        }

        return $tree;
    }

    /**
     * Since 3.29.0: the tasks that carry the filter's label (the bounded scan), at most {@see self::LABEL_MATCH_MAX}; how
     * many matched; whether the result is partial (the scan stopped at `scan_max_rows`, or more matched than are followed).
     *
     * @param list<string> $ids
     *
     * @return array{list<string>, int, bool}
     */
    private function labelMatches(array $ids, MultiBoardTaskFilter $filter, DateTimeImmutable $now, MultiBoardQueryContext $context): array
    {
        $matchIds = [];
        $count    = 0;
        foreach ($this->scan($ids, $filter, $now, true, $context) as $row) {
            ++$count;
            if (count($matchIds) < self::LABEL_MATCH_MAX) {
                $matchIds[] = (string) $row['taskId'];
            }
        }

        return [$matchIds, $count, $count > self::LABEL_MATCH_MAX || $this->query->count($ids, $filter, $now, $context) > $this->scanMaxRows];
    }

    public function workload(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter): MultiBoardWorkload
    {
        $boards = $this->resolve($viewer);
        if ($boards === []) {
            return new MultiBoardWorkload([], [], [], []);
        }

        [$filter, $ids, $assigneeIds] = $this->narrow($filter, $boards);
        $now                          = $this->now();
        $context                      = $this->context($boards, $ids, $filter);
        $partial                      = false;
        /** @var array<string, array{open: int, overdue: int, done: int, estimate: int, logged: int}> $totals keyed by user id, '' = unassigned */
        $totals = [];
        if ($filter->label === null) {
            foreach ($this->query->workload($ids, $filter, $now, $context) as $row) {
                $totals[$row['userId'] === null ? '' : (string) $row['userId']] = [
                    'open'     => $this->int($row['openCount']),
                    'overdue'  => $this->int($row['overdueCount']),
                    'done'     => $this->int($row['doneCount']),
                    'estimate' => $this->int($row['estimate']),
                    'logged'   => intdiv($this->int($row['logged']), 60),
                ];
            }
        } else {
            $batch = [];
            foreach ($this->scan($ids, $filter, $now, false, $context) as $row) {
                $batch[] = $row;
                if (count($batch) === self::BATCH) {
                    $this->addWorkload($totals, $batch, $now);
                    $batch = [];
                }
            }
            $this->addWorkload($totals, $batch, $now);
            $partial = $this->query->count($ids, $filter->withAllStatuses(), $now, $context) > $this->scanMaxRows;
        }

        $labels = $this->query->people(array_values(array_filter(array_map(strval(...), array_keys($totals)), static fn (string $id): bool => $id !== '')));
        $rows   = [];
        foreach ($totals as $userId => $total) {
            $userId = (string) $userId;
            $rows[] = new MultiBoardWorkloadRow(
                $userId === '' ? null : new MultiBoardPerson($userId, $labels[$userId] ?? $userId),
                $total['open'],
                $total['overdue'],
                $total['done'],
                $total['estimate'],
                $total['logged'],
            );
        }
        usort($rows, static function (MultiBoardWorkloadRow $a, MultiBoardWorkloadRow $b): int {
            if ((!$a->person instanceof MultiBoardPerson) !== (!$b->person instanceof MultiBoardPerson)) {
                return $a->person instanceof MultiBoardPerson ? -1 : 1;
            }

            return [$b->open, $b->overdue, mb_strtolower($a->person->label ?? '')] <=> [$a->open, $a->overdue, mb_strtolower($b->person->label ?? '')];
        });

        return new MultiBoardWorkload($rows, array_values($boards), $this->people($assigneeIds), $this->columns($boards)['names'], $partial);
    }

    public function export(MultiBoardViewer $viewer, MultiBoardTaskFilter $filter, ?int $maxRows = null): ?MultiBoardExportRows
    {
        $boards = $this->resolve($viewer);
        if ($boards === []) {
            return null;
        }

        [$filter, $ids, $assigneeIds] = $this->narrow($filter, $boards);
        $now                          = $this->now();
        $maxRows                      = max(1, $maxRows ?? $this->exportMaxRows);
        // Since 3.29.0: the column types and colours of the rows, and the assignee order of the `assignee` sort.
        $columns  = $this->columns($boards);
        $context  = $this->context($boards, $ids, $filter, $columns, $filter->sort === 'assignee' ? $this->people($assigneeIds) : []);
        $matching = $this->query->count($ids, $filter, $now, $context);
        // Audit NI-2: with a label filter only the first scan_max_rows tasks are compared, so the export may miss matches.
        $partial = $filter->label !== null && $matching > $this->scanMaxRows;
        if ($filter->label !== null) {
            // A first pass counts the matches, so the truncation header is right before the body is sent (audit NI-7:
            // a label export reads up to scan_max_rows tasks twice).
            $matching = 0;
            foreach ($this->scan($ids, $filter, $now, true, $context) as $ignored) {
                ++$matching;
            }
        }

        return new MultiBoardExportRows(function () use ($ids, $filter, $now, $boards, $maxRows, $columns, $context): Generator {
            $written = 0;
            $batch   = [];
            $source  = $filter->label === null ? $this->plain($ids, $filter, $now, $maxRows, $context) : $this->scan($ids, $filter, $now, true, $context);
            foreach ($source as $row) {
                $batch[] = $row;
                ++$written;
                if (count($batch) === self::BATCH || $written === $maxRows) {
                    yield from $this->toRows($batch, $boards, $now, $columns);
                    $batch = [];
                }
                if ($written === $maxRows) {
                    return;
                }
            }
            yield from $this->toRows($batch, $boards, $now, $columns);
        }, $matching, $maxRows, $partial);
    }

    /**
     * The scope's boards the viewer may read, keyed by id, in the provider's order.
     *
     * @return array<string, MultiBoardBoard>
     */
    private function resolve(MultiBoardViewer $viewer): array
    {
        $scope = $this->scopeProvider->readableBoards($viewer);
        if ($scope->isEmpty()) {
            return [];
        }
        $user = $this->user($viewer->userId);
        if ($user === null) {
            return [];
        }

        $entries = $scope->entries;
        if (count($entries) > $this->maxBoards) {
            $this->logger->warning('TaskBoard multi-board scope capped', ['bundle' => 'nowo_task_board', 'boards' => count($entries), 'max_boards' => $this->maxBoards]);
            $entries = array_slice($entries, 0, $this->maxBoards);
        }

        $found = [];
        foreach ($this->query->boards(array_map(static fn (MultiBoardScopeEntry $entry): string => $entry->boardId, $entries)) as $board) {
            $found[$board->getId()] = $board;
        }

        $manageRoles = $this->isSignedIn($viewer->userId);
        $boards      = [];
        foreach ($entries as $entry) {
            $board = $found[$entry->boardId] ?? null;
            // Defense in depth: the bundle's own read check (creator, team, manage roles of the signed-in viewer only,
            // BOARD_ACCESS_CHECK listeners) and, with tenancy, the board's tenant.
            if ($board instanceof TaskBoard && $board->getId() === $entry->boardId && $this->ownsTenant($user, $board, $entry) && $this->resourceAccessChecker->canViewBoard($user, $board, $manageRoles)) {
                $boards[$entry->boardId] = new MultiBoardBoard($entry->boardId, $entry->label ?? $board->getName(), $board->getName(), $entry->tenantSlug, $board->getNumberPrefix());
            }
        }

        return $boards;
    }

    /**
     * Without tenancy, always. With tenancy (audit NI-3), the board needs a tenant the resolver gives this user (as
     * `TaskApiGuard`), and an entry's tenant slug must be that tenant's.
     */
    private function ownsTenant(object $user, TaskBoard $board, MultiBoardScopeEntry $entry): bool
    {
        if ($this->tenantContext?->isEnabled() !== true) {
            return true;
        }
        $key    = $board->getTenantKey();
        $tenant = $key !== null ? $this->tenantContext->tenantOfKey($key, $user) : null;

        return $tenant instanceof TaskBoardTenant && ($entry->tenantSlug === null || $entry->tenantSlug === $tenant->slug);
    }

    /** Whether the viewer is the signed-in user (audit NI-4: only then do the token's manage roles apply). */
    private function isSignedIn(string $userId): bool
    {
        $signedIn = $this->tokenStorage?->getToken()?->getUser();
        if (!is_object($signedIn) || !method_exists($signedIn, 'getId')) {
            return false;
        }
        $id = $signedIn->getId();

        return is_scalar($id) && (string) $id === $userId;
    }

    /** The user of the viewer's id; null for an id that names nobody (or cannot, e.g. text for an integer id). */
    private function user(string $userId): ?object
    {
        // Since 2.15.0: through user_directory with user_reference: id (exact match, user_class is no Doctrine entity).
        if ($this->users instanceof TaskBoardUsers && $this->users->idMode()) {
            return $this->users->find($userId);
        }
        $metadata = $this->entityManager->getClassMetadata($this->userClass);
        $type     = $metadata->getTypeOfField($metadata->getSingleIdentifierFieldName());
        if (in_array($type, ['integer', 'smallint', 'bigint'], true) && !ctype_digit($userId)) {
            return null;
        }

        $user = $this->entityManager->find($this->userClass, $userId);
        if (!is_object($user)) {
            return null;
        }
        $id = $this->entityManager->getUnitOfWork()->getSingleIdentifierValue($user);

        // Exact comparison (BUNDLES_FIX_RULES "Identifier columns"): a collation must not map one id to another user.
        return $id !== null && (string) $id === $userId ? $user : null;
    }

    /**
     * A board the viewer may not read is ignored, and so is an assignee who has no task on the readable boards (audit NI-1:
     * a crafted value, e.g. text for an integer user id, never reaches a query). Returns the filter, the boards the query
     * reads and the assignee ids of the scope (the filter choices).
     *
     * @param array<string, MultiBoardBoard> $boards
     *
     * @return array{MultiBoardTaskFilter, list<string>, list<string>}
     */
    private function narrow(MultiBoardTaskFilter $filter, array $boards): array
    {
        $scopeIds  = array_map(strval(...), array_keys($boards));
        $assignees = $this->query->assigneesOf($scopeIds);
        if ($filter->assigneeId !== null && $filter->assigneeId !== MultiBoardTaskFilter::UNASSIGNED && !in_array($filter->assigneeId, $assignees, true)) {
            $filter = $filter->withoutAssignee();
        }
        if ($filter->boardId !== null && isset($boards[$filter->boardId])) {
            return [$filter, [$filter->boardId], $assignees];
        }

        return [$filter->boardId !== null ? $filter->withoutBoard() : $filter, $scopeIds, $assignees];
    }

    /**
     * Matching rows without a label filter, batch by batch, at most `$limit`.
     *
     * @param list<string> $ids
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function plain(array $ids, MultiBoardTaskFilter $filter, DateTimeImmutable $now, int $limit, ?MultiBoardQueryContext $context = null): Generator
    {
        for ($offset = 0; $offset < $limit; $offset += self::BATCH) {
            $batch = $this->query->rows($ids, $filter, $now, $offset, min(self::BATCH, $limit - $offset), $context);
            yield from $batch;
            if (count($batch) < min(self::BATCH, $limit - $offset)) {
                return;
            }
        }
    }

    /**
     * Matching rows that carry the filter's label, from at most `scan_max_rows` rows read in batches.
     *
     * @param list<string> $ids
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function scan(array $ids, MultiBoardTaskFilter $filter, DateTimeImmutable $now, bool $withStatus, ?MultiBoardQueryContext $context = null): Generator
    {
        $wanted = mb_strtolower((string) $filter->label);
        $query  = $withStatus ? $filter : $filter->withAllStatuses()->withoutLabel();
        foreach ($this->plain($ids, $query, $now, $this->scanMaxRows, $context) as $row) {
            if (in_array($wanted, array_map(mb_strtolower(...), $this->tagsOf($row['tags'] ?? null)), true)) {
                yield $row;
            }
        }
    }

    /**
     * @param array<string, array{open: int, overdue: int, done: int, estimate: int, logged: int}> $totals
     * @param list<array<string, mixed>> $batch
     */
    private function addWorkload(array &$totals, array $batch, DateTimeImmutable $now): void
    {
        if ($batch === []) {
            return;
        }
        $assignees = $this->query->assigneeIds(array_map(static fn (array $row): string => (string) $row['taskId'], $batch));
        foreach ($batch as $row) {
            $completed = $this->date($row['completedAt'] ?? null) instanceof DateTimeImmutable;
            $due       = $this->date($row['dueAt'] ?? null);
            foreach ($assignees[(string) $row['taskId']] ?? [''] as $userId) {
                $totals[$userId] ??= ['open' => 0, 'overdue' => 0, 'done' => 0, 'estimate' => 0, 'logged' => 0];
                $totals[$userId]['open'] += $completed ? 0 : 1;
                $totals[$userId]['overdue'] += !$completed && $due instanceof DateTimeImmutable && $due < $now ? 1 : 0;
                $totals[$userId]['done'] += $completed ? 1 : 0;
                $totals[$userId]['estimate'] += $completed ? 0 : $this->int($row['estimatedMinutes'] ?? null);
                $totals[$userId]['logged'] += intdiv($this->int($row['totalTimeSeconds'] ?? null), 60);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $raw
     * @param array<string, MultiBoardBoard> $boards
     * @param array{names: list<string>, types: array<string, ColumnType>, colors: array<string, string|null>, open: list<string>, closed: list<string>} $columns
     * @param array{matching: array<string, int>, counts: array<string, int>, tree: array<string, array<string, true>>, capped: bool}|null $hierarchy
     *                                                                                                                                                since 3.29.0: the tree fields (null: their defaults)
     * @param array<string, int>|null $counts since 3.32.0: the direct sub-task counts of a flat page (null: not computed)
     *
     * @return list<MultiBoardTaskRow>
     */
    private function toRows(array $raw, array $boards, DateTimeImmutable $now, array $columns, ?array $hierarchy = null, ?array $counts = null): array
    {
        $counts ??= $hierarchy['counts'] ?? null;
        if ($raw === []) {
            return [];
        }
        $assignees = $this->query->assigneeIds(array_map(static fn (array $row): string => (string) $row['taskId'], $raw));
        $userIds   = [];
        foreach ($assignees as $ids) {
            foreach ($ids as $id) {
                $userIds[$id] = true;
            }
        }
        $labels = $this->query->people(array_map(strval(...), array_keys($userIds)));
        // Since 3.3.0: the native custom field values of the batch, in one query.
        $values = [];
        foreach ($this->customFields?->valuesOf(array_map(static fn (array $row): string => (string) $row['taskId'], $raw)) ?? [] as $taskId => $list) {
            foreach ($list as $value) {
                $values[$taskId][] = ['name' => $value->getField()->getName(), 'value' => $this->customFields->display($value)];
            }
        }

        $rows = [];
        foreach ($raw as $row) {
            $taskId = (string) $row['taskId'];
            // The query reads only these boards.
            $board     = $boards[(string) $row['boardId']];
            $due       = $this->date($row['dueAt'] ?? null);
            $completed = $this->date($row['completedAt'] ?? null);
            $priority  = $row['priority'] ?? null;
            $columnId  = isset($row['columnId']) && $row['columnId'] !== '' ? (string) $row['columnId'] : null;
            $onPath    = array_map(strval(...), array_keys($hierarchy['tree'][$taskId] ?? []));
            sort($onPath, SORT_STRING);
            $rows[] = new MultiBoardTaskRow(
                taskId: $taskId,
                number: is_numeric($row['number'] ?? null) ? (int) $row['number'] : null,
                title: (string) $row['title'],
                board: $board,
                columnName: is_string($row['columnName'] ?? null) ? $row['columnName'] : null,
                priority: $priority instanceof TaskPriority ? $priority : (TaskPriority::tryFrom(is_string($priority) ? $priority : '') ?? TaskPriority::Normal),
                startAt: $this->date($row['startAt'] ?? null),
                dueAt: $due,
                completedAt: $completed,
                estimatedMinutes: is_numeric($row['estimatedMinutes'] ?? null) ? (int) $row['estimatedMinutes'] : null,
                loggedMinutes: intdiv($this->int($row['totalTimeSeconds'] ?? null), 60),
                labels: $this->tagsOf($row['tags'] ?? null),
                assignees: array_map(static fn (string $id): MultiBoardPerson => new MultiBoardPerson($id, $labels[$id] ?? $id), $assignees[$taskId] ?? []),
                // Since 3.29.0: the query names the parent only when it is a live task of a board the viewer may read.
                parentId: isset($row['parentId']) && $row['parentId'] !== '' ? (string) $row['parentId'] : null,
                overdue: !$completed instanceof DateTimeImmutable && $due instanceof DateTimeImmutable && $due < $now,
                customFields: $values[$taskId] ?? [],
                subtaskCount: $counts[$taskId] ?? 0,
                subtaskMatchCount: count($onPath),
                matches: $hierarchy === null || isset($hierarchy['matching'][$taskId]),
                matchingChildIds: array_slice($onPath, 0, MultiBoardTaskRow::MAX_MATCHING_CHILD_IDS),
                columnType: $columnId !== null ? $columns['types'][$columnId] ?? null : null,
                columnColor: $columnId !== null ? $columns['colors'][$columnId] ?? null : null,
                hierarchyFilled: $counts !== null,
            );
        }

        return $rows;
    }

    /**
     * Since 3.29.0: the columns of the readable boards in one query: the filter's column names (case-insensitive, first
     * spelling), each column's type as its board resolves it ({@see ColumnTypes::ofValues()}) and colour, and the columns
     * whose type comes from their position (`open` / `closed`), which the `column_type` sort puts in SQL.
     *
     * @param array<string, MultiBoardBoard> $boards
     *
     * @return array{names: list<string>, types: array<string, ColumnType>, colors: array<string, string|null>, open: list<string>, closed: list<string>}
     */
    private function columns(array $boards): array
    {
        $names   = [];
        $byBoard = [];
        $colors  = [];
        $stored  = [];
        foreach ($this->query->columns(array_map(strval(...), array_keys($boards))) as $column) {
            $names[mb_strtolower($column['name'])] ??= $column['name'];
            $byBoard[$column['boardId']][] = ['id' => $column['id'], 'position' => $column['position'], 'type' => $column['type']];
            $colors[$column['id']]         = $column['color'];
            $stored[$column['id']]         = $column['type'] instanceof ColumnType;
        }
        $types  = [];
        $open   = [];
        $closed = [];
        foreach ($byBoard as $columns) {
            foreach (ColumnTypes::ofValues($columns) as $id => $type) {
                $id         = (string) $id;
                $types[$id] = $type;
                if (!$stored[$id] && $type === ColumnType::Open) {
                    $open[] = $id;
                } elseif (!$stored[$id] && $type === ColumnType::Closed) {
                    $closed[] = $id;
                }
            }
        }

        return ['names' => array_values($names), 'types' => $types, 'colors' => $colors, 'open' => $open, 'closed' => $closed];
    }

    /**
     * Since 3.29.0: what the queries of this call need from PHP. A `<PREFIX>-<n>` search is matched against the prefixes
     * of the boards already loaded and checked: a prefix of a board the viewer may not read names no board, so the query
     * is the same as for an unknown prefix (only the title match).
     *
     * @param array<string, MultiBoardBoard> $boards
     * @param list<string> $ids
     * @param array{names: list<string>, types: array<string, ColumnType>, colors: array<string, string|null>, open: list<string>, closed: list<string>}|null $columns
     * @param list<MultiBoardPerson> $assignees in the order of the `assignee` sort
     */
    private function context(array $boards, array $ids, MultiBoardTaskFilter $filter, ?array $columns = null, array $assignees = [], bool $tree = false): MultiBoardQueryContext
    {
        $readable     = array_map(strval(...), array_keys($boards));
        $prefixBoards = [];
        $prefixNumber = null;
        if ($filter->search !== null && preg_match(self::PREFIX_SEARCH, $filter->search, $match) === 1) {
            $prefix       = strtoupper($match[1]);
            $prefixNumber = (int) $match[2];
            foreach ($ids as $id) {
                if (($boards[$id] ?? null)?->numberPrefix === $prefix) {
                    $prefixBoards[] = $id;
                }
            }
        }

        return new MultiBoardQueryContext(
            readableBoardIds: $readable,
            openColumnIds: $columns['open'] ?? [],
            closedColumnIds: $columns['closed'] ?? [],
            assigneeRank: $filter->sort === 'assignee' ? array_map(static fn (MultiBoardPerson $person): string => $person->id, $assignees) : [],
            prefixBoardIds: $prefixBoards,
            prefixNumber: $prefixNumber,
            depth: $this->maxSubtaskDepth ?? MultiBoardQueryContext::DEFAULT_DEPTH,
            pathMax: $this->maxPaths,
            // Since 3.30.0 (audit ZQP-L3): a tree call reads once which boards hold a cross-board parent.
            crossBoardIds: $tree ? $this->query->crossBoardParents($ids, $readable) : null,
        );
    }

    /**
     * @param list<string> $userIds
     *
     * @return list<MultiBoardPerson>
     */
    private function people(array $userIds): array
    {
        $people = [];
        foreach ($this->query->people($userIds) as $id => $label) {
            $people[] = new MultiBoardPerson((string) $id, $label);
        }
        usort($people, static fn (MultiBoardPerson $a, MultiBoardPerson $b): int => strcmp(mb_strtolower($a->label), mb_strtolower($b->label)) ?: strcmp($a->id, $b->id));

        return $people;
    }

    /**
     * The tags of a row (since 3.29.0 named so; `labels()` is the port's).
     *
     * @return list<string>
     */
    private function tagsOf(mixed $tags): array
    {
        // The JSON type decodes the column; a driver that hands back the text is decoded here.
        $tags   = is_string($tags) ? json_decode($tags, true) : $tags;
        $labels = [];
        foreach (is_array($tags) ? $tags : [] as $tag) {
            if (is_string($tag) && $tag !== '') {
                $labels[] = $tag;
            }
        }

        return $labels;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        return $value instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($value) : (is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null);
    }

    private function int(mixed $value): int
    {
        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0);
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
