<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ValueObject;

use Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface;
use Nowo\TaskBoardBundle\Transition\TransitionInput;

/**
 * Since 2.16.0 (spec 234, FR-014): a task about to enter a column, as {@see ColumnTransitionPolicyInterface}
 * sees it. Copied before anything changes; it holds no entity.
 *
 * `$task` is null when the task is being created in `$to` (FR-017). `$tags` are the task's tags as they will be (the new
 * task's, or the item's of a bulk update that also sets them). `$actor` is the host's user object that asks (the
 * `user_class` instance the bundle already passes to every write), `$actorId` its `getId()` as a string.
 *
 * Since 3.26.0 (Beacon minor B) a write asks the policy twice: before anything changes (`$locked` false,
 * `$toTaskCount` null) and again inside its transaction, once the column's row is locked and its tasks read again as
 * committed (`$locked` true). Then `$toTaskCount` is the number of tasks in `$to` (not archived; the moving task not
 * counted), so a work-in-progress limit decides on the committed column, not on what the request loaded. `$input` is
 * what the caller sent for the fields the transition requires.
 */
final readonly class ColumnTransition
{
    public function __construct(
        public TaskBoardSnapshot $board,
        public ?TaskSnapshot $task,
        public ?BoardColumnSnapshot $from,
        public BoardColumnSnapshot $to,
        public object $actor,
        public ?string $actorId,
        public ColumnTransitionVia $via,
        /** @var list<string> */
        public array $tags = [],
        // Since 3.26.0: the tasks in `$to` as committed under its lock; null before the lock.
        public ?int $toTaskCount = null,
        // Since 3.26.0: true when asked inside the write's transaction, after the re-read.
        public bool $locked = false,
        // Since 3.26.0: the reason and custom field values sent with the write.
        public TransitionInput $input = new TransitionInput(),
    ) {
    }

    public function isCreation(): bool
    {
        return !$this->task instanceof TaskSnapshot;
    }

    public function channel(): string
    {
        return $this->via->channel;
    }
}
