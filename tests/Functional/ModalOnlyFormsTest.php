<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Controller\TaskBoardSettingsController;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\PreferredViewResolver;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\UiKitBundle\Dialog\RemoteDialog;
use Nowo\UiKitBundle\Dialog\RemoteDialogReopen;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function http_build_query;
use function parse_str;
use function parse_url;

use const PHP_URL_PATH;
use const PHP_URL_QUERY;

/**
 * Since 3.17.0 (TB-MODAL-ONLY, Beacon D-20261202-14): the form pages of the bundle are dialogs where they are opened —
 * Edit board, Delete board, Empty board, Import, Add / Edit custom field, Delete for good. A direct GET of one (the
 * address bar, a bookmark, a link from another site) lands on its page with the dialog open (UiKit's direct GET); a link
 * followed inside the app keeps the form page (no JavaScript); a denied person keeps the 404; the dialog fetch and the
 * POSTs are unchanged.
 */
final class ModalOnlyFormsTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    /** A top-level navigation from the address bar. */
    private const ADDRESS_BAR = ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_SEC_FETCH_SITE' => 'none'];

    /** A link followed inside the app. */
    private const SAME_ORIGIN = ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    private TaskBoard $board;

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true], 'board' => ['default_view_resolver' => 'app.default_view']];
        parent::setUp();
        $this->board = $this->board('Modal');
    }

    public function testADirectGetOpensTheDialogOnItsPage(): void
    {
        $this->login($this->owner);
        $id    = $this->board->getId();
        $field = $this->field();

        foreach ([
            [self::BASE . $id . '/settings', 'nowo_task_board_board_settings', self::BASE . $id, TaskBoardSettingsController::SETTINGS_DIALOG, ['boardId' => $id]],
            [self::BASE . $id . '/delete', 'nowo_task_board_board_delete', self::BASE . $id, TaskBoardSettingsController::DELETE_DIALOG, ['boardId' => $id]],
            [self::BASE . $id . '/empty', 'nowo_task_board_board_empty', self::BASE . $id, TaskBoardSettingsController::DELETE_DIALOG, ['boardId' => $id]],
            [self::BASE . $id . '/import', 'nowo_task_board_board_import', self::BASE . $id, TaskBoardPages::IMPORT_DIALOG, ['boardId' => $id]],
            [self::BASE . $id . '/fields/new', 'nowo_task_board_board_field_new', self::BASE . $id . '/fields', TaskBoardPages::FIELD_DIALOG, ['boardId' => $id]],
            [self::BASE . $id . '/fields/' . $field->getId(), 'nowo_task_board_board_field_edit', self::BASE . $id . '/fields', TaskBoardPages::FIELD_DIALOG, ['boardId' => $id, 'fieldId' => $field->getId()]],
        ] as [$url, $route, $page, $dialog, $params]) {
            $this->client->request('GET', $url, server: self::ADDRESS_BAR);
            self::assertResponseStatusCodeSame(302, $url);
            $location = (string) $this->client->getResponse()->headers->get('Location');
            self::assertSame($page, parse_url($location, PHP_URL_PATH), $url);
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
            self::assertSame(['route' => $route, 'params' => $params], $query['_dialog'] ?? null, $url);

            // The page opens the dialog on that route (the router builds the URL again).
            $crawler = $this->client->request('GET', $location, server: self::SAME_ORIGIN);
            self::assertResponseIsSuccessful($location);
            $shell = $crawler->filter('#' . $dialog);
            self::assertCount(1, $shell, $dialog);
            self::assertSame($route, $shell->attr(RemoteDialogReopen::ATTR_ROUTE), $url);
            self::assertSame($url, $shell->attr(RemoteDialogReopen::ATTR_URL), $url);

            // A link followed inside the app keeps the form page (the no-JavaScript path).
            $this->client->request('GET', $url, server: self::SAME_ORIGIN);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testTheBoardKeepsItsViewWhenItReopensADialog(): void
    {
        $resolver = self::getContainer()->get('app.default_view');
        self::assertInstanceOf(PreferredViewResolver::class, $resolver);
        $resolver->view = 'list';
        $this->login($this->owner);
        $id = $this->board->getId();

        $this->client->request('GET', self::BASE . $id, server: self::ADDRESS_BAR);
        self::assertResponseRedirects(self::BASE . $id . '/list');
        $this->client->request('GET', self::BASE . $id . '?' . http_build_query(['_dialog' => ['route' => 'nowo_task_board_board_settings', 'params' => ['boardId' => $id]]]), server: self::ADDRESS_BAR);
        self::assertResponseIsSuccessful();
    }

    public function testTheTrashPageReopensDeleteForGood(): void
    {
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $entry = $trash->trashTasks([$this->task($this->board, 'Gone')], $this->owner);
        $this->login($this->owner);

        $url = '/tools/task-board/trash/' . $entry->getId() . '/purge';
        $this->client->request('GET', $url, server: self::ADDRESS_BAR);
        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertSame('/tools/task-board/trash', parse_url($location, PHP_URL_PATH));
        $crawler = $this->client->request('GET', $location, server: self::SAME_ORIGIN);
        self::assertResponseIsSuccessful();
        self::assertSame($url, $crawler->filter('#' . TaskBoardSettingsController::DELETE_DIALOG)->attr(RemoteDialogReopen::ATTR_URL));
    }

    public function testADeniedPersonIsNeverRedirected(): void
    {
        $stranger = $this->user('stranger@example.com');
        $this->login($stranger);
        foreach (['/settings', '/delete', '/import', '/fields/new'] as $suffix) {
            $this->client->request('GET', self::BASE . $this->board->getId() . $suffix, server: self::ADDRESS_BAR);
            self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404], $suffix);
        }
        $this->client->request('GET', self::BASE . 'unknown/settings', server: self::ADDRESS_BAR);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheCustomFieldFormIsADialogWithItsOpeners(): void
    {
        $this->login($this->owner);
        $id    = $this->board->getId();
        $field = $this->field();

        $crawler = $this->client->request('GET', self::BASE . $id . '/fields');
        self::assertResponseIsSuccessful();
        $add = $crawler->filter('[data-testid="nowo-task-field-add"]');
        self::assertSame('dialog', $add->attr('aria-haspopup'));
        self::assertSame(self::BASE . $id . '/fields/new', $add->attr('href'));
        self::assertCount(1, $crawler->filter('#' . TaskBoardPages::FIELD_DIALOG));
        self::assertSame(TaskBoardPages::FIELD_DIALOG, $crawler->filter('[data-testid="nowo-task-field-edit"]')->attr('data-nowo-ui-dialog-open'));

        // The fragment: the form alone, Save first.
        $crawler = $this->client->request('GET', self::BASE . $id . '/fields/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringNotContainsString('<html', (string) $this->client->getResponse()->getContent());
        $form = $crawler->filter('form#nowo-task-field-form');
        self::assertCount(1, $form);
        self::assertSame('submit', $crawler->filter('form#nowo-task-field-form [data-nowo-ui-region="actions"] button, [form="nowo-task-field-form"]')->first()->attr('type'));

        // An invalid post re-renders the fragment with 422; a valid one answers 204 with the list to load.
        $this->client->submit($form->form(), ['task_board_custom_field[name]' => ''], self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('form#nowo-task-field-form');
        $crawler = $this->client->request('GET', self::BASE . $id . '/fields/new', server: self::DIALOG);
        $this->client->submit($crawler->filter('form#nowo-task-field-form')->form(), ['task_board_custom_field[name]' => 'Stage', 'task_board_custom_field[type]' => 'text'], self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(self::BASE . $id . '/fields', $this->client->getResponse()->headers->get(RemoteDialog::REDIRECT_HEADER));

        // Edit in the dialog.
        $crawler = $this->client->request('GET', self::BASE . $id . '/fields/' . $field->getId(), server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form#nowo-task-field-form')->form(), ['task_board_custom_field[name]' => 'Renamed'], self::DIALOG);
        self::assertResponseStatusCodeSame(204);

        // Without JavaScript the pages answer as before.
        $crawler = $this->client->request('GET', self::BASE . $id . '/fields/new');
        self::assertCount(1, $crawler->filter('html'));
        $this->client->submit($crawler->filter('form[name="task_board_custom_field"]')->form(), ['task_board_custom_field[name]' => 'Plain', 'task_board_custom_field[type]' => 'text']);
        self::assertResponseRedirects(self::BASE . $id . '/fields');
    }

    public function testTheImportOpenerAndItsDialog(): void
    {
        $this->login($this->owner);
        $id      = $this->board->getId();
        $crawler = $this->client->request('GET', self::BASE . $id . '?view=board');
        $import  = $crawler->filter('[data-testid="nowo-task-board-import"]');
        self::assertCount(1, $import);
        self::assertSame('dialog', $import->attr('aria-haspopup'));
        self::assertSame(TaskBoardPages::IMPORT_DIALOG, $import->attr('data-nowo-ui-dialog-open'));
        self::assertCount(1, $crawler->filter('#' . TaskBoardPages::IMPORT_DIALOG));

        $crawler = $this->client->request('GET', self::BASE . $id . '/import', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-import-help"]'));
    }

    private function field(): TaskCustomField
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $fields = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);

        return $fields->define($this->owner, $board, null, 'Budget', CustomFieldType::Text);
    }
}
