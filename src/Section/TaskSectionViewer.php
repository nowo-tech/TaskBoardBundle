<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

/**
 * Since 3.8.0: who looks at which task, as the host section providers and tab visibility checks receive it. Ids and the
 * board's tenant key only (REQ-ARCH-001 rules 1 and 3): no entity, user object or framework type.
 *
 * The bundle builds it only after the viewer passed the task's view check and, with tenancy, only for a task of the
 * request's tenant.
 */
final readonly class TaskSectionViewer
{
    /**
     * @param string|null $userId The viewer's id (`getId()` as a string), null for a user object without one
     */
    public function __construct(
        public ?string $userId,
        public string $taskId,
        public string $boardId,
        public ?string $tenantKey = null,
    ) {
    }
}
