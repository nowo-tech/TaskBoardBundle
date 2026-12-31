<?php

declare(strict_types=1);

/*
 * Since 3.35.1 (MySQL / PostgreSQL): a task moved to another board by the real `TaskMover`, in its own process and
 * kernel, inside a transaction it holds open while the test writes.
 *
 * Arguments: mode, task id, target board id, wait (microseconds). Modes:
 *  - moved:  the move is written, says "locked", waits, and commits;
 *  - boards: the move holds its first locks (both boards), says "locked", waits, then moves the task and commits.
 * It says "started" before its first lock, and ends with the Unix time just before the commit, or "conflict" when the
 * database chose it as the victim of a deadlock (nothing written).
 */

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Doctrine\LockConflict;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Move\MoveBoardLock;
use Nowo\TaskBoardBundle\Move\TaskMovePlan;
use Nowo\TaskBoardBundle\Move\TaskMovePlanner;
use Nowo\TaskBoardBundle\Move\TaskMover;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

[, $mode, $taskId, $boardId, $wait] = $argv;
$kernel                             = new FunctionalKernel();
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$em        = $container->get('app.task_board_em');
assert($em instanceof EntityManagerInterface);
$mover = $container->get(TaskMover::class);
assert($mover instanceof TaskMover);
$planner = $container->get(TaskMovePlanner::class);
assert($planner instanceof TaskMovePlanner);
$task   = $em->find(Task::class, $taskId);
$target = $em->find(TaskBoard::class, $boardId);
assert($task instanceof Task && $target instanceof TaskBoard);
$actor = $task->getCreator() ?? $task;
$move  = static fn (): TaskMovePlan => $mover->move($task, $target, [], $planner->plan($task, $target, [], $actor)->fingerprint, $actor);
$hold  = static function () use ($wait): void {
    // Straight to the stream (no output buffer a kernel may have opened), so the test reads it now.
    fwrite(\STDOUT, "locked\n");
    fflush(\STDOUT);
    usleep((int) $wait);
};

$connection = $em->getConnection();
fwrite(\STDOUT, "started\n");
fflush(\STDOUT);
$connection->beginTransaction();
try {
    if ($mode === 'boards') {
        MoveBoardLock::lockLive($em, [$task->getBoard()->getId(), $boardId]);
        $hold();
        $move();
    } else {
        $move();
        $hold();
    }
} catch (Throwable $failure) {
    if (!LockConflict::is($failure)) {
        throw $failure;
    }
    fwrite(\STDOUT, 'conflict');

    exit(0);
}
fwrite(\STDOUT, (string) microtime(true));
$connection->commit();
$kernel->shutdown();
