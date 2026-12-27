<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Closure;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Port\Internal\ImportedTimeEntrySinkInterface;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\Sync\Provider\TimeAccess;
use Nowo\TaskBoardBundle\Sync\Time\ImportedTimeEntryCandidate;
use Nowo\TaskBoardBundle\Sync\Time\TimeWindow;

use function count;

/**
 * Since 1.25: the host's tracked-time sink of the functional kernel (`sync.time_entries.sink: app.time_sink` when a
 * test sets it); records every call.
 */
final class RecordingTimeSink implements ImportedTimeEntrySinkInterface
{
    /** @var list<array{board: string, directory: string, window: TimeWindow, access: TimeAccess, entries: list<ImportedTimeEntryCandidate>, complete: bool}> */
    public static array $calls = [];

    /** @var (Closure(int): void)|null since 3.31.0: called before each call is recorded, with its 1-based number */
    public static ?Closure $before = null;

    public static function reset(): void
    {
        self::$calls  = [];
        self::$before = null;
    }

    public function accept(TaskBoard $board, TaskSyncDirectory $directory, TimeWindow $window, TimeAccess $access, array $entries, bool $windowComplete): void
    {
        if (self::$before instanceof Closure) {
            (self::$before)(count(self::$calls) + 1);
        }
        self::$calls[] = ['board' => $board->getId(), 'directory' => $directory->getId(), 'window' => $window, 'access' => $access, 'entries' => $entries, 'complete' => $windowComplete];
    }
}
