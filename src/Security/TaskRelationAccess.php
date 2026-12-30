<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Security;

use Closure;
use DateTimeInterface;
use Doctrine\ORM\PersistentCollection;
use Nowo\TaskBoardBundle\Dto\TaskHistoryReference;
use Nowo\TaskBoardBundle\Dto\TaskRelationRow;
use Nowo\TaskBoardBundle\Dto\TaskRelations;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Repository\TaskReferenceLookupInterface;
use Nowo\TaskBoardBundle\Support\TaskReferenceContext;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;

use function abs;
use function array_fill_keys;
use function array_map;
use function count;
use function in_array;

/**
 * Since 3.34.1: the one place that decides which other tasks a task's page, its activity, the move and duplicate
 * previews and the timeline source may name, and that filters the relations of the Task API.
 *
 * On the web another task is named when its own page would open: it is not in the trash, its board belongs to the
 * request's tenant (tenancy) and {@see TaskBoardResourceAccessChecker::canViewTask()} grants it. The Task API passes its
 * own, narrower decision (the token's reach) to {@see self::filter()}.
 *
 * The tasks are loaded together ({@see TaskReferenceLookupInterface}) and each one is asked once per call. Stateless
 * (FrankenPHP worker mode): nothing outlives a call.
 *
 * A history row is given as its type, old value, new value, context and date.
 *
 * @phpstan-type HistoryRow array{0: TaskChangeType, 1: string|null, 2: string|null, 3: string|null, 4: DateTimeInterface}
 */
