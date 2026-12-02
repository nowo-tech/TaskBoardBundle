<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Support;

use InvalidArgumentException;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\BoardColumnWidth;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Since 3.14.0 (Beacon 2026-12-01, TB-WIDTH): the column width setting of a board.
 */
final class BoardColumnWidthTest extends TestCase
{
    /** @return iterable<string, array{?string, ?string, ?string, ?int}> value, normalized, css, pixels */
    public static function widths(): iterable
    {
        yield 'null' => [null, null, null, null];
        yield 'empty' => ['  ', null, null, null];
        yield 'narrow' => ['narrow', 'narrow', '14rem', null];
        yield 'normal upper case' => [' Normal ', 'normal', '19rem', null];
        yield 'wide' => ['wide', 'wide', '24rem', null];
        yield 'pixels' => ['300', '300', '300px', 300];
        yield 'pixels with unit' => ['300px', '300', '300px', 300];
        yield 'lower bound' => ['224', '224', '224px', 224];
        yield 'upper bound' => ['480', '480', '480px', 480];
        yield 'too narrow' => ['223', '', null, null];
        yield 'too wide' => ['481', '', null, null];
        yield 'unknown name' => ['huge', '', null, null];
        yield 'a length' => ['19rem', '', null, null];
        yield 'negative' => ['-300', '', null, null];
    }

    #[DataProvider('widths')]
    public function testNormalizeCssAndPixels(?string $value, ?string $normalized, ?string $css, ?int $pixels): void
    {
        self::assertSame($normalized, BoardColumnWidth::normalize($value));
        self::assertSame($normalized !== '', BoardColumnWidth::isValid($value));
        self::assertSame($css, BoardColumnWidth::css($value));
        self::assertSame($pixels, BoardColumnWidth::pixels($value));
    }

    public function testTheBoardKeepsAValidWidthAndRefusesAnother(): void
    {
        $board = new TaskBoard('Sprint', 'sprint', new TestUser('1', 'owner@example.com'));
        self::assertNull($board->getColumnWidth());

        self::assertSame('300', $board->setColumnWidth('300px')->getColumnWidth());
        self::assertSame('wide', $board->setColumnWidth('wide')->getColumnWidth());
        self::assertNull($board->setColumnWidth(null)->getColumnWidth());

        $this->expectException(InvalidArgumentException::class);
        $board->setColumnWidth('500');
    }

    public function testTheSettingsDigestOfABoardWithoutAWidthIsTheOneOf313(): void
    {
        $without = BoardSettingsDigest::ofValues('Sprint', null, null, 'sprint');
        self::assertNotSame($without, BoardSettingsDigest::ofValues('Sprint', null, null, 'sprint', 'wide'));
        self::assertNotSame(BoardSettingsDigest::ofValues('Sprint', null, null, 'sprint', 'wide'), BoardSettingsDigest::ofValues('Sprint', null, null, 'sprint', '300'));

        $board = new TaskBoard('Sprint', 'sprint', new TestUser('1', 'owner@example.com'));
        self::assertSame($without, BoardSettingsDigest::of($board));
        $board->setColumnWidth('wide');
        self::assertSame(BoardSettingsDigest::ofValues('Sprint', null, null, 'sprint', 'wide'), BoardSettingsDigest::of($board));
    }

    public function testTheFormDataCarriesPixelsOverAPreset(): void
    {
        $data = new TaskBoardFormData();
        self::assertFalse($data->withColumnWidth);
        self::assertNull($data->storedColumnWidth());

        $data->showColumnWidth('wide');
        self::assertTrue($data->withColumnWidth);
        self::assertSame('wide', $data->columnWidth);
        self::assertNull($data->columnWidthPx);
        self::assertSame('wide', $data->storedColumnWidth());

        $data->showColumnWidth('300');
        self::assertNull($data->columnWidth);
        self::assertSame(300, $data->columnWidthPx);
        self::assertSame('300', $data->storedColumnWidth());

        $data->columnWidth = 'narrow';
        self::assertSame('300', $data->storedColumnWidth(), 'pixels win');

        $data->showColumnWidth(null);
        self::assertNull($data->columnWidth);
        self::assertNull($data->columnWidthPx);
    }
}
