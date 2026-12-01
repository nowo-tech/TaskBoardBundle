<?php

declare(strict_types=1);

/*
 * Since 3.9.0 (REQ-RUNTIME-003): one side of TimeRaceTest, in its own process, kernel and connection.
 * argv: mode, then
 * - follow <entryId> <taskId> <seconds> <beforeTaskId> <beforeSeconds>: TaskTimeTrackTotals::follow();
 * - void <taskId> <entryId> <userId>: TaskTimeVoidService::void() as that user;
 * - since 3.9.1, reconcile <entryId> <taskId> <seconds> <beforeTaskId> <beforeSeconds> <newEntry 0|1> <stateTaskId>
 *   <stateSeconds> <stateVoided 0|1> <stateCreatedAt>: TaskTimeTrackTotals::follow() with TimeTrack's current state.
 * Prints "ready" once the kernel is booted, then "moved" / "unchanged" (follow, reconcile) or "done" (void).
 */

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;
use Nowo\TaskBoardBundle\Service\TimeTrackEntryState;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeTrackEntryStates;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$mode   = $argv[1];
$kernel = new FunctionalKernel();
$kernel->boot();
$container = $kernel->getContainer();
echo "ready\n";

if ($mode === 'follow') {
    [, , $entryId, $taskId, $seconds, $beforeTaskId, $beforeSeconds] = $argv;
    $totals                                                          = $container->get(TaskTimeTrackTotals::class);
    echo $totals->follow($entryId, $taskId, (int) $seconds, $beforeTaskId, (int) $beforeSeconds) ? "moved\n" : "unchanged\n";
} elseif ($mode === 'reconcile') {
    [, , $entryId, $taskId, $seconds, $beforeTaskId, $beforeSeconds, $newEntry, $stateTaskId, $stateSeconds, $stateVoided, $stateCreatedAt] = $argv;
    $states                                                                                                                                 = new ScriptedTimeTrackEntryStates();
    $states->set($entryId, new TimeTrackEntryState($stateTaskId, (int) $stateSeconds, $stateVoided === '1', new DateTimeImmutable($stateCreatedAt)));
    $totals = new TaskTimeTrackTotals($container->get('app.task_board_em'), null, $states);
    echo $totals->follow($entryId, $taskId, (int) $seconds, $beforeTaskId, (int) $beforeSeconds, null, $newEntry === '1') ? "moved\n" : "unchanged\n";
} else {
    [, , $taskId, $entryId, $userId] = $argv;
    $em                              = $container->get('app.task_board_em');
    $task                            = $em->find(Task::class, $taskId);
    $user                            = $em->find(AppUser::class, (int) $userId);
    $container->get(TaskTimeVoidService::class)->void($task, $entryId, $user, 'race ' . getmypid());
    echo "done\n";
}
$kernel->shutdown();
