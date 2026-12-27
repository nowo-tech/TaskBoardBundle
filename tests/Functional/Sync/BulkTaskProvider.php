<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\BulkStatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;

use function array_flip;
use function array_intersect_key;

/**
 * Since 3.31.0 (ClickUp P1): the in-memory provider with ClickUp's bulk "time in status" (100 tasks per request) and a
 * task detail; each bulk request is recorded.
 */
final class BulkTaskProvider extends InMemoryTaskProvider implements BulkStatusHistoryProviderInterface, TaskDetailProviderInterface
{
    /** @var array<string, list<RemoteStatusTime>> */
    public array $history = [];

    /** @var list<list<string>> the task ids of each bulk request */
    public array $bulkCalls = [];

    public int $singleCalls = 0;

    public ?ProviderException $failure = null;

    public function fetchTaskDetail(ProviderCredential $credential, string $taskId): ?RemoteTask
    {
        return null;
    }

    public function fetchStatusHistory(ProviderCredential $credential, string $taskId): ?array
    {
        ++$this->singleCalls;

        return $this->history[$taskId] ?? null;
    }

    public function fetchStatusHistories(ProviderCredential $credential, array $taskIds): array
    {
        $this->bulkCalls[] = $taskIds;
        if ($this->failure instanceof ProviderException) {
            throw $this->failure;
        }

        return array_intersect_key($this->history, array_flip($taskIds));
    }
}
