<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * TaskBoardBundle 3.21.0: votes on cards — the board's `votes_enabled` switch (off) and the votes table, one row per
 * person and task (unique index), deleted with the task or the user. Additive.
 */
final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'TaskBoardBundle 3.21: votes on cards';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_board_boards ADD votes_enabled TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('CREATE TABLE task_board_task_votes (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, task_id VARCHAR(36) NOT NULL, user_id INT NOT NULL, INDEX IDX_TASK_BOARD_VOTE_TASK (task_id), INDEX task_board_vote_user_idx (user_id), UNIQUE INDEX task_board_vote_unique (task_id, user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE task_board_task_votes ADD CONSTRAINT FK_TASK_BOARD_VOTE_TASK FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE task_board_task_votes ADD CONSTRAINT FK_TASK_BOARD_VOTE_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE task_board_task_votes');
        $this->addSql('ALTER TABLE task_board_boards DROP votes_enabled');
    }
}
