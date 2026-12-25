<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskBoardAccessDeniedException;
use Nowo\TaskBoardBundle\Exception\TaskChangedException;
use Nowo\TaskBoardBundle\Exception\TaskReopenRefusedException;
use Nowo\TaskBoardBundle\Service\TaskCommands;
use Nowo\TaskBoardBundle\Service\TaskCommandsInterface;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Nowo\TaskBoardBundle\View\TaskView;
use Nowo\TransactionContract\TransientStorageFailure;

/**
 * Since 3.27.0 (Beacon minor B): the fields a column transition requires, for a host by id (DDD hosts, REQ-ARCH-001
 * rules 1 and 3), and the move that supplies them. Implemented by the bundle's
 * {@see TaskCommands}; kept apart from {@see TaskCommandsInterface},
 * which hosts may implement themselves.
 *
 * Access is the move's, at every call: the user looked up again by id, the task (or the board) by exact id in a tenant
 * the user reaches, and the edit right on it (edit the board, for a create). An unknown user, an unknown id, a column
 * of another board and a refusal all throw {@see TaskBoardAccessDeniedException} with its one message. The reads write
 * and lock nothing; their answer is a hint (the move checks again under its locks).
 *
 * Stateless (FrankenPHP worker mode with kernel reset off).
 */
interface TaskTransitionRequirementsInterface
{
    /**
     * What the task needs to enter the column: the fields required, the empty ones, the policy's decision now.
     *
     * @param string $channel a {@see ColumnTransitionVia} channel
     *
     * @throws TaskBoardAccessDeniedException
     */
    public function requiredFieldsFor(UserRef $actor, string $taskId, string $columnId, string $channel = ColumnTransitionVia::WEB): TransitionCheck;

    /**
     * What a new task needs to be created in the column (operation `create`), with `$tags`.
     *
     * @param list<string> $tags
     * @param string $channel a {@see ColumnTransitionVia} channel
     *
     * @throws TaskBoardAccessDeniedException
     */
    public function requiredFieldsForCreate(UserRef $actor, string $boardId, string $columnId, array $tags = [], string $channel = ColumnTransitionVia::WEB): TransitionCheck;

    /**
     * {@see TaskCommandsInterface::moveTask()} with what the column's transition requires:
     * one write unit (the column's row, then the task's, then the re-check under the locks, then the task, the values
     * and the reason's comment); a refusal writes nothing.
     *
     * @throws TaskBoardAccessDeniedException
     * @throws TaskChangedException when `$expectedRevision` is not the task's revision
     * @throws ColumnTransitionRefusedException empty required fields (`STATUS_FIELDS_REQUIRED`, with them), a full column
     *                                          (`WIP_LIMIT`) or another refusal of the policy
     * @throws TaskReopenRefusedException
     * @throws TaskTreeRefusedException
     * @throws TransientStorageFailure
     */
    public function moveTask(UserRef $actor, string $taskId, string $columnId, int $position, TransitionInput $input, ?int $expectedRevision = null): TaskView;
}
