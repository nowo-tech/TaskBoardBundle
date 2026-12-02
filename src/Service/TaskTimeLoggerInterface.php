<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;

/**
 * Since 2.10.0 (DDD audit G4): the port of {@see TaskTimeLogger}, which logs and removes manual time entries. A host's
 * application layer depends on it and can double or decorate it; the container aliases it to the bundle's class. The
 * bundle's own controllers keep using the class, so a host decorator wraps the host's calls only.
 *
 * No access check (audit JY-L2): like the class, it trusts its caller. Before calling it the host checks what the bundle's
 * controllers check: `TaskBoardResourceAccessChecker` (`canEditTask` / `canEditBoard` / `canManageBoard` /
 * `canManageColumns` / `canTrackTime`), tenant ownership and plan, comment rights (`comments.readers_can_comment`), the
 * active-task quota (`TaskManager::activeTaskRefusal()` before a create or restore) and CSRF.
 */
interface TaskTimeLoggerInterface
{
    /**
     * Since 3.13.0 (Beacon spec 273, TB-1) the bundle's class refuses a day whose period is locked or waiting for approval
     * ({@see TaskTimePeriodLockInterface}).
     *
     * @throws TaskTimeLogRefusedException `period_locked`
     */
    public function log(Task $task, object $user, int $minutes, DateTimeImmutable $date, ?string $note = null): TaskTimeEntry;

    /**
     * Removes a manual entry of the task; false when the task has none with that id. Since 1.23.2 the entry is deleted
     * explicitly (no orphan removal on the task any more: deleting a task keeps its time).
     *
     * @deprecated since 3.9.0 (owner D-20261129-21: tracked time is voided, never deleted): use
     *             {@see TaskTimeVoidService::void()}; no bundle route or API calls it, removed in 4.0
     */
    public function remove(Task $task, string $entryId, object $user): bool;
}
