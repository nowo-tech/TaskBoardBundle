<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HeaderForm;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function preg_match_all;
use function substr_count;

/**
 * Since 3.35.0 (TB-DESC-NONE): the three values of `board.description_placement` with a text and a Markdown description,
 * on every view of the board. `none` leaves the text, its wrapper and its script out; the host prints it.
 */
final class BoardDescriptionPlacementTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const TEXT = 'text';

    private const MARKDOWN = TaskBoard::FORMAT_MARKDOWN;

    private const DESCRIPTION = '[data-testid="nowo-task-board-description"]';

    /** @return iterable<string, array{string, string, bool, int, int}> placement, format, page header, in the header, in the content */
    public static function boardPages(): iterable
    {
        yield 'header, text' => ['header', self::TEXT, true, 1, 0];
        yield 'header, text, no page header' => ['header', self::TEXT, false, 0, 0];
        yield 'header, markdown' => ['header', self::MARKDOWN, true, 0, 1];
        yield 'header, markdown, no page header' => ['header', self::MARKDOWN, false, 0, 1];
        yield 'content, text' => ['content', self::TEXT, true, 0, 1];
        yield 'content, text, no page header' => ['content', self::TEXT, false, 0, 1];
        yield 'content, markdown' => ['content', self::MARKDOWN, true, 0, 1];
        yield 'content, markdown, no page header' => ['content', self::MARKDOWN, false, 0, 1];
        yield 'none, text' => ['none', self::TEXT, true, 0, 0];
        yield 'none, text, no page header' => ['none', self::TEXT, false, 0, 0];
        yield 'none, markdown' => ['none', self::MARKDOWN, true, 0, 0];
        yield 'none, markdown, no page header' => ['none', self::MARKDOWN, false, 0, 0];
    }

    #[DataProvider('boardPages')]
    public function testTheBoardPagePrintsTheDescriptionWhereItIsPlaced(string $placement, string $format, bool $pageHeader, int $inHeader, int $inContent): void
    {
        $this->boot($placement, ['templates' => ['page_header' => $pageHeader]]);
        $html = $this->html('/board/' . $this->described($format)->getId());

        self::assertSame($inHeader + $inContent, substr_count($html, 'What this board is for'));
        self::assertCount($inContent, $this->client->getCrawler()->filter(self::DESCRIPTION));
        self::assertSame($inContent, substr_count($html, 'data-nowo-task-board-description-format='));
        // The script of Show more is loaded as before, and not at all with none.
        self::assertSame($placement === 'none' ? 0 : 1, preg_match_all('~    <script src="[^"]*nowo-ui-show-more\.js[^"]*" defer></script>\n    <script src="[^"]*nowo-ui-tree\.js~', $html));
        self::assertSame($placement === 'none' ? 0 : 1, substr_count($html, 'nowo-ui-show-more.js'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function everyPlacement(): iterable
    {
        foreach (['header', 'content', 'none'] as $placement) {
            foreach ([self::TEXT, self::MARKDOWN] as $format) {
                yield $placement . ', ' . $format => [$placement, $format];
            }
        }
    }

    #[DataProvider('everyPlacement')]
    public function testTheOtherViewsNeverPrintItAndTheIndexAlwaysDoes(string $placement, string $format): void
    {
        $this->boot($placement, ['calendar' => ['enabled' => true]]);
        $board = $this->described($format);
        foreach (['/list', '/gantt', '/calendar'] as $view) {
            self::assertStringNotContainsString('What this board is for', $this->html('/board/' . $board->getId() . $view), $view);
        }

        self::assertSame(1, substr_count($this->html(''), 'What this board is for'), 'the boards index');
        self::assertStringContainsString('What this board is for', $this->html('/board/' . $board->getId() . '/settings'), 'the edit form');
    }

    #[DataProvider('everyPlacement')]
    public function testAHostTemplatePrintsBothFormats(string $placement, string $format): void
    {
        $this->boot($placement, ['web_ui' => ['templates' => ['board' => 'board_description_host.html.twig']]]);
        $this->html('/board/' . $this->described($format)->getId());

        $host = $this->client->getCrawler()->filter('[data-testid="host-description"]');
        self::assertCount(1, $host);
        self::assertStringContainsString("&lt;b&gt;What this board is for&lt;/b&gt;<br>\nsecond line", $host->html(), 'escaped, line breaks kept');
        self::assertCount(0, $host->filter('b'));
    }

    /** @param array<string, mixed> $config */
    private function boot(string $placement, array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = ['board' => ['description_placement' => $placement]] + $config;
        $this->setUp();
        $this->login($this->owner);
    }

    private function described(string $format): TaskBoard
    {
        $board = $this->board();
        $board->setDescription("<b>What this board is for</b>\nsecond line");
        $board->setDescriptionFormat($format);
        $this->em->flush();

        return $board;
    }

    private function html(string $path): string
    {
        $this->client->request('GET', self::BASE . $path);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }
}
