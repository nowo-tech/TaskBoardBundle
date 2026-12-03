<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Question;

use DateTimeImmutable;

/**
 * Since 3.17.0 (Beacon spec 242 T003, FR-008): the filters of {@see TaskQuestionQuery::answeredOnBoards()} — a host's
 * *Decisions* page and its export. Every filter is optional (null or `''`: not applied). Values only.
 */
final readonly class TaskQuestionDecisionFilter
{
    public function __construct(
        /** The answer in force was given at or after this time (inclusive). */
        public ?DateTimeImmutable $answeredFrom = null,
        /** The answer in force was given at or before this time (inclusive). */
        public ?DateTimeImmutable $answeredTo = null,
        /**
         * The task: `#123` or `PREFIX-123` names its number (and the board's numbering prefix); any other text is looked for
         * in the task's title (contains, case-insensitive, `%` and `_` literal).
         */
        public ?string $taskText = null,
        /** The name of whoever gave the answer in force contains this text (case-insensitive, `%` and `_` literal). */
        public ?string $answererText = null,
    ) {
    }
}
