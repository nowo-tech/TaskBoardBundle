<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Move;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Copy\TaskCopier;
use Nowo\TaskBoardBundle\Copy\TaskCopyOptions;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Service\TaskCommandsInterface;
use Nowo\TaskBoardBundle\Service\TaskManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionPolicy;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Throwable;

use function array_filter;
use function array_values;
use function bin2hex;
use function fgets;
use function is_file;
use function is_resource;
use function json_encode;
use function preg_match;
use function proc_close;
use function proc_open;
use function random_bytes;
use function stream_get_contents;
use function sys_get_temp_dir;
use function unlink;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Since 3.27.0 (Beacon minor B, S-3): the column transition is decided again under the write's locks, on the column as
 * committed. Two kinds of proof:
 *  - the query log (every platform): a create locks the column's row first and then counts and positions with plain reads
 *    (no locking read on the range its INSERT writes into: the MySQL/MariaDB rule), and a move reads the task's values
 *    under row locks by primary key only;
 *  - a real second connection (MySQL, MariaDB and PostgreSQL; skipped on SQLite, which serialises writers): two moves,
 *    or two creates (also through TaskCommandsInterface and a Duplicate, audit ZQC M2), into a column at its limit less
 *    one end with one write and one 409 `WIP_LIMIT`; a field required (or
 *    emptied) by another connection between the pre-check and the lock refuses the move with 422 and writes nothing.
 */
