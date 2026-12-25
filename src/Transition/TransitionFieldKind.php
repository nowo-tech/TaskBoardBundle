<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

/**
 * Since 3.27.0 (Beacon minor B): what a column transition may require before a task enters the column.
 */
enum TransitionFieldKind: string
{
    /** A reason, kept as a comment of the task by the person who moves it. */
    case Reason = 'reason';

    /** A native custom field of the task's board (or its tenant), by id. */
    case CustomField = 'custom_field';
}
