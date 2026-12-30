<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\DependencyInjection;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Nowo\AuditKitBundle\Timeline\TimelineSourceInterface;
use Nowo\CorrelationContract\CorrelationIdProviderInterface;
use Nowo\OutboundUrlGuardBundle\Guard\OutboundUrlGuard;
use Nowo\SearchKitBundle\Provider\Entity\EntitySearchDefinition;
use Nowo\TaskBoardBundle\Api\Controller\TaskApiManagementController;
use Nowo\TaskBoardBundle\Api\Controller\TaskApiQuestionController;
use Nowo\TaskBoardBundle\Api\Controller\TaskApiTemplateController;
use Nowo\TaskBoardBundle\Api\Controller\TaskApiTrashController;
use Nowo\TaskBoardBundle\Api\Controller\TaskApiWriteController;
use Nowo\TaskBoardBundle\Api\Doctrine\JsonTextFunction;
use Nowo\TaskBoardBundle\Api\Hook\AuthorOnlyTaskApiCommentEditPolicy;
use Nowo\TaskBoardBundle\Api\Hook\DenyingTaskApiAttachments;
use Nowo\TaskBoardBundle\Api\Hook\DenyingTaskApiPlanGate;
use Nowo\TaskBoardBundle\Api\Hook\DenyingTaskApiRateLimiter;
use Nowo\TaskBoardBundle\Api\Hook\DenyingTaskApiTimeEntries;
use Nowo\TaskBoardBundle\Api\Hook\EmptyTaskApiMembers;
use Nowo\TaskBoardBundle\Api\Hook\EmptyTaskApiUsers;
use Nowo\TaskBoardBundle\Api\Hook\EmptyTaskApiWorkspace;
use Nowo\TaskBoardBundle\Api\Hook\ManualTaskApiTimeEntries;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiCommentEditPolicyInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiIdempotencyStoreInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiMembersInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiPlanGateInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiRateLimiterInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiRequestAuthenticatorInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiWorkspaceInterface;
use Nowo\TaskBoardBundle\Api\Idempotency\DoctrineTaskApiIdempotencyStore;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiBoardOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiQuestionOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTaskOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTemplateOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTransaction;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTrashOperations;
use Nowo\TaskBoardBundle\Api\Repository\TaskApiQueryRepository;
use Nowo\TaskBoardBundle\Api\Security\TaskApiActors;
use Nowo\TaskBoardBundle\Api\Security\TaskApiCommitWatermark;
use Nowo\TaskBoardBundle\Api\Security\TaskApiConflictResponseFormatter;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatars;
use Nowo\TaskBoardBundle\Bridge\AuditKit\TaskTimelineSource;
use Nowo\TaskBoardBundle\Bridge\SearchKit\BoardSearchDefinition;
use Nowo\TaskBoardBundle\Bridge\SearchKit\TaskSearchDefinition;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\ImportedTimeAggregatorListener;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TaskBoardRecomputeTimeTrackTotalsCommand;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TaskBoardTaskDirectory;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TaskBoardTeamDirectory;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeEntryChangesTotalListener;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackEntryStateReader;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackScopeKeys;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackTaskTimeBillableDefaultProvider;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackTaskTimePeriodLock;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackTaskTimerStarter;
use Nowo\TaskBoardBundle\Bridge\UserKit\TaskBoardUserKitExportProvider;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotationProviderInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotator;
use Nowo\TaskBoardBundle\Calendar\CalendarEventCollector;
use Nowo\TaskBoardBundle\Calendar\CalendarEventSourceInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskBoardWebUrlResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskClientContextPolicyInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskClientPrincipalResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Controller\TaskClientApiController;
use Nowo\TaskBoardBundle\ClientApi\Security\TaskClientApiListener;
use Nowo\TaskBoardBundle\ClientApi\Security\TaskClientAuthenticator;
use Nowo\TaskBoardBundle\ClientApi\TaskClientCursor;
use Nowo\TaskBoardBundle\ClientApi\TaskClientDiscussion;
use Nowo\TaskBoardBundle\ClientApi\TaskClientIdempotency;
use Nowo\TaskBoardBundle\ClientApi\TaskClientLive;
use Nowo\TaskBoardBundle\ClientApi\TaskClientQueries;
use Nowo\TaskBoardBundle\ClientApi\TaskClientQuestionPeople;
use Nowo\TaskBoardBundle\ClientApi\TaskClientReader;
use Nowo\TaskBoardBundle\ClientApi\TaskClientSerializer;
use Nowo\TaskBoardBundle\ClientApi\TaskClientWriter;
use Nowo\TaskBoardBundle\ClientApi\Text\TaskTextTokens;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\NullTaskBoardWebUrlResolver;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\TaskBoardWebUrls;
use Nowo\TaskBoardBundle\Command\TaskBoardSyncCommand;
use Nowo\TaskBoardBundle\Comment\DefaultTaskMentionCandidatesResolver;
use Nowo\TaskBoardBundle\Controller\TaskBoardConnectionController;
use Nowo\TaskBoardBundle\Controller\TaskBoardManageController;
use Nowo\TaskBoardBundle\Controller\TaskBoardSettingsController;
use Nowo\TaskBoardBundle\Controller\TaskCopyController;
use Nowo\TaskBoardBundle\Controller\TaskCustomFieldController;
use Nowo\TaskBoardBundle\Controller\TaskMenuController;
use Nowo\TaskBoardBundle\Controller\TaskSyncImportPlanController;
use Nowo\TaskBoardBundle\Copy\TaskCopier;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\PrivateEntityManagerPass;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\PrivateEntityManagerReferencesPass;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\TaskBoardPortsPass;
use Nowo\TaskBoardBundle\Doctrine\HostCommitEventRelay;
use Nowo\TaskBoardBundle\Doctrine\PrivateEntityManagerMiddleware;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardManagerRegistry;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardMetadataListener;
use Nowo\TaskBoardBundle\Doctrine\TaskRevisionListener;
use Nowo\TaskBoardBundle\Doctrine\Type\TaskBoardUserRefType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\EventListener\TaskBoardRequestBoundarySubscriber;
use Nowo\TaskBoardBundle\EventListener\TimeSpentAggregatorListener;
use Nowo\TaskBoardBundle\Folder\ManageRightRestructurePolicy;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructurePolicyInterface;
use Nowo\TaskBoardBundle\Form\TaskFormType;
use Nowo\TaskBoardBundle\Gantt\ConfiguredWeekStartResolver;
use Nowo\TaskBoardBundle\Gantt\WeekStartResolverInterface;
use Nowo\TaskBoardBundle\Import\ImportHelpLinkResolver;
use Nowo\TaskBoardBundle\Link\TaskObjectLinkResolverInterface;
use Nowo\TaskBoardBundle\Member\DoctrineMemberCardDirectory;
use Nowo\TaskBoardBundle\Member\MemberBadgeProviderInterface;
use Nowo\TaskBoardBundle\Member\MemberBadges;
use Nowo\TaskBoardBundle\Member\MemberCardDirectoryInterface;
use Nowo\TaskBoardBundle\Member\NoMemberBadges;
use Nowo\TaskBoardBundle\Menu\TaskMenuBuilder;
use Nowo\TaskBoardBundle\Menu\TaskTimerStarterInterface;
use Nowo\TaskBoardBundle\Move\DefaultTaskBoardTargets;
use Nowo\TaskBoardBundle\Move\TaskMovePlanner;
use Nowo\TaskBoardBundle\Move\TaskMover;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardScopeProviderInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\NullMultiBoardScopeProvider;
use Nowo\TaskBoardBundle\Number\TaskNumberBackfiller;
use Nowo\TaskBoardBundle\Number\TaskNumberLedger;
use Nowo\TaskBoardBundle\Number\TaskNumberListener;
use Nowo\TaskBoardBundle\PersonalData\TaskBoardPersonalDataExporter;
use Nowo\TaskBoardBundle\PersonalData\TaskBoardPersonalDataExporterInterface;
use Nowo\TaskBoardBundle\Port\Internal\InlineImageRewriterInterface;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\SyncActorResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\SyncLimitCheckerInterface;
use Nowo\TaskBoardBundle\Port\Internal\SyncPersonResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskApiAttachmentsInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskApiAuthenticatorInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskApiTimeEntriesInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskAssigneeProviderInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskAttachmentStorageInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskBoardDefaultViewResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskBoardTargetsInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskMentionCandidatesResolverInterface;
use Nowo\TaskBoardBundle\Provenance\NoWriteProvenance;
use Nowo\TaskBoardBundle\Provenance\ScopedWriteProvenance;
use Nowo\TaskBoardBundle\Provenance\WriteChannelScope;
use Nowo\TaskBoardBundle\Provenance\WriteProvenanceProviderInterface;
use Nowo\TaskBoardBundle\Question\DefaultTaskQuestionRecipientResolver;
use Nowo\TaskBoardBundle\Question\Reminder\Command\TaskQuestionRemindCommand;
use Nowo\TaskBoardBundle\Question\Reminder\TaskQuestionReminder;
use Nowo\TaskBoardBundle\Question\TaskQuestionManager;
use Nowo\TaskBoardBundle\Question\TaskQuestionQuery;
use Nowo\TaskBoardBundle\Question\TaskQuestionRecipientResolverInterface;
use Nowo\TaskBoardBundle\Question\TaskQuestionView;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangeCollector;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangePublisherInterface;
use Nowo\TaskBoardBundle\Recurrence\TaskRecurrenceBoardListener;
use Nowo\TaskBoardBundle\Recurrence\TaskRecurrenceManager;
use Nowo\TaskBoardBundle\Recurrence\TaskRecurrenceView;
use Nowo\TaskBoardBundle\Repository\BoardCardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\BoardColumnRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\BoardIndexSummaries;
use Nowo\TaskBoardBundle\Repository\ColumnSetRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmBoardColumnRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmColumnSetRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmOrderedRowLock;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskBoardRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskCommentRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskDependencyRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskDocumentRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskLinkRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskMemberRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskReferenceLookup;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskTimeEntryRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskTreeStore;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTeamMemberRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineSubtaskCounts;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskChoiceSearch;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskPageTree;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskTimeTotals;
use Nowo\TaskBoardBundle\Repository\SubtaskCountsInterface;
use Nowo\TaskBoardBundle\Repository\TaskBoardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskChoiceSearchInterface;
use Nowo\TaskBoardBundle\Repository\TaskCommentRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskDependencyLinksInterface;
use Nowo\TaskBoardBundle\Repository\TaskDependencyRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskDependentsLookupInterface;
use Nowo\TaskBoardBundle\Repository\TaskDocumentRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskLinkRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Repository\TaskReferenceLookupInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeEntryRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeTotalsInterface;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Nowo\TaskBoardBundle\Routing\TenantPaths;
use Nowo\TaskBoardBundle\Routing\TenantPathUrlGenerator;
use Nowo\TaskBoardBundle\Search\DoctrineTaskTextSearch;
use Nowo\TaskBoardBundle\Search\Header\BoardHeaderSearch;
use Nowo\TaskBoardBundle\Search\Header\SearchBoardScope;
use Nowo\TaskBoardBundle\Search\Header\SearchHitMapper;
use Nowo\TaskBoardBundle\Search\Header\SearchTenants;
use Nowo\TaskBoardBundle\Search\Header\SearchViewers;
use Nowo\TaskBoardBundle\Search\Header\TaskCommentTextMatchFunction;
use Nowo\TaskBoardBundle\Search\Header\TaskHeaderSearch;
use Nowo\TaskBoardBundle\Search\Header\TaskSearchExtras;
use Nowo\TaskBoardBundle\Search\Header\TaskTextMatch;
use Nowo\TaskBoardBundle\Search\Header\TaskTextMatchFunction;
use Nowo\TaskBoardBundle\Search\TaskTextSearchInterface;
use Nowo\TaskBoardBundle\Search\TaskTextSearchMetadataListener;
use Nowo\TaskBoardBundle\Section\TaskHostSections;
use Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;
use Nowo\TaskBoardBundle\Security\AllowAllTaskBoardAccessChecker;
use Nowo\TaskBoardBundle\Security\ConfigurableTaskBoardAccessChecker;
use Nowo\TaskBoardBundle\Security\NullTaskBoardTeamMembershipResolver;
use Nowo\TaskBoardBundle\Security\TaskAccessDeciders;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdicts;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdictsFlushListener;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskBoardTeamMembershipResolverInterface;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Nowo\TaskBoardBundle\Service\BoardCardsLoader;
use Nowo\TaskBoardBundle\Service\OrderedRowLockInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardCreator;
use Nowo\TaskBoardBundle\Service\TaskBoardDeleteContinuationInterface;
use Nowo\TaskBoardBundle\Service\TaskCommands;
use Nowo\TaskBoardBundle\Service\TaskEventDeferral;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Nowo\TaskBoardBundle\Service\TaskLinkAttacher;
use Nowo\TaskBoardBundle\Service\TaskTimeBillableDefaultProviderInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeBillableService;
use Nowo\TaskBoardBundle\Service\TaskTimeHostLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;
use Nowo\TaskBoardBundle\Support\ChannelIcons;
use Nowo\TaskBoardBundle\Support\ColumnIcon;
use Nowo\TaskBoardBundle\Sync\Archive\NullSyncRawArchive;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveEraser;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveInterface;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiver;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncCaptureEraser;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncDiagnostics;
use Nowo\TaskBoardBundle\Sync\Field\SyncCustomFieldWriter;
use Nowo\TaskBoardBundle\Sync\File\OutboundUrlGuardAdapter;
use Nowo\TaskBoardBundle\Sync\File\UrlGuardInterface;
use Nowo\TaskBoardBundle\Sync\Hook\ConnectionCreatorActorResolver;
use Nowo\TaskBoardBundle\Sync\Hook\DefaultSyncPersonResolver;
use Nowo\TaskBoardBundle\Sync\Hook\InlineSyncRunner;
use Nowo\TaskBoardBundle\Sync\Hook\MapInlineImageRewriter;
use Nowo\TaskBoardBundle\Sync\Hook\NullSyncLimitChecker;
use Nowo\TaskBoardBundle\Sync\Hook\NullTaskAttachmentStorage;
use Nowo\TaskBoardBundle\Sync\Hook\ProviderCredentialSourceInterface;
use Nowo\TaskBoardBundle\Sync\Hook\SyncActorProviderInterface;
use Nowo\TaskBoardBundle\Sync\Hook\SyncRunnerInterface;
use Nowo\TaskBoardBundle\Sync\Http\ProviderHttpClient;
use Nowo\TaskBoardBundle\Sync\Http\ProviderRateBudget;
use Nowo\TaskBoardBundle\Sync\OAuth\ClickUpOAuthClient;
use Nowo\TaskBoardBundle\Sync\OAuth\JiraOAuthClient;
use Nowo\TaskBoardBundle\Sync\People\PeopleMappingService;
use Nowo\TaskBoardBundle\Sync\People\TaskSyncPeopleReassigner;
use Nowo\TaskBoardBundle\Sync\People\TaskSyncPeopleScanner;
use Nowo\TaskBoardBundle\Sync\People\TaskSyncPersonRepository;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanPreviewer;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanRunner;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanRunnerInterface;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanService;
use Nowo\TaskBoardBundle\Sync\Plan\InlinePlanRunner;
use Nowo\TaskBoardBundle\Sync\Plan\MessengerPlanRunner;
use Nowo\TaskBoardBundle\Sync\Plan\RunImportPlanSlice;
use Nowo\TaskBoardBundle\Sync\Plan\RunImportPlanSliceHandler;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\ClickUpTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReader;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read\ClickUpReadInterface;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraIssueMapper;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\TaskProviderInterface as SyncTaskProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloCardMapper;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloTaskProvider;
use Nowo\TaskBoardBundle\Sync\Repository\ImportPlanStore;
use Nowo\TaskBoardBundle\Sync\SyncChecklistWriter;
use Nowo\TaskBoardBundle\Sync\SyncTaskDetailsWriter;
use Nowo\TaskBoardBundle\Sync\SyncTaskWriter;
use Nowo\TaskBoardBundle\Sync\TaskBoardSyncService;
use Nowo\TaskBoardBundle\Sync\Time\TimeEntryPhase;
use Nowo\TaskBoardBundle\Sync\View\ConnectionBadgeProvider;
use Nowo\TaskBoardBundle\Sync\View\SyncFieldViewProvider;
use Nowo\TaskBoardBundle\Sync\View\SyncPeopleViewProvider;
use Nowo\TaskBoardBundle\Template\DefaultTaskTemplatePermission;
use Nowo\TaskBoardBundle\Template\TaskTemplateManager;
use Nowo\TaskBoardBundle\Template\TaskTemplatePermissionInterface;
use Nowo\TaskBoardBundle\Tenancy\SlugTaskBoardTenantResolver;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantResolverInterface;
use Nowo\TaskBoardBundle\Transition\AllowAllColumnTransitionPolicy;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionRequirementsInterface;
use Nowo\TaskBoardBundle\Transition\HumansOnlyColumnTransitionPolicy;
use Nowo\TaskBoardBundle\Transition\NoColumnTransitionRequirements;
use Nowo\TaskBoardBundle\Trash\Command\TaskBoardTrashPurgeCommand;
use Nowo\TaskBoardBundle\Trash\ConfiguredTaskBoardTrashRetention;
use Nowo\TaskBoardBundle\Trash\ManagerTaskBoardTrashPurgePermission;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashedPageListener;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashInterface;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashPurgePermissionInterface;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashRetentionInterface;
use Nowo\TaskBoardBundle\Tree\TaskTreeStoreInterface;
use Nowo\TaskBoardBundle\Twig\TaskBoardTrashTwigExtension;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\TaskBoardBundle\User\TaskBoardUserDirectoryInterface;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\View\NullTaskBoardDefaultViewResolver;
use Nowo\TimeTrackBundle\Event\TimeEntryCreatedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryImportedEvent;
use Nowo\TimeTrackBundle\Event\TimeEntryVoidedEvent;
use Nowo\TimeTrackBundle\Event\TimeTrackEvents;
use Nowo\TimeTrackBundle\Integration\TaskDirectoryInterface;
use Nowo\TimeTrackBundle\Integration\TimeEntryBillableDefaultProviderInterface;
use Nowo\TimeTrackBundle\Query\TimeEntryQueryInterface;
use Nowo\TimeTrackBundle\Repository\TimeEntryRepositoryInterface;
use Nowo\TimeTrackBundle\Repository\TimesheetRepositoryInterface;
use Nowo\TimeTrackBundle\Service\TimerService;
use Nowo\TimeTrackBundle\Timesheet\PeriodLockGuard;
use Nowo\TimeTrackBundle\Timesheet\TimesheetScopeProviderInterface;
use Nowo\TransactionDoctrine\Symfony\Conflict\ConflictResponseFormatterInterface;
use Nowo\UserKitBundle\PersonalData\PersonalDataExportProviderInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\ClassExistenceResource;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;

use function array_column;
use function array_key_exists;
use function class_exists;
use function defined;
use function in_array;
use function interface_exists;
use function is_array;
use function is_bool;
use function is_string;
use function rtrim;
use function sprintf;

/**
 * Loads bundle configuration and registers services.
 */
final class TaskBoardExtension extends Extension implements PrependExtensionInterface
{
    /** Since 3.4.0: UserKit's export section contract (optional dependency: a literal, so the bundle loads without it). */
    public const USER_KIT_EXPORT_PROVIDER_INTERFACE = PersonalDataExportProviderInterface::class;

    /** Since 3.7.0: AuditKit's timeline source contract (nowo-tech/audit-kit-bundle >= 2.2, optional). */
    public const AUDIT_KIT_TIMELINE_SOURCE = TimelineSourceInterface::class;

    /** Since 3.7.0: the tag AuditKit's timeline merger collects. */
    public const AUDIT_KIT_TIMELINE_SOURCE_TAG = 'nowo_audit_kit.timeline_source';

    private const TIPTAP_EXTENSION = 'nowo_tiptap_editor';

    /** Since 2.25.0: SearchKit's `EntitySearchDefinition::TAG` (a literal: SearchKit is optional). */
    public const SEARCH_KIT_DEFINITION_TAG = 'nowo_search_kit.entity_definition';

    /** Tiptap profile used by {@see TaskFormType} for the description. */
    public const TIPTAP_TASK_PROFILE = 'task';

