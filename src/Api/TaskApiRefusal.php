<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Transition\HumansOnlyColumnTransitionPolicy;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use Nowo\TransactionDoctrine\Symfony\Conflict\ConflictResponsePolicy;
use RuntimeException;

use function array_map;

/**
 * Since 2.2.0 (spec 213): a request refused, with what the client sees: `{"err": message, "ECODE": ecode}`. The message
 * goes to the client as it is, so it names no id or person.
 */
final class TaskApiRefusal extends RuntimeException
{
    /** Since 2.16.0 (spec 234, FR-015): a task may not enter a column flagged *humans only* this way. */
    public const STATUS_HUMANS_ONLY = 'STATUS_HUMANS_ONLY';

    /** Since 2.16.0: the host's column transition policy refused a column that is not flagged *humans only*. */
    public const STATUS_REFUSED = 'STATUS_REFUSED';

    /** Since 2.16.0 (spec 234, FR-018): the task changed since the revision the client sent. */
    public const TASK_STALE = 'TASK_409';

    /**
     * Since 2.21.1 (audit SF3-L1): 409, a status (column) delete or retype found one of its tasks changed by a concurrent
     * write; nothing was written: read the list again and retry.
     */
    public const STATUS_STALE = 'STATUS_409';

    /** Since 2.20.0 (Beacon spec 234, T004): 400, the new parent is on another board. */
    public const PARENT_OTHER_BOARD = 'PARENT_001';

    /** Since 2.20.0: 400, the new parent is the task itself. */
    public const PARENT_SELF = 'PARENT_002';

    /** Since 2.20.0: 409, the new parent is one of the task's subtasks (at any depth): it would close a cycle. */
    public const PARENT_DESCENDANT = 'PARENT_003';

    /** Since 2.20.0: 409, a concurrent change of the task tree held the rows; nothing was written, send it again. */
    public const PARENT_CONFLICT = 'PARENT_004';

    /** Since 2.20.0: 409, the write would put a task deeper than `max_subtask_depth` (a moved subtree counts whole). */
    public const PARENT_TOO_DEEP = 'PARENT_005';

    /**
     * Since 2.22.0 (owner decision, transaction-doctrine 1.3): 409 (or the shared policy's 503) + `Retry-After`, a write met
     * a database lock conflict (deadlock, lock wait timeout) and nothing was saved: send the same request again after
     * `Retry-After` seconds.
     */
    public const CONFLICT = 'CONFLICT_001';

    /**
     * Since 2.22.0: the same status without `Retry-After`, a write unit that already committed part of its work met the
     * conflict: read the task again before trying, a blind retry could repeat what was saved.
     */
    public const CONFLICT_PARTIAL = 'CONFLICT_002';

    /** Since 2.22.0: the message of {@see self::CONFLICT}. */
    public const CONFLICT_MESSAGE = 'Someone else was saving at the same moment: try again';

    /** Since 2.22.0: the message of {@see self::CONFLICT_PARTIAL}. */
    public const CONFLICT_PARTIAL_MESSAGE = 'Part of your change may have been saved: read it again before trying';

    /**
     * @param array<string, mixed> $extra since 2.16.0: more top-level keys of the answer (`current_revision`, `failures`);
     *                                    never `err` or `ECODE`
     * @param array<string, string> $headers since 2.22.0: response headers of the answer (`Retry-After`)
     */
    public function __construct(public readonly int $status, public readonly string $ecode, string $message, public readonly array $extra = [], public readonly array $headers = [])
    {
        parent::__construct($message);
    }

    /**
     * Since 2.22.0 (owner decision, transaction-doctrine 1.3 `ConflictResponsePolicy`): the answer to a database lock
     * conflict — the policy's status (409 by default, 503 when the host keeps it) with its `Retry-After` (`CONFLICT_001`),
     * or, after a partial commit, the same status without `Retry-After` (`CONFLICT_002`).
     */
    public static function lockConflict(ConflictResponsePolicy $policy, bool $committed, ?int $retryAfterHint = null): self
    {
        return $committed
            ? new self($policy->status, self::CONFLICT_PARTIAL, self::CONFLICT_PARTIAL_MESSAGE)
            : new self($policy->status, self::CONFLICT, self::CONFLICT_MESSAGE, [], $policy->headers($retryAfterHint));
    }

    /** Since 3.26.0: the message of a 422 `STATUS_FIELDS_REQUIRED` when the policy gave none. */
    public const FIELDS_REQUIRED_MESSAGE = 'Fill in the fields this status requires';

    /** Since 3.26.0: the message of a 409 `WIP_LIMIT` when the policy gave none. */
    public const WIP_LIMIT_MESSAGE = 'This status holds as many tasks as it may';

