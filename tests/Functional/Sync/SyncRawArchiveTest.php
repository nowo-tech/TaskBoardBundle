<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Import\Dto\ImportedTaskDto;
use Nowo\TaskBoardBundle\Sync\Archive\NullSyncRawArchive;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveInterface;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveItem;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiveKind;
use Nowo\TaskBoardBundle\Sync\Archive\SyncRawArchiver;
use Nowo\TaskBoardBundle\Sync\Dto\SyncMode;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonAnonymisedEvent;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\SyncRunContext;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingLogger;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingRawArchive;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function array_replace_recursive;
use function hash;
use function json_encode;
use function str_repeat;
use function strlen;

/**
 * Since 3.31.0 (ClickUp complete import, P5): with `sync.raw_archive.service`, what the sync cuts to fit (a description
 * or a comment body over the limits) also goes whole to the host's archive; a failure never breaks a run; unlink and a
 * forgotten person erase it.
 */
final class SyncRawArchiveTest extends SyncFunctionalTestCase
{
    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['raw_archive' => ['service' => 'app.raw_archive', 'max_bytes' => 4096]]]);
    }

    protected function setUp(): void
    {
        RecordingRawArchive::reset();
        parent::setUp();
    }

    public function testOverLimitTextsAreArchivedWholeAndErased(): void
    {
        $board = $this->board();
        $long  = str_repeat('long text ', 300);
        $this->put($this->remoteTask('t1', $long, rawDescription: $long . ' (whole)'), $this->remoteTask('t2', 'short'), $this->remoteTask('t3', 'huge', rawDescription: str_repeat('x', 5000)));
        $this->provider->setComments('t1', [
            new RemoteComment('c1', 'cut', null, 'Ana', new DateTimeImmutable('@1790000100'), rawBody: 'the whole comment'),
            new RemoteComment('c2', 'short', null, 'Ana', new DateTimeImmutable('@1790000200')),
        ]);

        $dry = $this->sync($board, dryRun: true);
        self::assertSame(0, $dry->stat('archive.items'));
        self::assertSame([], RecordingRawArchive::$items);

        $report = $this->sync($board);
        self::assertSame(2, $report->stat('archive.items'));
        self::assertSame(1, $report->stat('archive.too_large'), 'over max_bytes: not sent');
        $connection = $this->connectionOf($this->freshBoard($board));
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertSame([[SyncRawArchiveKind::TaskDescription, 't1'], [SyncRawArchiveKind::CommentBody, 'c1']], array_map(static fn (SyncRawArchiveItem $item): array => [$item->kind, $item->remoteId], RecordingRawArchive::$items));
        $item = RecordingRawArchive::$items[0];
        self::assertSame([$connection->getId(), 'conn-1', $board->getId(), 'clickup', 'text/markdown', SyncRawArchiveItem::REASON_OVER_LIMIT], [$item->connectionId, $item->connectionRef, $item->boardId, $item->provider, $item->contentType, $item->reason]);
        self::assertSame([hash('sha256', $long . ' (whole)'), strlen($long . ' (whole)')], [$item->sha256, $item->bytes]);
        self::assertNotSame('', $item->runId);

        // A person of the connection's directory forgotten: the archive of each of its connections is erased.
        $directory = new TaskSyncDirectory('clickup', 'clickup', '9000001');
        $this->em->persist($directory);
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE task_board_connections SET directory_id = ?', [$directory->getId()]);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new SyncPersonAnonymisedEvent('another-directory', 'p', null), TaskBoardEvents::SYNC_PERSON_ANONYMISED);
        self::assertSame([], RecordingRawArchive::$forgotten);
        $dispatcher->dispatch(new SyncPersonAnonymisedEvent($directory->getId(), 'p', null), TaskBoardEvents::SYNC_PERSON_ANONYMISED);
        self::assertSame([$connection->getId()], RecordingRawArchive::$forgotten);

        // Unlink erases it too.
        $this->service()->unlink($this->freshBoard($board), $this->owner);
        self::assertSame([$connection->getId(), $connection->getId()], RecordingRawArchive::$forgotten);
    }

    public function testAFailingArchiveNeverBreaksTheRunNorLeaksThePayload(): void
    {
        $board = $this->board();
        $this->put($this->remoteTask('t1', 'cut', rawDescription: 'SECRET_PAYLOAD whole'));
        RecordingRawArchive::$fail = true;

        $report = $this->sync($board);
        self::assertSame('succeeded', $report->status->value);
        self::assertSame(1, $report->stat('archive.failed'));
        self::assertNotNull($this->taskTitled('t1'));
        foreach ($this->logger()->records as $record) {
            self::assertStringNotContainsString('SECRET_PAYLOAD', (string) json_encode($record));
        }

        // An erasure that fails is logged, never thrown.
        $this->service()->unlink($this->freshBoard($board), $this->owner);
        self::assertSame([], RecordingRawArchive::$forgotten);
    }

    public function testTheNullArchiveTakesNothing(): void
    {
        $board = $this->freshBoard($this->board());
        $this->sync($board);
        $board      = $this->freshBoard($board);
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertInstanceOf(NullSyncRawArchive::class, new NullSyncRawArchive());
        self::assertInstanceOf(RecordingRawArchive::class, self::getContainer()->get(SyncRawArchiveInterface::class));

        $logger   = new RecordingLogger();
        $archiver = new SyncRawArchiver(new NullSyncRawArchive(), $logger);
        $ctx      = new SyncRunContext('run', $board, $connection, $this->provider, new ProviderCredential('x', 'conn-1'), new SyncOptions(actor: $this->owner), $this->owner, SyncMode::Full, null, new DateTimeImmutable(), 'clickup', 1);
        $archiver->archive($ctx, SyncRawArchiveKind::CommentBody, 'c1', 'payload');
        $archiver->forgetConnection($connection->getId());
        (new NullSyncRawArchive())->forgetConnection('x');
        (new NullSyncRawArchive())->archive(new SyncRawArchiveItem('clickup', 'c', 'r', 'b', SyncRawArchiveKind::AuditLog, 'x', 'application/json', '{}', hash('sha256', '{}'), 2, SyncRawArchiveItem::REASON_AUDIT_LOG, 'run', new DateTimeImmutable()));
        self::assertSame([], $ctx->stats);
        self::assertSame([], $logger->records);
    }

    private function remoteTask(string $id, string $description, ?string $rawDescription = null): RemoteTask
    {
        return new RemoteTask(
            task: new ImportedTaskDto(title: $id, externalId: $id, status: 'To do', priority: TaskPriority::Normal, description: $description, hasPriority: false),
            remoteUpdatedAt: new DateTimeImmutable('@1790000001'),
            rawDescription: $rawDescription,
        );
    }
}
