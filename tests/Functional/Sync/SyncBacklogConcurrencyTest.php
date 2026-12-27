<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Nowo\TaskBoardBundle\Sync\Backlog\Entity\TaskSyncBacklogItem;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Tests\Functional\App\FunctionalKernel;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_merge;
use function array_sum;
use function array_unique;
use function count;
use function explode;
use function file_exists;
use function proc_close;
use function proc_open;
use function str_starts_with;
use function stream_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;

use const PHP_BINARY;

/**
 * Since 3.31.0 (ClickUp P1): three processes writing one connection's backlog. The same rows deferred at once are
 * inserted once (a plain unique-keyed INSERT, then an UPDATE of the duplicate — no locking read first); cursors moved at
 * once never both win from the same value (compare-and-set). Against TASK_BOARD_TEST_DATABASE_URL (MySQL, MariaDB and
 * PostgreSQL in CI), else a SQLite file.
 */
final class SyncBacklogConcurrencyTest extends TestCase
{
    private const CONNECTION = 'concurrency-connection';

    private Connection $db;

    private ?string $file = null;

    private string $url;

    protected function setUp(): void
    {
        $url = FunctionalKernel::databaseUrl();
        if (str_starts_with($url, 'sqlite')) {
            $this->file = (string) tempnam(sys_get_temp_dir(), 'tb-backlog');
            $url        = 'sqlite:///' . $this->file;
        }
        $this->url = $url;
        $this->db  = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']))->parse($url));
        // The functional tests manage their own schema: this one needs only the backlog table (without its foreign key).
        $date = $this->db->getDatabasePlatform() instanceof PostgreSQLPlatform ? 'TIMESTAMP(0) WITHOUT TIME ZONE' : 'DATETIME';
        $this->db->executeStatement('DROP TABLE IF EXISTS ' . TaskSyncBacklogItem::TABLE);
        $this->db->executeStatement('CREATE TABLE ' . TaskSyncBacklogItem::TABLE . ' (id VARCHAR(36) NOT NULL PRIMARY KEY, connection_id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, item_id VARCHAR(128) NOT NULL, scope_key VARCHAR(128) NOT NULL, cursor_value VARCHAR(255) NULL, remote_marker VARCHAR(64) NULL, state VARCHAR(16) NOT NULL, attempts INT NOT NULL, last_error_code VARCHAR(32) NULL, next_attempt_at ' . $date . ' NULL, created_at ' . $date . ' NOT NULL, updated_at ' . $date . ' NOT NULL, CONSTRAINT uniq_task_board_sync_backlog_item UNIQUE (connection_id, kind, item_id, scope_key))');
    }

    protected function tearDown(): void
    {
        $this->db->executeStatement('DROP TABLE IF EXISTS ' . TaskSyncBacklogItem::TABLE);
        $this->db->close();
        if ($this->file !== null && file_exists($this->file)) {
            unlink($this->file);
        }
    }

    public function testTheSameRowsDeferredAtOnceAreInsertedOnce(): void
    {
        $outputs  = $this->workers('defer', 15);
        $inserted = array_sum(array_map(static fn (string $output): int => (int) trim($output), $outputs));

        self::assertSame(20, $inserted, 'each row inserted by exactly one process');
        self::assertSame(20, (int) $this->db->fetchOne('SELECT COUNT(*) FROM ' . TaskSyncBacklogItem::TABLE));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM ' . TaskSyncBacklogItem::TABLE . " WHERE state <> 'pending' OR attempts <> 0"));
    }

    public function testCursorsMovedAtOnceNeverWinTwiceFromTheSameValue(): void
    {
        (new SyncBacklog($this->db))->defer(self::CONNECTION, [new SyncBacklogRequest(SyncBacklogKind::TimeFallback, '', 'tasks', 'start')], new DateTimeImmutable());

        $moves = [];
        foreach ($this->workers('advance', 40) as $output) {
            $moves = array_merge($moves, array_filter(explode("\n", $output)));
        }
        $from = [];
        $next = [];
        foreach ($moves as $move) {
            [$a, $b]  = explode('>', $move);
            $from[]   = $a;
            $next[$a] = $b;
        }

        self::assertNotSame([], $moves);
        self::assertSame($from, array_unique($from), 'two processes moved the cursor from the same value');
        // The wins form one chain from the first value to the stored one.
        $cursor = 'start';
        for ($step = 0; $step < count($moves); ++$step) {
            $cursor = $next[$cursor] ?? self::fail('a move from a value nobody wrote: ' . $cursor);
        }
        self::assertSame($cursor, $this->db->fetchOne('SELECT cursor_value FROM ' . TaskSyncBacklogItem::TABLE));
    }

    /**
     * @return list<string> each worker's output
     */
    private function workers(string $mode, int $rounds): array
    {
        $running = [];
        foreach (['a', 'b', 'c'] as $worker) {
            $process = proc_open([PHP_BINARY, __DIR__ . '/backlog-worker.php', $this->url, $mode, self::CONNECTION, $worker, (string) $rounds], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $running[] = [$process, $pipes];
        }
        $outputs = [];
        foreach ($running as [$process, $pipes]) {
            $outputs[] = (string) stream_get_contents($pipes[1]);
            $errors    = (string) stream_get_contents($pipes[2]);
            self::assertSame(0, proc_close($process), $errors);
        }

        return $outputs;
    }
}
