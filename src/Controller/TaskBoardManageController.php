<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Controller;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatars;
use Nowo\TaskBoardBundle\Board\BoardScope;
use Nowo\TaskBoardBundle\Board\BoardScopeProviderInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarAnnotations;
use Nowo\TaskBoardBundle\Calendar\CalendarDateRange;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotator;
use Nowo\TaskBoardBundle\Calendar\CalendarEvent;
use Nowo\TaskBoardBundle\Calendar\CalendarEventCollector;
use Nowo\TaskBoardBundle\Calendar\CalendarEventReschedule;
use Nowo\TaskBoardBundle\Calendar\CalendarEventRescheduleResult;
use Nowo\TaskBoardBundle\Calendar\CalendarEventReschedulerInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarEventRescheduleStatus;
use Nowo\TaskBoardBundle\Calendar\CalendarEventShown;
use Nowo\TaskBoardBundle\Calendar\CalendarViewer;
use Nowo\TaskBoardBundle\Comment\MentionCandidate;
use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use Nowo\TaskBoardBundle\Doctrine\LockConflictChain;
use Nowo\TaskBoardBundle\Dto\BoardCardCursor;
use Nowo\TaskBoardBundle\Dto\BoardCards;
use Nowo\TaskBoardBundle\Dto\BoardColumnFormData;
use Nowo\TaskBoardBundle\Dto\ColumnSetApplyFormData;
use Nowo\TaskBoardBundle\Dto\ColumnSetFormData;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Dto\TaskCalendarFilter;
use Nowo\TaskBoardBundle\Dto\TaskCommentFormData;
use Nowo\TaskBoardBundle\Dto\TaskDependencyFormData;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Dto\TaskImportFormData;
use Nowo\TaskBoardBundle\Dto\TaskLinkFormData;
use Nowo\TaskBoardBundle\Dto\TaskMemberFormData;
use Nowo\TaskBoardBundle\Dto\TaskTimeEntryFormData;
use Nowo\TaskBoardBundle\Dto\TaskTimeVoidFormData;
use Nowo\TaskBoardBundle\Dto\TaskTransitionFormData;
use Nowo\TaskBoardBundle\Dto\TaskWindow;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\ColumnSet;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\CalendarMode;
use Nowo\TaskBoardBundle\Enum\GanttScale;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Enum\WeekStart;
use Nowo\TaskBoardBundle\Event\ColumnDeleteCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardQuotaCheckEvent;
use Nowo\TaskBoardBundle\Exception\ColumnNotFoundException;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\InvalidTaskDependencyException;
use Nowo\TaskBoardBundle\Exception\InvalidTaskScheduleException;
use Nowo\TaskBoardBundle\Exception\TaskChangedException;
use Nowo\TaskBoardBundle\Exception\TaskReopenRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskTimeBillableRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskTimeVoidRefusedException;
use Nowo\TaskBoardBundle\Exception\UnassignableUserException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldForm;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldListView;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldRefusedException;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructurePolicyInterface;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructureRefusedException;
use Nowo\TaskBoardBundle\Form\BoardColumnFormType;
use Nowo\TaskBoardBundle\Form\CalendarEventMoveFormType;
use Nowo\TaskBoardBundle\Form\ColumnSetApplyFormType;
use Nowo\TaskBoardBundle\Form\ColumnSetFormType;
use Nowo\TaskBoardBundle\Form\CsrfActionType;
use Nowo\TaskBoardBundle\Form\TaskBoardFormType;
use Nowo\TaskBoardBundle\Form\TaskCalendarFilterType;
use Nowo\TaskBoardBundle\Form\TaskCommentFormType;
use Nowo\TaskBoardBundle\Form\TaskDependencyFormType;
use Nowo\TaskBoardBundle\Form\TaskFormType;
use Nowo\TaskBoardBundle\Form\TaskImportFormType;
use Nowo\TaskBoardBundle\Form\TaskLinkFormType;
use Nowo\TaskBoardBundle\Form\TaskListFilterType;
use Nowo\TaskBoardBundle\Form\TaskMemberFormType;
use Nowo\TaskBoardBundle\Form\TaskPriorityFormType;
use Nowo\TaskBoardBundle\Form\TaskScheduleFormType;
use Nowo\TaskBoardBundle\Form\TaskTemplatePickerType;
use Nowo\TaskBoardBundle\Form\TaskTimeEntryFormType;
use Nowo\TaskBoardBundle\Form\TaskTimeVoidFormType;
use Nowo\TaskBoardBundle\Form\TaskTransitionFormType;
use Nowo\TaskBoardBundle\Gantt\WeekStartResolverInterface;
use Nowo\TaskBoardBundle\Import\Dto\TaskImportOptions;
use Nowo\TaskBoardBundle\Import\Dto\TaskImportResult;
use Nowo\TaskBoardBundle\Import\TaskImportOrchestrator;
use Nowo\TaskBoardBundle\Import\TaskImportSource;
use Nowo\TaskBoardBundle\Member\MemberBadges;
use Nowo\TaskBoardBundle\Number\TaskNumberLedger;
use Nowo\TaskBoardBundle\Number\TaskNumberScope;
use Nowo\TaskBoardBundle\Port\Internal\FirstBoardProvisionerInterface;
use Nowo\TaskBoardBundle\Port\Internal\SyncLimitCheckerInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskBoardDefaultViewResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskMentionCandidatesResolverInterface;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Question\TaskQuestionView;
use Nowo\TaskBoardBundle\Repository\ArchiveAwareTaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\BoardCardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\BoardIndexSummaries;
use Nowo\TaskBoardBundle\Repository\BoundedTaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\ReloadableTaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskBoardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskCalendarRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskChoiceSearchInterface;
use Nowo\TaskBoardBundle\Repository\TaskCommentRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeTotalsInterface;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Nowo\TaskBoardBundle\Security\TaskAccessDeciders;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Nowo\TaskBoardBundle\Security\TenantAwareTaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Service\BoardCardsLoader;
use Nowo\TaskBoardBundle\Service\BoardColumnManager;
use Nowo\TaskBoardBundle\Service\ColumnSetManager;
use Nowo\TaskBoardBundle\Service\NullTaskTimeBillableDefaultProvider;
use Nowo\TaskBoardBundle\Service\TaskBoardCreator;
use Nowo\TaskBoardBundle\Service\TaskBoardQuota;
use Nowo\TaskBoardBundle\Service\TaskCalendarBuilder;
use Nowo\TaskBoardBundle\Service\TaskCommentManager;
use Nowo\TaskBoardBundle\Service\TaskCommentPolicy;
use Nowo\TaskBoardBundle\Service\TaskDependencyManager;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Nowo\TaskBoardBundle\Service\TaskLinkAttacher;
use Nowo\TaskBoardBundle\Service\TaskManager;
use Nowo\TaskBoardBundle\Service\TaskMemberAssigner;
use Nowo\TaskBoardBundle\Service\TaskTimeBillableDefaultProviderInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeBillableService;
use Nowo\TaskBoardBundle\Service\TaskTimeHostLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeHostRow;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;
use Nowo\TaskBoardBundle\Service\TaskVoteView;
use Nowo\TaskBoardBundle\Support\ColumnIcon;
use Nowo\TaskBoardBundle\Support\TaskContentDigest;
use Nowo\TaskBoardBundle\Support\TaskDeviation;
use Nowo\TaskBoardBundle\Support\TaskDrawerStay;
use Nowo\TaskBoardBundle\Support\TaskNavigator;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Support\UserIdResolver;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\View\SyncPeopleViewProvider;
use Nowo\TaskBoardBundle\Template\Entity\TaskTemplate;
use Nowo\TaskBoardBundle\Template\TaskTemplateManager;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionFieldKind;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashedException;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Nowo\TaskBoardBundle\View\BoardCardView;
use Nowo\TaskBoardBundle\View\BoardIndexSummary;
use Nowo\TransactionDoctrine\Symfony\Conflict\ConflictResponsePolicy;
use Nowo\UiKitBundle\Dialog\RemoteDialogContentMap;
use Nowo\UiKitBundle\Dialog\RemoteDialogResponder;
use Nowo\UiKitBundle\Dialog\RemoteDialogTarget;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\Crumb;
use Nowo\UiKitBundle\View\EmptyState;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\ListPage;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\ShowPage;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingExceptionInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Environment;

use function array_column;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function ctype_digit;
use function explode;
use function http_build_query;
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_object;
use function is_string;
use function max;
use function mb_substr;
use function parse_url;
use function preg_match;
use function reset;
use function sprintf;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strcasecmp;
use function strcmp;
use function strval;
use function trim;
use function usort;

use const ARRAY_FILTER_USE_KEY;
use const PHP_INT_MAX;
use const PHP_QUERY_RFC3986;
use const PHP_URL_PATH;

/**
 * Manage UI for task boards, kanban, list, and task detail.
 */
#[AsWriteChannel(WriteChannel::Web)]
final class TaskBoardManageController extends AbstractController
{
    /** Since 2.24.0: the header of a refused calendar event move's domain code. */
    public const ERROR_CODE_HEADER = 'X-Error-Code';

    /** Since 2.24.0 (REQ-RUNTIME-003 rule 6): the codes of a lock conflict, nothing written / part written. */
    public const CONFLICT         = 'CONFLICT_001';
    public const CONFLICT_PARTIAL = 'CONFLICT_002';

    /** Since 2.24.0: a calendar event move with a missing or malformed value. */
    public const EVENT_INVALID = 'CALENDAR_EVENT_INVALID';

    /**
     * Since 2.31.0 (owner rule 2026-11-23, every dialog loads its content on demand): the task dialogs served by the GET of
     * their write route, name => [partial, title translation key].
     */
    public const DIALOG_MEMBERS = 'members';

    public const DIALOG_PRIORITY = 'priority';

    public const DIALOG_SUBTASK_IMPORT = 'subtask_import';

    public const DIALOG_TIME = 'time';

    public const DIALOG_LINK = 'link';

    public const DIALOG_DEPENDENCY = 'dependency';

    /** Since 3.35.0 (TB-VIEWS-ALL-TASKS): `purpose` of the task_choices route — the parent of a new task (edit access). */
    public const PICK_PARENT = 'parent';

    /** Since 3.35.0: `purpose` of the task_choices route — the other task of a dependency (view access; `task` is edited). */
    public const PICK_DEPENDENCY = 'dependency';

    /** Since 3.35.0: the most tasks one task_choices answer lists. */
    public const CHOICES_LIMIT = 20;

    /**
     * Since 3.35.0 (audit ZRZ-L2): how far a picker looks for tasks the person may pick behind those they may not: a first
     * read of 2 × CHOICES_LIMIT matches, then up to CHOICES_READS - 1 of CHOICES_BATCH each.
     */
    public const CHOICES_READS = 5;

    public const CHOICES_BATCH = 500;

    /** Since 3.9.0: the "Void time entry" dialog (the required reason). */
    public const DIALOG_TIME_VOID = 'time_void';

    /** Since 3.9.0: the "Restore time entry" dialog (the required reason). */
    public const DIALOG_TIME_UNVOID = 'time_unvoid';

    /** Since 3.27.0 (Beacon minor B): the "Move task" dialog of a column whose transition requires fields. */
    public const DIALOG_TRANSITION = 'transition';

    private const TASK_DIALOGS = [
        self::DIALOG_MEMBERS        => ['@NowoTaskBoardBundle/manage/_task_members_modal.html.twig', 'task_board.task.members_modal_title'],
        self::DIALOG_PRIORITY       => ['@NowoTaskBoardBundle/manage/_task_priority_modal.html.twig', 'task_board.task.priority_modal_title'],
        self::DIALOG_SUBTASK_IMPORT => ['@NowoTaskBoardBundle/manage/_task_subtask_import.html.twig', 'task_board.import.subtasks.title'],
        self::DIALOG_TIME           => ['@NowoTaskBoardBundle/manage/_task_time_dialog.html.twig', 'task_board.time.log'],
        self::DIALOG_LINK           => ['@NowoTaskBoardBundle/manage/_task_links_modal.html.twig', 'task_board.task.links_modal_add_title'],
        self::DIALOG_DEPENDENCY     => ['@NowoTaskBoardBundle/manage/_task_dependency_dialog.html.twig', 'task_board.dependency.add'],
        self::DIALOG_TIME_VOID      => ['@NowoTaskBoardBundle/manage/_task_time_void_dialog.html.twig', 'task_board.time.void'],
        self::DIALOG_TIME_UNVOID    => ['@NowoTaskBoardBundle/manage/_task_time_void_dialog.html.twig', 'task_board.time.unvoid'],
        self::DIALOG_TRANSITION     => ['@NowoTaskBoardBundle/manage/_task_transition_dialog.html.twig', 'task_board.transition.title'],
    ];

    /** Since 3.20.0: the board index's "Trash (N)" counts at most this many batches (then "N+"). */
    public const TRASH_COUNT_CAP = 50;

    /** Route variables never forwarded from the query by the default-view redirect (audit EX-L1). */
    private const DEFAULT_VIEW_DROPPED_KEYS = ['boardId', 'board', 'tenantSlug', 'taskId'];

    /**
     * @param array<string, array{path: string, name: string}> $routes
     * @param array<string, string> $templates
     * @param list<string> $columnIcons `board.column_icons` (since 1.11)
     * @param int $maxTasks `board.max_tasks` (since 1.21): the most tasks a board, list, Gantt or task page loads
     */
    // @phpstan-ignore constructor.unusedParameter ($syncLimits: deprecated, kept for positional callers, audit IA-I1)
    public function __construct(
        private readonly TaskBoardAccessCheckerInterface $accessChecker,
        private readonly TaskBoardRepositoryInterface $boardRepository,
        private readonly TaskRepositoryInterface $taskRepository,
        private readonly TaskBoardCreator $boardCreator,
        private readonly BoardColumnManager $columnManager,
        private readonly TaskManager $taskManager,
        private readonly TaskLinkAttacher $linkAttacher,
        private readonly TaskMemberAssigner $memberAssigner,
        private readonly TaskGanttBuilder $ganttBuilder,
        private readonly TaskImportOrchestrator $importOrchestrator,
        private readonly TranslatorInterface $translator,
        private readonly array $routes,
        private readonly array $templates,
        private readonly string $userClass,
        private readonly ?string $dashboardRoute,
        private readonly TaskBoardResourceAccessChecker $resourceAccessChecker,
        private readonly ?TaskBoardTenantContext $tenantContext = null,
        private readonly bool $topLevelOnly = false,
        private readonly ?ColumnSetManager $columnSetManager = null,
        private readonly array $columnIcons = [],
        // Since 1.15: dependencies, manual time entries and the Gantt week start (defaults when not wired).
        private readonly ?TaskDependencyManager $dependencyManager = null,
        private readonly ?TaskTimeLogger $timeLogger = null,
        private readonly ?WeekStartResolverInterface $weekStartResolver = null,
        // Since 1.16: comments and @mentions; `comments.readers_can_comment` (default true).
        private readonly ?TaskCommentManager $commentManager = null,
        private readonly ?TaskCommentRepositoryInterface $commentRepository = null,
        private readonly ?TaskMentionCandidatesResolverInterface $mentionCandidates = null,
        private readonly bool $readersCanComment = true,
        // Since 1.21: `board.max_tasks` (REQ-PERF-001), the clock (REQ-DI-001) and the logger of the writes (REQ-OBS-001).
        private readonly int $maxTasks = Configuration::DEFAULT_MAX_TASKS,
        private readonly ClockInterface $clock = new NativeClock(),
        private readonly LoggerInterface $logger = new NullLogger(),
        // Since 1.23: the members' picture URLs, resolved once per page after the access checks.
        private readonly ?TaskMemberAvatars $avatars = null,
        // Since 1.24: the user's default board view (`board.default_view_resolver`) and the dialog mode header of an
        // invalid board create (`board.create_dialog_header`).
        private readonly ?TaskBoardDefaultViewResolverInterface $defaultViewResolver = null,
        private readonly ?string $createDialogHeader = null,
        // Since 1.27.0, deprecated since 2.2.0 and ignored (audit IA-I1): kept in its place so positional arguments do not
        // move. A restore asks `TaskManager`'s limit, which the container wires from the same `sync.limit_checker`.
        ?SyncLimitCheckerInterface $syncLimits = null,
        // Since 1.30.0 (spec 211).
        private readonly ?BoardScopeProviderInterface $scopeProvider = null,
        /** @var array<string, mixed> */
        private readonly array $boardFormOptions = [],
        // Since 2.0.0: the host's quota listeners, `tenancy.open_single_board` and `tenancy.first_board_provisioner`.
        private readonly TaskBoardQuota $quota = new TaskBoardQuota(),
        private readonly bool $openSingleBoard = false,
        private readonly ?FirstBoardProvisionerInterface $firstBoardProvisioner = null,
        // Since 2.0.0: the layout of the scaffolds (`web_ui.layout_template`).
        private readonly TaskBoardPages $pages = new TaskBoardPages(),
        // Since 2.1.0 (spec 214): `task_numbers.enabled` (null when off), and `calendar.enabled`.
        private readonly ?TaskNumberLedger $taskNumbers = null,
        private readonly ?TaskNumberScope $taskNumberScope = null,
        private readonly TaskCalendarBuilder $calendarBuilder = new TaskCalendarBuilder(),
        private readonly bool $calendarEnabled = false,
        // Since 2.6.0 (TB-18): `tenancy.tenant_paths[].open_single_board`, by the path's route name prefix.
        /** @var array<string, bool> */
        private readonly array $openSingleBoardPaths = [],
        // Since 2.9.0: `board.column_icon_form_type` / `_options` and the ids a column icon may name (BoardColumnFormType options).
        /** @var array{icon_form_type?: ?string, icon_form_options?: array<string, mixed>, icon_known_ids?: list<string>} */
        private readonly array $columnIconForm = [],
        // Since 2.10.0 (spec 216, FR-010): asks the host for the warnings of "Delete column" (COLUMN_DELETE_CHECK).
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        // Since 2.12.0 (Beacon D-20261111-12): the billable flag of manual entries (default and audited changes).
        private readonly ?TaskTimeBillableService $timeBillable = null,
        private readonly TaskTimeBillableDefaultProviderInterface $billableDefaults = new NullTaskTimeBillableDefaultProvider(),
        // Since 2.14.0 (Beacon spec 204): the host's working days, holidays and leave on the calendar, and
        // `calendar.skip_non_working_days` (a drag snaps to the next working day).
        private readonly ?CalendarDayAnnotator $dayAnnotator = null,
        private readonly bool $skipNonWorkingDays = false,
        // Since 2.15.0 (REQ-ARCH-001 rule 2): `database.user_reference`.
        private readonly string $userReference = 'entity',
        // Since 2.19.0 (Beacon spec 234, FR-028): native custom fields on the task form and the list view.
        private readonly ?TaskCustomFieldForm $customFieldForm = null,
        private readonly ?TaskCustomFieldListView $customFieldList = null,
        // Since 2.16.0 (Beacon spec 234, FR-061): `task_templates.enabled` (null when off).
        private readonly ?TaskTemplateManager $taskTemplates = null,
        // Since 2.18.0 (Beacon spec 234): the host's member badges, asked once for the task page.
        private readonly ?MemberBadges $memberBadges = null,
        // Since 2.23.0 (Beacon spec 242): `task_questions.enabled` (null when off): the Waiting for answer badge and filter.
        private readonly ?TaskQuestionView $questionView = null,
        // Since 2.24.0: the calendar event sources (with calendar.enabled) and the shared lock-conflict answer
        // (transaction-doctrine's `conflict_response`; 409 + Retry-After 1 without it).
        private readonly ?CalendarEventCollector $eventCollector = null,
        private readonly ?ConflictResponsePolicy $conflictPolicy = null,
        // Since 2.31.0 (owner rule 2026-11-23): UiKit's remote dialog answers, with the host's configured header names.
        private readonly ?RemoteDialogResponder $remoteDialog = null,
        // Since 3.2.0 (CU-2): the import plans' route name with `sync.plans.enabled` (the index's "Import from ClickUp",
        // for users granted `import_plan`).
        private readonly ?string $importPlansRoute = null,
        // Since 3.3.0: `web_ui.custom_fields_page` (the board's Custom fields page) and who may open it.
        private readonly bool $customFieldsPage = false,
        private readonly ?TaskBoardRestructurePolicyInterface $restructurePolicy = null,
        // Since 3.9.0 (owner D-20261129-21): void / unvoid of manual time entries (they are never deleted).
        private readonly ?TaskTimeVoidService $timeVoid = null,
        // Since 3.13.0 (Beacon spec 273, TB-1): `time_entries.host_store` — Log time writes into the host's store.
        private readonly ?TaskTimeHostLogger $timeHostLogger = null,
        // Since 3.15.0 (Beacon spec 274): with `trash.enabled` and `trash.show_trashed_page`, a trashed board or task answers
        // the "In the trash" page (still a 404) instead of the plain 404.
        private readonly ?TaskBoardTrash $trash = null,
        private readonly bool $showTrashedPage = false,
        // Since 3.16.0 (TB-DRAWER-STAY): `web_ui.drawer_stay` — a dialog write sent from the task panel keeps the panel.
        private readonly bool $drawerStay = false,
        // Since 3.23.0 (TB-INDEX-EMPTY): `web_ui.index.card_title` — the "Boards" title in the index card's header.
        private readonly bool $indexCardTitle = true,
        // Since 3.16.0 (TB-SYNC-CREATOR): set with `sync.enabled` and `sync.creator.on_list` only — the list's Created by.
        private readonly ?SyncPeopleViewProvider $syncPeople = null,
        // Since 3.17.0 (TB-MODAL-ONLY): a board opened to reopen one of its dialogs (UiKit's direct GET, `?_dialog=`) keeps the board view.
        private readonly ?RemoteDialogContentMap $dialogContent = null,
        // Since 3.20.0 (Beacon 2026-12-15): the meta line of the board index rows (open / total tasks, last activity, people),
        // and `trash.page` (the Trash (N) action of the board list).
        private readonly ?BoardIndexSummaries $indexSummaries = null,
        private readonly bool $trashPage = false,
        // Since 3.21.0: the vote counts, the person's votes and the vote order of the board and list pages.
        private readonly ?TaskVoteView $voteView = null,
        // Since 3.24.0 (TB-IMPORT-HOST): `web_ui.import_dialog.actions_order` — primary_first (Import, Cancel) or cancel_first.
        private readonly string $importDialogActionsOrder = 'primary_first',
        // Since 3.33.0 (TB-HEADER-FORM): `web_ui.add_task.description_rows` (null: 8 rows / 220px).
        private readonly ?int $addTaskDescriptionRows = null,
        // Since 3.33.0 (TB-HEADER-FORM): `column_transition_requirements` is set — a column whose create requires fields
        // sends its quick add to the Add task dialog.
        private readonly bool $quickAddRequirements = false,
        // Since 3.34.0 (TB-BOARD-ALL-TASKS): `board.cards.query` / the resolved `board.cards.model` and the card loader.
        private readonly ?BoardCardsLoader $boardCards = null,
        private readonly string $cardsQuery = 'auto',
        private readonly string $cardsModel = 'entity',
        // Since 3.34.1: which other tasks the task page, its dialogs and its actions may name to the person.
        private readonly ?TaskRelationAccess $relations = null,
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): `board.views.query` (auto: the task page reads the opened task's family and the
        // board order as ids, the List / Gantt / task page sum the logged time in one query; legacy: the 3.34 queries), the
        // ports, and the access hook of many tasks (the List's menus, the pickers).
        private readonly string $viewsQuery = 'legacy',
        private readonly ?TaskPageTreeInterface $pageTree = null,
        private readonly ?TaskTimeTotalsInterface $timeTotals = null,
        private readonly ?TaskAccessDeciders $accessDeciders = null,
        // Since 3.35.0: the remote pickers' search (the parent of a new task, the other task of a dependency) and the
        // resolved `board.views.pickers` (remote or choices).
        private readonly ?TaskChoiceSearchInterface $choiceSearch = null,
        private readonly string $pickers = 'choices',
        // Since 3.35.1: set with `sync.enabled` — the provider data of a task's comments, read once for the page.
        private readonly ?SyncPeopleViewProvider $syncComments = null,
    ) {
    }

