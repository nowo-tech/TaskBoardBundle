<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatars;
use Nowo\TaskBoardBundle\Board\BoardTenantLabelProviderInterface;
use Nowo\TaskBoardBundle\Controller\TaskBoardSettingsController;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Import\ImportHelpLinkResolver;
use Nowo\TaskBoardBundle\Link\TaskObjectBadge;
use Nowo\TaskBoardBundle\Link\TaskObjectLinkResolver;
use Nowo\TaskBoardBundle\Member\MemberBadge;
use Nowo\TaskBoardBundle\Member\MemberBadges;
use Nowo\TaskBoardBundle\Port\Internal\TaskChangeCauseLabelerInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskCommentCauseLabelerInterface;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\TaskQuestionView;
use Nowo\TaskBoardBundle\Recurrence\Entity\TaskRecurrence;
use Nowo\TaskBoardBundle\Recurrence\TaskRecurrenceView;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Nowo\TaskBoardBundle\Support\BoardColumnWidth;
use Nowo\TaskBoardBundle\Support\ChannelIcons;
use Nowo\TaskBoardBundle\Support\ColumnIcon;
use Nowo\TaskBoardBundle\Support\IconNames;
use Nowo\TaskBoardBundle\Support\SubtaskProgress;
use Nowo\TaskBoardBundle\Support\TaskDeviation;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Sync\View\ConnectionBadgeProvider;
use Nowo\TaskBoardBundle\Sync\View\SyncFieldViewProvider;
use Nowo\TaskBoardBundle\Sync\View\SyncPeopleViewProvider;
use Nowo\TaskBoardBundle\Sync\View\SyncPersonView;
use Nowo\TaskBoardBundle\Sync\View\TaskCreatorChoices;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Text\PlainTaskTextRenderer;
use Nowo\TaskBoardBundle\Text\ReservedAttributeStripper;
use Nowo\TaskBoardBundle\Text\TaskTextRendererInterface;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\View\BoardCardView;
use Nowo\TaskBoardBundle\View\TaskBoardColumnWidthPreferenceInterface;
use Nowo\UiKitBundle\Twig\ThemeExtension;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\Table;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;

use function array_filter;
use function array_keys;
use function array_map;
use function array_pop;
use function array_reverse;
use function array_unshift;
use function array_values;
use function count;
use function hash_hmac;
use function htmlspecialchars;
use function in_array;
use function is_array;
use function is_string;
use function iterator_to_array;
use function json_decode;
use function json_encode;
use function max;
use function mb_strlen;
use function nl2br;
use function parse_url;
use function preg_match;
use function spl_object_id;
use function sprintf;
use function str_contains;
use function str_replace;
use function strtolower;
use function strtr;
use function substr;
use function trim;
use function usort;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_URL_SCHEME;

/**
 * Twig globals for the TaskBoard manage Web UI (REQ-UI-001).
 *
 * @phpstan-import-type HeaderSpec from TaskBoardPages
 */
final class TaskBoardTwigExtension extends AbstractExtension implements GlobalsInterface
{
    /** Since 1.26: the UiKit theme bundle key (`nowo_ui_kit.theme.bundles.NowoTaskBoardBundle`). */
    public const THEME_BUNDLE = 'NowoTaskBoardBundle';

    /** Since 2.20.0: the most levels of the subtask tree a page nests (UiKit's tree partial renders them by recursion). */
    public const SUBTASK_TREE_LEVELS = 64;

    /** Since 3.34.0: the task id placeholder of the URL templates a page prints once (the client puts the card's id in). */
    public const TASK_PLACEHOLDER = '__TASK__';

    /** Since 3.34.0 (audit ZRO-v-L2): the task routes the shared card menu prints with {@see self::TASK_PLACEHOLDER}. */
    public const SHARED_MENU_ROUTES = ['task', 'task_duplicate', 'task_move_board'];

