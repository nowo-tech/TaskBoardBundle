<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Realtime;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Since 3.10.0 (Beacon spec 267 FR-010, contract C-3): one committed change, ids only — `{type, taskId, boardId, at}`.
 */
final readonly class TaskBoardChange
{
    /** The task's fields, column, members, links, dependencies, time or archive state changed (or it was created). */
    public const TYPE_TASK_CHANGED = 'task.changed';

    /** The task was deleted (erased). */
    public const TYPE_TASK_DELETED = 'task.deleted';

    /** A comment was added to the task. */
    public const TYPE_COMMENT_ADDED = 'comment.added';

    /** A question of the task was asked, answered or withdrawn. */
    public const TYPE_QUESTION_CHANGED = 'question.changed';

    public const TYPES = [self::TYPE_TASK_CHANGED, self::TYPE_TASK_DELETED, self::TYPE_COMMENT_ADDED, self::TYPE_QUESTION_CHANGED];

    public function __construct(
        public string $type,
        public string $taskId,
        public string $boardId,
        public DateTimeImmutable $at,
    ) {
    }

    /**
     * The payload of contract C-3; `at` in UTC (`2026-12-01T10:00:00Z`).
     *
     * @return array{type: string, taskId: string, boardId: string, at: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'taskId' => $this->taskId, 'boardId' => $this->boardId, 'at' => $this->at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')];
    }
}
