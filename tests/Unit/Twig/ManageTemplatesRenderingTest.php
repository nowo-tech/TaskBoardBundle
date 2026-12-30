<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use DateTimeImmutable;
use DOMElement;
use Nowo\FormKitBundle\Form\Constraint\ConstraintDefinitionFactory;
use Nowo\FormKitBundle\Form\Extension\SwitchExtension;
use Nowo\FormKitBundle\Form\FormOptionsMerger;
use Nowo\TaskBoardBundle\Board\BoardScope;
use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use Nowo\TaskBoardBundle\Dto\BoardColumnFormData;
use Nowo\TaskBoardBundle\Dto\ColumnSetApplyFormData;
use Nowo\TaskBoardBundle\Dto\ColumnSetFormData;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Dto\TaskCommentFormData;
use Nowo\TaskBoardBundle\Dto\TaskDependencyFormData;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Dto\TaskImportFormData;
use Nowo\TaskBoardBundle\Dto\TaskTimeEntryFormData;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\ColumnSet;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Enum\GanttScale;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Enum\WeekStart;
use Nowo\TaskBoardBundle\Form\BoardColumnFormType;
use Nowo\TaskBoardBundle\Form\ColumnSetApplyFormType;
use Nowo\TaskBoardBundle\Form\ColumnSetFormType;
use Nowo\TaskBoardBundle\Form\CsrfActionType;
use Nowo\TaskBoardBundle\Form\TaskBoardFormType;
use Nowo\TaskBoardBundle\Form\TaskCommentFormType;
use Nowo\TaskBoardBundle\Form\TaskDependencyFormType;
use Nowo\TaskBoardBundle\Form\TaskFormType;
use Nowo\TaskBoardBundle\Form\TaskImportFormType;
use Nowo\TaskBoardBundle\Form\TaskLinkFormType;
use Nowo\TaskBoardBundle\Form\TaskListFilterType;
use Nowo\TaskBoardBundle\Form\TaskPriorityFormType;
use Nowo\TaskBoardBundle\Form\TaskTimeEntryFormType;
use Nowo\TaskBoardBundle\Import\TaskImportSource;
use Nowo\TaskBoardBundle\Link\TaskObjectBadge;
use Nowo\TaskBoardBundle\Link\TaskObjectLinkResolver;
use Nowo\TaskBoardBundle\Link\TaskObjectLinkResolverInterface;
use Nowo\TaskBoardBundle\Member\MemberBadge;
use Nowo\TaskBoardBundle\Menu\TaskMenu;
use Nowo\TaskBoardBundle\Menu\TaskMenuContext;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Nowo\TaskBoardBundle\Service\TaskChangeRecorder;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Nowo\TaskBoardBundle\Service\TaskManager;
use Nowo\TaskBoardBundle\Support\TaskDeviation;
use Nowo\TaskBoardBundle\Support\TaskNavigator;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Nowo\TaskBoardBundle\Twig\TaskHostSectionsTwigExtension;
use Nowo\TaskBoardBundle\Twig\TaskMemberPrivacyTwigExtension;
use Nowo\TaskBoardBundle\Twig\TaskMenuTwigExtension;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\UiKitBundle\HeaderSlot\HeaderActionsRegistry;
use Nowo\UiKitBundle\Theme\Theme;
use Nowo\UiKitBundle\Twig\HeaderSlotExtension;
use Nowo\UiKitBundle\Twig\ThemeExtension;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\EmptyState;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\ListPage;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\ShowPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFunction;

use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function max;
use function sort;
use function str_contains;

/**
 * Renders every full manage page with real entities and strict_variables (as in the dev
 * environment), so a template reading a property the entities do not expose fails here
 * instead of as an HTTP 500 in the host application.
 */
final class ManageTemplatesRenderingTest extends TestCase
{
    use SignedInTaskRelations;

    private const VIEWS = __DIR__ . '/../../../src/Resources/views';

    private const VENDOR = __DIR__ . '/../../../vendor';

    private TestUser $user;

    private TaskBoard $board;

    private BoardColumn $todo;

    private Task $task;

    protected function setUp(): void
    {
        $this->user  = new TestUser('1', 'owner@example.com');
        $this->board = new TaskBoard('Roadmap', 'roadmap', $this->user, 'Quarterly roadmap');
        $this->todo  = new BoardColumn($this->board, 'Todo', 0);
        $done        = new BoardColumn($this->board, 'Done', 1);
        $this->board->addColumn($this->todo)->addColumn($done);

        $this->task = new Task(
            $this->board,
            'Ship it',
            $this->user,
            column: $this->todo,
            description: 'Release notes',
            priority: TaskPriority::High,
            estimatedMinutes: 90,
            dueAt: new DateTimeImmutable('2026-12-01'),
            tags: ['api', 'ui'],
        );
        $this->board->getTasks()->add($this->task);
    }

