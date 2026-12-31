<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Nowo\CorrelationContract\CorrelationIdProviderInterface;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Provenance\WriteProvenanceProviderInterface;
use Nowo\TaskBoardBundle\Support\TaskReferenceContext;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\People\SyncUser;

use function in_array;
use function is_array;
use function is_bool;

use const JSON_THROW_ON_ERROR;

/**
 * Records auditable changes on tasks.
 */
final readonly class TaskChangeRecorder
{
    /**
     * @param TaskChangeContext|null $cause since 2.3.0 (spec 216): the cause written on every row recorded while it is set
     * @param WriteProvenanceProviderInterface|null $provenance since 2.18.0 (Beacon spec 234): the host's provenance of the
     *                                                          write, stored on every row and on the task as its last write
     * @param CorrelationIdProviderInterface|null $correlation since 3.7.0 (Beacon spec 235, FR-004): the host's correlation
     *                                                         id provider (autowired when the host registers one); the id
     *                                                         of the current unit of work is stored on every row
     */
    public function __construct(
        private ?TaskChangeContext $cause = null,
        private ?WriteProvenanceProviderInterface $provenance = null,
        private ?CorrelationIdProviderInterface $correlation = null,
    ) {
    }

    /** Since 2.10.0: why the writes running now happen ({@see TaskChangeContext::current()}); null outside a cause. */
    public function currentCause(): ?string
    {
        return $this->cause?->current();
    }

    /**
     * Since 1.29.0 (audit HId-L4): a member added or removed. The role and the member's id share `context`
     * ("assignee user:7"), so an erasure finds the member's own rows and not those of someone with the same label.
     */
    public function recordMember(Task $task, object $actor, TaskChangeType $changeType, object $member, string $role, ?string $label = null): void
    {
        $label ??= UserLabel::display($member);
        $id = SyncUser::id($member);
        $this->record($task, $actor, $changeType, $changeType === TaskChangeType::MemberRemoved ? $label : null, $changeType === TaskChangeType::MemberAdded ? $label : null, $id === null ? $role : $role . ' user:' . $id);
    }

    /**
     * Since 3.34.1: a dependency added or removed, as `$task` reads it. The relation and the other task's id share `context`
     * ({@see TaskReferenceContext}), so the activity asks who may read that task before it names it.
     */
    public function recordDependency(Task $task, object $actor, TaskChangeType $changeType, Task $other, string $relation): void
    {
        $added = $changeType === TaskChangeType::DependencyAdded;
        $this->record($task, $actor, $changeType, $added ? null : $other->getTitle(), $added ? $other->getTitle() : null, TaskReferenceContext::dependency($relation, $other));
    }

    public function record(
        Task $task,
        object $user,
        TaskChangeType $changeType,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $context = null,
    ): void {
        // Since 2.20.0 (audit PX-L2): a parent change is told by its caller, which compares ids; two parents may share a title.
        // Since 3.9.0 (audit ZFT-L3): a void / unvoid is always recorded (its values are the minutes and the reason).
        if ($oldValue === $newValue && !in_array($changeType, [TaskChangeType::Created, TaskChangeType::Parent, TaskChangeType::TimeVoided, TaskChangeType::TimeUnvoided], true)) {
            return;
        }

        $this->add($task, $user, $changeType, $oldValue, $newValue, $context);
    }

    /**
     * Since 3.35.0: a value of a custom field dropped by a move to a board of another tenant. The row names the field
     * (`$context`, as every `custom_field` row), never the value: it belongs to the tenant the task left.
     */
    public function recordDroppedField(Task $task, object $user, string $context): void
    {
        $this->add($task, $user, TaskChangeType::CustomField, null, null, $context);
    }

    private function add(Task $task, object $user, TaskChangeType $changeType, ?string $oldValue, ?string $newValue, ?string $context): void
    {
        $provenance = $this->provenance?->current();
        $task->addChangeHistory(new TaskChangeHistory(
            task: $task,
            user: $user,
            changeType: $changeType,
            oldValue: $oldValue,
            newValue: $newValue,
            context: $context,
            cause: $this->cause?->current(),
            provenance: $provenance,
            correlationId: $this->correlation?->current(),
        ));
        // Since 2.18.0 (Beacon spec 234): the task keeps who made its last recorded write and where it came from.
        $task->recordWrite($user, $provenance);
    }

    /**
     * Since 2.23.0 (Beacon spec 242): a change whose actor may have no user object — an external answer through the host's
     * signed link (`$user` null, `$actorName` the name the host gave). With a user it is {@see self::record()}. The task's
     * last-write provenance moves only with a user.
     */
    public function recordAs(
        Task $task,
        ?object $user,
        ?string $actorName,
        TaskChangeType $changeType,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $context = null,
    ): void {
        if ($user !== null) {
            $this->record($task, $user, $changeType, $oldValue, $newValue, $context);

            return;
        }
        $task->addChangeHistory(new TaskChangeHistory(
            task: $task,
            user: null,
            changeType: $changeType,
            oldValue: $oldValue,
            newValue: $newValue,
            context: $context,
            cause: $this->cause?->current(),
            provenance: $this->provenance?->current(),
            actorName: $actorName,
            correlationId: $this->correlation?->current(),
        ));
    }

    public function recordIfChanged(
        Task $task,
        object $user,
        TaskChangeType $changeType,
        mixed $old,
        mixed $new,
        ?string $context = null,
    ): void {
        $this->record(
            $task,
            $user,
            $changeType,
            $this->formatValue($old),
            $this->formatValue($new),
            $context,
        );
    }

    /** Since 2.3.0: `$context` says why (spec 215: "recurring"). */
    public function recordCreated(Task $task, object $user, ?string $context = null): void
    {
        $this->record($task, $user, TaskChangeType::Created, null, $task->getTitle(), $context);
    }

    private function formatValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeImmutable) {
            return $value->format('Y-m-d');
        }

        if ($value instanceof TaskPriority) {
            return $value->value;
        }

        if ($value instanceof BoardColumn) {
            return $value->getName();
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            $tags = $value;
            sort($tags);

            return json_encode($tags, JSON_THROW_ON_ERROR);
        }

        return (string) $value;
    }
}
