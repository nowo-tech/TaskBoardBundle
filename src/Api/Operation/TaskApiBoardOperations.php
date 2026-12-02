<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Operation;

use InvalidArgumentException;
use Nowo\TaskBoardBundle\Api\Repository\TaskApiQueryRepository;
use Nowo\TaskBoardBundle\Api\Security\TaskApiGuard;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Api\TaskApiInput;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Dto\BoardColumnFormData;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\Event\TaskBoardQuotaCheckEvent;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Exception\TaskReopenRefusedException;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructureRefusedException;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Security\TenantAwareTaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Service\BoardColumnManager;
use Nowo\TaskBoardBundle\Service\TaskBoardCreator;
use Nowo\TaskBoardBundle\Service\TaskBoardEditor;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Transition\HumansOnlyColumnTransitionPolicy;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Validator\ValidatorInterface;

use function array_map;
use function array_unique;
use function count;
use function in_array;
use function sort;
use function trim;
use function usort;

/**
 * Since 2.2.0 (spec 213, Full management): boards and their columns, through the services the UI uses. Columns are not in
 * ClickUp's API: they are statuses here, with four documented paths of their own (owner, Q-O2). Every operation needs the
 * board's manage decision (`canManageBoard`), or the create check for a new board, and a `Full` token.
 *
 * Since 2.16.0 (audit PC-M1): an `api` / `mcp` caller ({@see HumansOnlyColumnTransitionPolicy::MACHINE_CHANNELS}) may not
 * lift a *humans only* gate through the columns: changing a column's `humans_only`, deleting a flagged column, or adding
 * or reordering columns so that a flagged last column (the completion column) is no longer last (since 2.19.0, on a
 * typed board: adding a done or closed column, or retyping a column into or out of the done columns, while a done column
 * is flagged) is refused with the policy's own answer (403 `STATUS_HUMANS_ONLY`), before anything changes. A deletion also asks the column transition
 * policy for every task it moves (operation `column_delete`), all or none.
 *
 * Since 3.10.0 (Beacon 2026-12-01): such a caller may **raise** a gate — `humans_only: true` on a new column, or false to
 * true on an existing one; a flagged new column may take the completion — unless `api.machine_may_tighten_humans_only`
 * is false (the 3.9 rule). Lowering a gate stays refused. The `API_WRITE` event names `humans_only` in `changedFields`
 * when a write sets it.
 */
