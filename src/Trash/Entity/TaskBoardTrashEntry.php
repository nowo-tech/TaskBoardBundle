<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashInterface;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.enabled`): one batch of the trash — a board, the tasks of a board (*Empty board*)
 * or tasks with their subtasks — as {@see TaskBoardTrashInterface} put it there. The batch id is the `trash_batch_id` of
 * every board / task row that went with it; columns, comments, documents, dependencies, links, custom values, history and
 * members are not flagged: they hang on the board or task and follow it.
 *
 * The row holds the actor's id only (no name); a purge or a restore deletes it, and it goes with its board
 * (`ON DELETE CASCADE`).
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'idx_task_board_trash_tenant', columns: ['tenant_key', 'trashed_at'])]
class TaskBoardTrashEntry
{
    public const TABLE = 'task_board_trash';

    /** The board itself, with its live tasks. */
    public const KIND_BOARD = 'board';

    /** Every live task of the board (*Empty board*); the board stays. */
    public const KIND_BOARD_TASKS = 'board_tasks';

    /** Tasks of one board, each with its subtasks. */
    public const KIND_TASK = 'task';

    public const KINDS = [self::KIND_BOARD, self::KIND_BOARD_TASKS, self::KIND_TASK];

    public const CHANNEL_WEB = 'web';

    public const CHANNEL_API = 'api';

    public const CHANNEL_MCP = 'mcp';

    public const CHANNELS = [self::CHANNEL_WEB, self::CHANNEL_API, self::CHANNEL_MCP];

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'string', length: 36)]
        private string $id,
        #[ORM\ManyToOne(targetEntity: TaskBoard::class)]
        #[ORM\JoinColumn(name: 'board_id', nullable: false, onDelete: 'CASCADE')]
        private TaskBoard $board,
        #[ORM\Column(name: 'tenant_key', type: 'string', length: 191, nullable: true)]
        private ?string $tenantKey,
        #[ORM\Column(type: 'string', length: 16)]
        private string $kind,
        #[ORM\Column(type: 'string', length: 255)]
        private string $title,
        #[ORM\Column(name: 'task_count', type: 'integer')]
        private int $taskCount,
        #[ORM\Column(name: 'trashed_at', type: 'datetime_immutable')]
        private DateTimeImmutable $trashedAt,
        #[ORM\Column(type: 'string', length: 8)]
        private string $channel,
        #[ORM\Column(name: 'root_task_id', type: 'string', length: 36, nullable: true)]
        private ?string $rootTaskId = null,
        #[ORM\Column(name: 'trashed_by_id', type: 'string', length: 64, nullable: true)]
        private ?string $trashedById = null,
    ) {
        $this->title = Text::cut($title, 255);
    }

    /** The batch id (the `trash_batch_id` of its rows). */
    public function getId(): string
    {
        return $this->id;
    }

    public function getBoard(): TaskBoard
    {
        return $this->board;
    }

    public function getBoardId(): string
    {
        return $this->board->getId();
    }

    public function getTenantKey(): ?string
    {
        return $this->tenantKey;
    }

    /** {@see self::KIND_BOARD}, {@see self::KIND_BOARD_TASKS} or {@see self::KIND_TASK}. */
    public function getKind(): string
    {
        return $this->kind;
    }

    /** The first task of a {@see self::KIND_TASK} batch; null otherwise. */
    public function getRootTaskId(): ?string
    {
        return $this->rootTaskId;
    }

    /** The board's name (board kinds) or the first task's title, at the time. */
    public function getTitle(): string
    {
        return $this->title;
    }

    /** The tasks the batch holds, subtasks included. */
    public function getTaskCount(): int
    {
        return $this->taskCount;
    }

    /** The actor's id (`getId()` as a string); null: none, or forgotten. */
    public function getTrashedById(): ?string
    {
        return $this->trashedById;
    }

    public function getTrashedAt(): DateTimeImmutable
    {
        return $this->trashedAt;
    }

    /** `web`, `api` or `mcp`. */
    public function getChannel(): string
    {
        return $this->channel;
    }

    /** The batch's expiry: its trash date plus the retention days. */
    public function purgeOn(int $retentionDays): DateTimeImmutable
    {
        return $this->trashedAt->modify('+' . $retentionDays . ' days');
    }
}
