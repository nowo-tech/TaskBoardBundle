<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository;

use LogicException;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;

/**
 * Test fixture (3.35.0): a host whose tasks are not in the bundle's tables: every board has the one task "Stored elsewhere".
 */
final readonly class OtherStoreTaskRepository implements TaskRepositoryInterface
{
    public function save(Task $task): void
    {
        throw new LogicException('Read only.');
    }

    public function findById(string $id): ?Task
    {
        return null;
    }

    public function findByBoard(TaskBoard $board, bool $includeCompleted = false): array
    {
        return [new Task($board, 'Stored elsewhere', $board->getCreator())];
    }

    public function findTrackableForUser(string $userId, ?string $search, int $limit, int $offset): array
    {
        return [];
    }

    public function findByHostObject(string $objectType, string $objectId): array
    {
        return [];
    }
}
