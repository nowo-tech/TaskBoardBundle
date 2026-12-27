<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Archive;

/**
 * Since 3.31.0 (ClickUp complete import, P5, Q-CK-12): optional host port that keeps what a board cannot keep whole —
 * the raw text of a description or comment past the sync's size limits (and, in later parts, rich segments, field
 * values and the optional audit logs, Q-CK-11). Set `sync.raw_archive.service` to a service implementing it (Beacon:
 * StorageKit, context `taskboard_sync_archive`); without it nothing is archived ({@see NullSyncRawArchive}).
 *
 * - **When.** During a sync run (never a dry run), after the task's page is committed, for a description the run wrote or
 *   a comment the run created or changed, when the provider's text was over the limit.
 * - **Failures never break a run.** Anything this port throws is caught, logged without the payload (the exception class
 *   only) and counted (`archive.failed`); the run goes on.
 * - **Erasure.** {@see self::forgetConnection()} is called when the board is unlinked (also when it is deleted) and for
 *   every connection of a people directory a person is forgotten from: delete everything archived for it.
 *
 * The bundle calls it synchronously; a slow store should queue the write. Stateless implementations only (worker mode).
 */
interface SyncRawArchiveInterface
{
    public function archive(SyncRawArchiveItem $item): void;

    /** Deletes every item archived for the connection (`SyncRawArchiveItem::$connectionId`). */
    public function forgetConnection(string $connectionId): void;
}
