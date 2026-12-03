<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Dto\EraseProgress;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Exception\InvalidEraseCursorException;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Exception\TaskLinkedToProviderException;
use Nowo\TaskBoardBundle\Service\TaskBoardEraserInterface;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TransactionContract\TransientStorageFailure;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Since 3.15.0 (Beacon spec 274 block A, `trash.enabled`): *Delete* becomes reversible. A board, the tasks of a board
 * (*Empty board*) or tasks with their subtasks go to the trash as one batch ({@see TaskBoardTrashEntry}); every read of the
 * bundle skips them; a restore brings the batch back; a purge — a person's *Delete for good*, or the retention purge —
 * erases it through {@see TaskBoardEraserInterface} in signed slices, so **tracked time is detached, never deleted**.
 *
 * Same access contract as the eraser: every method that takes an actor refuses with {@see AccessDeniedException} unless
 * `canManageBoard($actor, $board)` allows it, before anything is touched; a board or task linked to a provider is refused
 * with {@see TaskLinkedToProviderException}. A trash and a restore each run in one transaction of bounded, set-based
 * UPDATEs. The caller still checks the tenant and CSRF, as for the eraser.
 */
interface TaskBoardTrashInterface
{
    public const DEFAULT_RETENTION_DAYS = 30;

    public const MIN_RETENTION_DAYS = 1;

    public const MAX_RETENTION_DAYS = 3650;

    /**
     * Moves the board and its live tasks to the trash; its columns and everything on the tasks follow.
     *
     * @param string $channel `web`, `api` or `mcp`
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws TaskLinkedToProviderException when the board follows a provider
     * @throws TaskBoardTrashException when the board is in the trash already
     */
    public function trashBoard(TaskBoard $board, object $actor, string $channel = 'web'): TaskBoardTrashEntry;

    /**
     * *Empty board*: moves every live task of the board to the trash; the board and its columns stay.
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws TaskLinkedToProviderException when the board follows a provider
     * @throws TaskBoardTrashException when the board is in the trash, or has no live task
     */
    public function trashBoardTasks(TaskBoard $board, object $actor, string $channel = 'web'): TaskBoardTrashEntry;

    /**
     * Moves tasks of one board, each with its live subtasks, to the trash as one batch.
     *
     * Since 3.17.0 (TB-TRASH-BATCH): all or nothing — under the board row's lock every task named must still be live on that
     * board, else nothing moves ({@see TaskBoardTrashException::ALREADY_TRASHED}); a task named twice counts once, and the
     * rows are written in id order. The batch is named after the first task.
     *
     * @param list<Task> $tasks of one board
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws TaskLinkedToProviderException when a task or subtask follows a provider
     * @throws TaskBoardTrashException when the board or a task is in the trash already
     */
    public function trashTasks(array $tasks, object $actor, string $channel = 'web'): TaskBoardTrashEntry;

    /**
     * Brings the batch back. A task whose column is gone lands in the first column; one whose parent is not live goes to
     * the top level. Live rows are never overwritten. The returned entry is no longer stored.
     *
     * @param string $channel since 3.15.0 too: `web`, `api` or `mcp` (the events carry it)
     *
     * @throws AccessDeniedException when the actor may not manage the board
     * @throws TaskBoardTrashException when the batch does not exist, its board is in the trash, or a host refused it
     * @throws TransientStorageFailure on a lock conflict (nothing is changed): try again
     */
    public function restore(string $batchId, object $actor, string $channel = 'web'): TaskBoardTrashEntry;

    /**
     * *Delete for good*, for people only (never offered by the Task API or the host operations): erases the batch in
     * signed slices; call again with the cursor until `done`. Needs the purge permission besides the manage decision.
     *
     * @throws AccessDeniedException when the actor may not manage the board or may not purge
     * @throws TaskBoardTrashException when the batch does not exist (or was restored or purged meanwhile)
     * @throws InvalidEraseCursorException when `$cursor` is not the signed cursor of this batch and actor
     * @throws TransientStorageFailure on a lock conflict (nothing of that slice is kept): try again
     */
    public function purge(string $batchId, object $actor, int $batchSize = 200, ?EraseCursor $cursor = null): EraseProgress;

    /**
     * The retention purge: erases the batches older than their tenant's retention days, at most `$maxBatches` of them,
     * oldest first. No actor (the host's policy); the retention resolver is asked once per tenant of this run.
     *
     * @return array{batches: int, tasks: int}
     */
    public function purgeExpired(DateTimeImmutable $now, int $maxBatches = 50, bool $dryRun = false): array;

    /**
     * The batches of exactly these tenants, newest first. `''` stands for the boards outside any tenant.
     *
     * @param list<string> $tenantKeys
     *
     * @return list<TaskBoardTrashEntry>
     */
    public function entries(array $tenantKeys, int $offset = 0, int $limit = 50): array;
}
