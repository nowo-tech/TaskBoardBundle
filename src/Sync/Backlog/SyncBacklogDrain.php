<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use Closure;

use function intdiv;
use function max;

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

    /** Since 3.35.1: rows read, moved on or answered with a final refusal; none = the drain made no progress. */
    public int $settled = 0;

    /** Since 3.35.1: the provider asked to wait this long (seconds); the rows left stay due. */
    public ?int $retryAfter = null;

    /** Since 3.35.1: units already added to the run's counters. */
    public int $counted = 0;

    /** Since 3.35.1: units kept for the other kind of work, and the time the present one ends (its share). */
    public int $reserved = 0;

    public ?int $shareEndsAt = null;

    /**
     * @param (Closure(): void)|null $heartbeat
     */
    public function __construct(
        public int $units,
        public readonly ?Closure $heartbeat = null,
        public readonly ?int $deadline = null,
    ) {
    }

    /** Since 3.35.1: units the present kind of work may still spend. */
    public function available(): int
    {
        return $this->units - $this->reserved;
    }

    /** Since 3.35.1: whether the present kind of work has no time left (its share, or the slice). */
    public function isOver(int $now): bool
    {
        return ($this->deadline !== null && $now >= $this->deadline) || ($this->shareEndsAt !== null && $now >= $this->shareEndsAt);
    }

    /** Since 3.35.1: the present kind of work gets half of the units and of the time left. */
    public function halve(int $now): void
    {
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        $this->reserved = intdiv($this->units + 1, 2);
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        $this->shareEndsAt = $this->deadline === null ? null : $now + max(1, intdiv($this->deadline - $now, 2));
    }

    public function whole(): void
    {
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        $this->reserved = 0;
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        $this->shareEndsAt = null;
    }

    public function spend(): void
    {
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        --$this->units;
        // @igor-ignore - Built per drain call (SyncBacklogDrainer::drain()), never a shared service.
        ++$this->spent;
    }
}
