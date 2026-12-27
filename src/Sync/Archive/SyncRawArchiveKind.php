<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Archive;

/**
 * Since 3.31.0 (ClickUp complete import, P5): what a {@see SyncRawArchiveItem} holds.
 */
enum SyncRawArchiveKind: string
{
    /** A task description over `sync.max_description_length` (the board keeps the cut text). Archived since 3.31.0. */
    case TaskDescription = 'task_description';
    /** A comment body over the 5000 bytes a comment keeps (the board keeps the cut text). Archived since 3.31.0. */
    case CommentBody = 'comment_body';
    /** P2: rich text segments over the 256 KiB a row keeps. Not archived yet. */
    case RichSegments = 'rich_segments';
    /** P3: a custom field value over the field limits. Not archived yet. */
    case FieldValue = 'field_value';
    /** Q-CK-11: Enterprise audit logs, optional and off by default, archived only. Not read yet. */
    case AuditLog = 'audit_log';
}
