<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\View;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Repository\BoardIndexSummaries;

/**
 * Since 3.20.0 (Beacon 2026-12-15, "Your boards" list): the muted meta line of one board of the index — its open and total
 * tasks (archived ones and the trash left out), when something last changed on it, and the people on its tasks (the
 * first few, with the count of all of them). A value, built for one page by {@see BoardIndexSummaries}.
 */
final readonly class BoardIndexSummary
{
    /**
     * @param list<object> $members the first people on the board's tasks (host users, or references the directory does not know)
     * @param string $defaultView the view the board's link opens for the viewer (`board`, `list`, `gantt` or `calendar`)
     */
    public function __construct(
        public int $openTasks = 0,
        public int $totalTasks = 0,
        public ?DateTimeImmutable $lastActivityAt = null,
        public array $members = [],
        public int $memberCount = 0,
        public string $defaultView = 'board',
    ) {
    }

    /** A copy with the view the board opens in. */
    public function withDefaultView(string $view): self
    {
        return new self($this->openTasks, $this->totalTasks, $this->lastActivityAt, $this->members, $this->memberCount, $view);
    }
}
