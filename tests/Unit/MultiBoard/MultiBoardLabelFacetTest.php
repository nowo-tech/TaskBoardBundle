<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\MultiBoard;

use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardBoard;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardLabelFacet;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Since 3.32.0 (Beacon spec 326 B): the label facet value and the row's `hierarchyFilled` default.
 */
#[CoversClass(MultiBoardLabelFacet::class)]
#[CoversClass(MultiBoardTaskRow::class)]
final class MultiBoardLabelFacetTest extends TestCase
{
    public function testTheFacetDefaultsToEmptyAndComplete(): void
    {
        $empty = new MultiBoardLabelFacet();
        self::assertSame([[], false, 0], [$empty->labels, $empty->partial, $empty->scanned]);

        $facet = new MultiBoardLabelFacet(['bug'], true, 10000);
        self::assertSame([['bug'], true, 10000], [$facet->labels, $facet->partial, $facet->scanned]);
    }

    public function testARowIsNotFilledUnlessSaid(): void
    {
        $row = new MultiBoardTaskRow('t1', null, 'Task', new MultiBoardBoard('b1', 'Board', 'Board'), null, TaskPriority::Normal, null, null, null, null, 0, [], [], null, false);
        self::assertSame([0, false], [$row->subtaskCount, $row->hierarchyFilled]);

        $filled = new MultiBoardTaskRow('t1', null, 'Task', new MultiBoardBoard('b1', 'Board', 'Board'), null, TaskPriority::Normal, null, null, null, null, 0, [], [], null, false, hierarchyFilled: true);
        self::assertTrue($filled->hierarchyFilled);
    }
}
