<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskPage;
use Nowo\TaskBoardBundle\Sync\Provider\ReplyBudget;
use Nowo\TaskBoardBundle\Sync\Provider\StatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ThreadedCommentProviderInterface;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;
use Throwable;

/**
 * The in-memory provider with a scripted "time in status" (null = not served for that task) and, when set, scripted
 * task pages per cursor ('' = the first page) that ignore the updated-since filter.
 */
final class FullTaskProvider extends InMemoryTaskProvider implements StatusHistoryProviderInterface, TaskDetailProviderInterface, ThreadedCommentProviderInterface
{
    /** @var array<string, list<RemoteStatusTime>|null> */
    public array $history = [];

    public ?ProviderException $historyFailure = null;

    /** @var array<string, RemoteTaskPage> */
    public array $pages = [];

    /** @var array<string, RemoteTask> */
    public array $details = [];

    public int $detailCalls = 0;

    /** @var array<string, Throwable> since audit ZQU-L4 any error, not only a provider one */
    public array $detailFailures = [];

    /** Threads each task's comments would read, one request each. */
    public int $threads = 0;

    /** Since 3.31.0 (audit ZQU-v-L1): threads each task's comment cap leaves out. */
    public int $cappedThreads = 0;

    public function fetchTaskDetail(ProviderCredential $credential, string $taskId): ?RemoteTask
    {
        ++$this->detailCalls;
        if (isset($this->detailFailures[$taskId])) {
            throw $this->detailFailures[$taskId];
        }

        return $this->details[$taskId] ?? null;
    }

    /** @var array<string, array<string, string>> since 3.31.0: task id => cursor read from ('' = newest) => the cursor of older comments */
    public array $commentNext = [];

    /** @var list<string|null> since 3.31.0: the cursor each comment read started from */
    public array $commentFrom = [];

    /** Since 3.35.1: called at each comment read (what it takes). */
    public ?Closure $onComments = null;

    public function fetchCommentsWithin(ProviderCredential $credential, string $taskId, ReplyBudget $budget): iterable
    {
        $this->commentFrom[] = $budget->from;
        ($this->onComments ?? static fn (): null => null)($taskId);
        $budget->next = $this->commentNext[$taskId][$budget->from ?? ''] ?? null;
        for ($thread = 0; $thread < $this->threads; ++$thread) {
            $budget->take();
        }
        $budget->capped += $this->cappedThreads;

        return $this->fetchComments($credential, $taskId);
    }

    public function fetchTasks(ProviderCredential $credential, string $listId, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        return $this->pages[$cursor ?? ''] ?? parent::fetchTasks($credential, $listId, $updatedSince, $cursor);
    }

    public function fetchStatusHistory(ProviderCredential $credential, string $taskId): ?array
    {
        if ($this->historyFailure instanceof ProviderException) {
            throw $this->historyFailure;
        }

        return $this->history[$taskId] ?? null;
    }
}
