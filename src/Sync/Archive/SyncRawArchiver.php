<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Archive;

use Nowo\TaskBoardBundle\Sync\SyncRunContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Throwable;

use function hash;
use function strlen;

/**
 * Since 3.31.0 (ClickUp P5): hands raw payloads to the host's {@see SyncRawArchiveInterface}, never letting it break a
 * run: a payload over `sync.raw_archive.max_bytes` is not sent (`archive.too_large`), a failure is logged without the
 * payload and counted (`archive.failed`). Nothing on a dry run. Stateless.
 *
 * @internal
 */
final readonly class SyncRawArchiver
{
    public function __construct(
        private SyncRawArchiveInterface $archive,
        private LoggerInterface $logger = new NullLogger(),
        private ClockInterface $clock = new NativeClock(),
        private int $maxBytes = 16_777_216,
    ) {
    }

    public function archive(SyncRunContext $ctx, SyncRawArchiveKind $kind, string $remoteId, string $payload, string $contentType = 'text/markdown'): void
    {
        if ($ctx->options->dryRun || $this->archive instanceof NullSyncRawArchive) {
            return;
        }
        $bytes = strlen($payload);
        if ($bytes > $this->maxBytes) {
            $ctx->count('archive.too_large');

            return;
        }
        try {
            $this->archive->archive(new SyncRawArchiveItem(
                provider: $ctx->provider->id(),
                connectionId: $ctx->connection->getId(),
                connectionRef: $ctx->connection->getConnectionRef(),
                boardId: $ctx->board->getId(),
                kind: $kind,
                remoteId: $remoteId,
                contentType: $contentType,
                payload: $payload,
                sha256: hash('sha256', $payload),
                bytes: $bytes,
                reason: SyncRawArchiveItem::REASON_OVER_LIMIT,
                runId: $ctx->runId,
                capturedAt: $this->clock->now(),
            ));
            $ctx->count('archive.items');
        } catch (Throwable $exception) {
            $ctx->count('archive.failed');
            $this->logger->warning('TaskBoard sync raw archive failed', ['bundle' => 'nowo_task_board', 'board_id' => $ctx->board->getId(), 'kind' => $kind->value, 'exception' => $exception::class]);
        }
    }

    /** Erasure: everything archived for the connection goes; a failure is logged (the class only), never thrown. */
    public function forgetConnection(string $connectionId): void
    {
        try {
            $this->archive->forgetConnection($connectionId);
        } catch (Throwable $exception) {
            $this->logger->error('TaskBoard sync raw archive not erased', ['bundle' => 'nowo_task_board', 'connection_id' => $connectionId, 'exception' => $exception::class]);
        }
    }
}
