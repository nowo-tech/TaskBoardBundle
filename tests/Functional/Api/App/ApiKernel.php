<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api\App;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Configuration as DoctrineConfiguration;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Nowo\FormKitBundle\NowoFormKitBundle;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\ClientApi\Security\TaskClientApiListener;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Service\TaskTimeBillableDefaultProviderInterface;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch\ListedTasksBatch;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use Nowo\TaskBoardBundle\Tests\Functional\App\PathWriteProvenance;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingAttachmentStorage;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingLogger;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingQuotaListener;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedMemberBadges;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedQuestionRecipients;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeBillable;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeHostStore;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestSyncLimitChecker;
use Nowo\TaskBoardBundle\Tests\Support\PrivateEntityManagerReplay;
use Nowo\TaskBoardBundle\Tests\Support\TwinPorts\TwinPortAdapters;
use Nowo\TransactionDoctrine\Symfony\NowoTransactionDoctrineBundle;
use Nowo\UiKitBundle\NowoUiKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

use function getenv;
use function md5;
use function serialize;
use function sys_get_temp_dir;

use const PHP_VERSION_ID;

/**
 * Host kernel of the API tests: the bundle with `api.enabled` and a stateless firewall on the API's prefix. `$withFirewall`
 * false: the host forgot it, and the API must fail closed.
 */
