<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

use InvalidArgumentException;

use function preg_match;
use function sprintf;

/**
 * Since 3.8.0: one host tab of the task page (`templates.task_tabs`): a link to a host page about the task, drawn after
 * the task's own tab. Shown only to a viewer a {@see TaskTabVisibilityInterface} (or a `TASK_TAB_CHECK` listener)
 * allows: deny by default.
 *
 * In `routeParameters` the values `{taskId}`, `{boardId}` and `{tenantKey}` are replaced by the task's.
 */
final readonly class TaskTab
{
    /** The reserved key of the task's own tab. */
    public const TASK_KEY = 'task';

    /**
     * @param array<string, scalar|null> $routeParameters
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $route,
        public array $routeParameters = [],
        public string $labelDomain = 'messages',
        public ?string $icon = null,
        public int $order = 0,
    ) {
        if (preg_match(TaskSection::KEY_PATTERN, $key) !== 1 || $key === self::TASK_KEY) {
            throw new InvalidArgumentException(sprintf('Invalid task tab key "%s": 1 to 64 characters of a-z, 0-9, "_", "." and "-", starting with a letter or a digit, and not "task".', $key));
        }
        if ($label === '' || $route === '') {
            throw new InvalidArgumentException(sprintf('The task tab "%s" needs a label and a route.', $key));
        }
    }
}
