<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Support;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_reverse;

/**
 * Since 3.29.0: {@see ColumnTypes::ofValues()} resolves plain column values exactly as {@see ColumnTypes::of()} resolves
 * the entities (the multi-board list reads many boards' columns in one query).
 */
#[CoversClass(ColumnTypes::class)]
final class ColumnTypesOfValuesTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, list<ColumnType|null>}>
     */
    public static function boards(): iterable
    {
        yield 'untyped, three columns' => [['To do', 'Doing', 'Done'], [null, null, null]];
        yield 'untyped, two columns' => [['Open', 'Closed'], [null, null]];
        yield 'untyped, one column' => [['Only'], [null]];
        yield 'typed: the others are custom' => [['Backlog', 'Doing', 'Done'], [ColumnType::Done, null, null]];
        yield 'fully typed' => [['A', 'B', 'C', 'D'], [ColumnType::Open, ColumnType::Custom, ColumnType::Done, ColumnType::Closed]];
    }

    /**
     * @param list<string> $names
     * @param list<ColumnType|null> $types
     */
    #[DataProvider('boards')]
    public function testValuesResolveLikeTheEntities(array $names, array $types): void
    {
        $board  = new TaskBoard('Board', 'board', new stdClass());
        $values = [];
        foreach ($names as $position => $name) {
            $column = new BoardColumn($board, $name, $position);
            $column->setType($types[$position]);
            $board->addColumn($column);
            $values[] = ['id' => $column->getId(), 'position' => $position, 'type' => $types[$position]];
        }
        $expected = [];
        foreach (ColumnTypes::ordered($board) as $column) {
            $expected[$column->getId()] = ColumnTypes::of($column);
        }

        // Any order in, the position decides.
        self::assertSame($expected, ColumnTypes::ofValues(array_reverse($values)));
        self::assertSame($expected, ColumnTypes::ofValues($values));
    }

    public function testNoColumnNoType(): void
    {
        self::assertSame([], ColumnTypes::ofValues([]));
    }
}
