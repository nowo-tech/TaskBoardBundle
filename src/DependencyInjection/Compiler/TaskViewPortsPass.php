<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\DependencyInjection\Compiler;

use Nowo\TaskBoardBundle\Controller\TaskBoardManageController;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskDependencyRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskChoiceSearch;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskPageTree;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskTimeTotals;
use Nowo\TaskBoardBundle\Repository\TaskChoiceSearchInterface;
use Nowo\TaskBoardBundle\Repository\TaskDependencyLinksInterface;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeTotalsInterface;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

use function in_array;
use function is_a;
use function is_string;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): keeps `board.views.query: auto` on the tasks of the repository the host uses. The
 * default read ports of the views ({@see self::PORTS}) query the bundle's tables; a host that aliases or decorates
 * {@see TaskRepositoryInterface} (fewer tasks, or tasks of another store) decides itself which tasks there are. For such
 * a host each port is, in this order:
 *
 * - the host's own service, when the host aliased or decorated the port;
 * - the host's repository, when it (and every other class that replaces or decorates the bundle's) implements the port;
 * - not used: that view keeps its 3.34 query, through the repository, and without {@see TaskChoiceSearchInterface} the
 *   pickers are the 3.34 lists, also with an explicit `board.views.pickers: remote`.
 *
 * A repository whose class is not known at build time (a factory, a synthetic service) implements no port. Runs before
 * {@see BoardCardTemplateOverridesPass}, which resolves `board.views.pickers: auto`.
 *
 * @internal
 */
final class TaskViewPortsPass implements CompilerPassInterface
{
    /** @var array<class-string, array{default: class-string, users: list<array{class-string, string}>}> port => default service, [service, argument] that use it */
    public const PORTS = [
        TaskPageTreeInterface::class        => ['default' => DoctrineTaskPageTree::class, 'users' => [[TaskBoardManageController::class, '$pageTree']]],
        TaskChoiceSearchInterface::class    => ['default' => DoctrineTaskChoiceSearch::class, 'users' => [[TaskBoardManageController::class, '$choiceSearch']]],
        TaskTimeTotalsInterface::class      => ['default' => DoctrineTaskTimeTotals::class, 'users' => [[TaskBoardManageController::class, '$timeTotals'], [TaskGanttBuilder::class, '$timeTotals']]],
        TaskDependencyLinksInterface::class => ['default' => DoctrineOrmTaskDependencyRepository::class, 'users' => [[TaskGanttBuilder::class, '$links']]],
    ];

    private const PICKERS = 'nowo_task_board.board.views.pickers_resolved';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('nowo_task_board.board.views.query') || $container->getParameter('nowo_task_board.board.views.query') !== 'auto') {
            return;
        }
        $host = [];
        foreach ($this->chain($container, TaskRepositoryInterface::class) as $id) {
            $class = $this->classOf($container, $id);
            if ($class !== DoctrineOrmTaskRepository::class) {
                $host[] = $class;
            }
        }
        if ($host === []) {
            return;
        }

        foreach (self::PORTS as $port => ['default' => $default, 'users' => $users]) {
            if ($this->chain($container, $port) !== [$default]) {
                continue; // The host's own port.
            }
            if ($this->allImplement($host, $port)) {
                $container->setAlias($port, TaskRepositoryInterface::class);

                continue;
            }
            foreach ($users as [$service, $argument]) {
                $container->getDefinition($service)->setArgument($argument, null);
            }
            if ($port === TaskChoiceSearchInterface::class) {
                $container->setParameter(self::PICKERS, 'choices');
            }
        }
    }

    /**
     * The services behind `$id`: the one its aliases lead to, and those that decorate any of these ids.
     *
     * @return list<string>
     */
    private function chain(ContainerBuilder $container, string $id): array
    {
        $ids = [$id];
        while ($container->hasAlias($id) && !in_array($next = (string) $container->getAlias($id), $ids, true)) {
            $id    = $next;
            $ids[] = $next;
        }
        $services = [$id];
        do {
            $found = false;
            foreach ($container->getDefinitions() as $name => $definition) {
                if (in_array($definition->getDecoratedService()[0] ?? null, $ids, true) && !in_array($name, $services, true)) {
                    $ids[]      = $name;
                    $services[] = $name;
                    $found      = true;
                }
            }
        } while ($found);

        return $services;
    }

    /** @return class-string|null null when the class cannot be known before the container is compiled */
    private function classOf(ContainerBuilder $container, string $id): ?string
    {
        $definition = $container->hasDefinition($id) ? $container->getDefinition($id) : null;
        if (!$definition instanceof Definition || $definition->getFactory() !== null || $definition->isSynthetic()) {
            return null;
        }
        $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $id);

        return is_string($class) ? $container->getReflectionClass($class, false)?->getName() : null;
    }

    /**
     * @param list<class-string|null> $classes
     * @param class-string $interface
     */
    private function allImplement(array $classes, string $interface): bool
    {
        foreach ($classes as $class) {
            if ($class === null || !is_a($class, $interface, true)) {
                return false;
            }
        }

        return true;
    }
}
