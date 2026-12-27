<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Archive;

use DateTimeImmutable;

/**
 * Since 3.31.0 (ClickUp complete import, P5): one raw provider payload the board could not keep whole, handed to the
 * host's {@see SyncRawArchiveInterface}. Plain values only; the bundle adds no token and no header. The payload is the
 * provider's text as it came, before the bundle's sanitizing and cut: it holds whatever the remote text holds (links,
 * signed attachment URLs included), so treat it as untrusted content and store it as private as the board.
 *
 * The same item may be handed again by a later run when the remote text changed; `sha256` identifies the content, so
 * (`connectionId`, `kind`, `remoteId`, `sha256`) makes the archive idempotent.
 */
final readonly class SyncRawArchiveItem
{
    /**
     * @param string $connectionId the board's connection (`task_board_connections.id`): what an erasure forgets by
     * @param string $connectionRef the host's opaque reference of the stored credential (to find its tenant)
     * @param string $remoteId the provider's id of the task or comment
     * @param string $contentType `text/markdown` or `application/json`
     * @param string $reason {@see self::REASON_OVER_LIMIT} (or, later, {@see self::REASON_AUDIT_LOG})
     */
    public function __construct(
        public string $provider,
        public string $connectionId,
        public string $connectionRef,
        public string $boardId,
        public SyncRawArchiveKind $kind,
        public string $remoteId,
        public string $contentType,
        public string $payload,
        public string $sha256,
        public int $bytes,
        public string $reason,
        public string $runId,
        public DateTimeImmutable $capturedAt,
    ) {
    }

    /** The payload was over a size limit; the board keeps a cut copy. */
    public const REASON_OVER_LIMIT = 'over_size_limit';

    /** Q-CK-11: an audit log page (optional, off by default; not read in 3.31.0). */
    public const REASON_AUDIT_LOG = 'audit_log';
}
