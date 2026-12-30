<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Enum;

/**
 * Types of auditable changes on a task.
 */
enum TaskChangeType: string
{
    case Created          = 'created';
    case Title            = 'title';
    case Description      = 'description';
    case Priority         = 'priority';
    case Column           = 'column';
    case DueDate          = 'due_date';
    case StartDate        = 'start_date';
    case EstimatedMinutes = 'estimated_minutes';
    case Tags             = 'tags';
    case Color            = 'color';
    case Completed        = 'completed';
    case LinkAdded        = 'link_added';
    case LinkUpdated      = 'link_updated';
    case LinkRemoved      = 'link_removed';
    case MemberAdded      = 'member_added';
    case MemberRemoved    = 'member_removed';
    // Since 1.15. Since 3.34.1 the dependency rows' `context` is "<relation> task:<id>" of the other task (the relation alone before).
    case DependencyAdded   = 'dependency_added';
    case DependencyRemoved = 'dependency_removed';
    case TimeLogged        = 'time_logged';
    case TimeRemoved       = 'time_removed';
    /** Since 2.12.0: the `billable` flag of a manual time entry (old / new `true`, `false` or null; context = the day). */
    case TimeBillable = 'time_billable';
    /** Since 3.9.0 (owner D-20261129-21): a manual time entry was voided (old = its minutes, new = the reason; context = the day). */
    case TimeVoided = 'time_voided';
    /** Since 3.9.0: a voided manual time entry counts again (old = its minutes, new = the reason; context = the day). */
    case TimeUnvoided = 'time_unvoided';
    /** Since 1.23: a provider sync kept a field edited here and the provider changed it too. */
    case SyncConflict = 'sync_conflict';
    /** Since 1.23. */
    case Archived = 'archived';
    /** Since 1.23. */
    case Restored = 'restored';
    /** Since 1.25: a remote person's authorship or membership was re-associated (values are person: / user: tokens). */
    case SyncPersonReassociated = 'sync_person_reassociated';
    /** Since 2.3.0 (spec 217): the task changed boards; old and new values are the board names. */
    case BoardMoved = 'board_moved';
    /** Since 2.20.0 (Beacon spec 234, T004): the task got another parent (old / new values: the parents' titles, null at the top level; `context` "task:<id>" of the new parent and, since 3.34.1, "from:<id>" of the previous one). */
    case Parent = 'parent';
    /** Since 2.3.0 (spec 217): the task is a copy; the old value is the source's number or title, `context` "task:<id>". */
    case Duplicated = 'duplicated';
    /** Since 2.3.0 (specs 215, 217): a member of the source left out of a copy (no longer assignable); new value: the label. */
    case MemberNotCopied = 'member_not_copied';
    /** Since 2.19.0 (FR-028): a native custom field's value; old and new values are as read, `context` "field:<id> <name>". */
    case CustomField = 'custom_field';
    /** Since 2.23.0 (Beacon spec 242): a question was asked (new value: its text; `context` "question:<id>"). */
    case QuestionAsked = 'question_asked';
    /** Since 2.23.0: a question got an answer (old value: the answer it superseded, new value: the answer; summaries). */
    case QuestionAnswered = 'question_answered';
    /** Since 2.23.0: a question was withdrawn (new value: the reason). */
    case QuestionWithdrawn = 'question_withdrawn';
}
