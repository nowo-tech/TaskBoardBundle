<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\Model;

/**
 * Since 3.20.0 (client API v1 `webUrl`): what a web link is asked for. Scalars only (REQ-ARCH-001): the reader's public
 * id, the board, its tenant and the task when the link points at one.
 *
 * - `board`: the board itself (`taskId` null).
 * - `task`: one task of the board (`taskId`); a comment's link is its task's plus `#` and {@see self::commentAnchor()}.
 *
 * The bundle asks only for items the reader may open.
 */
final readonly class TaskBoardWebUrlTarget
{
    /** A link to a board. */
    public const BOARD = 'board';

    /** A link to a task. */
    public const TASK = 'task';

    /**
     * @param string $type BOARD or TASK
     * @param string $viewerPublicId The reader (the Task API's public id of the person)
     * @param string $boardId The board
     * @param string|null $tenantKey The board's tenant; null outside any tenant
     * @param string|null $taskId The task (TASK only)
     * @param string|null $contextKey The client API context of the request; null without one
     */
    public function __construct(
        public string $type,
        public string $viewerPublicId,
        public string $boardId,
        public ?string $tenantKey = null,
        public ?string $taskId = null,
        public ?string $contextKey = null,
    ) {
    }

    /** The fragment (without `#`) of a comment on the task page: the id of the comment's element there. */
    public static function commentAnchor(string $commentId): string
    {
        return 'nowo-task-comment-' . $commentId;
    }
}
