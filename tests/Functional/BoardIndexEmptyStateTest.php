<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Since 3.23.0 (TB-INDEX-EMPTY): the boards index card — `web_ui.index.card_title` (the "Boards" title, default true), the
 * illustrated empty state that carries the one New board (test id `nowo-task-board-new-empty`) and the card header that
 * is not drawn when it would hold nothing.
 */
final class BoardIndexEmptyStateTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const HEADER = '[data-testid="nowo-task-board-index-header"]';

    private const EMPTY = '[data-nowo-ui-list-card] [data-nowo-ui-region="empty"]';

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::$taskBoardConfig = $config;
        self::ensureKernelShutdown();
        $this->setUp();
    }

    public function testTheEmptyStateIsIllustratedAndCarriesTheOneNewBoard(): void
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();

        $empty = $crawler->filter(self::EMPTY);
        self::assertCount(1, $empty);
        self::assertStringContainsString('nowo-ui-empty--illustrated', (string) $empty->attr('class'));
        self::assertCount(1, $empty->filter('.nowo-ui-empty__icon'));
        self::assertSame('No boards yet.', $empty->filter('.nowo-ui-empty__title')->text());
        self::assertSame('Create a board to start organising tasks.', $empty->filter('.nowo-ui-empty__message')->text());

        // The one New board of the card is the empty state's, and it opens the same dialog as the page header's.
        $button = $empty->filter('.nowo-ui-empty__action [data-testid="nowo-task-board-new-empty"]');
        self::assertCount(1, $button);
        self::assertSame('nowo-task-board-create', $button->attr('data-nowo-ui-dialog-open'));
        self::assertSame('nowo-task-board-create', $crawler->filter('[data-testid="nowo-task-board-new"]')->attr('data-nowo-ui-dialog-open'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-new-card"]'));
        self::assertCount(2, $crawler->filter('[data-nowo-ui-dialog-open="nowo-task-board-create"]'), 'the page header and the empty state');
        self::assertCount(1, $crawler->filter('dialog[data-testid="nowo-task-board-create-dialog"]'));
        self::assertCount(0, $crawler->filter(self::HEADER . ' [data-nowo-ui-dialog-open]'));
    }

    public function testWhoMayNotCreateSeesTheIconAndTheTitleOnly(): void
    {
        $this->boot(['security' => ['create_roles' => ['ROLE_ADMIN']]]);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();

        $empty = $crawler->filter(self::EMPTY);
        self::assertCount(1, $empty->filter('.nowo-ui-empty__icon'));
        self::assertSame('No boards yet.', $empty->filter('.nowo-ui-empty__title')->text());
        self::assertSame('', $empty->filter('.nowo-ui-empty__message')->text(), 'no hint: it would point at a button the viewer does not have');
        self::assertCount(0, $empty->filter('.nowo-ui-empty__action'));
        self::assertCount(0, $crawler->filter('[data-testid^="nowo-task-board-new"], [data-nowo-ui-dialog-open]'));
    }

    public function testTheDefaultKeepsTheTitleInTheHeaderOfAnEmptyListWithoutNewBoard(): void
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE);

        $header = $crawler->filter(self::HEADER);
        self::assertCount(1, $header);
        self::assertSame('Boards', $header->filter('h2.nowo-task-board-index__title')->text());
        self::assertCount(0, $header->filter('.nowo-task-board-index__actions [data-testid]'));
    }

    public function testWithoutTheCardTitleAnEmptyListHasNoHeaderAtAll(): void
    {
        $this->boot(['web_ui' => ['index' => ['card_title' => false]]]);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();

        self::assertCount(0, $crawler->filter(self::HEADER));
        self::assertCount(0, $crawler->filter('h2.nowo-task-board-index__title'));
        self::assertCount(1, $crawler->filter(self::EMPTY . ' [data-testid="nowo-task-board-new-empty"]'));
        self::assertCount(1, $crawler->filter('[data-nowo-ui-list-card]'), 'the card stays: the empty state sits in it');
    }

    public function testWithoutTheCardTitleBoardsHaveOnlyTheActionsAtTheEnd(): void
    {
        $this->boot(['trash' => ['enabled' => true], 'web_ui' => ['index' => ['card_title' => false]]]);
        $this->board('Roadmap');
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();

        $header = $crawler->filter(self::HEADER);
        self::assertCount(1, $header);
        self::assertCount(0, $header->filter('h2, h1, h3'));
        self::assertSame(['nowo-task-board-trash-link', 'nowo-task-board-new-card'], $header->filter('.nowo-task-board-index__actions [data-testid]')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertCount(0, $crawler->filter('[data-nowo-ui-region="empty"]'));
    }

    public function testWithBoardsTheDefaultHeaderIsTheTitleTrashAndNewBoard(): void
    {
        $this->boot(['trash' => ['enabled' => true]]);
        $this->board('Roadmap');
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE);

        $header = $crawler->filter(self::HEADER);
        self::assertSame('Boards', $header->filter('h2')->text());
        self::assertSame(['nowo-task-board-trash-link', 'nowo-task-board-new-card'], $header->filter('.nowo-task-board-index__actions [data-testid]')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-new-empty"]'));
    }

    /** The decision: an empty list reaches Trash from a header holding only Trash (N), and only when the trash holds something. */
    public function testAnEmptyListKeepsATrashLinkOnlyWhenTheTrashHoldsSomething(): void
    {
        $this->boot(['trash' => ['enabled' => true], 'web_ui' => ['index' => ['card_title' => false]]]);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE);
        self::assertCount(0, $crawler->filter(self::HEADER), 'an empty trash: nothing to reach');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-trash-action"]'), 'the page header keeps its own Trash');

        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $trash->trashBoard($this->board('Old'), $this->owner);

        $crawler = $this->client->request('GET', self::BASE);
        $header  = $crawler->filter(self::HEADER);
        self::assertCount(1, $header);
        self::assertSame(['nowo-task-board-trash-link'], $header->filter('[data-testid]:not([data-testid="nowo-task-board-index-header"])')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertSame('Trash (1)', $header->filter('[data-testid="nowo-task-board-trash-link"]')->text());
        self::assertCount(0, $header->filter('[data-testid="nowo-task-board-new-card"]'));
        self::assertCount(1, $crawler->filter(self::EMPTY . ' [data-testid="nowo-task-board-new-empty"]'));
    }
}
