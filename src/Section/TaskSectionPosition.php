<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

use function array_map;

/**
 * Since 3.8.0: where a host section is drawn on the task page and the task panel.
 */
enum TaskSectionPosition: string
{
    /** Before the Time section (where `templates.task_time_before` is drawn). */
    case BeforeTime = 'before_time';

    /** After the Subtasks section. */
    case AfterSubtasks = 'after_subtasks';

    /** Before the links, dependencies, documentation and activity. */
    case BeforeRelations = 'before_relations';

    /** After the activity (the last part of the page). */
    case AfterActivity = 'after_activity';

    /**
     * Every position value, in page order.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $position): string => $position->value, self::cases());
    }
}
