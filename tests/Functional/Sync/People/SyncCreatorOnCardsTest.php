<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync\People;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Service\TaskBoardQueryInterface;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPerson;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPersonMapping;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePerson;
use Nowo\TaskBoardBundle\Sync\View\SyncPeopleViewProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\View\TaskView;
use ReflectionProperty;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_keys;
use function array_map;
use function json_decode;
use function sort;
use function strtoupper;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.16.0 (TB-SYNC-CREATOR, Beacon spec 208 FR-010): the remote creator who is no member here on the board cards
 * (`sync.creator.on_cards`) and the list rows (`sync.creator.on_list`, a Created by column and filter), read in one
 * query for the page; `TaskCriteria::createdBy('person:<id>')`.
 */
final class SyncCreatorOnCardsTest extends PeopleFunctionalTestCase
{
    /** @var array<string, mixed> */
    private static array $creatorConfig = ['on_cards' => true, 'on_list' => true];

    protected function tearDown(): void
    {
        self::$creatorConfig = ['on_cards' => true, 'on_list' => true];
        parent::tearDown();
    }

    protected static function syncConfig(): array
    {
        $config                    = parent::syncConfig();
        $config['sync']['creator'] = self::$creatorConfig;

        return $config;
    }

    public function testTheProviderReadsThePageInOneQueryAndKeepsOnlyExternalCreators(): void
    {
        [$tasks, $people] = $this->scenario();
        $views            = $this->views();

        $creators = $views->externalCreatorsOf($tasks);
        $ids      = array_keys($creators);
        sort($ids);
        $expected = [$tasks['mapped_no_access']->getId(), $tasks['unmatched']->getId(), $tasks['forgotten']->getId()];
        sort($expected);
        self::assertSame($expected, $ids, 'a creator mapped to a viewer, a local task and a task without creator are left out');
        self::assertSame('User 1', $creators[$tasks['mapped_no_access']->getId()]->name);
        self::assertFalse($creators[$tasks['mapped_no_access']->getId()]->boardAccess);
        self::assertSame('User 2', $creators[$tasks['unmatched']->getId()]->name);
        self::assertNull($creators[$tasks['unmatched']->getId()]->boardAccess);
        self::assertSame('Former ClickUp person #1', $creators[$tasks['forgotten']->getId()]->name);
        self::assertSame($people['unmatched']->getId(), $creators[$tasks['unmatched']->getId()]->personId);

        // Every task of the page was read by that one preload: the per-card calls read memory.
        $memo = new ReflectionProperty(SyncPeopleViewProvider::class, 'items');
        /** @var array<string, mixed> $items */
        $items = $memo->getValue($views);
        foreach ($tasks as $task) {
            self::assertArrayHasKey($task->getId(), $items);
        }
        self::assertFalse($items[$tasks['local']->getId()]);
        // A second preload of the same tasks reads nothing again; a generator works too.
        $views->preloadCreators($tasks);
        self::assertCount(3, $views->externalCreatorsOf((static fn () => yield from $tasks)()));

        // Worker mode: kernel.reset forgets the rows and the access decisions.
        $views->reset();
        self::assertSame([], $memo->getValue($views));
        self::assertSame([], (new ReflectionProperty(SyncPeopleViewProvider::class, 'views'))->getValue($views));

        // The filter's options: the host creators and the remote people, names only (never an e-mail), sorted.
        $choices = $views->creatorChoices($tasks);
        self::assertSame('User 2 (ClickUp)', $choices['person:' . $people['unmatched']->getId()]);
        // Since 3.34.0: UserLabel::display() (the owner has no name), never the e-mail.
        self::assertSame('#' . $this->owner->getId(), $choices['user:' . $this->owner->getId()]);
        self::assertArrayNotHasKey('person:' . $people['member']->getId(), $choices, 'a creator who is a member is the user');
        foreach ($choices as $label) {
            self::assertStringNotContainsString('remote.example', $label);
        }
    }

