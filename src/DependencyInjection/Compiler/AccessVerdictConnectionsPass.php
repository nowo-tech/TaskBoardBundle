<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\DependencyInjection\Compiler;

use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdicts;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

use function is_array;
use function is_string;

/**
 * Since 3.35.0: gives {@see TaskBoardAccessVerdicts} every Doctrine connection of the application (the bundle's and the
 * host's: a membership may live in another database), so it keeps no verdict while a transaction is open. The references
 * yield only the connections already built when they are read; without DoctrineBundle's list there are none.
 *
 * @internal
 */
final class AccessVerdictConnectionsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(TaskBoardAccessVerdicts::class) || !$container->hasParameter('doctrine.connections')) {
            return;
        }
        $ids         = $container->getParameter('doctrine.connections');
        $connections = [];
        foreach (is_array($ids) ? $ids : [] as $id) {
            if (is_string($id) && $container->has($id)) {
                $connections[] = new Reference($id, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE);
            }
        }
        $container->getDefinition(TaskBoardAccessVerdicts::class)->setArgument('$connections', new IteratorArgument($connections));
    }
}
