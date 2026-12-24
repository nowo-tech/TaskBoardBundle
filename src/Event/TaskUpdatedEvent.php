<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use Nowo\TaskBoardBundle\Entity\Task;

use function array_diff;
use function array_values;
use function in_array;
use function is_array;

/**
 * Fields of a task were edited — {@see TaskBoardEvents::TASK_UPDATED}. Only dispatched when at least one field
 * changed.
 */
final class TaskUpdatedEvent extends AbstractTaskEvent
{
    /**
     * @param list<string> $changedFields Names of the changed fields: title, description, priority, column,
     *                                    estimatedMinutes, startAt, dueAt, tags, color (since 1.14), parent
     * @param array<string, mixed> $previous Since 2.3.0 (spec 216, FR-013): the value of each changed field before the write
     *                                       (a `TaskPriority`, a `BoardColumn`, a date, a list of tags…); the new one is on the task
     */
    public function __construct(
        Task $task,
        object $actor,
        private readonly array $changedFields,
        private readonly array $previous = [],
    ) {
        parent::__construct($task, $actor);
        $this->tags = $task->getTags();
        $after      = [
            'title'            => $task->getTitle(),
            'description'      => $task->getDescription(),
            'priority'         => $task->getPriority(),
            'column'           => $task->getColumn(),
            'estimatedMinutes' => $task->getEstimatedMinutes(),
            'startAt'          => $task->getStartAt(),
            'dueAt'            => $task->getDueAt(),
            'tags'             => $this->tags,
            'color'            => $task->getColor(),
            'parent'           => $task->getParent(),
        ];
        $before = [];
        foreach ($changedFields as $field) {
            $before[$field] = $previous[$field] ?? null;
        }
        // Presented now: the entities may change after the event.
        $this->changes = TaskChangeMap::of($before, $after);
    }

    /** @var list<string> Since 3.0.0: the task's tags after the write (the entity getter was removed). */
    private readonly array $tags;

    /** @var array<string, array{changed: true, from_len?: int, to_len?: int}|array{from: mixed, to: mixed}> */
    private readonly array $changes;

    /**
     * Since 3.25.0 (Beacon spec 235): `{field: {from, to}}` for each changed field ({@see self::getChangedFields()}):
     * the priority as its value, the column and the parent as their ids, dates in RFC 3339 UTC, tags as the list; the
     * description only as `{changed: true, from_len, to_len}` ({@see TaskChangeMap}).
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    /** Since 2.3.0: the value of `$field` before the write; null when it did not change or was null. */
    public function getPreviousValue(string $field): mixed
    {
        return $this->previous[$field] ?? null;
    }

    /**
     * Since 2.3.0 (spec 216, trigger `tag_added`): the tags the write added.
     *
     * @return list<string>
     */
    public function getAddedTags(): array
    {
        $before = $this->previous['tags'] ?? null;

        return is_array($before) && $this->hasChanged('tags') ? array_values(array_diff($this->tags, $before)) : [];
    }

    /**
     * Since 2.3.0: the tags the write removed.
     *
     * @return list<string>
     */
    public function getRemovedTags(): array
    {
        $before = $this->previous['tags'] ?? null;

        return is_array($before) && $this->hasChanged('tags') ? array_values(array_diff($before, $this->tags)) : [];
    }

    /**
     * @return list<string>
     */
    public function getChangedFields(): array
    {
        return $this->changedFields;
    }

    public function hasChanged(string $field): bool
    {
        return in_array($field, $this->changedFields, true);
    }
}
