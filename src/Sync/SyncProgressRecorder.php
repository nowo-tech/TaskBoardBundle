<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync;

use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * Since 3.35.1: says how far a run is while a page (or a slice of pending details) is still going — by time, at most one
 * write every {@see self::EVERY_SECONDS} seconds, whatever the number of tasks. Each write is a statement of its own on
 * the run's row and the lock's heartbeat: no `flush()`, and never while the page's transaction is open (the callers are the
 * loops after its commit). Stateless (worker mode): when it wrote last is in the {@see SyncRunContext}.
 *
 * @internal
 */
final readonly class SyncProgressRecorder
{
    public const EVERY_SECONDS = 4;

    public function __construct(
        private SyncStore $store,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /** One more task (or pending detail) is done: said now if the last write is old enough. */
    public function advance(SyncRunContext $ctx): void
    {
        $ctx->progressAt = $this->clock->now();
        if ($this->isDue($ctx)) {
            $this->write($ctx);
        }
    }

    public function isDue(SyncRunContext $ctx): bool
    {
        return $this->clock->now()->getTimestamp() - $ctx->progressWrittenAt >= self::EVERY_SECONDS;
    }

    /**
     * The run enters a step of its own ({@see SyncProgress}), said at once: a handful per slice.
     */
    public function enter(SyncRunContext $ctx, string $step): void
    {
        if ($ctx->step === $step) {
            return;
        }
        $ctx->step       = $step;
        $ctx->progressAt = $this->clock->now();
        $this->write($ctx);
    }

    public function write(SyncRunContext $ctx): void
    {
        $now                    = $this->clock->now();
        $ctx->progressWrittenAt = $now->getTimestamp();
        $this->store->heartbeat($ctx->connection->getId(), $ctx->runId, $now);
        $this->store->recordProgress($ctx->runId, $ctx->report(SyncStatus::Running), $now);
    }
}
