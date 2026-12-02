<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Service;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;

final class TaskGanttBuilderTreeTest extends TestCase
{
    public function testSubtaskWhoseParentIsNotInTheListIsDrawnAtRootLevel(): void
    {
        $board  = new TaskBoard('Demo', 'demo', new stdClass());
        $parent = new Task($board, 'Hidden parent', new stdClass());
        $child  = new Task($board, 'Orphan child', new stdClass(), parent: $parent);

        $timeline = (new TaskGanttBuilder())->build([$child]);

        self::assertCount(1, $timeline->items);
        self::assertSame('Orphan child', $timeline->items[0]->title);
        self::assertSame(0, $timeline->items[0]->depth);
    }

    /** Since 3.16.0 (TB-GANTT-FOLD): a row names its parent only when the parent is a row of the timeline. */
    public function testEachItemNamesItsParentRow(): void
    {
        $board    = new TaskBoard('Demo', 'demo', new stdClass());
        $epic     = new Task($board, 'Epic', new stdClass());
        $story    = new Task($board, 'Story', new stdClass(), parent: $epic);
        $subtask  = new Task($board, 'Subtask', new stdClass(), parent: $story);
        $outside  = new Task($board, 'Outside parent', new stdClass());
        $orphan   = new Task($board, 'Orphan', new stdClass(), parent: $outside);
        $timeline = (new TaskGanttBuilder())->build([$epic, $story, $subtask, $orphan]);

        $parents = [];
        foreach ($timeline->items as $item) {
            $parents[$item->title] = $item->parentId;
        }
        self::assertSame(['Epic' => null, 'Story' => $epic->getId(), 'Subtask' => $story->getId(), 'Orphan' => null], $parents);
    }

    public function testRangeIsPaddedByTwoDaysOnEachSide(): void
    {
        $task = new Task(new TaskBoard('Demo', 'demo', new stdClass()), 'Today', new stdClass());

        $timeline = (new TaskGanttBuilder())->build([$task]);

        self::assertCount(TaskGanttBuilder::MIN_RANGE_DAYS, $timeline->dayKeys, 'short plans are drawn over at least three weeks');
        self::assertSame(2, $timeline->items[0]->startIndex);
    }

    public function testCyclicParentDataYieldsAnEmptyTimeline(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $a     = new Task($board, 'A', new stdClass());
        $b     = new Task($board, 'B', new stdClass(), parent: $a);
        (new ReflectionProperty(Task::class, 'parent'))->setValue($a, $b);

        $timeline = (new TaskGanttBuilder())->build([$a, $b]);

        self::assertSame([], $timeline->items);
        self::assertNotSame([], $timeline->dayKeys);
    }
}
