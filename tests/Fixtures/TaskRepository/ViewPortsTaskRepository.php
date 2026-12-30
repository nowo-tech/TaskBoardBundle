<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskChoiceSearch;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskPageTree;
use Nowo\TaskBoardBundle\Repository\TaskChoiceSearchInterface;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;

use function array_filter;
use function array_slice;
use function array_values;

/**
 * Test fixture (3.35.0): {@see NarrowingTaskRepository} that also implements the read ports of the task page and the
 * pickers, with the same rule.
 */
final readonly class ViewPortsTaskRepository extends NarrowingTaskRepository implements TaskPageTreeInterface, TaskChoiceSearchInterface
{
    public function __construct(TaskRepositoryInterface $inner, private DoctrineTaskPageTree $tree, private DoctrineTaskChoiceSearch $choices)
    {
        parent::__construct($inner);
    }

    public function familyOf(Task $task): array
    {
        return self::known($this->tree->familyOf($task));
    }

    public function orderRows(TaskBoard $board, int $limit): array
    {
        return array_values(array_filter($this->tree->orderRows($board, $limit), fn (array $row): bool => $this->findById($row['id']) instanceof Task));
    }

    public function search(TaskBoard $board, string $term, ?int $number, int $limit, array $exclude = [], int $offset = 0): array
    {
        return array_slice(self::known($this->choices->search($board, $term, $number, 1000, $exclude)), $offset, $limit);
    }

    public function findByTitle(TaskBoard $board, string $title, int $limit, int $offset = 0): array
    {
        return array_slice(self::known($this->choices->findByTitle($board, $title, 1000)), $offset, $limit);
    }
}
