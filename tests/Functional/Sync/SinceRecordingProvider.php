<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskPage;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;

use function array_filter;
use function array_slice;
use function array_values;
use function count;
use function usort;

/** The in-memory provider, with where each read of the tasks started (seconds after {@see self::EPOCH}; null: the whole list). */
final class SinceRecordingProvider extends InMemoryTaskProvider
{
    /** The time of a remote task "updated at 0" in the sync tests. */
    public const EPOCH = 1_790_000_000;

    /** @var list<int|null> */
    public array $since = [];

    /** A list whose newest change comes first. */
    public bool $newestFirst = false;

    /** A list with another pass after this one. */
    public bool $morePasses = false;

    /** @var array<string, RemoteTask> */
    private array $scripted = [];

    public function putTask(string $listId, RemoteTask $task): self
    {
        $this->scripted[$task->externalId()] = $task;
        parent::putTask($listId, $task);

        return $this;
    }

    public function fetchTasks(ProviderCredential $credential, string $listId, ?DateTimeImmutable $updatedSince, ?string $cursor): RemoteTaskPage
    {
        $this->since[] = $updatedSince instanceof DateTimeImmutable ? $updatedSince->getTimestamp() - self::EPOCH : null;

        $page = parent::fetchTasks($credential, $listId, $updatedSince, $cursor);
        if ($this->newestFirst) {
            $tasks = array_values(array_filter($this->scripted, static fn (RemoteTask $task): bool => !$updatedSince instanceof DateTimeImmutable || $task->remoteUpdatedAt > $updatedSince));
            usort($tasks, static fn (RemoteTask $a, RemoteTask $b): int => $b->remoteUpdatedAt <=> $a->remoteUpdatedAt);
            $page = new RemoteTaskPage(array_slice($tasks, (int) ($cursor ?? '0'), count($page->tasks)), $page->nextCursor, $page->lastPage);
        }

        return $this->morePasses ? new RemoteTaskPage($page->tasks, $page->nextCursor, $page->lastPage, morePasses: true) : $page;
    }
}
