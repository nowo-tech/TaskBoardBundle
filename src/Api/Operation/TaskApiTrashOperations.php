<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Operation;

use Nowo\TaskBoardBundle\Api\Security\TaskApiGuard;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

use function array_filter;
use function array_values;
use function in_array;
use function max;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.enabled`): the trash of the Task API and of a host's in-process callers (MCP) —
 * list a space's batches and restore one. There is no purge: deleting for good is for people on the trash page only.
 * Every batch listed or restored needs the board's manage decision (`canManageBoard`, a `Full` token), as a delete does.
 */
final readonly class TaskApiTrashOperations
{
    /** The most batches one page lists. */
    public const PAGE_SIZE = 50;

    public function __construct(
        private TaskApiGuard $guard,
        private TaskApiAudit $audit,
        private TaskBoardTrash $trash,
    ) {
    }

    /**
     * `GET /v2/trash?space_id=…&page=…`: the space's batches the person may restore, newest first.
     *
     * @throws TaskApiRefusal
     *
     * @return list<TaskBoardTrashEntry>
     */
    public function list(TaskApiPrincipal $principal, string $spaceId, int $page = 0): array
    {
        $space   = $this->guard->space($principal, $spaceId, TaskApiCapability::ManageBoards);
        $entries = $this->trash->entries([$space->tenantKey ?? ''], max(0, $page) * self::PAGE_SIZE, self::PAGE_SIZE);

        return array_values(array_filter($entries, function (TaskBoardTrashEntry $entry) use ($principal): bool {
            try {
                $this->guard->boardOf($principal, $entry->getBoard(), TaskApiCapability::ManageBoards);
            } catch (TaskApiRefusal) {
                return false;
            }

            return true;
        }));
    }

    /**
     * `POST /v2/trash/{batch_id}/restore`.
     *
     * @throws TaskApiRefusal
     */
    public function restore(TaskApiPrincipal $principal, string $batchId): TaskBoardTrashEntry
    {
        $this->audit->requireListener();
        $entry = $this->trash->find($batchId) ?? throw TaskApiRefusal::notFound();
        $board = $this->guard->boardOf($principal, $entry->getBoard(), TaskApiCapability::ManageBoards);
        try {
            $restored = $this->trash->restore($batchId, $principal->user, self::channel($principal));
        } catch (TaskBoardTrashException $refused) {
            throw self::refused($refused);
        } catch (AccessDeniedException) {
            throw TaskApiRefusal::permissionRefused();
        }
        $this->audit->written($principal, 'trash.restore', $board, $restored->getRootTaskId(), ['batch' => $batchId]);

        return $restored;
    }

    /**
     * The answer fields of a batch: `id` (the batch id), `kind`, `list_id`, `task_id`, `name`, `task_count`, `trashed_by`,
     * `date_trashed` and `purge_on` (Unix milliseconds as strings, as every date of the API), `channel`.
     *
     * @return array<string, mixed>
     */
    public function row(TaskBoardTrashEntry $entry): array
    {
        return [
            'id'           => $entry->getId(),
            'kind'         => $entry->getKind(),
            'list_id'      => $entry->getBoardId(),
            'task_id'      => $entry->getRootTaskId(),
            'name'         => $entry->getTitle(),
            'task_count'   => $entry->getTaskCount(),
            'trashed_by'   => $entry->getTrashedById(),
            'date_trashed' => $entry->getTrashedAt()->format('Uv'),
            'purge_on'     => $this->purgeOn($entry),
            'channel'      => $entry->getChannel(),
        ];
    }

    /** The batch's expiry (Unix milliseconds as a string), after its tenant's retention days. */
    public function purgeOn(TaskBoardTrashEntry $entry): string
    {
        return $entry->purgeOn($this->trash->retentionDays($entry->getTenantKey()))->format('Uv');
    }

    /** `api` for the HTTP API, `mcp` for a host's in-process caller that says so. */
    public static function channel(TaskApiPrincipal $principal): string
    {
        return in_array($principal->channel, [TaskBoardTrashEntry::CHANNEL_API, TaskBoardTrashEntry::CHANNEL_MCP], true) ? $principal->channel : TaskBoardTrashEntry::CHANNEL_API;
    }

    /**
     * The answer to a refused trash or restore: 404 `ACCESS_001` for an unknown batch, 409 `TRASH_001` (in the trash
     * already), `TRASH_002` (nothing to move), `TRASH_003` (restore the board first), `TRASH_004` (a host refused the
     * restore; `err` is its reason).
     */
    public static function refused(TaskBoardTrashException $refused): TaskApiRefusal
    {
        return match ($refused->reason) {
            TaskBoardTrashException::NOT_FOUND       => TaskApiRefusal::notFound(),
            TaskBoardTrashException::ALREADY_TRASHED => new TaskApiRefusal(409, 'TRASH_001', 'Already in the trash'),
            TaskBoardTrashException::NOTHING         => new TaskApiRefusal(409, 'TRASH_002', 'The list has no task to move to the trash'),
            TaskBoardTrashException::BOARD_TRASHED   => new TaskApiRefusal(409, 'TRASH_003', 'The list is in the trash: restore it first'),
            default                                  => new TaskApiRefusal(409, 'TRASH_004', $refused->refusal !== '' ? $refused->refusal : 'The restore was refused'),
        };
    }
}
