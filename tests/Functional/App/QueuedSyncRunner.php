<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\TaskBoardBundle\Sync\Dto\SyncRequest;
use Nowo\TaskBoardBundle\Sync\Hook\SyncRunnerInterface;

/**
 * Since 3.35.1: a host with a worker (`sync.runner: app.sync_runner`): a request only queues the run, a poll reads it. The
 * test is the worker.
 */
final class QueuedSyncRunner implements SyncRunnerInterface
{
    public function dispatch(SyncRequest $request): void
    {
    }

    public function advancesOnPoll(): bool
    {
        return false;
    }
}
