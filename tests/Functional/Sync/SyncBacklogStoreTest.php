<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Sync\Backlog\Entity\TaskSyncBacklogItem;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogKind;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRequest;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogRow;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogState;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;

use function array_filter;
use function array_map;
use function array_replace_recursive;
use function array_values;
use function explode;
use function file_get_contents;
use function str_contains;
use function str_repeat;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr;
use function trim;
use function usort;

/**
 * Since 3.31.0 (ClickUp P1): the backlog store — unique-keyed INSERT (in a savepoint inside a transaction), the UPDATE of
 * a duplicate, compare-and-set cursors, attempts, per-kind counts and the erasure. The two-process races are
 * {@see SyncBacklogConcurrencyTest}.
 */
final class SyncBacklogStoreTest extends SyncFunctionalTestCase
{
    private TaskBoardConnection $connection;

    private SyncBacklog $backlog;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['backlog' => ['enabled' => true]]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $board = $this->board();
        $this->sync($board);
        $connection = $this->connectionOf($this->freshBoard($board));
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        $this->connection = $connection;
        $backlog          = self::getContainer()->get(SyncBacklog::class);
        self::assertInstanceOf(SyncBacklog::class, $backlog);
        $this->backlog = $backlog;
    }

    public function testRowsAreWrittenOnceAndADuplicateIsMadePendingAgain(): void
    {
        $id  = $this->connection->getId();
        $t0  = new DateTimeImmutable('2026-12-01 10:00:00');
        $req = new SyncBacklogRequest(SyncBacklogKind::Comments, 't1', '', '100:a', '17');
        self::assertSame(1, $this->backlog->defer($id, [$req], $t0));
        self::assertSame(0, $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Comments, 't1', '', '200:b', '18')], $t0->modify('+1 minute')));
        $rows = $this->backlog->due($id, [SyncBacklogKind::Comments], $t0->modify('+1 hour'), 10);
        self::assertCount(1, $rows);
        self::assertSame(['200:b', '18', SyncBacklogState::Pending, 0, 't1', ''], [$rows[0]->cursor, $rows[0]->remoteMarker, $rows[0]->state, $rows[0]->attempts, $rows[0]->itemId, $rows[0]->scopeKey]);
        self::assertSame($t0->getTimestamp(), $rows[0]->createdAt->getTimestamp(), 'still queued where it was');
        self::assertSame($req->key(), $rows[0]->key());
        self::assertSame("comments\0t1\0", SyncBacklogRequest::keyOf(SyncBacklogKind::Comments, 't1', ''));

        // Done, then needed again: queued as new.
        self::assertTrue($this->backlog->complete($rows[0], $t0));
        self::assertSame([], $this->backlog->due($id, [SyncBacklogKind::Comments], $t0->modify('+1 hour'), 10));
        $this->backlog->defer($id, [$req], $t0->modify('+2 hours'));
        self::assertSame($t0->modify('+2 hours')->getTimestamp(), $this->backlog->due($id, [SyncBacklogKind::Comments], $t0->modify('+3 hours'), 10)[0]->createdAt->getTimestamp());

        // Inside a transaction the duplicate goes through a savepoint: the transaction stays usable (PostgreSQL).
        $db = $this->em->getConnection();
        $db->beginTransaction();
        self::assertSame(0, $this->backlog->defer($id, [$req], $t0));
        self::assertSame(1, $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Detail, 't1')], $t0));
        $db->commit();
        self::assertSame(2, $this->backlog->remaining($id));

        // Values are cut to their columns; nothing asked: nothing read.
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Replies, str_repeat('i', 200), str_repeat('s', 200), str_repeat('c', 300), str_repeat('m', 80))], $t0);
        $long = $this->backlog->due($id, [SyncBacklogKind::Replies], $t0, 10)[0];
        self::assertSame([128, 128, 255, 64], [strlen($long->itemId), strlen($long->scopeKey), strlen((string) $long->cursor), strlen((string) $long->remoteMarker)]);
        self::assertSame([], $this->backlog->due($id, [], $t0, 10));
        self::assertSame([], $this->backlog->due($id, [SyncBacklogKind::Replies], $t0, 0));
    }

    /**
     * Audit ZQU-L1: the same need of a row still waiting keeps its attempts, back-off and state; a new remote version
     * (another marker, or a marker where there was none) or a done row starts over.
     */
    public function testADuplicateKeepsTheBackOffUnlessTheRemoteVersionChanged(): void
    {
        $id  = $this->connection->getId();
        $t0  = new DateTimeImmutable('2026-12-01 10:00:00');
        $req = static fn (?string $marker, ?string $cursor = null): SyncBacklogRequest => new SyncBacklogRequest(SyncBacklogKind::Detail, 't1', '', $cursor, $marker);
        $this->backlog->defer($id, [$req('17')], $t0);
        $row = $this->backlog->due($id, [SyncBacklogKind::Detail], $t0, 10)[0];
        self::assertTrue($this->backlog->fail($row, 'timeout', $t0, 5, 3600));

        $this->backlog->defer($id, [$req('17', 'c1')], $t0->modify('+1 minute'));
        self::assertSame([], $this->backlog->due($id, [SyncBacklogKind::Detail], $t0->modify('+10 minutes'), 10), 'still backing off');
        $kept = $this->backlog->due($id, [SyncBacklogKind::Detail], $t0->modify('+2 hours'), 10)[0];
        self::assertSame([1, SyncBacklogState::Pending, 'c1'], [$kept->attempts, $kept->state, $kept->cursor]);

        // Unavailable stays unavailable for the same version.
        self::assertTrue($this->backlog->fail($kept, 'forbidden', $t0, 5, 3600, true));
        $this->backlog->defer($id, [$req('17')], $t0->modify('+3 minutes'));
        self::assertSame([[2, 'unavailable']], $this->attemptsAndStates());

        // A new remote version starts over.
        $this->backlog->defer($id, [$req('18')], $t0->modify('+4 minutes'));
        self::assertSame([[0, 'pending']], $this->attemptsAndStates());
        self::assertCount(1, $this->backlog->due($id, [SyncBacklogKind::Detail], $t0->modify('+5 minutes'), 10));

        // A row without a marker and a need with one: a new version too.
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Replies, 't2')], $t0);
        $replies = $this->backlog->due($id, [SyncBacklogKind::Replies], $t0, 10)[0];
        $this->backlog->fail($replies, 'timeout', $t0, 5, 3600);
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Replies, 't2')], $t0);
        self::assertSame(1, $this->backlog->due($id, [SyncBacklogKind::Replies], $t0->modify('+2 hours'), 10)[0]->attempts, 'no marker, no marker: the same version');
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Replies, 't2', remoteMarker: '5')], $t0);
        self::assertSame(0, $this->backlog->due($id, [SyncBacklogKind::Replies], $t0, 10)[0]->attempts);
    }

    /** Audit ZQU-I5: a value cut to its column never splits a UTF-8 character. */
    public function testValuesAreCutOnACharacter(): void
    {
        $id = $this->connection->getId();
        $t0 = new DateTimeImmutable('2026-12-01 10:00:00');
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Comments, 't1', '', str_repeat('é', 200))], $t0);
        $cursor = (string) $this->backlog->due($id, [SyncBacklogKind::Comments], $t0, 10)[0]->cursor;
        self::assertSame(254, strlen($cursor));
        self::assertSame(str_repeat('é', 127), $cursor);
    }

    public function testCursorsMoveByCompareAndSet(): void
    {
        $id  = $this->connection->getId();
        $now = new DateTimeImmutable('2026-12-01 10:00:00');
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::TimeFallback, '', 'tasks', null)], $now);
        $row = $this->backlog->scope($id, SyncBacklogKind::TimeFallback, 'tasks');
        self::assertInstanceOf(SyncBacklogRow::class, $row);
        self::assertNull($this->backlog->scope($id, SyncBacklogKind::TimeFallback, 'other'));

        self::assertTrue($this->backlog->advance($row, 'a', $now));
        self::assertFalse($this->backlog->advance($row, 'b', $now), 'the row moved: the stale read loses');
        self::assertFalse($this->backlog->complete($row, $now));
        $moved = $this->backlog->scope($id, SyncBacklogKind::TimeFallback, 'tasks');
        self::assertSame('a', $moved?->cursor);
        self::assertTrue($this->backlog->complete($moved, $now));
        self::assertSame(SyncBacklogState::Done, $this->backlog->scope($id, SyncBacklogKind::TimeFallback, 'tasks')?->state);
        self::assertFalse($this->backlog->fail($moved, 'x', $now, 5, 60), 'pending no more');
    }

    public function testAttemptsRetriesAndUnavailableRows(): void
    {
        $id  = $this->connection->getId();
        $now = new DateTimeImmutable('2026-12-01 10:00:00');
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Detail, 't1', '', null, '5')], $now);
        $row = $this->backlog->due($id, [SyncBacklogKind::Detail], $now, 1)[0];

        self::assertTrue($this->backlog->fail($row, str_repeat('e', 40), $now, 2, 60));
        self::assertSame([], $this->backlog->due($id, [SyncBacklogKind::Detail], $now->modify('+59 seconds'), 1), 'not before its retry');
        $row = $this->backlog->due($id, [SyncBacklogKind::Detail], $now->modify('+60 seconds'), 1)[0];
        self::assertSame([1, SyncBacklogState::Pending], [$row->attempts, $row->state]);
        self::assertTrue($this->backlog->fail($row, 'timeout', $now, 2, 60));
        $row = $this->backlog->due($id, [SyncBacklogKind::Detail], $now->modify('+1 day'), 1)[0];
        self::assertSame([2, SyncBacklogState::Unavailable], [$row->attempts, $row->state]);
        self::assertSame([], $this->backlog->due($id, [SyncBacklogKind::Detail], $now->modify('+23 hours'), 1), 'asked again a day later');
        self::assertTrue($this->backlog->fail($row, 'not_found', $now, 9, 60, true));

        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::TimeFallback, '', 'tasks', 'c1')], $now->modify('-1 hour'));
        $this->backlog->defer($id, [new SyncBacklogRequest(SyncBacklogKind::Detail, 't2')], $now->modify('-2 hours'));
        // A kind of another version of the bundle is not counted.
        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_backlog SET kind = 'mystery' WHERE item_id = 't2'");
        $counts = $this->backlog->counts($id);
        usort($counts, static fn (array $a, array $b): int => $a['kind']->value <=> $b['kind']->value);
        self::assertSame([['detail', 1, 1, 't1'], ['time_fallback', 1, 0, 'tasks']], array_map(static fn (array $c): array => [$c['kind']->value, $c['count'], $c['unavailable'], $c['oldestItem']], $counts));
        self::assertSame(3, $this->backlog->remaining($id));

        $row = $this->em->getRepository(TaskSyncBacklogItem::class)->findOneBy(['kind' => 'detail']);
        self::assertInstanceOf(TaskSyncBacklogItem::class, $row);
        self::assertSame(
            [$id, 'detail', 't1', '', null, '5', 'unavailable', 3, 'not_found', true, true],
            [$row->getConnection()->getId(), $row->getKind(), $row->getItemId(), $row->getScopeKey(), $row->getCursor(), $row->getRemoteMarker(), $row->getState(), $row->getAttempts(), $row->getLastErrorCode(), $row->getNextAttemptAt() > $now, $row->getCreatedAt() <= $row->getUpdatedAt()],
        );
        self::assertSame(36, strlen($row->getId()));

        self::assertSame(3, $this->backlog->forgetConnection($id));
        self::assertSame(0, $this->backlog->remaining($id));
    }

    public function testTheEntityAndAPlainConnection(): void
    {
        $now  = new DateTimeImmutable('2026-12-01 10:00:00');
        $item = new TaskSyncBacklogItem($this->em->getReference(TaskBoardConnection::class, $this->connection->getId()), 'detail', 't9', '', null, null, 'pending', 0, null, null, $now, $now);
        $this->em->persist($item);
        $this->em->flush();

        $plain = new SyncBacklog($this->em->getConnection());
        self::assertSame(1, $plain->remaining($this->connection->getId()));
        self::assertSame('t9', $plain->due($this->connection->getId(), [SyncBacklogKind::Detail], $now, 5)[0]->itemId);
        self::assertTrue(SyncBacklogKind::Detail->isLive());
        self::assertFalse(SyncBacklogKind::PointsV3->isLive());
        self::assertSame(100, SyncBacklogKind::StatusHistory->itemsPerRequest());
        self::assertSame(1, SyncBacklogKind::Detail->itemsPerRequest());
    }

    public function testTheUpgradingDdlMatchesTheMapping(): void
    {
        $connection = $this->em->getConnection();
        $platform   = $connection->getDatabasePlatform();
        $section    = $platform instanceof AbstractMySQLPlatform ? 'MySQL' : ($platform instanceof PostgreSQLPlatform ? 'PostgreSQL' : 'SQLite');
        $connection->executeStatement('DROP TABLE ' . TaskSyncBacklogItem::TABLE);
        $upgrading = (string) file_get_contents(__DIR__ . '/../../../docs/UPGRADING.md');
        $start     = (int) strpos($upgrading, '### Schema change when you turn the backlog on');
        $block     = substr($upgrading, (int) strpos($upgrading, '```sql', $start) + 6);
        $block     = substr($block, 0, (int) strpos($block, '```'));
        $current   = null;
        $count     = 0;
        foreach (explode("\n", $block) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '-- ')) {
                $current = str_starts_with($line, '-- ' . $section) ? $section : null;
            } elseif ($line !== '' && $current !== null) {
                $connection->executeStatement(substr($line, 0, -1));
                ++$count;
            }
        }
        self::assertGreaterThan(0, $count);
        $diff = array_values(array_filter(
            (new SchemaTool($this->em))->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata()),
            static fn (string $sql): bool => str_contains($sql, TaskSyncBacklogItem::TABLE),
        ));
        self::assertSame([], $diff, $section);
    }

    /**
     * @return list<array{0: int, 1: string}>
     */
    private function attemptsAndStates(): array
    {
        return array_map(
            static fn (array $row): array => [(int) $row['attempts'], (string) $row['state']],
            $this->em->getConnection()->fetchAllAssociative("SELECT attempts, state FROM task_board_sync_backlog WHERE kind = 'detail'"),
        );
    }
}