    #[Route('/tools/task-board', name: 'nowo_task_board_index', methods: ['GET'])]
    public function index(): Response
    {
        $user   = $this->requireUser();
        $tenant = $this->tenantContext?->require($user);
        $this->denyUnlessCanListTenant($user, $tenant);
        if ($tenant instanceof TaskBoardTenant && $this->tenantContext?->isSingleBoard() === true) {
            $board = $this->boardRepository->findOneByTenant($tenant->key);
            // Since 1.24 (audit EX-I2): the first board is created only for a user the create check accepts; the
            // others see the (empty) index. Since 2.0.0 the quota event may refuse it too.
            if (!$board instanceof TaskBoard && $this->mayProvisionBoard($user, $tenant)) {
                $board = $this->boardCreator->create(new TaskBoardFormData(name: $tenant->label), $user, $tenant->key);
            }
            if ($board instanceof TaskBoard) {
                return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $board->getId()]);
            }
        }
        $opened = $this->openedBoard($user, $tenant);
        if ($opened instanceof TaskBoard) {
            return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $opened->getId()]);
        }

        $scopes = $this->scopeProvider?->scopes($user, $tenant) ?? [];
        $form   = $this->createBoardForm($user, $tenant?->key, $scopes);

        // Since 1.24: `?new=1` opens the New board dialog on load (e.g. a host's "New board" link).
        return $this->renderIndex($user, $tenant, $form, $this->createBoardForm($user, $tenant?->key, $scopes), $this->currentRequest()?->query->has('new') === true);
    }

    /**
     * Creates a board. Since 1.24 the create check gets the tenant of the request
     * ({@see TenantAwareTaskBoardAccessCheckerInterface}), and an invalid form answers 422 with its values and
     * errors: the index page with the New board dialog open, or only the create form when the request carries the
     * `board.create_dialog_header` header (a host dialog). It used to redirect to the index and lose them.
     */
    #[Route('/tools/task-board/create', name: 'nowo_task_board_board_create', methods: ['GET', 'POST'])]
    public function createBoard(Request $request): Response
    {
        $user   = $this->requireUser();
        $tenant = $this->tenantContext?->require($user);
        $this->denyUnlessCanListTenant($user, $tenant);
        // Since 1.30.0 (spec 211): with a scope step the check runs on the tenant it resolves to, not on the URL's.
        $scopes = $this->scopeProvider?->scopes($user, $tenant) ?? [];
        if ($scopes === [] && !$this->canCreateBoard($user, $tenant?->key)) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createBoardForm($user, $tenant?->key, $scopes);
        // Since 3.6.0 (owner rule 2026-11-23, every dialog loads its content on demand): the GET is the New board dialog, a
        // fragment for UiKit's remote dialog (`X-Nowo-Dialog: 1`) with the gates of the POST; any other GET opens the index with it.
        if ($request->isMethod(Request::METHOD_GET)) {
            if (!$this->remoteDialog()->isDialog($request)) {
                return $this->redirectToRoute($this->routes['index']['name'], ['new' => 1]);
            }

            return $this->unstorable($this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', ['form' => $form->createView(), 'in_dialog' => true])));
        }
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var TaskBoardFormData $data */
            $data = $form->getData();
            // Since 1.30.0 (spec 211): the scope step decides the tenant; a refusal is one form error, whatever the reason.
            $target = $scopes === [] ? $tenant : $this->scopedTenant($user, $form, $data);
            // Since 2.0.0: the host's quota may refuse the board.
            $refusal = $scopes === [] || $target instanceof TaskBoardTenant ? $this->quota->refusal(TaskBoardQuotaCheckEvent::ACTION_BOARD_CREATE, $target?->key, null, 1, $user) : null;
            if ($refusal !== null) {
                if (!$this->isDialogRequest($request)) {
                    $this->addFlash('error', $refusal);

                    return $this->redirectToRoute($this->routes['index']['name']);
                }
                $form->addError(new FormError($refusal));
            } elseif ($scopes === [] || $target instanceof TaskBoardTenant) {
                // Since 1.11: the columns of a column set the user may apply (another scope's set is ignored).
                $set   = $data->columnSetId !== null ? $this->columnSetManager?->find($data->columnSetId, $user, null, $target?->key) : null;
                $board = $this->boardCreator->create($data, $user, $target?->key, $set);
                $this->logWrite('board_create', ['board_id' => $board->getId(), 'column_set_id' => $set?->getId()]);

                return $this->answerDialogWrite($request, $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $board->getId()] + ($scopes !== [] && $target instanceof TaskBoardTenant && $this->tenantContext?->isEnabled() === true ? ['tenantSlug' => $target->slug] : [])));
            }
        }

        if (!$form->isSubmitted()) {
            return $this->redirectToRoute($this->routes['index']['name']);
        }

        if ($this->isDialogRequest($request)) {
            $invalid = $this->unstorable($this->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', [
                'form'      => $form->createView(),
                'in_dialog' => true,
            ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)));

            return $this->remoteDialog()->isDialog($request) ? $this->remoteDialog()->fragment($invalid) : $invalid;
        }

        // The <noscript> copy of the form shows the same values and errors.
        $fallback = $this->createBoardForm($user, $tenant?->key, $scopes);
        $fallback->handleRequest($request);
        $this->addFlash('error', 'task_board.flash.board_invalid');

        return $this->unstorable($this->renderIndex($user, $tenant, $form, $fallback, true, Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * Audit EX-I1: a 422 answer holds the user's submitted values — `no-store, private` (kept by the session
     * listener), and `Vary` on the dialog header in both modes when one is configured.
     */
    private function unstorable(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        if ($this->createDialogHeader !== null && $this->createDialogHeader !== '') {
            $response->setVary($this->createDialogHeader, false);
        }

        return $response;
    }

    #[Route('/tools/task-board/board/{boardId}', name: 'nowo_task_board_board', methods: ['GET'])]
    public function board(string $boardId): Response
    {
        $user  = $this->requireUser();
        $board = $this->findBoard($boardId, $user);
        // Since 1.24: the user's default view (board.default_view_resolver) when no view was asked for.
        $defaultView = $this->defaultViewRedirect($user, $board);
        if ($defaultView instanceof RedirectResponse) {
            return $defaultView;
        }

        $canEditBoard = $this->resourceAccessChecker->canEditBoard($user, $board);
        // Since 2.5.0 (TB-13): the column controls (Add column, the pencil, the grip, the column sets) follow it.
        $canManageColumns = $canEditBoard && $this->resourceAccessChecker->canManageColumns($user, $board);
        $columnChoices    = $this->buildColumnChoices($board);

        $taskData = new TaskFormData(
            // Choices are label => id: the default column is the first *value* (id), not the label.
            columnId: $columnChoices === [] ? null : reset($columnChoices),
        );
        // Since 2.16.0 (FR-061): the Template picker; a chosen template pre-fills the form and opens the dialog.
        $templateView = $canEditBoard ? $this->templatePicker($user, $board, $taskData) : [];

        $sort        = $this->currentRequest()?->query->get(TaskVoteView::SORT_PARAMETER);
        $boardCards  = $this->boardCards($board, $sort === TaskVoteView::SORT_VOTES);
        $cardsByView = [];
        if ($boardCards instanceof BoardCards) {
            // Since 3.34.0 (TB-BOARD-ALL-TASKS): read-model cards, every top-level card up to board.cards.max; the per-card
            // data (comments, questions, votes) over the cards only.
            $votes       = $this->voteView?->page($board, $user, $boardCards->cards, $sort);
            $cards       = $votes['tasks'] ?? $boardCards->cards;
            $allTasks    = $cards;
            $taskTree    = $boardCards->subtasks;
            $taskWindow  = $boardCards->window;
            $cardsByView = [
                'cardsByColumn'    => ($votes['view']['voteSort'] ?? false) === true ? null : $boardCards->byColumn,
                'columnCounts'     => $boardCards->counts,
                'columnCursors'    => $boardCards->cursors,
                'subtaskCounts'    => $boardCards->subtasks,
                'cardModel'        => 'view',
                'cardsProgressive' => $boardCards->progressive,
                'cardsMax'         => $this->boardCards?->max(),
            ];
        } else {
            [$allTasks, $taskWindow] = $this->boardTasks($board, true);
            // Since 3.21.0: votes on the cards (and `?sort=votes`); nothing on a board with votes off.
            $votes    = $this->voteView?->page($board, $user, $allTasks, $sort);
            $allTasks = $votes['tasks'] ?? $allTasks;
            $taskTree = TaskTree::fromTasks($allTasks);
            $cards    = $this->topLevelOnly ? $taskTree->roots() : $allTasks;
            $this->primeAvatars($cards);
        }

        return $this->render($this->templates['board'], [
            'board' => $board,
            // Since 3.3.0: the Custom fields page, for users who may restructure the board (null: no action).
            'fieldsUrl' => $this->fieldsUrl($user, $board),
            // board.top_level_only: subtasks are counted on their parent card instead of having one of their own.
            'tasks'            => $cards,
            'taskTree'         => $taskTree,
            'canEditBoard'     => $canEditBoard,
            'canManageColumns' => $canManageColumns,
            // Since 3.6.0 (owner rule 2026-11-23): the add task, add column and edit column dialogs load on open (newTaskDialog(),
            // newColumnDialog(), editColumnDialog()); the page carries no form of them. Query the add task opener forwards:
            'addTaskOpenQuery' => $this->addTaskOpenQuery(),
            'dashboardRoute'   => $this->dashboardRoute,
            // Since 1.11: column icons, column delete, column sets and the task panel URL of the cards.
            'columnIcons'     => $this->columnIcons,
            'panelTargetPath' => $this->currentRequestUri(),
            'inlineTaskForms' => $canEditBoard ? $this->inlineTaskForms($board, $columnChoices) : [],
            // Since 3.33.0 (TB-HEADER-FORM): the columns whose quick add opens the Add task dialog (create requires fields).
            'quickAddDialogs' => $canEditBoard ? $this->quickAddDialogs($board, $user) : [],
            // Since 1.16: comments per task (one query) for the card counters.
            'commentCounts' => $this->commentCounts($allTasks),
            // Since 2.23.0 (Beacon spec 242): open questions per task (one query) for the Waiting for answer badge.
            'openQuestions' => $this->questionView?->openCounts($allTasks) ?? [],
            // Since 1.21: "Showing N of M tasks" when the board has more than board.max_tasks.
            'taskWindow' => $taskWindow,
        ] + $cardsByView + ($votes['view'] ?? []) + $templateView + ($canManageColumns ? $this->columnSetViewData($board, $user) : []));
    }

    /**
     * Since 3.34.0 (TB-BOARD-ALL-TASKS, `board.cards.progressive`): the next cards of one column of the board. `?after=` is
     * the opaque cursor of the last card the page has (none: from the first; a malformed one is a 400); the batch size
     * is `board.cards.batch_size`, never a query parameter. With the {@see TaskBoardPages::CARDS_FRAGMENT_HEADER} header
     * the cards' HTML fragment (headers: the next cursor, empty when the column is complete, and the column's count); any
     * other request a page with the batch and a "Next cards" link (no JavaScript). The board read check applies; a column
     * of another board is a 404. With the 3.33 path (no card port, `query: legacy`, `model: entity`) it is a 404 too.
     */
    #[Route('/tools/task-board/board/{boardId}/column/{columnId}/cards', name: 'nowo_task_board_board_column_cards', methods: ['GET'])]
    public function columnCards(string $boardId, string $columnId, Request $request): Response
    {
        $user       = $this->requireUser();
        $board      = $this->findBoard($boardId, $user);
        $column     = $this->findColumn($board, $columnId);
        $repository = $this->cardRepository();
        if (!$repository instanceof BoardCardRepositoryInterface || !$this->boardCards instanceof BoardCardsLoader || $this->cardsModel !== 'view') {
            throw new NotFoundHttpException('Column cards are not available.');
        }
        $token = $request->query->get('after');
        $after = null;
        if ($token !== null && $token !== '') {
            $after = is_string($token) ? BoardCardCursor::fromToken($token) : null;
            if (!$after instanceof BoardCardCursor) {
                throw new BadRequestHttpException('Invalid cursor.');
            }
        }
        $batch = $this->boardCards->column($repository, $board, $column, $after);
        $votes = $this->voteView?->page($board, $user, $batch['cards'], null);
        $vars  = [
            'board'           => $board,
            'column'          => $column,
            'tasks'           => $batch['cards'],
            'taskTree'        => $batch['subtasks'],
            'canEditBoard'    => $this->resourceAccessChecker->canEditBoard($user, $board),
            'panelTargetPath' => $this->generateUrl($this->routes['board']['name'], ['boardId' => $board->getId()]),
            'commentCounts'   => $this->commentCounts($batch['cards']),
            'openQuestions'   => $this->questionView?->openCounts($batch['cards']) ?? [],
            'cardModel'       => 'view',
            'columnTotal'     => $batch['total'],
            'nextCursor'      => $batch['next'],
            'sort'            => is_string($request->query->get('sort')) ? $request->query->get('sort') : null,
        ] + ($votes['view'] ?? []);

        if ($request->headers->get(TaskBoardPages::CARDS_FRAGMENT_HEADER) === '1') {
            $response = $this->render('@NowoTaskBoardBundle/manage/_board_column_cards.html.twig', $vars, new Response(headers: ['X-Nowo-Task-Board-Next' => $batch['next'] ?? '', 'X-Nowo-Task-Board-Total' => (string) $batch['total']]));
        } else {
            $from     = $after instanceof BoardCardCursor ? null : 1;
            $response = $this->render($this->templates['board_column_cards'], $vars + [
                'page'  => new ShowPage(new PageHeader($this->translator->trans('task_board.board.column_cards_title', ['%column%' => $column->getName(), '%count%' => count($batch['cards']), '%total%' => $batch['total']], TaskBoardPages::DOMAIN)), bundle: TaskBoardPages::BUNDLE, layout: $this->pageLayout()),
                'first' => $from !== null,
            ]);
        }

        return $this->columnCardsUnstorable($response);
    }

    /** Since 3.34.0: a column's cards depend on the viewer and on the fragment header: `private, no-store`, `Vary`. */
    private function columnCardsUnstorable(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->setVary(TaskBoardPages::CARDS_FRAGMENT_HEADER, false);

        return $response;
    }

    /**
     * Since 3.6.0 (owner rule 2026-11-23, every dialog loads its content on demand): the add task dialog, the GET of a
     * route of its own with the access of the write (the board must be editable). `?column=<id>` (a column of this board)
     * and `?due=<Y-m-d>` pre-fill it, `?calendar=1&_target_path=` bring it back to the calendar, `?taskTemplate=` /
     * `?taskTitle=` apply a template. Answers the fragment for `X-Nowo-Dialog: 1`; since 3.27.0 (Beacon minor B) any other
     * request a page with the same form (no JavaScript), and the form has the fields the start column requires.
     */
    #[Route('/tools/task-board/board/{boardId}/task/new', name: 'nowo_task_board_task_new', methods: ['GET'])]
    public function newTaskDialog(string $boardId, Request $request): Response
    {
        $user  = $this->requireUser();
        $board = $this->findBoard($boardId, $user, true);

        $choices = $this->buildColumnChoices($board);
        $data    = new TaskFormData(columnId: $choices === [] ? null : reset($choices));
        $column  = $request->query->get('column');
        if (is_string($column) && in_array($column, $choices, true)) {
            $data->columnId = $column;
        }
        $due = $request->query->get('due');
        if (is_string($due) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
            if ($parsed instanceof DateTimeImmutable && $parsed->format('Y-m-d') === $due) {
                $data->dueAt = $parsed;
            }
        }
        $calendar = $request->query->getBoolean('calendar');
        $picker   = $calendar ? [] : $this->templatePicker($user, $board, $data);
        // Since 3.33.0 (TB-HEADER-FORM): `?taskTitle=` (the quick add of a column whose create requires fields) fills the
        // title without a template too: its first line, at most 255 characters.
        $title = $request->query->get(TaskTemplatePickerType::FIELD_TITLE);
        if ($data->title === '' && is_string($title)) {
            $data->title = mb_substr(TaskConstraints::quickAddLines($title)[0] ?? '', 0, TaskFormType::TITLE_MAX);
        }
        // Since 3.11.0 (Beacon 2026-12-01): the parent among the board's tasks.
        // Since 3.27.0 (Beacon minor B): the fields the start column requires.
        $required = $this->createRequirements($board, $data, $user);
        $form     = $this->createAddTaskForm($board, $user, $data, false, $this->parentTasks($board, $user), $required);

        return $this->renderAddTask($request, $board, $form, $required, $picker);
    }

    /**
     * Since 3.27.0 (Beacon minor B): the add task form (`$inline`: the quick add of a column), with the rows of the fields
     * `$required` (the start column's transition).
     *
     * @param array<string, array{0: Task, 1: string}> $parents
     * @param list<TransitionField> $required
     *
     * @return FormInterface<TaskFormData>
     */
    private function createAddTaskForm(TaskBoard $board, UserInterface $user, TaskFormData $data, bool $inline, array $parents, array $required): FormInterface
    {
        $ids    = [];
        $reason = false;
        foreach ($required as $field) {
            if ($field->kind === TransitionFieldKind::Reason) {
                $reason = true;
            } else {
                $ids[$field->id] = true;
            }
        }
        $rows = $ids === [] ? [] : array_values(array_filter($this->customFieldForm?->options($board) ?? [], static fn (array $row): bool => isset($ids[$row['id']])));

        return $this->createForm(TaskFormType::class, $data, [
            'column_choices' => $this->buildColumnChoices($board),
            'compact'        => $inline,
            'multi_line'     => $inline,
            'parent_choices' => $this->parentChoices($parents),
            // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote parent picker (null: the choices above).
            // As the 3.34 list: no parent field where the person has no parent to pick (one bounded query).
            'parent_remote'          => $inline || !$this->remotePickers() || !$this->offersParent($board, $user) ? null : $this->choicesUrl($board, self::PICK_PARENT),
            'custom_fields'          => $rows,
            'required_custom_fields' => $rows !== [],
            'transition_reason'      => $reason,
            // Since 3.33.0 (TB-HEADER-FORM): `web_ui.add_task.description_rows`.
            'description_rows' => $inline ? null : $this->addTaskDescriptionRows,
        ]);
    }

    /**
     * Since 3.27.0: the fields a new task in `$data`'s column requires (none without a column of the board).
     *
     * @return list<TransitionField>
     */
    private function createRequirements(TaskBoard $board, TaskFormData $data, UserInterface $user): array
    {
        foreach ($board->getColumns() as $column) {
            if ($column->getId() === $data->columnId) {
                return $this->taskManager->checkTransition($board, null, $column, $user, new ColumnTransitionVia(ColumnTransitionVia::WEB, ColumnTransitionVia::OP_CREATE), $data->tags)->required;
            }
        }

        return [];
    }

    /**
     * Since 3.27.0: the add task dialog — the remote dialog's fragment, else a page with the same form (no JavaScript);
     * `$status` 422 shows a refused post again, with what was entered.
     *
     * @param FormInterface<TaskFormData> $form
     * @param list<TransitionField> $required
     * @param array<string, mixed> $picker
     */
    private function renderAddTask(Request $request, TaskBoard $board, FormInterface $form, array $required, array $picker = [], int $status = Response::HTTP_OK): Response
    {
        $calendar = $request->query->getBoolean('calendar');
        $query    = $calendar ? ['calendar' => 1] : [];
        $target   = $this->safeTargetPath($request);
        if ($calendar && $target !== null) {
            $query['_target_path'] = $target;
        }
        $vars = ['board' => $board, 'taskForm' => $form->createView(), 'addTaskQuery' => $query, 'transitionFields' => $required] + $picker;
        if ($this->isRemoteDialogRequest($request)) {
            return $this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/dialog/fragment.html.twig', [
                'dialog_template' => '@NowoTaskBoardBundle/manage/_add_task_modal.html.twig',
                'dialog_vars'     => $vars,
            ], new Response(status: $status)));
        }

        return $this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/dialog/page.html.twig', [
            'page'            => new ShowPage(new PageHeader($this->translator->trans('task_board.board.add_task', [], TaskBoardPages::DOMAIN)), bundle: TaskBoardPages::BUNDLE, layout: $this->pageLayout()),
            'dialog_template' => '@NowoTaskBoardBundle/manage/_add_task_modal.html.twig',
            'dialog_vars'     => $vars,
            'dialog_back_url' => ($calendar ? $target : null) ?? $this->generateUrl($this->routes['board']['name'], ['boardId' => $board->getId()]),
        ], new Response(status: $status)));
    }

    /**
     * Since 3.6.0: the add column dialog (the board's column management is the access, as for the write).
     */
    #[Route('/tools/task-board/board/{boardId}/column/new', name: 'nowo_task_board_column_new', methods: ['GET'])]
    public function newColumnDialog(string $boardId, Request $request): Response
    {
        $user  = $this->requireUser();
        $board = $this->findBoardForColumns($boardId, $user);
        if (!$this->isRemoteDialogRequest($request)) {
            return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
        }

        return $this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/dialog/fragment.html.twig', [
            'dialog_template' => '@NowoTaskBoardBundle/manage/_add_column_modal.html.twig',
            'dialog_vars'     => ['board' => $board, 'columnForm' => $this->createColumnForm(new BoardColumnFormData())->createView()],
        ]));
    }

    /**
     * Since 3.6.0: the edit column dialog of one column of the board (another board's column id is a 404), with the
     * column's own values, its delete form and the host's delete warnings for it.
     */
    #[Route('/tools/task-board/board/{boardId}/column/{columnId}/edit', name: 'nowo_task_board_column_edit', methods: ['GET'])]
    public function editColumnDialog(string $boardId, string $columnId, Request $request): Response
    {
        $user   = $this->requireUser();
        $board  = $this->findBoardForColumns($boardId, $user);
        $column = $this->findColumn($board, $columnId);
        if (!$this->isRemoteDialogRequest($request)) {
            return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
        }

        $icon = $column->getIcon();
        $form = $this->createColumnForm(new BoardColumnFormData(
            name: $column->getName(),
            color: $column->getColor(),
            // A stored icon the server would no longer store opens as "No icon" (audit JM-I7).
            icon: $icon !== null && $icon !== '' && ColumnIcon::normalize($icon) === null ? null : $icon,
            humansOnly: $column->isHumansOnly(),
        ), $icon);
        $canDelete = $board->getColumns()->count() > 1;

        return $this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/dialog/fragment.html.twig', [
            'dialog_template' => '@NowoTaskBoardBundle/manage/_edit_column_modal.html.twig',
            'dialog_vars'     => [
                'board'            => $board,
                'column'           => $column,
                'editColumnForm'   => $form->createView(),
                'editColumnUrl'    => $this->generateUrl($this->routes['column_update']['name'], ['boardId' => $boardId, 'columnId' => $columnId]),
                'columnDeleteForm' => $canDelete
                    ? $this->csrfActionForm('task_board_column_delete', $this->generateUrl($this->routes['column_delete']['name'], ['boardId' => $boardId, 'columnId' => $columnId]))->createView()
                    : null,
                'columnDeleteWarning' => implode("\n", $this->columnDeleteWarnings($board, $user)[$columnId] ?? []),
            ],
        ]));
    }

    /**
     * Since 3.6.0: the query the add task opener of a board with `?taskTemplate=` forwards to its dialog.
     *
     * @return array<string, string>
     */
    private function addTaskOpenQuery(): array
    {
        $query = $this->currentRequest()?->query;
        $out   = [];
        foreach ([TaskTemplatePickerType::FIELD_TEMPLATE, TaskTemplatePickerType::FIELD_TITLE] as $key) {
            $value = $query?->get($key);
            if (is_string($value) && $value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * Since 3.6.0: a write posted from an on-demand dialog (`X-Nowo-Dialog: 1`) that ends in a redirect answers
     * 204 + `X-Nowo-Redirect` (the dialog closes, the page goes there, the flash survives); any other request keeps the redirect.
     */
    private function answerDialogWrite(Request $request, RedirectResponse $redirect): Response
    {
        return $this->isRemoteDialogRequest($request)
            ? $this->remoteDialog()->redirect($redirect->getTargetUrl(), request: $request)
            : $redirect;
    }

    /**
     * Since 2.16.0 (Beacon spec 234, FR-061): the add-task dialog's Template picker (`taskTemplatePicker`) when the board
     * offers the user templates. `?taskTemplate=<id>` pre-fills `$data` from a template the board offers (any other id
     * is ignored, as if none were chosen) and opens the dialog (`openAddTask`); `?taskTitle=` keeps the title typed.
     *
     * @return array<string, mixed>
     */
    private function templatePicker(object $user, TaskBoard $board, TaskFormData $data): array
    {
        if (!$this->taskTemplates instanceof TaskTemplateManager) {
            return [];
        }
        $choices = [];
        foreach ($this->taskTemplates->usableOn($user, $board) as $template) {
            $choices[$template->getName()] ??= $template->getId();
        }
        if ($choices === []) {
            return [];
        }
        $query    = $this->currentRequest()?->query;
        $asked    = $query?->get(TaskTemplatePickerType::FIELD_TEMPLATE);
        $template = is_string($asked) && $asked !== '' ? $this->taskTemplates->usable($user, $board, $asked) : null;
        if ($template instanceof TaskTemplate) {
            $this->taskTemplates->prefill($template, $board, $data);
            $title = $query?->get(TaskTemplatePickerType::FIELD_TITLE);
            if (is_string($title)) {
                $data->title = mb_substr(trim($title), 0, TaskFormType::TITLE_MAX);
            }
        }
        $picker = $this->container->get('form.factory')->createNamed('', TaskTemplatePickerType::class, null, [
            'action'    => $this->generateUrl($this->routes['board']['name'], ['boardId' => $board->getId()]),
            'templates' => $choices,
            'selected'  => $template?->getId(),
        ]);

        return ['taskTemplatePicker' => $picker->createView(), 'openAddTask' => $template instanceof TaskTemplate];
    }

    /**
     * Since 2.10.0 (spec 216, FR-010): the host's warning lines per column id ({@see TaskBoardEvents::COLUMN_DELETE_CHECK}),
     * asked once per page and only when a column can be deleted.
     *
     * @return array<string, list<string>>
     */
    private function columnDeleteWarnings(TaskBoard $board, UserInterface $user): array
    {
        if (!$this->eventDispatcher instanceof EventDispatcherInterface || $board->getColumns()->count() < 2) {
            return [];
        }
        $ids = [];
        foreach ($board->getColumns() as $column) {
            $ids[] = $column->getId();
        }
        $check = new ColumnDeleteCheckEvent($board->getId(), $board->getTenantKey(), $ids, $user);
        $this->eventDispatcher->dispatch($check, TaskBoardEvents::COLUMN_DELETE_CHECK);

        return $check->getAllWarnings();
    }

    /**
     * Since 1.11: deletes a column; its tasks move to the first remaining column. The last column is kept.
     */
    #[Route('/tools/task-board/board/{boardId}/column/{columnId}/delete', name: 'nowo_task_board_column_delete', methods: ['POST'])]
    public function deleteColumn(string $boardId, string $columnId, Request $request): Response
    {
        return $this->answerDialogWrite($request, $this->deleteColumnRedirect($boardId, $columnId, $request));
    }

    private function deleteColumnRedirect(string $boardId, string $columnId, Request $request): RedirectResponse
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_column_delete'));
        $board  = $this->findBoardForColumns($boardId, $user);
        $column = $this->findColumn($board, $columnId);

        try {
            $deleted = $this->columnManager->delete($column, $user);
        } catch (TaskReopenRefusedException) {
            $this->logRefused('column_delete_limit');
            $this->addFlash('error', 'task_board.flash.column_delete_refused');

            return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
        } catch (ColumnTransitionRefusedException $refused) {
            // Since 2.16.0 (audit PC-M1): the column transition policy refused a task the deletion would move; nothing changed.
            $this->logRefused('column_delete_transition_policy');
            $this->addFlash('error', $this->transitionMessage($refused));

            return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
        } catch (TaskBoardRestructureRefusedException) {
            return $this->sharedColumnsRefused($boardId);
        } catch (TaskTreeRefusedException) {
            // Since 2.21.1 (audit SF3-L1): a task of the column changed meanwhile (an out-of-date copy with unsaved changes);
            // nothing was written.
            return $this->columnChangedMeanwhile($boardId);
        }
        if ($deleted) {
            $this->logWrite('column_delete', ['board_id' => $boardId, 'column_id' => $columnId]);
        }
        $this->addFlash($deleted ? 'success' : 'error', $deleted ? 'task_board.flash.column_deleted' : 'task_board.flash.column_last');

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    /**
     * Since 1.11: saves the board's columns as a named column set.
     */
    #[Route('/tools/task-board/board/{boardId}/column-sets', name: 'nowo_task_board_column_set_create', methods: ['POST'])]
    public function createColumnSet(string $boardId, Request $request): RedirectResponse
    {
        $user    = $this->requireUser();
        $board   = $this->findBoardForColumns($boardId, $user);
        $manager = $this->requireColumnSets();

        $form = $this->createForm(ColumnSetFormType::class, new ColumnSetFormData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var ColumnSetFormData $data */
            $data = $form->getData();
            $set  = $manager->saveFromBoard($board, $data->name, $user);
            $this->logWrite('column_set_create', ['board_id' => $boardId, 'column_set_id' => $set->getId()]);
            $this->addFlash('success', 'task_board.flash.column_set_saved');
        }

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    /**
     * Since 1.11: appends copies of a column set's columns to the board.
     */
    #[Route('/tools/task-board/board/{boardId}/column-sets/apply', name: 'nowo_task_board_column_set_apply', methods: ['POST'])]
    public function applyColumnSet(string $boardId, Request $request): RedirectResponse
    {
        $user    = $this->requireUser();
        $board   = $this->findBoardForColumns($boardId, $user);
        $manager = $this->requireColumnSets();

        $form = $this->createForm(ColumnSetApplyFormType::class, new ColumnSetApplyFormData(), [
            'column_set_choices' => $this->columnSetChoices($manager->available($user, $board)),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var ColumnSetApplyFormData $data */
            $data = $form->getData();
            $set  = $manager->find((string) $data->columnSetId, $user, $board);
            if ($set instanceof ColumnSet) {
                try {
                    $manager->applyToBoard($set, $board, $user);
                } catch (TaskBoardRestructureRefusedException) {
                    return $this->sharedColumnsRefused($boardId);
                }
                $this->logWrite('column_set_apply', ['board_id' => $boardId, 'column_set_id' => $set->getId()]);
                $this->addFlash('success', 'task_board.flash.column_set_applied');
            }
        }

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    /**
     * Since 1.11: deletes a column set (its creator or a manage role, unless a COLUMN_SET_ACCESS_CHECK listener
     * decides otherwise); boards keep the columns they got from it.
     */
    #[Route('/tools/task-board/board/{boardId}/column-sets/{setId}/delete', name: 'nowo_task_board_column_set_delete', methods: ['POST'])]
    public function deleteColumnSet(string $boardId, string $setId, Request $request): RedirectResponse
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_column_set_delete'));
        $board   = $this->findBoardForColumns($boardId, $user);
        $manager = $this->requireColumnSets();
        $set     = $manager->find($setId, $user, $board) ?? throw new NotFoundHttpException('Column set not found.');

        if (!$this->resourceAccessChecker->canDeleteColumnSet($user, $set)) {
            throw $this->createAccessDeniedException('Column set access denied.');
        }

        $manager->delete($set);
        $this->logWrite('column_set_delete', ['board_id' => $boardId, 'column_set_id' => $setId]);
        $this->addFlash('success', 'task_board.flash.column_set_deleted');

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    #[Route('/tools/task-board/board/{boardId}/column', name: 'nowo_task_board_column_create', methods: ['POST'])]
    public function createColumn(string $boardId, Request $request): Response
    {
        return $this->answerDialogWrite($request, $this->createColumnRedirect($boardId, $request));
    }

    private function createColumnRedirect(string $boardId, Request $request): RedirectResponse
    {
        $user  = $this->requireUser();
        $board = $this->findBoardForColumns($boardId, $user);

        $form = $this->createColumnForm(new BoardColumnFormData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var BoardColumnFormData $data */
            $data = $form->getData();
            try {
                // @igor-ignore - HTTP handler delegates to services; no controller worker state.
                $column = $this->columnManager->add($board, $data, $user);
            } catch (TaskBoardRestructureRefusedException) {
                return $this->sharedColumnsRefused($boardId);
            }
            $this->logWrite('column_create', ['board_id' => $boardId, 'column_id' => $column->getId()]);
            $this->addFlash('success', 'task_board.flash.column_added');
        } else {
            $this->flashColumnIconError($form);
        }

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    #[Route('/tools/task-board/board/{boardId}/column/{columnId}', name: 'nowo_task_board_column_update', methods: ['POST'])]
    public function updateColumn(string $boardId, string $columnId, Request $request): Response
    {
        return $this->answerDialogWrite($request, $this->updateColumnRedirect($boardId, $columnId, $request));
    }

    private function updateColumnRedirect(string $boardId, string $columnId, Request $request): RedirectResponse
    {
        $user   = $this->requireUser();
        $board  = $this->findBoardForColumns($boardId, $user);
        $column = $this->findColumn($board, $columnId);

        $form = $this->createColumnForm(new BoardColumnFormData(
            name: $column->getName(),
            color: $column->getColor(),
            icon: $column->getIcon(),
            humansOnly: $column->isHumansOnly(),
        ), $column->getIcon());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var BoardColumnFormData $data */
            $data = $form->getData();
            // Since 2.9.0 (audit JM-L1): an edit that does not post the icon (the grid's <select> had no option for it) keeps it.
            if ($form->has('icon') && !array_key_exists('icon', $request->request->all($form->getName()))) {
                $data->icon = $column->getIcon();
            }
            try {
                $this->columnManager->update($column, $data, $user);
            } catch (TaskBoardRestructureRefusedException) {
                return $this->sharedColumnsRefused($boardId);
            } catch (TaskTreeRefusedException) {
                // Since 2.21.1 (audit SF3-L1): a retype found a task of the column changed meanwhile; nothing was written.
                return $this->columnChangedMeanwhile($boardId);
            }
            $this->logWrite('column_update', ['board_id' => $boardId, 'column_id' => $columnId]);
            $this->addFlash('success', 'task_board.flash.column_updated');
        } else {
            $this->flashColumnIconError($form);
        }

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    /**
     * Since 2.21.1 (audit SF3-L1): a column delete or retype found a task of the column changed by a concurrent write (an
     * out-of-date copy holding unsaved changes); nothing was written.
     */
    private function columnChangedMeanwhile(string $boardId): RedirectResponse
    {
        $this->logRefused('column_changed_meanwhile');
        $this->addFlash('error', 'task_board.flash.column_changed_meanwhile');

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    /**
     * Since 2.19.0 (audit PW-H1): a column edit on a board whose folder shares its statuses needs the right on every board
     * of the folder; nothing was changed.
     */
    private function sharedColumnsRefused(string $boardId): RedirectResponse
    {
        $this->logRefused('column_shared_status_set');
        $this->addFlash('error', 'task_board.flash.column_shared_refused');

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    #[Route('/tools/task-board/board/{boardId}/columns/reorder', name: 'nowo_task_board_column_reorder', methods: ['POST'])]
    public function reorderColumns(string $boardId, Request $request): RedirectResponse
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrf($request, 'task_board_column_reorder');
        $board = $this->findBoardForColumns($boardId, $user);

        $order = $request->request->all('columnOrder');
        foreach ($order as $columnId) {
            if (!is_string($columnId)) {
                throw new BadRequestHttpException('columnOrder must be a list of column ids.');
            }
        }

        if ($order !== []) {
            try {
                $this->columnManager->reorder($board, $order, $user);
            } catch (TaskBoardRestructureRefusedException) {
                return $this->sharedColumnsRefused($boardId);
            }
            $this->logWrite('column_reorder', ['board_id' => $boardId, 'columns' => count($order)]);
        }

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]);
    }

    #[Route('/tools/task-board/board/{boardId}/create', name: 'nowo_task_board_task_create', methods: ['POST'])]
    public function createTask(string $boardId, Request $request): Response
    {
        $user  = $this->requireUser();
        $board = $this->findBoard($boardId, $user, true);

        // Since 1.12: `?inline=1` is the inline "+ New task" of a column or a list group — the compact form (title and
        // the hidden column, normal priority) — and comes back to `_target_path` (the board or the list).
        // Since 3.11.0 (Beacon 2026-12-01): the quick add takes one task per line; the dialog chooses a parent.
        $inline  = $request->query->getBoolean('inline');
        $created = null;
        $parents = $inline ? [] : $this->parentTasks($board, $user);
        $form    = $this->createAddTaskForm($board, $user, new TaskFormData(), $inline, $parents, []);
        $form->handleRequest($request);
        // Since 3.27.0 (Beacon minor B): the add task dialog takes the fields the chosen column requires (the form again
        // with their rows, on the same post).
        $required = [];
        if (!$inline && $form->isSubmitted()) {
            /** @var TaskFormData $posted */
            $posted   = $form->getData();
            $required = $this->createRequirements($board, $posted, $user);
            if ($required !== []) {
                $form = $this->createAddTaskForm($board, $user, new TaskFormData(), false, $parents, $required);
                $form->handleRequest($request);
            }
        }

        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote picker's parent, resolved and checked here (an error on the field
        // refuses the post).
        $remoteParent = !$inline && $form->isSubmitted() && $form->has('parentQuery') ? $this->pickedParent($board, $user, $form) : null;
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var TaskFormData $data */
            $data = $form->getData();

            try {
                // The form accepts only the offered parents (an active task of this board the user may edit).
                // Since 3.33.0 (TB-HEADER-FORM): a quick add refused for required fields comes here too (below).
                $created = $this->createTasks($board, $data, $inline ? TaskConstraints::quickAddLines($data->title) : [$data->title], $user, $remoteParent ?? $parents[(string) $data->parentId][0] ?? null, $inline ? TransitionInput::none() : $this->addTaskInput($form, $required));
            } catch (ColumnTransitionRefusedException $refused) {
                if ($inline) {
                    // Since 3.33.0 (TB-HEADER-FORM): the quick add of a column whose create requires fields (no JavaScript,
                    // or a requirement added after the page was drawn) opens the full Add task form with its first line.
                    return $this->quickAddToFullForm($board, $data);
                }
                // Only the dialog's own refusal comes here: a field became required (or the column changed) between the
                // checks and the locks. The dialog again, 422, with what was entered; nothing was written.
                $required = $this->mergeFields($required, $refused->missingFields());
                $again    = $this->createAddTaskForm($board, $user, new TaskFormData(), false, $parents, $required);
                $again->handleRequest($request);
                $this->markMissing($again, $refused->missingFields());

                return $this->renderAddTask($request, $board, $again, $required, [], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        } elseif ($form->isSubmitted() && !$inline) {
            // Since 3.27.0 (Beacon minor B): the dialog (and its page) shows a refused post again with its errors, 422.
            return $this->renderAddTask($request, $board, $form, $required, [], Response::HTTP_UNPROCESSABLE_ENTITY);
        } elseif ($form->isSubmitted()) {
            // Since 1.15: a refused task (e.g. a title over 255 characters) says why instead of vanishing.
            $this->flashFormErrors($form);
        }

        // Since 2.1.0 (spec 214, FR-030): the calendar's add dialog comes back to the calendar.
        $target = $inline || $request->query->getBoolean('calendar') ? $this->safeTargetPath($request) : null;

        return $this->answerDialogWrite($request, $this->redirect($this->withCreatedCard($target ?? $this->generateUrl($this->routes['board']['name'], ['boardId' => $boardId]), $boardId, $created)));
    }

    /**
     * Since 3.34.0 (board.cards.progressive): the board page after a create shows the new card (`#nowo-task-card-<id>`, the
     * last one created; in progressive mode its column loads batches until it is there). Only the board page: another
     * target (the list, the calendar) stays as it was.
     */
    private function withCreatedCard(string $url, string $boardId, ?Task $created): string
    {
        $board = $this->generateUrl($this->routes['board']['name'], ['boardId' => $boardId]);
        if (!$created instanceof Task || parse_url($url, PHP_URL_PATH) !== parse_url($board, PHP_URL_PATH)) {
            return $url;
        }

        return explode('#', $url, 2)[0] . '#nowo-task-card-' . $created->getId();
    }

    /**
     * Since 3.33.0 (TB-HEADER-FORM): 303 to the Add task page of the quick add's column, with its first line as the title
     * (`?taskTitle=`); nothing was written.
     */
    private function quickAddToFullForm(TaskBoard $board, TaskFormData $data): RedirectResponse
    {
        $first = TaskConstraints::quickAddLines($data->title)[0] ?? '';

        return $this->redirectToRoute($this->routes['task_new']['name'], array_filter([
            'boardId'                           => $board->getId(),
            'column'                            => $data->columnId,
            TaskTemplatePickerType::FIELD_TITLE => $first === '' ? null : mb_substr($first, 0, TaskFormType::TITLE_MAX),
        ], static fn (?string $value): bool => $value !== null && $value !== ''), Response::HTTP_SEE_OTHER);
    }

    /**
     * Since 3.27.0: the reason and the custom field values of the add task form (the fields `$required` only).
     *
     * @param FormInterface<TaskFormData> $form
     * @param list<TransitionField> $required
     */
    private function addTaskInput(FormInterface $form, array $required): TransitionInput
    {
        $reason = $form->has(TaskFormType::TRANSITION_REASON) ? $form->get(TaskFormType::TRANSITION_REASON)->getData() : null;

        return new TransitionInput(is_string($reason) ? $reason : null, $this->transitionValues($form, $required));
    }

    /**
     * Since 3.27.0: the error "This column requires this field." on each of `$missing` the form has.
     *
     * @param FormInterface<mixed> $form
     * @param list<TransitionField> $missing
     */
    private function markMissing(FormInterface $form, array $missing): void
    {
        foreach ($missing as $field) {
            $name = $field->kind === TransitionFieldKind::Reason
                ? ($form->has('reason') ? 'reason' : TaskFormType::TRANSITION_REASON)
                : TaskCustomFieldForm::PREFIX . str_replace('-', '_', $field->id);
            if ($form->has($name)) {
                $form->get($name)->addError(new FormError($this->translator->trans('task_board.transition.field_required', [], 'NowoTaskBoardBundle')));
            }
        }
    }

    /**
     * Since 3.11.0 (Beacon 2026-12-01): one task per title (the quick add's lines, in order; the dialog's one title), after
     * one quota check for all of them. The first refusal (the column transition policy, the subtask depth) stops the
     * rest; the tasks created before it stay, and the flash says how many were added.
     *
     * Since 3.34.0: returns the last task created when it has a card of its own on the board (null: none).
     *
     * @param list<string> $titles
     */
    private function createTasks(TaskBoard $board, TaskFormData $data, array $titles, UserInterface $user, ?Task $parent, TransitionInput $input): ?Task
    {
        // Since 3.11.1 (audit ZGN-L1): the subtask route's rule — the parent needs the per-task edit right, checked again
        // at the write (a host's TASK_ACCESS_CHECK may have changed its answer since the dialog was shown).
        if ($parent instanceof Task && !$this->resourceAccessChecker->canEditTask($user, $parent)) {
            $this->logRefused('task_parent_not_editable');
            $this->addFlash('error', 'task_board.flash.parent_not_editable');

            return null;
        }
        $refusal = $this->quota->refusal(TaskBoardQuotaCheckEvent::ACTION_TASK_CREATE, $board->getTenantKey(), $board, count($titles), $user);
        if ($refusal !== null) {
            $this->addFlash('error', $refusal);

            return null;
        }
        $created = 0;
        $last    = null;
        try {
            foreach ($titles as $title) {
                $one        = clone $data;
                $one->title = $title;
                $task       = $this->taskManager->create($board, $one, $user, $parent, null, null, $input);
                $this->logWrite('task_create', ['board_id' => $board->getId(), 'task_id' => $task->getId(), 'parent_id' => $parent?->getId()]);
                ++$created;
                $last = $task;
            }
        } catch (ColumnTransitionRefusedException $refused) {
            // Since 3.27.0 (Beacon minor B): empty required fields go back to the dialog; since 3.33.0 (TB-HEADER-FORM) the
            // quick add's too (the full Add task form with its first line).
            if ($created === 0 && $refused->decision->requiresFields()) {
                $this->logRefused('task_transition_fields');

                throw $refused;
            }
            // Since 2.16.0 (spec 234): the host's column transition policy refused the column.
            $this->logRefused('task_transition_policy');
            $this->addFlash('error', $refused->decision->requiresFields() ? 'task_board.transition.fields_required' : $this->transitionMessage($refused));
        } catch (TaskCustomFieldRefusedException) {
            // Since 3.27.0 (audit ZQC L1): a value the required field does not take (an option removed meanwhile).
            $this->logRefused('task_transition_value');
            $this->addFlash('error', 'task_board.transition.value_refused');
        } catch (TaskTreeRefusedException $refused) {
            // Since 3.11.0: the chosen parent is at `max_subtask_depth`, or its tree changed meanwhile.
            $this->logRefused('task_subtask_' . $refused->reason);
            $this->addFlash('error', $refused->reason === TaskTreeRefusedException::TOO_DEEP ? 'task_board.flash.subtask_too_deep' : 'task_board.flash.subtask_conflict');
        }
        if ($created > 1) {
            $this->addFlash('success', $this->translator->trans('task_board.flash.tasks_created', ['%count%' => $created], TaskBoardPages::DOMAIN));
        }

        // A subtask has no card of its own with board.top_level_only: nothing to show on the board.
        return $parent instanceof Task && $this->topLevelOnly ? null : $last;
    }

    /**
     * Since 3.11.0 (Beacon 2026-12-01): the parents the add task dialog offers — the board's active tasks (as the board
     * page loads them, at most `board.max_tasks`), each under its ancestors, by id. The form's choices are their ids (a
     * posted id that is not one of them is refused by the form); the labels are indented by depth.
     * Since 3.11.1 (audit ZGN-L1): only the tasks `$user` may edit ({@see TaskBoardResourceAccessChecker::taskEditDecider()},
     * the subtask route's `canEditTask()` rule); a task kept out still orders its descendants.
     *
     * @return array<string, array{0: Task, 1: string}> id => [task, label]
     */
    private function parentTasks(TaskBoard $board, UserInterface $user): array
    {
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote picker searches the parents instead (no board load here).
        if ($this->remotePickers()) {
            return [];
        }
        [$tasks] = $this->boardTasks($board);
        $canEdit = $this->pickDecider($board, $user, self::PICK_PARENT, $tasks);
        // Since 3.34.1: a task the person may not read (asked only when it is not offered) does not indent its subtasks.
        $visible  = $this->taskRelations()->reader($user, $tasks);
        $editable = [];
        foreach ($tasks as $task) {
            $editable[$task->getId()] = $canEdit($task);
        }
        $tasks   = array_filter($tasks, static fn (Task $task): bool => $editable[$task->getId()] || $visible($task));
        $parents = [];
        foreach (TaskTree::fromTasks($tasks)->ordered() as [$task, $depth]) {
            if (!$editable[$task->getId()]) {
                continue;
            }
            $number                  = $this->taskNumbers instanceof TaskNumberLedger ? $task->getNumber() : null;
            $prefix                  = $number === null ? '' : ($task->getBoard()->getNumberPrefix() !== null ? $task->getBoard()->getNumberPrefix() . '-' . $number : '#' . $number) . ' ';
            $parents[$task->getId()] = [$task, str_repeat('— ', $depth) . $prefix . $task->getTitle()];
        }

        return $parents;
    }

    /**
     * @param array<string, array{0: Task, 1: string}> $parents
     *
     * @return array<string, string> id => label
     */
    private function parentChoices(array $parents): array
    {
        return array_map(static fn (array $parent): string => $parent[1], $parents);
    }

    #[Route('/tools/task-board/board/{boardId}/import', name: 'nowo_task_board_board_import', methods: ['GET', 'POST'])]
    public function importBoard(string $boardId, Request $request): Response
    {
        $user  = $this->requireUser();
        $board = $this->findBoard($boardId, $user, true);
        // Since 1.25: importing is its own decision (BoardAccessCheckEvent::ACTION_IMPORT_TASKS).
        if (!$this->resourceAccessChecker->canImportTasks($user, $board)) {
            throw $this->createAccessDeniedException('Task import denied.');
        }

        // Since 2.0.0 the form scaffold prints the form, so the form holds its own action.
        $form = $this->createForm(TaskImportFormType::class, new TaskImportFormData(), [
            'action' => $this->generateUrl($this->routes['board_import']['name'], ['boardId' => $boardId]),
        ]);
        $form->handleRequest($request);

        /** @var TaskImportFormData $data */
        $data = $form->getData();
        // The file field is NotBlank: a valid submission always carries the upload.
        $file = $form->isSubmitted() && $form->isValid() ? $data->file : null;
        if ($file !== null) {
            $result = $this->importOrchestrator->import(
                board: $board,
                source: $data->source,
                content: (string) file_get_contents($file->getPathname()),
                filename: (string) $file->getClientOriginalName(),
                actor: $user,
                // Since 1.22 every import is an idempotent upsert; the deprecated skipExisting is not passed on.
                options: new TaskImportOptions(createMissingColumns: $data->createMissingColumns),
            );

            foreach ($this->importErrors($result) as $error) {
                $this->addFlash('error', $error);
            }

            foreach ($result->warnings as $warning) {
                $this->addFlash('warning', $warning);
            }

            if (!$result->hasErrors()) {
                $this->addFlash('success', $this->translator->trans('task_board.flash.import_summary', [
                    '%created%'   => (string) $result->created,
                    '%updated%'   => (string) $result->updated,
                    '%unchanged%' => (string) $result->unchanged,
                    '%skipped%'   => (string) $result->skipped,
                    '%columns%'   => (string) $result->columnsCreated,
                ], 'NowoTaskBoardBundle'));
            }

            return $this->answerDialogWrite($request, $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $boardId]));
        }

        $view = $form->createView();

        // Since 3.6.0 (owner rule 2026-11-23): UiKit's remote dialog gets the form as a fragment, 422 in place when invalid.
        if ($this->remoteDialog()->isDialog($request)) {
            // Since 3.24.0 (TB-IMPORT-HOST): `templates.import_dialog` (a host's dialog content); the access checks above stay.
            return $this->remoteDialog()->fragment($this->render($this->templates['import_dialog'] ?? '@NowoTaskBoardBundle/manage/_import_dialog.html.twig', [
                'board'         => $board,
                'importForm'    => $view,
                'action'        => $view->vars['action'],
                'help_link'     => null,
                'help_id'       => 'board-' . $board->getId(),
                'actions_order' => $this->importDialogActionsOrder,
                'dialog'        => true,
            ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK)));
        }

        return $this->render($this->templates['import'], [
            'page' => new FormPage(
                new PageHeader(
                    TaskBoardPages::label('task_board.import.title'),
                    TaskBoardPages::label('task_board.import.subtitle'),
                    [
                        Action::route('custom', $this->routes['board']['name'], ['boardId' => $boardId], TaskBoardPages::label('task_board.view.back_board')),
                        ...($this->dashboardRoute !== null ? [Action::route('custom', $this->dashboardRoute, [], TaskBoardPages::label('task_board.action.back'))] : []),
                    ],
                    [new Crumb(TaskBoardTwigExtension::boardLabel($board), $this->generateUrl($this->routes['board']['name'], ['boardId' => $boardId]))],
                    breadcrumbsMode: 'own',
                ),
                $view,
                TaskBoardPages::label('task_board.import.form.submit'),
                bundle: TaskBoardPages::BUNDLE,
                layout: $this->pageLayout(),
            ),
            'board'          => $board,
            'importForm'     => $view,
            'dashboardRoute' => $this->dashboardRoute,
        ]);
    }

    /**
     * Since 1.18: imports a file of tasks as subtasks of a task — the top-level rows under the task, the rest under
     * their `parent` — with their Gantt relations (the bundle's own CSV / JSON documents them; third-party exports
     * work too). Needs edit rights on the task.
     */
    #[Route('/tools/task-board/task/{taskId}/import', name: 'nowo_task_board_task_import', methods: ['GET', 'POST'])]
    public function importIntoTask(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);
        if (!$this->resourceAccessChecker->canImportIntoTask($user, $task)) {
            throw $this->createAccessDeniedException('Task import denied.');
        }
        $form = $this->createSubtaskImportForm($task, $this->dialogRouteExtra($request));
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_SUBTASK_IMPORT, ['subtaskImportForm' => $form->createView()]);
        }
        $form->handleRequest($request);
        /** @var TaskImportFormData $data */
        $data = $form->getData();
        $file = $form->isSubmitted() && $form->isValid() ? $data->file : null;
        if ($file === null && $form->isSubmitted() && $this->isRemoteDialogRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_SUBTASK_IMPORT, ['subtaskImportForm' => $form->createView()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($file === null) {
            $this->addFlash('error', 'task_board.flash.import_file_required');

            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_SUBTASKS);
        }

        $result = $this->importOrchestrator->import(
            board: $task->getBoard(),
            source: $data->source,
            content: (string) file_get_contents($file->getPathname()),
            filename: (string) $file->getClientOriginalName(),
            actor: $user,
            options: new TaskImportOptions(createMissingColumns: $data->createMissingColumns),
            parentTask: $task,
        );
        $this->logWrite('task_import', ['task_id' => $taskId, 'created' => $result->created, 'updated' => $result->updated, 'errors' => count($result->errors)]);
        foreach ([...$this->importErrors($result), ...$result->warnings] as $index => $message) {
            $this->addFlash($index < count($result->errors) ? 'error' : 'warning', $message);
        }
        if (!$result->hasErrors()) {
            $this->addFlash('success', $this->translator->trans('task_board.flash.subtask_import_summary', [
                '%created%'      => (string) $result->created,
                '%updated%'      => (string) $result->updated,
                '%unchanged%'    => (string) $result->unchanged,
                '%skipped%'      => (string) $result->skipped,
                '%dependencies%' => (string) $result->dependenciesCreated,
            ], 'NowoTaskBoardBundle'));
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_SUBTASKS);
    }

    #[Route('/tools/task-board/board/{boardId}/list', name: 'nowo_task_board_list', methods: ['GET'])]
    public function listView(string $boardId): Response
    {
        $user         = $this->requireUser();
        $board        = $this->findBoard($boardId, $user);
        $canEditBoard = $this->resourceAccessChecker->canEditBoard($user, $board);
        // Completed tasks (last column) stay visible so the column filter can show "Done" work.
        [$tasks, $taskWindow] = $this->boardTasks($board);
        // Since 2.19.0 (FR-028): a column per custom field, and the operator filter of the query string.
        $request = $this->currentRequest();
        $custom  = $this->customFieldList instanceof TaskCustomFieldListView && $request instanceof Request
            ? $this->customFieldList->prepare($request, $board, $tasks)
            : ['tasks' => $tasks, 'customFields' => [], 'customValues' => [], 'customFieldFilter' => null];
        $tasks = $custom['tasks'];
        // Since 3.21.0: votes on the rows (and `?sort=votes`); nothing on a board with votes off.
        $votes = $this->voteView?->page($board, $user, $tasks, $request?->query->get(TaskVoteView::SORT_PARAMETER));
        $tasks = $votes['tasks'] ?? $tasks;

        $priorities = [];
        $columns    = [];
        foreach ($tasks as $task) {
            $priorities[$task->getPriority()->value] = true;
            $column                                  = $task->getColumn();
            if ($column !== null) {
                $columns[$column->getName()] = true;
            }
        }

        $priorityNames = array_map(strval(...), array_keys($priorities));
        $columnNames   = array_map(strval(...), array_keys($columns));
        $this->primeAvatars($tasks);
        // Since 3.16.0 (TB-SYNC-CREATOR): the remote creators of the page in one query, and the Created by options.
        $creators = $this->syncPeople?->creatorChoices($tasks);
        // Since 1.23: the archived tasks of the board; since 2.31.0 one CSRF-only Restore form for all of them (each row's
        // button posts it with its own formaction), no form per row (owner rule 2026-11-23).
        $archived = $this->taskRepository instanceof ArchiveAwareTaskRepositoryInterface ? $this->taskRepository->findArchivedByBoard($board, $this->maxTasks) : [];

        return $this->render($this->templates['list'], [
            'board'       => $board,
            'fieldsUrl'   => $this->fieldsUrl($user, $board),
            'tasks'       => $tasks,
            'taskTree'    => TaskTree::fromTasks($tasks),
            'priorities'  => $priorityNames,
            'columnNames' => $columnNames,
            'filterForm'  => $this->formFactory()->createNamed('', TaskListFilterType::class, null, [
                'priorities'   => $priorityNames,
                'column_names' => $columnNames,
                'task_numbers' => $this->taskNumbers instanceof TaskNumberLedger,
                // Since 2.23.0 (Beacon spec 242).
                'questions' => $this->questionView instanceof TaskQuestionView,
                // Since 3.16.0 (TB-SYNC-CREATOR): the Created by filter and column (null: neither).
                'creators' => $creators,
            ])->createView(),
            'dashboardRoute'  => $this->dashboardRoute,
            'panelTargetPath' => $this->currentRequestUri(),
            // Since 1.12: the list groups the tasks by column, each group with its inline "+ New task".
            'canEditBoard'    => $canEditBoard,
            'inlineTaskForms' => $canEditBoard ? $this->inlineTaskForms($board, $this->buildColumnChoices($board)) : [],
            // Since 3.33.0 (TB-HEADER-FORM).
            'quickAddDialogs' => $canEditBoard ? $this->quickAddDialogs($board, $user) : [],
            'commentCounts'   => $this->commentCounts($tasks),
            'openQuestions'   => $this->questionView?->openCounts($tasks) ?? [],
            // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the rows' logged minutes in one query (no time entry query per row).
            'loggedMinutes' => $this->loggedMinutes($tasks),
            'taskWindow'    => $taskWindow,
            // Since 1.23: the archived tasks of the board (most recent first) and their Restore form.
            'archivedTasks' => $archived,
            'restoreForm'   => $canEditBoard && $archived !== [] ? $this->csrfActionForm('task_board_task_restore')->createView() : null,
            // Since 2.19.0 (FR-028).
            'customFields'      => $custom['customFields'],
            'customValues'      => $custom['customValues'],
            'customFieldFilter' => $custom['customFieldFilter'],
        ] + ($votes['view'] ?? []));
    }

    /**
     * Since 1.23: makes an archived task active again (any archive reason; editors of the task only). A task a
     * provider sync archived is archived again by the next sync if the provider still does not list it.
     */
    #[Route('/tools/task-board/task/{taskId}/restore', name: 'nowo_task_board_task_restore', methods: ['POST'])]
    public function restoreTask(string $taskId, Request $request): RedirectResponse
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_restore'));
        // Since 1.29.0: a completed task is not an active task, so restoring it adds nothing to the limit.
        try {
            if ($this->taskManager->restore($task, $user)) {
                $this->logWrite('task_restore', ['task_id' => $taskId]);
                $this->addFlash('success', 'task_board.flash.task_restored');
            }
        } catch (TaskReopenRefusedException) {
            $this->addFlash('error', 'task_board.flash.task_restore_refused');
        }

        return $this->redirectToRoute($this->routes['list']['name'], ['boardId' => $task->getBoard()->getId()]);
    }

    #[Route('/tools/task-board/board/{boardId}/gantt', name: 'nowo_task_board_gantt', methods: ['GET'])]
    public function ganttView(string $boardId): Response
    {
        $user  = $this->requireUser();
        $board = $this->findBoard($boardId, $user);
        // Completed tasks are drawn as finished bars (and keep their subtasks attached to the tree).
        [$tasks, $taskWindow] = $this->boardTasks($board);
        // Since 1.15: `?scale=hours|days|weeks|months` (default days) and the week start of the request.
        $scale    = GanttScale::fromQuery($this->currentRequest()?->query->get('scale'));
        $timeline = $this->ganttBuilder->build($tasks, $scale, $this->weekStartResolver?->resolve() ?? WeekStart::Monday);

        return $this->render($this->templates['gantt'], [
            'board'           => $board,
            'timeline'        => $timeline,
            'scale'           => $scale,
            'scales'          => GanttScale::cases(),
            'dashboardRoute'  => $this->dashboardRoute,
            'panelTargetPath' => $this->currentRequestUri(),
            'taskWindow'      => $taskWindow,
        ]);
    }

    /**
     * Since 2.1.0 (spec 214, FR-018 to FR-022): the board's dated tasks by day (`calendar.enabled`). Everything it shows is in
     * the URL (`mode`, `date` and the filters), and the query reads only the tasks that overlap the visible days.
     */
    #[Route('/tools/task-board/board/{boardId}/calendar', name: 'nowo_task_board_calendar', methods: ['GET'])]
    public function calendarView(string $boardId, Request $request): Response
    {
        $user       = $this->requireUser();
        $board      = $this->findBoard($boardId, $user);
        $repository = $this->taskRepository;
        // A host's own repository without the interface: a setup error the bundle's repository never hits.
        // @codeCoverageIgnoreStart
        if (!$repository instanceof TaskCalendarRepositoryInterface) {
            throw new LogicException('calendar.enabled needs a task repository that implements ' . TaskCalendarRepositoryInterface::class . '.');
        }
        // @codeCoverageIgnoreEnd

        // all(): a repeated parameter (`mode[]=`) is ignored here, where `get()` would answer 400.
        $query     = $request->query->all();
        $mode      = CalendarMode::fromQuery($query['mode'] ?? null);
        $date      = $this->calendarBuilder->day($query['date'] ?? null);
        $weekStart = $this->weekStartResolver?->resolve() ?? WeekStart::Monday;
        $columns   = $this->buildColumnChoices($board);
        // Choices are label => id: two people with one name both stay, told apart by a running number (since 3.34.0 the
        // name only, never an e-mail: "Ana", "Ana (#2)", Q7).
        $assignees = [];
        foreach (UserLabel::options($repository->findCalendarAssignees($board)) as $id => $label) {
            $assignees[$label] = (string) $id;
        }

        $filter      = TaskCalendarFilter::fromQuery($query, array_values($assignees), array_values($columns));
        [$from, $to] = $this->calendarBuilder->range($mode, $date, $weekStart);
        $tasks       = $repository->findForCalendar($board, $from, $to, $filter, $this->maxTasks);
        $total       = count($tasks) < $this->maxTasks ? count($tasks) : $repository->countForCalendar($board, $from, $to, $filter);

        $editable = [];
        foreach ($tasks as $task) {
            $editable[$task->getId()] = $this->resourceAccessChecker->canEditTask($user, $task);
        }

        // Since 2.14.0: the host's day annotations of the visible days (none without calendar.day_annotation_provider).
        // Since 2.14.1 (audit NN-L1): a failing provider never breaks the calendar; it renders without annotations, as
        // in 2.13, and the failure is logged.
        try {
            $annotations = $this->dayAnnotator?->annotate(
                new CalendarViewer(UserIdResolver::getId($user), $board->getId(), $board->getTenantKey()),
                new CalendarDateRange($from->format('Y-m-d'), $to->modify('-1 day')->format('Y-m-d')),
                $tasks,
            );
        } catch (Throwable $exception) {
            $annotations = null;
            $this->logger->warning('TaskBoard calendar day annotations failed: {message}', ['bundle' => 'nowo_task_board', 'exception' => $exception, 'message' => $exception->getMessage()]);
        }

        // Since 2.24.0: the events of the calendar event sources for this viewer and the board's tenant (none without a
        // source; a failing source is left out and logged by the collector).
        $viewer = new CalendarViewer(UserIdResolver::getId($user), $board->getId(), $board->getTenantKey());
        $events = $this->eventCollector?->collect($viewer, new CalendarDateRange($from->format('Y-m-d'), $to->modify('-1 day')->format('Y-m-d'))) ?? [];

        $canEditBoard = $this->resourceAccessChecker->canEditBoard($user, $board);
        $filterForm   = $this->formFactory()->createNamed('', TaskCalendarFilterType::class, [
            'mode'      => $mode->value,
            'date'      => $date->format('Y-m-d'),
            'assignee'  => $filter->assignee,
            'priority'  => $filter->priority?->value,
            'column'    => $filter->columnId,
            'tag'       => $filter->tag,
            'completed' => $filter->completed,
            'subtasks'  => $filter->subtasks,
        ], ['assignees' => $assignees, 'columns' => $columns]);

        return $this->render($this->templates['calendar'], [
            'board'    => $board,
            'calendar' => $calendar = $this->calendarBuilder->build($mode, $date, $weekStart, $tasks, $editable, $annotations, $events),
            // Since 2.14.0: a drag snaps to the next working day of the viewer (with a provider only).
            'skipNonWorkingDays' => $this->skipNonWorkingDays && $annotations instanceof CalendarAnnotations,
            'calendarModes'      => CalendarMode::cases(),
            'calendarQuery'      => $filter->toQuery(),
            'calendarFiltered'   => $filter->isActive(),
            'filterForm'         => $filterForm->createView(),
            'undatedCount'       => $repository->countUndated($board, $filter),
            'dashboardRoute'     => $this->dashboardRoute,
            'panelTargetPath'    => $this->currentRequestUri(),
            'taskWindow'         => new TaskWindow(count($tasks), $total, $this->maxTasks),
            'canEditBoard'       => $canEditBoard,
            'scheduleForm'       => in_array(true, $editable, true) ? $this->formFactory()->createNamed('', TaskScheduleFormType::class)->createView() : null,
            // Since 2.24.0: the Move event dialog, when the viewer may try to move an event of the page.
            'eventMoveForm' => $calendar->anyMovableEvent ? $this->formFactory()->createNamed('', CalendarEventMoveFormType::class)->createView() : null,
        ]);
    }

    /**
     * Since 2.1.0 (spec 214, FR-026 to FR-028): changes a task's dates, from a drag, the Reschedule dialog or Undo. An empty date
     * clears it; a missing one is refused, so a partial request never clears a date. Out of reach: 404. Read-only: 403.
     */
    #[Route('/tools/task-board/task/{taskId}/schedule', name: 'nowo_task_board_task_schedule', methods: ['POST'])]
    public function scheduleTask(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrf($request, TaskScheduleFormType::CSRF_TOKEN_ID);

        $task = $this->taskRepository->findById($taskId);
        if (!$task instanceof Task || $this->tenantContext?->owns($task->getBoard(), $user) === false || !$this->resourceAccessChecker->canViewTask($user, $task)) {
            throw new NotFoundHttpException('Task not found.');
        }
        if (!$this->resourceAccessChecker->canEditTask($user, $task)) {
            throw $this->createAccessDeniedException('Task is read-only.');
        }
        if (!$request->request->has('start') || !$request->request->has('due')) {
            throw new BadRequestHttpException('Both dates are required.');
        }

        $error = null;

        try {
            $this->taskManager->reschedule($task, $this->scheduleDay($request->request->getString('start')), $this->scheduleDay($request->request->getString('due')), $user);
            $this->logWrite('task_schedule', ['task_id' => $taskId]);
        } catch (InvalidTaskScheduleException) {
            $error = 'task_board.form.task.start_after_due';
        } catch (InvalidArgumentException) {
            $error = 'task_board.calendar.failed';
        }

        $date    = ($task->getDueAt() ?? $task->getStartAt())?->format('Y-m-d');
        $message = $error ?? ($date !== null ? 'task_board.calendar.moved' : 'task_board.calendar.dates_cleared');
        $text    = $this->translator->trans($message, ['%date%' => (string) $date], 'NowoTaskBoardBundle');

        if ($this->isPanelRequest($request)) {
            return new JsonResponse(
                $error !== null ? ['message' => $text] : ['message' => $text, 'start' => $task->getStartAt()?->format('Y-m-d'), 'due' => $task->getDueAt()?->format('Y-m-d')],
                $error !== null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
            );
        }

        $this->addFlash($error !== null ? 'error' : 'success', $text);
        $target = $this->safeTargetPath($request);

        return $target !== null ? $this->redirect($target) : $this->redirectToRoute($this->routes['calendar']['name'], ['boardId' => $task->getBoard()->getId()]);
    }

    /**
     * Since 2.24.0: moves an event of a calendar event source to another day (a drag or the Move event dialog), for a viewer who
     * may open the board. The body (form-encoded): `source`, `id`, `date` (the new first day, `Y-m-d`), `expected_start` /
     * `expected_end` / `all_day` / `version` (as the page showed them) and `_token`.
     *
     * Audit UW-TB-1 / UW-TB-2: the browser's values are only compared, never used. The route reads the event again through
     * the source for this viewer (as the page did) and answers 404 when the source does not return it, 403 when it is
     * read-only and 409 (`X-Error-Code: CALENDAR_EVENT_CHANGED`) when its start, end, all-day flag or version differ from what
     * the page showed; nothing is written in those cases. The new start and end are computed from the stored values (same
     * time of day and duration, whole days). Then the source decides ({@see CalendarEventReschedulerInterface}): 200 moved,
     * 404, 403, 409 changed meanwhile (`X-Error-Code`), 409 / 503 lock conflict (`X-Conflict-Code`, REQ-RUNTIME-003 rule 6).
     * 400 a malformed request. The answer is JSON: `{message, code}`, plus `start`, `end` and `version` when moved.
     */
    #[Route('/tools/task-board/board/{boardId}/calendar/event-reschedule', name: 'nowo_task_board_calendar_event_reschedule', methods: ['POST'])]
    public function rescheduleCalendarEvent(string $boardId, Request $request): JsonResponse
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrf($request, CalendarEventMoveFormType::CSRF_TOKEN_ID);
        $board     = $this->findBoard($boardId, $user);
        $sourceKey = $request->request->getString('source');
        $collector = $this->eventCollector;
        $source    = $collector?->rescheduler($sourceKey);
        if (!$collector instanceof CalendarEventCollector || !$source instanceof CalendarEventReschedulerInterface) {
            return $this->eventAnswer(Response::HTTP_NOT_FOUND, 'task_board.calendar.event_not_found', CalendarEventRescheduleResult::CODE_NOT_FOUND);
        }

        $zone = $collector->timezone();

        try {
            $shown = $this->eventShown($request, $zone);
        } catch (InvalidArgumentException) {
            return $this->eventAnswer(Response::HTTP_BAD_REQUEST, 'task_board.calendar.failed', self::EVENT_INVALID);
        }

        $viewer = new CalendarViewer(UserIdResolver::getId($user), $board->getId(), $board->getTenantKey());
        $day    = $shown->firstDay($zone);
        // Audit UW2-5: a target day outside the calendar's years is refused before the source is read.
        $target = DateTimeImmutable::createFromFormat('!Y-m-d', $shown->date, $zone);
        if (!$target instanceof DateTimeImmutable || !$this->calendarBuilder->isInRange($target)) {
            return $this->eventAnswer(Response::HTTP_BAD_REQUEST, 'task_board.calendar.failed', self::EVENT_INVALID);
        }

        try {
            $stored = $collector->find($viewer, $sourceKey, $shown->id, new CalendarDateRange($day, $day));
        } catch (Throwable $failure) {
            // Audit UW2-1: nothing was written yet, so a lock conflict of the re-read is always CONFLICT_001 (retry is safe).
            return $this->eventFailure($failure, false);
        }
        if (!$stored instanceof CalendarEvent) {
            return $this->eventAnswer(Response::HTTP_NOT_FOUND, 'task_board.calendar.event_not_found', CalendarEventRescheduleResult::CODE_NOT_FOUND);
        }
        if ($stored->readOnly) {
            return $this->eventAnswer(Response::HTTP_FORBIDDEN, 'task_board.calendar.event_forbidden', CalendarEventRescheduleResult::CODE_FORBIDDEN);
        }
        if (!$shown->matches($stored)) {
            return $this->eventAnswer(Response::HTTP_CONFLICT, 'task_board.calendar.event_changed', CalendarEventRescheduleResult::CODE_CHANGED);
        }

        try {
            $change = CalendarEventReschedule::toDay($stored->id, $stored->start, $stored->end, $stored->version, $stored->allDay, $shown->date, $zone);
            // Audit HY-L1: only the years the calendar shows.
            if (!$this->calendarBuilder->isInRange($change->start) || !$this->calendarBuilder->isInRange($change->end)) {
                throw new InvalidArgumentException('Not a day of the calendar.');
            }
        } catch (InvalidArgumentException) {
            return $this->eventAnswer(Response::HTTP_BAD_REQUEST, 'task_board.calendar.failed', self::EVENT_INVALID);
        }

        try {
            $result = $source->reschedule($viewer, $change);
        } catch (Throwable $failure) {
            return $this->eventFailure($failure);
        }

        return match ($result->status) {
            CalendarEventRescheduleStatus::Ok           => $this->eventMoved($change, $result, $sourceKey),
            CalendarEventRescheduleStatus::Conflict     => $this->eventAnswer(Response::HTTP_CONFLICT, 'task_board.calendar.event_changed', (string) $result->code),
            CalendarEventRescheduleStatus::Forbidden    => $this->eventAnswer(Response::HTTP_FORBIDDEN, 'task_board.calendar.event_forbidden', (string) $result->code),
            CalendarEventRescheduleStatus::NotFound     => $this->eventAnswer(Response::HTTP_NOT_FOUND, 'task_board.calendar.event_not_found', CalendarEventRescheduleResult::CODE_NOT_FOUND),
            CalendarEventRescheduleStatus::LockConflict => $this->eventLockConflict($result),
        };
    }

    /** Since 2.24.0: what the page showed of the event, and the new day; InvalidArgumentException when a value is missing or malformed. */
    private function eventShown(Request $request, DateTimeZone $zone): CalendarEventShown
    {
        $body    = $request->request;
        $id      = $body->getString('id');
        $allDay  = $body->getString('all_day') === '1';
        $version = $body->getString('version');
        $date    = $body->getString('date');
        $start   = $this->eventInstant($body->getString('expected_start'), $allDay, $zone);
        $end     = $this->eventInstant($body->getString('expected_end'), $allDay, $zone);
        $day     = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!CalendarEvent::isPrintable($id, CalendarEvent::MAX_ID_LENGTH) || ($version !== '' && !CalendarEvent::isPrintable($version, CalendarEvent::MAX_VERSION_LENGTH))
            || !$day instanceof DateTimeImmutable || $day->format('Y-m-d') !== $date || $end < $start) {
            throw new InvalidArgumentException('Not an event move.');
        }

        return new CalendarEventShown($id, $start, $end, $allDay, $version !== '' ? $version : null, $date);
    }

    /** Since 2.24.0: an expected start or end as the page sent it: `Y-m-d` for an all-day event, ISO 8601 with an offset otherwise. */
    private function eventInstant(string $value, bool $allDay, DateTimeZone $zone): DateTimeImmutable
    {
        $instant = $allDay ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone) : DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);
        if (!$instant instanceof DateTimeImmutable || $instant->format($allDay ? 'Y-m-d' : DateTimeInterface::ATOM) !== $value) {
            throw new InvalidArgumentException('Not an instant.');
        }

        return $instant;
    }

    /**
     * Since 2.24.0: a source that threw: a lock conflict in the chain answers per REQ-RUNTIME-003 rule 6; anything else is
     * rethrown. Since 2.25.0 (audit UW2-1) `$committed` false (the re-read before `reschedule()`) answers CONFLICT_001 whatever
     * the chain says; null (the `reschedule()` call) reads it from the chain.
     */
    private function eventFailure(Throwable $failure, ?bool $committed = null): JsonResponse
    {
        if (!LockConflictChain::isConflict($failure)) {
            throw $failure;
        }

        return $this->eventLockConflict(CalendarEventRescheduleResult::lockConflict($committed ?? LockConflictChain::committed($failure), LockConflictChain::retryAfterHint($failure)));
    }

    private function eventMoved(CalendarEventReschedule $change, CalendarEventRescheduleResult $result, string $source): JsonResponse
    {
        $this->logWrite('calendar_event_reschedule', ['source' => $source, 'event_id' => $change->eventId]);
        $format = $change->allDay ? 'Y-m-d' : DateTimeInterface::ATOM;

        return new JsonResponse([
            'message' => $this->translator->trans('task_board.calendar.event_moved', ['%date%' => $change->start->format('Y-m-d')], 'NowoTaskBoardBundle'),
            'start'   => $change->start->format($format),
            'end'     => $change->end->format($format),
            'version' => $result->version,
        ]);
    }

    /**
     * Since 2.24.0 (REQ-RUNTIME-003 rule 6): a lock conflict: the shared policy's status (409 by default) with
     * `X-Conflict-Code: CONFLICT_001` and `Retry-After` when nothing was written, `CONFLICT_002` and no `Retry-After` when
     * part of it was.
     */
    private function eventLockConflict(CalendarEventRescheduleResult $result): JsonResponse
    {
        $policy  = $this->conflictPolicy ?? new ConflictResponsePolicy();
        $code    = $result->committed ? self::CONFLICT_PARTIAL : self::CONFLICT;
        $headers = [ConflictResponsePolicy::CODE_HEADER => $code];
        if (!$result->committed) {
            // Audit UW-TB-4: at least one second, as LockConflictChain::retryAfterHint() (Retry-After: 0 invites a hot loop).
            $headers['Retry-After'] = (string) max(1, $policy->retryAfter($result->retryAfterSeconds));
        }

        return $this->eventAnswer($policy->status, $result->committed ? 'task_board.calendar.event_partial' : 'task_board.calendar.event_busy', $code, $headers, false);
    }

    /**
     * Since 2.24.0: a refused move: `{message, code}`, with the code in `X-Error-Code` (a domain code) unless it is a lock
     * conflict, whose code goes in `X-Conflict-Code` only.
     *
     * @param array<string, string> $headers
     */
    private function eventAnswer(int $status, string $message, string $code, array $headers = [], bool $domainCode = true): JsonResponse
    {
        if ($domainCode) {
            $headers[self::ERROR_CODE_HEADER] = $code;
        }

        return new JsonResponse(['message' => $this->translator->trans($message, [], 'NowoTaskBoardBundle'), 'code' => $code], $status, $headers);
    }

    /**
     * Since 2.1.0 (spec 214, FR-010): a task by its number. A number names a task in a scope: the tenant of the URL, or `?board=`
     * where there is no tenant to tell (`scope: board`, or no tenancy). Unknown, retired and unreadable answer the same 404. An
     * alias of a task moved to another tenant goes to that tenant's page, for whoever may read it there.
     */
    #[Route('/tools/task-board/n/{number}', name: 'nowo_task_board_task_by_number', requirements: ['number' => TaskBoardRouteLoader::NUMBER_REQUIREMENT], methods: ['GET'])]
    public function taskByNumber(string $number, Request $request): RedirectResponse
    {
        $user  = $this->requireUser();
        $scope = $this->numberScopeOfRequest($request, $user);
        $task  = $scope !== null ? $this->taskNumbers?->find($scope, (int) $number) : null;
        if (!$task instanceof Task || !$this->resourceAccessChecker->canViewTask($user, $task)) {
            throw new NotFoundHttpException('Task not found.');
        }

        $parameters = ['taskId' => $task->getId()];
        if ($this->tenantContext?->owns($task->getBoard(), $user) === false) {
            return $this->taskPageInItsTenant($task, $user) ?? throw new NotFoundHttpException('Task not found.');
        }

        return $this->redirectToRoute($this->routes['task']['name'], $parameters);
    }

    /**
     * Since 2.5.0 (TB-14): the old address of a task moved to another tenant. The task page of a task whose board is not
     * the URL's tenant goes to the task's page in its tenant now, for whoever may read it there; anyone else gets the
     * 404 they got before, so nothing tells them the task exists. Null: not such a task (the caller keeps its 404).
     */
    private function movedTaskRedirect(string $taskId, UserInterface $user): ?RedirectResponse
    {
        $task = $this->taskRepository->findById($taskId);
        if (!$task instanceof Task || $this->tenantContext?->owns($task->getBoard(), $user) !== false || !$this->resourceAccessChecker->canViewTask($user, $task)) {
            return null;
        }

        return $this->taskPageInItsTenant($task, $user);
    }

    /** The task page in the task's own tenant; null when the user has no tenant of that key. */
    private function taskPageInItsTenant(Task $task, UserInterface $user): ?RedirectResponse
    {
        $tenant = $this->tenantContext?->tenantOfKey((string) $task->getBoard()->getTenantKey(), $user);

        return $tenant instanceof TaskBoardTenant
            ? $this->redirectToRoute($this->routes['task']['name'], ['taskId' => $task->getId(), 'tenantSlug' => $tenant->slug])
            : null;
    }

    private function numberScopeOfRequest(Request $request, UserInterface $user): ?string
    {
        $tenant = $this->tenantContext?->current($user);
        if ($tenant instanceof TaskBoardTenant && $this->taskNumberScope?->isPerTenant() === true) {
            return $tenant->key;
        }

        $boardId = $request->query->all()['board'] ?? null;
        $board   = is_string($boardId) ? $this->boardRepository->findById($boardId) : null;
        if (!$board instanceof TaskBoard || $this->tenantContext?->owns($board, $user) === false || !$this->resourceAccessChecker->canViewBoard($user, $board)) {
            return null;
        }

        return $this->taskNumberScope?->keyOf($board);
    }

    /** A day of the schedule route: null when empty. */
    private function scheduleDay(string $value): ?DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        // Audit HY-L1: only the years the calendar shows. Year 0000 also fails on PostgreSQL.
        if (!$day instanceof DateTimeImmutable || $day->format('Y-m-d') !== $value || !$this->calendarBuilder->isInRange($day)) {
            throw new InvalidArgumentException('Not a day.');
        }

        return $day;
    }

    #[Route('/tools/task-board/task/{taskId}', name: 'nowo_task_board_task', methods: ['GET', 'POST'])]
    public function task(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        try {
            $task = $this->findTask($taskId, $user, detail: true);
        } catch (NotFoundHttpException $notFound) {
            // Since 2.5.0 (TB-14): a task moved to another tenant, opened at its old address (a page, not a panel fetch).
            // Audit IM-I12: HEAD answers as GET.
            $moved = in_array($request->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true) && !$this->isPanelRequest($request) ? $this->movedTaskRedirect($taskId, $user) : null;

            return $moved ?? throw $notFound;
        }

        $taskForm = $this->createTaskEditForm($task);
        $taskForm->handleRequest($request);

        if ($taskForm->isSubmitted() && !$this->resourceAccessChecker->canEditTask($user, $task)) {
            throw $this->createAccessDeniedException();
        }

        if ($taskForm->isSubmitted() && $taskForm->isValid()) {
            /** @var TaskFormData $data */
            $data = $taskForm->getData();
            $this->keepTheColumnUnlessChanged($taskForm, $request, $data, $task);
            $saved = false;
            try {
                // Since 2.31.0 (REQ-RUNTIME-003 rule 4): a custom field changed meanwhile refuses the save before anything is written.
                $this->customFieldForm?->assertUnchanged($taskForm, $task);
                // Since 3.27.0 (audit ZQC L3): a column change takes the values of the fields its transition requires from
                // the form's own custom field rows, so the save is not refused for fields filled in the same form.
                $transition = $this->editTransitionInput($taskForm, $task, $data, $user);
                $this->taskManager->update($task, $data, $user, null, $transition);
                // Since 2.19.0 (FR-028): the custom field rows, each through TaskCustomFieldManager::setField() (since
                // 3.27.0 not those the column change wrote).
                $changedFields = [];
                foreach ($this->customFieldForm?->save($taskForm, $task, $user, $changedFields, array_map(strval(...), array_keys($transition->customFields))) ?? [] as $refusedField) {
                    $this->addFlash('warning', $this->translator->trans('task_board.custom_field.refused', ['%field%' => $refusedField], 'NowoTaskBoardBundle'));
                }
                // Since 2.31.0 (REQ-RUNTIME-003 rule 4): a custom field someone else changed between the checks and its write.
                foreach ($changedFields as $changedField) {
                    $this->addFlash('warning', $this->translator->trans('task_board.custom_field.changed_meanwhile', ['%field%' => $changedField], 'NowoTaskBoardBundle'));
                }
                $this->logWrite('task_update', ['task_id' => $taskId]);
                $this->addFlash('success', 'task_board.flash.task_updated');
                $saved = true;
            } catch (ColumnTransitionRefusedException $refused) {
                // Since 2.16.0 (spec 234): the host's column transition policy refused the column; nothing is saved.
                $this->logRefused('task_transition_policy');
                $this->addFlash('error', $this->transitionMessage($refused));
            } catch (TaskCustomFieldRefusedException) {
                // Since 3.27.0 (audit ZQC L3): a required field's value the field does not take; nothing is saved.
                $this->logRefused('task_transition_value');
                $this->addFlash('error', 'task_board.transition.value_refused');
            } catch (TaskReopenRefusedException) {
                // Since 2.2.1: a column change in the form is a move, so the host's limit refuses it as on the board; nothing is saved.
                $this->logRefused('task_reopen_limit');
                $this->addFlash('error', 'task_board.flash.task_reopen_refused');
            } catch (TaskTreeRefusedException|TaskChangedException) {
                // Since 2.21.1 (audit SF3-L1): a column change in the form found the task changed meanwhile, as a move does;
                // since 2.31.0 (REQ-RUNTIME-003 rule 4) also a save of a form whose task someone else saved meanwhile. Nothing is saved; the page shows the task as it is now.
                $this->logRefused('task_changed_meanwhile');
                $this->addFlash('error', 'task_board.flash.task_changed_meanwhile');
            }
            // Since 3.28.0 (audit ZQC-v2 nit): after a refused save the panel shows the task as stored, not the values of
            // the write that was rolled back.
            if (!$saved) {
                $task = $this->storedTask($task);
            }

            return $this->afterTaskWrite($request, $task, $user);
        }

        // Since 1.11: a fetch (side panel) gets the panel fragment, with the form errors (422) after an invalid save.
        if ($this->isPanelRequest($request)) {
            return $this->renderTaskPanel($request, $task, $user, $taskForm, $taskForm->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }

        return $this->render($this->templates['task'], [
            'page' => new ShowPage(new PageHeader($task->getTitle()), bundle: TaskBoardPages::BUNDLE, layout: $this->pageLayout()),
        ] + $this->taskViewData($task, $user, $taskForm));
    }

    /**
     * Since 1.11: the task editing panel without layout (edit form, members, subtasks, links, priority) for hosts that
     * open a task in a side drawer. Its forms post to the usual routes and come back to `_target_path` (a local path,
     * default the task's board), or answer the refreshed fragment when they are sent with fetch.
     */
    #[Route('/tools/task-board/task/{taskId}/panel', name: 'nowo_task_board_task_panel', methods: ['GET'])]
    public function taskPanel(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();

        return $this->renderTaskPanel($request, $this->findTask($taskId, $user, detail: true), $user);
    }

    #[Route('/tools/task-board/task/{taskId}/advance', name: 'nowo_task_board_task_advance', methods: ['POST'])]
    public function advanceTask(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_advance'));
        $task     = $this->findTask($taskId, $user, true);
        $action   = $request->request->getString('action');
        $columnId = $request->request->getString('columnId');

        try {
            $success = match (true) {
                $action === 'previous' => $this->taskManager->moveToPreviousColumn($task, $user),
                $action === 'next'     => $this->taskManager->moveToNextColumn($task, $user),
                $action === 'done'     => $this->taskManager->moveToDone($task, $user),
                $columnId !== ''       => $this->taskManager->moveToColumn($task, $columnId, $user),
                default                => false,
            };
        } catch (TaskReopenRefusedException) {
            $this->logRefused('task_reopen_limit');
            $this->addFlash('error', 'task_board.flash.task_reopen_refused');
            $success = false;
        } catch (ColumnTransitionRefusedException $refused) {
            // Since 3.27.0 (Beacon minor B): empty required fields go to the "Move task" dialog's page.
            if ($refused->decision->requiresFields() && isset($this->routes['task_transition']) && !$this->isPanelRequest($request)) {
                $this->logRefused('task_transition_fields');
                $url = $this->transitionUrl($task, $refused->transition->to->id, null);

                return $this->isRemoteDialogRequest($request) ? $this->remoteDialog()->redirect($url, request: $request) : $this->redirect($url, Response::HTTP_SEE_OTHER);
            }
            // Since 2.16.0 (spec 234).
            $this->logRefused('task_transition_policy');
            $this->addFlash('error', $this->transitionMessage($refused));
            $success = false;
        } catch (TaskTreeRefusedException) {
            // Since 2.21.0 (Beacon spec 239, audit SF-L1): the task changed meanwhile; nothing was written.
            $this->logRefused('task_changed_meanwhile');
            $this->addFlash('error', 'task_board.flash.task_changed_meanwhile');
            $success = false;
        }

        if ($success) {
            $this->logWrite('task_advance', ['task_id' => $taskId, 'column_id' => $task->getColumn()?->getId()]);
            $flashKey = match ($action) {
                'previous' => 'task_board.flash.task_moved_previous',
                'next'     => 'task_board.flash.task_moved_next',
                'done'     => 'task_board.flash.task_moved_done',
                default    => 'task_board.flash.task_updated',
            };
            $this->addFlash('success', $flashKey);
        }

        return $this->afterTaskWrite($request, $task, $user);
    }

    #[Route('/tools/task-board/task/{taskId}/move', name: 'nowo_task_board_task_move', methods: ['POST'])]
    public function moveTask(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrf($request, 'task_board_task_move');
        $task     = $this->findTask($taskId, $user, true);
        $columnId = $request->request->getString('columnId');
        $position = $request->request->getInt('position', $task->getPosition());
        // Since 3.34.0: a drop on the board is "at the end of the column" (`placement=end`), whatever the browser knows of
        // the column (subtasks without a card, cards not loaded yet); the renumbering clamps it to the last place.
        if ($request->request->getString('placement') === 'end') {
            $position = PHP_INT_MAX;
        }

        try {
            $this->taskManager->move($task, $columnId !== '' ? $columnId : null, $position, $user);
            $this->logWrite('task_move', ['task_id' => $taskId, 'column_id' => $task->getColumn()?->getId(), 'position' => $position]);
        } catch (ColumnNotFoundException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        } catch (TaskReopenRefusedException $exception) {
            // Since 1.29.0 (audit HN-M1): the task stays. The board's drag reloads on 409, so the flash shows on that page.
            $this->logRefused('task_reopen_limit');
            $this->addFlash('error', 'task_board.flash.task_reopen_refused');
            if ($this->isPanelRequest($request)) {
                return new JsonResponse(['refused' => $exception->refusal->code, 'message' => $this->translator->trans('task_board.flash.task_reopen_refused', [], 'NowoTaskBoardBundle')], Response::HTTP_CONFLICT);
            }
        } catch (ColumnTransitionRefusedException $refused) {
            // Since 3.27.0 (Beacon minor B): empty required fields open the "Move task" dialog (422 with its URL), a page
            // post goes to that dialog's page; nothing was written.
            if ($refused->decision->requiresFields() && isset($this->routes['task_transition'])) {
                $this->logRefused('task_transition_fields');
                $dialogUrl = $this->transitionUrl($task, $refused->transition->to->id, $position);
                if ($this->isPanelRequest($request)) {
                    return new JsonResponse(['refused' => $refused->decision->code, 'message' => $this->translator->trans('task_board.transition.fields_required', [], 'NowoTaskBoardBundle'), 'fields' => array_map(static fn (TransitionField $field): array => $field->toArray(), $refused->missingFields()), 'dialogUrl' => $dialogUrl], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                return $this->redirect($dialogUrl, Response::HTTP_SEE_OTHER);
            }
            // Since 2.16.0 (spec 234): the task stays; the board's drag reloads on 409, so the flash shows on that page.
            $this->logRefused('task_transition_policy');
            $this->addFlash('error', $this->transitionMessage($refused));
            if ($this->isPanelRequest($request)) {
                return new JsonResponse(['refused' => $refused->decision->code, 'message' => $this->translator->trans($this->transitionMessage($refused), [], 'NowoTaskBoardBundle')], Response::HTTP_CONFLICT);
            }
        } catch (TaskTreeRefusedException $refused) {
            // Since 2.21.0 (Beacon spec 239, audit SF-L1): the task (or a card of its column) changed meanwhile; nothing was
            // written. The board's drag reloads on 409 and shows the flash.
            $this->logRefused('task_changed_meanwhile');
            $this->addFlash('error', 'task_board.flash.task_changed_meanwhile');
            if ($this->isPanelRequest($request)) {
                return new JsonResponse(['refused' => $refused->reason, 'message' => $this->translator->trans('task_board.flash.task_changed_meanwhile', [], 'NowoTaskBoardBundle')], Response::HTTP_CONFLICT);
            }
        }

        return $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $task->getBoard()->getId()]);
    }

    /**
     * Since 3.27.0 (Beacon minor B): moves the task to a column whose transition requires fields (a reason, custom
     * fields) — GET answers the "Move task" dialog (the remote dialog's fragment, else a page with the same form), POST +
     * CSRF writes the move with what was entered, in one transaction (the re-check under the locks refuses a field that
     * became required meanwhile: the dialog again, 422, nothing written). The access of the move (the edit right on the
     * task); a column of another board is not found. The column and the position are the query's (`columnId`,
     * `position`), checked here; after the move the page goes to the task's board, a URL built from the route.
     */
    #[Route('/tools/task-board/task/{taskId}/transition', name: 'nowo_task_board_task_transition', methods: ['GET', 'POST'])]
    public function transitionTask(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        // Beacon S-1: a task the user may not see is not found (another tenant's, another board's reach), as a column of
        // another board; one they may only read is refused, as the move is.
        $task = $this->taskRepository->findById($taskId);
        if (!$task instanceof Task || $this->tenantContext?->owns($task->getBoard(), $user) === false || !$this->resourceAccessChecker->canViewTask($user, $task)) {
            throw new NotFoundHttpException('Task not found.');
        }
        if (!$this->resourceAccessChecker->canEditTask($user, $task)) {
            throw $this->createAccessDeniedException('Task access denied.');
        }
        $column = $this->boardColumn($task, $request->query->getString('columnId'));
        $raw    = $request->query->get('position');
        $at     = is_string($raw) && ctype_digit($raw) ? (int) $raw : null;
        $check  = $this->taskManager->checkTransition($task->getBoard(), $task, $column, $user, ColumnTransitionVia::web());
        $form   = $this->createTransitionForm($task, $column, $at, $check->required);
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_TRANSITION, $this->transitionDialogData($form, $column, $check->required));
        }
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            throw new BadRequestHttpException('The move is missing.');
        }
        $this->denyOnRootErrors($form);
        if (!$form->isValid()) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_TRANSITION, $this->transitionDialogData($form, $column, $check->required), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        /** @var TaskTransitionFormData $data */
        $data  = $form->getData();
        $input = new TransitionInput($data->reason, $this->transitionValues($form, $check->required));

        try {
            $this->taskManager->move($task, $column->getId(), $at ?? $this->columnEnd($column), $user, ColumnTransitionVia::web(), $input);
            $this->logWrite('task_transition', ['task_id' => $taskId, 'column_id' => $column->getId()]);
            $this->addFlash('success', 'task_board.flash.task_updated');
        } catch (ColumnTransitionRefusedException|TaskReopenRefusedException|TaskTreeRefusedException $refused) {
            if ($refused instanceof ColumnTransitionRefusedException && $refused->decision->requiresFields()) {
                // A field became required (or was emptied) between the dialog and the locks: the dialog again, with what
                // was entered and the fields asked now.
                $this->logRefused('task_transition_fields');
                $required = $this->mergeFields($check->required, $refused->missingFields());
                $again    = $this->createTransitionForm($task, $column, $at, $required);
                $again->handleRequest($request);
                $this->markMissing($again, $refused->missingFields());

                return $this->renderTaskDialog($request, $task, self::DIALOG_TRANSITION, $this->transitionDialogData($again, $column, $required), Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            // The policy, the reopen limit or a task changed meanwhile: nothing was written; the board says why.
            $this->logRefused('task_transition_refused');
            $this->addFlash('error', TaskMenuController::moveRefusal($refused));
        } catch (TaskCustomFieldRefusedException) {
            $this->addFlash('error', 'task_board.transition.value_refused');
        }

        // Beacon S-4: same origin, built from the route, never from the request.
        $board = $this->generateUrl($this->routes['board']['name'], ['boardId' => $task->getBoard()->getId()]);

        return $this->isRemoteDialogRequest($request) ? $this->remoteDialog()->redirect($board, request: $request) : $this->redirect($board, Response::HTTP_SEE_OTHER);
    }

    #[Route('/tools/task-board/task/{taskId}/link', name: 'nowo_task_board_task_link', methods: ['GET', 'POST'])]
    public function attachLink(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);

        $form = $this->createForm(TaskLinkFormType::class, new TaskLinkFormData());
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_LINK, $this->linkDialogData($form));
        }
        $form->handleRequest($request);
        if ($this->invalidInDialog($request, $form)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_LINK, $this->linkDialogData($form), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var TaskLinkFormData $data */
            $data = $form->getData();
            $this->linkAttacher->attach($task, $data, $user);
            $this->logWrite('task_link', ['task_id' => $taskId]);
            $this->addFlash('success', 'task_board.flash.link_added');
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_LINKS);
    }

    #[Route('/tools/task-board/task/{taskId}/link/{linkId}', name: 'nowo_task_board_task_link_update', methods: ['GET', 'POST'])]
    public function updateLink(string $taskId, string $linkId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);

        if ($this->isReadRequest($request)) {
            $link = $this->editableLink($task, $linkId);

            return $this->renderTaskDialog($request, $task, self::DIALOG_LINK, $this->linkDialogData($this->createForm(TaskLinkFormType::class, new TaskLinkFormData($link->getLinkType(), $link->getUrl(), $link->getLabel(), $link->getExternalId())), $link));
        }
        $form = $this->createForm(TaskLinkFormType::class, new TaskLinkFormData());
        $form->handleRequest($request);
        if ($this->invalidInDialog($request, $form)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_LINK, $this->linkDialogData($form, $this->editableLink($task, $linkId)), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var TaskLinkFormData $data */
            $data = $form->getData();
            if ($this->linkAttacher->update($task, $linkId, $data, $user)) {
                $this->logWrite('task_link_update', ['task_id' => $taskId, 'link_id' => $linkId]);
                $this->addFlash('success', 'task_board.flash.link_updated');
            }
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_LINKS);
    }

    #[Route('/tools/task-board/task/{taskId}/link/{linkId}/remove', name: 'nowo_task_board_task_link_remove', methods: ['POST'])]
    public function removeLink(string $taskId, string $linkId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_link_remove'));
        $task = $this->findTask($taskId, $user, true);

        // @igor-ignore - HTTP handler delegates to services; no controller worker state.
        if ($this->linkAttacher->remove($task, $linkId, $user)) {
            $this->logWrite('task_link_remove', ['task_id' => $taskId, 'link_id' => $linkId]);
            $this->addFlash('success', 'task_board.flash.link_removed');
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_LINKS);
    }

    #[Route('/tools/task-board/task/{taskId}/member', name: 'nowo_task_board_task_member', methods: ['GET', 'POST'])]
    public function addMember(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);

        $form = $this->createMemberForm($task->getBoard());
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_MEMBERS, $this->membersDialogData($task, $form, $request));
        }
        $form->handleRequest($request);
        if ($this->invalidInDialog($request, $form)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_MEMBERS, $this->membersDialogData($task, $form, $request), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var TaskMemberFormData $data */
            $data = $form->getData();
            try {
                $this->memberAssigner->assign($task, $data, $user);
                $this->logWrite('task_member', ['task_id' => $taskId]);
                $this->addFlash('success', 'task_board.flash.member_added');
            } catch (UnassignableUserException) {
                if ($this->isRemoteDialogRequest($request)) {
                    // Since 2.31.0: the dialog keeps the choice and says why, in place (422).
                    $form->get('user')->addError(new FormError($this->translator->trans('task_board.flash.member_not_assignable', [], TaskBoardPages::DOMAIN)));

                    return $this->renderTaskDialog($request, $task, self::DIALOG_MEMBERS, $this->membersDialogData($task, $form, $request), Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $this->addFlash('error', 'task_board.flash.member_not_assignable');
            }
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_PEOPLE);
    }

    #[Route('/tools/task-board/task/{taskId}/member/{memberId}/remove', name: 'nowo_task_board_task_member_remove', methods: ['POST'])]
    public function removeMember(string $taskId, string $memberId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_member_remove_' . $memberId));
        $task = $this->findTask($taskId, $user, true);

        if ($this->memberAssigner->unassign($task, $memberId, $user)) {
            $this->logWrite('task_member_remove', ['task_id' => $taskId, 'member_id' => $memberId]);
            $this->addFlash('success', 'task_board.flash.member_removed');
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_PEOPLE);
    }

    #[Route('/tools/task-board/task/{taskId}/priority', name: 'nowo_task_board_task_priority', methods: ['GET', 'POST'])]
    public function updatePriority(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);
        $form = $this->createPriorityForm($task, $this->dialogRouteExtra($request));
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_PRIORITY, ['priorityForm' => $form->createView(), 'priorities' => TaskPriority::cases()]);
        }
        $form->submit($request->request->all());
        if ($form->getErrors()->count() > 0) {
            // Root errors are CSRF failures; an unknown priority is a field error and is ignored as before.
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $priority = $form->isValid() ? TaskPriority::tryFrom((string) $form->get('priority')->getData()) : null;
        if (!$priority instanceof TaskPriority) {
            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_PRIORITY);
        }

        $this->taskManager->updatePriority($task, $priority, $user);
        $this->logWrite('task_priority', ['task_id' => $taskId, 'priority' => $priority->value]);
        $this->addFlash('success', 'task_board.flash.task_updated');

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_PRIORITY);
    }

    #[Route('/tools/task-board/task/{taskId}/subtask', name: 'nowo_task_board_task_subtask', methods: ['POST'])]
    public function createSubtask(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);

        // The same compact form the task page renders (title and the hidden column), or the submission misses fields.
        $form = $this->createForm(TaskFormType::class, new TaskFormData(), [
            'column_choices' => $this->buildColumnChoices($task->getBoard()),
            'compact'        => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var TaskFormData $data */
            $data    = $form->getData();
            $refusal = $this->quota->refusal(TaskBoardQuotaCheckEvent::ACTION_TASK_CREATE, $task->getBoard()->getTenantKey(), $task->getBoard(), 1, $user);
            if ($refusal !== null) {
                $this->addFlash('error', $refusal);
            } else {
                try {
                    $subtask = $this->taskManager->create($task->getBoard(), $data, $user, $task);
                    $this->logWrite('task_subtask', ['task_id' => $taskId, 'subtask_id' => $subtask->getId()]);
                    $this->addFlash('success', 'task_board.flash.subtask_created');
                } catch (ColumnTransitionRefusedException $refused) {
                    $this->logRefused('task_transition_policy');
                    $this->addFlash('error', $this->transitionMessage($refused));
                } catch (TaskTreeRefusedException $refused) {
                    // Since 2.20.0: `max_subtask_depth` (too_deep), or a concurrent tree change (conflict).
                    $this->logRefused('task_subtask_' . $refused->reason);
                    $this->addFlash('error', $refused->reason === TaskTreeRefusedException::TOO_DEEP ? 'task_board.flash.subtask_too_deep' : 'task_board.flash.subtask_conflict');
                }
            }
        } elseif ($form->isSubmitted()) {
            $this->flashFormErrors($form);
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_SUBTASKS);
    }

    /**
     * Since 1.15: adds a dependency between the task and another task of its board (CSRF, edit access); a dependency
     * on itself, towards another board, a duplicate or one closing a cycle is refused with a flash message.
     */
    #[Route('/tools/task-board/task/{taskId}/dependency', name: 'nowo_task_board_task_dependency', methods: ['GET', 'POST'])]
    public function addDependency(string $taskId, Request $request): Response
    {
        $user    = $this->requireUser();
        $task    = $this->findTask($taskId, $user, true);
        $manager = $this->dependencyManager ?? throw new NotFoundHttpException('Dependencies are not available.');

        $form = $this->createDependencyForm($task, $user, $this->dialogRouteExtra($request));
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_DEPENDENCY, ['dependencyForm' => $form->createView()]);
        }
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_DEPENDENCIES);
        }

        $this->denyOnRootErrors($form);
        /** @var TaskDependencyFormData $data */
        $data = $form->getData();
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote picker's task, resolved and checked (same board, active, viewable).
        $other = $form->has('search') && $form->getConfig()->getOption('remote') !== null
            ? ($form->isValid() ? $this->pickedTask($task->getBoard(), $user, $data->taskId, $this->typedText($form, 'search'), self::PICK_DEPENDENCY, $task) : null)
            : ($form->isValid() && $data->taskId !== null ? $this->taskRepository->findById($data->taskId) : null);
        if (!$other instanceof Task) {
            return $this->dependencyRefused($request, $task, $user, $form, 'task_board.flash.dependency_invalid');
        }

        try {
            // @igor-ignore - HTTP handler delegates to services; no controller worker state.
            $manager->add($task, $other, $data->type, $user);
            $this->logWrite('task_dependency', ['task_id' => $taskId, 'other_task_id' => $other->getId()]);
            $this->addFlash('success', 'task_board.flash.dependency_added');
        } catch (InvalidTaskDependencyException $exception) {
            return $this->dependencyRefused($request, $task, $user, $form, 'task_board.flash.dependency_' . $exception->reason);
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_DEPENDENCIES);
    }

    /**
     * Since 1.15: removes one of the task's dependencies (POST + CSRF, edit access).
     */
    #[Route('/tools/task-board/task/{taskId}/dependency/{dependencyId}/remove', name: 'nowo_task_board_task_dependency_remove', methods: ['POST'])]
    public function removeDependency(string $taskId, string $dependencyId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_dependency_remove'));
        $task    = $this->findTask($taskId, $user, true);
        $manager = $this->dependencyManager ?? throw new NotFoundHttpException('Dependencies are not available.');

        // Since 3.34.1: a dependency on a task the person may not read answers like an unknown one.
        // @igor-ignore - HTTP handler delegates to services; no controller worker state.
        if ($this->taskRelations()->mayName($task, $dependencyId, $user) && $manager->remove($task, $dependencyId, $user)) {
            $this->logWrite('task_dependency_remove', ['task_id' => $taskId, 'dependency_id' => $dependencyId]);
            $this->addFlash('success', 'task_board.flash.dependency_removed');
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_DEPENDENCIES);
    }

    /**
     * Since 1.15: logs time spent on the task (minutes, day, note; CSRF, edit access). Since 3.13.0 (Beacon spec 273, TB-1)
     * into the host's store when `time_entries.host_store` is set (no bundle row), and refused in a locked period either
     * way: the refusal (`task_board.time.error.<code>`) is shown in the dialog (422) or as a flash.
     */
    #[Route('/tools/task-board/task/{taskId}/time', name: 'nowo_task_board_task_time', methods: ['GET', 'POST'])]
    public function logTime(string $taskId, Request $request): Response
    {
        $user = $this->requireUser();
        $task = $this->findTask($taskId, $user, true);
        if (!$this->timeHostLogger instanceof TaskTimeHostLogger && !$this->timeLogger instanceof TaskTimeLogger) {
            throw new NotFoundHttpException('Time entries are not available.');
        }

        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, self::DIALOG_TIME, ['timeEntryForm' => $this->createTimeEntryForm($task, $user, $this->dialogRouteExtra($request))->createView()]);
        }
        $default = $this->billableDefault($task, $user);
        $form    = $this->createForm(TaskTimeEntryFormType::class, new TaskTimeEntryFormData(loggedAt: $this->today(), billable: $default ?? false));
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            $this->denyOnRootErrors($form);
            if ($this->invalidInDialog($request, $form)) {
                return $this->renderTaskDialog($request, $task, self::DIALOG_TIME, ['timeEntryForm' => $form->createView()], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            /** @var TaskTimeEntryFormData $data */
            $data = $form->getData();
            if ($form->isValid() && $data->minutes !== null && $data->loggedAt !== null) {
                // Since 2.12.0: the switch; left off with no host default it stays unset, as before 2.12.
                $billable = $data->billable ? true : ($default === null ? null : false);

                try {
                    $entryId = $this->writeTime($task, $user, $data->minutes, $data->loggedAt, $data->note, $billable);
                } catch (TaskTimeLogRefusedException $e) {
                    $this->logRefused('time_log_' . $e->errorCode);
                    $message = 'task_board.time.error.' . $e->errorCode;
                    if ($this->isRemoteDialogRequest($request)) {
                        $form->addError(new FormError($this->translator->trans($message, [], TaskBoardPages::DOMAIN)));

                        return $this->renderTaskDialog($request, $task, self::DIALOG_TIME, ['timeEntryForm' => $form->createView()], Response::HTTP_UNPROCESSABLE_ENTITY);
                    }
                    $this->addFlash('error', $message);

                    return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
                }
                $this->logWrite('task_time', ['task_id' => $taskId, 'entry_id' => $entryId]);
                $this->addFlash('success', 'task_board.flash.time_logged');
            } else {
                $this->addFlash('error', 'task_board.flash.time_invalid');
            }
        }

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
    }

    /**
     * Since 3.13.0 (TB-1): the write of Log time — into the host's store when one is set, else the bundle's own entry; the
     * entry's id (the host's, or the bundle's).
     *
     * @throws TaskTimeLogRefusedException
     */
    private function writeTime(Task $task, UserInterface $user, int $minutes, DateTimeImmutable $day, ?string $note, ?bool $billable): string
    {
        if ($this->timeHostLogger instanceof TaskTimeHostLogger) {
            // @igor-ignore - HTTP handler delegates to services; no controller worker state.
            return $this->timeHostLogger->log($task, $user, $minutes, $day, $note, $billable);
        }
        // Checked by the caller: without a host store the bundle's logger is wired.
        $logger = $this->timeLogger ?? throw new NotFoundHttpException('Time entries are not available.');

        // @igor-ignore - HTTP handler delegates to services; no controller worker state.
        return $logger->log($task, $user, $minutes, $day, $note, $billable)->getId();
    }

    /**
     * Since 1.15: removed a manual time entry. Since 3.9.0 (owner D-20261129-21) tracked time is never deleted: the route
     * stays and answers `410 Gone` (nothing is read or written); void the entry instead ({@see self::voidTimeEntry()}).
     */
    #[Route('/tools/task-board/task/{taskId}/time/{entryId}/remove', name: 'nowo_task_board_task_time_remove', methods: ['POST'])]
    public function removeTimeEntry(): Response
    {
        return new Response('Time entries are no longer deleted: void them instead.', Response::HTTP_GONE, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Since 3.9.0 (owner D-20261129-21): voids a manual time entry of the task — it stays listed, marked voided, and counts
     * in no total. GET answers the dialog with the reason field (on demand); POST + CSRF writes it. Its author or a board
     * manager, never in a locked period ({@see TaskTimeVoidService}).
     */
    #[Route('/tools/task-board/task/{taskId}/time/{entryId}/void', name: 'nowo_task_board_task_time_void', methods: ['GET', 'POST'])]
    public function voidTimeEntry(string $taskId, string $entryId, Request $request): Response
    {
        return $this->changeTimeEntryVoid($taskId, $entryId, $request, true);
    }

    /**
     * Since 3.9.0: a voided manual time entry counts again (GET: the dialog with the reason field; POST + CSRF: the write).
     */
    #[Route('/tools/task-board/task/{taskId}/time/{entryId}/unvoid', name: 'nowo_task_board_task_time_unvoid', methods: ['GET', 'POST'])]
    public function unvoidTimeEntry(string $taskId, string $entryId, Request $request): Response
    {
        return $this->changeTimeEntryVoid($taskId, $entryId, $request, false);
    }

    private function changeTimeEntryVoid(string $taskId, string $entryId, Request $request, bool $void): Response
    {
        $user    = $this->requireUser();
        $task    = $this->findTask($taskId, $user, true);
        $service = $this->timeVoid ?? throw new NotFoundHttpException('Time entries are not available.');
        $entry   = null;
        foreach ($task->getTimeEntries() as $candidate) {
            if ($candidate->getId() === $entryId) {
                $entry = $candidate;
            }
        }
        if (!$entry instanceof TaskTimeEntry) {
            throw new NotFoundHttpException('No such time entry.');
        }
        if ($entry->getUser() === null || !$this->resourceAccessChecker->canEditTimeEntry($user, $entry, $task)) {
            $this->logRefused('time_entry_not_own');

            throw $this->createAccessDeniedException('Only its author or a board manager may void a time entry.');
        }
        $dialog = $void ? self::DIALOG_TIME_VOID : self::DIALOG_TIME_UNVOID;
        $form   = $this->createTimeVoidForm($task, $entry, $void, $this->dialogRouteExtra($request));
        if ($this->isReadRequest($request)) {
            return $this->renderTaskDialog($request, $task, $dialog, ['timeVoidForm' => $form->createView(), 'timeEntry' => $entry, 'timeVoid' => $void]);
        }
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            throw new BadRequestHttpException('The reason is missing.');
        }
        $this->denyOnRootErrors($form);
        if ($this->invalidInDialog($request, $form)) {
            return $this->renderTaskDialog($request, $task, $dialog, ['timeVoidForm' => $form->createView(), 'timeEntry' => $entry, 'timeVoid' => $void], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        /** @var TaskTimeVoidFormData $data */
        $data = $form->getData();
        if (!$form->isValid()) {
            $this->addFlash('error', 'task_board.flash.time_void_reason_required');

            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
        }

        try {
            // @igor-ignore - HTTP handler delegates to services; no controller worker state.
            $void ? $service->void($task, $entryId, $user, (string) $data->reason) : $service->unvoid($task, $entryId, $user, (string) $data->reason);
        } catch (TaskTimeVoidRefusedException $e) {
            // Checked above: only the period lock (or a reason the form let through) can refuse it here.
            $this->addFlash('error', $e->errorCode === TaskTimeVoidRefusedException::PERIOD_LOCKED ? 'task_board.flash.time_void_locked' : 'task_board.flash.time_void_reason_required');

            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
        }
        $this->logWrite($void ? 'task_time_void' : 'task_time_unvoid', ['task_id' => $taskId, 'entry_id' => $entryId]);
        $this->addFlash('success', $void ? 'task_board.flash.time_voided' : 'task_board.flash.time_unvoided');

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
    }

    /**
     * Since 3.9.0: the reason form of a void (`$void`) or unvoid of the entry, posting to its own route.
     *
     * @param array<string, string> $routeExtra
     *
     * @return FormInterface<TaskTimeVoidFormData>
     */
    private function createTimeVoidForm(Task $task, TaskTimeEntry $entry, bool $void, array $routeExtra = []): FormInterface
    {
        $route = $this->routes[$void ? 'task_time_void' : 'task_time_unvoid']['name'] ?? null;

        return $this->createForm(TaskTimeVoidFormType::class, new TaskTimeVoidFormData(), [
            'action' => is_string($route) ? $this->generateUrl($route, ['taskId' => $task->getId(), 'entryId' => $entry->getId()] + $routeExtra) : '',
        ]);
    }

    /**
     * Since 2.12.0 (Beacon D-20261111-12): marks a manual time entry billable (`billable=1`) or not (`billable=0`) — POST +
     * CSRF; its author or a board manager, not in a locked period, audited in the task's history
     * ({@see TaskTimeBillableService}).
     */
    #[Route('/tools/task-board/task/{taskId}/time/{entryId}/billable', name: 'nowo_task_board_task_time_billable', methods: ['POST'])]
    public function setTimeEntryBillable(string $taskId, string $entryId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_time_billable'));
        $task    = $this->findTask($taskId, $user, true);
        $service = $this->timeBillable ?? throw new NotFoundHttpException('Time entries are not available.');
        $value   = $request->request->getString('billable');
        if (!in_array($value, ['0', '1'], true)) {
            throw new BadRequestHttpException('billable must be 0 or 1.');
        }

        try {
            // @igor-ignore - HTTP handler delegates to services; no controller worker state.
            $service->change($task, $entryId, $user, $value === '1');
        } catch (TaskTimeBillableRefusedException $e) {
            if ($e->errorCode === TaskTimeBillableRefusedException::NOT_FOUND) {
                throw new NotFoundHttpException('No such time entry.', $e);
            }
            if ($e->errorCode === TaskTimeBillableRefusedException::FORBIDDEN) {
                $this->logRefused('time_entry_not_own');

                throw $this->createAccessDeniedException('Only its author or a board manager may change a time entry.');
            }
            $this->addFlash('error', 'task_board.flash.time_billable_locked');

            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
        }
        $this->logWrite('task_time_billable', ['task_id' => $taskId, 'entry_id' => $entryId]);
        $this->addFlash('success', 'task_board.flash.time_billable_changed');

        return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_TIME);
    }

    /** Since 2.12.0: the host's default `billable` of a new manual entry on the task (null = none). */
    private function billableDefault(Task $task, object $user): ?bool
    {
        return $this->billableDefaults->defaultFor($user, $task->getId(), $task->getBoard()->getId());
    }

    /**
     * Since 1.16: comments on the task — readers too unless `comments.readers_can_comment` is false (CSRF, length,.
     *
     * @mentions of valid candidates only).
     */
    #[Route('/tools/task-board/task/{taskId}/comment', name: 'nowo_task_board_task_comment', methods: ['POST'])]
    public function addComment(string $taskId, Request $request): Response
    {
        $user    = $this->requireUser();
        $task    = $this->findTask($taskId, $user);
        $manager = $this->commentManager ?? throw new NotFoundHttpException('Comments are not available.');
        if (!$this->canComment($user, $task)) {
            throw $this->createAccessDeniedException('Comments are read-only.');
        }

        $form = $this->createForm(TaskCommentFormType::class, new TaskCommentFormData());
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            $this->denyOnRootErrors($form);
            /** @var TaskCommentFormData $data */
            $data = $form->getData();
            // @igor-ignore - HTTP handler delegates to services; no controller worker state.
            $this->saveComment($form->isValid(), static fn (): mixed => $manager->add($task, $user, $data->body, $data->mentionIds()), 'task_board.flash.comment_added', 'task_comment', ['task_id' => $taskId]);
        }

        return $this->afterTaskWrite($request, $task, $user);
    }

    /**
     * Since 1.16: the author edits their comment (others: 403); the mentions it adds are notified.
     */
    #[Route('/tools/task-board/task/{taskId}/comment/{commentId}', name: 'nowo_task_board_task_comment_edit', methods: ['POST'])]
    public function editComment(string $taskId, string $commentId, Request $request): Response
    {
        $user    = $this->requireUser();
        $task    = $this->findTask($taskId, $user);
        $manager = $this->commentManager ?? throw new NotFoundHttpException('Comments are not available.');
        $comment = $this->findComment($task, $commentId);
        if (!$this->commentPolicy()->mayEdit($user, $task, $comment)) {
            throw $this->createAccessDeniedException('Only the author edits a comment.');
        }

        $form = $this->createForm(TaskCommentFormType::class, new TaskCommentFormData());
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            $this->denyOnRootErrors($form);
            /** @var TaskCommentFormData $data */
            $data = $form->getData();
            $this->saveComment($form->isValid(), static function () use ($manager, $comment, $user, $data): void {
                $manager->edit($comment, $user, $data->body, $data->mentionIds());
            }, 'task_board.flash.comment_updated', 'task_comment_edit', ['task_id' => $taskId, 'comment_id' => $commentId]);
        }

        return $this->afterTaskWrite($request, $task, $user);
    }

    /**
     * Since 1.16: the author, or an editor of the task, deletes a comment (POST + CSRF); its place stays in the stream.
     */
    #[Route('/tools/task-board/task/{taskId}/comment/{commentId}/delete', name: 'nowo_task_board_task_comment_delete', methods: ['POST'])]
    public function deleteComment(string $taskId, string $commentId, Request $request): Response
    {
        $user = $this->requireUser();
        $this->denyUnlessValidCsrfForm($request, $this->csrfActionForm('task_board_task_comment_delete'));
        $task    = $this->findTask($taskId, $user);
        $manager = $this->commentManager ?? throw new NotFoundHttpException('Comments are not available.');
        $comment = $this->findComment($task, $commentId);
        if (!$this->canDeleteComment($user, $task, $comment)) {
            throw $this->createAccessDeniedException('Comment access denied.');
        }

        // @igor-ignore - HTTP handler delegates to services; no controller worker state.
        $manager->delete($comment, $user);
        $this->logWrite('task_comment_delete', ['task_id' => $taskId, 'comment_id' => $commentId]);
        $this->addFlash('success', 'task_board.flash.comment_deleted');

        return $this->afterTaskWrite($request, $task, $user);
    }

    /**
     * @param callable(): mixed $save
     * @param array<string, string> $ids logged with the action (REQ-OBS-001)
     */
    private function saveComment(bool $valid, callable $save, string $flash, string $action, array $ids): void
    {
        if (!$valid) {
            $this->addFlash('error', 'task_board.flash.comment_invalid');

            return;
        }

        try {
            $save();
            $this->logWrite($action, $ids);
            $this->addFlash('success', $flash);
        } catch (InvalidArgumentException) {
            $this->addFlash('error', 'task_board.flash.comment_invalid');
        }
    }

    private function findComment(Task $task, string $commentId): TaskComment
    {
        $comment = $this->commentRepository?->findById($commentId);
        if (!$comment instanceof TaskComment || $comment->getTask()->getId() !== $task->getId() || $comment->isDeleted()) {
            throw new NotFoundHttpException('Comment not found.');
        }

        return $comment;
    }

    private function commentPolicy(): TaskCommentPolicy
    {
        return new TaskCommentPolicy($this->resourceAccessChecker, $this->readersCanComment);
    }

    private function canComment(UserInterface $user, Task $task): bool
    {
        return $this->commentManager instanceof TaskCommentManager && $this->commentPolicy()->mayComment($user, $task);
    }

    private function canDeleteComment(UserInterface $user, Task $task, TaskComment $comment): bool
    {
        return $this->commentPolicy()->mayDelete($user, $task, $comment);
    }

    /**
     * Comments per task id for the board cards and the list rows (one query; none without comments).
     *
     * @param list<BoardCardView|Task> $tasks
     *
     * @return array<string, int>
     */
    private function commentCounts(array $tasks): array
    {
        return $this->commentRepository?->countByTasks(array_map(static fn (Task|BoardCardView $task): string => $task->getId(), $tasks)) ?? [];
    }

    /**
     * The comment data of the task page and panel: the comments (authors fetched with them), the box, the edit forms
     * of the viewer's comments, the delete form and the @mention candidates.
     *
     * @param array<string, string> $routeExtra
     *
     * @return array<string, mixed>
     */
    private function commentViewData(Task $task, UserInterface $user, array $routeExtra): array
    {
        if (!$this->commentManager instanceof TaskCommentManager) {
            return ['comments' => [], 'commentForm' => null];
        }

        $comments   = $this->commentRepository?->findByTask($task) ?? [];
        // Since 3.35.1: the remote authors, threads and action items of the comments, read once for the page.
        $this->syncComments?->preloadComments($comments);
        $canComment = $this->canComment($user, $task);
        $editForms  = [];
        $deletable  = [];
        foreach ($comments as $comment) {
            if ($comment->isDeleted()) {
                continue;
            }

            $deletable[$comment->getId()] = $this->canDeleteComment($user, $task, $comment);
            if ($canComment && TaskCommentManager::isAuthor($comment, $user)) {
                $editForms[$comment->getId()] = $this->createForm(TaskCommentFormType::class, new TaskCommentFormData($comment->getBody(), (string) json_encode($comment->getMentions())), [
                    'action' => $this->routeUrl('task_comment_edit', ['taskId' => $task->getId(), 'commentId' => $comment->getId()] + $routeExtra),
                ])->createView();
            }
        }

        $found = $canComment && $this->mentionCandidates instanceof TaskMentionCandidatesResolverInterface ? $this->mentionCandidates->candidates($task) : [];
        // Since 3.25.0 (Beacon spec 234): each candidate's member badges, in the same badge call as the page's people
        // (withAvatars() primes them first); `badges` is a list of MemberBadge, printed by the comment box.
        $this->memberBadges?->prime([...$this->pageUsers($task, $comments), ...array_map(static fn (MentionCandidate $candidate): object => $candidate->user, $found)]);
        $candidates = array_map(fn (MentionCandidate $candidate): array => ['id' => $candidate->id, 'label' => $candidate->label, 'badges' => $this->memberBadges?->of($candidate->user) ?? []], $found);

        return [
            'comments'          => $comments,
            'commentForm'       => $canComment ? $this->createForm(TaskCommentFormType::class, new TaskCommentFormData(), ['action' => $this->routeUrl('task_comment', ['taskId' => $task->getId()] + $routeExtra)])->createView() : null,
            'commentEditForms'  => $editForms,
            'commentDeletable'  => $deletable,
            'commentDeleteForm' => $this->csrfActionForm('task_board_task_comment_delete')->createView(),
            'mentionCandidates' => $candidates,
            'viewerId'          => UserIdResolver::getId($user),
        ];
    }

    /**
     * @param array<string, string> $parameters
     */
    private function routeUrl(string $key, array $parameters): string
    {
        $route = $this->routes[$key]['name'] ?? null;

        return is_string($route) ? $this->generateUrl($route, $parameters) : '';
    }

    /**
     * The view data of the task page and the task panel.
     *
     * @param FormInterface<TaskFormData> $taskForm
     * @param array<string, string> $routeExtra Query added to the write routes (the panel's `_target_path`)
     *
     * @return array<string, mixed>
     */
    private function taskViewData(Task $task, UserInterface $user, FormInterface $taskForm, array $routeExtra = []): array
    {
        $subtaskForm = $this->createForm(TaskFormType::class, new TaskFormData(), [
            'column_choices' => $this->buildColumnChoices($task->getBoard()),
            'compact'        => true,
        ]);

        // Since 3.34.1: one decision per task for the whole page: the steps, the parents, the subtasks and the relations.
        $ancestors = TaskBoardTwigExtension::ancestors($task);
        $relations = $this->taskRelations();
        $from      = $this->currentRequest()?->query->getString('from');
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS, board.views.query auto): the task's family (parent, siblings, descendants) and
        // the board order as ids, never every task of the board; legacy: the board's tasks in one query (3.34).
        $pageTree = $this->viewsQuery === 'auto' ? $this->pageTree : null;
        if ($pageTree instanceof TaskPageTreeInterface) {
            $pageTasks  = $pageTree->familyOf($task);
            $boardTree  = TaskTree::fromTasks($pageTasks);
            $order      = $pageTree->orderRows($task->getBoard(), $this->maxTasks);
            $visible    = $relations->boardReader($user, $task->getBoard(), array_column($order, 'id'), [...$pageTasks, ...$ancestors]);
            $navigation = TaskNavigator::navigateRows($task, $order, $boardTree, $this->taskRepository->findById(...), $from, $this->topLevelOnly, $visible);
        } else {
            [$pageTasks] = $this->boardTasks($task->getBoard());
            $boardTree   = TaskTree::fromTasks($pageTasks);
            $visible     = $relations->reader($user, [...$pageTasks, ...$ancestors]);
            $navigation  = TaskNavigator::navigate($task, $pageTasks, $boardTree, $from, $this->topLevelOnly, $visible);
        }
        $shownTasks      = array_filter($pageTasks, static fn (Task $other): bool => $other === $task || $visible($other));
        $taskTree        = count($shownTasks) === count($pageTasks) ? $boardTree : TaskTree::fromTasks($shownTasks);
        $subtaskProgress = $taskTree->progress($task);
        $descendants     = $taskTree->descendantsOf($task);

        return [
            'task'             => $task,
            'taskForm'         => $taskForm,
            'subtaskForm'      => $subtaskForm,
            'columnNavigation' => $this->taskManager->getColumnNavigation($task),
            // Since 1.20: previous / next in the board order (`?from=list`: the list's), and among the parent's subtasks.
            'taskNavigation' => $navigation,
            // Since 3.34.1: the parents this person may read, the top one first.
            'taskAncestors'   => array_values(array_filter($ancestors, $visible)),
            'subtaskTotal'    => $subtaskProgress->total,
            'subtaskDone'     => $subtaskProgress->done,
            'subtaskProgress' => $subtaskProgress,
            'taskTree'        => $taskTree,
            'canEditTask'     => $this->resourceAccessChecker->canEditTask($user, $task),
            'priorities'      => TaskPriority::cases(),
            'dashboardRoute'  => $this->dashboardRoute,
            'advanceForm'     => $this->csrfActionForm('task_board_task_advance')->createView(),
            // Since 2.31.0 (owner rule 2026-11-23): the people, priority, link, import, time and dependency dialogs load
            // on demand into this one remote dialog (their forms are no longer built here; memberRemoveForms stays empty).
            'taskDialogId'      => 'nowo-task-board-task-dialog-' . $task->getId(),
            'memberRemoveForms' => [],
            'taskRouteExtra'    => $routeExtra,
            // Since 1.15: dependencies, time entries and the deviation (own, and the subtasks' sum).
            'dependencies' => $this->dependencyManager instanceof TaskDependencyManager,
            // Since 3.34.1: the other tasks this person may read, for the Dependencies section and the activity.
            'taskRelations'        => $relations->of($task, $user, $visible),
            'dependencyRemoveForm' => $this->csrfActionForm('task_board_task_dependency_remove')->createView(),
            // Since 1.18: import subtasks with their Gantt relations (editors only); since 1.26.2 only when the
            // ACTION_IMPORT_TASKS decision allows it, as importIntoTask() enforces.
            'canImportIntoTask' => $this->resourceAccessChecker->canImportIntoTask($user, $task),
            'timeLogging'       => $this->timeLogger instanceof TaskTimeLogger || $this->timeHostLogger instanceof TaskTimeHostLogger,
            // Since 3.13.0 (TB-1): with `time_entries.host_store`, the host's rows beside the bundle's, newest day first.
            'timeItems' => $this->timeItems($task, $user),
            // Since 3.9.0 (owner D-20261129-21) nothing is removed: kept for template overrides, with no removable entry.
            'timeEntryRemoveForm' => $this->csrfActionForm('task_board_task_time_remove')->createView(),
            // Since 1.27.0: the entries this user may remove (their own, or all for a board manager).
            'removableTimeEntryIds' => [],
            // Since 3.9.0: the entries this person may void or restore (its author or a board manager; never an anonymised one).
            'voidableTimeEntryIds' => $this->timeVoid instanceof TaskTimeVoidService ? array_values(array_map(static fn (TaskTimeEntry $entry): string => $entry->getId(), array_filter($task->getTimeEntries()->toArray(), fn (TaskTimeEntry $entry): bool => $entry->getUser() !== null && $this->resourceAccessChecker->canEditTimeEntry($user, $entry, $task)))) : [],
            // Since 2.12.0: the entries whose billable flag this user may switch (same people; not a deleted user's entry).
            'billableTimeEntryIds'  => $this->timeBillable instanceof TaskTimeBillableService ? array_values(array_map(static fn (TaskTimeEntry $entry): string => $entry->getId(), array_filter($task->getTimeEntries()->toArray(), fn (TaskTimeEntry $entry): bool => $entry->getUser() !== null && $this->resourceAccessChecker->canEditTimeEntry($user, $entry, $task)))) : [],
            'timeEntryBillableForm' => $this->csrfActionForm('task_board_task_time_billable')->createView(),
            'deviation'             => TaskDeviation::of($task),
            'subtaskDeviation'      => $descendants === [] ? null : TaskDeviation::sum($descendants, $this->loggedMinutes($descendants)),
        ] + $this->withAvatars($task, $this->commentViewData($task, $user, $routeExtra));
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the logged minutes of many tasks in one query (`board.views.query: auto`), else
     * none (each task walks its time entries).
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, int>
     */
    private function loggedMinutes(iterable $tasks): array
    {
        return $this->viewsQuery === 'auto' ? ($this->timeTotals?->loggedMinutes($tasks) ?? []) : [];
    }

    /**
     * Since 3.13.0 (Beacon spec 273, TB-1): the Time section's rows — `{host: false, entry: TaskTimeEntry}` for the bundle's
     * own entries and `{host: true, entry: TaskTimeHostRow}` for the host store's. Null without a host store: the section
     * lists `task.timeEntries` as before. With one, both kinds sorted by day, newest first (the bundle's keep their order
     * within a day, before the host's).
     *
     * @return list<array{host: bool, entry: TaskTimeEntry|TaskTimeHostRow}>|null
     */
    private function timeItems(Task $task, UserInterface $user): ?array
    {
        if (!$this->timeHostLogger instanceof TaskTimeHostLogger) {
            return null;
        }
        $items = [];
        foreach ($task->getTimeEntries() as $entry) {
            $items[] = ['host' => false, 'entry' => $entry, 'day' => $entry->getLoggedAt()->format('Y-m-d')];
        }
        foreach ($this->timeHostLogger->rows($task, $user, $this->currentRequest()?->getSchemeAndHttpHost()) as $row) {
            $items[] = ['host' => true, 'entry' => $row, 'day' => $row->day->format('Y-m-d')];
        }
        // usort is stable (PHP 8): same day keeps the order above.
        usort($items, static fn (array $a, array $b): int => strcmp($b['day'], $a['day']));

        return array_map(static fn (array $item): array => ['host' => $item['host'], 'entry' => $item['entry']], $items);
    }

    /**
     * Since 1.23: one avatar call for the board or list — the first 3 members of each shown card / row (the chips
     * shown; the rest is "+N"). Since 3.25.0 (Beacon spec 234) one member badge call for the same chips.
     *
     * @param iterable<Task> $tasks
     */
    private function primeAvatars(iterable $tasks): void
    {
        if (!$this->avatars instanceof TaskMemberAvatars && !$this->memberBadges instanceof MemberBadges) {
            return;
        }
        $users = [];
        foreach ($tasks as $task) {
            foreach (array_slice($task->getMembers()->toArray(), 0, 3) as $member) {
                $users[] = $member->getUser();
            }
        }
        $this->avatars?->prime($users);
        $this->memberBadges?->prime($users);
    }

    /**
     * Since 1.23: one avatar call for the task page / panel — its members, the comment authors and the history users.
     * Since 2.18.0 (Beacon spec 234): one member badge call for the same people.
     *
     * @param array<string, mixed> $commentData
     *
     * @return array<string, mixed>
     */
    private function withAvatars(Task $task, array $commentData): array
    {
        if ($this->avatars instanceof TaskMemberAvatars || $this->memberBadges instanceof MemberBadges) {
            $users = $this->pageUsers($task, is_iterable($commentData['comments'] ?? null) ? $commentData['comments'] : []);
            $this->avatars?->prime($users);
            // Already asked by commentViewData() with the mention candidates: no second call.
            $this->memberBadges?->prime($users);
        }

        return $commentData;
    }

    /**
     * The people a task page shows: its members, the comment authors and the history users.
     *
     * @param iterable<mixed> $comments
     *
     * @return list<object>
     */
    private function pageUsers(Task $task, iterable $comments): array
    {
        $users = [];
        foreach ($task->getMembers() as $member) {
            $users[] = $member->getUser();
        }
        foreach ($comments as $comment) {
            if ($comment instanceof TaskComment && $comment->getAuthor() !== null) {
                $users[] = $comment->getAuthor();
            }
        }
        foreach ($task->getChangeHistory() as $entry) {
            // Since 1.28.0: a row whose author's account is gone keeps only the name.
            if ($entry->getUser() !== null) {
                $users[] = $entry->getUser();
            }
        }

        return $users;
    }

    /**
     * Since 1.18: the import form of a task (the bundle's own CSV preselected).
     *
     * @param array<string, string> $routeExtra
     *
     * @return FormInterface<TaskImportFormData>
     */
    private function createSubtaskImportForm(Task $task, array $routeExtra = []): FormInterface
    {
        $route = $this->routes['task_import']['name'] ?? null;

        return $this->createForm(TaskImportFormType::class, new TaskImportFormData(source: TaskImportSource::TaskBoardCsv), [
            'action' => is_string($route) ? $this->generateUrl($route, ['taskId' => $task->getId()] + $routeExtra) : '',
        ]);
    }

    /**
     * Since 1.15: the "Add dependency" form; its choices are the board's other tasks (title => id).
     *
     * @param array<string, string> $routeExtra
     * @param list<Task>|null $boardTasks The board's tasks when already loaded
     *
     * @return FormInterface<TaskDependencyFormData>
     */
    private function createDependencyForm(Task $task, UserInterface $user, array $routeExtra = [], ?array $boardTasks = null): FormInterface
    {
        $route  = $this->routes['task_dependency']['name'] ?? null;
        $action = is_string($route) ? $this->generateUrl($route, ['taskId' => $task->getId()] + $routeExtra) : '';
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote picker, no list (and no load) of every task of the board.
        $remote = $this->choicesUrl($task->getBoard(), self::PICK_DEPENDENCY, $task);
        if ($remote !== null) {
            return $this->createForm(TaskDependencyFormType::class, new TaskDependencyFormData(), ['remote' => $remote, 'action' => $action]);
        }
        $choices = [];
        // Since 3.34.1: only the tasks the person may read are offered; any other id is refused like an unknown one.
        $boardTasks ??= $this->boardTasks($task->getBoard())[0];
        $readable = $this->taskRelations()->reader($user, $boardTasks);
        foreach ($boardTasks as $candidate) {
            if ($candidate->getId() === $task->getId() || !$readable($candidate)) {
                continue;
            }

            $label  = $candidate->getTitle();
            $suffix = 2;
            while (array_key_exists($label, $choices)) {
                $label = sprintf('%s (%d)', $candidate->getTitle(), $suffix++);
            }

            $choices[$label] = $candidate->getId();
        }

        return $this->createForm(TaskDependencyFormType::class, new TaskDependencyFormData(), [
            'task_choices' => $choices,
            'action'       => $action,
        ]);
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon 2026-12-29): the tasks a remote picker offers, as the UiKit combobox reads
     * them (`{"options": [{value, label, description}]}`), searched by `q` (a part of the title, or a number: `12`,
     * `#12`, `PRJ-12`), at most {@see self::CHOICES_LIMIT}. Deny by default: the board must be one the user may view (the
     * tenant's, through findBoard); `purpose=parent` needs the board editable and lists only the tasks the user may edit;
     * `purpose=dependency&task=<id>` needs that task (of this board) editable and lists the other tasks the user may view.
     * The session's user, GET only (no write, no CSRF), like the manage routes; never cached, never sniffed.
     */
    #[Route('/api/taskboard/v1/board/{boardId}/task-choices', name: 'nowo_task_board_task_choices', methods: ['GET'])]
    public function taskChoices(string $boardId, Request $request): JsonResponse
    {
        $user    = $this->requireUser();
        $search  = $this->remotePickers() ? $this->choiceSearch : null;
        $purpose = $request->query->getString('purpose');
        if (!$search instanceof TaskChoiceSearchInterface || !in_array($purpose, [self::PICK_PARENT, self::PICK_DEPENDENCY], true)) {
            throw new NotFoundHttpException('Task choices are not available.');
        }
        $for = null;
        if ($purpose === self::PICK_DEPENDENCY) {
            $for = $this->findTask($request->query->getString('task'), $user, true);
            if ($for->getBoard()->getId() !== $boardId) {
                throw new NotFoundHttpException('Task not found.');
            }
            $board = $for->getBoard();
        } else {
            $board = $this->findBoard($boardId, $user, true);
        }
        $term    = trim(mb_substr($request->query->getString('q'), 0, TaskFormType::TITLE_MAX));
        $number  = $this->typedNumber($board, $term);
        $exclude = $for instanceof Task ? [$for->getId()] : [];
        [$tasks] = $this->pickable($board, $user, $purpose, self::CHOICES_LIMIT, static fn (int $limit, int $offset): array => $search->search($board, $term, $number, $limit, $exclude, $offset));
        $options = [];
        foreach ($tasks as $task) {
            $options[] = ['value' => $task->getId(), 'label' => $this->choiceLabel($task), 'description' => $task->getColumn()?->getName() ?? ''];
        }

        $response = new JsonResponse(['options' => $options]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /** Since 3.35.0: whether the add task and dependency dialogs use the remote pickers (board.views.pickers resolved remote). */
    private function remotePickers(): bool
    {
        return $this->pickers === 'remote' && $this->choiceSearch instanceof TaskChoiceSearchInterface && is_string($this->routes['task_choices']['name'] ?? null);
    }

    /** Since 3.35.0: the task_choices URL of a picker, null without the remote pickers. */
    private function choicesUrl(TaskBoard $board, string $purpose, ?Task $for = null): ?string
    {
        return $this->remotePickers()
            ? $this->generateUrl((string) $this->routes['task_choices']['name'], ['boardId' => $board->getId(), 'purpose' => $purpose] + ($for instanceof Task ? ['task' => $for->getId()] : []))
            : null;
    }

    /**
     * Since 3.35.0: who may pick what — parents the user may edit, dependencies the user may view (deny by default).
     *
     * @param list<Task> $tasks
     *
     * @return Closure(Task): bool
     */
    private function pickDecider(TaskBoard $board, UserInterface $user, string $purpose, array $tasks): Closure
    {
        if ($purpose === self::PICK_PARENT) {
            return $this->accessDeciders?->edit($user, $board, $tasks) ?? $this->resourceAccessChecker->taskEditDecider($user, $board);
        }

        return $this->taskRelations()->reader($user, $tasks);
    }

    /**
     * Since 3.35.0: whether the remote parent picker has a task to offer. A board whose tasks the person may not
     * edit has no parent field, as an empty one. A posted form has the field when it was posted: the pick itself is
     * checked.
     */
    private function offersParent(TaskBoard $board, UserInterface $user): bool
    {
        $request = $this->currentRequest();
        if ($request?->isMethod('POST') === true) {
            $posted = $request->request->all()['task_form'] ?? null;

            return is_array($posted) && (isset($posted['parentId']) || isset($posted['parentQuery']));
        }

        return $this->pickable($board, $user, self::PICK_PARENT, 1, fn (int $limit, int $offset): array => $this->choiceSearch?->search($board, '', null, $limit, [], $offset) ?? [])[0] !== [];
    }

    /**
     * Since 3.35.0 (audit ZRZ-L2): the first `$wanted` of the tasks `$read` finds that the user may pick. The tasks they may
     * not pick are stepped over, so they neither take a place nor end the list: it reads on until it has `$wanted`, there
     * are no more matches, or {@see self::CHOICES_READS} reads are done.
     *
     * @param Closure(int, int): list<Task> $read `$limit` matches after the first `$offset`
     *
     * @return array{0: list<Task>, 1: bool} the tasks, and whether there are certainly no others (false: more were found
     *                                       than wanted, or the reads ran out)
     */
    private function pickable(TaskBoard $board, UserInterface $user, string $purpose, int $wanted, Closure $read): array
    {
        $found  = [];
        $offset = 0;
        for ($i = 0; $i < self::CHOICES_READS; ++$i) {
            $limit   = $i === 0 ? 2 * self::CHOICES_LIMIT : self::CHOICES_BATCH;
            $tasks   = $read($limit, $offset);
            $allowed = $this->pickDecider($board, $user, $purpose, $tasks);
            foreach ($tasks as $task) {
                if (!$allowed($task)) {
                    continue;
                }
                if (count($found) === $wanted) {
                    return [$found, false];
                }
                $found[] = $task;
            }
            if (count($tasks) < $limit) {
                return [$found, true];
            }
            if (count($found) === $wanted) {
                return [$found, false];
            }
            $offset += $limit;
        }

        return [$found, false];
    }

    /** Since 3.35.0: a task as the pickers list it — its number (when numbers are on), then its title. */
    private function choiceLabel(Task $task): string
    {
        $number = $this->taskNumbers instanceof TaskNumberLedger ? $task->getNumber() : null;
        $prefix = $number === null ? '' : ($task->getBoard()->getNumberPrefix() !== null ? $task->getBoard()->getNumberPrefix() . '-' . $number : '#' . $number) . ' ';

        return $prefix . $task->getTitle();
    }

    /**
     * Since 3.35.0: the number a picker's text names on `$board`: `12`, `#12`, or `PRJ-12` when PRJ is the board's prefix
     * (any case); null for any other text (audit ZRZ-I4: another prefix is not this board's), and without task numbers.
     */
    private function typedNumber(TaskBoard $board, string $text): ?int
    {
        if (!$this->taskNumbers instanceof TaskNumberLedger || preg_match('/^(?:#|([A-Za-z][A-Za-z0-9_-]{0,15})-)?(\d{1,9})$/', $text, $match) !== 1) {
            return null;
        }

        return $match[1] === '' || strcasecmp($match[1], (string) $board->getNumberPrefix()) === 0 ? (int) $match[2] : null;
    }

    /** @param FormInterface<mixed> $form */
    private function typedText(FormInterface $form, string $field): string
    {
        $text = $form->has($field) ? $form->get($field)->getData() : null;

        return is_string($text) ? trim($text) : '';
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the parent the add task form's remote picker names, checked like the 3.34
     * choices (an active task of this board the user may edit); null for none. A parent that does not pass puts an error
     * on the field (the post is refused).
     *
     * @param FormInterface<TaskFormData> $form
     */
    private function pickedParent(TaskBoard $board, UserInterface $user, FormInterface $form): ?Task
    {
        $id     = $form->has('parentId') ? $form->get('parentId')->getData() : null;
        $picked = $this->pickedTask($board, $user, is_string($id) ? $id : null, $this->typedText($form, 'parentQuery'), self::PICK_PARENT);
        if ($picked === false) {
            $form->get('parentQuery')->addError(new FormError($this->translator->trans('task_board.form.task.parent_invalid', [], TaskBoardPages::DOMAIN)));

            return null;
        }

        return $picked;
    }

    /**
     * Since 3.35.0: the task a remote picker posted — its id (the combobox's pick) or, without JavaScript, the typed text —
     * when it is an active task of `$board` other than `$for` that the user may pick ({@see self::pickDecider()}). The text
     * names a task only when exactly one of the tasks they may pick has it as its number or as its whole title (audit
     * ZRZ-I4). null: nothing was picked; false: refused.
     */
    private function pickedTask(TaskBoard $board, UserInterface $user, ?string $id, string $typed, string $purpose, ?Task $for = null): Task|false|null
    {
        if (($id === null || $id === '') && $typed === '') {
            return null;
        }
        $pickable = static fn (Task $task): bool => $task->getBoard()->getId() === $board->getId() && !$task->isArchived() && !$task->isTrashed() && $task->getId() !== $for?->getId();
        if ($id !== null && $id !== '') {
            $task = $this->taskRepository->findById($id);

            // A task the person may not pick answers as one that is not there.
            return $task instanceof Task && $pickable($task) && $this->pickDecider($board, $user, $purpose, [$task])($task) ? $task : false;
        }

        // Only called with the remote pickers, which need the search port.
        $search  = $this->choiceSearch;
        $exclude = $for instanceof Task ? [$for->getId()] : [];
        $number  = $this->typedNumber($board, $typed);
        $matches = $number === null ? [] : array_values(array_filter($search?->search($board, $typed, $number, 1, $exclude) ?? [], static fn (Task $task): bool => $task->getNumber() === $number && $pickable($task)));
        $matches = array_values(array_filter($matches, $this->pickDecider($board, $user, $purpose, $matches)));
        // Two titles at most: the second one makes the text ambiguous. The task itself is no answer, but counts in the reads.
        [$titled, $complete] = $this->pickable($board, $user, $purpose, 2, static fn (int $limit, int $offset): array => $search?->findByTitle($board, $typed, $limit, $offset) ?? []);
        $byId                = [];
        foreach ([...$matches, ...array_filter($titled, $pickable)] as $task) {
            $byId[$task->getId()] = $task;
        }

        return $complete && count($byId) === 1 ? reset($byId) : false;
    }

    /**
     * Since 1.15: the "Log time" form (today by default).
     *
     * @param array<string, string> $routeExtra
     *
     * @return FormInterface<TaskTimeEntryFormData>
     */
    private function createTimeEntryForm(Task $task, object $user, array $routeExtra = []): FormInterface
    {
        $route = $this->routes['task_time']['name'] ?? null;

        return $this->createForm(TaskTimeEntryFormType::class, new TaskTimeEntryFormData(loggedAt: $this->today(), billable: $this->billableDefault($task, $user) ?? false), [
            'action' => is_string($route) ? $this->generateUrl($route, ['taskId' => $task->getId()] + $routeExtra) : '',
        ]);
    }

    /**
     * Since 2.9.0: a refused column icon (not one emoji, nor an offered icon) says so; other refusals stay silent as before.
     *
     * @param FormInterface<BoardColumnFormData> $form
     */
    private function flashColumnIconError(FormInterface $form): void
    {
        if ($form->isSubmitted() && $form->has('icon') && $form->get('icon')->getErrors()->count() > 0) {
            $this->addFlash('error', 'task_board.flash.column_icon_invalid');
        }
    }

    /**
     * Since 1.15: an error flash naming the first error of a refused form (field errors included).
     *
     * @param FormInterface<mixed> $form
     */
    private function flashFormErrors(FormInterface $form): void
    {
        $message = '';
        foreach ($form->getErrors(true) as $error) {
            $message = $error->getMessage();

            break;
        }

        $this->addFlash('error', $this->translator->trans('task_board.flash.task_invalid', ['%error%' => $message], 'NowoTaskBoardBundle'));
    }

    /**
     * A form error on the root (not on a field) is a CSRF failure: 403.
     *
     * @param FormInterface<mixed> $form
     */
    private function denyOnRootErrors(FormInterface $form): void
    {
        if ($form->getErrors()->count() > 0) {
            $this->logRefused('csrf_invalid');

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @return FormInterface<TaskFormData>
     */
    private function createTaskEditForm(Task $task): FormInterface
    {
        $data = new TaskFormData(
            title: $task->getTitle(),
            description: $task->getDescription(),
            priority: $task->getPriority(),
            columnId: $task->getColumn()?->getId(),
            estimatedMinutes: $task->getEstimatedMinutes(),
            dueAt: $task->getDueAt(),
            tags: $task->getTags(),
            color: $task->getColor(),
            startAt: $task->getStartAt(),
        );
        // Since 2.31.0 (REQ-RUNTIME-003 rule 4): the content this form shows, compared again when it is saved.
        $data->baseDigest = TaskContentDigest::of($task);

        return $this->createForm(TaskFormType::class, $data, [
            'column_choices' => $this->buildColumnChoices($task->getBoard()),
            'shown_column'   => true,
            'base_digest'    => true,
            'wrap_title'     => true,
            // Since 2.19.0 (FR-028): a row per custom field of the board.
            'custom_fields' => $this->customFieldForm?->options($task->getBoard(), $task) ?? [],
        ]);
    }

    /**
     * Since 2.2.1: the edit form changes the column only when the posted column differs from the one its page showed, so a
     * page left open while the task moved keeps it where it is now. A host template that does not post `columnIdShown`
     * (a form_end without render_rest) gets the posted column, as before.
     *
     * @param FormInterface<TaskFormData> $form
     */
    private function keepTheColumnUnlessChanged(FormInterface $form, Request $request, TaskFormData $data, Task $task): void
    {
        if (!$form->has('columnIdShown') || !array_key_exists('columnIdShown', $request->request->all($form->getName()))) {
            return;
        }
        if ((string) $form->get('columnIdShown')->getData() === (string) $data->columnId) {
            $data->columnId = $task->getColumn()?->getId();
        }
    }

    /**
     * The task panel fragment (since 1.11); its forms carry `_target_path` (the request's, else the task's board).
     *
     * @param FormInterface<TaskFormData>|null $taskForm
     */
    private function renderTaskPanel(Request $request, Task $task, UserInterface $user, ?FormInterface $taskForm = null, int $status = Response::HTTP_OK): Response
    {
        $target = $this->safeTargetPath($request)
            ?? $this->generateUrl($this->routes['board']['name'], ['boardId' => $task->getBoard()->getId()]);

        $response = $this->render(
            $this->templates['task_panel'] ?? '@NowoTaskBoardBundle/manage/task_panel.html.twig',
            ['panel' => true, 'panelTargetPath' => $target] + $this->taskViewData($task, $user, $taskForm ?? $this->createTaskEditForm($task), ['_target_path' => $target] + ($this->drawerStay ? [TaskDrawerStay::PARAM => '1'] : [])),
        );

        return $response->setStatusCode($status);
    }

    /**
     * Where a task write goes next (since 1.11): the refreshed panel fragment for a fetch, else the local
     * `_target_path` it carries, else the task page. Since 3.16.0 (TB-DRAWER-STAY) `$section` is the panel section the
     * write changed: a write sent from the panel (`_drawer=1`, `web_ui.drawer_stay`) adds the task and that section to the
     * page it goes back to ({@see TaskDrawerStay::target()}).
     */
    private function afterTaskWrite(Request $request, Task $task, UserInterface $user, ?string $section = null): Response
    {
        // Since 2.31.0: a write sent from the on-demand dialog (it also says XMLHttpRequest) answers 204 + X-Nowo-Redirect:
        // the dialog closes and the page goes to the same place a form post would (the flash survives).
        if ($this->isRemoteDialogRequest($request)) {
            return $this->remoteDialog()->redirect($this->drawerTarget($request, $task, $section) ?? $this->generateUrl($this->routes['task']['name'], ['taskId' => $task->getId()]), request: $request);
        }
        if ($this->isPanelRequest($request)) {
            return $this->renderTaskPanel($request, $task, $user);
        }

        $target = $this->drawerTarget($request, $task, $section);

        return $target !== null
            ? $this->redirect($target)
            : $this->redirectToRoute($this->routes['task']['name'], ['taskId' => $task->getId()]);
    }

    /**
     * Since 3.16.0 (TB-DRAWER-STAY): the local `_target_path`, with `nowo_task` / `nowo_task_section` added when the write
     * came from the task panel and `web_ui.drawer_stay` is on; null without a (safe) target.
     */
    private function drawerTarget(Request $request, Task $task, ?string $section): ?string
    {
        $target = $this->safeTargetPath($request);
        if ($target === null || $section === null || TaskDrawerStay::routeExtra($request, $this->drawerStay) === []) {
            return $target;
        }

        return TaskDrawerStay::target($target, $task->getId(), $section);
    }

    /**
     * Since 2.31.0: UiKit's remote dialog responder (the container's, with the configured header names; the defaults
     * without one).
     */
    private function remoteDialog(): RemoteDialogResponder
    {
        return $this->remoteDialog ?? new RemoteDialogResponder();
    }

    /** Since 2.31.0: a request of UiKit's remote dialog (`X-Nowo-Dialog: 1`, or the host's configured header). */
    private function isRemoteDialogRequest(Request $request): bool
    {
        return $this->remoteDialog()->isDialog($request);
    }

    /** Since 2.31.0: a GET or HEAD of a dialog route (its form), as opposed to the POST of the write. */
    private function isReadRequest(Request $request): bool
    {
        return in_array($request->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true);
    }

    /**
     * Since 2.31.0: a form posted from the on-demand dialog that is not valid: the dialog shows it again with its errors
     * (422) instead of the flash and redirect of a page post.
     *
     * @param FormInterface<mixed> $form
     */
    private function invalidInDialog(Request $request, FormInterface $form): bool
    {
        return $form->isSubmitted() && !$form->isValid() && $this->isRemoteDialogRequest($request);
    }

    /**
     * Since 2.31.0: the `_target_path` (a local path) the dialog's forms carry back, like the panel's.
     *
     * @return array<string, string>
     */
    private function dialogRouteExtra(Request $request): array
    {
        $target = $this->safeTargetPath($request);

        // Since 3.16.0 (TB-DRAWER-STAY): a dialog opened from the panel keeps saying so.
        return ($target === null ? [] : ['_target_path' => $target]) + TaskDrawerStay::routeExtra($request, $this->drawerStay);
    }

    /**
     * Since 2.31.0 (owner rule 2026-11-23): a task dialog, answered by the GET of its write route after the write's own
     * access checks. A remote dialog request gets the fragment (`Vary: X-Nowo-Dialog`); any other request a page with
     * the same form, so the opener link works without JavaScript. `$status` 422 re-renders an invalid post in place.
     *
     * @param array<string, mixed> $vars the partial's variables
     */
    private function renderTaskDialog(Request $request, Task $task, string $dialog, array $vars, int $status = Response::HTTP_OK): Response
    {
        [$template, $title] = self::TASK_DIALOGS[$dialog];
        $vars += ['task' => $task, 'taskRouteExtra' => $this->dialogRouteExtra($request)];
        if ($this->isRemoteDialogRequest($request)) {
            $response = $this->render('@NowoTaskBoardBundle/manage/dialog/fragment.html.twig', ['dialog_template' => $template, 'dialog_vars' => $vars], new Response(status: $status));
        } else {
            $response = $this->render('@NowoTaskBoardBundle/manage/dialog/page.html.twig', [
                'page'            => new ShowPage(new PageHeader($this->translator->trans($title, [], TaskBoardPages::DOMAIN)), bundle: TaskBoardPages::BUNDLE, layout: $this->pageLayout()),
                'task'            => $task,
                'dialog_template' => $template,
                'dialog_vars'     => $vars,
                'dialog_back_url' => $this->safeTargetPath($request) ?? $this->generateUrl($this->routes['task']['name'], ['taskId' => $task->getId()]),
            ], new Response(status: $status));
        }

        return $this->remoteDialog()->fragment($response);
    }

    /**
     * Since 2.31.0: the "Manage people" dialog — the add form and one remove form per member (only in this fragment,
     * never on the task page).
     *
     * @param FormInterface<TaskMemberFormData> $form
     *
     * @return array<string, mixed>
     */
    private function membersDialogData(Task $task, FormInterface $form, Request $request): array
    {
        $routeExtra = $this->dialogRouteExtra($request);
        $remove     = [];
        // Since 3.25.0 (Beacon spec 234): one member badge call for the list of people.
        $this->memberBadges?->prime(array_map(static fn (TaskMember $member): object => $member->getUser(), $task->getMembers()->toArray()));
        foreach ($task->getMembers() as $member) {
            $memberId          = (string) $member->getId();
            $remove[$memberId] = $this->csrfActionForm(
                'task_board_task_member_remove_' . $memberId,
                $this->generateUrl($this->routes['task_member_remove']['name'], ['taskId' => $task->getId(), 'memberId' => $memberId] + $routeExtra),
            )->createView();
        }

        return ['memberForm' => $form->createView(), 'memberRemoveForms' => $remove];
    }

    /**
     * Since 2.31.0: the add / edit link dialog (`$link` for an edit: its Remove link form posts natively after asking).
     *
     * @param FormInterface<TaskLinkFormData> $form
     *
     * @return array<string, mixed>
     */
    private function linkDialogData(FormInterface $form, ?TaskLink $link = null): array
    {
        return ['linkForm' => $form->createView(), 'linkRemoveForm' => $this->csrfActionForm('task_board_task_link_remove')->createView(), 'linkEdit' => $link];
    }

    /** Since 2.31.0: a link of the task that the edit dialog may show (not a host object's): 404 otherwise. */
    private function editableLink(Task $task, string $linkId): TaskLink
    {
        foreach ($task->getLinks() as $link) {
            if ($link->getId() === $linkId && !$link->isHostObject()) {
                return $link;
            }
        }

        throw new NotFoundHttpException('Link not found.');
    }

    private function taskRelations(): TaskRelationAccess
    {
        return $this->relations ?? new TaskRelationAccess($this->resourceAccessChecker, null, $this->tenantContext, $this->accessDeciders);
    }

    /**
     * A refused dependency: in the dialog the form again with the reason (422), else the flash of 1.15.
     *
     * @param FormInterface<TaskDependencyFormData> $form
     */
    private function dependencyRefused(Request $request, Task $task, UserInterface $user, FormInterface $form, string $message): Response
    {
        if (!$this->isRemoteDialogRequest($request)) {
            $this->addFlash('error', $message);

            return $this->afterTaskWrite($request, $task, $user, TaskDrawerStay::SECTION_DEPENDENCIES);
        }
        // Since 3.35.0: on the remote picker's text field (its hidden id would pass the error up to the form).
        $form->get($form->getConfig()->getOption('remote') !== null ? 'search' : 'taskId')->addError(new FormError($this->translator->trans($message, [], TaskBoardPages::DOMAIN)));

        return $this->renderTaskDialog($request, $task, self::DIALOG_DEPENDENCY, ['dependencyForm' => $form->createView()], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * A request sent by a side panel's fetch (`X-Requested-With: XMLHttpRequest` or a Turbo frame).
     */
    private function isPanelRequest(Request $request): bool
    {
        return $request->isXmlHttpRequest() || $request->headers->has('Turbo-Frame');
    }

    /**
     * `_target_path` of the query or the body when it is a local path (no scheme, host or backslash): open redirects
     * are refused.
     */
    private function safeTargetPath(Request $request): ?string
    {
        $target = $request->query->get('_target_path', $request->request->get('_target_path'));
        if (!is_string($target) || !str_starts_with($target, '/') || preg_match('#^//|\\\\|[\x00-\x1f]#', $target) === 1) {
            return null;
        }

        // TB-L1: the same rules as the dialog redirect (no `.` / `..` / `%2e` segments), so the redirect cannot throw after a commit.
        return RemoteDialogTarget::tryPath($target, null);
    }

    /**
     * Since 1.12: one compact task form per column (title and the hidden column) for the inline "+ New task" of the
     * board columns and the list groups; it posts to task_create with `inline=1` and comes back to this page.
     *
     * @param array<string, string> $columnChoices label => column id
     *
     * @return array<string, FormView> column id => form
     */
    private function inlineTaskForms(TaskBoard $board, array $columnChoices): array
    {
        $action = $this->generateUrl($this->routes['task_create']['name'], array_filter([
            'boardId'      => $board->getId(),
            'inline'       => 1,
            '_target_path' => $this->currentRequestUri(),
        ], static fn (mixed $value): bool => $value !== null));
        $forms = [];
        foreach ($columnChoices as $columnId) {
            $forms[$columnId] = $this->createForm(TaskFormType::class, new TaskFormData(columnId: $columnId), [
                'column_choices' => $columnChoices,
                'compact'        => true,
                // Since 3.11.0 (Beacon 2026-12-01): one task per line.
                'multi_line' => true,
                'action'     => $action,
            ])->createView();
        }

        return $forms;
    }

    /**
     * Since 3.33.0 (TB-HEADER-FORM): with `column_transition_requirements` set, the columns of the board whose create
     * requires fields (the start column's transition, asked once per column, as the Add task dialog asks it). Their quick
     * add opens the Add task dialog with the first line instead of posting.
     *
     * @return array<string, true> column id => true
     */
    private function quickAddDialogs(TaskBoard $board, UserInterface $user): array
    {
        if (!$this->quickAddRequirements) {
            return [];
        }
        $dialogs = [];
        foreach ($board->getColumns() as $column) {
            $check = $this->taskManager->checkTransition($board, null, $column, $user, new ColumnTransitionVia(ColumnTransitionVia::WEB, ColumnTransitionVia::OP_CREATE), []);
            if ($check->required !== []) {
                $dialogs[$column->getId()] = true;
            }
        }

        return $dialogs;
    }

    private function currentRequestUri(): ?string
    {
        return $this->currentRequest()?->getRequestUri();
    }

    private function currentRequest(): ?Request
    {
        /** @var RequestStack $requestStack */
        $requestStack = $this->container->get('request_stack');

        return $requestStack->getCurrentRequest();
    }

    /**
     * The add / edit column form; `board.column_icons` adds the icon field (since 1.11).
     *
     * @return FormInterface<BoardColumnFormData>
     */
    /**
     * Since 2.16.0 (spec 234): the message of a refused move: the host policy's own, else the bundle's.
     */
    /** Since 3.27.0: the "Move task" dialog's URL for the task into `$columnId` (at `$position`, else the column's end). */
    private function transitionUrl(Task $task, string $columnId, ?int $position): string
    {
        return $this->generateUrl($this->routes['task_transition']['name'], ['taskId' => $task->getId(), 'columnId' => $columnId] + ($position === null ? [] : ['position' => $position]));
    }

    /** Since 3.27.0: the column of the task's board with exactly this id, else not found. */
    private function boardColumn(Task $task, string $columnId): BoardColumn
    {
        foreach ($task->getBoard()->getColumns() as $column) {
            if ($column->getId() === $columnId) {
                return $column;
            }
        }

        throw new NotFoundHttpException('Column not found.');
    }

    /** Since 3.27.0: the position after the column's last task. */
    private function columnEnd(BoardColumn $column): int
    {
        return $column->getTasks()->count();
    }

    /**
     * Since 3.27.0: the "Move task" form for the fields `$required`; its action is the route with the column and the
     * position, never the request's URL.
     *
     * @param list<TransitionField> $required
     *
     * @return FormInterface<TaskTransitionFormData>
     */
    private function createTransitionForm(Task $task, BoardColumn $column, ?int $position, array $required): FormInterface
    {
        $ids    = [];
        $reason = false;
        foreach ($required as $field) {
            if ($field->kind === TransitionFieldKind::Reason) {
                $reason = true;
            } else {
                $ids[$field->id] = true;
            }
        }
        $rows = $ids === [] ? [] : array_values(array_filter($this->customFieldForm?->options($task->getBoard(), $task) ?? [], static fn (array $row): bool => isset($ids[$row['id']])));

        return $this->createForm(TaskTransitionFormType::class, new TaskTransitionFormData(), [
            'action'        => $this->transitionUrl($task, $column->getId(), $position),
            'reason'        => $reason,
            'custom_fields' => $rows,
        ]);
    }

    /**
     * @param FormInterface<TaskTransitionFormData> $form
     * @param list<TransitionField> $required
     *
     * @return array<string, mixed>
     */
    private function transitionDialogData(FormInterface $form, BoardColumn $column, array $required): array
    {
        return ['transitionForm' => $form->createView(), 'transitionColumn' => $column, 'transitionFields' => $required];
    }

    /**
     * Since 3.27.0: the custom field values the form posted, by field id (the required ones only).
     *
     * @param FormInterface<mixed> $form
     * @param list<TransitionField> $required
     *
     * @return array<string, float|int|string|null>
     */
    private function transitionValues(FormInterface $form, array $required): array
    {
        $values = [];
        foreach ($required as $field) {
            $name = TaskCustomFieldForm::PREFIX . str_replace('-', '_', $field->id);
            if ($field->kind === TransitionFieldKind::CustomField && $form->has($name)) {
                $value = $form->get($name)->getData();
                // Since 3.27.0 (audit ZQC M1): an empty row is not sent (the field stays missing: the form again, 422).
                if (is_int($value) || is_float($value) || (is_string($value) && !TransitionInput::isBlank($value))) {
                    $values[$field->id] = $value;
                }
            }
        }

        return $values;
    }

    /**
     * Since 3.27.0 (audit ZQC L3): what the edit form sends for the transition of a column change: the values of its
     * custom field rows for the fields that transition requires (none without a column change or a required field).
     *
     * @param FormInterface<TaskFormData> $form
     */
    private function editTransitionInput(FormInterface $form, Task $task, TaskFormData $data, UserInterface $user): TransitionInput
    {
        $column = null;
        foreach ($task->getBoard()->getColumns() as $candidate) {
            if ($candidate->getId() === $data->columnId && $candidate->getId() !== $task->getColumn()?->getId()) {
                $column = $candidate;
            }
        }
        if (!$column instanceof BoardColumn) {
            return TransitionInput::none();
        }
        $required = $this->taskManager->checkTransition($task->getBoard(), $task, $column, $user, ColumnTransitionVia::web(), $data->tags)->required;
        $values   = $this->transitionValues($form, $required);
        // Audit ZQC L3-b: with the values the form showed, only what the person changed (or a field still empty) is sent,
        // and each is written only while the stored value is still the shown one (a change made meanwhile: nothing saved).
        // A form without them (a host's) sends every value, written as before.
        $shown    = $this->customFieldForm?->shownValues($form);
        $expected = [];
        foreach ($shown === null ? [] : $values as $fieldId => $value) {
            $base = $shown[$fieldId] ?? '';
            if ($base !== '' && TaskCustomFieldForm::spelled($value) === $base) {
                unset($values[$fieldId]);

                continue;
            }
            $expected[$fieldId] = $base;
        }

        return new TransitionInput(null, $values, $expected);
    }

    /**
     * @param list<TransitionField> $first
     * @param list<TransitionField> $more
     *
     * @return list<TransitionField>
     */
    private function mergeFields(array $first, array $more): array
    {
        $merged = [];
        foreach ([...$first, ...$more] as $field) {
            $merged[$field->kind->value . ':' . $field->id] ??= $field;
        }

        return array_values($merged);
    }

    private function transitionMessage(ColumnTransitionRefusedException $refused): string
    {
        return $refused->decision->message !== '' ? $refused->decision->message : 'task_board.flash.task_move_refused';
    }

    /**
     * @return FormInterface<BoardColumnFormData>
     */
    private function createColumnForm(BoardColumnFormData $data, ?string $currentIcon = null): FormInterface
    {
        return $this->createForm(BoardColumnFormType::class, $data, [
            'icon_choices'         => $this->columnIcons,
            'icon_current'         => $currentIcon,
            'icon_invalid_message' => $this->translator->trans('task_board.form.column.icon_invalid', [], 'NowoTaskBoardBundle'),
        ] + $this->columnIconForm);
    }

    /**
     * The board index: the boards the user may list, whether they may create one here and the New board form (the
     * dialog's and the <noscript> copy).
     *
     * @param FormInterface<TaskBoardFormData> $form
     * @param FormInterface<TaskBoardFormData> $fallbackForm
     */
    private function renderIndex(UserInterface $user, ?TaskBoardTenant $tenant, FormInterface $form, FormInterface $fallbackForm, bool $openCreate, int $status = Response::HTTP_OK): Response
    {
        $boards = [];
        if ($this->canListBoards($user, $tenant?->key)) {
            $candidates = $tenant instanceof TaskBoardTenant
                ? $this->boardRepository->findActiveByTenant($tenant->key)
                : $this->boardRepository->findAllActive();
            $boards = $this->resourceAccessChecker->filterBoards($user, $candidates, $tenant?->key);
        }
        // Since 1.30.0 (spec 211): a scope step offers the button by what the host's scopes allow.
        $canCreate  = $form->has('scope') || $this->canCreateBoard($user, $tenant?->key);
        $trashCount = $this->trashCount($user, $tenant);

        return $this->render($this->templates['index'], [
            'page' => $this->indexPage($boards, $canCreate, $this->importPlansRoute !== null && $this->resourceAccessChecker->canImportPlan($user, $tenant?->key), $trashCount),
            // Since 3.20.0 (Beacon 2026-12-15): the quiet Trash (N) of the list's card header (New board is the page's
            // card-primary action, drawn there by UiKit 2.86) and the rows' meta line.
            'boardCardActions' => $this->trashAction($trashCount, true),
            // Since 3.23.0 (TB-INDEX-EMPTY): `web_ui.index.card_title`.
            'boardIndexCardTitle' => $this->indexCardTitle,
            'boardSummaries'      => $this->boardSummaries($user, $boards),
            'trashCount'          => $trashCount,
            'boards'              => $boards,
            'boardForm'           => $form,
            'dashboardRoute'      => $this->dashboardRoute,
            'tenant'              => $tenant,
            // Since 1.24: the New board dialog (shown to whoever may create a board here) and its <noscript> copy.
            'canCreateBoard'    => $canCreate,
            'boardFormFallback' => $fallbackForm,
            'openCreateBoard'   => $canCreate && $openCreate,
        ], new Response(status: $status));
    }

    /**
     * Since 2.0.0 (TB-4): the view model of the index page. Since 2.1.1 one New board: in the header when there are boards,
     * else in the empty state, which the scaffold draws whenever there are no rows and which takes the same `$canCreate`.
     * It is the page's main action, so its variant is explicit: `nowo_ui_kit.action_variants` is for actions without one.
     *
     * @param list<TaskBoard> $boards
     */
    private function indexPage(array $boards, bool $canCreate, bool $canImportPlans = false, ?int $trashCount = null): ListPage
    {
        // Since 3.20.0 (Beacon 2026-12-15, CARD-PRIMARY): New board is the page's action AND, as the same instance, the
        // list card's (UiKit 2.86 `cardPrimary`); Trash (N) sits in both headers. The empty state has the hint only: the
        // card's New board is its action.
        $actions = [];
        if ($canCreate) {
            $actions[] = $this->newBoardAction('nowo-task-board-new')->withCardPrimary();
        }
        $actions = [...$actions, ...$this->trashAction($trashCount, false)];
        if ($canImportPlans && $this->importPlansRoute !== null) {
            $actions[] = new Action(label: TaskBoardPages::label('task_board.import_plan.index_action'), href: $this->generateUrl($this->importPlansRoute), attributes: ['data-testid' => 'nowo-task-board-import-plans']);
        }
        if ($this->dashboardRoute !== null) {
            $actions[] = Action::route('custom', $this->dashboardRoute, [], TaskBoardPages::label('task_board.action.back'));
        }

        return new ListPage(
            new PageHeader(TaskBoardPages::label('task_board.index.title'), TaskBoardPages::label('task_board.index.subtitle'), $actions),
            [new Column('name', TaskBoardPages::label('task_board.index.column_board'), required: true), new Column('views', TaskBoardPages::label('task_board.index.column_actions'), align: 'end')],
            $boards,
            // Since 3.23.0 (TB-INDEX-EMPTY): the illustrated empty state carries the one New board while the list is empty (the
            // card header has none then); without the right to create, the icon and the title only (no hint, no button).
            empty: new EmptyState(
                title: TaskBoardPages::label('task_board.index.no_boards'),
                message: $canCreate ? TaskBoardPages::label('task_board.index.empty_hint') : '',
                action: $canCreate ? $this->newBoardAction('nowo-task-board-new-empty') : null,
                icon: $this->iconName('layout-kanban'),
            ),
            bundle: TaskBoardPages::BUNDLE,
            layout: $this->pageLayout(),
            attributes: ['class' => 'nowo-task-board-index', 'data-testid' => 'nowo-task-board-index'],
            rowAttributes: static fn (): array => ['data-testid' => 'nowo-task-board-list-item'],
            cardPrimaryAction: true,
            emptyEmbedded: true,
        );
    }

    /**
     * Since 3.20.0 (Beacon 2026-12-15): Trash (N) (`trash.enabled` and `trash.page`) for the page header (secondary
     * button) and the list card's header (quiet link): same route and gate, so both show it or neither does.
     *
     * @return list<Action>
     */
    private function trashAction(?int $trashCount, bool $card): array
    {
        if (!$this->trash instanceof TaskBoardTrash || !$this->trashPage || !isset($this->routes['board_trash'])) {
            return [];
        }
        $label = $trashCount !== null && $trashCount > 0
            ? TaskBoardPages::label('task_board.trash.link_count', ['%count%' => $trashCount > self::TRASH_COUNT_CAP ? self::TRASH_COUNT_CAP . '+' : (string) $trashCount])
            : TaskBoardPages::label('task_board.trash.link');

        return [new Action(
            label: $label,
            href: $this->generateUrl($this->routes['board_trash']['name']),
            icon: $this->iconName('trash'),
            variant: $card ? 'link' : 'secondary',
            attributes: ['data-testid' => $card ? 'nowo-task-board-trash-link' : 'nowo-task-board-trash-action'] + ($card ? ['class' => 'nowo-task-board-index__trash'] : []),
        )];
    }

    /** A Tabler icon name for the configured icon set (`tabler:` for ux_icon). */
    private function iconName(string $name): string
    {
        $twig = $this->container->get('twig');

        return ($twig instanceof Environment ? ($twig->getGlobals()['nowo_ui_kit_icon_set'] ?? null) : null) === 'ux_icon' ? 'tabler:' . $name : $name;
    }

    /**
     * The New board action (it opens the New board dialog). Since 2.0.2 a toolbar action draws its kind's icon only when
     * the host maps the kind, so the plus stays for the rest, as Tabler for ux_icon: a bare name becomes `bi:plus` there,
     * a 500 on a host that imported Tabler only.
     */
    private function newBoardAction(string $testid): Action
    {
        $twig        = $this->container->get('twig');
        $globals     = $twig instanceof Environment ? $twig->getGlobals() : [];
        $actionIcons = $globals['nowo_ui_kit_action_icons'] ?? null;
        $plus        = is_array($actionIcons) && isset($actionIcons['create']) ? null : (($globals['nowo_ui_kit_icon_set'] ?? null) === 'ux_icon' ? 'tabler:plus' : 'plus');

        return new Action(
            kind: 'create',
            label: TaskBoardPages::label('task_board.index.new_board'),
            icon: $plus,
            variant: 'primary',
            attributes: ['data-testid' => $testid, 'aria-haspopup' => 'dialog'],
            dialogId: TaskBoardPages::BOARD_CREATE_DIALOG,
        );
    }

    /**
     * Since 3.20.0 (Beacon 2026-12-15): the meta line of each listed board (a fixed number of queries for the page) and the
     * view its link opens for the user (`board.default_view_resolver`, asked once per listed board).
     *
     * @param list<TaskBoard> $boards
     *
     * @return array<string, BoardIndexSummary>
     */
    private function boardSummaries(UserInterface $user, array $boards): array
    {
        $summaries = $this->indexSummaries?->of($boards) ?? [];
        $known     = [TaskBoardDefaultViewResolverInterface::VIEW_LIST, TaskBoardDefaultViewResolverInterface::VIEW_GANTT];
        if ($this->calendarEnabled) {
            $known[] = TaskBoardDefaultViewResolverInterface::VIEW_CALENDAR;
        }
        $out    = [];
        $people = [];
        foreach ($boards as $board) {
            $summary = $summaries[$board->getId()] ?? new BoardIndexSummary(lastActivityAt: $board->getUpdatedAt());
            $view    = $this->defaultViewResolver?->defaultView($user, $board);
            $people  = [...$people, ...$summary->members];

            $out[$board->getId()] = $summary->withDefaultView(in_array($view, $known, true) ? $view : TaskBoardDefaultViewResolverInterface::VIEW_BOARD);
        }
        // One avatar call for every person shown on the page.
        $this->avatars?->prime($people);

        return $out;
    }

    /**
     * Since 3.20.0 (Beacon 2026-12-15): how many trash batches of this tenant the user may manage, for the list's quiet
     * "Trash (N)" link — at most {@see self::TRASH_COUNT_CAP} + 1 read (one query; null where {@see self::trashAction()}
     * shows no link: no trash, `trash.page: false` or no `board_trash` route). The cap is applied before the access filter,
     * so a viewer who may manage few of the recent batches sees N undercounted, never overcounted.
     */
    private function trashCount(UserInterface $user, ?TaskBoardTenant $tenant): ?int
    {
        if (!$this->trash instanceof TaskBoardTrash || !$this->trashPage || !isset($this->routes['board_trash'])) {
            return null;
        }
        $count = 0;
        foreach ($this->trash->entries([$tenant->key ?? ''], 0, self::TRASH_COUNT_CAP + 1) as $entry) {
            if ($this->resourceAccessChecker->canManageBoard($user, $entry->getBoard())) {
                ++$count;
            }
        }

        return $count;
    }

    /** Since 2.0.0: `page.layout` of the scaffolds. */
    private function pageLayout(): ?string
    {
        $twig = $this->container->get('twig');

        return $twig instanceof Environment ? $this->pages->layout($twig) : null;
    }

    /**
     * Since 2.0.0 (`tenancy.open_single_board`, `tenancy.first_board_provisioner`): the board a tenant's index opens: its
     * only board, or a first one the provisioner creates. `?boards=1` keeps the list. Boards the user cannot see do not count.
     */
    private function openedBoard(UserInterface $user, ?TaskBoardTenant $tenant): ?TaskBoard
    {
        $openSingle = $this->opensSingleBoard();
        if (!$tenant instanceof TaskBoardTenant || (!$openSingle && !$this->firstBoardProvisioner instanceof FirstBoardProvisionerInterface) || $this->currentRequest()?->query->has('boards') === true) {
            return null;
        }
        $boards = $this->resourceAccessChecker->filterBoards($user, $this->boardRepository->findActiveByTenant($tenant->key), $tenant->key);
        if ($boards !== []) {
            return $openSingle && count($boards) === 1 ? reset($boards) : null;
        }

        return $this->firstBoardProvisioner instanceof FirstBoardProvisionerInterface && $this->mayProvisionBoard($user, $tenant)
            ? $this->firstBoardProvisioner->provision($tenant, $user)
            : null;
    }

    /**
     * Since 2.6.0 (TB-18): `open_single_board` of the tenant path the index was reached by (its route is
     * `<name_prefix><routes.index.name>`), else the global `tenancy.open_single_board`.
     */
    private function opensSingleBoard(): bool
    {
        $route = $this->currentRequest()?->attributes->get('_route');
        foreach ($this->openSingleBoardPaths as $namePrefix => $open) {
            if ($route === $namePrefix . $this->routes['index']['name']) {
                return $open;
            }
        }

        return $this->openSingleBoard;
    }

    /** A first board created on a visit asks what a create asks: the create check and the quota. */
    private function mayProvisionBoard(UserInterface $user, TaskBoardTenant $tenant): bool
    {
        return $this->canCreateBoard($user, $tenant->key)
            && $this->quota->refusal(TaskBoardQuotaCheckEvent::ACTION_BOARD_CREATE, $tenant->key, null, 1, $user) === null;
    }

    /**
     * The list check, with the tenant for a {@see TenantAwareTaskBoardAccessCheckerInterface} (since 2.0.0).
     */
    private function canListBoards(UserInterface $user, ?string $tenantKey): bool
    {
        return $this->accessChecker instanceof TenantAwareTaskBoardAccessCheckerInterface
            ? $this->accessChecker->canListBoards($user, $tenantKey)
            : $this->accessChecker->canListBoards($user);
    }

    /** Since 2.0.0: a tenant whose boards the checker refuses to list answers 404, on its index and its create route. */
    private function denyUnlessCanListTenant(UserInterface $user, ?TaskBoardTenant $tenant): void
    {
        if ($tenant instanceof TaskBoardTenant && $this->accessChecker instanceof TenantAwareTaskBoardAccessCheckerInterface && !$this->accessChecker->canListBoards($user, $tenant->key)) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * The create check, with the tenant for a {@see TenantAwareTaskBoardAccessCheckerInterface} (since 1.24).
     */
    private function canCreateBoard(UserInterface $user, ?string $tenantKey): bool
    {
        return $this->accessChecker instanceof TenantAwareTaskBoardAccessCheckerInterface
            ? $this->accessChecker->canCreateBoard($user, $tenantKey)
            : $this->accessChecker->canCreateBoard($user);
    }

    /**
     * Whether the request comes from a host dialog (`board.create_dialog_header`, since 1.24).
     */
    private function isDialogRequest(Request $request): bool
    {
        // Since 3.6.0: UiKit's remote dialog (`X-Nowo-Dialog: 1`) is a dialog request too, whatever the host header.
        return $this->remoteDialog()->isDialog($request) || $this->createDialogHeader !== null && $this->createDialogHeader !== '' && $request->headers->has($this->createDialogHeader);
    }

    /**
     * Since 1.24: the list or Gantt route of the board when the user's default view (board.default_view_resolver)
     * is one of them and the request did not ask for a view: a main GET request, not XHR, without `?view`, not
     * coming from another page of the same board (same-origin Referer under the board path).
     */
    private function defaultViewRedirect(UserInterface $user, TaskBoard $board): ?RedirectResponse
    {
        $request = $this->currentRequest();
        if (
            !$this->defaultViewResolver instanceof TaskBoardDefaultViewResolverInterface
            || !$request instanceof Request
            || !$request->isMethod(Request::METHOD_GET)
            || $request->query->has('view')
            || ($this->dialogContent instanceof RemoteDialogContentMap && $request->query->has($this->dialogContent->parameter))
            || $request->isXmlHttpRequest()
            || $this->mainRequest() !== $request
        ) {
            return null;
        }

        $view = $this->defaultViewResolver->defaultView($user, $board);
        // Since 2.1.0 (spec 214, FR-024): also the calendar, when it is on.
        if ($view !== TaskBoardDefaultViewResolverInterface::VIEW_LIST && $view !== TaskBoardDefaultViewResolverInterface::VIEW_GANTT && ($view !== TaskBoardDefaultViewResolverInterface::VIEW_CALENDAR || !$this->calendarEnabled)) {
            return null;
        }

        try {
            $boardPath = $this->generateUrl($this->routes['board']['name'], ['boardId' => $board->getId()]);
            if ($this->comesFromBoard($request, $boardPath)) {
                return null;
            }
            $target = $this->generateUrl($this->routes[$view]['name'], ['boardId' => $board->getId()]);
        } catch (RoutingExceptionInterface) {
            // Audit EX-L1: a route the router cannot build keeps the board view instead of answering 500.
            return null;
        }

        // Audit EX-L1: the query is appended to the generated path, never merged into the route parameters, and
        // without route variables or reserved `_` keys (`_fragment`, `_locale`…).
        $query = array_filter(
            $request->query->all(),
            static fn (int|string $key): bool => !in_array((string) $key, self::DEFAULT_VIEW_DROPPED_KEYS, true) && !str_starts_with((string) $key, '_'),
            ARRAY_FILTER_USE_KEY,
        );

        return $this->redirect($query === [] ? $target : $target . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * The previous page is a page of this board on this site: the user chose the board view from there.
     */
    private function comesFromBoard(Request $request, string $boardPath): bool
    {
        $referer = parse_url((string) $request->headers->get('Referer', ''));
        if (!is_array($referer) || (isset($referer['host']) && $referer['host'] !== $request->getHost())) {
            return false;
        }
        $path = $referer['path'] ?? '';

        return $path === $boardPath || str_starts_with($path, $boardPath . '/');
    }

    private function mainRequest(): ?Request
    {
        /** @var RequestStack $requestStack */
        $requestStack = $this->container->get('request_stack');

        return $requestStack->getMainRequest();
    }

    /**
     * The new board form; with column sets it offers them instead of the default columns (since 1.11).
     *
     * @return FormInterface<TaskBoardFormData>
     */
    /**
     * @param list<BoardScope> $scopes
     *
     * @return FormInterface<mixed>
     */
    private function createBoardForm(UserInterface $user, ?string $tenantKey, array $scopes = []): FormInterface
    {
        $sets = $this->columnSetManager?->available($user, null, $tenantKey) ?? [];
        // Since 1.30.0 (spec 211): the scope the step opens on.
        $start = count($scopes) === 1 ? $scopes[0]->id : null;
        foreach ($scopes as $scope) {
            $start = $scope->preselected ? $scope->id : $start;
        }

        return $this->createForm(TaskBoardFormType::class, new TaskBoardFormData(scope: $start), [
            'column_set_choices'     => $this->columnSetChoices($sets),
            'scopes'                 => $scopes,
            'icon_too_long_message'  => $this->translator->trans('task_board.form.board.icon_too_long', [], 'NowoTaskBoardBundle'),
            'icon_invalid_message'   => $this->translator->trans('task_board.form.board.icon_invalid', [], 'NowoTaskBoardBundle'),
            'scope_required_message' => $this->translator->trans('task_board.form.board.scope_required', [], 'NowoTaskBoardBundle'),
        ] + $this->boardFormOptions);
    }

    /**
     * Since 1.30.0 (spec 211): the host's answer for the chosen scope, and the create check on that tenant. Null, with one form
     * error for both, so a refusal does not say whether a tenant exists.
     *
     * @param FormInterface<mixed> $form
     */
    private function scopedTenant(UserInterface $user, FormInterface $form, TaskBoardFormData $data): ?TaskBoardTenant
    {
        $scopeId = (string) $data->scope;
        $values  = $form->get('scopeFields')->get($scopeId)->getData();
        $target  = $this->scopeProvider?->resolve($user, $scopeId, is_array($values) ? $values : []);
        if ($target instanceof TaskBoardTenant && $this->canCreateBoard($user, $target->key)) {
            return $target;
        }
        $this->logRefused('board_scope');
        $form->addError(new FormError($this->translator->trans('task_board.form.board.scope_refused', [], 'NowoTaskBoardBundle')));

        return null;
    }

    /**
     * Column sets of the board page (editors): the sets, their delete forms (when allowed) and the two dialogs.
     *
     * @return array<string, mixed>
     */
    private function columnSetViewData(TaskBoard $board, UserInterface $user): array
    {
        if (!$this->columnSetManager instanceof ColumnSetManager) {
            return [];
        }

        $sets = $this->columnSetManager->available($user, $board);
        // Since 2.31.0: the sets the user may delete; one CSRF-only form posted by each set's button (its formaction).
        $deletable = [];
        foreach ($sets as $set) {
            if ($this->resourceAccessChecker->canDeleteColumnSet($user, $set)) {
                $deletable[$set->getId()] = true;
            }
        }

        return [
            'columnSets'         => $sets,
            'columnSetForm'      => $this->createForm(ColumnSetFormType::class, new ColumnSetFormData())->createView(),
            'columnSetApplyForm' => $this->createForm(ColumnSetApplyFormType::class, new ColumnSetApplyFormData(), [
                'column_set_choices' => $this->columnSetChoices($sets),
            ])->createView(),
            'columnSetDeletable'  => $deletable,
            'columnSetDeleteForm' => $deletable === [] ? null : $this->csrfActionForm('task_board_column_set_delete')->createView(),
        ];
    }

    /**
     * Column set choices as name => id; duplicate names get a " (2)", " (3)"… suffix.
     *
     * @param list<ColumnSet> $sets
     *
     * @return array<string, string>
     */
    private function columnSetChoices(array $sets): array
    {
        $choices = [];
        foreach ($sets as $set) {
            $label  = $set->getName();
            $suffix = 2;
            while (array_key_exists($label, $choices)) {
                $label = sprintf('%s (%d)', $set->getName(), $suffix++);
            }

            $choices[$label] = $set->getId();
        }

        return $choices;
    }

    private function requireColumnSets(): ColumnSetManager
    {
        return $this->columnSetManager ?? throw new NotFoundHttpException('Column sets are not available.');
    }

    /**
     * Since 2.0.0: flashes are translated here. The layout prints them through UiKit's `flashes` partial, or a host's, and
     * neither knows this bundle's domain. Text that is no key (a host's refusal reason) stays as it is.
     */
    protected function addFlash(string $type, mixed $message): void
    {
        parent::addFlash($type, is_string($message) ? $this->translator->trans($message, [], TaskBoardPages::DOMAIN) : $message);
    }

    private function requireUser(): UserInterface
    {
        $user = $this->getUser();
        if (!is_object($user) || !$this->accessChecker->canAccess($user)) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /**
     * Flat CSRF-only form (`_token`) rendered with form_start/form_end — REQ-TWIG-005.
     *
     * @return FormInterface<mixed>
     */
    private function csrfActionForm(string $csrfTokenId, string $action = ''): FormInterface
    {
        return $this->formFactory()->createNamed('', CsrfActionType::class, null, [
            'csrf_token_id' => $csrfTokenId,
            'action'        => $action,
        ]);
    }

    /**
     * Member picker; with an assignee provider it offers only the users the provider allows on `$board`.
     *
     * @return FormInterface<TaskMemberFormData>
     */
    private function createMemberForm(TaskBoard $board): FormInterface
    {
        return $this->createForm(TaskMemberFormType::class, new TaskMemberFormData(), [
            'user_class'     => $this->userClass,
            'user_choices'   => $this->memberAssigner->assignableUsers($board),
            'user_reference' => $this->userReference,
        ]);
    }

    /**
     * @param array<string, string> $routeExtra
     *
     * @return FormInterface<mixed>
     */
    private function createPriorityForm(Task $task, array $routeExtra = []): FormInterface
    {
        return $this->formFactory()->createNamed('', TaskPriorityFormType::class, ['priority' => $task->getPriority()->value], [
            'action' => $this->generateUrl($this->routes['task_priority']['name'], ['taskId' => $task->getId()] + $routeExtra),
        ]);
    }

    /**
     * Since 1.22.1: the errors of an import, translated when the result carries their translation (limits).
     *
     * @return list<string>
     */
    private function importErrors(TaskImportResult $result): array
    {
        $errors = [];
        foreach ($result->errors as $index => $error) {
            $translation = $result->errorTranslations[$index] ?? null;
            $errors[]    = $translation?->trans($this->translator) ?? $error;
        }

        return $errors;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function denyUnlessValidCsrfForm(Request $request, FormInterface $form): void
    {
        // Root-less form: submit the POST body explicitly (handleRequest() skips a root-less form whose payload has no
        // child field, which is the case of the CSRF-only actions).
        $form->submit($request->request->all());
        if (!$form->isValid()) {
            $this->logRefused('csrf_invalid');

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function formFactory(): FormFactoryInterface
    {
        /** @var FormFactoryInterface $factory */
        $factory = $this->container->get('form.factory');

        return $factory;
    }

    private function denyUnlessValidCsrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token', ''))) {
            $this->logRefused('csrf_invalid');

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * Since 3.15.0 (Beacon spec 274, `trash.show_trashed_page`): a board or task in the trash that the person could see
     * answers {@see TaskBoardTrashedException} (a 404 the trash's page listener renders as "In the trash", with Restore for
     * whoever may manage the board); otherwise nothing happens and the caller's plain 404 follows.
     */
    private function refuseTrashed(TaskBoard|Task|null $row, UserInterface $user): void
    {
        if ($row === null || !$this->trash instanceof TaskBoardTrash) {
            return;
        }
        $board = $row instanceof Task ? $row->getBoard() : $row;
        $entry = $this->trash->entryOf($row);
        if (!$entry instanceof TaskBoardTrashEntry || $this->tenantContext?->owns($board, $user) === false || !$this->resourceAccessChecker->canViewBoard($user, $board)) {
            return;
        }

        throw new TaskBoardTrashedException($entry, $row instanceof Task ? $row->getTitle() : $board->getName(), $this->resourceAccessChecker->canManageBoard($user, $board));
    }

    /**
     * Loads a board and enforces per-board access (creator, team member, manage role or listener grant); $forWrite
     * also rejects boards a listener marked read-only (403).
     */
    private function findBoard(string $boardId, UserInterface $user, bool $forWrite = false): TaskBoard
    {
        $board = $this->boardRepository->findById($boardId);
        if (!$board instanceof TaskBoard && $this->showTrashedPage) {
            $this->refuseTrashed($this->trash?->trashedBoard($boardId), $user);
        }
        // A board of another tenant is not found (tenancy).
        if (!$board instanceof TaskBoard || $this->tenantContext?->owns($board, $user) === false) {
            throw new NotFoundHttpException('Board not found.');
        }

        if (!$this->resourceAccessChecker->canViewBoard($user, $board)) {
            throw $this->createAccessDeniedException('Board access denied.');
        }

        if ($forWrite && !$this->resourceAccessChecker->canEditBoard($user, $board)) {
            throw $this->createAccessDeniedException('Board is read-only.');
        }

        return $board;
    }

    /** Since 3.3.0: the board's Custom fields page for a user the restructure policy allows, null otherwise. */
    private function fieldsUrl(object $user, TaskBoard $board): ?string
    {
        if (!$this->customFieldsPage || !isset($this->routes['board_fields']) || !$this->restructurePolicy instanceof TaskBoardRestructurePolicyInterface || !$this->restructurePolicy->mayRestructureBoard($user, Snapshots::board($board))) {
            return null;
        }

        return $this->generateUrl($this->routes['board_fields']['name'], ['boardId' => $board->getId()]);
    }

    /**
     * Since 2.5.0 (TB-13): a board whose columns the user may manage (the column and column-set write routes): the board
     * for writing, then {@see TaskBoardResourceAccessChecker::canManageColumns()}, else 403.
     */
    private function findBoardForColumns(string $boardId, UserInterface $user): TaskBoard
    {
        $board = $this->findBoard($boardId, $user, true);
        if (!$this->resourceAccessChecker->canManageColumns($user, $board)) {
            throw $this->createAccessDeniedException('Column management denied.');
        }

        return $board;
    }

    private function findColumn(TaskBoard $board, string $columnId): BoardColumn
    {
        foreach ($board->getColumns() as $column) {
            if ($column->getId() === $columnId) {
                return $column;
            }
        }

        throw new NotFoundHttpException('Column not found.');
    }

    /**
     * Since 3.28.0 (audit ZQC-v2 nit): the task as stored after a refused write (the loaded copy when the repository
     * cannot read it again, or the row is gone).
     */
    private function storedTask(Task $task): Task
    {
        return ($this->taskRepository instanceof ReloadableTaskRepositoryInterface ? $this->taskRepository->reload($task) : null) ?? $task;
    }

    /**
     * Loads a task and enforces per-task access; $forWrite also rejects tasks marked read-only by listeners; $detail
     * fetches the relations of the task page with it.
     */
    private function findTask(string $taskId, UserInterface $user, bool $forWrite = false, bool $detail = false): Task
    {
        // Since 1.21: the task page and panel load the task with its relations in a fixed number of queries.
        $task = $detail && $this->taskRepository instanceof BoundedTaskRepositoryInterface
            ? $this->taskRepository->findForDetail($taskId)
            : $this->taskRepository->findById($taskId);
        if (!$task instanceof Task && $this->showTrashedPage) {
            $this->refuseTrashed($this->trash?->trashedTask($taskId), $user);
        }
        // A task of another tenant's board is not found (tenancy).
        if (!$task instanceof Task || $this->tenantContext?->owns($task->getBoard(), $user) === false) {
            throw new NotFoundHttpException('Task not found.');
        }

        $allowed = $forWrite
            ? $this->resourceAccessChecker->canEditTask($user, $task)
            : $this->resourceAccessChecker->canViewTask($user, $task);
        if (!$allowed) {
            throw $this->createAccessDeniedException('Task access denied.');
        }

        return $task;
    }

    /**
     * The tasks a page of the board loads (since 1.21, REQ-PERF-001): at most `board.max_tasks` in position order with
     * their members, and how many the board has. A host task repository without {@see BoundedTaskRepositoryInterface}
     * keeps loading every task.
     *
     * @return array{0: list<Task>, 1: TaskWindow}
     */
    private function boardTasks(TaskBoard $board, bool $boardPage = false): array
    {
        if (!$this->taskRepository instanceof BoundedTaskRepositoryInterface) {
            $tasks = $this->taskRepository->findByBoard($board, true);

            return [$tasks, new TaskWindow(count($tasks), count($tasks), count($tasks))];
        }

        // Since 3.34.0: on the board page with board.cards.query auto (model entity), the window is board.cards.max.
        $limit = $boardPage && $this->cardsQuery === 'auto' && $this->boardCards instanceof BoardCardsLoader ? $this->boardCards->max() : $this->maxTasks;
        $tasks = $this->taskRepository->findByBoardWithin($board, true, $limit);
        $total = count($tasks) < $limit ? count($tasks) : $this->taskRepository->countByBoard($board, true);

        return [$tasks, new TaskWindow(count($tasks), $total, $limit)];
    }

    /**
     * Since 3.34.0 (TB-BOARD-ALL-TASKS): the read-model cards of the board page, or null for the 3.33 path — with
     * `board.cards.query: legacy`, `board.cards.model: entity` (a host card template), or a task repository without
     * {@see BoardCardRepositoryInterface} (a host decorator).
     */
    private function boardCards(TaskBoard $board, bool $sortByVotes): ?BoardCards
    {
        $repository = $this->cardRepository();

        return $repository instanceof BoardCardRepositoryInterface && $this->boardCards instanceof BoardCardsLoader && $this->cardsModel === 'view'
            ? $this->boardCards->board($repository, $board, $sortByVotes)
            : null;
    }

    private function cardRepository(): ?BoardCardRepositoryInterface
    {
        return $this->cardsQuery === 'auto' && $this->taskRepository instanceof BoardCardRepositoryInterface ? $this->taskRepository : null;
    }

    /**
     * Today at midnight from the injected clock (default day of a time entry).
     */
    private function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTime(0, 0);
    }

    /**
     * REQ-OBS-001: one info line per successful write — the action and the ids of the board objects, never user data,
     * free text, file names or tokens.
     *
     * @param array<string, int|string|null> $ids
     */
    private function logWrite(string $action, array $ids): void
    {
        $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => $action] + $ids);
    }

    /**
     * REQ-OBS-001: a refused write (invalid CSRF token) is logged as a warning without the token.
     */
    private function logRefused(string $reason): void
    {
        $this->logger->warning('TaskBoard write refused: {reason}', ['bundle' => 'nowo_task_board', 'reason' => $reason, 'route' => $this->currentRequest()?->attributes->get('_route')]);
    }

    /**
     * Column choices as label => id. Duplicate column names get a " (2)", " (3)"… suffix so no column
     * is silently dropped from the select (ChoiceType keys are labels).
     *
     * @return array<string, string>
     */
    private function buildColumnChoices(TaskBoard $board): array
    {
        $choices = [];
        foreach ($board->getColumns() as $column) {
            $label  = $column->getName();
            $suffix = 2;
            while (array_key_exists($label, $choices)) {
                $label = sprintf('%s (%d)', $column->getName(), $suffix++);
            }

            $choices[$label] = $column->getId();
        }

        return $choices;
    }
}
