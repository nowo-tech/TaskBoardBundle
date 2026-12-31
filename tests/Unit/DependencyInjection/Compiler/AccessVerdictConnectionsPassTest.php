<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\DependencyInjection\Compiler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\AccessVerdictConnectionsPass;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdicts;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Since 3.35.0: the verdicts look at every connection of the application that is in use, and build none.
 */
final class AccessVerdictConnectionsPassTest extends TestCase
{
    private int $asked = 0;

    public function testATransactionOfAnyConnectionInUseCounts(): void
    {
        $container = $this->container(['default' => 'db.default', 'host' => 'db.host', 'gone' => 'db.gone']);
        $verdicts  = $container->get(TaskBoardAccessVerdicts::class);
        self::assertInstanceOf(TaskBoardAccessVerdicts::class, $verdicts);

        self::assertSame(1, $this->asks($verdicts), 'kept');
        self::assertFalse($container->initialized('db.default'));
        self::assertFalse($container->initialized('db.host'), 'a connection nobody asked for is not built');

        // Built after the verdicts service: the connections are read at each check.
        $host = $container->get('db.host');
        self::assertInstanceOf(Connection::class, $host);
        self::assertSame(0, $this->asks($verdicts));
        self::assertFalse($host->isConnected(), 'nor opened');

        $host->beginTransaction();
        self::assertSame(2, $this->asks($verdicts));
        $host->beginTransaction();
        $host->rollBack();
        self::assertSame(2, $this->asks($verdicts), 'the end of a savepoint leaves the transaction open');
        $host->commit();
        self::assertSame(0, $this->asks($verdicts), 'the verdict from before the transaction');
        self::assertFalse($container->initialized('db.default'));
    }

    public function testWithoutDoctrinesListOrTheServiceNothingFails(): void
    {
        $verdicts = $this->container(null)->get(TaskBoardAccessVerdicts::class);
        self::assertInstanceOf(TaskBoardAccessVerdicts::class, $verdicts);
        self::assertSame(1, $this->asks($verdicts));

        $empty = new ContainerBuilder();
        (new AccessVerdictConnectionsPass())->process($empty);
        self::assertFalse($empty->hasDefinition(TaskBoardAccessVerdicts::class));
    }

    /** How often two checks of one board ask. */
    private function asks(TaskBoardAccessVerdicts $verdicts): int
    {
        $before = $this->asked;
        for ($i = 0; $i < 2; ++$i) {
            $verdicts->remember('board', function (): array {
                ++$this->asked;

                return [true, false];
            });
        }

        return $this->asked - $before;
    }

    /**
     * @param array<string, string>|null $connections
     */
    private function container(?array $connections): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register('request_stack', RequestStack::class)->setPublic(true);
        $container->register(TaskBoardAccessVerdicts::class)->setArgument('$requestStack', new Reference('request_stack'))->setPublic(true);
        foreach (['db.default', 'db.host'] as $id) {
            $container->register($id, Connection::class)->setFactory([DriverManager::class, 'getConnection'])->setArguments([['driver' => 'pdo_sqlite', 'memory' => true]])->setPublic(true);
        }
        if ($connections !== null) {
            $container->setParameter('doctrine.connections', $connections);
        }
        $container->addCompilerPass(new AccessVerdictConnectionsPass());
        $container->compile();
        $stack = $container->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push(new Request());

        return $container;
    }
}
