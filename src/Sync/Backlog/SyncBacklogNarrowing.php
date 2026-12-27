<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;

/**
 * Since 3.31.0 (audit ZQU-v-L3): the state of narrowing one refused status-history chunk down (built per chunk, never
 * shared): the requests left, the deadline, what was read, the tasks refused and those not reached.
 *
 * @internal
 */
final class SyncBacklogNarrowing
{
    /** @var array<array-key, list<RemoteStatusTime>> */
    public array $histories = [];

    /** @var array<string, ProviderException> */
    public array $failures = [];

    /** @var list<string> */
    public array $stopped = [];

    public function __construct(public int $requestsLeft, public readonly ?int $deadline = null)
    {
    }

    public function take(): void
    {
        // @igor-ignore - Built per narrowed chunk (SyncBacklogDrainer), never a shared service.
        --$this->requestsLeft;
    }
}
