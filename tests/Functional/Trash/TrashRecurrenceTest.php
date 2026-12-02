<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Recurrence\TaskRecurrenceManager;
use Nowo\TaskBoardBundle\Recurrence\TaskRecurrenceRule;
use Nowo\TaskBoardBundle\Tests\Functional\Copy\CopyTestCase;

/**
 * Since 3.15.0 (spec 274): no occurrence is created from a task, or on a board, in the trash; the series stays as it is,
 * so a restore picks it up again.
 */
final class TrashRecurrenceTest extends CopyTestCase
{
    use TrashesRows;

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['recurrence' => ['enabled' => true]];
        parent::setUp();
    }

    public function testATrashedTaskOrBoardMakesNoOccurrence(): void
    {
        $board = $this->board();
        $task  = $this->task($board, 'Water the plants');
        $task->setDueAt(new DateTimeImmutable('2026-11-01'));
        $this->em->flush();
        $series = $this->manager()->create($task, new TaskRecurrenceRule(TaskRecurrenceRule::MODE_FIXED, 'day', 1, new DateTimeImmutable()), $this->owner, leadDays: 0);
        $now    = new DateTimeImmutable('2026-11-04');
        self::assertSame([$series], $this->manager()->dueSeries($now));

        $this->trashTask($task);
        self::assertSame([], $this->manager()->dueSeries($now));
        self::assertNull($this->manager()->createOccurrence($series, 'date:2026-11-04'));
        self::assertTrue($series->isActive(), 'the series waits for a restore');

        $this->trashBoard($board);
        self::assertSame([], $this->manager()->dueSeries($now));
    }

    public function testASeriesOnABoardInTheTrashIsNotDue(): void
    {
        $board = $this->board();
        $task  = $this->task($board, 'Water the plants');
        $task->setDueAt(new DateTimeImmutable('2026-11-01'));
        $this->em->flush();
        $series = $this->manager()->create($task, new TaskRecurrenceRule(TaskRecurrenceRule::MODE_FIXED, 'day', 1, new DateTimeImmutable()), $this->owner, leadDays: 0);
        // The board row alone (the trash flags its tasks too; this checks the board on its own).
        $this->trashed(TaskBoard::class, 't.id = :id', $board->getId());

        self::assertSame([], $this->manager()->dueSeries(new DateTimeImmutable('2026-11-04')));
        self::assertNull($this->manager()->createOccurrence($series, 'date:2026-11-04'), 'nothing copied onto a board in the trash');
        self::assertTrue($series->isActive());
    }

    private function manager(): TaskRecurrenceManager
    {
        $manager = self::getContainer()->get(TaskRecurrenceManager::class);
        self::assertInstanceOf(TaskRecurrenceManager::class, $manager);

        return $manager;
    }
}
