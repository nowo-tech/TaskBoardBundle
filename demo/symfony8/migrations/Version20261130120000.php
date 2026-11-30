<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * TaskBoardBundle 3.9.0 (owner D-20261129-21, Beacon D-20261129-07, audit ZFT-L5): voided manual time entries (who,
 * when, why) and the per-entry ledger of what each TimeTrack entry counts in a task total. Additive.
 */
final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'TaskBoardBundle 3.9: voided time entries and the TimeTrack totals ledger';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_board_task_time_entries ADD voided_at DATETIME DEFAULT NULL, ADD voided_by_id VARCHAR(64) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, ADD voided_by_name VARCHAR(180) DEFAULT NULL, ADD void_reason VARCHAR(500) DEFAULT NULL');
        $this->addSql('CREATE TABLE task_board_time_track_counts (entry_id VARCHAR(64) NOT NULL COLLATE `utf8mb4_0900_bin`, task_id VARCHAR(36) DEFAULT NULL COLLATE `utf8mb4_0900_bin`, seconds INT NOT NULL, applied_at DATETIME NOT NULL, INDEX idx_task_board_time_track_counts_task (task_id), PRIMARY KEY (entry_id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE task_board_time_track_counts');
        $this->addSql('ALTER TABLE task_board_task_time_entries DROP voided_at, DROP voided_by_id, DROP voided_by_name, DROP void_reason');
    }
}