final class TransitionConcurrencyTest extends FunctionalTestCase
{
    /** How long the other process holds the column's row: the write under test is then waiting on that lock. */
    private const OTHER_WAIT = 1_000_000;

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements'];
        parent::setUp();
        ScriptedTransitionRequirements::reset();
        ScriptedTransitionPolicy::$asked     = [];
        ScriptedTransitionPolicy::$meanwhile = null;
        ScriptedTransitionPolicy::$limit     = 2;
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        parent::tearDown();
    }

    public function testACreateLocksTheColumnFirstAndNeverTakesALockingReadOnTheRangeItInsertsInto(): void
    {
        $board   = $this->board('Log', ['To do', 'Limited', 'Done']);
        $limited = $this->column($board, 1);

        $queries = $this->logged(fn () => $this->service(TaskManager::class)->create($board, new TaskFormData('New', columnId: $limited->getId()), $this->owner));

        $locking = array_values(array_filter($queries, static fn (array $query): bool => preg_match('/FOR UPDATE|FOR NO KEY UPDATE/i', $query['sql']) === 1 || (preg_match('/^SELECT .* FROM task_board_columns \w+ WHERE \w+\.id IN/', $query['sql']) === 1)));
        self::assertNotSame([], $locking);
        self::assertMatchesRegularExpression('/FROM task_board_columns/', $locking[0]['sql'], 'the column\'s row first');
        foreach ($queries as $query) {
            if (preg_match('/FOR UPDATE/i', $query['sql']) === 1) {
                self::assertDoesNotMatchRegularExpression('/FROM task_board_tasks \w+ WHERE .*column_id/', $query['sql'], 'no locking read on the column\'s range of tasks');
                self::assertDoesNotMatchRegularExpression('/FROM task_board_custom_field_values/', $query['sql']);
            }
        }
        $policy = array_values(array_filter(ScriptedTransitionPolicy::$asked, static fn (ColumnTransition $t): bool => $t->locked));
        self::assertCount(1, $policy, 'asked again under the lock');
        self::assertSame(0, $policy[0]->toTaskCount);
    }

    public function testADuplicateLocksTheColumnsAsTheFirstStatementOfItsUnit(): void
    {
        // CI on db751a7: the target's columns were lazy-loaded inside the unit, a plain read before the lock, so on MySQL
        // and MariaDB the copy counted the column as it was before the other write committed.
        $board   = $this->board('Log duplicate', ['To do', 'Limited', 'Done']);
        $limited = $this->column($board, 1);
        $source  = $this->task($board, 'Source', 0);
        $this->em->clear();
        $source = $this->reloaded($source);
        $copier = $this->service(TaskCopier::class);

        $queries = $this->logged(static fn () => $copier->copy($source, new TaskCopyOptions(columnId: $limited->getId(), subtasks: false, title: 'Copy'), $source->getCreator() ?? $source));

        $start = null;
        foreach ($queries as $index => $query) {
            if (preg_match('/START TRANSACTION|BEGIN/i', $query['sql']) === 1) {
                $start = $index;

                break;
            }
        }
        self::assertNotNull($start, 'the copy opens its unit');
        self::assertArrayHasKey($start + 1, $queries);
        self::assertMatchesRegularExpression('/^SELECT .* FROM task_board_columns \w+ WHERE \w+\.id IN/', $queries[$start + 1]['sql'], 'the column\'s row is the unit\'s first statement');
    }

    public function testAMoveReadsTheTaskValuesUnderRowLocksByIdOnly(): void
    {
        $board = $this->board('Values', ['To do', 'Doing', 'Done']);
        $doing = $this->column($board, 1);
        $task  = $this->task($board, 'T', 0);
        $field = $this->service(TaskCustomFieldManager::class)->define($this->owner, $board, null, 'Root cause', CustomFieldType::Text);
        $this->service(TaskCustomFieldManager::class)->setField($task, $field->getId(), 'Known', $this->owner);
        ScriptedTransitionRequirements::$fields = ['Doing' => [TransitionField::customField($field->getId())]];

        $queries = $this->logged(fn () => $this->service(TaskManager::class)->moveToColumn($task, $doing->getId(), $this->owner));

        $values = array_values(array_filter($queries, static fn (array $query): bool => preg_match('/FROM task_board_custom_field_values/', $query['sql']) === 1 && preg_match('/\.id IN \(/', $query['sql']) === 1));
        self::assertNotSame([], $values, 'the stored value is read again by id');
        self::assertSame([], $this->service(TaskCustomFieldManager::class)->lockedFilledFieldIds($task, []), 'no field: no read');
        if (!$this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::assertStringContainsString('FOR UPDATE', $values[0]['sql']);
        }
        self::assertSame($doing->getId(), $this->reloaded($task)->getColumn()?->getId());
    }

    public function testTwoMovesIntoAColumnAtItsLimitLessOneEndWithOneMoveAndOneWipLimit(): void
    {
        $this->requireRowLocks();
        $board   = $this->board('WIP moves', ['To do', 'Limited', 'Done']);
        $limited = $this->column($board, 1);
        $this->task($board, 'Already there', 1);
        $p = $this->task($board, 'P', 0, position: 0);
        $q = $this->task($board, 'Q', 0, position: 1);
        $this->em->clear();
        $q       = $this->reloaded($q);
        $manager = $this->service(TaskManager::class);

        [$failure, $other] = $this->withWorker(['move', $p->getId(), $limited->getId(), (string) self::OTHER_WAIT], static fn () => $manager->moveToColumn($q, $limited->getId(), $q->getCreator() ?? $q));

        self::assertSame('moved', $other, 'the first move went in');
        $this->assertWipLimit($failure);
        self::assertSame(2, $this->tasksIn($limited));
        self::assertSame('To do', $this->reloaded($q)->getColumn()?->getName(), 'nothing was written');
    }

    public function testTwoCreatesIntoAColumnAtItsLimitLessOneEndWithOneTaskAndOneWipLimit(): void
    {
        $this->requireRowLocks();
        $board   = $this->board('WIP creates', ['To do', 'Limited', 'Done']);
        $limited = $this->column($board, 1);
        $this->task($board, 'Already there', 1);
        $this->em->clear();
        $board = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $manager = $this->service(TaskManager::class);
        $creator = $board->getCreator() ?? $this->owner;

        [$failure, $other] = $this->withWorker(['create', $board->getId(), $limited->getId(), (string) self::OTHER_WAIT], static fn () => $manager->create($board, new TaskFormData('From this process', columnId: $limited->getId()), $creator));

        self::assertSame('created', $other, 'the first create went in');
        $this->assertWipLimit($failure);
        self::assertSame(2, $this->tasksIn($limited));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE title = ?', ['From this process']), 'nothing was written');
    }

    public function testTwoPortCreatesIntoAColumnAtItsLimitLessOneEndWithOneTaskAndOneWipLimit(): void
    {
        // Audit ZQC M2: TaskCommandsInterface::createTask() opens its unit and locks the column as its first statement,
        // so the count the create reads under that lock is as committed (REPEATABLE READ takes its snapshot at the
        // transaction's first plain read).
        $this->requireRowLocks();
        $board   = $this->board('WIP port creates', ['To do', 'Limited', 'Done']);
        $limited = $this->column($board, 1);
        $this->task($board, 'Already there', 1);
        $this->em->clear();
        $commands = $this->service(TaskCommandsInterface::class);
        $owner    = UserRef::ofId((string) $this->owner->getId());

        [$failure, $other] = $this->withWorker(['create', $board->getId(), $limited->getId(), (string) self::OTHER_WAIT], static fn () => $commands->createTask($owner, $board->getId(), new TaskFormData('From this process', columnId: $limited->getId())));

        self::assertSame('created', $other, 'the first create went in');
        $this->assertWipLimit($failure);
        self::assertSame(2, $this->tasksIn($limited));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE title = ?', ['From this process']), 'nothing was written');
    }

    public function testADuplicateIntoAColumnAtItsLimitLessOneRacingACreateEndsWithOneTaskAndOneWipLimit(): void
    {
        // Audit ZQC M2: TaskCopier::copyChecked() locks the columns its copies enter as its unit's first statement.
        $this->requireRowLocks();
        $board   = $this->board('WIP duplicates', ['To do', 'Limited', 'Done']);
        $limited = $this->column($board, 1);
        $this->task($board, 'Already there', 1);
        $source = $this->task($board, 'Source', 0);
        $this->em->clear();
        $source = $this->reloaded($source);
        $copier = $this->service(TaskCopier::class);
        $actor  = $source->getCreator() ?? $source;

        [$failure, $other] = $this->withWorker(['create', $board->getId(), $limited->getId(), (string) self::OTHER_WAIT], static fn () => $copier->copy($source, new TaskCopyOptions(columnId: $limited->getId(), subtasks: false, title: 'Copy'), $actor));

        self::assertSame('created', $other, 'the create went in');
        $this->assertWipLimit($failure);
        self::assertSame(2, $this->tasksIn($limited));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE title = ?', ['Copy']), 'nothing was copied');
    }

    public function testAFieldRequiredBetweenThePreCheckAndTheLockRefusesTheMoveWith422AndWritesNothing(): void
    {
        $this->requireRowLocks();
        $board = $this->board('Required meanwhile', ['To do', 'Doing', 'Done']);
        $doing = $this->column($board, 1);
        $task  = $this->task($board, 'T', 0);
        $this->em->clear();
        $task                                 = $this->reloaded($task);
        $file                                 = sys_get_temp_dir() . '/nowo-tb-requirements-' . bin2hex(random_bytes(6)) . '.json';
        ScriptedTransitionRequirements::$file = $file;
        $manager                              = $this->service(TaskManager::class);

        try {
            // The other connection holds the column, makes the reason required, then commits; this move passed its
            // pre-check (nothing required yet) and waits on the column's row.
            [$failure, $other] = $this->withWorker(['require', $doing->getId(), (string) self::OTHER_WAIT, $file, json_encode(['Doing' => [['kind' => 'reason', 'id' => 'reason']]], JSON_THROW_ON_ERROR)], static fn () => $manager->moveToColumn($task, $doing->getId(), $task->getCreator() ?? $task, null, TransitionInput::none()));
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }

        self::assertSame('done', $other);
        $this->assertFieldsRequired($failure, ['reason']);
        self::assertSame('To do', $this->reloaded($task)->getColumn()?->getName(), 'the task did not move');
        self::assertSame(0, $this->rows(TaskComment::class));
    }

    public function testAFieldEmptiedByAnotherConnectionBeforeTheLockRefusesTheMoveWith422AndWritesNothing(): void
    {
        $this->requireRowLocks();
        $board = $this->board('Emptied meanwhile', ['To do', 'Doing', 'Done']);
        $doing = $this->column($board, 1);
        $task  = $this->task($board, 'T', 0);
        $field = $this->service(TaskCustomFieldManager::class)->define($this->owner, $board, null, 'Root cause', CustomFieldType::Text);
        $this->service(TaskCustomFieldManager::class)->setField($task, $field->getId(), 'Known', $this->owner);
        ScriptedTransitionRequirements::$fields = ['Doing' => [TransitionField::customField($field->getId())]];
        $this->em->clear();
        $task    = $this->reloaded($task);
        $manager = $this->service(TaskManager::class);

        [$failure, $other] = $this->withWorker(['clear', $task->getId(), $doing->getId(), $field->getId(), (string) self::OTHER_WAIT], static fn () => $manager->moveToColumn($task, $doing->getId(), $task->getCreator() ?? $task));

        self::assertSame('done', $other);
        $this->assertFieldsRequired($failure, [$field->getId()]);
        self::assertSame('To do', $this->reloaded($task)->getColumn()?->getName(), 'the task did not move');
        self::assertSame(0, $this->rows(TaskCustomFieldValue::class), 'the value stays empty');
    }

    private function assertWipLimit(?Throwable $failure): void
    {
        self::assertInstanceOf(ColumnTransitionRefusedException::class, $failure, (string) $failure?->getMessage());
        self::assertSame(ColumnTransitionDecision::CODE_WIP_LIMIT, $failure->decision->code);
        $refusal = TaskApiRefusal::transitionRefused($failure);
        self::assertSame(409, $refusal->status);
        self::assertSame(['limit' => 2], $refusal->extra);
    }

    /**
     * @param list<string> $ids
     */
    private function assertFieldsRequired(?Throwable $failure, array $ids): void
    {
        self::assertInstanceOf(ColumnTransitionRefusedException::class, $failure, (string) $failure?->getMessage());
        self::assertTrue($failure->decision->requiresFields());
        $refusal = TaskApiRefusal::transitionRefused($failure);
        self::assertSame(422, $refusal->status);
        self::assertSame(ColumnTransitionDecision::CODE_FIELDS_REQUIRED, $refusal->ecode);
        $found = [];
        foreach ($failure->missingFields() as $field) {
            $found[] = $field->id;
        }
        self::assertSame($ids, $found);
    }

    private function column(TaskBoard $board, int $index): BoardColumn
    {
        $column = $board->getColumns()->get($index);
        self::assertInstanceOf(BoardColumn::class, $column);

        return $column;
    }

    private function reloaded(Task $task): Task
    {
        $found = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $found);
        $this->em->refresh($found);

        return $found;
    }

    private function tasksIn(BoardColumn $column): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks WHERE column_id = ?', [$column->getId()]);
    }

    /**
     * @param class-string $class
     */
    private function rows(string $class): int
    {
        return $this->em->getRepository($class)->count([]);
    }

    private function requireRowLocks(): void
    {
        if ($this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('SQLite serialises writers: there is no second connection to race.');
        }
    }

    /**
     * Runs `tests/Fixtures/Deadlock/transition_worker.php` (it holds the column, then writes through its own kernel) while
     * `$write` runs here.
     *
     * @param list<string> $args
     * @param callable(): mixed $write
     *
     * @return array{0: Throwable|null, 1: string} the write's failure, and what the worker printed
     */
    private function withWorker(array $args, callable $write): array
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/../../Fixtures/Deadlock/transition_worker.php', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertTrue(is_resource($process));
        // Never read its stderr before it ends: that read would wait for the other process to finish.
        self::assertSame("locked\n", fgets($pipes[1]), 'the other process holds the column');
        $failure = null;

        try {
            $write();
        } catch (Throwable $exception) {
            $failure = $exception;
        }
        $other  = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);

        return [$failure, $other];
    }

    /**
     * @param callable(): mixed $write
     *
     * @return list<array{sql: string}>
     */
    private function logged(callable $write): array
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $holder->reset();
        $write();
        $queries = [];
        foreach ($holder->getData() as $connectionQueries) {
            foreach ($connectionQueries as $query) {
                $queries[] = ['sql' => (string) $query['sql']];
            }
        }

        return $queries;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
