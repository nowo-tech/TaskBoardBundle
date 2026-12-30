<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Views;

use Nowo\TaskBoardBundle\Controller\TaskBoardManageController;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch\ListedTasksBatch;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function array_map;
use function array_sum;
use function count;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the Gantt and the remote pickers follow the rule of 3.34.1 for related tasks: another
 * task is named only to a person who may read it (the task page and panel: TaskPageReadersTest).
 */
final class ViewsReadersTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    /** @return iterable<string, array{string}> */
    public static function queries(): iterable
    {
        yield 'auto' => ['auto'];
        yield 'legacy' => ['legacy'];
    }

    #[DataProvider('queries')]
    public function testTheGanttDrawsDependenciesOnlyBetweenItsOwnTasks(string $query): void
    {
        $this->boot(['board' => ['views' => ['query' => $query]]]);
        $board    = $this->board();
        $away     = $this->board('Away', creator: $this->user('colleague@example.com'));
        $main     = $this->task($board, 'Main');
        $shown    = $this->task($board, 'Shown', position: 1);
        $archived = $this->task($board, 'Veiled archived', position: 2);
        $archived->archive();
        $foreign = $this->task($away, 'Veiled away');
        foreach ([[$main, $shown, TaskDependencyType::Blocks], [$main, $archived, TaskDependencyType::Blocks], [$main, $foreign, TaskDependencyType::Blocks], [$shown, $foreign, TaskDependencyType::BlockedBy], [$foreign, $main, TaskDependencyType::Blocks]] as [$source, $target, $type]) {
            $this->em->persist(new TaskDependency($source, $target, $type));
        }
        $this->em->flush();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/gantt');
        self::assertResponseIsSuccessful();
        $links = json_decode((string) $crawler->filter('[data-nowo-task-board-gantt-links-value]')->attr('data-nowo-task-board-gantt-links-value'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([['from' => $main->getId(), 'to' => $shown->getId()]], $links);
        $body = (string) $this->client->getResponse()->getContent();
        foreach (['Veiled', $archived->getId(), $foreign->getId()] as $hidden) {
            self::assertStringNotContainsString($hidden, $body);
        }
    }

    /** A member of some tasks of a board they may not open: only those tasks, at the same queries whatever the board holds. */
    public function testTheDependencyPickerOfATaskMemberOffersOnlyTheirTasks(): void
    {
        $this->boot([]);
        $member = $this->user('member@example.com');
        $board  = $this->board();
        $main   = $this->joined($board, 'Main', $member, 0);
        $this->joined($board, 'Mine', $member, 1);
        $veiled = $this->task($board, 'Veiled', position: 2);
        $this->login($member);

        self::assertSame(['Mine'], $this->labels($board, $main, ''));
        self::assertSame([], $this->labels($board, $main, 'veiled'));
        $small = $this->selects($board, $main);
        for ($i = 0; $i < 20; ++$i) {
            $this->task($board, 'Veiled ' . $i, position: 3 + $i);
        }
        self::assertSame(['Mine'], $this->labels($board, $main, ''));
        self::assertSame($small, $this->selects($board, $main));

        // Posted anyway, by id or by title: refused as an unknown one.
        foreach ([['taskId' => $veiled->getId()], ['taskId' => '0190a000-0000-7000-8000-000000000000'], ['search' => 'Veiled'], ['search' => 'Nobody']] as $pick) {
            $this->client->request('POST', self::BASE . '/task/' . $main->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', '_token' => PredictableCsrfTokenManager::value('task_dependency')] + $pick], server: ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertCount(0, $this->em->getRepository(TaskDependency::class)->findAll());

        // The parents are those of a board the person may edit: this one answers as a board that is not there.
        $status = [];
        foreach ([$board->getId(), '0190a000-0000-7000-8000-000000000000'] as $id) {
            $this->client->request('GET', '/api/taskboard/v1/board/' . $id . '/task-choices?purpose=parent');
            $status[] = $this->client->getResponse()->getStatusCode();
        }
        self::assertContains($status[0], [403, 404]);
        self::assertSame(404, $status[1]);
    }

    /** `security.access_batch`: one call for a search, no event for the tasks it lists. */
    public function testTheHostHookDecidesThePickers(): void
    {
        $this->boot(['security' => ['access_batch' => ListedTasksBatch::class], '__register' => [ListedTasksBatch::class]]);
        $board = $this->board();
        $main  = $this->task($board, 'Main');
        $mine  = $this->task($board, 'Mine', position: 1);
        for ($i = 0; $i < 10; ++$i) {
            $this->task($board, 'Veiled ' . $i, position: 2 + $i);
        }
        ListedTasksBatch::$allowed = [$main->getId(), $mine->getId()];
        $dispatcher                = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $asked = [];
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use (&$asked): void {
            $asked[$event->getTaskId()] = true;
        });
        $this->login($this->owner);

        ListedTasksBatch::$calls = 0;
        self::assertSame(['Mine'], $this->labels($board, $main, ''));
        self::assertSame(1, ListedTasksBatch::$calls);
        self::assertSame(['Main', 'Mine'], $this->labels($board, null, ''));
        self::assertSame(2, ListedTasksBatch::$calls);
        self::assertSame([$main->getId() => true], $asked, 'only the task whose dialog it is');
    }

    /** A hook that fails answers with an error, never with the tasks. */
    public function testAHookThatFailsShowsNoTask(): void
    {
        $this->boot(['security' => ['access_batch' => ListedTasksBatch::class], '__register' => [ListedTasksBatch::class]]);
        $board = $this->board();
        $main  = $this->task($board, 'Main');
        $this->task($board, 'Other', position: 1);
        $this->login($this->owner);
        ListedTasksBatch::$fails = true;
        try {
            foreach (['/api/taskboard/v1/board/' . $board->getId() . '/task-choices?purpose=parent', self::BASE . '/task/' . $main->getId()] as $url) {
                $this->client->request('GET', $url);
                self::assertResponseStatusCodeSame(500);
            }
        } finally {
            ListedTasksBatch::$fails = false;
        }
    }

    /** Audit ZRZ-L2: the tasks a person may not pick neither take the place of theirs nor end the list. */
    public function testTheHiddenMatchesTakeNoPlaceInThePickers(): void
    {
        $this->boot([]);
        $member = $this->user('member@example.com');
        $board  = $this->board();
        $main   = $this->joined($board, 'Main', $member, 0);
        $mine   = $this->joined($board, 'Twin', $member, 9000);
        $this->login($member);
        self::assertSame(['Twin'], $this->labels($board, $main, 'twin'));

        $this->many($board, 'Twin', 45);
        self::assertSame(['Twin'], $this->labels($board, $main, 'twin'));
        self::assertSame(['Twin'], $this->labels($board, $main, ''));
        $this->client->request('POST', self::BASE . '/task/' . $main->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', 'search' => 'twin', '_token' => PredictableCsrfTokenManager::value('task_dependency')]]);
        self::assertResponseRedirects();
        self::assertSame($mine->getId(), $this->em->getRepository(TaskDependency::class)->findAll()[0]->getTargetTask()->getId());

        // What remains: the search ends after a fixed number of matches.
        $reach = 2 * TaskBoardManageController::CHOICES_LIMIT + (TaskBoardManageController::CHOICES_READS - 1) * TaskBoardManageController::CHOICES_BATCH;
        $this->many($board, 'Twin', $reach - 46);
        self::assertSame(['Twin'], $this->labels($board, $main, 'twin'));
        $this->many($board, 'Twin', 1);
        self::assertSame([], $this->labels($board, $main, 'twin'));
    }

    /** Two tasks the person may pick share the typed title: it names neither, whatever follows them. */
    public function testATitleOfTwoReadableTasksNamesNoneBeforeManyOthers(): void
    {
        $this->boot([]);
        $member = $this->user('member@example.com');
        $board  = $this->board();
        $main   = $this->joined($board, 'Main', $member, 0);
        $this->joined($board, 'Twin', $member, 0);
        $this->joined($board, 'Twin', $member, 0);
        $this->many($board, 'Twin', 45);
        $this->login($member);

        self::assertSame(['Twin', 'Twin'], $this->labels($board, $main, 'twin'));
        $this->client->request('POST', self::BASE . '/task/' . $main->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', 'search' => 'twin', '_token' => PredictableCsrfTokenManager::value('task_dependency')]]);
        self::assertSame([], $this->em->getRepository(TaskDependency::class)->findAll());
    }

    /** Tasks of the owner, at position 1. */
    private function many(TaskBoard $board, string $title, int $count): void
    {
        $board = $this->em->find(TaskBoard::class, $board->getId()) ?? $board;
        $owner = $board->getCreator();
        for ($i = 0; $i < $count; ++$i) {
            $this->em->persist(new Task(board: $board, title: $title, creator: $owner, column: $board->getColumns()->get(0), position: 1));
        }
        $this->em->flush();
        $this->em->clear();
    }

    private function joined(TaskBoard $board, string $title, AppUser $member, int $position): Task
    {
        $task = $this->task($board, $title, position: $position);
        $task->addMember(new TaskMember(task: $task, user: $member, memberRole: TaskMemberRole::Assignee));
        $this->em->flush();

        return $task;
    }

    /** @return list<string> */
    private function labels(TaskBoard $board, ?Task $for, string $term): array
    {
        $this->client->request('GET', '/api/taskboard/v1/board/' . $board->getId() . '/task-choices', ['q' => $term] + ($for instanceof Task ? ['purpose' => 'dependency', 'task' => $for->getId()] : ['purpose' => 'parent']));
        self::assertResponseIsSuccessful();
        /** @var array{options: list<array{label: string}>} $json */
        $json = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return array_column($json['options'], 'label');
    }

    private function selects(TaskBoard $board, Task $for): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();
        $this->labels($board, $for, '');

        return array_sum(array_map(count(...), $holder->getData()));
    }

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = $config;
        $this->setUp();
    }
}
