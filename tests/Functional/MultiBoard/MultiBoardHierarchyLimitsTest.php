<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardQueryContext;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskChildren;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskHierarchyInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskPage;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

use function array_map;
use function count;
use function max;
use function sort;
use function sprintf;

use const SORT_STRING;

/**
 * Since 3.30.0 (audit ZQP follow-ups of the 3.29 tree): a match deeper than the tree follows sets `partial` (L1);
 * `childrenPage()` says when a cap cut the sub-tasks (L2); the tree queries check an ancestor's board against its child's
 * board and the cross-board parents' boards instead of binding the board list once per level, so 2000 boards at depth 10
 * stay under SQLite's 32766 parameters (L3), with the same visibility rules.
 */
#[CoversClass(MultiBoardTaskList::class)]
#[CoversClass(DoctrineMultiBoardTaskQuery::class)]
#[CoversClass(MultiBoardQueryContext::class)]
#[CoversClass(MultiBoardTaskChildren::class)]
final class MultiBoardHierarchyLimitsTest extends MultiBoardTestCase
{
    /** SQLite's default `SQLITE_MAX_VARIABLE_NUMBER` since 3.32. */
    private const SQLITE_MAX_PARAMETERS = 32766;

    private AppUser $alice;

    private AppUser $bob;

    private TaskBoard $web;

    private TaskBoard $app;

    private TaskBoard $hidden;

