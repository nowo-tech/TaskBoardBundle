<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Event\AbstractTaskTimeVoidEvent;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTimeUnvoidedEvent;
use Nowo\TaskBoardBundle\Event\TaskTimeVoidedEvent;
use Nowo\TaskBoardBundle\Exception\TaskTimeVoidRefusedException;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskChangeRecorder;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeBillable;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function array_filter;
use function array_map;
use function array_values;
use function in_array;
use function str_repeat;

/**
 * Since 3.9.0 (owner D-20261129-21): manual time entries are voided, never deleted — the dialog with the required
 * reason, the "Voided" mark on the list, every total without the voided minutes, restore (unvoid), the history and the
 * post-commit events, who may do it, the period lock, idempotence, and the old remove route answering 410.
 */
final class TaskTimeVoidTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board/';

    /** @var list<AbstractTaskTimeVoidEvent> */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        ScriptedTimeBillable::reset();
        $this->events = [];
        $dispatcher   = self::getContainer()->get('event_dispatcher');
        self::assertIsObject($dispatcher);
        foreach ([TaskBoardEvents::TASK_TIME_VOIDED, TaskBoardEvents::TASK_TIME_UNVOIDED] as $name) {
            $dispatcher->addListener($name, function (AbstractTaskTimeVoidEvent $event): void {
                $this->events[] = $event;
            });
        }
    }

    protected function tearDown(): void
    {
        ScriptedTimeBillable::reset();
        parent::tearDown();
    }

    public function testAVoidedEntryStaysListedAndCountsInNoTotalUntilItIsRestored(): void
    {
        $task   = $this->task($this->board(), 'Work');
        $kept   = $this->timeLogger()->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $voided = $this->timeLogger()->log($task, $this->owner, 45, new DateTimeImmutable('2026-11-03'), 'Wrong task');
        $taskId = $task->getId();
        $this->login($this->owner);

        // The dialog (on demand) asks the reason.
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId . '/time/' . $voided->getId() . '/void', server: ['HTTP_X_NOWO_DIALOG' => '1']);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('textarea[name="task_time_void[reason]"]'));
        $page = $this->client->request('GET', self::BASE . 'task/' . $taskId . '/time/' . $voided->getId() . '/void');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('textarea[name="task_time_void[reason]"]'), 'the no-JavaScript page has the same form');

        $this->post($taskId, $voided->getId(), 'void', 'Logged on the wrong task');
        self::assertResponseRedirects();

        $this->em->clear();
        $reloaded = $this->em->find(Task::class, $taskId);
        self::assertInstanceOf(Task::class, $reloaded);
        self::assertSame(30, $reloaded->getLoggedMinutes(), 'the voided minutes count in no total');
        self::assertCount(2, $reloaded->getTimeEntries(), 'nothing is deleted');
        $entry = $this->em->find(TaskTimeEntry::class, $voided->getId());
        self::assertInstanceOf(TaskTimeEntry::class, $entry);
        self::assertTrue($entry->isVoided());
        // Since 3.34.0 the kept name is UserLabel::display() (the owner has no name), never the e-mail.
        self::assertSame([0, 'Logged on the wrong task', '#' . $this->owner->getId()], [$entry->getCountedMinutes(), $entry->getVoidReason(), $entry->getVoidedByName()]);
        self::assertSame((string) $this->owner->getId(), $entry->getVoidedById());
        self::assertFalse($this->em->find(TaskTimeEntry::class, $kept->getId())?->isVoided());

        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertCount(1, $crawler->filter('[data-time-entry-id="' . $voided->getId() . '"][data-voided="1"] .nowo-task-time-entries__voided'));
        self::assertStringContainsString('Logged on the wrong task', $crawler->filter('[data-time-entry-id="' . $voided->getId() . '"]')->text());
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-time-unvoid"]'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-time-void"]'));
        self::assertCount(0, $crawler->filter('.nowo-task-time-entries__remove'), 'no delete button any more');
        self::assertStringContainsString('voided the time entry', (string) $this->client->getResponse()->getContent());

        // A second void (another tab) changes nothing: one history row, one event.
        $this->post($taskId, $voided->getId(), 'void', 'Again');
        $this->em->clear();
        self::assertSame('Logged on the wrong task', $this->em->find(TaskTimeEntry::class, $voided->getId())?->getVoidReason());

        // Restore: it counts again.
        $this->post($taskId, $voided->getId(), 'unvoid', 'It was right after all');
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertSame(75, $this->em->find(Task::class, $taskId)?->getLoggedMinutes());
        $restored = $this->em->find(TaskTimeEntry::class, $voided->getId());
        self::assertSame([false, null, null], [$restored?->isVoided(), $restored?->getVoidReason(), $restored?->getVoidedById()]);

        $history = array_values(array_filter($this->em->find(Task::class, $taskId)?->getChangeHistory()->toArray() ?? [], static fn (TaskChangeHistory $row): bool => in_array($row->getChangeType(), [TaskChangeType::TimeVoided, TaskChangeType::TimeUnvoided], true)));
        self::assertEqualsCanonicalizing([
            ['time_voided', '45', 'Logged on the wrong task', '2026-11-03'],
            ['time_unvoided', '45', 'It was right after all', '2026-11-03'],
        ], array_map(static fn (TaskChangeHistory $row): array => [$row->getChangeType()->value, $row->getOldValue(), $row->getNewValue(), $row->getContext()], $history));
        self::assertSame([[TaskTimeVoidedEvent::class, 'Logged on the wrong task', 45], [TaskTimeUnvoidedEvent::class, 'It was right after all', 45]], array_map(static fn (AbstractTaskTimeVoidEvent $e): array => [$e::class, $e->reason, $e->minutes], $this->events));
        self::assertSame([$voided->getId(), $taskId, (string) $this->owner->getId(), '2026-11-03'], [$this->events[0]->entryId, $this->events[0]->taskId, $this->events[0]->actorId, $this->events[0]->loggedOn]);
    }

    public function testAReasonIsRequired(): void
    {
        $task  = $this->task($this->board(), 'Work');
        $entry = $this->timeLogger()->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $this->login($this->owner);

        // From the dialog: the form again with its error (422).
        $this->client->request('POST', self::BASE . 'task/' . $task->getId() . '/time/' . $entry->getId() . '/void', ['task_time_void' => ['reason' => '   ', '_token' => PredictableCsrfTokenManager::value('task_time_void')]], server: ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(422);
        // From a page: a flash, nothing written.
        $this->post($task->getId(), $entry->getId(), 'void', str_repeat('x', 501));
        self::assertResponseRedirects();
        $this->client->catchExceptions(true);
        $this->client->request('POST', self::BASE . 'task/' . $task->getId() . '/time/' . $entry->getId() . '/void');
        self::assertResponseStatusCodeSame(400);
        $this->client->request('POST', self::BASE . 'task/' . $task->getId() . '/time/' . $entry->getId() . '/void', ['task_time_void' => ['reason' => 'Forged', '_token' => 'not-the-token']]);
        self::assertResponseStatusCodeSame(403);
        $this->em->clear();
        self::assertFalse($this->em->find(TaskTimeEntry::class, $entry->getId())?->isVoided());
        self::assertSame([], $this->events);

        $service = $this->service();
        $task    = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $task);
        foreach (['', str_repeat('y', 501)] as $reason) {
            try {
                $service->void($task, $entry->getId(), $this->owner, $reason);
                self::fail('A blank or too long reason must be refused.');
            } catch (TaskTimeVoidRefusedException $e) {
                self::assertSame(TaskTimeVoidRefusedException::REASON_REQUIRED, $e->errorCode);
            }
        }
    }

    public function testOnlyItsAuthorOrABoardManagerVoidsAnEntryOutsideALockedPeriod(): void
    {
        $managers   = [$this->owner->getEmail()];
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertIsObject($dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($managers): void {
            $subject = $event->getSubject();
            if (!$subject instanceof AppUser) {
                return;
            }
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE && !in_array($subject->getEmail(), $managers, true)) {
                $event->deny();

                return;
            }
            $event->grant();
        });
        $author = $this->user('author@example.com');
        $editor = $this->user('editor@example.com');
        $task   = $this->task($this->board(), 'Work');
        foreach ([$author, $editor] as $member) {
            $task->addMember(new TaskMember($task, $member, TaskMemberRole::Assignee));
        }
        $this->em->flush();
        $entry  = $this->timeLogger()->log($task, $author, 10, new DateTimeImmutable('2026-11-02'));
        $locked = $this->timeLogger()->log($task, $author, 20, new DateTimeImmutable('2026-11-03'));
        $taskId = $task->getId();

        $this->login($editor);
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-time-void"]'));
        $this->client->catchExceptions(true);
        $this->client->request('GET', self::BASE . 'task/' . $taskId . '/time/' . $entry->getId() . '/void');
        self::assertResponseStatusCodeSame(403);
        $this->post($taskId, $entry->getId(), 'void', 'Not mine');
        self::assertResponseStatusCodeSame(403);
        $this->post($taskId, 'missing', 'void', 'Unknown');
        self::assertResponseStatusCodeSame(404);

        $this->login($author);
        $this->post($taskId, $entry->getId(), 'void', 'Duplicate');
        self::assertResponseRedirects();
        $this->login($this->owner);
        $this->post($taskId, $entry->getId(), 'unvoid', 'Not a duplicate');
        self::assertResponseRedirects();

        ScriptedTimeBillable::$lockedDays = ['2026-11-03'];
        $this->post($taskId, $locked->getId(), 'void', 'Too late');
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertStringContainsString('This entry can no longer change', (string) $this->client->getResponse()->getContent());
        $this->em->clear();
        self::assertFalse($this->em->find(TaskTimeEntry::class, $locked->getId())?->isVoided());
        self::assertCount(2, $this->events);

        // The service says why.
        $task = $this->em->find(Task::class, $taskId);
        self::assertInstanceOf(Task::class, $task);
        $editor = $this->em->find(AppUser::class, $editor->getId());
        self::assertInstanceOf(AppUser::class, $editor);
        foreach ([[$locked->getId(), $this->owner, TaskTimeVoidRefusedException::PERIOD_LOCKED], [$entry->getId(), $editor, TaskTimeVoidRefusedException::FORBIDDEN], ['missing', $this->owner, TaskTimeVoidRefusedException::NOT_FOUND]] as [$id, $actor, $code]) {
            try {
                $this->service()->void($task, $id, $actor, 'Why');
                self::fail('Refused: ' . $code);
            } catch (TaskTimeVoidRefusedException $e) {
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    public function testAnEntryOfADeletedPersonNeverChanges(): void
    {
        $gone  = $this->user('gone@example.com');
        $task  = $this->task($this->board(), 'Work');
        $entry = $this->timeLogger()->log($task, $gone, 10, new DateTimeImmutable('2026-11-02'));
        $this->em->getConnection()->executeStatement('UPDATE task_board_task_time_entries SET user_id = NULL WHERE id = ?', [$entry->getId()]);
        $this->em->clear();
        $task = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $task);

        try {
            $this->service()->void($task, $entry->getId(), $this->em->find(AppUser::class, $this->owner->getId()) ?? $this->owner, 'Gone');
            self::fail('An anonymised entry must not change.');
        } catch (TaskTimeVoidRefusedException $e) {
            self::assertSame(TaskTimeVoidRefusedException::ANONYMISED, $e->errorCode);
        }
        $this->login($this->owner);
        $this->client->catchExceptions(true);
        $this->post($task->getId(), $entry->getId(), 'void', 'Gone');
        self::assertResponseStatusCodeSame(403);
    }

    /** Audit ZFT-L3: a reason equal to the minutes ("30" on a 30-minute entry) is still recorded, for void and unvoid. */
    public function testAReasonEqualToTheMinutesIsRecorded(): void
    {
        $task  = $this->task($this->board(), 'Work');
        $entry = $this->timeLogger()->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $this->login($this->owner);

        $this->post($task->getId(), $entry->getId(), 'void', '30');
        $this->post($task->getId(), $entry->getId(), 'unvoid', '30');

        $rows = (int) $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM task_board_task_change_history WHERE task_id = ? AND change_type IN ('time_voided', 'time_unvoided') AND old_value = '30' AND new_value = '30'", [$task->getId()]);
        self::assertSame(2, $rows);
        self::assertCount(2, $this->events);
    }

    public function testTheOldRemoveRouteAnswersGoneAndDeletesNothing(): void
    {
        $task  = $this->task($this->board(), 'Work');
        $entry = $this->timeLogger()->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . 'task/' . $task->getId() . '/time/' . $entry->getId() . '/remove', ['_token' => PredictableCsrfTokenManager::value('task_board_task_time_remove')]);

        self::assertResponseStatusCodeSame(410);
        self::assertStringContainsString('void them instead', (string) $this->client->getResponse()->getContent());
        $this->em->clear();
        self::assertInstanceOf(TaskTimeEntry::class, $this->em->find(TaskTimeEntry::class, $entry->getId()));
    }

    public function testTheServiceIsPublicForHosts(): void
    {
        self::assertInstanceOf(TaskTimeVoidService::class, $this->service());
    }

    /** Since 3.9.0 the remove right (no route uses it) is the void right. */
    public function testTheRemoveRightIsTheVoidRight(): void
    {
        $task    = $this->task($this->board(), 'Work');
        $entry   = $this->timeLogger()->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::assertSame($checker->canEditTimeEntry($this->owner, $entry, $task), $checker->canRemoveTimeEntry($this->owner, $entry, $task));

    }

    /** A service built by hand dispatches on its own dispatcher right after the write, or on none. */
    public function testAHandBuiltServiceDispatchesOnItsDispatcher(): void
    {
        $task  = $this->task($this->board(), 'Work');
        $entry = $this->timeLogger()->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $seen  = [];
        $plain = new EventDispatcher();
        $plain->addListener(TaskBoardEvents::TASK_TIME_VOIDED, static function (TaskTimeVoidedEvent $event) use (&$seen): void {
            $seen[] = $event->reason;
        });
        $container = self::getContainer();
        $recorder  = $container->get(TaskChangeRecorder::class);
        $checker   = $container->get(TaskBoardResourceAccessChecker::class);
        $tasks     = $container->get(TaskRepositoryInterface::class);
        self::assertInstanceOf(TaskChangeRecorder::class, $recorder);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        self::assertInstanceOf(TaskRepositoryInterface::class, $tasks);

        (new TaskTimeVoidService($this->em, $tasks, $recorder, $checker, eventDispatcher: $plain))->void($task, $entry->getId(), $this->owner, 'By hand');
        self::assertSame(['By hand'], $seen);
        (new TaskTimeVoidService($this->em, $tasks, $recorder, $checker))->unvoid($task, $entry->getId(), $this->owner, 'No dispatcher');
        self::assertFalse($entry->isVoided());
    }

    private function post(string $taskId, string $entryId, string $action, string $reason): void
    {
        $this->client->request('POST', self::BASE . 'task/' . $taskId . '/time/' . $entryId . '/' . $action, ['task_time_void' => ['reason' => $reason, '_token' => PredictableCsrfTokenManager::value('task_time_void')]]);
    }

    private function timeLogger(): TaskTimeLogger
    {
        $logger = self::getContainer()->get(TaskTimeLogger::class);
        self::assertInstanceOf(TaskTimeLogger::class, $logger);

        return $logger;
    }

    private function service(): TaskTimeVoidService
    {
        $service = self::getContainer()->get(TaskTimeVoidService::class);
        self::assertInstanceOf(TaskTimeVoidService::class, $service);

        return $service;
    }
}
