<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * TaskBoardBundle 3.28.0: the diagnostic samples of a provider connection (`sync.diagnostics`, ClickUp P0), deleted with
 * the connection. Additive; the DDL of UPGRADING "Schema change when you turn diagnostics on".
 */
final class Version20261226100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'TaskBoardBundle 3.28: sync diagnostic samples';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE task_board_sync_captures (id VARCHAR(36) NOT NULL, run_id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, position SMALLINT NOT NULL, endpoint VARCHAR(191) NOT NULL, mode VARCHAR(16) NOT NULL, payload JSON NOT NULL, truncated TINYINT NOT NULL, created_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_captures_created (created_at), UNIQUE INDEX uniq_task_board_sync_captures_sample (connection_id, run_id, kind, position), INDEX IDX_29976485DD03F01 (connection_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE task_board_sync_captures ADD CONSTRAINT FK_29976485DD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE task_board_sync_captures');
    }
}
