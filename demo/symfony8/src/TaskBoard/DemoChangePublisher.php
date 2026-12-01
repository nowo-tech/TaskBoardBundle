<?php

declare(strict_types=1);

namespace App\TaskBoard;

use Nowo\TaskBoardBundle\Realtime\TaskBoardChange;
use Nowo\TaskBoardBundle\Realtime\TaskBoardChangePublisherInterface;
use Psr\Log\LoggerInterface;

use function array_map;
use function count;

/**
 * Since TaskBoard 3.10.0: the demo's change publisher. A real host (Beacon) dispatches a Messenger message and publishes
 * each change on the Mercure topic of every person who may read the task; the demo only logs the ids it receives after
 * each request (see var/log), to show what is handed over: a type, the task and board ids and a time, nothing else.
 */
final readonly class DemoChangePublisher implements TaskBoardChangePublisherInterface
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function publish(array $changes): void
    {
        $this->logger->info('TaskBoard demo: {count} task change(s) committed.', ['count' => count($changes), 'changes' => array_map(static fn (TaskBoardChange $change): array => $change->toArray(), $changes)]);
    }
}
