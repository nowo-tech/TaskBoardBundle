<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardQueryContext;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskPage;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

use function array_map;
use function count;
use function is_array;
use function mb_strtolower;

/**
 * Since 3.29.0 (Beacon review of the 3.29 contract, revision 1): the task tree never counts, returns or names what the
 * viewer cannot read. Each check of the revision has its test here.
 *
 * Boards: Website (`WEB`, alice's, in her scope), Hidden (`HID`, bob's, in her scope but refused by the bundle's read
 * check) and Elsewhere (`ELS`, alice's own, outside the scope the host gives for this page: another organisation).
 */
#[CoversClass(MultiBoardTaskList::class)]
#[CoversClass(DoctrineMultiBoardTaskQuery::class)]
#[CoversClass(MultiBoardQueryContext::class)]
#[CoversClass(MultiBoardTaskPage::class)]
#[CoversClass(MultiBoardTaskRow::class)]
final class MultiBoardHierarchyAccessTest extends MultiBoardTestCase
{
    private AppUser $alice;

    private AppUser $bob;

    private TaskBoard $web;

    private TaskBoard $hidden;

    private TaskBoard $elsewhere;

    private MultiBoardViewer $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alice     = $this->user('alice@example.com');
        $this->bob       = $this->user('bob@example.com');
        $this->web       = $this->board('Website', creator: $this->alice);
        $this->hidden    = $this->board('Hidden', creator: $this->bob);
        $this->elsewhere = $this->board('Elsewhere', creator: $this->alice);
        $this->web->setNumberPrefix('WEB');
        $this->hidden->setNumberPrefix('HID');
        $this->elsewhere->setNumberPrefix('ELS');
        $this->em->flush();
        $this->allow($this->alice, $this->web, $this->hidden);
        $this->viewer = new MultiBoardViewer((string) $this->alice->getId());
    }

    /**
     * Check 1: `subtaskCount`, `subtaskMatchCount`, `matchingChildIds` and `children()` cover the readable boards only.
     */
    public function testALegacyChildOnAnUnreadableBoardChangesNoCount(): void
    {
        $parent  = $this->make($this->web, 'Parent');
        $visible = $this->make($this->web, 'Visible child', ['parent' => $parent]);
        $before  = $this->snapshot($parent->getId());

        // Legacy data: sub-tasks of a readable parent on boards the viewer may not read, assigned to her and tagged.
        $this->make($this->hidden, 'Hidden child', ['parent' => $parent, 'assignees' => [$this->alice], 'tags' => ['list:Secret']]);
        $this->make($this->elsewhere, 'Elsewhere child', ['parent' => $parent, 'assignees' => [$this->alice], 'tags' => ['list:Secret']]);
        $this->make($this->web, 'Mine', ['assignees' => [$this->alice]]);
        $after = $this->snapshot($parent->getId());

        self::assertSame($before, $after);
        self::assertSame([1, 1, [$visible->getId()]], $after['all']);
        self::assertSame(['Visible child'], $after['children']);

        // Only the hidden children match "mine" below the parent: no context row, and they are not counted as matches.
        $mine = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(assigneeId: (string) $this->alice->getId()))->withTopLevelOnly(), 1, 10);
        self::assertSame(['Mine'], $this->titlesOf($mine->rows));
        self::assertSame([1, 1], [$mine->total, $mine->matchCount]);
        self::assertSame([], $this->hierarchy()->children($this->viewer, $parent->getId(), new MultiBoardTaskFilter(label: 'list:secret')));
        $tagged = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(label: 'list:secret'))->withTopLevelOnly(), 1, 10);
        self::assertSame([[], 0, 0], [$tagged->rows, $tagged->total, $tagged->matchCount]);
    }

    /**
     * Check 2: `labels()` reads the readable boards only, `contains` included.
     */
    public function testLabelsComeFromReadableBoardsOnly(): void
    {
        $this->make($this->hidden, 'Hidden', ['tags' => ['list:Secret']]);
        $this->make($this->elsewhere, 'Elsewhere', ['tags' => ['list:Secret', 'elsewhere']]);
        $this->make($this->web, 'One', ['tags' => ['list:Backend', 'Bug']]);
        $this->make($this->web, 'Two', ['tags' => ['LIST:backend', 'bug', 'design']]);
        $this->make($this->web, 'Done', ['tags' => ['archive-me'], 'completed' => true]);

        $labels = $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter());
        self::assertCount(3, $labels, 'merged case-insensitively, the done task left out by the default status');
        self::assertSame(['bug', 'design', 'list:backend'], array_map(mb_strtolower(...), $labels));
        self::assertSame([], $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL), 'secret'));
        self::assertSame([], $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL), 'elsewhere'));
        self::assertSame(['list:backend'], array_map(mb_strtolower(...), $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter(), 'BACK')));
        self::assertSame(['archive-me'], $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_DONE)));
        self::assertCount(1, $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter(), null, 1));
        // A board filter outside the readable scope is ignored, never widened.
        self::assertCount(3, $this->hierarchy()->labels($this->viewer, new MultiBoardTaskFilter(boardId: $this->hidden->getId())));
        self::assertSame([], $this->hierarchy()->labels(new MultiBoardViewer('999999'), new MultiBoardTaskFilter()));
    }

    /**
     * Check 3: the prefix of an unreadable board, an unknown prefix and a nonexistent number give the same empty result,
     * the same counts and the same number of queries.
     */
    public function testAnUnreadablePrefixLooksLikeANonexistentNumber(): void
    {
        $hiddenTask = $this->make($this->hidden, 'Hidden task');
        $this->make($this->elsewhere, 'Elsewhere task');
        $this->make($this->web, 'Web task');
        $number = (string) $hiddenTask->getNumber();

        foreach ([false, true] as $topLevelOnly) {
            $results = [];
            $queries = [];
            foreach (['HID-' . $number, 'ELS-' . $number, 'NOPE-' . $number, 'WEB-999999'] as $search) {
                $filter           = (new MultiBoardTaskFilter(search: $search))->withTopLevelOnly($topLevelOnly);
                $page             = null;
                $queries[$search] = $this->queries(function () use ($filter, &$page): void {
                    $page = $this->hierarchy()->page($this->viewer, $filter, 1, 10);
                });
                self::assertInstanceOf(MultiBoardTaskPage::class, $page);
                $results[$search] = [$page->rows, $page->total, $page->matchCount, $page->partial];
            }
            self::assertSame([[], 0, 0, false], $results['WEB-999999']);
            foreach ($results as $search => $result) {
                self::assertSame($results['WEB-999999'], $result, $search);
                self::assertSame($queries['WEB-999999'], $queries[$search], 'queries: ' . $search);
            }
        }
    }

    /**
     * Check 3, totals: `matchCount` and `total` never include unreadable rows, context parents included.
     */
    public function testTotalsNeverCountUnreadableRows(): void
    {
        $hiddenParent = $this->make($this->hidden, 'Hidden parent');
        $this->make($this->hidden, 'Hidden mine', ['assignees' => [$this->alice]]);
        $this->make($this->hidden, 'Hidden child mine', ['assignees' => [$this->alice], 'parent' => $hiddenParent]);
        $this->make($this->elsewhere, 'Elsewhere mine', ['assignees' => [$this->alice]]);
        $webParent = $this->make($this->web, 'Web parent');
        $this->make($this->web, 'Web child mine', ['assignees' => [$this->alice], 'parent' => $webParent]);

        $filter = new MultiBoardTaskFilter(assigneeId: (string) $this->alice->getId());
        $tree   = $this->hierarchy()->page($this->viewer, $filter->withTopLevelOnly(), 1, 10);
        self::assertSame(['Web parent'], $this->titlesOf($tree->rows));
        self::assertSame([1, 1], [$tree->total, $tree->matchCount]);

        $flat = $this->hierarchy()->page($this->viewer, $filter, 1, 10);
        self::assertSame(['Web child mine'], $this->titlesOf($flat->rows));
        self::assertSame([1, 1], [$flat->total, $flat->matchCount]);

        // A crafted board filter naming the hidden board is ignored: the readable scope, never the hidden board.
        $crafted = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(boardId: $this->hidden->getId(), assigneeId: (string) $this->alice->getId()))->withTopLevelOnly(), 1, 10);
        self::assertSame([1, 1], [$crafted->total, $crafted->matchCount]);
    }

    /**
     * `children()` of a parent outside the readable scope (another organisation, or refused by the bundle) gives `[]`
     * with the queries of a parent that does not exist.
     */
    public function testChildrenOfAnUnreadableParentLookLikeANonexistentOne(): void
    {
        $elsewhere = $this->make($this->elsewhere, 'Elsewhere parent');
        $this->make($this->elsewhere, 'Elsewhere child', ['parent' => $elsewhere]);
        $hidden = $this->make($this->hidden, 'Hidden parent');
        $this->make($this->hidden, 'Hidden child', ['parent' => $hidden]);
        $this->make($this->web, 'Web child', ['parent' => $hidden]);

        $counts = [];
        foreach (['elsewhere' => $elsewhere->getId(), 'hidden' => $hidden->getId(), 'none' => '00000000-0000-4000-8000-000000000000'] as $case => $parentId) {
            $children      = null;
            $counts[$case] = $this->queries(function () use ($parentId, &$children): void {
                $children = $this->hierarchy()->children($this->viewer, $parentId, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL));
            });
            self::assertSame([], $children, $case);
        }
        self::assertSame($counts['none'], $counts['elsewhere']);
        self::assertSame($counts['none'], $counts['hidden']);
    }

    /**
     * @return array{all: array{int, int, list<string>}, children: list<string>}
     */
    private function snapshot(string $parentId): array
    {
        $page = $this->hierarchy()->page($this->viewer, (new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL, sort: 'title'))->withTopLevelOnly(), 1, 10);
        $row  = null;
        foreach ($page->rows as $candidate) {
            $row = $candidate->taskId === $parentId ? $candidate : $row;
        }
        self::assertInstanceOf(MultiBoardTaskRow::class, $row);

        return [
            'all'      => [$row->subtaskCount, $row->subtaskMatchCount, $row->matchingChildIds],
            'children' => $this->titlesOf($this->hierarchy()->children($this->viewer, $parentId, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL))),
        ];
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

    /** The queries `$run` makes, every connection included (the entity manager cleared first, as a new request). */
    private function queries(callable $run): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();
        $run();
        $count = 0;
        foreach ($holder->getData() as $queries) {
            $count += is_array($queries) ? count($queries) : 0;
        }

        return $count;
    }
}
