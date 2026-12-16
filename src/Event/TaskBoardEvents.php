<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Sync\Event\BoardConnectionEvent;
use Nowo\TaskBoardBundle\Sync\Event\ImportPlanEvent;
use Nowo\TaskBoardBundle\Sync\Event\PeopleMappingChangedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncFailedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncFinishedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPageDoneEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPeopleReprojectedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPeopleReviewedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonAnonymisedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonForgetCheckEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonMappedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonReassignedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncStartedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteArchivedEvent;
use Nowo\TaskBoardBundle\Sync\Event\TaskRemoteRestoredEvent;
use Nowo\TaskBoardBundle\Sync\Event\UnmatchedColumnsResolvedEvent;

/**
 * Event names for TaskBoardBundle extensibility hooks.
 */
final class TaskBoardEvents
{
    public const BOARD_LIST_QUERY = 'nowo_task_board.board_list_query';

    public const BOARD_ACCESS_CHECK = 'nowo_task_board.board_access_check';

    public const TASK_ACCESS_CHECK = 'nowo_task_board.task_access_check';

    /**
     * Since 2.23.0 (audit TE-M2): a {@see TaskAccessCheckEvent} for the question actions only (`ask_question`,
     * `answer_question`, `withdraw_question`, {@see TaskAccessCheckEvent::getQuestionId()}). Its `grant()` widens the
     * bundle's rules (a manager answering on someone's behalf), its `deny()` refuses. On {@see self::TASK_ACCESS_CHECK} the
     * question actions honour `deny()` only: a listener written before 2.23 that grants every action never widens who may
     * ask, answer or withdraw.
     */
    public const TASK_QUESTION_ACCESS_CHECK = 'nowo_task_board.task_question_access_check';

    /** {@see TaskCreatedEvent}, after flush (since 1.10). */
    public const TASK_CREATED = 'nowo_task_board.task_created';

    /** {@see TaskUpdatedEvent}, after flush (since 1.10). */
    public const TASK_UPDATED = 'nowo_task_board.task_updated';

    /** {@see TaskMovedEvent}, after flush (since 1.10). */
    public const TASK_MOVED = 'nowo_task_board.task_moved';

    /** Since 2.16.0 (spec 234): {@see TaskStatusChangedEvent}, after TASK_MOVED, whatever the channel. */
    public const TASK_STATUS_CHANGED = 'nowo_task_board.task_status_changed';

    /** {@see TaskCompletedEvent}, after flush (since 1.10). */
    public const TASK_COMPLETED = 'nowo_task_board.task_completed';

    /** {@see TaskReopenedEvent}, after flush (since 1.10). */
    public const TASK_REOPENED = 'nowo_task_board.task_reopened';

    /** {@see TaskMemberAddedEvent}, after flush (since 1.10). */
    public const TASK_MEMBER_ADDED = 'nowo_task_board.task_member_added';

    /** {@see TaskVotedEvent}: a person voted for a task, after the vote is stored (since 3.21.0). */
    public const TASK_VOTED = 'nowo_task_board.task_voted';

    /** {@see TaskUnvotedEvent}: a person took their vote on a task back, after it is deleted (since 3.21.0). */
    public const TASK_UNVOTED = 'nowo_task_board.task_unvoted';

    /** {@see TaskCommentEvent}: a comment was created or edited, after flush (since 1.16). */
    public const TASK_COMMENT = 'nowo_task_board.task_comment';

    /** {@see TaskMentionEvent}: a comment mentions people (new mentions only on an edit), after flush (since 1.16). */
    public const TASK_MENTION = 'nowo_task_board.task_mention';

    /** Since 2.3.0 (spec 217): {@see TaskBoardChangedEvent}, after the commit of a move. TASK_MOVED is not dispatched. */
    public const TASK_BOARD_CHANGED = 'nowo_task_board.task_board_changed';

    /** {@see ColumnSetQueryEvent}: scope / list of the column sets (since 1.11). */
    public const COLUMN_SET_QUERY = 'nowo_task_board.column_set_query';

    /** {@see ColumnSetAccessCheckEvent}: who may delete a column set (since 1.11). */
    public const COLUMN_SET_ACCESS_CHECK = 'nowo_task_board.column_set_access_check';

    /** {@see SyncStartedEvent} (since 1.23). */
    public const SYNC_STARTED = 'nowo_task_board.sync_started';

    /** {@see SyncPageDoneEvent} (since 1.23). */
    public const SYNC_PAGE_DONE = 'nowo_task_board.sync_page_done';

