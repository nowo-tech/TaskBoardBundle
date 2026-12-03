<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Question\Reminder\TaskQuestionReminder;
use Nowo\TaskBoardBundle\Question\TaskQuestionSnapshot;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Since 3.17.0 (Beacon spec 242 T004, `task_questions.reminders.enabled`): {@see TaskBoardEvents::QUESTION_DUE}, dispatched
 * by {@see TaskQuestionReminder} (the `nowo:task-board:questions:remind` command) once per open question, kind and due
 * date: `due_soon` before the due date, `overdue` after it. The host tells the recipients (and the asker) its own way;
 * the bundle only decides when. Values only.
 */
final class TaskQuestionDueEvent extends Event
{
    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    public function __construct(
        /** `due_soon` or `overdue`. */
        public readonly string $kind,
        /** The open question, with its recipients. */
        public readonly TaskQuestionSnapshot $question,
        /** The day of the run the reminder belongs to. */
        public readonly DateTimeImmutable $today,
    ) {
    }
}
