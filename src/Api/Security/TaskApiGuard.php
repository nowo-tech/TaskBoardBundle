<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Security;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiPlanGateInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiWorkspaceInterface;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiSpace;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Repository\TaskBoardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskAccessDeciders;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskCommentPolicy;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Stringable;

use function array_filter;
use function array_map;
use function array_values;
use function is_scalar;
use function method_exists;
use function reset;

/**
 * Since 2.2.0 (spec 213): every id-based target of the API goes through here, on every request: level ∩ the person's access
 * ∩ where, deny by default. In this order, and the first failure answers:
 *
 * 1. out of reach (missing, outside where, no space for its tenant, no view access, for My tasks not its own): 404, always the same;
 * 2. the tasks module not in the plan: 403 `PLAN_001`;
 * 3. the level may not: 403 `TOKEN_001`;
 * 4. the person may not: 403 `ACCESS_002`.
 */
final readonly class TaskApiGuard
{
    public function __construct(
        private TaskBoardRepositoryInterface $boards,
        private TaskRepositoryInterface $tasks,
        private TaskBoardResourceAccessChecker $access,
        private TaskCommentPolicy $comments,
        private TaskApiWorkspaceInterface $workspace,
        private TaskApiPlanGateInterface $planGate,
        // Audit IA-L2: with tenancy, the tenant check the UI makes through TaskBoardTenantContext::owns().
        private ?TaskBoardTenantContext $tenantContext = null,
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the host's decision of many tasks at once (`security.access_batch`).
        private ?TaskAccessDeciders $deciders = null,
    ) {
    }

    /**
     * @throws TaskApiRefusal
     */
    public function board(TaskApiPrincipal $principal, string $boardId, TaskApiCapability $capability): TaskBoard
    {
        $board = $this->boards->findById($boardId);
        if (!$board instanceof TaskBoard) {
            throw TaskApiRefusal::notFound();
        }

        return $this->boardOf($principal, $board, $capability);
    }

    /**
     * Since 3.15.0 (spec 274): {@see self::board()} for a board already loaded — the board of a trash batch, which the
     * repositories no longer return.
     *
     * @throws TaskApiRefusal
     */
    public function boardOf(TaskApiPrincipal $principal, TaskBoard $board, TaskApiCapability $capability): TaskBoard
    {
        if (!$this->reachesBoard($principal, $board)) {
            throw TaskApiRefusal::notFound();
        }
        $this->requirePlanAndLevel($principal, $board->getTenantKey(), $capability);

        $allowed = match ($capability) {
            TaskApiCapability::ReadOwn, TaskApiCapability::ReadEverything => true,
            TaskApiCapability::EditTasks                                  => $this->access->canEditBoard($principal->user, $board),
            TaskApiCapability::ManageBoards                               => $this->access->canManageBoard($principal->user, $board),
            default                                                       => false, // asked of a task, not of a board
        };
        if (!$allowed) {
            throw TaskApiRefusal::permissionRefused();
        }

        return $board;
    }

    /**
     * Since 2.5.0 (TB-13): a board whose columns the principal may manage — {@see self::board()} with ManageBoards, then
     * {@see TaskBoardResourceAccessChecker::canManageColumns()} (the host's `manage_columns` decision), else refused.
     *
     * @throws TaskApiRefusal
     */
    public function boardColumns(TaskApiPrincipal $principal, string $boardId): TaskBoard
    {
        $board = $this->board($principal, $boardId, TaskApiCapability::ManageBoards);
        if (!$this->access->canManageColumns($principal->user, $board)) {
            throw TaskApiRefusal::permissionRefused();
        }

        return $board;
    }

    /**
     * @throws TaskApiRefusal
     */
    public function task(TaskApiPrincipal $principal, string $taskId, TaskApiCapability $capability): Task
    {
        $task = $this->reachableTask($principal, $taskId, $capability);

        $allowed = match ($capability) {
            TaskApiCapability::ReadOwn, TaskApiCapability::ReadEverything  => true,
            TaskApiCapability::WorkOnTask, TaskApiCapability::EditTasks    => $this->access->canEditTask($principal->user, $task),
            TaskApiCapability::Comment                                     => $this->comments->mayComment($principal->user, $task),
            TaskApiCapability::DeleteTask, TaskApiCapability::ManageBoards => $this->access->canManageBoard($principal->user, $task->getBoard()),
        };
        if (!$allowed) {
            throw TaskApiRefusal::permissionRefused();
        }

        return $task;
    }

    /**
     * Since 2.4.0 (D-20261108-13): the task a token logs time on. Reach and level as {@see TaskApiCapability::WorkOnTask}
     * (My tasks: its own tasks only; Read: refused); the person needs the time-tracking decision
     * ({@see TaskBoardResourceAccessChecker::canTrackTime()}), which falls back to the edit right when the host does not answer.
     *
     * @throws TaskApiRefusal
     */
    public function taskToTrackTime(TaskApiPrincipal $principal, string $taskId): Task
    {
        $task = $this->reachableTask($principal, $taskId, TaskApiCapability::WorkOnTask);
        if (!$this->access->canTrackTime($principal->user, $task)) {
            throw TaskApiRefusal::permissionRefused();
        }

        return $task;
    }

    /**
     * Steps 1 to 3: out of reach is 404, then the plan, then the level.
     *
     * @throws TaskApiRefusal
     */
    private function reachableTask(TaskApiPrincipal $principal, string $taskId, TaskApiCapability $capability): Task
    {
        $task = $this->tasks->findById($taskId);
        if (
            !$task instanceof Task
            // Since 3.17.0 (audit ZHX-I1, REQ-SEC-006): a row a case- or accent-insensitive collation matched is another id.
            || $task->getId() !== $taskId
            || !$this->reachesBoard($principal, $task->getBoard())
            || !$this->access->canViewTask($principal->user, $task)
            || ($principal->level === TaskApiLevel::MyTasks && !$this->isOwn($principal->user, $task))
        ) {
            throw TaskApiRefusal::notFound();
        }
        $this->requirePlanAndLevel($principal, $task->getBoard()->getTenantKey(), $capability);

        return $task;
    }

    /**
     * Whether the token may open this task, without a word when it may not: for what a page shows of other tasks.
     */
    public function canSeeTask(TaskApiPrincipal $principal, Task $task): bool
    {
        return $this->reachesBoard($principal, $task->getBoard())
            && $this->access->canViewTask($principal->user, $task)
            && ($principal->level !== TaskApiLevel::MyTasks || $this->isOwn($principal->user, $task));
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): {@see self::canSeeTask()} for the many tasks a page names: the reach of each board
     * is taken once and its tasks are decided together (one call of the host's hook), else one event per task.
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, Task> the tasks the token may open, by id
     */
    public function seen(TaskApiPrincipal $principal, iterable $tasks): array
    {
        $byBoard = [];
        foreach ($tasks as $task) {
            $byBoard[$task->getBoard()->getId()][$task->getId()] = $task;
        }
        $deciders = $this->deciders ?? new TaskAccessDeciders($this->access);
        $seen     = [];
        foreach ($byBoard as $ofBoard) {
            $board = reset($ofBoard)->getBoard();
            if (!$this->reachesBoard($principal, $board)) {
                continue;
            }
            $visible = $deciders->view($principal->user, $board, $ofBoard);
            foreach ($ofBoard as $id => $task) {
                if ($visible($task) && ($principal->level !== TaskApiLevel::MyTasks || $this->isOwn($principal->user, $task))) {
                    $seen[$id] = $task;
                }
            }
        }

        return $seen;
    }

    /**
     * Since 3.4.0 (client API v1): whether the token may list this board, without a word when it may not — the reach of
     * {@see self::board()} (where, the tenant, the host's space, the person's view right) and the plan's tasks module.
     */
    public function canSeeBoard(TaskApiPrincipal $principal, TaskBoard $board): bool
    {
        return $this->reachesBoard($principal, $board) && $this->planGate->allowsTasks($principal->user, $board->getTenantKey());
    }

    /**
     * "My tasks" (spec): assigned to the person or created by them. Watching, reviewing or being a stakeholder does not count.
     */
    public function isOwn(object $user, Task $task): bool
    {
        if ($this->sameUser($user, $task->getCreator())) {
            return true;
        }
        foreach ($task->getMembers() as $member) {
            if ($member->getMemberRole() === TaskMemberRole::Assignee && $this->sameUser($user, $member->getUser())) {
                return true;
            }
        }

        return false;
    }

    private function reachesBoard(TaskApiPrincipal $principal, TaskBoard $board): bool
    {
        return $principal->where->reachesBoardOf($board->getId(), $board->getTenantKey())
            && $this->ownsTenant($principal->user, $board->getTenantKey())
            && $this->workspace->spaceOfTenant($principal, $board->getTenantKey()) instanceof TaskApiSpace
            && $this->access->canViewBoard($principal->user, $board);
    }

    /**
     * A space the token reaches: the host answers for it, and where names its tenant or one of its boards. Reads only.
     *
     * @throws TaskApiRefusal
     */
    public function space(TaskApiPrincipal $principal, string $spaceId, TaskApiCapability $capability): TaskApiSpace
    {
        $space = $this->workspace->space($principal, $spaceId);
        if (!$space instanceof TaskApiSpace || !$this->touches($principal, $space)) {
            throw TaskApiRefusal::notFound();
        }
        $this->requirePlanAndLevel($principal, $space->tenantKey, $capability);

        return $space;
    }

    /**
     * Whether a space of the host may be listed for the token: where names its tenant or one of its boards, and its plan holds
     * the module. A list leaves the others out, without a word.
     */
    public function lists(TaskApiPrincipal $principal, TaskApiSpace $space): bool
    {
        return $this->touches($principal, $space) && $this->planGate->allowsTasks($principal->user, $space->tenantKey);
    }

    /**
     * The active boards of a tenant the token reaches and the person may view, in the host's order.
     *
     * @return list<TaskBoard>
     */
    public function visibleBoards(TaskApiPrincipal $principal, ?string $tenantKey): array
    {
        $visible = [];
        foreach ($this->boardsOfTenant($tenantKey) as $board) {
            if ($principal->where->reachesBoardOf($board->getId(), $board->getTenantKey()) && $this->ownsTenant($principal->user, $tenantKey) && $this->access->canViewBoard($principal->user, $board)) {
                $visible[] = $board;
            }
        }

        return $visible;
    }

    /**
     * Since 2.22.0 (Beacon): {@see self::lists()} and {@see self::visibleBoards()} for several spaces at once, from the
     * active boards of their tenants loaded in one query (`$boards`) instead of two queries per space: the spaces the token
     * may list, each with the boards the person may view, in the given order. The same decisions, deny by default: a space
     * the token does not touch or whose plan lacks the module is left out, as {@see self::lists()} leaves it.
     *
     * @param list<TaskApiSpace> $spaces
     * @param list<TaskBoard> $boards the active boards of the spaces' tenants
     *
     * @return list<array{0: TaskApiSpace, 1: list<TaskBoard>}>
     */
    public function visibleBoardsOfSpaces(TaskApiPrincipal $principal, array $spaces, array $boards): array
    {
        $lists = [];
        foreach ($spaces as $space) {
            $ofTenant = array_values(array_filter($boards, static fn (TaskBoard $board): bool => $board->getTenantKey() === $space->tenantKey));
            $owns     = $this->ownsTenant($principal->user, $space->tenantKey);
            if (!$owns || !$principal->where->touchesTenant($space->tenantKey, array_map(static fn (TaskBoard $board): string => $board->getId(), $ofTenant)) || !$this->planGate->allowsTasks($principal->user, $space->tenantKey)) {
                continue;
            }
            $lists[] = [$space, array_values(array_filter($ofTenant, fn (TaskBoard $board): bool => $principal->where->reachesBoardOf($board->getId(), $board->getTenantKey()) && $this->access->canViewBoard($principal->user, $board)))];
        }

        return $lists;
    }

    /**
     * Whether an answer kept for this token may be given again: what the write touched is still within reach. A board that
     * is gone leaves its tenant, which where and the tenant check must still reach. A write that touched no board needs nothing more.
     */
    public function mayReplay(TaskApiPrincipal $principal, ?string $tenantKey, ?string $boardId): bool
    {
        if ($tenantKey === null && $boardId === null) {
            return true; // the write touched no board (time logged without a task): the token is all there is to check
        }
        $board = $boardId === null ? null : $this->boards->findById($boardId);
        if ($board instanceof TaskBoard) {
            return $this->reachesBoard($principal, $board);
        }

        return ($principal->where->reachesTenant($tenantKey) || ($boardId !== null && $principal->where->namesBoard($boardId)))
            && $this->ownsTenant($principal->user, $tenantKey);
    }

    /**
     * @throws TaskApiRefusal
     */
    public function requireLevel(TaskApiPrincipal $principal, TaskApiCapability $capability): void
    {
        if (!$capability->allows($principal->level)) {
            throw TaskApiRefusal::levelRefused();
        }
    }

    private function touches(TaskApiPrincipal $principal, TaskApiSpace $space): bool
    {
        return $this->ownsTenant($principal->user, $space->tenantKey) && $principal->where->touchesTenant($space->tenantKey, array_map(static fn (TaskBoard $board): string => $board->getId(), $this->boardsOfTenant($space->tenantKey)));
    }

    /**
     * @return list<TaskBoard>
     */
    private function boardsOfTenant(?string $tenantKey): array
    {
        if ($tenantKey !== null) {
            return $this->boards->findActiveByTenant($tenantKey);
        }

        return array_values(array_filter($this->boards->findAllActive(), static fn (TaskBoard $board): bool => $board->getTenantKey() === null));
    }

    /**
     * @throws TaskApiRefusal
     */
    private function requirePlanAndLevel(TaskApiPrincipal $principal, ?string $tenantKey, TaskApiCapability $capability): void
    {
        if (!$this->planGate->allowsTasks($principal->user, $tenantKey)) {
            throw TaskApiRefusal::planRefused();
        }
        $this->requireLevel($principal, $capability);
    }

    /**
     * With tenancy, the bundle's own answer on the tenant, whatever the host's workspace says: the resolver must open the
     * tenant whose slug is its key for this person, as the UI asks of the tenant in its URL. A board without a tenant is not
     * served under tenancy, as in the UI.
     */
    private function ownsTenant(object $user, ?string $tenantKey): bool
    {
        if ($this->tenantContext?->isEnabled() !== true) {
            return true;
        }

        return $tenantKey !== null && $this->tenantContext->tenantOfKey($tenantKey, $user) instanceof TaskBoardTenant;
    }

    private function sameUser(object $user, ?object $other): bool
    {
        if ($other === null) {
            return false; // an erased account is nobody
        }
        if ($user === $other) {
            return true;
        }
        $id      = method_exists($user, 'getId') ? $user->getId() : null;
        $otherId = method_exists($other, 'getId') ? $other->getId() : null;

        return (is_scalar($id) || $id instanceof Stringable) && (is_scalar($otherId) || $otherId instanceof Stringable) && (string) $id === (string) $otherId;
    }
}