    /** {@see SyncFinishedEvent} (since 1.23). */
    public const SYNC_FINISHED = 'nowo_task_board.sync_finished';

    /** {@see SyncFailedEvent} (since 1.23). */
    public const SYNC_FAILED = 'nowo_task_board.sync_failed';

    /** {@see TaskRemoteArchivedEvent}, after flush (since 1.23). */
    public const TASK_REMOTE_ARCHIVED = 'nowo_task_board.task_remote_archived';

    /** {@see TaskRemoteRestoredEvent}, after flush (since 1.23). */
    public const TASK_REMOTE_RESTORED = 'nowo_task_board.task_remote_restored';

    /** {@see BoardConnectionEvent} (since 1.23). */
    public const BOARD_CONNECTION_LINKED = 'nowo_task_board.board_connection_linked';

    /** {@see BoardConnectionEvent} (since 1.23). */
    public const BOARD_CONNECTION_UNLINKED = 'nowo_task_board.board_connection_unlinked';

    /** Since 1.25: {@see SyncPersonMappedEvent} — every mapping change (automatic ones too). */
    public const SYNC_PERSON_MAPPED = 'nowo_task_board.sync_person_mapped';

    /** Since 1.25: {@see SyncPersonReassignedEvent} — a re-association finished. */
    public const SYNC_PERSON_REASSIGNED = 'nowo_task_board.sync_person_reassigned';

    /** Since 1.25: {@see SyncPersonAnonymisedEvent}. */
    public const SYNC_PERSON_ANONYMISED = 'nowo_task_board.sync_person_anonymised';

    /**
     * Since 3.4.0 (Beacon spec 208 E): {@see SyncPersonForgetCheckEvent}, before "Forget this person" shows or runs.
     * Denied by default: a listener must allow it.
     */
    public const SYNC_PERSON_FORGET_CHECK = 'nowo_task_board.sync_person_forget_check';

    /** Since 1.25: {@see SyncPeopleReviewedEvent} — the People step was saved. */
    public const SYNC_PEOPLE_REVIEWED = 'nowo_task_board.sync_people_reviewed';

    /** Since 1.25: {@see SyncPeopleReprojectedEvent} — references became real rows. */
    public const SYNC_PEOPLE_REPROJECTED = 'nowo_task_board.sync_people_reprojected';

    /** Since 1.27.0: {@see PeopleMappingChangedEvent} — the People page saved mapping changes (one event per save, for the host's audit). */
    public const SYNC_PEOPLE_MAPPING_CHANGED = 'nowo_task_board.sync_people_mapping_changed';

    /**
     * {@see TaskErasedEvent}, before the task's batch is flushed (since 1.25). Audit SU2-I4: it is dispatched **inside** the
     * delete's transaction (since 2.22.0 one transaction for the whole API delete), which may still roll back after it (a
     * later level failing): keep a listener to reversible work, and act on anything irreversible (deleting stored files)
     * after the commit.
     */
    public const TASK_ERASED = 'nowo_task_board.task_erased';

    /** {@see BoardErasedEvent}, once the board is empty (since 1.25). */
    public const BOARD_EMPTIED = 'nowo_task_board.board_emptied';

    /** {@see BoardCreatedEvent}, after the board is saved (since 1.30.0). */
    public const BOARD_CREATED = 'nowo_task_board.board_created';

    /** {@see BoardErasedEvent}, once the board is deleted (since 1.25). */
    public const BOARD_DELETED = 'nowo_task_board.board_deleted';

    /** Since 2.0.0: {@see TaskBoardQuotaCheckEvent}, before a board or tasks are written. */
    public const QUOTA_CHECK = 'nowo_task_board.quota_check';

    /** Since 2.2.0 (spec 213): {@see BoardUpdatedEvent}. */
    public const BOARD_UPDATED = 'nowo_task_board.board_updated';

    /** Since 2.2.0 (spec 213): {@see TaskApiWriteEvent}, one per write through the API. */
    public const API_WRITE = 'nowo_task_board.api_write';

    /** Since 2.16.0 (spec 234): {@see TaskApiBulkWriteEvent}, one per atomic bulk update, after its commit, with the count. */
    public const API_BULK_WRITE = 'nowo_task_board.api_bulk_write';

    /** Since 1.28.0: {@see UnmatchedColumnsResolvedEvent}. */
    public const SYNC_UNMATCHED_COLUMNS_RESOLVED = 'nowo_task_board.sync_unmatched_columns_resolved';

    /** Since 2.10.0 (spec 216): {@see TaskArchivedEvent}, ids only, after a task is archived by hand (board or API). */
    public const TASK_ARCHIVED = 'nowo_task_board.task_archived';