    private MultiBoardViewer $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alice  = $this->user('alice@example.com');
        $this->bob    = $this->user('bob@example.com');
        $this->web    = $this->board('Website', creator: $this->alice);
        $this->app    = $this->board('Mobile app', creator: $this->alice);
        $this->hidden = $this->board('Hidden', creator: $this->bob);
        $this->allow($this->alice, $this->web, $this->app, $this->hidden);
        $this->viewer = new MultiBoardViewer((string) $this->alice->getId());
    }

    public function testAMatchDeeperThanTheTreeSetsPartial(): void
    {
        // Top > Level 1 > Level 2 > Level 3: with depth 2, a match on level 2 is followed, one on level 3 is not.
        $top    = $this->make($this->web, 'Top');
        $level1 = $this->make($this->web, 'Level 1', ['parent' => $top]);
        $level2 = $this->make($this->web, 'Level 2', ['parent' => $level1, 'tags' => ['near']]);
        $this->make($this->web, 'Level 3', ['parent' => $level2, 'assignees' => [$this->alice], 'tags' => ['deep']]);
        $tree = $this->list(depth: 2);

        $near = $tree->page($this->viewer, (new MultiBoardTaskFilter(search: 'Level 2'))->withTopLevelOnly(), 1, 10);
        self::assertSame([['Top'], 1, 1, false], [$this->titlesOf($near->rows), $near->total, $near->matchCount, $near->partial]);

        $deep = $tree->page($this->viewer, $this->mine()->withTopLevelOnly(), 1, 10);
        self::assertSame([[], 0, 1, true], [$this->titlesOf($deep->rows), $deep->total, $deep->matchCount, $deep->partial], 'the match is counted, its top is not found, and partial says so');

        // The same through the label scan.
        $label = $tree->page($this->viewer, (new MultiBoardTaskFilter(label: 'deep'))->withTopLevelOnly(), 1, 10);
        self::assertSame([0, 1, true], [$label->total, $label->matchCount, $label->partial]);
        self::assertFalse($tree->page($this->viewer, (new MultiBoardTaskFilter(label: 'near'))->withTopLevelOnly(), 1, 10)->partial);

        // Deep enough (the default depth 7): no longer partial.
        $default = $this->hierarchy()->page($this->viewer, $this->mine()->withTopLevelOnly(), 1, 10);
        self::assertSame([['Top'], false], [$this->titlesOf($default->rows), $default->partial]);

        // No match at all: nothing deep to look for.
        self::assertFalse($tree->page($this->viewer, (new MultiBoardTaskFilter(search: 'none-such'))->withTopLevelOnly(), 1, 10)->partial);
    }

    public function testADeepChainThroughAnUnreadableParentIsNotDeep(): void
    {
        // Hidden parent > Child (readable) > Grandchild > Great-grandchild (match): the chain stops at the hidden parent,
        // so the readable child is top level and the match is two levels down: within depth 2.
        $secret = $this->make($this->hidden, 'Secret');
        $child  = $this->make($this->web, 'Child', ['parent' => $secret]);
        $grand  = $this->make($this->web, 'Grandchild', ['parent' => $child]);
        $this->make($this->web, 'Great-grandchild', ['parent' => $grand, 'assignees' => [$this->alice]]);

        $page = $this->list(depth: 2)->page($this->viewer, $this->mine()->withTopLevelOnly(), 1, 10);
        self::assertSame([['Child'], false], [$this->titlesOf($page->rows), $page->partial]);
        self::assertNull($page->rows[0]->parentId);
    }

    public function testChildrenPageSaysWhenACapCutTheList(): void
    {
        $epic = $this->make($this->web, 'Epic');
        $this->make($this->web, 'Child one', ['assignees' => [$this->alice], 'parent' => $epic]);
        $this->make($this->web, 'Child two', ['assignees' => [$this->alice], 'parent' => $epic]);

        $full = $this->hierarchy()->childrenPage($this->viewer, $epic->getId(), $this->mine());
        self::assertSame([['Child one', 'Child two'], false], [$this->sorted($this->titlesOf($full->rows)), $full->capped]);
        self::assertEquals($full->rows, $this->hierarchy()->children($this->viewer, $epic->getId(), $this->mine()));

        // One chain followed: the second sub-task is missing, and capped says so.
        $capped = $this->list(maxPaths: 1)->childrenPage($this->viewer, $epic->getId(), $this->mine());
        self::assertCount(1, $capped->rows);
        self::assertTrue($capped->capped);

        foreach (['', 'no-such-task'] as $parentId) {
            $none = $this->hierarchy()->childrenPage($this->viewer, $parentId, $this->mine());
            self::assertSame([[], false], [$none->rows, $none->capped], $parentId);
        }
        $nobody = $this->hierarchy()->childrenPage(new MultiBoardViewer((string) $this->bob->getId()), $epic->getId(), $this->mine());
        self::assertSame([[], false], [$nobody->rows, $nobody->capped]);
        $label = $this->hierarchy()->childrenPage($this->viewer, $epic->getId(), new MultiBoardTaskFilter(label: 'none-such'));
        self::assertSame([[], false], [$label->rows, $label->capped]);
    }

    public function testChildrenPageSaysWhenTheLabelScanStopped(): void
    {
        $epic = $this->make($this->web, 'Epic');
        $this->make($this->web, 'Child one', ['parent' => $epic, 'tags' => ['ui']]);
        $this->make($this->web, 'Child two', ['parent' => $epic, 'tags' => ['ui']]);

        $full = $this->list()->childrenPage($this->viewer, $epic->getId(), new MultiBoardTaskFilter(label: 'ui'));
        self::assertSame([['Child one', 'Child two'], false], [$this->sorted($this->titlesOf($full->rows)), $full->capped]);

        // The scan reads one task of three: what it found is shown, and capped says the list may be short.
        $short = $this->list(scanMaxRows: 1)->childrenPage($this->viewer, $epic->getId(), new MultiBoardTaskFilter(label: 'ui'));
        self::assertTrue($short->capped);
        self::assertLessThanOrEqual(1, count($short->rows));

        // No match in what was read: still no rows, but capped, since the scan stopped.
        $none = $this->list(scanMaxRows: 1)->childrenPage($this->viewer, $epic->getId(), new MultiBoardTaskFilter(label: 'none-such'));
        self::assertSame([[], true], [$none->rows, $none->capped]);
    }

    public function testChildrenPageIsCappedPastFiveHundredSubTasks(): void
    {
        $epic = $this->make($this->web, 'Epic');
        $epic = $this->em->find(Task::class, $epic->getId());
        self::assertInstanceOf(Task::class, $epic);
        $board = $epic->getBoard();
        for ($i = 0; $i <= MultiBoardTaskHierarchyInterface::MAX_CHILDREN; ++$i) {
            $this->em->persist(new Task(board: $board, title: sprintf('Child %03d', $i), creator: $board->getCreator(), column: $board->getColumns()->first() ?: null, parent: $epic));
        }
        $this->em->flush();

        $page = $this->hierarchy()->childrenPage($this->viewer, $epic->getId(), new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL));
        self::assertCount(MultiBoardTaskHierarchyInterface::MAX_CHILDREN, $page->rows);
        self::assertTrue($page->capped);
    }

    public function testCrossBoardParentsKeepTheirPlaceInTheTree(): void
    {
        // Website epic > Mobile story > Website task (match): one chain over two readable boards.
        $epic  = $this->make($this->web, 'Epic');
        $story = $this->make($this->app, 'Story', ['parent' => $epic]);
        $task  = $this->make($this->web, 'Task', ['parent' => $story, 'assignees' => [$this->alice]]);
        // A readable child of a hidden parent is top level.
        $secret = $this->make($this->hidden, 'Secret');
        $this->make($this->app, 'Orphan', ['parent' => $secret, 'assignees' => [$this->alice]]);

        $page = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(assigneeId: (string) $this->alice->getId(), sort: 'title'))->withTopLevelOnly(), 1, 10);
        self::assertSame(['Epic', 'Orphan'], $this->titlesOf($page->rows));
        self::assertNull($this->rowOf($page->rows, 'Orphan')->parentId);
        self::assertSame([1, [$story->getId()]], [$this->rowOf($page->rows, 'Epic')->subtaskMatchCount, $this->rowOf($page->rows, 'Epic')->matchingChildIds]);

        $children = $this->hierarchy()->children($this->viewer, $epic->getId(), $this->mine());
        self::assertSame(['Story'], $this->titlesOf($children));
        self::assertSame($epic->getId(), $children[0]->parentId, 'a parent on another readable board is named');
        $grand = $this->hierarchy()->children($this->viewer, $story->getId(), $this->mine());
        self::assertSame([['Task'], $story->getId()], [$this->titlesOf($grand), $grand[0]->parentId]);

        // Narrowed to the Website board, the task's parent is on another board of the list: the task is top level there.
        $narrow = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(boardId: $this->web->getId(), assigneeId: (string) $this->alice->getId()))->withTopLevelOnly(), 1, 10);
        self::assertSame(['Task'], $this->titlesOf($narrow->rows));
        self::assertSame($story->getId(), $narrow->rows[0]->parentId);
        self::assertSame($task->getId(), $narrow->rows[0]->taskId);
    }

    public function testTwoThousandBoardsAtDepthTenStayUnderTheSqliteParameterLimit(): void
    {
        $boards = [$this->web, $this->app];
        $owner  = $this->em->find(AppUser::class, $this->alice->getId());
        for ($i = 0; $i < 1998; ++$i) {
            $board = new TaskBoard(sprintf('Bulk %04d', $i), sprintf('bulk-%04d', $i), $owner);
            $board->addColumn(new BoardColumn($board, 'To do', 0));
            $this->em->persist($board);
            $boards[] = $board;
            if ($i % 250 === 249) {
                $this->em->flush();
            }
        }
        $this->em->flush();
        // A chain over two boards, so the cross-board list is not empty.
        $epic = $this->make($this->web, 'Epic');
        $this->make($this->app, 'Story', ['parent' => $epic, 'tags' => ['list:Backend'], 'assignees' => [$this->alice]]);
        $this->allow($this->alice, ...$boards);
        $tree = $this->list(depth: 10, maxBoards: 2000);

        // Counted from the queries themselves: a SQLite built with a higher limit (Alpine's) would not fail.
        $page = $this->mostParameters(fn (): mixed => $tree->page($this->viewer, (new MultiBoardTaskFilter(label: 'list:backend', sort: 'column_type'))->withTopLevelOnly(), 1, 25), $most);
        self::assertInstanceOf(MultiBoardTaskPage::class, $page);
        self::assertSame([['Epic'], 1, 1, false], [$this->titlesOf($page->rows), $page->total, $page->matchCount, $page->partial]);
        self::assertCount(2000, $page->boards);
        self::assertLessThan(self::SQLITE_MAX_PARAMETERS, $most);
        // 3.29.0 bound the 2000 board ids once per ancestor level (30 003 here); now twice, plus the column ids of the sort
        // (6015 measured).
        self::assertLessThanOrEqual(5 * 2000, $most);

        $search = $this->mostParameters(fn (): mixed => $tree->page($this->viewer, (new MultiBoardTaskFilter(search: 'Story', sort: 'assignee'))->withTopLevelOnly(), 1, 25), $most);
        self::assertInstanceOf(MultiBoardTaskPage::class, $search);
        self::assertSame(['Epic'], $this->titlesOf($search->rows));
        self::assertLessThanOrEqual(5 * 2000, $most);

        $children = $this->mostParameters(fn (): mixed => $tree->childrenPage($this->viewer, $epic->getId(), new MultiBoardTaskFilter(label: 'list:backend', sort: 'column_type')), $most);
        self::assertInstanceOf(MultiBoardTaskChildren::class, $children);
        self::assertSame(['Story'], $this->titlesOf($children->rows));
        self::assertLessThanOrEqual(5 * 2000, $most);
    }

    /**
     * Runs `$run` and sets `$most` to the most parameters one of its queries bound (an array parameter counts each value).
     */
    private function mostParameters(callable $run, ?int &$most): mixed
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $holder->reset();
        $result = $run();
        $most   = 0;
        foreach ($holder->getData() as $queries) {
            foreach ($queries as $query) {
                $most = max($most, count($query['params'] ?? []));
            }
        }

        return $result;
    }

    private function list(int $depth = MultiBoardQueryContext::DEFAULT_DEPTH, int $maxPaths = MultiBoardQueryContext::MAX_PATHS, int $maxBoards = 500, int $scanMaxRows = 10000): MultiBoardTaskList
    {
        $container = self::getContainer();
        $checker   = $container->get(TaskBoardResourceAccessChecker::class);
        $query     = $container->get(DoctrineMultiBoardTaskQuery::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::assertInstanceOf(DoctrineMultiBoardTaskQuery::class, $query);

        return new MultiBoardTaskList($this->scope(), $checker, $query, $this->em, AppUser::class, maxBoards: $maxBoards, scanMaxRows: $scanMaxRows, maxSubtaskDepth: $depth, maxPaths: $maxPaths);
    }

    private function mine(): MultiBoardTaskFilter
    {
        return new MultiBoardTaskFilter(assigneeId: (string) $this->alice->getId());
    }

    /**
     * @param list<MultiBoardTaskRow> $rows
     *
     * @return list<string>
     */
    private function titlesOf(array $rows): array
    {
        return array_map(static fn (MultiBoardTaskRow $row): string => $row->title, $rows);
    }

    /**
     * @param list<MultiBoardTaskRow> $rows
     */
    private function rowOf(array $rows, string $title): MultiBoardTaskRow
    {
        foreach ($rows as $row) {
            if ($row->title === $title) {
                return $row;
            }
        }
        self::fail('No row ' . $title);
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values, SORT_STRING);

        return $values;
    }
}
