<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;

use function explode;
use function implode;
use function in_array;
use function preg_match;
use function str_contains;

/**
 * Since 3.34.1: the `context` of the history rows that name another task, written and read in one place.
 *
 * - `dependency_added` / `dependency_removed`: `<relation> task:<id>` (before 3.34.1 the relation alone);
 * - `parent`: `task:<id of the new parent> from:<id of the previous parent>`, each part only when there is one (before
 *   3.34.1 the first part alone);
 * - `duplicated`: `task:<id of the source>`, then the caller's own text (unchanged).
 *
 * At most 91 characters without the caller's text (the column holds 255). Pure functions.
 */
final class TaskReferenceContext
{
    /** The rows that name another task. */
    public const TYPES = [TaskChangeType::DependencyAdded, TaskChangeType::DependencyRemoved, TaskChangeType::Parent, TaskChangeType::Duplicated];

    public static function names(TaskChangeType $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    public static function dependency(string $relation, Task $other): string
    {
        return $relation . ' task:' . $other->getId();
    }

    public static function parent(?Task $previous, ?Task $new): ?string
    {
        $parts = [];
        if ($new instanceof Task) {
            $parts[] = 'task:' . $new->getId();
        }
        if ($previous instanceof Task) {
            $parts[] = 'from:' . $previous->getId();
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    /** The relation of a dependency row (`blocks`, `blocked_by`, ...); null when the row has none. */
    public static function relation(?string $context): ?string
    {
        $first = explode(' ', (string) $context, 2)[0];

        return $first === '' || str_contains($first, ':') ? null : $first;
    }

    /** The id of the task a row's old value names; null when the row does not say. */
    public static function oldTaskId(TaskChangeType $type, ?string $context): ?string
    {
        return match ($type) {
            TaskChangeType::DependencyRemoved => self::match('/^\S+ task:(\S+)$/D', $context),
            TaskChangeType::Parent            => self::match('/^(?:task:\S+ )?from:(\S+)$/D', $context),
            TaskChangeType::Duplicated        => self::match('/^task:(\S+)(?: |$)/D', $context),
            default                           => null,
        };
    }

    /** The id of the task a row's new value names; null when the row does not say. */
    public static function newTaskId(TaskChangeType $type, ?string $context): ?string
    {
        return match ($type) {
            TaskChangeType::DependencyAdded => self::match('/^\S+ task:(\S+)$/D', $context),
            TaskChangeType::Parent          => self::match('/^task:(\S+)(?: |$)/D', $context),
            default                         => null,
        };
    }

    private static function match(string $pattern, ?string $context): ?string
    {
        return preg_match($pattern, (string) $context, $found) === 1 ? $found[1] : null;
    }
}