    public function testAPreloadReadsATaskMovedOffItsBoardByItsTombstone(): void
    {
        [$tasks] = $this->scenario();
        $item    = $this->em->getRepository(TaskSyncItem::class)->findOneBy(['task' => $tasks['unmatched']]);
        self::assertNotNull($item);
        $item->detach();
        $this->em->flush();

        self::assertArrayHasKey($tasks['unmatched']->getId(), $this->views()->externalCreatorsOf([$tasks['unmatched']]));
    }

    public function testTheBoardCardsAndTheListRowsShowTheExternalCreator(): void
    {
        [$tasks, $people] = $this->scenario();
        $board            = $tasks['local']->getBoard();
        $this->login($this->owner);

        $this->client->request('GET', '/tools/task-board/board/' . $board->getId());
        self::assertResponseIsSuccessful();
        $crawler = $this->client->getCrawler();
        $card    = $crawler->filter('li.nowo-task-card[data-task-id="' . $tasks['mapped_no_access']->getId() . '"] .nowo-task-card__creator');
        self::assertCount(1, $card);
        self::assertStringContainsString('User 1', $card->text());
        self::assertStringContainsString('ClickUp', $card->text());
        self::assertStringContainsString('no access to this board', $card->text());
        self::assertCount(3, $crawler->filter('.nowo-task-card__creator'));
        self::assertCount(0, $crawler->filter('li.nowo-task-card[data-task-id="' . $tasks['member']->getId() . '"] .nowo-task-card__creator'));
        self::assertStringNotContainsString('remote.example', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '/list');
        self::assertResponseIsSuccessful();
        $crawler = $this->client->getCrawler();
        $select  = $crawler->filter('select[name="createdBy"]');
        self::assertCount(1, $select);
        self::assertSame('createdBy', $select->attr('data-nowo-task-board-list-filter-target'));
        self::assertCount(1, $select->filter('option[value="person:' . $people['unmatched']->getId() . '"]'));
        self::assertCount(1, $crawler->filter('input[name="creatorColumn"][data-nowo-task-filter-ignore]'));
        $row = $crawler->filter('tr[data-task-id="' . $tasks['unmatched']->getId() . '"]');
        self::assertSame(['user:' . $this->owner->getId(), 'person:' . $people['unmatched']->getId()], json_decode((string) $row->attr('data-created-by'), true, 2, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('User 2', $row->filter('.nowo-task-list__creator-col')->text());
        $memberRow = $crawler->filter('tr[data-task-id="' . $tasks['member']->getId() . '"]');
        self::assertSame(['user:' . $this->owner->getId()], json_decode((string) $memberRow->attr('data-created-by'), true, 2, JSON_THROW_ON_ERROR));
        self::assertStringContainsString((string) $this->owner, $memberRow->filter('.nowo-task-list__creator-col')->text());
        self::assertGreaterThan(0, $crawler->filter('th.nowo-task-list__creator-col')->count());
        self::assertCount($crawler->filter('th.nowo-task-list__creator-col')->count(), $crawler->filter('tfoot td.nowo-task-list__creator-col'), 'the totals row has the cell too, hidden with the column');
    }

    public function testBothOptionsAreOffByDefault(): void
    {
        self::$creatorConfig = [];
        self::ensureKernelShutdown();
        $this->setUp();
        [$tasks] = $this->scenario();
        $board   = $tasks['local']->getBoard();
        $this->login($this->owner);

        $this->client->request('GET', '/tools/task-board/board/' . $board->getId());
        self::assertCount(0, $this->client->getCrawler()->filter('.nowo-task-card__creator'));
        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '/list');
        $found = $this->client->getCrawler()->filter('select[name="createdBy"], .nowo-task-list__creator-col, tr[data-created-by]');
        self::assertCount(0, $found, $found->count() > 0 ? $found->first()->outerHtml() : '');
    }

    public function testTheQueryPortFiltersByARemotePersonExactly(): void
    {
        [$tasks, $people] = $this->scenario();
        $board            = $tasks['local']->getBoard();
        $query            = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);
        $criteria = TaskCriteria::forBoards([$board->getId()]);

        $page = $query->findTasks($criteria->createdBy('person:' . $people['unmatched']->getId()));
        self::assertSame([$tasks['unmatched']->getId()], array_map(static fn (TaskView $view): string => $view->id, $page->items));
        self::assertSame(1, $page->total);
        self::assertSame(1, $query->countTasks($criteria->createdBy('person:' . $people['member']->getId())));
        // A look-alike id, an unknown one and an empty one match nothing.
        foreach (['person:' . strtoupper($people['unmatched']->getId()), 'person:nope', 'person:'] as $token) {
            self::assertSame([], $query->findTasks($criteria->createdBy($token))->items, $token);
            self::assertSame(0, $query->countTasks($criteria->createdBy($token)), $token);
        }
        // A user id still filters by the host creator.
        self::assertSame(6, $query->countTasks($criteria->createdBy((string) $this->owner->getId())));
    }

