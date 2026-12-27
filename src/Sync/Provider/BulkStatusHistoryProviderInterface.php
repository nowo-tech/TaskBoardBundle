<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;

/**
 * Since 3.31.0 (ClickUp complete import, P1): a provider that serves the status history of many tasks in one request.
 * With `sync.backlog.enabled` the sync no longer asks task by task: the tasks a run writes go to the backlog
 * (`status_history`) and are drained {@see self::MAX_TASKS} per request at the end of the run.
 */
interface BulkStatusHistoryProviderInterface extends StatusHistoryProviderInterface
{
    /** The most tasks one request takes. */
    public const MAX_TASKS = 100;

    /**
     * The history of each task the provider answered for (oldest first, as {@see self::fetchStatusHistory()}); a task
     * it left out of the answer is absent.
     *
     * @param list<string> $taskIds at most {@see self::MAX_TASKS}
     *
     * @throws ProviderException
     *
     * @return array<string, list<RemoteStatusTime>>
     */
    public function fetchStatusHistories(ProviderCredential $credential, array $taskIds): array;
}
