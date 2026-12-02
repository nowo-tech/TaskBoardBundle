<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\TaskBoard;

use function file_get_contents;

/**
 * Since 3.14.0 (Beacon 2026-12-01, TB-WIDTH): `task_board_boards.column_width` is mapped (one nullable VARCHAR(8)), is what the
 * demo's migration and UPGRADING add, and a board saves and reloads its width.
 */
final class ColumnWidthSchemaTest extends FunctionalTestCase
{
    public function testTheColumnIsMappedAsTheMigrationAddsIt(): void
    {
        $column = $this->em->getConnection()->createSchemaManager()->introspectTable('task_board_boards')->getColumn('column_width');
        self::assertFalse($column->getNotnull());
        self::assertSame(8, $column->getLength());
        self::assertNull($column->getDefault());

        $migration = (string) file_get_contents(__DIR__ . '/../../demo/symfony8/migrations/Version20261202100000.php');
        self::assertStringContainsString('ALTER TABLE task_board_boards ADD column_width VARCHAR(8) DEFAULT NULL', $migration);
        self::assertStringContainsString('ALTER TABLE task_board_boards DROP column_width', $migration);
        self::assertStringContainsString('ALTER TABLE task_board_boards ADD column_width VARCHAR(8) DEFAULT NULL', (string) file_get_contents(__DIR__ . '/../../docs/UPGRADING.md'));
    }

    public function testABoardKeepsItsWidthAcrossAReload(): void
    {
        $board = $this->board();
        self::assertNull($board->getColumnWidth());
        $board->setColumnWidth('310');
        $this->em->flush();
        $this->em->clear();

        $saved = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $saved);
        self::assertSame('310', $saved->getColumnWidth());
    }
}