final class ApiKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $api `nowo_task_board.api`, merged over a complete set of hooks
     * @param array<string, mixed> $taskBoard the rest of `nowo_task_board`
     */
    public function __construct(private readonly array $api = [], private readonly array $taskBoard = [], private readonly bool $withFirewall = true)
    {
        // Since 3.4.0: TASK_BOARD_TEST_DEBUG=0 builds the kernel as production does (no query logging or profiling), as
        // FunctionalKernel: a worker test then measures the bundle's memory, not the debug collectors'.
        parent::__construct('test', getenv('TASK_BOARD_TEST_DEBUG') !== '0');
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new SecurityBundle();
        yield new NowoUiKitBundle();
        yield new NowoFormKitBundle();
        yield new TaskBoardBundle();
        // Since 2.22.0 (Beacon spec 241 T020): the API's write routes as transaction-doctrine write units.
        if (($this->taskBoard['__write_units'] ?? false) === true) {
            yield new NowoTransactionDoctrineBundle();
        }
    }

    public function getProjectDir(): string
    {
        return __DIR__ . '/../../App';
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/nowo-task-board-api/' . md5(serialize([$this->api, $this->taskBoard, $this->withFirewall, FunctionalKernel::databaseUrl(), TwinPortAdapters::enabled(), getenv('TASK_BOARD_TEST_XML_MAPPING') === '1', $this->debug])) . '/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/nowo-task-board-api/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret'               => 'functional-test',
            'test'                 => true,
            'http_method_override' => false,
            'csrf_protection'      => true,
            'form'                 => ['csrf_protection' => true],
            'session'              => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'property_info'        => ['with_constructor_extractor' => true],
            'router'               => ['utf8' => true],
            'assets'               => true,
            'default_locale'       => 'en',
        ]);
        $services = $container->services();
        $services->set('logger', RecordingLogger::class)->public();
        $services->set('app.api_host', ApiTestHost::class)->autowire()->public();
        $services->set('app.api_firewall', ApiFirewallAuthenticator::class);
        $services->set('app.tenant_resolver', ScriptedTenantResolver::class);
        $services->set('app.plain_checker', PlainCreateChecker::class);
        // Since 3.35.0: the host's access hook of many tasks (used when a test sets security.access_batch).
        $services->set(ListedTasksBatch::class);
        // Since 2.12.0: the host's billable default and period lock of manual entries (none until a test sets them).
        $container->services()->set('app.time_billable', ScriptedTimeBillable::class);
        $container->services()->alias(TaskTimeBillableDefaultProviderInterface::class, 'app.time_billable');
        $container->services()->alias(TaskTimePeriodLockInterface::class, 'app.time_billable');
        // Since 3.13.0 (TB-1): the host's time store (used when a test sets time_entries.host_store).
        $container->services()->set('app.time_host_store', ScriptedTimeHostStore::class);
        // The host's plan limits and its audit of API writes.
        $services->set('app.quota_listener', RecordingQuotaListener::class)->public()
            ->tag('kernel.event_listener', ['event' => TaskBoardEvents::QUOTA_CHECK]);
        $services->set('app.api_audit', ApiAuditRecorder::class)->public()
            ->tag('kernel.event_listener', ['event' => TaskBoardEvents::API_WRITE])
            ->tag('kernel.event_listener', ['event' => TaskBoardEvents::API_BULK_WRITE, 'method' => 'onBulk']);
        // Since 2.18.0 (Beacon spec 234): member badges and write provenance (used when a test sets member_badge_provider /
        // write_provenance_provider).
        $container->services()->set('app.member_badges', ScriptedMemberBadges::class)->public();
        $container->services()->set('app.write_provenance', PathWriteProvenance::class)->autowire()->public();
        // Since 3.11.1: a host question resolver with external contacts (client API recipients).
        $container->services()->set('app.question_recipients', ScriptedQuestionRecipients::class)->autowire()->public();
        // Since 2.16.0 (spec 234): a column transition policy that records what it is asked.
        $services->set('app.transition_policy', RecordingTransitionPolicy::class)->public();
        // Since 3.27.0 (Beacon minor B): the required fields of a transition (used when a test sets column_transition_requirements).
        $services->set('app.transition_requirements', ScriptedTransitionRequirements::class)->public();
        $container->extension('doctrine', [
            'dbal' => ['url' => FunctionalKernel::databaseUrl()],
            'orm'  => [
                'auto_mapping' => true,
                'mappings'     => ['FunctionalApp' => [
                    'type'      => 'attribute',
                    'is_bundle' => false,
                    'dir'       => __DIR__ . '/../../App/Entity',
                    'prefix'    => 'Nowo\\TaskBoardBundle\\Tests\\Functional\\App\\Entity',
                ]],
            ] + $this->nativeLazyObjects(),
        ]);
        // Since 3.4.0: the client API's own stateless firewall, before the Task API's (the first pattern that matches wins).
        $client = isset($this->taskBoard['client_api']) && $this->withFirewall
            ? ['task_board_client' => ['pattern' => '^/api/task-board/v1/', 'stateless' => true, 'provider' => 'app', 'custom_authenticators' => ['nowo_task_board.client_api.authenticator'], 'entry_point' => 'nowo_task_board.client_api.authenticator']]
            : [];
        $container->extension('security', [
            'providers' => ['app' => ['entity' => ['class' => AppUser::class, 'property' => 'email']]],
            'firewalls' => $client + ($this->withFirewall ? ['task_api' => ['pattern' => '^/api/', 'stateless' => true, 'provider' => 'app', 'custom_authenticators' => ['app.api_firewall']]] : [])
                + ['main' => ['lazy' => true, 'provider' => 'app']],
        ]);
        if (isset($this->taskBoard['client_api'])) {
            $services->set('app.client_host', ClientApiTestHost::class)->autowire()->public();
        }
        $container->extension('twig', ['strict_variables' => true]);
        // Like Beacon: no resource scoping, the host's listeners decide (one configuration, so one container, for most tests).
        if (($this->taskBoard['__write_units'] ?? false) === true) {
            $container->extension('nowo_transaction_doctrine', [
                'max_attempts'      => 3,
                'backoff'           => ['floor_ms' => 0, 'base_ms' => 0, 'cap_ms' => 0],
                'controller_routes' => ['nowo_task_board_api_task_create', 'nowo_task_board_api_task_update', 'nowo_task_board_api_comment_create', 'nowo_task_board_api_attachment_create', 'nowo_task_board_api_question_ask', 'nowo_task_board_api_question_answer'],
            ]);
        }
        $taskBoardConfig = ['user_class' => AppUser::class, 'security' => ($this->taskBoard['security'] ?? []) + ['resource_scoping' => false], 'api' => $this->api + ['enabled' => true, 'host_decides_access' => true, 'hooks' => [
            'authenticator' => 'app.api_host',
            'rate_limiter'  => 'app.api_host',
            'plan_gate'     => 'app.api_host',
            'workspace'     => 'app.api_host',
            'users'         => 'app.api_host',
            'time_entries'  => 'app.api_host',
            'attachments'   => 'app.api_host',
            'members'       => 'app.api_host',
        ]]] + array_diff_key($this->taskBoard, ['security' => true, '__write_units' => true]);
        $taskBoardConfig = PrivateEntityManagerReplay::configure($taskBoardConfig);
        PrivateEntityManagerReplay::alias($container);
        // Since 2.15.0: TASK_BOARD_TEST_PORTS=twin runs the suite through the framework-free twins of the host ports.
        $container->extension('nowo_task_board', TwinPortAdapters::enabled() ? TwinPortAdapters::rewrite($taskBoardConfig) : $taskBoardConfig);
        if (($this->taskBoard['sync']['enabled'] ?? false) === true) {
            // The host side of a provider sync, for the imported custom fields.
            $services->set('app.sync_credentials', TestCredentialResolver::class)->public();
            $services->set('app.sync_storage', RecordingAttachmentStorage::class)->public();
            $services->set('app.sync_limits', TestSyncLimitChecker::class)->public();
        }
        if (TwinPortAdapters::enabled()) {
            TwinPortAdapters::register($container);
        }
    }

    /**
     * @return array<string, bool>
     */
    private function nativeLazyObjects(): array
    {
        if (PHP_VERSION_ID < 80400) {
            return [];
        }

        $root = (new DoctrineConfiguration(false))->getConfigTreeBuilder()->buildTree();
        $orm  = $root instanceof ArrayNode ? ($root->getChildren()['orm'] ?? null) : null;
        $node = $orm instanceof ArrayNode ? ($orm->getChildren()['enable_native_lazy_objects'] ?? null) : null;

        return $node instanceof BaseNode && !$node->isDeprecated() ? ['enable_native_lazy_objects' => true] : [];
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'nowo_task_board');
        // Since 3.9.0 (ClientApiHostRoutesTest): host routes under the client API's prefix that declare the scope they need.
        $routes->add('app_host_client_probe', '/api/task-board/v1/host/probe')
            ->controller(HostClientRouteController::class)
            ->defaults([TaskClientApiListener::ROUTE_SCOPE => TaskClientPrincipal::SCOPE_WRITE, '_format' => 'json'])
            ->methods(['GET']);
        $routes->add('app_host_notification_preview', '/api/task-board/v1/notifications/preview/{id}')
            ->controller(HostClientRouteController::class)
            ->defaults([TaskClientApiListener::ROUTE_SCOPE => TaskClientPrincipal::SCOPE_READ, TaskClientApiListener::ROUTE_BUDGET => ['preview', 'unknown-kind'], '_format' => 'json'])
            ->methods(['GET']);
        // Since 3.10.0: a keep-alive spends only its own budget.
        $routes->add('app_host_client_heartbeat', '/api/task-board/v1/host/heartbeat')
            ->controller(HostClientRouteController::class)
            ->defaults([TaskClientApiListener::ROUTE_SCOPE => TaskClientPrincipal::SCOPE_READ, TaskClientApiListener::ROUTE_BUDGET => ['heartbeat'], '_format' => 'json'])
            ->methods(['POST']);
    }
}