    public function testTaskDetailPageRendersWithLoggedTime(): void
    {
        $task = $this->task;
        // 150 s from TimeTrack timers + 25 min of manual entries = 27 whole minutes.
        $task->addTimeSeconds(150);
        $task->getTimeEntries()->add(new TaskTimeEntry($task, $this->user, 25, new DateTimeImmutable()));

        $subtask = new Task($this->board, 'Write docs', $this->user, column: $this->todo, parent: $task, tags: ['docs']);
        $nested  = new Task($this->board, 'Proofread', $this->user, parent: $subtask);
        $subtask->getSubtasks()->add($nested);
        $task->getSubtasks()->add($subtask);
        $subtask->markCompleted();

        $task->addMember(new TaskMember($task, $this->user, TaskMemberRole::Assignee));
        $task->addLink(new TaskLink($task, TaskLinkType::MergeRequest, 'https://gitlab.example.com/g/p/-/merge_requests/1', 'MR !1', '1'));
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::Priority, 'normal', 'high'));
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::Tags, '["legacy"]', '["api","ui"]'));
        $task->getOutgoingDependencies()->add(new TaskDependency($task, $subtask, TaskDependencyType::Blocks));
        $task->getDocuments()->add(new TaskDocument($task, 'Spec', "Line 1\nLine 2", $this->user));

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', [
            'task'             => $task,
            'taskForm'         => $this->taskForm(TaskFormData::class, false)->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($task),
            'subtaskTotal'     => 1,
            'subtaskDone'      => 1,
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
        ] + $this->taskActionForms($task));

        self::assertStringContainsString('<strong>27 min</strong>', $html);
        // 1.14.1: the detail's widgets drawn without a label are named (axe "label").
        foreach (['dueAt', 'estimatedMinutes', 'tags', 'description'] as $field) {
            self::assertMatchesRegularExpression('/<(input|textarea)[^>]*name="task_form\[' . $field . '\]"[^>]*aria-label="[^"]+"|<(input|textarea)[^>]*aria-label="[^"]+"[^>]*name="task_form\[' . $field . '\]"/', $html, $field);
        }
        // REQ-TWIG-005: CSRF-only actions and the priority modal render from Form views.
        self::assertStringContainsString('id="nowo-task-advance-form"', $html);
        // Since 3.0.0 the People, Priority and Links dialogs load on demand only (the 2.30 inline dialogs are gone).
        self::assertStringContainsString('data-testid="nowo-task-dialog"', $html);
        self::assertStringNotContainsString('data-nowo-task-board-task-priority-modal-target="firstOption"', $html);
        self::assertStringContainsString('Ship it', $html);
        self::assertStringContainsString('Write docs', $html);
        self::assertStringContainsString('Proofread', $html);
        self::assertStringContainsString('MR !1', $html);
        self::assertStringContainsString('Spec', $html);
        self::assertStringContainsString('<span class="nowo-task-activity__old">legacy</span>', $html);
        self::assertStringContainsString('<span>api, ui</span>', $html);
    }

    public function testTaskColourPickerHistoryAndNativeDialogs(): void
    {
        $task = $this->task;
        $task->setColor('#3b82f6');
        $task->addMember(new TaskMember($task, $this->user, TaskMemberRole::Assignee));
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::Color, null, '#3b82f6'));
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::Color, '#3b82f6'));

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', [
            'task'             => $task,
            'taskForm'         => $this->taskForm(TaskFormData::class, false)->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($task),
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
        ] + $this->taskActionForms($task));

        // The colour row: hidden value, "No colour" swatch, palette and the unmapped custom colour input.
        self::assertMatchesRegularExpression('/<input type="hidden" id="task_form_color" name="task_form\[color\]" data-nowo-task-board-picker-target="input" value="#3b82f6"/', $html);
        self::assertStringContainsString('nowo-task-picker__swatch nowo-task-picker__swatch--none', $html);
        self::assertMatchesRegularExpression('/<input type="color" id="task_form_customColor" name="task_form\[customColor\]"[^>]*data-nowo-task-board-picker-target="custom"/', $html);
        self::assertStringContainsString('data-value="#8b5cf6"', $html);
        // The activity shows the colours as swatches, and "No colour" when it was removed.
        self::assertStringContainsString('<span class="nowo-task-activity__swatch" data-nowo-task-vars="{&quot;--nowo-task-swatch&quot;:&quot;#3b82f6&quot;}" aria-hidden="true"></span>#3b82f6', $html);
        self::assertStringContainsString('<span>task_board.form.task.no_color</span>', $html);
        // Since 3.0.0 People, priority and links are never on the page: they load on demand (the 2.30 inline dialogs are
        // gone); the page carries the empty remote dialog only, and no Bootstrap modal markup.
        self::assertStringNotContainsString('data-nowo-task-board-task-members-modal-target="modal"', $html);
        self::assertStringNotContainsString('nowo-task-board-task-priority-modal#select', $html);
        self::assertStringContainsString('data-testid="nowo-task-members-open"', $html);
        self::assertStringNotContainsString('class="modal', $html);
        self::assertStringNotContainsString('modal-backdrop', $html);
        self::assertStringNotContainsString(' style="', $html);
        $this->assertDialogAnatomy($html, 0);
    }

    public function testBoardCardAndGanttBarUseTheTaskColour(): void
    {
        $this->task->setColor('#ef4444');
        $plain = new Task($this->board, 'Plain', $this->user, column: $this->todo, dueAt: new DateTimeImmutable('+1 day'));
        $this->board->getTasks()->add($plain);

        $board = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext(['tasks' => [$this->task, $plain]]));
        self::assertStringContainsString('nowo-task-card nowo-task-card--colored"', $board);
        self::assertStringContainsString('data-nowo-task-vars="{&quot;--nowo-task-card-color&quot;:&quot;#ef4444&quot;}"', $board);
        self::assertSame(1, substr_count($board, 'nowo-task-card--colored'));
        // The add task dialog is the fragment of task_new (since 3.6.0) and offers the colour.
        $dialog = $this->twig()->render('@NowoTaskBoardBundle/manage/_add_task_modal.html.twig', ['board' => $this->board, 'addTaskQuery' => []] + $this->boardContext([]));
        self::assertStringContainsString('name="task_form[customColor]"', $dialog);
        self::assertStringNotContainsString('class="modal', $board);
        self::assertStringNotContainsString(' style="', $board);

        $gantt = $this->twig()->render('@NowoTaskBoardBundle/manage/gantt.html.twig', [
            'board'          => $this->board,
            'dashboardRoute' => null,
            'timeline'       => (new TaskGanttBuilder())->build([$this->task, $plain]),
        ]);
        self::assertSame(1, substr_count($gantt, 'nowo-task-gantt__bar--colored'));
        self::assertStringContainsString('&quot;--nowo-task-bar-color&quot;:&quot;#ef4444&quot;', $gantt);
        self::assertStringNotContainsString(' style="', $gantt);
    }

    public function testTaskDetailRendersTheSubtaskTreeAndHostObjectLinks(): void
    {
        $task = $this->task;
        $a    = new Task($this->board, 'Level 1', $this->user, column: $this->todo, parent: $task);
        $a1   = new Task($this->board, 'Level 2', $this->user, parent: $a);
        $a1x  = new Task($this->board, 'Level 3', $this->user, parent: $a1);
        $a1xy = new Task($this->board, 'Level 4', $this->user, parent: $a1x);
        $a1xy->markCompleted();
        $task->addLink(TaskLink::forHostObject($task, 'issue', '12'));
        $task->addLink(TaskLink::forHostObject($task, 'order', '7', 'Order 7'));
        $tree = TaskTree::fromTasks([$task, $a, $a1, $a1x, $a1xy]);

        $resolver = new class implements TaskObjectLinkResolverInterface {
            public function supports(string $objectType): bool
            {
                return $objectType === 'issue';
            }

            public function label(string $objectType, string $objectId): string
            {
                return 'BEACON-' . $objectId . ' Crash';
            }

            public function url(string $objectType, string $objectId): string
            {
                return '/projects/1/issues/' . $objectId;
            }

            public function badge(string $objectType, string $objectId): TaskObjectBadge
            {
                return new TaskObjectBadge('Resolved', 'success');
            }
        };

        $html = $this->twig(new TaskObjectLinkResolver([$resolver]))->render('@NowoTaskBoardBundle/manage/task.html.twig', [
            'task'             => $task,
            'taskForm'         => $this->taskForm(TaskFormData::class, false)->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($task),
            'subtaskTotal'     => $tree->progress($task)->total,
            'subtaskDone'      => $tree->progress($task)->done,
            'taskTree'         => $tree,
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
        ] + $this->taskActionForms($task));

        foreach (['Level 1', 'Level 2', 'Level 3', 'Level 4'] as $title) {
            self::assertStringContainsString($title, $html);
        }
        self::assertStringContainsString('aria-level="4"', $html);
        // Level 1 counts its 3 descendants, one of them done.
        self::assertStringContainsString('1/3', $html);
        self::assertStringContainsString('<a href="/projects/1/issues/12" class="nowo-task-link__label">BEACON-12 Crash</a>', $html);
        self::assertStringContainsString('nowo-task-link__badge nowo-task-badge--success">Resolved', $html);
        self::assertStringContainsString('<span class="nowo-task-link__label">Order 7</span>', $html);
    }

    /** Since 3.14.0 (Beacon 2026-12-01): the board prints nothing of the new options by default. */
    public function testTheBoardIsPlainByDefault(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext(['tasks' => [$this->task]]));
        self::assertStringContainsString('class="nowo-task-board"', $html);
        self::assertStringNotContainsString('is-viewport-fit', $html);
        self::assertStringNotContainsString('is-pannable', $html);
        self::assertStringNotContainsString('role="region"', $html);
        self::assertStringNotContainsString('data-nowo-task-board-fit-viewport-value', $html);
        self::assertStringNotContainsString('data-nowo-task-board-pan-value', $html);
        self::assertStringNotContainsString('--nowo-task-column-width', $html);
        // Without board.column_resize there is no handle and no storage attribute.
        self::assertStringNotContainsString('role="separator"', $html);
        self::assertStringNotContainsString('resizeHandle', $html);
        self::assertStringNotContainsString('data-nowo-task-board-width', $html);
    }

    /** Since 3.14.0 (ZHD-I1): `board.column_resize` adds the separator handle (hidden until the script runs). */
    public function testTheResizeHandleIsOptIn(): void
    {
        $html = $this->twig(extra: ['boardColumnResize' => true, 'userKeySecret' => 'k'])->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext(['tasks' => [$this->task]]));
        self::assertStringContainsString('role="separator"', $html);
        self::assertStringContainsString('aria-valuemin="224"', $html);
        self::assertStringContainsString('aria-valuemax="480"', $html);
        self::assertStringContainsString('data-nowo-task-board-target="resizeHandle"', $html);
        // No signed-in person in this render: no storage key.
        self::assertStringNotContainsString('data-nowo-task-board-width-key-value', $html);
    }

    /** Since 3.14.0 (TB-FIT, TB-PAN, TB-WIDTH): the options, a scroll region with a name and the board's width. */
    public function testTheBoardFitsPansAndPrintsItsColumnWidth(): void
    {
        $this->board->setColumnWidth('wide');
        $html = $this->twig(extra: ['boardFitViewport' => true, 'boardPan' => true])->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext(['tasks' => [$this->task]]));
        self::assertStringContainsString('class="nowo-task-board is-viewport-fit is-pannable"', $html);
        self::assertStringContainsString('data-nowo-task-board-fit-viewport-value="true"', $html);
        self::assertStringContainsString('data-nowo-task-board-pan-value="true" tabindex="0" role="region" aria-label="task_board.board.scroller_label"', $html);
        self::assertStringContainsString('data-nowo-task-vars="{&quot;--nowo-task-column-width&quot;:&quot;24rem&quot;}"', $html);
        self::assertStringNotContainsString(' style="', $html);
    }

    /** Since 3.14.0 (TB-HUMANS): the mark is the user-check icon, its text stays for screen readers and the tooltip. */
    public function testTheHumansOnlyMarkIsAnIconWithTheTextForScreenReaders(): void
    {
        $this->todo->setHumansOnly(true);
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/_board_column.html.twig', $this->boardContext([]) + ['column' => $this->todo]);
        self::assertMatchesRegularExpression('#data-testid="nowo-task-column-humans-only" title="task_board.board.column_humans_only_help"><span class="nowo-task-icon" aria-hidden="true">.*user-check.*</span><span class="nowo-task-sr-only">task_board.board.column_humans_only</span></span>#s', $html);
    }

    /** Since 3.14.0 (ZHD-L2): without an icon set the mark keeps its visible text. */
    public function testTheHumansOnlyMarkKeepsItsTextWithoutAnIconSet(): void
    {
        $this->todo->setHumansOnly(true);
        $twig = $this->twig();
        $twig->addGlobal('nowo_ui_kit_icon_set', 'none');
        $html = $twig->render('@NowoTaskBoardBundle/manage/_board_column.html.twig', $this->boardContext([]) + ['column' => $this->todo]);
        self::assertMatchesRegularExpression('#nowo-task-column__humans-only--text" data-testid="nowo-task-column-humans-only" title="task_board.board.column_humans_only_help">task_board.board.column_humans_only</span>#', $html);
        self::assertStringNotContainsString('nowo-task-sr-only">task_board.board.column_humans_only', $html);
    }

    /** Since 3.14.0 (TB-VIA-ICON): the channel of a history row or comment is an icon with the name as title and hidden text. */
    public function testTheViaShowsAChannelIconWithItsNameForScreenReaders(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Mcp, 'actorLabel' => '<b>Bot</b>', 'testid' => 'via-x']);
        self::assertMatchesRegularExpression('#^ <span class="nowo-task-activity__via" data-testid="via-x" data-channel="mcp"><span class="nowo-task-activity__channel" title="task_board.history.channel.mcp">.*robot.*<span class="nowo-task-sr-only">task_board.history.channel.mcp</span>\s*</span> · &lt;b&gt;Bot&lt;/b&gt;</span>$#s', $html);

        // Only an actor: the text alone, no channel attribute.
        $actor = $this->twig()->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => null, 'actorLabel' => 'Ann', 'testid' => 'via-x']);
        self::assertStringNotContainsString('data-channel', $actor);
        self::assertStringContainsString('>Ann</span>', $actor);
        // Nothing at all without a channel or an actor.
        self::assertSame('', trim($this->twig()->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => null, 'actorLabel' => null, 'testid' => 'via-x'])));
        // A channel alone has no separator.
        self::assertStringNotContainsString('·', $this->twig()->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Web, 'actorLabel' => null, 'testid' => 'via-x']));
    }

    public function testTheViaKeepsVisibleTextWithoutAnIconSetAndForAChannelWithoutAnIcon(): void
    {
        $none = $this->twig();
        $none->addGlobal('nowo_ui_kit_icon_set', 'none');
        $html = $none->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Api, 'actorLabel' => 'Ann', 'testid' => 'via-x']);
        self::assertMatchesRegularExpression('#data-channel="api">task_board.history.channel.api · Ann</span>#', $html);
        self::assertStringNotContainsString('nowo-task-activity__channel"', $html);

        $generic = $this->twig(extra: ['channelIcons' => ['web' => 'tabler:browser']])->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Cli, 'actorLabel' => null, 'testid' => 'via-x']);
        self::assertStringContainsString('nowo-task-activity__channel nowo-task-activity__channel--generic', $generic);
        self::assertStringContainsString('<span class="nowo-task-activity__channel-text">task_board.history.channel.cli</span>', $generic);
        self::assertStringNotContainsString('nowo-task-sr-only', $generic);

        // ZHE-L1: svg_inline draws one icon for every name, so the channel stays visible text.
        $inline = $this->twig();
        $inline->addGlobal('nowo_ui_kit_icon_set', 'svg_inline');
        $html = $inline->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Mcp, 'actorLabel' => 'Ann', 'testid' => 'via-x']);
        self::assertMatchesRegularExpression('#data-channel="mcp">task_board.history.channel.mcp · Ann</span>#', $html);
        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('nowo-task-activity__channel"', $html);

        $ux = $this->twig();
        $ux->addGlobal('nowo_ui_kit_icon_set', 'bootstrap-icons');
        self::assertStringContainsString('bi-robot', $ux->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Mcp, 'actorLabel' => null, 'testid' => 'x']));
        self::assertStringContainsString('bi-window', $ux->render('@NowoTaskBoardBundle/manage/_via.html.twig', ['channel' => WriteChannel::Web, 'actorLabel' => null, 'testid' => 'x']));
    }

    public function testBoardCardsShowTheSubtaskCounter(): void
    {
        $subtask = new Task($this->board, 'Child', $this->user, column: $this->todo, parent: $this->task);
        $subtask->markCompleted();
        $choices = ['Todo' => $this->todo->getId()];

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'taskTree'       => TaskTree::fromTasks([$this->task, $subtask]),
            'columnForm'     => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'taskForm'       => $this->factory()->create(TaskFormType::class, new TaskFormData(columnId: $this->todo->getId()), [
                'column_choices'   => $choices,
                'rich_description' => false,
                'tag_input'        => false,
            ])->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('nowo-task-card__subtasks', $html);
        self::assertStringContainsString('1/1', $html);
        self::assertStringNotContainsString('>Child<', $html);
    }

    public function testReadOnlyBoardHidesWriteControls(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'canEditBoard'   => false,
            'columnForm'     => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'taskForm'       => $this->factory()->create(TaskFormType::class, new TaskFormData(columnId: $this->todo->getId()), [
                'column_choices'   => ['Todo' => $this->todo->getId()],
                'rich_description' => false,
                'tag_input'        => false,
            ])->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('Ship it', $html);
        self::assertStringNotContainsString('nowo-task-board__add-task-btn', $html);
        self::assertStringNotContainsString('nowo-task-board__add-column-btn', $html);
        self::assertStringNotContainsString('nowo-task-board__column-edit', $html);
        self::assertStringNotContainsString('/import', $html);
    }

    public function testTaskDetailPageShowsZeroWithoutLoggedTime(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', [
            'task'             => $this->task,
            'taskForm'         => $this->taskForm(TaskFormData::class, false)->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($this->task),
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
        ] + $this->taskActionForms($this->task));

        self::assertStringContainsString('<strong>0 min</strong>', $html);
    }

    public function testIndexPageRenders(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/index.html.twig', [
            'page'           => new ListPage(new PageHeader('task_board.index.title'), [new Column('name'), new Column('views')], [$this->board], bundle: TaskBoardPages::BUNDLE, layout: 'layout.html.twig'),
            'canCreateBoard' => true,
            'boards'         => [$this->board],
            'boardForm'      => $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('Roadmap', $html);
        // Since 1.26 (dialog rule v2): New board's Cancel and Create sit in the footer, bound to the form.
        $this->assertDialogAnatomy($html, 1);
        $create = (new Crawler($html))->filter('dialog[data-testid="nowo-task-board-create-dialog"]');
        self::assertSame('nowo-task-board-create-form', $create->filter('form')->attr('id'));
        self::assertCount(0, $create->filter('form .nowo-task-dialog__actions'));
        self::assertSame('nowo-task-board-create-form', $create->filter('[data-testid="nowo-task-board-create-submit"]')->attr('form'));
    }

    /** Since 1.26: the create form alone (the 422 answer of a host dialog) keeps its action row, marked for the host. */
    public function testTheBoardCreateFormAloneKeepsItsActionsForAHostDialog(): void
    {
        $form = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView();
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', ['form' => $form, 'in_dialog' => true]);

        $actions = (new Crawler($html))->filter('form#nowo-task-board-create-form .nowo-task-dialog__actions');
        self::assertSame('', $actions->attr('data-nowo-ui-dialog-actions'));
        self::assertCount(2, $actions->filter('button'));

        $page  = $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', ['form' => $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView(), 'id_prefix' => 'nojs-']);
        $plain = (new Crawler($page))->filter('form#nojs-nowo-task-board-create-form .nowo-task-dialog__actions');
        self::assertNull($plain->attr('data-nowo-ui-dialog-actions'));
        self::assertCount(1, $plain->filter('button'));
    }

    /** Since 2.5.0 (TB-15): a page outside any tenant posts the form to its own action, with its own ids, and the footer partial. */
    public function testTheBoardCreateFormAndActionsTakeAHostActionAndIds(): void
    {
        $form    = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView();
        $html    = $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', ['form' => $form, 'in_dialog' => true, 'with_actions' => false, 'action' => '/dashboard/tasks/boards', 'form_id' => 'host-new-board', 'testid' => 'host-new-board-form']);
        $created = (new Crawler($html))->filter('form#host-new-board');
        self::assertSame('/dashboard/tasks/boards', $created->attr('action'));
        self::assertSame('host-new-board-form', $created->attr('data-testid'));
        self::assertCount(0, $created->filter('.nowo-task-dialog__actions'));

        $form    = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView();
        $actions = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form, 'form_id' => 'host-new-board', 'testid' => 'host-create', 'close_attribute' => 'data-confirm-dialog-close']) . '</div>');
        self::assertSame('host-new-board', $actions->filter('[data-testid="host-create"]')->attr('form'));
        self::assertCount(1, $actions->filter('button[data-confirm-dialog-close]'));
        self::assertCount(0, $actions->filter('[data-nowo-ui-dialog-back]'), 'no scope step without a scope provider');

        $form   = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView();
        $noBack = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form, 'no_cancel' => true, 'close_attribute' => 'onclick']) . '</div>');
        self::assertCount(1, $noBack->filter('button'));
        self::assertSame('nowo-task-board-create-form', $noBack->filter('[data-testid="nowo-task-board-create-submit"]')->attr('form'));

        $form     = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView();
        $defaults = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form, 'close_attribute' => 'onclick']) . '</div>');
        self::assertCount(1, $defaults->filter('button[data-nowo-ui-dialog-close]'), 'an attribute that is not data-* falls back to the kit\'s close');
        self::assertStringNotContainsString('onclick', $defaults->html());

        // Audit IM-I9: a trailing line break is not a data-* name.
        $form    = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData())->createView();
        $newline = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form, 'close_attribute' => "data-x\n"]) . '</div>');
        self::assertCount(1, $newline->filter('button[data-nowo-ui-dialog-close]'));
        self::assertCount(0, $newline->filter('button[data-x]'));
    }

    /** Since 2.7.0 (TB-15b): Back and Cancel carry their verb icons, and the steps' testids and the icons are the host's to rename. */
    public function testTheBoardCreateStepsTakeHostTestidsAndTheActionsCarryIcons(): void
    {
        $scopes = ['scopes' => [new BoardScope('personal', 'Personal'), new BoardScope('team', 'Team')], 'advanced_slug' => true];

        $form     = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData(), $scopes)->createView();
        $defaults = new Crawler($this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', ['form' => $form, 'in_dialog' => true]));
        foreach (['scopes', 'next', 'details', 'advanced', 'back'] as $step) {
            self::assertCount(1, $defaults->filter('[data-testid="nowo-task-board-create-' . $step . '"]'), $step);
        }
        self::assertCount(1, $defaults->filter('[data-nowo-ui-dialog-back] .nowo-task-icon i.ti-arrow-left'));
        self::assertCount(1, $defaults->filter('[data-nowo-ui-dialog-close] .nowo-task-icon i.ti-x'));
        self::assertCount(1, $defaults->filter('[data-testid="nowo-task-board-create-submit"] .nowo-task-icon i.ti-plus'));
        self::assertSame('nowo-task-board-create-form nowo-task-dialog__body', $defaults->filter('form')->attr('class'));

        $form = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData(), $scopes)->createView();
        $host = new Crawler($this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_form.html.twig', ['form' => $form, 'in_dialog' => true, 'step_testid_prefix' => 'tasks-board-create', 'form_class' => 'grid gap-4', 'back_icon' => 'chevron-left', 'cancel_icon' => false, 'create_icon' => 'check']));
        foreach (['scopes', 'next', 'details', 'advanced', 'back'] as $step) {
            self::assertCount(1, $host->filter('[data-testid="tasks-board-create-' . $step . '"]'), $step);
        }
        self::assertCount(0, $host->filter('[data-testid^="nowo-task-board-create-"]:not([data-testid$="-submit"]):not([data-testid$="-form"])'));
        self::assertSame('nowo-task-board-create-form nowo-task-dialog__body grid gap-4', $host->filter('form')->attr('class'));
        self::assertCount(1, $host->filter('[data-nowo-ui-dialog-back] i.ti-chevron-left'));
        self::assertCount(0, $host->filter('[data-nowo-ui-dialog-close] .nowo-task-icon'));
        self::assertCount(1, $host->filter('[data-testid="nowo-task-board-create-submit"] i.ti-check'));

        $form    = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData(), $scopes)->createView();
        $actions = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form]) . '</div>');
        self::assertCount(1, $actions->filter('[data-testid="nowo-task-board-create-back"] .nowo-task-icon i.ti-arrow-left'));
        self::assertCount(1, $actions->filter('[data-nowo-ui-dialog-close] .nowo-task-icon i.ti-x'));
        self::assertCount(1, $actions->filter('[data-testid="nowo-task-board-create-submit"] .nowo-task-icon i.ti-plus'));

        $form   = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData(), $scopes)->createView();
        $prefix = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form, 'step_testid_prefix' => 'tasks-board-create', 'back_icon' => false, 'cancel_icon' => 'circle', 'create_icon' => false]) . '</div>');
        self::assertCount(1, $prefix->filter('[data-testid="tasks-board-create-back"]'));
        self::assertCount(0, $prefix->filter('[data-nowo-ui-dialog-back] .nowo-task-icon'));
        self::assertCount(1, $prefix->filter('[data-nowo-ui-dialog-close] i.ti-circle'));
        self::assertCount(0, $prefix->filter('button[type=submit] .nowo-task-icon'));

        $form  = $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData(), $scopes)->createView();
        $named = new Crawler('<div>' . $this->twig()->render('@NowoTaskBoardBundle/manage/_board_create_actions.html.twig', ['form' => $form, 'step_testid_prefix' => 'ignored', 'back_testid' => 'host-back']) . '</div>');
        self::assertCount(1, $named->filter('[data-nowo-ui-dialog-back][data-testid="host-back"]'));
    }

    /** Since 1.19: a plain-text description is shown rendered, with "Edit description" for editors only. */
    public function testAPlainTextDescriptionIsShownRenderedWithAnEditDisclosure(): void
    {
        $this->task->setDescription("Line <b>one</b>\nline two");
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['panel' => true]);

        self::assertStringContainsString('<div class="nowo-task-detail__description-view nowo-task-text">Line &lt;b&gt;one&lt;/b&gt;<br>', $html);
        self::assertStringContainsString('nowo-task-detail__description-edit', $html);
        self::assertStringContainsString('task_board.task.edit_description', $html);

        $readOnly = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['panel' => true, 'canEditTask' => false]);
        self::assertStringContainsString('nowo-task-detail__description-view', $readOnly);
        self::assertStringNotContainsString('nowo-task-detail__description-edit', $readOnly);

        $this->task->setDescription(null);
        $empty = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['panel' => true]);
        self::assertStringNotContainsString('nowo-task-detail__description-view', $empty);
    }

    /** Since 3.0.0 the page offers the on-demand opener only; the dialog route renders the form (dialog_fragment). */
    public function testATaskOffersImportSubtasksWithItsHelpToEditorsOnly(): void
    {
        $form = $this->factory()->create(TaskImportFormType::class, new TaskImportFormData(TaskImportSource::TaskBoardCsv), ['action' => '/task/import'])->createView();
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['canImportIntoTask' => true, 'panel' => true]);
        self::assertStringContainsString('nowo-task-subtask-import__open', $html);
        self::assertStringNotContainsString('data-dialog="subtask-import"', $html);

        $fragment = $this->twig()->render('@NowoTaskBoardBundle/manage/_task_subtask_import.html.twig', ['task' => $this->task, 'subtaskImportForm' => $form, 'dialog_fragment' => true]);
        self::assertStringContainsString('action="/task/import"', $fragment);
        self::assertStringContainsString('enctype="multipart/form-data"', $fragment);
        self::assertStringContainsString('task_board.import.help.intro_task', $fragment);
        self::assertMatchesRegularExpression('/<option value="taskboard_csv" selected/', $fragment);
        // Help on the left, Cancel and Import (bound to the form) on the right, in the dialog's actions.
        self::assertSame('nowo-task-subtask-import-form-' . $this->task->getId(), (new Crawler($fragment))->filter('[data-nowo-ui-dialog-actions] .btn-primary')->attr('form'));

        // A 2.30 form passed to the page is ignored (no inline dialog).
        $legacy = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['subtaskImportForm' => $form, 'panel' => true]);
        self::assertStringNotContainsString('data-dialog="subtask-import"', $legacy);
        self::assertStringNotContainsString('action="/task/import"', $legacy);

        // An editor without the import permission keeps the add-subtask form but no opener.
        $editorNoImport = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['canEditTask' => true, 'panel' => true]);
        self::assertStringContainsString('nowo-task-detail__inline-add', $editorNoImport);
        self::assertStringNotContainsString('nowo-task-subtask-import', $editorNoImport);
    }

    public function testBoardPageRenders(): void
    {
        $choices = ['Todo' => $this->todo->getId()];
        $html    = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'columnForm'     => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'taskForm'       => $this->factory()->create(TaskFormType::class, new TaskFormData(columnId: $this->todo->getId()), [
                'column_choices'   => $choices,
                'rich_description' => false,
                'tag_input'        => false,
            ])->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('Ship it', $html);
    }

    public function testBoardAndTaskPagesRenderWithoutColumns(): void
    {
        $taskForm = $this->factory()->create(TaskFormType::class, new TaskFormData(), [
            'column_choices'   => [],
            'rich_description' => false,
            'tag_input'        => false,
        ])->createView();
        self::assertFalse(isset($taskForm['columnId']));

        // Since 3.6.0 the add task form is the fragment of the task_new route.
        $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext(['tasks' => []]));
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/_add_task_modal.html.twig', ['board' => $this->board, 'taskForm' => $taskForm, 'addTaskQuery' => []]);
        self::assertStringContainsString('data-nowo-task-board-add-task-modal-target="titleInput"', $html);
        self::assertStringNotContainsString('data-nowo-task-board-add-task-modal-target="columnField"', $html);

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', [
            'task'     => $this->task,
            'taskForm' => $this->factory()->create(TaskFormType::class, new TaskFormData(title: 'Ship it'), [
                'column_choices'   => [],
                'rich_description' => false,
                'tag_input'        => false,
            ])->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($this->task),
            'subtaskTotal'     => 0,
            'subtaskDone'      => 0,
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
        ] + $this->taskActionForms($this->task));
        self::assertStringContainsString('Ship it', $html);
    }

    public function testBoardShowsColumnIconsSetsAndDeleteWithoutInlineStyle(): void
    {
        $this->todo->setColor('#16a34a')->setIcon('tabler:inbox');
        $set   = (new ColumnSet('Kanban', $this->user))->addItem('Todo')->addItem('Done');
        $other = new ColumnSet('Shared');
        $icons = ['tabler:inbox', 'tabler:bug'];

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext([
            'columnForm'         => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData(), ['icon_choices' => $icons])->createView(),
            'editColumnForm'     => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData(), ['icon_choices' => $icons])->createView(),
            'columnIcons'        => $icons,
            'columnDeleteForm'   => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'd'])->createView(),
            'panelTargetPath'    => '/tools/task-board/board/' . $this->board->getId(),
            'columnSets'         => [$set, $other],
            'columnSetForm'      => $this->factory()->create(ColumnSetFormType::class, new ColumnSetFormData())->createView(),
            'columnSetApplyForm' => $this->factory()->create(ColumnSetApplyFormType::class, new ColumnSetApplyFormData(), ['column_set_choices' => ['Kanban' => $set->getId(), 'Shared' => $other->getId()]])->createView(),
            // Since 2.31.0 (the per-set forms of 2.30, removed in 3.0.0): one shared CSRF form, each button its formaction.
            'columnSetDeletable' => [$set->getId() => true],
            // A CSRF-only form (the test factory has no CSRF extension: a hidden token field stands for it).
            'columnSetDeleteForm' => $this->factory()->createNamedBuilder('', FormType::class)->add('_token', HiddenType::class, ['data' => 's'])->getForm()->createView(),
        ]));

        self::assertStringNotContainsString(' style="', $html);
        self::assertStringContainsString('nowo-task-column--colored', $html);
        self::assertStringContainsString('data-nowo-task-vars="{&quot;--nowo-task-column-color&quot;:&quot;#16a34a&quot;}"', $html);
        self::assertStringContainsString('<i class="ti ti-inbox" aria-hidden="true"></i>', $html);
        // Since 3.6.0 the pencil carries only the opener of the column_edit dialog, not the column's values.
        self::assertStringNotContainsString('data-column-icon=', $html);
        self::assertStringContainsString('data-nowo-ui-dialog-src="/tools/task-board/board/' . $this->board->getId() . '/column/' . $this->todo->getId() . '/edit"', $html);
        self::assertStringContainsString('data-task-panel-url="/tools/task-board/task/' . $this->task->getId() . '/panel?_target_path=/tools/task-board/board/' . $this->board->getId() . '"', $html);
        self::assertStringContainsString('nowo-task-dialog nowo-task-dialog--native', $html);
        self::assertStringContainsString('/column-sets/apply', $html);
        self::assertStringContainsString('id="nowo-task-column-set-delete-form"', $html);
        self::assertSame(1, substr_count($html, 'form="nowo-task-column-set-delete-form"'));
        self::assertStringContainsString('Todo, Done', $html);
        // Since 1.26 (dialog rule v2): save set, add from set — header, body, footer. Since 3.6.0 the task and column dialogs
        // are fragments of their own routes, rendered below.
        $this->assertDialogAnatomy($html, 2);
        foreach (['nowo-task-board-add-task-modal', 'nowo-task-board-add-column-modal', 'nowo-task-board-edit-column-modal'] as $shell) {
            self::assertCount(1, (new Crawler($html))->filter('dialog#' . $shell), $shell);
        }
        self::assertStringNotContainsString('nowo-task-board-edit-column-form', $html);
        // Edit column has one primary: Delete column is a secondary danger action in the footer, bound to the hidden
        // delete form (which keeps its confirm).
        $fragment = $this->twig()->render('@NowoTaskBoardBundle/manage/_edit_column_modal.html.twig', [
            'board'               => $this->board,
            'column'              => $this->todo,
            'editColumnForm'      => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData(), ['icon_choices' => $icons])->createView(),
            'editColumnUrl'       => '/x',
            'columnDeleteForm'    => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'd'])->createView(),
            'columnDeleteWarning' => '',
        ]);
        self::assertStringContainsString('<option value="tabler:bug">bug</option>', $fragment);
        self::assertStringContainsString('task_board.action.delete_column', $fragment);
        $editColumn = (new Crawler($fragment));
        $delete     = $editColumn->filter('.nowo-task-dialog__footer button[form="nowo-task-board-column-delete-form"]');
        // Since 3.33.0 (TB-COLUMN-DIALOG): an outline danger secondary, whatever the host maps btn_danger to.
        self::assertStringContainsString('nowo-ui-btn--secondary', (string) $delete->attr('class'));
        self::assertStringContainsString('nowo-task-btn--danger-outline', (string) $delete->attr('class'));
        self::assertStringNotContainsString('nowo-ui-btn--danger', (string) $delete->attr('class'));
        self::assertSame('nowo-task-board-column-delete-help', $delete->attr('aria-describedby'));
        $deleteForm = $editColumn->filter('form#nowo-task-board-column-delete-form');
        self::assertSame('hidden', $deleteForm->attr('hidden'));
        self::assertNotEmpty($deleteForm->attr('data-confirm'));
        self::assertSame('nowo-task-board-edit-column-form', $editColumn->filter('.nowo-task-dialog__footer .nowo-ui-btn--primary')->attr('form'));
        self::assertCount(1, $editColumn->filter('.nowo-task-dialog__footer .nowo-task-column-delete #nowo-task-board-column-delete-help'));
        self::assertStringContainsString('nowo-task-dialog__actions--split', (string) $editColumn->filter('.nowo-task-dialog__footer')->attr('class'));
        self::assertStringNotContainsString('nowo-task-dialog__danger"', $html);
        // Add columns from a set: the apply submit is the footer's primary, after Cancel.
        $apply = (new Crawler($html))->filter('dialog[data-dialog="apply"] .nowo-task-dialog__footer button');
        self::assertCount(2, $apply);
        self::assertSame('nowo-task-column-set-apply-form', $apply->eq(1)->attr('form'));
    }

    public function testBoardColumnSetsDialogHasAnEmptyState(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext([
            'columnSets'         => [],
            'columnSetForm'      => $this->factory()->create(ColumnSetFormType::class, new ColumnSetFormData())->createView(),
            'columnSetApplyForm' => $this->factory()->create(ColumnSetApplyFormType::class, new ColumnSetApplyFormData())->createView(),
        ]));

        self::assertStringContainsString('task_board.column_set.empty', $html);
        self::assertStringNotContainsString('/column-sets/apply', $html);
        // Without sets the dialog has nothing to apply: Close only (1.26).
        $footer = (new Crawler($html))->filter('dialog[data-dialog="apply"] .nowo-task-dialog__footer button');
        self::assertCount(1, $footer);
        self::assertNotNull($footer->attr('data-nowo-ui-dialog-close'));
        $this->assertDialogAnatomy($html, 2);
        // Without columnDeleteForm the edit column footer is not split, and there is no delete button.
        $fragment = $this->twig()->render('@NowoTaskBoardBundle/manage/_edit_column_modal.html.twig', [
            'board'          => $this->board,
            'column'         => $this->todo,
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'editColumnUrl'  => '/x',
        ]);
        self::assertStringNotContainsString('--split', (string) (new Crawler($fragment))->filter('.nowo-task-dialog__footer')->attr('class'));
        self::assertStringNotContainsString('task_board.action.delete_column', $fragment);
    }

    public function testColumnIconFollowsTheUiKitIconSet(): void
    {
        $this->todo->setIcon('tabler:inbox');

        $ux = $this->twig();
        $ux->addGlobal('nowo_ui_kit_icon_set', 'ux_icon');
        $ux->addFunction(new TwigFunction('ux_icon', static fn (string $name): string => '<svg data-icon="' . $name . '"></svg>', ['is_safe' => ['html']]));
        self::assertStringContainsString('<svg data-icon="tabler:inbox"></svg>', $ux->render('@NowoTaskBoardBundle/manage/_column_icon.html.twig', ['icon' => 'tabler:inbox']));

        $none = $this->twig();
        $none->addGlobal('nowo_ui_kit_icon_set', 'none');
        self::assertSame('', trim($none->render('@NowoTaskBoardBundle/manage/_column_icon.html.twig', ['icon' => 'tabler:inbox'])));
        self::assertSame('', trim($this->twig()->render('@NowoTaskBoardBundle/manage/_column_icon.html.twig', ['icon' => null])));
    }

    /** Since 3.25.0 (audit ZPS-L1): a host badge icon the set cannot draw is left out; the badge and the page stay. */
    public function testABadgeIconTheIconSetCannotDrawIsLeftOut(): void
    {
        $ux = $this->twig();
        $ux->addGlobal('nowo_ui_kit_icon_set', 'ux_icon');
        $ux->addFunction(new TwigFunction('ux_icon', static fn (string $name): string => $name === 'tabler:shield-check' ? '<svg data-icon="' . $name . '"></svg>' : throw new RuntimeException('Icon "' . $name . '" not found.'), ['is_safe' => ['html']]));
        $badges = [new MemberBadge('Agent', 'agent', 'Service account', 'shield-check'), new MemberBadge('Bot', 'info', null, 'robot')];

        $html  = $ux->render('@NowoTaskBoardBundle/manage/_member_label_suffix.html.twig', ['badges' => $badges]);
        $spans = (new Crawler('<div>' . $html . '</div>'))->filter('[data-testid="nowo-task-member-badge"]');
        self::assertCount(2, $spans);
        self::assertCount(1, $spans->eq(0)->filter('.nowo-task-member-badge__icon svg[data-icon="tabler:shield-check"]'));
        self::assertSame('Bot', trim($spans->eq(1)->text()));
        self::assertCount(0, $spans->eq(1)->filter('.nowo-task-member-badge__icon'), 'the unknown icon is dropped');
    }

    /** Since 2.9.0 (audit JI-L3): the dependency key is a CSS swatch; Bootstrap Icons get their own names, the Tabler font as before. */
    public function testTheGanttLegendNeedsNoIconAndBootstrapIconsGetTheirNames(): void
    {
        $context = ['board' => $this->board, 'dashboardRoute' => null, 'timeline' => (new TaskGanttBuilder())->build([$this->task])];
        $legend  = (new Crawler($this->twig()->render('@NowoTaskBoardBundle/manage/gantt.html.twig', $context)))->filter('.nowo-task-gantt__legend li');
        self::assertCount(4, $legend);
        self::assertCount(1, $legend->eq(0)->filter('span.nowo-task-gantt__legend-dependency[aria-hidden="true"]'));
        self::assertCount(0, $legend->filter('.nowo-task-icon'), 'no item depends on the icon set');

        $bootstrap = $this->twig();
        $bootstrap->addGlobal('nowo_ui_kit_icon_set', 'bootstrap-icons');
        self::assertStringContainsString('bi bi-floppy', $bootstrap->render('@NowoTaskBoardBundle/manage/_icon.html.twig', ['name' => 'device-floppy']));
        self::assertStringContainsString('bi bi-pencil', $bootstrap->render('@NowoTaskBoardBundle/manage/_icon.html.twig', ['name' => 'pencil']));
        self::assertStringContainsString('bi bi-check-circle', $bootstrap->render('@NowoTaskBoardBundle/manage/_column_icon.html.twig', ['icon' => 'tabler:circle-check']));
        self::assertStringContainsString('bi bi-circle-check', $bootstrap->render('@NowoTaskBoardBundle/manage/_column_icon.html.twig', ['icon' => 'lucide:circle-check']), 'a host id is left alone');
        $views = $bootstrap->render('@NowoTaskBoardBundle/manage/_board_item_views.html.twig', ['board' => $this->board]);
        self::assertStringContainsString('bi bi-kanban', $views);
        self::assertStringContainsString('bi bi-bar-chart', $views);
        self::assertStringContainsString('ti ti-device-floppy', $this->twig()->render('@NowoTaskBoardBundle/manage/_icon.html.twig', ['name' => 'device-floppy']), 'the Tabler font as before');
    }

    /** Since 2.9.0: an id renders byte for byte as before; any other value is aria-hidden, escaped text, whatever the icon set. */
    public function testAColumnIconThatIsNoIconIdIsPrintedAsHiddenText(): void
    {
        $partial = '@NowoTaskBoardBundle/manage/_column_icon.html.twig';
        self::assertSame(
            "    <span class=\"nowo-task-column__icon\" aria-hidden=\"true\">        <i class=\"ti ti-inbox\" aria-hidden=\"true\"></i>\n</span>\n",
            $this->twig()->render($partial, ['icon' => 'tabler:inbox']),
            'the output of 2.8.0',
        );
        self::assertSame(
            "    <span class=\"nowo-task-column__icon\" aria-hidden=\"true\">        <i class=\"ti ti-bug\" aria-hidden=\"true\"></i>\n</span>\n",
            $this->twig()->render($partial, ['icon' => 'bug']),
            'a bare name stored before 2.9.0 stays an icon',
        );
        self::assertSame("    <span class=\"nowo-task-column__icon nowo-task-column__icon--emoji\" aria-hidden=\"true\">🚧</span>\n", $this->twig()->render($partial, ['icon' => '🚧']));
        self::assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $this->twig()->render($partial, ['icon' => '<b>x</b>']), 'escaped, should one ever be stored');
        self::assertSame('', $this->twig()->render($partial, ['icon' => '']));

        $none = $this->twig();
        $none->addGlobal('nowo_ui_kit_icon_set', 'none');
        self::assertStringContainsString('aria-hidden="true">✅</span>', $none->render($partial, ['icon' => '✅']), 'an emoji needs no icon font');

        // The board: the emoji in the header next to the name, which stays the accessible text, and in the edit trigger.
        $this->todo->setIcon('📝');
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'taskTree'       => TaskTree::fromTasks([$this->task]),
            'columnForm'     => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData(), ['icon_form_type' => TextType::class])->createView(),
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData(), ['icon_form_type' => TextType::class])->createView(),
            'taskForm'       => $this->factory()->create(TaskFormType::class, new TaskFormData(columnId: $this->todo->getId()), [
                'column_choices'   => ['Todo' => $this->todo->getId()],
                'rich_description' => false,
                'tag_input'        => false,
            ])->createView(),
            'dashboardRoute' => null,
        ]);
        self::assertStringContainsString('<span class="nowo-task-column__icon nowo-task-column__icon--emoji" aria-hidden="true">📝</span>', $html);
        // Since 3.6.0 the edit dialog is the fragment of column_edit.
        $fragment = $this->twig()->render('@NowoTaskBoardBundle/manage/_edit_column_modal.html.twig', [
            'board'          => $this->board,
            'column'         => $this->todo,
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData(), ['icon_form_type' => TextType::class])->createView(),
            'editColumnUrl'  => '/x',
        ]);
        self::assertStringNotContainsString('nowo-task-picker__icons', $fragment, 'a host widget replaces the grid');
        self::assertStringContainsString('nowo-task-field--column-icon', $fragment);
        self::assertStringContainsString('task_board.form.column.icon_help', $fragment);
    }

    public function testTaskPanelIsAFragmentWhoseFormsComeBackToTheBoard(): void
    {
        $member = new TaskMember($this->task, $this->user, TaskMemberRole::Assignee);
        $this->task->addMember($member);
        $extra = ['_target_path' => '/tools/task-board/board/' . $this->board->getId()];

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', [
            'task'             => $this->task,
            'taskForm'         => $this->taskForm(TaskFormData::class, false)->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($this->task),
            'subtaskTotal'     => 2,
            'subtaskDone'      => 1,
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
            'panel'            => true,
            'panelTargetPath'  => $extra['_target_path'],
            'taskRouteExtra'   => $extra,
        ] + $this->taskActionForms($this->task));

        $query = '?_target_path=/tools/task-board/board/' . $this->board->getId();
        self::assertStringNotContainsString('<title>', $html);
        self::assertStringNotContainsString(' style="', $html);
        self::assertStringStartsWith('<div', trim($html));
        self::assertStringContainsString('class="nowo-task-panel-fragment"', $html);
        self::assertStringContainsString('action="/tools/task-board/task/' . $this->task->getId() . $query . '"', $html);
        self::assertStringContainsString('/tools/task-board/task/' . $this->task->getId() . '/subtask' . $query, $html);
        self::assertStringContainsString('/tools/task-board/task/' . $this->task->getId() . '/advance' . $query, $html);
        self::assertStringContainsString('/tools/task-board/task/' . $this->task->getId() . '/member' . $query, $html);
        self::assertStringContainsString('/tools/task-board/task/' . $this->task->getId() . '/link' . $query, $html);
        self::assertStringContainsString('task_board.task.open_page', $html);
        self::assertStringContainsString('<progress class="nowo-task-progress nowo-task-subtasks__progress" max="2" value="1"', $html);
    }

    public function testListAndGanttCarryTaskPanelUrlsWithoutInlineStyle(): void
    {
        $context = [
            'board'           => $this->board,
            'tasks'           => [$this->task],
            'priorities'      => ['high'],
            'columnNames'     => ['Todo'],
            'filterForm'      => Forms::createFormFactory()->createNamed('', TaskListFilterType::class, null, ['priorities' => ['high'], 'column_names' => ['Todo']])->createView(),
            'dashboardRoute'  => null,
            'panelTargetPath' => '/list',
            'timeline'        => (new TaskGanttBuilder())->build([$this->task]),
        ];
        $panelUrl = 'data-task-panel-url="/tools/task-board/task/' . $this->task->getId() . '/panel?_target_path=/list"';

        $list = $this->twig()->render('@NowoTaskBoardBundle/manage/list.html.twig', $context);
        self::assertStringContainsString($panelUrl, $list);
        self::assertStringNotContainsString(' style="', $list);

        $gantt = $this->twig()->render('@NowoTaskBoardBundle/manage/gantt.html.twig', $context);
        self::assertStringContainsString($panelUrl, $gantt);
        self::assertStringContainsString('data-nowo-task-vars="{&quot;--nowo-task-depth&quot;:0}"', $gantt);
        self::assertStringNotContainsString(' style="', $gantt);
    }

    /**
     * Since 1.15: dependencies (both directions, add dialog, remove buttons), time tracking and the deviation, and the
     * platform disclosure toggle on every collapsible.
     */
    public function testTaskDetailEditsDependenciesAndTime(): void
    {
        $task    = $this->task;
        $blocker = new Task($this->board, 'Design', $this->user, column: $this->todo);
        $blocked = new Task($this->board, 'Deploy', $this->user, column: $this->todo, parent: $task);
        $blocked->markCompleted();
        $task->getSubtasks()->add($blocked);
        $task->addOutgoingDependency(new TaskDependency($task, $blocked, TaskDependencyType::Blocks));
        $blocker->addOutgoingDependency(new TaskDependency($blocker, $task, TaskDependencyType::Duplicates));
        $pairing = new TaskTimeEntry($task, $this->user, 120, new DateTimeImmutable('2026-10-27'), 'Pairing');
        $pairing->markBillable(true);
        $task->addTimeEntry($pairing);
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::DependencyAdded, null, 'Deploy', 'blocks'));
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::TimeBillable, null, 'true', '2026-10-27'));
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::TimeRemoved, '95', null, '2026-10-26'));

        $dependencyForm = $this->factory()->create(TaskDependencyFormType::class, new TaskDependencyFormData(), ['task_choices' => ['Design' => $blocker->getId()]])->createView();
        $timeEntryForm  = $this->factory()->create(TaskTimeEntryFormType::class, new TaskTimeEntryFormData(loggedAt: new DateTimeImmutable('2026-10-28'), billable: true))->createView();
        $html           = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($task) + [
            // Since 2.31.0 (3.0.0: the only way) the dialogs load on demand: the page knows the services are wired.
            'dependencies'         => true,
            'timeLogging'          => true,
            'dependencyRemoveForm' => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'd'])->createView(),
            'timeEntryRemoveForm'  => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 't'])->createView(),
            // Since 2.12.0: the billable switch of each entry.
            'billableTimeEntryIds'  => [$pairing->getId()],
            'timeEntryBillableForm' => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'b'])->createView(),
            'deviation'             => TaskDeviation::of($task),
            'subtaskDeviation'      => TaskDeviation::sum([$blocked]),
        ]);

        // Dependencies: the add dialog's opener (its searchable picker loads on demand), one remove button per row, both
        // directions.
        self::assertStringContainsString('data-testid="nowo-task-dependency-open"', $html);
        $dependencyDialog = $this->twig()->render('@NowoTaskBoardBundle/manage/_task_dependency_dialog.html.twig', ['task' => $task, 'dependencyForm' => $dependencyForm, 'dialog_fragment' => true]);
        self::assertStringContainsString('data-controller="nowo-task-board-option-filter"', $dependencyDialog);
        self::assertStringContainsString('data-nowo-task-board-option-filter-target="select"', $dependencyDialog);
        self::assertStringContainsString('id="nowo-task-dependency-remove-form"', $html);
        self::assertStringContainsString('task_board.dependency.relation.blocks', $html);
        self::assertStringContainsString('task_board.dependency.relation.duplicated_by', $html);
        self::assertStringContainsString('formaction="/tools/task-board/task/' . $task->getId() . '/dependency/', $html);
        self::assertStringContainsString('nowo-task-dependencies__task is-done', $html);
        // Since 3.0.0 no inline dialog on the page (people, priority, links, dependency and time load on demand).
        $this->assertDialogAnatomy($html, 0);
        // Time: estimate 1 h 30 min, 2 h spent, +30 min (+33 %), over; the subtasks' row; the entries and the dialog.
        self::assertStringContainsString('nowo-task-deviation--over', $html);
        self::assertStringContainsString('<dd>1 h 30 min</dd>', $html);
        self::assertStringContainsString('+30 min', $html);
        self::assertStringContainsString('(+33 %)', $html);
        self::assertStringContainsString('task_board.time.subtasks_sum', $html);
        self::assertStringContainsString('Pairing', $html);
        self::assertStringContainsString('data-testid="nowo-task-time-open"', $html);
        $timeDialog = $this->twig()->render('@NowoTaskBoardBundle/manage/_task_time_dialog.html.twig', ['task' => $task, 'timeEntryForm' => $timeEntryForm, 'dialog_fragment' => true]);
        self::assertStringContainsString('name="task_time_entry[minutes]"', $timeDialog);
        // Since 3.9.0 entries are voided, never removed: no remove form on the page.
        self::assertStringNotContainsString('id="nowo-task-time-remove-form"', $html);
        // Since 2.12.0: the Billable switch (checked: the host default), the entry's badge and its switch button, the history row.
        self::assertMatchesRegularExpression('~<input type="checkbox" id="task_time_entry_billable" name="task_time_entry\[billable\]"[^>]*checked~', $timeDialog);
        self::assertStringContainsString('data-billable="1"', $html);
        self::assertStringContainsString('id="nowo-task-time-billable-form"', $html);
        self::assertStringContainsString('formaction="/tools/task-board/task/' . $task->getId() . '/time/' . $pairing->getId() . '/billable"', $html);
        self::assertStringContainsString('name="billable"' . "\n" . '                        value="0"', $html);
        self::assertStringContainsString('task_board.time.mark_not_billable', $html);
        self::assertStringContainsString('task_board.history.type.time_billable', $html);
        self::assertStringContainsString('<span class="nowo-task-activity__old">task_board.time.billable_unset</span>', $html);
        self::assertStringContainsString('nowo-task-deviation-pill--over', $html);
        self::assertStringContainsString('task_board.history.type.dependency_added', $html);
        self::assertStringContainsString('<span class="nowo-task-activity__old">1 h 35 min</span>', $html);
        // Every <summary> carries the disclosure toggle (UiKit partial, morph icon).
        self::assertSame(substr_count($html, '<summary'), substr_count($html, 'data-controller="disclosure-icon"'));
        self::assertGreaterThan(0, substr_count($html, 'nowo-task-disclosure'));
        self::assertStringContainsString('data-disclosure-morph', $html);
        self::assertStringNotContainsString(' style="', $html);
    }

    public function testReadOnlyTaskShowsDependenciesAndTimeWithoutWriteControls(): void
    {
        $other = new Task($this->board, 'Other', $this->user);
        $this->task->addOutgoingDependency(new TaskDependency($this->task, $other, TaskDependencyType::BlockedBy));

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($this->task) + [
            'canEditTask'          => false,
            'dependencies'         => true,
            'timeLogging'          => true,
            'dependencyRemoveForm' => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'd'])->createView(),
        ]);

        self::assertStringContainsString('task_board.dependency.relation.blocked_by', $html);
        self::assertStringContainsString('task_board.time.status.on_track', $html);
        self::assertStringNotContainsString('id="nowo-task-dependency-remove-form"', $html);
        self::assertStringNotContainsString('data-testid="nowo-task-dependency-open"', $html);
        self::assertStringNotContainsString('data-testid="nowo-task-time-open"', $html);
    }

    public function testListFoldsItsFiltersAndShowsTheTimeColumns(): void
    {
        $this->task->addTimeEntry(new TaskTimeEntry($this->task, $this->user, 120, new DateTimeImmutable()));
        $plain = new Task($this->board, 'No estimate', $this->user, column: $this->todo);

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/list.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task, $plain],
            'priorities'     => ['high'],
            'columnNames'    => ['Todo'],
            'filterForm'     => Forms::createFormFactory()->createNamed('', TaskListFilterType::class, null, ['priorities' => ['high'], 'column_names' => ['Todo']])->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('data-controller="nowo-task-board-filter-fold"', $html);
        self::assertStringNotContainsString('data-controller="filters-collapse"', $html);
        self::assertStringContainsString('data-nowo-task-board-list-filter-board-value="' . $this->board->getId() . '"', $html);
        self::assertStringContainsString('data-nowo-task-board-list-filter-target="overEstimate"', $html);
        self::assertMatchesRegularExpression('/name="sort"[^>]*data-nowo-task-board-list-filter-target="sort"|data-nowo-task-board-list-filter-target="sort"[^>]*name="sort"/', $html);
        self::assertMatchesRegularExpression('/data-due="2026-12-01"/', $html);
        self::assertMatchesRegularExpression('/data-nowo-task-board-list-filter-target="timeColumns"[^>]*data-nowo-task-filter-ignore/', $html);
        self::assertMatchesRegularExpression('/data-estimate="90"\s+data-spent="120"\s+data-over="1"/', $html);
        self::assertMatchesRegularExpression('/data-estimate=""\s+data-spent="0"\s+data-over="0"/', $html);
        self::assertStringContainsString('<tfoot class="nowo-ui-table__foot nowo-task-list__time-col" data-nowo-task-board-list-filter-target="totals">', $html);
        self::assertStringContainsString('nowo-task-list__totals', $html);
        self::assertStringContainsString('+30 min (+33 %)', $html);
        self::assertStringNotContainsString(' style="', $html);
    }

    /** Since 3.35.0 (TB-LIST-TITLE-WIDTH): a header cell and its cells hide together, by class. */
    public function testTheListColumnsHaveOneClassOnTheHeaderAndTheCells(): void
    {
        $list = $this->listPage($this->twig());

        self::assertCount(1, $list->filter('.nowo-task-list.nowo-task-list--gives-way'));
        foreach (['title', 'people', 'due', 'priority', 'tags'] as $index => $column) {
            $class = 'nowo-task-list__' . $column . '-col';
            self::assertStringContainsString($class, (string) $list->filter('thead th')->eq($index)->attr('class'));
            self::assertStringContainsString($class, (string) $list->filter('tbody tr')->first()->filter('td')->eq($index)->attr('class'));
        }
        $link = $list->filter('.nowo-task-list__title a')->first();
        self::assertSame($this->task->getTitle(), $link->attr('title'));
        self::assertSame($this->task->getTitle(), $link->text(), 'the whole title is in the page, whatever the clamp shows');
    }

    /**
     * Since 3.35.0 (TB-LIST-TITLE-WIDTH): each total stays under its column, whichever columns hide.
     *
     * @param list<string> $hidden
     */
    #[DataProvider('hiddenListColumns')]
    public function testTheTotalsStayUnderTheirColumns(bool $numbers, int $fields, array $hidden): void
    {
        $customFields = [];
        for ($i = 0; $i < $fields; ++$i) {
            $customFields[] = new TaskCustomField('Field ' . $i, CustomFieldType::Text, null, $this->board);
        }
        $list  = $this->listPage($this->twig(extra: ['taskNumbersEnabled' => $numbers]), $customFields);
        $place = static function (Crawler $cells) use ($hidden): array {
            $at     = 0;
            $places = [];
            foreach ($cells as $cell) {
                self::assertInstanceOf(DOMElement::class, $cell);
                foreach ($hidden as $class) {
                    if (str_contains($cell->getAttribute('class'), $class)) {
                        continue 2;
                    }
                }
                $places[] = $at;
                $at += max(1, (int) $cell->getAttribute('colspan'));
            }

            return [$places, $at];
        };
        [$heads, $width]      = $place($list->filter('thead th'));
        [$totals, $footWidth] = $place($list->filter('tfoot tr > *'));

        self::assertSame($width, $footWidth, 'the totals row is as wide as the header');
        self::assertSame(array_slice($heads, -3), array_slice($totals, -3), 'estimate, spent and deviation');
        self::assertSame($width, $place($list->filter('tbody tr')->first()->filter('td'))[1]);
    }

    /**
     * @return iterable<string, array{bool, int, list<string>}>
     */
    public static function hiddenListColumns(): iterable
    {
        foreach (['no numbers' => false, 'numbers' => true] as $name => $numbers) {
            foreach ([0, 2] as $fields) {
                yield $name . ', ' . $fields . ' fields, wide' => [$numbers, $fields, []];
                yield $name . ', ' . $fields . ' fields, no tags' => [$numbers, $fields, ['nowo-task-list__tags-col']];
                yield $name . ', ' . $fields . ' fields, no tags nor people' => [$numbers, $fields, ['nowo-task-list__tags-col', 'nowo-task-list__people-col']];
            }
        }
    }

    /** Since 3.35.0 (TB-LIST-TITLE-WIDTH): a host copy of the row cells from before the classes keeps every column. */
    public function testAHostCopyOfTheRowCellsWithoutTheClassesKeepsItsColumns(): void
    {
        $twig = $this->twig();
        $twig->setLoader(new ChainLoader([
            new ArrayLoader(['@NowoTaskBoardBundle/manage/_list_row_cells.html.twig' => '<td>{{ task.title }}</td><td>P</td><td>D</td><td>!</td><td>T</td><td>1</td><td>2</td><td>3</td>']),
            $twig->getLoader(),
        ]));

        $list = $this->listPage($twig);

        self::assertCount(1, $list->filter('.nowo-task-list'));
        self::assertCount(0, $list->filter('.nowo-task-list--gives-way'), 'no header hides over a cell that stays');
        self::assertSame('T', $list->filter('tbody tr')->first()->filter('td')->eq(4)->text());
    }

    /** @param list<TaskCustomField> $customFields */
    private function listPage(Environment $twig, array $customFields = []): Crawler
    {
        return new Crawler($twig->render('@NowoTaskBoardBundle/manage/list.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'priorities'     => ['high'],
            'columnNames'    => ['Todo'],
            'customFields'   => $customFields,
            'filterForm'     => Forms::createFormFactory()->createNamed('', TaskListFilterType::class, null, ['priorities' => ['high'], 'column_names' => ['Todo']])->createView(),
            'dashboardRoute' => null,
        ]));
    }

    public function testTheHostFoldsTheListFiltersWithItsOwnPartial(): void
    {
        $html = $this->twig(null, 'host/_filters_collapse.html.twig', 'issue-filters panel')->render('@NowoTaskBoardBundle/manage/list.html.twig', [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'priorities'     => ['high'],
            'columnNames'    => ['Todo'],
            'filterForm'     => Forms::createFormFactory()->createNamed('', TaskListFilterType::class, null, ['priorities' => ['high'], 'column_names' => ['Todo']])->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringNotContainsString('nowo-task-board-filter-collapse', $html);
        self::assertStringNotContainsString('nowo-task-list__filter-toggle', $html);
        self::assertMatchesRegularExpression('/<form[^>]*class="nowo-ui-filter-bar nowo-task-board-list-filters nowo-task-list__filters issue-filters panel"[^>]*>\s*<div class="host-fold" data-key="nowo-task-board-list-' . $this->board->getId() . '" data-fold-key="nowo-task-board-list-' . $this->board->getId() . '"/', $html);
        self::assertStringContainsString('data-nowo-task-board-list-filter-target="overEstimate"', $html);
    }

    public function testGanttOffersTheScalesAndDrawsTheTimeSpent(): void
    {
        $this->task->addTimeEntry(new TaskTimeEntry($this->task, $this->user, 120, new DateTimeImmutable()));
        $long = new Task($this->board, 'Long', $this->user, dueAt: new DateTimeImmutable('+6 years'));

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/gantt.html.twig', [
            'board'          => $this->board,
            'timeline'       => (new TaskGanttBuilder())->build([$this->task, $long], GanttScale::Months, WeekStart::Sunday),
            'scale'          => GanttScale::Months,
            'scales'         => GanttScale::cases(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('data-week-start="sunday"', $html);
        self::assertStringContainsString('nowo-task-gantt--months', $html);
        self::assertMatchesRegularExpression('/<a[^>]*href="[^"]*scale=months"[^>]*aria-current="[^"]*"/', $html);
        self::assertStringContainsString('data-action="nowo-task-board-gantt#rememberScale"', $html);
        self::assertStringContainsString('href="/tools/task-board/board/' . $this->board->getId() . '/gantt?scale=hours"', $html);
        self::assertStringContainsString('task_board.gantt.clamped_months', $html);
        self::assertStringContainsString('nowo-task-gantt__bar-spent', $html);
        self::assertStringContainsString('{&quot;--nowo-task-spent&quot;:100}', $html);
        self::assertStringContainsString('is-overrun', $html);
        self::assertStringContainsString('task_board.gantt.bar_time', $html);
        self::assertStringNotContainsString(' style="', $html);

        foreach ([GanttScale::Hours, GanttScale::Weeks, GanttScale::Days] as $scale) {
            $html = $this->twig()->render('@NowoTaskBoardBundle/manage/gantt.html.twig', [
                'board'          => $this->board,
                'timeline'       => (new TaskGanttBuilder())->build([$this->task], $scale),
                'scales'         => GanttScale::cases(),
                'dashboardRoute' => null,
            ]);
            self::assertStringContainsString('data-scale="' . $scale->value . '"', $html);
        }
    }

    /**
     * Since 1.15: a subtask opens with its parent path; the start date sits next to the due date; titles are limited.
     */
    public function testSubtaskDetailShowsItsParentsAndTheStartDate(): void
    {
        $story = new Task($this->board, 'Story', $this->user, parent: $this->task);
        $leaf  = new Task($this->board, 'Leaf', $this->user, parent: $story);

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($leaf) + ['panel' => true, 'panelTargetPath' => '/board', 'taskRouteExtra' => ['_target_path' => '/board']]);

        self::assertMatchesRegularExpression('/<nav class="nowo-task-detail__parents"[^>]*>\s*<ol[^>]*>\s*<li><a href="\/tools\/task-board\/task\/' . $this->task->getId() . '" data-task-panel-url="[^"]+">Ship it<\/a><\/li>\s*<li><a [^>]*>Story<\/a><\/li>\s*<li aria-current="page">Leaf<\/li>/', $html);
        self::assertStringContainsString('name="task_form[startAt]"', $html);
        self::assertMatchesRegularExpression('/name="task_form\[title\]"[^>]*maxlength="255"|maxlength="255"[^>]*name="task_form\[title\]"/', $html);

        $page = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($this->task));
        self::assertStringNotContainsString('nowo-task-detail__parents', $page);
    }

    /**
     * Since 1.25.1: the task page (not the panel fragment, which has its own hook) is wrapped in a stable
     * .nowo-task-page element carrying the task id, for integrations such as the TimeTrack browser extension.
     */
    public function testTheTaskPageHasAStableHookForIntegrations(): void
    {
        $page = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($this->task));
        self::assertSame(1, substr_count($page, 'class="nowo-task-page"'));
        self::assertStringContainsString('<div class="nowo-task-page" data-task-id="' . $this->task->getId() . '">', $page);

        $panel = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($this->task) + ['panel' => true, 'panelTargetPath' => '/board', 'taskRouteExtra' => ['_target_path' => '/board']]);
        self::assertStringNotContainsString('nowo-task-page', $panel);
        self::assertStringContainsString('data-task-id="' . $this->task->getId() . '"', $panel);
    }

    public function testLongTitlesAndAStartAfterTheDueDateAreFormErrors(): void
    {
        $form = $this->factory()->create(TaskFormType::class, new TaskFormData(), ['column_choices' => ['Todo' => $this->todo->getId()], 'rich_description' => false, 'tag_input' => false]);
        $form->submit(['title' => str_repeat('x', 256), 'priority' => 'normal', 'startAt' => '2026-11-10', 'dueAt' => '2026-11-01']);

        self::assertFalse($form->isValid());
        self::assertCount(1, $form->get('title')->getErrors());
        self::assertSame('task_board.form.task.start_after_due', $form->get('startAt')->getErrors()[0]->getMessage());

        $ok = $this->factory()->create(TaskFormType::class, new TaskFormData(), ['column_choices' => ['Todo' => $this->todo->getId()], 'rich_description' => false, 'tag_input' => false]);
        $ok->submit(['title' => str_repeat('x', 255), 'priority' => 'normal', 'startAt' => '2026-11-01', 'dueAt' => '2026-11-10']);
        self::assertTrue($ok->isValid(), (string) $ok->getErrors(true));
    }

    /**
     * Since 1.16: comments interleaved with the history, the "Comments / All activity" toggle, mention chips (the
     * viewer's highlighted), the comment box as a combobox, the edit box of the viewer's comment and the counts.
     */
    public function testTaskActivityShowsCommentsAndTheCommentBox(): void
    {
        $task = $this->task;
        $bob  = new TestUser('2', 'bob', 'bob@example.com');
        $task->addChangeHistory(new TaskChangeHistory($task, $this->user, TaskChangeType::Priority, 'normal', 'high'));
        $mine = new TaskComment($task, $this->user, 'Ping @bob@example.com <script>', [['id' => '2', 'label' => 'bob@example.com']]);
        $hers = new TaskComment($task, $bob, 'Thanks @owner@example.com', [['id' => '1', 'label' => 'owner@example.com']]);
        $gone = (new TaskComment($task, $bob, 'gone'))->markDeleted();
        $edit = $this->factory()->create(TaskCommentFormType::class, new TaskCommentFormData('Ping @bob@example.com', '[{"id":"2","label":"bob@example.com"}]'));

        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($task) + [
            'comments'          => [$mine, $hers, $gone],
            'commentForm'       => $this->factory()->create(TaskCommentFormType::class, new TaskCommentFormData())->createView(),
            'commentEditForms'  => [$mine->getId() => $edit->createView()],
            'commentDeletable'  => [$mine->getId() => true, $hers->getId() => false],
            'commentDeleteForm' => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'c'])->createView(),
            'mentionCandidates' => [['id' => '2', 'label' => 'bob@example.com']],
            'viewerId'          => '1',
        ]);

        self::assertStringContainsString('data-controller="nowo-task-board-activity-filter"', $html);
        self::assertStringContainsString('data-filter="comments"', $html);
        self::assertStringContainsString('<span class="nowo-task-mention" data-user-id="2">@bob@example.com</span> &lt;script&gt;', $html);
        self::assertStringContainsString('nowo-task-mention nowo-task-mention--me', $html);
        self::assertMatchesRegularExpression('/class="nowo-task-activity__item nowo-task-comment is-mentioning-me"[^>]*data-comment-id="' . $hers->getId() . '"/', $html);
        self::assertStringContainsString('task_board.comment.deleted', $html);
        self::assertStringContainsString('id="nowo-task-comment-delete-form"', $html);
        self::assertStringContainsString('formaction="/tools/task-board/task/' . $task->getId() . '/comment/' . $mine->getId() . '/delete"', $html);
        self::assertStringNotContainsString('/comment/' . $hers->getId() . '/delete', $html);
        self::assertStringContainsString('id="nowo-task-comment-edit-' . $mine->getId() . '"', $html);
        self::assertMatchesRegularExpression('/role="combobox"[^>]*aria-autocomplete="list"[^>]*aria-expanded="false"[^>]*aria-controls="nowo-task-mention-list-task_comment"/', $html);
        self::assertStringContainsString('role="listbox"', $html);
        self::assertStringContainsString('data-nowo-task-board-mention-candidates-value="[{&quot;id&quot;:&quot;2&quot;,&quot;label&quot;:&quot;bob@example.com&quot;,&quot;badges&quot;:[]}]"', $html);
        // The stream is in time order: the history entry (added first) before the comments.
        self::assertLessThan(strpos($html, 'data-comment-id="' . $mine->getId() . '"'), strpos($html, 'task_board.history.type.priority'));
        self::assertSame(substr_count($html, '<summary'), substr_count($html, 'data-controller="disclosure-icon"'));
        self::assertStringNotContainsString(' style="', $html);

        $board = $this->twig()->render('@NowoTaskBoardBundle/manage/board.html.twig', $this->boardContext(['commentCounts' => [$task->getId() => 2]]));
        self::assertStringContainsString('nowo-task-card__comments', $board);
        $readOnly = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($task) + ['comments' => [$hers], 'commentForm' => null, 'viewerId' => '3']);
        self::assertStringNotContainsString('role="combobox"', $readOnly);
        self::assertStringContainsString('data-filter="comments"', $readOnly);
    }

    public function testTheTaskPageStepsThroughTheBoardAndTheSubtasks(): void
    {
        $done   = $this->board->getColumns()->last();
        $next   = new Task($this->board, 'Next card', $this->user, column: $done);
        $first  = new Task($this->board, 'First sub', $this->user, column: $this->todo, parent: $this->task);
        $second = new Task($this->board, 'Second sub', $this->user, column: $done, parent: $this->task);
        $tasks  = [$this->task, $first, $second, $next];
        $tree   = TaskTree::fromTasks($tasks);

        // The first card of the board: previous disabled, next jumps to the next column, the way into its subtasks.
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($this->task) + [
            'taskTree'       => $tree,
            'taskNavigation' => TaskNavigator::navigate($this->task, $tasks, $tree, null, true),
        ]);
        self::assertStringContainsString('data-controller="nowo-task-board-task-nav"', $html);
        self::assertStringContainsString('data-nowo-task-board-task-nav-keys-value="true"', $html);
        self::assertStringContainsString('<span class="nowo-task-nav__position" aria-live="polite" data-nowo-task-nav-position>task_board.nav.position_column</span>', $html);
        self::assertMatchesRegularExpression('/<span class="nowo-task-nav__step nowo-task-nav__step--previous is-disabled" aria-disabled="true"/', $html);
        self::assertMatchesRegularExpression('/<a\s+class="nowo-task-nav__step nowo-task-nav__step--next"\s+href="\/tools\/task-board\/task\/' . $next->getId() . '"\s+data-nowo-task-board-task-nav-target="next"/', $html);
        self::assertMatchesRegularExpression('/class="nowo-task-nav__first-subtask"\s+href="\/tools\/task-board\/task\/' . $first->getId() . '"/', $html);
        // The subtask rows: title on the left, status badge on the right, no host badge classes.
        self::assertStringContainsString('<span class="nowo-task-subtree__column nowo-task-badge"', $html);
        self::assertStringNotContainsString('bg-secondary-lt', $html);
        // The time left, not a signed deviation.
        self::assertStringContainsString('nowo-task-remaining--left', $html);
        self::assertStringContainsString('task_board.time.left', $html);
        // The estimate is a duration.
        self::assertMatchesRegularExpression('/name="task_form\[estimatedMinutes\]"[^>]*value="1 h 30 min"|value="1 h 30 min"[^>]*name="task_form\[estimatedMinutes\]"/', $html);

        // The list order keeps `from=list` on its links.
        $list = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($first) + [
            'taskTree'       => $tree,
            'taskNavigation' => TaskNavigator::navigate($first, $tasks, $tree, 'list', true),
        ]);
        self::assertStringContainsString('/tools/task-board/task/' . $second->getId() . '?from=list', $list);
        self::assertStringContainsString('task_board.nav.subtask_position', $list);
        self::assertMatchesRegularExpression('/class="nowo-task-nav__parent"\s+href="\/tools\/task-board\/task\/' . $this->task->getId() . '\?from=list"/', $list);

        // A subtask of a board of top-level cards: its siblings take the keys; in the panel only the subtask steps
        // show, opening in the drawer, without keys.
        $nav  = TaskNavigator::navigate($second, $tasks, $tree, null, true);
        $page = $this->twig()->render('@NowoTaskBoardBundle/manage/task.html.twig', $this->taskContext($second) + ['taskTree' => $tree, 'taskNavigation' => $nav]);
        self::assertStringNotContainsString('task_board.nav.position_column', $page);
        self::assertMatchesRegularExpression('/data-nowo-task-board-task-nav-target="previous"\s+data-action="nowo-task-board-task-nav#leave"\s+data-title="First sub"/', $page);
        $panel = $this->twig()->render('@NowoTaskBoardBundle/manage/task_panel.html.twig', $this->taskContext($second) + [
            'taskTree'        => $tree,
            'taskNavigation'  => TaskNavigator::navigate($second, $tasks, $tree, null, false),
            'panel'           => true,
            'panelTargetPath' => '/board',
            'taskRouteExtra'  => ['_target_path' => '/board'],
        ]);
        self::assertStringContainsString('nowo-task-nav nowo-task-nav--panel', $panel);
        // Since 2.5.0 (TB-11b): the public hooks next to the classes.
        $panelNav = (new Crawler($panel))->filter('nav[data-nowo-task-nav-context="panel"]');
        self::assertCount(1, $panelNav->filter('[data-nowo-task-nav="subtasks"]'));
        self::assertCount(0, $panelNav->filter('[data-nowo-task-nav="view"]'));
        self::assertCount(1, $panelNav->filter('[data-nowo-task-nav="subtasks"] [data-nowo-task-nav-position]'));
        self::assertCount(1, (new Crawler($panel))->filter('form#nowo-task-edit-form[data-nowo-task-edit-form]'));
        self::assertCount(1, (new Crawler($html))->filter('nav[data-nowo-task-nav-context="page"] [data-nowo-task-nav="view"]'));
        self::assertStringContainsString('data-nowo-task-board-task-nav-keys-value="false"', $panel);
        self::assertStringNotContainsString('task_board.nav.position_column', $panel);
        self::assertStringContainsString('data-task-panel-url="/tools/task-board/task/' . $first->getId() . '/panel?_target_path=/board"', $panel);
    }

    public function testBoardCardsCarryTheirTitleColumnAndAReadableEstimate(): void
    {
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/_task_card.html.twig', ['task' => $this->task]);

        self::assertStringContainsString('data-title="Ship it"', $html);
        self::assertStringContainsString('data-column-name="Todo"', $html);
        self::assertStringContainsString('1 h 30 min</span>', $html);
        self::assertStringNotContainsString('90m', $html);
    }

    /**
     * Since 3.34.0: the board prints one move URL template and the cards none; audit ZRO-L3: a host whose task_move route
     * has a `taskId` requirement that refuses `__TASK__` gets no template and a data-move-url on every card instead.
     */
    public function testTheMoveUrlIsTheBoardsTemplateUnlessTheRouteRefusesThePlaceholder(): void
    {
        $twig = $this->twig();
        $ext  = $twig->getExtension(TaskBoardTwigExtension::class);
        self::assertSame('/tools/task-board/task/__TASK__/move', $ext->taskPathTemplate('task_move'));
        self::assertFalse($ext->taskPathTemplateRefused('task_move'));
        self::assertStringNotContainsString('data-move-url', $twig->render('@NowoTaskBoardBundle/manage/_task_card.html.twig', ['task' => $this->task]));

        $twig = $this->twig(taskMoveRequirement: '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}');
        $ext  = $twig->getExtension(TaskBoardTwigExtension::class);
        self::assertNull($ext->taskPathTemplate('task_move'));
        self::assertTrue($ext->taskPathTemplateRefused('task_move'));
        // A page that already asked passes the answer down (no per-card check).
        self::assertStringNotContainsString('data-move-url', $twig->render('@NowoTaskBoardBundle/manage/_task_card.html.twig', ['task' => $this->task, 'moveUrlRefused' => false]));
        self::assertStringContainsString('data-move-url="/tools/task-board/task/' . $this->task->getId() . '/move"', $twig->render('@NowoTaskBoardBundle/manage/_task_card.html.twig', ['task' => $this->task]));

        // Without a URL generator there is no template (and nothing is refused).
        $bare = new TaskBoardTwigExtension();
        self::assertNull($bare->taskPathTemplate('task_move'));
        self::assertFalse($bare->taskPathTemplateRefused('task_move'));
    }

    /**
     * Since 3.34.0 (board.cards.menu: shared): the card toggle names the entries the user may use, and the page template
     * leaves the write entries (and their flags) out when the page printed no menu form, exactly as the inline menu.
     *
     * @return iterable<string, array{bool, string, list<string>}>
     */
    public static function sharedMenuForms(): iterable
    {
        yield 'with the form' => [true, 'e,am,ao,s,tg,q,ti,c,ar,d', ['archive', 'ask-question', 'assign', 'copy-link', 'delete', 'due', 'edit', 'open', 'priority', 'status', 'tags', 'timer']];
        yield 'without the form' => [false, 'e,tg,q,c', ['ask-question', 'copy-link', 'edit', 'open', 'tags']];
    }

    /**
     * @param list<string> $entries
     */
    #[DataProvider('sharedMenuForms')]
    public function testTheSharedCardMenuWritesOnlyWithTheMenuForm(bool $ready, string $flags, array $entries): void
    {
        $menu    = new TaskMenu($this->task, edit: true, assignMe: true, unassignMe: false, assignOthers: true, statuses: [$this->todo], priorities: [TaskPriority::Low], dueChoices: ['today'], tags: true, timer: true, copy: true, archive: true, delete: true, askQuestion: true);
        $context = new TaskMenuContext($this->user, $this->board, canEditBoard: true, canManageBoard: true, canManageColumns: true, canEditTask: static fn (): bool => true, copyEnabled: false, timerEnabled: true);
        $twig    = $this->twig();

        $toggle = new Crawler($twig->render('@NowoTaskBoardBundle/manage/_task_menu_toggle.html.twig', ['menu' => $menu, 'task' => $this->task, 'taskMenuFormReady' => $ready]));
        $root   = $toggle->filter('[data-nowo-task-menu-lazy]');
        self::assertSame([$this->task->getId(), $flags], [$root->attr('data-nowo-task-menu-lazy'), $root->attr('data-nowo-task-menu-flags')]);
        self::assertSame($ready ? [$this->todo->getId(), 'high'] : [null, null], [$root->attr('data-column'), $root->attr('data-priority')]);
        self::assertSame('/tools/task-board/task/' . $this->task->getId(), $root->filter('a.nowo-task-menu__toggle')->attr('href'));
        self::assertSame('task_board.menu.label', $root->filter('a.nowo-task-menu__toggle')->attr('aria-label'));

        $page = $twig->render('@NowoTaskBoardBundle/manage/_task_menu_shared.html.twig', ['board' => $this->board, 'sharedLists' => $ready, 'menuItems' => true, 'menuContext' => $context, 'taskMenuFormReady' => $ready, 'taskContextMenu' => true]);
        $html = (new Crawler($page))->filter('template#nowo-task-menu-items')->html();
        $all  = (new Crawler($page))->filter('template')->each(static fn (Crawler $t): string => $t->html());
        // The status / priority / due lists come from the other template, put in the slot by task-board.js.
        $built = new Crawler('<div>' . implode('', $all) . '</div>');
        $names = array_values(array_unique($built->filter('[data-nowo-task-menu]')->each(static fn (Crawler $n): string => (string) $n->attr('data-nowo-task-menu'))));
        sort($names);
        self::assertSame($entries, $names);
        self::assertSame($ready ? 5 : 0, (new Crawler($html))->filter('button[form="nowo-task-menu-form"]')->count());
        self::assertSame($ready ? 1 : 0, (new Crawler($html))->filter('[data-nowo-task-menu-shared="__TASK__"][data-nowo-task-menu-flag="s"]')->count());
        self::assertStringContainsString('data-nowo-ui-context-menu-source', $html);
        // Duplicate and Move need move.enabled (their routes exist only then): left out here, whatever the card's flags.
        self::assertStringNotContainsString('data-nowo-task-menu="duplicate"', $html);
        self::assertStringContainsString('href="/tools/task-board/task/__TASK__#nowo-task-edit-form"', $html);
        self::assertStringContainsString('data-nowo-ui-clipboard-text="http://localhost/tools/task-board/task/__TASK__"', $html);
        self::assertStringNotContainsString($this->task->getId(), $html);
    }

    /**
     * @return array<string, mixed>
     */
    private function taskContext(Task $task): array
    {
        return [
            'task'             => $task,
            'taskForm'         => $this->taskForm(TaskFormData::class, false)->createView(),
            'subtaskForm'      => $this->taskForm(TaskFormData::class, true)->createView(),
            'columnNavigation' => (new TaskManager($this->createMock(TaskRepositoryInterface::class), new TaskChangeRecorder()))->getColumnNavigation($task),
            'priorities'       => TaskPriority::cases(),
            'dashboardRoute'   => null,
        ] + $this->taskActionForms($task);
    }

    public function testIndexOffersTheColumnSetsForANewBoard(): void
    {
        $set  = new ColumnSet('Kanban');
        $html = $this->twig()->render('@NowoTaskBoardBundle/manage/index.html.twig', [
            'page'           => new ListPage(new PageHeader('task_board.index.title'), [new Column('name')], [], empty: new EmptyState('task_board.index.no_boards'), bundle: TaskBoardPages::BUNDLE, layout: 'layout.html.twig'),
            'canCreateBoard' => true,
            'boards'         => [],
            'boardForm'      => $this->factory()->create(TaskBoardFormType::class, new TaskBoardFormData(), ['column_set_choices' => ['Kanban' => $set->getId()]])->createView(),
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('name="task_board_form[columnSetId]"', $html);
        self::assertStringContainsString('task_board.form.board.default_columns', $html);
        self::assertStringContainsString('task_board.index.no_boards', $html);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function boardContext(array $extra): array
    {
        return $extra + [
            'board'          => $this->board,
            'tasks'          => [$this->task],
            'columnForm'     => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'editColumnForm' => $this->factory()->create(BoardColumnFormType::class, new BoardColumnFormData())->createView(),
            'taskForm'       => $this->factory()->create(TaskFormType::class, new TaskFormData(columnId: $this->todo->getId()), [
                'column_choices'   => ['Todo' => $this->todo->getId()],
                'rich_description' => false,
                'tag_input'        => false,
            ])->createView(),
            'dashboardRoute' => null,
        ];
    }

    public function testImportPageRenders(): void
    {
        $importForm = $this->factory()->create(TaskImportFormType::class, new TaskImportFormData())->createView();
        $html       = $this->twig()->render('@NowoTaskBoardBundle/manage/import.html.twig', [
            'page'           => new FormPage(new PageHeader('Roadmap'), $importForm, bundle: TaskBoardPages::BUNDLE, layout: 'layout.html.twig'),
            'board'          => $this->board,
            'importForm'     => $importForm,
            'dashboardRoute' => null,
        ]);

        self::assertStringContainsString('Roadmap', $html);
        // Since 1.18: the help modal says what each format imports, with the own format's columns and examples.
        self::assertStringContainsString('data-nowo-ui-dialog-open="nowo-task-import-help-board-' . $this->board->getId() . '"', $html);
        self::assertStringContainsString('task_board.import.help.intro_board', $html);
        self::assertStringContainsString('task_board.import.help.col_depends_on', $html);
        self::assertStringContainsString('task_board.import.help.source_trello_json', $html);
        self::assertStringContainsString('id,parent,title,status,start,due,estimate,depends_on', $html);
        self::assertStringContainsString('value="taskboard_csv"', $html);
        $this->assertDialogAnatomy($html, 1);
    }

    /**
     * @param class-string<TaskFormData> $dataClass
     *
     * @return FormInterface<TaskFormData>
     */
    private function taskForm(string $dataClass, bool $compact): FormInterface
    {
        $data = $compact ? new $dataClass() : new $dataClass(
            title: $this->task->getTitle(),
            description: $this->task->getDescription(),
            priority: $this->task->getPriority(),
            columnId: $this->task->getColumn()?->getId(),
            estimatedMinutes: $this->task->getEstimatedMinutes(),
            dueAt: $this->task->getDueAt(),
            tags: $this->task->getTags(),
            color: $this->task->getColor(),
        );

        return $this->factory()->create(TaskFormType::class, $data, [
            'column_choices'   => ['Todo' => $this->todo->getId()],
            'compact'          => $compact,
            'rich_description' => false,
            'tag_input'        => false,
        ]);
    }

    /**
     * Form views the controller always passes to manage/task.html.twig (REQ-TWIG-005).
     *
     * @return array<string, mixed>
     */
    private function taskActionForms(Task $task): array
    {
        $memberRemoveForms = [];
        foreach ($task->getMembers() as $member) {
            $memberRemoveForms[$member->getId()] = $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'm' . $member->getId()])->createView();
        }

        return [
            'advanceForm'       => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'a'])->createView(),
            'linkRemoveForm'    => $this->factory()->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => 'l'])->createView(),
            'priorityForm'      => $this->factory()->createNamed('', TaskPriorityFormType::class, ['priority' => $task->getPriority()->value])->createView(),
            'memberRemoveForms' => $memberRemoveForms,
        ];
    }

    private function factory(): FormFactoryInterface
    {
        $profile = [
            'translation_domain' => 'NowoTaskBoardBundle',
            'defaults'           => ['attr' => [], 'row_attr' => []],
            'field_types'        => [],
        ];
        $merger = new FormOptionsMerger(['default' => $profile, 'task_board' => $profile], 'default', new ConstraintDefinitionFactory());
        $types  = [new TaskFormType(), new TaskLinkFormType(), new BoardColumnFormType(), new TaskBoardFormType(), new TaskImportFormType(), new ColumnSetFormType(), new ColumnSetApplyFormType()];
        foreach ($types as $type) {
            $type->setFormOptionsMerger($merger);
        }

        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            // Since 2.12.0: FormKit's `switch` checkbox option (the Log time dialog's Billable switch).
            ->addTypeExtension(new SwitchExtension())
            ->addTypes($types)
            ->getFormFactory();
    }

    /**
     * Since 1.26 (dialog rule v2): every native dialog has the header (title, ×), a body, and the footer outside the
     * body as its last child; at most one primary, the last button; a footer submit names a form of its dialog.
     */
    private function assertDialogAnatomy(string $html, int $expected): void
    {
        $dialogs = (new Crawler($html))->filter('dialog.nowo-task-dialog--native');
        self::assertCount($expected, $dialogs);

        foreach ($dialogs as $dialog) {
            $children = [];
            foreach ($dialog->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $children[] = $child;
                }
            }
            self::assertGreaterThanOrEqual(3, count($children));
            $header = new Crawler($children[0]);
            $footer = new Crawler($children[count($children) - 1]);
            self::assertStringContainsString('nowo-ui-dialog__header', (string) $header->attr('class'));
            self::assertCount(1, $header->filter('.nowo-ui-dialog__title'));
            self::assertCount(1, $header->filter('button.nowo-ui-dialog__close'));
            self::assertCount(1, (new Crawler($dialog))->filter('.nowo-task-dialog__body'));
            self::assertStringContainsString('nowo-task-dialog__footer', (string) $footer->attr('class'));

            $buttons   = $footer->filter('button');
            $primaries = $footer->filter('.nowo-ui-btn--primary, .nowo-ui-btn--danger-solid');
            self::assertGreaterThanOrEqual(1, $buttons->count());
            self::assertLessThanOrEqual(1, $primaries->count());
            if ($primaries->count() === 1) {
                self::assertSame($buttons->last()->getNode(0), $primaries->getNode(0));
            }
            foreach ($buttons as $button) {
                self::assertInstanceOf(DOMElement::class, $button);
                if ($button->getAttribute('type') === 'submit') {
                    self::assertCount(1, (new Crawler($dialog))->filter('form#' . $button->getAttribute('form')));
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $extra named arguments of the Twig extension (e.g. `boardFitViewport: true`)
     */
    private function twig(?TaskObjectLinkResolver $linkResolver = null, ?string $filtersCollapse = null, string $filtersFormClass = '', array $extra = [], ?string $taskMoveRequirement = null): Environment
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => TestUser::class]]);
        /** @var array<string, array{path: string, name: string}> $routes */
        $routes     = $config['routes'];
        $collection = (new TaskBoardRouteLoader($routes, ''))->load('.', 'nowo_task_board');
        if ($taskMoveRequirement !== null) {
            $collection->get('nowo_task_board_task_move')?->setRequirement('taskId', $taskMoveRequirement);
        }

        $filesystem = new FilesystemLoader([self::VENDOR . '/symfony/twig-bridge/Resources/views/Form']);
        $filesystem->addPath(self::VIEWS, 'NowoTaskBoardBundle');
        $filesystem->addPath(self::VENDOR . '/nowo-tech/ui-kit-bundle/src/Resources/views', 'NowoUiKitBundle');

        $loader = new ChainLoader([
            new ArrayLoader([
                'host/_filters_collapse.html.twig' => '<div class="host-fold" data-key="{{ key }}" data-fold-key="{{ fold_key }}" data-fields="{{ form|length }}"></div>',
                // Since 3.0.0: a host layout that renders the UiKit canonical blocks (the 2.x bridge for older layouts is gone).
                'layout.html.twig' => '<title>{% block nowo_ui_document_title %}{% endblock %}</title>{% block nowo_ui_styles %}<link rel="stylesheet" href="{{ asset(\'css/nowo-ui.css\', \'nowo_ui_kit\') }}">{{ nowo_ui_tokens() }}{% endblock %}{% block nowo_ui_head %}{% endblock %}'
                    . '<main class="{% block container_class %}{% endblock %}"><div class="{{ nowo_ui_class(\'content\', nowo_ui_bundle|default(null)) }}"{% if nowo_ui_bundle|default(null) %} data-nowo-ui-bundle="{{ nowo_ui_bundle }}"{% endif %}>'
                    . '{% block nowo_ui_page_header %}{% endblock %}{% block nowo_ui_flashes %}{{ include(nowo_ui_partial(\'flashes\', nowo_ui_bundle|default(null)), {bundle: nowo_ui_bundle|default(null)}) }}{% endblock %}{% block nowo_ui_content %}{% endblock %}</div>'
                    . '{% block nowo_ui_modals %}{% endblock %}</main>{% block nowo_ui_scripts %}{{ include(nowo_ui_partial(\'scripts\', nowo_ui_bundle|default(null))) }}{% endblock %}',
            ]),
            $filesystem,
        ]);

        $twig   = new Environment($loader, ['strict_variables' => true, 'debug' => true]);
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine),
        ]));
        $twig->addExtension(new FormExtension());
        // Since 3.34.0: the member privacy filter and function of the member label.
        $twig->addExtension(new TaskMemberPrivacyTwigExtension());
        // Since 3.34.1: the related tasks of the Dependencies section and the activity.
        $twig->addExtension($this->taskRelationsExtension());
        $twig->addExtension(new TaskBoardTwigExtension($routes, $linkResolver ?? new TaskObjectLinkResolver(), $filtersCollapse, $filtersFormClass, ...$extra, pages: new TaskBoardPages('layout.html.twig'), urls: new UrlGenerator($collection, new RequestContext())));
        $twig->addExtension(new ThemeExtension(new Theme()));
        // Since 3.20.0: UiKit 2.84's header actions slot (no provider here: nothing is printed).
        $twig->addExtension(new HeaderSlotExtension(new HeaderActionsRegistry()));
        // Since 2.22.0: the task menus (no user here: the pages print none).
        $twig->addExtension(new TaskMenuTwigExtension());
        // Since 3.8.0: the host sections and tabs of the task page (none here).
        $twig->addExtension(new TaskHostSectionsTwigExtension());
        // The task page's scaffold reads it; the pages with a model of their own pass theirs.
        $twig->addGlobal('page', new ShowPage(new PageHeader('Task'), bundle: TaskBoardPages::BUNDLE, layout: 'layout.html.twig'));
        $twig->addExtension(new RoutingExtension(new UrlGenerator($collection, new RequestContext())));
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path, ?string $package = null): string => '/assets/' . $path));
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('success', 'task_board.flash.task_updated');
        $request = new Request();
        $request->setSession($session);
        $requestStack = new RequestStack();
        $requestStack->push($request);
        $app = new AppVariable();
        $app->setRequestStack($requestStack);
        // UiKit 2.90 reads app.debug in the tree partial; a bare AppVariable throws until debug is set.
        $app->setDebug(false);
        $twig->addGlobal('app', $app);
        $twig->addFunction(new TwigFunction('csrf_token', static fn (string $id): string => 'token-' . $id));

        return $twig;
    }
}
