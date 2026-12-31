<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository;

use LogicException;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Repository\BoundedTaskRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;

use function array_filter;
use function array_values;
use function count;
use function str_starts_with;

/**
 * Test fixture (3.35.0): a host's decorator of the task repository that narrows what it returns: a task whose title starts
 * with "Veiled" does not exist for this host.
 */
readonly class NarrowingTaskRepository implements TaskRepositoryInterface, BoundedTaskRepositoryInterface
{
    public function __construct(private TaskRepositoryInterface $inner)
    {
    }

    public function save(Task $task): void
    {
        $this->inner->save($task);
    }

    public function findById(string $id): ?Task
    {
        return self::known(array_filter([$this->inner->findById($id)]))[0] ?? null;
    }

    public function findByBoard(TaskBoard $board, bool $includeCompleted = false): array
    {
        return self::known($this->inner->findByBoard($board, $includeCompleted));
    }

    public function findTrackableForUser(string $userId, ?string $search, int $limit, int $offset): array
    {
        return self::known($this->inner->findTrackableForUser($userId, $search, $limit, $offset));
    }

    public function findByHostObject(string $objectType, string $objectId): array
    {
        return self::known($this->inner->findByHostObject($objectType, $objectId));
    }

    public function findByBoardWithin(TaskBoard $board, bool $includeCompleted, int $limit): array
    {
        return self::known($this->bounded()->findByBoardWithin($board, $includeCompleted, $limit));
    }

    public function countByBoard(TaskBoard $board, bool $includeCompleted = false): int
    {
        return count($this->findByBoard($board, $includeCompleted));
    }

    public function findForDetail(string $id): ?Task
    {
        return self::known(array_filter([$this->bounded()->findForDetail($id)]))[0] ?? null;
    }

    /**
     * @param array<Task> $tasks
     *
     * @return list<Task>
     */
    protected static function known(array $tasks): array
    {
        return array_values(array_filter($tasks, static fn (Task $task): bool => !str_starts_with($task->getTitle(), 'Veiled')));
    }

    private function bounded(): BoundedTaskRepositoryInterface
    {
        return $this->inner instanceof BoundedTaskRepositoryInterface ? $this->inner : throw new LogicException('The decorated repository is bounded.');
    }
}
