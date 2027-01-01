<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncMode;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;

use function array_fill;
use function array_filter;
use function array_map;
use function array_slice;
use function count;
use function json_decode;
use function json_encode;
use function sort;
use function str_starts_with;

use const DATE_ATOM;
use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.1: what *Add new only* runs leave as it was comes with the first run that updates, which reads once from where
 * the first of them started; those runs read no more than any other.
 */
final class SyncUpdatesLeftTest extends SyncFunctionalTestCase
{
    /** The overlap of an incremental read. */
    private const OVERLAP = 120;

    public function testTheNextRunThatUpdatesBringsWhatTwoAddOnlyRunsLeft(): void
    {
        [$board, $provider] = $this->imported();
        $provider->since    = [];
        $this->put($this->remote('a', 'A changed', 10_000), $this->remote('n1', 'New 1', 20_000));
        $first = $this->sync($board, createOnly: true);
        $this->put($this->remote('b', 'B changed', 30_000), $this->remote('n2', 'New 2', 40_000));
        $second = $this->sync($board, createOnly: true);
        $this->put($this->remote('n3', 'New 3', 50_000));
        $third = $this->sync($board, createOnly: true);

        // No run of these reads again what the one before did: only the overlap.
        self::assertSame([2 - self::OVERLAP, 20_000 - self::OVERLAP, 40_000 - self::OVERLAP], $provider->since);
        self::assertSame([[1, 2], [1, 2], [1, 1]], array_map(static fn (SyncReport $report): array => [$report->created, $report->unchanged], [$first, $second, $third]));
        self::assertSame(['A', 'B', 'New 1', 'New 2', 'New 3'], $this->titles($board));

        $update = $this->sync($board);
        self::assertSame(2 - self::OVERLAP, $provider->since[3], 'from where the first one started');
        self::assertSame([SyncMode::Incremental, 2, 0], [$update->mode, $update->updated, $update->created]);
        self::assertSame(['A changed', 'B changed', 'New 1', 'New 2', 'New 3'], $this->titles($board));

        $this->sync($board);
        self::assertSame(50_000 - self::OVERLAP, $provider->since[4], 'once');
    }

    public function testAnAddOnlyRunThatLeftNothingChangesNothing(): void
    {
        [$board, $provider] = $this->imported();
        $this->put($this->remote('n1', 'New 1', 20_000));
        $this->sync($board, createOnly: true);
        self::assertFalse($this->connection($board)->hasUpdatesLeft());

        $provider->since = [];
        $this->sync($board);
        self::assertSame([20_000 - self::OVERLAP], $provider->since);
    }

    public function testARunThatStopsHalfwayKeepsItsStartAndWhatIsLeft(): void
    {
        [$board, $provider] = $this->left(pageSize: 1);
        $provider->since    = [];

        self::assertSame(SyncStatus::Paused, $this->sync($board, maxPages: 1)->status);
        self::assertTrue($this->connection($board)->hasUpdatesLeft());
        $provider->failOn('fetchTasks:L1', new RateLimitedException(30));
        self::assertSame(SyncStatus::RateLimited, $this->sync($board)->status);
        self::assertTrue($this->connection($board)->hasUpdatesLeft());
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);

