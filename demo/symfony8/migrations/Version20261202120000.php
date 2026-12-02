<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * TaskBoardBundle 3.15.0 (Beacon spec 274): the trash — `trashed_at` and `trash_batch_id` on boards and tasks (every
 * host), and the batches table (`trash.enabled`). Additive.
 */
final class Version20261202120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'TaskBoardBundle 3.15: the trash of boards and tasks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_board_boards ADD trashed_at DATETIME DEFAULT NULL, ADD trash_batch_id VARCHAR(36) DEFAULT NULL');
        $this->addSql('ALTER TABLE task_board_tasks ADD trashed_at DATETIME DEFAULT NULL, ADD trash_batch_id VARCHAR(36) DEFAULT NULL');
        $this->addSql('CREATE INDEX task_board_tasks_trash_batch_idx ON task_board_tasks (trash_batch_id)');
        $this->addSql('CREATE TABLE task_board_trash (id VARCHAR(36) NOT NULL, tenant_key VARCHAR(191) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, kind VARCHAR(16) NOT NULL, title VARCHAR(255) NOT NULL, task_count INT NOT NULL, trashed_at DATETIME NOT NULL, channel VARCHAR(8) NOT NULL, root_task_id VARCHAR(36) DEFAULT NULL, trashed_by_id VARCHAR(64) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, board_id VARCHAR(36) NOT NULL, INDEX idx_task_board_trash_tenant (tenant_key, trashed_at), INDEX IDX_E1E0F154E7EC5785 (board_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE task_board_trash ADD CONSTRAINT FK_E1E0F154E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE task_board_trash');
        $this->addSql('DROP INDEX task_board_tasks_trash_batch_idx ON task_board_tasks');
        $this->addSql('ALTER TABLE task_board_tasks DROP trashed_at, DROP trash_batch_id');
        $this->addSql('ALTER TABLE task_board_boards DROP trashed_at, DROP trash_batch_id');
    }
}
