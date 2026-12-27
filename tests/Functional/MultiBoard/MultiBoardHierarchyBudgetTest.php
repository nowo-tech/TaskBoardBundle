<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardLabelFacetInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

use function array_slice;
use function count;
use function fwrite;
use function is_array;
use function sprintf;

use const STDERR;

/**
 * Since 3.29.0 (Beacon spec 326 §1): the task tree costs a fixed number of queries. Each call is measured with 1, 10 and
 * 50 boards in the viewer's scope, every board holding parents, sub-tasks and grandchildren: the count must not change
 * with the scope, and stays within the budget (every query of the call counted, the provider's and the user's
 * included).
 */
#[CoversClass(MultiBoardTaskList::class)]
#[CoversClass(DoctrineMultiBoardTaskQuery::class)]
final class MultiBoardHierarchyBudgetTest extends MultiBoardTestCase
{
    /**
     * The most queries one call of the tree may make, whatever the scope or the page holds (measured: 14 in 3.29.0; 16
     * since 3.30.0, which adds the cross-board parents' boards, audit ZQP-L3, and the deep-match check, ZQP-L1). Since
     * 3.32.0 a flat page adds one grouped sub-task count (G2) and stays within it.
     */
    private const BUDGET = 16;

    private AppUser $alice;

    /** @var list<TaskBoard> */
    private array $boards = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->alice = $this->user('alice@example.com');
        $bob         = $this->user('bob@example.com');
        for ($i = 0; $i < 50; ++$i) {
            $board          = $this->board(sprintf('Board %02d', $i), creator: $this->alice);
            $this->boards[] = $board;
            $parent         = $this->make($board, 'Parent ' . $i, ['tags' => ['epic']]);
            $child          = $this->make($board, 'Child ' . $i, ['parent' => $parent, 'assignees' => [$bob], 'tags' => ['list:Backend']]);
            $this->make($board, 'Grandchild ' . $i, ['parent' => $child, 'assignees' => [$this->alice], 'tags' => ['list:Backend']]);
            $this->make($board, 'Loose ' . $i, ['assignees' => [$this->alice, $bob]]);
        }
    }

    public function testTheTreeCostsTheSameQueriesFor1And10And50Boards(): void
    {
        $mine   = new MultiBoardTaskFilter(assigneeId: (string) $this->alice->getId());
        $parent = $this->parentOf(0);
        $calls  = [
            'tree page'              => fn (): mixed => $this->hierarchy()->page($this->viewer(), $mine->withTopLevelOnly(), 1, 25),
            'tree page, label'       => fn (): mixed => $this->hierarchy()->page($this->viewer(), (new MultiBoardTaskFilter(label: 'list:backend'))->withTopLevelOnly(), 1, 25),
            'tree page, column type' => fn (): mixed => $this->hierarchy()->page($this->viewer(), (new MultiBoardTaskFilter(sort: 'column_type'))->withTopLevelOnly(), 1, 25),
            'tree page, assignee'    => fn (): mixed => $this->hierarchy()->page($this->viewer(), (new MultiBoardTaskFilter(sort: 'assignee'))->withTopLevelOnly(), 1, 25),
            'tree page, task code'   => fn (): mixed => $this->hierarchy()->page($this->viewer(), (new MultiBoardTaskFilter(search: 'NOPE-1'))->withTopLevelOnly(), 1, 25),
            'flat page, assignee'    => fn (): mixed => $this->hierarchy()->page($this->viewer(), new MultiBoardTaskFilter(sort: 'assignee'), 1, 25),
            'flat page, column type' => fn (): mixed => $this->hierarchy()->page($this->viewer(), new MultiBoardTaskFilter(sort: 'column_type'), 1, 25),
            'flat page'              => fn (): mixed => $this->hierarchy()->page($this->viewer(), $mine, 1, 25),
            'flat page, label'       => fn (): mixed => $this->hierarchy()->page($this->viewer(), new MultiBoardTaskFilter(label: 'list:backend'), 1, 25),
            'children'               => fn (): mixed => $this->hierarchy()->children($this->viewer(), $parent, $mine),
            'children, all'          => fn (): mixed => $this->hierarchy()->children($this->viewer(), $parent, new MultiBoardTaskFilter(status: MultiBoardTaskFilter::STATUS_ALL)),
            'children page'          => fn (): mixed => $this->hierarchy()->childrenPage($this->viewer(), $parent, $mine),
            'labels'                 => fn (): mixed => $this->hierarchy()->labels($this->viewer(), new MultiBoardTaskFilter()),
            'labels, contains'       => fn (): mixed => $this->hierarchy()->labels($this->viewer(), new MultiBoardTaskFilter(), 'back'),
            'label facet'            => fn (): mixed => $this->facets()->labelFacet($this->viewer(), new MultiBoardTaskFilter()),
        ];

        foreach ($calls as $name => $call) {
            $counts = [];
            foreach ([1, 10, 50] as $size) {
                $this->allow($this->alice, ...array_slice($this->boards, 0, $size));
                $counts[$size] = $this->queries($call);
            }
            self::assertSame($counts[1], $counts[10], $name . ': 1 board vs 10');
            self::assertSame($counts[1], $counts[50], $name . ': 1 board vs 50');
            self::assertLessThanOrEqual(self::BUDGET, $counts[50], $name);
            fwrite(STDERR, sprintf("\n[budget] %s: %d queries with 1, 10 and 50 boards\n", $name, $counts[1]));
        }
    }

    private function facets(): MultiBoardLabelFacetInterface
    {
        $facets = $this->hierarchy();
        self::assertInstanceOf(MultiBoardLabelFacetInterface::class, $facets);

        return $facets;
    }

    private function viewer(): MultiBoardViewer
    {
        return new MultiBoardViewer((string) $this->alice->getId());
    }

    private function parentOf(int $board): string
    {
        $row = $this->em->getConnection()->fetchOne('SELECT id FROM task_board_tasks WHERE board_id = ? AND parent_id IS NULL AND title LIKE ?', [$this->boards[$board]->getId(), 'Parent %']);

        return (string) $row;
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
