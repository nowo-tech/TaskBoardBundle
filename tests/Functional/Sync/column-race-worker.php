<?php

declare(strict_types=1);

/*
 * Since 3.34.0 (audit ZRO-v2-M1): the writer of UnmatchedColumnsRaceTest that waits past the cleaner's commit, in its own
 * process and connection. argv: JSON connection parameters, mode (move | insert), tasks table, task id, target column id.
 * Prints "ready" once connected, then "refused" (foreign key violation), "written" or "error <message>".
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

[, $params, $mode, $table, $taskId, $columnId] = $argv;
$db                                            = DriverManager::getConnection(json_decode($params, true, 512, \JSON_THROW_ON_ERROR));
// Long enough to outlast the cleaner's transaction: the write waits for its commit, then meets the deleted column.
$db->executeStatement($db->getDatabasePlatform() instanceof AbstractMySQLPlatform ? 'SET SESSION innodb_lock_wait_timeout = 20' : "SET lock_timeout = '20s'");
echo "ready\n";

try {
    if ($mode === 'move') {
        $db->executeStatement(sprintf('UPDATE %s SET column_id = ? WHERE id = ?', $table), [$columnId, $taskId]);
    } else {
        $row = $db->fetchAssociative(sprintf('SELECT * FROM %s WHERE id = ?', $table), [$taskId]);
        if ($row === false) {
            throw new RuntimeException('no task ' . $taskId);
        }
        $row['id']        = 'race-late-task';
        $row['column_id'] = $columnId;
        $db->insert($table, $row);
    }
    echo "written\n";
} catch (ForeignKeyConstraintViolationException) {
    echo "refused\n";
} catch (Throwable $e) {
    echo 'error ' . str_replace("\n", ' ', $e->getMessage()) . "\n";
}
