<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Sync\Status\UnmatchedColumnsCleaner;
use ReflectionMethod;
use Throwable;

use function array_filter;
use function fgets;
use function file_get_contents;
use function is_scalar;
use function json_encode;
use function proc_close;
use function proc_open;
use function stream_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Since 1.28.0 (audit HI-M1): a task written while a column is being deleted never loses its column. A second connection
 * writes at the moment between the cleaner's lock and its count. On PostgreSQL a no-op `UPDATE` did not stop it, so the
 * delete's `ON DELETE SET NULL` emptied the task's column.
 */
final class UnmatchedColumnsRaceTest extends SyncPeopleFunctionalTestCase
{
    public function testAMoveWhileTheColumnIsDeletedIsRefusedAndTheTaskKeepsItsColumn(): void
    {
        [$other, $spare, $taskId, $writer] = $this->scene();
        $tasks                             = $this->em->getClassMetadata(Task::class);
        $refused                           = false;
        HookedConnection::$beforeCount     = static function () use ($writer, $tasks, $spare, $taskId, &$refused): void {
            try {
                $writer->executeStatement('UPDATE ' . $tasks->getTableName() . ' SET column_id = ? WHERE id = ?', [$spare->getId(), $taskId]);
            } catch (Throwable) {
                $refused = true;
            }
        };

        self::assertTrue($this->delete($spare));
        self::assertTrue($refused, 'the writer waits on the lock');
        self::assertSame($other->getId(), $writer->fetchOne('SELECT column_id FROM ' . $tasks->getTableName() . ' WHERE id = ?', [$taskId]));
        self::assertSame(0, (int) $writer->fetchOne('SELECT COUNT(*) FROM ' . $tasks->getTableName() . ' WHERE column_id IS NULL'));
    }

    public function testAnInsertWhileTheColumnIsDeletedIsRefused(): void
    {
        [, $spare, $taskId, $writer]   = $this->scene();
        $tasks                         = $this->em->getClassMetadata(Task::class);
        $refused                       = false;
        HookedConnection::$beforeCount = static function () use ($writer, $tasks, $spare, $taskId, &$refused): void {
            $row = $writer->fetchAssociative('SELECT * FROM ' . $tasks->getTableName() . ' WHERE id = ?', [$taskId]);
            self::assertIsArray($row);
            $row['id']        = 'race-task';
            $row['column_id'] = $spare->getId();

            try {
                $writer->insert($tasks->getTableName(), $row);
            } catch (Throwable) {
                $refused = true;
            }
        };

        self::assertTrue($this->delete($spare));
        self::assertTrue($refused);
        self::assertSame(0, (int) $writer->fetchOne('SELECT COUNT(*) FROM ' . $tasks->getTableName() . ' WHERE column_id IS NULL'));
    }

    public function testAWriterAlreadyOpenWinsAndTheColumnStays(): void
    {
        [, $spare, $taskId, $writer] = $this->scene();
        $tasks                       = $this->em->getClassMetadata(Task::class);
        $writer->beginTransaction();
        $writer->executeStatement('UPDATE ' . $tasks->getTableName() . ' SET column_id = ? WHERE id = ?', [$spare->getId(), $taskId]);

        $failed = false;

        try {
            $this->delete($spare);
        } catch (Throwable) {
            // The lock wait timed out: the cleaner reports the column as kept.
            $failed = true;
        }
        $writer->commit();

        self::assertTrue($failed);
        self::assertSame($spare->getId(), $writer->fetchOne('SELECT column_id FROM ' . $tasks->getTableName() . ' WHERE id = ?', [$taskId]));
    }

    /**
     * Since 3.34.0 (audit ZRO-v2-M1): a writer whose wait outlasts the cleaner's commit (its own process, a 20 s lock wait)
     * is refused by the foreign key once the column is gone, and the task keeps its column. On MySQL 9.7 with the
     * live-order index listed ahead of the column's foreign-key index the key was not checked at all: the move went
     * through at once, to a column about to be deleted.
     */
    public function testAMoveThatWaitsPastTheDeleteIsRefusedByTheForeignKey(): void
    {
        $this->assertALateWriterIsRefused('move');
    }

