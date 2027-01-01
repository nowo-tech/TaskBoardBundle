<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use PHPUnit\Framework\Attributes\TestWith;

use function array_map;
use function array_replace_recursive;
use function array_unique;
use function array_values;
use function json_decode;
use function json_encode;
use function sort;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.1: what *Add new only* runs left may be longer than a run may read (`sync.max_pages_per_run`): it never keeps the
 * board from its new changes, and the report says what stays unread.
 */
final class SyncUpdatesLeftCapTest extends SyncFunctionalTestCase
{
    private const OVERLAP = 120;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['max_pages_per_run' => 3]]);
    }

    public function testEachRunGoesOnFromTheLastChangeRead(): void
    {
        [$board, $provider] = $this->left();
        $provider->since    = [];

        $first = $this->sync($board);
        self::assertSame([SyncStatus::Failed, 'response_too_large', []], [$first->status, $first->errors[0]->code, $this->warnings($first)]);
        self::assertSame(20_000 - self::OVERLAP, $this->leftSince($board));
        // Slices of one page: the order and the pages of the whole run count.
        do {
            $second = $this->sync($board, maxPages: 1);
        } while ($second->status === SyncStatus::Paused);
        self::assertSame([SyncStatus::Failed, []], [$second->status, $this->warnings($second)]);
        self::assertFalse($this->connection($board)->hasUpdatesLeft(), 'as near as the watermark');

        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        self::assertSame([2 - self::OVERLAP, 20_000 - self::OVERLAP, 40_000 - self::OVERLAP], array_values(array_unique($provider->since)));
        self::assertSame(['A', 'B changed', 'New 1', 'New 2', 'New 3', 'New 4'], $this->titles($board));
    }

    public function testAListInAnotherOrderGoesBackToTheWatermarkAndSaysSo(): void
    {
        [$board, $provider]    = $this->left();
        $provider->newestFirst = true;

        $capped = $this->sync($board);
        self::assertSame([SyncStatus::Failed, ['updates_left_unread']], [$capped->status, $this->warnings($capped)]);
        self::assertFalse($this->connection($board)->hasUpdatesLeft());

        $next = $this->sync($board);
        self::assertSame([SyncStatus::Succeeded, []], [$next->status, $this->warnings($next)]);
        self::assertContains('New 4', $this->titles($board));
        self::assertNotContains('B changed', $this->titles($board), 'what the warning is about');
    }

    public function testAListWithAnotherPassGoesOnAndSaysThatSomeMayStayUnread(): void
    {
        [$board, $provider]   = $this->left();
        $provider->morePasses = true;

        $capped = $this->sync($board);

        self::assertSame(['updates_left_unread'], $this->warnings($capped));
        self::assertSame(20_000 - self::OVERLAP, $this->leftSince($board));
    }

    /** The mark is kept in whole seconds: a part of one (Jira sends milliseconds) does not count as going on. */
    #[TestWith([0])]
    #[TestWith([400])]
    public function testChangesOfOneSecondThatDoNotFitDoNotHoldTheBoard(int $milliseconds): void
    {
        [$board] = $this->left();
        // Four changes of the second the mark is at: no run of three pages gets past them.
        foreach (['a', 'm1', 'm2', 'm3'] as $id) {
            $task = $this->remote($id, 'Task ' . $id, 2);
            $this->put(new RemoteTask(task: $task->task, remoteUpdatedAt: $task->remoteUpdatedAt->modify('+' . $milliseconds . ' milliseconds')));
        }

        self::assertSame(['updates_left_unread'], $this->warnings($this->sync($board)));
        self::assertFalse($this->connection($board)->hasUpdatesLeft());
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
    }

    public function testAFullRefreshOrARunThatStartedLaterDoesNotTouchTheMark(): void
    {
        [$board] = $this->left();

        self::assertSame(SyncStatus::Failed, $this->sync($board, full: true)->status);
        self::assertSame(2 - self::OVERLAP, $this->leftSince($board), 'a full refresh past the limit');

        $this->put($this->remote('n5', 'New 5', 60_000), $this->remote('n6', 'New 6', 70_000));
        $this->sync($board, createOnly: true, maxPages: 1);
        $db     = $this->em->getConnection();
        $cursor = json_decode((string) $db->fetchOne('SELECT sync_cursor FROM task_board_connections'), true);
        self::assertIsArray($cursor);
        unset($cursor['createOnly']);
        $db->executeStatement('UPDATE task_board_connections SET sync_cursor = ?', [json_encode($cursor, JSON_THROW_ON_ERROR)]);
        $this->em->clear();
        $this->refreshOwner();
        $later = $this->sync($board);
        self::assertSame([SyncStatus::Failed, []], [$later->status, $this->warnings($later)]);
        self::assertSame(2 - self::OVERLAP, $this->leftSince($board), 'a run of an earlier version that only read newer changes');
    }

    /**
     * Two tasks imported, then changes that add-only runs left behind, longer than three pages of one task; one more new task.
     *
     * @return array{0: TaskBoard, 1: SinceRecordingProvider}
     */
    private function left(): array
    {
        $provider       = new SinceRecordingProvider(pageSize: 1);
        $this->provider = $provider;
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false));
        $this->put($this->remote('a', 'A', 1), $this->remote('b', 'B', 2));
        $board = $this->board();
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        $this->put($this->remote('b', 'B changed', 10_000), $this->remote('n1', 'New 1', 20_000));
        self::assertSame(SyncStatus::Succeeded, $this->sync($board, createOnly: true)->status);
        $this->put($this->remote('n2', 'New 2', 30_000), $this->remote('n3', 'New 3', 40_000));
        self::assertSame(SyncStatus::Succeeded, $this->sync($board, createOnly: true)->status);
        $this->put($this->remote('n4', 'New 4', 50_000));
        self::assertSame(2 - self::OVERLAP, $this->leftSince($board));

        return [$board, $provider];
    }

    private function leftSince(TaskBoard $board): ?int
    {
        $since = $this->connection($board)->updatesLeftSince();

        return $since instanceof DateTimeImmutable ? $since->getTimestamp() - SinceRecordingProvider::EPOCH : null;
    }

    private function connection(TaskBoard $board): TaskBoardConnection
    {
        $this->em->clear();
        $this->refreshOwner();
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);

        return $connection;
    }

    /** @return list<string> */
    private function warnings(SyncReport $report): array
    {
        return array_map(static fn (SyncError $warning): string => $warning->code, $report->warnings);
    }

    /** @return list<string> */
    private function titles(TaskBoard $board): array
    {
        $titles = array_map(static fn (Task $task): string => $task->getTitle(), $this->tasksOf($board));
        sort($titles);

        return $titles;
    }
}
