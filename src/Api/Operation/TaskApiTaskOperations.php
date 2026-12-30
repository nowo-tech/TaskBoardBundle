<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Operation;

use Closure;
use Nowo\TaskBoardBundle\Api\Hook\AuthorOnlyTaskApiCommentEditPolicy;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiCommentEditPolicyInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\Api\Security\TaskApiCommitWatermark;
use Nowo\TaskBoardBundle\Api\Security\TaskApiGuard;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Api\TaskApiInput;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\TaskApiTransitionInput;
use Nowo\TaskBoardBundle\Api\Value\TaskApiAttachment;
use Nowo\TaskBoardBundle\Doctrine\LockConflict;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Dto\TaskMemberFormData;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Event\TaskChangeMap;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\InvalidTaskDependencyException;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Exception\TaskLinkedToProviderException;
use Nowo\TaskBoardBundle\Exception\TaskReopenRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskVoteRefusedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldRefusedException;
use Nowo\TaskBoardBundle\Port\Internal\TaskApiAttachmentsInterface;
use Nowo\TaskBoardBundle\Port\Internal\TaskMentionCandidatesResolverInterface;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\Repository\TaskCommentRepositoryInterface;
use Nowo\TaskBoardBundle\Service\OrderedRowLockInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Service\TaskCommentManager;
use Nowo\TaskBoardBundle\Service\TaskDependencyManager;
use Nowo\TaskBoardBundle\Service\TaskManager;
use Nowo\TaskBoardBundle\Service\TaskMemberAssigner;
use Nowo\TaskBoardBundle\Service\TaskVoteManager;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Sync\Hook\LimitRefusal;
use Nowo\TaskBoardBundle\Template\Entity\TaskTemplate;
use Nowo\TaskBoardBundle\Template\TaskTemplateManager;
use Nowo\TaskBoardBundle\Transition\TransitionCheck;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Tree\TaskReparenterInterface;
use Nowo\TaskBoardBundle\Tree\TaskReparentResult;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Throwable;

use function array_filter;
use function array_key_first;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function intdiv;
use function is_string;
use function ksort;
use function mb_strtolower;
use function strcmp;
use function trim;
use function uasort;

/**
 * Since 2.2.0 (spec 213): the task writes of the API, through the services the UI uses (FR-011), without HTTP. Each method
 * checks the token through the guard, validates with the forms' rules, checks everything it can before the first write, and
 * ends with one `API_WRITE`.
 *
 * A write that changes several things saves each with its own service, as the UI's separate forms do. What can be refused
 * is asked first (assignable people, status, dates, limits), so a refusal changes nothing; a failure of the database between
 * two saves can leave the first one.
 */
