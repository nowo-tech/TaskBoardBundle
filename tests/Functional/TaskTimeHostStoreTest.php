<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTimeLoggedEvent;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Service\TaskCommandsInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeHostLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeHostRow;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeBillable;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeHostStore;
use Nowo\TaskBoardBundle\ValueObject\UserRef;

use function array_map;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): with `time_entries.host_store` the task page's *Log time* writes into the host's
 * store (no `task_board_task_time_entries` row), a refusal shows `task_board.time.error.<code>`, the Time section lists
 * the host's rows beside the bundle's, the history and `TASK_TIME_LOGGED` (with the host id) follow, and the task's own
 * total is not moved by the bundle (the host's store counts it).
 */
final class TaskTimeHostStoreTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board/';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    /** @var list<TaskTimeLoggedEvent> */
    private array $events = [];

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['time_entries' => ['host_store' => 'app.time_host_store']];
        parent::setUp();
        ScriptedTimeHostStore::reset();
        ScriptedTimeBillable::reset();
        $this->events = [];
        $dispatcher   = self::getContainer()->get('event_dispatcher');
        self::assertIsObject($dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_TIME_LOGGED, function (TaskTimeLoggedEvent $event): void {
            $this->events[] = $event;
        });
    }

    protected function tearDown(): void
    {
        ScriptedTimeHostStore::reset();
        ScriptedTimeBillable::reset();
        parent::tearDown();
    }

    public function testLogTimeWritesIntoTheHostStoreAndNoBundleRow(): void
    {
        $board  = $this->board(tenantKey: 'tenant-a');
        $task   = $this->task($board, 'Work');
        $taskId = $task->getId();
        $this->login($this->owner);

        $this->post($taskId, 90, '  Pairing  ', true);
        self::assertResponseRedirects();

        self::assertCount(1, ScriptedTimeHostStore::$logged);
        $logged = ScriptedTimeHostStore::$logged[0];
        self::assertSame([$taskId, 'tenant-a', 90, '2026-11-04 00:00', 'Pairing', true], [$logged['task'], $logged['tenant'], $logged['minutes'], $logged['day'], $logged['note'], $logged['billable']]);
        self::assertSame(0, $this->em->getRepository(TaskTimeEntry::class)->count([]), 'no bundle row');
        $this->em->clear();
        $saved = $this->em->find(Task::class, $taskId);
        self::assertInstanceOf(Task::class, $saved);
        self::assertSame(0, $saved->getTotalTimeSeconds(), 'the host counts it, not the bundle');
        $types = array_map(static fn (TaskChangeHistory $row): TaskChangeType => $row->getChangeType(), $saved->getChangeHistory()->toArray());
        self::assertContains(TaskChangeType::TimeLogged, $types);
        self::assertCount(1, $this->events);
        self::assertSame(['host-1', $taskId, 'tenant-a', 90, '2026-11-04', (string) $this->owner->getId()], [$this->events[0]->entryId, $this->events[0]->taskId, $this->events[0]->tenantKey, $this->events[0]->minutes, $this->events[0]->loggedOn, $this->events[0]->actorId]);

        // The Time section lists the host's entry.
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertResponseIsSuccessful();
        $host = $crawler->filter('[data-time-source="host"]');
        self::assertCount(1, $host);
        self::assertSame('host-1', $host->attr('data-time-entry-id'));
        self::assertStringContainsString('Pairing', $host->text());
        self::assertSame(TaskTimeHostLogger::ROWS_LIMIT, ScriptedTimeHostStore::$asked[0]['limit']);
    }

    public function testTheTimeSectionListsBothKindsOfRowByDay(): void
    {
        $task  = $this->task($this->board(), 'Work');
        $older = new TaskTimeEntry($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'), 'Bundle entry');
        $task->addTimeEntry($older);
        $this->em->persist($older);
        $this->em->flush();
        ScriptedTimeHostStore::$rows = [
            new TaskTimeHostRow('h-new', 'Ana', new DateTimeImmutable('2026-11-05'), 45, 'Host entry', true, false, false, '/host/void/h-new', '/host/billable/h-new'),
            new TaskTimeHostRow('h-locked', 'Ana', new DateTimeImmutable('2026-11-01'), 15, null, null, false, true, '/host/void/h-locked', '/host/billable/h-locked'),
            new TaskTimeHostRow('h-voided', 'Ana', new DateTimeImmutable('2026-11-03'), 20, '', false, true, false, '/host/unvoid/h-voided', '//evil.example/billable'),
        ];
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . 'task/' . $task->getId());
        self::assertResponseIsSuccessful();
        $ids = $crawler->filter('.nowo-task-time-entries__item')->each(static fn ($node): ?string => $node->attr('data-time-entry-id'));
        self::assertSame(['h-new', 'h-voided', $older->getId(), 'h-locked'], $ids, 'newest day first, both kinds');

        $new = $crawler->filter('[data-time-entry-id="h-new"]');
        self::assertSame('/host/void/h-new', $new->filter('[data-testid="nowo-task-time-host-void"]')->attr('href'));
        self::assertSame('/host/billable/h-new', $new->filter('[data-testid="nowo-task-time-host-billable"]')->attr('href'));
        self::assertStringContainsString('Billable', $new->text());
        $locked = $crawler->filter('[data-time-entry-id="h-locked"]');
        self::assertSame('1', $locked->attr('data-locked'));
        self::assertCount(0, $locked->filter('a'), 'a locked row has no action');
        self::assertCount(1, $locked->filter('.nowo-task-time-entries__locked'));
        $voided = $crawler->filter('[data-time-entry-id="h-voided"]');
        self::assertSame('1', $voided->attr('data-voided'));
        self::assertSame('/host/unvoid/h-voided', $voided->filter('[data-testid="nowo-task-time-host-unvoid"]')->attr('href'));
        self::assertCount(0, $voided->filter('.nowo-task-time-entries__note'), 'an empty note is not shown');
        self::assertCount(0, $voided->filter('[data-testid="nowo-task-time-host-billable"]'));
        // The bundle's own (older) entry keeps its void action through the bundle's route.
        self::assertCount(1, $crawler->filter('[data-time-entry-id="' . $older->getId() . '"] [data-testid="nowo-task-time-void"]'));
    }

    public function testARefusalShowsItsCodeOnThePageAndInTheDialog(): void
    {
        $task   = $this->task($this->board(), 'Work');
        $taskId = $task->getId();
        $this->login($this->owner);

        foreach (TaskTimeLogRefusedException::CODES as $code) {
            ScriptedTimeHostStore::$refuse = $code;
            $this->post($taskId, 30, null, false);
            self::assertResponseRedirects();
            $crawler = $this->client->followRedirect();
            self::assertSame(1, $crawler->filter('body')->count());
            self::assertStringNotContainsString('task_board.time.error.', (string) $this->client->getResponse()->getContent(), $code . ' is translated');
        }
        ScriptedTimeHostStore::$refuse = TaskTimeLogRefusedException::PERIOD_LOCKED;
        $this->post($taskId, 30, null, false);
        $this->client->followRedirect();
        self::assertStringContainsString('This time can no longer be logged: its period is locked.', (string) $this->client->getResponse()->getContent());

        ScriptedTimeHostStore::$refuse = TaskTimeLogRefusedException::OVERLAP;
        $this->post($taskId, 30, null, false, self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('That day has no room left for this much time.', (string) $this->client->getResponse()->getContent());

        self::assertSame([], ScriptedTimeHostStore::$logged);
        self::assertSame([], $this->events);
        self::assertSame(0, $this->em->getRepository(TaskTimeEntry::class)->count([]));
        self::assertContains('time_log_overlap', array_map(static fn (array $record): mixed => $record['context']['reason'] ?? null, $this->logger()->records));
    }

    /** Audit ZHA-L3: the application command port logs into the host store too (no bundle row). */
    public function testTheCommandPortLogsIntoTheHostStore(): void
    {
        $task     = $this->task($this->board(), 'Work');
        $commands = self::getContainer()->get(TaskCommandsInterface::class);
        self::assertInstanceOf(TaskCommandsInterface::class, $commands);

        $id = $commands->logTime(UserRef::ofId((string) $this->owner->getId()), $task->getId(), 20, new DateTimeImmutable('2026-11-06'), 'From the port');
        self::assertSame('host-1', $id);
        self::assertSame([20, '2026-11-06 00:00', 'From the port'], [ScriptedTimeHostStore::$logged[0]['minutes'], ScriptedTimeHostStore::$logged[0]['day'], ScriptedTimeHostStore::$logged[0]['note']]);
        self::assertSame(0, $this->em->getRepository(TaskTimeEntry::class)->count([]));
        self::assertCount(1, $this->events);

        ScriptedTimeHostStore::$refuse = TaskTimeLogRefusedException::FUTURE;
        $this->expectException(TaskTimeLogRefusedException::class);
        $commands->logTime(UserRef::ofId((string) $this->owner->getId()), $task->getId(), 20, new DateTimeImmutable('2026-11-06'));
    }

    public function testADialogLogAnswersTheDialogRedirect(): void
    {
        $task = $this->task($this->board(), 'Work');
        $this->login($this->owner);

        $this->post($task->getId(), 15, null, false, self::DIALOG);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, ScriptedTimeHostStore::$logged);
        self::assertNull(ScriptedTimeHostStore::$logged[0]['billable'], 'switch off with no host default: unset');
    }

    /**
     * @param array<string, string> $server
     */
    private function post(string $taskId, int $minutes, ?string $note, bool $billable, array $server = []): void
    {
        $fields = ['minutes' => (string) $minutes, 'loggedAt' => '2026-11-04', 'note' => $note ?? '', '_token' => PredictableCsrfTokenManager::value('task_time_entry')];
        if ($billable) {
            $fields['billable'] = '1';
        }
        $this->client->request('POST', self::BASE . 'task/' . $taskId . '/time', ['task_time_entry' => $fields], server: $server);
    }
}
