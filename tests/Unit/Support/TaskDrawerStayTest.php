<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Support;

use Nowo\TaskBoardBundle\Support\TaskDrawerStay;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Since 3.16.0 (TB-DRAWER-STAY): the request contract of a write sent from the task panel.
 */
final class TaskDrawerStayTest extends TestCase
{
    public function testTheMarkerIsReadFromTheQueryOrTheBodyAndOnlyWithTheOption(): void
    {
        self::assertTrue(TaskDrawerStay::requested(new Request(['_drawer' => '1'])));
        self::assertTrue(TaskDrawerStay::requested(new Request([], ['_drawer' => '1'])));
        self::assertFalse(TaskDrawerStay::requested(new Request(['_drawer' => 'yes'])));
        self::assertFalse(TaskDrawerStay::requested(new Request()));

        self::assertSame(['_drawer' => '1'], TaskDrawerStay::routeExtra(new Request(['_drawer' => '1']), true));
        self::assertSame([], TaskDrawerStay::routeExtra(new Request(['_drawer' => '1']), false));
        self::assertSame([], TaskDrawerStay::routeExtra(new Request(), true));
    }

    public function testTheTargetNamesTheTaskAndItsSection(): void
    {
        self::assertSame('/board/b1/list?nowo_task=t1&nowo_task_section=time', TaskDrawerStay::target('/board/b1/list', 't1', TaskDrawerStay::SECTION_TIME));
        self::assertSame('/board/b1/list?view=x&nowo_task=t1&nowo_task_section=links#top', TaskDrawerStay::target('/board/b1/list?view=x#top', 't1', 'links'));
        // Earlier values are replaced, not repeated.
        self::assertSame('/l?nowo_task=t2&nowo_task_section=people', TaskDrawerStay::target('/l?nowo_task=t1&nowo_task_section=time', 't2', 'people'));
        self::assertSame('/l', TaskDrawerStay::target('/l', 't1', 'evil'));
        // ZHU-L2: the host's own query is kept byte for byte (no `.` / space → `_` rewrite), only earlier task pairs go.
        self::assertSame('/l?filter.x=1&a%20b=2&nowo_task=t1&nowo_task_section=time', TaskDrawerStay::target('/l?filter.x=1&a%20b=2', 't1', 'time'));
        self::assertSame('/l?a=1&flag&nowo_task=t%2F2&nowo_task_section=people#h', TaskDrawerStay::target('/l?nowo%5Ftask=x&a=1&&flag&nowo_task_section&nowo_task=t1#h', 't/2', 'people'));
        foreach (TaskDrawerStay::SECTIONS as $section) {
            self::assertStringEndsWith('nowo_task_section=' . $section, TaskDrawerStay::target('/l', 't1', $section));
        }
    }
}