final readonly class TaskApiBoardOperations
{
    /** ClickUp's list fields with no equivalent on a board. */
    public const NOT_SUPPORTED = ['due_date', 'due_date_time', 'priority', 'assignee', 'status', 'unset_status'];

    public function __construct(
        private TaskApiGuard $guard,
        private TaskApiAudit $audit,
        private TaskBoardAccessCheckerInterface $accessChecker,
        private TaskBoardCreator $creator,
        private TaskBoardEditor $editor,
        private TaskBoardEraser $eraser,
        private BoardColumnManager $columns,
        private TaskApiQueryRepository $queries,
        private ValidatorInterface $validator,
        /** The tasks one `DELETE` erases per batch; the eraser stops at its time budget either way. */
        private int $eraseBatchSize = 200,
        /** @var list<string> Since 2.9.0: the icon ids a column `icon` may name besides an emoji (`board.column_icons`, `board.default_columns`). */
        private array $columnIconIds = [],
        // Since 3.10.0 (Beacon 2026-12-01, `api.machine_may_tighten_humans_only`): api / mcp may raise a gate, never lower it.
        private bool $machineMayTightenHumansOnly = true,
        // Since 3.15.0 (Beacon spec 274): with `trash.enabled`, DELETE moves the board to the trash.
        private ?TaskBoardTrash $trash = null,
    ) {
    }

    /**
     * `POST /v2/space/{space_id}/list`: a board in the space's tenant, which the token must reach as a whole.
     *
     * @throws TaskApiRefusal
     */
    public function createBoard(TaskApiPrincipal $principal, string $spaceId, TaskApiInput $input): TaskBoard
    {
        $this->audit->requireListener();
        $space = $this->guard->space($principal, $spaceId, TaskApiCapability::ManageBoards);
        if (!$principal->where->reachesTenant($space->tenantKey)) {
            throw TaskApiRefusal::notFound();
        }
        $allowed = $this->accessChecker instanceof TenantAwareTaskBoardAccessCheckerInterface
            ? $this->accessChecker->canCreateBoard($principal->user, $space->tenantKey)
            : $this->accessChecker->canCreateBoard($principal->user);
        if (!$allowed) {
            throw TaskApiRefusal::permissionRefused();
        }
        $data = new TaskBoardFormData(name: $this->text($input->string('name', true), TaskConstraints::boardName(), 'name'), description: $this->description($input));
        $this->audit->requireQuota(TaskBoardQuotaCheckEvent::ACTION_BOARD_CREATE, $space->tenantKey, null, $principal->user);

        $board = $this->creator->create($data, $principal->user, $space->tenantKey);
        $this->audit->written($principal, 'board.create', $board, null);

        return $board;
    }

    /**
     * `PUT /v2/list/{id}`: name and description; the slug stays.
     *
     * @throws TaskApiRefusal
     */
    public function updateBoard(TaskApiPrincipal $principal, string $boardId, TaskApiInput $input): TaskBoard
    {
        $this->audit->requireListener();
        $board       = $this->guard->board($principal, $boardId, TaskApiCapability::ManageBoards);
        $name        = $input->has('name') ? $this->text($input->string('name', true), TaskConstraints::boardName(), 'name') : $board->getName();
        $description = $input->hasAny('content', 'markdown_content') ? $this->description($input) : $board->getDescription();
        $this->editor->update($board, $name, $description, $principal->user);
        $this->audit->written($principal, 'board.update', $board, null);

        return $board;
    }

    /**
     * `DELETE /v2/list/{id}`: every task erased, tracked time kept, then the board. One call works within the eraser's time
     * budget; false when the client must call again (202). A board linked to a provider is refused: unlink it first.
     *
     * @throws TaskApiRefusal
     */
    public function deleteBoard(TaskApiPrincipal $principal, string $boardId): bool
    {
        $this->audit->requireListener();
        $board = $this->guard->board($principal, $boardId, TaskApiCapability::ManageBoards);
        if ($this->queries->hasConnection($board->getId())) {
            throw new TaskApiRefusal(409, 'LIST_002', 'The board follows a provider: unlink it first');
        }
        if ($this->trash instanceof TaskBoardTrash) {
            // Since 3.15.0: delete is "move to trash" everywhere (owner, spec 274).
            $this->moveToTrash($principal, $board, false);

            return true;
        }
        $done = $this->eraser->deleteBoard($board, $principal->user, $this->eraseBatchSize)->done;
        $this->audit->written($principal, $done ? 'board.delete' : 'board.delete_progress', $board, null);

        return $done;
    }

    /**
     * Since 3.15.0 (Beacon spec 274, `trash.enabled`): the board and its tasks to the trash (what `DELETE /v2/list/{id}`
     * does then). A board linked to a provider is refused (`LIST_002`).
     *
     * @throws TaskApiRefusal
     */
    public function trashBoard(TaskApiPrincipal $principal, string $boardId): TaskBoardTrashEntry
    {
        $this->audit->requireListener();

        return $this->moveToTrash($principal, $this->guard->board($principal, $boardId, TaskApiCapability::ManageBoards), false);
    }

    /**
     * Since 3.15.0 (spec 274): `POST /v2/list/{id}/empty` — every task of the board to the trash; the board stays.
     *
     * @throws TaskApiRefusal
     */
    public function emptyBoard(TaskApiPrincipal $principal, string $boardId): TaskBoardTrashEntry
    {
        $this->audit->requireListener();

        return $this->moveToTrash($principal, $this->guard->board($principal, $boardId, TaskApiCapability::ManageBoards), true);
    }

    /**
     * `POST /v2/list/{id}/status`: a column at the end. `status` is its name, `color` a hex colour, `icon` (since 2.9.0) one
     * emoji or an offered icon id.
     *
     * @throws TaskApiRefusal
     */
    public function createColumn(TaskApiPrincipal $principal, string $boardId, TaskApiInput $input): TaskBoard
    {
        $this->audit->requireListener();
        $board = $this->guard->boardColumns($principal, $boardId);
        $data  = $this->columnData($input, new BoardColumnFormData());
        // Audit PC-M1: a new column goes last; on an untyped board it would take the completion away from a flagged last
        // column. Since 2.19.0 (FR-033): on a typed board only a new done or closed column changes the done columns.
        $changesDone = $data->type instanceof ColumnType ? $data->type->isDone() : !ColumnTypes::typed(ColumnTypes::ordered($board));
        // Since 3.10.0: a flagged new column is a tighter gate (allowed unless the host keeps the strict rule), and a flagged
        // new column that takes the completion keeps it behind a gate.
        $tightens = $data->humansOnly && $this->machineMayTightenHumansOnly;
        if ($this->machine($principal) && (($data->humansOnly && !$tightens) || ($changesDone && !$tightens && $this->flaggedDone($board)))) {
            throw TaskApiRefusal::humansOnly();
        }
        // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
        $column = $this->columnWrite(fn (): BoardColumn => $this->columns->add($board, $data, $principal->user));
        $this->audit->written($principal, 'column.create', $board, null, ['column' => $column->getId()], $data->humansOnly ? ['humans_only'] : []);

        return $board;
    }

    /**
     * `PUT /v2/list/{id}/status/{status_id}`.
     *
     * @throws TaskApiRefusal
     */
    public function updateColumn(TaskApiPrincipal $principal, string $boardId, string $columnId, TaskApiInput $input): TaskBoard
    {
        $this->audit->requireListener();
        $board  = $this->guard->boardColumns($principal, $boardId);
        $column = $this->column($board, $columnId);
        $data   = $this->columnData($input, new BoardColumnFormData($column->getName(), $column->getColor(), $column->getIcon(), humansOnly: $column->isHumansOnly()));
        // Audit PC-M1: the flag is the people's setting; sending its current value changes nothing and is accepted.
        // Since 3.10.0: raising it (false to true) is allowed unless the host keeps the strict rule; clearing it never is.
        $raised = $data->humansOnly && !$column->isHumansOnly();
        if ($this->machine($principal) && $data->humansOnly !== $column->isHumansOnly() && (!$raised || !$this->machineMayTightenHumansOnly)) {
            throw TaskApiRefusal::humansOnly();
        }
        // Since 2.19.0 (FR-033): a retype into or out of the done columns moves the completion, as a reorder does.
        $retyped = $data->type instanceof ColumnType && $data->type !== ColumnTypes::of($column);
        if ($retyped && $this->machine($principal) && ($data->type->isDone() || ColumnTypes::isDone($column)) && $this->flaggedDone($board)) {
            throw TaskApiRefusal::humansOnly();
        }
        $this->columnWrite(function () use ($column, $data, $principal): BoardColumn {
            $this->columns->update($column, $data, $principal->user);

            return $column;
        });
        $this->audit->written($principal, 'column.update', $board, null, ['column' => $columnId], $raised ? ['humans_only'] : []);

        return $board;
    }

    /**
     * `DELETE /v2/list/{id}/status/{status_id}`: its tasks go to the first remaining column; the last column stays (409).
     *
     * @throws TaskApiRefusal
     */
    public function deleteColumn(TaskApiPrincipal $principal, string $boardId, string $columnId): TaskBoard
    {
        $this->audit->requireListener();
        $board  = $this->guard->boardColumns($principal, $boardId);
        $column = $this->column($board, $columnId);
        // Audit PC-M1: deleting a flagged column lifts its gate, as clearing the flag would.
        if ($this->machine($principal) && $column->isHumansOnly()) {
            throw TaskApiRefusal::humansOnly();
        }
        try {
            if (!$this->columns->delete($column, $principal->user, new ColumnTransitionVia($principal->channel, ColumnTransitionVia::OP_COLUMN_DELETE))) {
                throw new TaskApiRefusal(409, 'LIST_001', 'A board keeps at least one column');
            }
        } catch (TaskReopenRefusedException) {
            throw new TaskApiRefusal(403, 'PLAN_002', 'The limit of active tasks is reached');
        } catch (ColumnTransitionRefusedException $refused) {
            // Audit PC-M1: a task the deletion would move is refused; nothing changed.
            throw TaskApiRefusal::transitionRefused($refused);
        } catch (TaskBoardRestructureRefusedException) {
            // Audit PW-H1: the board's folder shares its statuses with boards the caller may not restructure.
            throw TaskApiRefusal::permissionRefused();
        } catch (TaskTreeRefusedException) {
            // Since 2.21.1 (audit SF3-L1): a task of the column changed meanwhile; nothing was written.
            throw TaskApiRefusal::statusStale();
        }
        $this->audit->written($principal, 'column.delete', $board, null, ['column' => $columnId]);

        return $board;
    }

    /**
     * `PUT /v2/list/{id}/status/order`: `order` lists every column id once.
     *
     * @throws TaskApiRefusal
     */
    public function reorderColumns(TaskApiPrincipal $principal, string $boardId, TaskApiInput $input): TaskBoard
    {
        $this->audit->requireListener();
        $board = $this->guard->boardColumns($principal, $boardId);
        $order = $input->strings('order');
        $given = array_unique($order);
        $known = array_map(static fn (BoardColumn $column): string => $column->getId(), $board->getColumns()->toArray());
        sort($given);
        sort($known);
        if (count($given) !== count($order) || $given !== $known) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid order: list every column once');
        }
        // Audit PC-M1: on an untyped board the completion follows the last column; a flagged last column stays last for
        // api / mcp callers. Since 2.19.0 (FR-033) a typed board's done columns are its done and closed ones, whatever
        // their order.
        $last = $this->lastColumn($board);
        if ($this->machine($principal) && !ColumnTypes::typed(ColumnTypes::ordered($board)) && $last?->isHumansOnly() === true && $order[count($order) - 1] !== $last->getId()) {
            throw TaskApiRefusal::humansOnly();
        }
        try {
            $this->columns->reorder($board, $order, $principal->user);
        } catch (TaskBoardRestructureRefusedException) {
            // Audit PW-H1: the board's folder shares its statuses with boards the caller may not restructure.
            throw TaskApiRefusal::permissionRefused();
        }
        $this->audit->written($principal, 'column.reorder', $board, null);

        return $board;
    }

    /**
     * Since 2.16.0 (audit PC-M1): a caller the bundled *humans only* policy refuses (`api`, `mcp`).
     */
    /**
     * @throws TaskApiRefusal
     */
    private function moveToTrash(TaskApiPrincipal $principal, TaskBoard $board, bool $tasksOnly): TaskBoardTrashEntry
    {
        $trash = $this->trash ?? throw TaskApiRefusal::notFound();
        if ($this->queries->hasConnection($board->getId())) {
            throw new TaskApiRefusal(409, 'LIST_002', 'The board follows a provider: unlink it first');
        }
        try {
            $entry = $tasksOnly
                ? $trash->trashBoardTasks($board, $principal->user, TaskApiTrashOperations::channel($principal))
                : $trash->trashBoard($board, $principal->user, TaskApiTrashOperations::channel($principal));
        } catch (TaskBoardTrashException $refused) {
            throw TaskApiTrashOperations::refused($refused);
        }
        $this->audit->written($principal, $tasksOnly ? 'board.empty' : 'board.trash', $board, null, ['batch' => $entry->getId()]);

        return $entry;
    }

    private function machine(TaskApiPrincipal $principal): bool
    {
        return in_array($principal->channel, HumansOnlyColumnTransitionPolicy::MACHINE_CHANNELS, true);
    }

    /**
     * Since 2.19.0 (FR-033): whether one of the board's done columns (column type; the last column on an untyped board) is
     * flagged humans only.
     */
    private function flaggedDone(TaskBoard $board): bool
    {
        $columns = ColumnTypes::ordered($board);
        foreach ($columns as $column) {
            if ($column->isHumansOnly() && ColumnTypes::isDone($column, $columns)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Since 2.16.0: the board's last column by position (the completion column), none without columns.
     */
    private function lastColumn(TaskBoard $board): ?BoardColumn
    {
        $columns = $board->getColumns()->toArray();
        usort($columns, static fn (BoardColumn $a, BoardColumn $b): int => $a->getPosition() <=> $b->getPosition());

        return $columns === [] ? null : $columns[count($columns) - 1];
    }

    /**
     * @throws TaskApiRefusal
     */
    private function column(TaskBoard $board, string $columnId): BoardColumn
    {
        foreach ($board->getColumns() as $column) {
            if ($column->getId() === $columnId) {
                return $column;
            }
        }

        throw TaskApiRefusal::notFound();
    }

    /**
     * @throws TaskApiRefusal
     */
    private function columnData(TaskApiInput $input, BoardColumnFormData $data): BoardColumnFormData
    {
        if ($input->has('status') || $data->name === '') {
            $data->name = $this->text($input->string('status', true), TaskConstraints::columnName(), 'status');
        }
        if ($input->has('color')) {
            $color = $input->string('color');
            if ($color !== null && $this->validator->validate($color, TaskConstraints::columnColor())->count() > 0) {
                throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid color');
            }
            $data->color = $color;
        }
        // Since 2.19.0 (FR-033): `open`, `custom`, `done` or `closed` (at most two closed columns per board).
        if ($input->has('type')) {
            $type = ColumnType::tryFrom((string) $input->string('type'));
            if (!$type instanceof ColumnType) {
                throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid type');
            }
            $data->type = $type;
        }
        // Since 2.9.0: one emoji or an offered icon id; null or "" removes the icon.
        if ($input->has('icon')) {
            $icon = $input->string('icon');
            $icon = $icon !== null ? trim($icon) : null;
            if ($icon !== null && $icon !== '' && $this->validator->validate($icon, TaskConstraints::columnIcon($this->columnIconIds))->count() > 0) {
                throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid icon');
            }
            $data->icon = $icon;
        }
        // Since 2.16.0 (spec 234, FR-014): only people may move tasks into the column.
        if ($input->has('humans_only')) {
            $data->humansOnly = $input->bool('humans_only') ?? throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid humans_only');
        }

        return $data;
    }

    /**
     * @throws TaskApiRefusal
     */
    private function description(TaskApiInput $input): ?string
    {
        return $input->has('markdown_content') ? $input->string('markdown_content') : $input->string('content');
    }

    /**
     * @param list<Constraint> $constraints
     *
     * @throws TaskApiRefusal
     */
    private function text(?string $value, array $constraints, string $field): string
    {
        $value = trim((string) $value);
        if ($this->validator->validate($value, $constraints)->count() > 0) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid ' . $field);
        }

        return $value;
    }

    /**
     * Since 2.19.0: a column write, with the refusals of a column type.
     *
     * @param callable(): BoardColumn $write
     *
     * @throws TaskApiRefusal
     */
    private function columnWrite(callable $write): BoardColumn
    {
        try {
            return $write();
        } catch (InvalidArgumentException) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid type: a board has at most ' . ColumnType::MAX_CLOSED . ' closed columns');
        } catch (TaskReopenRefusedException) {
            throw new TaskApiRefusal(403, 'PLAN_002', 'The limit of active tasks is reached');
        } catch (TaskBoardRestructureRefusedException) {
            // Audit PW-H1: the board's folder shares its statuses with boards the caller may not restructure.
            throw TaskApiRefusal::permissionRefused();
        } catch (TaskTreeRefusedException) {
            // Since 2.21.1 (audit SF3-L1): a retype found a task of the column changed meanwhile; nothing was written.
            throw TaskApiRefusal::statusStale();
        }
    }
}
