<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

/**
 * Since 3.31.0 (ClickUp P1): something a run could not read within its budgets, kept in the run's context until the page
 * is committed, then written to the backlog.
 *
 * @internal
 */
final readonly class SyncBacklogRequest
{
    public function __construct(
        public SyncBacklogKind $kind,
        public string $itemId,
        public string $scopeKey = '',
        public ?string $cursor = null,
        public ?string $remoteMarker = null,
    ) {
    }

    public function key(): string
    {
        return self::keyOf($this->kind, $this->itemId, $this->scopeKey);
    }

    public static function keyOf(SyncBacklogKind $kind, string $itemId, string $scopeKey): string
    {
        return $kind->value . "\0" . $itemId . "\0" . $scopeKey;
    }
}
