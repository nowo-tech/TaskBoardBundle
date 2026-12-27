<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\ValueObject\Uuid;

/**
 * Since 3.31.0 (ClickUp complete import, P1): one thing a linked board still has to read from its provider — a task's
 * older comments, unread threads, detail, files, checklist items or time in status, or the rolling position of the
 * per-task time fallback. Mapped only with `sync.backlog.enabled`; written and read through {@see SyncBacklog} (plain
 * DBAL statements: a unique-keyed INSERT, compare-and-set UPDATEs), never through the unit of work. Remote ids and
 * cursors only: no text, no person, no token. Removed with its connection (foreign key and unlink).
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'uniq_task_board_sync_backlog_item', columns: ['connection_id', 'kind', 'item_id', 'scope_key'])]
#[ORM\Index(name: 'idx_task_board_sync_backlog_due', columns: ['connection_id', 'state', 'created_at'])]
class TaskSyncBacklogItem
{
    public const TABLE = 'task_board_sync_backlog';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    /**
     * The bundle writes rows with DBAL ({@see SyncBacklog}); this constructor is the same row for code that builds one
     * through the ORM (fixtures, a host's own tooling).
     *
     * @param string $itemId the remote item (a task id); '' for a scope row
     * @param string $scopeKey the scope of a scope row (e.g. `tasks` for the time fallback); '' for an item row
     * @param string|null $cursor where the next read starts (column `cursor_value`: `cursor` is reserved on MySQL / MariaDB)
     * @param string|null $remoteMarker the remote version the row was written for (the task's remote date)
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: TaskBoardConnection::class)]
        #[ORM\JoinColumn(name: 'connection_id', nullable: false, onDelete: 'CASCADE')]
        private TaskBoardConnection $connection,
        #[ORM\Column(type: 'string', length: 32)]
        private string $kind,
        #[ORM\Column(name: 'item_id', type: 'string', length: 128)]
        private string $itemId,
        #[ORM\Column(name: 'scope_key', type: 'string', length: 128)]
        private string $scopeKey,
        #[ORM\Column(name: 'cursor_value', type: 'string', length: 255, nullable: true)]
        private ?string $cursor,
        #[ORM\Column(name: 'remote_marker', type: 'string', length: 64, nullable: true)]
        private ?string $remoteMarker,
        #[ORM\Column(type: 'string', length: 16)]
        private string $state,
        #[ORM\Column(type: 'integer')]
        private int $attempts,
        #[ORM\Column(name: 'last_error_code', type: 'string', length: 32, nullable: true)]
        private ?string $lastErrorCode,
        #[ORM\Column(name: 'next_attempt_at', type: 'datetime_immutable', nullable: true)]
        private ?DateTimeImmutable $nextAttemptAt,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
        private DateTimeImmutable $updatedAt,
    ) {
        $this->id = Uuid::generate()->toString();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getConnection(): TaskBoardConnection
    {
        return $this->connection;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getItemId(): string
    {
        return $this->itemId;
    }

    public function getScopeKey(): string
    {
        return $this->scopeKey;
    }

    public function getCursor(): ?string
    {
        return $this->cursor;
    }

    public function getRemoteMarker(): ?string
    {
        return $this->remoteMarker;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getLastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public function getNextAttemptAt(): ?DateTimeImmutable
    {
        return $this->nextAttemptAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
