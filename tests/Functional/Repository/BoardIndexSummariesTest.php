<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Repository;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Repository\BoardIndexSummaries;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedSqlFault;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\View\BoardIndexSummary;

use function array_map;
use function count;

/**
 * Since 3.20.0 (Beacon 2026-12-15): the meta line of the board index — open / total tasks, last activity, the people —
 * in the same number of queries for one board as for many (no query per row).
 */
final class BoardIndexSummariesTest extends FunctionalTestCase
{
    protected function tearDown(): void
    {
        ScriptedSqlFault::reset();
        parent::tearDown();
    }

    public function testOneBoardAndManyBoardsCostTheSameQueries(): void
    {
        $roadmap = $this->board('Roadmap');
        $open    = $this->task($roadmap, 'Open');
        $done    = $this->task($roadmap, 'Done');
        $done->markCompleted();
        $archived = $this->task($roadmap, 'Archived');
        $archived->archive();
        $people = [];
        foreach (['ann', 'bob', 'cid', 'dan', 'eve'] as $name) {
            $people[] = $this->user($name . '@example.com');
        }
        foreach ($people as $index => $person) {
            $open->addMember(new TaskMember($open, $person, $index === 0 ? TaskMemberRole::Assignee : TaskMemberRole::Watcher));
        }
        $done->addMember(new TaskMember($done, $people[0], TaskMemberRole::Reviewer));
        $this->em->flush();

        $summaries = $this->summaries();
        ScriptedSqlFault::record();
        $one     = $summaries->of([$roadmap]);
        $oneCost = count(ScriptedSqlFault::recorded());

        $boards = [$roadmap];
        for ($i = 0; $i < 4; ++$i) {
            $board = $this->board('Board ' . $i);
            $task  = $this->task($board, 'Task ' . $i);
            $task->addMember(new TaskMember($task, $people[$i], TaskMemberRole::Assignee));
            $boards[] = $board;
        }
        $this->em->flush();
        $this->em->clear();
        $boards = array_map(fn ($board): object => $this->em->find($board::class, $board->getId()) ?? $board, $boards);
        ScriptedSqlFault::record();
        $many = $summaries->of($boards);
        self::assertSame($oneCost, count(ScriptedSqlFault::recorded()));
        self::assertLessThanOrEqual(3, $oneCost);
        self::assertCount(5, $many);

        $summary = $one[$roadmap->getId()];
        self::assertInstanceOf(BoardIndexSummary::class, $summary);
        self::assertSame([1, 2, 5], [$summary->openTasks, $summary->totalTasks, $summary->memberCount]);
        self::assertCount(BoardIndexSummaries::MEMBERS_SHOWN, $summary->members);
        self::assertContainsOnlyInstancesOf(AppUser::class, $summary->members);
        self::assertInstanceOf(DateTimeImmutable::class, $summary->lastActivityAt);
        self::assertSame('board', $summary->defaultView);
        self::assertSame('list', $summary->withDefaultView('list')->defaultView);
        self::assertSame([1, 1, 1], [$many[$boards[1]->getId()]->openTasks, $many[$boards[1]->getId()]->totalTasks, $many[$boards[1]->getId()]->memberCount]);

        $empty = $this->board('Empty');
        self::assertSame([0, 0, 0, []], (static fn (BoardIndexSummary $s): array => [$s->openTasks, $s->totalTasks, $s->memberCount, $s->members])($summaries->of([$empty])[$empty->getId()]));
        self::assertSame([], $summaries->of([]));
    }

    private function summaries(): BoardIndexSummaries
    {
        $service = self::getContainer()->get(BoardIndexSummaries::class);
        self::assertInstanceOf(BoardIndexSummaries::class, $service);

        return $service;
    }
}
