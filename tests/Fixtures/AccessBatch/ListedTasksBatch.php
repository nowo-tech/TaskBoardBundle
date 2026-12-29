<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessBatchInterface;

use function array_intersect;
use function array_values;

/**
 * Test fixture (3.35.0): a host's access hook of many tasks — the tasks whose id is in {@see self::$allowed} may be
 * viewed and edited, every other one is refused (deny by default). Counts its calls.
 */
final class ListedTasksBatch implements TaskBoardAccessBatchInterface
{
    /** @var list<string> */
    public static array $allowed = [];

    public static int $calls = 0;

    public function canViewMany(object $user, TaskBoard $board, array $taskIds): array
    {
        ++self::$calls;

        return array_values(array_intersect($taskIds, self::$allowed));
    }

    public function canEditMany(object $user, TaskBoard $board, array $taskIds): array
    {
        ++self::$calls;

        return array_values(array_intersect($taskIds, self::$allowed));
    }
}
