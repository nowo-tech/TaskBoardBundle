<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\Task;

/**
 * Since 3.34.1: loads the tasks a page names with what deciding the view access of each needs (its board, creator and
 * members), so the decision costs no query per task. Implemented by {@see DoctrineOrmTaskReferenceLookup}.
 */
interface TaskReferenceLookupInterface
{
    /**
     * @param list<string> $ids
     *
     * @return array<string, Task> by id; an id no task has is left out, one in the trash is returned
     */
    public function load(array $ids): array;
}