    public function testAnInsertThatWaitsPastTheDeleteIsRefusedByTheForeignKey(): void
    {
        $this->assertALateWriterIsRefused('insert');
    }

    private function assertALateWriterIsRefused(string $mode): void
    {
        [$other, $spare, $taskId]      = $this->scene();
        $tasks                         = $this->em->getClassMetadata(Task::class)->getTableName();
        $worker                        = null;
        HookedConnection::$beforeCount = function () use ($mode, $tasks, $spare, $taskId, &$worker): void {
            $params  = array_filter($this->em->getConnection()->getParams(), is_scalar(...));
            $errors  = (string) tempnam(sys_get_temp_dir(), 'tb-column-race-');
            $args    = [PHP_BINARY, __DIR__ . '/column-race-worker.php', json_encode($params, JSON_THROW_ON_ERROR), $mode, $tasks, $taskId, (string) $spare->getId()];
            $process = proc_open($args, [1 => ['pipe', 'w'], 2 => ['file', $errors, 'w']], $pipes);
            self::assertIsResource($process);
            self::assertSame('ready', trim((string) fgets($pipes[1])), (string) file_get_contents($errors));
            $worker = [$process, $pipes[1], $errors];
            // The worker's write is now waiting on the column row the cleaner holds.
            usleep(500_000);
        };

        $deleted = $this->delete($spare);
        self::assertIsArray($worker);
        [$process, $out, $errors] = $worker;
        $result                   = trim((string) stream_get_contents($out));
        proc_close($process);

        self::assertTrue($deleted, 'the column is deleted: no write got in before the count');
        self::assertSame('refused', $result, (string) file_get_contents($errors));
        $db = $this->em->getConnection();
        self::assertSame($other->getId(), $db->fetchOne('SELECT column_id FROM ' . $tasks . ' WHERE id = ?', [$taskId]));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM ' . $tasks . ' WHERE column_id IS NULL OR column_id NOT IN (SELECT id FROM ' . $this->em->getClassMetadata(BoardColumn::class)->getTableName() . ')'));
    }

    /**
     * @return array{0: BoardColumn, 1: BoardColumn, 2: string, 3: Connection}
     */
    private function scene(): array
    {
        $platform = $this->em->getConnection()->getDatabasePlatform();
        if ($platform instanceof SQLitePlatform) {
            self::markTestSkipped('One writer at a time: there is no second connection to race with.');
        }
        $board   = $this->boardWithColumns('Other', 'Spare');
        $columns = [];
        foreach ($board->getColumns() as $column) {
            $columns[$column->getName()] = $column;
        }
        $task = new Task(board: $board, title: 'Moved', creator: $this->owner, column: $columns['Other']);
        $this->em->persist($task);
        $this->em->flush();

        return [$columns['Other'], $columns['Spare'], $task->getId(), $this->connection(Connection::class)];
    }

    private function delete(BoardColumn $column): bool
    {
        $hooked = $this->connection(HookedConnection::class);
        $em     = new class($this->em, $hooked) extends EntityManagerDecorator {
            public function __construct(EntityManagerInterface $wrapped, private readonly Connection $hooked)
            {
                parent::__construct($wrapped);
            }

            public function getConnection(): Connection
            {
                return $this->hooked;
            }
        };
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);

        return (bool) (new ReflectionMethod(UnmatchedColumnsCleaner::class, 'deleteIfEmpty'))->invoke(new UnmatchedColumnsCleaner($em, $checker), $column);
    }

    /**
     * @param class-string<Connection> $class
     */
    private function connection(string $class): Connection
    {
        $main       = $this->em->getConnection();
        $params     = $main->getParams();
        $connection = DriverManager::getConnection(['wrapperClass' => $class] + $params);
        $connection->executeStatement($main->getDatabasePlatform() instanceof AbstractMySQLPlatform ? 'SET SESSION innodb_lock_wait_timeout = 1' : "SET lock_timeout = '500ms'");

        return $connection;
    }
}
