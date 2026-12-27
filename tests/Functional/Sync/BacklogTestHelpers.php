<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Import\Dto\ImportedTaskDto;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;

use function array_map;

/**
 * Since 3.31.0 (ClickUp P1): rows, providers and backlog reads of the backlog tests.
 *
 * @phpstan-require-extends SyncFunctionalTestCase
 */
trait BacklogTestHelpers
{
    private static string $base = '/tools/task-board/';

    private function full(): FullTaskProvider
    {
        $provider = new FullTaskProvider();
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 2));
        $this->provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 2));

        return $provider;
    }

    private function row(string $id, int $updated, bool $attachmentsKnown = true): RemoteTask
    {
        return new RemoteTask(
            task: new ImportedTaskDto(title: 'Task ' . $id, externalId: $id, status: 'To do', priority: TaskPriority::Normal, hasPriority: false),
            remoteUpdatedAt: new DateTimeImmutable('@' . (1_790_000_000 + $updated)),
            watchersKnown: true,
            checklistsKnown: true,
            attachmentsKnown: $attachmentsKnown,
        );
    }

    /**
     * @return list<string>
     */
    private function codes(SyncReport $report): array
    {
        return array_map(static fn (SyncError $warning): string => $warning->code, $report->warnings);
    }

    /**
     * @return list<string> the kinds with pending or unavailable rows, sorted
     */
    private function pendingKinds(TaskBoard $board): array
    {
        $kinds = $this->em->getConnection()->fetchFirstColumn(
            "SELECT DISTINCT kind FROM task_board_sync_backlog WHERE connection_id = ? AND state <> 'done' ORDER BY kind",
            [$this->connection($board)->getId()],
        );

        return array_map(strval(...), $kinds);
    }

    /**
     * @return list<array{0: int, 1: string, 2: string|null}> attempts, state and last error of the distinct non-done rows
     */
    private function states(TaskBoard $board): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            "SELECT DISTINCT attempts, state, last_error_code FROM task_board_sync_backlog WHERE connection_id = ? AND state <> 'done'",
            [$this->connection($board)->getId()],
        );

        return array_map(static fn (array $row): array => [(int) $row['attempts'], (string) $row['state'], $row['last_error_code'] === null ? null : (string) $row['last_error_code']], $rows);
    }

    /** Every row is due now (its retry time passed). */
    private function due(): void
    {
        $this->em->getConnection()->executeStatement('UPDATE task_board_sync_backlog SET next_attempt_at = NULL');
    }

    private function connection(TaskBoard $board): TaskBoardConnection
    {
        $this->em->clear();
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);

        return $connection;
    }

    private function item(TaskBoard $board, string $externalId): TaskSyncItem
    {
        $item = $this->em->getRepository(TaskSyncItem::class)->findOneBy(['connection' => $this->connection($board), 'externalId' => $externalId]);
        self::assertInstanceOf(TaskSyncItem::class, $item);

        return $item;
    }
}
