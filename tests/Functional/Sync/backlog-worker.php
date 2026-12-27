<?php

declare(strict_types=1);

/*
 * Since 3.31.0 (ClickUp P1): one of several processes writing one connection's backlog. argv: database URL, mode
 * (`defer` or `advance`), connection id, worker name, rounds.
 * - defer: writes the same 20 rows every round; prints how many this process inserted.
 * - advance: moves the time fallback's cursor by compare-and-set; prints `from>to` for each move it won.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRow;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

[$script, $url, $mode, $connectionId, $worker, $rounds] = $argv;
$connection                                             = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']))->parse($url));
if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
    $connection->executeStatement('PRAGMA busy_timeout = 20000');
}
$backlog  = new SyncBacklog($connection);
$inserted = 0;
for ($round = 0; $round < (int) $rounds; ++$round) {
    $now = new DateTimeImmutable();
    if ($mode === 'defer') {
        $requests = [];
        for ($item = 0; $item < 20; ++$item) {
            $requests[] = new SyncBacklogRequest(SyncBacklogKind::Detail, 'task-' . $item, '', $worker . '-' . $round);
        }
        $inserted += $backlog->defer($connectionId, $requests, $now);
        continue;
    }
    $row = $backlog->scope($connectionId, SyncBacklogKind::TimeFallback, 'tasks');
    $to  = $worker . '-' . $round;
    if ($row instanceof SyncBacklogRow && $backlog->advance($row, $to, $now)) {
        echo $row->cursor, '>', $to, "\n";
    }
}
if ($mode === 'defer') {
    echo $inserted, "\n";
}