    /**
     * Since 2.16.0 (spec 234): 403 with the policy's code (`STATUS_HUMANS_ONLY`, …; `STATUS_REFUSED` by default) and its
     * message (the bundle's own text when it gave none). Since 3.26.0 (Beacon minor B) `WIP_LIMIT` is 409 (with `limit`
     * when the policy gave it) and `STATUS_FIELDS_REQUIRED` 422 with `fields` (each `kind`, `id`, `name`, `type`).
     */
    public static function transitionRefused(ColumnTransitionRefusedException $refused): self
    {
        $decision = $refused->decision;
        // Since 3.26.0 (Beacon minor B): empty required fields are 422 with them, a full status 409 (it was 403).
        if ($decision->requiresFields()) {
            return new self(422, ColumnTransitionDecision::CODE_FIELDS_REQUIRED, $decision->message !== '' ? $decision->message : self::FIELDS_REQUIRED_MESSAGE, ['fields' => array_map(static fn (TransitionField $field): array => $field->toArray(), $decision->fields)]);
        }
        if ($decision->isWipLimit()) {
            return new self(409, ColumnTransitionDecision::CODE_WIP_LIMIT, $decision->message !== '' ? $decision->message : self::WIP_LIMIT_MESSAGE, $decision->limit !== null ? ['limit' => $decision->limit] : []);
        }

        return new self(403, $decision->code, $decision->message !== '' ? $decision->message : 'This status may not be set this way');
    }

    /**
     * Since 2.16.0 (audit PC-M1): 403 `STATUS_HUMANS_ONLY`, byte for byte the answer of a status the bundled *humans only*
     * policy refuses, for a column change an `api` / `mcp` caller may not make (it would lift the gate).
     */
    public static function humansOnly(): self
    {
        return new self(403, self::STATUS_HUMANS_ONLY, HumansOnlyColumnTransitionPolicy::MESSAGE);
    }

    /** Since 2.16.0 (spec 234, FR-018): 409 `TASK_409` with the task's current revision. */
    public static function stale(int $currentRevision): self
    {
        return new self(409, self::TASK_STALE, 'The task changed: read it again', ['current_revision' => $currentRevision]);
    }

    /** Since 2.21.1 (audit SF3-L1): 409 `STATUS_409`, a status write whose tasks changed meanwhile. */
    public static function statusStale(): self
    {
        return new self(409, self::STATUS_STALE, 'The status\'s tasks changed: read the list again');
    }

    /**
     * Since 2.20.0 (Beacon spec 234, T004): the answer to a refused task tree write (a parent change, a subtask). A task or parent that vanished meanwhile
     * is `ACCESS_001`, as any id out of reach.
     */
    public static function treeRefused(TaskTreeRefusedException $refused): self
    {
        return match ($refused->reason) {
            TaskTreeRefusedException::OTHER_BOARD => new self(400, self::PARENT_OTHER_BOARD, 'The parent is on another board'),
            TaskTreeRefusedException::SELF        => new self(400, self::PARENT_SELF, 'A task cannot be its own parent'),
            TaskTreeRefusedException::DESCENDANT  => new self(409, self::PARENT_DESCENDANT, 'The parent is one of the task\'s subtasks'),
            TaskTreeRefusedException::CONFLICT    => new self(409, self::PARENT_CONFLICT, 'The task tree changed meanwhile: try again'),
            TaskTreeRefusedException::TOO_DEEP    => new self(409, self::PARENT_TOO_DEEP, 'The task tree would be deeper than allowed'),
            default                               => self::notFound(),
        };
    }

    /**
     * Since 2.21.0 (Beacon spec 239, audit SF-2): the answer to a refused write on an existing task (a status change, a
     * field update): a `conflict` (the task changed meanwhile, found once its rows were locked) is 409 `TASK_409` with the
     * task's current revision, as a stale base revision is; anything else as {@see self::treeRefused()} (a subtask past
     * `max_subtask_depth`).
     */
    public static function taskWriteRefused(TaskTreeRefusedException $refused, Task $task): self
    {
        return $refused->reason === TaskTreeRefusedException::CONFLICT ? self::stale($task->getRevision()) : self::treeRefused($refused);
    }

    /**
     * Since 2.16.0: the JSON body of the answer.
     *
     * @return array<string, mixed>
     */
    public function body(): array
    {
        return ['err' => $this->getMessage(), 'ECODE' => $this->ecode] + $this->extra;
    }

    public static function notFound(): self
    {
        return new self(404, 'ACCESS_001', 'Not found');
    }

    public static function levelRefused(): self
    {
        return new self(403, 'TOKEN_001', 'This token may not do this');
    }

    public static function permissionRefused(): self
    {
        return new self(403, 'ACCESS_002', 'You may not do this');
    }

    public static function planRefused(): self
    {
        return new self(403, 'PLAN_001', 'The tasks module is not in this plan');
    }
}