final readonly class TaskRelationAccess
{
    /** Seconds between a dependency and the history row of its creation (two clock reads of one write). */
    private const SAME_WRITE = 1;

    public function __construct(
        private TaskBoardResourceAccessChecker $access,
        private ?TaskReferenceLookupInterface $lookup = null,
        private ?TaskBoardTenantContext $tenantContext = null,
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the host's decision of many tasks at once (`security.access_batch`).
        private ?TaskAccessDeciders $deciders = null,
    ) {
    }

    /**
     * The dependencies whose both ends may be named: an end in `$shownIds` (the tasks the page is about) or one
     * `$visible` accepts, asked once per task.
     *
     * @param iterable<TaskDependency> $dependencies
     * @param list<string> $shownIds
     * @param Closure(Task): bool $visible
     *
     * @return list<TaskDependency>
     */
    public static function filter(iterable $dependencies, array $shownIds, Closure $visible): array
    {
        $kept    = [];
        $decided = [];
        foreach ($dependencies as $dependency) {
            foreach ([$dependency->getSourceTask(), $dependency->getTargetTask()] as $end) {
                if (!in_array($end->getId(), $shownIds, true) && !($decided[$end->getId()] ??= $visible($end))) {
                    continue 2;
                }
            }
            $kept[] = $dependency;
        }

        return $kept;
    }

    /**
     * Whether nothing hides a task from `$user`: no tenancy, a default rule that opens every board to them, no listener
     * of the two access events and no host hook (`security.access_batch`). Then every stored name may be shown as it
     * always was.
     */
    public function seesEverything(object $user): bool
    {
        if ($this->tenantContext?->isEnabled() === true || $this->access->taskListenersMayDecide() || $this->deciders?->hasHook() === true) {
            return false;
        }
        $reach = $this->access->defaultBoardReach($user);

        return $reach->all && !$reach->listenersMayGrant;
    }

    /**
     * Whether `$user` may read a task, for the many tasks of one page: the board's decision is taken once per board.
     * Build it per call, for tasks already loaded (else {@see self::readable()}).
     *
     * @return Closure(Task): bool
     */
    public function decider(object $user): Closure
    {
        $visible = $this->access->taskViewDecider($user, $this->access->boardViewDecider($user));
        $owned   = [];

        return function (Task $task) use ($user, $visible, &$owned): bool {
            $board = $task->getBoard();
            if ($task->isTrashed() || $board->isTrashed()) {
                return false;
            }

            return ($owned[$board->getId()] ??= $this->tenantContext?->owns($board, $user) !== false) && $visible($task);
        };
    }

    /**
     * Whether `$user` may read a task, for everything one page shows: each task is asked once, at the first use. The
     * tasks whose members are not read yet are loaded together first. When nothing hides a task from them, nothing is
     * loaded nor asked. Since 3.35.0 the host's hook (`security.access_batch`) decides the tasks of each board together.
     *
     * @param iterable<Task> $tasks the tasks the page may show
     *
     * @return Closure(Task): bool
     */
    public function reader(object $user, iterable $tasks): Closure
    {
        if ($this->seesEverything($user)) {
            return static fn (Task $task): bool => true;
        }
        $byId = [];
        foreach ($tasks as $task) {
            $byId[$task->getId()] = $task;
        }
        $decided = $this->decidedByHook($user, $byId);
        $ids     = [];
        foreach ($byId as $id => $task) {
            $members = $task->getMembers();
            if (!isset($decided[$id]) && $members instanceof PersistentCollection && !$members->isInitialized()) {
                $ids[] = $task->getId();
            }
        }
        if ($ids !== []) {
            $this->lookup?->load($ids);
        }
        $visible = $this->decider($user);

        return static function (Task $task) use ($visible, &$decided): bool {
            return $decided[$task->getId()] ??= $visible($task);
        };
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): {@see self::reader()} for a page that knows the live tasks of `$board` by id only
     * (`$ids`: the previous / next steps) and holds a few of them (`$tasks`). The closure takes a task or one of the ids;
     * any other id is not readable. Each task is asked once.
     *
     * The ids are decided without loading a task when one decision covers them: the host's hook, or the board's own
     * decision when no TASK_ACCESS_CHECK listener could answer for a single task. Else (such a listener without the hook,
     * or a person who may read some tasks of a board they may not open) the tasks are loaded together and asked.
     *
     * @param list<string> $ids
     * @param iterable<Task> $tasks
     *
     * @return Closure(string|Task): bool
     */
    public function boardReader(object $user, TaskBoard $board, array $ids, iterable $tasks): Closure
    {
        if ($this->seesEverything($user)) {
            return static fn (Task|string $task): bool => true;
        }
        $owned   = $this->tenantContext?->owns($board, $user) !== false;
        $decided = $owned ? $this->deciders?->viewIds($user, $board, $ids) : array_fill_keys($ids, false);
        if ($decided === null && !$this->access->taskListenersMayDecide() && $this->access->canViewBoard($user, $board)) {
            $decided = array_fill_keys($ids, true);
        }
        if ($decided === null) {
            $visible = $this->decider($user);
            $decided = array_map($visible, $this->lookup?->load($ids) ?? []);
        }
        $others = [];
        foreach ($tasks as $task) {
            if (!isset($decided[$task->getId()])) {
                $others[] = $task;
            }
        }
        $reader = $this->reader($user, $others);

        return static fn (Task|string $task): bool => $task instanceof Task ? $decided[$task->getId()] ?? $reader($task) : $decided[$task] ?? false;
    }

    /**
     * The tasks of `$others` that `$user` may read, by id. Loads them together first.
     *
     * @param iterable<Task> $others
     *
     * @return array<string, Task>
     */
    public function readable(object $user, iterable $others): array
    {
        $tasks = [];
        foreach ($others as $other) {
            $tasks[$other->getId()] = $other;
        }

        return $this->decide($user, $tasks);
    }

    /**
     * Whether `$user` may act on this dependency of `$task`: false for an id the task does not have and for one whose
     * other end they may not read (the same answer).
     */
    public function mayName(Task $task, string $dependencyId, object $user): bool
    {
        foreach (self::dependenciesOf($task) as $dependency) {
            if ($dependency->getId() === $dependencyId) {
                return $this->readable($user, [self::otherEnd($dependency, $task)]) !== [];
            }
        }

        return false;
    }

    /**
     * The other tasks the page of `$task` shows to `$user`: its dependencies and its history rows. Without a user
     * nothing is named. `$reader` is the page's {@see self::reader()}: a task it was asked about is not asked again.
     *
     * @param Closure(Task): bool|null $reader
     */
    public function of(Task $task, ?object $user, ?Closure $reader = null): TaskRelations
    {
        $rows = [];
        foreach ($task->getChangeHistory() as $entry) {
            $rows[$entry->getId()] = [$entry->getChangeType(), $entry->getOldValue(), $entry->getNewValue(), $entry->getContext(), $entry->getCreatedAt()];
        }
        $others = [];
        foreach (self::dependenciesOf($task) as $dependency) {
            $other                   = self::otherEnd($dependency, $task);
            $others[$other->getId()] = $other;
        }
        $readable = $user === null ? [] : $this->decide($user, $others, self::idsIn($rows), $reader);

        $dependencies = [];
        foreach (self::filter(self::dependenciesOf($task), [$task->getId()], static fn (Task $end): bool => isset($readable[$end->getId()])) as $dependency) {
            $incoming       = $dependency->getSourceTask()->getId() !== $task->getId();
            $dependencies[] = new TaskRelationRow($dependency, self::otherEnd($dependency, $task), $dependency->getDependencyType()->relation($incoming));
        }

        return new TaskRelations($task->getId(), $dependencies, $this->references($task, $user, $rows, $readable));
    }

    /**
     * What the history rows of `$task` that name another task show to `$user`, by the key of the row; the other rows
     * are left out.
     *
     * @param array<string, HistoryRow> $rows
     *
     * @return array<string, TaskHistoryReference>
     */
    public function history(Task $task, object $user, array $rows): array
    {
        $others = [];
        foreach ($rows as [$type, , , $context]) {
            // A row written before 3.34.1 is looked for among the dependencies the task has now.
            if ($type === TaskChangeType::DependencyAdded && TaskReferenceContext::newTaskId($type, $context) === null) {
                foreach ($task->getOutgoingDependencies() as $dependency) {
                    $others[$dependency->getTargetTask()->getId()] = $dependency->getTargetTask();
                }

                break;
            }
        }

        return $this->references($task, $user, $rows, $this->decide($user, $others, self::idsIn($rows)));
    }

    /**
     * @param array<string, HistoryRow> $rows
     * @param array<string, Task> $readable
     *
     * @return array<string, TaskHistoryReference>
     */
    private function references(Task $task, ?object $user, array $rows, array $readable): array
    {
        $everything = null;
        $references = [];
        foreach ($rows as $key => [$type, $old, $new, $context, $at]) {
            if (!TaskReferenceContext::names($type)) {
                continue;
            }
            $everything ??= $user !== null && $this->seesEverything($user);
            $oldTask = $readable[TaskReferenceContext::oldTaskId($type, $context) ?? ''] ?? null;
            $newId   = TaskReferenceContext::newTaskId($type, $context);
            $newTask = $readable[$newId ?? ''] ?? null;
            if ($type === TaskChangeType::DependencyAdded && $newId === null) {
                $newTask = $this->addedTask($task, $new, TaskReferenceContext::relation($context), $at, $readable);
            }
            $oldName = $old === null ? null : self::name($type, $oldTask) ?? ($everything ? $old : null);
            $newName = $new === null ? null : self::name($type, $newTask) ?? ($everything ? $new : null);

            $references[$key] = new TaskHistoryReference(
                $oldName,
                $old !== null && $oldName === null,
                $newName,
                $new !== null && $newName === null,
                TaskReferenceContext::relation($context),
                match ($type) {
                    TaskChangeType::Parent     => TaskReferenceContext::parent(null, $newTask),
                    TaskChangeType::Duplicated => $oldName === null ? null : $context,
                    default                    => TaskReferenceContext::relation($context),
                },
            );
        }

        return $references;
    }

    /**
     * The task of a "dependency added" row written before 3.34.1 (it holds only a title): the other end of the one
     * dependency the task still has with that relation, that title and that moment. None, or more than one: null.
     *
     * @param array<string, Task> $readable
     */
    private function addedTask(Task $task, ?string $title, ?string $relation, DateTimeInterface $at, array $readable): ?Task
    {
        $found = [];
        foreach ($task->getOutgoingDependencies() as $dependency) {
            $other = $dependency->getTargetTask();
            if ($dependency->getDependencyType()->relation() === $relation && $other->getTitle() === $title && abs($dependency->getCreatedAt()->getTimestamp() - $at->getTimestamp()) <= self::SAME_WRITE) {
                $found[] = $other;
            }
        }

        return count($found) === 1 ? $readable[$found[0]->getId()] ?? null : null;
    }

    /**
     * Loads the tasks together (those of `$ids` too) and keeps the ones `$user` may read.
     *
     * @param array<string, Task> $tasks by id
     * @param list<string> $ids
     * @param Closure(Task): bool|null $reader
     *
     * @return array<string, Task>
     */
    private function decide(object $user, array $tasks, array $ids = [], ?Closure $reader = null): array
    {
        foreach ($tasks as $task) {
            $ids[] = $task->getId();
        }
        if ($ids === []) {
            return [];
        }
        $loaded = ($this->lookup?->load($ids) ?? []) + $tasks;
        // Since 3.35.0: the host's hook decides them together, instead of one event per task the page did not ask about.
        $visible  = !$reader instanceof Closure || $this->deciders?->hasHook() === true ? $this->reader($user, $loaded) : $reader;
        $readable = [];
        foreach ($loaded as $id => $task) {
            if (!$task->isTrashed() && !$task->getBoard()->isTrashed() && $visible($task)) {
                $readable[$id] = $task;
            }
        }

        return $readable;
    }

    /**
     * Since 3.35.0: what the host's hook answers for the live tasks of the boards `$user` may view, one call per board
     * (and 500 tasks); the other tasks are left out.
     *
     * @param array<string, Task> $tasks by id
     *
     * @return array<string, bool>
     */
    private function decidedByHook(object $user, array $tasks): array
    {
        if ($this->deciders?->hasHook() !== true) {
            return [];
        }
        $boards = [];
        $ids    = [];
        foreach ($tasks as $task) {
            $board = $task->getBoard();
            if (!$task->isTrashed() && !$board->isTrashed()) {
                $boards[$board->getId()] = $board;
                $ids[$board->getId()][]  = $task->getId();
            }
        }
        $decided = [];
        foreach ($boards as $id => $board) {
            $decided += $this->tenantContext?->owns($board, $user) === false ? [] : $this->deciders->viewIds($user, $board, $ids[$id]) ?? [];
        }

        return $decided;
    }

    /**
     * @param array<string, HistoryRow> $rows
     *
     * @return list<string>
     */
    private static function idsIn(array $rows): array
    {
        $ids = [];
        foreach ($rows as [$type, , , $context]) {
            foreach ([TaskReferenceContext::oldTaskId($type, $context), TaskReferenceContext::newTaskId($type, $context)] as $id) {
                if ($id !== null) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /** The name a row shows for a task: its title; a copy's source by its number when it has one, as the row stored it. */
    private static function name(TaskChangeType $type, ?Task $task): ?string
    {
        return $type === TaskChangeType::Duplicated && $task?->getNumber() !== null ? '#' . $task->getNumber() : $task?->getTitle();
    }

    /** @return list<TaskDependency> the task's own first, then those that point at it */
    private static function dependenciesOf(Task $task): array
    {
        return [...$task->getOutgoingDependencies()->getValues(), ...$task->getIncomingDependencies()->getValues()];
    }

    private static function otherEnd(TaskDependency $dependency, Task $task): Task
    {
        return $dependency->getSourceTask()->getId() === $task->getId() ? $dependency->getTargetTask() : $dependency->getSourceTask();
    }
}