        self::assertSame(array_fill(0, count($provider->since), 2 - self::OVERLAP), $provider->since, 'every slice from the same point');
        self::assertFalse($this->connection($board)->hasUpdatesLeft());
        self::assertSame(['A changed', 'B', 'New 1'], $this->titles($board));
    }

    public function testOnlyARunThatCompletesClearsIt(): void
    {
        [$board, $provider] = $this->left(pageSize: 1);

        $provider->failOn('fetchTasks:L1', new ProviderException(ProviderErrorCode::Timeout));
        self::assertSame(SyncStatus::Failed, $this->sync($board)->status);
        self::assertTrue($this->connection($board)->hasUpdatesLeft(), 'a failure');

        $paused = $this->sync($board, maxPages: 1);
        self::assertTrue($this->service()->requestCancel($this->freshBoard($board), $paused->runId));
        self::assertTrue($this->connection($board)->hasUpdatesLeft(), 'a cancel');

        self::assertSame(1, $this->sync($board, dryRun: true)->updated);
        self::assertTrue($this->connection($board)->hasUpdatesLeft(), 'a dry run');

        $stopped = $this->sync($board, new RepeatingProvider($provider, false, endless: 'empty'));
        self::assertSame('paging_stopped', $stopped->warnings[0]->code);
        self::assertTrue($this->connection($board)->hasUpdatesLeft(), 'a list that stopped advancing');

        self::assertSame(SyncStatus::Succeeded, $this->sync($board, full: true)->status);
        self::assertFalse($this->connection($board)->hasUpdatesLeft(), 'a full run reads everything');
        self::assertSame(['A changed', 'B', 'New 1'], $this->titles($board));
    }

    public function testWithoutAWatermarkTheNextUpdateReadsTheListOnceAndIsNoFirstImport(): void
    {
        [$board, $provider] = $this->imported();
        $db                 = $this->em->getConnection();
        // Tasks imported another way: their links are there, and nothing says when they were read.
        $db->executeStatement('DELETE FROM task_board_sync_items');
        $db->executeStatement('UPDATE task_board_connections SET watermark = NULL');
        $this->em->clear();
        $this->refreshOwner();
        $provider->since = [];
        $this->sync($board, createOnly: true);
        $this->sync($board, createOnly: true);
        self::assertSame([null, 2 - self::OVERLAP], $provider->since, 'the second one does not read the list again');
        self::assertTrue($this->connection($board)->hasUpdatesLeft());
        self::assertNull($this->connection($board)->updatesLeftSince());

        $columns         = $this->columns($board);
        $provider->calls = [];
        $update          = $this->sync($board);

        self::assertSame([SyncStatus::Succeeded, SyncMode::Incremental, 0, 0], [$update->status, $update->mode, $update->created, $update->archived]);
        self::assertNull($provider->since[2]);
        self::assertSame($columns, $this->columns($board), 'no column, order or colour changes');
        self::assertSame([], array_filter($provider->calls, static fn (string $call): bool => str_starts_with($call, 'findSource:') || str_starts_with($call, 'listStatuses:')), 'nothing of a first import');
        self::assertCount(2, $this->em->getRepository(TaskSyncItem::class)->findAll());
        self::assertFalse($this->connection($board)->hasUpdatesLeft());
    }

    public function testAValueNobodyCanReadMeansFromTheBeginning(): void
    {
        [$board, $provider] = $this->left();
        foreach (['soon', '2031-13-45T10:00:00+00:00', 5, null] as $value) {
            $db      = $this->em->getConnection();
            $options = json_decode((string) $db->fetchOne('SELECT options FROM task_board_connections'), true);
            self::assertIsArray($options);
            $db->executeStatement('UPDATE task_board_connections SET options = ?', [json_encode(['updatesLeftSince' => $value] + $options, JSON_THROW_ON_ERROR)]);
            $connection = $this->connection($board);
            self::assertSame([true, null], [$connection->hasUpdatesLeft(), $connection->updatesLeftSince()]);
        }
        $provider->since = [];
        $this->sync($board);

        self::assertSame([null], $provider->since);
        self::assertFalse($this->connection($board)->hasUpdatesLeft());
    }

    public function testSavingTheOptionsNeitherDropsItNorBringsAnOldOneBack(): void
    {
        [$board] = $this->left();
        $since   = $this->connection($board)->updatesLeftSince();
        self::assertNotNull($since);

        $this->connection($board)->setOptions(['importComments' => false]);
        $this->em->flush();
        self::assertEquals($since, $this->connection($board)->updatesLeftSince());
        self::assertFalse($this->connection($board)->option('importComments', true));

        $this->sync($board);
        $this->connection($board)->setOptions(['updatesLeftSince' => $since->format(DATE_ATOM)]);
        $this->em->flush();
        self::assertFalse($this->connection($board)->hasUpdatesLeft());
    }

    public function testANewLinkHasNothingLeft(): void
    {
        [$board, $provider] = $this->left();
        $this->service()->unlink($this->freshBoard($board), $this->owner);
        $provider->since = [];

        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);

        self::assertFalse($this->connection($board)->hasUpdatesLeft());
        self::assertSame([null], array_slice($provider->since, 0, 1), 'a first import');
        $copied = new TaskBoardConnection($this->freshBoard($board), 'clickup', 'clickup', 'conn-1', 'L2', 'Other', options: ['updatesLeftSince' => 'beginning']);
        self::assertFalse($copied->hasUpdatesLeft());
    }

    public function testARunThatWasAlreadyReadingNewerChangesDoesNotClearIt(): void
    {
        [$board, $provider] = $this->left(pageSize: 1);
        $this->put($this->remote('n2', 'New 2', 30_000), $this->remote('n3', 'New 3', 40_000));
        // An add-only run stopped halfway, whose cursor an earlier version wrote: it goes on as whoever asks for it says.
        $this->sync($board, createOnly: true, maxPages: 1);
        $db     = $this->em->getConnection();
        $cursor = json_decode((string) $db->fetchOne('SELECT sync_cursor FROM task_board_connections'), true);
        self::assertIsArray($cursor);
        unset($cursor['createOnly']);
        $db->executeStatement('UPDATE task_board_connections SET sync_cursor = ?', [json_encode($cursor, JSON_THROW_ON_ERROR)]);
        $this->em->clear();
        $this->refreshOwner();

        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        self::assertTrue($this->connection($board)->hasUpdatesLeft());

        $this->sync($board);
        self::assertContains('A changed', $this->titles($board));
        self::assertFalse($this->connection($board)->hasUpdatesLeft());
    }

    /** @return array{0: TaskBoard, 1: SinceRecordingProvider} a board with two tasks imported */
    private function imported(int $pageSize = 100): array
    {
        $provider       = new SinceRecordingProvider(pageSize: $pageSize);
        $this->provider = $provider;
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false));
        $this->put($this->remote('a', 'A', 1), $this->remote('b', 'B', 2));
        $board = $this->board();
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);

        return [$board, $provider];
    }

    /** @return array{0: TaskBoard, 1: SinceRecordingProvider} and then a change that an add-only run left */
    private function left(int $pageSize = 100): array
    {
        [$board, $provider] = $this->imported($pageSize);
        $this->put($this->remote('a', 'A changed', 10_000), $this->remote('n1', 'New 1', 20_000));
        self::assertSame(SyncStatus::Succeeded, $this->sync($board, createOnly: true)->status);
        self::assertSame(2 - self::OVERLAP, (int) $this->connection($board)->updatesLeftSince()?->getTimestamp() - SinceRecordingProvider::EPOCH);

        return [$board, $provider];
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
    private function titles(TaskBoard $board): array
    {
        $titles = array_map(static fn (Task $task): string => $task->getTitle(), $this->tasksOf($board));
        sort($titles);

        return $titles;
    }

    /** @return list<array{0: string, 1: int, 2: string|null}> */
    private function columns(TaskBoard $board): array
    {
        $columns = [];
        foreach ($this->freshBoard($board)->getColumns() as $column) {
            $columns[] = [$column->getName(), $column->getPosition(), $column->getColor()];
        }

        return $columns;
    }
}
