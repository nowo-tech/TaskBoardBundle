<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardLabelFacetInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardQueryContext;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskRow;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use PHPUnit\Framework\Attributes\CoversClass;

use function array_combine;
use function array_map;
use function gc_collect_cycles;
use function getenv;
use function memory_get_usage;
use function putenv;
use function ucfirst;

/**
 * Since 3.29.0 (REQ-RUNTIME-002): ONE kept-alive kernel built as production (`TASK_BOARD_TEST_DEBUG=0`), the services
 * resetter never called, the same tree service for Alice and Bob, alternating over 300 iterations of a `topLevelOnly`
 * page with a task-code search and a sort by assignee, `children()` and `labels()`. Each answer holds only its own
 * viewer's tasks and labels (nothing kept from the other's call: no prefix, rank or column type), and memory after a
 * cycle collection grows less than 4 MiB after a 30-iteration warm-up. The test host clears its entity manager at each
 * boundary (rule 7).
 */
#[CoversClass(MultiBoardTaskList::class)]
#[CoversClass(DoctrineMultiBoardTaskQuery::class)]
#[CoversClass(MultiBoardQueryContext::class)]
final class MultiBoardHierarchyWorkerTest extends MultiBoardTestCase
{
    private const ITERATIONS = 300;

    private const WARM_UP = 30;

    private const MEMORY_MARGIN = 4 * 1024 * 1024;

    private string|false $debug = false;

    protected function setUp(): void
    {
        $this->debug = getenv('TASK_BOARD_TEST_DEBUG');
        putenv('TASK_BOARD_TEST_DEBUG=0');
        parent::setUp();
    }

    protected function tearDown(): void
    {
        putenv($this->debug === false ? 'TASK_BOARD_TEST_DEBUG' : 'TASK_BOARD_TEST_DEBUG=' . $this->debug);
        parent::tearDown();
    }

    public function testTwoViewersAlternateWithoutTheResetter(): void
    {
        $parents = [];
        $viewers = [];
        foreach (['alice' => 'ALI', 'bob' => 'BOB'] as $name => $prefix) {
            $user  = $this->user($name . '@example.com');
            $board = $this->board(ucfirst($name) . ' board', creator: $user);
            $board->setNumberPrefix($prefix);
            $this->em->flush();
            $parent = $this->make($board, $name . '-parent');
            $this->make($board, $name . '-child', ['parent' => $parent, 'assignees' => [$user], 'tags' => ['tag-' . $name]]);
            $this->allow($user, $board);
            $parents[$name] = $parent->getId();
            $viewers[$name] = new MultiBoardViewer((string) $user->getId());
        }
        $tree = $this->hierarchy();
        self::assertInstanceOf(MultiBoardLabelFacetInterface::class, $tree);

        $baseline = 0;
        for ($i = 0; $i < self::ITERATIONS; ++$i) {
            foreach ($viewers as $name => $viewer) {
                $other  = $name === 'alice' ? 'bob' : 'alice';
                $prefix = $name === 'alice' ? 'ALI' : 'BOB';
                $page   = $tree->page($viewer, (new MultiBoardTaskFilter(search: $prefix . '-1', sort: 'assignee'))->withTopLevelOnly(), 1, 10);
                self::assertSame([$name . '-parent'], array_map(static fn (MultiBoardTaskRow $row): string => $row->title, $page->rows), 'iteration ' . $i . ': ' . $name);
                $children = $tree->children($viewer, $parents[$name], new MultiBoardTaskFilter(sort: 'column_type'));
                self::assertSame([$name . '-child'], array_map(static fn (MultiBoardTaskRow $row): string => $row->title, $children), 'iteration ' . $i . ': ' . $name);
                self::assertSame([], $tree->children($viewer, $parents[$other], new MultiBoardTaskFilter()), 'iteration ' . $i . ': ' . $name);
                self::assertSame(['tag-' . $name], $tree->labels($viewer, new MultiBoardTaskFilter()), 'iteration ' . $i . ': ' . $name);
                // Since 3.32.0: the label facet and the flat page's sub-task counts keep nothing between calls either.
                $facet = $tree->labelFacet($viewer, new MultiBoardTaskFilter());
                self::assertSame([['tag-' . $name], false, 2], [$facet->labels, $facet->partial, $facet->scanned], 'iteration ' . $i . ': ' . $name);
                $flat = $tree->page($viewer, new MultiBoardTaskFilter(sort: 'title'), 1, 10);
                self::assertSame([$name . '-child' => 0, $name . '-parent' => 1], array_combine(array_map(static fn (MultiBoardTaskRow $row): string => $row->title, $flat->rows), array_map(static fn (MultiBoardTaskRow $row): int => $row->subtaskCount, $flat->rows)), 'iteration ' . $i . ': ' . $name);
            }
            $this->scope()->asked    = [];
            $this->logger()->records = [];
            // Rule 7 of REQ-RUNTIME-002: a host without the resetter clears its own entity manager at every boundary.
            $this->em->clear();
            if ($i === self::WARM_UP) {
                $baseline = $this->collectedMemory();
            }
        }

        self::assertLessThan(self::MEMORY_MARGIN, $this->collectedMemory() - $baseline, 'memory stays flat');
    }

    private function collectedMemory(): int
    {
        gc_collect_cycles();

        return memory_get_usage();
    }
}
