<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Since 2.2.0 (spec 213): one successful write through the API, after it was saved ({@see TaskBoardEvents::API_WRITE}), for
 * the host's audit (FR-005). It holds ids and field names, never free text or a secret. Since 3.25.0 (Beacon spec 235)
 * a task update also gives `changes`: `{field: {from, to}}` of the task fields that changed ({@see TaskChangeMap}: a
 * description only as `{changed: true, from_len, to_len}`, never its text).
 */
final class TaskApiWriteEvent extends Event
{
    /**
     * Since 2.4.0 (spec 219): the principal's channel, {@see TaskApiPrincipal::CHANNEL_API} or
     * {@see TaskApiPrincipal::CHANNEL_MCP}, so the audit tells MCP calls apart.
     */
    public readonly string $channel;

    /**
     * @param string $operation e.g. `task.update`, `board.delete`
     * @param array<string, string> $targetIds other ids touched
     * @param list<string> $changedFields field names only
     * @param array<string, array<string, mixed>> $changes since 3.25.0: `task.update` and `task.bulk_update`, the task
     *                                                     fields before and after ({@see TaskChangeMap}); empty otherwise
     */
    public function __construct(
        public readonly TaskApiPrincipal $principal,
        public readonly string $operation,
        public readonly ?string $tenantKey,
        public readonly ?string $boardId,
        public readonly ?string $taskId,
        public readonly array $targetIds = [],
        public readonly array $changedFields = [],
        public readonly array $changes = [],
    ) {
        // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
        $this->channel = $principal->channel;
    }
}