    /** Since 2.10.0 (spec 216): {@see TaskRestoredEvent}, ids only, after an archived task is restored by hand. */
    public const TASK_RESTORED = 'nowo_task_board.task_restored';

    /** Since 2.10.0 (spec 216): {@see TaskCommentDeletedEvent}, ids only, after a comment is deleted. */
    public const TASK_COMMENT_DELETED = 'nowo_task_board.task_comment_deleted';

    /** Since 2.10.0 (spec 216): {@see ColumnCreatedEvent}, after a column is added. */
    public const COLUMN_CREATED = 'nowo_task_board.column_created';

    /** Since 2.10.0 (spec 216): {@see ColumnUpdatedEvent}, after a column is renamed or its colour or icon changes. */
    public const COLUMN_UPDATED = 'nowo_task_board.column_updated';

    /** Since 2.10.0 (spec 216): {@see ColumnDeletedEvent}, after a column is deleted. */
    public const COLUMN_DELETED = 'nowo_task_board.column_deleted';

    /** Since 2.10.0 (spec 216): {@see ColumnsReorderedEvent}, after a board's columns get a new order. */
    public const COLUMNS_REORDERED = 'nowo_task_board.columns_reordered';

    /** Since 2.10.0 (spec 216, FR-010): {@see ColumnDeleteCheckEvent}, warnings the column delete dialog shows. */
    public const COLUMN_DELETE_CHECK = 'nowo_task_board.column_delete_check';

    /** Since 3.11.0 (Beacon 2026-12-01): {@see BoardDeleteCheckEvent}, warnings or a refusal of the *Delete board* dialog. */
    public const BOARD_DELETE_CHECK = 'nowo_task_board.board_delete_check';

    /** Since 2.11.0 (DDD audit G3): {@see TaskTimeLoggedEvent}, ids only, after a manual time entry is logged. */
    public const TASK_TIME_LOGGED = 'nowo_task_board.task_time_logged';

    /** Since 2.11.0 (DDD audit G3): {@see TaskTimeRemovedEvent}, ids only, after a manual time entry is removed. */
    public const TASK_TIME_REMOVED = 'nowo_task_board.task_time_removed';

    /** Since 2.12.0: {@see TaskTimeBillableChangedEvent}, ids only, after the `billable` flag of a manual time entry changed. */
    public const TASK_TIME_BILLABLE_CHANGED = 'nowo_task_board.task_time_billable_changed';

    /** Since 3.9.0 (owner D-20261129-21): {@see TaskTimeVoidedEvent}, ids and scalars, after a manual time entry was voided (post-commit). */
    public const TASK_TIME_VOIDED = 'nowo_task_board.task_time_voided';

    /** Since 3.9.0: {@see TaskTimeUnvoidedEvent}, ids and scalars, after a voided manual time entry counts again (post-commit). */
    public const TASK_TIME_UNVOIDED = 'nowo_task_board.task_time_unvoided';

    /** Since 2.11.0 (DDD audit G3): {@see TaskDependencyAddedEvent}, ids only, after a dependency is added. */
    public const TASK_DEPENDENCY_ADDED = 'nowo_task_board.task_dependency_added';

    /** Since 2.11.0 (DDD audit G3): {@see TaskDependencyRemovedEvent}, ids only, after a dependency is removed. */
    public const TASK_DEPENDENCY_REMOVED = 'nowo_task_board.task_dependency_removed';

    /** Since 2.11.0 (DDD audit G3): {@see TaskLinkAddedEvent}, ids only, after a link (or a host object link) is added. */
    public const TASK_LINK_ADDED = 'nowo_task_board.task_link_added';

    /** Since 2.11.0 (DDD audit G3): {@see TaskLinkUpdatedEvent}, ids only, after a link is edited. */
    public const TASK_LINK_UPDATED = 'nowo_task_board.task_link_updated';

    /** Since 2.11.0 (DDD audit G3): {@see TaskLinkRemovedEvent}, ids only, after a link (or a host object link) is removed. */
    public const TASK_LINK_REMOVED = 'nowo_task_board.task_link_removed';

    /** Since 2.11.0 (DDD audit G3): {@see TaskMemberRemovedEvent}, ids only, after a member leaves a task. */
    public const TASK_MEMBER_REMOVED = 'nowo_task_board.task_member_removed';

    /** Since 2.23.0 (Beacon spec 242): {@see TaskQuestionAskedEvent}, snapshots only, after a question is asked on a task. */
    public const TASK_QUESTION_ASKED = 'nowo_task_board.task_question_asked';

