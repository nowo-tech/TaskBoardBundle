<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\View;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Support\ActorId;

use function array_key_exists;
use function array_values;

/**
 * Since 2.29.0: copies entities into the views of the id-based host ports. Reads getters only (no lazy collection is
 * initialised) and keeps no reference to the entity. Stateless.
 *
 * @internal
 */
final class Views
{
    public static function task(Task $task): TaskView
    {
        $board = $task->getBoard();

        return new TaskView(
            $task->getId(),
            $board->getId(),
            $board->getTenantKey(),
            $task->getTitle(),
            $task->getDescription(),
            $task->getNumber(),
            $task->getColumn()?->getId(),
            $task->getParent()?->getId(),
            ActorId::of($task->getCreator()),
            $task->getPriority(),
            $task->getEstimatedMinutes(),
            $task->getColor(),
            array_values($task->getTags()),
            $task->getStartAt(),
            $task->getDueAt(),
            $task->getCompletedAt(),
            $task->getArchivedAt(),
            $task->getTotalTimeSeconds(),
            $task->getRevision(),
            $task->getCreatedAt(),
            $task->getUpdatedAt(),
        );
    }

    /**
     * Since 3.34.0: the same view as {@see self::task()} from one scalar row of the task queries (no entity hydrated).
     * Without a `description` key the description was not selected: null, and `descriptionLoaded` false.
     *
     * @param array{id: string, boardId: string, tenantKey: ?string, title: string, description?: ?string, number: ?int, columnId: ?string, parentId: ?string, creatorId: ?string, priority: TaskPriority, estimatedMinutes: ?int, color: ?string, tags: array<array-key, string>, startAt: ?DateTimeImmutable, dueAt: ?DateTimeImmutable, completedAt: ?DateTimeImmutable, archivedAt: ?DateTimeImmutable, totalTimeSeconds: int, revision: int, createdAt: DateTimeImmutable, updatedAt: DateTimeImmutable} $row
     */
    public static function taskFromRow(array $row): TaskView
    {
        $loaded = array_key_exists('description', $row);

        return new TaskView(
            $row['id'],
            $row['boardId'],
            $row['tenantKey'],
            $row['title'],
            $loaded ? $row['description'] : null,
            $row['number'],
            $row['columnId'],
            $row['parentId'],
            $row['creatorId'],
            $row['priority'],
            $row['estimatedMinutes'],
            $row['color'],
            array_values($row['tags']),
            $row['startAt'],
            $row['dueAt'],
            $row['completedAt'],
            $row['archivedAt'],
            $row['totalTimeSeconds'],
            $row['revision'],
            $row['createdAt'],
            $row['updatedAt'],
            $loaded,
        );
    }

    public static function board(TaskBoard $board): BoardView
    {
        return new BoardView(
            $board->getId(),
            $board->getSlug(),
            $board->getName(),
            $board->getTenantKey(),
            ActorId::of($board->getCreator()),
            $board->getArchivedAt(),
            $board->getCreatedAt(),
        );
    }
}
