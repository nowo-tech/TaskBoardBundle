<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Bridge\TimeTrack;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackEntryStateReader;
use Nowo\TaskBoardBundle\Service\TimeTrackEntryState;
use Nowo\TimeTrackBundle\Dto\TimeEntryView;
use Nowo\TimeTrackBundle\Enum\TimeEntrySource;
use Nowo\TimeTrackBundle\Query\TimeEntryQueryInterface;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;
use PHPUnit\Framework\TestCase;

use function property_exists;

/**
 * Since 3.9.1 (audit ZFT-L1/L2): the entry's current state through TimeTrack's public read port, never its tables.
 */
final class TimeTrackEntryStateReaderTest extends TestCase
{
    protected function setUp(): void
    {
        if (!property_exists(TimeEntryRecord::class, 'voidedAt')) {
            self::markTestSkipped('nowo-tech/time-track-bundle >= 2.5 is not installed.');
        }
    }

    public function testItReadsTheTaskTheSecondsTheVoidMarkAndTheCreationTime(): void
    {
        $created = new DateTimeImmutable('2026-11-29 09:00:00');
        $view    = new TimeEntryView('e-1', 'u-1', 'task-1', 'Task', null, null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), 600, TimeEntrySource::Manual, null, null);
        $record  = new TimeEntryRecord($view, null, null, null, [], $created, new DateTimeImmutable('2026-11-29 10:00:00'));
        $query   = $this->createMock(TimeEntryQueryInterface::class);
        $query->method('find')->willReturnMap([['e-1', $record], ['gone', null]]);
        $reader = new TimeTrackEntryStateReader($query);

        self::assertTrue($reader->available());
        self::assertEquals(new TimeTrackEntryState('task-1', 600, true, $created), $reader->current('e-1'));
        self::assertNull($reader->current('gone'));
    }

    public function testWithoutAReadPortNothingIsKnown(): void
    {
        $reader = new TimeTrackEntryStateReader();

        self::assertFalse($reader->available());
        self::assertNull($reader->current('e-1'));
    }
}
