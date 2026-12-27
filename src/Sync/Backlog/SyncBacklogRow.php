<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use DateTimeImmutable;

/**
 * Since 3.31.0 (ClickUp P1): one backlog row as the drain reads it (a plain read: the compare-and-set updates check
 * `cursor` and `remoteMarker` again).
 *
 * @internal
 */
final readonly class SyncBacklogRow
{
    public function __construct(
        public string $id,
        public SyncBacklogKind $kind,
        public string $itemId,
        public string $scopeKey,
        public ?string $cursor,
        public ?string $remoteMarker,
        public SyncBacklogState $state,
        public int $attempts,
        public DateTimeImmutable $createdAt,
    ) {
    }

    public function key(): string
    {
        return SyncBacklogRequest::keyOf($this->kind, $this->itemId, $this->scopeKey);
    }
}
