<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Menu;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function dirname;
use function fwrite;
use function sprintf;
use function strlen;

use const STDERR;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, Beacon perf §1.6): `board.cards.menu`. With `shared` (what `auto` resolves to here)
 * the board page prints the task menu entries once and every card only its toggle with the flags of what the user may
 * use; with `inline`, or `auto` when the host overrides the menu or card template, every card prints its whole menu as in
 * 3.33. The move URL is one board-level template either way.
 */
final class BoardCardMenuModesTest extends FunctionalTestCase
{
    private TaskBoard $board;

    private string $taskId;

    private AppUser $reader;

    protected function setUp(): void
    {
        self::$taskBoardConfig = self::$taskBoardConfig !== [] ? self::$taskBoardConfig : ['move' => ['enabled' => true]];
        parent::setUp();
        $this->reader = $this->user('reader@example.com');
        $this->board  = $this->board();
        $this->taskId = $this->task($this->board, 'Write the "release" <notes>')->getId();
        $readerId     = $this->reader->getId();
        $dispatcher   = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($readerId): void {
            $subject = $event->getSubject();
            if (!$subject instanceof AppUser || $subject->getId() !== $readerId) {
                return;
            }
            $event->grant();
            $event->markReadOnly();
        });
    }

    public function testSharedPrintsTheEntriesOnceAndOnlyTheToggleOnEachCard(): void
    {
        $this->login($this->owner);
        $crawler = $this->boardPage();

        self::assertCount(1, $crawler->filter('template#nowo-task-menu-items'));
        self::assertCount(1, $crawler->filter('template#nowo-task-menu-shared'));
        $card = $crawler->filter('[data-task-id="' . $this->taskId . '"]');
        self::assertCount(0, $card->filter('[data-testid="nowo-task-menu-panel"]'), 'no entry on the card');
        self::assertCount(0, $card->filter('summary'));
        $root = $card->filter('[data-testid="nowo-task-menu"][data-nowo-task-menu-lazy="' . $this->taskId . '"]');
        self::assertCount(1, $root);
        self::assertSame('e,am,ao,s,tg,c,ar,d', $root->attr('data-nowo-task-menu-flags'));
        self::assertSame('normal', $root->attr('data-priority'));
        // No JavaScript: the toggle is a link to the task page, which has every action.
        $toggle = $root->filter('a.nowo-task-menu__toggle');
        self::assertSame('/tools/task-board/task/' . $this->taskId, $toggle->attr('href'));
        self::assertStringContainsString('Write the "release" <notes>', (string) $toggle->attr('aria-label'));
        // What the drawer and task-board.js read stay on the card; the move URL is the board's.
        self::assertSame('Write the "release" <notes>', $card->attr('data-nowo-task-title'));
        self::assertNotNull($card->attr('data-task-panel-url'));
        self::assertNull($card->attr('data-move-url'));
        self::assertSame('/tools/task-board/task/__TASK__/move', $crawler->filter('[data-controller="nowo-task-board"]')->attr('data-nowo-task-board-move-url-template'));
        // The built menu (task-board.js) has the card's id and title.
        $menu = SharedCardMenu::of($crawler, $this->taskId);
        self::assertStringContainsString('“Write the "release" <notes>”', (string) $menu->filter('[data-nowo-task-menu="delete"]')->attr('data-confirm'));
        self::assertStringContainsString('“__TITLE__”', $crawler->filter('template#nowo-task-menu-items')->html());
        self::assertSame($this->taskId . '|archive', $menu->filter('[data-nowo-task-menu="archive"]')->attr('value'));
        self::assertStringEndsWith('/tools/task-board/task/' . $this->taskId, (string) $menu->filter('[data-nowo-task-menu="copy-link"]')->attr('data-nowo-ui-clipboard-text'));
        self::assertStringEndsWith('/tools/task-board/task/' . $this->taskId . '/duplicate', (string) $menu->filter('[data-nowo-task-menu="duplicate"]')->attr('href'));
    }

    public function testAReaderGetsTheReadEntriesOnly(): void
    {
        $this->login($this->reader);
        $crawler = $this->boardPage();

        $root = $crawler->filter('[data-nowo-task-menu-lazy="' . $this->taskId . '"]');
        self::assertSame('', $root->attr('data-nowo-task-menu-flags'));
        self::assertNull($root->attr('data-column'));
        self::assertSame(['open', 'copy-link'], SharedCardMenu::of($crawler, $this->taskId)->filter('[data-nowo-task-menu]')->each(static fn (Crawler $n): string => (string) $n->attr('data-nowo-task-menu')));
        // The page template has no Duplicate / Move / Delete for someone who may not edit or manage the board.
        $template = $crawler->filter('template#nowo-task-menu-items')->html();
        self::assertStringNotContainsString('data-nowo-task-menu="duplicate"', $template);
        self::assertStringNotContainsString('data-nowo-task-menu="delete"', $template);
    }

    public function testInlineKeepsTheWholeMenuOnEveryCard(): void
    {
        $this->boot(['move' => ['enabled' => true], 'board' => ['cards' => ['menu' => 'inline']]]);
        $this->login($this->owner);
        $crawler = $this->boardPage();

        self::assertCount(0, $crawler->filter('template#nowo-task-menu-items'));
        self::assertCount(0, $crawler->filter('[data-nowo-task-menu-lazy]'));
        $card = $crawler->filter('[data-task-id="' . $this->taskId . '"]');
        // Since 3.35.0 (TB-ROW-MENU-TOP-LAYER): a popover menu, its panel in the top layer.
        self::assertCount(1, $card->filter('div[data-testid="nowo-task-menu"][data-nowo-ui-popover-menu] > button.nowo-task-menu__toggle[popovertarget]'));
        self::assertCount(1, $card->filter('[data-testid="nowo-task-menu"] > [data-nowo-ui-popover-panel][popover]'));
        self::assertCount(1, $card->filter('[data-testid="nowo-task-menu-panel"] [data-nowo-task-menu="delete"]'));
        self::assertSame($this->taskId . '|archive', $card->filter('[data-nowo-task-menu="archive"]')->attr('value'));
    }

    public function testAutoKeepsTheInlineMenuWhenTheHostOverridesIt(): void
    {
        $this->boot(['move' => ['enabled' => true], '__twig_paths' => [dirname(__DIR__, 2) . '/Fixtures/CardMenuOverride' => 'NowoTaskBoardBundle']]);
        $this->login($this->owner);
        $crawler = $this->boardPage();

        self::assertCount(0, $crawler->filter('template#nowo-task-menu-items'));
        self::assertCount(0, $crawler->filter('[data-nowo-task-menu-lazy]'));
        self::assertCount(1, $crawler->filter('[data-testid="host-task-menu"][data-task="' . $this->taskId . '"]'));
    }

    public function testSharedMakesABoardOfFiftyCardsMuchLighter(): void
    {
        $shared = $this->fiftyCardBoardSize();
        $this->boot(['move' => ['enabled' => true], 'board' => ['cards' => ['menu' => 'inline']]]);
        $inline = $this->fiftyCardBoardSize();

        fwrite(STDERR, sprintf("\n[board.cards.menu] board page with 50 cards: inline %d B, shared %d B (%.0f%%)\n", $inline, $shared, 100 * $shared / $inline));
        self::assertLessThan($inline * 0.6, $shared, 'the shared menu takes at least 40% off the page');
    }

    private function fiftyCardBoardSize(): int
    {
        for ($i = 1; $i < 50; ++$i) {
            $this->task($this->board, 'Card number ' . $i . ' with a title of a usual length', $i % 3, position: $i);
        }
        $this->login($this->owner);
        $this->boardPage();
        self::assertCount(50, $this->client->getCrawler()->filter('[data-nowo-task-board-target="task"]'));

        return strlen((string) $this->client->getResponse()->getContent());
    }

    private function boardPage(): Crawler
    {
        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $this->board->getId() . '?view=board');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = $config;
        $this->setUp();
    }
}