    /** Since 2.23.0 (Beacon spec 242): {@see TaskQuestionAnsweredEvent}, snapshots only, after an answer (also one that supersedes). */
    public const TASK_QUESTION_ANSWERED = 'nowo_task_board.task_question_answered';

    /** Since 2.23.0 (Beacon spec 242): {@see TaskQuestionWithdrawnEvent}, snapshots only, after a question is withdrawn. */
    public const TASK_QUESTION_WITHDRAWN = 'nowo_task_board.task_question_withdrawn';

    /**
     * Since 2.25.0 (header search): {@see SearchScopeEvent}, before the header search reads boards or tasks. A listener
     * narrows the boards and tenants searched for the viewer (only these tenants or boards, not those, or nothing); the
     * bundle applies every restriction in SQL, before the rows are cut, and can only narrow.
     */
    public const SEARCH_SCOPE = 'nowo_task_board.search_scope';

    /**
     * Since 3.2.0 (CU-2): {@see TenantAccessCheckEvent}, before a tenant-level action (`import_plan`). Default: a holder of
     * `security.manage_roles`; a listener grants or denies.
     */
    public const TENANT_ACCESS_CHECK = 'nowo_task_board.tenant_access_check';

    /**
     * Since 3.8.0: {@see TaskTabCheckEvent}, for each host tab of the task page (`templates.task_tabs`). Default: allowed
     * only when a `TaskTabVisibilityInterface` answered true (deny by default); a listener grants or denies.
     */
    public const TASK_TAB_CHECK = 'nowo_task_board.task_tab_check';

    /** Since 3.2.0 (CU-2): {@see ImportPlanEvent} when an import plan starts (ids and counts only). */
    public const SYNC_IMPORT_PLAN_STARTED = 'nowo_task_board.sync_import_plan_started';

    /** Since 3.2.0 (CU-2): {@see ImportPlanEvent} when an import plan ends succeeded or cancelled. */
    public const SYNC_IMPORT_PLAN_FINISHED = 'nowo_task_board.sync_import_plan_finished';

    /** Since 3.2.0 (CU-2): {@see ImportPlanEvent} when an import plan fails (a connection or actor failure). */
    public const SYNC_IMPORT_PLAN_FAILED = 'nowo_task_board.sync_import_plan_failed';

    /**
     * Since 3.4.0 (client API v1): {@see TaskClientApiDeniedEvent}, every refusal of `/task-board/v1` from authentication
     * on (ids and codes only).
     */
    public const CLIENT_API_DENIED = 'nowo_task_board.client_api_denied';

    /**
     * Since 3.7.0 (client API v1, Beacon Desktop BDA13-L2): {@see TaskClientLoggedOutEvent}, a client signed out through
     * `POST <prefix>/v1/logout` with a token the host's resolver accepted (ids only).
     */
    public const CLIENT_API_LOGGED_OUT = 'nowo_task_board.client_api_logged_out';

    /**
     * Since 3.15.0 (Beacon spec 274, `trash.enabled`): {@see TaskBoardTrashEvent} after a board, a board's tasks or tasks went
     * to the trash (committed). Carries the batch entry, the actor and the channel.
     */
    public const TRASHED = 'nowo_task_board.trashed';

    /**
     * Since 3.15.0 (spec 274): {@see TaskBoardTrashRestoreCheckEvent} before a batch is restored, by someone who may manage its
     * board. A listener refuses it with a reason (a plan limit); nothing is restored then.
     */
    public const RESTORE_CHECK = 'nowo_task_board.restore_check';

    /** Since 3.15.0 (spec 274): {@see TaskBoardTrashEvent} after a batch was restored (committed). */
    public const RESTORED = 'nowo_task_board.restored';

    /**
     * Since 3.15.0 (spec 274): {@see TaskBoardTrashPurgedEvent} after each slice of a purge (a person's *Delete for good* or
     * the retention purge), with the ids of the tasks and documents it erased so the host drops its files; `done` on the
     * last one. Tracked time is kept, detached. Since 3.17.0 (TB-TRASH-BATCH) also with the erased attachments' stored
     * references (`attachments`), so the host deletes those files at once.
     */
    public const PURGED = 'nowo_task_board.purged';

    /**
     * Since 3.17.0 (Beacon spec 242 T004, `task_questions.reminders.enabled`): {@see TaskQuestionDueEvent}, once per open
     * question, kind (`due_soon` / `overdue`) and due date, from `nowo:task-board:questions:remind` (snapshots only).
     */
    public const QUESTION_DUE = 'nowo_task_board.question_due';
}
