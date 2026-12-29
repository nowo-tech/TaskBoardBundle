<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Dto\TaskColumnNavigation;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Event\AbstractTaskEvent;
use Nowo\TaskBoardBundle\Event\TaskArchivedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskCompletedEvent;
use Nowo\TaskBoardBundle\Event\TaskCreatedEvent;
use Nowo\TaskBoardBundle\Event\TaskMovedEvent;
use Nowo\TaskBoardBundle\Event\TaskReopenedEvent;
use Nowo\TaskBoardBundle\Event\TaskRestoredEvent;
use Nowo\TaskBoardBundle\Event\TaskStatusChangedEvent;
use Nowo\TaskBoardBundle\Event\TaskUpdatedEvent;
use Nowo\TaskBoardBundle\Exception\ColumnNotFoundException;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\InvalidTaskScheduleException;
use Nowo\TaskBoardBundle\Exception\TaskChangedException;
use Nowo\TaskBoardBundle\Exception\TaskReopenRefusedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldRefusedException;
use Nowo\TaskBoardBundle\Port\Internal\SyncLimitCheckerInterface;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Support\TaskContentDigest;
use Nowo\TaskBoardBundle\Sync\Hook\LimitRefusal;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface;
use Nowo\TaskBoardBundle\Transition\TransitionCheck;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionFieldKind;
use Nowo\TaskBoardBundle\Transition\TransitionFields;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\Tree\TaskTreeLimits;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\Tree\TaskTreeStoreInterface;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function count;
use function hash_equals;
use function in_array;
use function mb_strlen;
use function sprintf;
use function trim;

use const DATE_ATOM;

/**
 * Creates and updates tasks on a board; after each saved write it dispatches the task events (since 1.10:
 * {@see TaskBoardEvents::TASK_CREATED}, TASK_UPDATED, TASK_MOVED, TASK_COMPLETED, TASK_REOPENED; since 2.10.0 TASK_ARCHIVED and
 * TASK_RESTORED).
 */
