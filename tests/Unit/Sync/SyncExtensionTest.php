<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\DependencyInjection\DoctrineExtension;
use LogicException;
use Nowo\OutboundUrlGuardBundle\Guard\OutboundUrlGuard;
use Nowo\TaskBoardBundle\DependencyInjection\TaskBoardExtension;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\SyncActorResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskAttachmentStorageInterface;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Nowo\TaskBoardBundle\Sync\File\OutboundUrlGuardAdapter;
use Nowo\TaskBoardBundle\Sync\File\UrlGuardInterface;
use Nowo\TaskBoardBundle\Sync\Hook\ConnectionCreatorActorResolver;
use Nowo\TaskBoardBundle\Sync\Hook\InlineSyncRunner;
use Nowo\TaskBoardBundle\Sync\Hook\NullTaskAttachmentStorage;
use Nowo\TaskBoardBundle\Sync\Hook\SyncActorProviderInterface;
use Nowo\TaskBoardBundle\Sync\Hook\SyncRunnerInterface;
use Nowo\TaskBoardBundle\Sync\OAuth\ClickUpOAuthClient;
use Nowo\TaskBoardBundle\Sync\OAuth\JiraOAuthClient;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\ClickUpTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraIssueMapper;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloCardMapper;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloTaskProvider;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Routing\RouteCollection;

/**
 * Since 1.23: `sync.*` is opt-in — nothing without it; with it, the services, aliases, routes and mapping, and a
 * clear error without a credential resolver.
 */
