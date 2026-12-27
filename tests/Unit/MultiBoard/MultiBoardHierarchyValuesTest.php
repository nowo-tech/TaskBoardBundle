<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\MultiBoard;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardBoard;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardQueryContext;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskPage;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Since 3.29.0 (Beacon spec 326 §1): the values of the task tree. The filter's new fields survive every copy (the copies
 * are named now), `number` is read from the URL and `topLevelOnly` never is, the new sorts are offered, and the new
 * fields of the row, the page, the board and the query context have their documented defaults.
 */
#[CoversClass(MultiBoardTaskFilter::class)]
#[CoversClass(MultiBoardTaskPage::class)]
#[CoversClass(MultiBoardTaskRow::class)]
#[CoversClass(MultiBoardBoard::class)]
#[CoversClass(MultiBoardQueryContext::class)]
final class MultiBoardHierarchyValuesTest extends TestCase
{
    public function testEveryCopyKeepsEveryField(): void
    {
        $filter = new MultiBoardTaskFilter(
            boardId: 'b1',
            assigneeId: 'u1',
            column: 'Doing',
            status: MultiBoardTaskFilter::STATUS_DONE,
            priority: TaskPriority::High,
            dueFrom: new DateTimeImmutable('2030-01-01'),
            dueTo: new DateTimeImmutable('2030-01-31'),
            overdue: true,
            label: 'bug',
            search: 'login',
            sort: 'assignee',
            direction: 'desc',
            topLevelOnly: true,
            number: 42,
        );

        self::assertEquals(new MultiBoardTaskFilter('b1', null, 'Doing', MultiBoardTaskFilter::STATUS_DONE, TaskPriority::High, $filter->dueFrom, $filter->dueTo, true, 'bug', 'login', 'assignee', 'desc', true, 42), $filter->withoutAssignee());
        self::assertEquals(new MultiBoardTaskFilter(null, 'u1', 'Doing', MultiBoardTaskFilter::STATUS_DONE, TaskPriority::High, $filter->dueFrom, $filter->dueTo, true, 'bug', 'login', 'assignee', 'desc', true, 42), $filter->withoutBoard());
        self::assertEquals(new MultiBoardTaskFilter('b1', 'u1', 'Doing', MultiBoardTaskFilter::STATUS_ALL, TaskPriority::High, $filter->dueFrom, $filter->dueTo, true, 'bug', 'login', 'assignee', 'desc', true, 42), $filter->withAllStatuses());
        self::assertEquals(new MultiBoardTaskFilter('b1', 'u1', 'Doing', MultiBoardTaskFilter::STATUS_DONE, TaskPriority::High, $filter->dueFrom, $filter->dueTo, true, null, 'login', 'assignee', 'desc', true, 42), $filter->withoutLabel());
        self::assertFalse($filter->withTopLevelOnly(false)->topLevelOnly);
        self::assertTrue((new MultiBoardTaskFilter())->withTopLevelOnly()->topLevelOnly);
        self::assertSame(42, $filter->withTopLevelOnly(false)->number);
    }

    public function testTheNumberComesFromTheUrlAndTheTreeModeNever(): void
    {
        self::assertSame(12, MultiBoardTaskFilter::fromQuery(['number' => '12'])->number);
        self::assertSame(['number' => '12'], MultiBoardTaskFilter::fromQuery(['number' => '12'])->toQuery());
        self::assertTrue(MultiBoardTaskFilter::fromQuery(['number' => '12'])->isActive());
        foreach (['abc', '-1', '1.5', '1234567890', ''] as $invalid) {
            self::assertNull(MultiBoardTaskFilter::fromQuery(['number' => $invalid])->number, $invalid);
        }
        self::assertNull(MultiBoardTaskFilter::fromQuery(['number' => ['1']])->number);
        self::assertFalse(MultiBoardTaskFilter::fromQuery(['top_level' => '1', 'topLevelOnly' => '1'])->topLevelOnly);
        self::assertSame([], (new MultiBoardTaskFilter())->withTopLevelOnly()->toQuery(), 'the host sets the tree mode, links do not carry it');
    }

    public function testTheNewSorts(): void
    {
        self::assertSame('asc', MultiBoardTaskFilter::SORTS['column_type']);
        self::assertSame('asc', MultiBoardTaskFilter::SORTS['assignee']);
        self::assertSame('column_type', MultiBoardTaskFilter::fromQuery(['sort' => 'column_type'])->sort);
        self::assertSame('desc', MultiBoardTaskFilter::fromQuery(['sort' => 'assignee', 'dir' => 'desc'])->direction);
        self::assertSame('asc', MultiBoardTaskFilter::fromQuery(['sort' => 'assignee'])->direction);
    }

    public function testTheDefaultsOfTheNewFields(): void
    {
        $board = new MultiBoardBoard('b1', 'Board', 'Board');
        self::assertNull($board->numberPrefix);
        self::assertSame('AIF', (new MultiBoardBoard('b1', 'Board', 'Board', null, 'AIF'))->numberPrefix);

        $row = new MultiBoardTaskRow('t1', null, 'Task', $board, null, TaskPriority::Normal, null, null, null, null, 0, [], [], null, false);
        self::assertSame([0, 0, true, [], null, null], [$row->subtaskCount, $row->subtaskMatchCount, $row->matches, $row->matchingChildIds, $row->columnType, $row->columnColor]);
        self::assertSame(100, MultiBoardTaskRow::MAX_MATCHING_CHILD_IDS);

        self::assertSame(7, (new MultiBoardTaskPage([], 7, 1, 10, [], [], []))->matchCount, 'without a tree, the matches are the rows');
        self::assertSame(3, (new MultiBoardTaskPage([], 2, 1, 10, [], [], [], false, 3))->matchCount);
    }

    public function testTheDepthOfTheTreeQueries(): void
    {
        self::assertSame(7, (new MultiBoardQueryContext())->depth);
        self::assertSame(10, (new MultiBoardQueryContext(depth: 99))->depth, 'max_subtask_depth beyond 10 is capped');
        self::assertSame(3, (new MultiBoardQueryContext(depth: 3))->depth);
        self::assertSame(1, (new MultiBoardQueryContext(depth: 0))->depth);
        self::assertNull((new MultiBoardQueryContext())->readableBoardIds);
    }
}
