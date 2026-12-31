<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Views;

use Nowo\TaskBoardBundle\Dto\TaskGanttSlot;
use Nowo\TaskBoardBundle\Dto\TaskGanttTimeline;
use Nowo\TaskBoardBundle\Dto\TaskNavigation;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Repository\TaskDependencyLinksInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeTotalsInterface;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Nowo\TaskBoardBundle\Support\TaskDeviation;
use Nowo\TaskBoardBundle\Support\TaskNavigator;
use Nowo\TaskBoardBundle\Support\TaskTree;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_map;
use function in_array;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the Gantt's day grid as CSS layers, its links and logged time from the aggregate
 * ports, the task page's navigation from the board order as ids, and the deviation of already summed minutes.
 */
final class ViewsAllTasksTest extends TestCase
{
    public function testTheGridMarksAreGradientLayers(): void
    {
        $slots = [
            $this->slot(periodStart: true),
            $this->slot(),
            $this->slot(weekend: true),
            $this->slot(weekend: true),
            $this->slot(periodStart: true),
            $this->slot(weekend: true),
        ];
        $marks = (new TaskGanttTimeline([], [], '', '', [], '', $slots, todayIndex: 1))->gridMarks();

        self::assertSame(
            'linear-gradient(to right, transparent 0px calc(0 * var(--gantt-day-width)), var(--nowo-task-gantt-week-line) calc(0 * var(--gantt-day-width)) calc(0 * var(--gantt-day-width) + 1px), '
            . 'transparent calc(0 * var(--gantt-day-width) + 1px) calc(4 * var(--gantt-day-width)), var(--nowo-task-gantt-week-line) calc(4 * var(--gantt-day-width)) calc(4 * var(--gantt-day-width) + 1px), transparent calc(4 * var(--gantt-day-width) + 1px)), '
            . 'linear-gradient(to right, transparent 0px calc(1 * var(--gantt-day-width)), var(--nowo-task-gantt-today-bg) calc(1 * var(--gantt-day-width)) calc(2 * var(--gantt-day-width)), transparent calc(2 * var(--gantt-day-width))), '
            . 'linear-gradient(to right, transparent 0px calc(2 * var(--gantt-day-width)), var(--nowo-task-gantt-weekend-bg) calc(2 * var(--gantt-day-width)) calc(4 * var(--gantt-day-width)), '
            . 'transparent calc(4 * var(--gantt-day-width)) calc(5 * var(--gantt-day-width)), var(--nowo-task-gantt-weekend-bg) calc(5 * var(--gantt-day-width)) calc(6 * var(--gantt-day-width)), transparent calc(6 * var(--gantt-day-width)))',
            $marks,
        );
        self::assertSame('none', (new TaskGanttTimeline([], [], '', '', [], ''))->gridMarks());
        self::assertSame('none', (new TaskGanttTimeline([], [], '', '', [], '', [$this->slot()], todayIndex: 5))->gridMarks());
    }

    public function testTheGanttReadsLinksAndTimeFromTheAggregatePorts(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $a     = (new Task($board, 'A', new stdClass()))->setEstimatedMinutes(60);
        $b     = new Task($board, 'B', new stdClass());
        $c     = new Task($board, 'C', new stdClass());
        foreach ([[$a, $b, TaskDependencyType::Blocks], [$c, $a, TaskDependencyType::BlockedBy], [$a, $c, TaskDependencyType::Related]] as [$source, $target, $type]) {
            $source->addOutgoingDependency(new TaskDependency($source, $target, $type));
        }
        $legacy = (new TaskGanttBuilder())->build([$a, $b, $c]);

        $links = new class implements TaskDependencyLinksInterface {
            /** @var list<list<string>> */
            public array $asked = [];

            /** @var list<array{source: string, target: string, type: TaskDependencyType}> */
            public array $rows = [];

            public function outgoingOf(array $sourceTaskIds): array
            {
                $this->asked[] = $sourceTaskIds;

                return $this->rows;
            }
        };
        $links->rows = [
            ['source' => $a->getId(), 'target' => $b->getId(), 'type' => TaskDependencyType::Blocks],
            ['source' => $c->getId(), 'target' => $a->getId(), 'type' => TaskDependencyType::BlockedBy],
            ['source' => $a->getId(), 'target' => $c->getId(), 'type' => TaskDependencyType::Related],
        ];
        $totals = new class($a->getId()) implements TaskTimeTotalsInterface {
            public function __construct(private readonly string $id)
            {
            }

            public function loggedMinutes(iterable $tasks): array
            {
                return [$this->id => 90];
            }
        };
        $timeline = (new TaskGanttBuilder(links: $links, timeTotals: $totals))->build([$a, $b, $c]);

        self::assertEquals($legacy->links, $timeline->links);
        self::assertCount(1, $links->asked);
        self::assertSame(90, $timeline->items[0]->loggedMinutes);
        self::assertTrue($timeline->items[0]->overrun);
        self::assertSame(0, $timeline->items[1]->loggedMinutes);

        // Only between two tasks of the chart, in both directions, as without the port.
        $away = new Task($board, 'Away', new stdClass());
        foreach ([TaskDependencyType::Blocks, TaskDependencyType::BlockedBy] as $type) {
            $a->addOutgoingDependency(new TaskDependency($a, $away, $type));
            $links->rows[] = ['source' => $a->getId(), 'target' => $away->getId(), 'type' => $type];
        }
        $timeline = (new TaskGanttBuilder(links: $links))->build([$a, $b, $c]);
        self::assertEquals($legacy->links, $timeline->links);
        self::assertEquals((new TaskGanttBuilder())->build([$a, $b, $c])->links, $timeline->links);
    }

