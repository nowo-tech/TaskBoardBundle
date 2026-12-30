<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use function array_filter;
use function array_values;

/**
 * Since 3.31.0 (ClickUp complete import, P1): what a backlog row still has to read. The values are stored in
 * `task_board_sync_backlog.kind`; every kind of the contract is listed, and {@see self::isLive()} says which ones a run
 * fills and drains in this version (the others belong to later parts and are never written yet).
 */
enum SyncBacklogKind: string
{
    /** Older comments of a task past `max_comments_per_task` on one read; the cursor is ClickUp's `start:start_id`. */
    case Comments = 'comments';
    /** Comment threads left unread by `comments.max_reply_calls_per_run` (also `PENDING_REPLIES`). */
    case Replies = 'replies';
    /** The task's detail past `watchers.max_detail_calls_per_run` (also `PENDING_DETAIL`). */
    case Detail = 'detail';
    /** The task's time in status: drained with ClickUp's bulk endpoint, 100 tasks per request. */
    case StatusHistory = 'status_history';
    /** P3: estimates per user (API v3). Not written yet. */
    case EstimatesV3 = 'estimates_v3';
    /** P3: points per user (API v3). Not written yet. */
    case PointsV3 = 'points_v3';
    /** P3: group watchers (API v3). Not written yet. */
    case GroupWatchersV3 = 'group_watchers_v3';
    /** P2: files of comments (API v3). Not written yet. */
    case CommentFilesV3 = 'comment_files_v3';
    /** The task's files, still unread (also `PENDING_ATTACHMENTS`). */
    case AttachmentsDetail = 'attachments_detail';
    /** The rolling position of the per-task time fallback (one scope row per connection). */
    case TimeFallback = 'time_fallback';
    /** Checklist items past `checklists.max_items_per_run`. */
    case ChecklistItems = 'checklist_items';
    /** P2: rich text segments over the row limit. Not written yet. */
    case RichOverflow = 'rich_overflow';
    /** P3: custom field values over the field limits. Not written yet. */
    case FieldOverflow = 'field_overflow';

    /** Whether runs of this version write and drain rows of this kind. */
    public function isLive(): bool
    {
        return match ($this) {
            self::Comments, self::Replies, self::Detail, self::StatusHistory, self::AttachmentsDetail, self::TimeFallback, self::ChecklistItems => true,
            default                                                                                                                             => false,
        };
    }

    /** Whether the drain reads it by revisiting its task (one detail request, then the task's comments, files…). */
    public function revisitsTask(): bool
    {
        return match ($this) {
            self::Comments, self::Replies, self::Detail, self::AttachmentsDetail, self::ChecklistItems => true,
            default                                                                                    => false,
        };
    }

    /**
     * Since 3.35.1: the kinds the drain reads (the tracked time fallback goes on by itself, in the time phase).
     *
     * @return list<self>
     */
    public static function drained(): array
    {
        return array_values(array_filter(self::live(), static fn (self $kind): bool => $kind->revisitsTask() || $kind === self::StatusHistory));
    }

    /** Rows one provider request drains (an estimate for the report's minutes). */
    public function itemsPerRequest(): int
    {
        return $this === self::StatusHistory ? 100 : 1;
    }

    /**
     * The kinds a run fills and drains.
     *
     * @return list<self>
     */
    public static function live(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $kind): bool => $kind->isLive()));
    }
}