final readonly class TaskApiTaskOperations
{
    /** What a *My tasks* token may change on its own task (owner, FR-012). */
    public const OWN_TASK_FIELDS = ['status', 'description', 'markdown_content', 'due_date', 'due_date_time', 'start_date', 'start_date_time'];

    /** ClickUp's task fields Beacon has no equivalent for: warned, never saved. */
    public const NOT_SUPPORTED = ['tags', 'points', 'group_assignees', 'custom_item_id', 'custom_fields', 'notify_all', 'links_to', 'check_required_custom_fields', 'parent', 'due_date_time', 'start_date_time', 'custom_task_ids', 'team_id'];

    /** Since 2.16.0 (spec 234, FR-021): at most this many tasks in one bulk update. */
    public const BULK_MAX = 50;

    /** Since 3.17.0 (TB-TRASH-BATCH): the most tasks one trash batch of the API names. */
    public const TRASH_MAX = 50;

    /** The task form's tag field takes at most 20. */
    public const MAX_TAGS = 20;

    private const PRIORITIES = [1 => TaskPriority::Urgent, 2 => TaskPriority::High, 3 => TaskPriority::Normal, 4 => TaskPriority::Low];

    public function __construct(
        private TaskApiGuard $guard,
        private TaskApiAudit $audit,
        private TaskApiUsersInterface $users,
        private TaskManager $tasks,
        private TaskMemberAssigner $members,
        private TaskBoardEraser $eraser,
        private TaskDependencyManager $dependencies,
        private ValidatorInterface $validator,
        private TaskCommentManager $comments,
        private TaskMentionCandidatesResolverInterface $mentionCandidates,
        private TaskApiAttachmentsInterface $attachments,
        // Since 2.16.0 (spec 234): the transaction of an update with a base revision.
        private TaskApiTransaction $transaction,
        // Since 2.16.0 (spec 234): `PUT /v2/comment/{id}`.
        private TaskCommentRepositoryInterface $commentRepository,
        // Since 2.20.0 (Beacon spec 234, T004): `parent` on `PUT /v2/task/{id}` (MCP `task_update`); null: not read.
        private ?TaskReparenterInterface $reparenter = null,
        private TaskApiCommentEditPolicyInterface $commentEdits = new AuthorOnlyTaskApiCommentEditPolicy(),
        // Since 2.16.0 (Beacon spec 234, FR-061): with `task_templates.enabled`, `template_id` on a new task.
        private ?TaskTemplateManager $templates = null,
        // Since 2.19.0 (Beacon spec 234, FR-028): native custom fields.
        private ?TaskCustomFieldManager $customFields = null,
        // Since 2.21.0 (Beacon spec 239, audit SF-M1): the fixed lock order (columns before tasks) of a locked update.
        private ?OrderedRowLockInterface $rowLock = null,
        // Since 2.23.0 (audit SU2-I1): whether the host's attachment store committed its work (replay reuse); null: never reused.
        private ?TaskApiCommitWatermark $commits = null,
        // Since 3.15.0 (Beacon spec 274): with `trash.enabled`, DELETE moves the task to the trash.
        private ?TaskBoardTrash $trash = null,
        // Since 3.21.0: `PUT` / `DELETE /v2/task/{id}/vote` (null: votes are not available).
        private ?TaskVoteManager $votes = null,
    ) {
    }

    /**
     * Since 2.16.0 (spec 234): how a write of this principal enters a column: its channel as it is (`api`, `mcp` or a
     * host's own), never `web`.
     */
    public static function via(TaskApiPrincipal $principal, string $operation = ColumnTransitionVia::OP_MOVE): ColumnTransitionVia
    {
        return new ColumnTransitionVia($principal->channel, $operation);
    }

    /**
     * `POST /v2/list/{id}/task`: a task, or a subtask with `parent`. Since 2.16.0 (`task_templates.enabled`), `template_id`
     * pre-fills the description, the tags and the status from a template the board offers the token's person; a field
     * the body sets wins over the template's ({@see self::applyTemplate()}). The column it leaves in `TaskFormData` goes
     * through the same seam an explicit `status` does, so the column transition policy decides on it too (a template
     * whose column is *humans only* is refused with that policy's code, as any other status would be).
     *
     * @throws TaskApiRefusal
     */
    public function createTask(TaskApiPrincipal $principal, string $boardId, TaskApiInput $input): Task
    {
        $this->audit->requireListener();
        $board    = $this->guard->board($principal, $boardId, TaskApiCapability::EditTasks);
        $parent   = null;
        $parentId = $input->string('parent');
        if ($parentId !== null) {
            $parent = $this->guard->task($principal, $parentId, TaskApiCapability::EditTasks);
            if ($parent->getBoard()->getId() !== $board->getId()) {
                throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid parent');
            }
        }

        $data           = new TaskFormData(title: $this->title($input->string('name', true)));
        $data->columnId = $this->columnOf($board, $input->string('status'))?->getId();
        $this->applyFields($data, $input);
        $data->tags = $this->tags($input->strings('tags'));
        $template   = $this->applyTemplate($principal, $board, $data, $input);
        $assignees  = $this->assignable($board, $input->strings('assignees'));
        $this->audit->requireTaskQuota($board, 1, $principal->user);

        // Since 3.27.0 (Beacon minor B): what the status's transition requires, and the column the task enters (its row is
        // the transaction's first statement, so the create's count of the column's tasks reads it as committed).
        $transition = TaskApiTransitionInput::read($input);
        $first      = $board->getColumns()->first();
        $entered    = $data->columnId ?? ($first instanceof BoardColumn ? $first->getId() : null);

        // Since 2.22.0 (audit SU-L1): the task and its assignees are one transaction, with their events held until the commit
        // (a failing listener then never reports the saved task as failed): a conflict in the middle writes nothing.
        // @igor-ignore - The closure runs once, now, inside run(); the stateless transaction keeps no reference to it.
        $task = $this->transaction->run(function () use ($board, $data, $principal, $parent, $assignees, $transition, $entered): Task {
            $this->lockColumns($entered === null ? [] : [$entered]);
            $task = $this->withinPlan(fn (): Task => $this->tasks->create($board, $data, $principal->user, $parent, null, self::via($principal, ColumnTransitionVia::OP_CREATE), $transition));
            foreach ($assignees as $user) {
                $this->members->assign($task, new TaskMemberFormData($user, TaskMemberRole::Assignee), $principal->user);
            }

            return $task;
        });
        $targets = $parent instanceof Task ? ['parent' => $parent->getId()] : [];
        if ($template !== null) {
            $targets['template'] = $template;
        }
        $this->audit->written($principal, 'task.create', $board, $task->getId(), $targets);

        return $task;
    }

    /**
     * `PUT /v2/task/{id}`. A *My tasks* token changes only status, dates and description; any other field is 403 `TOKEN_001`.
     *
     * Since 2.16.0 (spec 234, FR-018): with a base revision (`$ifMatch`, the `If-Match` header, else `base_revision` in the
     * body) the task's row is locked and compared first: another revision is 409 `TASK_409` with `current_revision`, and
     * nothing is written. The whole update is then one transaction.
     *
     * Since 2.20.0 (Beacon spec 234, T004): `parent` (a task id, or null to detach the task to the top level) changes the
     * parent through {@see TaskReparenterInterface}, the domain service every caller shares: an *Edit tasks* level, the
     * edit right on the task and on the new parent (as on create; in Beacon `project.tasks.manage` on project boards, `organization.tasks.edit` on organization boards), the same board
     * (`PARENT_001`), never the task itself (`PARENT_002`) nor one of its subtasks (`PARENT_003`, checked on the rows
     * locked inside the transaction); a concurrent tree change that deadlocks is `PARENT_004`. It is the first write of
     * the update, and the whole update is one transaction, so a refusal writes nothing.
     *
     * @throws TaskApiRefusal
     */
    public function updateTask(TaskApiPrincipal $principal, string $taskId, TaskApiInput $input, ?int $ifMatch = null): Task
    {
        $this->audit->requireListener();
        // Without the port (a hand-built service), `parent` stays a not_supported warning, as before 2.20.0.
        $reparent      = $this->reparenter instanceof TaskReparenterInterface && $input->has('parent');
        $ownFieldsOnly = !$input->hasAny('name', 'priority', 'time_estimate', 'assignees', 'watchers', 'archived') && !$reparent;
        $base          = $ifMatch ?? self::baseRevision($input);
        $task          = $this->guard->task($principal, $taskId, $ownFieldsOnly ? TaskApiCapability::WorkOnTask : TaskApiCapability::EditTasks);
        $parentId      = $reparent ? $input->string('parent') : null;
        if ($base === null && !$reparent) {
            return $this->applyUpdate($principal, $task, $input);
        }

        // Audit PX-L1: what a rollback must put back in memory (the task's old and new parents' subtask lists).
        $previousParent = $task->getParent();
        $newParent      = null;
        $entered        = $this->statusColumnIds([$task], [$input]);
        try {
            // @igor-ignore - The closure runs once, now, inside run(); the stateless transaction keeps no reference to it.
            return $this->transaction->run(function () use ($principal, $task, $input, $base, $reparent, $parentId, $entered, &$newParent): Task {
                // Since 2.21.0 (audit SF-M1): the column the status enters before the task's row (columns before tasks).
                $this->lockColumns($entered);
                // The task's row locked and the task as committed (a stale copy is reloaded), so the no-op test below is true.
                $current = $this->transaction->lockedRevision($task);
                if ($base !== null && $current !== $base) {
                    throw TaskApiRefusal::stale($current);
                }
                $change = null;
                if ($reparent && $parentId !== $this->shownParentId($principal, $task)) {
                    // @igor-ignore - Runs once, now, inside applyUpdate() of this call; nothing keeps a reference to it.
                    $change = function () use ($principal, $task, $parentId, &$newParent): TaskReparentResult {
                        $result    = $this->reparent($principal, $task, $parentId);
                        $newParent = $task->getParent();

                        return $result;
                    };
                }

                return $this->applyUpdate($principal, $task, $input, $change);
            }, [$task]);
        } catch (Throwable $failure) {
            if ($newParent instanceof Task || $previousParent instanceof Task) {
                $this->restoreTree($task, $previousParent, $newParent);
            }
            // Inside this transaction a lost lock reaches here as the driver raised it (the store leaves it to its caller).
            if ($reparent && LockConflict::is($failure)) {
                throw TaskApiRefusal::treeRefused(TaskTreeRefusedException::conflict());
            }

            throw $failure;
        }
    }

    /**
     * Since 3.27.0 (Beacon minor B): `GET /v2/task/{id}/status/{status_id}/requirements`, what the task needs to enter the
     * status (a column id of its board): the fields its transition requires, the empty ones and whether the policy lets
     * it in now. The reach and level of a status change (`PUT /v2/task/{id}` with only `status`); a task or a status out
     * of reach (another board's, another tenant's, unknown) is 404 `ACCESS_001` alike. Nothing is written or locked.
     *
     * @throws TaskApiRefusal
     */
    public function transitionRequirements(TaskApiPrincipal $principal, string $taskId, string $statusId): TransitionCheck
    {
        $task = $this->guard->task($principal, $taskId, TaskApiCapability::WorkOnTask);
        foreach ($task->getBoard()->getColumns() as $column) {
            if ($column->getId() === $statusId) {
                return $this->tasks->checkTransition($task->getBoard(), $task, $column, $principal->user, self::via($principal));
            }
        }

        throw TaskApiRefusal::notFound();
    }

    /**
     * Since 2.20.0 (audit PX-L1, OG-1): after a rollback the database holds the old tree, so memory does too: the task is
     * back among its old parent's subtasks and out of the new one's, whatever the rolled-back write changed.
     */
    private function restoreTree(Task $task, ?Task $previousParent, ?Task $newParent): void
    {
        if ($newParent instanceof Task && $newParent !== $previousParent) {
            $newParent->getSubtasks()->removeElement($task);
        }
        if ($previousParent instanceof Task && $task->getParent() === $previousParent && !$previousParent->getSubtasks()->contains($task)) {
            $previousParent->getSubtasks()->add($task);
        }
    }

    /**
     * Since 2.20.0: the parent change, through the shared domain service. The new parent must be reachable and editable by
     * the token, as on create; a parent the task already has is never asked again (audit PX-I3: a client that echoes
     * the task back needs no right on its parent).
     *
     * @throws TaskApiRefusal
     */
    private function reparent(TaskApiPrincipal $principal, Task $task, ?string $parentId): TaskReparentResult
    {
        if ($parentId !== null) {
            $parentId = $this->guard->task($principal, $parentId, TaskApiCapability::EditTasks)->getId();
        }
        try {
            return ($this->reparenter ?? throw TaskApiRefusal::notFound())->reparent($task->getId(), $parentId, $principal->user);
        } catch (TaskTreeRefusedException $refused) {
            throw TaskApiRefusal::treeRefused($refused);
        }
    }

    /**
     * Since 3.34.1: the parent the token is shown (null for one it may not open), so a client that echoes the task back
     * changes nothing, and the id of a parent it may not open is an unknown one.
     */
    private function shownParentId(TaskApiPrincipal $principal, Task $task): ?string
    {
        $parent = $task->getParent();

        return $parent instanceof Task && $this->guard->canSeeTask($principal, $parent) ? $parent->getId() : null;
    }

    /**
     * Since 2.16.0: `base_revision` of a body: a positive integer, or none.
     *
     * @throws TaskApiRefusal
     */
    public static function baseRevision(TaskApiInput $input): ?int
    {
        if (!$input->has('base_revision')) {
            return null;
        }
        $base = $input->int('base_revision');
        if ($base === null || $base < 1) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid base_revision');
        }

        return $base;
    }

    /**
     * @throws TaskApiRefusal
     */
    /**
     * @param (Closure(): TaskReparentResult)|null $reparent since 2.20.0: the parent change, run after every check and
     *                                                       before the first save (audit PX-L1)
     *
     * @throws TaskApiRefusal
     */
    private function applyUpdate(TaskApiPrincipal $principal, Task $task, TaskApiInput $input, ?Closure $reparent = null): Task
    {
        $board = $task->getBoard();
        // Since 3.25.0 (Beacon spec 235): the fields before the write, for the audit event's `changes`.
        $before = TaskChangeMap::snapshot($task);

        // Everything that can be refused, before the first save.
        $data = TaskFormData::fromTask($task);
        // The column moves only through moveToColumn(), with completion, the reopen limit and their events.
        $data->columnId = $task->getColumn()?->getId();
        if ($input->has('name')) {
            $data->title = $this->title($input->string('name', true));
        }
        $this->applyFields($data, $input);
        $status = $input->has('status') ? $this->columnOf($board, $input->string('status', true)) : null;
        // Since 3.27.0 (Beacon minor B): what the status's transition requires (audit ZQC M1: only with a status change).
        $transition = self::transitionOf($input, $task, $status);
        $assignees  = $input->addRemove('assignees');
        $watchers   = $input->addRemove('watchers');
        $add        = [
            TaskMemberRole::Assignee->value => $this->assignable($board, $assignees['add']),
            TaskMemberRole::Watcher->value  => $this->assignable($board, $watchers['add']),
        ];
        $archived = $input->bool('archived');
        // Audit IA-L6: every limit before the first save. A restored task that was open, and a done one leaving the done
        // column, each add an active task.
        // Since 2.19.0 (FR-033): leaving the done columns (column type; the last column on an untyped board).
        $reopens  = $status instanceof BoardColumn && $task->isCompleted() && !ColumnTypes::isDone($status);
        $restores = $archived === false && $task->isArchived() && !$task->isCompleted();
        if ($this->tasks->activeTaskRefusal($board, (int) $reopens + (int) $restores) instanceof LimitRefusal) {
            throw new TaskApiRefusal(403, 'PLAN_002', 'The limit of active tasks is reached');
        }

        // Since 2.20.0 (audit PX-L1): the parent change is the first write, once the status is asked too.
        $reparented = null;
        if ($reparent instanceof Closure) {
            if ($status instanceof BoardColumn) {
                $this->withinPlan(fn () => $this->tasks->assertCanEnter($task, $status, $principal->user, self::via($principal), $data->tags, $transition));
            }
            $reparented = $reparent();
        }

        // Both ask the limit again; it was asked above for both together.
        $changed = [];
        if ($archived === false && $this->withinPlan(fn (): bool => $this->tasks->restore($task, $principal->user))) {
            $changed[] = 'archived';
        }
        if ($status instanceof BoardColumn && $this->withinPlan(fn (): bool => $this->tasks->moveToColumn($task, $status->getId(), $principal->user, self::via($principal), $transition), $task)) {
            $changed[] = 'status';
        }
        // The column is where the move left it: update() must never move the task (it would skip completion and its events).
        $data->columnId = $task->getColumn()?->getId();
        if ($data != TaskFormData::fromTask($task)) {
            $this->withinPlan(fn () => $this->tasks->update($task, $data, $principal->user, self::via($principal)), $task);
            $changed[] = 'fields';
        }
        foreach ([TaskMemberRole::Assignee, TaskMemberRole::Watcher] as $role) {
            foreach ($add[$role->value] as $user) {
                $this->members->assign($task, new TaskMemberFormData($user, $role), $principal->user);
                $changed[] = $role->value . 's';
            }
            foreach (($role === TaskMemberRole::Assignee ? $assignees : $watchers)['rem'] as $apiId) {
                foreach ($task->getMembers() as $member) {
                    if ($member->getMemberRole() === $role && $this->users->apiId($member->getUser()) === $apiId) {
                        $this->members->unassign($task, $member->getId(), $principal->user);
                        $changed[] = $role->value . 's';
                    }
                }
            }
        }
        if ($archived === true && $this->tasks->archive($task, $principal->user)) {
            $changed[] = 'archived';
        }
        if ($reparented?->changed === true) {
            $changed[] = 'parent';
        }
        $this->audit->written($principal, 'task.update', $board, $task->getId(), $reparented?->parentId !== null ? ['parent' => $reparented->parentId] : [], array_values(array_unique($changed)), changes: TaskChangeMap::between($before, TaskChangeMap::snapshot($task)));

        return $task;
    }

    /**
     * Since 2.16.0 (spec 234, FR-021): `POST /v2/task/bulk`, `{"tasks": [{"id": …, "base_revision"?: n, "description" |
     * "markdown_content", "status", "tags" (the whole list), "priority", "due_date", "start_date", "assignees": {"add",
     * "rem"}}, …]}`: at most {@see self::BULK_MAX} tasks of one space (tenant), all or none.
     *
     * Every item is checked as its own `PUT /v2/task/{id}` would be (reach, token level, values, the column transition
     * policy with operation `bulk`, the host's limit) and, inside one transaction, its row is locked (in id order) and its
     * `base_revision` compared. Any refusal writes nothing and answers `BULK_001` with every failing item (`failures`:
     * index, id, status, ECODE, err, and `current_revision` for `TASK_409`), always with HTTP 409 (Beacon review 2026-11-13):
     * each item's own status and ECODE stay in `failures`. Since audit PC-L1 a refusal that only appears while writing (a
     * stateful host rule refusing an item once the previous ones are written) answers the same way, with that one item,
     * and every write of the request is rolled back.
     * After the commit: one `API_WRITE` (`task.bulk_update`) per task and one `API_BULK_WRITE` with the count.
     *
     * @throws TaskApiRefusal
     *
     * @return list<Task> in the order of the request
     */
    public function updateMany(TaskApiPrincipal $principal, TaskApiInput $input): array
    {
        $this->audit->requireListener();
        $items = $input->objects('tasks');
        if ($items === []) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid tasks: at least one');
        }
        if (count($items) > self::BULK_MAX) {
            throw new TaskApiRefusal(400, 'BULK_003', 'At most ' . self::BULK_MAX . ' tasks in one bulk update');
        }

        // 1. Reach, as each update would ask it; nothing is locked or written yet.
        $failures = [];
        $tasks    = [];
        $inputs   = [];
        $bases    = [];
        $seen     = [];
        foreach ($items as $index => $fields) {
            $item           = new TaskApiInput($fields, self::NOT_SUPPORTED);
            $inputs[$index] = $item;
            try {
                $id = (string) $item->string('id', true);
                if (isset($seen[$id])) {
                    throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid id: twice in one bulk update');
                }
                $seen[$id]     = true;
                $bases[$index] = self::baseRevision($item);
                $ownFieldsOnly = !$item->hasAny('priority', 'time_estimate', 'assignees', 'tags');
                $tasks[$index] = $this->guard->task($principal, $id, $ownFieldsOnly ? TaskApiCapability::WorkOnTask : TaskApiCapability::EditTasks);
            } catch (TaskApiRefusal $refusal) {
                $failures[$index] = $this->failure($index, $fields['id'] ?? null, $refusal);
            }
        }
        if ($failures !== []) {
            throw $this->bulkRefused($failures);
        }
        // Since 2.15.1 (REQ-SEC-006): the keys are compared byte for byte, never through PHP's array keys, so a
        // look-alike tenant (`Acme` next to `acme`, a null next to an empty key) is a second space, not the same one.
        $tenant = null;
        foreach ($tasks as $position => $task) {
            $key = $task->getBoard()->getTenantKey();
            if ($position === array_key_first($tasks)) {
                $tenant = $key;
            } elseif ($key !== $tenant) {
                throw new TaskApiRefusal(400, 'BULK_002', 'A bulk update stays within one space');
            }
        }

        // 2. One transaction: lock, compare, check everything, then write.
        $entered = $this->statusColumnIds($tasks, $inputs);
        // @igor-ignore - The closure runs once, now, inside run(); the stateless transaction keeps no reference to it.
        // Since 3.25.0 (Beacon spec 235): each task's fields under its lock, before its write (the event's `changes`).
        $befores = [];
        $changed = $this->transaction->run(function () use ($principal, $tasks, $inputs, $bases, $entered, &$befores): array {
            // Since 2.21.0 (audit SF-M1): the columns the items enter before their rows (columns before tasks).
            $this->lockColumns($entered);
            $ordered = $tasks;
            uasort($ordered, static fn (Task $a, Task $b): int => strcmp($a->getId(), $b->getId()));
            $failures = [];
            foreach ($ordered as $index => $task) {
                $current = $this->transaction->lockedRevision($task);
                if ($bases[$index] !== null && $bases[$index] !== $current) {
                    $failures[$index] = $this->failure($index, $task->getId(), TaskApiRefusal::stale($current));
                }
            }
            $plans = [];
            foreach ($tasks as $index => $task) {
                if (isset($failures[$index])) {
                    continue;
                }
                try {
                    $plans[$index] = $this->bulkPlan($principal, $task, $inputs[$index]);
                } catch (TaskApiRefusal $refusal) {
                    $failures[$index] = $this->failure($index, $task->getId(), $refusal);
                }
            }
            $failures += $this->bulkLimits($tasks, $plans);
            if ($failures !== []) {
                throw $this->bulkRefused($failures);
            }
            $changed = [];
            foreach ($plans as $index => $plan) {
                try {
                    // @igor-ignore - A local of this call, filled inside the transaction it runs now.
                    $befores[$index] = TaskChangeMap::snapshot($tasks[$index]);
                    $changed[$index] = $this->bulkWrite($principal, $tasks[$index], $plan);
                } catch (TaskApiRefusal $refusal) {
                    // Audit PC-L1: a refusal decided while writing (a host rule that counts the items written before
                    // this one) is still `BULK_001` with its item in `failures`; run() rolls every write back.
                    throw $this->bulkRefused([$index => $this->failure($index, $tasks[$index]->getId(), $refusal)]);
                }
            }

            return $changed;
        }, array_values($tasks));

        foreach ($tasks as $index => $task) {
            $this->audit->written($principal, 'task.bulk_update', $task->getBoard(), $task->getId(), [], $changed[$index] ?? [], changes: isset($befores[$index]) ? TaskChangeMap::between($befores[$index], TaskChangeMap::snapshot($task)) : []);
        }
        $this->audit->bulkWritten($principal, $tenant, array_values(array_map(static fn (Task $task): string => $task->getId(), $tasks)));

        return array_values($tasks);
    }

    /**
     * Since 3.27.0 (audit ZQC M1): the `transition` of an update, taken only with a status the task enters: values sent
     * without one (no status, or the task's own) are 400 `INPUT_002`, never written. With one, the task manager takes only
     * the fields that transition requires (any other field id, or an empty value, is 400 `INPUT_002` too), so a token
     * that changes statuses cannot set or clear the board's fields through it.
     *
     * @throws TaskApiRefusal
     */
    private static function transitionOf(TaskApiInput $input, Task $task, ?BoardColumn $status): TransitionInput
    {
        $transition = TaskApiTransitionInput::read($input);
        if (!$transition->isEmpty() && (!$status instanceof BoardColumn || $status->getId() === $task->getColumn()?->getId())) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid transition: the status does not change');
        }

        return $transition;
    }

    /**
     * What one bulk item changes, checked: nothing is written here.
     *
     * @throws TaskApiRefusal
     *
     * @return array{data: TaskFormData, status: BoardColumn|null, add: list<object>, rem: list<string>, transition: TransitionInput}
     */
    private function bulkPlan(TaskApiPrincipal $principal, Task $task, TaskApiInput $item): array
    {
        $board          = $task->getBoard();
        $data           = TaskFormData::fromTask($task);
        $data->columnId = $task->getColumn()?->getId();
        $this->applyFields($data, $item);
        if ($item->has('tags')) {
            $data->tags = $this->tags($item->strings('tags'));
        }
        $status = $item->has('status') ? $this->columnOf($board, $item->string('status', true)) : null;
        // Since 3.27.0 (Beacon minor B): what the status's transition requires (audit ZQC M1: only with a status change).
        $transition = self::transitionOf($item, $task, $status);
        if ($status instanceof BoardColumn) {
            try {
                $this->tasks->assertCanEnter($task, $status, $principal->user, self::via($principal, ColumnTransitionVia::OP_BULK), $data->tags, $transition);
            } catch (ColumnTransitionRefusedException $refused) {
                throw TaskApiRefusal::transitionRefused($refused);
            } catch (TaskCustomFieldRefusedException) {
                // Since 3.27.0 (audit ZQC M1): a field the status's transition does not require, or an empty value.
                throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid transition');
            }
        }
        $assignees = $item->addRemove('assignees');
        // A field a bulk item does not take is refused, never silently skipped (an agent would believe it saved).
        foreach ($item->warnings() as $warning) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid ' . $warning['field'] . ': not taken by a bulk update');
        }

        return ['data' => $data, 'status' => $status, 'add' => $this->assignable($board, $assignees['add']), 'rem' => $assignees['rem'], 'transition' => $transition];
    }

    /**
     * The host's limit of active tasks, per board, on every completed task a bulk update reopens (audit IA-L6).
     *
     * @param array<int, Task> $tasks
     * @param array<int, array{data: TaskFormData, status: BoardColumn|null, add: list<object>, rem: list<string>, transition: TransitionInput}> $plans
     *
     * @return array<int, array<string, mixed>>
     */
    private function bulkLimits(array $tasks, array $plans): array
    {
        $reopens = [];
        foreach ($plans as $index => $plan) {
            $task = $tasks[$index];
            if ($plan['status'] instanceof BoardColumn && $task->isCompleted() && !ColumnTypes::isDone($plan['status'])) {
                $reopens[$task->getBoard()->getId()][] = $index;
            }
        }
        $failures = [];
        foreach ($reopens as $indexes) {
            $board = $tasks[$indexes[0]]->getBoard();
            if ($this->tasks->activeTaskRefusal($board, count($indexes)) instanceof LimitRefusal) {
                foreach ($indexes as $index) {
                    $failures[$index] = $this->failure($index, $tasks[$index]->getId(), new TaskApiRefusal(403, 'PLAN_002', 'The limit of active tasks is reached'));
                }
            }
        }

        return $failures;
    }

    /**
     * @param array{data: TaskFormData, status: BoardColumn|null, add: list<object>, rem: list<string>, transition: TransitionInput} $plan
     *
     * @throws TaskApiRefusal
     *
     * @return list<string> what changed
     */
    private function bulkWrite(TaskApiPrincipal $principal, Task $task, array $plan): array
    {
        $via     = self::via($principal, ColumnTransitionVia::OP_BULK);
        $changed = [];
        // The fields first (the column stays), so the move is asked with the tags the item gives the task, as checked.
        $data           = $plan['data'];
        $data->columnId = $task->getColumn()?->getId();
        if ($data != TaskFormData::fromTask($task)) {
            $this->withinPlan(fn () => $this->tasks->update($task, $data, $principal->user, $via), $task);
            $changed[] = 'fields';
        }
        $status = $plan['status'];
        if ($status instanceof BoardColumn && $this->withinPlan(fn (): bool => $this->tasks->moveToColumn($task, $status->getId(), $principal->user, $via, $plan['transition']), $task)) {
            $changed[] = 'status';
        }
        foreach ($plan['add'] as $user) {
            $this->members->assign($task, new TaskMemberFormData($user, TaskMemberRole::Assignee), $principal->user);
            $changed[] = 'assignees';
        }
        foreach ($plan['rem'] as $apiId) {
            foreach ($task->getMembers() as $member) {
                if ($member->getMemberRole() === TaskMemberRole::Assignee && $this->users->apiId($member->getUser()) === $apiId) {
                    $this->members->unassign($task, $member->getId(), $principal->user);
                    $changed[] = 'assignees';
                }
            }
        }

        return array_values(array_unique($changed));
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(int $index, mixed $id, TaskApiRefusal $refusal): array
    {
        return ['index' => $index, 'id' => is_string($id) ? $id : null, 'status' => $refusal->status, 'ECODE' => $refusal->ecode, 'err' => $refusal->getMessage()] + $refusal->extra;
    }

    /**
     * @param array<int, array<string, mixed>> $failures by index
     */
    private function bulkRefused(array $failures): TaskApiRefusal
    {
        ksort($failures);

        return new TaskApiRefusal(409, 'BULK_001', 'Bulk update refused: nothing was changed', ['failures' => array_values($failures)]);
    }

    /**
     * `DELETE /v2/task/{id}`: erased with its subtasks, tracked time kept (owner, Q-O5).
     *
     * @throws TaskApiRefusal
     */
    public function deleteTask(TaskApiPrincipal $principal, string $taskId): TaskBoard
    {
        $this->audit->requireListener();
        $task  = $this->guard->task($principal, $taskId, TaskApiCapability::DeleteTask);
        $board = $task->getBoard();
        if ($this->trash instanceof TaskBoardTrash) {
            // Since 3.15.0: delete is "move to trash" everywhere (owner, spec 274).
            $this->moveToTrash($principal, $task);

            return $board;
        }
        try {
            // Since 2.22.0 (audit SU-L1): the levels of the tree go in one transaction (the eraser flushes level by level).
            // @igor-ignore - The closure runs once, now, inside run(); the stateless transaction keeps no reference to it.
            $this->transaction->run(fn (): int => $this->eraser->eraseTask($task, $principal->user));
        } catch (TaskLinkedToProviderException) {
            throw new TaskApiRefusal(409, 'TASK_002', 'The task follows a provider: unlink its board first');
        }
        $this->audit->written($principal, 'task.delete', $board, $taskId);

        return $board;
    }

    /**
     * Since 3.15.0 (Beacon spec 274, `trash.enabled`): the task and its subtasks to the trash (what `DELETE /v2/task/{id}`
     * does then). A task that follows a provider is refused (`TASK_002`).
     *
     * @throws TaskApiRefusal
     */
    public function trash(TaskApiPrincipal $principal, string $taskId): TaskBoardTrashEntry
    {
        $this->audit->requireListener();

        return $this->moveToTrash($principal, $this->guard->task($principal, $taskId, TaskApiCapability::DeleteTask));
    }

    /**
     * Since 3.17.0 (TB-TRASH-BATCH, Beacon 2026-12-02): up to {@see self::TRASH_MAX} tasks of ONE list (board) to the trash in
     * one batch (`POST /v2/task/trash`, Beacon's MCP `task_trash`), each with its subtasks — all or nothing. Every id is
     * checked first as `DELETE /v2/task/{id}` checks it (the task's reach and `DeleteTask`; an unknown id, a task of another
     * space or one the caller may not see is the same `404`); any failure refuses the whole call (`BULK_001` with the
     * failures by index), as does an id given twice (`INPUT_002`) or tasks of two lists (`BULK_004`). Then one access check
     * and one board row lock in one transaction ({@see TaskBoardTrash::trashTasks()}): a task another request trashed,
     * erased or moved meanwhile refuses the batch (`TRASH_001`), nothing moves. The batch's title is the first task's.
     *
     * @param list<string> $taskIds in the caller's order (the first names the batch)
     *
     * @throws TaskApiRefusal
     */
    public function trashMany(TaskApiPrincipal $principal, array $taskIds): TaskBoardTrashEntry
    {
        $this->audit->requireListener();
        $trash = $this->trash ?? throw TaskApiRefusal::notFound();
        if ($taskIds === []) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid task_ids: at least one');
        }
        if (count($taskIds) > self::TRASH_MAX) {
            throw new TaskApiRefusal(400, 'BULK_003', 'At most ' . self::TRASH_MAX . ' tasks in one trash batch');
        }
        $failures = [];
        $tasks    = [];
        $seen     = [];
        foreach (array_values($taskIds) as $index => $id) {
            try {
                if ($id === '') {
                    throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid id');
                }
                // Byte for byte (REQ-SEC-006): `ABC` and `abc` are two ids, as the guard compares them.
                if (isset($seen[$id])) {
                    throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid id: twice in one trash batch');
                }
                $seen[$id] = true;
                // REQ-SEC-006: the guard compares the id exactly (a collation's look-alike is not found).
                $tasks[$index] = $this->guard->task($principal, $id, TaskApiCapability::DeleteTask);
            } catch (TaskApiRefusal $refusal) {
                $failures[$index] = $this->failure($index, $id, $refusal);
            }
        }
        if ($failures !== []) {
            ksort($failures);

            throw new TaskApiRefusal(409, 'BULK_001', 'Trash batch refused: nothing was moved', ['failures' => array_values($failures)]);
        }
        $tasks = array_values($tasks);
        $board = $tasks[0]->getBoard();
        foreach ($tasks as $task) {
            if ($task->getBoard()->getId() !== $board->getId()) {
                throw new TaskApiRefusal(400, 'BULK_004', 'A trash batch stays within one list');
            }
        }
        try {
            $entry = $trash->trashTasks($tasks, $principal->user, TaskApiTrashOperations::channel($principal));
        } catch (TaskLinkedToProviderException) {
            throw new TaskApiRefusal(409, 'TASK_002', 'A task follows a provider: unlink its board first');
        } catch (TaskBoardTrashException $refused) {
            throw TaskApiTrashOperations::refused($refused);
        }
        // Each task as `DELETE /v2/task/{id}` reports it, then the batch's bulk event (the host's audit sees one call).
        foreach ($tasks as $task) {
            $this->audit->written($principal, 'task.trash', $board, $task->getId(), ['batch' => $entry->getId()]);
        }
        $this->audit->bulkWritten($principal, $board->getTenantKey(), array_map(static fn (Task $task): string => $task->getId(), $tasks));

        return $entry;
    }

    /**
     * @throws TaskApiRefusal
     */
    private function moveToTrash(TaskApiPrincipal $principal, Task $task): TaskBoardTrashEntry
    {
        $trash = $this->trash ?? throw TaskApiRefusal::notFound();
        $board = $task->getBoard();
        try {
            $entry = $trash->trashTasks([$task], $principal->user, TaskApiTrashOperations::channel($principal));
        } catch (TaskLinkedToProviderException) {
            throw new TaskApiRefusal(409, 'TASK_002', 'The task follows a provider: unlink its board first');
        } catch (TaskBoardTrashException $refused) {
            throw TaskApiTrashOperations::refused($refused);
        }
        $this->audit->written($principal, 'task.trash', $board, $task->getId(), ['batch' => $entry->getId()]);

        return $entry;
    }

    /**
     * `POST /v2/task/{id}/comment`. Mentions work as in the UI's box: each candidate written "@Label" in the text is mentioned,
     * so `TASK_MENTION` and the host's notifications follow. ClickUp's structured mention fields are not read.
     *
     * @throws TaskApiRefusal
     */
    public function addComment(TaskApiPrincipal $principal, string $taskId, TaskApiInput $input): TaskComment
    {
        $this->audit->requireListener();
        $task = $this->guard->task($principal, $taskId, TaskApiCapability::Comment);
        $body = (string) $input->string('comment_text', true);
        $this->validate($body, TaskConstraints::commentBody(), 'comment_text');
        $mentioned = [];
        foreach ($this->mentionCandidates->candidates($task) as $candidate) {
            if ($candidate->isWrittenIn($body)) {
                $mentioned[] = $candidate->id;
            }
        }
        // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
        $comment = $this->comments->add($task, $principal->user, $body, $mentioned);
        $this->audit->written($principal, 'comment.create', $task->getBoard(), $taskId, ['comment' => $comment->getId()]);

        return $comment;
    }

    /**
     * Since 2.16.0 (spec 234): `PUT /v2/comment/{id}` (`comment_text`). The comment's task must be one the token may
     * comment on (its tenant and reach, as `POST /v2/task/{id}/comment`), then `api.hooks.comment_edit_policy` decides
     * (default: its author only). A comment that does not exist, is deleted, is out of reach or may not be edited is
     * 404 alike, so nothing tells them apart. Mentions work as on create.
     *
     * @throws TaskApiRefusal
     */
    public function editComment(TaskApiPrincipal $principal, string $commentId, TaskApiInput $input): TaskComment
    {
        $this->audit->requireListener();
        $comment = $this->commentRepository->findById($commentId);
        if (!$comment instanceof TaskComment || $comment->getId() !== $commentId || $comment->isDeleted()) {
            throw TaskApiRefusal::notFound();
        }
        try {
            $task = $this->guard->task($principal, $comment->getTask()->getId(), TaskApiCapability::Comment);
        } catch (TaskApiRefusal) {
            throw TaskApiRefusal::notFound();
        }
        if (!$this->commentEdits->mayEdit($principal, Snapshots::comment($comment))) {
            throw TaskApiRefusal::notFound();
        }
        $body = (string) $input->string('comment_text', true);
        $this->validate($body, TaskConstraints::commentBody(), 'comment_text');
        $mentioned = [];
        foreach ($this->mentionCandidates->candidates($task) as $candidate) {
            if ($candidate->isWrittenIn($body)) {
                $mentioned[] = $candidate->id;
            }
        }
        // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
        $this->comments->edit($comment, $principal->user, $body, $mentioned);
        $this->audit->written($principal, 'comment.update', $task->getBoard(), $task->getId(), ['comment' => $comment->getId()]);

        return $comment;
    }

    /**
     * `POST /v2/task/{id}/attachment` (multipart, field `attachment`): stored by the host, with all its upload checks (FR-014).
     *
     * @throws TaskApiRefusal
     *
     * @return array{0: Task, 1: TaskApiAttachment, 2: bool} 2 (since 2.23.0, audit SU2-I1): whether the store committed its work, so a replay may reuse it
     */
    public function addAttachment(TaskApiPrincipal $principal, string $taskId, ?UploadedFile $file, ?TaskApiAttachment $stored = null): array
    {
        $this->audit->requireListener();
        $task = $this->guard->task($principal, $taskId, TaskApiCapability::EditTasks);
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid attachment');
        }
        // Since 2.22.0 (Beacon spec 241 T020): `$stored`, what the host stored in an earlier attempt of the same request (a
        // write unit's replay): it is not asked again, so a replay leaves one file.
        if ($stored instanceof TaskApiAttachment) {
            $attachment = $stored;
            $committed  = true;
        } else {
            $before     = $this->commits?->count();
            $attachment = $this->attachments->store($principal, $task, $file);
            // Audit SU2-I1: only a store whose work is committed (the ledger moved during store()) may be reused by a replay.
            // A store that writes its record in the request's transaction is rolled back with it: asked again.
            $committed = $before !== null && $this->commits?->count() !== $before;
        }
        $this->audit->written($principal, 'attachment.create', $task->getBoard(), $taskId, ['attachment' => $attachment->id]);

        return [$task, $attachment, $committed];
    }

    /**
     * `POST` and `DELETE /v2/task/{id}/tag/{name}`.
     *
     * @throws TaskApiRefusal
     */
    public function tag(TaskApiPrincipal $principal, string $taskId, string $name, bool $add): Task
    {
        $this->audit->requireListener();
        $task       = $this->guard->task($principal, $taskId, TaskApiCapability::EditTasks);
        $name       = trim($name);
        $data       = TaskFormData::fromTask($task);
        $data->tags = $add
            ? $this->tags([...$task->getTags(), $name])
            : array_values(array_filter($task->getTags(), static fn (string $tag): bool => mb_strtolower($tag) !== mb_strtolower($name)));
        $this->withinPlan(fn () => $this->tasks->update($task, $data, $principal->user, self::via($principal)), $task);
        $this->audit->written($principal, $add ? 'tag.add' : 'tag.remove', $task->getBoard(), $taskId, [], ['tags']);

        return $task;
    }

    /**
     * Since 3.21.0: `PUT /v2/task/{id}/vote` (`$up`) and `DELETE /v2/task/{id}/vote`: the token's person votes for the task
     * or takes the vote back. Idempotent: voting twice or taking back a vote there is none is the same answer. Needs the
     * right to comment (levels `my_tasks`, `tasks` and `full`), and a board with votes on (409 `VOTE_001`; an archived task
     * 409 `VOTE_002`). Answers the task's votes and whether the person voted.
     *
     * @throws TaskApiRefusal
     *
     * @return array{task: Task, votes: int, voted: bool}
     */
    public function vote(TaskApiPrincipal $principal, string $taskId, bool $up): array
    {
        $this->audit->requireListener();
        $task  = $this->guard->task($principal, $taskId, TaskApiCapability::Comment);
        $votes = $this->votes ?? throw new TaskApiRefusal(409, 'VOTE_001', 'Votes are not available');
        try {
            $changed = $up ? $votes->vote($task, $principal->user) : $votes->unvote($task, $principal->user);
        } catch (TaskVoteRefusedException $refused) {
            throw $refused->reason === TaskVoteRefusedException::ARCHIVED ? new TaskApiRefusal(409, 'VOTE_002', 'The task is archived: its votes cannot change') : new TaskApiRefusal(409, 'VOTE_001', 'Votes are off on this board');
        }
        if ($changed) {
            $this->audit->written($principal, $up ? 'vote.add' : 'vote.remove', $task->getBoard(), $taskId, [], ['votes']);
        }

        return ['task' => $task, 'votes' => $votes->count($taskId), 'voted' => $up];
    }

    /**
     * `POST /v2/task/{id}/field/{field_id}`: custom fields are a provider's, read-only here (owner, Q-O3).
     *
     * @throws TaskApiRefusal
     */
    public function setField(TaskApiPrincipal $principal, string $taskId, string $fieldId = '', ?TaskApiInput $input = null): Task
    {
        $this->audit->requireListener();
        $task = $this->guard->task($principal, $taskId, TaskApiCapability::EditTasks);
        // Since 2.19.0 (FR-028): a native field of the task's board is writable; any other (a provider's) stays 409.
        $field = $this->customFields?->fieldOfBoard($task->getBoard(), $fieldId);
        if (!$field instanceof TaskCustomField || !$input instanceof TaskApiInput) {
            throw new TaskApiRefusal(409, 'FIELD_001', 'Custom fields are read-only: a provider sync owns them');
        }
        if (!$input->has('value')) {
            throw new TaskApiRefusal(400, 'INPUT_001', 'Missing value');
        }
        try {
            $this->customFields?->setField($task, $field->getId(), $input->raw('value'), $principal->user);
        } catch (TaskCustomFieldRefusedException) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid value');
        }
        $this->audit->written($principal, 'field.set', $task->getBoard(), $taskId, ['field' => $field->getId()], ['custom_fields']);

        return $task;
    }

    /**
     * `POST /v2/task/{id}/dependency` (`depends_on` or `dependency_of`) and `POST /v2/task/{id}/link/{links_to}`.
     *
     * @throws TaskApiRefusal
     */
    public function relate(TaskApiPrincipal $principal, string $taskId, string $otherId, TaskDependencyType $type): Task
    {
        $this->audit->requireListener();
        $task  = $this->guard->task($principal, $taskId, TaskApiCapability::EditTasks);
        $other = $this->guard->task($principal, $otherId, TaskApiCapability::ReadOwn);
        try {
            // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
            $this->dependencies->add($task, $other, $type, $principal->user);
        } catch (InvalidTaskDependencyException $invalid) {
            throw $invalid->reason === InvalidTaskDependencyException::REASON_OTHER_BOARD ? new TaskApiRefusal(400, 'LINK_002', 'Dependencies stay within a board') : new TaskApiRefusal(400, 'LINK_001', 'This dependency is not allowed');
        }
        $this->audit->written($principal, $type === TaskDependencyType::Related ? 'link.add' : 'dependency.add', $task->getBoard(), $taskId, ['other' => $other->getId()]);

        return $task;
    }

    /**
     * `DELETE /v2/task/{id}/dependency` and `DELETE /v2/task/{id}/link/{links_to}`: the relations of these types between
     * the two tasks.
     *
     * @param list<TaskDependencyType> $types
     *
     * @throws TaskApiRefusal
     */
    public function unrelate(TaskApiPrincipal $principal, string $taskId, string $otherId, array $types, ?bool $taskWaits): Task
    {
        $this->audit->requireListener();
        $task    = $this->guard->task($principal, $taskId, TaskApiCapability::EditTasks);
        $other   = $this->guard->task($principal, $otherId, TaskApiCapability::ReadOwn);
        $removed = 0;
        foreach ($this->dependencies->findBetween($task, $other) as $dependency) {
            $type = $dependency->getDependencyType();
            if (!in_array($type, $types, true) || ($taskWaits !== null && $this->waits($dependency->getSourceTask()->getId() === $task->getId(), $type) !== $taskWaits)) {
                continue;
            }
            // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
            $this->dependencies->remove($task, $dependency->getId(), $principal->user);
            ++$removed;
        }
        if ($removed === 0) {
            throw TaskApiRefusal::notFound();
        }
        $this->audit->written($principal, in_array(TaskDependencyType::Related, $types, true) ? 'link.remove' : 'dependency.remove', $task->getBoard(), $taskId, ['other' => $other->getId()]);

        return $task;
    }

    /** Whether, in this relation, the task waits on the other one (ClickUp's `depends_on`). */
    private function waits(bool $taskIsSource, TaskDependencyType $type): bool
    {
        return $taskIsSource ? $type === TaskDependencyType::BlockedBy : $type === TaskDependencyType::Blocks;
    }

    /**
     * Description, priority, dates and estimate, as the task form takes them.
     *
     * @throws TaskApiRefusal
     */
    private function applyFields(TaskFormData $data, TaskApiInput $input): void
    {
        foreach (['markdown_content', 'description'] as $field) {
            if ($input->has($field)) {
                $data->description = $input->string($field);

                break;
            }
        }
        if ($input->has('priority')) {
            $priority       = $input->int('priority');
            $data->priority = $priority === null ? TaskPriority::Normal : (self::PRIORITIES[$priority] ?? throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid priority'));
        }
        if ($input->has('due_date')) {
            $data->dueAt = $input->date('due_date');
        }
        if ($input->has('start_date')) {
            $data->startAt = $input->date('start_date');
        }
        if ($input->has('time_estimate')) {
            $estimate               = $input->int('time_estimate');
            $data->estimatedMinutes = $estimate === null ? null : intdiv($estimate, 60000);
        }
        if (TaskConstraints::startsAfterDue($data->startAt, $data->dueAt)) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid start_date: after the due date');
        }
    }

    /**
     * Since 2.16.0 (Beacon spec 234, FR-061): `template_id`, read only with `task_templates.enabled` (else it is an
     * unknown field, warned). The template must be one the board offers the person ({@see TaskTemplateManager::usable()});
     * any other id — unknown, of another board or tenant, or not allowed — is the same 400, so nothing about it leaks.
     * Its description, tags and default column fill only what the body does not set (`markdown_content` / `description`,
     * `tags`, `status`). The column goes through the same create path as a `status` (seam for a transition policy).
     *
     * @throws TaskApiRefusal
     *
     * @return string|null the template's id
     */
    private function applyTemplate(TaskApiPrincipal $principal, TaskBoard $board, TaskFormData $data, TaskApiInput $input): ?string
    {
        if (!$this->templates instanceof TaskTemplateManager) {
            return null;
        }
        $id = $input->string('template_id');
        if ($id === null) {
            return null;
        }
        $template = $this->templates->usable($principal->user, $board, $id);
        if (!$template instanceof TaskTemplate) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid template_id');
        }
        $this->templates->prefill(
            $template,
            $board,
            $data,
            description: !$input->hasAny('markdown_content', 'description'),
            tags: !$input->has('tags'),
            column: !$input->has('status'),
        );

        return $template->getId();
    }

    /**
     * A board's column by its name, case aside (ClickUp's status).
     *
     * @throws TaskApiRefusal
     */
    private function columnOf(TaskBoard $board, ?string $status): ?BoardColumn
    {
        if ($status === null) {
            return null;
        }
        foreach ($board->getColumns() as $column) {
            if (mb_strtolower($column->getName()) === mb_strtolower($status)) {
                return $column;
            }
        }

        throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid status');
    }

    /**
     * The people named, each one the board's assignee rule allows.
     *
     * @param list<string> $apiIds
     *
     * @throws TaskApiRefusal
     *
     * @return list<object>
     */
    private function assignable(TaskBoard $board, array $apiIds): array
    {
        $allowed = $this->members->assignableUsers($board);
        $users   = [];
        foreach ($apiIds as $apiId) {
            $user = $this->users->find($apiId);
            if ($user === null || ($allowed !== null && !in_array($user, $allowed, true))) {
                throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid assignee');
            }
            $users[] = $user;
        }

        return $users;
    }

    /**
     * The task form's rules for tags: each a valid name, at most {@see self::MAX_TAGS}.
     *
     * @param list<string> $tags
     *
     * @throws TaskApiRefusal
     *
     * @return list<string>
     */
    private function tags(array $tags): array
    {
        $tags = array_values(array_unique(array_map(trim(...), $tags)));
        foreach ($tags as $tag) {
            $this->validate($tag, TaskConstraints::tagName(), 'tags');
        }
        if (count($tags) > self::MAX_TAGS) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid tags: at most ' . self::MAX_TAGS);
        }

        return $tags;
    }

    /**
     * @throws TaskApiRefusal
     */
    private function title(?string $name): string
    {
        $title = trim((string) $name);
        $this->validate($title, TaskConstraints::taskTitle(), 'name');

        return $title;
    }

    /**
     * @param list<Constraint> $constraints
     *
     * @throws TaskApiRefusal
     */
    private function validate(mixed $value, array $constraints, string $field): void
    {
        if ($this->validator->validate($value, $constraints)->count() > 0) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid ' . $field);
        }
    }

    /**
     * Since 2.21.0 (Beacon spec 239, audit SF-M1): the columns a locked update's `status` fields enter, read before the
     * transaction so they are locked before the tasks (the fixed order). A status the board lacks is left to the item's
     * own check, which refuses it in its place.
     *
     * @param array<int, Task> $tasks
     * @param array<int, TaskApiInput> $inputs by the same keys
     *
     * @return list<string>
     */
    private function statusColumnIds(array $tasks, array $inputs): array
    {
        $ids = [];
        foreach ($tasks as $index => $task) {
            $input = $inputs[$index];
            if (!$input->has('status')) {
                continue;
            }
            try {
                $column = $this->columnOf($task->getBoard(), $input->string('status', true));
                if ($column instanceof BoardColumn) {
                    $ids[] = $column->getId();
                }
            } catch (TaskApiRefusal) {
                continue;
            }
        }

        return $ids;
    }

    /**
     * @param list<string> $columnIds
     */
    private function lockColumns(array $columnIds): void
    {
        if ($columnIds !== []) {
            $this->rowLock?->lockColumns($columnIds);
        }
    }

    /**
     * Since 2.2.1 (audit IB-L1): the host's limit refusing a write after the checks above (it changed in between) is 403
     * `PLAN_002`, never a 500.
     *
     * @template T
     *
     * @param callable(): T $write
     * @param Task|null $task since 2.21.0: the existing task the write changes; a `conflict` on it is 409 `TASK_409`
     *
     * @throws TaskApiRefusal
     *
     * @return T
     */
    private function withinPlan(callable $write, ?Task $task = null): mixed
    {
        try {
            return $write();
        } catch (TaskReopenRefusedException) {
            throw new TaskApiRefusal(403, 'PLAN_002', 'The limit of active tasks is reached');
        } catch (ColumnTransitionRefusedException $refused) {
            // Since 2.16.0 (spec 234, FR-015 / FR-017).
            throw TaskApiRefusal::transitionRefused($refused);
        } catch (TaskCustomFieldRefusedException) {
            // Since 3.27.0: a value of `transition.custom_fields` the field does not take, or a field of another board.
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid transition');
        } catch (TaskTreeRefusedException $refused) {
            // Since 2.20.0: a subtask past `max_subtask_depth` (PARENT_005). Since 2.21.0 (audit SF-2): a write on an existing
            // task that changed meanwhile is TASK_409 with its current revision.
            throw $task instanceof Task ? TaskApiRefusal::taskWriteRefused($refused, $task) : TaskApiRefusal::treeRefused($refused);
        }
    }
}
