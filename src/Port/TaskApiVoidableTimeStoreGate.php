<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Port;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiTimeEntryBillableInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiTimeEntryVoidInterface;
use Nowo\TaskBoardBundle\Api\Hook\TaskApiTimeStoreInterface;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiNewTimeEntry;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimeEntry;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimePage;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimeQuery;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\TaskBoardPortsPass;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Port\Internal\TaskApiTimeEntriesInterface;

/**
 * Since 3.9.0: asks a host {@see TaskApiTimeStoreInterface} that can void entries ({@see TaskApiTimeEntryVoidInterface})
 * where the bundle asks its internal seam. A store without {@see TaskApiTimeEntryBillableInterface} answers the billable
 * route as before: 403 `TIME_003`. Exceptions propagate. Stateless.
 *
 * @internal built by {@see Ports} / {@see TaskBoardPortsPass}
 */
final readonly class TaskApiVoidableTimeStoreGate implements TaskApiTimeEntriesInterface, TaskApiTimeEntryBillableInterface, TaskApiTimeEntryVoidInterface
{
    public function __construct(private TaskApiTimeStoreInterface&TaskApiTimeEntryVoidInterface $store)
    {
    }

    public function list(TaskApiPrincipal $principal, TaskApiTimeQuery $query): TaskApiTimePage
    {
        return $this->store->list($principal, $query);
    }

    public function log(TaskApiPrincipal $principal, ?Task $task, TaskApiNewTimeEntry $entry): TaskApiTimeEntry
    {
        return $this->store->log($principal, $task instanceof Task ? Snapshots::task($task) : null, $entry);
    }

    public function setBillable(TaskApiPrincipal $principal, string $entryId, bool $billable): TaskApiTimeEntry
    {
        if (!$this->store instanceof TaskApiTimeEntryBillableInterface) {
            throw new TaskApiRefusal(403, 'TIME_003', 'Time entries cannot be changed through this store');
        }

        // @igor-ignore - Forwards the call to the host's store (it persists the flag); the gate keeps no state.
        return $this->store->setBillable($principal, $entryId, $billable);
    }

    public function void(TaskApiPrincipal $principal, string $entryId, string $reason): TaskApiTimeEntry
    {
        // @igor-ignore - Forwards the call to the host's store (it persists the void); the gate keeps no state.
        return $this->store->void($principal, $entryId, $reason);
    }

    public function unvoid(TaskApiPrincipal $principal, string $entryId, string $reason): TaskApiTimeEntry
    {
        // @igor-ignore - Forwards the call to the host's store (it persists the unvoid); the gate keeps no state.
        return $this->store->unvoid($principal, $entryId, $reason);
    }
}
