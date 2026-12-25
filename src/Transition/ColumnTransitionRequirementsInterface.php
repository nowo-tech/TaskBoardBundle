<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;

/**
 * Since 3.27.0 (Beacon minor B): which fields a task needs before it enters a column (a reason, a custom field). Set
 * `column_transition_requirements` to a service implementing it; default {@see NoColumnTransitionRequirements}.
 *
 * Asked by every write that asks the column transition policy, once before anything changes (`$transition->locked`
 * false) and once more inside the write's transaction, after the column and its tasks are locked and read again
 * (`$transition->locked` true), and by the requirement reads (the transition dialog, the APIs' requirement endpoints).
 * A custom field that is not one of the task's board fields is never asked for nor shown. Framework-free; must keep no
 * state between calls (worker mode) and answer the same for the same transition.
 *
 * Only the fields named here (or by the policy's {@see ColumnTransitionDecision::fieldsRequired()}) may be written
 * through a transition's input, each with a value (audit ZQC M1). Writes nobody fills in are refused like any other
 * when a field is required: a checklist item (`$transition->via->operation` `checklist`), a column delete
 * (`column_delete`), a board move (`board_move`), and Duplicate and a recurring task's next occurrence (a `create`, as
 * a person's, with `$transition->via->origin` {@see ColumnTransitionVia::ORIGIN_COPY} or
 * {@see ColumnTransitionVia::ORIGIN_RECURRENCE}; null for a person's or a client's own write). Return `[]` for what to
 * exempt, e.g.
 * `if ($transition->via->origin !== null || in_array($transition->via->operation, [ColumnTransitionVia::OP_CHECKLIST, ColumnTransitionVia::OP_COLUMN_DELETE, ColumnTransitionVia::OP_BOARD_MOVE], true)) { return []; }`.
 */
interface ColumnTransitionRequirementsInterface
{
    /**
     * @return list<TransitionField>
     */
    public function requiredFieldsFor(ColumnTransition $transition): array;
}
