<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Controller\TaskBoardMultiBoardController;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardBoard;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardQueryContext;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskPage;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use PHPUnit\Framework\Attributes\CoversClass;

use function array_map;
use function array_reverse;
use function array_slice;
use function iterator_to_array;
use function sort;
use function sprintf;
use function str_repeat;

use const SORT_STRING;

/**
 * Since 3.29.0 (Beacon spec 326 §1): the multi-board list as a task tree. `topLevelOnly` rows with context parents,
 * `children()` level by level, the counts, the pagination, the `column_type` and `assignee` sorts, the `<PREFIX>-<n>`
 * search and the `number` filter, and the parent id of a row whose parent the viewer cannot read.
 *
 * Boards: Website (`WEB`) and Mobile app (`APP`), alice's and in her scope; Hidden (`HID`), bob's, in her scope but
 * refused by the bundle's read check.
 */
#[CoversClass(MultiBoardTaskList::class)]
#[CoversClass(DoctrineMultiBoardTaskQuery::class)]
#[CoversClass(MultiBoardQueryContext::class)]
#[CoversClass(MultiBoardTaskFilter::class)]
#[CoversClass(MultiBoardTaskPage::class)]
#[CoversClass(MultiBoardTaskRow::class)]
#[CoversClass(MultiBoardBoard::class)]
#[CoversClass(ColumnTypes::class)]
#[CoversClass(TaskBoardMultiBoardController::class)]
final class MultiBoardHierarchyTest extends MultiBoardTestCase
{
    private AppUser $alice;

    private AppUser $bob;

    private TaskBoard $web;

    private TaskBoard $app;

    private TaskBoard $hidden;

