<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Question;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskQuestionDueEvent;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\Reminder\Entity\TaskQuestionReminderMark;
use Nowo\TaskBoardBundle\Question\Reminder\TaskQuestionReminder;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function sort;
use function strlen;

/**
 * Since 3.17.0 (Beacon spec 242 T004, `task_questions.reminders.enabled`): {@see TaskQuestionReminder} announces each
 * open question with a due date once per kind and due date (`due_soon`, `overdue`), a second run or an overlapping one
 * announces nothing more, a new due date reminds again, and `nowo:task-board:questions:remind` runs it.
 */
final class TaskQuestionReminderTest extends QuestionTestCase
{
    /** @var list<TaskQuestionDueEvent> */
    private array $due = [];

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['task_questions' => ['enabled' => true, 'reminders' => ['enabled' => true]]];
        parent::setUp();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::QUESTION_DUE, function (TaskQuestionDueEvent $event): void {
            $this->due[] = $event;
        });
    }

    public function testEachReminderIsAnnouncedOnceAndANewDueDateRemindsAgain(): void
    {
        $today  = new DateTimeImmutable('2026-12-03 08:30:00');
        $soon   = $this->dueOn($this->ask(), '2026-12-04');
        $now    = $this->dueOn($this->ask(), '2026-12-03');
        $late   = $this->dueOn($this->ask(), '2026-12-02');
        $older  = $this->dueOn($this->ask(), '2026-11-25');
        $tooOld = $this->dueOn($this->ask(), '2026-11-24');
        $farOff = $this->dueOn($this->ask(), '2026-12-05');
        $this->ask();

        self::assertSame(['due_soon' => 2, 'overdue' => 2], $this->reminder()->remind($today, dryRun: true));
        self::assertSame([], $this->due);
        self::assertSame(0, $this->marks());

        self::assertSame(['due_soon' => 2, 'overdue' => 2], $this->reminder()->remind($today));
        self::assertSame(
            [['due_soon', $now->getId()], ['due_soon', $soon->getId()], ['overdue', $older->getId()], ['overdue', $late->getId()]],
            array_map(static fn (TaskQuestionDueEvent $event): array => [$event->kind, $event->question->id], $this->due),
        );
        self::assertSame('2026-12-03', $this->due[0]->today->format('Y-m-d'));
        self::assertSame(4, $this->marks());
        $marks = $this->em->getRepository(TaskQuestionReminderMark::class)->findBy(['kind' => TaskQuestionDueEvent::OVERDUE], ['dueOn' => 'ASC']);
        self::assertCount(2, $marks);
        self::assertSame($older->getId(), $marks[0]->getQuestion()->getId());
        self::assertSame('2026-11-25', $marks[0]->getDueOn()->format('Y-m-d'));
        self::assertSame(TaskQuestionDueEvent::OVERDUE, $marks[0]->getKind());
        self::assertSame(36, strlen($marks[0]->getId()));
        self::assertInstanceOf(DateTimeImmutable::class, $marks[0]->getSentAt());

        // A second run announces nothing more.
        self::assertSame(['due_soon' => 0, 'overdue' => 0], $this->reminder()->remind($today));
        self::assertCount(4, $this->due);

        // The next day: the due-soon question is due today (already reminded), it becomes overdue later.
        self::assertSame(['due_soon' => 1, 'overdue' => 1], $this->reminder()->remind(new DateTimeImmutable('2026-12-04'), 1, 1, 7));
        self::assertSame([['due_soon', $farOff->getId()], ['overdue', $now->getId()]], array_map(static fn (TaskQuestionDueEvent $event): array => [$event->kind, $event->question->id], [$this->due[4], $this->due[5]]));

        // A new due date reminds again.
        $this->dueOn($soon, '2026-12-08');
        self::assertSame(['due_soon' => 1, 'overdue' => 0], $this->reminder()->remind(new DateTimeImmutable('2026-12-07'), 1, 1, 0));
        self::assertNotContains($tooOld->getId(), array_map(static fn (TaskQuestionDueEvent $event): string => $event->question->id, $this->due));
    }

    public function testTheOptionsAreBoundedAndAnOverlappingRunAnnouncesNothingTwice(): void
    {
        $question = $this->dueOn($this->ask(), '2026-12-03');
        $second   = $this->ask();
        $today    = new DateTimeImmutable('2026-12-03');
        // Out-of-range values are clamped: before -5 → 0, after 0 → 1, lookback -1 → 0, limit 0 → 1.
        self::assertSame(['due_soon' => 1, 'overdue' => 0], $this->reminder()->remind($today, -5, 0, -1, 0, true));

        // Another run wrote the second marker between this run's read and its write: the unique key lets that run win.
        $this->dueOn($second, '2026-12-03');
        $connection = $this->em->getConnection();
        $dispatcher = new EventDispatcher();
        $announced  = [];
        $pair       = [$question->getId(), $second->getId()];
        $dispatcher->addListener(TaskBoardEvents::QUESTION_DUE, static function (TaskQuestionDueEvent $event) use ($connection, $pair, &$announced): void {
            $announced[] = $event->question->id;
            $other       = $event->question->id === $pair[0] ? $pair[1] : $pair[0];
            $connection->insert(TaskQuestionReminderMark::TABLE, ['id' => 'other-run', 'question_id' => $other, 'kind' => TaskQuestionDueEvent::DUE_SOON, 'due_on' => '2026-12-03', 'sent_at' => '2026-12-03 08:00:00']);
        });
        $reminder = new TaskQuestionReminder($this->em, $this->query(), $dispatcher);
        $this->em->clear();
        self::assertSame(['due_soon' => 1, 'overdue' => 0], $reminder->remind($today, 0, 1, 0));
        self::assertCount(1, $announced);
        self::assertSame(2, $this->marks());
    }

    public function testAListenerFailureIsLoggedAndNotRetried(): void
    {
        $this->dueOn($this->ask(), '2026-12-03');
        $later      = $this->ask();
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TaskBoardEvents::QUESTION_DUE, static function (): never {
            throw new RuntimeException('mail server down');
        });
        $logger = new class extends AbstractLogger {
            /** @var list<array{0: string, 1: array<mixed>}> */
            public array $errors = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'error') {
                    $this->errors[] = [(string) $message, $context];
                }
            }
        };
        $reminder = new TaskQuestionReminder($this->em, $this->query(), $dispatcher, new MockClock('2026-12-03 09:00:00'), $logger);
        $this->em->clear();
        self::assertSame(['due_soon' => 1, 'overdue' => 0], $reminder->remind(new DateTimeImmutable('2026-12-03')));
        self::assertCount(1, $logger->errors);
        self::assertSame(RuntimeException::class, $logger->errors[0][1]['exception_class']);
        self::assertSame(['due_soon' => 0, 'overdue' => 0], $reminder->remind(new DateTimeImmutable('2026-12-03')));
        self::assertSame(1, $this->marks());
        // Without a dispatcher the reminder is marked all the same.
        $this->dueOn($later, '2026-12-04');
        $this->em->clear();
        self::assertSame(['due_soon' => 1, 'overdue' => 0], (new TaskQuestionReminder($this->em, $this->query()))->remind(new DateTimeImmutable('2026-12-03')));
    }

    public function testTheCommand(): void
    {
        $today = new DateTimeImmutable('today');
        $this->dueOn($this->ask(), $today->format('Y-m-d'));
        $this->dueOn($this->ask(), $today->modify('-2 days')->format('Y-m-d'));
        $command = (new Application(self::$kernel ?? throw new RuntimeException('No kernel.')))->find('nowo:task-board:questions:remind');
        $tester  = new CommandTester($command);
        $this->em->clear();

        self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));
        self::assertStringContainsString('1 due-soon and 1 overdue reminders would be announced.', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['--before' => '0', '--after' => '1', '--lookback' => '3', '--limit' => '10']));
        self::assertStringContainsString('1 due-soon and 1 overdue reminders announced.', $tester->getDisplay());
        self::assertCount(2, $this->due);

        foreach ([['--before' => '366'], ['--after' => '0'], ['--lookback' => 'x'], ['--limit' => '501'], ['--limit' => '-1']] as $options) {
            self::assertSame(Command::INVALID, $tester->execute($options));
            self::assertStringContainsString('must be a whole number', $tester->getDisplay());
        }
    }

    public function testAWindowWithMoreQuestionsThanTheLimitIsWorkedThroughRunAfterRun(): void
    {
        $questions = [];
        for ($i = 0; $i < 3; ++$i) {
            $questions[] = $this->dueOn($this->ask(), '2026-12-03');
        }
        $today = new DateTimeImmutable('2026-12-03');
        self::assertSame(['due_soon' => 2, 'overdue' => 0], $this->reminder()->remind($today, 0, 1, 0, 2));
        self::assertSame(['due_soon' => 1, 'overdue' => 0], $this->reminder()->remind($today, 0, 1, 0, 2));
        self::assertSame(['due_soon' => 0, 'overdue' => 0], $this->reminder()->remind($today, 0, 1, 0, 2));
        $ids = array_map(static fn (TaskQuestion $question): string => $question->getId(), $questions);
        sort($ids);
        $announced = array_map(static fn (TaskQuestionDueEvent $event): string => $event->question->id, $this->due);
        sort($announced);
        self::assertSame($ids, $announced);
    }

    public function testTheMarkerEntity(): void
    {
        $question = $this->ask();
        $mark     = new TaskQuestionReminderMark('mark-1', $question, TaskQuestionDueEvent::DUE_SOON, new DateTimeImmutable('2026-12-03'), new DateTimeImmutable('2026-12-03 08:00:00'));
        self::assertSame('mark-1', $mark->getId());
        self::assertSame($question, $mark->getQuestion());
        self::assertSame(TaskQuestionDueEvent::DUE_SOON, $mark->getKind());
        self::assertSame('2026-12-03', $mark->getDueOn()->format('Y-m-d'));
        self::assertSame('08:00', $mark->getSentAt()->format('H:i'));
    }

    private function reminder(): TaskQuestionReminder
    {
        // A run of its own: it reads the due dates the test wrote (nothing kept from the asks).
        $this->em->clear();
        $reminder = self::getContainer()->get(TaskQuestionReminder::class);
        self::assertInstanceOf(TaskQuestionReminder::class, $reminder);

        return $reminder;
    }

    private function dueOn(TaskQuestion $question, string $date): TaskQuestion
    {
        $this->em->getConnection()->executeStatement('UPDATE ' . TaskQuestion::TABLE . ' SET due_on = ? WHERE id = ?', [$date, $question->getId()]);

        return $question;
    }

    private function marks(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . TaskQuestionReminderMark::TABLE);
    }
}
