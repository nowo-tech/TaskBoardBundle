<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardMetadataListener;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;

use function array_filter;
use function array_map;
use function array_values;
use function str_contains;
use function strtolower;

/**
 * Since 3.34.0 (perf proposal §1.4): the two live-order indexes of the tasks table, as the schema creates them: with the
 * trash on they hold `trashed_at`; with it off the same names without it. The older board indexes stay in 3.x.
 */
final class LiveOrderIndexesTest extends FunctionalTestCase
{
    private const BOARD = 'task_board_tasks_board_live_order_idx';

    private const COLUMN = 'task_board_tasks_column_live_order_idx';

    private const COLUMN_PG = 'task_board_tasks_column_live_order_pg_idx';

    public function testWithTheTrashTheIndexesHoldTheTrashColumn(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true]];
        self::ensureKernelShutdown();
        $this->setUp();

        $indexes = $this->indexes();
        self::assertSame(['board_id', 'archived_at', 'trashed_at', 'position', 'created_at', 'id'], $indexes[self::BOARD]);
        self::assertSame(['column_id', 'archived_at', 'trashed_at', 'position', 'created_at', 'id'], $indexes[self::COLUMN]);
        self::assertSame(['trash_batch_id'], $indexes['task_board_tasks_trash_batch_idx']);
        $this->assertOlderIndexesStay($indexes);
        $this->assertPartialIndex($indexes, TaskBoardMetadataListener::LIVE_WHERE_TRASH);
        $this->assertNoSchemaDiff();
    }

    public function testWithoutTheTrashTheSameNamesLeaveTheTrashColumnOut(): void
    {
        $indexes = $this->indexes();
        self::assertSame(['board_id', 'archived_at', 'position', 'created_at', 'id'], $indexes[self::BOARD]);
        self::assertSame(['column_id', 'archived_at', 'position', 'created_at', 'id'], $indexes[self::COLUMN]);
        self::assertArrayNotHasKey('task_board_tasks_trash_batch_idx', $indexes);
        $this->assertOlderIndexesStay($indexes);
        // Q3: the partial index of a column's next cards (PostgreSQL showed a Sort without it), without the trash column.
        $this->assertPartialIndex($indexes, TaskBoardMetadataListener::LIVE_WHERE);
        $this->assertNoSchemaDiff();
        // The mapping says the same, and the board table (no live-order index) is left as it was.
        self::assertSame(['board_id', 'archived_at', 'position', 'created_at', 'id'], $this->em->getClassMetadata(Task::class)->table['indexes'][self::BOARD]['columns'] ?? null);
        self::assertArrayNotHasKey(self::BOARD, $this->em->getClassMetadata(TaskBoard::class)->table['indexes'] ?? []);
    }

    /**
     * Audit ZRO-M1: the partial index exists on PostgreSQL only, its predicate as PostgreSQL reports it back; elsewhere
     * neither the mapping nor the schema has it.
     *
     * @param array<string, list<string>> $indexes
     */
    private function assertPartialIndex(array $indexes, string $where): void
    {
        $mapped = $this->em->getClassMetadata(Task::class)->table['indexes'][self::COLUMN_PG] ?? null;
        if (!$this->em->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::assertNull($mapped);
            self::assertArrayNotHasKey(self::COLUMN_PG, $indexes);

            return;
        }
        self::assertSame(['column_id', 'position', 'created_at', 'id'], $indexes[self::COLUMN_PG]);
        self::assertSame($where, $mapped['options']['where'] ?? null);
        $index = $this->em->getConnection()->createSchemaManager()->listTableIndexes('task_board_tasks')[self::COLUMN_PG] ?? null;
        self::assertInstanceOf(Index::class, $index);
        self::assertSame($where, $index->getPredicate());
    }

    /**
     * Audit ZRO-M1: right after the schema is created from the mapping, comparing them again finds nothing to change (no
     * perpetual DROP / CREATE of an index, no SQLite table rebuild), on every platform of the DB matrix. Since 3.34.0
     * (audit ZRO-v2-M1) the custom fields too (their unique index led by `source_ref`).
     */
    private function assertNoSchemaDiff(): void
    {
        $sql = (new SchemaTool($this->em))->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata());
        self::assertSame([], array_values(array_filter($sql, static fn (string $statement): bool => str_contains($statement, 'task_board_tasks') || str_contains($statement, 'task_board_custom_fields'))));
    }

    /**
     * @param array<string, list<string>> $indexes
     */
    private function assertOlderIndexesStay(array $indexes): void
    {
        // Q4: prefixes of the new board index, dropped in 4.0 only.
        self::assertSame(['board_id'], $indexes['task_board_tasks_board_idx']);
        self::assertSame(['board_id', 'archived_at'], $indexes['task_board_tasks_board_archived_idx']);
        self::assertSame(['board_id', 'completed_at', 'due_at'], $indexes['task_board_tasks_board_open_due_idx']);
    }

    /**
     * The indexes of the tasks table as the database reports them (name => columns, lower case).
     *
     * @return array<string, list<string>>
     */
    private function indexes(): array
    {
        $out = [];
        foreach ($this->em->getConnection()->createSchemaManager()->listTableIndexes('task_board_tasks') as $name => $index) {
            self::assertInstanceOf(Index::class, $index);
            $out[strtolower((string) $name)] = array_map(static fn (IndexedColumn $column): string => strtolower($column->getColumnName()->getIdentifier()->getValue()), $index->getIndexedColumns());
        }

        return $out;
    }
}