    private MultiBoardViewer $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alice = $this->user('alice@example.com');
        $this->alice->setDisplayName('Alice Doe');
        $this->bob = $this->user('bob@example.com');
        $this->bob->setDisplayName('Bob Roe');
        $this->web    = $this->board('Website', ['To do', 'Doing', 'Done'], $this->alice);
        $this->app    = $this->board('Mobile app', ['Backlog', 'Doing', 'Done'], $this->alice);
        $this->hidden = $this->board('Hidden', creator: $this->bob);
        $this->web->setNumberPrefix('WEB');
        $this->app->setNumberPrefix('APP');
        $this->hidden->setNumberPrefix('HID');
        $this->em->flush();
        $this->allow($this->alice, $this->web, $this->app, $this->hidden);
        $this->viewer = new MultiBoardViewer((string) $this->alice->getId());
    }

    public function testTopLevelOnlyBringsTheParentsOfMatchingSubTasks(): void
    {
        $epic  = $this->make($this->web, 'Epic');
        $mine  = $this->make($this->web, 'Child mine', ['assignees' => [$this->alice], 'parent' => $epic]);
        $other = $this->make($this->web, 'Child other', ['assignees' => [$this->bob], 'parent' => $epic]);
        $this->make($this->web, 'Grandchild mine', ['assignees' => [$this->alice], 'parent' => $other]);
        $this->make($this->web, 'Standalone mine', ['assignees' => [$this->alice], 'due' => '2030-01-01']);
        $this->make($this->app, 'Not mine');

        $page = $this->hierarchy()->page($this->viewer, $this->mine()->withTopLevelOnly(), 1, 10);

        self::assertSame(['Standalone mine', 'Epic'], $this->titlesOf($page->rows));
        self::assertSame(2, $page->total, 'rows: one match and one context parent');
        self::assertSame(3, $page->matchCount, 'matches at any level: the standalone task, the child and the grandchild');
        $context = $this->rowOf($page->rows, 'Epic');
        self::assertFalse($context->matches);
        self::assertSame(2, $context->subtaskCount);
        self::assertSame(2, $context->subtaskMatchCount, 'the matching child and the child that leads to a match');
        self::assertSame($this->sorted([$mine->getId(), $other->getId()]), $context->matchingChildIds);
        self::assertNull($context->parentId);
        $match = $this->rowOf($page->rows, 'Standalone mine');
        self::assertTrue($match->matches);
        self::assertSame([0, 0, []], [$match->subtaskCount, $match->subtaskMatchCount, $match->matchingChildIds]);

        // Without topLevelOnly the list is the 2.13 list: every matching task is a row, the hierarchy fields keep their
        // defaults, and a readable parent keeps its id.
        $flat = $this->hierarchy()->page($this->viewer, $this->mine(), 1, 10);
        self::assertSame(3, $flat->total);
        self::assertSame(3, $flat->matchCount);
        self::assertSame($epic->getId(), $this->rowOf($flat->rows, 'Child mine')->parentId);
        self::assertTrue($this->rowOf($flat->rows, 'Child mine')->matches);
    }

    public function testEveryConditionButTheBoardMakesContextRows(): void
    {
        $done = $this->make($this->web, 'Done parent', ['completed' => true]);
        $this->make($this->web, 'Open child', ['parent' => $done]);

        // Q-MB-2: a done parent with an open sub-task shows under `status=open`, dimmed.
        $page = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter())->withTopLevelOnly(), 1, 10);
        self::assertSame(['Done parent'], $this->titlesOf($page->rows));
        self::assertFalse($page->rows[0]->matches);
        self::assertSame([1, 1], [$page->total, $page->matchCount]);

        // The board narrows the tree: the same parent is not offered on another board.
        $other = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(boardId: $this->app->getId()))->withTopLevelOnly(), 1, 10);
        self::assertSame([], $other->rows);
        self::assertSame([0, 0], [$other->total, $other->matchCount]);
    }

    public function testChildrenOpenTheTreeLevelByLevel(): void
    {
        $epic  = $this->make($this->web, 'Epic');
        $mine  = $this->make($this->web, 'Child mine', ['assignees' => [$this->alice], 'parent' => $epic]);
        $other = $this->make($this->web, 'Child other', ['assignees' => [$this->bob], 'parent' => $epic]);
        $grand = $this->make($this->web, 'Grandchild mine', ['assignees' => [$this->alice], 'parent' => $other]);
        $this->make($this->web, 'Child done', ['completed' => true, 'parent' => $epic]);

        $children = $this->hierarchy()->children($this->viewer, $epic->getId(), $this->mine());
        self::assertSame(['Child mine', 'Child other'], $this->sorted($this->titlesOf($children)));
        self::assertTrue($this->rowOf($children, 'Child mine')->matches);
        $path = $this->rowOf($children, 'Child other');
        self::assertFalse($path->matches);
        self::assertSame([1, 1, [$grand->getId()]], [$path->subtaskCount, $path->subtaskMatchCount, $path->matchingChildIds]);
        self::assertSame($epic->getId(), $path->parentId);

        self::assertSame(['Grandchild mine'], $this->titlesOf($this->hierarchy()->children($this->viewer, $other->getId(), $this->mine())));
        self::assertSame([], $this->hierarchy()->children($this->viewer, $mine->getId(), $this->mine()), 'no sub-task');

        // Q-MB-7: `status: all` and no other condition give every sub-task.
        $all = $this->hierarchy()->children($this->viewer, $epic->getId(), new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL, sort: 'title'));
        self::assertSame(['Child done', 'Child mine', 'Child other'], $this->titlesOf($all));
        foreach ($all as $row) {
            self::assertTrue($row->matches);
        }
        // The default status hides the done sub-task.
        self::assertSame(['Child mine', 'Child other'], $this->titlesOf($this->hierarchy()->children($this->viewer, $epic->getId(), new MultiBoardTaskFilter(sort: 'title'))));

        foreach (['', 'no-such-task', str_repeat('x', 65)] as $parentId) {
            self::assertSame([], $this->hierarchy()->children($this->viewer, $parentId, new MultiBoardTaskFilter()), $parentId);
        }
        self::assertSame([], $this->hierarchy()->children(new MultiBoardViewer((string) $this->bob->getId()), $epic->getId(), new MultiBoardTaskFilter()), 'a viewer without the board');
    }

    public function testTheTreePagesAndCountsItsRows(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            $parent = $this->make($i % 2 === 0 ? $this->web : $this->app, sprintf('Parent %02d', $i), ['due' => sprintf('2030-01-%02d', $i)]);
            $this->make($parent->getBoard(), sprintf('Child %02d', $i), ['assignees' => [$this->alice], 'parent' => $parent]);
        }
        $filter = $this->mine()->withTopLevelOnly();

        $first = $this->hierarchy()->page($this->viewer, $filter, 1, 5);
        self::assertSame(['Parent 01', 'Parent 02', 'Parent 03', 'Parent 04', 'Parent 05'], $this->titlesOf($first->rows));
        self::assertSame([12, 12], [$first->total, $first->matchCount]);

        $last = $this->hierarchy()->page($this->viewer, $filter, 3, 5);
        self::assertSame(['Parent 11', 'Parent 12'], $this->titlesOf($last->rows));

        $past = $this->hierarchy()->page($this->viewer, $filter, 99, 5);
        self::assertSame(3, $past->page, 'a page past the end is the last page');
        self::assertSame(['Parent 11', 'Parent 12'], $this->titlesOf($past->rows));
    }

    public function testALabelFilterFollowsTheTreeFromTheScan(): void
    {
        $epic = $this->make($this->web, 'Epic');
        $this->make($this->web, 'Tagged child', ['tags' => ['Backend'], 'parent' => $epic]);
        $this->make($this->web, 'Tagged top', ['tags' => ['backend']]);
        $this->make($this->web, 'Untagged');

        $page = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(label: 'BACKEND', sort: 'title'))->withTopLevelOnly(), 1, 10);

        self::assertSame(['Epic', 'Tagged top'], $this->titlesOf($page->rows));
        self::assertSame([2, 2], [$page->total, $page->matchCount]);
        self::assertFalse($this->rowOf($page->rows, 'Epic')->matches);
        self::assertSame(1, $this->rowOf($page->rows, 'Epic')->subtaskMatchCount);
        self::assertTrue($this->rowOf($page->rows, 'Tagged top')->matches);
        self::assertFalse($page->partial);

        $none = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(label: 'none-such'))->withTopLevelOnly(), 1, 10);
        self::assertSame([[], 0, 0], [$none->rows, $none->total, $none->matchCount]);
        self::assertSame(['Tagged child'], $this->titlesOf($this->hierarchy()->children($this->viewer, $epic->getId(), new MultiBoardTaskFilter(label: 'backend'))));
    }

    public function testThePathCapSaysPartial(): void
    {
        $epic = $this->make($this->web, 'Epic');
        $this->make($this->web, 'Child one', ['assignees' => [$this->alice], 'parent' => $epic]);
        $this->make($this->web, 'Child two', ['assignees' => [$this->alice], 'parent' => $epic]);
        $container = self::getContainer();
        $checker   = $container->get(TaskBoardResourceAccessChecker::class);
        $query     = $container->get(DoctrineMultiBoardTaskQuery::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::assertInstanceOf(DoctrineMultiBoardTaskQuery::class, $query);
        // One chain followed per page: the second matching sub-task is not, and the page says so.
        $capped = new MultiBoardTaskList($this->scope(), $checker, $query, $this->em, AppUser::class, maxPaths: 1);

        $page = $capped->page($this->viewer, $this->mine()->withTopLevelOnly(), 1, 10);
        self::assertSame(['Epic'], $this->titlesOf($page->rows));
        self::assertTrue($page->partial);
        self::assertSame(1, $page->rows[0]->subtaskMatchCount, 'the count is short, and partial says it');
        self::assertSame([1, 2], [$page->total, $page->matchCount]);

        $full = $this->hierarchy()->page($this->viewer, $this->mine()->withTopLevelOnly(), 1, 10);
        self::assertFalse($full->partial);
        self::assertSame(2, $full->rows[0]->subtaskMatchCount);
    }

    public function testTheColumnTypeOfEachRowAndItsSort(): void
    {
        $this->web->getColumns()->get(0)?->setColor('#ff0000');
        // A typed board: Backlog says `done`; its other columns, without a type, are `custom`.
        $this->app->getColumns()->get(0)?->setType(ColumnType::Done);
        $this->em->flush();
        $this->make($this->web, 'W open');
        $this->make($this->web, 'W custom', ['column' => 1]);
        $this->make($this->web, 'W closed', ['column' => 2]);
        $this->make($this->app, 'A done');
        $this->make($this->app, 'A custom', ['column' => 2]);
        $loose = $this->make($this->web, 'Loose');
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET column_id = NULL WHERE id = ?', [$loose->getId()]);

        $asc = $this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(sort: 'column_type', direction: 'asc'), 1, 10)->rows;
        self::assertSame('W open', $asc[0]->title);
        self::assertSame(['A custom', 'W custom'], $this->sorted([$asc[1]->title, $asc[2]->title]));
        self::assertSame(['A done', 'W closed', 'Loose'], [$asc[3]->title, $asc[4]->title, $asc[5]->title]);

        $desc = $this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(sort: 'column_type', direction: 'desc'), 1, 10)->rows;
        self::assertSame(['W closed', 'A done'], [$desc[0]->title, $desc[1]->title]);
        self::assertSame(['W open', 'Loose'], [$desc[4]->title, $desc[5]->title], 'no column sorts last both ways');

        $types = [];
        foreach ($asc as $row) {
            $types[$row->title] = $row->columnType;
        }
        self::assertSame(['W open' => ColumnType::Open, 'W custom' => ColumnType::Custom, 'W closed' => ColumnType::Closed, 'A done' => ColumnType::Done, 'A custom' => ColumnType::Custom, 'Loose' => null], [
            'W open'   => $types['W open'],
            'W custom' => $types['W custom'],
            'W closed' => $types['W closed'],
            'A done'   => $types['A done'],
            'A custom' => $types['A custom'],
            'Loose'    => $types['Loose'],
        ]);
        self::assertSame('#ff0000', $this->rowOf($asc, 'W open')->columnColor);
        self::assertNull($this->rowOf($asc, 'W custom')->columnColor);

        // Q-MB-12: the export carries the column type and colour too, in the list's order.
        $export = $this->hierarchy()->export($this->viewer, new MultiBoardTaskFilter(sort: 'column_type'), 10);
        self::assertNotNull($export);
        $rows = iterator_to_array($export->rows(), false);
        self::assertSame('W open', $rows[0]->title);
        self::assertSame([ColumnType::Open, '#ff0000'], [$rows[0]->columnType, $rows[0]->columnColor]);

        // The bundle's page accepts the sort from the URL.
        $this->login($this->alice);
        $this->get('sort=column_type');
        self::assertResponseIsSuccessful();
        self::assertSame('W open', $this->titles()[0]);
    }

    public function testTheAssigneeSortFollowsTheFirstAssigneeAndPutsUnassignedLast(): void
    {
        $carol = $this->user('carol@example.com');
        $carol->setDisplayName('Carol Poe');
        $this->em->flush();
        $this->make($this->web, 'T carol', ['assignees' => [$carol]]);
        $this->make($this->web, 'T none');
        $this->make($this->app, 'T alice', ['assignees' => [$this->alice]]);
        $this->make($this->web, 'T bob', ['assignees' => [$this->bob]]);
        $this->make($this->app, 'T pair', ['assignees' => [$this->bob, $this->alice]]);

        foreach (['asc', 'desc'] as $direction) {
            $rows = $this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(sort: 'assignee', direction: $direction), 1, 10)->rows;
            self::assertCount(5, $rows);
            self::assertSame('T none', $rows[4]->title, $direction . ': unassigned last');
            // The key is the first assignee the row lists (the member order of every list).
            $keys   = array_map(static fn (MultiBoardTaskRow $row): string => $row->assignees[0]->label ?? '', array_slice($rows, 0, 4));
            $sorted = $keys;
            sort($sorted, SORT_STRING);
            self::assertSame($direction === 'asc' ? $sorted : array_reverse($sorted), $keys, $direction);
        }

        $this->login($this->alice);
        $this->get('sort=assignee&dir=desc');
        self::assertResponseIsSuccessful();
        self::assertSame('T none', $this->titles()[4]);
        self::assertSelectorExists('a[href*="sort=assignee"]');
    }

    public function testATaskCodeInTheSearchAndTheNumberFilter(): void
    {
        $web = $this->make($this->web, 'Web task');
        $app = $this->make($this->app, 'App task');
        $this->make($this->hidden, 'Hidden task');
        // Numbers are per board here (no tenant key): each board's first task is 1.
        self::assertSame($web->getNumber(), $app->getNumber());
        $number = (string) $web->getNumber();

        foreach (['WEB-' . $number => ['Web task'], 'web-' . $number => ['Web task'], 'APP-' . $number => ['App task'], 'HID-' . $number => [], 'WEB-999999' => [], 'NOPE-' . $number => []] as $search => $titles) {
            $page = $this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(search: $search), 1, 10);
            self::assertSame($titles, $this->titlesOf($page->rows), $search);
            $tree = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(search: $search))->withTopLevelOnly(), 1, 10);
            self::assertSame($titles, $this->titlesOf($tree->rows), 'tree: ' . $search);
        }

        self::assertSame(['App task'], $this->titlesOf($this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(boardId: $this->app->getId(), number: (int) $number), 1, 10)->rows));
        self::assertSame(['App task', 'Web task'], $this->sorted($this->titlesOf($this->hierarchy()->page($this->viewer, MultiBoardTaskFilter::fromQuery(['number' => $number]), 1, 10)->rows)));
        self::assertSame('WEB', $this->hierarchy()->boards($this->viewer)[0]->numberPrefix);

        $this->login($this->alice);
        $this->get('q=WEB-' . $number);
        self::assertSame(['Web task'], $this->titles());
    }

    public function testAParentTheViewerCannotReadIsNeverNamed(): void
    {
        $secret = $this->make($this->hidden, 'Secret parent');
        $this->make($this->web, 'Visible child', ['parent' => $secret]);
        $readable = $this->make($this->web, 'Web parent');
        $this->make($this->web, 'Web child', ['parent' => $readable]);
        $archived = $this->make($this->web, 'Archived parent');
        $this->make($this->web, 'Orphan child', ['parent' => $archived]);
        $archived->archive();
        $this->em->flush();

        $flat = $this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(sort: 'title'), 1, 10);
        self::assertSame(['Orphan child', 'Visible child', 'Web child', 'Web parent'], $this->titlesOf($flat->rows));
        self::assertNull($this->rowOf($flat->rows, 'Visible child')->parentId);
        self::assertNull($this->rowOf($flat->rows, 'Orphan child')->parentId);
        self::assertSame($readable->getId(), $this->rowOf($flat->rows, 'Web child')->parentId);

        // The child of an unreadable (or archived) parent is promoted to top level; its parent is never a context row.
        $tree = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(sort: 'title'))->withTopLevelOnly(), 1, 10);
        self::assertSame(['Orphan child', 'Visible child', 'Web parent'], $this->titlesOf($tree->rows));
        self::assertSame([], $this->hierarchy()->children($this->viewer, $secret->getId(), new MultiBoardTaskFilter()));

        $this->login($this->alice);
        $content = $this->get();
        self::assertStringNotContainsString($secret->getId(), $content);
        self::assertStringNotContainsString('Secret parent', $content);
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
