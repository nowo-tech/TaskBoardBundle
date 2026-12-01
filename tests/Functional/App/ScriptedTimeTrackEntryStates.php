<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\TaskBoardBundle\Service\TimeTrackEntryState;
use Nowo\TaskBoardBundle\Service\TimeTrackEntryStateReaderInterface;

use function array_shift;
use function count;

/**
 * Since 3.9.1: what "TimeTrack" holds for each entry now, scripted by a test (the functional kernel has no TimeTrack
 * store). An entry may have a queue of answers (one per read; the last one sticks), to change between the unlocked read
 * and the read under the locks. Test double only.
 */
final class ScriptedTimeTrackEntryStates implements TimeTrackEntryStateReaderInterface
{
    /** @var array<string, list<TimeTrackEntryState|null>> */
    private array $answers = [];

    /** @var array<string, true> entries TimeTrack's store has no row for */
    private array $gone = [];

    public function __construct(private readonly bool $available = true)
    {
    }

    public function set(string $entryId, ?TimeTrackEntryState ...$answers): void
    {
        $this->answers[$entryId] = $answers;
    }

    /** The entry is deleted in TimeTrack: the read port does not return it and the store has no row. */
    public function remove(string $entryId): void
    {
        $this->answers[$entryId] = [null];
        $this->gone[$entryId]    = true;
    }

    public function gone(string $entryId): bool
    {
        return isset($this->gone[$entryId]);
    }

    public function available(): bool
    {
        return $this->available;
    }

    public function current(string $entryId): ?TimeTrackEntryState
    {
        $answers = $this->answers[$entryId] ?? [];
        if (count($answers) > 1) {
            $answer                  = array_shift($answers);
            $this->answers[$entryId] = $answers;

            return $answer;
        }

        return $answers[0] ?? null;
    }
}
