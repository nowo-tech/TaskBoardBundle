<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;

use function array_replace_recursive;

/** Since 3.35.1: the page limit of a slice (from `sync.max_tasks_per_run`) does not hold the board either. */
final class SyncUpdatesLeftSliceCapTest extends SyncFunctionalTestCase
{
    protected static function syncConfig(): array
    {
        // ceil(100 / 100) + 1 = 2 pages per slice.
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['max_tasks_per_run' => 100]]);
    }

    public function testWhatIsLeftGoesOnPastTheLimitOfASlice(): void
    {
        $this->provider = new SinceRecordingProvider(pageSize: 1);
        $this->provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false));
        $this->put($this->remote('a', 'A', 1));
        $board = $this->board();
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        $this->put($this->remote('a', 'A changed', 10_000), $this->remote('n1', 'New 1', 20_000));
        self::assertSame(SyncStatus::Succeeded, $this->sync($board, createOnly: true)->status);
        $this->put($this->remote('n2', 'New 2', 30_000));

        $capped = $this->sync($board);
        self::assertSame([SyncStatus::Failed, 'response_too_large', 2], [$capped->status, $capped->errors[0]->code, $capped->pagesDone]);
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        self::assertCount(3, $this->tasksOf($board));
    }
}
