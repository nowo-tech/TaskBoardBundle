<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig;

use Nowo\TaskBoardBundle\Dto\TaskRelations;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Since 3.34.1: `nowo_task_board_task_relations(task)`, the dependencies and the history references of a task as the
 * signed-in person may read them ({@see TaskRelationAccess::of()}). The task page passes them as `taskRelations`; the
 * function serves a host template that includes the sections on its own. Without a signed-in person nothing is named.
 *
 * Stateless: the viewer is read from the token storage on every call (FrankenPHP worker mode).
 */
final class TaskRelationsTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly TaskRelationAccess $relations,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('nowo_task_board_task_relations', $this->relations(...))];
    }

    public function relations(Task $task): TaskRelations
    {
        return $this->relations->of($task, $this->tokenStorage?->getToken()?->getUser());
    }
}
