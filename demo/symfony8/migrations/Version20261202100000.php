<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * TaskBoardBundle 3.14.0 (Beacon 2026-12-01, TB-WIDTH): the width of a board's columns (`narrow`, `normal`, `wide` or
 * pixels). One nullable column.
 */
final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'TaskBoardBundle 3.14: task_board_boards.column_width';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_board_boards ADD column_width VARCHAR(8) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_board_boards DROP column_width');
    }
}
