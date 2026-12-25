<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;

/**
 * Since 3.27.0 (Beacon minor B): which fields a task needs before it enters a column (a reason, a custom field). Set
 * `column_transition_requirements` to a service implementing it; default {@see NoColumnTransitionRequirements}.
 *
 * Asked by every write that asks the column transition policy, once before anything changes (`$transition->locked`
 * false) and once more inside the write's transaction, after the column and its tasks are locked and read again
 * (`$transition->locked` true), and by the requirement reads (the transition dialog, the APIs' requirement endpoints).
 * A custom field that is not one of the task's board fields is never asked for nor shown. Framework-free; must keep no
 * state between calls (worker mode) and answer the same for the same transition.
 */
interface ColumnTransitionRequirementsInterface
{
    /**
     * @return list<TransitionField>
     */
    public function requiredFieldsFor(ColumnTransition $transition): array;
}
