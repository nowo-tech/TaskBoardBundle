<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Nowo\TaskBoardBundle\Service\TaskTimeLogger;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use Nowo\TaskBoardBundle\ValueObject\Uuid;
use Nowo\TimeTrackBundle\Event\TimeEntryVoidedEvent;
use PHPUnit\Framework\Attributes\Group;

use function array_map;
use function class_exists;
use function date;
use function fgets;
use function file_get_contents;
use function proc_close;
use function proc_open;
use function sort;
use function stream_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;
use function usleep;

use const PHP_BINARY;

/**
 * Since 3.9.0 (REQ-RUNTIME-003): concurrent writers on the time of one task, each in its own process and connection,
 * released together after a third connection held the row they wait on.
 *
 * - Two TimeTrack changes of different entries on one task: both deltas land (no lost update).
 * - The same TimeTrack void applied twice at once: the total moves once (the ledger row under the task's lock).
 * - Two voids of one manual entry at once: exactly one changes it (one history row), the other finds it voided.
 *
 * They run on MySQL 8.4 / 9, MariaDB 11.4 and PostgreSQL 16 (TASK_BOARD_TEST_DATABASE_URL); SQLite has one connection.
 */
#[Group('database')]
final class TimeRaceTest extends FunctionalTestCase
{
    private ?Connection $holder = null;

    protected function setUp(): void
    {
        if (!class_exists(TimeEntryVoidedEvent::class)) {
            self::markTestSkipped('nowo-tech/time-track-bundle >= 2.5 is not installed.');
        }
        parent::setUp();
        if ($this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Two connections need a database server (TASK_BOARD_TEST_DATABASE_URL: MySQL, MariaDB, PostgreSQL).');
        }
    }

    protected function tearDown(): void
    {
        $this->holder?->close();
        $this->holder = null;
        parent::tearDown();
    }

    public function testConcurrentChangesOfTwoEntriesBothLand(): void
    {
        $task = $this->task($this->board(), 'Shared');
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET total_time_seconds = 1000 WHERE id = ?', [$task->getId()]);

        $results = $this->race('SELECT id FROM task_board_tasks WHERE id = ? FOR UPDATE', $task->getId(), [
            ['follow', Uuid::generate()->toString(), $task->getId(), '300', $task->getId(), '0'],
            ['follow', Uuid::generate()->toString(), $task->getId(), '0', $task->getId(), '400'],
        ]);

        self::assertSame(['moved', 'moved'], $results);
        self::assertSame(900, (int) $this->em->getConnection()->fetchOne('SELECT total_time_seconds FROM task_board_tasks WHERE id = ?', [$task->getId()]), '1000 + 300 - 400');
    }

    public function testTheSameVoidAppliedTwiceAtOnceMovesTheTotalOnce(): void
    {
        $task  = $this->task($this->board(), 'Shared');
        $entry = Uuid::generate()->toString();
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET total_time_seconds = 1000 WHERE id = ?', [$task->getId()]);

        $results = $this->race('SELECT id FROM task_board_tasks WHERE id = ? FOR UPDATE', $task->getId(), [
            ['follow', $entry, $task->getId(), '0', $task->getId(), '600'],
            ['follow', $entry, $task->getId(), '0', $task->getId(), '600'],
        ]);

        self::assertSame(['moved', 'unchanged'], $results);
        self::assertSame(400, (int) $this->em->getConnection()->fetchOne('SELECT total_time_seconds FROM task_board_tasks WHERE id = ?', [$task->getId()]));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_time_track_counts WHERE entry_id = ?', [$entry]));
    }

    /** Since 3.9.1 (audit ZFT-L1): a void and an unvoid of the same second handled at once leave what TimeTrack holds. */
    public function testAVoidAndAnUnvoidHandledAtOnceLeaveTheEntryCounted(): void
    {
        $task  = $this->task($this->board(), 'P1');
        $entry = Uuid::generate()->toString();
        $this->ledger($entry, $task->getId(), 600, 1000);
        // TimeTrack: voided, then unvoided in the same second; both committed.
        $state = [$task->getId(), '600', '0', date('Y-m-d H:i:s')];

        $results = $this->race('SELECT id FROM task_board_tasks WHERE id = ? FOR UPDATE', $task->getId(), [
            ['reconcile', $entry, $task->getId(), '0', $task->getId(), '600', '0', ...$state],
            ['reconcile', $entry, $task->getId(), '600', $task->getId(), '0', '0', ...$state],
        ]);

        self::assertSame(['unchanged', 'unchanged'], $results);
        self::assertSame(1000, $this->totalOf($task->getId()));
    }

    /** Since 3.9.1 (audit ZFT-L2): a void and the entry's TIMER_STOP handled at once never take off uncounted time. */
    public function testAVoidAndItsTimerStopHandledAtOnceCountNothing(): void
    {
        $task  = $this->task($this->board(), 'P2');
        $entry = Uuid::generate()->toString();
        $this->ledger(null, $task->getId(), 0, 400);
        $state = [$task->getId(), '600', '1', date('Y-m-d H:i:s')];

        $results = $this->race('SELECT id FROM task_board_tasks WHERE id = ? FOR UPDATE', $task->getId(), [
            ['reconcile', $entry, $task->getId(), '0', $task->getId(), '600', '0', ...$state],
            ['reconcile', $entry, $task->getId(), '600', $task->getId(), '0', '1', ...$state],
        ]);

        self::assertSame(['unchanged', 'unchanged'], $results);
        self::assertSame(400, $this->totalOf($task->getId()));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_time_track_counts WHERE entry_id = ?', [$entry]));
    }

