<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HeaderForm;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\UiKitBundle\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;

use function defined;
use function file_get_contents;

/**
 * Since 3.33.0 (TB-HEADER-FORM, items 5 to 8 and UiKit 2.93's `card_primary_action: never`): Add column as a labelled
 * slot, the clamped column name and the column tokens, the board description's lines and placement, the manage actions
 * of a host page without the page header. Every default keeps the 3.32 output.
 */
final class BoardChromeOptionsTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::$taskBoardConfig = $config;
        self::ensureKernelShutdown();
        $this->setUp();
        $this->login($this->owner);
    }

    public function testAddColumnIsTheRoundIconButtonByDefault(): void
    {
        $this->login($this->owner);
        $crawler = $this->page($this->board());

        $button = $crawler->filter('.nowo-task-board__add-column-btn');
        self::assertCount(1, $button);
        self::assertSame('Add column', $button->attr('aria-label'));
        self::assertSame('Add column', $button->attr('title'));
        self::assertNull($crawler->filter('.nowo-task-board__add-column')->attr('data-nowo-task-board-add-column'));
        self::assertCount(0, $button->filter('.nowo-task-board__add-column-label'));
    }

    public function testIconTextAddColumnIsNamedByItsVisibleText(): void
    {
        $this->boot(['board' => ['add_column_display' => 'icon_text']]);
        $crawler = $this->page($this->board());

        $slot = $crawler->filter('.nowo-task-board__add-column[data-nowo-task-board-add-column="icon_text"]');
        self::assertCount(1, $slot);
        $button = $slot->filter('button.nowo-task-board__add-column-btn.nowo-task-board__add-column-btn--slot');
        self::assertCount(1, $button);
        self::assertNull($button->attr('aria-label'), 'the visible text is the accessible name');
        self::assertNull($button->attr('title'));
        self::assertSame('Add column', $button->filter('.nowo-task-board__add-column-label')->text());
        self::assertSame('true', $button->filter('span[aria-hidden]')->attr('aria-hidden'));
        self::assertSame('nowo-task-board-add-column-modal', $button->attr('data-nowo-ui-dialog-open'));

        $css = self::css();
        foreach (['--nowo-task-add-column-width, 13rem', '--nowo-task-add-column-min-height, 3.25rem', '--nowo-task-add-column-border, 1px dashed var(--nowo-task-border, var(--nowo-ui-border))', '--nowo-task-add-column-radius, var(--nowo-task-radius, var(--nowo-ui-radius))'] as $token) {
            self::assertStringContainsString('var(' . $token . ')', $css);
        }
        self::assertStringContainsString('min-block-size: max(2.75rem,', $css, 'at least 44px');
    }

    public function testTheColumnNameIsMarkedForTheClampTooltipAndTheTokensKeepThe332Values(): void
    {
        $this->login($this->owner);
        $crawler = $this->page($this->board());
        $names   = $crawler->filter('.nowo-task-board__column-name');
        self::assertCount(3, $names);
        self::assertSame(3, $crawler->filter('.nowo-task-board__column-name[data-nowo-task-clamp-title]')->count());
        self::assertNull($names->first()->attr('title'), 'the tooltip is set by the script only while the name is cut');

        $css = self::css();
        foreach ([
            '--nowo-task-column-header-gap, 0.35rem', '--nowo-task-column-header-margin, 0.75rem', '--nowo-task-column-title-size, 0.875rem',
            '--nowo-task-column-title-line-height, inherit', '--nowo-task-column-title-letter-spacing, 0.04em', '--nowo-task-column-empty-margin, 0.5rem 0',
            '--nowo-task-column-empty-padding, 0.5rem', '--nowo-task-column-empty-font-size, 0.8125rem', '--nowo-task-column-empty-border, 0',
            '--nowo-task-column-empty-radius, var(--nowo-task-radius-sm, var(--nowo-ui-radius))', '--nowo-task-column-list-min-height, 3rem',
            '--nowo-task-column-empty-list-min-height, var(--nowo-task-column-list-min-height, 3rem)',
        ] as $token) {
            self::assertStringContainsString('var(' . $token . ')', $css);
        }
        self::assertSame(1, substr_count($css, "\n.nowo-task-column__empty {"), 'the two rules are one');
        self::assertStringContainsString('.nowo-task-board__task-list:has(+ .nowo-task-column__empty) {', $css);
    }

    public function testTheDescriptionDefaultsKeepThe332Output(): void
    {
        $this->login($this->owner);
        $text = $this->board('Text');
        $text->setDescription("Plain <b>text</b>\nsecond line");
        $markdown = $this->board('Markdown');
        $markdown->setDescription('**Bold**');
        $markdown->setDescriptionFormat('markdown');
        $this->em->flush();

        $crawler = $this->page($text);
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-description"]'), 'a text description is the header intro');
        self::assertStringContainsString('Plain &lt;b&gt;text&lt;/b&gt;', (string) $this->client->getResponse()->getContent());

        $crawler     = $this->page($markdown);
        $description = $crawler->filter('[data-testid="nowo-task-board-description"]');
        self::assertCount(1, $description);
        self::assertSame('markdown', $description->attr('data-nowo-task-board-description-format'));
        self::assertStringContainsString('nowo-ui-show-more--lines-3', (string) $description->attr('class'));
    }

    public function testContentPlacementShowsBothFormatsUnderTheHeaderWithTheLines(): void
    {
        $this->boot(['board' => ['description_lines' => 2, 'description_placement' => 'content'], 'templates' => ['page_header' => false]]);
        $text = $this->board('Text');
        $text->setDescription("Plain <b>text</b>\nsecond line");
        $this->em->flush();

        $crawler     = $this->page($text);
        $description = $crawler->filter('[data-testid="nowo-task-board-description"]');
        self::assertCount(1, $description, 'shown with page_header false too');
        self::assertSame('text', $description->attr('data-nowo-task-board-description-format'));
        self::assertStringContainsString('nowo-ui-show-more--lines-2', (string) $description->attr('class'));
        $html = $description->filter('[data-nowo-ui-show-more-content]')->html();
        self::assertStringContainsString('Plain &lt;b&gt;text&lt;/b&gt;<br', $html, 'escaped, line breaks kept');
        self::assertCount(0, $description->filter('b'));

        // With the header on, the header has no intro.
        $this->boot(['board' => ['description_placement' => 'content']]);
        $text = $this->board('Text');
        $text->setDescription('Only once');
        $this->em->flush();
        $this->page($text);
        self::assertSame(1, substr_count((string) $this->client->getResponse()->getContent(), 'Only once'));
        self::assertStringContainsString('var(--nowo-task-board-description-max-width, none)', self::css());
    }

    public function testAHostPagePlacesTheManageActionsWithoutThePageHeader(): void
    {
        $this->boot(['templates' => ['page_header' => false], 'web_ui' => ['templates' => ['board' => 'board_manage_actions_host.html.twig']], 'trash' => ['enabled' => true]]);
        $crawler = $this->page($this->board());

        $host = $crawler->filter('[data-testid="host-manage-actions"] a');
        self::assertSame(['nowo-task-board-settings', 'nowo-task-board-delete', 'nowo-task-board-empty'], $host->each(static fn (Crawler $a): string => (string) $a->attr('data-testid')));
        self::assertSame(['pencil', 'trash', 'trash'], $host->each(static fn (Crawler $a): string => (string) $a->attr('data-icon')));
        self::assertSame(['', 'danger', 'danger'], $host->each(static fn (Crawler $a): string => (string) $a->attr('data-variant')));
        self::assertNotNull($host->first()->attr('data-nowo-ui-dialog-open'), 'each carries its remote-form opener');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-settings-dialog"]'), 'the dialogs come with the list');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-delete-dialog"]'));
    }

    public function testTheManageActionsBlockIsEmptyOnEveryBoardPage(): void
    {
        $this->login($this->owner);
        $board = $this->board();
        foreach (['', '/list', '/gantt'] as $view) {
            $this->client->request('GET', self::BASE . '/board/' . $board->getId() . $view);
            self::assertResponseIsSuccessful();
        }
        foreach (['board', 'list', 'gantt', 'calendar'] as $page) {
            self::assertStringContainsString('{% block nowo_task_board_manage_actions %}{% endblock %}', (string) file_get_contents(__DIR__ . '/../../../src/Resources/views/manage/' . $page . '.html.twig'));
        }
    }

    /** UiKit 2.93's `card_primary_action: never`: no New board copy in the card header; Trash (N) and the empty state stay. */
    public function testCardPrimaryActionNeverRemovesOnlyTheCardCopy(): void
    {
        if (!defined(Theme::class . '::CARD_PRIMARY_ACTION_MODES')) {
            self::markTestSkipped('UiKit < 2.93.0 has no card_primary_action: never.');
        }
        $this->boot(['trash' => ['enabled' => true], '__ui_kit' => ['theme' => ['pages' => ['list' => ['card_primary_action' => 'never']]]]]);

        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-new-empty"]'), 'the empty state keeps its button');

        $this->board('Roadmap');
        $crawler = $this->client->request('GET', self::BASE);
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-new-card"]'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-trash-link"]'), 'Trash (N) stays');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-new"]'), 'the page header keeps New board');
    }

    private function page(TaskBoard $board): Crawler
    {
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private static function css(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../src/Resources/public/css/task-board.css');
    }
}
