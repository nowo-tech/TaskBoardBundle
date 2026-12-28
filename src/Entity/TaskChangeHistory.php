<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\CorrelationContract\CorrelationId;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteProvenance;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\ValueObject\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'task_board_task_change_history')]
#[ORM\Index(name: 'task_board_change_history_task_idx', columns: ['task_id'])]
// Since 3.7.0 (Beacon spec 235, FR-004): the rows of one request, message or command.
#[ORM\Index(name: 'task_board_change_history_correlation_idx', columns: ['correlation_id'])]
class TaskChangeHistory
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'user_name', type: 'string', length: 180, nullable: true)]
    private ?string $userName;

    /** Since 2.18.0 (Beacon spec 234): where the write came from, as the host's provenance provider told it; null: unknown. */
    // Audit PS-I2: a plain string, read through WriteChannel::tryFrom(); a value outside the list reads as null.
    #[ORM\Column(type: 'string', length: 8, nullable: true)]
    private ?string $channel;

    /** Since 2.18.0 (Beacon spec 234): the host's plain-text label of the actor (e.g. an API token's name); null: none. */
    #[ORM\Column(name: 'actor_label', type: 'string', length: 120, nullable: true)]
    private ?string $actorLabel;

    /**
     * Since 3.7.0 (Beacon spec 235, FR-004): the correlation id of the request, message or command that made the change,
     * as the host's `Nowo\CorrelationContract\CorrelationIdProviderInterface` told it (1 to 64 characters of
     * `[A-Za-z0-9._:-]`); null: the host has no correlation support, or the change was made outside any unit of work.
     */
    #[ORM\Column(name: 'correlation_id', type: 'string', length: 64, nullable: true)]
    private ?string $correlationId;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Task::class, inversedBy: 'changeHistory')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Task $task,
        #[ORM\ManyToOne(targetEntity: User::class)]
        // Since 1.28.0 (audit GWf-L1): the record outlives its author's account, with the name in `userName`.
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?object $user,
        #[ORM\Column(name: 'change_type', type: 'string', length: 32, enumType: TaskChangeType::class)]
        private TaskChangeType $changeType,
        #[ORM\Column(name: 'old_value', type: 'text', nullable: true)]
        private ?string $oldValue = null,
        #[ORM\Column(name: 'new_value', type: 'text', nullable: true)]
        private ?string $newValue = null,
        #[ORM\Column(type: 'string', length: 255, nullable: true)]
        private ?string $context = null,
        // Since 2.3.0 (spec 216, FR-013): why the change happened, set by the host around a write (e.g. "rule:42"); null:
        // a person's own change. See TaskChangeContext.
        #[ORM\Column(type: 'string', length: 191, nullable: true)]
        private ?string $cause = null,
        // Since 2.18.0 (Beacon spec 234): the write's provenance (null: the columns stay NULL).
        ?WriteProvenance $provenance = null,
        // Since 2.23.0 (Beacon spec 242): the actor's name when there is no user object (an external answer).
        ?string $actorName = null,
        // Since 3.7.0 (Beacon spec 235, FR-004): the correlation id of the unit of work (null: the column stays NULL).
        ?CorrelationId $correlationId = null,
    ) {
        $this->id            = Uuid::generate()->toString();
        $this->createdAt     = new DateTimeImmutable();
        $this->userName      = $user === null ? Text::cutNullable($actorName, Task::USER_NAME_MAX) : Text::cut(UserLabel::display($user), Task::USER_NAME_MAX);
        $this->channel       = $provenance?->channel->value;
        $this->actorLabel    = WriteProvenance::normalizeLabel($provenance?->actorLabel);
        $this->correlationId = $correlationId?->value;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getTask(): Task
    {
        return $this->task;
    }

    /** Since 1.28.0: null once the account is gone; {@see self::getUserName()} keeps the name unless it was forgotten. */
    public function getUser(): ?object
    {
        return $this->user;
    }

    public function getUserName(): ?string
    {
        return $this->userName;
    }

    /** Since 1.28.0: for rows written before the snapshot existed. */
    public function backfillUserName(): self
    {
        if ($this->userName === null && $this->user !== null) {
            // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
            $this->userName = Text::cut(UserLabel::display($this->user), Task::USER_NAME_MAX);
        }

        return $this;
    }

    /**
     * Since 1.28.0: the row stops pointing at the user; with `$forgetName` the name goes too (since 2.18.0 the actor label
     * as well). The fact of the change stays.
     */
    public function detachUser(bool $forgetName = false): self
    {
        $this->backfillUserName();
        // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
        $this->user = null;
        if ($forgetName) {
            // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
            $this->userName = null;
            // Since 2.18.0: the actor label may name the person too.
            // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
            $this->actorLabel = null;
        }

        return $this;
    }

    public function getChangeType(): TaskChangeType
    {
        return $this->changeType;
    }

    public function getOldValue(): ?string
    {
        return $this->oldValue;
    }

    public function getNewValue(): ?string
    {
        return $this->newValue;
    }

    public function getContext(): ?string
    {
        return $this->context;
    }

    /** Since 2.3.0 (spec 216): why the change happened (null: a person's own change). */
    public function getCause(): ?string
    {
        return $this->cause;
    }

    /** Since 2.18.0 (Beacon spec 234): where the write came from; null when the host did not say. */
    public function getChannel(): ?WriteChannel
    {
        return $this->channel === null ? null : WriteChannel::tryFrom($this->channel);
    }

    /** Since 2.18.0 (Beacon spec 234): the host's plain-text label of the actor (at most 120 characters). */
    public function getActorLabel(): ?string
    {
        return $this->actorLabel;
    }

    /**
     * Since 3.7.0 (Beacon spec 235, FR-004): the correlation id of the request, message or command that made the change;
     * null when the host told none. Not personal data: it stays when the author's account is erased.
     */
    public function getCorrelationId(): ?string
    {
        return $this->correlationId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