    /** Since 3.9.1: a correction to another task and a void handled at once: the entry counts nowhere, once. */
    public function testACorrectionAndAVoidHandledAtOnceEndAtTimeTracksState(): void
    {
        $board = $this->board();
        $from  = $this->task($board, 'From');
        $to    = $this->task($board, 'To');
        $entry = Uuid::generate()->toString();
        $this->ledger($entry, $from->getId(), 600, 1000);
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET total_time_seconds = 200 WHERE id = ?', [$to->getId()]);
        // TimeTrack: voided on "From", then corrected to "To" (still voided).
        $state = [$to->getId(), '900', '1', date('Y-m-d H:i:s')];

        $results = $this->race('SELECT id FROM task_board_tasks WHERE id = ? FOR UPDATE', $from->getId(), [
            ['reconcile', $entry, $from->getId(), '0', $from->getId(), '600', '0', ...$state],
            ['reconcile', $entry, $to->getId(), '0', $from->getId(), '0', '0', ...$state],
        ]);

        self::assertSame(['moved', 'unchanged'], $results);
        self::assertSame([400, 200], [$this->totalOf($from->getId()), $this->totalOf($to->getId())]);
    }

    public function testTwoVoidsOfOneManualEntryAtOnceChangeItOnce(): void
    {
        $task   = $this->task($this->board(), 'Manual');
        $logger = self::getContainer()->get(TaskTimeLogger::class);
        self::assertInstanceOf(TaskTimeLogger::class, $logger);
        $entry = $logger->log($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'));
        $owner = (string) $this->owner->getId();

        $results = $this->race('SELECT id FROM task_board_task_time_entries WHERE id = ? FOR UPDATE', $entry->getId(), [
            ['void', $task->getId(), $entry->getId(), $owner],
            ['void', $task->getId(), $entry->getId(), $owner],
        ]);

        self::assertSame(['done', 'done'], $results);
        $connection = $this->em->getConnection();
        self::assertSame(1, (int) $connection->fetchOne("SELECT COUNT(*) FROM task_board_task_change_history WHERE task_id = ? AND change_type = 'time_voided'", [$task->getId()]), 'one void recorded');
        self::assertNotNull($connection->fetchOne('SELECT voided_at FROM task_board_task_time_entries WHERE id = ?', [$entry->getId()]));
    }

    /**
     * An old ledger epoch, the task's total and (with an entry) the entry's ledger row: what it counts on the task.
     */
    private function ledger(?string $entryId, string $taskId, int $seconds, int $total): void
    {
        $connection = $this->em->getConnection();
        $connection->insert('task_board_time_track_counts', ['entry_id' => TaskTimeTrackTotals::EPOCH_ENTRY, 'task_id' => null, 'seconds' => 0, 'applied_at' => '2026-01-01 00:00:00']);
        if ($entryId !== null) {
            $connection->insert('task_board_time_track_counts', ['entry_id' => $entryId, 'task_id' => $taskId, 'seconds' => $seconds, 'applied_at' => '2026-11-29 10:00:00']);
        }
        $connection->executeStatement('UPDATE task_board_tasks SET total_time_seconds = ? WHERE id = ?', [$total, $taskId]);
    }

    private function totalOf(string $taskId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT total_time_seconds FROM task_board_tasks WHERE id = ?', [$taskId]);
    }

    /**
     * Holds the row with a third connection, starts the workers (they block on it), then commits; returns each worker's
     * last line, sorted.
     *
     * @param list<list<string>> $workers
     *
     * @return list<string>
     */
    private function race(string $lockSql, string $id, array $workers): array
    {
        $this->holder ??= DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql']))->parse(FunctionalKernel::databaseUrl()));
        $this->holder->beginTransaction();
        $this->holder->fetchOne($lockSql, [$id]);

        $processes = [];
        foreach ($workers as $arguments) {
            // Stderr to a file: a pipe nobody reads would block a talkative worker, and reading it waits for the end.
            $errors  = (string) tempnam(sys_get_temp_dir(), 'tb-race-');
            $process = proc_open([PHP_BINARY, __DIR__ . '/time-race-worker.php', ...$arguments], [1 => ['pipe', 'w'], 2 => ['file', $errors, 'w']], $pipes);
            self::assertIsResource($process);
            $processes[] = [$process, $pipes, $errors];
        }
        foreach ($processes as [, $pipes, $errors]) {
            $line = trim((string) fgets($pipes[1]));
            if ($line !== 'ready') {
                $this->holder->rollBack();
                self::fail('A worker did not start: ' . $line . file_get_contents($errors));
            }
        }
        // Both workers are now (or soon) waiting on the held row.
        usleep(500_000);
        $this->holder->commit();

        $results = array_map(static function (array $running): string {
            [$process, $pipes, $file] = $running;
            $output                   = trim((string) stream_get_contents($pipes[1]));
            $status                   = proc_close($process);
            $errors                   = (string) file_get_contents($file);
            unlink($file);
            self::assertSame(0, $status, $output . $errors);

            return $output;
        }, $processes);
        sort($results);

        return $results;
    }
}
