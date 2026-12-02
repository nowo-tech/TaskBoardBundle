<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Symfony\Component\HttpFoundation\Request;

use function explode;
use function implode;
use function in_array;
use function rawurldecode;
use function rawurlencode;
use function strpos;
use function strstr;
use function substr;

/**
 * Since 3.16.0 (TB-DRAWER-STAY, `web_ui.drawer_stay`): the request contract of a write sent from the task panel (a host's
 * side drawer). The panel's links and forms carry `_drawer=1`; a dialog write that carries it answers the page behind
 * with `nowo_task=<task id>&nowo_task_section=<section>` added, so a page that loads (no JavaScript, a native post) can
 * open its drawer on the task again, and `task-board.js` keeps an open panel in place (it refreshes the panel instead of
 * following the redirect). Stateless: read from the request it is given (FrankenPHP worker mode).
 */
final class TaskDrawerStay
{
    /** The query / body parameter the panel's links and forms carry. */
    public const PARAM = '_drawer';

    /** The page parameters a drawer write adds to its redirect. */
    public const TASK_PARAM = 'nowo_task';

    public const SECTION_PARAM = 'nowo_task_section';

    /** The sections of the panel a dialog writes to (`data-nowo-task-section` of the panel). */
    public const SECTION_PEOPLE = 'people';

    public const SECTION_PRIORITY = 'priority';

    public const SECTION_SUBTASKS = 'subtasks';

    public const SECTION_TIME = 'time';

    public const SECTION_LINKS = 'links';

    public const SECTION_DEPENDENCIES = 'dependencies';

    public const SECTION_QUESTIONS = 'questions';

    public const SECTIONS = [self::SECTION_PEOPLE, self::SECTION_PRIORITY, self::SECTION_SUBTASKS, self::SECTION_TIME, self::SECTION_LINKS, self::SECTION_DEPENDENCIES, self::SECTION_QUESTIONS];

    /** Whether the request was sent from the panel (`_drawer=1` in the query or the body). */
    public static function requested(Request $request): bool
    {
        return $request->query->get(self::PARAM, $request->request->get(self::PARAM)) === '1';
    }

    /**
     * The route parameter the forms of a dialog opened from the panel carry on (empty when the option is off or the
     * request did not come from the panel).
     *
     * @return array<string, string>
     */
    public static function routeExtra(Request $request, bool $enabled): array
    {
        return $enabled && self::requested($request) ? [self::PARAM => '1'] : [];
    }

    /**
     * `$target` (a local path, already checked) with the task and its section added to its query, any earlier values
     * of those two removed and every other pair of the host's query kept byte for byte; the `#fragment` stays last. Unchanged for an unknown section.
     */
    public static function target(string $target, string $taskId, string $section): string
    {
        if (!in_array($section, self::SECTIONS, true)) {
            return $target;
        }
        $hash     = strpos($target, '#');
        $fragment = $hash === false ? '' : substr($target, $hash);
        $target   = $hash === false ? $target : substr($target, 0, $hash);
        $pairs    = [];
        $mark     = strpos($target, '?');
        if ($mark !== false) {
            foreach (explode('&', substr($target, $mark + 1)) as $pair) {
                $name = rawurldecode((string) strstr($pair . '=', '=', true));
                if ($pair !== '' && $name !== self::TASK_PARAM && $name !== self::SECTION_PARAM) {
                    $pairs[] = $pair;
                }
            }
            $target = substr($target, 0, $mark);
        }
        $pairs[] = self::TASK_PARAM . '=' . rawurlencode($taskId);
        $pairs[] = self::SECTION_PARAM . '=' . rawurlencode($section);

        return $target . '?' . implode('&', $pairs) . $fragment;
    }
}
