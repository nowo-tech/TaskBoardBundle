<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Import\Dto\ImportedTaskDto;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\SyncTaskWriter;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

use function hash;
use function json_encode;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Audit ZPY-v2 N1: whether a tags baseline predates the list tag no longer depends on where the list tag sits among the
 * row's tags — it is compared by value.
 */
final class SyncTaskWriterListTagTest extends TestCase
{
    public function testTheListTagIsComparedByValueWhereverItSits(): void
    {
        $own    = ['ux', 'api'];
        $remote = new RemoteTask(new ImportedTaskDto('Task', tags: $own), new DateTimeImmutable('2026-12-25'));
        $old    = [self::hash(['api', 'ux']), 'local'];

        self::assertTrue($this->legacy($old, ['ux', 'api', 'list:Ideas'], $remote, 'list:Ideas'), 'last');
        self::assertTrue($this->legacy($old, ['list:Ideas', 'ux', 'api'], $remote, 'list:Ideas'), 'first');
        self::assertTrue($this->legacy(null, ['ux', 'list:Ideas', 'api'], $remote, 'list:Ideas'), 'no baseline, in the middle');

        self::assertFalse($this->legacy($old, ['ux', 'api'], $remote, null), 'the run tags no lists');
        self::assertFalse($this->legacy($old, ['ux', 'api'], $remote, 'list:Ideas'), 'the row has no list tag');
        self::assertFalse($this->legacy([self::hash(['other']), 'local'], ['list:Ideas', 'ux', 'api'], $remote, 'list:Ideas'), 'a newer baseline');

        // A provider tag equal to the list tag is never an old baseline, whatever the order.
        $same = new RemoteTask(new ImportedTaskDto('Task', tags: ['ux', 'list:Ideas']), new DateTimeImmutable('2026-12-25'));
        self::assertFalse($this->legacy(null, ['ux', 'list:Ideas', 'list:Ideas'], $same, 'list:Ideas'));
        self::assertFalse($this->legacy(null, ['list:Ideas', 'list:Ideas', 'ux'], $same, 'list:Ideas'));
    }

    /**
     * @param array{0: string, 1: string}|null $baseline
     * @param list<string> $rowTags
     */
    private function legacy(?array $baseline, array $rowTags, RemoteTask $remote, ?string $listTag): bool
    {
        $writer = (new ReflectionClass(SyncTaskWriter::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(SyncTaskWriter::class, 'legacyTagsBaseline');

        return (bool) $method->invoke($writer, $baseline, $remote->task->withTags($rowTags), $remote, $listTag);
    }

    /**
     * @param list<string> $tags
     */
    private static function hash(array $tags): string
    {
        return hash('sha256', (string) json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }
}
