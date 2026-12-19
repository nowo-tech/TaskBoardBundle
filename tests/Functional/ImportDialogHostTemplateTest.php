<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Since 3.24.0 (TB-IMPORT-HOST): `templates.import_dialog` (a host's content of the Import dialog, with a documented
 * context) and `web_ui.import_dialog.actions_order`; the access checks of `board_import` stay in front of both.
 */
final class ImportDialogHostTemplateTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    public function testTheDefaultDialogKeepsImportBeforeCancel(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/import', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertSame(['nowo-task-board-import-submit', 'nowo-task-board-import-cancel'], self::footerOrder($crawler));
        self::assertCount(1, $crawler->filter('dialog#nowo-task-import-help-board-' . $board->getId()));
        self::assertSame('nowo-task-import-help-board-' . $board->getId(), $crawler->filter('[data-testid="nowo-task-board-import-help"]')->attr('data-nowo-ui-dialog-open'));
    }

    public function testCancelFirstPutsTheOnePrimaryLast(): void
    {
        self::$taskBoardConfig = ['web_ui' => ['import_dialog' => ['actions_order' => 'cancel_first']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/import', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertSame(['nowo-task-board-import-cancel', 'nowo-task-board-import-submit'], self::footerOrder($crawler));
    }

    public function testAHostTemplateGetsTheDocumentedContextAndTheSameAnswers(): void
    {
        self::$taskBoardConfig = ['web_ui' => ['templates' => ['import_dialog' => 'import_dialog_host.html.twig'], 'import_dialog' => ['actions_order' => 'cancel_first']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $this->login($this->owner);
        $url = self::BASE . '/board/' . $board->getId() . '/import';

        $crawler = $this->client->request('GET', $url, server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('X-Nowo-Dialog', (string) $this->client->getResponse()->headers->get('Vary'));
        $host = $crawler->filter('[data-testid="host-import-dialog"]');
        self::assertCount(1, $host);
        self::assertSame($board->getId(), $host->attr('data-board'));
        self::assertSame($url, $host->attr('data-action'));
        self::assertSame('null', $host->attr('data-help-link'));
        self::assertSame('board-' . $board->getId(), $host->attr('data-help-id'));
        self::assertSame('cancel_first', $host->attr('data-order'));
        self::assertSame('true', $host->attr('data-dialog'));
        self::assertSame($url, $crawler->filter('form#host-import-form')->attr('action'));
        self::assertCount(1, $crawler->filter('dialog#nowo-task-import-help-board-' . $board->getId()));
        self::assertCount(0, $crawler->filter('#nowo-task-board-import-form'), 'the bundle\'s content is replaced');

        // A refused upload: 422 with the host's content.
        $this->client->request('POST', $url, ['task_import_form' => ['source' => 'jira_csv', '_token' => PredictableCsrfTokenManager::value('task_import_form')]], [], self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->client->getCrawler()->filter('[data-testid="host-import-dialog"]'));

        // The page without the dialog header is unchanged.
        $this->client->request('GET', $url);
        self::assertStringContainsString('<html', (string) $this->client->getResponse()->getContent());
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="host-import-dialog"]'));
    }

    public function testTheHostTemplateIsNeverRenderedForSomeoneWhoMayNotImport(): void
    {
        self::$taskBoardConfig = ['web_ui' => ['templates' => ['import_dialog' => 'import_dialog_host.html.twig']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $other = $this->board('Other');
        $this->login($this->owner);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_IMPORT_TASKS) {
                $event->deny();
            }
        });

        $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/import', server: self::DIALOG);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="host-import-dialog"]'));

        $this->login($this->user('stranger@example.com'));
        $this->client->request('GET', self::BASE . '/board/' . $other->getId() . '/import', server: self::DIALOG);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="host-import-dialog"]'));
    }

    /** @return list<string> the test ids of the buttons at the end of the footer, in DOM order */
    private static function footerOrder(Crawler $crawler): array
    {
        return $crawler->filter('.nowo-task-dialog__actions-end button')->each(static fn (Crawler $button): string => (string) $button->attr('data-testid'));
    }
}
