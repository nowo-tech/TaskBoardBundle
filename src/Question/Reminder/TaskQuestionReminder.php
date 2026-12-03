<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Question\Reminder;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskQuestionDueEvent;
use Nowo\TaskBoardBundle\Question\Reminder\Entity\TaskQuestionReminderMark;
use Nowo\TaskBoardBundle\Question\TaskQuestionQuery;
use Nowo\TaskBoardBundle\Question\TaskQuestionSnapshot;
use Nowo\TaskBoardBundle\ValueObject\Uuid;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function array_chunk;
use function array_map;
use function in_array;
use function is_string;
use function max;
use function min;

/**
 * Since 3.17.0 (Beacon spec 242 T004, FR-005, `task_questions.reminders.enabled`): the reminders of open questions with a
 * due date — `due_soon` when the due date is at most `$before` days away (today included), `overdue` once it is `$after`
 * days past (looking back `$lookbackDays` more days, so a missed run still reminds). Each question, kind and due date is
 * announced once ({@see TaskBoardEvents::QUESTION_DUE}): the marker row is written first, in its own statement (a savepoint
 * inside a caller's transaction), and its unique constraint lets one of two overlapping runs win; a new due date reminds
 * again. Questions on archived or trashed tasks and boards are skipped ({@see TaskQuestionQuery::openDueBetween()}).
 *
 * At most once: a listener's failure is logged (class only), never retried. Stateless (FrankenPHP worker mode).
 */
final readonly class TaskQuestionReminder
{
    /** The largest day count of an option. */
    public const MAX_DAYS = 365;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskQuestionQuery $query,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ClockInterface $clock = new NativeClock(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param int $before days before the due date (0 – 365): `due_soon` for a due date from today to today + `$before`
     * @param int $after days after the due date (1 – 365): `overdue` for a due date `$after` days ago or earlier
     * @param int $lookbackDays how much further back `overdue` looks (0 – 365)
     * @param int $limit the most questions of each kind one run reads (1 – 500)
     * @param bool $dryRun count, write and announce nothing
     *
     * @return array{due_soon: int, overdue: int} the reminders announced (or that would be)
     */
    public function remind(DateTimeImmutable $today, int $before = 1, int $after = 1, int $lookbackDays = 7, int $limit = 500, bool $dryRun = false): array
    {
        $day    = $today->setTime(0, 0);
        $before = max(0, min($before, self::MAX_DAYS));
        $after  = max(1, min($after, self::MAX_DAYS));
        $back   = max(0, min($lookbackDays, self::MAX_DAYS));
        $limit  = max(1, min($limit, 500));
        $last   = $day->modify('-' . $after . ' days');

        $result = [
            TaskQuestionDueEvent::DUE_SOON => $this->run(TaskQuestionDueEvent::DUE_SOON, $day, $day->modify('+' . $before . ' days'), $day, $limit, $dryRun),
            TaskQuestionDueEvent::OVERDUE  => $this->run(TaskQuestionDueEvent::OVERDUE, $last->modify('-' . $back . ' days'), $last, $day, $limit, $dryRun),
        ];
        $this->logger->info('TaskBoard question reminders', ['bundle' => 'nowo_task_board', 'due_soon' => $result[TaskQuestionDueEvent::DUE_SOON], 'overdue' => $result[TaskQuestionDueEvent::OVERDUE], 'dry_run' => $dryRun]);

        return $result;
    }

    private function run(string $kind, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $today, int $limit, bool $dryRun): int
    {
        $questions = $this->query->openDueBetween($from, $to, $limit);
        $sent      = $this->marked($kind, array_map(static fn (TaskQuestionSnapshot $question): string => $question->id, $questions));
        $count     = 0;
        foreach ($questions as $question) {
            $dueOn = $question->dueOn;
            if (!$dueOn instanceof DateTimeImmutable || in_array($question->id . '|' . $dueOn->format('Y-m-d'), $sent, true)) {
                continue;
            }
            if (!$dryRun) {
                if (!$this->mark($question, $kind, $dueOn)) {
                    // Another run wrote the marker first: it announces this one.
                    continue;
                }
                $this->announce(new TaskQuestionDueEvent($kind, $question, $today));
            }
            ++$count;
        }

        return $count;
    }

    /**
     * The markers of these questions for the kind, as `question id|due date` (ids compared exactly, REQ-SEC-006).
     *
     * @param list<string> $questionIds
     *
     * @return list<string>
     */
    private function marked(string $kind, array $questionIds): array
    {
        $keys = [];
        foreach (array_chunk($questionIds, TaskQuestionQuery::CHUNK) as $chunk) {
            /** @var list<array{questionId: mixed, dueOn: mixed}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(m.question) AS questionId', 'm.dueOn AS dueOn')
                ->from(TaskQuestionReminderMark::class, 'm')
                ->where('m.kind = :kind')
                ->andWhere('m.question IN (:questions)')
                ->setParameter('kind', $kind)
                ->setParameter('questions', $chunk)
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as $row) {
                if (is_string($row['questionId']) && in_array($row['questionId'], $chunk, true) && $row['dueOn'] instanceof DateTimeImmutable) {
                    $keys[] = $row['questionId'] . '|' . $row['dueOn']->format('Y-m-d');
                }
            }
        }

        return $keys;
    }

    /** Writes the marker; false when one with the same question, kind and due date exists (another run won). */
    private function mark(TaskQuestionSnapshot $question, string $kind, DateTimeImmutable $dueOn): bool
    {
        $connection = $this->entityManager->getConnection();
        $now        = $this->clock->now();
        try {
            TaskBoardSavepoint::write($this->entityManager, static fn (): int|string => $connection->insert(
                TaskQuestionReminderMark::TABLE,
                ['id' => Uuid::generate()->toString(), 'question_id' => $question->id, 'kind' => $kind, 'due_on' => $dueOn, 'sent_at' => $now],
                ['due_on' => Types::DATE_IMMUTABLE, 'sent_at' => Types::DATETIME_IMMUTABLE],
            ));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function announce(TaskQuestionDueEvent $event): void
    {
        try {
            $this->eventDispatcher?->dispatch($event, TaskBoardEvents::QUESTION_DUE);
        } catch (Throwable $failure) {
            // The marker is written: the reminder is not announced twice. The host's failure is logged by class only.
            $this->logger->error('TaskBoard question reminder: the QUESTION_DUE listener failed.', ['bundle' => 'nowo_task_board', 'question_id' => $event->question->id, 'kind' => $event->kind, 'exception_class' => $failure::class]);
        }
    }
}
