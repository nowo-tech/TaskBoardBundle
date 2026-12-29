<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Menu;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Security\TaskAccessDeciders;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessBatchInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\View\BoardCardView;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function array_filter;
use function array_values;

/**
 * Since 2.22.0 (context menus): which entries of the task and column menus the signed-in user may use, by the bundle's own
 * access decisions — the ones the routes behind the entries check again on the server:
 *
 * - Open, Copy link: whoever sees the task (the page only lists tasks the user may view);
 * - Edit, Assign (to me / remove me / other people), Status, Priority, Due date, Tags, Archive:
 *   {@see TaskBoardResourceAccessChecker::canEditTask()};
 * - Start timer: the TimeTrack integration ({@see TaskTimerStarterInterface}) and
 *   {@see TaskBoardResourceAccessChecker::canTrackTime()};
 * - Duplicate, Move to…: `move.enabled`, canEditTask() and {@see TaskBoardResourceAccessChecker::canEditBoard()};
 * - Delete: {@see TaskBoardResourceAccessChecker::canManageBoard()};
 * - Ask a question… (since 2.23.0, `task_questions.enabled`): {@see TaskBoardResourceAccessChecker::canAskQuestion()};
 * - column headers: Rename with {@see TaskBoardResourceAccessChecker::canManageColumns()}, Add task with canEditBoard(),
 *   Hide / collapse for everyone (a view setting of the browser).
 *
 * Stateless: the per-page decisions live in the {@see TaskMenuContext} it returns.
 */
final readonly class TaskMenuBuilder
{
    public function __construct(
        private TaskBoardResourceAccessChecker $access,
        private ?TokenStorageInterface $tokenStorage = null,
        private bool $moveEnabled = false,
        private ?TaskTimerStarterInterface $timer = null,
        // Since 2.23.0 (Beacon spec 242): `task_questions.enabled` (the *Ask a question…* entry).
        private bool $questionsEnabled = false,
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the edit decisions of the page's tasks in one call of the host's hook.
        private ?TaskAccessDeciders $deciders = null,
    ) {
    }

    /**
     * The decisions of one board page for the signed-in user; null without one (no menu at all).
     *
     * @param iterable<BoardCardView|Task> $tasks since 3.35.0 (TB-VIEWS-ALL-TASKS): the page's tasks, whose edit decisions
     *                                            the host's {@see TaskBoardAccessBatchInterface} takes in one call
     */
    public function context(TaskBoard $board, iterable $tasks = []): ?TaskMenuContext
    {
        $user = $this->tokenStorage?->getToken()?->getUser();
        if (!$user instanceof UserInterface) {
            return null;
        }
        $canEditBoard = $this->access->canEditBoard($user, $board);

        return new TaskMenuContext(
            user: $user,
            board: $board,
            canEditBoard: $canEditBoard,
            canManageBoard: $canEditBoard && $this->access->canManageBoard($user, $board),
            canManageColumns: $canEditBoard && $this->access->canManageColumns($user, $board),
            canEditTask: $this->deciders?->edit($user, $board, $tasks) ?? $this->access->taskEditDecider($user, $board),
            copyEnabled: $this->moveEnabled,
            timerEnabled: $this->timer?->isAvailable() === true,
            canAskQuestion: $this->questionsEnabled ? $this->access->askQuestionDecider($user, $board) : null,
        );
    }

    public function forTask(Task|BoardCardView $task, TaskMenuContext $context): TaskMenu
    {
        $edit     = $context->canEditTask($task);
        $writable = $edit && !$task->isArchived();
        $member   = $writable && $this->isMember($task, $context->user);

        return new TaskMenu(
            task: $task,
            edit: $edit,
            assignMe: $writable && !$member,
            unassignMe: $member,
            assignOthers: $writable,
            statuses: $writable ? array_values(array_filter($task->getBoard()->getColumns()->toArray(), static fn (BoardColumn $column): bool => $column->getId() !== $task->getColumn()?->getId())) : [],
            priorities: $writable ? array_values(array_filter(TaskPriority::cases(), static fn (TaskPriority $priority): bool => $priority !== $task->getPriority())) : [],
            dueChoices: $writable ? TaskMenuOperation::DUE_CHOICES : [],
            tags: $writable,
            timer: $context->timerEnabled && !$task->isArchived() && $this->access->canTrackTime($context->user, $task),
            copy: $context->copyEnabled && $edit && $context->canEditBoard,
            archive: $writable,
            delete: $context->canManageBoard,
            askQuestion: $context->canAskQuestion($task),
        );
    }

    /** Whether the user is one of the task's members (any role): "Remove me" instead of "Assign to me". */
    public function isMember(Task|BoardCardView $task, object $user): bool
    {
        return $this->memberIdsOf($task, $user) !== [];
    }

    /**
     * The task's member rows of the user (each role is a row), by object or by id (`database.user_reference: id`).
     *
     * @return list<string>
     */
    public function memberIdsOf(Task|BoardCardView $task, object $user): array
    {
        $userId = ActorId::of($user);
        $ids    = [];
        // Since 3.34.0: the member rows of a read-model card hold the user's id.
        if ($task instanceof BoardCardView) {
            foreach ($task->getMembers() as $member) {
                if ($userId !== null && $member->userId === $userId) {
                    $ids[] = $member->id;
                }
            }

            return $ids;
        }
        foreach ($task->getMembers() as $member) {
            if ($member->getUser() === $user || ($userId !== null && ActorId::of($member->getUser()) === $userId)) {
                $ids[] = $member->getId();
            }
        }

        return $ids;
    }
}
