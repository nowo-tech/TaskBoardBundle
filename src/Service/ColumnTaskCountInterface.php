<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

/**
 * Since 3.27.0 (Beacon minor B): the number of tasks in a column and its next free position, for a create that asks the column transition policy
 * again inside its transaction. Read without a lock (the create then inserts into that column: a locking read of its
 * tasks would take gap locks there on MySQL / MariaDB), after the caller locked the column's row by primary key, which
 * every write that adds a task to the column holds until its commit. As the first plain read of the transaction it sees
 * every such write that committed before the lock was granted. Implemented by `Repository\DoctrineOrmOrderedRowLock`
 * beside {@see OrderedRowLockInterface}.
 *
 * @internal an SPI of the bundle's own domain services
 */
interface ColumnTaskCountInterface
{
    /**
     * Inside {@see OrderedRowLockInterface::transactional()} only, after {@see OrderedRowLockInterface::lockColumns()}.
     *
     * @return int the column's tasks that are not archived
     */
    public function columnTaskCount(string $columnId): int;

    /**
     * Inside {@see OrderedRowLockInterface::transactional()} only, after {@see OrderedRowLockInterface::lockColumns()}.
     *
     * @return int one past the highest position of the column's tasks that are not archived (0 when it has none)
     */
    public function columnNextPosition(string $columnId): int;

    /**
     * Since 3.27.0 (audit ZQC M2): whether a transaction is open on the connection (a caller's unit), so a create locks
     * the column's row before it reads anything else.
     */
    public function inTransaction(): bool;
}
