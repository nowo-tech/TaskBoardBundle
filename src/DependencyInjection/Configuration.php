<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\DependencyInjection;

use DateTimeZone;
use Nowo\TaskBoardBundle\Assignee\TaskAssigneePolicyInterface;
use Nowo\TaskBoardBundle\Board\BoardScopeProviderInterface;
use Nowo\TaskBoardBundle\Board\BoardTenantLabelProviderInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotationProviderInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarEventSourceInterface;
use Nowo\TaskBoardBundle\Comment\TaskCommentCauseTextInterface;
use Nowo\TaskBoardBundle\Comment\TaskMentionCandidatesProviderInterface;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructurePolicyInterface;
use Nowo\TaskBoardBundle\Gantt\WeekStartResolverInterface;
use Nowo\TaskBoardBundle\History\TaskChangeCauseTextInterface;
use Nowo\TaskBoardBundle\Import\Support\DelimitedTableParser;
use Nowo\TaskBoardBundle\Import\Support\JsonImportGuard;
use Nowo\TaskBoardBundle\Import\TaskImportOrchestrator;
use Nowo\TaskBoardBundle\Member\DoctrineMemberCardDirectory;
use Nowo\TaskBoardBundle\Member\MemberBadgeProviderInterface;
use Nowo\TaskBoardBundle\Member\MemberCardDirectoryInterface;
use Nowo\TaskBoardBundle\Move\TaskBoardTargetIdsInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardScopeProviderInterface;
use Nowo\TaskBoardBundle\Provenance\WriteProvenanceProviderInterface;
use Nowo\TaskBoardBundle\Question\TaskQuestionDecisionPublisherInterface;
use Nowo\TaskBoardBundle\Question\TaskQuestionExternalAnswerInterface;
use Nowo\TaskBoardBundle\Question\TaskQuestionRecipientResolverInterface;
use Nowo\TaskBoardBundle\Repository\BoardCardRepositoryInterface;
use Nowo\TaskBoardBundle\Search\TaskTextSearchInterface;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Nowo\TaskBoardBundle\Section\TaskTab;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessBatchInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardDeleteContinuationInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeHostStoreInterface;
use Nowo\TaskBoardBundle\Support\ChannelIcons;
use Nowo\TaskBoardBundle\Support\ColumnIcon;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveInterface;
use Nowo\TaskBoardBundle\Sync\Field\SyncFieldType;
use Nowo\TaskBoardBundle\Sync\File\HostAllowlist;
use Nowo\TaskBoardBundle\Sync\File\RemoteFileFetcher;
use Nowo\TaskBoardBundle\Sync\Hook\ImportedTimeEntryReceiverInterface;
use Nowo\TaskBoardBundle\Sync\Hook\PeopleInvitationInterface;
use Nowo\TaskBoardBundle\Sync\Hook\ProviderCredentialSourceInterface;
use Nowo\TaskBoardBundle\Sync\Hook\SyncPersonDirectoryInterface;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanRunnerInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\ClickUpTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloTaskProvider;
use Nowo\TaskBoardBundle\Template\TaskTemplatePermissionInterface;
use Nowo\TaskBoardBundle\Tenancy\FirstBoardProvisioningInterface;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantResolverInterface;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionRequirementsInterface;
use Nowo\TaskBoardBundle\Transition\HumansOnlyColumnTransitionPolicy;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashPurgePermissionInterface;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashRetentionInterface;
use Nowo\TaskBoardBundle\User\TaskBoardUserDirectoryInterface;
use Nowo\TaskBoardBundle\View\BoardCardView;
use Nowo\TaskBoardBundle\View\TaskBoardColumnWidthPreferenceInterface;
use Nowo\TaskBoardBundle\View\TaskBoardDefaultViewPolicyInterface;
use Nowo\UiKitBundle\Form\EmojiPickerType;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

use function array_column;
use function array_filter;
use function array_key_exists;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;
use function preg_match;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;

use const ARRAY_FILTER_USE_BOTH;

/**
 * Configuration tree for TaskBoardBundle.
 */
final class Configuration implements ConfigurationInterface
{
    private const PACKAGE = 'nowo-tech/task-board-bundle';

    public const ALIAS = 'nowo_task_board';

    /** @var list<string> Host CSS stacks the removed templates.css_framework accepted (REQ-UI-001; unused since 3.0.0, kept). */
    public const CSS_FRAMEWORKS = [
        'bootstrap',
        'bootstrap4',
        'bootstrap5',
        'tailwind',
        'foundation',
        'custom',
        'tabler',
        'none',
    ];

    /** Shape of a column icon name (`<set>:<name>`, since 1.11). */
    public const ICON_PATTERN = '/^[a-z0-9-]+:[a-z0-9-]+$/D';

    /** Default `board.max_tasks` (since 1.21). */
    public const DEFAULT_MAX_TASKS = 500;

    /** Since 3.24.0 (TB-IMPORT-HOST): the values of `web_ui.import_dialog.actions_order`. */
    public const IMPORT_DIALOG_ACTIONS_ORDERS = ['primary_first', 'cancel_first'];

    /** Since 3.33.0 (TB-HEADER-FORM): the values of `web_ui.add_task.layout`. */
    public const ADD_TASK_LAYOUTS = ['classic', 'grouped'];

    /** Since 3.33.0 (TB-HEADER-FORM): the values of `board.add_column_display` (UiKit's `display` vocabulary). */
    public const ADD_COLUMN_DISPLAYS = ['icon', 'icon_text'];

    /** Since 3.33.0 (TB-HEADER-FORM): the values of `board.description_placement` (`none` since 3.35.0, TB-DESC-NONE). */
    public const DESCRIPTION_PLACEMENTS = ['header', 'content', 'none'];

    /** @var list<string> Curated Tabler icons of `board.column_icons` (since 1.11). */
    public const DEFAULT_COLUMN_ICONS = [
        'tabler:circle',
        'tabler:circle-dashed',
        'tabler:circle-check',
        'tabler:check',
        'tabler:x',
        'tabler:inbox',
        'tabler:list-check',
        'tabler:player-play',
        'tabler:progress',
        'tabler:hourglass',
        'tabler:clock',
        'tabler:calendar',
        'tabler:eye',
        'tabler:message-circle',
        'tabler:user',
        'tabler:bug',
        'tabler:flame',
        'tabler:alert-triangle',
        'tabler:flag',
        'tabler:star',
        'tabler:bulb',
        'tabler:code',
        'tabler:git-pull-request',
        'tabler:git-merge',
        'tabler:test-pipe',
        'tabler:rocket',
        'tabler:package',
        'tabler:lock',
        'tabler:ban',
        'tabler:archive',
    ];

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(self::ALIAS);
        $root        = $treeBuilder->getRootNode();

        // Since 3.0.0: the options removed in 3.0 fail with what to set instead (not only "Unrecognized option").
        $root
            ->beforeNormalization()
                ->ifArray()
                ->then(static fn (array $config): array => self::refuseRemovedOptions($config))
            ->end();
        $this->addUserDirectoryToFirewallSections($root);
        $this->addApiSection($root);
        $this->addClientApiAndPersonalDataSections($root);
        $this->addSecuritySection($root);
        $this->addRoutesSection($root);
        $this->addWebUiSection($root);
        $this->addTemplatesSection($root);
        $this->addDatabaseToTenancySections($root);
        $this->addSearchToMemberBadgeProviderSections($root);
        $this->addWriteProvenanceProviderToAssigneeProviderSections($root);
        $this->addBoardSection($root);
        $this->addTaskPanelToImportSections($root);
        $this->addCommentsToCalendarSections($root);
        $this->addMultiBoardToTaskTemplatesSections($root);
        $this->addTaskQuestionsToRestructureSections($root);
        $this->addSyncSection($root);

