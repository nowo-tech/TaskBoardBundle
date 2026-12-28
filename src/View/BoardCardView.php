<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\View;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;

use function trigger_error;

use const E_USER_DEPRECATED;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, `board.cards.model: view`): the read model of one Kanban card — the scalars a card
 * shows, read in one array-hydrated query (no `Task` entity in the unit of work, no description, no user row), the
 * board and column the page already loaded, and the member rows ({@see BoardCardMemberView}). Its getters carry the
 * names of {@see Task}'s, so `task.title`, `task.completed`, `task.members`… in a card
 * template resolve as on the entity. Immutable; holds nothing beyond the page.
 */
final readonly class BoardCardView
{
    /**
     * @param list<string> $tags
     * @param list<BoardCardMemberView> $members
     */
    public function __construct(
        public string $id,
        public TaskBoard $board,
        public string $title,
        public ?BoardColumn $column,
        public ?string $parentId,
        public int $position,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $completedAt,
        public ?DateTimeImmutable $archivedAt,
        public TaskPriority $priority,
        public ?string $color,
        public ?DateTimeImmutable $startAt,
        public ?DateTimeImmutable $dueAt,
        public ?int $estimatedMinutes,
        public array $tags,
        public ?int $number,
        public ?string $creatorId,
        public ?string $creatorName,
        public array $members = [],
    ) {
    }

    /**
     * The same card with its member rows.
     *
     * @param list<BoardCardMemberView> $members
     */
    public function withMembers(array $members): self
    {
        return new self($this->id, $this->board, $this->title, $this->column, $this->parentId, $this->position, $this->createdAt, $this->updatedAt, $this->completedAt, $this->archivedAt, $this->priority, $this->color, $this->startAt, $this->dueAt, $this->estimatedMinutes, $this->tags, $this->number, $this->creatorId, $this->creatorName, $members);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getBoard(): TaskBoard
    {
        return $this->board;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getColumn(): ?BoardColumn
    {
        return $this->column;
    }

    public function getParentId(): ?string
    {
        return $this->parentId;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isCompleted(): bool
    {
        return $this->completedAt instanceof DateTimeImmutable;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt instanceof DateTimeImmutable;
    }

    public function getArchivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    /** A card is never in the trash (the card query leaves trashed rows out). */
    public function isTrashed(): bool
    {
        return false;
    }

    public function getPriority(): TaskPriority
    {
        return $this->priority;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getStartAt(): ?DateTimeImmutable
    {
        return $this->startAt;
    }

    public function getDueAt(): ?DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function getEstimatedMinutes(): ?int
    {
        return $this->estimatedMinutes;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function getCreatorId(): ?string
    {
        return $this->creatorId;
    }

    public function getCreatorName(): ?string
    {
        return $this->creatorName;
    }

    /** @return list<BoardCardMemberView> */
    public function getMembers(): array
    {
        return $this->members;
    }

    /**
     * Not read for a card (Q2): null, with a deprecation — a host card template that shows the description should use
     * `board.cards.model: entity` or the task panel.
     */
    public function getDescription(): null
    {
        @trigger_error('Since nowo-tech/task-board-bundle 3.34: a board card (' . self::class . ') holds no description; read it on the task page or panel, or set "board.cards.model: entity".', E_USER_DEPRECATED);

        return null;
    }
}