    /**
     * @param string $timeTrackProviderInterface Interface whose presence enables the optional TimeTrack bridge (since
     *                                           2.28.0 the 1.23 TaskDirectoryInterface)
     * @param string $timeTrackImportedEvent Since 1.25: event class whose presence (TimeTrack >= 1.11) enables the
     *                                       imported-time aggregation
     * @param string $timeTrackEntryCreatedEvent Since 1.26.1: event class whose presence (TimeTrack >= 1.14) enables the
     *                                           aggregation of manual and calendar entries
     * @param string $timeTrackBillableDefaults Since 2.12.0: interface whose presence (TimeTrack >= 1.21) makes TimeTrack's
     *                                          billable default the default of manual entries
     * @param string $timeTrackPeriodLockGuard Since 2.12.0: class whose presence (TimeTrack >= 1.13) puts manual entries
     *                                         under TimeTrack's period lock
     */
    public function __construct(
        private readonly string $timeTrackProviderInterface = TaskDirectoryInterface::class,
        private readonly string $timeTrackImportedEvent = TimeEntryImportedEvent::class,
        private readonly string $timeTrackEntryCreatedEvent = TimeEntryCreatedEvent::class,
        private readonly string $timeTrackBillableDefaults = self::TIME_TRACK_BILLABLE_DEFAULTS,
        private readonly string $timeTrackPeriodLockGuard = PeriodLockGuard::class,
        // Since 2.22.0: interface whose presence registers the Task API's conflict formatter (transaction-doctrine >= 1.3).
        private readonly string $conflictFormatterInterface = ConflictResponseFormatterInterface::class,
        // Since 2.22.0: the service id of TimeTrack's timer use cases ("Start timer" of the task menu).
        private readonly string $timeTrackTimerService = self::TIME_TRACK_TIMER_SERVICE,
        // Since 2.28.0: TimeTrack's deprecated 1.x scope port (removed in TimeTrack 2.0), a string so a TimeTrack without it
        // still loads: while it exists it is the service TimeTrack registers, else its framework-free twin is asked.
        private readonly string $timeTrackLegacyScopeProvider = self::TIME_TRACK_LEGACY_SCOPE_PROVIDER,
        // Since 3.7.0 (Beacon spec 235): interface whose presence (AuditKit >= 2.2) registers the task timeline source.
        private readonly string $timelineSourceInterface = self::AUDIT_KIT_TIMELINE_SOURCE,
        // Since 3.9.0: event class whose presence (TimeTrack >= 2.5) makes the task total follow voids and corrections.
        private readonly string $timeTrackVoidedEvent = self::TIME_TRACK_VOIDED_EVENT,
    ) {
    }

    /** Since 3.9.0 (audit ZFT-I1): TimeTrack's entry repository service, which also answers the per-task effort. */
    public const TIME_TRACK_ENTRY_REPOSITORY = TimeEntryRepositoryInterface::class;

    /** Since 3.9.0: TimeTrack 2.5's void event (a string: TimeTrack 1.x has no such class). */
    public const TIME_TRACK_VOIDED_EVENT = TimeEntryVoidedEvent::class;

    /** Since 2.28.0: TimeTrack's deprecated 1.x scope port (TimeTrack < 2.0). */
    public const TIME_TRACK_LEGACY_SCOPE_PROVIDER = TimesheetScopeProviderInterface::class;

    /** Since 2.22.0: TimeTrack's timer use cases (its service id is the class). */
    public const TIME_TRACK_TIMER_SERVICE = TimerService::class;

    /** Since 2.12.0: TimeTrack's billable default port (TimeTrack >= 1.21); a string, so older TimeTrack still loads. */
    public const TIME_TRACK_BILLABLE_DEFAULTS = TimeEntryBillableDefaultProviderInterface::class;

    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config        = $this->processConfiguration($configuration, $configs);

        self::assertLiteralBooleans(['security.allow_unauthenticated' => $config['security']['allow_unauthenticated']]);

        $prefix = rtrim((string) $config['table_prefix'], '_');
        $emName = (string) $config['database']['entity_manager'];

        $container->setParameter('nowo_task_board.user_class', $config['user_class']);
        $container->setParameter('nowo_task_board.table_prefix', $config['table_prefix']);
        $container->setParameter('nowo_task_board.tasks_table', $prefix . '_tasks');
        $container->setParameter('nowo_task_board.boards_table', $prefix . '_boards');
        $container->setParameter('nowo_task_board.teams_table', $prefix . '_teams');
        $container->setParameter('nowo_task_board.team_members_table', $prefix . '_team_members');
        $container->setParameter('nowo_task_board.route_prefix', $config['route_prefix']);
        $container->setParameter('nowo_task_board.dashboard_route', $config['dashboard_route']);
        $container->setParameter('nowo_task_board.routes', $config['routes']);
        // Since 2.0.0: web_ui.templates wins over the same page key of templates.
        $config['templates'] = $config['web_ui']['templates'] + $config['templates'];
        $container->setParameter('nowo_task_board.templates', $config['templates']);
        $container->setParameter('nowo_task_board.web_ui.layout_template', $config['web_ui']['layout_template']);
        // Since 2.22.0: null follows UiKit's theme.context_menus.
        $container->setParameter('nowo_task_board.web_ui.context_menus', $config['web_ui']['context_menus']);
        // Since 3.16.0 (TB-GANTT-FOLD, TB-DRAWER-STAY).
        $container->setParameter('nowo_task_board.web_ui.tree_fold', (bool) $config['web_ui']['tree_fold']);
        $container->setParameter('nowo_task_board.web_ui.drawer_stay', (bool) $config['web_ui']['drawer_stay']);
        $container->setParameter('nowo_task_board.web_ui.index.card_title', (bool) $config['web_ui']['index']['card_title']);
        // Since 3.24.0 (TB-IMPORT-HOST).
        $container->setParameter('nowo_task_board.web_ui.import_dialog.actions_order', $config['web_ui']['import_dialog']['actions_order']);
        // Since 3.33.0 (TB-HEADER-FORM): the Add task form layout, the description height, Add column, the board description.
        $container->setParameter('nowo_task_board.web_ui.add_task.layout', $config['web_ui']['add_task']['layout']);
        $container->setParameter('nowo_task_board.web_ui.add_task.description_rows', $config['web_ui']['add_task']['description_rows']);
        $container->setParameter('nowo_task_board.board.add_column_display', $config['board']['add_column_display']);
        $container->setParameter('nowo_task_board.board.description_lines', $config['board']['description_lines']);
        $container->setParameter('nowo_task_board.board.description_placement', $config['board']['description_placement']);
        // Since 3.33.0 (TB-HEADER-FORM): with column_transition_requirements set, a column whose create requires fields
        // sends its quick add to the Add task dialog.
        $container->setParameter('nowo_task_board.quick_add.requirements', $config['column_transition_requirements'] !== null);
        // Since 3.16.0 (TB-SYNC-CREATOR): read by the Twig extension even without sync.enabled (then nothing is shown).
        $container->setParameter('nowo_task_board.sync.creator.on_cards', (bool) $config['sync']['creator']['on_cards']);
        $container->setParameter('nowo_task_board.sync.creator.on_list', (bool) $config['sync']['creator']['on_list']);
        $container->setParameter('nowo_task_board.templates.page_header', $config['templates']['page_header']);
        $container->setParameter('nowo_task_board.board.toolbar', $config['board']['toolbar']);
        // Since 3.14.0 (Beacon 2026-12-01): the board fits the screen, pans by dragging, remembers a dragged column width.
        $container->setParameter('nowo_task_board.board.fit_viewport', $config['board']['fit_viewport']);
        $container->setParameter('nowo_task_board.board.pan', $config['board']['pan']);
        $container->setParameter('nowo_task_board.board.column_resize', $config['board']['column_resize']);
        $container->setParameter('nowo_task_board.task_panel.toolbar', $config['task_panel']['toolbar']);
        $container->setParameter('nowo_task_board.templates.task_time_before', $config['templates']['task_time_before']);
        // Since 3.8.0: the host sections and tabs of the task page.
        $container->setParameter('nowo_task_board.templates.task_sections', $config['templates']['task_sections']);
        $container->setParameter('nowo_task_board.templates.task_tabs', $config['templates']['task_tabs']);
        $container->setParameter('nowo_task_board.templates.filters_collapse', $config['templates']['filters_collapse']);
        $container->setParameter('nowo_task_board.templates.filters_form_class', $config['templates']['filters_form_class']);
        $container->setParameter('nowo_task_board.templates.connection_badge', $config['templates']['connection_badge']);
        // Since 1.25.2: read by the Twig globals even without sync.enabled (the badge is then never rendered).
        $container->setParameter('nowo_task_board.sync.badge.connect_link', (bool) $config['sync']['badge']['connect_link']);
        // Since 2.5.0 (TB-16).
        $container->setParameter('nowo_task_board.sync.badge.style', $config['sync']['badge']['style']);
        $container->setParameter('nowo_task_board.security', $config['security']);
        $container->setParameter('nowo_task_board.security.allow_unauthenticated', $config['security']['allow_unauthenticated']);
        $container->setParameter('nowo_task_board.tenancy', $config['tenancy']);
        $container->setParameter('nowo_task_board.tenancy.enabled', $config['tenancy']['enabled']);
        $container->setParameter('nowo_task_board.tenancy.single_board', $config['tenancy']['single_board']);
        $container->setParameter('nowo_task_board.tenancy.tenant_paths', $config['tenancy']['tenant_paths']);
        $container->setParameter('nowo_task_board.board.default_columns', $config['board']['default_columns']);
        $container->setParameter('nowo_task_board.board.top_level_only', $config['board']['top_level_only']);
        $container->setParameter('nowo_task_board.board.column_icons', $config['board']['column_icons']);
        // Since 2.9.0: the icon ids a column may name besides an emoji (column_icons and the default columns' ids), and the
        // column icon widget.
        $container->setParameter('nowo_task_board.board.column_icon_ids', $this->columnIconIds($config['board']));
        $container->setParameter('nowo_task_board.board.column_icon_form', [
            'icon_form_type'    => $config['board']['column_icon_form_type'],
            'icon_form_options' => $config['board']['column_icon_form_options'],
            'icon_known_ids'    => $this->columnIconIds($config['board']),
            // Since 2.16.0 (spec 234): the humans-only toggle; by default only with a column transition policy.
            'humans_only_field' => $config['board']['column_humans_only_field'] ?? (is_string($config['column_transition_policy']) && $config['column_transition_policy'] !== ''),
        ]);
        $container->setParameter('nowo_task_board.board.max_tasks', $config['board']['max_tasks']);
        // Since 3.34.0 (TB-BOARD-ALL-TASKS): board.cards; `auto` of model / menu is resolved by BoardCardTemplateOverridesPass.
        $container->setParameter('nowo_task_board.board.cards', $config['board']['cards']);
        $container->setAlias(MemberCardDirectoryInterface::class, $this->serviceOr($config['member_card_directory'] ?? null, DoctrineMemberCardDirectory::class));
        $container->setParameter('nowo_task_board.board.cards.query', $config['board']['cards']['query']);
        $container->setParameter('nowo_task_board.board.cards.progressive', $config['board']['cards']['progressive']);
        $container->setParameter('nowo_task_board.board.cards.prefetch', $config['board']['cards']['prefetch']);
        $container->setParameter('nowo_task_board.board.cards.model_resolved', $config['board']['cards']['model']);
        $container->setParameter('nowo_task_board.board.cards.menu_resolved', $config['board']['cards']['menu']);
        // Since 3.34.0 (audit ZRO-v-L2): `auto` also falls back to `inline` at run time when a menu route refuses `__TASK__`.
        $container->setParameter('nowo_task_board.board.cards.menu_auto', $config['board']['cards']['menu'] === 'auto');
        // Since 2.20.0 (Beacon spec 234, T004).
        $container->setParameter('nowo_task_board.max_subtask_depth', $config['max_subtask_depth'] ?? null);
        $container->setParameter('nowo_task_board.board.create_dialog_header', $config['board']['create_dialog_header']);
        // Since 1.30.0 (spec 211).
        $container->setParameter('nowo_task_board.board.form_options', [
            'icon_field'               => $config['board']['icon'],
            'icon_form_type'           => $config['board']['icon_form_type'],
            'icon_form_options'        => $config['board']['icon_form_options'],
            'description_form_type'    => $config['board']['description_form_type'],
            'description_form_options' => $config['board']['description_form_options'],
            'advanced_slug'            => $config['board']['advanced_slug'],
        ]);
        $container->setParameter('nowo_task_board.board.advanced_slug', $config['board']['advanced_slug']);
        $container->setParameter('nowo_task_board.board.description_format', $config['board']['description_format'] === 'markdown' ? 'markdown' : null);
        $container->setParameter('nowo_task_board.import.max_rows', $config['import']['max_rows']);
        $container->setParameter('nowo_task_board.import.max_cell_length', $config['import']['max_cell_length']);
        $container->setParameter('nowo_task_board.import.max_columns', $config['import']['max_columns']);
        $container->setParameter('nowo_task_board.import.max_cells', $config['import']['max_cells']);
        $container->setParameter('nowo_task_board.import.max_json_nodes', $config['import']['max_json_nodes']);
        $container->setParameter('nowo_task_board.gantt.week_start', $config['gantt']['week_start']);
        $container->setParameter('nowo_task_board.comments.readers_can_comment', $config['comments']['readers_can_comment']);

        if (
            $config['security']['allow_unauthenticated'] !== true
            && !$this->isSecurityBundleAvailable($container)
        ) {
            throw new LogicException('TaskBoardBundle manage UI requires symfony/security-bundle when security.allow_unauthenticated is false.');
        }