        return $treeBuilder;
    }

    /**
     * Since 3.0.0: the options deprecated in 1.x / 2.x and removed in 3.0 => what to do instead.
     */
    public const REMOVED_OPTIONS = [
        'firewall'                => 'it had no effect since 1.7: protect the manage routes with your own firewall and access_control in security.yaml',
        'templates.layout'        => 'set "nowo_task_board.web_ui.layout_template" (a layout that renders the UiKit canonical blocks)',
        'templates.css_framework' => 'it was ignored since 2.0: set "nowo_ui_kit.css_framework"',
    ];

    /**
     * Since 3.0.0: refuses an option removed in 3.0, naming its replacement.
     *
     * @param array<mixed> $config
     *
     * @throws InvalidConfigurationException when the configuration sets a removed option
     *
     * @return array<mixed>
     */
    public static function refuseRemovedOptions(array $config): array
    {
        $templates = is_array($config['templates'] ?? null) ? $config['templates'] : [];
        foreach (self::REMOVED_OPTIONS as $path => $instead) {
            $set = match ($path) {
                'firewall' => array_key_exists('firewall', $config),
                default    => array_key_exists(substr($path, strlen('templates.')), $templates),
            };
            if ($set) {
                throw new InvalidConfigurationException(sprintf('The option "nowo_task_board.%s" was removed in 3.0: %s (see UPGRADING.md "To 3.0.0").', $path, $instead));
            }
        }

        return $config;
    }

    /**
     * Adds the `user_directory` to `firewall` settings.
     */
    private function addUserDirectoryToFirewallSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->scalarNode('user_directory')
                    ->defaultNull()
                    ->info('Since 2.15.0: service id of a ' . TaskBoardUserDirectoryInterface::class . ' (finds a host user by id). Required with database.user_reference: id.')
                ->end()
                ->scalarNode('user_class')
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('table_prefix')
                    ->defaultValue('task_board_')
                ->end()
                ->scalarNode('team_membership_resolver')
                    ->defaultNull()
                ->end()
                ->scalarNode('route_prefix')
                    ->defaultValue('')
                ->end()
                ->scalarNode('dashboard_route')
                    ->defaultNull()
                ->end()
            ->end();
    }

    /**
     * Adds the `api` section.
     */
    private function addApiSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('api')
                    ->info('Since 2.2.0 (spec 213): a REST API shaped like ClickUp API v2. Off: no route, service, listener or table. See docs/API.md.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->booleanNode('machine_may_tighten_humans_only')->defaultTrue()->info('Since 3.10.0 (Beacon 2026-12-01): an api / mcp caller may set humans_only on a column (create, or false to true on update), never clear it. false: the 3.9 rule (any humans_only change by api / mcp is 403 STATUS_HUMANS_ONLY).')->end()
                        ->scalarNode('prefix')
                            ->defaultValue('/api/tasks')
                            ->info('Base path of the API. Not affected by route_prefix or the tenant copies.')
                            ->validate()
                                ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || preg_match('#^(/[A-Za-z0-9._-]+)+$#D', $prefix) !== 1)
                                ->thenInvalid('api.prefix must be a path such as /api/tasks, without a trailing slash.')
                            ->end()
                        ->end()
                        ->booleanNode('host_decides_access')
                            ->defaultFalse()
                            ->info('With security.resource_scoping: false every board is open unless a listener denies it. true says the host has those listeners: without it the API refuses to build.')
                        ->end()
                        ->booleanNode('quota_listener_required')
                            ->defaultTrue()
                            ->info('Board and task creates through the API are refused unless a listener answers QUOTA_CHECK. false: a host with no plan limits.')
                        ->end()
                        ->integerNode('max_body_bytes')->defaultValue(1048576)->min(1024)->info('The largest JSON body.')->end()
                        ->booleanNode('lists_include_folders')->defaultFalse()->info('Since 2.19.0: whether GET /v2/space/{id}/list lists the boards in folders too by default (false: folderless only, as ClickUp; a request overrides it with include_folders=true|false).')->end()
                        ->arrayNode('hooks')
                            ->info('Service ids. Without them every default denies.')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('authenticator')->defaultNull()->info('Required with enabled: Api\\Hook\\TaskApiAuthenticatorInterface.')->end()
                                ->scalarNode('rate_limiter')->defaultNull()->info('Api\\Hook\\TaskApiRateLimiterInterface. null: every request 429.')->end()
                                ->scalarNode('plan_gate')->defaultNull()->info('Api\\Hook\\TaskApiPlanGateInterface. null: 403 PLAN_001.')->end()
                                ->scalarNode('workspace')->defaultNull()->info('Api\\Hook\\TaskApiWorkspaceInterface. null: every board 404.')->end()
                                ->scalarNode('users')->defaultNull()->info('Api\\Hook\\TaskApiUsersInterface. null: nobody is known.')->end()
                                ->scalarNode('comment_edit_policy')->defaultNull()->info('Since 2.16.0: Api\\Hook\\TaskApiCommentEditPolicyInterface, who may edit a comment through PUT /v2/comment/{id}. null: its author only.')->end()
                                ->scalarNode('members')->defaultNull()->info('Since 2.16.0: Api\\Hook\\TaskApiMembersInterface, the members of a team (/v2/team, /v2/team/{id}/member). null: none.')->end()
                                ->scalarNode('time_entries')->defaultNull()->info('Api\\Hook\\TaskApiTimeEntriesInterface. null: 403 TIME_001.')->end()
                                ->scalarNode('attachments')->defaultNull()->info('Api\\Hook\\TaskApiAttachmentsInterface. null: 403 FILE_001.')->end()
                                ->scalarNode('idempotency_store')->defaultNull()->info('Api\\Hook\\TaskApiIdempotencyStoreInterface.')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Since 3.4.0: the `client_api` section (Beacon Desktop's tasks module, `/task-board/v1`) and `personal_data` (the
     * UserKit export section `task_board`).
     */
    private function addClientApiAndPersonalDataSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('client_api')
                    ->info('Since 3.4.0: the versioned client API for a first-party app (Beacon Desktop), <prefix>/v1, over the Task API\'s operations. Off: no route, service or listener. Needs api.enabled. See docs/CLIENT-API.md.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('principal_resolver')->defaultNull()->info('Service id of a ClientApi\Contract\TaskClientPrincipalResolverInterface. null: the client API is off (no route).')->end()
                        ->scalarNode('context_policy')->defaultNull()->info('Service id of a ClientApi\Contract\TaskClientContextPolicyInterface. Required with principal_resolver.')->end()
                        ->scalarNode('reference_resolver')->defaultNull()->info('Service id of a ClientApi\Contract\TaskClientReferenceResolverInterface (tokens/1 references). null: every reference reads visible: false.')->end()
                        ->scalarNode('link_visibility')->defaultNull()->info('Service id of a Link\TaskObjectLinkVisibilityInterface. null: every host-object link reads visible: false in the client API.')->end()
                        ->scalarNode('file_resolver')->defaultNull()->info('Service id of a ClientApi\Contract\TaskClientFileResolverInterface (tokens/1 images). null: every image reads visible: false. Since 3.10.0, when it also implements TaskClientFileUrlResolverInterface, GET <prefix>/v1/tasks/{id}/files/{fileId} answers a signed URL.')->end()
                        ->scalarNode('web_url_resolver')->defaultNull()->info('Since 3.20.0: service id of a ClientApi\Contract\TaskBoardWebUrlResolverInterface: the absolute https `webUrl` of boards, tasks and comments in the application\'s web UI. null: the bundle\'s own board and task pages (routes.board, routes.task). See docs/CLIENT-API.md.')->end()
                        ->scalarNode('source_link')->defaultNull()->info('Service id of a ClientApi\Contract\TaskClientSourceLinkInterface (POST tasks with source). null: source is 400 invalid_field.')->end()
                        ->scalarNode('realtime')->defaultNull()->info('Since 3.10.0: service id of a ClientApi\Contract\TaskClientRealtimeInterface: GET <prefix>/v1/realtime answers a subscribe-only Mercure JWT for /nowo-task-board/users/<publicId> (at most 900 s). null: 404, me.features.realtime false.')->end()
                        ->scalarNode('token_revoker')->defaultNull()->info('Since 3.7.0: service id of a ClientApi\Contract\TaskClientTokenRevokerInterface: POST <prefix>/v1/logout revokes the presented token (only it). null: logout still answers 204, but only the client forgets the token (me.features.serverLogout false). Needs principal_resolver.')->end()
                        ->scalarNode('file_scheme')->defaultNull()->info('The URL scheme of the host\'s files in Markdown images (Beacon: beacon-file). null: no image is a host file.')
                            ->validate()
                                ->ifTrue(static fn (mixed $scheme): bool => $scheme !== null && (!is_string($scheme) || preg_match('/^[a-z][a-z0-9+.-]{0,31}$/D', $scheme) !== 1))
                                ->thenInvalid('client_api.file_scheme must be a URL scheme such as beacon-file.')
                            ->end()
                        ->end()
                        ->scalarNode('prefix')
                            ->defaultValue('/api/task-board')
                            ->info('Base path; the routes are under <prefix>/v1 (house rule /<segment>/v<N>).')
                            ->validate()
                                ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || preg_match('#^(/[A-Za-z0-9._-]+)+$#D', $prefix) !== 1)
                                ->thenInvalid('client_api.prefix must be a path such as /api/task-board, without a trailing slash.')
                            ->end()
                        ->end()
                        ->scalarNode('context_header')
                            ->defaultValue('X-Beacon-Context')
                            ->info('The request header naming the context (personal, org:<uuid>).')
                            ->validate()
                                ->ifTrue(static fn (mixed $header): bool => !is_string($header) || preg_match('/^[A-Za-z][A-Za-z0-9-]{0,63}$/D', $header) !== 1)
                                ->thenInvalid('client_api.context_header must be an HTTP header name.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('change_publisher')->defaultNull()->info('Since 3.10.0: service id of a Realtime\TaskBoardChangePublisherInterface: the committed task changes of each request, command or message (ids only, batched, after the unit of work). null: nothing is collected.')->end()
                ->arrayNode('personal_data')
                    ->info('Since 3.4.0: the personal-data export (PersonalData\TaskBoardPersonalDataExporterInterface, always registered).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('user_kit')->defaultTrue()->info('Register the UserKit export section task_board when nowo-tech/user-kit-bundle is installed (default true: automatic). false when your application calls TaskBoardPersonalDataExporterInterface itself. Without UserKit nothing is registered.')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `security` section.
     */
    private function addSecuritySection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('security')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('access_checker')
                            ->defaultNull()
                        ->end()
                        ->arrayNode('access_roles')
                            ->scalarPrototype()->end()
                            ->defaultValue(['ROLE_USER'])
                        ->end()
                        ->arrayNode('create_roles')
                            ->scalarPrototype()->end()
                            ->defaultValue(['ROLE_USER'])
                        ->end()
                        ->arrayNode('list_roles')
                            ->scalarPrototype()->end()
                            ->defaultValue(['ROLE_USER'])
                        ->end()
                        ->booleanNode('allow_unauthenticated')
                            ->defaultFalse()
                        ->end()
                        ->booleanNode('resource_scoping')
                            ->info('Restrict boards/tasks to their creator, team members, task members and manage_roles (IDOR protection).')
                            ->defaultTrue()
                        ->end()
                        ->arrayNode('manage_roles')
                            ->info('Roles that can view and edit every board regardless of ownership or team.')
                            ->scalarPrototype()->end()
                            ->defaultValue(['ROLE_ADMIN'])
                        ->end()
                        ->scalarNode('access_batch')
                            ->defaultNull()
                            ->info('Since 3.35.0: service id of a ' . TaskBoardAccessBatchInterface::class . ' that decides the view / edit access to many tasks of a board in one call (the List and board menus, the remote pickers): its answer is final for the ids asked (deny by default). null = one TASK_ACCESS_CHECK per task, as before (the board verdict is kept for the request).')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `index` to `task_advance` settings.
     */
    private function addRoutesIndexToTaskAdvanceSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('index')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_index')->end()
                    ->end()
                ->end()
                ->arrayNode('board')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board')->end()
                    ->end()
                ->end()
                ->arrayNode('list')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/list')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_list')->end()
                    ->end()
                ->end()
                ->arrayNode('gantt')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/gantt')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_gantt')->end()
                    ->end()
                ->end()
                ->arrayNode('task')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task')->end()
                    ->end()
                ->end()
                ->arrayNode('board_create')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/create')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_create')->end()
                    ->end()
                ->end()
                ->arrayNode('task_create')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/create')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_create')->end()
                    ->end()
                ->end()
                ->arrayNode('task_move')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/move')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_move')->end()
                    ->end()
                ->end()
                // Since 3.27.0 (Beacon minor B): the "Move task" dialog of a column whose transition requires fields.
                ->arrayNode('task_transition')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/transition')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_transition')->end()
                    ->end()
                ->end()
                ->arrayNode('task_advance')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/advance')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_advance')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `task_link` to `column_update` settings.
     */
    private function addRoutesTaskLinkToColumnUpdateSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('task_link')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/link')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_link')->end()
                    ->end()
                ->end()
                ->arrayNode('task_link_update')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/link/{linkId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_link_update')->end()
                    ->end()
                ->end()
                ->arrayNode('task_link_remove')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/link/{linkId}/remove')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_link_remove')->end()
                    ->end()
                ->end()
                ->arrayNode('task_member')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/member')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_member')->end()
                    ->end()
                ->end()
                ->arrayNode('task_member_remove')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/member/{memberId}/remove')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_member_remove')->end()
                    ->end()
                ->end()
                ->arrayNode('task_subtask')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/subtask')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_subtask')->end()
                    ->end()
                ->end()
                ->arrayNode('task_priority')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/priority')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_priority')->end()
                    ->end()
                ->end()
                ->arrayNode('column_create')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_create')->end()
                    ->end()
                ->end()
                ->arrayNode('column_update')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column/{columnId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_update')->end()
                    ->end()
                ->end()
                ->arrayNode('task_new')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/task/new')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_new')->end()
                    ->end()
                ->end()
                ->arrayNode('column_new')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column/new')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_new')->end()
                    ->end()
                ->end()
                ->arrayNode('column_edit')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column/{columnId}/edit')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_edit')->end()
                    ->end()
                ->end()
                // Since 3.34.0 (TB-BOARD-ALL-TASKS): the next cards of a column (board.cards.progressive).
                ->arrayNode('board_column_cards')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column/{columnId}/cards')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_column_cards')->end()
                    ->end()
                ->end()
                // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the tasks the remote pickers offer (board.views.query auto).
                ->arrayNode('task_choices')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/api/taskboard/v1/board/{boardId}/task-choices')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_choices')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `column_reorder` to `task_comment_edit` settings.
     */
    private function addRoutesColumnReorderToTaskCommentEditSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('column_reorder')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/columns/reorder')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_reorder')->end()
                    ->end()
                ->end()
                ->arrayNode('board_import')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/import')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_import')->end()
                    ->end()
                ->end()
                // Since 1.11: column delete, column sets and the task panel fragment.
                ->arrayNode('column_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column/{columnId}/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_delete')->end()
                    ->end()
                ->end()
                ->arrayNode('column_set_create')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column-sets')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_set_create')->end()
                    ->end()
                ->end()
                ->arrayNode('column_set_apply')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column-sets/apply')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_set_apply')->end()
                    ->end()
                ->end()
                ->arrayNode('column_set_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/column-sets/{setId}/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_column_set_delete')->end()
                    ->end()
                ->end()
                ->arrayNode('task_panel')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/panel')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_panel')->end()
                    ->end()
                ->end()
                // Since 1.16: task comments.
                ->arrayNode('task_comment')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/comment')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_comment')->end()
                    ->end()
                ->end()
                ->arrayNode('task_comment_edit')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/comment/{commentId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_comment_edit')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `task_comment_delete` to `calendar` settings.
     */
    private function addRoutesTaskCommentDeleteToCalendarSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('task_comment_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/comment/{commentId}/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_comment_delete')->end()
                    ->end()
                ->end()
                // Since 1.15: task dependencies and manual time entries.
                ->arrayNode('task_dependency')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/dependency')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_dependency')->end()
                    ->end()
                ->end()
                // Since 1.18: import subtasks (with their Gantt relations) into a task.
                ->arrayNode('task_import')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/import')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_import')->end()
                    ->end()
                ->end()
                ->arrayNode('task_dependency_remove')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/dependency/{dependencyId}/remove')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_dependency_remove')->end()
                    ->end()
                ->end()
                ->arrayNode('task_time')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/time')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_time')->end()
                    ->end()
                ->end()
                // Since 3.9.0 the route answers 410 Gone (owner D-20261129-21: time entries are voided, never deleted).
                ->arrayNode('task_time_remove')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/time/{entryId}/remove')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_time_remove')->end()
                    ->end()
                ->end()
                // Since 3.9.0 (owner D-20261129-21): void and restore (unvoid) of a manual time entry, with a reason.
                ->arrayNode('task_time_void')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/time/{entryId}/void')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_time_void')->end()
                    ->end()
                ->end()
                ->arrayNode('task_time_unvoid')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/time/{entryId}/unvoid')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_time_unvoid')->end()
                    ->end()
                ->end()
                // Since 2.12.0: the billable switch of a manual time entry.
                ->arrayNode('task_time_billable')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/time/{entryId}/billable')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_time_billable')->end()
                    ->end()
                ->end()
                // Since 2.1.0 (spec 214): task_by_number exists only with task_numbers.enabled, calendar and task_schedule only with calendar.enabled.
                ->arrayNode('task_by_number')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/n/{number}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_by_number')->end()
                    ->end()
                ->end()
                ->arrayNode('calendar')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/calendar')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_calendar')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `task_schedule` to `task_question_withdraw` settings.
     */
    private function addRoutesTaskScheduleToTaskQuestionWithdrawSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('task_schedule')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/schedule')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_schedule')->end()
                    ->end()
                ->end()
                // Since 2.24.0: with calendar.enabled; moves an event of a calendar event source (form-encoded POST, JSON answer).
                ->arrayNode('calendar_event_reschedule')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/calendar/event-reschedule')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_calendar_event_reschedule')->end()
                    ->end()
                ->end()
                // Since 2.3.0 (spec 217): only with move.enabled.
                ->arrayNode('task_move_board')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/move-board')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_move_board')->end()
                    ->end()
                ->end()
                ->arrayNode('task_duplicate')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/duplicate')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_duplicate')->end()
                    ->end()
                ->end()
                // Since 3.21.0: vote or take the vote back (POST); the route answers 404 for a board with votes off.
                ->arrayNode('task_vote')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/vote')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_vote')->end()
                    ->end()
                ->end()
                // Since 2.3.0 (spec 215): only with recurrence.enabled.
                ->arrayNode('task_recurrence')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/recurrence')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_recurrence')->end()
                    ->end()
                ->end()
                ->arrayNode('task_recurrence_action')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/recurrence/{action}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_recurrence_action')->end()
                    ->end()
                ->end()
                // Since 2.23.0 (Beacon spec 242): only with task_questions.enabled.
                ->arrayNode('task_question_ask')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/question')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_question_ask')->end()
                    ->end()
                ->end()
                ->arrayNode('task_question_answer')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/question/{questionId}/answer')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_question_answer')->end()
                    ->end()
                ->end()
                ->arrayNode('task_question_withdraw')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/question/{questionId}/withdraw')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_question_withdraw')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `task_question_publish` to `board_connection_progress` settings.
     */
    private function addRoutesTaskQuestionPublishToBoardConnectionProgressSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('task_question_publish')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/question/{questionId}/publish')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_question_publish')->end()
                    ->end()
                ->end()
                ->arrayNode('my_questions')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/questions')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_my_questions')->end()
                        // Since 3.30.0 (Beacon D-20261226-14): the host-level route's own path; tenant copies keep `path`.
                        ->scalarNode('host_path')
                            ->defaultNull()
                            ->info('Since 3.30.0: the path of the host-level my_questions route only (route_prefix still applies), so a host can place it under its own menu without moving the tenant copies, which keep being built from path. null: path.')
                            ->validate()
                                // The route_prefix pattern, plus no `.` / `..` segment (audit ZQV-I2).
                                ->ifTrue(static fn (mixed $path): bool => $path !== null && (!is_string($path) || preg_match('#^(/[A-Za-z0-9._-]+)+$#D', $path) !== 1 || preg_match('#/\.\.?(/|$)#D', $path) === 1))
                                ->thenInvalid('routes.my_questions.host_path must be a path such as /tasks/questions (segments of letters, digits, ".", "_" or "-"; no trailing slash, no "." or ".." segment) or null.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                // Since 1.23 (the board_connection* routes exist only with sync.enabled).
                ->arrayNode('task_restore')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/task/{taskId}/restore')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_restore')->end()
                    ->end()
                ->end()
                // Since 2.22.0: the writes of the task menu (context menus).
                ->arrayNode('task_menu')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/menu/task')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_task_menu')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_containers')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/containers')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_containers')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_link')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/link')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_link')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_refresh')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/refresh')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_refresh')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_progress')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/progress/{runId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_progress')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `board_connection_cancel` to `board_connection_people_former` settings.
     */
    private function addRoutesBoardConnectionCancelToBoardConnectionPeopleFormerSections(ArrayNodeDefinition $routes): void
    {
        $routes
            ->children()
                ->arrayNode('board_connection_cancel')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/cancel/{runId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_cancel')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_unlink')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/unlink')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_unlink')->end()
                    ->end()
                ->end()
                // Since 1.27.0 (TB-SYNC-2): the People page of a linked board.
                ->arrayNode('board_connection_people')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/people')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_people')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_people_save')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/people/save')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_people_save')->end()
                    ->end()
                ->end()
                // Since 1.28.0: mark every unmapped person as a former person (with sync.people_bulk_former).
                ->arrayNode('board_connection_people_former')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/people/former')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_people_former')->end()
                    ->end()
                ->end()
                // Since 3.4.0 (Beacon spec 208 E): "Forget this person" (with sync.people_forget).
                ->arrayNode('board_connection_people_forget')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/people/{personId}/forget')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_people_forget')->end()
                    ->end()
                ->end()
                // Since 3.28.0 (ClickUp P0): the diagnostic run and its JSON download (with sync.diagnostics.enabled).
                ->arrayNode('board_connection_diagnose')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/diagnose')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_diagnose')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_diagnostics')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/diagnostics.json')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_diagnostics')->end()
                    ->end()
                ->end()
                ->arrayNode('board_connection_diagnostics_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/connection/diagnostics/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_connection_diagnostics_delete')->end()
                    ->end()
                ->end()
                // Since 3.3.0: the board's Custom fields page (with web_ui.custom_fields_page).
                // Since 3.11.0: the board settings and Delete board dialogs (full pages without JavaScript).
                ->arrayNode('board_settings')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/settings')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_settings')->end()
                    ->end()
                ->end()
                ->arrayNode('board_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_delete')->end()
                    ->end()
                ->end()
                // Since 3.15.0 (Beacon spec 274): Empty board, the trash page, restore and delete for good (with trash.enabled).
                ->arrayNode('board_empty')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/empty')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_empty')->end()
                    ->end()
                ->end()
                ->arrayNode('board_trash')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/trash')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_trash')->end()
                    ->end()
                ->end()
                ->arrayNode('board_trash_restore')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/trash/{batchId}/restore')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_trash_restore')->end()
                    ->end()
                ->end()
                ->arrayNode('board_trash_purge')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/trash/{batchId}/purge')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_trash_purge')->end()
                    ->end()
                ->end()
                ->arrayNode('board_fields')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/fields')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_fields')->end()
                    ->end()
                ->end()
                ->arrayNode('board_field_new')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/fields/new')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_field_new')->end()
                    ->end()
                ->end()
                ->arrayNode('board_field_edit')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/fields/{fieldId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_field_edit')->end()
                    ->end()
                ->end()
                ->arrayNode('board_field_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/fields/{fieldId}/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_field_delete')->end()
                    ->end()
                ->end()
                ->arrayNode('board_field_reimport')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/board/{boardId}/fields/deleted/{tombstoneId}/reimport')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_board_field_reimport')->end()
                    ->end()
                ->end()
                // Since 3.2.0 (CU-2): the guided import (with sync.plans.enabled).
                ->arrayNode('import_plans')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plans')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_new')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/new')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_new')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_step')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/step/{step}')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_step')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_start')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/start')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_start')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_progress')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/progress')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_progress')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_cancel')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/cancel')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_cancel')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_resume')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/resume')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_resume')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_delete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/delete')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_delete')->end()
                    ->end()
                ->end()
                ->arrayNode('import_plan_report')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('path')->defaultValue('/tools/task-board/import-plans/{planId}/report')->end()
                        ->scalarNode('name')->defaultValue('nowo_task_board_import_plan_report')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `routes` section; its large children have their own methods.
     */
    private function addRoutesSection(ArrayNodeDefinition $rootNode): void
    {
        $routes = $rootNode->children()->arrayNode('routes');
        $routes
            ->addDefaultsIfNotSet();
        $this->addRoutesIndexToTaskAdvanceSections($routes);
        $this->addRoutesTaskLinkToColumnUpdateSections($routes);
        $this->addRoutesColumnReorderToTaskCommentEditSections($routes);
        $this->addRoutesTaskCommentDeleteToCalendarSections($routes);
        $this->addRoutesTaskScheduleToTaskQuestionWithdrawSections($routes);
        $this->addRoutesTaskQuestionPublishToBoardConnectionProgressSections($routes);
        $this->addRoutesBoardConnectionCancelToBoardConnectionPeopleFormerSections($routes);
    }

    /**
     * Adds the `web_ui` section.
     */
    private function addWebUiSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('web_ui')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.0.0: the UiKit page contract (REQ-UI-003).')
                    ->children()
                        ->scalarNode('layout_template')
                            ->defaultNull()
                            ->info('Layout the pages extend. null = nowo_ui_kit.layouts.admin. Since 3.0.0 a layout without the UiKit canonical blocks fails when a page is rendered (its 2.x bridge was removed).')
                        ->end()
                        ->arrayNode('templates')
                            ->info('Template per page id (index, board, list, gantt, task, import, import_dialog (since 3.24.0), connection, connection_people, task_panel, task_time_before, ...). Wins over the same key of templates.')
                            ->useAttributeAsKey('page')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                        ->booleanNode('custom_fields_page')
                            ->defaultTrue()
                            ->info('Since 3.3.0: the board\'s Custom fields page (list, add, edit and delete its native text, number and dropdown fields) and its header action on the board and list views, for users the restructure policy lets restructure the board. false = no routes and no action (a host with its own field screens).')
                        ->end()
                        ->scalarNode('context_menus')
                            ->defaultNull()
                            ->info('Since 2.22.0: the context menu of the board cards, list rows and column headers (right-click, Shift+F10 or the ContextMenu key, a long press) opens the items of their kebab (UiKit 2.54 context menus). null follows nowo_ui_kit.theme.context_menus; true or false forces it on or off for TaskBoard\'s pages. The kebab itself is always there.')
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => $value !== null && !is_bool($value))
                                ->thenInvalid('web_ui.context_menus must be null, true or false; got %s.')
                            ->end()
                        ->end()
                        ->booleanNode('tree_fold')
                            ->defaultFalse()
                            ->info('Since 3.16.0 (TB-GANTT-FOLD): a task with subtasks folds them in the Gantt and the List (a chevron per parent row, Fold all / Unfold all / Fold to level N, the ←/→ keys); folded dependency lines attach to the nearest visible ancestor; the state is kept per user and board in the browser (or the host\'s window.NowoTaskBoardFoldStore). Client-side only: the queries are unchanged. false = no chevrons and no toolbar (3.15 pages).')
                        ->end()
                        ->booleanNode('dialog_direct_get')
                            ->defaultTrue()
                            ->info('Since 3.17.0 (TB-MODAL-ONLY, Beacon D-20261202-14): the form dialogs of the bundle (Edit board, Delete / Move to trash, Empty board, Import, Add / Edit custom field, Delete for good) opened at their own address — address bar, bookmark, a link from another site — answer a 302 to their page (the board, the Custom fields page, the trash page) with the dialog open, through UiKit\'s remote_dialog.direct_get (after the same access checks: a denied person keeps the 404 / 403). Links followed inside the app keep the form page (the no-JavaScript path); dialog fetches and POSTs are unchanged. false = the form pages answer as in 3.16. A host entry of nowo_ui_kit.remote_dialog.direct_get.routes for one of these routes replaces the bundle\'s.')
                        ->end()
                        ->arrayNode('index')
                            ->addDefaultsIfNotSet()
                            ->info('Since 3.23.0 (TB-INDEX-EMPTY): the boards index card (organization, personal and project indexes).')
                            ->children()
                                ->booleanNode('card_title')
                                    ->defaultTrue()
                                    ->info('Since 3.23.0 (TB-INDEX-EMPTY): the "Boards" title in the header of the boards card. true (default) = as before. false = no title (a host whose page or tab already says "Boards"): the header holds only Trash (N) and New board at the end, and is not drawn while the list is empty (the empty state carries New board).')
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('import_dialog')
                            ->addDefaultsIfNotSet()
                            ->info('Since 3.24.0 (TB-IMPORT-HOST): the Import tasks dialog (the content of board_import answered to a remote dialog request, templates.import_dialog).')
                            ->children()
                                ->enumNode('actions_order')
                                    ->values(self::IMPORT_DIALOG_ACTIONS_ORDERS)
                                    ->defaultValue('primary_first')
                                    ->info('Since 3.24.0 (TB-IMPORT-HOST): order of the buttons at the end of the dialog footer (Help stays on the left). primary_first (default, as in 3.17-3.23) = Import, then Cancel. cancel_first = Cancel, then Import last, on the right (the order of UiKit\'s dialog footers). The DOM order is the visual and the focus order. The template gets it as actions_order.')
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('add_task')
                            ->addDefaultsIfNotSet()
                            ->info('Since 3.33.0 (TB-HEADER-FORM): the Add task form (the dialog and its page without JavaScript, manage/_add_task_modal.html.twig).')
                            ->children()
                                ->enumNode('layout')
                                    ->values(self::ADD_TASK_LAYOUTS)
                                    ->defaultValue('classic')
                                    ->info('Since 3.33.0: classic (default) = the 3.32 markup and order. grouped = rows in reading order (Title; Column | Priority; Parent; Description; Start | Due | Estimate; Tags; Colour), each row a grid that becomes one column below a 36rem wide form (container query). The DOM is reordered, so the tab order is the order shown. The template gets it as nowo_task_board_ui.add_task_layout.')
                                ->end()
                                ->integerNode('description_rows')
                                    ->defaultNull()
                                    ->min(2)
                                    ->max(20)
                                    ->info('Since 3.33.0: the height of the description field, in rows (2-20): the textarea\'s rows, or the Tiptap editor\'s min_height of rows x 1.5em. null (default) = as before (8 rows, 220px).')
                                ->end()
                            ->end()
                        ->end()
                        ->booleanNode('drawer_stay')
                            ->defaultFalse()
                            ->info('Since 3.16.0 (TB-DRAWER-STAY): a dialog opened from the task panel (people, priority, import subtasks, log / void / restore time, add / edit link, add dependency, the questions, a host\'s time-row dialogs) keeps the panel open on the task after a save: the panel is refreshed in place with the changed section open and in view, instead of the page behind loading. false = the 3.15 behaviour (the dialog goes to the page behind).')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `templates` section.
     */
    private function addTemplatesSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('templates')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('index')->defaultValue('@NowoTaskBoardBundle/manage/index.html.twig')->end()
                        ->scalarNode('board')->defaultValue('@NowoTaskBoardBundle/manage/board.html.twig')->end()
                        ->scalarNode('list')->defaultValue('@NowoTaskBoardBundle/manage/list.html.twig')->end()
                        ->scalarNode('gantt')->defaultValue('@NowoTaskBoardBundle/manage/gantt.html.twig')->end()
                        // Since 2.1.0 (spec 214, with calendar.enabled).
                        ->scalarNode('calendar')->defaultValue('@NowoTaskBoardBundle/manage/calendar.html.twig')->end()
                        // Since 2.13.0 (with multi_board.enabled).
                        ->scalarNode('tasks')->defaultValue('@NowoTaskBoardBundle/manage/tasks.html.twig')->end()
                        ->scalarNode('task')->defaultValue('@NowoTaskBoardBundle/manage/task.html.twig')->end()
                        ->scalarNode('import')->defaultValue('@NowoTaskBoardBundle/manage/import.html.twig')->end()
                        // Since 3.24.0 (TB-IMPORT-HOST): the content of board_import answered to a remote dialog request.
                        ->scalarNode('import_dialog')->defaultValue('@NowoTaskBoardBundle/manage/_import_dialog.html.twig')->end()
                        // Since 2.3.0 (spec 217, with move.enabled).
                        // Since 3.34.0 (TB-BOARD-ALL-TASKS): the next cards of a column without JavaScript.
                        ->scalarNode('board_column_cards')->defaultValue('@NowoTaskBoardBundle/manage/board_column_cards.html.twig')->end()
                        ->scalarNode('task_move')->defaultValue('@NowoTaskBoardBundle/manage/task_move.html.twig')->end()
                        ->scalarNode('task_duplicate')->defaultValue('@NowoTaskBoardBundle/manage/task_duplicate.html.twig')->end()
                        // Since 2.3.0 (spec 215, with recurrence.enabled).
                        ->scalarNode('task_recurrence')->defaultValue('@NowoTaskBoardBundle/manage/task_recurrence.html.twig')->end()
                        // Since 2.23.0 (Beacon spec 242, with task_questions.enabled).
                        ->scalarNode('my_questions')->defaultValue('@NowoTaskBoardBundle/manage/my_questions.html.twig')->end()
                        // Since 1.23: the provider connection pages (sync.enabled).
                        ->scalarNode('connection')->defaultValue('@NowoTaskBoardBundle/manage/connection.html.twig')->end()
                        ->scalarNode('connection_containers')->defaultValue('@NowoTaskBoardBundle/manage/_connection_containers.html.twig')->end()
                        ->scalarNode('connection_badge')->defaultValue('@NowoTaskBoardBundle/manage/_connection_badge.html.twig')->end()
                        ->scalarNode('connection_progress')->defaultValue('@NowoTaskBoardBundle/manage/_connection_progress.html.twig')->end()
                        ->scalarNode('connection_history')->defaultValue('@NowoTaskBoardBundle/manage/_connection_history.html.twig')->end()
                        // Since 1.27.0 (TB-SYNC-2): the People page and the People summary of the connection page.
                        ->scalarNode('connection_people')->defaultValue('@NowoTaskBoardBundle/manage/connection_people.html.twig')->end()
                        ->scalarNode('connection_people_summary')->defaultValue('@NowoTaskBoardBundle/manage/_connection_people_summary.html.twig')->end()
                        // Since 3.2.0 (CU-2): the guided import pages (sync.plans.enabled).
                        // Since 3.11.0: the board settings and Delete board pages (the dialogs without JavaScript).
                        ->scalarNode('board_settings')->defaultValue('@NowoTaskBoardBundle/manage/board_settings.html.twig')->end()
                        ->scalarNode('board_delete')->defaultValue('@NowoTaskBoardBundle/manage/board_delete.html.twig')->end()
                        // Since 3.15.0 (spec 274, with trash.enabled): Empty board, the trash page and the "In the trash" page.
                        ->scalarNode('board_empty')->defaultValue('@NowoTaskBoardBundle/manage/board_empty.html.twig')->end()
                        ->scalarNode('board_trash')->defaultValue('@NowoTaskBoardBundle/manage/board_trash.html.twig')->end()
                        ->scalarNode('board_trashed')->defaultValue('@NowoTaskBoardBundle/manage/board_trashed.html.twig')->end()
                        ->scalarNode('board_fields')->defaultValue('@NowoTaskBoardBundle/manage/board_fields.html.twig')->end()
                        ->scalarNode('board_field')->defaultValue('@NowoTaskBoardBundle/manage/board_field.html.twig')->end()
                        ->scalarNode('import_plans')->defaultValue('@NowoTaskBoardBundle/manage/import_plans.html.twig')->end()
                        ->scalarNode('import_plan')->defaultValue('@NowoTaskBoardBundle/manage/import_plan.html.twig')->end()
                        ->booleanNode('page_header')->defaultTrue()->info('Since 2.0.0: false leaves the page header out of the board, list, Gantt and import pages, for a host that draws its own.')->end()
                        ->scalarNode('task_time_before')
                            ->defaultNull()
                            ->info('Since 2.0.0: a template included before the Time section of the task page and panel, with the page variables (task), e.g. a timer. null = nothing. Since 3.8.0 the first section of templates.task_sections at before_time (key task_time_before).')
                        ->end()
                        ->arrayNode('task_sections')
                            ->info('Since 3.8.0: host sections of the task page and panel, each a template included with the page variables (task, taskRouteExtra, panel...) at a position. Without a label the template is included as it is; with one the bundle draws a section with that heading. Shown to whoever may view the task; tagged TaskSectionProviderInterface services add sections with their own check.')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('key')
                                        ->defaultNull()
                                        ->info('Unique key (a-z, 0-9, "_", "." and "-", up to 64 characters), in data-nowo-task-host-section. null = section_<index>.')
                                        ->validate()
                                            ->ifTrue(static fn (mixed $value): bool => $value !== null && (!is_string($value) || preg_match(TaskSection::KEY_PATTERN, $value) !== 1))
                                            ->thenInvalid('templates.task_sections.*.key must be 1 to 64 characters of a-z, 0-9, "_", "." and "-", starting with a letter or a digit; got %s.')
                                        ->end()
                                    ->end()
                                    ->scalarNode('template')->isRequired()->cannotBeEmpty()->end()
                                    ->enumNode('position')
                                        ->values(TaskSectionPosition::values())
                                        ->defaultValue(TaskSectionPosition::BeforeTime->value)
                                    ->end()
                                    ->integerNode('order')->defaultValue(0)->info('Lower first within the position.')->end()
                                    ->scalarNode('label')->defaultNull()->info('Translation key of the heading; null = the template draws its own markup.')->end()
                                    ->scalarNode('label_domain')->defaultValue('messages')->cannotBeEmpty()->end()
                                    ->scalarNode('icon')->defaultNull()->info('Icon of the heading (a Tabler icon name, as the bundle\'s own icons).')->end()
                                ->end()
                            ->end()
                            ->validate()
                                ->ifTrue(static function (array $sections): bool {
                                    $keys = array_values(array_filter(array_column($sections, 'key'), is_string(...)));

                                    return in_array(TaskHostSections::TIME_BEFORE_KEY, $keys, true) || count(array_unique($keys)) !== count($keys);
                                })
                                ->thenInvalid('templates.task_sections keys must be unique and not "task_time_before".')
                            ->end()
                            ->defaultValue([])
                        ->end()
                        ->arrayNode('task_tabs')
                            ->info('Since 3.8.0: host tabs of the task page, each a link to a host page drawn after the task\'s own tab (UiKit secondary tabs). Shown only to a viewer of the task a TaskTabVisibilityInterface service (or a TASK_TAB_CHECK listener) allows: deny by default.')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('key')
                                        ->isRequired()
                                        ->info('Unique key (a-z, 0-9, "_", "." and "-", up to 64 characters, not "task"), passed to the visibility check.')
                                        ->validate()
                                            ->ifTrue(static fn (mixed $value): bool => !is_string($value) || $value === TaskTab::TASK_KEY || preg_match(TaskSection::KEY_PATTERN, $value) !== 1)
                                            ->thenInvalid('templates.task_tabs.*.key must be 1 to 64 characters of a-z, 0-9, "_", "." and "-", starting with a letter or a digit, and not "task"; got %s.')
                                        ->end()
                                    ->end()
                                    ->scalarNode('label')->isRequired()->cannotBeEmpty()->info('Translation key of the tab.')->end()
                                    ->scalarNode('label_domain')->defaultValue('messages')->cannotBeEmpty()->end()
                                    ->scalarNode('icon')->defaultNull()->end()
                                    ->scalarNode('route')->isRequired()->cannotBeEmpty()->info('Route of the host page.')->end()
                                    ->arrayNode('route_parameters')
                                        ->info('Route parameters; the values {taskId}, {boardId} and {tenantKey} are replaced by the task\'s.')
                                        ->useAttributeAsKey('name')
                                        ->scalarPrototype()->end()
                                        ->defaultValue([])
                                    ->end()
                                    ->integerNode('order')->defaultValue(0)->info('Lower first.')->end()
                                ->end()
                            ->end()
                            ->validate()
                                ->ifTrue(static fn (array $tabs): bool => count(array_unique(array_column($tabs, 'key'))) !== count($tabs))
                                ->thenInvalid('templates.task_tabs keys must be unique.')
                            ->end()
                            ->defaultValue([])
                        ->end()
                        ->scalarNode('task_panel')
                            ->defaultValue('@NowoTaskBoardBundle/manage/task_panel.html.twig')
                            ->info('Task editing panel without layout (since 1.11), served by the task_panel route for side drawers.')
                        ->end()
                        ->scalarNode('filters_collapse')
                            ->defaultNull()
                            ->info('Since 1.17: a host partial that folds the list view filters (e.g. UiKit partials/_filters_collapse.html.twig or the host wrapper of it), included as the first child of the filter form with key, fold_key, form and filter_form. Null keeps the bundle "Filters" toggle. Twig global nowo_task_board_filters_collapse.')
                        ->end()
                        ->scalarNode('filters_form_class')
                            ->defaultValue('')
                            ->info('Since 1.17: extra classes on the list view filter form (the host filter card, e.g. "issue-filters panel"). Twig global nowo_task_board_filters_form_class.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `database` to `tenancy` settings.
     */
    private function addDatabaseToTenancySections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('database')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('entity_manager')->defaultValue('default')->end()
                        ->enumNode('mapping_type')
                            ->values(['attribute', 'xml'])
                            ->defaultValue('attribute')
                            ->info('Since 2.15.0 (REQ-ARCH-001 rule 2): how the TaskBoard entities are mapped. attribute (default) = the ORM attributes, as before; xml = the Doctrine XML files of Resources/config/doctrine-xml (same tables, columns, indexes and constraints), for a host that keeps its mapping out of PHP attributes.')
                        ->end()
                        ->enumNode('user_reference')
                            ->values(['entity', 'id'])
                            ->defaultValue('entity')
                            ->info('Since 2.15.0 (REQ-ARCH-001 rule 2): how the TaskBoard rows reference host users. entity (default) = a Doctrine relation to user_class, as before; id = the user\'s id in a string column (no relation: user_class need not be a Doctrine entity), found again through user_directory.')
                        ->end()
                        ->booleanNode('private_entity_manager')
                            ->defaultNull()
                            ->setDeprecated(self::PACKAGE, '3.0', 'The "%path%.%node%" option has no effect since 3.0 (the private entity manager is the only mode); remove it.')
                            ->info('Since 3.0.0 the private entity manager is the only mode (REQ-ARCH-001 rule 6): the bundle reads and writes its rows through a private entity manager created on the connection, mapping and events of database.entity_manager, so a TaskBoard write never flushes, clears or closes the application\'s manager. true is accepted as a no-op (deprecated, removed in 4.0); false fails the build.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('events')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.29.0 (REQ-ARCH-001 rule 7, DDD-host checklist B4): when the change events of the bundle\'s write services are dispatched.')
                    ->children()
                        ->booleanNode('after_host_commit')
                            ->defaultFalse()
                            ->info('Opt-in (recommended for DDD hosts; false stays the default in 3.0, a 3.x minor warns when it is unset and 4.0 makes true the default). With doctrine/dbal 4: when the application wrapped a TaskBoard write in its own transaction, the task, member, comment, time, dependency, link and column change events wait for that transaction\'s commit (and are dropped on its rollback). Without an open transaction they are dispatched at once. false (default): dispatched after the bundle\'s own write, inside the application\'s transaction when there is one (2.28 behaviour). Ignored with doctrine/dbal 3.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('tenancy')
                    ->addDefaultsIfNotSet()
                    ->info('Boards per host tenant (since 1.10): every manage route is copied under each `tenant_paths` entry (its {tenantSlug} names the tenant), a tenant sees only its boards and a board or task of another tenant answers 404.')
                    ->validate()
                        ->ifTrue(static fn (array $tenancy): bool => $tenancy['enabled'] && $tenancy['tenant_paths'] === [])
                        ->thenInvalid('nowo_task_board.tenancy.enabled needs at least one nowo_task_board.tenancy.tenant_paths entry.')
                    ->end()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->arrayNode('tenant_paths')
                            ->info('URL prefixes of the tenant pages, chosen by tenant slug prefix (first match wins): each copies every manage route as <name_prefix><route name> under <path>; the URL generator sends links of a matching slug to the copy and fills {tenantSlug} from the current tenant page.')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('path')
                                        ->isRequired()
                                        ->cannotBeEmpty()
                                        ->info('Replaces the routes\' base path (routes.index.path) and holds {tenantSlug}, e.g. /projects/{tenantSlug}/tasks.')
                                        ->validate()
                                            ->ifTrue(static fn (string $path): bool => !str_contains($path, '{tenantSlug}'))
                                            ->thenInvalid('A tenant path needs the {tenantSlug} placeholder: %s')
                                        ->end()
                                    ->end()
                                    ->scalarNode('name_prefix')->isRequired()->cannotBeEmpty()->info('Prefix of the copied route names, e.g. app_project_ (app_project_nowo_task_board_board).')->end()
                                    ->scalarNode('slug_prefix')->defaultValue('')->info('Slugs this path serves (prefix match); empty: every slug.')->end()
                                    ->scalarNode('slug_requirement')->defaultNull()->info('Route requirement of {tenantSlug}; default: the slug prefix then [A-Za-z0-9_-]+.')->end()
                                    ->booleanNode('open_single_board')
                                        ->info('Since 2.6.0 (TB-18): tenancy.open_single_board for the tenants of this path only (e.g. true for projects, false for personal or organization indexes). Not set: the global tenancy.open_single_board.')
                                    ->end()
                                ->end()
                            ->end()
                            ->defaultValue([])
                        ->end()
                        ->booleanNode('single_board')
                            ->defaultFalse()
                            ->info('One board per tenant: the tenant index opens its board, created (with board.default_columns) on the first visit.')
                        ->end()
                        ->booleanNode('open_single_board')
                            ->defaultFalse()
                            ->info('Since 2.0.0: a tenant index opens the board when the user sees exactly one. ?boards=1 keeps the list. Since 2.6.0 a tenant_paths entry may set its own open_single_board, which wins over this one.')
                        ->end()
                        ->scalarNode('first_board_provisioner')
                            ->defaultNull()
                            ->info('Since 2.0.0: service id of a ' . FirstBoardProvisioningInterface::class . ', called on a tenant\'s empty index for a user the create check and the quota event accept. null = the empty index.')
                        ->end()
                        ->scalarNode('resolver')
                            ->defaultNull()
                            ->info('Service id of a ' . TaskBoardTenantResolverInterface::class . ' (slug => tenant key and name; null for a slug the user may not open). null = the slug is the tenant.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `search` to `member_badge_provider` settings.
     */
    private function addSearchToMemberBadgeProviderSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('search')
                    ->info('Since 2.16.0 (spec 234): the text search of the Task API (GET /v2/team/{id}/task?query=…, GET /v2/list/{id}/task?query=…).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('provider')->defaultNull()->info('Service id of a ' . TaskTextSearchInterface::class . '. null = DoctrineTaskTextSearch.')->end()
                        ->booleanNode('fulltext')->defaultFalse()->info('MySQL / MariaDB: map and use the FULLTEXT index on the tasks\' title and description (and the comments\' body with comments). Run the migration first. Other platforms always use LIKE.')->end()
                        ->booleanNode('comments')->defaultFalse()->info('Also match the text of the tasks\' comments (not deleted).')->end()
                        ->integerNode('min_token_length')->defaultValue(3)->min(1)->max(84)->info('The server\'s innodb_ft_min_token_size: shorter words use LIKE.')->end()
                        ->integerNode('max_matches')->defaultValue(500)->min(1)->max(5000)->info('More matches than this answer 400 SEARCH_001 (narrow the query); never a silently cut list.')->end()
                    ->end()
                ->end()
                ->arrayNode('search_kit')
                    ->info('Since 2.25.0: the header search (SearchKit groups "tasks" and "boards", and the Search\\Header services). The SearchKit groups are registered only when nowo-tech/search-kit-bundle >= 1.9 is installed; switch a group off or reorder it with nowo_search_kit.groups.<key>.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->info('false = no SearchKit group of this bundle.')->end()
                        ->arrayNode('tasks')
                            ->info('The "tasks" group (task title and description). false = off.')
                            ->canBeDisabled()
                            ->children()
                                ->booleanNode('sensitive')->defaultTrue()->info('Titles and description excerpts may hold personal data: SearchKit keeps the group off while its recents keep titles in the browser without revalidation. false = an ordinary group.')->end()
                            ->end()
                        ->end()
                        ->arrayNode('boards')
                            ->info('The "boards" group (board name). false = off.')
                            ->canBeDisabled()
                        ->end()
                        ->integerNode('priority')->defaultValue(40)->info('Tag priority of the groups among the SearchKit providers (the boards group gets one less).')->end()
                        ->integerNode('max_boards')->defaultValue(200)->min(1)->max(500)->info('The most visible boards one search keeps (the most recently changed first; a search that stops there is partial and logged as a warning). Bounds the IN-list of the task query.')->end()
                        ->integerNode('max_scanned_boards')->defaultValue(1000)->min(1)->max(10000)->info('The most boards one search reads, in batches of max_boards, to find the visible ones (boards the viewer cannot open count too): bounds the queries and the per-board access checks. Below max_boards it counts as max_boards.')->end()
                        ->integerNode('description_min_length')->defaultValue(3)->min(1)->max(32)->info('Since 2.26.0: the shortest query word matched in task descriptions (shorter words match titles only, so a one- or two-letter query never scans descriptions). With search.fulltext on MySQL / MariaDB, longer words of letters and digits use the FULLTEXT index.')->end()
                        ->booleanNode('custom_fields')->defaultFalse()->info('Since 3.3.0: words of description_min_length characters or more also match the tasks\' native text custom field values (an escaped LIKE per word, on the boards the viewer may open). Off by default: these values may hold personal data and are not indexed.')->end()
                        ->booleanNode('comments')->defaultFalse()->info('Since 3.25.0 (Beacon spec 240): words of description_min_length characters or more also match the body of the tasks\' comments that are not deleted (an escaped LIKE per word, or with search.fulltext and search.comments on MySQL / MariaDB the comments\' FULLTEXT index), on the boards and tasks the viewer may open; the row then shows a plain-text excerpt of the newest matching comment and links to it. Off by default: comments may hold personal data.')->end()
                        ->integerNode('max_candidates')->defaultValue(100)->min(1)->max(1000)->info('The most matching rows one search reads and checks (TASK_ACCESS_CHECK): bounds the checks, the visible total and the deepest results page.')->end()
                    ->end()
                ->end()
                ->arrayNode('humans_only_policy')
                    ->info('Since 2.16.0 (spec 234): options of ' . HumansOnlyColumnTransitionPolicy::class . '.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('allow_checklist')->defaultFalse()->info('Let the Task API and MCP tick checklist items into a humans-only column (default: refused like any other move).')->end()
                    ->end()
                ->end()
                ->scalarNode('column_transition_policy')
                    ->defaultNull()
                    ->info('Service id of a ' . ColumnTransitionPolicyInterface::class . ' (since 2.16.0, spec 234): whether a task may enter a column, per channel (web, api, mcp, import). null = every move is allowed. ' . HumansOnlyColumnTransitionPolicy::class . ' refuses the Task API and MCP into columns flagged humans only.')
                ->end()
                ->scalarNode('column_transition_requirements')
                    ->defaultNull()
                    ->info('Service id of a ' . ColumnTransitionRequirementsInterface::class . ' (since 3.27.0, Beacon minor B): the fields a task needs before it enters a column (a reason, a custom field of its board). Asked with the column transition policy, before the write and again under its locks; an empty one refuses the write with STATUS_FIELDS_REQUIRED (422 on the APIs, the transition dialog in the board UI). null = no transition requires a field.')
                ->end()
                ->scalarNode('member_card_directory')
                    ->defaultNull()
                    ->info('Since 3.34.0: service id of a ' . MemberCardDirectoryInterface::class . ': the label and avatar of the people a board page shows, one call per page (never a credential column). null = ' . DoctrineMemberCardDirectory::class . ' (entity user_reference: one scalar query over id, displayName, fullName), else (user_reference: id) one TaskBoardUserDirectoryInterface::find() per distinct user.')
                ->end()
                ->scalarNode('member_badge_provider')
                    ->defaultNull()
                    ->info('Service id of a ' . MemberBadgeProviderInterface::class . ' (since 2.18.0, Beacon spec 234): badges next to a member\'s name (history, comments, assignees), e.g. "Agent" for a service account. Plain-text values with an allow-listed variant, asked once per page. null = no badge.')
                ->end()
            ->end();
    }

    /**
     * Adds the `write_provenance_provider` to `assignee_provider` settings.
     */
    private function addWriteProvenanceProviderToAssigneeProviderSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->scalarNode('write_provenance_provider')
                    ->defaultNull()
                    ->info('Service id of a ' . WriteProvenanceProviderInterface::class . ' (since 2.18.0, Beacon spec 234): the channel (web, app, api, mcp; decided by the host from the path it serves, never from client input) and actor label stored on every task history row, task and comment write. null = the columns stay NULL.')
                ->end()
                ->integerNode('max_subtask_depth')
                    ->defaultNull()
                    ->min(1)
                    ->info('Since 2.20.0 (Beacon spec 234): the most ancestors a task may have (a top-level task has 0, its subtasks 1). A write that would put a task deeper is refused (Task API 409 PARENT_005; the board UI and copies refuse it; imports and provider syncs place the task under its deepest allowed ancestor and warn); a re-parent counts the moved subtree. Trees already deeper stay readable and editable, and may move up. null = no limit (every tree walk stays bounded at 10000 levels).')
                ->end()
                ->scalarNode('assignee_provider')
                    ->defaultNull()
                    ->info('Service id of a ' . TaskAssigneePolicyInterface::class . ' (since 1.10): who may be a member of a task on a board. null = every user of user_class.')
                ->end()
            ->end();
    }

    /**
     * Adds the `default_columns` to `node` settings.
     */
    private function addBoardDefaultColumnsAndFollowingSections(ArrayNodeDefinition $board): void
    {
        $board
            ->children()
                ->arrayNode('default_columns')
                    ->info('Columns of a new board, in order (the last one is "done"). Since 1.10.')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('name')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('color')->defaultNull()->end()
                            ->scalarNode('icon')
                                ->defaultNull()
                                ->info('Icon name such as tabler:bug (since 1.11), or since 2.9.0 one emoji such as 📝 (printed as text, aria-hidden; the name stays the accessible text).')
                                ->validate()
                                    ->ifTrue(static fn (mixed $icon): bool => $icon !== null && (!is_string($icon) || !ColumnIcon::isStorable($icon)))
                                    ->thenInvalid('A default column icon is one emoji (at most 16 bytes) or an icon name such as tabler:bug: %s')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->requiresAtLeastOneElement()
                    ->defaultValue([
                        ['name' => 'To do', 'color' => '#94a3b8'],
                        ['name' => 'In progress', 'color' => '#3b82f6'],
                        ['name' => 'Done', 'color' => '#22c55e'],
                    ])
                ->end()
                ->arrayNode('column_icons')
                    ->info('Icons offered in the add / edit column dialogs (since 1.11), as <set>:<name> (e.g. tabler:bug) for UiKit components/_icon (ux_icon) or the Tabler webfont. Empty: no icon field.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $icon): bool => !is_string($icon) || preg_match(self::ICON_PATTERN, $icon) !== 1)
                            ->thenInvalid('A column icon is "<set>:<name>" in lowercase letters, digits and dashes, e.g. tabler:bug: %s')
                        ->end()
                    ->end()
                    ->defaultValue(self::DEFAULT_COLUMN_ICONS)
                ->end()
                ->scalarNode('column_icon_form_type')
                    ->defaultNull()
                    ->info('Since 2.9.0: form type of the column icon field in the add / edit column dialogs, e.g. ' . EmojiPickerType::class . '. The bundle\'s constraint always applies: one emoji, or one of board.column_icons / board.default_columns icons. null = the grid of board.column_icons.')
                ->end()
                ->arrayNode('column_icon_form_options')->variablePrototype()->end()->defaultValue([])->info('Since 2.9.0: options of column_icon_form_type.')->end()
                ->booleanNode('column_humans_only_field')
                    ->defaultNull()
                    ->info('Since 2.16.0 (spec 234): the "Only people can move tasks here" toggle in the add / edit column dialogs. null = shown when column_transition_policy is set.')
                ->end()
                ->booleanNode('top_level_only')
                    ->defaultFalse()
                    ->info('The Kanban board shows top-level tasks only (subtasks are counted on their parent card). Since 1.10.')
                ->end()
                ->integerNode('max_tasks')
                    ->defaultValue(self::DEFAULT_MAX_TASKS)
                    ->min(1)
                    ->info('Since 1.21 (REQ-PERF-001): the most tasks the board, list, Gantt and task pages load per board (the first cards of every column, in position order). A board with more shows "Showing N of M tasks". Raise it for very large boards; keep it bounded.')
                ->end()
                // Since 3.34.0 (TB-BOARD-ALL-TASKS, Beacon perf): the cards of the Kanban board page.
                ->arrayNode('cards')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.34.0: the cards of the Kanban board page (every top-level card up to max, read as scalar rows).')
                    ->children()
                        ->enumNode('query')->values(['auto', 'legacy'])->defaultValue('auto')->info('auto = the card query whenever the task repository implements ' . BoardCardRepositoryInterface::class . ' (no ?sort=votes limit, subtasks never use up the window); legacy = the 3.33 behaviour (findByBoardWithin + TaskTree, board.max_tasks).')->end()
                        ->integerNode('max')->defaultValue(5000)->min(1)->max(20000)->info('The most cards the board\'s first response renders (non-progressive), and the most cards one column auto-loads in progressive mode. A board with more shows task_board.board.cards_capped.')->end()
                        ->booleanNode('progressive')->defaultFalse()->info('true = each column renders first_batch cards and loads the rest in batches of batch_size (column_cards route); off by default.')->end()
                        ->integerNode('first_batch')->defaultValue(50)->min(1)->max(500)->info('Cards per column in the first response (progressive).')->end()
                        ->integerNode('batch_size')->defaultValue(100)->min(1)->max(500)->info('Cards per column per fragment request (progressive).')->end()
                        ->enumNode('prefetch')->values(['visible', 'eager'])->defaultValue('visible')->info('visible = load when the column end nears the viewport; eager = right away, in the background (at most 2 requests at a time).')->end()
                        ->enumNode('model')->values(['auto', 'view', 'entity'])->defaultValue('auto')->info('view = cards are ' . BoardCardView::class . ' read models (no Task entity, no description, no user row); entity = Task entities with members and users (3.33); auto = view unless the host overrides a card template (manage/_task_card, _task_member_avatar, _task_member_label, _task_menu, _board_column or board) or templates.board.')->end()
                        ->enumNode('menu')->values(['auto', 'inline', 'shared'])->defaultValue('auto')->info('shared = the page prints the task menu entries once (<template id="nowo-task-menu-items">) and each card only its toggle; inline = every card prints its whole menu (3.33); auto = shared unless the host overrides manage/_task_menu or manage/_task_card. Since 3.35.0 the List\'s rows follow it too.')->end()
                    ->end()
                ->end()
                // Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon perf): the List, Gantt and task page of a board with many tasks.
                ->arrayNode('views')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.35.0: the List, Gantt and task page of a board with many tasks.')
                    ->children()
                        ->enumNode('query')->values(['auto', 'legacy'])->defaultValue('auto')->info('auto = the logged time of the List / Gantt / task page rows in one aggregate query, the Gantt links in one query, the task page reads its task\'s family and the board order as ids (no load of the whole board), and the add task / dependency dialogs search the tasks as the user types (task_choices route) instead of listing every task; legacy = the 3.34 queries and pickers.')->end()
                        ->enumNode('pickers')->values(['auto', 'remote', 'choices'])->defaultValue('auto')->info('The parent field of the Add task dialog and the task field of the Add dependency dialog. remote = searched as the user types (UiKit combobox on the task_choices route, at most 20 tasks the user may pick per answer); choices = a list of every task of the board (3.34); auto = remote unless the host overrides manage/_add_task_modal or manage/_task_dependency_dialog. query: legacy always means choices.')->end()
                        ->arrayNode('list')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('progressive')->defaultFalse()->info('true = each List group draws first_batch rows; the others wait in an inert <template> and are drawn batch_size at a time (all at once on the first filter, sort or fold input). Off by default.')->end()
                                ->integerNode('first_batch')->defaultValue(100)->min(1)->max(1000)->info('Rows per group in the first paint (progressive).')->end()
                                ->integerNode('batch_size')->defaultValue(200)->min(1)->max(2000)->info('Rows per group per batch (progressive).')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('default_view_resolver')
                    ->defaultNull()
                    ->info('Since 1.24: service id of a ' . TaskBoardDefaultViewPolicyInterface::class . ' (the view a board opens in for a user: board, list, gantt or, with calendar.enabled, calendar). The plain board route redirects to that route; ?view=board, XHR and links from the same board keep the board view. null = always the board view.')
                ->end()
                // Since 3.14.0 (Beacon 2026-12-01).
                ->booleanNode('fit_viewport')->defaultFalse()->info('Since 3.14.0: true = the board measures the room left under it in its scroll container and takes that height (--nowo-task-board-height, at least --nowo-task-board-min-height, 18rem): the columns scroll inside themselves instead of the page. The 1.15 column tokens keep working when it is off.')->end()
                ->booleanNode('pan')->defaultFalse()->info('Since 3.14.0: true = dragging the board background with a mouse or pen pans it sideways (after 4 px; cards, links, buttons and fields inside the board are not pan handles), and the board is a focusable scroll region that the arrow keys scroll.')->end()
                ->booleanNode('column_resize')->defaultFalse()->info('Since 3.14.0: true = each column header has a resize handle (drag its right edge, or focus it and press the arrow keys) that sets the width of every column for that person, kept in local storage or through board.column_width_preference. Off: no handle.')->end()
                ->scalarNode('column_width_preference')->defaultNull()->info('Since 3.14.0: service id of a ' . TaskBoardColumnWidthPreferenceInterface::class . ': the column width a person chose on a board by dragging a column edge. null = the browser\'s local storage, per person and board.')->end()
                ->booleanNode('toolbar')->defaultTrue()->info('Since 2.0.0: false leaves the strip above the board out. The column-set dialogs stay; a host button opens them with data-nowo-task-board-open.')->end()
                // Since 3.33.0 (TB-HEADER-FORM).
                ->enumNode('add_column_display')->values(self::ADD_COLUMN_DISPLAYS)->defaultValue('icon')->info('Since 3.33.0: icon (default) = the round Add column button of 3.32 (its name in aria-label and title). icon_text = a column-wide slot with the icon and the visible text "Add column", which is its accessible name (no aria-label, no title); tokens --nowo-task-add-column-width, -min-height, -border, -radius.')->end()
                ->integerNode('description_lines')->defaultValue(3)->min(1)->max(6)->info('Since 3.33.0: the lines of the board description shown before Show more (UiKit show_more, 1-6). Default 3, as before.')->end()
                ->enumNode('description_placement')->values(self::DESCRIPTION_PLACEMENTS)->defaultValue('header')->info('Since 3.33.0: header (default, as before) = a text description is the page header\'s intro and a Markdown one sits at the top of the content. content = both formats at the top of the content, full width, folded with Show more after description_lines (shown with templates.page_header false too); the header has no intro. Since 3.35.0 none = the board pages print no description; the host prints it with nowo_task_board_description().')->end()
                // Since 1.30.0 (spec 211).
                ->booleanNode('icon')->defaultFalse()->info('Since 1.30.0: true = the New board form asks for an icon, one emoji of at most 16 bytes. An icon a board already has always shows.')->end()
                ->scalarNode('icon_form_type')->defaultNull()->info('Since 1.30.0: form type of the icon field, e.g. an emoji picker. The bundle\'s constraints always apply. null = a text input.')->end()
                ->arrayNode('icon_form_options')->variablePrototype()->end()->defaultValue([])->end()
                ->enumNode('description_format')->values(['text', 'markdown'])->defaultValue('text')->info('Since 1.30.0: the format of the description of new boards. markdown goes through the text renderer (nowo_task_board_text), folded after three lines in the board header. Existing boards stay text.')->end()
                ->scalarNode('description_form_type')->defaultNull()->info('Since 1.30.0: form type of the description field, with no Twig override, e.g. a Markdown editor. null = a textarea.')->end()
                ->arrayNode('description_form_options')->variablePrototype()->end()->defaultValue([])->end()
                ->booleanNode('advanced_slug')->defaultFalse()->info('Since 1.30.0: true = the slug is folded under Advanced and generated with transliteration.')->end()
                ->scalarNode('scope_provider')->defaultNull()->info('Since 1.30.0: service id of a ' . BoardScopeProviderInterface::class . ': the New board form gets a scope step. null = none.')->end()
            ->end();
    }

    /**
     * Adds a part of the tree.
     */
    private function addBoardPart(ArrayNodeDefinition $board): void
    {
        $board
            ->children()
                ->scalarNode('tenant_label_provider')->defaultNull()->info('Since 1.30.0: service id of a ' . BoardTenantLabelProviderInterface::class . ': board lists show the tenant label and icon. null = none.')->end()
                ->scalarNode('create_dialog_header')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $header): bool => $header !== null && (!is_string($header) || preg_match('/^[A-Za-z0-9-]+$/', $header) !== 1))
                        ->thenInvalid('board.create_dialog_header is an HTTP header name (letters, digits and dashes), e.g. X-Requested-Dialog: %s')
                    ->end()
                    ->info('Since 1.24: request header of the host dialogs (e.g. X-Beacon-Dialog). An invalid New board submission carrying it answers 422 with only the create form (manage/_board_create_form.html.twig) for the dialog; without it, 422 with the index page and the New board dialog open. null = always the index page.')
                ->end()
                ->scalarNode('delete_continuation')
                    ->defaultNull()
                    ->info('Since 3.11.0: service id of a ' . TaskBoardDeleteContinuationInterface::class . ' that finishes a "Delete board" of the web UI the first request could not finish (a big board), e.g. through Messenger. null = the bundle\'s, which goes on after the response is sent (kernel.terminate), with the same user.')
                ->end()
            ->end();
    }

    /**
     * Adds the `board` section; its large children have their own methods.
     */
    private function addBoardSection(ArrayNodeDefinition $rootNode): void
    {
        $board = $rootNode->children()->arrayNode('board');
        $board
            ->addDefaultsIfNotSet();
        $this->addBoardDefaultColumnsAndFollowingSections($board);
        $this->addBoardPart($board);
    }

    /**
     * Adds the `task_panel` to `import` settings.
     */
    private function addTaskPanelToImportSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('task_panel')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('toolbar')->defaultTrue()->info('Since 2.0.0: false leaves the trail and actions out of the task panel, for a host drawer with its own.')->end()
                    ->end()
                ->end()
                ->arrayNode('import')
                    ->addDefaultsIfNotSet()
                    ->info('Task import limits (since 1.22) and the help link of the import forms (since 2.0.0).')
                    ->children()
                        ->arrayNode('help_link')
                            ->addDefaultsIfNotSet()
                            ->info('Since 2.0.0: the default of the import forms\' help link (the include parameter help_link and a Twig global nowo_task_board_import_help_link still win). Needs url, route or url_resolver, and label. Without them: no link.')
                            ->children()
                                ->scalarNode('url')->defaultNull()->info('An http(s) URL or a path on this site.')->end()
                                ->scalarNode('route')->defaultNull()->info('A route name; wins over url.')->end()
                                ->scalarNode('url_resolver')->defaultNull()->info('Since 2.5.0 (TB-17): service id of an ImportHelpLinkUrlResolverInterface that gets the url / route URL (or null) and returns the URL to link, or null for no link. With it, url and route are optional.')->end()
                                ->arrayNode('route_params')->variablePrototype()->end()->defaultValue([])->end()
                                ->scalarNode('label')->defaultNull()->info('Translation key or text.')->end()
                                ->scalarNode('translation_domain')->defaultValue('messages')->end()
                                ->enumNode('anchor_from')->values([null, 'source'])->defaultNull()->info('source = the link\'s #anchor follows the selected import source.')->end()
                                ->scalarNode('access_attribute')->defaultNull()->info('Checked with is_granted() before rendering: without it the user sees no link.')->end()
                                ->enumNode('external')->values(['auto', true, false])->defaultValue('auto')->info('true adds target="_blank" rel="noopener noreferrer"; auto does it for a URL on another host.')->end()
                            ->end()
                        ->end()
                        ->integerNode('max_rows')
                            ->defaultValue(TaskImportOrchestrator::DEFAULT_MAX_ROWS)
                            ->min(1)
                            ->info('The most rows (tasks) one import file may hold; a larger file is refused.')
                        ->end()
                        ->integerNode('max_cell_length')
                            ->defaultValue(DelimitedTableParser::DEFAULT_MAX_CELL_LENGTH)
                            ->min(1)
                            ->info('The longest CSV cell, in bytes; a file with a longer cell is refused.')
                        ->end()
                        ->integerNode('max_columns')
                            ->defaultValue(DelimitedTableParser::DEFAULT_MAX_COLUMNS)
                            ->min(1)
                            ->info('Since 1.22.1: the most columns of a CSV header or row; a wider file is refused before its rows are read.')
                        ->end()
                        ->integerNode('max_cells')
                            ->defaultValue(DelimitedTableParser::DEFAULT_MAX_CELLS)
                            ->min(1)
                            ->info('Since 1.22.1: the most cells of a CSV file (columns × rows, empty cells included); a larger file is refused before it is parsed.')
                        ->end()
                        ->integerNode('max_json_nodes')
                            ->defaultValue(JsonImportGuard::DEFAULT_MAX_NODES)
                            ->min(1)
                            ->info('Since 1.22.1: the weight of a JSON import (about 16 bytes of peak decoded memory per unit: strings by their length, list and object tables at their doubled size; 4 000 000 takes a ClickUp API export of about 2 700 tasks within a 128 MB memory_limit, 7 500 000 with 256 MB takes 5 000); a heavier file is refused before it is decoded.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `comments` to `calendar` settings.
     */
    private function addCommentsToCalendarSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('comments')
                    ->addDefaultsIfNotSet()
                    ->info('Task comments and @mentions (since 1.16).')
                    ->children()
                        ->scalarNode('cause_labeler')->defaultNull()->info('Since 2.10.0 (spec 216): service id of a ' . TaskCommentCauseTextInterface::class . ': how a comment shows why it was written (TaskChangeContext, e.g. an automation rule). null = the cause is not shown.')->end()
                        ->booleanNode('readers_can_comment')
                            ->defaultTrue()
                            ->info('People who may read a task but not edit it (read-only boards) may still comment (comment-only access). false = only editors comment.')
                        ->end()
                        ->scalarNode('mention_resolver')
                            ->defaultNull()
                            ->info('Service id of a ' . TaskMentionCandidatesProviderInterface::class . ': who may be @mentioned (the people who can read the task). null = the board\'s assignable users, else its creator and task members.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('gantt')
                    ->addDefaultsIfNotSet()
                    ->info('Gantt view (since 1.15).')
                    ->children()
                        ->enumNode('week_start')
                            ->values(['monday', 'sunday'])
                            ->defaultValue('monday')
                            ->info('First day of the week: the Weeks scale columns and the week separators of the Days scale.')
                        ->end()
                        ->scalarNode('week_start_resolver')
                            ->defaultNull()
                            ->info('Service id of a ' . WeekStartResolverInterface::class . ' answering the week start per request (e.g. a user preference). null = week_start.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('task_numbers')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.1.0 (spec 214): a readable number per task (#123), its ledger, the numbers on the pages and the task_by_number route. Opt-in: false = no routes, services, mapping or output change. Task::$number is mapped either way: see docs/UPGRADING.md.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->enumNode('scope')
                            ->values(['tenant', 'board'])
                            ->defaultValue('tenant')
                            ->info('tenant: one sequence per tenant, shared by its boards (a board without a tenant key uses its own id). board: one per board.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('calendar')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.1.0 (spec 214): the Calendar view of a board and the task_schedule route. Opt-in: false = no routes, no tab.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('day_annotation_provider')
                            ->defaultNull()
                            ->info('Since 2.14.0 (Beacon spec 204): service id of a ' . CalendarDayAnnotationProviderInterface::class . ': working days, holidays and leave of the viewer (day shading and label) and of the assignees (a warning on a task whose assignee is off on one of its days). null = the calendar of 2.13, unchanged.')
                        ->end()
                        ->booleanNode('skip_non_working_days')
                            ->defaultFalse()
                            ->info('Since 2.14.0: with day_annotation_provider, a dragged task (body or edge) lands on the next working day of the viewer when dropped on a non-working one. false = drops land where they fall, as before.')
                        ->end()
                        ->arrayNode('events')
                            ->addDefaultsIfNotSet()
                            ->info('Since 2.24.0: timed events of the calendar event sources (services implementing ' . CalendarEventSourceInterface::class . ', tag nowo_task_board.calendar_event_source; autoconfigured). Without a source nothing changes.')
                            ->children()
                                ->scalarNode('timezone')
                                    ->defaultNull()
                                    ->info('The timezone the calendar shows event times in and moves events by (an IANA name such as Europe/Madrid). null = the PHP default timezone (date.timezone), read per request.')
                                    ->validate()
                                        ->ifTrue(static fn (mixed $value): bool => $value !== null && (!is_string($value) || !in_array($value, DateTimeZone::listIdentifiers(), true)))
                                        ->thenInvalid('calendar.events.timezone must be null or an IANA timezone identifier, %s given.')
                                    ->end()
                                ->end()
                                ->integerNode('max_per_source')
                                    ->defaultValue(500)
                                    ->min(1)
                                    ->max(5000)
                                    ->info('The most events one source draws on a calendar page; the rest are left out and logged.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `multi_board` to `task_templates` settings.
     */
    private function addMultiBoardToTaskTemplatesSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('multi_board')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.13.0 (Beacon D-20261112-01): the tasks of several boards in one list ("All tasks"), with a Board / Project column, filters, pagination, the workload per person and a CSV / XLSX export. Opt-in: false = no routes, services or output change.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('scope_provider')
                            ->defaultNull()
                            ->info('Service id of a ' . MultiBoardScopeProviderInterface::class . ': the boards each viewer may read here (re-checked with canViewBoard()). null = no board for anyone (deny by default).')
                        ->end()
                        ->scalarNode('path')
                            ->defaultValue('/tools/task-board/tasks')
                            ->info('Path of the list (route nowo_task_board_tasks); the export is <path>/export.{format} (nowo_task_board_tasks_export). May hold route variables (e.g. /orgs/{organisation}/tasks): they reach the provider in MultiBoardViewer::$context. Not copied under tenancy.tenant_paths.')
                            ->validate()
                                ->ifTrue(static fn (mixed $path): bool => !is_string($path) || !str_starts_with($path, '/') || str_contains($path, '{format}'))
                                ->thenInvalid('multi_board.path must start with "/" and must not use {format}.')
                            ->end()
                        ->end()
                        ->integerNode('per_page')
                            ->defaultValue(25)
                            ->info('Default rows per page: 10, 25, 50 or 100 (the page offers the same choices).')
                            ->validate()
                                ->ifNotInArray([10, 25, 50, 100])
                                ->thenInvalid('multi_board.per_page must be 10, 25, 50 or 100.')
                            ->end()
                        ->end()
                        ->integerNode('max_boards')->defaultValue(500)->min(1)->max(2000)->info('The most boards of a scope the list reads (the rest is left out and logged as a warning): bounds the IN-list of the queries and the per-board access checks.')->end()
                        ->integerNode('scan_max_rows')->defaultValue(10000)->min(100)->max(50000)->info('With a label filter the tasks are compared in PHP (tags are JSON): the most tasks one page, workload or export reads for it (an export reads them twice: once to count). Above it the page says the result is partial and the export sends X-Task-Board-Export-Partial.')->end()
                        ->arrayNode('export')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->integerNode('max_rows')->defaultValue(5000)->min(1)->max(100000)->info('The most rows of one CSV / XLSX export (streamed in batches of 500). Above it the export stops there and carries the header X-Task-Board-Export-Truncated.')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('history')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.3.0 (spec 216).')
                    ->children()
                        ->arrayNode('channel_icons')
                            ->info('Since 3.14.0 (Beacon 2026-12-02): the icon of each write channel (web, app, api, mcp, cli) shown before the actor in the history and the comments, as "<set>:<name>" (tabler:robot) or a bare Tabler name; the translated channel is its title and hidden text. Entries you give replace the default of that channel; a channel without an entry gets a generic icon and its visible text. With icon_set: none the translated channel stays visible text.')
                            ->useAttributeAsKey('channel')
                            ->defaultValue(ChannelIcons::DEFAULTS)
                            ->normalizeKeys(false)
                            ->validate()
                                ->ifTrue(static fn (mixed $map): bool => !is_array($map) || array_filter($map, static fn (mixed $icon, mixed $channel): bool => !is_string($channel) || preg_match(ChannelIcons::CHANNEL_PATTERN, $channel) !== 1 || !is_string($icon) || preg_match(ChannelIcons::ICON_PATTERN, $icon) !== 1, ARRAY_FILTER_USE_BOTH) !== [])
                                ->thenInvalid('history.channel_icons maps a channel (lower-case letters, digits, _; at most 16) to an icon name of letters, digits and dashes, with an optional "set:" prefix, e.g. tabler:robot: %s')
                            ->end()
                            ->scalarPrototype()->end()
                        ->end()
                        ->scalarNode('cause_labeler')->defaultNull()->info('Service id of a ' . TaskChangeCauseTextInterface::class . ': how the history shows why a change happened (TaskChangeContext). null = the cause is not shown.')->end()
                    ->end()
                ->end()
                ->arrayNode('recurrence')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.3.0 (spec 215): recurring tasks — the series and occurrence tables, TaskRecurrenceManager, the Repeat section of the task panel, the task_recurrence routes and the repeat icon. No scheduler: the host creates the occurrences (dueSeries(), createOccurrence()). Opt-in: false = no routes, services, mapping or output change.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->integerNode('max_subtasks')->defaultValue(200)->min(0)->max(10000)->info('The most subtasks an occurrence copies; a series over it is refused with the count.')->end()
                    ->end()
                ->end()
                ->arrayNode('trash')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.15.0 (Beacon spec 274): Delete becomes Move to trash — boards, a board\'s tasks (Empty board) and tasks with their subtasks go to the trash as one batch (the task_board_trash table, TaskBoardTrashInterface), every read skips them, a restore brings them back, a purge erases them through the eraser (tracked time kept, detached). Also in the Task API (DELETE trashes; POST /v2/list/{id}/empty, GET /v2/trash, POST /v2/trash/{batchId}/restore; never a purge) and the host operations. Opt-in: false = no table mapping, service, route or output change.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->integerNode('retention_days')->defaultValue(30)->min(1)->max(3650)->info('Days a batch stays in the trash before nowo:task-board:trash:purge (purgeExpired()) erases it.')->end()
                        ->scalarNode('retention_resolver')->defaultNull()->info('Service id of a ' . TaskBoardTrashRetentionInterface::class . ': the retention days per tenant (project, organisation), asked on every purge run. null = retention_days for every tenant.')->end()
                        ->scalarNode('purge_permission')->defaultNull()->info('Service id of a ' . TaskBoardTrashPurgePermissionInterface::class . ': who may Delete for good (besides managing the board). null = every manager of the board. Never offered by the Task API or the host operations.')->end()
                        ->booleanNode('page')->defaultTrue()->info('The bundle\'s trash page (route board_trash) and its menu entry. false: the host shows its own (TaskBoardTrashInterface::entries()); restore and delete for good stay available to its forms.')->end()
                        ->booleanNode('show_trashed_page')->defaultFalse()->info('A trashed board or task URL answers a short "In the trash" page with Restore for who may manage it, instead of 404.')->end()
                    ->end()
                ->end()
                ->arrayNode('task_templates')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.16.0 (Beacon spec 234, FR-061): task templates per board or per tenant — the template table, TaskTemplateManager, the Template picker of the add-task dialog, GET {api.prefix}/v2/list/{id}/taskTemplate and template_id on a new task. Opt-in: false = no table mapping, service, route or output change.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('permission')->defaultNull()->info('Service id of a ' . TaskTemplatePermissionInterface::class . ': who manages and who uses templates. null = DefaultTaskTemplatePermission (manage a board\'s templates with the right to manage the board, a tenant\'s with security.manage_roles; use them with the right to add tasks).')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `task_questions` to `restructure` settings (since 3.13.0 also `time_entries`).
     */
    private function addTaskQuestionsToRestructureSections(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->arrayNode('task_questions')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.23.0 (Beacon spec 242): questions on tasks for the business to answer — options (one recommended), single or multiple choice, an Other text, recipients from the host, a due date; answers superseded and kept; withdraw with a reason. The question tables, TaskQuestionManager, the Questions section of the task page, the Waiting for answer badge and filter, My open questions, the task menu entry and the API routes. Opt-in: false = no table mapping, service, route or output change.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('recipient_resolver')->defaultNull()->info('Service id of a ' . TaskQuestionRecipientResolverInterface::class . ': who may be asked and whom a user answers for. null = DefaultTaskQuestionRecipientResolver (the task\'s mention candidates as user:<id>).')->end()
                        ->scalarNode('external_answers')->defaultNull()->info('Service id of a ' . TaskQuestionExternalAnswerInterface::class . ': the host-signed link where an external recipient answers (shown to the asker and the board managers, never stored). null = none.')->end()
                        ->scalarNode('decision_publisher')->defaultNull()->info('Service id of a ' . TaskQuestionDecisionPublisherInterface::class . ': the Publish decision action of answered questions (the host decides the target, e.g. a wiki page). null = no action.')->end()
                        ->integerNode('max_recipients')->defaultValue(20)->min(1)->max(100)->info('The most recipients of one question.')->end()
                        ->integerNode('max_open_per_task')->defaultValue(20)->min(1)->max(200)->info('The most open questions of one task.')->end()
                        ->integerNode('my_questions_per_page')->defaultValue(25)
                            ->validate()
                                ->ifNotInArray([10, 25, 50, 100])
                                ->thenInvalid('task_questions.my_questions_per_page must be 10, 25, 50 or 100.')
                            ->end()
                        ->end()
                        ->arrayNode('reminders')
                            ->addDefaultsIfNotSet()
                            ->info('Since 3.17.0 (Beacon spec 242 T004): the due reminders of open questions — the command nowo:task-board:questions:remind dispatches TaskBoardEvents::QUESTION_DUE (due_soon / overdue) once per question, kind and due date, with its own marker table task_board_task_question_reminders. Needs task_questions.enabled. Opt-in: false = no table mapping, service or command (TaskQuestionQuery::openDueBetween() is there either way).')
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('move')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.3.0 (spec 217): move a task and its subtasks to another board, and duplicate a task (routes task_move_board and task_duplicate, actions in the task panel). Opt-in: false = no routes and no actions. TaskCopier, TaskMovePlanner and TaskMover are services either way.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->integerNode('max_subtasks')->defaultValue(200)->min(0)->max(10000)->info('The most subtasks a move or a duplicate carries; above it the action is refused with the count.')->end()
                        ->scalarNode('targets')->defaultNull()->info('Service id of a ' . TaskBoardTargetIdsInterface::class . ': the boards offered as a target (any other answers 404). null = the active boards of the task\'s tenant the user may edit.')->end()
                    ->end()
                ->end()
                ->arrayNode('time_entries')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.13.0 (Beacon spec 273, TB-1): where the task page\'s Log time (and the Task API\'s ManualTaskApiTimeEntries) writes.')
                    ->children()
                        ->scalarNode('host_store')->defaultNull()->info('Service id of a ' . TaskTimeHostStoreInterface::class . ': Log time writes into the host\'s store (no task_board_task_time_entries row), the Time section lists its rows beside the bundle\'s. null = the bundle\'s own manual entries (TaskTimeLogger).')->end()
                    ->end()
                ->end()
                ->arrayNode('restructure')
                    ->addDefaultsIfNotSet()
                    ->info('Since 2.19.0 (Beacon spec 234): folders of boards and moves of tasks between the boards of one tenant (TaskBoardRestructureInterface, the Task API folder routes). Always on: a host without folders sees nothing new.')
                    ->children()
                        ->scalarNode('policy')->defaultNull()->info('Service id of a ' . TaskBoardRestructurePolicyInterface::class . ': who may manage folders and restructure a board. null = ManageRightRestructurePolicy (the create-board decision for folders, canManageBoard() for a board).')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds a part of the tree.
     */
    private function addSyncPart(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->booleanNode('enabled')->defaultFalse()->end()
                ->scalarNode('credential_resolver')->defaultNull()->info('Service id of a ' . ProviderCredentialSourceInterface::class . '. Required when enabled: the host keeps the tokens.')->end()
                ->scalarNode('attachment_storage')->defaultNull()->info('Service id of a TaskAttachmentStorageInterface. null = files are counted as refused (storage_disabled).')->end()
                ->scalarNode('inline_image_rewriter')->defaultNull()->info('Service id of an InlineImageRewriterInterface. null = MapInlineImageRewriter.')->end()
                ->scalarNode('limit_checker')->defaultNull()->info('Service id of a SyncLimitCheckerInterface (host quotas). null = no host limit.')->end()
                ->scalarNode('runner')->defaultNull()->info('Service id of a SyncRunnerInterface (e.g. Messenger). null = InlineSyncRunner (one slice per request, the progress page advances the run).')->end()
                ->scalarNode('actor_resolver')->defaultNull()->info('Service id of a SyncActorResolverInterface. null = the user of the request, else the user who linked the board; a disabled user (isEnabled() false) is refused since 1.24.')->end()
                ->scalarNode('actor_checker')->defaultNull()->info('Since 1.24: service id of a Symfony UserCheckerInterface (e.g. security.user_checker.main) run with checkPreAuth() on the actor of the default actor_resolver; an exception refuses the run. null = only isEnabled().')->end()
                ->arrayNode('providers')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('clickup')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultTrue()->end()
                                ->arrayNode('attachment_hosts')
                                    ->scalarPrototype()
                                        ->validate()
                                            ->ifTrue(static fn (mixed $pattern): bool => !is_string($pattern) || !HostAllowlist::isValidPattern($pattern))
                                            ->thenInvalid('An attachment host must be a host name of two labels at least, optionally behind "*." (not "*.com"): %s')
                                        ->end()
                                    ->end()
                                    ->defaultValue(ClickUpTaskProvider::DEFAULT_ATTACHMENT_HOSTS)
                                    ->info('Hosts ClickUp attachments and inline images may be downloaded from (exact, or *.suffix of two labels at least).')
                                ->end()
                            ->end()
                        ->end()
                        // Since 3.12.0: Jira Cloud (API token, `basic` credentials). Off by default: a host turns it on once its
                        // credential source builds Jira credentials (site + account e-mail + token).
                        ->arrayNode('jira')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->info('Since 3.12.0: register the Jira Cloud provider (id "jira"; the host\'s credential source gives basic credentials with the site and e-mail options, or since 3.18.0 oauth credentials with the site and cloud_id options) and, since 3.18.0, the JiraOAuthClient helper.')->end()
                                ->arrayNode('attachment_hosts')
                                    ->scalarPrototype()
                                        ->validate()
                                            ->ifTrue(static fn (mixed $pattern): bool => !is_string($pattern) || !HostAllowlist::isValidPattern($pattern))
                                            ->thenInvalid('An attachment host must be a host name of two labels at least, optionally behind "*." (not "*.com"): %s')
                                        ->end()
                                    ->end()
                                    ->defaultValue(JiraTaskProvider::DEFAULT_ATTACHMENT_HOSTS)
                                    ->info('Hosts Jira attachments may be downloaded from (the site, then its media host).')
                                ->end()
                            ->end()
                        ->end()
                        // Since 3.19.0: Trello (API key + token, `key_token` credentials). Off by default: a host turns it on once its
                        // credential source builds Trello credentials (the token as the secret, the key as the `api_key` option).
                        ->arrayNode('trello')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->info('Since 3.19.0: register the Trello provider (id "trello"; the host\'s credential source must give key_token credentials: the token as the secret, the API key as the api_key option).')->end()
                                ->arrayNode('attachment_hosts')
                                    ->scalarPrototype()
                                        ->validate()
                                            ->ifTrue(static fn (mixed $pattern): bool => !is_string($pattern) || !HostAllowlist::isValidPattern($pattern))
                                            ->thenInvalid('An attachment host must be a host name of two labels at least, optionally behind "*." (not "*.com"): %s')
                                        ->end()
                                    ->end()
                                    ->defaultValue(TrelloTaskProvider::DEFAULT_ATTACHMENT_HOSTS)
                                    ->info('Hosts Trello attachments may be downloaded from (Trello\'s own hosts and its attachment storage).')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('http')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('client')->defaultNull()->info('Service id of an untraced HttpClientInterface (e.g. through a proxy). null = the bundle\'s own client (never the profiler-traced http_client).')->end()
                        ->floatNode('timeout')->defaultValue(10.0)->min(1.0)->end()
                        ->floatNode('max_duration')->defaultValue(30.0)->min(1.0)->end()
                        ->integerNode('max_response_bytes')->defaultValue(8_388_608)->min(1024)->end()
                        ->integerNode('max_inline_wait')->defaultValue(30)->min(0)->info('Seconds a rate-limited call waits inline; a longer wait pauses the run (RateLimited, resumable).')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `attachments` to `node` settings.
     */
    private function addSyncAttachmentsAndFollowingSections(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->arrayNode('attachments')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->integerNode('max_bytes')->defaultValue(26_214_400)->min(1)->end()
                        ->integerNode('max_bytes_per_run')->defaultValue(1_073_741_824)->min(1)->end()
                        ->integerNode('max_redirects')->defaultValue(3)->min(0)->max(10)->end()
                        ->arrayNode('allowed_mime_types')
                            ->scalarPrototype()->end()
                            ->defaultValue(RemoteFileFetcher::DEFAULT_ALLOWED_MIME_TYPES)
                            ->info('Sniffed types allowed; SVG, HTML and executables are always refused.')
                        ->end()
                    ->end()
                ->end()
                ->integerNode('max_tasks_per_run')->defaultValue(5000)->min(1)->end()
                ->integerNode('max_pages_per_run')->defaultValue(1000)->min(1)
                    ->info('Since 1.23 (audit EG-L2): the most task pages one run reads over all its slices; past it the run fails with response_too_large.')
                ->end()
                ->integerNode('max_comments_per_task')->defaultValue(500)->min(0)->end()
                ->integerNode('max_description_length')->defaultValue(100_000)->min(1000)->end()
                ->floatNode('max_archive_ratio')->defaultValue(0.5)->min(0.0)->max(1.0)->end()
                ->integerNode('history_keep')->defaultValue(50)->min(1)->end()
                ->integerNode('container_cache_ttl')->defaultValue(300)->min(0)->end()
                ->integerNode('inline_slice_pages')->defaultValue(5)->min(1)->info('Task pages the inline runner writes per request.')->end()
                ->arrayNode('progress')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('poll_interval_ms')->defaultValue(2000)->min(500)->end()
                    ->end()
                ->end()
                ->arrayNode('badge')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('connect_link')->defaultTrue()->info('Since 1.25.2: false = the connection badge shows nothing for an unlinked board (no "Connect provider" link, no empty strip); a linked board keeps its badge.')->end()
                        ->enumNode('style')->values(['badge', 'strip'])->defaultValue('badge')->info('Since 2.5.0 (TB-16): badge = the inline badge (as before); strip = one UiKit notice strip (provider · list and the status on the left, a progress bar while a run is going, Refresh and Connection on the right). Applies to the bundle\'s own templates.connection_badge partial.')->end()
                        ->booleanNode('progress')->defaultFalse()->info('Since 1.26.3: true = the bundle\'s own connection badge shows a determinate progress bar of the running run (polling board_connection_progress, managers only). The badge data (activeRunId, progressUrl, total, processed, pollInterval) is given either way, for a host template.')->end()
                    ->end()
                ->end()
                // Since 1.25: the people directory, watchers, checklists, tracked time and source lookups.
                ->booleanNode('import_archived')->defaultTrue()->info('Since 1.27.0 (TB-SYNC-3): archived provider tasks are read (ClickUp: a second pass with archived=true) and imported archived. false = 1.26 (an archived task is not created).')->end()
            ->end();
    }

    /**
     * Adds the `status_history` to `node` settings.
     */
    private function addSyncStatusHistoryAndFollowingSections(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->arrayNode('status_history')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_calls_per_run')->defaultValue(200)->min(0)->info('Since 1.27.0 (TB-SYNC-3): "time in status" requests a run may spend on the tasks it creates or changes (0 = never).')->end()
                    ->end()
                ->end()
                ->arrayNode('comments')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_reply_calls_per_run')->defaultValue(500)->min(0)->info('Since 1.27.0: requests for comment threads per run (0 = no replies). The threads past it are reported, and read when the comment or task next changes.')->end()
                    ->end()
                ->end()
                ->arrayNode('custom_fields')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('mode')->values(['typed', 'text', 'both'])->defaultValue('typed')->info('Since 1.27.0 (TB-SYNC-3): typed = board-level field definitions and typed values per task (task panel, list search); text = the 1.23 "Fields (<provider>)" task document only; both.')->end()
                        ->arrayNode('exclude_types')
                            ->info('Since 1.27.0: field types never imported, e.g. [email, phone, text] to minimise personal data (RGPD Art. 5, 25). Default: none, everything is imported. What is stored of these types goes when the task is next written.')
                            ->enumPrototype()->values(array_map(static fn (SyncFieldType $type): string => $type->value, SyncFieldType::cases()))->end()
                        ->end()
                    ->end()
                ->end()
                ->booleanNode('list_as_tag')->defaultFalse()->info('Since 1.25: tag "list:<name>" on tasks synced from a folder or space source.')->end()
                ->arrayNode('diagnostics')
                    ->info('Since 3.28.0 (ClickUp P0): a "Diagnostic run" on the connection page (and nowo:task-board:sync --diagnose) reads a few answers of the provider without importing anything and keeps their shape in task_board_sync_captures, for the Verification panel and its JSON download. Maps that table: run its migration before turning it on.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->info('false = no table mapping, route or button; nowo:task-board:sync --diagnose exits 4.')->end()
                        ->enumNode('mode')->values(['shape', 'redacted'])->defaultValue('shape')->info('shape = key paths and value types only (no value, no text); redacted = also a copy with every id, e-mail, URL, secret, pasted token, person (ids, names, initials…) and custom field value its field type does not allow (a number, a date, an option id, a boolean) replaced, and any other text cut to 40 characters.')->end()
                        ->integerNode('samples_per_kind')->defaultValue(5)->min(1)->max(20)->info('Answers kept per kind (tasks, comments, replies, time entries…) and tasks looked at in detail.')->end()
                        ->integerNode('ttl_days')->defaultValue(7)->min(1)->max(30)->info('Days a diagnostic run\'s samples are kept (removed by the next sync or diagnostic run after that). A connection keeps only its latest run; a manager may delete it at any time.')->end()
                    ->end()
                ->end()
                ->arrayNode('backlog')
                    ->info('Since 3.31.0 (ClickUp complete import, P1): what the per-run budgets leave unread (older comments, threads, details, files, checklist items, time in status, the per-task time fallback\'s position) is kept in task_board_sync_backlog and drained by every run, oldest first; the budgets are no longer totals. Maps that table: run its migration before turning it on.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->info('false = no table mapping; the budgets drop what they leave until the task changes again (as before 3.31.0).')->end()
                        ->integerNode('max_items_per_run')->defaultValue(200)->min(1)->max(10000)->info('Units one run drains: a task revisited (one detail request, then its comments, threads, files and checklists within the run\'s own budgets) or one status-history request (100 tasks with ClickUp\'s bulk endpoint).')->end()
                        ->integerNode('max_attempts')->defaultValue(5)->min(1)->max(100)->info('Failed attempts before a row becomes unavailable (asked again a day later).')->end()
                        ->integerNode('retry_seconds')->defaultValue(3600)->min(60)->max(604800)->info('Seconds before a failed row is tried again.')->end()
                    ->end()
                ->end()
                ->arrayNode('raw_archive')
                    ->info('Since 3.31.0 (ClickUp complete import, P5): an optional host store for what a board cannot keep whole (descriptions and comment bodies over the size limits).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('service')->defaultNull()->info('Service id of a ' . SyncRawArchiveInterface::class . ' (Beacon: StorageKit, context taskboard_sync_archive). null = nothing is archived.')->end()
                        ->integerNode('max_bytes')->defaultValue(16777216)->min(1024)->max(268435456)->info('A payload larger than this is not handed to the archive (counted as archive.too_large).')->end()
                    ->end()
                ->end()
                ->arrayNode('lookup')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cache_pool')->defaultNull()->info('Since 1.25: service id of a PSR-6 pool caching the list search (300 s, keyed by a hash of the connection reference, never the token). null = no cache.')->end()
                    ->end()
                ->end()
                ->booleanNode('people_forget')->defaultFalse()->info('Since 3.4.0 (Beacon spec 208 E): true = the People page offers "Forget this person" (name and e-mail cleared; references and the mapping stay), to whoever manages the board\'s connection AND is allowed by a SYNC_PERSON_FORGET_CHECK listener (denied by default). false = no button, and the route answers 404.')->end()
                ->booleanNode('people_bulk_former')->defaultFalse()->info('Since 1.28.0: true = the People page offers "Mark every unmapped person as a former person" (mapping external, changeable person by person). false = no button, and the route answers 404.')->end()
                ->booleanNode('include_multi_list_tasks')->defaultFalse()->info('Since 1.28.0: true = a ClickUp list source also reads the tasks added to it from other lists (include_timl). Each still appears once, with all its lists; a task belongs to one board.')->end()
                ->booleanNode('full_sync_rereads_details')->defaultFalse()->info('Since 1.28.0: true = a full sync reads each task\'s detail again even when its date did not move (within sync.watchers.max_detail_calls_per_run). For when a new file does not move ClickUp\'s date_updated.')->end()
                ->booleanNode('unmatched_columns_choice')->defaultFalse()->info('Since 1.28.0: true = the link page offers "Columns no status uses" (keep, or delete the empty ones after the first import). false = not drawn; a posted task_board_sync_link[unmatchedColumns] is accepted either way (a host drawing its own dialog).')->end()
            ->end();
    }

    /**
     * Adds the `people` to `checklists` settings.
     */
    private function addSyncPeopleToChecklistsSections(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->arrayNode('people')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('resolver')->defaultNull()->info('Since 1.25: service id of a ' . SyncPersonDirectoryInterface::class . ' (tenant scope, candidates, verified e-mail match). null = DefaultSyncPersonResolver (1.23 e-mail semantics, one directory per board).')->end()
                        ->booleanNode('require_verified_email')->defaultTrue()->info('Since 1.25: an e-mail match is applied automatically only for a verified account; otherwise it is only suggested. false = 1.23 parity for users without isVerified().')->end()
                        ->integerNode('reassign_batch_size')->defaultValue(500)->min(50)->max(2000)->end()
                        // Since 1.27.0 (TB-SYNC-2): the People page / step.
                        ->booleanNode('step')->defaultFalse()->info('Since 1.27.0: true = linking a board does not start the first import: the people are scanned and the manager lands on the People page ("Save and start the import"). false = the import starts at once (1.26); the People page is reachable from the connection page either way.')->end()
                        ->scalarNode('inviter')->defaultNull()->info('Since 1.27.0: service id of a ' . PeopleInvitationInterface::class . ' ("Invite by e-mail" on the People page). null = no invite option.')->end()
                        ->integerNode('page_size')->defaultValue(50)->min(10)->max(200)->info('Since 1.27.0: people per page of the People page.')->end()
                        ->integerNode('candidate_limit')->defaultValue(200)->min(1)->max(1000)->info('Since 1.27.0: the most host users offered in each People select (SyncPersonResolverInterface::candidates()).')->end()
                        ->floatNode('reapply_seconds')->defaultValue(10.0)->min(0.0)->max(60.0)->info('Since 1.27.0: seconds a People save (and the end of each sync) spends re-applying changed mappings to already imported tasks; the rest continues on the next save or sync.')->end()
                        ->arrayNode('scan')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->integerNode('max_task_pages')->defaultValue(1)->min(1)->max(5)->end()
                                ->integerNode('max_comment_tasks')->defaultValue(10)->min(0)->max(50)->end()
                                ->booleanNode('time_window')->defaultTrue()->info('One 30-day time window in the pre-scan when the token is a workspace admin.')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('watchers')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->integerNode('max_detail_calls_per_run')->defaultValue(500)->min(0)->info('Since 1.25: task detail requests (E5) a run may spend on rows that leave out watchers or checklists.')->end()
                    ->end()
                ->end()
                ->arrayNode('checklists')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->integerNode('max_items_per_run')->defaultValue(2000)->min(0)->info('Since 1.25 (audit FP-L1): checklist subtasks a run may create; also counted against sync.limit_checker.')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `time_entries` section.
     */
    private function addSyncTimeEntriesSection(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->arrayNode('time_entries')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('sink')->defaultNull()->info('Since 1.25: service id of a ' . ImportedTimeEntryReceiverInterface::class . '. null = the time_entries phase never runs (the bundle never writes time itself).')->end()
                        ->integerNode('window_days')->defaultValue(30)->min(1)->max(30)->end()
                        ->integerNode('max_assignees_per_call')->defaultValue(25)->min(1)->max(100)->end()
                        ->integerNode('max_entries_per_window')->defaultValue(10_000)->min(10)->info('Above it the window is halved and read again (down to one hour).')->end()
                        ->integerNode('max_windows_per_run')->defaultValue(200)->min(1)->end()
                        ->integerNode('fallback_max_tasks_per_run')->defaultValue(500)->min(1)->end()
                        ->integerNode('max_calls_per_run')->defaultValue(500)->min(1)->info('Since 1.25 (audit FP-L4): time-entry requests one slice may spend, splits included; the run then pauses and resumes from the last delivered split.')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Since 3.2.0 (CU-2): `sync.plans` (the guided import) and `sync.rate_limit` (the per-token budget).
     */
    private function addSyncPlansSection(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->arrayNode('plans')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.2.0 (CU-2): the guided import from ClickUp (import plans: several boards in one resumable job). Needs a sync.credential_resolver that also implements Sync\\Hook\\TenantCredentialSourceInterface; only users granted import_plan (TENANT_ACCESS_CHECK, default: security.manage_roles) see it.')
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->info('true = the import plan routes and the index page\'s "Import from ClickUp". The tables exist with sync.enabled either way.')->end()
                        ->scalarNode('runner')->defaultNull()->info('Service id of a ' . ImportPlanRunnerInterface::class . '. null = the Messenger runner when messenger.enabled, else InlinePlanRunner (one slice per request; the progress page advances the plan).')->end()
                        ->integerNode('inline_slice_seconds')->defaultValue(20)->min(1)->max(300)->info('Seconds one inline slice may take (keep it below max_execution_time).')->end()
                        ->arrayNode('messenger')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->info('Q-CU-9: true = RunImportPlanSlice messages on the host\'s bus (route them to an async transport); needs symfony/messenger.')->end()
                                ->integerNode('slice_seconds')->defaultValue(120)->min(1)->max(300)->info('Seconds one queued slice may take (below the worker\'s time limit and the transport\'s redelivery; at most 300, half the 10-minute takeover window, audit ZBY-L2).')->end()
                            ->end()
                        ->end()
                        ->integerNode('keep_days')->defaultValue(90)->min(1)->info('Q-CU-13: finished plans (summary, report) and abandoned drafts are deleted after this many days, pruned when a plan ends or is created.')->end()
                        ->integerNode('preview_max_pages')->defaultValue(3)->min(1)->max(20)->info('Task pages the preview reads per board; beyond them the counts are estimated.')->end()
                        ->integerNode('preview_max_requests')->defaultValue(60)->min(1)->max(1000)->info('Since the audit ZBY-L4: provider requests one preview page view may make; the boards past it are shown unread.')->end()
                        ->integerNode('preview_seconds')->defaultValue(15)->min(1)->max(120)->info('Seconds one preview page view may read from the provider; the boards past it are shown unread.')->end()
                        ->integerNode('max_items')->defaultValue(200)->min(1)->max(1000)->info('The most boards one plan may fill.')->end()
                    ->end()
                ->end()
                ->arrayNode('rate_limit')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.2.0 (CU-2): the request budget per provider token shared by every process (ClickUp: per token, 100 a minute on most plans).')
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->info('false = no shared budget (429 answers are still handled).')->end()
                        ->scalarNode('storage')->defaultNull()->info('Service id of a PSR-6 pool shared by the web and worker processes. null = cache.app.')->end()
                        ->integerNode('default_limit')->defaultValue(100)->min(1)->info('Requests a minute until the provider\'s X-RateLimit-Limit is seen.')->end()
                        ->floatNode('margin')->defaultValue(0.1)->min(0.0)->max(0.9)->info('Share of the limit left unused (other clients of the same token, races between processes).')->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Adds the `sync` section; its large children have their own methods.
     */
    private function addSyncSection(ArrayNodeDefinition $rootNode): void
    {
        $sync = $rootNode->children()->arrayNode('sync');
        $sync
            ->addDefaultsIfNotSet()
            ->info('Since 1.23: provider connections (ClickUp first). Opt-in: false = no routes, services, mapping or header change.');
        $this->addSyncPart($sync);
        $this->addSyncAttachmentsAndFollowingSections($sync);
        $this->addSyncStatusHistoryAndFollowingSections($sync);
        $this->addSyncPeopleToChecklistsSections($sync);
        $this->addSyncTimeEntriesSection($sync);
        $this->addSyncPlansSection($sync);
        $this->addSyncCreatorSection($sync);
    }

    /**
     * Since 3.16.0 (TB-SYNC-CREATOR, Beacon spec 208 FR-010): the remote creator of an imported task on the cards and the
     * list rows, and the list's *Created by* filter.
     */
    private function addSyncCreatorSection(ArrayNodeDefinition $sync): void
    {
        $sync
            ->children()
                ->arrayNode('creator')
                    ->addDefaultsIfNotSet()
                    ->info('Since 3.16.0 (TB-SYNC-CREATOR): who created an imported task in the provider, shown where the task page shows it since 1.25.')
                    ->children()
                        ->booleanNode('on_cards')
                            ->defaultFalse()
                            ->info('A board card shows "<name> · <provider>" (and the no access to this board badge) when the creator of its task in the provider is no member here (external, unmatched or mapped without board access). One query per page. false = no creator on the cards.')
                        ->end()
                        ->booleanNode('on_list')
                            ->defaultFalse()
                            ->info('The list view offers a Created by column (shown when the viewer ticks it, remembered per board) and a Created by filter: the host users who created tasks on the board and the provider people who created tasks there (person:<id>), names only. One query per page. false = neither.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }
}
