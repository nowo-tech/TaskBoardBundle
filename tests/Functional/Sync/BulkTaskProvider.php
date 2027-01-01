<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Closure;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderBadRequestException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\BulkStatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;

use function array_flip;
use function array_intersect;
use function array_intersect_key;
use function count;
use function sleep;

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

    /** @var list<string> task ids a request is refused for (400), as ClickUp does for a bad id */
    public array $refuse = [];

    /** @var array<int, ProviderException> the error of the n-th bulk request (1-based) */
    public array $failOnCall = [];

    /** @var array<int, int> seconds the n-th bulk request (1-based) takes before it answers */
    public array $slowCalls = [];

    /** Since 3.31.1: seconds the deletions scan takes. */
    public int $slowScan = 0;

    public int $scans = 0;

    public function existingTaskIds(ProviderCredential $credential, string $listId): iterable
    {
        ++$this->scans;
        if ($this->slowScan > 0) {
            sleep($this->slowScan);
        }

        return parent::existingTaskIds($credential, $listId);
    }

    /** Answer every history it has, asked for or not. */
    public bool $answerAll = false;

    /** Since 3.35.1: called at each task detail request (what it takes, a failure). */
    public ?Closure $onDetail = null;

    /** Since 3.35.1: called at each bulk request. */
    public ?Closure $onBulk = null;

    /** Since 3.35.1: the error of the one-task request. */
    public ?ProviderException $singleFailure = null;

    /** @var list<string> since 3.35.1: the tasks whose detail was asked for */
    public array $detailCalls = [];

    public function fetchTaskDetail(ProviderCredential $credential, string $taskId): ?RemoteTask
    {
        $this->detailCalls[] = $taskId;
        ($this->onDetail ?? static fn (): null => null)($taskId);

        return null;
    }

    public function fetchStatusHistory(ProviderCredential $credential, string $taskId): ?array
    {
        ++$this->singleCalls;
        if ($this->singleFailure instanceof ProviderException) {
            throw $this->singleFailure;
        }

        return $this->history[$taskId] ?? null;
    }

    public function fetchStatusHistories(ProviderCredential $credential, array $taskIds): array
    {
        $this->bulkCalls[] = $taskIds;
        ($this->onBulk ?? static fn (): null => null)($taskIds);
        if (isset($this->slowCalls[count($this->bulkCalls)])) {
            sleep($this->slowCalls[count($this->bulkCalls)]);
        }
        if (isset($this->failOnCall[count($this->bulkCalls)])) {
            throw $this->failOnCall[count($this->bulkCalls)];
        }
        if ($this->failure instanceof ProviderException) {
            throw $this->failure;
        }
        if (array_intersect($taskIds, $this->refuse) !== []) {
            throw new ProviderBadRequestException();
        }

        return $this->answerAll ? $this->history : array_intersect_key($this->history, array_flip($taskIds));
    }
}
