<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\BoardDeleteCheckEvent;
use Nowo\TaskBoardBundle\Event\BoardUpdatedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Form\TaskBoardDeleteFormType;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function count;

/**
 * Since 3.11.0 (Beacon 2026-12-01): Edit board and Delete board — the header actions and the rows' actions for whoever
 * may manage the board, the on-demand dialogs (fragments for `X-Nowo-Dialog: 1`, full pages otherwise), the gates (404 /
 * 403), CSRF, the settings' base digest (REQ-RUNTIME-003 rule 4), the typed-name confirmation, the host's delete check
 * and the end of a big board's deletion after the response.
 */
final class BoardManagementUiTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    public function testTheBoardPagesAndTheIndexOfferEditAndDeleteToAManager(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        foreach (['/board/' . $board->getId() . '?view=board', '/board/' . $board->getId() . '/list', '/board/' . $board->getId() . '/gantt'] as $path) {
            $crawler = $this->client->request('GET', self::BASE . $path);
            self::assertResponseIsSuccessful($path);
            $edit = $crawler->filter('[data-testid="nowo-task-board-settings"]');
            self::assertCount(1, $edit, $path);
            self::assertSame(self::BASE . '/board/' . $board->getId() . '/settings', $edit->attr('data-nowo-ui-dialog-src'));
            self::assertSame('nowo-task-board-settings-modal', $edit->attr('data-nowo-ui-dialog-open'));
            self::assertSame(self::BASE . '/board/' . $board->getId() . '/delete', $crawler->filter('[data-testid="nowo-task-board-delete"]')->attr('data-nowo-ui-dialog-src'));
            self::assertCount(1, $crawler->filter('dialog#nowo-task-board-settings-modal'), $path);
            self::assertCount(1, $crawler->filter('dialog#nowo-task-board-delete-modal'), $path);
        }

        $crawler = $this->client->request('GET', self::BASE . '?boards=1');
        self::assertResponseIsSuccessful();
        $row = $crawler->filter('[data-testid="nowo-task-board-row-settings"]');
        self::assertCount(1, $row);
        self::assertStringContainsString('_target_path=', (string) $row->attr('href'));
        self::assertStringContainsString('Roadmap', (string) $row->attr('aria-label'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-row-delete"]'));
        self::assertCount(1, $crawler->filter('dialog#nowo-task-board-delete-modal'));
    }

    public function testWithoutTheManageDecisionNothingIsOfferedAndTheRoutesRefuse(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $this->denyManage();

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '?view=board');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-settings"]'));
        self::assertCount(0, $crawler->filter('dialog#nowo-task-board-settings-modal'));
        $crawler = $this->client->request('GET', self::BASE . '?boards=1');
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-row-settings"]'));

        foreach (['/settings', '/delete'] as $path) {
            $this->client->request('GET', self::BASE . '/board/' . $board->getId() . $path, server: self::DIALOG);
            self::assertResponseStatusCodeSame(403, $path);
            $this->client->request('POST', self::BASE . '/board/' . $board->getId() . $path, [], server: self::DIALOG);
            self::assertResponseStatusCodeSame(403, $path);
        }
    }

    public function testNobodySignedInIsRefused(): void
    {
        $board = $this->board();
        $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/settings');
        self::assertContains($this->client->getResponse()->getStatusCode(), [302, 401, 403]);
    }

    public function testABoardThePersonCannotSeeIsNotFound(): void
    {
        $board = $this->board();
        $this->login($this->user('stranger@example.com'));
        foreach (['/settings', '/delete'] as $path) {
            $this->client->request('GET', self::BASE . '/board/' . $board->getId() . $path, server: self::DIALOG);
            self::assertResponseStatusCodeSame(404, $path);
            $this->client->request('GET', self::BASE . '/board/missing' . $path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    /** Since 3.11.1 (audit ZGN-I7): another tenant's board is a 404 on both routes, GET and POST, and nothing changes. */
    public function testABoardOfAnotherTenantIsNotFound(): void
    {
        self::$taskBoardConfig = ['tenancy' => ['enabled' => true, 'tenant_paths' => [['path' => '/t/{tenantSlug}', 'name_prefix' => 't_']]]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board(tenantKey: 'acme');
        $this->login($this->owner);

        // Its own tenant opens it.
        $this->client->request('GET', '/t/acme/board/' . $board->getId() . '/settings', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        foreach (['/t/other', self::BASE] as $prefix) {
            foreach (['/settings', '/delete'] as $path) {
                $url = $prefix . '/board/' . $board->getId() . $path;
                $this->client->request('GET', $url, server: self::DIALOG);
                self::assertResponseStatusCodeSame(404, 'GET ' . $url);
                $this->client->request('GET', $url);
                self::assertResponseStatusCodeSame(404, 'GET page ' . $url);
            }
            $this->client->request('POST', $prefix . '/board/' . $board->getId() . '/settings', ['task_board_settings' => ['name' => 'Taken over']], server: self::DIALOG);
            self::assertResponseStatusCodeSame(404, 'POST settings ' . $prefix);
            $this->client->request('POST', $prefix . '/board/' . $board->getId() . '/delete', ['task_board_delete' => ['confirmName' => 'Roadmap', '_token' => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID)]], server: self::DIALOG);
            self::assertResponseStatusCodeSame(404, 'POST delete ' . $prefix);
        }
        self::assertSame('Roadmap', $this->reload($board)->getName());
    }

    /** Since 3.11.1 (audit ZGN-I4): both forms keep their CSRF token when the framework's forms default it off. */
    public function testTheFormsForceCsrfWhateverTheFrameworkDefault(): void
    {
        self::$taskBoardConfig = ['__form_csrf_off' => true];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $this->login($this->owner);

        foreach (['/settings' => 'task_board_settings', '/delete' => 'task_board_delete'] as $path => $form) {
            $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . $path, server: self::DIALOG);
            self::assertResponseIsSuccessful();
            self::assertCount(1, $crawler->filter('input[name="' . $form . '[_token]"]'), $path);
        }
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => ['name' => 'Mine']], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Roadmap', $this->reload($board)->getName());
    }

    /** Since 3.11.1 (audit ZGN-L3): the confirmation and the host's check count every task the eraser erases, archived ones too. */
    public function testTheDeleteCountIncludesArchivedTasks(): void
    {
        $board = $this->board();
        $this->task($board, 'Active');
        $archived = $this->task($board, 'Archived');
        $archived->archive('user');
        $this->em->flush();
        $this->login($this->owner);
        $counted = [];
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_DELETE_CHECK, static function (BoardDeleteCheckEvent $event) use (&$counted): void {
            $counted[] = $event->taskCount;
        });

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('2 tasks', $crawler->filter('[data-testid="nowo-task-board-delete-summary"]')->text());
        self::assertSame([2], $counted);
    }

    public function testTheSettingsDialogShowsTheBoardAndSavesIt(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $updated = [];
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_UPDATED, static function (BoardUpdatedEvent $event) use (&$updated): void {
            $updated[] = $event->changed;
        });

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/settings', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('<html', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $form = $crawler->filter('form#nowo-task-board-settings-form');
        self::assertCount(1, $form);
        self::assertSame('Roadmap', $crawler->filter('input[name="task_board_settings[name]"]')->attr('value'));
        self::assertSame(BoardSettingsDigest::of($board), $crawler->filter('input[name="task_board_settings[baseDigest]"]')->attr('value'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-board-settings-advanced"] input[name="task_board_settings[slug]"]'));
        $actions = $crawler->filter('[data-nowo-ui-dialog-actions] button');
        self::assertSame('nowo-task-board-settings-submit', $actions->first()->attr('data-testid'), 'Save first');

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => [
            'name'        => '  Launch plan ',
            'description' => 'Everything for the launch',
            'slug'        => 'launch',
            'baseDigest'  => BoardSettingsDigest::of($board),
            '_token'      => PredictableCsrfTokenManager::value('task_board_settings'),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204, (string) $this->client->getResponse()->getContent());
        self::assertSame(self::BASE . '/board/' . $board->getId(), $this->client->getResponse()->headers->get('X-Nowo-Redirect'));
        $saved = $this->reload($board);
        self::assertSame('Launch plan', $saved->getName());
        self::assertSame('Everything for the launch', $saved->getDescription());
        self::assertSame('launch', $saved->getSlug());
        self::assertSame([['name', 'description', 'slug']], $updated);
        self::assertContains('info TaskBoard write: {action}', $this->logLines());

        // An empty slug keeps the current one; nothing else changed: no event.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings?_target_path=' . rawurlencode(self::BASE . '?boards=1'), ['task_board_settings' => [
            'name'        => 'Launch plan',
            'description' => 'Everything for the launch',
            'slug'        => '',
            'baseDigest'  => BoardSettingsDigest::of($saved),
            '_token'      => PredictableCsrfTokenManager::value('task_board_settings'),
        ]]);
        self::assertResponseRedirects(self::BASE . '?boards=1');
        self::assertSame('launch', $this->reload($board)->getSlug());
        self::assertCount(1, $updated);

        // A target that is not a local path is ignored: back to the board.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings?_target_path=' . rawurlencode('//evil.example/x'), ['task_board_settings' => [
            'name'       => 'Launch plan',
            'baseDigest' => BoardSettingsDigest::of($this->reload($board)),
            '_token'     => PredictableCsrfTokenManager::value('task_board_settings'),
        ]]);
        self::assertResponseRedirects(self::BASE . '/board/' . $board->getId());
    }

    public function testASettingsSaveWritesTheColumnWidthOnlyWhenTheRequestCarriesIt(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $board->setColumnWidth('wide');
        $this->em->flush();

        // A host template without the width fields (ZHE-I1): the width stays.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => [
            'name'       => 'Renamed',
            'baseDigest' => BoardSettingsDigest::of($board),
            '_token'     => PredictableCsrfTokenManager::value('task_board_settings'),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204, (string) $this->client->getResponse()->getContent());
        $saved = $this->reload($board);
        self::assertSame('Renamed', $saved->getName());
        self::assertSame('wide', $saved->getColumnWidth());

        // A request that carries it writes it.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => [
            'name'        => 'Renamed',
            'columnWidth' => 'narrow',
            'baseDigest'  => BoardSettingsDigest::of($saved),
            '_token'      => PredictableCsrfTokenManager::value('task_board_settings'),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204, (string) $this->client->getResponse()->getContent());
        self::assertSame('narrow', $this->reload($board)->getColumnWidth());
    }

    public function testASettingsSaveOfAChangedBoardOrATakenSlugIsRefused(): void
    {
        $board = $this->board();
        $this->board('Other');
        $this->login($this->owner);
        $other = $this->em->getRepository(TaskBoard::class)->findOneBy(['name' => 'Other']);
        self::assertInstanceOf(TaskBoard::class, $other);

        // The digest of settings someone else saved meanwhile: 409, nothing written.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => [
            'name'       => 'Mine',
            'slug'       => '',
            'baseDigest' => BoardSettingsDigest::ofValues('Before', null, null, 'before'),
            '_token'     => PredictableCsrfTokenManager::value('task_board_settings'),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('meanwhile', (string) $this->client->getResponse()->getContent());
        self::assertSame('Roadmap', $this->reload($board)->getName());

        // Another board's slug in the same tenant: 422 with the error, nothing written.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => [
            'name'       => 'Mine',
            'slug'       => $other->getSlug(),
            'baseDigest' => BoardSettingsDigest::of($this->reload($board)),
            '_token'     => PredictableCsrfTokenManager::value('task_board_settings'),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('slug', (string) $this->client->getResponse()->getContent());
        self::assertSame('Roadmap', $this->reload($board)->getName());

        // A blank name or a bad token: 422, nothing written; the full page without the dialog header.
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => ['name' => ' ', '_token' => PredictableCsrfTokenManager::value('task_board_settings')]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('<html', (string) $this->client->getResponse()->getContent());
        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/settings', ['task_board_settings' => ['name' => 'Mine', '_token' => 'forged']], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Roadmap', $this->reload($board)->getName());
    }

    public function testTheSettingsPageWithoutJavaScript(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/settings');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form input[name="task_board_settings[name]"]'));
        self::assertGreaterThan(0, $crawler->filter('a[href="' . self::BASE . '/board/' . $board->getId() . '"]')->count(), 'the board in the trail and Cancel');

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form input[name="task_board_delete[confirmName]"]'));
    }

    public function testTheDeleteDialogAsksForTheNameAndShowsTheHostsWarnings(): void
    {
        $board = $this->board();
        $this->task($board, 'One');
        $this->task($board, 'Two');
        $this->login($this->owner);
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_DELETE_CHECK, static function (BoardDeleteCheckEvent $event): void {
            $event->addWarning('2 automations use this board.');
            $event->addWarning('  ');
        });

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('2 tasks', $crawler->filter('[data-testid="nowo-task-board-delete-summary"]')->text());
        self::assertSame(['2 automations use this board.'], $crawler->filter('[data-testid="nowo-task-board-delete-warnings"] li')->each(static fn ($li): string => $li->text()));
        self::assertSame('Roadmap', $crawler->filter('form#nowo-task-board-delete-form')->attr('data-nowo-task-board-delete-confirm-name-value'));
        self::assertSame('nowo-task-board-delete-submit', $crawler->filter('[data-nowo-ui-dialog-actions] button')->first()->attr('data-testid'), 'Delete first');

        // A wrong name or token deletes nothing (422).
        foreach ([['roadmap', PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID)], ['Roadmap', 'forged']] as [$typed, $token]) {
            $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/delete', ['task_board_delete' => ['confirmName' => $typed, '_token' => $token]], server: self::DIALOG);
            self::assertResponseStatusCodeSame(422, $typed . ' / ' . $token);
            self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $board->getId()));
        }
    }

    public function testDeletingTheBoardErasesItsTasksAndGoesBackToTheBoards(): void
    {
        $board = $this->board();
        $kept  = $this->board('Kept');
        $this->task($board, 'One');
        $this->task($kept, 'Other');
        $this->login($this->owner);
        $deleted = [];
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_DELETED, static function (object $event) use (&$deleted): void {
            $deleted[] = $event;
        });

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/delete?_target_path=' . rawurlencode(self::BASE . '/board/' . $board->getId()), ['task_board_delete' => [
            'confirmName' => ' Roadmap ',
            '_token'      => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(self::BASE . '?boards=1', $this->client->getResponse()->headers->get('X-Nowo-Redirect'), 'never back to the deleted board');
        $this->em->clear();
        self::assertNull($this->em->find(TaskBoard::class, $board->getId()));
        self::assertCount(1, $this->em->getRepository(Task::class)->findAll());
        self::assertCount(1, $deleted);

        // A target elsewhere is kept; without the dialog header a redirect.
        $this->client->request('POST', self::BASE . '/board/' . $kept->getId() . '/delete?_target_path=' . rawurlencode('/tools/elsewhere'), ['task_board_delete' => [
            'confirmName' => 'Kept',
            '_token'      => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID),
        ]]);
        self::assertResponseRedirects('/tools/elsewhere');
    }

    public function testAHostRefusalShowsWhyAndDeletesNothing(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $reason = 'Archive the project first.';
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_DELETE_CHECK, static function (BoardDeleteCheckEvent $event) use (&$reason): void {
            $event->refuse($reason);
        });

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete', server: self::DIALOG);
        self::assertSame('Archive the project first.', $crawler->filter('[data-testid="nowo-task-board-delete-refused"]')->text());
        self::assertCount(0, $crawler->filter('form#nowo-task-board-delete-form'));

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/delete', ['task_board_delete' => [
            'confirmName' => 'Roadmap',
            '_token'      => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID),
        ]], server: self::DIALOG);
        self::assertResponseStatusCodeSame(409);
        self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $board->getId()));

        // A refusal without a reason gets the bundle's text; the page without JavaScript shows it with no form.
        $reason  = '';
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/delete');
        self::assertResponseIsSuccessful();
        self::assertSame('This board cannot be deleted.', $crawler->filter('[data-testid="nowo-task-board-delete-refused"]')->text());
        self::assertCount(0, $crawler->filter('input[name="task_board_delete[confirmName]"]'));
    }

    public function testABigBoardIsFinishedAfterTheResponse(): void
    {
        $board = $this->board();
        $this->chain($board, 3);
        $this->slowEraser();
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/delete', ['task_board_delete' => [
            'confirmName' => 'Roadmap',
            '_token'      => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID),
        ]]);
        self::assertResponseRedirects(self::BASE . '?boards=1');
        // The first slice erased one task; the rest went on at kernel.terminate, after the response.
        $this->em->clear();
        self::assertNull($this->em->find(TaskBoard::class, $board->getId()));
        self::assertCount(0, $this->em->getRepository(Task::class)->findAll());
        self::assertContains('info TaskBoard write: {action}', $this->logLines());
        $actions = array_map(static fn (array $record): mixed => $record['context']['action'] ?? null, $this->logger()->records);
        self::assertContains('board_delete_progress', $actions);
        self::assertContains('board_delete_continued', $actions);
    }

    public function testABoardTooBigForTheContinuationIsLeftForAnotherDelete(): void
    {
        $board = $this->board();
        $this->chain($board, 18);
        $this->slowEraser();
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . '/board/' . $board->getId() . '/delete', ['task_board_delete' => [
            'confirmName' => 'Roadmap',
            '_token'      => PredictableCsrfTokenManager::value(TaskBoardDeleteFormType::CSRF_TOKEN_ID),
        ]]);
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $board->getId()), 'still there: delete it again');
        self::assertSame(2, count($this->em->getRepository(Task::class)->findAll()));
        self::assertContains('warning TaskBoard: a board deletion did not finish after the response; delete the board again to go on.', $this->logLines());
    }

    /** @return list<string> "<level> <message>" of every record */
    private function logLines(): array
    {
        return array_map(static fn (array $record): string => $record['level'] . ' ' . $record['message'], $this->logger()->records);
    }

    private function denyManage(): void
    {
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE) {
                $event->deny();
            }
        });
    }

    /** An eraser whose time budget is over after every batch: each call erases one level of leaves. */
    private function slowEraser(): void
    {
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::getContainer()->set(TaskBoardEraser::class, new TaskBoardEraser($this->em, $checker, $this->dispatcher(), null, new TickingClock(), timeBudgetSeconds: 1, cursorSecret: 'test-secret'));
    }

    /** Tasks each under the previous one: a slice erases the one leaf, then its time is over. */
    private function chain(TaskBoard $board, int $length): void
    {
        $parent = null;
        for ($index = 0; $index < $length; ++$index) {
            $parent = $this->task($board, 'Task ' . $index, parent: $parent);
        }
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private function reload(TaskBoard $board): TaskBoard
    {
        $this->em->clear();
        $fresh = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $fresh);

        return $fresh;
    }
}

/** A clock that moves 2 seconds forward on every read: every batch overruns a 1-second budget, no cursor expires. */
final class TickingClock implements ClockInterface
{
    private int $now = 1_790_000_000;

    public function now(): DateTimeImmutable
    {
        $this->now += 2;

        return new DateTimeImmutable('@' . $this->now);
    }
}
