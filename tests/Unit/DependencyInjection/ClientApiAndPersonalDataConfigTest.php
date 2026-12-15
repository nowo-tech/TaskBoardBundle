<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\DependencyInjection;

use App\Entity\User;
use LogicException;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiBoardOperations;
use Nowo\TaskBoardBundle\Bridge\UserKit\TaskBoardUserKitExportProvider;
use Nowo\TaskBoardBundle\ClientApi\Controller\TaskClientApiController;
use Nowo\TaskBoardBundle\ClientApi\Security\TaskClientApiListener;
use Nowo\TaskBoardBundle\ClientApi\TaskClientDiscussion;
use Nowo\TaskBoardBundle\ClientApi\TaskClientLive;
use Nowo\TaskBoardBundle\ClientApi\TaskClientQuestionPeople;
use Nowo\TaskBoardBundle\ClientApi\TaskClientReader;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\PrivateEntityManagerPass;
use Nowo\TaskBoardBundle\DependencyInjection\Configuration;
use Nowo\TaskBoardBundle\DependencyInjection\TaskBoardExtension;
use Nowo\TaskBoardBundle\PersonalData\TaskBoardPersonalDataExporter;
use Nowo\TaskBoardBundle\PersonalData\TaskBoardPersonalDataExporterInterface;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangeCollector;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangePublisherInterface;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Nowo\TaskBoardBundle\Service\TaskBoardDeleteContinuationInterface;
use Nowo\TaskBoardBundle\Service\TerminateTaskBoardDeleteContinuation;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Since 3.4.0: `client_api` (off by default, needs the Task API and a context policy) and `personal_data` (the
 * exporter always, UserKit's section when UserKit is installed and the switch is on).
 */
final class ClientApiAndPersonalDataConfigTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class]]);
        self::assertSame(['principal_resolver' => null, 'context_policy' => null, 'reference_resolver' => null, 'link_visibility' => null, 'file_resolver' => null, 'web_url_resolver' => null, 'source_link' => null, 'realtime' => null, 'token_revoker' => null, 'file_scheme' => null, 'prefix' => '/api/task-board', 'context_header' => 'X-Beacon-Context'], $config['client_api']);
        self::assertSame(['user_kit' => true], $config['personal_data']);
        self::assertNull($config['change_publisher']);
        self::assertTrue($config['api']['machine_may_tighten_humans_only']);
        self::assertFalse($config['sync']['people_forget']);
    }

    public function testBadValuesAreRefused(): void
    {
        foreach ([['prefix' => 'api/'], ['context_header' => 'X Bad'], ['file_scheme' => 'Beacon File']] as $client) {
            try {
                (new Processor())->processConfiguration(new Configuration(), [['user_class' => User::class, 'client_api' => $client]]);
                self::fail('Expected a refusal');
            } catch (InvalidConfigurationException) {
                self::assertTrue(true);
            }
        }
    }

    public function testOffNothingIsRegistered(): void
    {
        $container = $this->load([]);
        self::assertFalse($container->hasDefinition('nowo_task_board.client_api.authenticator'));
        self::assertFalse($container->hasDefinition(TaskClientApiController::class));
        self::assertNull($container->getDefinition(TaskBoardRouteLoader::class)->getArguments()['$clientApiPrefix'] ?? null);
    }

    public function testItNeedsTheTaskApiAndAContextPolicy(): void
    {
        try {
            $this->load(['client_api' => ['principal_resolver' => 'app.resolver', 'context_policy' => 'app.contexts']]);
            self::fail('Expected a LogicException');
        } catch (LogicException $exception) {
            self::assertStringContainsString('api.enabled', $exception->getMessage());
        }
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('context_policy');
        $this->load(['client_api' => ['principal_resolver' => 'app.resolver']] + $this->api());
    }

    public function testOnTheServicesAndTheRoutesAreRegistered(): void
    {
        $container = $this->load(['client_api' => ['principal_resolver' => 'app.resolver', 'context_policy' => 'app.contexts', 'prefix' => '/api/tb', 'file_scheme' => 'beacon-file']] + $this->api());
        self::assertSame('/api/tb/v1', $container->getParameter('nowo_task_board.client_api.v1_path_prefix'));
        self::assertTrue($container->hasDefinition('nowo_task_board.client_api.authenticator'));
        self::assertTrue($container->getDefinition(TaskClientApiListener::class)->hasTag('kernel.event_subscriber'));
        self::assertTrue($container->getDefinition(TaskClientApiController::class)->isPublic());
        self::assertSame('/api/tb/v1', $container->getDefinition(TaskBoardRouteLoader::class)->getArgument('$clientApiPrefix'));
    }

    /** Since 3.11.1: the question recipients of the client API exist with `task_questions.enabled` only. */
    public function testTheQuestionPeopleFollowTheQuestions(): void
    {
        $client = ['client_api' => ['principal_resolver' => 'app.resolver', 'context_policy' => 'app.contexts']];
        $on     = $this->load($client + $this->api() + ['task_questions' => ['enabled' => true]]);
        self::assertTrue($on->hasDefinition(TaskClientQuestionPeople::class));
        self::assertInstanceOf(Reference::class, $on->getDefinition(TaskClientDiscussion::class)->getArgument('$people'));
        $off = $this->load($client + $this->api());
        self::assertFalse($off->hasDefinition(TaskClientQuestionPeople::class));
        self::assertNull($off->getDefinition(TaskClientReader::class)->getArgument('$questionPeople'));
    }

    public function testTheTokenRevokerNeedsThePrincipalResolverAndTurnsServerLogoutOn(): void
    {
        $container = $this->load(['client_api' => ['principal_resolver' => 'app.resolver', 'context_policy' => 'app.contexts']] + $this->api());
        self::assertNull($container->getDefinition(TaskClientApiController::class)->getArgument('$revoker'));
        self::assertFalse($container->getDefinition(TaskClientReader::class)->getArgument('$serverLogout'));

        $container = $this->load(['client_api' => ['principal_resolver' => 'app.resolver', 'context_policy' => 'app.contexts', 'token_revoker' => 'app.revoker']] + $this->api());
        self::assertSame('app.revoker', (string) $container->getDefinition(TaskClientApiController::class)->getArgument('$revoker'));
        self::assertTrue($container->getDefinition(TaskClientReader::class)->getArgument('$serverLogout'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('token_revoker needs client_api.principal_resolver');
        $this->load(['client_api' => ['token_revoker' => 'app.revoker']]);
    }

    /** Since 3.10.0: realtime needs the client API; the change publisher registers its collector, only when named. */
    public function testRealtimeAndTheChangePublisher(): void
    {
        $container = $this->load([]);
        self::assertFalse($container->hasDefinition(TaskBoardChangeCollector::class));

        $container = $this->load(['change_publisher' => 'app.changes', 'client_api' => ['principal_resolver' => 'app.resolver', 'context_policy' => 'app.contexts', 'realtime' => 'app.realtime']] + $this->api());
        self::assertSame('app.changes', (string) $container->getAlias(TaskBoardChangePublisherInterface::class));
        self::assertTrue($container->getDefinition(TaskBoardChangeCollector::class)->hasTag('kernel.reset'));
        self::assertSame('app.realtime', (string) $container->getDefinition(TaskClientLive::class)->getArgument('$realtime'));
        self::assertTrue($container->getDefinition(TaskApiBoardOperations::class)->getArgument('$machineMayTightenHumansOnly'));
        self::assertFalse($container->getDefinition(TaskBoardChangeCollector::class)->getArguments()['$afterHostCommit'] ?? false);

        // Since 3.11.0 (audit ZGI-L1): with events.after_host_commit (DBAL 4) only committed changes reach the collector.
        $container = $this->load(['change_publisher' => 'app.changes', 'events' => ['after_host_commit' => true]]);
        self::assertSame(PrivateEntityManagerPass::supportsRollbackMiddleware(), $container->getDefinition(TaskBoardChangeCollector::class)->getArguments()['$afterHostCommit'] ?? false);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('realtime needs client_api.principal_resolver');
        $this->load(['client_api' => ['realtime' => 'app.realtime']]);
    }

    public function testThePersonalDataExporterAndUserKitsSection(): void
    {
        $container = $this->load([]);
        self::assertSame(TaskBoardPersonalDataExporter::class, (string) $container->getAlias(TaskBoardPersonalDataExporterInterface::class));
        self::assertTrue($container->getAlias(TaskBoardPersonalDataExporterInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(TaskBoardUserKitExportProvider::class));
        self::assertSame([['priority' => -50]], $container->getDefinition(TaskBoardUserKitExportProvider::class)->getTag('nowo_user_kit.personal_data.export_provider'));

        $off = $this->load(['personal_data' => ['user_kit' => false]]);
        self::assertFalse($off->hasDefinition(TaskBoardUserKitExportProvider::class));
    }

    /**
     * @return array<string, mixed>
     */
    /** Since 3.11.0: `board.delete_continuation` names the host's end of a big board's deletion. */
    public function testTheDeleteContinuation(): void
    {
        self::assertSame(TerminateTaskBoardDeleteContinuation::class, (string) $this->load([])->getAlias(TaskBoardDeleteContinuationInterface::class));
        $alias = $this->load(['board' => ['delete_continuation' => 'app.delete_later']])->getAlias(TaskBoardDeleteContinuationInterface::class);
        self::assertSame('app.delete_later', (string) $alias);
        self::assertTrue($alias->isPublic());
    }

    private function api(): array
    {
        return ['api' => ['enabled' => true, 'hooks' => ['authenticator' => 'app.api']], 'security' => ['resource_scoping' => true]];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.bundles', ['SecurityBundle' => SecurityBundle::class]);
        (new TaskBoardExtension())->load([['user_class' => User::class] + $config], $container);

        return $container;
    }
}
