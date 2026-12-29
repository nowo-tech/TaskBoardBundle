<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Security;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): Doctrine `postFlush` on every entity manager — a write (a membership, a board, a
 * task) may change an access verdict, so the request's {@see TaskBoardAccessVerdicts} start again.
 */
final readonly class TaskBoardAccessVerdictsFlushListener
{
    public function __construct(private TaskBoardAccessVerdicts $verdicts)
    {
    }

    public function postFlush(): void
    {
        $this->verdicts->forget();
    }
}
