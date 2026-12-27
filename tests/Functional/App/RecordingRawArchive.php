<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveInterface;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveItem;
use RuntimeException;

/** Since 3.31.0 (ClickUp P5): the host's raw archive of the functional kernel — records, or fails when asked. */
final class RecordingRawArchive implements SyncRawArchiveInterface
{
    /** @var list<SyncRawArchiveItem> */
    public static array $items = [];

    /** @var list<string> */
    public static array $forgotten = [];

    public static bool $fail = false;

    public function archive(SyncRawArchiveItem $item): void
    {
        if (self::$fail) {
            throw new RuntimeException('archive down ' . $item->payload);
        }
        self::$items[] = $item;
    }

    public function forgetConnection(string $connectionId): void
    {
        if (self::$fail) {
            throw new RuntimeException('archive down');
        }
        self::$forgotten[] = $connectionId;
    }

    public static function reset(): void
    {
        self::$items     = [];
        self::$forgotten = [];
        self::$fail      = false;
    }
}
