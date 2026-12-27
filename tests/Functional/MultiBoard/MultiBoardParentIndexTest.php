<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

use function array_map;
use function file_get_contents;
use function strtolower;

/**
 * Since 3.29.0 (Beacon spec 326 §1, Q-MB-13): the sub-task counts of the task tree read `task_board_tasks` by
 * `parent_id`. No schema change: the foreign key's index already exists. Run on each database of the CI matrix (MySQL,
 * MariaDB, PostgreSQL, SQLite), this test reads the live table and finds an index that starts with `parent_id`, and
 * UPGRADING gives the statement for a hand-written schema without it.
 */
#[CoversNothing]
final class MultiBoardParentIndexTest extends FunctionalTestCase
{
    public function testTheParentForeignKeyIsIndexed(): void
    {
        $table   = $this->em->getConnection()->createSchemaManager()->introspectTable($this->em->getClassMetadata(Task::class)->getTableName());
        $leading = [];
        foreach ($table->getIndexes() as $index) {
            $columns   = array_map(strtolower(...), $index->getColumns());
            $leading[] = $columns[0] ?? '';
        }

        self::assertContains('parent_id', $leading);
        self::assertStringContainsString('CREATE INDEX task_board_tasks_parent_idx ON task_board_tasks (parent_id)', (string) file_get_contents(__DIR__ . '/../../../docs/UPGRADING.md'));
    }
}
