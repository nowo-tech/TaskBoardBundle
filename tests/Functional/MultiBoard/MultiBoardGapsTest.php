<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardLabelFacet;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardLabelFacetInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskListInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

use function array_map;
use function count;
use function is_array;
use function iterator_to_array;
use function ksort;
use function mb_strtolower;
use function sprintf;

/**
 * Since 3.32.0 (Beacon spec 326 B, contract 3.31 gaps revision 1): G2, a flat `page()` fills `subtaskCount` and
 * `hierarchyFilled`; G6, `labelFacet()` says when its labels may be short (`partial`) and how many tasks it read.
 *
 * Boards: Website (alice's, in her scope), Hidden (bob's, in her scope but refused by the bundle's read check) and
 * Elsewhere (alice's own, outside the scope the host gives for this page).
 */
#[CoversClass(MultiBoardTaskList::class)]
#[CoversClass(DoctrineMultiBoardTaskQuery::class)]
#[CoversClass(MultiBoardLabelFacet::class)]
#[CoversClass(MultiBoardTaskRow::class)]
final class MultiBoardGapsTest extends MultiBoardTestCase
{
    private AppUser $alice;

    private TaskBoard $web;

    private TaskBoard $hidden;

    private TaskBoard $elsewhere;

    private MultiBoardViewer $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alice     = $this->user('alice@example.com');
        $bob             = $this->user('bob@example.com');
        $this->web       = $this->board('Website', creator: $this->alice);
        $this->hidden    = $this->board('Hidden', creator: $bob);
        $this->elsewhere = $this->board('Elsewhere', creator: $this->alice);
        $this->allow($this->alice, $this->web, $this->hidden);
        $this->viewer = new MultiBoardViewer((string) $this->alice->getId());
    }

    public function testTheBundleListImplementsTheLabelFacetPort(): void
    {
        self::assertInstanceOf(MultiBoardLabelFacetInterface::class, self::getContainer()->get(MultiBoardTaskListInterface::class));
    }

    public function testAFlatPageCountsSubTasksAsTheTreeDoes(): void
    {
        $parent = $this->make($this->web, 'Parent', ['tags' => ['epic']]);
        $child  = $this->make($this->web, 'Child', ['parent' => $parent, 'tags' => ['epic']]);
        $this->make($this->web, 'Second child', ['parent' => $parent, 'completed' => true]);
        $this->make($this->web, 'Grandchild', ['parent' => $child]);
        $this->make($this->web, 'Loose', ['tags' => ['epic']]);
        // Legacy data: sub-tasks of a readable parent on boards the viewer may not read never count.
        $this->make($this->hidden, 'Hidden child', ['parent' => $parent]);
        $this->make($this->elsewhere, 'Elsewhere child', ['parent' => $parent]);

        $all  = new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL, sort: 'title');
        $flat = $this->counts($this->hierarchy()->page($this->viewer, $all, 1, 10)->rows);
        self::assertSame(['Child' => [1, true], 'Grandchild' => [0, true], 'Loose' => [0, true], 'Parent' => [2, true], 'Second child' => [0, true]], $flat);

        // The tree gives the same counts for the rows both show.
        $tree = $this->counts($this->hierarchy()->page($this->viewer, $all->withTopLevelOnly(), 1, 10)->rows);
        self::assertSame(['Loose' => [0, true], 'Parent' => [2, true]], $tree);
        self::assertSame(['Child' => [1, true], 'Second child' => [0, true]], $this->counts($this->hierarchy()->children($this->viewer, $parent->getId(), $all)));

        // Outside tree mode the other hierarchy fields keep their defaults.
        foreach ($this->hierarchy()->page($this->viewer, $all, 1, 10)->rows as $row) {
            self::assertSame([0, true, []], [$row->subtaskMatchCount, $row->matches, $row->matchingChildIds], $row->title);
        }

        // A label filter (the scanned page) counts too; the counts cover every live sub-task, not only the matching ones.
        $tagged = $this->counts($this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL, label: 'EPIC', sort: 'title'), 1, 10)->rows);
        self::assertSame(['Child' => [1, true], 'Loose' => [0, true], 'Parent' => [2, true]], $tagged);

        // The export does not compute them: hierarchyFilled stays false, so its zeros are "not computed".
        $export = $this->hierarchy()->export($this->viewer, $all);
        self::assertNotNull($export);
        foreach (iterator_to_array($export->rows(), false) as $row) {
            self::assertSame([0, false], [$row->subtaskCount, $row->hierarchyFilled], $row->title);
        }

        // An empty page computes nothing.
        $empty = $this->hierarchy()->page($this->viewer, new MultiBoardTaskFilter(search: 'none such'), 1, 10);
        self::assertSame([[], 0], [$empty->rows, $empty->total]);
    }

    public function testAFlatPageAddsOneGroupedQuery(): void
    {
        for ($i = 0; $i < 30; ++$i) {
            $parent = $this->make($this->web, sprintf('Parent %02d', $i));
            $this->make($this->web, sprintf('Child %02d', $i), ['parent' => $parent]);
        }
        $filter = new MultiBoardTaskFilter(sort: 'title');

        $short = $this->queries(fn (): mixed => $this->hierarchy()->page($this->viewer, $filter, 1, 5));
        $long  = $this->queries(fn (): mixed => $this->hierarchy()->page($this->viewer, $filter, 1, 50));
        self::assertSame($short, $long, 'one grouped count whatever the page holds');
    }

    public function testTheLabelFacetIsTheLabelsWithTheirScan(): void
    {
        $this->make($this->hidden, 'Hidden', ['tags' => ['list:Secret']]);
        $this->make($this->elsewhere, 'Elsewhere', ['tags' => ['list:Secret', 'elsewhere']]);
        $this->make($this->web, 'One', ['tags' => ['list:Backend', 'Bug']]);
        $this->make($this->web, 'Two', ['tags' => ['LIST:backend', 'bug', 'design']]);
        $this->make($this->web, 'Done', ['tags' => ['archive-me'], 'completed' => true]);
        $facets = $this->facets();

        $facet = $facets->labelFacet($this->viewer, new MultiBoardTaskFilter());
        self::assertSame(['bug', 'design', 'list:backend'], array_map(mb_strtolower(...), $facet->labels));
        self::assertSame([false, 2], [$facet->partial, $facet->scanned], 'the readable open tasks only');
        self::assertSame($facet->labels, $facets->labels($this->viewer, new MultiBoardTaskFilter()), 'labels() unchanged');

        // Labels of unreadable boards never appear, with contains or not, and are not counted as scanned.
        $all = $facets->labelFacet($this->viewer, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL));
        self::assertSame(['archive-me', 'bug', 'design', 'list:backend'], array_map(mb_strtolower(...), $all->labels));
        self::assertSame(3, $all->scanned);
        foreach (['secret', 'elsewhere'] as $contains) {
            $none = $facets->labelFacet($this->viewer, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL), $contains);
            self::assertSame([[], false, 3], [$none->labels, $none->partial, $none->scanned], $contains);
        }
        self::assertSame(['list:backend'], array_map(mb_strtolower(...), $facets->labelFacet($this->viewer, new MultiBoardTaskFilter(), 'BACK')->labels));

        // The limit cut the list: partial.
        $cut = $facets->labelFacet($this->viewer, new MultiBoardTaskFilter(), null, 2);
        self::assertSame([['bug', 'design'], true, 2], [array_map(mb_strtolower(...), $cut->labels), $cut->partial, $cut->scanned]);
        $exact = $facets->labelFacet($this->viewer, new MultiBoardTaskFilter(), null, 3);
        self::assertFalse($exact->partial, 'as many labels as the limit: not cut');

        // No readable board: empty, not partial.
        $nobody = $facets->labelFacet(new MultiBoardViewer('999999'), new MultiBoardTaskFilter());
        self::assertSame([[], false, 0], [$nobody->labels, $nobody->partial, $nobody->scanned]);
    }

    public function testTheLabelFacetSaysWhenTheScanStopped(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->make($this->web, 'Task ' . $i, ['tags' => ['tag-' . $i]]);
        }
        // Unreadable tasks past the scan never make it partial.
        $this->make($this->hidden, 'Hidden', ['tags' => ['secret']]);
        $this->make($this->elsewhere, 'Elsewhere', ['tags' => ['secret']]);

        $stopped = $this->list(3)->labelFacet($this->viewer, new MultiBoardTaskFilter());
        self::assertSame([true, 3], [$stopped->partial, $stopped->scanned]);
        self::assertCount(3, $stopped->labels);

        $exact = $this->list(5)->labelFacet($this->viewer, new MultiBoardTaskFilter());
        self::assertSame([false, 5], [$exact->partial, $exact->scanned], 'every matching task read: not partial');
        self::assertCount(5, $exact->labels);

        // Several batches: the last one asks for one task more.
        $batches = $this->list(MultiBoardTaskList::BATCH + 2)->labelFacet($this->viewer, new MultiBoardTaskFilter());
        self::assertSame([false, 5], [$batches->partial, $batches->scanned]);
    }

    /**
     * @param list<MultiBoardTaskRow> $rows
     *
     * @return array<string, array{int, bool}>
     */
    private function counts(array $rows): array
    {
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->title] = [$row->subtaskCount, $row->hierarchyFilled];
        }
        ksort($counts);

        return $counts;
    }

    private function facets(): MultiBoardLabelFacetInterface
    {
        $tasks = self::getContainer()->get(MultiBoardLabelFacetInterface::class);
        self::assertInstanceOf(MultiBoardLabelFacetInterface::class, $tasks);

        return $tasks;
    }

    private function list(int $scanMaxRows): MultiBoardTaskList
    {
        $container = self::getContainer();
        $checker   = $container->get(TaskBoardResourceAccessChecker::class);
        $query     = $container->get(DoctrineMultiBoardTaskQuery::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::assertInstanceOf(DoctrineMultiBoardTaskQuery::class, $query);

        return new MultiBoardTaskList($this->scope(), $checker, $query, $this->em, AppUser::class, scanMaxRows: $scanMaxRows);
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