final readonly class TaskManager implements TaskManagerInterface
{
    /**
     * @param EventDispatcherInterface|null $eventDispatcher Dispatches the task events (none: no events)
     */
    public function __construct(
        private TaskRepositoryInterface $taskRepository,
        private TaskChangeRecorder $changeRecorder,
        private ?EventDispatcherInterface $eventDispatcher = null,
        // Since 1.29.0 (audit HN-M1): the host's limit, asked when a move reopens a completed task.
        private ?SyncLimitCheckerInterface $limits = null,
        // Since 2.16.0 (spec 234, FR-014): asked before a task enters a column; none: every move is allowed.
        private ?ColumnTransitionPolicyInterface $transitions = null,
        // Since 2.20.0 (Beacon spec 234, T004): `max_subtask_depth`, checked on the parent's rows locked in the store.
        private ?TaskTreeStoreInterface $tree = null,
        private TaskTreeLimits $treeLimits = new TaskTreeLimits(),
        // Since 2.21.0 (Beacon spec 239, FR-013): the fixed lock order of a move's rows; none: written as before.
        private ?OrderedRowLockInterface $rowLock = null,
        // Since 3.0.0 (audit ZAS-1 / ZAS-2): TaskBoard rows the application's manager holds are read again by id at
        // each write entry (none: a service built by hand works on the rows it is given, as in 2.x).
        private ?TaskBoardEntityManager $rows = null,
        // Since 3.27.0 (Beacon minor B): the fields a transition requires (none: no transition requires any).
        private ?TransitionFields $transitionFields = null,
    ) {
    }

    /**
     * @param string|null $context since 2.3.0 (spec 215): why the task is created, kept on its "created" history row (e.g.
     *                             "recurring"), for a host's history label
     * @param ColumnTransitionVia|null $via since 2.16.0 (spec 234): how the task enters its first column, for the column
     *                                      transition policy; null: a person in the board UI (`web`, `create`)
     * @param TransitionInput|null $input since 3.27.0: the reason and custom field values the first column's transition
     *                                    requires, written with the task (the reason as its first comment)
     *
     * @throws ColumnTransitionRefusedException since 2.16.0, when the policy refuses the column (since 3.27.0 also
     *                                          `STATUS_FIELDS_REQUIRED` when a required field is empty): nothing is created
     * @throws TaskTreeRefusedException since 2.20.0, `too_deep` when the new subtask would be deeper than
     *                                  `max_subtask_depth` (`conflict` when a concurrent tree change held the parent's rows):
     *                                  nothing is created
     */
    public function create(TaskBoard $board, TaskFormData $data, object $creator, ?Task $parent = null, ?string $context = null, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): Task
    {
        $board  = $this->own($board);
        $parent = $parent instanceof Task ? $this->own($parent) : null;
        $input ??= TransitionInput::none();
        $via ??= ColumnTransitionVia::web(ColumnTransitionVia::OP_CREATE);
        $column = $this->resolveColumn($board, $data->columnId);
        $lock   = $this->rowLock;
        // Since 3.27.0 (audit ZQC M2): inside a caller's transaction the column's row is locked before anything else is
        // read here, so the count and the position the create reads after it are as committed when the caller has read
        // nothing yet (the bundle's callers lock it as their unit's first statement).
        if ($column instanceof BoardColumn && $lock instanceof OrderedRowLockInterface && $lock instanceof ColumnTaskCountInterface && $lock->inTransaction()) {
            $lock->lockColumns([$column->getId()]);
        }
        $required = [];
        if ($column instanceof BoardColumn) {
            // Before anything is locked: a refused column costs no transaction.
            $required = $this->assertTransition($board, null, $column, $creator, $via, $data->tags, $input);
        }
        if ($parent instanceof Task && $this->treeLimits->maxSubtaskDepth !== null) {
            if (!$this->tree instanceof TaskTreeStoreInterface) {
                // No store (a hand-built manager): the loaded tree decides.
                if (!$this->treeLimits->allowsChildOf($parent)) {
                    throw TaskTreeRefusedException::tooDeep();
                }

                return $this->createTask($board, $data, $creator, $parent, $context, $via, $input, null, $required);
            }

            $tree = $this->tree;

            // The parent's path locked, as a parent change locks it: a concurrent move cannot take it deeper meanwhile.
            // @igor-ignore - The closure runs once, now, inside transactional(); the stateless store keeps no reference to it.
            return $this->held(fn (): Task => $tree->transactional(function () use ($board, $data, $creator, $parent, $context, $via, $input, $column): Task {
                // Since 2.21.0 (Beacon spec 239, audit SF-D1): the column the subtask enters first, as every write that puts
                // a task in a column (the fixed order: columns, then tasks). Since 3.27.0 its row only, by primary key, and
                // its next position and task count read after that lock without one: the INSERT that follows goes into
                // the column's range, where a locking read would have taken gap locks (MySQL / MariaDB).
                $locked = $this->lockedColumnEntry($column);
                $this->assertSubtaskDepth($this->lockedDepth($parent->getId()) + 1);

                return $this->createTask($board, $data, $creator, $parent, $context, $via, $input, $locked);
            }));
        }
        if ($column instanceof BoardColumn && $lock instanceof OrderedRowLockInterface && $lock instanceof ColumnTaskCountInterface) {
            // Since 3.27.0 (Beacon minor B): the column's row locked, then the policy and the required fields asked again
            // on the column as committed (its task count), in one transaction with the insert; the events after it.
            // @igor-ignore - The closure runs once, now, inside transactional(); the stateless lock keeps no reference to it.
            return $this->held(fn (): Task => $lock->transactional(fn (): Task => $this->createTask($board, $data, $creator, $parent, $context, $via, $input, $this->lockedColumnEntry($column))));
        }

        return $this->createTask($board, $data, $creator, $parent, $context, $via, $input, null, $required);
    }

    /**
     * Since 2.20.0: the depth of a task as committed (its ancestors, each locked), stopping one level past the limit.
     */
    private function lockedDepth(string $taskId): int
    {
        $limit = $this->treeLimits->maxDepth();
        $depth = 0;
        for ($node = $this->tree?->lockedNode($taskId); $node?->parentId !== null && $depth <= $limit; $node = $this->tree?->lockedNode($node->parentId)) {
            ++$depth;
        }

        return $depth;
    }

    /**
     * @throws TaskTreeRefusedException
     */
    private function assertSubtaskDepth(int $depth): void
    {
        if (!$this->treeLimits->allows($depth)) {
            throw TaskTreeRefusedException::tooDeep();
        }
    }

    /**
     * Since 3.27.0 (Beacon minor B; before, 2.21.0 audit SF-D1 locked the column's tasks too): inside a transaction, the
     * column's row locked by primary key, then the column's next free position and its task count read as committed,
     * without a lock: every write that adds a task to the column holds that row until it commits, so nothing enters it
     * meanwhile, and as the transaction's first plain read it sees every such write committed before the lock. The
     * create then inserts into the column: no locking read of the column's tasks before that insert (MySQL / MariaDB gap
     * locks). Null without a column or the lock service (the position is then read as before, and the policy asked once).
     *
     * @return array{position: int, count: int}|null
     */
    private function lockedColumnEntry(?BoardColumn $column): ?array
    {
        $lock = $this->rowLock;
        if (!$column instanceof BoardColumn || !$lock instanceof OrderedRowLockInterface || !$lock instanceof ColumnTaskCountInterface) {
            return null;
        }
        $lock->lockColumns([$column->getId()]);

        return ['position' => $lock->columnNextPosition($column->getId()), 'count' => $lock->columnTaskCount($column->getId())];
    }

    /**
     * @param array{position: int, count: int}|null $locked from {@see self::lockedColumnEntry()}: the column as committed
     *                                                      under its lock, where the policy and the required fields are
     *                                                      asked again; null: no lock (asked once, by the caller)
     * @param list<TransitionField> $required what the caller's check found the transition requires (without `$locked`)
     */
    private function createTask(TaskBoard $board, TaskFormData $data, object $creator, ?Task $parent, ?string $context, ColumnTransitionVia $via, TransitionInput $input, ?array $locked = null, array $required = []): Task
    {
        $column = $this->resolveColumn($board, $data->columnId);
        if ($column instanceof BoardColumn && $locked !== null) {
            $required = $this->assertTransition($board, null, $column, $creator, $via, $data->tags, $input, $locked['count']);
        }

        $task = new Task(
            board: $board,
            title: $data->title,
            creator: $creator,
            column: $column,
            parent: $parent,
            description: $data->description,
            priority: $data->priority,
            position: $locked['position'] ?? $this->nextPosition($board, $column),
            estimatedMinutes: $data->estimatedMinutes,
            dueAt: $data->dueAt,
            tags: $data->tags,
        );
        $task->setColor($data->color);
        $task->setStartAt($data->startAt);

        $this->changeRecorder->recordCreated($task, $creator, $context);
        $this->taskRepository->save($task);
        // Since 3.27.0: what the first column's transition required (only that, audit ZQC M1), in the same unit as the task.
        $this->transitionFields?->write($task, $input, $creator, $required);
        $this->dispatch(new TaskCreatedEvent($task, $creator), TaskBoardEvents::TASK_CREATED);

        return $task;
    }

    /**
     * Since 2.2.1: a column change here is a move, as {@see moveToColumn()}: the host's limit is asked before anything changes,
     * the task goes to the end of its new column, the completion follows the column and TASK_COMPLETED / TASK_REOPENED fire
     * once. A caller that already moved the task passes its current column, so nothing moves twice.
     *
     * @param ColumnTransitionVia|null $via since 2.16.0: how a column change happens; null: a person in the board UI (`web`)
     * @param TransitionInput|null $input since 3.27.0: what a column change's transition requires, written in the same unit
     *
     * @throws TaskReopenRefusedException when the column change would reopen a completed task over the host's limit: nothing changes
     * @throws ColumnNotFoundException since 2.2.1, when `columnId` is not a column of the task's board: nothing changes
     * @throws TaskTreeRefusedException since 2.21.0, `conflict` when a column change finds the task changed meanwhile: nothing changes
     * @throws TaskChangedException since 2.31.0, when `$data->baseDigest` is set and someone saved the task's content since the
     *                              form was built: nothing changes
     * @throws ColumnTransitionRefusedException since 2.16.0, when the column transition policy refuses the column change, or
     *                                          (audit PC-L2) the new tags of a task that stays in its column (operation
     *                                          `retag`): nothing changes
     */
    public function update(Task $task, TaskFormData $data, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): void
    {
        $task = $this->own($task);
        $input ??= TransitionInput::none();
        $oldTitle            = $task->getTitle();
        $oldDescription      = $task->getDescription();
        $oldPriority         = $task->getPriority();
        $oldColumn           = $task->getColumn();
        $oldEstimatedMinutes = $task->getEstimatedMinutes();
        $oldDueAt            = $task->getDueAt();
        $oldTags             = $task->getTags();
        $oldColor            = $task->getColor();
        $oldStartAt          = $task->getStartAt();
        $wasCompleted        = $task->isCompleted();
        $checked             = self::checked($task);

        // Since 2.2.1 (audit IB-L1): data from fromTask() without a column keeps the task's own, even none: never a move.
        $newColumn = $data->keepsColumn && ($data->columnId === null || $data->columnId === '')
            ? $oldColumn
            : $this->resolveColumn($task->getBoard(), $data->columnId);
        // Since 2.2.1: a column that is not the board's is refused, as by move(), instead of leaving the task without one.
        if ($data->columnId !== null && $data->columnId !== '' && !$newColumn instanceof BoardColumn) {
            throw ColumnNotFoundException::forBoard($data->columnId, $task->getBoard()->getId());
        }
        $moves   = $oldColumn?->getId() !== $newColumn?->getId();
        $columns = $this->orderedColumns($task->getBoard());
        // Since 2.16.0 (audit PC-L2): new tags on a task that stays in its column are asked too (operation `retag`).
        if (!$moves && $newColumn instanceof BoardColumn && $data->tags !== $oldTags) {
            $this->assertTransition($task->getBoard(), $task, $newColumn, $user, $this->retag($via), $data->tags);
        }
        if ($moves) {
            if ($newColumn instanceof BoardColumn) {
                $this->assertTransition($task->getBoard(), $task, $newColumn, $user, $via ?? ColumnTransitionVia::web(), $data->tags, $input);
            }
            $this->assertReopenAllowed($task, $newColumn, $columns);
        }

        // @igor-ignore - The closure runs once, now (inside transactional() or directly), and is never stored.
        $write = function () use ($task, $data, $user, $moves, $newColumn, $columns, $oldTitle, $oldDescription, $oldPriority, $oldColumn, $oldEstimatedMinutes, $oldStartAt, $oldDueAt, $oldTags, $oldColor, $wasCompleted): void {
            // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
            $task
                ->setTitle($data->title)
                ->setDescription($data->description)
                ->setPriority($data->priority)
                ->setColumn($newColumn)
                ->setEstimatedMinutes($data->estimatedMinutes)
                ->setDueAt($data->dueAt)
                ->setTags($data->tags)
                ->setColor($data->color)
                ->setStartAt($data->startAt);
            if ($moves) {
                $this->syncCompletionForColumn($task, $newColumn, $columns);
            }

            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Title, $oldTitle, $data->title);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Description, $oldDescription, $data->description);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Priority, $oldPriority, $data->priority);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Column, $oldColumn, $newColumn);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::EstimatedMinutes, $oldEstimatedMinutes, $data->estimatedMinutes);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::StartDate, $oldStartAt, $data->startAt);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::DueDate, $oldDueAt, $data->dueAt);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Tags, $oldTags, $task->getTags());
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Color, $oldColor, $task->getColor());
            if ($wasCompleted !== $task->isCompleted()) {
                $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Completed, $wasCompleted, $task->isCompleted());
            }

            $this->taskRepository->save($task);
        };
        // Since 2.21.0 (Beacon spec 239, FR-013, audits SF-L1 / SF-L3): a column change locks the column, reads it and the
        // task as committed, and takes the next free position from there, as a move does.
        // Since 3.27.0 (Beacon minor B): the reason the transition took, for TASK_STATUS_CHANGED.
        $reason = null;
        // @igor-ignore - The closure runs once, now (inside transactional() or directly), and is never stored.
        $save = function () use ($moves, $task, $newColumn, $checked, $write, $user, $via, $data, $input, &$reason): void {
            if ($moves) {
                // @igor-ignore - The closure runs once, now (inside transactional() or directly), and is never stored.
                $this->lockedColumnWrite($task, $newColumn, $checked, $newColumn instanceof BoardColumn, $newColumn instanceof BoardColumn, function (array $siblings, int $next) use ($task, $newColumn, $write, $user, $via, $data, $input, &$reason): void {
                    $required = [];
                    if ($newColumn instanceof BoardColumn) {
                        // Since 3.27.0: asked again on the column as committed, under its lock (audit ZQC: `locked` only
                        // when a lock was taken; a hand-built manager reads the column without one).
                        $required = $this->assertTransition($task->getBoard(), $task, $newColumn, $user, $via ?? ColumnTransitionVia::web(), $data->tags, $input, $this->rowLock instanceof OrderedRowLockInterface ? count($siblings) : null);
                        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
                        $task->setPosition($next);
                    }
                    $write();
                    $reason = $this->transitionFields?->write($task, $input, $user, $required);
                });
            } else {
                $write();
            }
        };
        // Since 2.31.0 (REQ-RUNTIME-003 rule 4): the edit form's content digest, then the revision under the row lock.
        $this->held(fn () => $this->atBaseContent($task, $data->baseDigest, $moves ? $newColumn : null, $save));

        $changed = array_keys(array_filter([
            'title'            => $oldTitle !== $task->getTitle(),
            'description'      => $oldDescription !== $task->getDescription(),
            'priority'         => $oldPriority !== $task->getPriority(),
            'column'           => $oldColumn?->getId() !== $newColumn?->getId(),
            'estimatedMinutes' => $oldEstimatedMinutes !== $task->getEstimatedMinutes(),
            'startAt'          => $oldStartAt?->format(DATE_ATOM) !== $task->getStartAt()?->format(DATE_ATOM),
            'dueAt'            => $oldDueAt?->format(DATE_ATOM) !== $task->getDueAt()?->format(DATE_ATOM),
            'tags'             => $oldTags !== $task->getTags(),
            'color'            => $oldColor !== $task->getColor(),
        ]));
        if ($changed !== []) {
            $previous = ['title' => $oldTitle, 'description' => $oldDescription, 'priority' => $oldPriority, 'column' => $oldColumn, 'estimatedMinutes' => $oldEstimatedMinutes, 'startAt' => $oldStartAt, 'dueAt' => $oldDueAt, 'tags' => $oldTags, 'color' => $oldColor];
            $this->dispatch(new TaskUpdatedEvent($task, $user, $changed, array_intersect_key($previous, array_flip($changed))), TaskBoardEvents::TASK_UPDATED);
        }
        if ($moves) {
            $this->dispatch(new TaskMovedEvent($task, $user, $oldColumn, $newColumn), TaskBoardEvents::TASK_MOVED);
            $this->dispatchStatusChanged($task, $oldColumn, $newColumn, $user, $via ?? ColumnTransitionVia::web(), $reason);
        }
        $this->dispatchCompletion($task, $user, $wasCompleted);
    }

    /**
     * Since 2.1.0 (spec 214, FR-026): changes only the dates, with the history and the event of the task form. The dates are
     * days: a task imported with a time keeps its time of day, and a date that did not change stays exactly as stored.
     *
     * @throws InvalidTaskScheduleException when the start is after the due date
     */
    public function reschedule(Task $task, ?DateTimeImmutable $startAt, ?DateTimeImmutable $dueAt, object $user): void
    {
        $task = $this->own($task);
        if ($startAt instanceof DateTimeImmutable && $dueAt instanceof DateTimeImmutable && $startAt->format('Y-m-d') > $dueAt->format('Y-m-d')) {
            throw new InvalidTaskScheduleException('The start date is after the due date.');
        }

        $oldStartAt = $task->getStartAt();
        $oldDueAt   = $task->getDueAt();
        $newStartAt = $this->onDay($oldStartAt, $startAt);
        $newDueAt   = $this->onDay($oldDueAt, $dueAt);

        $changed = array_keys(array_filter([
            'startAt' => $oldStartAt?->format(DATE_ATOM) !== $newStartAt?->format(DATE_ATOM),
            'dueAt'   => $oldDueAt?->format(DATE_ATOM) !== $newDueAt?->format(DATE_ATOM),
        ]));
        if ($changed === []) {
            return;
        }

        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
        $task->setStartAt($newStartAt)->setDueAt($newDueAt);
        $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::StartDate, $oldStartAt, $newStartAt);
        $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::DueDate, $oldDueAt, $newDueAt);
        $this->taskRepository->save($task);
        $this->dispatch(new TaskUpdatedEvent($task, $user, $changed, array_intersect_key(['startAt' => $oldStartAt, 'dueAt' => $oldDueAt], array_flip($changed))), TaskBoardEvents::TASK_UPDATED);
    }

    /** `$day` at the time of day of `$current`; midnight when there was no date. */
    private function onDay(?DateTimeImmutable $current, ?DateTimeImmutable $day): ?DateTimeImmutable
    {
        if (!$day instanceof DateTimeImmutable) {
            return null;
        }
        if (!$current instanceof DateTimeImmutable) {
            return $day->setTime(0, 0);
        }

        return $current->setDate((int) $day->format('Y'), (int) $day->format('n'), (int) $day->format('j'));
    }

    public function updatePriority(Task $task, TaskPriority $priority, object $user): void
    {
        $task        = $this->own($task);
        $oldPriority = $task->getPriority();
        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
        $task->setPriority($priority);
        $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Priority, $oldPriority, $priority);
        $this->taskRepository->save($task);
        if ($oldPriority !== $priority) {
            $this->dispatch(new TaskUpdatedEvent($task, $user, ['priority'], ['priority' => $oldPriority]), TaskBoardEvents::TASK_UPDATED);
        }
    }

    /**
     * Since 2.3.0 (spec 216, FR-013): adds one tag, with the history and the TASK_UPDATED of the task form (its old tags in
     * the event). False when the tag is empty or already there.
     *
     * @param ColumnTransitionVia|null $via since 2.16.0: who tags it, for the column transition policy (operation `retag`);
     *                                      null: a person in the board UI (`web`)
     *
     * @throws InvalidArgumentException since audit IC-L3, the task form's rules: a tag over {@see TaskConstraints::TAG_MAX}
     *                                  characters, or a task that already has {@see TaskConstraints::TAGS_MAX} tags
     * @throws ColumnTransitionRefusedException since 2.16.0 (audit PC-L2), when the policy refuses the new tags: nothing changes
     */
    public function addTag(Task $task, string $tag, object $user, ?ColumnTransitionVia $via = null): bool
    {
        $task    = $this->own($task);
        $tag     = trim($tag);
        $oldTags = $task->getTags();
        if ($tag === '' || in_array($tag, $oldTags, true)) {
            return false;
        }
        if (mb_strlen($tag) > TaskConstraints::TAG_MAX) {
            throw new InvalidArgumentException(sprintf('A tag has at most %d characters.', TaskConstraints::TAG_MAX));
        }
        if (count($oldTags) >= TaskConstraints::TAGS_MAX) {
            throw new InvalidArgumentException(sprintf('A task has at most %d tags.', TaskConstraints::TAGS_MAX));
        }
        $column = $task->getColumn();
        if ($column instanceof BoardColumn) {
            // Since 2.16.0 (audit PC-L2): the column transition policy is asked about the new tags (operation `retag`).
            $this->assertTransition($task->getBoard(), $task, $column, $user, $this->retag($via), [...$oldTags, $tag]);
        }
        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-1); not service state.
        $task->setTags([...$oldTags, $tag]);
        $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Tags, $oldTags, $task->getTags());
        $this->taskRepository->save($task);
        $this->dispatch(new TaskUpdatedEvent($task, $user, ['tags'], ['tags' => $oldTags]), TaskBoardEvents::TASK_UPDATED);

        return true;
    }

    /**
     * Moves a task to a column at the given index and renumbers the target column (0..n-1) so
     * client-computed positions (e.g. drag & drop card counts) never collide with existing ones.
     *
     * Since 2.21.0 (Beacon spec 239, FR-013): in one transaction (or the caller's), the column's row locked first and the
     * column's tasks re-read as committed, so a move that waited for a concurrent one renumbers from that one's positions.
     * A copy of one of those tasks that is out of date is refreshed; one that is out of date and holds unsaved changes is
     * not (they would be lost) and the move is refused as a conflict, as it is when the task itself changed board, column,
     * archive or completion state meanwhile. Nothing is written then; try again.
     *
     * @throws ColumnNotFoundException when $columnId is not a column of the task's board
     * @throws TaskReopenRefusedException since 1.29.0, when the move would reopen a completed task over the host's limit
     * @throws TaskTreeRefusedException since 2.21.0, `conflict` (see above)
     */
    public function move(Task $task, ?string $columnId, int $position, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): void
    {
        $task = $this->own($task);
        $this->applyMove($task, $columnId, $position, $user, true, $via, $input);
    }

    /**
     * Since 3.27.0 (Beacon minor B): a move into another column asks the column transition policy and the required fields
     * twice: before anything changes, and inside the move's transaction once the column's row is locked and its tasks
     * (and the task) are read again as committed, with the column's task count; the custom field values the task holds
     * are read under their row locks. `$input` (the reason and the custom field values the transition requires) is
     * written in the same transaction, the reason as a comment, and reported on TASK_STATUS_CHANGED.
     */
    private function applyMove(Task $task, ?string $columnId, ?int $position, object $user, bool $renumberSiblings, ?ColumnTransitionVia $via, ?TransitionInput $input = null): void
    {
        $input ??= TransitionInput::none();
        $via ??= ColumnTransitionVia::web();
        $columns      = $this->orderedColumns($task->getBoard());
        $oldColumn    = $task->getColumn();
        $wasCompleted = $task->isCompleted();
        $checked      = self::checked($task);
        $column       = $this->resolveColumn($task->getBoard(), $columnId);

        if ($columnId !== null && $columnId !== '' && !$column instanceof BoardColumn) {
            throw ColumnNotFoundException::forBoard($columnId, $task->getBoard()->getId());
        }
        $enters = $column instanceof BoardColumn && $oldColumn?->getId() !== $column->getId();
        if ($enters) {
            $this->assertTransition($task->getBoard(), $task, $column, $user, $via, null, $input);
        }
        $this->assertReopenAllowed($task, $column, $columns);

        $reason = null;
        // The column's committed count needs its tasks under the lock; a hand-built manager (no lock service) reads them
        // only to renumber and gives the policy no count.
        $counted = $this->rowLock instanceof OrderedRowLockInterface;
        // The write is built here, not inside the arrow function below: an arrow function captures `$reason` by value.
        // @igor-ignore - The closure runs once, now (inside transactional() or directly), and is never stored.
        $write = function (array $siblings, int $next) use ($task, $column, $position, $renumberSiblings, $columns, $user, $oldColumn, $wasCompleted, $enters, $via, $input, $counted, &$reason): void {
            $required = [];
            if ($enters && $column instanceof BoardColumn) {
                $required = $this->assertTransition($task->getBoard(), $task, $column, $user, $via, null, $input, $counted ? count($siblings) : null);
            }
            // Since 3.34.0: a renumbered move is clamped to the column first (a drop "at the end" sends PHP_INT_MAX), so no
            // out-of-range position reaches the database when a sibling's save flushes.
            $at = $renumberSiblings && $position !== null ? max(0, min($position, count($siblings))) : ($position ?? $next);
            $task
                ->setColumn($column)
                ->setPosition($at);

            if ($renumberSiblings) {
                $this->renumberColumn($task, array_values($siblings), $at);
            }

            $this->syncCompletionForColumn($task, $column, $columns);
            $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Column, $oldColumn, $column);

            if ($wasCompleted !== $task->isCompleted()) {
                $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Completed, $wasCompleted, $task->isCompleted());
            }

            $this->taskRepository->save($task);
            if ($enters) {
                $reason = $this->transitionFields?->write($task, $input, $user, $required);
            }
        };
        $this->held(fn () => $this->lockedColumnWrite($task, $column, $checked, $renumberSiblings || ($enters && $counted), $position === null, $write));

        if ($oldColumn?->getId() !== $column?->getId()) {
            $this->dispatch(new TaskMovedEvent($task, $user, $oldColumn, $column), TaskBoardEvents::TASK_MOVED);
            $this->dispatchStatusChanged($task, $oldColumn, $column, $user, $via, $reason);
        }
        $this->dispatchCompletion($task, $user, $wasCompleted);
    }

    /**
     * Since 2.21.0 (Beacon spec 239, FR-013, audits SF-L1 / SF-L3 / SF-I2): runs a write that puts `$task` in `$column`
     * in one transaction. First the column's row is locked (every write that changes the column's tasks waits there),
     * then the column's tasks and `$task` are read as committed, each row locked (out-of-date copies refreshed). When
     * `$task` is no longer what the caller checked (`$checked`: its board, column, archive and completion state before the
     * checks), nothing is written: {@see TaskTreeRefusedException::conflict()}. `$write` gets the column's other tasks
     * (not archived) by position, and the column's next free position, both as committed. The caller dispatches the
     * events after it. Without a lock service (a hand-built manager) both come from a read without locks, as before, and
     * only when asked (`$needsSiblings`, `$needsNext`; otherwise none and 0).
     *
     * @param array{0: string, 1: string|null, 2: bool, 3: bool} $checked from {@see self::checked()}
     * @param Closure(list<Task>, int): void $write
     *
     * @throws TaskTreeRefusedException `conflict`
     */
    private function lockedColumnWrite(Task $task, ?BoardColumn $column, array $checked, bool $needsSiblings, bool $needsNext, Closure $write): void
    {
        if (!$this->rowLock instanceof OrderedRowLockInterface) {
            $write($needsSiblings ? $this->columnSiblings($task, $column) : [], $needsNext ? $this->nextPosition($task->getBoard(), $column) : 0);

            return;
        }
        $rowLock = $this->rowLock;
        // @igor-ignore - The closure runs once, now, inside transactional(); the stateless lock keeps no reference to it.
        $rowLock->transactional(static function () use ($rowLock, $task, $column, $checked, $write): void {
            if ($column instanceof BoardColumn) {
                $rowLock->lockColumns([$column->getId()]);
            }
            // The column's scan locks its tasks in id order (audit SF-I2: no separate lock of the siblings read before).
            $fresh = $rowLock->lockedColumnTasks($checked[0], $column?->getId(), [$task->getId()]);
            if (self::checked($task) !== $checked) {
                throw TaskTreeRefusedException::conflict();
            }
            $siblings = [];
            $next     = 0;
            foreach ($fresh as $candidate) {
                if ($candidate->getColumn()?->getId() !== $column?->getId() || $candidate->isArchived()) {
                    continue;
                }
                $next = max($next, $candidate->getPosition() + 1);
                if ($candidate->getId() !== $task->getId()) {
                    $siblings[] = $candidate;
                }
            }
            usort($siblings, static fn (Task $a, Task $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);
            $write($siblings, $next);
        });
    }

    /**
     * Since 2.31.0 (REQ-RUNTIME-003 rule 4): runs `$save` only while the task still has the content its edit form showed
     * (`$baseDigest`, {@see TaskContentDigest}). A loaded task whose content differs (someone else saved the title, the
     * description, a date…) is refused at once. Then the column the write enters and the task's row are locked (fixed
     * order) and the committed revision must still be the loaded one, so a save committed between this request's load and
     * its lock is refused too: of two people saving the same edit form, the second one is told, instead of silently
     * overwriting the first one's changes. Without a digest (null), or without the bundle's row lock, it runs as before.
     *
     * @throws TaskChangedException when the task changed (or was deleted) meanwhile: nothing is written
     */
    private function atBaseContent(Task $task, ?string $baseDigest, ?BoardColumn $column, Closure $save): void
    {
        if ($baseDigest === null || $baseDigest === '') {
            $save();

            return;
        }
        if (!hash_equals(TaskContentDigest::of($task), $baseDigest)) {
            throw new TaskChangedException($task->getRevision());
        }
        $rowLock = $this->rowLock;
        if (!$rowLock instanceof OrderedRowLockInterface || !$rowLock instanceof TaskRevisionLockInterface) {
            $save();

            return;
        }
        $loaded = $task->getRevision();
        // @igor-ignore - The closure runs once, now, inside transactional(); the stateless lock keeps no reference to it.
        $rowLock->transactional(static function () use ($rowLock, $task, $loaded, $column, $save): void {
            if ($column instanceof BoardColumn) {
                $rowLock->lockColumns([$column->getId()]);
            }
            $revision = $rowLock->lockedTaskRevision($task->getId());
            if ($revision !== $loaded) {
                throw new TaskChangedException($revision ?? 0);
            }
            $save();
        });
    }

    /**
     * What a move checks about its task: its board, column, archive and completion state.
     *
     * @return array{0: string, 1: string|null, 2: bool, 3: bool}
     */
    private static function checked(Task $task): array
    {
        return [$task->getBoard()->getId(), $task->getColumn()?->getId(), $task->isArchived(), $task->isCompleted()];
    }

    /**
     * Since 2.16.0 (spec 234): asks the column transition policy whether the task may enter `$to`, without changing
     * anything, for a caller that checks every item of a write before the first save (the Task API's bulk update). Staying
     * in its column is always allowed. `$tags`: the tags the write gives the task (null: its current ones). Since 3.27.0
     * the fields the transition requires are asked too, with `$input`.
     *
     * @param list<string>|null $tags
     *
     * @throws ColumnTransitionRefusedException
     */
    public function assertCanEnter(Task $task, BoardColumn $to, object $actor, ColumnTransitionVia $via, ?array $tags = null, ?TransitionInput $input = null): void
    {
        if ($task->getColumn()?->getId() !== $to->getId()) {
            $this->assertTransition($task->getBoard(), $task, $to, $actor, $via, $tags, $input);
        }
    }

    /**
     * Since 3.27.0 (Beacon minor B): what a task (null: one being created on `$board`) needs to enter `$to`, without
     * changing or locking anything: the fields the transition requires, the empty ones (the task's stored values count;
     * the reason never does), and the policy's decision now. The write asks both again under its locks.
     *
     * @param list<string>|null $tags the tags the task will have (null: its current ones)
     */
    public function checkTransition(TaskBoard $board, ?Task $task, BoardColumn $to, object $actor, ColumnTransitionVia $via, ?array $tags = null): TransitionCheck
    {
        $transition = $this->transition($board, $task, $to, $actor, $via, $tags, TransitionInput::none(), null);
        $decision   = $this->visibleDecision($this->transitions?->decide($transition) ?? ColumnTransitionDecision::allow(), $board);
        $required   = $this->transitionFields?->required($transition, $board) ?? [];
        $missing    = $this->transitionFields?->missing($required, TransitionInput::none(), $task, false) ?? [];
        // Audit ZQC: the fields only the policy names are asked for too (a form shows them; the write takes them).
        $named = $decision->requiresFields() ? $decision->fields : [];

        return new TransitionCheck(self::union($required, $named), self::union($missing, $named), $decision);
    }

    /**
     * Since 2.16.0 (spec 234, FR-014): asks the column transition policy before anything changes. Since 3.27.0 (Beacon
     * minor B) also the fields the transition requires (not for a retag: the task stays in its column), after the policy
     * (a full column is answered before empty fields), and, with `$toTaskCount` (the column's tasks as committed, the
     * moving task not counted), again inside the write's transaction under the column's lock.
     *
     * Since 3.27.0 (audit ZQC M1) `$input` may only fill the fields the transition requires (any other field, an empty
     * value or a reason nobody asked for: {@see TaskCustomFieldRefusedException}), and the fields required are returned,
     * for the write. A policy's `fieldsRequired()` that names nothing the board shows is a plain refusal (`STATUS_REFUSED`).
     *
     * @param list<string>|null $tags the tags the task will have (null: its current ones)
     *
     * @throws ColumnTransitionRefusedException
     * @throws TaskCustomFieldRefusedException `not_allowed`, when `$input` sends what the transition does not require
     *
     * @return list<TransitionField> the fields the transition requires ([] for a retag)
     */
    private function assertTransition(TaskBoard $board, ?Task $task, BoardColumn $to, object $actor, ColumnTransitionVia $via, ?array $tags = null, ?TransitionInput $input = null, ?int $toTaskCount = null): array
    {
        if (!$this->transitions instanceof ColumnTransitionPolicyInterface && !$this->transitionFields instanceof TransitionFields) {
            return [];
        }
        $transition = $this->transition($board, $task, $to, $actor, $via, $tags, $input ?? TransitionInput::none(), $toTaskCount);
        $decision   = $this->transitions?->decide($transition) ?? ColumnTransitionDecision::allow();
        if (!$decision->allowed) {
            // Since 3.27.0 (Beacon minor B): a policy's empty fields name only what the board shows (Beacon S-1).
            throw new ColumnTransitionRefusedException($transition, $this->visibleDecision($decision, $board));
        }
        if (!$this->transitionFields instanceof TransitionFields || $via->operation === ColumnTransitionVia::OP_RETAG) {
            return [];
        }
        $required = $this->transitionFields->required($transition, $board);
        $writable = $required;
        if ($this->transitions instanceof ColumnTransitionPolicyInterface && self::sendsOther($transition->input, $required)) {
            // Audit ZQC M1: a value for a field the requirements do not name is taken only when the policy names it (asked
            // without the input and outside the locks, as a form asks it), else refused below.
            $probe    = $this->visibleDecision($this->transitions->decide($this->transition($board, $task, $to, $actor, $via, $tags, TransitionInput::none(), null)), $board);
            $writable = self::union($required, $probe->requiresFields() ? $probe->fields : []);
        }
        $this->transitionFields->assertWritable($writable, $transition->input);
        $missing = $this->transitionFields->missing($required, $transition->input, $task, $transition->locked);
        if ($missing !== []) {
            throw new ColumnTransitionRefusedException($transition, ColumnTransitionDecision::fieldsRequired($missing));
        }

        return $writable;
    }

    /**
     * Since 3.27.0 (Beacon S-1, audit ZQC): a policy's `fieldsRequired()` names only what the board shows; with nothing
     * left to fill it is a plain refusal (`STATUS_REFUSED`, the policy's message), never a 422 asking for nothing.
     */
    private function visibleDecision(ColumnTransitionDecision $decision, TaskBoard $board): ColumnTransitionDecision
    {
        if (!$decision->requiresFields()) {
            return $decision;
        }
        $named = $this->transitionFields?->visible($decision->fields, $board) ?? array_values(array_filter($decision->fields, static fn (TransitionField $field): bool => $field->kind === TransitionFieldKind::Reason));

        return $named === [] ? ColumnTransitionDecision::refuse(ColumnTransitionDecision::CODE_REFUSED, $decision->message) : ColumnTransitionDecision::fieldsRequired($named, $decision->message);
    }

    /**
     * Whether `$input` sends a custom field value `$required` does not name.
     *
     * @param list<TransitionField> $required
     */
    private static function sendsOther(TransitionInput $input, array $required): bool
    {
        $named = [];
        foreach ($required as $field) {
            $named[$field->id] = true;
        }
        foreach (array_keys($input->customFields) as $fieldId) {
            if (!isset($named[(string) $fieldId])) {
                return true;
            }
        }

        return false;
    }

    /**
     * `$fields` then those of `$more` it does not hold (by kind and id), in order.
     *
     * @param list<TransitionField> $fields
     * @param list<TransitionField> $more
     *
     * @return list<TransitionField>
     */
    private static function union(array $fields, array $more): array
    {
        $seen = [];
        foreach ($fields as $field) {
            $seen[$field->kind->value . ':' . $field->id] = true;
        }
        foreach ($more as $field) {
            if (!isset($seen[$field->kind->value . ':' . $field->id])) {
                $seen[$field->kind->value . ':' . $field->id] = true;
                $fields[]                                     = $field;
            }
        }

        return $fields;
    }

    /**
     * @param list<string>|null $tags
     */
    private function transition(TaskBoard $board, ?Task $task, BoardColumn $to, object $actor, ColumnTransitionVia $via, ?array $tags, TransitionInput $input, ?int $toTaskCount): ColumnTransition
    {
        $columns = $this->orderedColumns($board);
        $last    = $columns === [] ? null : $columns[array_key_last($columns)];
        $from    = $task?->getColumn();

        return new ColumnTransition(
            Snapshots::board($board),
            $task instanceof Task ? Snapshots::task($task) : null,
            $from instanceof BoardColumn ? Snapshots::column($from, $from->getId() === $last?->getId(), $columns) : null,
            Snapshots::column($to, $to->getId() === $last?->getId(), $columns),
            $actor,
            ActorId::of($actor),
            $via,
            array_values($tags ?? $task?->getTags() ?? []),
            $toTaskCount,
            $toTaskCount !== null,
            $input,
        );
    }

    /**
     * Since 3.27.0 (Beacon minor B): runs `$write` with the task events it dispatches (and those of the services it calls:
     * a reason's comment) held until it returns, after its transaction committed; dropped when it throws. Without the
     * bundle's deferral (a hand-built manager) it just runs.
     *
     * @template T
     *
     * @param callable(): T $write
     *
     * @return T
     */
    private function held(callable $write): mixed
    {
        return $this->eventDispatcher instanceof TaskEventDeferral ? $this->eventDispatcher->defer($write) : $write();
    }

    /**
     * Since 2.16.0 (audit PC-L2): the caller's channel, as operation `retag` (`web` without a caller's).
     */
    private function retag(?ColumnTransitionVia $via): ColumnTransitionVia
    {
        return new ColumnTransitionVia($via->channel ?? ColumnTransitionVia::WEB, ColumnTransitionVia::OP_RETAG, $via?->origin);
    }

    /**
     * Since 1.29.0 (audit HN-M1): a completed task outside the last column is active again, so the host's limit is asked.
     *
     * @param list<BoardColumn> $columns
     *
     * @throws TaskReopenRefusedException
     */
    private function assertReopenAllowed(Task $task, ?BoardColumn $column, array $columns): void
    {
        // Since 2.19.0 (FR-033): any column that is not done (column type), not only "not the last".
        if ($task->isCompleted() && !$task->isArchived() && $column instanceof BoardColumn && $columns !== [] && !ColumnTypes::isDone($column, $columns)) {
            $refusal = $this->limits?->check($task->getBoard(), 1, 0);
            if ($refusal instanceof LimitRefusal) {
                throw new TaskReopenRefusedException($refusal);
            }
        }
    }

    private function dispatchCompletion(Task $task, object $user, bool $wasCompleted): void
    {
        if (!$wasCompleted && $task->isCompleted()) {
            $this->dispatch(new TaskCompletedEvent($task, $user), TaskBoardEvents::TASK_COMPLETED);
        } elseif ($wasCompleted && !$task->isCompleted()) {
            $this->dispatch(new TaskReopenedEvent($task, $user), TaskBoardEvents::TASK_REOPENED);
        }
    }

    /**
     * Since 2.16.0 (spec 234): TASK_STATUS_CHANGED, snapshots only; since 2.19.0 with the new column's type.
     */
    private function dispatchStatusChanged(Task $task, ?BoardColumn $from, ?BoardColumn $to, object $user, ColumnTransitionVia $via, ?string $reason = null): void
    {
        if (!$to instanceof BoardColumn || !$this->eventDispatcher instanceof EventDispatcherInterface) {
            return;
        }
        $columns = $this->orderedColumns($task->getBoard());
        $last    = $columns === [] ? null : $columns[array_key_last($columns)];
        $target  = Snapshots::column($to, $to->getId() === $last?->getId(), $columns);
        $this->dispatch(new TaskStatusChangedEvent(
            Snapshots::task($task),
            $from instanceof BoardColumn ? Snapshots::column($from, $from->getId() === $last?->getId(), $columns) : null,
            $target,
            ActorId::of($user),
            $via,
            // Since 2.19.0 (FR-033): the new column's type.
            $target->type,
            // Since 3.27.0: the reason the transition took.
            $reason,
        ), TaskBoardEvents::TASK_STATUS_CHANGED);
    }

    /**
     * Dispatches a task event (after the write was saved) when a dispatcher is wired.
     */
    private function dispatch(AbstractTaskEvent|TaskArchivedEvent|TaskRestoredEvent|TaskStatusChangedEvent $event, string $eventName): void
    {
        $this->eventDispatcher?->dispatch($event, $eventName);
    }

    public function getColumnNavigation(Task $task): TaskColumnNavigation
    {
        $columns = $this->orderedColumns($task->getBoard());
        $index   = $this->currentColumnIndex($task, $columns);
        $last    = count($columns) - 1;

        $current  = $index >= 0 ? $columns[$index] : null;
        $previous = $index > 0 ? $columns[$index - 1] : null;
        $next     = $index >= 0 && $index < $last ? $columns[$index + 1] : ($index < 0 && $columns !== [] ? $columns[0] : null);
        // Since 2.19.0 (FR-033): the first done or closed column (the last one on an untyped board).
        $done      = ColumnTypes::doneColumn($task->getBoard(), $columns);
        $isDoneNow = $current instanceof BoardColumn && ColumnTypes::isDone($current, $columns);

        return new TaskColumnNavigation(
            currentColumnName: $current?->getName(),
            previousColumnName: $previous?->getName(),
            nextColumnName: $next?->getName(),
            doneColumnName: $done?->getName(),
            canPrevious: $index > 0,
            canNext: $next !== null && ($index < 0 || $index < $last),
            canDone: $done instanceof BoardColumn && (!$isDoneNow || !$task->isCompleted()),
            isCompleted: $task->isCompleted(),
        );
    }

    /**
     * @param ColumnTransitionVia|null $via since 2.16.0: null is a person in the board UI (`web`)
     *
     * @throws ColumnTransitionRefusedException since 2.16.0
     * @throws TaskReopenRefusedException since 1.29.0, when the move would reopen a completed task over the host's limit
     * @throws TaskTreeRefusedException since 2.21.0, `conflict` when the task changed meanwhile (see move())
     */
    public function moveToPreviousColumn(Task $task, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): bool
    {
        $task    = $this->own($task);
        $columns = $this->orderedColumns($task->getBoard());
        $index   = $this->currentColumnIndex($task, $columns);

        if ($index <= 0) {
            return false;
        }

        $target = $columns[$index - 1];
        $this->applyMove($task, $target->getId(), null, $user, false, $via, $input);

        return true;
    }

    /**
     * @param ColumnTransitionVia|null $via since 2.16.0: null is a person in the board UI (`web`)
     *
     * @throws ColumnTransitionRefusedException since 2.16.0
     * @throws TaskReopenRefusedException since 1.29.0, when the move would reopen a completed task over the host's limit
     * @throws TaskTreeRefusedException since 2.21.0, `conflict` when the task changed meanwhile (see move())
     */
    public function moveToNextColumn(Task $task, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): bool
    {
        $task    = $this->own($task);
        $columns = $this->orderedColumns($task->getBoard());
        $index   = $this->currentColumnIndex($task, $columns);
        $target  = $index < 0 ? ($columns[0] ?? null) : ($columns[$index + 1] ?? null);

        if ($target === null) {
            return false;
        }

        $this->applyMove($task, $target->getId(), null, $user, false, $via, $input);

        return true;
    }

    /**
     * @param ColumnTransitionVia|null $via since 2.16.0: null is a person in the board UI (`web`)
     *
     * @throws ColumnTransitionRefusedException since 2.16.0
     * @throws TaskReopenRefusedException since 1.29.0, when the move would reopen a completed task over the host's limit
     * @throws TaskTreeRefusedException since 2.21.0, `conflict` when the task changed meanwhile (see move())
     */
    public function moveToDone(Task $task, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): bool
    {
        $task    = $this->own($task);
        $columns = $this->orderedColumns($task->getBoard());
        if ($columns === []) {
            return false;
        }

        // Since 2.19.0 (FR-033): the first done or closed column (the last one on an untyped board).
        $done = ColumnTypes::doneColumn($task->getBoard(), $columns) ?? $columns[array_key_last($columns)];
        $this->applyMove($task, $done->getId(), null, $user, false, $via, $input);

        return true;
    }

    /**
     * Since 2.29.0 (Beacon, DDD-host checklist B1): completes a task. On a board with columns it is {@see moveToDone()}
     * (the task goes to the done column and the completion follows it). On a board **without columns** the task is marked
     * completed in place, with its history row and TASK_COMPLETED, where moveToDone() changes nothing. False when the task
     * was already completed (nothing changes).
     *
     * @throws ColumnTransitionRefusedException when the column transition policy refuses the done column
     * @throws TaskTreeRefusedException `conflict` when the task changed meanwhile (see move())
     */
    public function complete(Task $task, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): bool
    {
        $task = $this->own($task);
        if ($task->isCompleted()) {
            return false;
        }
        if ($this->orderedColumns($task->getBoard()) !== []) {
            $this->moveToDone($task, $user, $via, $input);

            return $task->isCompleted();
        }

        $task->markCompleted();
        $this->changeRecorder->recordIfChanged($task, $user, TaskChangeType::Completed, false, true);
        $this->taskRepository->save($task);
        $this->dispatchCompletion($task, $user, false);

        return true;
    }

    /**
     * @param ColumnTransitionVia|null $via since 2.16.0 (spec 234): how the move happens, for the column transition policy;
     *                                      null: a person in the board UI (`web`). The Task API always passes its
     *                                      principal's channel.
     *
     * @throws ColumnTransitionRefusedException since 2.16.0, when the policy refuses: nothing changes
     * @throws TaskReopenRefusedException since 1.29.0, when the move would reopen a completed task over the host's limit
     * @throws TaskTreeRefusedException since 2.21.0, `conflict` when the task changed meanwhile (see move())
     */
    public function moveToColumn(Task $task, string $columnId, object $user, ?ColumnTransitionVia $via = null, ?TransitionInput $input = null): bool
    {
        $task = $this->own($task);
        if ($columnId === '') {
            return false;
        }

        $column = $this->resolveColumn($task->getBoard(), $columnId);
        if (!$column instanceof BoardColumn || $task->getColumn()?->getId() === $columnId) {
            return false;
        }

        $this->applyMove($task, $columnId, null, $user, false, $via, $input);

        return true;
    }

    /** @return list<BoardColumn> */
    private function orderedColumns(TaskBoard $board): array
    {
        return array_values($board->getColumns()->toArray());
    }

    /**
     * @param list<BoardColumn> $columns
     */
    private function currentColumnIndex(Task $task, array $columns): int
    {
        $current = $task->getColumn();
        if (!$current instanceof BoardColumn) {
            return -1;
        }

        foreach ($columns as $index => $column) {
            if ($column->getId() === $current->getId()) {
                return $index;
            }
        }

        return -1;
    }

    /**
     * @param list<BoardColumn> $columns
     */
    private function syncCompletionForColumn(Task $task, ?BoardColumn $column, array $columns): void
    {
        if ($columns === [] || !$column instanceof BoardColumn) {
            return;
        }

        // Since 2.19.0 (FR-033): a done or closed column completes the task (the last one on an untyped board).
        if (ColumnTypes::isDone($column, $columns)) {
            $task->markCompleted();

            return;
        }

        if ($task->isCompleted()) {
            $task->markIncomplete();
        }
    }

    private function resolveColumn(TaskBoard $board, ?string $columnId): ?BoardColumn
    {
        if ($columnId === null || $columnId === '') {
            return $board->getColumns()->first() ?: null;
        }

        foreach ($board->getColumns() as $column) {
            if ($column->getId() === $columnId) {
                return $column;
            }
        }

        return null;
    }

    /**
     * The other tasks of `$column` (active and completed, not archived), by position.
     *
     * @return list<Task>
     */
    private function columnSiblings(Task $task, ?BoardColumn $column): array
    {
        $siblings = [];
        foreach ($this->taskRepository->findByBoard($task->getBoard(), true) as $candidate) {
            if ($candidate->getId() === $task->getId()) {
                continue;
            }

            if ($candidate->getColumn()?->getId() === $column?->getId()) {
                $siblings[] = $candidate;
            }
        }

        usort($siblings, static fn (Task $a, Task $b): int => $a->getPosition() <=> $b->getPosition());

        return $siblings;
    }

    /**
     * Inserts $task at index $position among the other tasks of its column and rewrites positions as 0..n-1.
     * Siblings whose position changes are saved; the moved task is saved by the caller.
     *
     * @param list<Task> $siblings from {@see self::columnSiblings()}, by position
     */
    private function renumberColumn(Task $task, array $siblings, int $position): void
    {
        $index = max(0, min($position, count($siblings)));
        array_splice($siblings, $index, 0, [$task]);

        foreach ($siblings as $newPosition => $sibling) {
            if ($sibling->getPosition() === $newPosition) {
                continue;
            }

            $sibling->setPosition($newPosition);
            if ($sibling !== $task) {
                $this->taskRepository->save($sibling);
            }
        }
    }

    private function nextPosition(TaskBoard $board, ?BoardColumn $column): int
    {
        $max = -1;
        foreach ($this->taskRepository->findByBoard($board, true) as $task) {
            if (!$column instanceof BoardColumn || ($task->getColumn()?->getId() === $column->getId())) {
                $max = max($max, $task->getPosition());
            }
        }

        return $max + 1;
    }

    /**
     * Since 2.2.0 (spec 213): makes an archived task active again, asking the host's limit when it adds an active task (a
     * completed one adds nothing). False when the task is not archived.
     *
     * @throws TaskReopenRefusedException when the host's limit refuses it: nothing changes
     */
    public function restore(Task $task, object $user): bool
    {
        $task = $this->own($task);
        if (!$task->isArchived()) {
            return false;
        }
        $refusal = $this->limits?->check($task->getBoard(), $task->isCompleted() ? 0 : 1, 0);
        if ($refusal instanceof LimitRefusal) {
            throw new TaskReopenRefusedException($refusal);
        }

        $task->restore();
        $this->recordRestored($task, $user);

        return true;
    }

    /**
     * Since 2.2.0 (spec 213, audit IA-L6): the host's answer on `$newTasks` more active tasks on the board, asked before a write
     * that saves in several steps, so that no step is saved before a later one is refused. Null: allowed, or no limit.
     */
    public function activeTaskRefusal(TaskBoard $board, int $newTasks): ?LimitRefusal
    {
        return $newTasks > 0 ? $this->limits?->check($board, $newTasks, 0) : null;
    }

    /**
     * Since 2.2.0 (spec 213): archives a task by hand, with its history. False when it already is.
     */
    public function archive(Task $task, object $user): bool
    {
        $task = $this->own($task);
        if ($task->isArchived()) {
            return false;
        }

        $task->archive();
        $this->changeRecorder->record($task, $user, TaskChangeType::Archived, null, 'manual');
        $this->taskRepository->save($task);
        // Since 2.10.0 (spec 216): after the save, ids only.
        $this->dispatch(TaskArchivedEvent::of($task, $user, $this->changeRecorder->currentCause()), TaskBoardEvents::TASK_ARCHIVED);

        return true;
    }

    /**
     * Since 1.23: records and saves a restored task; since 2.10.0 (spec 216) then dispatches TASK_RESTORED.
     */
    public function recordRestored(Task $task, object $user): void
    {
        $task = $this->own($task);
        $this->changeRecorder->record($task, $user, TaskChangeType::Restored, null, 'manual');
        $this->taskRepository->save($task);
        $this->dispatch(TaskRestoredEvent::of($task, $user, $this->changeRecorder->currentCause()), TaskBoardEvents::TASK_RESTORED);
    }

    /**
     * Since 3.0.0 (audit ZAS-1 / ZAS-2): TaskBoard's own copy of a row the application's manager holds (read again by id),
     * else the row itself. The row is request data handed in by the caller, never service state.
     *
     * @template T of object
     *
     * @param T $row
     *
     * @return T
     */
    private function own(object $row): object
    {
        return $this->rows instanceof TaskBoardEntityManager ? $this->rows->attach($row) : $row;
    }
}