    public function testTheNavigationFromRowsIsTheNavigationOfTheBoard(): void
    {
        $user  = new stdClass();
        $board = new TaskBoard('Board', 'board', $user);
        $todo  = new BoardColumn($board, 'To do', 0);
        $doing = new BoardColumn($board, 'In progress', 1);
        $board->addColumn($todo);
        $board->addColumn($doing);
        $todo1  = new Task($board, 'Todo 1', $user, $todo);
        $todo2  = new Task($board, 'Todo 2', $user, $todo);
        $doing1 = new Task($board, 'Doing 1', $user, $doing);
        $sub1   = new Task($board, 'Sub 1', $user, $doing, $todo2);
        $sub2   = new Task($board, 'Sub 2', $user, $todo, $todo2);
        $sub3   = new Task($board, 'Sub 3', $user, null, $todo2);
        $loose  = new Task($board, 'Loose', $user);
        $tasks  = [$todo1, $sub1, $todo2, $sub2, $doing1, $sub3, $loose];
        $rows   = array_map(static fn (Task $task): array => ['id' => $task->getId(), 'column' => $task->getColumn()?->getId(), 'parent' => $task->getParent()?->getId()], $tasks);
        $byId   = [];
        foreach ($tasks as $task) {
            $byId[$task->getId()] = $task;
        }
        $found = 0;
        $find  = static function (string $id) use ($byId, &$found): ?Task {
            ++$found;

            return $byId[$id] ?? null;
        };
        $tree = TaskTree::fromTasks($tasks);

        foreach ($tasks as $task) {
            foreach ([[null, false], [null, true], [TaskNavigation::ORDER_LIST, false], [TaskNavigation::ORDER_LIST, true]] as [$order, $top]) {
                $expected = TaskNavigator::navigate($task, $tasks, $tree, $order, $top);
                $actual   = TaskNavigator::navigateRows($task, $rows, $tree, $find, $order, $top);
                self::assertEquals($expected, $actual, $task->getTitle() . ' ' . ($order ?? 'board') . ($top ? ' top' : ''));
            }
        }
        self::assertGreaterThan(0, $found);

        // The tasks the person may not read are stepped over and not counted, as with the board's tasks.
        foreach ([[$todo2], [$sub1, $doing1], [$todo1, $sub2, $loose]] as $hidden) {
            $ids     = array_map(static fn (Task $task): string => $task->getId(), $hidden);
            $visible = static fn (Task|string $task): bool => !in_array($task instanceof Task ? $task->getId() : $task, $ids, true);
            foreach ($tasks as $task) {
                foreach ([[null, false], [null, true], [TaskNavigation::ORDER_LIST, false]] as [$order, $top]) {
                    self::assertEquals(TaskNavigator::navigate($task, $tasks, $tree, $order, $top, $visible), TaskNavigator::navigateRows($task, $rows, $tree, $find, $order, $top, $visible), $task->getTitle());
                }
            }
        }

        // A subtask whose parent is not among the rows counts as top-level; a task not in the rows has no position.
        $only = [['id' => $sub1->getId(), 'column' => $doing->getId(), 'parent' => $todo2->getId()]];
        self::assertSame(1, TaskNavigator::navigateRows($sub1, $only, $tree, $find, null, true)->position?->total);
        self::assertNull(TaskNavigator::navigateRows($todo1, $only, $tree, $find)->position);
    }

    public function testTheDeviationOfSummedMinutes(): void
    {
        $board = new TaskBoard('Board', 'board', new stdClass());
        $a     = (new Task($board, 'A', new stdClass()))->setEstimatedMinutes(60);
        $b     = (new Task($board, 'B', new stdClass()))->setEstimatedMinutes(30);

        self::assertSame(0, TaskDeviation::of($a)->spentMinutes);
        self::assertSame(75, TaskDeviation::of($a, 75)->spentMinutes);
        $sum = TaskDeviation::sum([$a, $b], [$a->getId() => 100]);
        self::assertSame([90, 100], [$sum->estimatedMinutes, $sum->spentMinutes]);
        self::assertSame(0, TaskDeviation::sum([$a, $b])->spentMinutes);
    }

    private function slot(bool $weekend = false, bool $periodStart = false): TaskGanttSlot
    {
        return new TaskGanttSlot('k', '2026-12-01', '2026-12-01', null, 1, 1, 12, 2026, $weekend, false, false, $periodStart);
    }
}
