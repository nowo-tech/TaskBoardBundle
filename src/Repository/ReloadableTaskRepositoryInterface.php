<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Entity\Task;

/**
 * Since 3.28.0 (audit ZQC-v2 nit): the task as stored, after a write that was refused and rolled back left the loaded
 * copy with values that were never saved. Implemented by the bundle's Doctrine task repository; a host repository
 * aliased to {@see TaskRepositoryInterface} without it keeps the loaded copy (as before).
 */
interface ReloadableTaskRepositoryInterface
{
    /**
     * The task read again from the database: the same object refreshed while its manager holds it, else a new copy;
     * null when the row is gone.
     */
    public function reload(Task $task): ?Task;
}
