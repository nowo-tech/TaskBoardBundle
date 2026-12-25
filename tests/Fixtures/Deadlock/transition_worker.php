<?php

declare(strict_types=1);

/*
 * Since 3.26.0 (Beacon minor B): a concurrent write through the real `TaskManager`, in its own process, kernel and
 * connection, with the scripted column transition policy (a column named "Limited" holds at most 2 tasks) and the
 * scripted required fields. It says "locked" on stdout while it holds the column's row, waits, then commits.
 *
 * Arguments: mode, then the mode's own. Modes:
 *  - move <task id> <column id> <wait>: TaskManager::moveToColumn() of the task; "locked" from inside the move, when the
 *    policy is asked under the locks (after the column's row lock and the re-read, before the write);
 *  - create <board id> <column id> <wait>: TaskManager::create() of a task in the column, "locked" the same way;
 *  - require <column id> <wait> <file> <json>: locks the column's row (as a write does first), says "locked", waits,
 *    writes `<json>` to `<file>` (the scripted required fields, by column name, that the other process reads), commits;
 *  - clear <task id> <column id> <field id> <wait>: locks the column's row, says "locked", waits, empties the task's
 *    custom field value (TaskCustomFieldManager::setField(null)), commits.
 * Then it prints "moved" / "created" / "done", or "refused:<code>" when the policy or the fields refused the write.
 */

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Service\TaskManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionPolicy;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$mode   = $argv[1];
$kernel = new FunctionalKernel(['column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements']);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$em        = $container->get('app.task_board_em');
assert($em instanceof EntityManagerInterface);
$manager = $container->get(TaskManager::class);
assert($manager instanceof TaskManager);
$say = static function (string $line): void {
    // Straight to the stream (no output buffer a kernel may have opened), so the test reads it now.
    fwrite(\STDOUT, $line);
    fflush(\STDOUT);
};

if ($mode === 'move' || $mode === 'create') {
    [, , $id, $columnId, $wait]          = $argv;
    ScriptedTransitionPolicy::$meanwhile = static function (ColumnTransition $transition) use ($say, $wait): void {
        if ($transition->locked) {
            $say("locked\n");
            usleep((int) $wait);
        }
    };

    try {
        if ($mode === 'move') {
            $task = $em->find(Task::class, $id);
            assert($task instanceof Task);
            $manager->moveToColumn($task, $columnId, $task->getCreator() ?? $task);
            $say('moved');
        } else {
            $board = $em->find(TaskBoard::class, $id);
            assert($board instanceof TaskBoard);
            $manager->create($board, new TaskFormData('From the other process', columnId: $columnId), $board->getCreator() ?? $board);
            $say('created');
        }
    } catch (ColumnTransitionRefusedException $refused) {
        $say('refused:' . $refused->decision->code);
    }
    $kernel->shutdown();

    exit(0);
}

$connection = $em->getConnection();
$connection->beginTransaction();
if ($mode === 'require') {
    [, , $columnId, $wait, $file, $json] = $argv;
    $connection->fetchOne('SELECT id FROM task_board_columns WHERE id = ? FOR UPDATE', [$columnId]);
    $say("locked\n");
    usleep((int) $wait);
    file_put_contents($file, $json);
} else {
    [, , $taskId, $columnId, $fieldId, $wait] = $argv;
    $connection->fetchOne('SELECT id FROM task_board_columns WHERE id = ? FOR UPDATE', [$columnId]);
    $say("locked\n");
    usleep((int) $wait);
    $task = $em->find(Task::class, $taskId);
    assert($task instanceof Task);
    $fields = $container->get(TaskCustomFieldManager::class);
    assert($fields instanceof TaskCustomFieldManager);
    $fields->setField($task, $fieldId, null, $task->getCreator() ?? $task);
}
$connection->commit();
$say('done');
$kernel->shutdown();
