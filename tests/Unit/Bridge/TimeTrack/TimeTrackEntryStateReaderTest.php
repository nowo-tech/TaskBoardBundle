<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Bridge\TimeTrack;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Bridge\TimeTrack\TimeTrackEntryStateReader;
use Nowo\TaskBoardBundle\Service\TimeTrackEntryState;
use Nowo\TimeTrackBundle\Dto\TimeEntryView;
use Nowo\TimeTrackBundle\Entity\TimeEntry;
use Nowo\TimeTrackBundle\Enum\TimeEntrySource;
use Nowo\TimeTrackBundle\Query\TimeEntryQueryInterface;
use Nowo\TimeTrackBundle\Query\TimeEntryRecord;
use Nowo\TimeTrackBundle\Repository\FindableTimeEntryRepositoryInterface;
use PHPUnit\Framework\TestCase;
use stdClass;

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
        self::assertFalse($reader->gone('e-1'));
    }

    /** Audit ZFT-v-L1: gone only when the store confirms it; an entry the read port hides is never gone. */
    public function testAnEntryIsGoneOnlyWhenTheStoreHasNoRow(): void
    {
        $query = $this->createMock(TimeEntryQueryInterface::class);
        $query->method('find')->willReturn(null);
        $store = $this->createMock(FindableTimeEntryRepositoryInterface::class);
        $store->method('findById')->willReturnMap([['deleted', null], ['ownerless', new TimeEntry(null, 'task-1', 'Task', null, new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'), 600, TimeEntrySource::Manual)]]);

        $reader = new TimeTrackEntryStateReader($query, $store);
        self::assertTrue($reader->gone('deleted'));
        self::assertFalse($reader->gone('ownerless'));
        // A store that cannot look an entry up by id never says gone.
        self::assertFalse((new TimeTrackEntryStateReader($query, new stdClass()))->gone('deleted'));
    }
}
