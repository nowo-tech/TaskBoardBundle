<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Closure;
use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Provider\BulkStatusHistoryProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskPage;
use Nowo\TaskBoardBundle\Sync\Provider\ReplyBudget;
use Nowo\TaskBoardBundle\Sync\Provider\TaskDetailProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ThreadedCommentProviderInterface;
use Nowo\TaskBoardBundle\Sync\Provider\TimeEntryQuery;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;

use function array_fill_keys;
use function uksort;

/**
 * Since 3.35.1: every request of a run goes through one closure (`$onRequest`, by name), which takes time or fails.
 */
final class ScriptedTaskProvider extends InMemoryTaskProvider implements BulkStatusHistoryProviderInterface, TaskDetailProviderInterface, ThreadedCommentProviderInterface
{
    /** @var (Closure(string, string): mixed)|null */
    public ?Closure $onRequest = null;

    /** @var array<string, int> requests by name */
    public array $requests = [];

    /** @var array<string, RemoteTask> */
    public array $details = [];

    /** @var array<string, int> the replies of each comment of every task: comment id => replies */
    public array $threads = [];

    /** The replies are counted, but no longer there. */
    public bool $emptyThreads = false;

    /** @var array<string, string> the cursor of older comments each read gives: read from ('' = the newest) => next */
    public array $next = [];

    /** Each read from a cursor brings a comment of its own. */
    public bool $olderComments = false;

    /** The adapter says which thread it reads ({@see ReplyBudget::wants()}). */
    public bool $asks = true;

    /** It reads first the threads with replies not kept yet ({@see ReplyBudget::misses()}); else in the order they come. */
    public bool $missingFirst = true;

    public function fetchTasks(ProviderCredential $credential, string $listId, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        $this->request('tasks', $listId);

        return parent::fetchTasks($credential, $listId, $updatedSince, $cursor);
    }

    public function existingTaskIds(ProviderCredential $credential, string $listId): iterable
    {
        $this->request('scan', $listId);

        return parent::existingTaskIds($credential, $listId);
    }

    public function fetchTimeEntries(ProviderCredential $credential, TimeEntryQuery $query): iterable
    {
        $this->request('time', '');

        return parent::fetchTimeEntries($credential, $query);
    }

    public function fetchTaskDetail(ProviderCredential $credential, string $taskId): ?RemoteTask
    {
        $this->request('detail', $taskId);

        return $this->details[$taskId] ?? null;
    }

    public function fetchStatusHistory(ProviderCredential $credential, string $taskId): ?array
    {
        $this->request('history', $taskId);

        return [new RemoteStatusTime('To do', null, 1, true)];
    }

    public function fetchStatusHistories(ProviderCredential $credential, array $taskIds): array
    {
        $this->request('bulk', $taskIds[0]);

        return array_fill_keys($taskIds, [new RemoteStatusTime('To do', null, 1, true)]);
    }

    public function fetchCommentsWithin(ProviderCredential $credential, string $taskId, ReplyBudget $budget): iterable
    {
        $this->request('comments', $taskId);
        $at       = new DateTimeImmutable('2030-12-31 10:00:00 UTC');
        $comments = [];
        $threads  = $this->threads;
        if ($this->asks && $this->missingFirst) {
            uksort($threads, static fn (string $a, string $b): int => $budget->misses($taskId . $b, $threads[$b]) <=> $budget->misses($taskId . $a, $threads[$a]));
        }
        $budget->next = $this->next[$budget->from ?? ''] ?? null;
        if ($this->olderComments) {
            $comments[] = new RemoteComment($taskId . ($budget->from ?? 'newest'), 'Older', null, 'Ana', $at);
        }
        foreach ($threads as $id => $replies) {
            $comments[] = new RemoteComment($taskId . $id, 'Comment ' . $id, null, 'Ana', $at);
            if (($this->asks && !$budget->wants($taskId . $id, $replies)) || !$budget->take()) {
                continue;
            }
            $this->request('replies', $taskId . $id);
            for ($i = 1; $i <= $replies && !$this->emptyThreads; ++$i) {
                $comments[] = new RemoteComment($taskId . $id . 'r' . $i, 'Reply ' . $i, null, 'Ana', $at, parentId: $taskId . $id);
            }
        }

        return $comments;
    }

    private function request(string $name, string $id): void
    {
        $this->requests[$name] = ($this->requests[$name] ?? 0) + 1;
        $this->onRequest?->__invoke($name, $id);
    }
}