final class SyncExtensionTest extends TestCase
{
    public function testSyncIsOffByDefault(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->getParameter('nowo_task_board.sync.enabled'));
        self::assertTrue($container->getParameter('nowo_task_board.sync.badge.connect_link'), 'since 1.25.2: the Connect link is shown by default');
        self::assertFalse($container->hasDefinition(ClickUpTaskProvider::class));
        self::assertFalse($container->hasAlias(ProviderCredentialResolverInterface::class));
        self::assertArrayNotHasKey('$connectionBadges', $container->getDefinition(TaskBoardTwigExtension::class)->getArguments());
        $routes = $this->routes([]);
        self::assertNull($routes->get('nowo_task_board_board_connection'));
        self::assertNotNull($routes->get('nowo_task_board_task_restore'), 'restoring an archived task is always available');
    }

    /** Since 1.25.2: sync.badge.connect_link reaches the Twig globals (the badge partial reads it). */
    public function testTheConnectLinkSwitchReachesTheTwigExtension(): void
    {
        $container = $this->load(['badge' => ['connect_link' => false]]);

        self::assertFalse($container->getParameter('nowo_task_board.sync.badge.connect_link'));
        self::assertSame('%nowo_task_board.sync.badge.connect_link%', $container->getDefinition(TaskBoardTwigExtension::class)->getArgument('$syncBadgeConnectLink'));
        self::assertSame('badge', $container->getParameter('nowo_task_board.sync.badge.style'), 'since 2.5.0: the badge stays the default');
        self::assertSame('%nowo_task_board.sync.badge.style%', $container->getDefinition(TaskBoardTwigExtension::class)->getArgument('$syncBadgeStyle'));
    }

    /**
     * Since 1.24: sync.actor_checker gives the default actor resolver the host's user checker; a host actor_resolver
     * still replaces the default.
     */
    public function testTheActorCheckerIsWiredAndAHostActorResolverStillWins(): void
    {
        $container = $this->load(['enabled' => true, 'credential_resolver' => 'app.credentials', 'actor_checker' => 'security.user_checker.main']);
        $checker   = $container->getDefinition(ConnectionCreatorActorResolver::class)->getArgument('$userChecker');
        self::assertInstanceOf(Reference::class, $checker);
        self::assertSame('security.user_checker.main', (string) $checker);

        $container = $this->load(['enabled' => true, 'credential_resolver' => 'app.credentials', 'actor_resolver' => 'app.active_actor']);
        self::assertSame('app.active_actor', (string) $container->getAlias(SyncActorResolverInterface::class));
        self::assertSame(ConnectionCreatorActorResolver::class, (string) $container->getAlias(SyncActorProviderInterface::class), 'the twin alias is always the bundle default');
    }

    public function testEnablingSyncNeedsACredentialResolver(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('sync.credential_resolver');
        $this->load(['enabled' => true]);
    }

    public function testEnabledSyncWiresTheHooksTheProviderAndTheRoutes(): void
    {
        $container = $this->load(['enabled' => true, 'credential_resolver' => 'app.credentials', 'runner' => 'app.runner', 'http' => ['client' => 'app.proxy_client'], 'attachments' => ['enabled' => false]]);

        self::assertSame('app.credentials', (string) $container->getAlias(ProviderCredentialResolverInterface::class));
        self::assertSame('app.runner', (string) $container->getAlias(SyncRunnerInterface::class));
        self::assertSame(ConnectionCreatorActorResolver::class, (string) $container->getAlias(SyncActorResolverInterface::class));
        // Since 2.15.1 (Beacon request): the default resolver under its framework-free twin, public for hosts.
        self::assertSame(ConnectionCreatorActorResolver::class, (string) $container->getAlias(SyncActorProviderInterface::class));
        self::assertTrue($container->getAlias(SyncActorProviderInterface::class)->isPublic());
        // Since 1.24: no sync.actor_checker, no user checker (only isEnabled()).
        self::assertNull($container->getDefinition(ConnectionCreatorActorResolver::class)->getArgument('$userChecker'));
        self::assertSame(NullTaskAttachmentStorage::class, (string) $container->getAlias(TaskAttachmentStorageInterface::class));
        self::assertSame('app.proxy_client', (string) $container->getAlias('nowo_task_board.sync.api_client'));
        self::assertFalse($container->getParameter('nowo_task_board.sync.storage_enabled'));
        self::assertTrue($container->hasDefinition(ClickUpTaskProvider::class));
        self::assertTrue($container->getDefinition(ClickUpTaskProvider::class)->hasTag('nowo_task_board.task_provider'));
        // Since 3.1.0 (CU-1): the stateless OAuth helper, on the bundle's own client; loopback redirects follow kernel.debug.
        $oauth = $container->getDefinition(ClickUpOAuthClient::class);
        self::assertSame('nowo_task_board.sync.api_client', (string) $oauth->getArgument('$client'));
        self::assertSame('%kernel.debug%', $oauth->getArgument('$allowLoopbackRedirect'));
        // The bundle's own client: never the profiler-traced framework `http_client`.
        $base = $container->getDefinition('nowo_task_board.sync.base_http_client');
        self::assertSame([HttpClient::class, 'create'], $base->getFactory());
        $badges = $container->getDefinition(TaskBoardTwigExtension::class)->getArgument('$connectionBadges');
        self::assertInstanceOf(Reference::class, $badges);
        self::assertTrue($container->getDefinition(TaskBoardRouteLoader::class)->getArgument('$syncEnabled'));
        if (class_exists(OutboundUrlGuard::class)) {
            self::assertSame(OutboundUrlGuardAdapter::class, (string) $container->getAlias(UrlGuardInterface::class));
        }

        $defaults = $this->load(['enabled' => true, 'credential_resolver' => 'app.credentials', 'attachment_storage' => 'app.storage', 'providers' => ['clickup' => ['enabled' => false]]]);
        self::assertSame(InlineSyncRunner::class, (string) $defaults->getAlias(SyncRunnerInterface::class));
        self::assertSame('app.storage', (string) $defaults->getAlias(TaskAttachmentStorageInterface::class));
        self::assertSame('nowo_task_board.sync.http_client', (string) $defaults->getAlias('nowo_task_board.sync.api_client'));
        self::assertTrue($defaults->getParameter('nowo_task_board.sync.storage_enabled'));
        self::assertFalse($defaults->hasDefinition(ClickUpTaskProvider::class));
        self::assertFalse($defaults->hasDefinition(ClickUpOAuthClient::class));
        self::assertFalse($container->hasDefinition(JiraTaskProvider::class), 'since 3.12.0: Jira is opt-in');
        self::assertFalse($container->hasDefinition(TrelloTaskProvider::class), 'since 3.19.0: Trello is opt-in');
        self::assertFalse($container->hasDefinition(JiraOAuthClient::class), 'since 3.18.0: with the Jira provider only');
    }

    /** Since 3.19.0: `sync.providers.trello.enabled` registers the Trello adapter with its hosts and the sync limits. */
    public function testTrelloIsRegisteredOnRequest(): void
    {
        $container = $this->load(['enabled' => true, 'credential_resolver' => 'app.credentials', 'max_comments_per_task' => 40, 'max_description_length' => 5000, 'import_archived' => false, 'providers' => ['trello' => ['enabled' => true, 'attachment_hosts' => ['trello.com', 'files.example.com']]]]);
        $trello    = $container->getDefinition(TrelloTaskProvider::class);
        self::assertTrue($trello->hasTag('nowo_task_board.task_provider'));
        self::assertTrue($trello->isAutowired());
        self::assertSame(['trello.com', 'files.example.com'], $trello->getArgument('$attachmentHosts'));
        self::assertSame([40, false], [$trello->getArgument('$maxComments'), $trello->getArgument('$includeArchived')]);
        $mapper = $trello->getArgument('$mapper');
        self::assertInstanceOf(Definition::class, $mapper);
        self::assertSame([TrelloCardMapper::class, ['$maxDescriptionLength' => 5000]], [$mapper->getClass(), $mapper->getArguments()]);
        self::assertFalse($container->hasDefinition(JiraTaskProvider::class), 'Jira stays off');
    }

    /** Since 3.12.0: `sync.providers.jira.enabled` registers the Jira Cloud adapter with its hosts and the sync limits. */
    public function testJiraIsRegisteredOnRequest(): void
    {
        $container = $this->load(['enabled' => true, 'credential_resolver' => 'app.credentials', 'max_comments_per_task' => 40, 'max_description_length' => 5000, 'providers' => ['jira' => ['enabled' => true, 'attachment_hosts' => ['*.atlassian.net', 'media.example.com']]]]);
        $jira      = $container->getDefinition(JiraTaskProvider::class);
        self::assertTrue($jira->hasTag('nowo_task_board.task_provider'));
        self::assertTrue($jira->isAutowired());
        // Since 3.18.0 (TB-JIRA-OAUTH): the stateless Jira OAuth helper, on the bundle's own client like ClickUp's.
        $oauth = $container->getDefinition(JiraOAuthClient::class);
        self::assertTrue($oauth->isAutowired());
        self::assertSame('nowo_task_board.sync.api_client', (string) $oauth->getArgument('$client'));
        self::assertSame('%kernel.debug%', $oauth->getArgument('$allowLoopbackRedirect'));
        self::assertSame(['*.atlassian.net', 'media.example.com'], $jira->getArgument('$attachmentHosts'));
        self::assertSame(40, $jira->getArgument('$maxComments'));
        $mapper = $jira->getArgument('$mapper');
        self::assertInstanceOf(Definition::class, $mapper);
        self::assertSame([JiraIssueMapper::class, ['$maxDescriptionLength' => 5000]], [$mapper->getClass(), $mapper->getArguments()]);
        self::assertTrue($container->hasDefinition(ClickUpTaskProvider::class), 'ClickUp stays on');

        $routes = $this->routes(['enabled' => true]);
        foreach (['board_connection', 'board_connection_containers', 'board_connection_link', 'board_connection_refresh', 'board_connection_progress', 'board_connection_cancel', 'board_connection_unlink'] as $key) {
            self::assertNotNull($routes->get('nowo_task_board_' . $key), $key);
        }
        self::assertSame(['GET'], $routes->get('nowo_task_board_board_connection_progress')?->getMethods());
        self::assertSame(['POST'], $routes->get('nowo_task_board_board_connection_containers')?->getMethods());
    }

    public function testTheSyncMappingIsPrependedOnlyWhenEnabled(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new DoctrineExtension());
        $container->registerExtension(new TaskBoardExtension());
        $container->loadFromExtension('nowo_task_board', ['sync' => ['enabled' => true]]);
        (new TaskBoardExtension())->prepend($container);
        $mappings = array_merge(...array_map(static fn (array $c): array => $c['orm']['mappings'] ?? [], $container->getExtensionConfig('doctrine')));
        self::assertArrayHasKey('TaskBoardSync', $mappings);

        $off = new ContainerBuilder();
        $off->registerExtension(new DoctrineExtension());
        $off->registerExtension(new TaskBoardExtension());
        $off->loadFromExtension('nowo_task_board', ['sync' => ['enabled' => false]]);
        (new TaskBoardExtension())->prepend($off);
        $mappings = array_merge(...array_map(static fn (array $c): array => $c['orm']['mappings'] ?? [], $off->getExtensionConfig('doctrine')));
        self::assertArrayNotHasKey('TaskBoardSync', $mappings);
    }

    /**
     * @param array<string, mixed> $sync
     */
    private function load(array $sync): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.bundles', ['SecurityBundle' => SecurityBundle::class]);
        (new TaskBoardExtension())->load([['user_class' => User::class, 'sync' => $sync]], $container);

        return $container;
    }

    /**
     * @param array<string, mixed> $sync
     */
    private function routes(array $sync): RouteCollection
    {
        $container = $this->load($sync === [] ? [] : $sync + ['credential_resolver' => 'app.credentials']);
        /** @var array<string, array{path: string, name: string}> $routes */
        $routes = $container->getParameter('nowo_task_board.routes');

        return (new TaskBoardRouteLoader($routes, '', [], ($sync['enabled'] ?? false) === true))->load('.', 'nowo_task_board');
    }
}
