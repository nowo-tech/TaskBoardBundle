<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Security\TaskRelationAccess;

/**
 * Since 3.34.1: the other tasks a task's page and panel show to one viewer, decided in one pass
 * ({@see TaskRelationAccess::of()}).
 */
final readonly class TaskRelations
{
    /**
     * @param list<TaskRelationRow> $dependencies the dependencies whose other end the viewer may read
     * @param array<string, TaskHistoryReference> $history by history row id, every row that names another task
     */
    public function __construct(
        public string $taskId,
        public array $dependencies,
        public array $history,
    ) {
    }
}
