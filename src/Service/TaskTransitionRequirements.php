<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Nowo\TaskBoardBundle\Transition\TaskTransitionRequirementsInterface;
use Nowo\TaskBoardBundle\Transition\TransitionCheck;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Nowo\TaskBoardBundle\View\TaskView;

use function array_values;

/**
 * Since 3.27.0 (Beacon minor B): the bundle's {@see TaskTransitionRequirementsInterface}, on the access checks and the
 * write unit of {@see TaskCommands} (same user lookup, exact ids, edit right, one refusal, locks and held events).
 * Stateless.
 */
final readonly class TaskTransitionRequirements implements TaskTransitionRequirementsInterface
{
    public function __construct(private TaskCommands $commands)
    {
    }

    public function requiredFieldsFor(UserRef $actor, string $taskId, string $columnId, string $channel = ColumnTransitionVia::WEB): TransitionCheck
    {
        return $this->commands->transitionCheck($actor, $taskId, $columnId, $channel);
    }

    public function requiredFieldsForCreate(UserRef $actor, string $boardId, string $columnId, array $tags = [], string $channel = ColumnTransitionVia::WEB): TransitionCheck
    {
        return $this->commands->createTransitionCheck($actor, $boardId, $columnId, array_values($tags), $channel);
    }

    public function moveTask(UserRef $actor, string $taskId, string $columnId, int $position, TransitionInput $input, ?int $expectedRevision = null): TaskView
    {
        return $this->commands->moveTaskWith($actor, $taskId, $columnId, $position, $input, $expectedRevision);
    }
}
