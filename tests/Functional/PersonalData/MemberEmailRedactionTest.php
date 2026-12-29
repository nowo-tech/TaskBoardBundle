<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\PersonalData;

use Nowo\TaskBoardBundle\Dto\TaskMemberFormData;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Service\TaskMemberAssigner;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function max;
use function preg_replace;
use function str_starts_with;
use function strtoupper;
use function trim;

/**
 * Since 3.34.0 (owner decision 2026-12-28: a co-member's e-mail is shown only to that member): the activity stores a
 * member's name, never the e-mail; the pages mask names stored as an e-mail before 3.34.0 (nowo_task_board_safe_label);
 * nowo:task-board:redact-member-emails rewrites them at rest, idempotent and resumable, without a locking read.
 */
final class MemberEmailRedactionTest extends FunctionalTestCase
{
    private AppUser $bea;

    private AppUser $carl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bea = $this->user('bea@example.com');
        $this->bea->setDisplayName('Bea Bright');
        $this->carl = $this->user('carl@example.com');
        $this->em->flush();
    }

    public function testAssigningAMemberWithoutANameStoresNoEmailAndThePageShowsNone(): void
    {
        $task = $this->task($this->board(), 'Shared');
        $this->assigner()->assign($task, new TaskMemberFormData($this->carl, TaskMemberRole::Assignee), $this->owner);
        $this->assigner()->assign($task, new TaskMemberFormData($this->bea, TaskMemberRole::Watcher), $this->owner);

        $values = [];
        foreach ($this->history($task, TaskChangeType::MemberAdded) as $entry) {
            $values[] = (string) $entry->getNewValue();
        }
        self::assertEqualsCanonicalizing(['#' . $this->carl->getId(), 'Bea Bright'], $values);
        foreach ($values as $value) {
            self::assertStringNotContainsString('@', $value);
        }

        // Rows stored by e-mail before 3.34.0 are masked at render time.
        $this->em->createQuery('UPDATE ' . TaskChangeHistory::class . " h SET h.newValue = 'bea@example.com' WHERE h.newValue = 'Bea Bright'")->execute();
        $this->em->persist(new TaskComment($task, $this->carl, 'Old comment'));
        $this->em->flush();
        $this->em->createQuery('UPDATE ' . TaskComment::class . " c SET c.authorName = 'carl@example.com', c.author = NULL")->execute();

        $this->login($this->owner);
        $this->client->request('GET', '/tools/task-board/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('bea@example.com', $html);
        self::assertStringNotContainsString('carl@example.com', $html);
        self::assertStringContainsString('Bea Bright', $html);
        self::assertStringContainsString('Unnamed member', $html);
    }

    /**
     * Audit ZRO-v-L1: a "left out of the copy" row stored before 3.34.0 holds the person's e-mail (its context is the
     * role, not a user): the page masks it and shows the role, and the command clears it at rest.
     */
    public function testAMemberLeftOutOfACopyStoredByEmailIsMaskedAndRedacted(): void
    {
        $task = $this->task($this->board(), 'Copied');
        $this->em->persist(new TaskChangeHistory($task, $this->owner, TaskChangeType::MemberNotCopied, null, 'carl@example.com', 'watcher'));
        $this->em->flush();

        $this->login($this->owner);
        $this->client->request('GET', '/tools/task-board/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('carl@example.com', $html);
        self::assertStringContainsString('Unnamed member', $html);
        self::assertStringContainsString('Watcher', $html);

        self::assertSame(Command::SUCCESS, $this->tester()->execute([]));
        $this->em->clear();
        $rows = $this->history($task, TaskChangeType::MemberNotCopied);
        self::assertCount(1, $rows);
        self::assertNull($rows[0]->getNewValue());
        self::assertSame('watcher', $rows[0]->getContext());
    }

    public function testTheCommandRewritesStoredEmailsOnceAndResumes(): void
    {
        [$first, $second] = $this->seed();

        $dry = $this->tester();
        self::assertSame(Command::SUCCESS, $dry->execute(['--dry-run' => true, '--batch' => '1']));
        self::assertStringContainsString('Dry run: 5 value(s) would be rewritten. Nothing was changed.', $this->display($dry));
        self::assertStringContainsString('task.creator_name: 2 row(s) read, 2 value(s) to rewrite. Cursor: task.creator_name@' . max($first->getId(), $second->getId()), $this->display($dry));
        self::assertSame('bea@example.com', $this->value(Task::class, 'creatorName', $first->getId()));

        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $holder->reset();
        $run = $this->tester();
        self::assertSame(Command::SUCCESS, $run->execute(['--batch' => '1']));
        self::assertStringContainsString('5 value(s) rewritten.', $this->display($run));
        $updates = 0;
        foreach ($holder->getData() as $queries) {
            foreach ($queries as $query) {
                $sql = strtoupper((string) $query['sql']);
                $updates += str_starts_with($sql, 'UPDATE') ? 1 : 0;
                self::assertStringNotContainsString('FOR UPDATE', $sql);
                self::assertStringNotContainsString('INSERT', $sql);
                self::assertStringNotContainsString('LOCK', $sql);
            }
        }
        // The SQL log saw the writes: one UPDATE by id per value.
        self::assertSame(5, $updates);

        $this->em->clear();
        self::assertSame('Bea Bright', $this->value(Task::class, 'creatorName', $first->getId()));
        self::assertSame('Bea Bright', $this->value(Task::class, 'creatorName', $second->getId()));
        self::assertSame('#' . $this->owner->getId(), $this->value(TaskBoard::class, 'creatorName', $first->getBoard()->getId()));
        self::assertNull($this->value(TaskComment::class, 'authorName', $this->comment()));
        self::assertSame('Bea Bright', $this->memberValue());
        // Not a member value: left as it is.
        self::assertSame(1, (int) $this->em->createQuery('SELECT COUNT(h.id) FROM ' . TaskChangeHistory::class . " h WHERE h.newValue = 'title@example.com'")->getSingleScalarResult());

        $again = $this->tester();
        self::assertSame(Command::SUCCESS, $again->execute([]));
        self::assertStringContainsString('0 value(s) rewritten.', $this->display($again));
    }

    public function testTheCursorResumesAfterItsRowAndBadOptionsAreRefused(): void
    {
        [$first, $second] = $this->seed();
        $ordered          = $first->getId() < $second->getId() ? [$first, $second] : [$second, $first];

        $resume = $this->tester();
        self::assertSame(Command::SUCCESS, $resume->execute(['--after' => 'task.creator_name@' . $ordered[0]->getId()]));
        self::assertStringContainsString('3 value(s) rewritten.', $this->display($resume));
        $this->em->clear();
        // The row of the cursor and the targets before it are left for the run that was cut.
        self::assertSame('bea@example.com', $this->value(Task::class, 'creatorName', $ordered[0]->getId()));
        self::assertSame('Bea Bright', $this->value(Task::class, 'creatorName', $ordered[1]->getId()));
        self::assertSame('bea@example.com', $this->memberValue());

        $bad = $this->tester();
        self::assertSame(Command::INVALID, $bad->execute(['--after' => 'nowhere@1']));
        self::assertStringContainsString('A cursor is <target>@<id>', $this->display($bad));
        self::assertSame(Command::INVALID, $bad->execute(['--after' => 'task.creator_name@']));
        self::assertSame(Command::INVALID, $bad->execute(['--batch' => '0']));
        self::assertStringContainsString('--batch must be a positive integer.', $this->display($bad));
        self::assertSame(Command::INVALID, $bad->execute(['--batch' => 'x']));
    }

    /**
     * Two tasks created by Bea, a board created by the owner (no name), a comment whose author is gone, a member row and
     * a title row, all stored by e-mail as before 3.34.0.
     *
     * @return array{0: Task, 1: Task}
     */
    private function seed(): array
    {
        $board  = $this->board();
        $first  = $this->task($board, 'One')->reassignCreator($this->bea);
        $second = $this->task($board, 'Two')->reassignCreator($this->bea);
        $this->em->persist(new TaskComment($first, $this->carl, 'Gone'));
        $this->em->persist(new TaskChangeHistory($first, $this->owner, TaskChangeType::MemberAdded, null, 'bea@example.com', 'assignee user:' . $this->bea->getId()));
        $this->em->persist(new TaskChangeHistory($first, $this->owner, TaskChangeType::Title, 'Old', 'title@example.com'));
        $this->em->flush();
        $this->em->createQuery('UPDATE ' . Task::class . " x SET x.creatorName = 'bea@example.com'")->execute();
        $this->em->createQuery('UPDATE ' . TaskBoard::class . " x SET x.creatorName = 'owner@example.com'")->execute();
        $this->em->createQuery('UPDATE ' . TaskComment::class . " c SET c.authorName = 'carl@example.com', c.author = NULL")->execute();
        $this->em->clear();

        return [$first, $second];
    }

    private function comment(): string
    {
        return (string) $this->em->createQuery('SELECT c.id FROM ' . TaskComment::class . ' c')->getSingleScalarResult();
    }

    private function memberValue(): ?string
    {
        $value = $this->em->createQuery('SELECT h.newValue FROM ' . TaskChangeHistory::class . ' h WHERE h.changeType = :type')
            ->setParameter('type', TaskChangeType::MemberAdded)->getSingleScalarResult();

        return $value === null ? null : (string) $value;
    }

    /**
     * @param class-string $class
     */
    private function value(string $class, string $field, string $id): ?string
    {
        $value = $this->em->createQuery('SELECT x.' . $field . ' FROM ' . $class . ' x WHERE x.id = :id')->setParameter('id', $id)->getSingleScalarResult();

        return $value === null ? null : (string) $value;
    }

    /**
     * @return list<TaskChangeHistory>
     */
    private function history(Task $task, TaskChangeType $type): array
    {
        /** @var list<TaskChangeHistory> $rows */
        $rows = $this->em->createQuery('SELECT h FROM ' . TaskChangeHistory::class . ' h WHERE h.task = :task AND h.changeType = :type ORDER BY h.createdAt ASC, h.id ASC')
            ->setParameter('task', $task->getId())->setParameter('type', $type)->getResult();

        return $rows;
    }

    private function assigner(): TaskMemberAssigner
    {
        $service = self::getContainer()->get(TaskMemberAssigner::class);
        self::assertInstanceOf(TaskMemberAssigner::class, $service);

        return $service;
    }

    private function display(CommandTester $tester): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    private function tester(): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester((new Application($kernel))->find('nowo:task-board:redact-member-emails'));
    }
}
