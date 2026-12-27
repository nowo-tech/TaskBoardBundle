<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use Closure;

/**
 * Since 3.31.0 (audit ZQU-M3): the state of one drain (built per call, never shared): the units left, those spent,
 * the run's heartbeat and the deadline.
 *
 * @internal
 */
final class SyncBacklogDrain
{
    public int $spent = 0;

    public int $beatAt = 0;

    /**
     * @param (Closure(): void)|null $heartbeat
     */
    public function __construct(
        public int $units,
        public readonly ?Closure $heartbeat = null,
        public readonly ?int $deadline = null,
    ) {
    }

    public function spend(): void
    {
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        --$this->units;
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        ++$this->spent;
    }
}