    /**
     * @param array<string, array{path?: string, name?: string}> $routes Configured `routes` tree (logical key => path/name)
     * @param array<string, mixed> $channelIcons `history.channel_icons`: channel value => icon id
     */
    public function __construct(
        private readonly array $routes = [],
        private readonly TaskObjectLinkResolver $linkResolver = new TaskObjectLinkResolver(),
        private readonly ?string $filtersCollapse = null,
        private readonly string $filtersFormClass = '',
        private readonly TaskTextRendererInterface $textRenderer = new PlainTaskTextRenderer(),
        // Since 1.23: the provider connection of a board (null when `sync.enabled` is false).
        private readonly ?ConnectionBadgeProvider $connectionBadges = null,
        // Since 1.23: the avatar URLs of the request (null: no pictures).
        private readonly ?TaskMemberAvatars $avatars = null,
        // Since 1.25: remote people of synced tasks (null when `sync.enabled` is false).
        private readonly ?SyncPeopleViewProvider $syncPeople = null,
        // Since 1.25: templates.connection_badge (the board, list and Gantt headers include it).
        private readonly string $connectionBadgeTemplate = '@NowoTaskBoardBundle/manage/_connection_badge.html.twig',
        // Since 1.25.2: sync.badge.connect_link (false = the badge of an unlinked board renders nothing).
        private readonly bool $syncBadgeConnectLink = true,
        // Since 1.27.0 (TB-SYNC-3): typed custom fields of synced tasks (null when `sync.enabled` is false).
        private readonly ?SyncFieldViewProvider $syncFields = null,
        // Since 1.30.0 (spec 211).
        private readonly ?BoardTenantLabelProviderInterface $tenantLabels = null,
        private readonly ?TokenStorageInterface $tokenStorage = null,
        // Since 2.0.0: `import.help_link`.
        private readonly ImportHelpLinkResolver $importHelpLink = new ImportHelpLinkResolver(),
        // Since 2.0.0: the layout of the pages and their headers.
        private readonly TaskBoardPages $pages = new TaskBoardPages(),
        // Since 2.0.0 (TB-3): templates.task_time_before, included before the task's Time section.
        private readonly ?string $taskTimeBefore = null,
        private readonly ?UrlGeneratorInterface $urls = null,
        // Since 2.0.0 (TB-10): templates.page_header, board.toolbar and task_panel.toolbar.
        private readonly bool $pageHeader = true,
        private readonly bool $boardToolbar = true,
        private readonly bool $panelToolbar = true,
        // Since 2.1.0 (spec 214): `task_numbers.enabled` and `calendar.enabled`.
        private readonly bool $taskNumbersEnabled = false,
        private readonly bool $calendarEnabled = false,
        // Since 2.3.0 (spec 217): `move.enabled`, and who may edit a task and its board.
        private readonly bool $moveEnabled = false,
        private readonly ?TaskBoardResourceAccessChecker $resourceAccess = null,
        // Since 2.3.0 (spec 215): set with `recurrence.enabled` only.
        private readonly ?TaskRecurrenceView $recurrence = null,
        // Since 2.3.0 (spec 216): `history.cause_labeler`.
        private readonly ?TaskChangeCauseLabelerInterface $causeLabeler = null,
        // Since 2.5.0 (TB-16): `sync.badge.style` (badge | strip).
        private readonly string $syncBadgeStyle = 'badge',
        // Since 2.10.0 (spec 216): `comments.cause_labeler`.
        private readonly ?TaskCommentCauseLabelerInterface $commentCauseLabeler = null,
        // Since 2.15.0 (database.user_reference): the host user behind a user reference.
        private readonly ?TaskBoardUsers $users = null,
        // Since 2.18.0 (Beacon spec 234): `member_badge_provider`, memoised per request.
        private readonly ?MemberBadges $memberBadges = null,
        // Since 2.23.0 (Beacon spec 242): set with `task_questions.enabled` only.
        private readonly ?TaskQuestionView $questions = null,
        // Since 3.14.0 (Beacon 2026-12-01): `board.fit_viewport`, `board.pan` and `board.column_width_preference`.
        private readonly bool $boardFitViewport = false,
        private readonly bool $boardPan = false,
        private readonly ?TaskBoardColumnWidthPreferenceInterface $columnWidthPreference = null,
        private readonly bool $boardColumnResize = false,
        // Since 3.14.0: `%kernel.secret%`, the key of the opaque person key the browser stores a column width under.
        private readonly string $userKeySecret = '',
        // Since 3.14.0 (TB-VIA-ICON): `history.channel_icons`, channel value => icon id.
        private readonly array $channelIcons = ChannelIcons::DEFAULTS,
        // Since 3.15.0 (Beacon spec 274): `trash.enabled` — Delete board reads Move to trash, and Empty board is offered.
        private readonly bool $trashEnabled = false,
        // Since 3.16.0: `web_ui.tree_fold` (TB-GANTT-FOLD) and `web_ui.drawer_stay` (TB-DRAWER-STAY).
        private readonly bool $treeFold = false,
        private readonly bool $drawerStay = false,
        // Since 3.16.0 (TB-SYNC-CREATOR): `sync.creator.on_cards` / `sync.creator.on_list` (nothing without sync).
        private readonly bool $syncCreatorOnCards = false,
        private readonly bool $syncCreatorOnList = false,
        // Since 3.33.0 (TB-HEADER-FORM): `web_ui.add_task.layout`, `board.add_column_display`, `board.description_lines`
        // and `board.description_placement`.
        private readonly string $addTaskLayout = 'classic',
        private readonly string $boardAddColumnDisplay = 'icon',
        private readonly int $boardDescriptionLines = 3,
        private readonly string $boardDescriptionPlacement = 'header',
        // Since 3.34.0 (TB-BOARD-ALL-TASKS): `board.cards.progressive` / `prefetch` and the resolved `model` / `menu`.
        private readonly bool $boardCardsProgressive = false,
        private readonly string $boardCardsPrefetch = 'visible',
        private readonly string $boardCardsModel = 'entity',
        private readonly string $boardCardsMenu = 'inline',
        // Since 3.34.0 (audit ZRO-v-L2): `board.cards.menu` was `auto` (see {@see self::cardsMenu()}).
        private readonly bool $boardCardsMenuAuto = false,
        // Since 3.34.1: which parents and subtasks the signed-in person may read (none: built by hand, no filter).
        private readonly ?TaskRelationAccess $relations = null,
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): `board.views.list` (progressive, first_batch, batch_size).
        /** @var array{progressive: bool, first_batch: int, batch_size: int} */
        private readonly array $listRows = ['progressive' => false, 'first_batch' => 100, 'batch_size' => 200],
        // Since 3.35.0: the resolved `board.views.pickers` (remote: the pages load the combobox runtime of the pickers).
        private readonly string $pickers = 'choices',
    ) {
    }

    /**
     * Since 2.23.0 (Beacon spec 242): the *Questions* section of a task for the signed-in viewer, or null with
     * `task_questions.enabled: false` or without a viewer (nothing rendered).
     *
     * @param array<string, string> $routeExtra
     *
     * @return array<string, mixed>|null
     */
    public function questions(Task $task, array $routeExtra = []): ?array
    {
        return $this->questions?->section($task, $routeExtra);
    }

    /**
     * Since 2.23.0 (Beacon spec 242): open questions per task id of a page (one query; empty with the feature off).
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, int>
     */
    public function openQuestions(iterable $tasks): array
    {
        return $this->questions?->openCounts($tasks) ?? [];
    }

    /**
     * Since 2.23.0 (Beacon spec 242): the viewer's open questions (`to_answer` or `asked`), at most `$limit`, for a host
     * dashboard; empty with the feature off.
     *
     * @return list<TaskQuestion>
     */
    public function myQuestions(int $limit = 5, string $tab = TaskQuestionView::TAB_TO_ANSWER): array
    {
        return $this->questions?->mine($tab, $limit) ?? [];
    }

    /**
     * Since 2.32.0 (Beacon request): how many open questions the viewer has to answer ({@see TaskQuestionView::countToAnswer()},
     * a constant number of queries), for a menu badge; 0 with the feature off.
     */
    public function myQuestionsCount(): int
    {
        return $this->questions?->countToAnswer() ?? 0;
    }

    /**
     * Since 2.18.0 (Beacon spec 234): the host's badges of a member (none without `member_badge_provider`). Values, never
     * HTML: the templates print them escaped.
     *
     * @return list<MemberBadge>
     */
    public function memberBadges(?object $user): array
    {
        return $this->memberBadges?->of($user) ?? [];
    }

    /** Since 2.10.0 (spec 216, FR-014): the host's label of why a comment was written; null without a cause or a labeler. */
    public function commentCause(TaskComment $comment): ?string
    {
        $cause = $comment->getCause();

        return $cause !== null && $this->commentCauseLabeler instanceof TaskCommentCauseLabelerInterface ? $this->commentCauseLabeler->label($cause, $comment) : null;
    }

    /** Since 2.3.0 (spec 216, FR-013): the host's label of why a history row happened; null without a cause or a labeler. */
    public function changeCause(TaskChangeHistory $entry): ?string
    {
        $cause = $entry->getCause();

        return $cause !== null && $this->causeLabeler instanceof TaskChangeCauseLabelerInterface ? $this->causeLabeler->label($cause, $entry) : null;
    }

    /**
     * Since 2.3.0 (spec 215): the *Repeat* section of a task, or null with `recurrence.enabled: false` (nothing rendered).
     *
     * @return array{series: TaskRecurrence|null, upcoming: list<DateTimeImmutable>, canEdit: bool, synced: bool}|null
     */
    public function recurrence(Task $task): ?array
    {
        return $this->recurrence?->of($task);
    }

    /** Since 2.3.0 (spec 215): whether the card or row of a task shows the repeat icon. */
    public function repeats(Task|BoardCardView $task): bool
    {
        return $this->recurrence instanceof TaskRecurrenceView && $this->recurrence->repeats($task);
    }

    /**
     * Since 2.3.0 (spec 217, FR-005): whether the task panel offers *Move to another board* and *Duplicate*. False with
     * `move.enabled: false`, without a signed-in user, or when the user may not edit the task and its board, so nothing is
     * rendered.
     */
    public function canCopy(Task $task): bool
    {
        if (!$this->moveEnabled) {
            return false;
        }
        $user = $this->tokenStorage?->getToken()?->getUser();

        return $user instanceof UserInterface && $this->resourceAccess instanceof TaskBoardResourceAccessChecker
            && $this->resourceAccess->canEditTask($user, $task) && $this->resourceAccess->canEditBoard($user, $task->getBoard());
    }

    /**
     * Since 3.11.0 (Beacon 2026-12-01): whether the current person may manage the board — its settings and *Delete board*
     * ({@see TaskBoardResourceAccessChecker::canManageBoard()}, the host's `BoardAccessCheckEvent::ACTION_MANAGE`). The
     * routes check it again.
     */
    public function canManageBoard(TaskBoard $board): bool
    {
        $user = $this->tokenStorage?->getToken()?->getUser();

        return $user instanceof UserInterface && $this->resourceAccess instanceof TaskBoardResourceAccessChecker && $this->resourceAccess->canManageBoard($user, $board);
    }

    /**
     * Since 3.11.0 (Beacon 2026-12-01): the *Edit board* and *Delete board* actions of a board for the current person —
     * none without the manage decision — as `nowo_task_board_header` actions: links to the full pages that open the
     * on-demand dialogs (manage/_board_manage_dialogs.html.twig) instead. `$targetPath`: where a save comes back to
     * (a local path; the board page by default; a deletion always goes to the boards).
     *
     * @return list<array{href: string, label: Label, icon: string, variant?: string, attributes: array<string, bool|float|int|string|null>}>
     */
    public function manageActions(TaskBoard $board, ?string $targetPath = null): array
    {
        if (!$this->urls instanceof UrlGeneratorInterface || !isset($this->routes['board_settings'], $this->routes['board_delete']) || !$this->canManageBoard($board)) {
            return [];
        }
        $query    = ['boardId' => $board->getId()] + ($targetPath !== null && $targetPath !== '' ? ['_target_path' => $targetPath] : []);
        $settings = $this->urls->generate($this->routeName('board_settings'), $query);
        $delete   = $this->urls->generate($this->routeName('board_delete'), $query);

        $actions = [
            ['href' => $settings, 'label' => TaskBoardPages::label('task_board.board_settings.action'), 'icon' => 'pencil', 'attributes' => ThemeExtension::remoteFormOpener(TaskBoardSettingsController::SETTINGS_DIALOG, null, false, $settings) + ['aria-haspopup' => 'dialog', 'data-testid' => 'nowo-task-board-settings']],
            ['href' => $delete, 'label' => TaskBoardPages::label($this->trashEnabled ? 'task_board.board_trash_move.action' : 'task_board.board_delete.action'), 'icon' => 'trash', 'variant' => 'danger', 'attributes' => ThemeExtension::remoteFormOpener(TaskBoardSettingsController::DELETE_DIALOG, null, false, $delete) + ['aria-haspopup' => 'dialog', 'data-testid' => 'nowo-task-board-delete']],
        ];
        if ($this->trashEnabled && isset($this->routes['board_empty'])) {
            // Since 3.15.0 (spec 274): Empty board, in the same dialog shell as Delete board.
            $empty     = $this->urls->generate($this->routeName('board_empty'), $query);
            $actions[] = ['href' => $empty, 'label' => TaskBoardPages::label('task_board.board_empty.action'), 'icon' => 'trash', 'variant' => 'danger', 'attributes' => ThemeExtension::remoteFormOpener(TaskBoardSettingsController::DELETE_DIALOG, null, false, $empty) + ['aria-haspopup' => 'dialog', 'data-testid' => 'nowo-task-board-empty']];
        }

        return $actions;
    }

    /**
     * Since 1.27.0: the typed custom fields of a synced task ([] without sync).
     *
     * @return list<array{name: string, type: string, value: mixed, text: string, choices: list<array{id: string, name: string, color: string|null}>, config: array<string, int|string>}>
     */
    public function syncFields(Task $task): array
    {
        return $this->syncFields?->fieldsOf($task) ?? [];
    }

    /**
     * Since 1.27.0: the provider's details of a synced task ([] without sync or for a local task).
     *
     * @return array<string, mixed>
     */
    public function syncDetails(Task $task): array
    {
        return $this->syncPeople?->detailsOf($task) ?? [];
    }

    /**
     * Since 1.27.0: what the list search finds for the tasks drawn (task id => line; [] without sync). Reads only these
     * tasks: call it once per group of rows.
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, string>
     */
    public function syncSearchTexts(iterable $tasks): array
    {
        return $this->syncFields?->searchTextsOf($tasks) ?? [];
    }

    /**
     * Since 1.27.0: thread and action item of an imported comment (null without sync or for a local comment).
     *
     * @return array{reply: bool, replyTo: SyncPersonView|null, resolved: bool|null, assignee: SyncPersonView|null, remoteEditedAt: DateTimeImmutable|null}|null
     */
    public function syncCommentMeta(TaskComment $comment): ?array
    {
        return $this->syncPeople?->commentMetaOf($comment);
    }

    /** Since 1.25: the remote creator of a synced task (null without sync or for a local task). */
    public function syncCreator(Task $task): ?SyncPersonView
    {
        return $this->syncPeople?->creatorOf($task);
    }

    /**
     * Since 3.16.0 (TB-SYNC-CREATOR): the remote creators of `$tasks` who are no member here, by task id — one query for
     * the page (empty without sync).
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, SyncPersonView>
     */
    public function syncCreators(iterable $tasks): array
    {
        return $this->syncPeople?->externalCreatorsOf($tasks) ?? [];
    }

    /**
     * Since 3.16.0 (TB-SYNC-CREATOR): the Created by tokens of a list row (`user:<id>`, `person:<id>`) as a JSON
     * array (ZHU-L3: an id may hold any character, a space included, so the tokens are never joined by a separator).
     *
     * @param array<string, SyncPersonView> $external
     */
    public function creatorTokens(Task $task, array $external = []): string
    {
        return json_encode(TaskCreatorChoices::tokens($task, $external[$task->getId()] ?? null), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Since 1.25: the remote author of an imported comment (null without sync or for a local comment). */
    public function syncCommentAuthor(TaskComment $comment): ?SyncPersonView
    {
        return $this->syncPeople?->commentAuthorOf($comment);
    }

    /** Since 1.25: a history token (`person:<id>` / `user:<id>`) as a label; the token itself without sync. */
    public function syncToken(?string $token): string
    {
        return $this->syncPeople?->tokenLabel((string) $token) ?? (string) $token;
    }

    /**
     * Since 1.25: people assigned (`assignee`) or watching (`watcher`) in the provider who are not task members.
     *
     * @return list<SyncPersonView>
     */
    public function syncUnmatched(Task $task, string $role = 'assignee'): array
    {
        return $this->syncPeople?->unmatchedOf($task, $role) ?? [];
    }

    /**
     * Since 1.23: the sanitized, memoised picture URL of a task member; null = the initial chip.
     */
    public function memberAvatarUrl(?object $user): ?string
    {
        return $this->avatars?->urlOf($this->user($user));
    }

    /**
     * Since 2.15.0: what a page shows for a user field. With `database.user_reference: id` the host user behind the
     * reference (through `user_directory`), else the reference; anything else as it is.
     */
    public function user(?object $user): ?object
    {
        return $this->users instanceof TaskBoardUsers ? $this->users->resolve($user) : $user;
    }

    /**
     * Since 1.23: what the board header shows about the board's provider connection; null = nothing.
     *
     * @return array<string, mixed>|null
     */
    public function connection(TaskBoard $board): ?array
    {
        return $this->connectionBadges?->forBoard($board);
    }

    /**
     * Since 2.1.0 (spec 214, FR-009): a task's number as it is shown (`#123`); null with `task_numbers.enabled` off or no number yet.
     */
    public function taskNumber(Task|BoardCardView|int|null $task): ?string
    {
        $card   = $task instanceof Task || $task instanceof BoardCardView;
        $number = $card ? $task->getNumber() : $task;
        // Since 2.19.0: the board's numbering prefix (`AIF-12`), else `#12`.
        $prefix = $card ? $task->getBoard()->getNumberPrefix() : null;

        return $this->taskNumbersEnabled && $number !== null ? ($prefix !== null ? $prefix . '-' . $number : '#' . $number) : null;
    }

    /**
     * Since 2.1.0 (spec 214): the calendar's header tab, for the board, list and Gantt pages; none with `calendar.enabled` off.
     *
     * @return list<array<string, mixed>>
     */
    public function calendarTabs(TaskBoard $board, string $label): array
    {
        if (!$this->calendarEnabled || !$this->urls instanceof UrlGeneratorInterface) {
            return [];
        }

        return [['href' => $this->urls->generate($this->routeName('calendar'), ['boardId' => $board->getId()]), 'icon' => 'calendar', 'label' => $label]];
    }

    /**
     * Since 3.25.0 (audit ZPS-L1): the icon of a host {@see MemberBadge}, through `manage/_icon.html.twig`. The name
     * comes from the host's provider, so an icon the set cannot draw (with `ux_icon`, one the host never imported and
     * that on-demand Iconify cannot fetch) drops the icon and keeps the badge instead of failing the whole page.
     */
    public static function badgeIcon(Environment $twig, string $name): string
    {
        try {
            return $twig->render('@NowoTaskBoardBundle/manage/_icon.html.twig', ['name' => $name, 'class' => 'nowo-task-member-badge__icon']);
        } catch (TwigError) {
            return '';
        }
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('nowo_task_board_route', $this->routeName(...)),
            // Since 3.34.0 (audit ZRO-L3).
            new TwigFunction('nowo_task_board_task_path_template', $this->taskPathTemplate(...)),
            new TwigFunction('nowo_task_board_task_path_template_refused', $this->taskPathTemplateRefused(...)),
            new TwigFunction('nowo_task_board_link_label', $this->linkResolver->label(...)),
            new TwigFunction('nowo_task_board_link_url', $this->linkResolver->url(...)),
            new TwigFunction('nowo_task_board_link_badge', $this->linkBadge(...)),
            new TwigFunction('nowo_task_board_subtask_progress', $this->subtaskProgress(...)),
            new TwigFunction('nowo_task_board_deviation', TaskDeviation::of(...)),
            new TwigFunction('nowo_task_board_ancestors', $this->readableAncestors(...)),
            new TwigFunction('nowo_task_board_comment_body', $this->renderCommentBody(...), ['is_safe' => ['html']]),
            new TwigFunction('nowo_task_board_text', $this->renderText(...), ['is_safe' => ['html']]),
            new TwigFunction('nowo_task_board_connection', $this->connection(...)),
            new TwigFunction('task_board_sync_creator', $this->syncCreator(...)),
            // Since 3.16.0 (TB-SYNC-CREATOR): the external remote creators of a page's tasks, batched.
            new TwigFunction('task_board_sync_creators', $this->syncCreators(...)),
            new TwigFunction('nowo_task_board_creator_tokens', $this->creatorTokens(...)),
            new TwigFunction('task_board_sync_comment_author', $this->syncCommentAuthor(...)),
            new TwigFunction('task_board_sync_unmatched', $this->syncUnmatched(...)),
            new TwigFunction('task_board_sync_token', $this->syncToken(...)),
            new TwigFunction('task_board_sync_fields', $this->syncFields(...)),
            new TwigFunction('task_board_sync_search_texts', $this->syncSearchTexts(...)),
            new TwigFunction('task_board_sync_comment_meta', $this->syncCommentMeta(...)),
            new TwigFunction('task_board_sync_details', $this->syncDetails(...)),
            new TwigFunction('nowo_task_board_member_avatar_url', $this->memberAvatarUrl(...)),
            // Since 2.15.0 (database.user_reference: id): the host user behind a user reference.
            new TwigFunction('nowo_task_board_user', $this->user(...)),
            // Since 2.0.0: the UiKit page contract.
            new TwigFunction('nowo_task_board_page_layout', $this->pages->layout(...), ['needs_environment' => true]),
            new TwigFunction('nowo_task_board_header', $this->pageHeader(...), ['needs_context' => true]),
            new TwigFunction('nowo_task_board_subtask_nodes', $this->subtaskNodes(...)),
            new TwigFunction('nowo_task_board_list_table', $this->listTable(...)),
            // Since 1.30.0 (spec 211).
            new TwigFunction('nowo_task_board_description', $this->boardDescription(...), ['is_safe' => ['html']]),
            new TwigFunction('nowo_task_board_label', self::boardLabel(...)),
            new TwigFunction('nowo_task_board_tenant_labels', $this->tenantLabelsOf(...)),
            // Since 2.0.0: `import.help_link`, resolved per render.
            new TwigFunction('nowo_task_board_configured_help_link', $this->importHelpLink->resolve(...)),
            // Since 2.1.0 (spec 214).
            new TwigFunction('nowo_task_board_number', $this->taskNumber(...)),
            new TwigFunction('nowo_task_board_numbers_enabled', fn (): bool => $this->taskNumbersEnabled),
            new TwigFunction('nowo_task_board_calendar_enabled', fn (): bool => $this->calendarEnabled),
            new TwigFunction('nowo_task_board_calendar_tabs', $this->calendarTabs(...)),
            new TwigFunction('nowo_task_board_can_copy', $this->canCopy(...)),
            // Since 3.11.0: the board settings and Delete board actions.
            new TwigFunction('nowo_task_board_can_manage_board', $this->canManageBoard(...)),
            // Since 3.14.0 (TB-WIDTH).
            new TwigFunction('nowo_task_board_column_width', $this->columnWidth(...)),
            // Since 3.16.0 (TB-GANTT-FOLD): the opaque person key of the fold state, and the levels of a task list.
            new TwigFunction('nowo_task_board_user_key', $this->userKey(...)),
            new TwigFunction('nowo_task_board_tree_depth', self::treeDepth(...)),
            new TwigFunction('nowo_task_board_channel_icon', $this->channelIcon(...)),
            new TwigFunction('nowo_task_board_manage_actions', $this->manageActions(...)),
            new TwigFunction('nowo_task_board_recurrence', $this->recurrence(...)),
            new TwigFunction('nowo_task_board_repeats', $this->repeats(...)),
            new TwigFunction('nowo_task_board_change_cause', $this->changeCause(...)),
            new TwigFunction('nowo_task_board_comment_cause', $this->commentCause(...)),
            // Since 2.9.0 (audit JI-L3): a Tabler name as the icon set spells it (Bootstrap Icons names differ).
            new TwigFunction('nowo_task_board_icon_name', IconNames::forSet(...)),
            new TwigFunction('nowo_task_board_column_icon_name', IconNames::columnIcon(...)),
            // Since 2.9.1 (audit JM-I7): whether an update would keep the column's stored icon (false: it is dropped).
            new TwigFunction('nowo_task_board_column_icon_storable', static fn (string $icon): bool => ColumnIcon::normalize($icon) !== null),
            // Since 2.18.0 (Beacon spec 234): the host's member badges (values; printed escaped).
            new TwigFunction('nowo_task_board_member_badges', $this->memberBadges(...)),
            new TwigFunction('nowo_task_board_badge_icon', self::badgeIcon(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            // Since 2.23.0 (Beacon spec 242): questions on tasks (nothing with task_questions.enabled: false).
            new TwigFunction('nowo_task_board_questions_enabled', fn (): bool => $this->questions instanceof TaskQuestionView),
            new TwigFunction('nowo_task_board_questions', $this->questions(...)),
            new TwigFunction('nowo_task_board_open_questions', $this->openQuestions(...)),
            new TwigFunction('nowo_task_board_my_questions', $this->myQuestions(...)),
            new TwigFunction('nowo_task_board_my_questions_count', $this->myQuestionsCount(...)),
        ];
    }

    /**
     * Since 2.0.0: the page header of a page (Twig `nowo_task_board_header`), see {@see TaskBoardPages::header()}.
     *
     * @param array<string, mixed> $context
     * @param HeaderSpec $spec
     */
    public function pageHeader(array $context, array $spec): PageHeader
    {
        $iconSet = $context['nowo_ui_kit_icon_set'] ?? null;

        return TaskBoardPages::header($spec, is_string($iconSet) ? $iconSet : 'tabler-icons');
    }

    /**
     * Since 2.0.0: subtasks as the nodes of UiKit's `tree` partial, every group expanded. `taskTree` avoids a query per node.
     *
     * Since 2.20.0 (DoS bound): built without recursion, each task once (a loop in the data is not followed twice), and
     * nested at most {@see self::SUBTASK_TREE_LEVELS} levels deep (UiKit's partial renders levels by recursion): a deeper
     * subtask still counts in its ancestors' done / total and opens from its parent's page.
     *
     * Since 3.34.1: without `taskTree` (the page passes the tree of the tasks the person may read) a subtask they may not
     * read is left out with its branch.
     *
     * @param iterable<Task> $tasks
     *
     * @return list<array<string, mixed>>
     */
    public function subtaskNodes(iterable $tasks, ?TaskTree $taskTree = null, bool $panel = false, string $panelTargetPath = ''): array
    {
        // 1. Depth-first, in order: every task once, with its depth and its children's entries.
        /** @var list<Task> $order */
        $order    = [];
        $depths   = [];
        $children = [];
        $roots    = [];
        $seen     = [];
        $stack    = [];
        $visible  = $taskTree instanceof TaskTree ? static fn (Task $task): bool => true : $this->reader([]);
        foreach (array_reverse(is_array($tasks) ? array_values($tasks) : iterator_to_array($tasks, false)) as $task) {
            $stack[] = [$task, 0, null];
        }
        while ($stack !== []) {
            [$task, $depth, $parentIndex] = array_pop($stack);
            // Since 3.15.0 (spec 274): a subtask in the trash is not shown (nor counted).
            if (isset($seen[spl_object_id($task)]) || $task->isTrashed() || !$visible($task)) {
                continue;
            }
            $seen[spl_object_id($task)] = true;
            $index                      = count($order);
            $order[]                    = $task;
            $depths[$index]             = $depth;
            $children[$index]           = [];
            if ($parentIndex === null) {
                $roots[] = $index;
            } else {
                $children[$parentIndex][] = $index;
            }
            $subtasks = $taskTree instanceof TaskTree ? $taskTree->childrenOf($task) : $task->getSubtasks()->toArray();
            foreach (array_reverse($subtasks) as $child) {
                $stack[] = [$child, $depth + 1, $index];
            }
        }

        // 2. Bottom-up (a child's entry comes after its parent's): the done / total of each subtree, then the nodes.
        $done  = [];
        $total = [];
        $nodes = [];
        for ($index = count($order) - 1; $index >= 0; --$index) {
            $task          = $order[$index];
            $done[$index]  = 0;
            $total[$index] = 0;
            foreach ($children[$index] as $child) {
                $total[$index] += 1 + $total[$child];
                $done[$index] += ($order[$child]->isCompleted() ? 1 : 0) + $done[$child];
            }
            $link = ['class' => 'nowo-task-subtree__title', 'data-title' => $task->getTitle(), 'data-nowo-task-title' => $task->getTitle()];
            if ($panel && $this->urls instanceof UrlGeneratorInterface) {
                $link['data-task-panel-url'] = $this->urls->generate($this->routeName('task_panel'), ['taskId' => $task->getId(), '_target_path' => $panelTargetPath]);
            }
            $nodes[$index] = [
                'id'        => $task->getId(),
                'label'     => $task->getTitle(),
                'href'      => $this->urls?->generate($this->routeName('task'), ['taskId' => $task->getId()]) ?? '#',
                'expanded'  => true,
                'children'  => $depths[$index] + 1 < self::SUBTASK_TREE_LEVELS ? array_map(static fn (int $child): array => $nodes[$child], $children[$index]) : [],
                'link_attr' => $link,
                'item_attr' => [
                    'class'        => 'nowo-task-subtree__item' . ($task->isCompleted() ? ' is-done' : ''),
                    'data-task-id' => $task->getId(),
                ] + ($task->getColumn() !== null ? ['data-nowo-task-column' => $task->getColumn()->getName()] : []),
                'task'     => $task,
                'progress' => new SubtaskProgress($done[$index], $total[$index]),
            ];
        }

        return array_map(static fn (int $root): array => $nodes[$root], $roots);
    }

    /**
     * Since 2.0.0 (K3): the table of one group of the list view. The row attributes carry what the client filters, sort and
     * totals read; the cells come from `_list_row_cells.html.twig`.
     *
     * @param iterable<Task> $tasks
     * @param list<TaskCustomField> $customFields since 2.19.0 (FR-028): a column per field, after the tags
     * @param bool $actions since 2.22.0: a last column for the row's menu (the template prints it)
     * @param array<string, int> $openQuestions since 2.23.0 (Beacon spec 242): open questions per task id (`data-waiting`)
     * @param array<string, int> $loggedMinutes since 3.35.0 (TB-VIEWS-ALL-TASKS): logged minutes per task id, summed by
     *                                          the page in one query (a task not in it walks its time entries)
     */
    public function listTable(iterable $tasks, ?string $panelTargetPath = null, array $customFields = [], bool $actions = false, array $openQuestions = [], array $loggedMinutes = []): Table
    {
        $tasks  = is_array($tasks) ? $tasks : iterator_to_array($tasks, false);
        $search = $this->syncSearchTexts($tasks);
        $label  = static fn (string $key): Label => TaskBoardPages::label($key);
        $time   = 'nowo-task-list__time-col nowo-task-list__num';
        // Since 3.16.0 (TB-SYNC-CREATOR): the Created by column and the row tokens its filter reads (memoised: no query
        // when the page already read them).
        $creatorOnList = $this->syncCreatorOnList && $this->syncPeople instanceof SyncPeopleViewProvider;
        $external      = $creatorOnList ? $this->syncCreators($tasks) : [];

        return new Table(
            [
                // Since 2.1.0 (spec 214, FR-009).
                ...($this->taskNumbersEnabled ? [new Column('number', $label('task_board.number.label'), class: 'nowo-task-list__num')] : []),
                // Since 3.35.0 (TB-LIST-TITLE-WIDTH): the class of each column, on its cells too (_list_row_cells.html.twig).
                new Column('title', $label('task_board.form.task.title'), class: 'nowo-task-list__title-col'),
                new Column('people', $label('task_board.task.people'), class: 'nowo-task-list__people-col'),
                new Column('due', $label('task_board.form.task.due'), class: 'nowo-task-list__due-col'),
                new Column('priority', $label('task_board.form.task.priority'), class: 'nowo-task-list__priority-col'),
                new Column('tags', $label('task_board.form.task.tags'), class: 'nowo-task-list__tags-col'),
                ...($creatorOnList ? [new Column('created_by', $label('task_board.list.created_by'), class: 'nowo-task-list__creator-col')] : []),
                ...array_map(static fn (TaskCustomField $field): Column => new Column('cf_' . $field->getId(), $field->getName()), $customFields),
                new Column('estimate', $label('task_board.time.estimate'), class: $time),
                new Column('spent', $label('task_board.time.spent'), class: $time),
                new Column('deviation', $label('task_board.time.deviation'), class: $time),
                ...($actions ? [new Column('actions', $label('task_board.menu.column'), class: 'nowo-task-list__actions')] : []),
            ],
            $tasks,
            responsive: 'scroll',
            bundle: TaskBoardPages::BUNDLE,
            rowAttributes: function (Task $task) use ($search, $panelTargetPath, $actions, $openQuestions, $creatorOnList, $external, $loggedMinutes): array {
                $deviation = TaskDeviation::of($task, $loggedMinutes[$task->getId()] ?? null);
                $column    = $task->getColumn()?->getName() ?? '';

                return [
                    'class'                                   => 'nowo-task-list__row' . ($task->isCompleted() ? ' is-done' : ''),
                    'data-nowo-task-board-list-filter-target' => 'row',
                    'data-title'                              => $task->getTitle(),
                    'data-nowo-task-title'                    => $task->getTitle(),
                    'data-nowo-task-column'                   => $column !== '' ? $column : null,
                    // Since 2.1.0 (spec 214, FR-013): the number too.
                    'data-search-extra'   => trim(($search[$task->getId()] ?? '') . ' ' . $this->taskNumber($task)),
                    'data-priority'       => $task->getPriority()->value,
                    'data-column'         => $column,
                    'data-column-name'    => $column,
                    'data-due'            => $task->getDueAt()?->format('Y-m-d') ?? '',
                    'data-task-id'        => $task->getId(),
                    'data-estimate'       => $deviation->hasEstimate() ? $deviation->estimatedMinutes : '',
                    'data-spent'          => $deviation->spentMinutes,
                    'data-over'           => $deviation->isOver() ? '1' : '0',
                    'data-task-panel-url' => $this->urls?->generate($this->routeName('task_panel'), ['taskId' => $task->getId()] + ($panelTargetPath !== null && $panelTargetPath !== '' ? ['_target_path' => $panelTargetPath] : [])),
                ] + ($this->taskNumber($task) !== null ? ['data-number' => $task->getNumber()] : [])
                    // Since 2.22.0: a focusable row, so Shift+F10 / the ContextMenu key opens its menu.
                    + ($actions ? ['tabindex' => '0'] : [])
                    // Since 2.23.0 (Beacon spec 242): the "Waiting for answer" filter reads it.
                    + ($this->questions instanceof TaskQuestionView ? ['data-waiting' => ($openQuestions[$task->getId()] ?? 0) > 0 ? '1' : '0'] : [])
                    // Since 3.16.0 (TB-SYNC-CREATOR): the Created by filter reads it.
                    + ($creatorOnList ? ['data-created-by' => $this->creatorTokens($task, $external)] : [])
                    // Since 3.16.0 (TB-GANTT-FOLD): the parent the fold hides the row under (when it is a row of the list too).
                    + ($this->treeFold ? ['data-nowo-task-board-tree-fold-target' => 'row', 'data-tree-parent' => $task->getParent()?->getId() ?? ''] : []);
            },
        );
    }

    /**
     * Status badge of a host object link (since 1.10); null for other links.
     */
    public function linkBadge(TaskLink $link): ?TaskObjectBadge
    {
        return $this->linkResolver->badge($link);
    }

    /**
     * Done / total of a task's subtasks at any depth (since 1.10).
     */
    public function subtaskProgress(Task $task): SubtaskProgress
    {
        return SubtaskProgress::of($task);
    }

    /**
     * Since 1.15: the parents of a task from the top-level one down to its direct parent (at most 50 levels, so corrupted
     * cyclic data cannot loop).
     *
     * @return list<Task>
     */
    public static function ancestors(Task $task): array
    {
        $ancestors = [];
        $parent    = $task->getParent();
        while ($parent instanceof Task && count($ancestors) < 50) {
            array_unshift($ancestors, $parent);
            $parent = $parent->getParent();
        }

        return $ancestors;
    }

    /**
     * Since 3.34.1: Twig `nowo_task_board_ancestors`, {@see self::ancestors()} as the signed-in person may read them (none
     * without one).
     *
     * @return list<Task>
     */
    public function readableAncestors(Task $task): array
    {
        $ancestors = self::ancestors($task);

        return $ancestors === [] ? [] : array_values(array_filter($ancestors, $this->reader($ancestors)));
    }

    /**
     * @param iterable<Task> $tasks
     *
     * @return Closure(Task): bool every task for an extension built by hand, without {@see TaskRelationAccess}
     */
    private function reader(iterable $tasks): Closure
    {
        if (!$this->relations instanceof TaskRelationAccess) {
            return static fn (Task $task): bool => true;
        }
        $user = $this->tokenStorage?->getToken()?->getUser();

        return $user instanceof UserInterface ? $this->relations->reader($user, $tasks) : static fn (Task $task): bool => false;
    }

    /**
     * Since 1.16: a comment's text as HTML — escaped, line breaks kept, its stored mentions ("@Name") as chips
     * (`nowo-task-mention`, `nowo-task-mention--me` for the viewer). No other markup: the body is plain text.
     */
    public static function commentBody(TaskComment $comment, ?string $viewerId = null, TaskTextRendererInterface $renderer = new PlainTaskTextRenderer()): string
    {
        // Since 1.19 the body goes through the text renderer (plain by default, Markdown in a host): the mentions are
        // swapped for private-use placeholders first, so the renderer never sees (or breaks) them, then become chips.
        $text     = $comment->getBody();
        $mentions = $comment->getMentions();
        usort($mentions, static fn (array $a, array $b): int => mb_strlen($b['label']) <=> mb_strlen($a['label']));
        $chips = [];
        foreach ($mentions as $index => $mention) {
            $placeholder         = "\u{E000}" . $index . "\u{E001}";
            $text                = str_replace('@' . $mention['label'], $placeholder, $text);
            $chips[$placeholder] = sprintf(
                '<span class="nowo-task-mention%s" data-user-id="%s">%s</span>',
                $mention['id'] === $viewerId ? ' nowo-task-mention--me' : '',
                htmlspecialchars($mention['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars('@' . $mention['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        // Since 2.22.0: UiKit's context-menu attributes never come from user HTML (the chips are the bundle's own).
        return strtr(ReservedAttributeStripper::strip($renderer->render($text)), $chips);
    }

    /**
     * Since 1.19: a comment body through the configured text renderer (Twig nowo_task_board_comment_body).
     */
    public function renderCommentBody(TaskComment $comment, ?string $viewerId = null): string
    {
        return self::commentBody($comment, $viewerId, $this->textRenderer);
    }

    /**
     * Since 1.30.0 (spec 211): a board's description as HTML, by its format. Markdown goes through the host's text renderer,
     * which must escape what the user typed; plain text is escaped here. Since 3.35.0 `$lineBreaks` puts a `<br>` at each
     * line break of a plain text (Markdown is not touched); without it the text keeps its newline characters, as before.
     */
    public function boardDescription(TaskBoard $board, bool $lineBreaks = false): string
    {
        $text = (string) $board->getDescription();

        // Since 2.22.0: without UiKit's context-menu attributes (ReservedAttributeStripper).
        if ($board->getDescriptionFormat() === TaskBoard::FORMAT_MARKDOWN) {
            return ReservedAttributeStripper::strip($this->textRenderer->render($text));
        }
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $lineBreaks ? nl2br($escaped, false) : $escaped;
    }

    /** Since 1.30.0 (spec 211): "🚀 Roadmap" as text, for a host's breadcrumbs and search. Escape it as any text. */
    public static function boardLabel(TaskBoard $board): string
    {
        return ($board->getIcon() !== null ? $board->getIcon() . ' ' : '') . $board->getName();
    }

    /**
     * Since 1.30.0 (spec 211): the tenants of a list of boards, one provider call. Empty without `board.tenant_label_provider`.
     *
     * @param iterable<TaskBoard> $boards
     *
     * @return array<string, TaskBoardTenant>
     */
    public function tenantLabelsOf(iterable $boards): array
    {
        $user = $this->tokenStorage?->getToken()?->getUser();
        if (!$this->tenantLabels instanceof BoardTenantLabelProviderInterface || !$user instanceof UserInterface) {
            return [];
        }
        $keys = [];
        foreach ($boards as $board) {
            if ($board->getTenantKey() !== null) {
                $keys[$board->getTenantKey()] = true;
            }
        }

        return $keys === [] ? [] : $this->tenantLabels->labelsFor($user, array_map(strval(...), array_keys($keys)));
    }

    /**
     * Since 3.14.0 (Beacon 2026-12-01, TB-WIDTH): what the board prints about its columns' width for the current person:
     * `css`, the CSS length of the board's own setting to print as `--nowo-task-column-width` (null: the stylesheet default),
     * `user`, the width in pixels the host's preference port stored for this person (null: none; the browser applies it
     * over the board's), `host` whether that port is set (then the browser fires an event instead of writing local storage)
     * and `userKey`, an opaque HMAC key of the person for the browser's storage (null without a person). Read per call from
     * the token: no request state (FrankenPHP worker mode).
     *
     * @return array{css: ?string, user: ?int, host: bool, userKey: ?string}
     */
    public function columnWidth(TaskBoard $board): array
    {
        $user    = $this->tokenStorage?->getToken()?->getUser();
        $userKey = $this->userKey();
        $userPx  = null;
        if ($user instanceof UserInterface) {
            $stored = $this->columnWidthPreference?->columnWidth($user, $board->getId());
            $userPx = $stored !== null && BoardColumnWidth::inRange($stored) ? $stored : null;
        }

        return ['css' => BoardColumnWidth::css($board->getColumnWidth()), 'user' => $userPx, 'host' => $this->columnWidthPreference instanceof TaskBoardColumnWidthPreferenceInterface, 'userKey' => $userKey];
    }

    /**
     * Since 3.16.0: the opaque HMAC key of the signed-in person (16 hex characters) the browser stores per-person state
     * under (the column width since 3.14.0, the folded tasks since 3.16.0); null without a person. Read per call from the
     * token: no request state (FrankenPHP worker mode).
     */
    public function userKey(): ?string
    {
        $user = $this->tokenStorage?->getToken()?->getUser();

        return $user instanceof UserInterface ? substr(hash_hmac('sha256', $user->getUserIdentifier(), $this->userKeySecret), 0, 16) : null;
    }

    /**
     * Since 3.16.0 (TB-GANTT-FOLD): the deepest level of `$tasks` counted among themselves (0: no task has its parent in
     * the list), so the list's Fold to level offers the levels there are. At most 50 parents up (corrupted cyclic data
     * cannot loop).
     *
     * @param iterable<Task> $tasks
     */
    public static function treeDepth(iterable $tasks): int
    {
        $ids = [];
        foreach ($tasks as $task) {
            $ids[$task->getId()] = $task;
        }
        $deepest = 0;
        foreach ($ids as $task) {
            $depth  = 0;
            $parent = $task->getParent();
            while ($parent instanceof Task && isset($ids[$parent->getId()]) && $depth < 50) {
                ++$depth;
                $parent = $parent->getParent();
            }
            $deepest = max($deepest, $depth);
        }

        return $deepest;
    }

    /**
     * Since 3.14.0 (TB-VIA-ICON): the icon of a write channel (`history.channel_icons`): `id` is "<set>:<name>" (a bare name
     * is a Tabler one) and `known` false when the map has no icon for the channel, so the generic one is used and the
     * translated text stays visible.
     *
     * @return array{id: string, known: bool}
     */
    public function channelIcon(WriteChannel $channel): array
    {
        $icon = $this->channelIcons[$channel->value] ?? null;
        if (!is_string($icon) || preg_match(ChannelIcons::ICON_PATTERN, $icon) !== 1) {
            return ['id' => ChannelIcons::GENERIC, 'known' => false];
        }

        return ['id' => str_contains($icon, ':') ? $icon : 'tabler:' . $icon, 'known' => true];
    }

    /**
     * Since 1.19: user text (a plain-text description) through the configured text renderer (Twig nowo_task_board_text).
     */
    public function renderText(?string $text): string
    {
        // Since 2.22.0: without UiKit's context-menu attributes (ReservedAttributeStripper).
        return $text === null || trim($text) === '' ? '' : ReservedAttributeStripper::strip($this->textRenderer->render($text));
    }

    /**
     * Maps a logical route key (e.g. "board", "task_move") to the route name configured under
     * `nowo_task_board.routes.<key>.name`, so templates keep working when hosts rename routes.
     */
    public function routeName(string $key): string
    {
        $name = $this->routes[$key]['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : 'nowo_task_board_' . $key;
    }

    /**
     * Since 3.34.0 (audit ZRO-L3): the path of a task route with {@see self::TASK_PLACEHOLDER} as its `taskId` (the board's
     * one move URL, `data-nowo-task-board-move-url-template`), or null when the route's `taskId` requirement refuses the
     * placeholder: the cards then carry their own `data-move-url`. Stateless (asked once per page by the templates).
     */
    public function taskPathTemplate(string $key): ?string
    {
        try {
            $path = $this->urls?->generate($this->routeName($key), ['taskId' => self::TASK_PLACEHOLDER]);
        } catch (InvalidParameterException) {
            return null;
        }

        // Audit ZRO-v-L2: with `strict_requirements: false` the generator answers '' for a refused parameter.
        return $path === '' ? null : $path;
    }

    /**
     * Since 3.34.0 (audit ZRO-v-L2): the `board.cards.menu` the pages use. `auto` resolved to `shared` (no card template
     * override) still becomes `inline` when one of the routes the shared menu builds with `__TASK__` (task, task_duplicate,
     * task_move_board) refuses the placeholder; an explicit `shared` is kept. A route the host did not load (the copy
     * routes off) refuses nothing.
     */
    public function cardsMenu(): string
    {
        if ($this->boardCardsMenu !== 'shared' || !$this->boardCardsMenuAuto) {
            return $this->boardCardsMenu;
        }
        foreach (self::SHARED_MENU_ROUTES as $key) {
            try {
                if ($this->taskPathTemplateRefused($key)) {
                    return 'inline';
                }
            } catch (RouteNotFoundException) {
                continue;
            }
        }

        return 'shared';
    }

    /** Since 3.34.0 (audit ZRO-L3): whether a task route refuses the placeholder as its `taskId`. */
    public function taskPathTemplateRefused(string $key): bool
    {
        return $this->urls instanceof UrlGeneratorInterface && $this->taskPathTemplate($key) === null;
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('nowo_task_board_safe_url', self::safeUrl(...)),
            new TwigFilter('nowo_task_board_safe_color', self::safeColor(...)),
            new TwigFilter('nowo_task_board_tag_list', self::tagList(...)),
            // Since 1.15: minutes as "45 min", "2 h", "1 h 30 min" (signed: "+20 min", "−1 h").
            new TwigFilter('nowo_task_board_duration', TaskDeviation::formatMinutes(...)),
        ];
    }

    /**
     * Render-time guard for link hrefs: only absolute http(s) URLs pass, anything else becomes "#".
     */
    public static function safeUrl(mixed $url): string
    {
        if (!is_string($url)) {
            return '#';
        }

        $url    = trim($url);
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true) ? $url : '#';
    }

    /**
     * Render-time guard for colours interpolated into style="…": hex colours only, otherwise null.
     */
    public static function safeColor(mixed $color): ?string
    {
        if (!is_string($color) || preg_match('/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/D', $color) !== 1) {
            return null;
        }

        return $color;
    }

    /**
     * Decodes a tags change-history value (JSON list written by TaskChangeRecorder) into a list of
     * strings; null, invalid JSON or non-list payloads yield an empty list.
     *
     * @return list<string>
     */
    public static function tagList(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            return [];
        }

        $tags = [];
        foreach ($decoded as $tag) {
            if (is_string($tag) && $tag !== '') {
                $tags[] = $tag;
            }
        }

        return $tags;
    }

    public function getGlobals(): array
    {
        return [
            // Since 1.17: the host's filter fold partial and filter card classes for the list view.
            'nowo_task_board_filters_collapse'   => $this->filtersCollapse,
            'nowo_task_board_filters_form_class' => $this->filtersFormClass,
            // Since 1.25: the configured connection badge partial (templates.connection_badge).
            'nowo_task_board_connection_badge_template' => $this->connectionBadgeTemplate,
            // Since 1.25.2: sync.badge.connect_link.
            'nowo_task_board_sync_badge_connect_link' => $this->syncBadgeConnectLink,
            // Since 2.5.0 (TB-16): sync.badge.style.
            'nowo_task_board_sync_badge_style' => $this->syncBadgeStyle,
            // Since 2.0.0 (TB-3): templates.task_time_before.
            'nowo_task_board_task_time_before' => $this->taskTimeBefore,
            // Since 2.0.0 (TB-10): the switches of the chrome a host draws itself.
            // Since 3.16.0: tree_fold, drawer_stay and the remote creator on cards / list rows (only with sync).
            'nowo_task_board_ui' => [
                'page_header'           => $this->pageHeader,
                'board_toolbar'         => $this->boardToolbar,
                'panel_toolbar'         => $this->panelToolbar,
                'board_fit_viewport'    => $this->boardFitViewport,
                'board_pan'             => $this->boardPan,
                'board_column_resize'   => $this->boardColumnResize,
                'tree_fold'             => $this->treeFold,
                'drawer_stay'           => $this->drawerStay,
                'sync_creator_on_cards' => $this->syncCreatorOnCards && $this->syncPeople instanceof SyncPeopleViewProvider,
                'sync_creator_on_list'  => $this->syncCreatorOnList && $this->syncPeople instanceof SyncPeopleViewProvider,
                // Since 3.33.0 (TB-HEADER-FORM).
                'add_task_layout'             => $this->addTaskLayout,
                'board_add_column_display'    => $this->boardAddColumnDisplay,
                'board_description_lines'     => $this->boardDescriptionLines,
                'board_description_placement' => $this->boardDescriptionPlacement,
                // Since 3.34.0 (TB-BOARD-ALL-TASKS).
                'board_cards' => ['progressive' => $this->boardCardsProgressive, 'prefetch' => $this->boardCardsPrefetch, 'model' => $this->boardCardsModel, 'menu' => $this->cardsMenu()],
                // Since 3.35.0 (TB-VIEWS-ALL-TASKS).
                'list_rows'      => $this->listRows,
                'remote_pickers' => $this->pickers === 'remote',
            ],
            // Since 3.15.0 (spec 274): `trash.enabled`.
            'nowo_task_board_trash_enabled' => $this->trashEnabled,
        ];
    }
}
