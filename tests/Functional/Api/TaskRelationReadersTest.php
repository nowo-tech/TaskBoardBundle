<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Service\TaskDependencyManager;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

use function array_column;
use function array_merge;
use function array_sum;
use function array_unique;
use function count;
use function in_array;
use function sort;
use function sprintf;

/**
 * Since 3.34.1: a task's page, panel, dialogs and activity name another task only to a person who may read it, as the
 * Task API does, at the same number of queries whatever the number of relations.
 */
final class TaskRelationReadersTest extends ApiTestCase
{
    private const WEB = '/tools/task-board';

    private const OTHER = 'another task';

    /** @var list<string> ids of the boards and tasks the host application hides */
    private array $hidden = [];

    /** @var array<string, int> how often the host application was asked about a task */
    private array $asked = [];

    private TaskBoard $board;

    private TaskBoard $away;

    private Task $task;

    private AppUser $colleague;

    protected function setUp(): void
    {
        self::$hostConfig = self::$hostConfig !== [] ? self::$hostConfig : ['move' => ['enabled' => true]];
        parent::setUp();
        $this->hidden    = [];
        $this->asked     = [];
        $this->board     = $this->board('Home', tenantKey: 'tenant-a');
        $this->away      = $this->board('Away', tenantKey: 'tenant-a');
        $this->task      = $this->task($this->board, 'Main');
        $this->colleague = $this->user('colleague@example.com');
        $this->login($this->owner);
        ApiTestHost::$tenants = ['tenant-a'];
        $this->issueToken();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event): void {
            in_array($event->getBoardId(), $this->hidden, true) ? $event->deny() : $event->grant();
        });
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, function (TaskAccessCheckEvent $event): void {
            $this->asked[$event->getTaskId()] = ($this->asked[$event->getTaskId()] ?? 0) + 1;
            if (in_array($event->getTaskId(), $this->hidden, true)) {
                $event->deny();
            }
        });
    }

    /** By task and by board, in both directions; the page, the panel and the Task API answer alike. */
    public function testOnlyReadableTasksAreListedOnThePageThePanelAndTheApi(): void
    {
        $seen = [
            $this->relate($this->task, $this->task($this->board, 'Seen target'), TaskDependencyType::Blocks),
            $this->relate($this->task($this->board, 'Seen source'), $this->task, TaskDependencyType::Related),
        ];
        $hiddenTarget = $this->task($this->board, 'Veiled target');
        $hiddenSource = $this->task($this->board, 'Veiled source');
        $awayTarget   = $this->foreign($this->away, 'Veiled away target');
        $awaySource   = $this->foreign($this->away, 'Veiled away source');
        $unseen       = [
            $this->relate($this->task, $hiddenTarget, TaskDependencyType::BlockedBy),
            $this->relate($hiddenSource, $this->task, TaskDependencyType::Duplicates),
            $this->relate($this->task, $awayTarget, TaskDependencyType::Related),
            $this->relate($awaySource, $this->task, TaskDependencyType::Blocks),
        ];

        $all = [...$seen, ...$unseen];
        self::assertSame($this->sorted($all), $this->sorted($this->rows('')), 'nothing hidden: every dependency');
        self::assertCount(6, $this->apiRelations());

        $this->hidden = [$hiddenTarget->getId(), $hiddenSource->getId(), $this->away->getId()];
        foreach (['', '/panel'] as $page) {
            self::assertSame($this->sorted($seen), $this->sorted($this->rows($page)));
            $this->assertNothingOf('Veiled', $hiddenTarget, $hiddenSource, $awayTarget, $awaySource);
            self::assertSame('2', $this->client->getCrawler()->filter('.nowo-task-detail__dependencies .nowo-task-section__count')->text());
        }
        self::assertCount(2, $this->apiRelations());
        $this->assertNothingOf('Veiled', $hiddenTarget, $hiddenSource, $awayTarget, $awaySource);

        // Every other end hidden: the section of a task without dependencies.
        foreach ($this->em->getRepository(Task::class)->findBy(['board' => $this->board->getId()]) as $other) {
            if ($other->getId() !== $this->task->getId()) {
                $this->hidden[] = $other->getId();
            }
        }
        self::assertSame([], $this->rows(''));
        self::assertSelectorNotExists('.nowo-task-detail__dependencies .nowo-task-section__count');
        self::assertSelectorTextContains('.nowo-task-detail__dependencies', 'No dependencies');
        self::assertSame([], $this->apiRelations());
    }

    public function testTheDialogOffersReadableTasksAndRefusesTheOthersAsUnknown(): void
    {
        self::ensureKernelShutdown();
        self::$hostConfig = ['board' => ['views' => ['pickers' => 'choices']]];
        $this->setUp();
        $seen         = $this->task($this->board, 'Seen');
        $veiled       = $this->task($this->board, 'Veiled');
        $this->hidden = [$veiled->getId()];

        $crawler = $this->client->request('GET', self::WEB . '/task/' . $this->task->getId() . '/dependency');
        self::assertSame(['Seen'], $crawler->filter('select[name="task_dependency[taskId]"] option[value!=""]')->each(static fn (Crawler $option): string => $option->text()));

        $token   = $this->token('task_dependency[_token]');
        $answers = [];
        foreach ([$veiled->getId(), '0190a000-0000-7000-8000-000000000000'] as $id) {
            $this->client->request('POST', self::WEB . '/task/' . $this->task->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', 'taskId' => $id, '_token' => $token]]);
            $answers[] = [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->headers->get('Location'), $this->flashes()];
        }
        self::assertSame($answers[1], $answers[0], 'the answer of an unknown task');
        self::assertCount(0, $this->em->getRepository(TaskDependency::class)->findAll());

        $this->client->request('POST', self::WEB . '/task/' . $this->task->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', 'taskId' => $seen->getId(), '_token' => $token]]);
        self::assertCount(1, $this->em->getRepository(TaskDependency::class)->findAll());
    }

    public function testADependencyIsRemovedOnlyByAReaderOfItsOtherTask(): void
    {
        $veiled       = $this->task($this->board, 'Veiled');
        $out          = $this->relate($this->task, $veiled, TaskDependencyType::Blocks);
        $in           = $this->relate($this->foreign($this->away, 'Away'), $this->task, TaskDependencyType::Blocks);
        $this->hidden = [$veiled->getId(), $this->away->getId()];

        $answers = [];
        foreach ([$out, $in, '0190a000-0000-7000-8000-000000000000'] as $id) {
            $answers[] = $this->remove($id);
        }
        self::assertSame($answers[2], $answers[0], 'the answer of an unknown dependency');
        self::assertSame($answers[2], $answers[1]);
        self::assertCount(2, $this->em->getRepository(TaskDependency::class)->findAll());

        $this->hidden = [];
        self::assertNotSame($answers[2], $this->remove($out));
        self::assertCount(1, $this->em->getRepository(TaskDependency::class)->findAll());
    }

    public function testTheActivityNamesAnotherTaskOnlyToItsReaders(): void
    {
        $seen    = $this->task($this->board, 'Seen');
        $veiled  = $this->task($this->board, 'Veiled');
        $manager = self::getContainer()->get(TaskDependencyManager::class);
        self::assertInstanceOf(TaskDependencyManager::class, $manager);
        $main  = $this->em->find(Task::class, $this->task->getId());
        $owner = $this->em->find(AppUser::class, $this->owner->getId());
        self::assertInstanceOf(Task::class, $main);
        self::assertInstanceOf(AppUser::class, $owner);
        $manager->add($main, $seen, TaskDependencyType::Blocks, $owner);
        $dependency = $manager->add($main, $veiled, TaskDependencyType::BlockedBy, $owner);
        $manager->remove($main, $dependency->getId(), $owner);
        $seen->setTitle('Seen, renamed');
        $this->em->flush();

        self::assertSame($this->sorted(['blocks Seen, renamed', 'blocked by Veiled', 'blocked by Veiled']), $this->activity());
        $this->hidden = [$veiled->getId()];
        self::assertSame($this->sorted(['blocks Seen, renamed', 'blocked by ' . self::OTHER, 'blocked by ' . self::OTHER]), $this->activity());
        $this->assertNothingOf('Veiled', $veiled);

        // Deleted since: the same neutral text.
        $this->hidden = [];
        $this->em->clear();
        $this->em->createQuery('DELETE FROM ' . Task::class . ' t WHERE t.id = :id')->execute(['id' => $veiled->getId()]);
        self::assertSame($this->sorted(['blocks Seen, renamed', 'blocked by ' . self::OTHER, 'blocked by ' . self::OTHER]), $this->activity());
    }

    /** Rows written before 3.34.1 hold a title and no id. */
    public function testOlderRowsNameOnlyTheOneTaskTheyMeanForCertain(): void
    {
        $seen   = $this->task($this->board, 'Seen');
        $twin   = $this->task($this->board, 'Twin');
        $second = $this->task($this->board, 'Twin');
        $veiled = $this->task($this->board, 'Veiled');
        foreach ([$seen, $twin, $second, $veiled] as $other) {
            $this->relate($this->task, $other, TaskDependencyType::Related);
        }
        $this->older(TaskChangeType::DependencyAdded, null, 'Seen', 'related');
        $this->older(TaskChangeType::DependencyAdded, null, 'Seen', 'blocks');
        $this->older(TaskChangeType::DependencyAdded, null, 'Twin', 'related');
        $this->older(TaskChangeType::DependencyAdded, null, 'Veiled', 'related');
        $this->older(TaskChangeType::DependencyRemoved, 'Gone', null, 'related');
        $this->older(TaskChangeType::DependencyAdded, null, 'Seen', 'related', '-1 day');

        $this->hidden = [$veiled->getId()];
        self::assertSame($this->sorted(['related to Seen', 'blocks ' . self::OTHER, 'related to ' . self::OTHER, 'related to ' . self::OTHER, 'related to ' . self::OTHER, 'related to ' . self::OTHER]), $this->activity());
        $this->assertNothingOf('Veiled', $veiled);
        self::assertStringNotContainsString('Gone', (string) $this->client->getResponse()->getContent());
    }

    public function testTheParentAndTheSourceOfACopyFollowTheSameRule(): void
    {
        $seen   = $this->task($this->board, 'Seen');
        $veiled = $this->task($this->board, 'Veiled');
        $this->older(TaskChangeType::Parent, 'Veiled', 'Seen', 'task:' . $seen->getId() . ' from:' . $veiled->getId());
        $this->older(TaskChangeType::Parent, 'Seen', null, 'from:' . $seen->getId());
        $this->older(TaskChangeType::Parent, 'Veiled', 'Seen', 'task:' . $seen->getId());
        $this->older(TaskChangeType::Duplicated, 'Veiled', null, 'task:' . $veiled->getId() . ' template');

        $this->hidden = [$veiled->getId()];
        self::assertSame($this->sorted([self::OTHER . ' Seen', 'Seen', self::OTHER . ' Seen', self::OTHER]), $this->activity());
        $this->hidden = [];
        self::assertSame($this->sorted(['Veiled Seen', 'Seen', self::OTHER . ' Seen', 'Veiled']), $this->activity());
    }

    public function testTheMovePreviewSaysThatADependencyGoesWithoutNamingItsTask(): void
    {
        $veiled = $this->task($this->board, 'Veiled');
        $this->relate($this->task, $this->task($this->board, 'Seen'), TaskDependencyType::Blocks);
        $this->relate($veiled, $this->task, TaskDependencyType::Blocks);

        $url = self::WEB . '/task/' . $this->task->getId() . '/move-board?copy[target]=' . $this->away->getId();
        $this->client->request('GET', $url);
        self::assertCount(2, $this->client->getCrawler()->filter('[data-testid="nowo-task-move-dependency-removed"]'));
        self::assertSelectorNotExists('[data-testid="nowo-task-move-dependency-unnamed"]');

        $this->hidden = [$veiled->getId()];
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('[data-testid="nowo-task-move-dependency-removed"]', 'Seen');
        self::assertSelectorCount(1, '[data-testid="nowo-task-move-dependency-removed"]');
        self::assertSelectorTextSame('[data-testid="nowo-task-move-dependency-unnamed"]', 'A dependency with a task you cannot see is removed.');
        $this->assertNothingOf('Veiled', $veiled);

        $this->client->request('GET', self::WEB . '/task/' . $this->task->getId() . '/duplicate?copy[target]=' . $this->away->getId());
        self::assertSelectorTextContains('[data-testid="nowo-task-duplicate-not-copied"]', '1 dependenc');
    }

    /** The other tasks are loaded together and each one is asked once: the same queries for 2 relations as for 12. */
    public function testThePageCostsTheSameQueriesWhateverTheNumberOfRelations(): void
    {
        $counts = [];
        foreach ([1, 6] as $size) {
            for ($i = count($counts); $i < $size; ++$i) {
                $creator = $this->user(sprintf('p%d-%d@example.com', $size, $i));
                $board   = $this->board(sprintf('Board %d-%d', $size, $i), creator: $creator);
                $out     = $this->task($board, sprintf('Out %d-%d', $size, $i));
                $gone    = $this->task($board, sprintf('Gone %d-%d', $size, $i));
                $this->relate($this->task, $out, TaskDependencyType::Blocks);
                $this->relate($this->task($board, sprintf('In %d-%d', $size, $i)), $this->task, TaskDependencyType::Blocks);
                $this->older(TaskChangeType::DependencyRemoved, 'Gone', null, 'blocks task:' . $gone->getId());
            }
            $this->rows('');
            $this->asked = [];
            $holder      = self::getContainer()->get('doctrine.debug_data_holder');
            self::assertInstanceOf(DebugDataHolder::class, $holder);
            $holder->reset();
            $this->rows('');
            $counts[$size] = array_sum(array_map(count(...), $holder->getData()));
            foreach ($this->asked as $id => $times) {
                if ($id !== $this->task->getId()) {
                    self::assertSame(1, $times, 'each other task is asked once');
                }
            }
        }
        self::assertSame($counts[1], $counts[6]);
    }

    /** The Task API gives the id of a parent only when the token may open it; a client that echoes the task back changes nothing. */
    public function testTheApiGivesTheParentOnlyToItsReaders(): void
    {
        $veiled = $this->task($this->board, 'Veiled');
        $seen   = $this->task($this->board, 'Seen');
        $path   = '/api/tasks/v2/task/' . $this->task($this->board, 'Child', parent: $veiled)->getId();
        $other  = '/api/tasks/v2/task/' . $this->task($this->board, 'Other child', parent: $seen)->getId();
        $this->get($path);
        self::assertSame($veiled->getId(), $this->json()['parent']);

        $this->hidden = [$veiled->getId()];
        $this->get($path);
        self::assertNull($this->json()['parent']);
        $this->assertNothingOf('Veiled', $veiled);
        $this->get($other);
        self::assertSame($seen->getId(), $this->json()['parent']);
        $this->get('/api/tasks/v2/list/' . $this->board->getId() . '/task?subtasks=true');
        $parents = array_column($this->listOf('tasks'), 'parent', 'name');
        self::assertNull($parents['Child']);
        self::assertSame($seen->getId(), $parents['Other child']);

        $this->send('PUT', $path, ['parent' => null, 'name' => 'Child, renamed']);
        self::assertResponseIsSuccessful();
        self::assertNull($this->json()['parent']);
        $answers = [];
        foreach ([$veiled->getId(), '0190a000-0000-7000-8000-000000000000'] as $id) {
            $this->send('PUT', $path, ['parent' => $id]);
            $answers[] = [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->getContent()];
        }
        self::assertSame($answers[1], $answers[0], 'the answer of an unknown parent');
        self::assertSame(404, $answers[0][0]);

        $this->hidden = [];
        $this->get($path);
        self::assertSame([$veiled->getId(), 'Child, renamed'], [$this->json()['parent'], $this->json()['name']], 'it stays under its parent');
        $this->send('PUT', $path, ['parent' => null]);
        self::assertNull($this->json()['parent']);
    }

    /** The Task API refuses every dependency it does not allow with one answer. */
    public function testTheApiRefusesACycleAsAnyOtherDependency(): void
    {
        $veiled = $this->task($this->board, 'Veiled');
        $last   = $this->task($this->board, 'Last');
        $this->relate($this->task, $veiled, TaskDependencyType::Blocks);
        $this->relate($veiled, $last, TaskDependencyType::Blocks);
        $this->hidden = [$veiled->getId()];

        $answers = [];
        foreach ([$last, $this->task] as $other) {
            $this->send('POST', '/api/tasks/v2/task/' . $this->task->getId() . '/dependency', ['depends_on' => $other->getId()]);
            $this->assertRefused(400, 'LINK_001');
            $answers[] = $this->client->getResponse()->getContent();
        }
        self::assertSame($answers[1], $answers[0]);
        $this->assertNothingOf('Veiled', $veiled);
    }

    /** A task somebody else created: its creator reads it whatever its board. */
    private function foreign(TaskBoard $board, string $title): Task
    {
        $task = new Task(board: $this->em->find(TaskBoard::class, $board->getId()) ?? $board, title: $title, creator: $this->em->find(AppUser::class, $this->colleague->getId()) ?? $this->colleague);
        $this->em->persist($task);
        $this->em->flush();

        return $task;
    }

    private function relate(Task $source, Task $target, TaskDependencyType $type): string
    {
        $source     = $this->em->find(Task::class, $source->getId()) ?? $source;
        $target     = $this->em->find(Task::class, $target->getId()) ?? $target;
        $dependency = new TaskDependency($source, $target, $type);
        $source->addOutgoingDependency($dependency);
        $this->em->persist($dependency);
        $this->em->flush();

        return $dependency->getId();
    }

    private function older(TaskChangeType $type, ?string $old, ?string $new, string $context, string $when = 'now'): void
    {
        $task  = $this->em->find(Task::class, $this->task->getId());
        $owner = $this->em->find(AppUser::class, $this->owner->getId());
        self::assertInstanceOf(Task::class, $task);
        self::assertInstanceOf(AppUser::class, $owner);
        $row = new TaskChangeHistory($task, $owner, $type, $old, $new, $context);
        $this->em->persist($row);
        $this->em->flush();
        // One second apart is still the write of the dependency; the order of the stream is the order of the rows.
        $this->em->createQuery('UPDATE ' . TaskChangeHistory::class . ' h SET h.createdAt = :at WHERE h.id = :id')->execute(['at' => new DateTimeImmutable($when), 'id' => $row->getId()]);
        $this->em->clear();
    }

    /** @return list<string> ids of the dependencies the section lists */
    private function rows(string $page): array
    {
        $crawler = $this->client->request('GET', self::WEB . '/task/' . $this->task->getId() . $page);
        self::assertResponseIsSuccessful();

        return array_values(array_unique($crawler->filter('.nowo-task-dependencies [data-dependency-id]')->each(static fn (Crawler $row): string => (string) $row->attr('data-dependency-id'))));
    }

    /** @return list<string> the values of the rows of the activity that name another task, sorted */
    private function activity(): array
    {
        $crawler = $this->client->request('GET', self::WEB . '/task/' . $this->task->getId());
        self::assertResponseIsSuccessful();

        return $this->sorted($crawler->filter('.nowo-task-activity__values')->each(static fn (Crawler $row): string => $row->text(null, true)));
    }

    /** @return list<string> ids of the tasks at the other end, as the Task API gives them */
    private function apiRelations(): array
    {
        $this->get('/api/tasks/v2/task/' . $this->task->getId());
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['dependencies']);
        self::assertIsArray($json['linked_tasks']);

        return array_merge(array_column($json['dependencies'], 'depends_on'), array_column($json['linked_tasks'], 'link_id'));
    }

    /** Nowhere in the answer, whole pages included. */
    private function assertNothingOf(string $title, Task ...$tasks): void
    {
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString($title, $body);
        foreach ($tasks as $task) {
            self::assertStringNotContainsString($task->getId(), $body);
        }
    }

    /** @return array{int, string|null, array<string, mixed>} */
    private function remove(string $dependencyId): array
    {
        $this->rows('');
        $token = $this->token('_token', '#nowo-task-dependency-remove-form');
        $this->client->request('POST', self::WEB . '/task/' . $this->task->getId() . '/dependency/' . $dependencyId . '/remove', ['_token' => $token]);

        return [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->headers->get('Location'), $this->flashes()];
    }

    /** @return array<string, mixed> */
    private function flashes(): array
    {
        $session = $this->client->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $flashes = $session->getFlashBag()->all();
        $session->save();

        return $flashes;
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
