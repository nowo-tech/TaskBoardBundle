<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Enum\GanttScale;
use Nowo\TaskBoardBundle\Enum\WeekStart;

use function array_filter;
use function count;
use function implode;

/**
 * Timeline payload for the Gantt view.
 */
final readonly class TaskGanttTimeline
{
    /**
     * @param list<TaskGanttItem> $items
     * @param list<TaskGanttLink> $links
     * @param list<string> $dayKeys The start date (Y-m-d) of every column; one per day in the days scale
     * @param list<TaskGanttSlot> $slots Since 1.15: the columns in the timeline's scale
     */
    public function __construct(
        public array $items,
        public array $links,
        public string $rangeStart,
        public string $rangeEnd,
        public array $dayKeys,
        public string $today,
        public array $slots = [],
        public GanttScale $scale = GanttScale::Days,
        public WeekStart $weekStart = WeekStart::Monday,
        // Since 1.15: the plan is longer than the scale's maximum and only a window around today is drawn.
        public bool $clamped = false,
        // Since 1.15: the column holding now, null when now is outside the drawn range.
        public ?int $todayIndex = null,
    ) {
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the day grid behind the rows as CSS background layers (the value of
     * `--gantt-grid-marks`), so a row holds only its bar instead of one cell per column: the week starts (a 1px line), the
     * column holding now and the weekend columns, each a `linear-gradient` whose stops are column indexes times
     * `--gantt-day-width`. The colours are the tokens `--nowo-task-gantt-week-line`, `--nowo-task-gantt-today-bg` and
     * `--nowo-task-gantt-weekend-bg`; the line between two columns is a static layer of the stylesheet. `none` without
     * columns or marks.
     */
    public function gridMarks(): string
    {
        $weekStarts = [];
        $weekends   = [];
        $run        = null;
        foreach ($this->slots as $index => $slot) {
            if ($slot->periodStart) {
                $weekStarts[] = [$index, null];
            }
            if ($slot->weekend) {
                $run ??= $index;
            } elseif ($run !== null) {
                $weekends[] = [$run, $index];
                $run        = null;
            }
        }
        if ($run !== null) {
            $weekends[] = [$run, count($this->slots)];
        }

        $layers = array_filter([
            self::layer('var(--nowo-task-gantt-week-line)', $weekStarts),
            $this->todayIndex !== null && isset($this->slots[$this->todayIndex]) ? self::layer('var(--nowo-task-gantt-today-bg)', [[$this->todayIndex, $this->todayIndex + 1]]) : null,
            self::layer('var(--nowo-task-gantt-weekend-bg)', $weekends),
        ]);

        return $layers === [] ? 'none' : implode(', ', $layers);
    }

    /**
     * One gradient painting `$color` over each run of columns [from, to) — to null: a 1px line at `from`.
     *
     * @param list<array{0: int, 1: int|null}> $runs ascending, not overlapping
     */
    private static function layer(string $color, array $runs): ?string
    {
        if ($runs === []) {
            return null;
        }
        $at    = static fn (int $column, string $extra = ''): string => 'calc(' . $column . ' * var(--gantt-day-width)' . $extra . ')';
        $stops = [];
        $end   = '0px';
        foreach ($runs as [$from, $to]) {
            $start   = $at($from);
            $stops[] = 'transparent ' . $end . ' ' . $start;
            $end     = $to === null ? $at($from, ' + 1px') : $at($to);
            $stops[] = $color . ' ' . $start . ' ' . $end;
        }
        $stops[] = 'transparent ' . $end;

        return 'linear-gradient(to right, ' . implode(', ', $stops) . ')';
    }
}