    /** ZHU-I3: a task with two sync rows of the same person is one row of the page, and the next page is empty. */
    public function testATaskWithTwoSyncRowsOfThePersonIsListedOnce(): void
    {
        [$tasks, $people] = $this->scenario();
        $board            = $tasks['local']->getBoard();
        $connection       = $this->em->getRepository(TaskSyncItem::class)->findOneBy(['task' => $tasks['unmatched']])?->getConnection();
        self::assertNotNull($connection);
        $this->item($connection, $tasks['unmatched'], 'r-unmatched-again')->setCreatorPerson($people['unmatched']);
        $this->em->flush();
        $query = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);
        $criteria = TaskCriteria::forBoards([$board->getId()])->createdBy('person:' . $people['unmatched']->getId());

        self::assertSame([$tasks['unmatched']->getId()], array_map(static fn (TaskView $view): string => $view->id, $query->findTasks($criteria->page(0, 1))->items));
        self::assertSame([], $query->findTasks($criteria->page(1, 1))->items);
        self::assertSame(1, $query->countTasks($criteria));
    }

    private function views(): SyncPeopleViewProvider
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return new SyncPeopleViewProvider($this->em, $this->accessChecker(), $translator, AppUser::class);
    }

    /**
     * Imported tasks whose creator is mapped to someone without board access, unmatched, mapped to a viewer (a member),
     * forgotten, and an imported task without creator; plus a local task.
     *
     * @return array{0: array<string, Task>, 1: array<string, TaskSyncPerson>}
     */
    private function scenario(): array
    {
        $board   = $this->board();
        $mallory = $this->user('mallory@example.test');
        $service = $this->directories();
        $dir     = $service->directoryForDraft($board, 'clickup', '9000001');
        $session = $service->session($dir, $board);
        $people  = [
            'mapped_no_access' => $session->person(new RemotePerson('9001', 'User 1', 'one@remote.example'), TaskSyncPerson::KIND_CREATOR),
            'unmatched'        => $session->person(new RemotePerson('9002', 'User 2', 'two@remote.example'), TaskSyncPerson::KIND_CREATOR),
            'member'           => $session->person(new RemotePerson('9003', 'User 3'), TaskSyncPerson::KIND_CREATOR),
            'forgotten'        => $session->person(new RemotePerson('9004', 'User 4'), TaskSyncPerson::KIND_CREATOR),
        ];
        $people['mapped_no_access']->map(TaskSyncPersonMapping::Manual, $mallory, null, new DateTimeImmutable());
        $people['member']->map(TaskSyncPersonMapping::Manual, $this->owner, null, new DateTimeImmutable());
        $this->em->flush();
        $connection = $this->connection($board, $dir);
        $tasks      = [];
        $position   = 0;
        foreach (['mapped_no_access', 'unmatched', 'member', 'forgotten'] as $key) {
            $tasks[$key] = $this->task($board, 'Imported ' . $key, position: $position++);
            $this->item($connection, $tasks[$key], 'r-' . $key)->setCreatorPerson($people[$key]);
        }
        $tasks['no_creator'] = $this->task($board, 'Imported without creator', position: $position++);
        $this->item($connection, $tasks['no_creator'], 'r-none');
        $tasks['local'] = $this->task($board, 'Local', position: $position);
        $this->em->flush();
        $service->forget($people['forgotten'], null);
        $this->em->flush();

        return [$tasks, $people];
    }
}
