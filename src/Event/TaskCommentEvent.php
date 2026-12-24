<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\ValueObject\TaskCommentSnapshot;

use function mb_strlen;

/**
 * Since 1.16: a comment was created or edited — {@see TaskBoardEvents::TASK_COMMENT}, after flush.
 */
final class TaskCommentEvent extends AbstractTaskEvent
{
    public const CREATED = 'created';
    public const EDITED  = 'edited';

    public function __construct(
        object $actor,
        private readonly TaskComment $comment,
        private readonly string $action,
        // Since 3.25.0 (Beacon spec 235): the body's length before an edit (characters; never the text itself).
        private readonly ?int $previousBodyLength = null,
    ) {
        parent::__construct($comment->getTask(), $actor);
        $this->bodyLength = mb_strlen($comment->getBody());
    }

    private readonly int $bodyLength;

    /**
     * Since 3.25.0 (Beacon spec 235): an edit gives `{body: {changed: true, from_len, to_len}}` — never the text; a new
     * comment changes no field (empty).
     */
    public function getChanges(): array
    {
        if ($this->action !== self::EDITED) {
            return [];
        }

        return ['body' => ['changed' => true, 'from_len' => $this->previousBodyLength ?? 0, 'to_len' => $this->bodyLength]];
    }

    /** Since 2.10.0 (DDD audit G2). */
    public function getCommentId(): string
    {
        return $this->comment->getId();
    }

    /** {@see self::CREATED} or {@see self::EDITED}. */
    public function getAction(): string
    {
        return $this->action;
    }

    /** Since 2.15.0: the comment as a framework-free snapshot, copied on each call. */
    public function getCommentSnapshot(): TaskCommentSnapshot
    {
        return Snapshots::comment($this->comment);
    }
}
