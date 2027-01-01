<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Dto;

use DateTimeImmutable;
use DateTimeInterface;

use function in_array;
use function is_array;
use function max;

/**
 * Since 3.35.1: how far a run is while it runs — the step it is in, the tasks of the current page still to be finished
 * (their files and comments), and when it last advanced. Kept in the run's report; no text, no remote id.
 */
final readonly class SyncProgress
{
    /** Reading the workspace's people. */
    public const PEOPLE = 'people';

    /** Reading and writing the tasks, page by page. */
    public const TASKS = 'tasks';

    /** The files, comments and details of the tasks of the page. */
    public const CONTENTS = 'contents';

    /** Looking for tasks removed at the provider. */
    public const DELETIONS = 'deletions';

    /** The tasks are imported: the details the budgets left are being read. */
    public const DETAILS = 'details';

    /** Tracked time. */
    public const TIME = 'time_entries';

    public const DONE = 'done';

    public const PHASES = [self::PEOPLE, self::TASKS, self::CONTENTS, self::DELETIONS, self::DETAILS, self::TIME, self::DONE];

    public function __construct(
        public string $phase = self::TASKS,
        /** Tasks of the current page written but not finished yet. */
        public int $left = 0,
        public ?DateTimeImmutable $at = null,
    ) {
    }

    /**
     * @return array{phase: string, left: int, at: string|null}
     */
    public function toArray(): array
    {
        return ['phase' => $this->phase, 'left' => $this->left, 'at' => $this->at?->format(DateTimeInterface::ATOM)];
    }

    /** Null for the report of a run recorded before 3.35.1. */
    public static function fromValue(mixed $data): ?self
    {
        if (!is_array($data)) {
            return null;
        }
        $phase = SyncValues::string($data['phase'] ?? '');

        return new self(in_array($phase, self::PHASES, true) ? $phase : self::TASKS, max(0, SyncValues::int($data['left'] ?? 0)), SyncValues::date($data['at'] ?? null));
    }
}
