<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Controller\TaskBoardManageController;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PreferredViewResolver;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * Since 3.20.0 (Beacon 2026-12-15, "Your boards" list): the row is the link (the large name), a muted meta line, the views
 * as one group of icons with the default view marked, Edit / Move to trash / Empty board in the row's kebab (nothing red
 * inline), and a card header with the title, New board and Trash (N) — the same actions as the page's own, shown and
 * hidden together.
 */
final class BoardIndexListUxTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    protected function setUp(): void
    {
        self::$taskBoardConfig = self::$taskBoardConfig !== [] ? self::$taskBoardConfig : ['trash' => ['enabled' => true], 'board' => ['default_view_resolver' => 'app.default_view']];
        parent::setUp();
    }

    public function testTheRowIsTheLinkWithItsMetaViewsAndKebab(): void
    {
        $board = $this->board('Roadmap');
        $open  = $this->task($board, 'Open');
        $this->task($board, 'Done')->markCompleted();
        $open->addMember(new TaskMember($open, $this->user('ann@example.com'), TaskMemberRole::Assignee));
        $this->em->flush();
        $resolver = self::getContainer()->get('app.default_view');
        self::assertInstanceOf(PreferredViewResolver::class, $resolver);
        $resolver->view = 'list';
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();
        $row = $crawler->filter('[data-testid="nowo-task-board-list-item"]');
        self::assertCount(1, $row);
        $name = $row->filter('a.nowo-task-board-list__name--row');
        self::assertSame('Roadmap', $name->text());
        self::assertSame(self::BASE . '/board/' . $board->getId(), $name->attr('href'));
        self::assertSame('2 tasks, 1 open', $row->filter('[data-testid="nowo-task-board-row-tasks"]')->text());
        self::assertCount(1, $row->filter('[data-testid="nowo-task-board-row-activity"] time[datetime]'));
        self::assertCount(1, $row->filter('[data-testid="nowo-task-board-row-people"]'));

        // The views: icon links named for a screen reader, the one the board opens in marked.
        $views = $row->filter('.nowo-task-board-list__views--icons a');
        self::assertSame(['Open Roadmap as a board', 'Open Roadmap as a list', 'Open Roadmap as a Gantt chart'], $views->each(static fn (Crawler $a): ?string => $a->attr('aria-label')));
        self::assertSame(['nowo-task-board-view-list'], $row->filter('a.is-current')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertStringContainsString('(opens by default)', $row->filter('.nowo-task-board-list__views--icons')->text());

        // Edit, Move to trash (neutral) and Empty board (red) in the kebab; nothing red inline.
        $menu = $row->filter('[data-testid="nowo-task-board-row-menu"]');
        self::assertSame(['nowo-task-board-row-settings', 'nowo-task-board-row-delete', 'nowo-task-board-row-empty'], $menu->filter('[role="menuitem"]')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertSame(['nowo-task-board-row-empty'], $menu->filter('.nowo-ui-kebab__item--danger')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertSame('Empty board “Roadmap”', $menu->filter('[data-testid="nowo-task-board-row-empty"]')->attr('data-nowo-ui-dialog-title'));
        self::assertCount(0, $row->filter('.nowo-task-board-list__manage'));

        // The card header: the title, then Trash and, at the top right, New board.
        $header = $crawler->filter('[data-testid="nowo-task-board-index-header"]');
        self::assertSame('Boards', $header->filter('h2')->text());
        self::assertSame(['nowo-task-board-trash-link', 'nowo-task-board-new-card'], $header->filter('.nowo-task-board-index__actions [data-testid]')->each(static fn (Crawler $a): ?string => $a->attr('data-testid')));
        self::assertSame('Trash', $header->filter('[data-testid="nowo-task-board-trash-link"]')->text());
    }

    public function testTrashCountsTheBatchesThePersonMayManage(): void
    {
        $roadmap = $this->board('Roadmap');
        $old     = $this->board('Old');
        $this->login($this->owner);
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $trash->trashBoard($old, $this->owner);

        $crawler = $this->client->request('GET', self::BASE);
        self::assertSame('Trash (1)', $crawler->filter('[data-testid="nowo-task-board-index-header"] [data-testid="nowo-task-board-trash-link"]')->text());
        self::assertSame('Trash (1)', $crawler->filter('[data-testid="nowo-task-board-trash-action"]')->text());
        // The stand-alone link a host template may still include (3.15 `_trash_link`): the same count, capped.
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $link = new Crawler($twig->render('@NowoTaskBoardBundle/manage/_trash_link.html.twig', ['count' => TaskBoardManageController::TRASH_COUNT_CAP + 1]));
        self::assertSame('Trash (50+)', $link->filter('[data-testid="nowo-task-board-trash-link"]')->text());
        self::assertSame('Trash', (new Crawler($twig->render('@NowoTaskBoardBundle/manage/_trash_link.html.twig')))->filter('a')->text());

        // The Move to trash dialog's submit is neutral, not red.
        $dialog = $this->client->request('GET', self::BASE . '/board/' . $roadmap->getId() . '/delete', server: ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('danger', (string) $dialog->filter('[data-testid="nowo-task-board-delete-submit"]')->attr('class'));
    }

    /** ZKQ-L-2: the count holds only the batches of this tenant that the viewer may manage. */
    public function testTrashCountLeavesOutBatchesTheViewerMayNotManage(): void
    {
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $bob = $this->user('bob@example.com');
        // The owner's batch, on a board Bob did not create (resource scoping is on): not Bob's to manage.
        $trash->trashBoard($this->board('Owners'), $this->owner);
        $mine = $this->board('Mine', creator: $bob);
        $this->login($bob);

        $crawler = $this->client->request('GET', self::BASE);
        self::assertSame('Trash', $crawler->filter('[data-testid="nowo-task-board-trash-link"]')->text(), 'another manager\'s batch is not counted');
        self::assertSame('Trash', $crawler->filter('[data-testid="nowo-task-board-trash-action"]')->text());

        // The private manager is dropped at every request boundary: read the board again.
        $mine = $this->em->find(TaskBoard::class, $mine->getId());
        self::assertInstanceOf(TaskBoard::class, $mine);
        $trash->trashBoard($mine, $this->em->find(AppUser::class, $bob->getId()) ?? $bob);
        $crawler = $this->client->request('GET', self::BASE);
        self::assertSame('Trash (1)', $crawler->filter('[data-testid="nowo-task-board-trash-link"]')->text(), 'only his own batch');
    }

    /** ZKQ-L-2: another tenant's batch is not counted. */
    public function testTrashCountLeavesOutAnotherTenantsBatch(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true], 'tenancy' => ['enabled' => true, 'tenant_paths' => [['path' => '/t/{tenantSlug}', 'name_prefix' => 't_']]]];
        self::ensureKernelShutdown();
        $this->setUp();
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $this->board('Acme', tenantKey: 'acme');
        $trash->trashBoard($this->board('Other', tenantKey: 'other'), $this->owner);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', '/t/acme');
        self::assertResponseIsSuccessful();
        self::assertSame('Trash', $crawler->filter('[data-testid="nowo-task-board-trash-link"]')->text());
        $trash->trashBoard($this->board('Acme two', tenantKey: 'acme'), $this->owner);
        $crawler = $this->client->request('GET', '/t/acme');
        self::assertSame('Trash (1)', $crawler->filter('[data-testid="nowo-task-board-trash-link"]')->text());
    }

    /** ZKQ-I-3: with `trash.page: false` there is no link and no count is computed. */
    public function testNoTrashPageMeansNoCountAndNoLink(): void
    {
        self::$taskBoardConfig = ['trash' => ['enabled' => true, 'page' => false]];
        self::ensureKernelShutdown();
        $this->setUp();
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $trash->trashBoard($this->board('Old'), $this->owner);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-board-trash-link"]'));
    }

    /** Owner rule: the card header's actions and the page's actions come from one definition — both or neither. */
    public function testTheCardHeaderAndThePageActionsShowAndHideTogether(): void
    {
        foreach ([
            'may create, trash page' => [['trash' => ['enabled' => true]], 1, 1],
            'may not create'         => [['trash' => ['enabled' => true], 'security' => ['create_roles' => ['ROLE_ADMIN']]], 0, 1],
            'no trash page'          => [['trash' => ['enabled' => true, 'page' => false]], 1, 0],
            'no trash'               => [['security' => ['create_roles' => ['ROLE_ADMIN']]], 0, 0],
        ] as $case => [$config, $new, $trash]) {
            self::$taskBoardConfig = $config;
            self::ensureKernelShutdown();
            parent::setUp();
            $this->board('Roadmap');
            $this->login($this->owner);

            $crawler = $this->client->request('GET', self::BASE);
            self::assertResponseIsSuccessful($case);
            $card = $crawler->filter('[data-testid="nowo-task-board-index-header"]');
            self::assertCount($new, $card->filter('[data-testid="nowo-task-board-new-card"]'), $case);
            self::assertCount($new, $crawler->filter('[data-testid="nowo-task-board-new"]'), $case);
            self::assertCount($trash, $card->filter('[data-testid="nowo-task-board-trash-link"]'), $case);
            self::assertCount($trash, $crawler->filter('[data-testid="nowo-task-board-trash-action"]'), $case);
            if ($trash === 1) {
                self::assertSame($card->filter('[data-testid="nowo-task-board-trash-link"]')->attr('href'), $crawler->filter('[data-testid="nowo-task-board-trash-action"]')->attr('href'), $case);
            }
        }
    }
}
