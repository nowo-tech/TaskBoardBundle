<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\DependencyInjection\Compiler;

use Nowo\TaskBoardBundle\Controller\TaskBoardManageController;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\TaskViewPortsPass;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskPageTree;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskTimeTotals;
use Nowo\TaskBoardBundle\Repository\TaskChoiceSearchInterface;
use Nowo\TaskBoardBundle\Repository\TaskDependencyLinksInterface;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeTotalsInterface;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository\NarrowingTaskRepository;
use Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository\OtherStoreTaskRepository;
use Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository\ViewPortsTaskRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

use function array_fill_keys;
use function array_keys;

/**
 * Since 3.35.0 (audit ZRZ-M1): which read ports of `board.views.query: auto` stay with a host's own task repository.
 */
final class TaskViewPortsPassTest extends TestCase
{
    private const PICKERS = 'nowo_task_board.board.views.pickers_resolved';

    public function testTheBundlesRepositoryKeepsEveryPort(): void
    {
        $container = $this->container();
        $this->process($container);

        self::assertSame($this->all(true), $this->used($container));
        self::assertSame('auto', $container->getParameter(self::PICKERS));
    }

    public function testNothingChangesWithLegacyOrWithoutTheExtension(): void
    {
        $container = $this->container('legacy');
        $container->register('app.tasks', NarrowingTaskRepository::class)->setDecoratedService(TaskRepositoryInterface::class);
        $this->process($container);
        self::assertSame($this->all(true), $this->used($container));

        $empty = new ContainerBuilder();
        $this->process($empty);
        self::assertFalse($empty->hasParameter(self::PICKERS));
    }

    public function testARepositoryWithoutThePortsUsesNone(): void
    {
        $decorated = $this->container();
        $decorated->register('app.tasks', NarrowingTaskRepository::class)->setDecoratedService(TaskRepositoryInterface::class);
        $concrete = $this->container();
        $concrete->register('app.tasks', NarrowingTaskRepository::class)->setDecoratedService(DoctrineOrmTaskRepository::class);
        $other = $this->container();
        $other->register('app.tasks', OtherStoreTaskRepository::class);
        $other->setAlias(TaskRepositoryInterface::class, 'app.tasks');
        // Its class is not known before the container is compiled, whatever it declares.
        $factory = $this->container();
        $factory->register('app.tasks', ViewPortsTaskRepository::class)->setFactory('app_tasks');
        $factory->setAlias(TaskRepositoryInterface::class, 'app.tasks');

        foreach ([$decorated, $concrete, $other, $factory] as $container) {
            $this->process($container);
            self::assertSame($this->all(false), $this->used($container));
            self::assertSame('choices', $container->getParameter(self::PICKERS));
        }
    }

    public function testThePortsTheRepositoryImplementsAreAskedOfIt(): void
    {
        $container = $this->container();
        $container->setParameter('app.repository_class', ViewPortsTaskRepository::class);
        $container->register('app.tasks', '%app.repository_class%')->setDecoratedService(TaskRepositoryInterface::class);
        $this->process($container);

        self::assertSame([TaskPageTreeInterface::class => true, TaskChoiceSearchInterface::class => true, TaskTimeTotalsInterface::class => false, TaskDependencyLinksInterface::class => false], $this->used($container));
        self::assertSame(TaskRepositoryInterface::class, (string) $container->getAlias(TaskPageTreeInterface::class));
        self::assertSame(TaskRepositoryInterface::class, (string) $container->getAlias(TaskChoiceSearchInterface::class));
        self::assertSame('auto', $container->getParameter(self::PICKERS));

        // A second decorator without them, over the first: none.
        $container = $this->container();
        $container->register('app.tasks', ViewPortsTaskRepository::class)->setDecoratedService(TaskRepositoryInterface::class);
        $container->register('app.narrower', NarrowingTaskRepository::class)->setDecoratedService('app.tasks');
        $this->process($container);
        self::assertSame($this->all(false), $this->used($container));
    }

    public function testThePortsTheHostServesItselfAreKept(): void
    {
        $container = $this->container();
        $container->register('app.tasks', NarrowingTaskRepository::class)->setDecoratedService(TaskRepositoryInterface::class);
        $container->register('app.tree', DoctrineTaskPageTree::class);
        $container->setAlias(TaskPageTreeInterface::class, 'app.tree');
        $container->register('app.totals', DoctrineTaskTimeTotals::class)->setDecoratedService(TaskTimeTotalsInterface::class);
        $this->process($container);

        self::assertSame([TaskPageTreeInterface::class => true, TaskChoiceSearchInterface::class => false, TaskTimeTotalsInterface::class => true, TaskDependencyLinksInterface::class => false], $this->used($container));
        self::assertSame('app.tree', (string) $container->getAlias(TaskPageTreeInterface::class));
        self::assertSame('choices', $container->getParameter(self::PICKERS));
    }

    private function process(ContainerBuilder $container): void
    {
        (new TaskViewPortsPass())->process($container);
    }

    /** The services as the extension registers them. */
    private function container(string $query = 'auto'): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('nowo_task_board.board.views.query', $query);
        $container->setParameter(self::PICKERS, 'auto');
        $container->register(DoctrineOrmTaskRepository::class, DoctrineOrmTaskRepository::class);
        $container->setAlias(TaskRepositoryInterface::class, DoctrineOrmTaskRepository::class);
        $container->register(TaskBoardManageController::class, TaskBoardManageController::class);
        $container->register(TaskGanttBuilder::class, TaskGanttBuilder::class);
        foreach (TaskViewPortsPass::PORTS as $port => ['default' => $default, 'users' => $users]) {
            $container->register($default, $default);
            $container->setAlias($port, $default);
            foreach ($users as [$service, $argument]) {
                $container->getDefinition($service)->setArgument($argument, new Reference($port));
            }
        }

        return $container;
    }

    /** @return array<class-string, bool> port => whether every service that takes it still does */
    private function used(ContainerBuilder $container): array
    {
        $used = [];
        foreach (TaskViewPortsPass::PORTS as $port => ['users' => $users]) {
            $used[$port] = true;
            foreach ($users as [$service, $argument]) {
                $used[$port] = $used[$port] && $container->getDefinition($service)->getArgument($argument) instanceof Reference;
            }
        }

        return $used;
    }

    /** @return array<class-string, bool> */
    private function all(bool $used): array
    {
        return array_fill_keys(array_keys(TaskViewPortsPass::PORTS), $used);
    }
}