        $this->registerRepositories($container, $emName);
        $this->registerUserReferences($container, $config);
        $this->registerMetadataListener($container, $prefix, $config['user_class'], (string) $config['database']['user_reference']);
        $this->registerAccessChecker($container, $config['security']);
        $this->registerResourceAccessChecker($container, $config['security']);
        $this->registerTeamResolver($container, $config['team_membership_resolver'] ?? null);
        $this->registerTenantResolver($container, $config['tenancy']['resolver']);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
        // Since 3.34.0: after services.yaml, whose resource scan would register these again with their defaults.
        $container->setDefinition(DoctrineSubtaskCounts::class, (new Definition(DoctrineSubtaskCounts::class))
            ->setAutowired(false)
            ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName))));
        $container->setAlias(SubtaskCountsInterface::class, DoctrineSubtaskCounts::class);
        $container->setDefinition(DoctrineMemberCardDirectory::class, (new Definition(DoctrineMemberCardDirectory::class))
            ->setAutowired(false)
            ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)))
            ->setArgument('$users', new Reference(TaskBoardUsers::class))
            ->setArgument('$avatars', new Reference(TaskMemberAvatars::class))
            ->setArgument('$avatarResolver', new Reference(TaskMemberAvatarResolverInterface::class)));
        $container->setDefinition(BoardCardsLoader::class, (new Definition(BoardCardsLoader::class))
            ->setAutowired(false)
            ->setArgument('$subtasks', new Reference(SubtaskCountsInterface::class))
            ->setArgument('$directory', new Reference(MemberCardDirectoryInterface::class))
            ->setArgument('$memberBadges', new Reference(MemberBadges::class))
            ->setArgument('$topLevelOnly', $config['board']['top_level_only'])
            ->setArgument('$max', $config['board']['cards']['max'])
            ->setArgument('$progressive', $config['board']['cards']['progressive'])
            ->setArgument('$firstBatch', $config['board']['cards']['first_batch'])
            ->setArgument('$batchSize', $config['board']['cards']['batch_size']));
        $this->registerViews($container, $config, $emName);
        // Since 3.3.0: the board's Custom fields page and its header action.
        $fieldsPage = (bool) $config['web_ui']['custom_fields_page'];
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$customFieldsEnabled', $fieldsPage);
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$customFieldsPage', $fieldsPage);
        if (!$fieldsPage) {
            $container->removeDefinition(TaskCustomFieldController::class);
        }
        $this->registerTimeTrackIntegration($container, $loader);
        $this->registerTenantUrlGenerator($container, $config['tenancy']['enabled']);
        $this->registerAssigneeProvider($container, $config['assignee_provider']);
        $this->registerTextSearch($container, $config['search'], $emName);
        $this->registerHeaderSearch($container, $config['search_kit'], $emName, $config['search']);
        $container->getDefinition(HumansOnlyColumnTransitionPolicy::class)->setArgument('$allowChecklist', $config['humans_only_policy']['allow_checklist']);
        // Since 2.16.0 (spec 234, FR-014): whether a task may enter a column; default: always.
        $container->setAlias(ColumnTransitionPolicyInterface::class, $this->serviceOr($config['column_transition_policy'], AllowAllColumnTransitionPolicy::class));
        // Since 3.27.0 (Beacon minor B): the fields a transition requires; default: none.
        $container->setAlias(ColumnTransitionRequirementsInterface::class, $this->serviceOr($config['column_transition_requirements'], NoColumnTransitionRequirements::class));
        $this->registerMemberBadgesAndProvenance($container, $config);
        $this->registerTimelineSource($container, $emName);
        $this->registerWeekStartResolver($container, $config['gantt']);
        $this->registerMentionResolver($container, $config['comments']['mention_resolver']);
        // Since 1.24: the host's default board view per user, else the board view.
        $container->setAlias(TaskBoardDefaultViewResolverInterface::class, $this->serviceOr($config['board']['default_view_resolver'], NullTaskBoardDefaultViewResolver::class));
        // Since 3.14.0 (TB-WIDTH): the host's store of a dragged column width.
        if (is_string($config['board']['column_width_preference']) && $config['board']['column_width_preference'] !== '') {
            $container->getDefinition(TaskBoardTwigExtension::class)->setArgument('$columnWidthPreference', new Reference($config['board']['column_width_preference']));
        }
        $container->registerForAutoconfiguration(TaskObjectLinkResolverInterface::class)
            ->addTag('nowo_task_board.object_link_resolver');
        $this->registerSync($container, $loader, $config['sync']);
        $this->registerTaskNumbersAndCalendar($container, $loader, $config, $emName);
        $this->registerMoveAndCopy($container, $config, $emName);
        $this->registerRecurrence($container, $loader, $config, $emName);
        $this->registerTaskTemplates($container, $loader, $config, $emName);
        $this->registerTaskQuestions($container, $loader, $config, $emName);
        $this->registerMultiBoard($container, $loader, $config, $emName);
        // Since 3.14.0 (TB-VIA-ICON): the icon of each write channel; the entries given replace the default of that channel.
        $container->setParameter('nowo_task_board.history.channel_icons', array_replace(ChannelIcons::DEFAULTS, $config['history']['channel_icons']));
        // Since 2.3.0 (spec 216): the host's label of a history row's cause.
        if (is_string($config['history']['cause_labeler']) && $config['history']['cause_labeler'] !== '') {
            $container->getDefinition(TaskBoardTwigExtension::class)->setArgument('$causeLabeler', $this->portReference($container, 'change_cause_labeler', $config['history']['cause_labeler']));
        }
        // Since 2.10.0 (spec 216): the host's label of a comment's cause.
        if (is_string($config['comments']['cause_labeler']) && $config['comments']['cause_labeler'] !== '') {
            $container->getDefinition(TaskBoardTwigExtension::class)->setArgument('$commentCauseLabeler', $this->portReference($container, 'comment_cause_labeler', $config['comments']['cause_labeler']));
        }
        $this->registerBoardCreation($container, $config['board']);
        $this->registerHostHooks($container, $config);
        $this->registerApi($container, $loader, $config, $emName);
        $this->registerTimeHostStore($container, $config);
        // Since 3.15.0: after the API (it points the API's operations at the trash).
        $this->registerTrash($container, $config, $emName);
        $this->registerClientApi($container, $config, $emName);
        $this->registerChangePublisher($container, $config);
        $this->registerPersonalData($container, $config, $emName);
        $this->registerPrivateEntityManager($container, $config['database']['private_entity_manager'], $emName);
        $this->registerHostCommitEvents($container, (bool) $config['events']['after_host_commit']);
        $this->registerRequestBoundary($container);
    }

    /**
     * Since 2.15.0 (REQ-ARCH-001 rule 6) {@see TaskBoardEntityManager} and {@see TaskBoardManagerRegistry};
     * {@see PrivateEntityManagerReferencesPass} then points every bundle service at them, and
     * {@see PrivateEntityManagerPass} attaches the rollback middleware (DBAL 4) to the source manager's connection. Since
     * 3.0.0 the private manager is the only mode: `database.private_entity_manager: false` fails the build, `true` is a
     * deprecated no-op (the Config component reports it).
     *
     * @throws InvalidConfigurationException with `database.private_entity_manager: false`
     */
    private function registerPrivateEntityManager(ContainerBuilder $container, ?bool $private, string $emName): void
    {
        if ($private === false) {
            throw new InvalidConfigurationException(self::PRIVATE_ENTITY_MANAGER_FALSE);
        }
        $container->setParameter(PrivateEntityManagerReferencesPass::PARAMETER, true);
        $container->setParameter(PrivateEntityManagerReferencesPass::SOURCE_PARAMETER, $emName);

        $container->register(TaskBoardEntityManager::class, TaskBoardEntityManager::class)
            ->setArguments([new Reference('doctrine'), $emName, new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)])
            ->addTag('kernel.reset', ['method' => 'reset'])
            // Audit NJV-1 (Vault): loads of the private manager inside a transaction are tracked like its writes.
            ->addTag('doctrine.event_listener', ['event' => 'postLoad', 'method' => 'postLoad', 'lazy' => true, 'entity_manager' => $emName]);
        $container->register(TaskBoardManagerRegistry::class, TaskBoardManagerRegistry::class)
            ->setArguments([new Reference('doctrine'), new Reference(TaskBoardEntityManager::class), $emName]);
        if (PrivateEntityManagerPass::supportsRollbackMiddleware()) {
            $container->register(PrivateEntityManagerMiddleware::class, PrivateEntityManagerMiddleware::class)
                ->setArguments([new Reference(TaskBoardEntityManager::class)])
                ->addTag('doctrine.middleware');
        }
    }

    /** Since 3.0.0: the build error of `database.private_entity_manager: false`. */
    public const PRIVATE_ENTITY_MANAGER_FALSE = '"nowo_task_board.database.private_entity_manager: false" is no longer supported: since 3.0 the private entity manager is the only mode and TaskBoard writes never flush your entity manager. Remove the option, flush your own pending changes yourself, and see UPGRADING.md "To 3.0.0" ("Private manager only").';

    /**
     * Since 2.29.0 (REQ-ARCH-001 rule 7, opt-in `events.after_host_commit: true`): with the private entity manager and
     * doctrine/dbal 4 (the rollback middleware is registered), {@see TaskEventDeferral} dispatches through
     * {@see HostCommitEventRelay}, which holds the change events while the application's transaction is open and
     * releases them after its commit (dropped on rollback). Otherwise nothing changes: every event is dispatched at once.
     */
    private function registerHostCommitEvents(ContainerBuilder $container, bool $afterHostCommit): void
    {
        if (!$afterHostCommit || !$container->hasDefinition(PrivateEntityManagerMiddleware::class)) {
            return;
        }

        $container->register(HostCommitEventRelay::class, HostCommitEventRelay::class)
            ->setArguments([new Reference('event_dispatcher'), new Reference(TaskBoardEntityManager::class), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag('kernel.event_subscriber')
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->getDefinition(PrivateEntityManagerMiddleware::class)->setArgument('$relay', new Reference(HostCommitEventRelay::class));
        $container->getDefinition(TaskEventDeferral::class)->setArgument('$dispatcher', new Reference(HostCommitEventRelay::class));
        // Since 3.11.0 (audit ZGI-L1): every change the collector sees is committed, so a failed message publishes them.
        if ($container->hasDefinition(TaskBoardChangeCollector::class)) {
            $container->getDefinition(TaskBoardChangeCollector::class)->setArgument('$afterHostCommit', true);
        }
    }

    /**
     * Since 2.11.1 (REQ-RUNTIME-002): the optional request memos (recurrence, sync) join the ones the boundary
     * subscriber clears, as IGNORE_ON_UNINITIALIZED references (a boundary never builds a service).
     */
    private function registerRequestBoundary(ContainerBuilder $container): void
    {
        $subscriber = $container->getDefinition(TaskBoardRequestBoundarySubscriber::class);
        $state      = $subscriber->getArgument('$state');
        $values     = $state instanceof IteratorArgument ? $state->getValues() : [];
        // Since 2.15.0: the private entity manager last, after the memos that may still hold its rows.
        // Since 2.29.0: the host-commit relay (events.after_host_commit) before the private manager it reads.
        foreach ([TaskRecurrenceView::class, SyncPeopleViewProvider::class, TaskBoardUsers::class, HostCommitEventRelay::class, TaskBoardEntityManager::class] as $id) {
            if ($container->hasDefinition($id)) {
                $values[] = new Reference($id, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE);
            }
        }
        $subscriber->setArgument('$state', new IteratorArgument($values));
    }

    /**
     * Since 2.2.0 (spec 213): `api.*`. With `enabled: false` nothing is registered: no route, service, listener or parameter.
     *
     * @param array<string, mixed> $config
     */
    private function registerApi(ContainerBuilder $container, YamlFileLoader $loader, array $config, string $emName): void
    {
        $api = $config['api'];
        if (!$api['enabled']) {
            return;
        }
        if (!is_string($api['hooks']['authenticator']) || $api['hooks']['authenticator'] === '') {
            throw new LogicException('nowo_task_board.api.enabled needs api.hooks.authenticator: the service id of a ' . TaskApiRequestAuthenticatorInterface::class . ' (the host keeps the tokens).');
        }
        if ($config['security']['allow_unauthenticated'] !== false) {
            throw new LogicException('nowo_task_board.api.enabled cannot be used with security.allow_unauthenticated: every board would be open to every token.');
        }
        if (!$config['security']['resource_scoping'] && !$api['host_decides_access']) {
            throw new LogicException('nowo_task_board.api.enabled with security.resource_scoping: false opens every board to every token unless listeners deny it. Set api.host_decides_access: true if yours do.');
        }

        $container->setParameter('nowo_task_board.api.prefix', $api['prefix']);
        $container->setParameter('nowo_task_board.api.quota_listener_required', $api['quota_listener_required']);
        $container->setParameter('nowo_task_board.api.max_body_bytes', $api['max_body_bytes']);
        $container->setParameter('nowo_task_board.api.lists_include_folders', (bool) ($api['lists_include_folders'] ?? false));
        $loader->load('services_api.yaml');
        $container->setAlias(TaskApiAuthenticatorInterface::class, $api['hooks']['authenticator']);
        $container->setAlias(TaskApiRateLimiterInterface::class, $this->serviceOr($api['hooks']['rate_limiter'], DenyingTaskApiRateLimiter::class));
        $container->setAlias(TaskApiPlanGateInterface::class, $this->serviceOr($api['hooks']['plan_gate'], DenyingTaskApiPlanGate::class));
        $container->setAlias(TaskApiWorkspaceInterface::class, $this->serviceOr($api['hooks']['workspace'], EmptyTaskApiWorkspace::class));
        $container->setAlias(TaskApiUsersInterface::class, $this->serviceOr($api['hooks']['users'], EmptyTaskApiUsers::class));
        // Since 2.16.0 (spec 234, FR-025).
        $container->setAlias(TaskApiMembersInterface::class, $this->serviceOr($api['hooks']['members'], EmptyTaskApiMembers::class));
        $container->setAlias(TaskApiCommentEditPolicyInterface::class, $this->serviceOr($api['hooks']['comment_edit_policy'], AuthorOnlyTaskApiCommentEditPolicy::class));
        $container->setAlias(TaskApiTimeEntriesInterface::class, $this->serviceOr($api['hooks']['time_entries'], DenyingTaskApiTimeEntries::class));
        $container->setAlias(TaskApiAttachmentsInterface::class, $this->serviceOr($api['hooks']['attachments'], DenyingTaskApiAttachments::class));
        if (is_string($api['hooks']['idempotency_store']) && $api['hooks']['idempotency_store'] !== '') {
            $container->setAlias(TaskApiIdempotencyStoreInterface::class, $api['hooks']['idempotency_store']);
        } else {
            // Since 2.2.0: the bundle's own store, on the bundle's entity manager; its table is mapped in prepend().
            $container->setDefinition(DoctrineTaskApiIdempotencyStore::class, (new Definition(DoctrineTaskApiIdempotencyStore::class))
                ->setAutowired(true)
                ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName))));
            $container->setAlias(TaskApiIdempotencyStoreInterface::class, DoctrineTaskApiIdempotencyStore::class);
        }
        // Since 3.10.0 (Beacon 2026-12-01): api / mcp may raise a humans only gate, never lower it.
        $container->getDefinition(TaskApiBoardOperations::class)->setArgument('$machineMayTightenHumansOnly', (bool) $api['machine_may_tighten_humans_only']);
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$apiPrefix', $api['prefix']);
        $container->getDefinition(TaskApiQueryRepository::class)->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)));
        $container->getDefinition(ManualTaskApiTimeEntries::class)->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)));
        $container->getDefinition(TaskApiTransaction::class)->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)));
        $container->getDefinition(TaskApiActors::class)->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)));
        // Since 2.22.0 (owner decision, transaction-doctrine 1.3): the API's own shape for the lock-conflict responder of
        // nowo-tech/transaction-doctrine's bundle, only when its interface exists.
        if (interface_exists($this->conflictFormatterInterface)) {
            $container->setDefinition(TaskApiConflictResponseFormatter::class, (new Definition(TaskApiConflictResponseFormatter::class))
                ->setArgument('$commits', new Reference(TaskApiCommitWatermark::class))
                ->addTag(ConflictResponseFormatterInterface::TAG));
        }
    }

    /**
     * Since 3.10.0 (Beacon spec 267 FR-010): `change_publisher` — the collector of committed task changes, only when the
     * host names a publisher.
     *
     * @param array<string, mixed> $config
     */
    private function registerChangePublisher(ContainerBuilder $container, array $config): void
    {
        if (!is_string($config['change_publisher']) || $config['change_publisher'] === '') {
            return;
        }
        $container->setAlias(TaskBoardChangePublisherInterface::class, $config['change_publisher']);
        $container->setDefinition(TaskBoardChangeCollector::class, (new Definition(TaskBoardChangeCollector::class))
            ->setArgument('$publisher', new Reference(TaskBoardChangePublisherInterface::class))
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->addTag('kernel.event_subscriber')
            ->addTag('kernel.reset', ['method' => 'reset']));
    }

    /**
     * Since 3.4.0 (Beacon Desktop BD-3b, design `BEACON_DESKTOP_TASKS.md`): `client_api.*`. Without a
     * `principal_resolver` nothing is registered: no route, service, listener or parameter. It needs `api.enabled` (it
     * runs the Task API's guard, operations, audit and idempotency store) and a `context_policy`.
     *
     * @param array<string, mixed> $config
     */
    private function registerClientApi(ContainerBuilder $container, array $config, string $emName): void
    {
        $client  = $config['client_api'];
        $revoker = is_string($client['token_revoker']) && $client['token_revoker'] !== '' ? $client['token_revoker'] : null;
        if (!is_string($client['principal_resolver']) || $client['principal_resolver'] === '') {
            if ($revoker !== null) {
                throw new LogicException('nowo_task_board.client_api.token_revoker needs client_api.principal_resolver (the client API is off without it).');
            }
            if (is_string($client['realtime']) && $client['realtime'] !== '') {
                throw new LogicException('nowo_task_board.client_api.realtime needs client_api.principal_resolver (the client API is off without it).');
            }

            return;
        }
        if (!$config['api']['enabled']) {
            throw new LogicException('nowo_task_board.client_api.principal_resolver needs api.enabled: the client API runs the Task API\'s guard, operations, audit and idempotency store (set its hooks).');
        }
        if (!is_string($client['context_policy']) || $client['context_policy'] === '') {
            throw new LogicException('nowo_task_board.client_api.principal_resolver needs client_api.context_policy: the service id of a ' . TaskClientContextPolicyInterface::class . ' (every request names its context).');
        }
        $v1       = $client['prefix'] . '/v1';
        $manager  = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $optional = static fn (mixed $id): ?Reference => is_string($id) && $id !== '' ? new Reference($id) : null;
        $container->setParameter('nowo_task_board.client_api.v1_path_prefix', $v1);
        $container->setAlias(TaskClientPrincipalResolverInterface::class, $client['principal_resolver']);
        $container->setAlias(TaskClientContextPolicyInterface::class, $client['context_policy']);

        $container->setDefinition('nowo_task_board.client_api.authenticator', (new Definition(TaskClientAuthenticator::class))
            ->setArgument('$resolver', new Reference(TaskClientPrincipalResolverInterface::class))
            ->setArgument('$v1Prefix', $v1)
            ->setArgument('$contextHeader', $client['context_header'])
            ->setArgument('$events', new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            // Since 3.7.0 (audit ZDX-TB-L2): the failed-token budget per IP of POST logout.
            ->setArgument('$rateLimiter', new Reference(TaskApiRateLimiterInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setAlias(TaskClientAuthenticator::class, 'nowo_task_board.client_api.authenticator');
        $container->setDefinition(TaskClientApiListener::class, (new Definition(TaskClientApiListener::class))
            ->setAutowired(true)
            ->setArgument('$contexts', new Reference(TaskClientContextPolicyInterface::class))
            ->setArgument('$v1Prefix', $v1)
            ->setArgument('$contextHeader', $client['context_header'])
            ->setArgument('$events', new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$conflictPolicy', new Reference('nowo_transaction_doctrine.conflict_response_policy', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            // Since 3.10.0: the request_id of every error answer (the host's correlation id).
            ->setArgument('$correlation', new Reference(CorrelationIdProviderInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->addTag('kernel.event_subscriber'));
        $container->setDefinition(TaskClientQueries::class, (new Definition(TaskClientQueries::class))
            ->setArgument('$entityManager', $manager)
            ->setArgument('$users', new Reference(TaskBoardUsers::class)));
        // Audit ZCS-L2: cursors sealed with keys derived from kernel.secret.
        $container->setDefinition(TaskClientCursor::class, (new Definition(TaskClientCursor::class))->setArgument('$secret', '%kernel.secret%'));
        $container->setDefinition(TaskTextTokens::class, (new Definition(TaskTextTokens::class))
            ->setArgument('$references', $optional($client['reference_resolver']))
            ->setArgument('$files', $optional($client['file_resolver']))
            ->setArgument('$fileScheme', $client['file_scheme']));
        // Since 3.20.0 (Beacon Desktop): `webUrl` through the host's resolver, else the bundle's own pages.
        $container->setDefinition(NullTaskBoardWebUrlResolver::class, new Definition(NullTaskBoardWebUrlResolver::class));
        $container->setAlias(TaskBoardWebUrlResolverInterface::class, $this->serviceOr($client['web_url_resolver'], NullTaskBoardWebUrlResolver::class));
        $container->setDefinition(TaskBoardWebUrls::class, (new Definition(TaskBoardWebUrls::class))
            ->setArgument('$resolver', new Reference(TaskBoardWebUrlResolverInterface::class))
            ->setArgument('$access', new Reference(TaskBoardResourceAccessChecker::class))
            ->setArgument('$users', new Reference(TaskApiUsersInterface::class))
            ->setArgument('$urls', new Reference('router', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$boardRoute', $config['routes']['board']['name'])
            ->setArgument('$taskRoute', $config['routes']['task']['name'])
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setDefinition(TaskClientSerializer::class, (new Definition(TaskClientSerializer::class))
            ->setAutowired(true)
            ->setArgument('$linkVisibility', $optional($client['link_visibility']))
            ->setArgument('$webUrls', new Reference(TaskBoardWebUrls::class))
            ->setArgument('$badges', new Reference(MemberBadges::class)));
        $container->setDefinition(TaskClientReader::class, (new Definition(TaskClientReader::class))
            ->setAutowired(true)
            ->setArgument('$contexts', new Reference(TaskClientContextPolicyInterface::class))
            ->setArgument('$search', new Reference(TaskTextSearchInterface::class))
            ->setArgument('$searchMaxMatches', '%nowo_task_board.search.max_matches%')
            ->setArgument('$questions', $config['task_questions']['enabled'] ? new Reference(TaskApiQuestionOperations::class) : null)
            ->setArgument('$questionQuery', $config['task_questions']['enabled'] ? new Reference(TaskQuestionQuery::class) : null)
            ->setArgument('$questionManager', $config['task_questions']['enabled'] ? new Reference(TaskQuestionManager::class) : null)
            ->setArgument('$timeTracking', $container->hasDefinition(TaskBoardTaskDirectory::class))
            ->setArgument('$taskNumbers', (bool) $config['task_numbers']['enabled'])
            ->setArgument('$subtaskDepth', $config['max_subtask_depth'] ?? null)
            ->setArgument('$serverLogout', $revoker !== null)
            ->setArgument('$questionPeople', $config['task_questions']['enabled'] ? new Reference(TaskClientQuestionPeople::class) : null));
        if ($config['task_questions']['enabled']) {
            // Since 3.11.1 (Beacon Desktop): `user:<public id>` question recipients of the client API.
            $container->setDefinition(TaskClientQuestionPeople::class, (new Definition(TaskClientQuestionPeople::class))->setAutowired(true));
        }
        $container->setDefinition(TaskClientWriter::class, (new Definition(TaskClientWriter::class))
            ->setAutowired(true)
            ->setArgument('$rowLock', new Reference(OrderedRowLockInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$sources', $optional($client['source_link']))
            ->setArgument('$links', new Reference(TaskLinkAttacher::class)));
        $container->setDefinition(TaskClientIdempotency::class, (new Definition(TaskClientIdempotency::class))
            ->setAutowired(true)
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        // Since 3.10.0 (Beacon Desktop BD-4): realtime, signed file URLs, comments and questions.
        $container->setDefinition(TaskClientLive::class, (new Definition(TaskClientLive::class))
            ->setAutowired(true)
            ->setArgument('$realtime', $optional($client['realtime']))
            ->setArgument('$files', $optional($client['file_resolver']))
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setDefinition(TaskClientDiscussion::class, (new Definition(TaskClientDiscussion::class))
            ->setAutowired(true)
            ->setArgument('$questions', $config['task_questions']['enabled'] ? new Reference(TaskApiQuestionOperations::class) : null)
            ->setArgument('$questionManager', $config['task_questions']['enabled'] ? new Reference(TaskQuestionManager::class) : null)
            ->setArgument('$people', $config['task_questions']['enabled'] ? new Reference(TaskClientQuestionPeople::class) : null)
            ->setArgument('$serializer', new Reference(TaskClientSerializer::class)));
        $container->setDefinition(TaskClientApiController::class, (new Definition(TaskClientApiController::class))
            ->setAutowired(true)
            ->setPublic(true)
            ->setArgument('$maxBodyBytes', $config['api']['max_body_bytes'])
            // Since 3.7.0 (Beacon Desktop BDA13-L2): POST logout.
            ->setArgument('$revoker', $revoker === null ? null : new Reference($revoker))
            ->setArgument('$events', new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$live', new Reference(TaskClientLive::class))
            ->setArgument('$discussion', new Reference(TaskClientDiscussion::class))
            ->addTag('controller.service_arguments'));
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$clientApiPrefix', $v1);
    }

    /**
     * Since 3.4.0 (Beacon WORKLIST, RGPD Art. 15 and 20): the personal-data exporter (a framework-free port, always),
     * and the UserKit export section `task_board` when nowo-tech/user-kit-bundle is installed and `personal_data.user_kit`
     * is true. Tagged explicitly (not autoconfigured), so it also runs when the host turned UserKit's autoconfiguration
     * off; UserKit's own `personal_data.enabled` still decides whether its export runs.
     *
     * @param array<string, mixed> $config
     */
    private function registerPersonalData(ContainerBuilder $container, array $config, string $emName): void
    {
        $sync = (bool) $config['sync']['enabled'];
        $container->setDefinition(TaskBoardPersonalDataExporter::class, (new Definition(TaskBoardPersonalDataExporter::class))
            ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)))
            ->setArgument('$users', new Reference(TaskBoardUsers::class))
            ->setArgument('$people', $sync ? new Reference(TaskSyncPersonRepository::class) : null)
            ->setArgument('$importPlans', $sync && (bool) $config['sync']['plans']['enabled'])
            ->setArgument('$questions', (bool) $config['task_questions']['enabled'])
            ->setArgument('$recurrence', (bool) $config['recurrence']['enabled'])
            ->setArgument('$trash', (bool) $config['trash']['enabled']));
        $container->setAlias(TaskBoardPersonalDataExporterInterface::class, TaskBoardPersonalDataExporter::class)->setPublic(true);

        // Rebuild the cached container when UserKit is installed or removed.
        $container->addResource(new ClassExistenceResource(self::USER_KIT_EXPORT_PROVIDER_INTERFACE));
        if (!$config['personal_data']['user_kit'] || !interface_exists(self::USER_KIT_EXPORT_PROVIDER_INTERFACE)) {
            return;
        }
        $container->setDefinition(TaskBoardUserKitExportProvider::class, (new Definition(TaskBoardUserKitExportProvider::class))
            ->setArgument('$exporter', new Reference(TaskBoardPersonalDataExporterInterface::class))
            ->addTag('nowo_user_kit.personal_data.export_provider', ['priority' => TaskBoardUserKitExportProvider::PRIORITY]));
    }

    /**
     * Since 2.13.0 (Beacon D-20261112-01): `multi_board.*`. With `enabled: false` nothing is registered: no route, service
     * or parameter, so nothing changes for a host.
     *
     * @param array<string, mixed> $config
     */
    private function registerMultiBoard(ContainerBuilder $container, YamlFileLoader $loader, array $config, string $emName): void
    {
        $multi = $config['multi_board'];
        if (!$multi['enabled']) {
            return;
        }

        $container->setParameter('nowo_task_board.multi_board.per_page', $multi['per_page']);
        $container->setParameter('nowo_task_board.multi_board.max_boards', $multi['max_boards']);
        $container->setParameter('nowo_task_board.multi_board.scan_max_rows', $multi['scan_max_rows']);
        $container->setParameter('nowo_task_board.multi_board.export.max_rows', $multi['export']['max_rows']);
        $loader->load('services_multi_board.yaml');
        $manager = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $container->getDefinition(DoctrineMultiBoardTaskQuery::class)->setArgument('$entityManager', $manager);
        $container->getDefinition(MultiBoardTaskList::class)
            ->setArgument('$entityManager', $manager)
            ->setArgument('$scopeProvider', new Reference($this->serviceOr($multi['scope_provider'], NullMultiBoardScopeProvider::class)));
        $container->setAlias(MultiBoardScopeProviderInterface::class, $this->serviceOr($multi['scope_provider'], NullMultiBoardScopeProvider::class));
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$multiBoardPath', $multi['path']);
    }

    /**
     * Since 2.3.0 (spec 215): `recurrence.*`. With `enabled: false` nothing is registered: no route, service, mapping or
     * output change.
     *
     * @param array<string, mixed> $config
     */
    private function registerRecurrence(ContainerBuilder $container, YamlFileLoader $loader, array $config, string $emName): void
    {
        $enabled = (bool) $config['recurrence']['enabled'];
        $container->setParameter('nowo_task_board.recurrence.enabled', $enabled);
        if (!$enabled) {
            return;
        }
        $container->setParameter('nowo_task_board.recurrence.max_subtasks', $config['recurrence']['max_subtasks']);
        $loader->load('services_recurrence.yaml');
        $manager = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $container->getDefinition(TaskRecurrenceManager::class)->setArgument('$entityManager', $manager);
        $container->getDefinition(TaskRecurrenceBoardListener::class)->setArgument('$entityManager', $manager);
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$recurrenceEnabled', true);
        $container->getDefinition(TaskBoardTwigExtension::class)->setArgument('$recurrence', new Reference(TaskRecurrenceView::class));
    }

    /**
     * Since 3.15.0 (Beacon spec 274): `trash.*`. With `enabled: false` nothing is registered: no table mapping, route,
     * service or output change; every delete stays final.
     *
     * @param array<string, mixed> $config
     */
    private function registerTrash(ContainerBuilder $container, array $config, string $emName): void
    {
        $trash   = $config['trash'];
        $enabled = (bool) $trash['enabled'];
        $container->setParameter('nowo_task_board.trash.enabled', $enabled);
        if (!$enabled) {
            return;
        }
        $container->setParameter('nowo_task_board.trash.page', (bool) $trash['page']);
        // The trash columns of boards and tasks are mapped only now (TaskBoardMetadataListener).
        $container->getDefinition(TaskBoardMetadataListener::class)->setArgument('$trashEnabled', true);
        $container->setParameter('nowo_task_board.trash.show_trashed_page', (bool) $trash['show_trashed_page']);
        $manager = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $container->register(ConfiguredTaskBoardTrashRetention::class, ConfiguredTaskBoardTrashRetention::class)->setArgument('$days', (int) $trash['retention_days']);
        $container->register(ManagerTaskBoardTrashPurgePermission::class, ManagerTaskBoardTrashPurgePermission::class);
        $container->setAlias(TaskBoardTrashRetentionInterface::class, $this->serviceOr($trash['retention_resolver'], ConfiguredTaskBoardTrashRetention::class));
        $container->setAlias(TaskBoardTrashPurgePermissionInterface::class, $this->serviceOr($trash['purge_permission'], ManagerTaskBoardTrashPurgePermission::class));
        $container->register(TaskBoardTrash::class, TaskBoardTrash::class)
            ->setAutowired(true)
            ->setPublic(true)
            ->setArgument('$entityManager', $manager)
            ->setArgument('$syncService', $config['sync']['enabled'] ? new Reference(TaskBoardSyncService::class) : null)
            ->setArgument('$managerRegistry', new Reference('doctrine', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$savedEvents', new Reference(TaskEventDeferral::class));
        $container->setAlias(TaskBoardTrashInterface::class, TaskBoardTrash::class)->setPublic(true);
        $container->register(TaskBoardTrashPurgeCommand::class, TaskBoardTrashPurgeCommand::class)
            ->setAutowired(true)
            ->addTag('console.command', ['command' => 'nowo:task-board:trash:purge']);
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$trashEnabled', true)->setArgument('$trashPage', (bool) $trash['page']);
        $reference = new Reference(TaskBoardTrash::class);
        $container->getDefinition(TaskBoardSettingsController::class)->setArgument('$trash', $reference)->setArgument('$trashPage', (bool) $trash['page']);
        $container->getDefinition(TaskMenuController::class)->setArgument('$trash', $reference)->setArgument('$requestStack', new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE));
        if ($trash['show_trashed_page']) {
            $container->register(TaskBoardTrashedPageListener::class, TaskBoardTrashedPageListener::class)
                ->setAutowired(true)
                ->setArgument('$routes', '%nowo_task_board.routes%')
                ->setArgument('$templates', '%nowo_task_board.templates%')
                ->addTag('kernel.event_listener', ['event' => 'kernel.exception', 'priority' => 8]);
        }
        $container->getDefinition(TaskCommands::class)->setArgument('$trash', $reference);
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$trash', $reference)->setArgument('$showTrashedPage', (bool) $trash['show_trashed_page'])
            ->setArgument('$trashPage', (bool) $trash['page']);
        $container->getDefinition(TaskBoardTwigExtension::class)->setArgument('$trashEnabled', true);
        $container->getDefinition(TaskBoardTrashTwigExtension::class)->setArgument('$trash', $reference)->setArgument('$routes', '%nowo_task_board.routes%')->setArgument('$page', (bool) $trash['page']);
        if ($config['api']['enabled']) {
            $container->getDefinition(TaskApiBoardOperations::class)->setArgument('$trash', $reference);
            $container->getDefinition(TaskApiTaskOperations::class)->setArgument('$trash', $reference);
            $container->register(TaskApiTrashOperations::class, TaskApiTrashOperations::class)->setAutowired(true)->setPublic(true);
            $container->register(TaskApiTrashController::class, TaskApiTrashController::class)->setAutowired(true)->setPublic(true)
                ->setArgument('$maxBodyBytes', '%nowo_task_board.api.max_body_bytes%')
                // Since 3.17.0 (TB-TRASH-BATCH): `POST /v2/task/trash`.
                ->setArgument('$tasks', new Reference(TaskApiTaskOperations::class))
                ->addTag('controller.service_arguments');
            $operations = new Reference(TaskApiTrashOperations::class);
            $container->getDefinition(TaskApiManagementController::class)->setArgument('$trash', $operations);
            $container->getDefinition(TaskApiWriteController::class)->setArgument('$trash', $operations);
        }
    }

    /**
     * Since 2.16.0 (Beacon spec 234, FR-061): `task_templates.*`. With `enabled: false` nothing is registered: no route,
     * service, mapping or output change.
     *
     * @param array<string, mixed> $config
     */
    private function registerTaskTemplates(ContainerBuilder $container, YamlFileLoader $loader, array $config, string $emName): void
    {
        $templates = $config['task_templates'];
        $container->setParameter('nowo_task_board.task_templates.enabled', (bool) $templates['enabled']);
        if (!$templates['enabled']) {
            return;
        }
        $loader->load('services_templates.yaml');
        $container->setAlias(TaskTemplatePermissionInterface::class, $this->serviceOr($templates['permission'], DefaultTaskTemplatePermission::class));
        $container->getDefinition(TaskTemplateManager::class)->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)));
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$templatesEnabled', true);
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$taskTemplates', new Reference(TaskTemplateManager::class));
        if ($config['api']['enabled']) {
            // The API's template list and the in-process (MCP) operations; `template_id` is read by TaskApiTaskOperations.
            $container->register(TaskApiTemplateOperations::class, TaskApiTemplateOperations::class)->setAutowired(true)->setPublic(true);
            $container->register(TaskApiTemplateController::class, TaskApiTemplateController::class)->setAutowired(true)->setPublic(true)
                ->addTag('controller.service_arguments');
        }
    }

    /**
     * Since 2.23.0 (Beacon spec 242): `task_questions.*`. With `enabled: false` nothing is registered: no route, service,
     * mapping, menu entry or output change.
     *
     * @param array<string, mixed> $config
     */
    private function registerTaskQuestions(ContainerBuilder $container, YamlFileLoader $loader, array $config, string $emName): void
    {
        $questions = $config['task_questions'];
        $enabled   = (bool) $questions['enabled'];
        $container->setParameter('nowo_task_board.task_questions.enabled', $enabled);
        if (!$enabled) {
            return;
        }
        $container->setParameter('nowo_task_board.task_questions.max_recipients', $questions['max_recipients']);
        $container->setParameter('nowo_task_board.task_questions.max_open_per_task', $questions['max_open_per_task']);
        $container->setParameter('nowo_task_board.task_questions.my_questions_per_page', $questions['my_questions_per_page']);
        $loader->load('services_questions.yaml');
        $container->setAlias(TaskQuestionRecipientResolverInterface::class, $this->serviceOr($questions['recipient_resolver'], DefaultTaskQuestionRecipientResolver::class));
        $manager = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $container->getDefinition(TaskQuestionManager::class)
            ->setArgument('$entityManager', $manager)
            ->setArgument('$managerRegistry', new Reference('doctrine', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$recipients', new Reference(TaskQuestionRecipientResolverInterface::class));
        $container->getDefinition(TaskQuestionQuery::class)->setArgument('$entityManager', $manager);
        // Since 3.17.0 (Beacon spec 242 T004): the due reminders, only with task_questions.reminders.enabled.
        if ((bool) $questions['reminders']['enabled']) {
            $container->register(TaskQuestionReminder::class, TaskQuestionReminder::class)
                ->setAutowired(true)
                ->setPublic(true)
                ->setArgument('$entityManager', $manager)
                ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE));
            $container->register(TaskQuestionRemindCommand::class, TaskQuestionRemindCommand::class)
                ->setAutowired(true)
                ->addTag('console.command', ['command' => 'nowo:task-board:questions:remind']);
        }
        if (is_string($questions['decision_publisher']) && $questions['decision_publisher'] !== '') {
            $container->getDefinition(TaskQuestionManager::class)->setArgument('$publisher', new Reference($questions['decision_publisher']));
        }
        if (is_string($questions['external_answers']) && $questions['external_answers'] !== '') {
            $container->getDefinition(TaskQuestionView::class)->setArgument('$externalAnswers', new Reference($questions['external_answers']));
        }
        // Audit TE-L2: the account-erasure helper detaches the user from the questions too (with the sync's people).
        if ($container->hasDefinition(TaskSyncPeopleReassigner::class)) {
            $container->getDefinition(TaskSyncPeopleReassigner::class)->setArgument('$questions', new Reference(TaskQuestionManager::class));
        }
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$questionsEnabled', true);
        $container->getDefinition(TaskBoardTwigExtension::class)->setArgument('$questions', new Reference(TaskQuestionView::class));
        $container->getDefinition(TaskMenuBuilder::class)->setArgument('$questionsEnabled', true);
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$questionView', new Reference(TaskQuestionView::class));
        if ($config['api']['enabled']) {
            $container->register(TaskApiQuestionOperations::class, TaskApiQuestionOperations::class)->setAutowired(true)->setPublic(true);
            $container->register(TaskApiQuestionController::class, TaskApiQuestionController::class)->setAutowired(true)->setPublic(true)
                ->setArgument('$maxBodyBytes', $config['api']['max_body_bytes'])
                ->addTag('controller.service_arguments');
        }
    }

    /**
     * Since 3.13.0 (Beacon spec 273, TB-1): `time_entries.host_store`. With a store, {@see TaskTimeHostLogger} is registered
     * over it and handed to the task page's controller and to `ManualTaskApiTimeEntries` (when the API is on): *Log time*
     * then writes into the host's store and the Time section lists its rows. Without one nothing is registered and both
     * keep {@see TaskTimeLogger}.
     *
     * @param array<string, mixed> $config
     */
    private function registerTimeHostStore(ContainerBuilder $container, array $config): void
    {
        /** @var array{host_store: ?string} $time */
        $time  = $config['time_entries'];
        $store = $time['host_store'];
        if (!is_string($store) || $store === '') {
            return;
        }
        $container->register(TaskTimeHostLogger::class, TaskTimeHostLogger::class)
            ->setAutowired(true)
            ->setArgument('$store', new Reference($store))
            ->setArgument('$eventDispatcher', new Reference(TaskEventDeferral::class));
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$timeHostLogger', new Reference(TaskTimeHostLogger::class));
        // Audit ZHA-L3: the application command port (TaskCommandsInterface::logTime()) writes into the store too.
        $container->getDefinition(TaskCommands::class)->setArgument('$hostTime', new Reference(TaskTimeHostLogger::class));
        if ($container->hasDefinition(ManualTaskApiTimeEntries::class)) {
            $container->getDefinition(ManualTaskApiTimeEntries::class)->setArgument('$hostLogger', new Reference(TaskTimeHostLogger::class));
        }
    }

    /**
     * Since 2.3.0 (spec 217): `move.*`. The copier, the planner and the mover are services either way (a host or a worker may
     * call them); with `enabled: false` there is no route and no panel action, so nothing changes for a host.
     *
     * @param array<string, mixed> $config
     */
    private function registerMoveAndCopy(ContainerBuilder $container, array $config, string $emName): void
    {
        $move    = $config['move'];
        $enabled = (bool) $move['enabled'];
        $manager = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $sync    = (bool) $config['sync']['enabled'];
        $container->setParameter('nowo_task_board.move.enabled', $enabled);
        $container->setParameter('nowo_task_board.move.max_subtasks', $move['max_subtasks']);
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$moveEnabled', $enabled);
        $container->getDefinition(TaskCopyController::class)->setArgument('$templates', '%nowo_task_board.templates%');
        $container->getDefinition(TaskBoardTwigExtension::class)
            ->setArgument('$moveEnabled', $enabled)
            ->setArgument('$resourceAccess', new Reference(TaskBoardResourceAccessChecker::class));
        // Since 2.12.0 (audit MV-B-L2): the billable change runs the period lock check and the save in one transaction.
        $container->getDefinition(TaskTimeBillableService::class)->setArgument('$entityManager', $manager);
        // Since 3.9.0: the void's period-lock check and its conditional UPDATE in one transaction of the bundle's manager.
        $container->getDefinition(TaskTimeVoidService::class)->setArgument('$entityManager', $manager);
        // Since 3.13.0 (TB-1): Log time's period-lock check and its save in one transaction of the bundle's manager.
        $container->getDefinition(TaskTimeLogger::class)->setArgument('$entityManager', $manager);
        $container->getDefinition(TaskCopier::class)
            ->setArgument('$entityManager', $manager)
            ->setArgument('$maxSubtasks', $move['max_subtasks'])
            ->setArgument('$syncEnabled', $sync)
            // Since 3.27.0 (audit ZQC M2): the columns the copies enter, locked first.
            ->setArgument('$rowLock', new Reference(OrderedRowLockInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE));
        $container->getDefinition(TaskMovePlanner::class)
            ->setArgument('$entityManager', $manager)
            ->setArgument('$maxSubtasks', $move['max_subtasks'])
            ->setArgument('$syncEnabled', $sync);
        $container->getDefinition(TaskMover::class)
            ->setArgument('$entityManager', $manager)
            ->setArgument('$syncEnabled', $sync)
            // Since 3.11.1 (audit ZGN-L2): TASK_BOARD_CHANGED through the deferral (and the host-commit relay when on).
            ->setArgument('$eventDispatcher', new Reference(TaskEventDeferral::class));
        $container->setAlias(TaskBoardTargetsInterface::class, $this->serviceOr($move['targets'], DefaultTaskBoardTargets::class));
        // Since 2.19.0 (Beacon spec 234): the restructure policy port.
        $container->setAlias(TaskBoardRestructurePolicyInterface::class, $this->serviceOr($config['restructure']['policy'] ?? null, ManageRightRestructurePolicy::class));
    }

    /**
     * Since 2.1.0 (spec 214): `task_numbers.*` and `calendar.enabled`. With both off nothing changes for a host.
     *
     * @param array<string, mixed> $config
     */
    private function registerTaskNumbersAndCalendar(ContainerBuilder $container, YamlFileLoader $loader, array $config, string $emName): void
    {
        $numbers  = (bool) $config['task_numbers']['enabled'];
        $calendar = (bool) $config['calendar']['enabled'];
        $container->setParameter('nowo_task_board.task_numbers.enabled', $numbers);
        $container->setParameter('nowo_task_board.calendar.enabled', $calendar);
        $container->getDefinition(TaskBoardRouteLoader::class)
            ->setArgument('$taskNumbersEnabled', $numbers)
            ->setArgument('$calendarEnabled', $calendar);
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$calendarEnabled', $calendar);
        // Since 2.14.0 (Beacon spec 204): the host's day annotations, only with the calendar and a provider.
        $provider = $config['calendar']['day_annotation_provider'];
        if ($calendar && is_string($provider) && $provider !== '') {
            $container->setDefinition(CalendarDayAnnotator::class, (new Definition(CalendarDayAnnotator::class))
                ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)))
                ->setArgument('$provider', new Reference($provider))
                ->setArgument('$users', new Reference(TaskBoardUsers::class)));
            $container->setAlias(CalendarDayAnnotationProviderInterface::class, $provider);
            $container->getDefinition(TaskBoardManageController::class)
                ->setArgument('$dayAnnotator', new Reference(CalendarDayAnnotator::class))
                ->setArgument('$skipNonWorkingDays', (bool) $config['calendar']['skip_non_working_days']);
        }
        // Since 2.24.0: timed events of the calendar event sources (tagged, autoconfigured), with the calendar only.
        $container->registerForAutoconfiguration(CalendarEventSourceInterface::class)->addTag(CalendarEventCollector::TAG);
        // Since 3.8.0: the host sections of the task page and the visibility checks of its host tabs.
        $container->registerForAutoconfiguration(TaskSectionProviderInterface::class)->addTag(TaskHostSections::SECTION_PROVIDER_TAG);
        $container->registerForAutoconfiguration(TaskTabVisibilityInterface::class)->addTag(TaskHostSections::TAB_VISIBILITY_TAG);
        if ($calendar) {
            $container->setDefinition(CalendarEventCollector::class, (new Definition(CalendarEventCollector::class))
                ->setArgument('$sources', new TaggedIteratorArgument(CalendarEventCollector::TAG))
                ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$timezone', $config['calendar']['events']['timezone'])
                ->setArgument('$maxPerSource', $config['calendar']['events']['max_per_source']));
            $container->getDefinition(TaskBoardManageController::class)
                ->setArgument('$eventCollector', new Reference(CalendarEventCollector::class))
                ->setArgument('$conflictPolicy', new Reference('nowo_transaction_doctrine.conflict_response_policy', ContainerInterface::NULL_ON_INVALID_REFERENCE));
        }
        $container->getDefinition(TaskBoardTwigExtension::class)
            ->setArgument('$taskNumbersEnabled', $numbers)
            ->setArgument('$calendarEnabled', $calendar);
        if (!$numbers) {
            return;
        }

        $container->setParameter('nowo_task_board.task_numbers.scope', $config['task_numbers']['scope']);
        $loader->load('services_numbers.yaml');
        $manager = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $container->getDefinition(TaskNumberLedger::class)->setArgument('$entityManager', $manager);
        $container->getDefinition(TaskNumberBackfiller::class)->setArgument('$entityManager', $manager);
        // Since 2.15.1 (audit OM TB-L2): prePersist refuses a look-alike scope's counter before the task is scheduled.
        foreach (['prePersist', 'onFlush', 'postPersist', 'postUpdate'] as $event) {
            $container->getDefinition(TaskNumberListener::class)->addTag('doctrine.event_listener', ['event' => $event, 'entity_manager' => $emName]);
        }
    }

    /**
     * Since 2.0.0: `tenancy.open_single_board`, `tenancy.first_board_provisioner` and `import.help_link`; since 2.6.0
     * `tenancy.tenant_paths[].open_single_board`.
     *
     * @param array<string, mixed> $config
     */
    private function registerHostHooks(ContainerBuilder $container, array $config): void
    {
        $provisioner = $config['tenancy']['first_board_provisioner'];
        // Since 2.6.0 (TB-18): the tenant paths that set their own open_single_board, by route name prefix.
        $openSingleBoardPaths = [];
        foreach ($config['tenancy']['tenant_paths'] as $tenantPath) {
            if (isset($tenantPath['open_single_board'])) {
                $openSingleBoardPaths[(string) $tenantPath['name_prefix']] = (bool) $tenantPath['open_single_board'];
            }
        }
        $container->getDefinition(TaskBoardManageController::class)
            ->setArgument('$openSingleBoard', $config['tenancy']['open_single_board'])
            ->setArgument('$openSingleBoardPaths', $openSingleBoardPaths)
            ->setArgument('$firstBoardProvisioner', is_string($provisioner) && $provisioner !== '' ? $this->portReference($container, 'first_board_provisioner', $provisioner) : null);
        $helpLink    = $config['import']['help_link'];
        $urlResolver = $helpLink['url_resolver'] ?? null;
        $container->getDefinition(ImportHelpLinkResolver::class)
            ->setArgument('$config', $helpLink)
            ->setArgument('$authorization', new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$urlResolver', is_string($urlResolver) && $urlResolver !== '' ? new Reference($urlResolver) : null);
    }

    /**
     * Since 2.9.0: the `<set>:<name>` ids a column icon may name: `board.column_icons` and the ids of `board.default_columns`.
     *
     * @param array<string, mixed> $board
     *
     * @return list<string>
     */
    private function columnIconIds(array $board): array
    {
        $ids = [];
        foreach ([...(array) ($board['column_icons'] ?? []), ...array_column((array) ($board['default_columns'] ?? []), 'icon')] as $icon) {
            if (is_string($icon) && ColumnIcon::isId($icon) && !in_array($icon, $ids, true)) {
                $ids[] = $icon;
            }
        }

        return $ids;
    }

    /**
     * Since 1.30.0 (spec 211): the host's scope step and tenant labels, and what the New board form asks.
     *
     * @param array<string, mixed> $board
     */
    private function registerBoardCreation(ContainerBuilder $container, array $board): void
    {
        $reference = static fn (mixed $id): ?Reference => is_string($id) && $id !== '' ? new Reference($id) : null;
        $container->getDefinition(TaskBoardManageController::class)
            ->setArgument('$scopeProvider', $reference($board['scope_provider']))
            ->setArgument('$boardFormOptions', '%nowo_task_board.board.form_options%')
            ->setArgument('$columnIconForm', '%nowo_task_board.board.column_icon_form%');
        $container->getDefinition(TaskBoardTwigExtension::class)
            ->setArgument('$tenantLabels', $reference($board['tenant_label_provider']))
            ->setArgument('$tokenStorage', new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE));
        // Since 3.11.0: the host's end of a big board's deletion.
        if (is_string($board['delete_continuation'] ?? null) && $board['delete_continuation'] !== '') {
            $container->setAlias(TaskBoardDeleteContinuationInterface::class, $board['delete_continuation'])->setPublic(true);
        }
        $container->getDefinition(TaskBoardCreator::class)
            ->setArgument('$transliterateSlug', '%nowo_task_board.board.advanced_slug%')
            ->setArgument('$descriptionFormat', '%nowo_task_board.board.description_format%');
    }

    /**
     * Since 1.23: provider connections (`sync.*`), only when enabled — the routes, the services, the Doctrine mapping
     * of the sync tables and the header block. A missing `credential_resolver` stops the container build.
     *
     * @param array<string, mixed> $sync
     */
    private function registerSync(ContainerBuilder $container, YamlFileLoader $loader, array $sync): void
    {
        $container->setParameter('nowo_task_board.sync.enabled', (bool) $sync['enabled']);
        if (!$sync['enabled']) {
            return;
        }
        $resolver = $sync['credential_resolver'];
        if (!is_string($resolver) || $resolver === '') {
            throw new LogicException('nowo_task_board.sync.enabled needs sync.credential_resolver: the service id of a ' . ProviderCredentialSourceInterface::class . ' (the host keeps the provider tokens).');
        }

        $container->setParameter('nowo_task_board.sync.http.timeout', (float) $sync['http']['timeout']);
        $container->setParameter('nowo_task_board.sync.http.max_duration', (float) $sync['http']['max_duration']);
        $container->setParameter('nowo_task_board.sync.http.max_response_bytes', $sync['http']['max_response_bytes']);
        $container->setParameter('nowo_task_board.sync.http.max_inline_wait', $sync['http']['max_inline_wait']);
        $container->setParameter('nowo_task_board.sync.attachments.max_bytes', $sync['attachments']['max_bytes']);
        $container->setParameter('nowo_task_board.sync.attachments.max_bytes_per_run', $sync['attachments']['max_bytes_per_run']);
        $container->setParameter('nowo_task_board.sync.attachments.max_redirects', $sync['attachments']['max_redirects']);
        $container->setParameter('nowo_task_board.sync.attachments.allowed_mime_types', array_values($sync['attachments']['allowed_mime_types']));
        $container->setParameter('nowo_task_board.sync.storage_enabled', $sync['attachments']['enabled'] && is_string($sync['attachment_storage']) && $sync['attachment_storage'] !== '');
        $container->setParameter('nowo_task_board.sync.max_tasks_per_run', $sync['max_tasks_per_run']);
        $container->setParameter('nowo_task_board.sync.max_pages_per_run', $sync['max_pages_per_run']);
        $container->setParameter('nowo_task_board.sync.max_archive_ratio', (float) $sync['max_archive_ratio']);
        $container->setParameter('nowo_task_board.sync.history_keep', $sync['history_keep']);
        $container->setParameter('nowo_task_board.sync.container_cache_ttl', $sync['container_cache_ttl']);
        $container->setParameter('nowo_task_board.sync.inline_slice_pages', $sync['inline_slice_pages']);
        $container->setParameter('nowo_task_board.sync.progress.poll_interval_ms', $sync['progress']['poll_interval_ms']);
        $container->setParameter('nowo_task_board.sync.badge.progress', (bool) $sync['badge']['progress']);
        $container->setParameter('nowo_task_board.sync.people.step', (bool) $sync['people']['step']);
        $container->setParameter('nowo_task_board.sync.people_bulk_former', (bool) $sync['people_bulk_former']);
        $container->setParameter('nowo_task_board.sync.people_forget', (bool) $sync['people_forget']);
        $container->setParameter('nowo_task_board.sync.unmatched_columns_choice', (bool) $sync['unmatched_columns_choice']);
        $container->setParameter('nowo_task_board.sync.people.page_size', (int) $sync['people']['page_size']);

        $loader->load('services_sync.yaml');
        $container->registerForAutoconfiguration(SyncTaskProviderInterface::class)->addTag('nowo_task_board.task_provider');
        $client = $sync['http']['client'];
        $container->setAlias('nowo_task_board.sync.api_client', is_string($client) && $client !== '' ? $client : 'nowo_task_board.sync.http_client');
        $container->setAlias(ProviderCredentialResolverInterface::class, $resolver);
        $container->setAlias(SyncActorResolverInterface::class, $this->serviceOr($sync['actor_resolver'], ConnectionCreatorActorResolver::class));
        // Since 2.15.1 (Beacon request): the resolver under its framework-free twin, so a host (e.g. a queued sync
        // handler) autowires it. Since 2.15.1 (audit OM TB-I1) this alias follows `sync.actor_resolver` when that service
        // implements the twin ({@see TaskBoardPortsPass}): a host that configured a stricter resolver autowires its own,
        // never the bundle's default. It stays on the default below when the configured service's class is not known
        // before compilation.
        $container->setParameter('nowo_task_board.sync.actor_resolver', $this->serviceOr($sync['actor_resolver'], ''));
        $container->setAlias(SyncActorProviderInterface::class, ConnectionCreatorActorResolver::class)->setPublic(true);
        // Since 1.24: the host's account checks for the default actor resolver (disabled / erased users never act).
        if (is_string($sync['actor_checker']) && $sync['actor_checker'] !== '') {
            $container->getDefinition(ConnectionCreatorActorResolver::class)->setArgument('$userChecker', new Reference($sync['actor_checker']));
        }
        $container->setAlias(SyncRunnerInterface::class, $this->serviceOr($sync['runner'], InlineSyncRunner::class));
        $container->setAlias(SyncLimitCheckerInterface::class, $this->serviceOr($sync['limit_checker'], NullSyncLimitChecker::class));
        $container->setAlias(InlineImageRewriterInterface::class, $this->serviceOr($sync['inline_image_rewriter'], MapInlineImageRewriter::class));
        $container->setAlias(TaskAttachmentStorageInterface::class, $this->serviceOr($sync['attachments']['enabled'] ? $sync['attachment_storage'] : null, NullTaskAttachmentStorage::class));
        if (class_exists(OutboundUrlGuard::class)) {
            $container->setDefinition(OutboundUrlGuardAdapter::class, (new Definition(OutboundUrlGuardAdapter::class))
                // The guard's own defaults (private and metadata addresses refused, DNS pinned).
                ->setArgument('$guard', new Definition(OutboundUrlGuard::class)));
            $container->setAlias(UrlGuardInterface::class, OutboundUrlGuardAdapter::class);
        }
        if ($sync['providers']['clickup']['enabled']) {
            $lookupCache = $sync['lookup']['cache_pool'];
            $container->setDefinition(ClickUpTaskProvider::class, (new Definition(ClickUpTaskProvider::class))
                ->setAutowired(true)
                ->setArgument('$attachmentHosts', array_values($sync['providers']['clickup']['attachment_hosts']))
                ->setArgument('$maxComments', $sync['max_comments_per_task'])
                ->setArgument('$maxDescriptionLength', $sync['max_description_length'])
                ->setArgument('$lookupCache', is_string($lookupCache) && $lookupCache !== '' ? new Reference($lookupCache) : null)
                ->setArgument('$includeArchived', (bool) $sync['import_archived'])
                ->setArgument('$includeMultiList', (bool) $sync['include_multi_list_tasks'])
                ->setArgument('$excludedFieldTypes', $sync['custom_fields']['exclude_types'])
                ->addTag('nowo_task_board.task_provider'));
            // Since 3.1.0 (CU-1): the stateless OAuth helper a host autowires in its own start / callback routes; the
            // code exchange uses the bundle's own client (never the profiler-traced `http_client`: it records bodies).
            $container->setDefinition(ClickUpOAuthClient::class, (new Definition(ClickUpOAuthClient::class))
                ->setAutowired(true)
                ->setArgument('$client', new Reference('nowo_task_board.sync.api_client'))
                ->setArgument('$allowLoopbackRedirect', '%kernel.debug%'));
            // Since 3.31.0 (ClickUp complete import): the GET-only read port for the host's Docs / Chat / Goals jobs, on the
            // token's shared budget; the "feature off" flags of API v3 in the rate-limit pool.
            $container->setDefinition(ClickUpReader::class, (new Definition(ClickUpReader::class))
                ->setArgument('$http', new Reference(ProviderHttpClient::class))
                ->setArgument('$credentials', new Reference(ProviderCredentialResolverInterface::class))
                ->setArgument('$cache', new Reference($this->serviceOr($sync['rate_limit']['storage'], 'cache.app'), ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$secret', '%kernel.secret%'));
            $container->setAlias(ClickUpReadInterface::class, ClickUpReader::class)->setPublic(true);
            // Audit ZQU-M1: a link or unlink of a ClickUp connection forgets its "feature off" flags.
            $container->getDefinition(TaskBoardSyncService::class)->setArgument('$reader', new Reference(ClickUpReader::class));
        }
        if ($sync['providers']['jira']['enabled']) {
            // Since 3.12.0: Jira Cloud (API token); stateless, like the ClickUp adapter.
            $container->setDefinition(JiraTaskProvider::class, (new Definition(JiraTaskProvider::class))
                ->setAutowired(true)
                ->setArgument('$mapper', new Definition(JiraIssueMapper::class, ['$maxDescriptionLength' => $sync['max_description_length']]))
                ->setArgument('$attachmentHosts', array_values($sync['providers']['jira']['attachment_hosts']))
                ->setArgument('$maxComments', $sync['max_comments_per_task'])
                ->addTag('nowo_task_board.task_provider'));
            // Since 3.18.0 (TB-JIRA-OAUTH): the stateless Jira OAuth 2.0 (3LO) helper for the host's own routes, on the
            // bundle's own client like the ClickUp one (never the profiler-traced `http_client`: it records bodies).
            $container->setDefinition(JiraOAuthClient::class, (new Definition(JiraOAuthClient::class))
                ->setAutowired(true)
                ->setArgument('$client', new Reference('nowo_task_board.sync.api_client'))
                ->setArgument('$allowLoopbackRedirect', '%kernel.debug%'));
        }
        if ($sync['providers']['trello']['enabled']) {
            // Since 3.19.0: Trello (API key + token in the Authorization header); stateless, like the ClickUp adapter.
            $container->setDefinition(TrelloTaskProvider::class, (new Definition(TrelloTaskProvider::class))
                ->setAutowired(true)
                ->setArgument('$mapper', new Definition(TrelloCardMapper::class, ['$maxDescriptionLength' => $sync['max_description_length']]))
                ->setArgument('$attachmentHosts', array_values($sync['providers']['trello']['attachment_hosts']))
                ->setArgument('$maxComments', $sync['max_comments_per_task'])
                ->setArgument('$includeArchived', (bool) $sync['import_archived'])
                ->addTag('nowo_task_board.task_provider'));
        }
        $this->registerSyncPeople($container, $sync);
        $this->registerSyncPlans($container, $sync);
        $this->registerSyncDiagnostics($container, $sync);
        $this->registerSyncBacklog($container, $sync);
        $container->getDefinition(TaskBoardTwigExtension::class)
            ->setArgument('$connectionBadges', new Reference(ConnectionBadgeProvider::class));
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$syncEnabled', true);
    }

    /**
     * Since 3.28.0 (ClickUp P0): `sync.diagnostics` — with `enabled` the diagnostic run service, its eraser listener,
     * the two routes, the panel on the connection page and `nowo:task-board:sync --diagnose` (the table is mapped in
     * {@see self::prepend()}). Nothing otherwise.
     *
     * @param array<string, mixed> $sync
     */
    private function registerSyncDiagnostics(ContainerBuilder $container, array $sync): void
    {
        /** @var array{enabled: bool, mode: string, samples_per_kind: int, ttl_days: int} $diagnostics */
        $diagnostics = $sync['diagnostics'];
        $container->setParameter('nowo_task_board.sync.diagnostics.enabled', $diagnostics['enabled']);
        if (!$diagnostics['enabled']) {
            return;
        }
        $container->setDefinition(SyncDiagnostics::class, (new Definition(SyncDiagnostics::class))
            ->setAutowired(true)
            ->setArgument('$mode', $diagnostics['mode'])
            ->setArgument('$samplesPerKind', $diagnostics['samples_per_kind'])
            ->setArgument('$ttlDays', $diagnostics['ttl_days'])
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setPublic(true));
        $container->setDefinition(SyncCaptureEraser::class, (new Definition(SyncCaptureEraser::class))
            ->setAutowired(true)
            ->addTag('kernel.event_listener', ['event' => TaskBoardEvents::SYNC_PERSON_ANONYMISED, 'method' => '__invoke']));
        $diagnose = new Reference(SyncDiagnostics::class);
        $container->getDefinition(TaskBoardSyncService::class)->setArgument('$diagnostics', $diagnose);
        $container->getDefinition(TaskBoardConnectionController::class)->setArgument('$diagnostics', $diagnose);
        $container->getDefinition(TaskBoardSyncCommand::class)->setArgument('$diagnostics', $diagnose);
        $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$diagnosticsEnabled', true);
    }

    /**
     * Since 3.31.0 (ClickUp complete import): `sync.backlog` (P1) — with `enabled` the backlog store and its drain, given
     * to the sync service, the connection page and the time phase (the table is mapped in {@see self::prepend()}); and
     * `sync.raw_archive` (P5) — with a `service` the archiver given to the writer and the service, and its eraser.
     *
     * @param array<string, mixed> $sync
     */
    private function registerSyncBacklog(ContainerBuilder $container, array $sync): void
    {
        /** @var array{service: string|null, max_bytes: int} $archive */
        $archive = $sync['raw_archive'];
        $container->setDefinition(NullSyncRawArchive::class, new Definition(NullSyncRawArchive::class));
        $container->setAlias(SyncRawArchiveInterface::class, $this->serviceOr($archive['service'], NullSyncRawArchive::class));
        if (is_string($archive['service']) && $archive['service'] !== '') {
            $container->setDefinition(SyncRawArchiver::class, (new Definition(SyncRawArchiver::class))
                ->setArgument('$archive', new Reference($archive['service']))
                ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$maxBytes', $archive['max_bytes']));
            $container->setDefinition(SyncRawArchiveEraser::class, (new Definition(SyncRawArchiveEraser::class))
                ->setAutowired(true)
                ->addTag('kernel.event_listener', ['event' => TaskBoardEvents::SYNC_PERSON_ANONYMISED, 'method' => '__invoke']));
            $archiver = new Reference(SyncRawArchiver::class);
            $container->getDefinition(SyncTaskWriter::class)->setArgument('$archiver', $archiver);
            $container->getDefinition(TaskBoardSyncService::class)->setArgument('$archiver', $archiver);
        }
        /** @var array{enabled: bool, max_items_per_run: int, max_attempts: int, retry_seconds: int} $backlog */
        $backlog = $sync['backlog'];
        $container->setParameter('nowo_task_board.sync.backlog.enabled', $backlog['enabled']);
        if (!$backlog['enabled']) {
            return;
        }
        $container->setDefinition(SyncBacklog::class, (new Definition(SyncBacklog::class))
            ->setArgument('$db', new Reference(EntityManagerInterface::class)));
        $container->setDefinition(SyncBacklogDrainer::class, (new Definition(SyncBacklogDrainer::class))
            ->setAutowired(true)
            ->setArgument('$budget', new Reference(ProviderRateBudget::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$maxItemsPerRun', $backlog['max_items_per_run'])
            ->setArgument('$maxAttempts', $backlog['max_attempts'])
            ->setArgument('$retrySeconds', $backlog['retry_seconds'])
            // Since 3.32.0: never a host's autowired Randomizer; a bundle-private id (unset: the secure default).
            ->setArgument('$randomizer', new Reference('nowo_task_board.sync.backlog.probe_randomizer', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $drainer = new Reference(SyncBacklogDrainer::class);
        $container->getDefinition(TaskBoardSyncService::class)->setArgument('$backlog', $drainer);
        $container->getDefinition(TaskBoardConnectionController::class)->setArgument('$backlog', $drainer);
        $container->getDefinition(TimeEntryPhase::class)->setArgument('$backlog', new Reference(SyncBacklog::class));
    }

    /**
     * Since 3.2.0 (CU-2): the shared per-token budget (`sync.rate_limit`) and the import plans (`sync.plans`): the plan
     * services always (a host may drive them), the routes and the index entry with `sync.plans.enabled`, the runner
     * (inline, the optional Messenger runner, or the host's).
     *
     * @param array<string, mixed> $sync
     */
    private function registerSyncPlans(ContainerBuilder $container, array $sync): void
    {
        /** @var array{enabled: bool, storage: string|null, default_limit: int, margin: float} $rate */
        $rate = $sync['rate_limit'];
        if ($rate['enabled']) {
            $container->setDefinition(ProviderRateBudget::class, (new Definition(ProviderRateBudget::class))
                ->setArgument('$pool', new Reference($this->serviceOr($rate['storage'], 'cache.app')))
                ->setArgument('$secret', '%kernel.secret%')
                ->setArgument('$defaultLimit', $rate['default_limit'])
                ->setArgument('$margin', (float) $rate['margin']));
            $container->getDefinition(ProviderHttpClient::class)->setArgument('$budget', new Reference(ProviderRateBudget::class));
            $container->getDefinition(ImportPlanPreviewer::class)->setArgument('$budget', new Reference(ProviderRateBudget::class));
        }
        /** @var array{enabled: bool, runner: string|null, inline_slice_seconds: int, messenger: array{enabled: bool, slice_seconds: int}, keep_days: int, preview_max_pages: int, preview_max_requests: int, preview_seconds: int, max_items: int} $plans */
        $plans    = $sync['plans'];
        $timeSink = is_string($sync['time_entries']['sink']) && $sync['time_entries']['sink'] !== '';
        $container->getDefinition(ImportPlanService::class)
            ->setArgument('$maxItems', $plans['max_items'])
            ->setArgument('$keepDays', $plans['keep_days']);
        $container->getDefinition(ImportPlanRunner::class)
            ->setArgument('$timeSink', $timeSink)
            ->setArgument('$keepDays', $plans['keep_days']);
        $container->getDefinition(ImportPlanPreviewer::class)
            ->setArgument('$timeSink', $timeSink)
            ->setArgument('$previewMaxPages', $plans['preview_max_pages'])
            ->setArgument('$maxRequests', $plans['preview_max_requests'])
            ->setArgument('$maxSeconds', $plans['preview_seconds']);
        $container->getDefinition(InlinePlanRunner::class)->setArgument('$sliceSeconds', $plans['inline_slice_seconds']);
        $runner = InlinePlanRunner::class;
        if ($plans['messenger']['enabled']) {
            // symfony/messenger is installed for the tests.
            // @codeCoverageIgnoreStart
            if (!interface_exists(MessageBusInterface::class)) {
                throw new LogicException('nowo_task_board.sync.plans.messenger.enabled needs symfony/messenger.');
            }
            // @codeCoverageIgnoreEnd
            $container->setDefinition(MessengerPlanRunner::class, (new Definition(MessengerPlanRunner::class))->setArgument('$bus', new Reference('messenger.default_bus')));
            $container->setDefinition(RunImportPlanSliceHandler::class, (new Definition(RunImportPlanSliceHandler::class))
                ->setAutowired(true)
                ->setArgument('$sliceSeconds', $plans['messenger']['slice_seconds'])
                ->addTag('messenger.message_handler', ['handles' => RunImportPlanSlice::class]));
            $runner = MessengerPlanRunner::class;
        }
        $container->setAlias(ImportPlanRunnerInterface::class, $this->serviceOr($plans['runner'], $runner));
        $container->getDefinition(TaskSyncImportPlanController::class)
            ->setArgument('$timeSink', $timeSink);
        $container->getDefinition(TaskSyncPeopleReassigner::class)->setArgument('$plans', new Reference(ImportPlanStore::class));
        if ($plans['enabled']) {
            $container->getDefinition(TaskBoardRouteLoader::class)->setArgument('$importPlansEnabled', true);
            /** @var array{import_plans: array{name: string}} $routes */
            $routes = $container->getParameter('nowo_task_board.routes');
            $container->getDefinition(TaskBoardManageController::class)->setArgument('$importPlansRoute', $routes['import_plans']['name']);
        }
    }

    /**
     * Since 1.25: the people directory, watchers, checklists, tracked time (through the host's sink) and the
     * pre-scans, from `sync.people`, `sync.watchers`, `sync.checklists`, `sync.time_entries` and `sync.list_as_tag`.
     *
     * @param array<string, mixed> $sync
     */
    private function registerSyncPeople(ContainerBuilder $container, array $sync): void
    {
        /** @var array{resolver: string|null, require_verified_email: bool, reassign_batch_size: int, inviter: string|null, candidate_limit: int, reapply_seconds: float, scan: array{max_task_pages: int, max_comment_tasks: int, time_window: bool}} $people */
        $people = $sync['people'];
        /** @var array{sink: string|null, window_days: int, max_assignees_per_call: int, max_entries_per_window: int, max_windows_per_run: int, fallback_max_tasks_per_run: int, max_calls_per_run: int} $time */
        $time = $sync['time_entries'];
        $container->getDefinition(DefaultSyncPersonResolver::class)->setArgument('$requireVerifiedEmail', $people['require_verified_email']);
        $container->setAlias(SyncPersonResolverInterface::class, $this->serviceOr($people['resolver'], DefaultSyncPersonResolver::class));
        $container->getDefinition(TaskSyncPeopleReassigner::class)->setArgument('$defaultBatchSize', $people['reassign_batch_size']);
        // Since 1.27.0 (TB-SYNC-2): the People page.
        $container->getDefinition(PeopleMappingService::class)
            ->setArgument('$inviter', is_string($people['inviter']) && $people['inviter'] !== '' ? $this->portReference($container, 'people_inviter', $people['inviter']) : null)
            ->setArgument('$candidateLimit', $people['candidate_limit'])
            ->setArgument('$reapplySeconds', (float) $people['reapply_seconds']);
        $container->getDefinition(TaskSyncPeopleScanner::class)
            ->setArgument('$maxTaskPages', $people['scan']['max_task_pages'])
            ->setArgument('$maxCommentTasks', $people['scan']['max_comment_tasks'])
            ->setArgument('$timeWindow', $people['scan']['time_window'])
            ->setArgument('$maxAssigneesPerCall', $time['max_assignees_per_call']);
        $container->getDefinition(TimeEntryPhase::class)
            ->setArgument('$sink', is_string($time['sink']) && $time['sink'] !== '' ? $this->portReference($container, 'time_entry_sink', $time['sink']) : null)
            ->setArgument('$windowDays', $time['window_days'])
            ->setArgument('$maxAssigneesPerCall', $time['max_assignees_per_call'])
            ->setArgument('$maxEntriesPerWindow', $time['max_entries_per_window'])
            ->setArgument('$maxWindowsPerRun', $time['max_windows_per_run'])
            ->setArgument('$fallbackMaxTasks', $time['fallback_max_tasks_per_run'])
            ->setArgument('$maxCallsPerRun', $time['max_calls_per_run']);
        $container->getDefinition(SyncChecklistWriter::class)
            ->setArgument('$maxItemsPerRun', (int) $sync['checklists']['max_items_per_run']);
        $container->getDefinition(SyncTaskWriter::class)
            ->setArgument('$listAsTag', (bool) $sync['list_as_tag'])
            ->setArgument('$checklistsEnabled', (bool) $sync['checklists']['enabled'])
            ->setArgument('$watchersEnabled', (bool) $sync['watchers']['enabled'])
            ->setArgument('$maxDetailCalls', (int) $sync['watchers']['max_detail_calls_per_run'])
            ->setArgument('$fieldsMode', (string) $sync['custom_fields']['mode'])
            ->setArgument('$importArchived', (bool) $sync['import_archived'])
            ->setArgument('$maxReplyCalls', (int) $sync['comments']['max_reply_calls_per_run'])
            ->setArgument('$fullSyncRereadsDetails', (bool) $sync['full_sync_rereads_details']);
        $container->getDefinition(SyncCustomFieldWriter::class)
            ->setArgument('$excludeTypes', $sync['custom_fields']['exclude_types']);
        $container->getDefinition(SyncTaskDetailsWriter::class)
            ->setArgument('$maxStatusCalls', (int) $sync['status_history']['max_calls_per_run']);
        $container->getDefinition(TaskBoardTwigExtension::class)
            ->setArgument('$syncPeople', new Reference(SyncPeopleViewProvider::class))
            ->setArgument('$syncFields', new Reference(SyncFieldViewProvider::class));
        $container->getDefinition(TaskBoardManageController::class)->setArgument('$syncComments', new Reference(SyncPeopleViewProvider::class));
        // Since 3.16.0 (TB-SYNC-CREATOR): the list's Created by filter reads the remote creators.
        if ((bool) $sync['creator']['on_list']) {
            $container->getDefinition(TaskBoardManageController::class)->setArgument('$syncPeople', new Reference(SyncPeopleViewProvider::class));
        }
    }

    /**
     * Since 2.15.0: the reference the bundle injects for a host port it does not reach through an internal seam's id;
     * {@see TaskBoardPortsPass} turns it into the gate of the framework-free interface the service implements.
     */
    private function portReference(ContainerBuilder $container, string $port, string $serviceId): Reference
    {
        $container->setAlias(TaskBoardPortsPass::PORT_PREFIX . $port, $serviceId);

        return new Reference(TaskBoardPortsPass::PORT_PREFIX . $port);
    }

    /**
     * Since 2.18.0 (Beacon spec 234): `member_badge_provider` (default: none, nothing is asked) and
     * `write_provenance_provider` (default {@see NoWriteProvenance}: the columns stay NULL). Since 3.7.0 the bundle's
     * services receive {@see ScopedWriteProvenance}: the host's answer, else the channel of {@see WriteChannelScope}.
     *
     * @param array<string, mixed> $config
     */
    private function registerMemberBadgesAndProvenance(ContainerBuilder $container, array $config): void
    {
        $badges = $config['member_badge_provider'] ?? null;
        $container->setAlias(MemberBadgeProviderInterface::class, $this->serviceOr($badges, NoMemberBadges::class));
        $container->getDefinition(MemberBadges::class)->setArgument('$provider', is_string($badges) && $badges !== '' ? new Reference($badges) : null);
        // Since 3.7.0 (Beacon spec 235): the host's provider answers first; else the channel the entry point declared.
        $container->setDefinition(ScopedWriteProvenance::class, (new Definition(ScopedWriteProvenance::class))
            ->setArgument('$host', new Reference($this->serviceOr($config['write_provenance_provider'] ?? null, NoWriteProvenance::class)))
            ->setArgument('$scope', new Reference(WriteChannelScope::class)));
        $container->setAlias(WriteProvenanceProviderInterface::class, ScopedWriteProvenance::class);
    }

    /**
     * Since 3.7.0 (Beacon spec 235 T003): the task changes and comments as an AuditKit timeline source, only when
     * AuditKit's `TimelineSourceInterface` exists (a soft dependency: nowo-tech/audit-kit-bundle ^2.2 is suggested, not
     * required). Tagged explicitly, so it is found also with autoconfiguration off.
     */
    private function registerTimelineSource(ContainerBuilder $container, string $emName): void
    {
        $container->addResource(new ClassExistenceResource($this->timelineSourceInterface));
        if (!interface_exists($this->timelineSourceInterface)) {
            return;
        }
        $container->setDefinition(TaskTimelineSource::class, (new Definition(TaskTimelineSource::class))
            ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)))
            ->setArgument('$tokenStorage', new Reference('security.token_storage'))
            ->setArgument('$access', new Reference(TaskBoardAccessCheckerInterface::class))
            ->setArgument('$resourceAccess', new Reference(TaskBoardResourceAccessChecker::class))
            ->setArgument('$tenantContext', new Reference(TaskBoardTenantContext::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$commentRepository', new Reference(TaskCommentRepositoryInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$relations', new Reference(TaskRelationAccess::class))
            ->addTag(self::AUDIT_KIT_TIMELINE_SOURCE_TAG));
    }

    private function serviceOr(mixed $id, string $default): string
    {
        return is_string($id) && $id !== '' ? $id : $default;
    }

    /**
     * `tenancy.enabled`: decorates the router so links to the manage routes go to the tenant copies.
     */
    private function registerTenantUrlGenerator(ContainerBuilder $container, bool $enabled): void
    {
        if (!$enabled) {
            return;
        }

        // A host without a `router` service (console-only kernels) keeps no decorator.
        $container->setDefinition(TenantPathUrlGenerator::class, (new Definition(TenantPathUrlGenerator::class))
            ->setDecoratedService('router', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
            ->setArgument('$inner', new Reference(TenantPathUrlGenerator::class . '.inner'))
            ->setArgument('$tenantPaths', new Reference(TenantPaths::class))
            ->setArgument('$requestStack', new Reference('request_stack')));
    }

    /**
     * Since 2.16.0 (spec 234, FR-026): {@see TaskTextSearchInterface} is `search.provider` or {@see DoctrineTaskTextSearch}
     * on the bundle's manager; with `search.fulltext` the FULLTEXT indexes are mapped on MySQL.
     *
     * @param array{provider: string|null, fulltext: bool, comments: bool, min_token_length: int, max_matches: int} $search
     */
    private function registerTextSearch(ContainerBuilder $container, array $search, string $emName): void
    {
        $container->setParameter('nowo_task_board.search.max_matches', $search['max_matches']);
        $container->setDefinition(DoctrineTaskTextSearch::class, (new Definition(DoctrineTaskTextSearch::class))
            ->setArgument('$entityManager', new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName)))
            ->setArgument('$fulltext', $search['fulltext'])
            ->setArgument('$comments', $search['comments'])
            ->setArgument('$minTokenLength', $search['min_token_length']));
        $container->setAlias(TaskTextSearchInterface::class, $this->serviceOr($search['provider'], DoctrineTaskTextSearch::class));
        if ($search['fulltext']) {
            $container->setDefinition(TaskTextSearchMetadataListener::class, (new Definition(TaskTextSearchMetadataListener::class))
                ->setArgument('$comments', $search['comments'])
                ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']));
        }
    }

    /**
     * Since 2.25.0: the header search services ({@see SearchBoardScope}, {@see TaskHeaderSearch}, {@see BoardHeaderSearch})
     * on the bundle's manager, and, when SearchKit >= 1.9 is installed and `search_kit.enabled`, the SearchKit groups `tasks`
     * and `boards` ({@see TaskSearchDefinition}, {@see BoardSearchDefinition}, tagged for SearchKit's provider pass).
     *
     * @param array{enabled: bool, tasks: array{enabled: bool, sensitive: bool}, boards: array{enabled: bool}, priority: int, max_boards: int, max_scanned_boards: int, max_candidates: int, description_min_length: int, custom_fields: bool, comments: bool} $searchKit
     * @param array{provider: string|null, fulltext: bool, comments: bool, min_token_length: int, max_matches: int} $search
     */
    private function registerHeaderSearch(ContainerBuilder $container, array $searchKit, string $emName, array $search): void
    {
        $em = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        // Since 2.26.0: the text condition (description length, FULLTEXT with search.fulltext) and the rows' extras.
        $container->setDefinition(TaskTextMatch::class, (new Definition(TaskTextMatch::class))
            ->setArgument('$descriptionMinLength', $searchKit['description_min_length'])
            ->setArgument('$fulltext', $search['fulltext'])
            ->setArgument('$minTokenLength', $search['min_token_length'])
            ->setArgument('$customFields', $searchKit['custom_fields'])
            // Since 3.25.0 (Beacon spec 240, T019): comments, on their FULLTEXT index when it is mapped.
            ->setArgument('$comments', $searchKit['comments'])
            ->setArgument('$commentsFulltext', $search['fulltext'] && $search['comments']));
        $container->setDefinition(TaskSearchExtras::class, (new Definition(TaskSearchExtras::class))
            ->setArgument('$entityManager', $em)
            ->setArgument('$users', new Reference(TaskBoardUsers::class))
            ->setArgument('$comments', $searchKit['comments'])
            ->setArgument('$descriptionMinLength', $searchKit['description_min_length'])
            ->setArgument('$fulltext', $search['fulltext'])
            ->setArgument('$minTokenLength', $search['min_token_length']));
        $container->setDefinition(SearchViewers::class, (new Definition(SearchViewers::class))
            ->setArgument('$tokenStorage', new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setDefinition(SearchHitMapper::class, (new Definition(SearchHitMapper::class))
            ->setArgument('$urls', new Reference('router'))
            ->setArgument('$routes', '%nowo_task_board.routes%'));
        $container->setDefinition(SearchTenants::class, (new Definition(SearchTenants::class))
            ->setArgument('$tenantContext', new Reference(TaskBoardTenantContext::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$requestStack', new Reference('request_stack', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setDefinition(SearchBoardScope::class, (new Definition(SearchBoardScope::class))
            ->setArgument('$entityManager', $em)
            ->setArgument('$accessChecker', new Reference(TaskBoardResourceAccessChecker::class))
            ->setArgument('$eventDispatcher', new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$tenantContext', new Reference(TaskBoardTenantContext::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$logger', new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE))
            ->setArgument('$maxBoards', $searchKit['max_boards'])
            ->setArgument('$tenants', new Reference(SearchTenants::class))
            ->setArgument('$users', new Reference(TaskBoardUsers::class))
            ->setArgument('$maxScannedBoards', $searchKit['max_scanned_boards']));
        $container->setDefinition(TaskHeaderSearch::class, (new Definition(TaskHeaderSearch::class))
            ->setArgument('$scope', new Reference(SearchBoardScope::class))
            ->setArgument('$entityManager', $em)
            ->setArgument('$accessChecker', new Reference(TaskBoardResourceAccessChecker::class))
            ->setArgument('$mapper', new Reference(SearchHitMapper::class))
            ->setArgument('$scanRows', $searchKit['max_candidates'])
            ->setArgument('$match', new Reference(TaskTextMatch::class))
            ->setArgument('$extras', new Reference(TaskSearchExtras::class)));
        $container->setDefinition(BoardHeaderSearch::class, (new Definition(BoardHeaderSearch::class))
            ->setArgument('$scope', new Reference(SearchBoardScope::class))
            ->setArgument('$mapper', new Reference(SearchHitMapper::class)));

        if (!$searchKit['enabled'] || !class_exists(EntitySearchDefinition::class)) {
            return;
        }
        $definitions = [
            TaskSearchDefinition::class  => [$searchKit['tasks']['enabled'], $searchKit['priority'], $searchKit['tasks']['sensitive']],
            BoardSearchDefinition::class => [$searchKit['boards']['enabled'], $searchKit['priority'] - 1, false],
        ];
        foreach ($definitions as $class => [$on, $priority, $sensitive]) {
            if (!$on) {
                continue;
            }
            $container->setDefinition($class, (new Definition($class))
                ->setArgument('$viewers', new Reference(SearchViewers::class))
                ->setArgument('$scope', new Reference(SearchBoardScope::class))
                ->setArgument('$entityManager', $em)
                ->setArgument('$resourceAccess', new Reference(TaskBoardResourceAccessChecker::class))
                ->setArgument('$access', new Reference(TaskBoardAccessCheckerInterface::class))
                ->setArgument('$mapper', new Reference(SearchHitMapper::class))
                ->setArgument('$translator', new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$tenantContext', new Reference(TaskBoardTenantContext::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$tenantPaths', new Reference(TenantPaths::class))
                ->setArgument('$routes', '%nowo_task_board.routes%')
                ->setArgument('$maxCandidates', $searchKit['max_candidates'])
                ->setArgument('$tenants', new Reference(SearchTenants::class))
                ->setArgument('$sensitive', $sensitive)
                ->setArgument('$match', new Reference(TaskTextMatch::class))
                ->setArgument('$extras', new Reference(TaskSearchExtras::class))
                ->addTag(self::SEARCH_KIT_DEFINITION_TAG, ['priority' => $priority]));
        }
    }

    /**
     * Aliases {@see TaskAssigneeProviderInterface} to `assignee_provider` when set (none: every user may be added).
     */
    private function registerAssigneeProvider(ContainerBuilder $container, mixed $providerId): void
    {
        if (is_string($providerId) && $providerId !== '') {
            $container->setAlias(TaskAssigneeProviderInterface::class, $providerId);
        }
    }

    /**
     * Since 1.15: {@see WeekStartResolverInterface} answers `gantt.week_start` ({@see ConfiguredWeekStartResolver}),
     * or the host's `gantt.week_start_resolver` service when set.
     *
     * @param array{week_start: string, week_start_resolver: string|null} $gantt
     */
    private function registerWeekStartResolver(ContainerBuilder $container, array $gantt): void
    {
        $container->setDefinition(ConfiguredWeekStartResolver::class, (new Definition(ConfiguredWeekStartResolver::class))
            ->setArgument('$weekStart', $gantt['week_start']));

        $resolverId = $gantt['week_start_resolver'];
        $container->setAlias(WeekStartResolverInterface::class, is_string($resolverId) && $resolverId !== '' ? $resolverId : ConfiguredWeekStartResolver::class);
    }

    /**
     * Since 1.16: {@see TaskMentionCandidatesResolverInterface} is the host's `comments.mention_resolver` when set, else
     * {@see DefaultTaskMentionCandidatesResolver}.
     */
    private function registerMentionResolver(ContainerBuilder $container, mixed $resolverId): void
    {
        $container->setAlias(TaskMentionCandidatesResolverInterface::class, is_string($resolverId) && $resolverId !== '' ? $resolverId : DefaultTaskMentionCandidatesResolver::class);
    }

    private function registerTimeTrackIntegration(ContainerBuilder $container, YamlFileLoader $loader): void
    {
        if (!interface_exists($this->timeTrackProviderInterface)) {
            return;
        }

        $loader->load('services_timetrack.yaml');
        // Since 2.28.0: TimeTrack's framework-free task and team directories (TimeTrack >= 1.23); TimeTrack asks them
        // through its 1.23 interfaces. Since 3.0.0 the 1.x implementations (TaskBoardTaskProvider,
        // TaskBoardTeamContextProvider, deprecated since 2.28.0) are gone: TaskBoard works with TimeTrack ^1.23 || ^2.0.
        $container->setAlias('nowo_task_board.task_provider', TaskBoardTaskDirectory::class);
        $container->setAlias('nowo_task_board.team_context_provider', TaskBoardTeamDirectory::class);

        // Since 1.25: totals of imported entries (TimeTrack >= 1.11); TimeTrack 1.10 has no such events.
        if (class_exists($this->timeTrackImportedEvent)) {
            $container->register(ImportedTimeAggregatorListener::class, ImportedTimeAggregatorListener::class)
                ->setAutowired(true)
                ->addTag('kernel.event_listener', ['event' => TimeTrackEvents::TIME_ENTRY_IMPORTED, 'method' => 'onImported'])
                ->addTag('kernel.event_listener', ['event' => TimeTrackEvents::TIME_ENTRIES_REMOVED, 'method' => 'onRemoved']);
        }

        // Since 3.9.0 (Beacon D-20261129-07): the total follows voids, unvoids and corrections (TimeTrack >= 2.5).
        if (class_exists($this->timeTrackVoidedEvent) && defined(TimeTrackEvents::class . '::TIME_ENTRY_VOIDED')) {
            $container->register(TimeEntryChangesTotalListener::class, TimeEntryChangesTotalListener::class)
                ->setAutowired(true)
                ->addTag('kernel.event_listener', ['event' => TimeTrackEvents::TIME_ENTRY_VOIDED, 'method' => 'onVoided'])
                ->addTag('kernel.event_listener', ['event' => TimeTrackEvents::TIME_ENTRY_UNVOIDED, 'method' => 'onUnvoided'])
                ->addTag('kernel.event_listener', ['event' => TimeTrackEvents::TIME_ENTRY_CORRECTED, 'method' => 'onCorrected']);
            // Since 3.9.1 (audit ZFT-L1/L2): every change reconciles the entry with its current state, read through
            // TimeTrack's public read port (null when the host has no such service: the events only, as in 3.9.0).
            $container->register(TimeTrackEntryStateReader::class, TimeTrackEntryStateReader::class)
                ->setArgument('$query', new Reference(TimeEntryQueryInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$store', new Reference(self::TIME_TRACK_ENTRY_REPOSITORY, ContainerInterface::NULL_ON_INVALID_REFERENCE));
            $container->getDefinition(TaskTimeTrackTotals::class)->setArgument('$entries', new Reference(TimeTrackEntryStateReader::class));
            // Audit ZFT-I1: the one-off recompute of the totals from TimeTrack's non-voided entries.
            $container->register(TaskBoardRecomputeTimeTrackTotalsCommand::class, TaskBoardRecomputeTimeTrackTotalsCommand::class)
                ->setAutowired(true)
                ->setArgument('$effort', new Reference(self::TIME_TRACK_ENTRY_REPOSITORY, ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->addTag('console.command');
        }

        // Since 1.26.1: manual and calendar entries (TimeTrack >= 1.14, contract §9.3). Older TimeTrack has neither the
        // event class nor the constant: only TIMER_STOP is aggregated, as before.
        if (class_exists($this->timeTrackEntryCreatedEvent) && defined(TimeTrackEvents::class . '::TIME_ENTRY_CREATED')) {
            $container->getDefinition(TimeSpentAggregatorListener::class)
                ->addTag('kernel.event_listener', ['event' => TimeTrackEvents::TIME_ENTRY_CREATED, 'method' => 'onTimeEntryCreated']);
        }

        // Since 2.12.0 (Beacon D-20261111-12): manual entries share TimeTrack's billable default and period lock.
        if (interface_exists($this->timeTrackBillableDefaults)) {
            $container->register(TimeTrackTaskTimeBillableDefaultProvider::class, TimeTrackTaskTimeBillableDefaultProvider::class)
                ->setArgument('$defaults', new Reference($this->timeTrackBillableDefaults, ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$scopes', new Reference(TimeTrackScopeKeys::serviceId($this->timeTrackLegacyScopeProvider), ContainerInterface::NULL_ON_INVALID_REFERENCE));
            $container->setAlias(TaskTimeBillableDefaultProviderInterface::class, TimeTrackTaskTimeBillableDefaultProvider::class);
        }
        if (class_exists($this->timeTrackPeriodLockGuard)) {
            $container->register(TimeTrackTaskTimePeriodLock::class, TimeTrackTaskTimePeriodLock::class)
                ->setArgument('$guard', new Reference($this->timeTrackPeriodLockGuard, ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$timesheets', new Reference(TimesheetRepositoryInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE))
                ->setArgument('$scopes', new Reference(TimeTrackScopeKeys::serviceId($this->timeTrackLegacyScopeProvider), ContainerInterface::NULL_ON_INVALID_REFERENCE));
            $container->setAlias(TaskTimePeriodLockInterface::class, TimeTrackTaskTimePeriodLock::class);
        }
        // Since 2.22.0: "Start timer" of the task menu, through TimeTrack's TimerService (absent: the entry is not offered).
        $container->register(TimeTrackTaskTimerStarter::class, TimeTrackTaskTimerStarter::class)
            ->setArgument('$timers', new Reference($this->timeTrackTimerService, ContainerInterface::NULL_ON_INVALID_REFERENCE));
        $container->setAlias(TaskTimerStarterInterface::class, TimeTrackTaskTimerStarter::class);
    }

    /** Since 2.2.0: whether a host set `api.hooks.idempotency_store` (then the bundle's table is not mapped). */
    private function apiStoreReplaced(ContainerBuilder $container): bool
    {
        // The last config that sets it wins, as in the merge (audit IA-L8).
        $store = null;
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            if (is_array($config['api'] ?? null) && is_array($config['api']['hooks'] ?? null) && array_key_exists('idempotency_store', $config['api']['hooks'])) {
                $store = $config['api']['hooks']['idempotency_store'];
            }
        }

        return is_string($store) && $store !== '';
    }

    private function syncEnabled(ContainerBuilder $container): bool
    {
        return $this->optionEnabled($container, 'sync');
    }

    /**
     * Whether any config file sets `<node>.enabled: true`, even if a later one sets it false. This keeps the 2.1 behaviour
     * for `sync` and `task_numbers`, so a layered config that ends at false never drops tables holding data. Deprecated:
     * 3.0 follows the merged value, as {@see self::apiEnabled()} already does.
     */
    private function optionEnabled(ContainerBuilder $container, string $node): bool
    {
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            if (is_array($config[$node] ?? null) && ($config[$node]['enabled'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /** Since 3.28.0 (ClickUp P0): whether `sync.diagnostics.enabled` ends up true (the last config that sets it wins). */
    private function syncDiagnosticsEnabled(ContainerBuilder $container): bool
    {
        $enabled = false;
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            $diagnostics = is_array($config['sync'] ?? null) ? ($config['sync']['diagnostics'] ?? null) : null;
            if (is_array($diagnostics) && array_key_exists('enabled', $diagnostics)) {
                $enabled = $diagnostics['enabled'] === true;
            }
        }

        return $enabled;
    }

    /** Since 3.31.0 (ClickUp P1): whether `sync.backlog.enabled` ends up true (the last config that sets it wins). */
    private function syncBacklogEnabled(ContainerBuilder $container): bool
    {
        $enabled = false;
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            $backlog = is_array($config['sync'] ?? null) ? ($config['sync']['backlog'] ?? null) : null;
            if (is_array($backlog) && array_key_exists('enabled', $backlog)) {
                $enabled = $backlog['enabled'] === true;
            }
        }

        return $enabled;
    }

    /**
     * Since 3.17.0: whether `task_questions.reminders.enabled` ends up true (the last config that sets it wins).
     */
    private function questionRemindersEnabled(ContainerBuilder $container): bool
    {
        $enabled = false;
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            $reminders = is_array($config['task_questions'] ?? null) ? ($config['task_questions']['reminders'] ?? null) : null;
            if (is_array($reminders) && array_key_exists('enabled', $reminders)) {
                $enabled = $reminders['enabled'] === true;
            }
        }

        return $enabled;
    }

    /**
     * Whether `api.enabled` ends up true, as the merged configuration will say: the last config that sets it wins, so
     * `enabled: true` in a base file and `false` in a `when@prod` override is off (audit IA-L8).
     */
    private function apiEnabled(ContainerBuilder $container): bool
    {
        $enabled = false;
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            if (is_array($config['api'] ?? null) && array_key_exists('enabled', $config['api'])) {
                $enabled = $config['api']['enabled'] === true;
            }
        }

        return $enabled;
    }

    /**
     * Since 2.15.0: whether `database.user_reference` ends up `id` (the last config that sets it wins).
     */
    private function userReferencesById(ContainerBuilder $container): bool
    {
        $mode = TaskBoardUsers::ENTITY;
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            if (is_array($config['database'] ?? null) && is_string($config['database']['user_reference'] ?? null)) {
                $mode = $config['database']['user_reference'];
            }
        }

        return $mode === TaskBoardUsers::ID;
    }

    /**
     * Since 2.15.0: whether `database.mapping_type` ends up `xml` (the last config that sets it wins).
     */
    private function xmlMapping(ContainerBuilder $container): bool
    {
        $type = 'attribute';
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            if (is_array($config['database'] ?? null) && is_string($config['database']['mapping_type'] ?? null)) {
                $type = $config['database']['mapping_type'];
            }
        }

        return $type === 'xml';
    }

    /**
     * Since 2.15.0: the Doctrine mapping of one group of TaskBoard entities from its XML files (Resources/config/doctrine-xml,
     * deliberately not Resources/config/doctrine, so DoctrineBundle's auto_mapping keeps the attributes by default).
     *
     * @return array{type: string, is_bundle: false, dir: string, prefix: string}
     */
    private function xmlMappingOf(string $group, string $prefix): array
    {
        return ['type' => 'xml', 'is_bundle' => false, 'dir' => __DIR__ . '/../Resources/config/doctrine-xml/' . $group, 'prefix' => $prefix];
    }

    public function getAlias(): string
    {
        return Configuration::ALIAS;
    }

    public function prepend(ContainerBuilder $container): void
    {
        $this->prependFormKitDefaults($container);
        $this->prependDialogDirectGet($container);
        if ($container->hasExtension('framework')) {
            $container->prependExtensionConfig('framework', [
                'assets' => [
                    'packages' => [
                        'nowo_task_board' => [
                            'base_path' => '/bundles/taskboard',
                        ],
                    ],
                ],
            ]);
        }

        if ($container->hasExtension('doctrine')) {
            // Since 2.15.0: `database.mapping_type: xml` maps the same tables from Resources/config/doctrine-xml.
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardBundle' => $this->xmlMapping($container)
                            ? $this->xmlMappingOf('core', 'Nowo\\TaskBoardBundle\\Entity')
                            : ['type' => 'attribute', 'is_bundle' => true],
                    ],
                ],
            ]);
        }

        // Since 1.23: the sync tables are mapped only with sync.enabled.
        if ($container->hasExtension('doctrine') && $this->syncEnabled($container)) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardSync' => $this->xmlMapping($container) ? $this->xmlMappingOf('sync', 'Nowo\\TaskBoardBundle\\Sync\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Sync/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Sync\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 3.28.0 (ClickUp P0): the diagnostic samples, only with sync.enabled and sync.diagnostics.enabled.
        if ($container->hasExtension('doctrine') && $this->syncEnabled($container) && $this->syncDiagnosticsEnabled($container)) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardSyncDiagnostics' => $this->xmlMapping($container) ? $this->xmlMappingOf('sync-diagnostics', 'Nowo\\TaskBoardBundle\\Sync\\Diagnostics\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Sync/Diagnostics/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Sync\\Diagnostics\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 3.31.0 (ClickUp P1): the sync backlog, only with sync.enabled and sync.backlog.enabled.
        if ($container->hasExtension('doctrine') && $this->syncEnabled($container) && $this->syncBacklogEnabled($container)) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardSyncBacklog' => $this->xmlMapping($container) ? $this->xmlMappingOf('sync-backlog', 'Nowo\\TaskBoardBundle\\Sync\\Backlog\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Sync/Backlog/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Sync\\Backlog\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 2.15.0 (database.user_reference: id): the column type of the user fields.
        if ($container->hasExtension('doctrine') && $this->userReferencesById($container)) {
            $container->prependExtensionConfig('doctrine', ['dbal' => ['types' => [TaskBoardUserRefType::NAME => TaskBoardUserRefType::class]]]);
        }

        // Since 2.26.0: the FULLTEXT function of the header search (used only on MySQL / MariaDB with search.fulltext).
        if ($container->hasExtension('doctrine')) {
            // Since 3.25.0: and the one on the comments' body (search_kit.comments with search.fulltext and search.comments).
            $container->prependExtensionConfig('doctrine', ['orm' => ['dql' => ['string_functions' => [TaskTextMatchFunction::NAME => TaskTextMatchFunction::class, TaskCommentTextMatchFunction::NAME => TaskCommentTextMatchFunction::class]]]]);
        }

        // Since 2.2.0 (spec 213, audit IA-L3): the JSON-as-text function of the API's tag filter, only with api.enabled.
        if ($container->hasExtension('doctrine') && $this->apiEnabled($container)) {
            $container->prependExtensionConfig('doctrine', ['orm' => ['dql' => ['string_functions' => [JsonTextFunction::NAME => JsonTextFunction::class]]]]);
        }

        // Since 2.2.0 (spec 213): the idempotency table, only with api.enabled and the bundle's own store.
        if ($container->hasExtension('doctrine') && $this->apiEnabled($container) && !$this->apiStoreReplaced($container)) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardApi' => $this->xmlMapping($container) ? $this->xmlMappingOf('api', 'Nowo\\TaskBoardBundle\\Api\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Api/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Api\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 2.3.0 (spec 215): the series and occurrence tables, only with recurrence.enabled.
        if ($container->hasExtension('doctrine') && $this->optionEnabled($container, 'recurrence')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardRecurrence' => $this->xmlMapping($container) ? $this->xmlMappingOf('recurrence', 'Nowo\\TaskBoardBundle\\Recurrence\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Recurrence/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Recurrence\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 3.15.0 (Beacon spec 274): the trash table, only with trash.enabled.
        if ($container->hasExtension('doctrine') && $this->optionEnabled($container, 'trash')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardTrash' => $this->xmlMapping($container) ? $this->xmlMappingOf('trash', 'Nowo\\TaskBoardBundle\\Trash\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Trash/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Trash\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 2.16.0 (Beacon spec 234, FR-061): the template table, only with task_templates.enabled.
        if ($container->hasExtension('doctrine') && $this->optionEnabled($container, 'task_templates')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardTemplate' => $this->xmlMapping($container) ? $this->xmlMappingOf('template', 'Nowo\\TaskBoardBundle\\Template\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Template/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Template\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 2.23.0 (Beacon spec 242): the question tables, only with task_questions.enabled.
        if ($container->hasExtension('doctrine') && $this->optionEnabled($container, 'task_questions')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardQuestion' => $this->xmlMapping($container) ? $this->xmlMappingOf('question', 'Nowo\\TaskBoardBundle\\Question\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Question/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Question\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 3.17.0 (Beacon spec 242 T004): the reminder markers, only with task_questions.enabled and its reminders.
        if ($container->hasExtension('doctrine') && $this->optionEnabled($container, 'task_questions') && $this->questionRemindersEnabled($container)) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardQuestionReminder' => $this->xmlMapping($container) ? $this->xmlMappingOf('question-reminder', 'Nowo\\TaskBoardBundle\\Question\\Reminder\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Question/Reminder/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Question\\Reminder\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        // Since 2.1.0 (spec 214): the counter and the ledger are mapped only with task_numbers.enabled.
        if ($container->hasExtension('doctrine') && $this->optionEnabled($container, 'task_numbers')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'TaskBoardNumber' => $this->xmlMapping($container) ? $this->xmlMappingOf('number', 'Nowo\\TaskBoardBundle\\Number\\Entity') : [
                            'type'      => 'attribute',
                            'is_bundle' => false,
                            'dir'       => __DIR__ . '/../Number/Entity',
                            'prefix'    => 'Nowo\\TaskBoardBundle\\Number\\Entity',
                        ],
                    ],
                ],
            ]);
        }

        $this->prependTiptapTaskProfile($container);
    }

    /**
     * TaskFormType renders the description with the Tiptap profile "task". When
     * nowo-tech/tiptap-editor-bundle is installed and the host did not define that profile, seed it
     * (simple variant, toolbar, 220px) so the task form works without extra configuration.
     * The host's default profile form_theme is reused so the editor matches the app's form layout.
     */
    private function prependTiptapTaskProfile(ContainerBuilder $container): void
    {
        if (!$container->hasExtension(self::TIPTAP_EXTENSION)) {
            return;
        }

        $hostConfigs = $container->getExtensionConfig(self::TIPTAP_EXTENSION);
        $formTheme   = null;
        foreach ($hostConfigs as $hostConfig) {
            $profiles = $hostConfig['profiles'] ?? $hostConfig['configs'] ?? null;
            if (is_array($profiles)) {
                if (array_key_exists(self::TIPTAP_TASK_PROFILE, $profiles)) {
                    return;
                }
                $defaultName = $hostConfig['default_profile'] ?? $hostConfig['default_config'] ?? 'default';
                $theme       = is_string($defaultName) && is_array($profiles[$defaultName] ?? null)
                    ? ($profiles[$defaultName]['form_theme'] ?? null)
                    : null;
            } else {
                $theme = $hostConfig['form_theme'] ?? null;
            }
            if (is_string($theme) && $theme !== '') {
                $formTheme = $theme;
            }
        }

        $taskProfile = [
            'variant'    => 'simple',
            'toolbar'    => true,
            'min_height' => '220px',
        ];
        if ($formTheme !== null) {
            $taskProfile['form_theme'] = $formTheme;
        }

        $profiles = [self::TIPTAP_TASK_PROFILE => $taskProfile];
        if ($hostConfigs === []) {
            // Without any host config the Tiptap bundle has no profile at all; keep its "default" valid.
            $profiles['default'] = [];
        }

        $container->prependExtensionConfig(self::TIPTAP_EXTENSION, ['profiles' => $profiles]);
    }

    /**
     * Since 3.17.0 (TB-MODAL-ONLY, Beacon D-20261202-14, `web_ui.dialog_direct_get`, default true): marks the bundle's form
     * dialog routes as UiKit remote dialog content (`nowo_ui_kit.remote_dialog.direct_get`), so a direct GET of one (the
     * address bar, a bookmark, a link from another site) answers a 302 to its page with the dialog open — the board for Edit
     * board, Delete board, Empty board and Import, the Custom fields page for Add / Edit field, the trash page for Delete
     * for good — after the controller's own access checks. Each route as configured (`routes.<key>.name`) and each tenant copy
     * (`<name_prefix><name>`, with `{tenantSlug}` carried to the page). The 2.73 list form only: no page_defaults, map or
     * resolver, so UiKit's build-time mapping check stays off and a route the host turned off makes no redirect (the
     * page route keeps its own answer). A host entry for one of these routes replaces the bundle's; `<route>: false`
     * unmarks it. Read from the raw configuration (the last value set wins), as the other prepends.
     */
    private function prependDialogDirectGet(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('nowo_ui_kit')) {
            return;
        }
        $enabled  = true;
        $fields   = true;
        $trash    = false;
        $page     = true;
        $tenancy  = false;
        $names    = [];
        $prefixes = [];
        foreach ($container->getExtensionConfig(Configuration::ALIAS) as $config) {
            $webUi = is_array($config['web_ui'] ?? null) ? $config['web_ui'] : [];
            if (array_key_exists('dialog_direct_get', $webUi)) {
                $enabled = $webUi['dialog_direct_get'] !== false;
            }
            $fields      = array_key_exists('custom_fields_page', $webUi) ? $webUi['custom_fields_page'] !== false : $fields;
            $trashConfig = is_array($config['trash'] ?? null) ? $config['trash'] : [];
            $trash       = array_key_exists('enabled', $trashConfig) ? $trashConfig['enabled'] === true : $trash;
            $page        = array_key_exists('page', $trashConfig) ? $trashConfig['page'] !== false : $page;
            foreach (is_array($config['routes'] ?? null) ? $config['routes'] : [] as $key => $route) {
                if (is_string($key) && is_array($route) && is_string($route['name'] ?? null) && $route['name'] !== '') {
                    $names[$key] = $route['name'];
                }
            }
            $tenancyConfig = is_array($config['tenancy'] ?? null) ? $config['tenancy'] : [];
            $tenancy       = array_key_exists('enabled', $tenancyConfig) ? $tenancyConfig['enabled'] === true : $tenancy;
            foreach (is_array($tenancyConfig['tenant_paths'] ?? null) ? $tenancyConfig['tenant_paths'] : [] as $tenantPath) {
                if (is_array($tenantPath) && is_string($tenantPath['name_prefix'] ?? null) && $tenantPath['name_prefix'] !== '') {
                    $prefixes[$tenantPath['name_prefix']] = true;
                }
            }
        }
        if (!$enabled) {
            return;
        }
        // dialog route key => [owning page key, dialog id, page parameters]
        $dialogs = [
            'board_settings' => ['board', TaskBoardSettingsController::SETTINGS_DIALOG, ['boardId']],
            'board_delete'   => ['board', TaskBoardSettingsController::DELETE_DIALOG, ['boardId']],
            'board_import'   => ['board', TaskBoardPages::IMPORT_DIALOG, ['boardId']],
        ];
        if ($fields) {
            $dialogs['board_field_new']  = ['board_fields', TaskBoardPages::FIELD_DIALOG, ['boardId']];
            $dialogs['board_field_edit'] = ['board_fields', TaskBoardPages::FIELD_DIALOG, ['boardId']];
        }
        if ($trash) {
            $dialogs['board_empty'] = ['board', TaskBoardSettingsController::DELETE_DIALOG, ['boardId']];
            if ($page) {
                $dialogs['board_trash_purge'] = ['board_trash', TaskBoardSettingsController::DELETE_DIALOG, []];
            }
        }
        $copies = ['' => []];
        if ($tenancy) {
            foreach (array_keys($prefixes) as $prefix) {
                $copies[(string) $prefix] = ['tenantSlug'];
            }
        }
        $routes = [];
        foreach ($dialogs as $key => [$pageKey, $dialog, $parameters]) {
            foreach ($copies as $prefix => $extra) {
                $routes[$prefix . ($names[$key] ?? 'nowo_task_board_' . $key)] = [
                    'page'            => $prefix . ($names[$pageKey] ?? 'nowo_task_board_' . $pageKey),
                    'dialog'          => $dialog,
                    'page_parameters' => [...$extra, ...$parameters],
                ];
            }
        }
        $container->prependExtensionConfig('nowo_ui_kit', ['remote_dialog' => ['direct_get' => ['routes' => $routes]]]);
    }

    /**
     * When FormKit is installed, register the task_board profile. Forms select it via #[FormKitConfig].
     */
    private function prependFormKitDefaults(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('nowo_form_kit')) {
            return;
        }

        $hostHasCssFramework = false;
        $hostHasProfile      = false;
        foreach ($container->getExtensionConfig('nowo_form_kit') as $cfg) {
            /** @var array<string, mixed> $cfg */
            if (array_key_exists('css_framework', $cfg)) {
                $hostHasCssFramework = true;
            }
            $profiles = $cfg['profiles'] ?? null;
            if (is_array($profiles) && array_key_exists('task_board', $profiles)) {
                $hostHasProfile = true;
            }
        }

        $seed = [];

        if (!$hostHasCssFramework) {
            $seed['css_framework'] = 'bootstrap';
        }

        if (!$hostHasProfile) {
            $seed['profiles'] = [
                'task_board' => [
                    'alias'              => 'task_board',
                    'translation_domain' => 'NowoTaskBoardBundle',
                    // Since 2.0.0: the import form printed its convention keys (task_import_form.file.help) as text.
                    'convention_requires_translation' => true,
                    'defaults'                        => [
                        'attr'     => ['class' => 'nowo-ui-input form-control'],
                        'row_attr' => ['class' => 'mb-2'],
                    ],
                    'field_types' => [
                        'checkbox' => [
                            'attr'     => ['class' => 'form-check-input'],
                            'row_attr' => ['class' => 'form-check mb-2'],
                        ],
                        'choice' => [
                            'attr' => ['class' => 'form-select'],
                        ],
                        'entity' => [
                            'attr' => ['class' => 'form-select'],
                        ],
                        'file' => [
                            'attr' => ['class' => 'nowo-ui-input form-control'],
                        ],
                        'textarea' => [
                            'attr' => ['class' => 'nowo-ui-input form-control'],
                        ],
                    ],
                ],
            ];
        }

        if ($seed !== []) {
            $container->prependExtensionConfig('nowo_form_kit', $seed);
        }
    }

    private function registerRepositories(ContainerBuilder $container, string $entityManagerName): void
    {
        $emRef = new Reference(sprintf('doctrine.orm.%s_entity_manager', $entityManagerName));

        $repos = [
            TaskBoardRepositoryInterface::class      => DoctrineOrmTaskBoardRepository::class,
            BoardColumnRepositoryInterface::class    => DoctrineOrmBoardColumnRepository::class,
            TaskRepositoryInterface::class           => DoctrineOrmTaskRepository::class,
            TaskLinkRepositoryInterface::class       => DoctrineOrmTaskLinkRepository::class,
            TaskDependencyRepositoryInterface::class => DoctrineOrmTaskDependencyRepository::class,
            TaskMemberRepositoryInterface::class     => DoctrineOrmTaskMemberRepository::class,
            TaskDocumentRepositoryInterface::class   => DoctrineOrmTaskDocumentRepository::class,
            TaskTimeEntryRepositoryInterface::class  => DoctrineOrmTaskTimeEntryRepository::class,
            TeamMemberRepositoryInterface::class     => DoctrineOrmTeamMemberRepository::class,
            ColumnSetRepositoryInterface::class      => DoctrineOrmColumnSetRepository::class,
            // Since 1.16.
            TaskCommentRepositoryInterface::class => DoctrineOrmTaskCommentRepository::class,
        ];

        $flushingRepos = [
            DoctrineOrmTaskBoardRepository::class,
            DoctrineOrmBoardColumnRepository::class,
            DoctrineOrmTaskRepository::class,
            DoctrineOrmColumnSetRepository::class,
            DoctrineOrmTaskCommentRepository::class,
        ];

        // Since 2.16.0 (spec 234): the reverse lookup of blocked_by.
        $container->setAlias(TaskDependentsLookupInterface::class, DoctrineOrmTaskDependencyRepository::class);
        // Since 3.34.1: the other tasks a page names, loaded together ({@see TaskRelationAccess}).
        $container->setDefinition(DoctrineOrmTaskReferenceLookup::class, (new Definition(DoctrineOrmTaskReferenceLookup::class))
            ->setArgument('$entityManager', $emRef)
            ->setArgument('$users', new Reference(TaskBoardUsers::class)));
        $container->setAlias(TaskReferenceLookupInterface::class, DoctrineOrmTaskReferenceLookup::class);
        foreach ($repos as $interface => $implementation) {
            $definition = (new Definition($implementation))
                ->setAutowired(false)
                ->setArgument('$entityManager', $emRef);

            if (in_array($implementation, $flushingRepos, true)) {
                $definition->setArgument('$managerRegistry', new Reference('doctrine', ContainerInterface::NULL_ON_INVALID_REFERENCE));
            }
            if (in_array($implementation, [DoctrineOrmTaskRepository::class, DoctrineOrmTaskCommentRepository::class, DoctrineOrmTeamMemberRepository::class], true)) {
                $definition->setArgument('$users', new Reference(TaskBoardUsers::class));
            }

            $container->setDefinition($implementation, $definition);
            $container->setAlias($interface, $implementation);
        }

        // Since 3.34.0 (TB-BOARD-ALL-TASKS): the board cards port (the task repository) and the subtask counters.
        $container->setAlias(BoardCardRepositoryInterface::class, DoctrineOrmTaskRepository::class);
        // Since 3.20.0 (Beacon 2026-12-15): the meta line of the board index, in a fixed number of queries.
        $container->setDefinition(BoardIndexSummaries::class, (new Definition(BoardIndexSummaries::class))
            ->setAutowired(false)
            ->setArgument('$entityManager', $emRef)
            ->setArgument('$users', new Reference(TaskBoardUsers::class))
            ->setArgument('$userClass', '%nowo_task_board.user_class%'));

        // Since 2.20.0 (Beacon spec 234, T004): the locked reads and the transaction of a parent change.
        $container->setDefinition(DoctrineOrmTaskTreeStore::class, (new Definition(DoctrineOrmTaskTreeStore::class))
            ->setAutowired(false)
            ->setArgument('$entityManager', $emRef)
            ->setArgument('$managerRegistry', new Reference('doctrine', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$events', new Reference(TaskEventDeferral::class)));
        $container->setAlias(TaskTreeStoreInterface::class, DoctrineOrmTaskTreeStore::class);

        // Since 2.21.0 (Beacon spec 239, FR-013): the fixed lock order of the multi-row writes (task moves, column changes).
        $container->setDefinition(DoctrineOrmOrderedRowLock::class, (new Definition(DoctrineOrmOrderedRowLock::class))
            ->setAutowired(false)
            ->setArgument('$entityManager', $emRef)
            ->setArgument('$managerRegistry', new Reference('doctrine', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setAlias(OrderedRowLockInterface::class, DoctrineOrmOrderedRowLock::class);
    }

    /**
     * Since 2.15.0 (REQ-ARCH-001 rule 2): `database.user_reference` and `user_directory`. The id mode needs the host's
     * directory (the bundle finds users by id through it); {@see TaskBoardUsers} answers both modes.
     *
     * @param array<string, mixed> $config
     */
    private function registerUserReferences(ContainerBuilder $container, array $config): void
    {
        $mode      = (string) $config['database']['user_reference'];
        $directory = $config['user_directory'];
        $container->setParameter('nowo_task_board.user_reference', $mode);
        if ($mode === TaskBoardUsers::ID && (!is_string($directory) || $directory === '')) {
            throw new LogicException('nowo_task_board.database.user_reference: id needs user_directory: the service id of a ' . TaskBoardUserDirectoryInterface::class . ' (finds a host user by id).');
        }
        if (is_string($directory) && $directory !== '') {
            $container->setAlias(TaskBoardUserDirectoryInterface::class, $directory);
        }
        $container->register(TaskBoardUsers::class, TaskBoardUsers::class)
            ->setArguments([$mode, is_string($directory) && $directory !== '' ? new Reference($directory) : null])
            ->addTag('kernel.reset', ['method' => 'reset']);
    }

    private function registerMetadataListener(ContainerBuilder $container, string $prefix, string $userClass, string $userReference = TaskBoardUsers::ENTITY): void
    {
        $container->setDefinition(TaskBoardMetadataListener::class, (new Definition(TaskBoardMetadataListener::class))
            ->setAutowired(false)
            ->setArgument('$tasksTableName', $prefix . '_tasks')
            ->setArgument('$boardsTableName', $prefix . '_boards')
            ->setArgument('$teamsTableName', $prefix . '_teams')
            ->setArgument('$teamMembersTableName', $prefix . '_team_members')
            ->setArgument('$userClass', $userClass)
            ->setArgument('$userReference', $userReference)
            // Since 2.15.1 (REQ-SEC-006 item 8): the server_version fallback warning.
            ->setArgument('$logger', new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']));
        // Since 2.16.0 (spec 234, FR-018): the task revision of the Task API's optimistic lock, on every manager.
        $container->setDefinition(TaskRevisionListener::class, (new Definition(TaskRevisionListener::class))
            ->setAutowired(false)
            ->addTag('doctrine.event_listener', ['event' => 'onFlush'])
            // Since 2.17.0 (audit PC-L4): the database adds the 1, inside the flush's transaction.
            ->addTag('doctrine.event_listener', ['event' => 'postUpdate'])
            ->addTag('doctrine.event_listener', ['event' => 'postPersist'])
            ->addTag('doctrine.event_listener', ['event' => 'postRemove']));
    }

    /**
     * Switches that decide what the container holds: an environment variable is a placeholder string here, so its value is
     * not known.
     *
     * @param array<string, mixed> $switches path below the root key => processed value
     */
    private static function assertLiteralBooleans(array $switches): void
    {
        foreach ($switches as $path => $value) {
            if (!is_bool($value)) {
                throw new InvalidConfigurationException(sprintf('"%s.%s" must be a literal true or false (or a %%parameter%% that holds one): it is read while the container is built, so an environment variable such as "%%env(bool:NAME)%%" cannot change it. To set it per environment, use when@<env> or config/packages/<env>/.', Configuration::ALIAS, $path));
            }
        }
    }

    /** @param array<string, mixed> $security */
    private function registerAccessChecker(ContainerBuilder $container, array $security): void
    {
        if ($security['allow_unauthenticated'] === true) {
            $accessCheckerId = 'nowo_task_board.access_checker.allow_all';
            $container->setDefinition($accessCheckerId, new Definition(AllowAllTaskBoardAccessChecker::class));
            $container->setAlias(TaskBoardAccessCheckerInterface::class, $accessCheckerId);

            return;
        }

        $accessCheckerId = $security['access_checker'] ?? null;
        if (!is_string($accessCheckerId) || $accessCheckerId === '') {
            $accessCheckerId = 'nowo_task_board.access_checker.default';
            $container->setDefinition($accessCheckerId, (new Definition(ConfigurableTaskBoardAccessChecker::class))
                ->setAutowired(true)
                ->setArgument('$accessRoles', $security['access_roles'])
                ->setArgument('$createRoles', $security['create_roles'])
                ->setArgument('$listRoles', $security['list_roles'])
                // Since 2.29.0: the roles of the user asked about (the token only for the signed-in user).
                ->setArgument('$tokenStorage', new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        }

        $container->setAlias(TaskBoardAccessCheckerInterface::class, $accessCheckerId);
    }

    /** @param array<string, mixed> $security */
    private function registerResourceAccessChecker(ContainerBuilder $container, array $security): void
    {
        $container->setDefinition(TaskBoardResourceAccessChecker::class, (new Definition(TaskBoardResourceAccessChecker::class))
            ->setArgument('$teamMemberRepository', new Reference(TeamMemberRepositoryInterface::class))
            ->setArgument('$teamMembershipResolver', new Reference(TaskBoardTeamMembershipResolverInterface::class))
            ->setArgument('$authorizationChecker', new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$eventDispatcher', new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->setArgument('$manageRoles', $security['manage_roles'])
            // Demo/dev mode (allow_unauthenticated) keeps the historical "every board visible" behaviour.
            ->setArgument('$scopingEnabled', $security['resource_scoping'] && $security['allow_unauthenticated'] !== true)
            // Since 2.23.0 (Beacon spec 242): the default of who may ask a question.
            ->setArgument('$readersCanComment', '%nowo_task_board.comments.readers_can_comment%')
            // Since 2.29.0: manage roles of the user asked about (the token only for the signed-in user).
            ->setArgument('$tokenStorage', new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon 2026-12-29): `board.views` and `security.access_batch` — the List, Gantt and
     * task page ports (aggregate time, Gantt links, the task page's family), the remote pickers' search, the request's
     * board verdicts and the access hook of many tasks. `query: legacy` keeps the 3.34 queries and pickers.
     *
     * @param array<string, mixed> $config
     */
    private function registerViews(ContainerBuilder $container, array $config, string $emName): void
    {
        /** @var array{query: string, pickers: string, list: array{progressive: bool, first_batch: int, batch_size: int}} $views */
        $views = $config['board']['views'];
        $em    = new Reference(sprintf('doctrine.orm.%s_entity_manager', $emName));
        $container->setParameter('nowo_task_board.board.views.query', $views['query']);
        $container->setParameter('nowo_task_board.board.views.list', $views['list']);
        // `auto` is resolved by BoardCardTemplateOverridesPass (remote unless the dialogs' templates are overridden). With the
        // host's own TaskRepositoryInterface TaskViewPortsPass takes back the ports that repository does not implement.
        $container->setParameter('nowo_task_board.board.views.pickers_resolved', $views['query'] === 'auto' ? $views['pickers'] : 'choices');
        $container->setDefinition(DoctrineTaskTimeTotals::class, (new Definition(DoctrineTaskTimeTotals::class))->setAutowired(false)->setArgument('$entityManager', $em));
        $container->setAlias(TaskTimeTotalsInterface::class, DoctrineTaskTimeTotals::class);
        $container->setDefinition(DoctrineTaskPageTree::class, (new Definition(DoctrineTaskPageTree::class))
            ->setAutowired(false)
            ->setArgument('$entityManager', $em)
            ->setArgument('$users', new Reference(TaskBoardUsers::class)));
        $container->setAlias(TaskPageTreeInterface::class, DoctrineTaskPageTree::class);
        $container->setDefinition(DoctrineTaskChoiceSearch::class, (new Definition(DoctrineTaskChoiceSearch::class))->setAutowired(false)->setArgument('$entityManager', $em));
        $container->setAlias(TaskChoiceSearchInterface::class, DoctrineTaskChoiceSearch::class);
        $container->setAlias(TaskDependencyLinksInterface::class, DoctrineOrmTaskDependencyRepository::class);
        // The default mention candidates read the members of the board's tasks in one query (the task page no longer
        // loads every task of the board).
        if ($container->hasDefinition(DefaultTaskMentionCandidatesResolver::class)) {
            $container->getDefinition(DefaultTaskMentionCandidatesResolver::class)
                ->setArgument('$entityManager', $em)
                ->setArgument('$users', new Reference(TaskBoardUsers::class));
        }

        // The request's BOARD_ACCESS_CHECK verdicts (request attributes; dropped on a flush and a new token,
        // not used while a transaction is open: AccessVerdictConnectionsPass gives the connections).
        $container->setDefinition(TaskBoardAccessVerdicts::class, (new Definition(TaskBoardAccessVerdicts::class))
            ->setAutowired(false)
            ->setArgument('$requestStack', new Reference('request_stack'))
            ->setArgument('$tokenStorage', new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)));
        $container->setDefinition(TaskBoardAccessVerdictsFlushListener::class, (new Definition(TaskBoardAccessVerdictsFlushListener::class))
            ->setAutowired(false)
            ->setArgument('$verdicts', new Reference(TaskBoardAccessVerdicts::class))
            ->addTag('doctrine.event_listener', ['event' => 'postFlush', 'method' => 'postFlush']));
        $container->getDefinition(TaskBoardResourceAccessChecker::class)->setArgument('$verdicts', new Reference(TaskBoardAccessVerdicts::class));

        $batch = $config['security']['access_batch'] ?? null;
        $container->setDefinition(TaskAccessDeciders::class, (new Definition(TaskAccessDeciders::class))
            ->setAutowired(false)
            ->setArgument('$access', new Reference(TaskBoardResourceAccessChecker::class))
            ->setArgument('$batch', is_string($batch) && $batch !== '' ? new Reference($batch) : null));
        $container->getDefinition(TaskMenuBuilder::class)->setArgument('$deciders', new Reference(TaskAccessDeciders::class));

        $auto = $views['query'] === 'auto';
        $container->getDefinition(TaskGanttBuilder::class)
            ->setArgument('$links', $auto ? new Reference(TaskDependencyLinksInterface::class) : null)
            ->setArgument('$timeTotals', $auto ? new Reference(TaskTimeTotalsInterface::class) : null);
        $container->getDefinition(TaskBoardManageController::class)
            ->setArgument('$viewsQuery', $views['query'])
            ->setArgument('$pickers', '%nowo_task_board.board.views.pickers_resolved%')
            ->setArgument('$pageTree', $auto ? new Reference(TaskPageTreeInterface::class) : null)
            ->setArgument('$timeTotals', $auto ? new Reference(TaskTimeTotalsInterface::class) : null)
            ->setArgument('$accessDeciders', new Reference(TaskAccessDeciders::class))
            ->setArgument('$choiceSearch', $auto ? new Reference(TaskChoiceSearchInterface::class) : null);
    }

    /**
     * Prefer kernel.bundles: ContainerBuilder::hasExtension() can be false while SecurityBundle
     * is already registered (e.g. during early Flex cache:clear boots).
     */
    private function isSecurityBundleAvailable(ContainerBuilder $container): bool
    {
        if ($container->hasExtension('security')) {
            return true;
        }

        if (!$container->hasParameter('kernel.bundles')) {
            return false;
        }

        /** @var array<string, class-string> $bundles */
        $bundles = $container->getParameter('kernel.bundles');

        return isset($bundles['SecurityBundle']);
    }

    /**
     * Aliases the tenant resolver: `tenancy.resolver`, else the slug-is-the-tenant default.
     */
    private function registerTenantResolver(ContainerBuilder $container, mixed $resolverId): void
    {
        if (is_string($resolverId) && $resolverId !== '') {
            $container->setAlias(TaskBoardTenantResolverInterface::class, $resolverId);

            return;
        }

        $container->setDefinition('nowo_task_board.tenant_resolver.slug', new Definition(SlugTaskBoardTenantResolver::class));
        $container->setAlias(TaskBoardTenantResolverInterface::class, 'nowo_task_board.tenant_resolver.slug');
    }

    private function registerTeamResolver(ContainerBuilder $container, mixed $resolverId): void
    {
        if (is_string($resolverId) && $resolverId !== '') {
            $container->setAlias(TaskBoardTeamMembershipResolverInterface::class, $resolverId);

            return;
        }

        $container->setDefinition('nowo_task_board.team_resolver.null', new Definition(NullTaskBoardTeamMembershipResolver::class));
        $container->setAlias(TaskBoardTeamMembershipResolverInterface::class, 'nowo_task_board.team_resolver.null');
    }
}
