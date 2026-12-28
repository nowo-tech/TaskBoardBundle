<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HeaderForm;

use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;

use function file_get_contents;

/**
 * Since 3.33.0 (TB-HEADER-FORM, item 3): the page of a dialog without JavaScript ends with the dialog's footer,
 * right-aligned (Cancel, a link back, then the primary), laid out with the same body gap and footer rules as the dialog.
 */
final class DialogPageFooterTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    public function testTheAddTaskPageEndsWithItsFooterCancelThenThePrimary(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new');
        self::assertResponseIsSuccessful();
        $page = $crawler->filter('[data-testid="nowo-task-dialog-page"]');
        self::assertCount(1, $page);
        self::assertStringContainsString('nowo-task-dialog-page__back', (string) $page->children()->first()->attr('class'));

        $footer = $page->filter('[data-nowo-ui-dialog-actions]');
        self::assertCount(1, $footer);
        self::assertStringContainsString('nowo-task-dialog__footer', (string) $footer->attr('class'));
        // The footer ends the page's content, after the form.
        self::assertSame($footer->getNode(0), $page->children()->last()->getNode(0));

        $controls = $footer->children()->each(static fn (Crawler $c): string => $c->nodeName() . ':' . ($c->attr('href') ?? $c->attr('type')));
        self::assertSame(['a:' . self::BASE . '/board/' . $board->getId(), 'button:submit'], $controls, 'Cancel is a link back without JavaScript, the primary is last');
    }

    public function testTheDialogKeepsItsCloseButton(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-nowo-ui-dialog-actions] button[data-nowo-ui-dialog-close]'));
        self::assertCount(0, $crawler->filter('[data-nowo-ui-dialog-actions] a'));
    }

    public function testThePageSharesTheDialogLayoutRulesAndTokens(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../src/Resources/public/css/task-board.css');
        self::assertStringContainsString(':is(.nowo-task-dialog--native, .nowo-task-dialog-page) .nowo-task-dialog__body {', $css);
        self::assertStringContainsString(':is(.nowo-task-dialog--native, .nowo-task-dialog-page) .nowo-task-dialog__actions {', $css);
        self::assertStringContainsString('gap: var(--nowo-task-dialog-gap, 1rem);', $css);
        self::assertStringContainsString('gap: var(--nowo-task-dialog-actions-gap, 0.5rem);', $css);
        self::assertStringContainsString('gap: var(--nowo-task-dialog-page-gap, 1.25rem);', $css);
        self::assertStringContainsString('var(--nowo-task-dialog-page-footer-border, 0)', $css);
        self::assertStringNotContainsString("\n.nowo-task-dialog--native .nowo-task-dialog__body {", $css);
    }
}
