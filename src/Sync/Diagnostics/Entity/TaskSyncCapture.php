<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncCapture;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\ValueObject\Uuid;

/**
 * Since 3.28.0 (ClickUp P0): one sample of a diagnostic run — the key paths and types of one provider answer (and, in
 * `redacted` mode, a redacted copy), at most {@see SyncCapture::MAX_BYTES}. Mapped only with `sync.diagnostics.enabled`;
 * removed with its connection, after `sync.diagnostics.ttl_days`, and when a person of the connection's directory is
 * forgotten. Never a token, a header or a URL query value.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'uniq_task_board_sync_captures_sample', columns: ['connection_id', 'run_id', 'kind', 'position'])]
#[ORM\Index(name: 'idx_task_board_sync_captures_created', columns: ['created_at'])]
class TaskSyncCapture
{
    public const TABLE = 'task_board_sync_captures';

    /** The step outcomes of a run are kept as one row of this kind. */
    public const KIND_RUN = '_run';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: TaskBoardConnection::class)]
        #[ORM\JoinColumn(name: 'connection_id', nullable: false, onDelete: 'CASCADE')]
        private TaskBoardConnection $connection,
        #[ORM\Column(name: 'run_id', type: 'string', length: 36)]
        private string $runId,
        #[ORM\Column(type: 'string', length: 32)]
        private string $kind,
        #[ORM\Column(type: 'smallint')]
        private int $position,
        #[ORM\Column(type: 'string', length: 191)]
        private string $endpoint,
        #[ORM\Column(type: 'string', length: 16)]
        private string $mode,
        #[ORM\Column(type: 'json')]
        private array $payload,
        #[ORM\Column(type: 'boolean')]
        private bool $truncated,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt,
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

    public function getRunId(): string
    {
        return $this->runId;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function isTruncated(): bool
    {
        return $this->truncated;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
