<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Service\TaskTimeEntrySnapshotPurger;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;

use function in_array;

/**
 * Since 1.27.0 (owner rule, audit GWd-M2): deleting a user keeps their manual time, with the name it was logged with
 * until it is forgotten; an entry is removed only by its author or a manager of the board, and an entry whose author is
 * gone by a manager only.
 */
final class TaskTimeEntryUserTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board/';

    public function testDeletingTheUserKeepsTheTimeAndTheName(): void
    {
        $bob   = $this->user('bob@example.com')->setDisplayName('Bob Builder');
        $board = $this->board();
        $task  = $this->task($board, 'Work');
        $entry = $this->timeLogger()->log($task, $bob, 45, new DateTimeImmutable('2026-11-01'));
        self::assertSame('Bob Builder', $entry->getUserName());
        $id     = $entry->getId();
        $taskId = $task->getId();

        // The database rule alone, as a host's raw delete does.
        $bobId = $bob->getId();
        $this->em->clear();
        if ($this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        }
        $this->em->getConnection()->executeStatement('DELETE FROM app_user WHERE id = ?', [$bobId]);

        $kept = $this->em->find(TaskTimeEntry::class, $id);
        self::assertInstanceOf(TaskTimeEntry::class, $kept);
        self::assertSame([null, 'Bob Builder', 45], [$kept->getUser(), $kept->getUserName(), $kept->getMinutes()]);

        $this->refreshUsers();
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Bob Builder', $crawler->filter('.nowo-task-time-entries__user')->text());

        // Forgotten afterwards, by the name kept: the panel says "former user"; the time stays.
        self::assertSame(1, $this->purger()->forgetUserName('Bob Builder'));
        $this->em->clear();
        $this->refreshUsers();
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertStringContainsString('Former person', $crawler->filter('.nowo-task-time-entries__user')->text());
        self::assertSame(45, $this->em->find(TaskTimeEntry::class, $id)?->getMinutes());
    }

    public function testDetachBeforeDeletingKeepsOrForgets(): void
    {
        $bob  = $this->user('bob@example.com')->setDisplayName('Bob Builder');
        $task = $this->task($this->board(), 'Work');
        $kept = $this->timeLogger()->log($task, $bob, 10, new DateTimeImmutable('2026-11-01'));
        self::assertSame(1, $this->purger()->detachUser($bob));
        self::assertSame([null, 'Bob Builder'], [$kept->getUser(), $kept->getUserName()]);

        $ana  = $this->user('ana@example.com');
        $gone = $this->timeLogger()->log($task, $ana, 20, new DateTimeImmutable('2026-11-01'));
        self::assertSame(1, $this->purger()->detachUser($ana, true));
        self::assertSame([null, null, 20], [$gone->getUser(), $gone->getUserName(), $gone->getMinutes()]);
        self::assertSame(0, $this->purger()->detachUser($ana));
    }

    /**
     * Audit ZRO-L5: given the user (read before the account goes), forgetUserName() clears both labels a row can hold —
     * the 3.34 name (`#<id>` for a user without one) and the e-mail stored as the label before 3.34 — in the time entries
     * and the task history; a string still clears that name only.
     */
    public function testForgettingByTheUserClearsTheNameAndThePre334Label(): void
    {
        $ana     = $this->user('ana@example.com');
        $task    = $this->task($this->board(), 'Work');
        $old     = $this->timeLogger()->log($task, $ana, 10, new DateTimeImmutable('2026-11-01'));
        $new     = $this->timeLogger()->log($task, $ana, 20, new DateTimeImmutable('2026-11-01'));
        $other   = $this->timeLogger()->log($task, $ana, 30, new DateTimeImmutable('2026-11-01'));
        $display = UserLabel::display($ana);
        $sql     = 'UPDATE task_board_task_time_entries SET user_id = NULL, user_name = ? WHERE id = ?';
        $this->em->getConnection()->executeStatement($sql, ['ana@example.com', $old->getId()]);
        $this->em->getConnection()->executeStatement($sql, [$display, $new->getId()]);
        $this->em->getConnection()->executeStatement($sql, ['Someone Else', $other->getId()]);
        $this->em->persist(new TaskChangeHistory($task, null, TaskChangeType::Title, 'a', 'b', actorName: 'ana@example.com'));
        $this->em->flush();

        self::assertSame(0, $this->purger()->forgetUserName('nobody@example.com'));
        self::assertSame(2, $this->purger()->forgetUserName($ana));
        $names = $this->em->getConnection()->fetchFirstColumn('SELECT user_name FROM task_board_task_time_entries WHERE id IN (?, ?, ?) ORDER BY minutes', [$old->getId(), $new->getId(), $other->getId()]);
        self::assertSame([null, null, 'Someone Else'], $names);
        self::assertSame([], $this->em->getConnection()->fetchFirstColumn("SELECT user_name FROM task_board_task_change_history WHERE user_name = 'ana@example.com'"));
    }

    /** Since 3.9.0 (audit ZFT-L4): detaching a person clears who voided an entry, in the database and on loaded entries. */
    public function testDetachingAVoiderKeepsTheVoidWithoutTheirId(): void
    {
        $bob    = $this->user('bob@example.com')->setDisplayName('Bob Builder');
        $task   = $this->task($this->board(), 'Work');
        $voided = $this->timeLogger()->log($task, $this->owner, 10, new DateTimeImmutable('2026-11-01'));
        $other  = $this->timeLogger()->log($task, $this->owner, 20, new DateTimeImmutable('2026-11-01'));
        $this->em->getConnection()->executeStatement('UPDATE task_board_task_time_entries SET voided_at = ?, voided_by_id = ?, voided_by_name = ?, void_reason = ? WHERE id = ?', ['2026-11-02 10:00:00', (string) $bob->getId(), 'Bob Builder', 'Wrong task', $voided->getId()]);
        $this->em->getConnection()->executeStatement('UPDATE task_board_task_time_entries SET voided_at = ?, voided_by_id = ?, voided_by_name = ?, void_reason = ? WHERE id = ?', ['2026-11-02 10:00:00', (string) $this->owner->getId(), 'owner@example.com', 'Mine', $other->getId()]);
        $this->em->refresh($voided);
        $this->em->refresh($other);

        $this->purger()->detachUser($bob);
        self::assertSame([null, 'Bob Builder', 'Wrong task'], [$voided->getVoidedById(), $voided->getVoidedByName(), $voided->getVoidReason()], 'loaded entry follows');
        // On erasure the name goes too.
        $this->em->getConnection()->executeStatement('UPDATE task_board_task_time_entries SET voided_by_id = ? WHERE id = ?', [(string) $bob->getId(), $voided->getId()]);
        $this->em->refresh($voided);
        $this->purger()->detachUser($bob, true);
        self::assertSame([null, null], [$voided->getVoidedById(), $voided->getVoidedByName()]);
        $this->em->flush();
        $this->em->clear();
        $row = $this->em->getConnection()->fetchAssociative('SELECT voided_at, voided_by_id, voided_by_name FROM task_board_task_time_entries WHERE id = ?', [$voided->getId()]);
        self::assertIsArray($row);
        self::assertNotNull($row['voided_at'], 'the void stays');
        self::assertSame([null, null], [$row['voided_by_id'], $row['voided_by_name']]);
        self::assertSame((string) $this->owner->getId(), $this->em->find(TaskTimeEntry::class, $other->getId())?->getVoidedById(), 'other voiders untouched');
    }

    public function testEntriesOfBefore127AreBackfilled(): void
    {
        $bob   = $this->user('bob@example.com')->setDisplayName('Bob Builder');
        $entry = $this->timeLogger()->log($this->task($this->board(), 'Work'), $bob, 10, new DateTimeImmutable('2026-11-01'));
        $this->em->getConnection()->executeStatement('UPDATE task_board_task_time_entries SET user_name = NULL');
        $this->em->clear();
        self::assertSame(1, $this->purger()->backfillUserNames());
        self::assertSame(0, $this->purger()->backfillUserNames());
        self::assertSame('Bob Builder', $this->em->find(TaskTimeEntry::class, $entry->getId())?->getUserName());
    }

    public function testOnlyItsAuthorOrABoardManagerVoidsAnEntry(): void
    {
        $managers   = [$this->owner->getEmail()];
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertIsObject($dispatcher);
        // Every signed-in user edits; the action "manage" is only for the managers above.
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use (&$managers): void {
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
        $board  = $this->board();
        $task   = $this->task($board, 'Work');
        foreach ([$author, $editor] as $member) {
            $task->addMember(new TaskMember($task, $member, TaskMemberRole::Assignee));
        }
        $this->em->flush();
        $first  = $this->timeLogger()->log($task, $author, 10, new DateTimeImmutable('2026-11-01'));
        $second = $this->timeLogger()->log($task, $author, 20, new DateTimeImmutable('2026-11-01'));
        $third  = $this->timeLogger()->log($task, $author, 30, new DateTimeImmutable('2026-11-01'));
        $taskId = $task->getId();

        // Another editor: no button, and refused. Since 3.9.0 entries are voided (owner D-20261129-21), never removed.
        $this->login($editor);
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.nowo-task-time-entries__void'));
        $this->client->catchExceptions(true);
        $this->remove($taskId, $first->getId());
        self::assertResponseStatusCodeSame(403);

        // The author; a manager.
        $this->login($author);
        $crawler = $this->client->request('GET', self::BASE . 'task/' . $taskId);
        self::assertCount(3, $crawler->filter('.nowo-task-time-entries__void'));
        $this->remove($taskId, $first->getId());
        self::assertResponseRedirects();
        $this->login($this->owner);
        $this->remove($taskId, $second->getId());
        self::assertResponseRedirects();
        self::assertTrue($this->em->find(TaskTimeEntry::class, $first->getId())?->isVoided());

        // The author is gone: the entry never changes any more (as its billable flag).
        $this->em->clear();
        $entry = $this->em->find(TaskTimeEntry::class, $third->getId());
        self::assertInstanceOf(TaskTimeEntry::class, $entry);
        $entry->detachUser();
        $this->em->flush();
        $this->login($editor);
        $this->remove($taskId, $third->getId());
        self::assertResponseStatusCodeSame(403);
        $this->login($this->owner);
        $this->remove($taskId, $third->getId());
        self::assertResponseStatusCodeSame(403);
    }

    /** Since 3.9.0: voids the entry (was: removed it). */
    private function remove(string $taskId, string $entryId): void
    {
        $this->client->request('POST', self::BASE . 'task/' . $taskId . '/time/' . $entryId . '/void', ['task_time_void' => ['reason' => 'Not mine', '_token' => PredictableCsrfTokenManager::value('task_time_void')]]);
    }

    private function refreshUsers(): void
    {
        $owner = $this->em->find(AppUser::class, $this->owner->getId());
        self::assertInstanceOf(AppUser::class, $owner);
        $this->owner = $owner;
    }

    private function timeLogger(): TaskTimeLogger
    {
        $logger = self::getContainer()->get(TaskTimeLogger::class);
        self::assertInstanceOf(TaskTimeLogger::class, $logger);

        return $logger;
    }

    private function purger(): TaskTimeEntrySnapshotPurger
    {
        return new TaskTimeEntrySnapshotPurger($this->em);
    }
}
