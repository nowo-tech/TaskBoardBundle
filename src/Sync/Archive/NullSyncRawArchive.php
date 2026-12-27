<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Archive;

/**
 * Since 3.31.0 (ClickUp P5): the default {@see SyncRawArchiveInterface}: nothing is archived (the board keeps the cut
 * text, as before 3.31.0).
 */
final readonly class NullSyncRawArchive implements SyncRawArchiveInterface
{
    public function archive(SyncRawArchiveItem $item): void
    {
    }

    public function forgetConnection(string $connectionId): void
    {
    }
}
