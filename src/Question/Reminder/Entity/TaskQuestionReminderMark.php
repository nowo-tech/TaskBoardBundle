<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Question\Reminder\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\Reminder\TaskQuestionReminder;

/**
 * Since 3.17.0 (Beacon spec 242 T004, `task_questions.reminders.enabled`): the idempotency marker of
 * {@see TaskQuestionReminder} — one row per question, kind (`due_soon` / `overdue`) and due date, so each reminder is
 * announced once even when two runs overlap (the unique constraint decides). A new due date reminds again. Mapped only with
 * the option; the row goes with its question (cascade).
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'uniq_task_board_task_question_reminders', columns: ['question_id', 'kind', 'due_on'])]
class TaskQuestionReminderMark
{
    public const TABLE = 'task_board_task_question_reminders';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'string', length: 36)]
        private string $id,
        #[ORM\ManyToOne(targetEntity: TaskQuestion::class)]
        #[ORM\JoinColumn(name: 'question_id', nullable: false, onDelete: 'CASCADE')]
        private TaskQuestion $question,
        #[ORM\Column(type: 'string', length: 10)]
        private string $kind,
        #[ORM\Column(name: 'due_on', type: 'date_immutable')]
        private DateTimeImmutable $dueOn,
        #[ORM\Column(name: 'sent_at', type: 'datetime_immutable')]
        private DateTimeImmutable $sentAt
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getQuestion(): TaskQuestion
    {
        return $this->question;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getDueOn(): DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function getSentAt(): DateTimeImmutable
    {
        return $this->sentAt;
    }
}
