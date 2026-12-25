<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nowo\TaskBoardBundle\Entity\Task;
use Stringable;
use UnitEnum;

use function array_is_list;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_object;
use function is_string;
use function mb_strlen;
use function method_exists;

/**
 * Since 3.25.0 (Beacon spec 235): the `changes` map of a task event — `{field: entry}` for the fields a write changed, in
 * the shape of AuditKit's `ChangeSet` (and of the bundle's AuditKit timeline source), so a host stores it as is:
 *
 * - `{from, to}`: the presented values — scalars and null as they are, enums as their value, dates as RFC 3339 in UTC
 *   (`2026-12-24T10:00:00Z`), a column or a parent task as its id, a list of tags as the list;
 * - `{changed: true, from_len, to_len}`: a long text ({@see self::LONG_TEXT}: a description, a comment body) or any string
 *   over {@see self::VALUE_MAX} characters — never the text itself, only its lengths in characters;
 * - `{changed: true}`: a value with no plain form (an object without an id, a list holding a list or a string over
 *   {@see self::VALUE_MAX} characters).
 *
 * Never a secret: no field of a task holds one. Stateless.
 *
 * @internal build it with {@see self::of()}; read it from the events' `getChanges()`
 */
final class TaskChangeMap
{
    /** Longest string given as `{from, to}` (characters), as AuditKit's default and the timeline source. */
    public const VALUE_MAX = 500;

    /** Fields stored only as "changed" with their lengths. */
    public const LONG_TEXT = ['description', 'body'];

    /**
     * @param array<string, mixed> $before by field, the values before the write (only the changed fields)
     * @param array<string, mixed> $after by field, the values after it
     *
     * @return array<string, array{changed: true, from_len?: int, to_len?: int}|array{from: mixed, to: mixed}>
     */
    public static function of(array $before, array $after): array
    {
        $changes = [];
        foreach ($before as $field => $from) {
            $changes[$field] = self::entry($field, $from, $after[$field] ?? null);
        }

        return $changes;
    }

    /**
     * The task's fields a write may change, presented later by {@see self::between()}: take one before and one after.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Task $task): array
    {
        $plain = true;

        return [
            'title'            => $task->getTitle(),
            'description'      => $task->getDescription(),
            'priority'         => $task->getPriority()->value,
            'column'           => $task->getColumn()?->getId(),
            'estimatedMinutes' => $task->getEstimatedMinutes(),
            'startAt'          => self::present($task->getStartAt(), $plain),
            'dueAt'            => self::present($task->getDueAt(), $plain),
            'tags'             => $task->getTags(),
            'color'            => $task->getColor(),
            'archived'         => $task->isArchived(),
            'parent'           => $task->getParent()?->getId(),
        ];
    }

    /**
     * The entries of the fields whose value differs between two {@see self::snapshot()}s (none: empty).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<string, array{changed: true, from_len?: int, to_len?: int}|array{from: mixed, to: mixed}>
     */
    public static function between(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $to) {
            $from = $before[$field] ?? null;
            if ($from !== $to) {
                $changes[$field] = self::entry($field, $from, $to);
            }
        }

        return $changes;
    }

    /**
     * @return array{changed: true, from_len?: int, to_len?: int}|array{from: mixed, to: mixed}
     */
    public static function entry(string $field, mixed $from, mixed $to): array
    {
        $plain = true;
        $from  = self::present($from, $plain);
        $to    = self::present($to, $plain);
        if (!$plain) {
            return ['changed' => true];
        }
        if (in_array($field, self::LONG_TEXT, true) || self::long($from) || self::long($to)) {
            return ['changed' => true, 'from_len' => self::length($from), 'to_len' => self::length($to)];
        }

        return ['from' => $from, 'to' => $to];
    }

    /** The presented value; `$plain` becomes false when it has no plain form. */
    private static function present(mixed $value, bool &$plain): mixed
    {
        if ($value === null || is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }
        if ($value instanceof BackedEnum) {
            return $value->value;
        }
        if ($value instanceof UnitEnum) {
            return $value->name;
        }
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }
        if (is_object($value) && method_exists($value, 'getId')) {
            $id = $value->getId();

            if (is_string($id) || is_int($id)) {
                return $id;
            }
            if ($id instanceof Stringable) {
                return (string) $id;
            }
        }
        if (is_array($value) && array_is_list($value)) {
            $list = [];
            foreach ($value as $item) {
                $item = self::present($item, $plain);
                // Audit ZPS-N1: an item is bounded as a value is (a list holding a long string has no plain form).
                $plain  = $plain && !is_array($item) && !self::long($item);
                $list[] = $item;
            }

            return $list;
        }
        $plain = false;

        return null;
    }

    private static function long(mixed $value): bool
    {
        return is_string($value) && mb_strlen($value) > self::VALUE_MAX;
    }

    private static function length(mixed $value): int
    {
        return is_string($value) ? mb_strlen($value) : 0;
    }
}
