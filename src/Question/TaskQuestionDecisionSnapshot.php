<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Question;

/**
 * Since 3.17.0 (Beacon spec 242 T003): an answered question as {@see TaskQuestionQuery::answeredOnBoards()} returns it —
 * the question's {@see TaskQuestionSnapshot} with its task's readable number and its board's name, so a host's
 * *Decisions* page and export never read an entity. Values only, copied when made.
 */
final readonly class TaskQuestionDecisionSnapshot
{
    public function __construct(
        public TaskQuestionSnapshot $question,
        /** `PREFIX-123` with the board's numbering prefix, `#123` without one; null when the task has no number. */
        public ?string $taskNumberLabel,
        public string $boardName,
    ) {
    }
}
