<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Exception;

use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use RuntimeException;

/**
 * Since 2.16.0 (spec 234): the host's column transition policy refused a task entering a column. Nothing was written.
 * The Task API answers 403 with the decision's code as `ECODE` and its message; the board UI shows the message. Since
 * 3.26.0 a `WIP_LIMIT` refusal answers 409 and a `STATUS_FIELDS_REQUIRED` one 422 with the empty fields
 * ({@see self::missingFields()}).
 */
final class ColumnTransitionRefusedException extends RuntimeException
{
    public function __construct(public readonly ColumnTransition $transition, public readonly ColumnTransitionDecision $decision)
    {
        parent::__construct('The column transition policy refused this move (' . $decision->code . ').');
    }

    /**
     * Since 3.26.0: the fields the transition requires that are still empty ([] for any other refusal).
     *
     * @return list<TransitionField>
     */
    public function missingFields(): array
    {
        return $this->decision->fields;
    }

    /** Since 3.26.0: whether the column is full (409 `WIP_LIMIT`). */
    public function isWipLimit(): bool
    {
        return $this->decision->isWipLimit();
    }
}
