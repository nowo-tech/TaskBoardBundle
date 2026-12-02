<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Tests\Functional\App\FixtureHttpClient;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingAttachmentStorage;

use function array_map;

/**
 * Since 3.12.0: a provider whose attachment addresses need the credential (Jira) hands out the download address just
 * before the download; the fetcher downloads that address (allowlist, no credential) and never the original one.
 */
final class SyncAttachmentResolverTest extends SyncFunctionalTestCase
{
    private const MEDIA = 'https://t000.p.clickup-attachments.com/media/1/binary';

    public function testTheResolvedAddressIsDownloadedAndRefusalsAreCounted(): void
    {
        $board    = $this->board();
        $provider = new ResolvingTaskProvider();
        $file     = static fn (string $id): RemoteAttachment => new RemoteAttachment($id, $id . '.png', 4, 'image/png', 'https://site.test/rest/api/3/attachment/content/' . $id, new DateTimeImmutable('@1790000000'));
        $provider->putTask(self::LIST, $this->remote('t1', 'Files', 1, attachments: [$file('ok'), $file('none'), $file('broken')]));
        $provider->resolved = ['ok' => self::MEDIA, 'broken' => new ProviderException(ProviderErrorCode::NotFound)];

        $report = $this->sync($board, $provider);
        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame([1, 2], [$report->files->copied, $report->files->refused]);
        self::assertSame(['file_refused:download_failed', 'file_refused:download_failed'], array_map(static fn (SyncError $w): string => $w->code . ':' . ($w->params['%reason%'] ?? ''), $report->warnings));
        self::assertSame([self::MEDIA], FixtureHttpClient::$requests, 'only the resolved address is fetched');
        self::assertCount(1, RecordingAttachmentStorage::$files);
        self::assertContains('resolveAttachmentUrl:ok', $provider->calls);

        // A rate limit while resolving pauses the run like any provider call.
        $provider->putTask(self::LIST, $this->remote('t2', 'More', 2, attachments: [$file('slow')]));
        $provider->resolved = ['slow' => new RateLimitedException(120)];
        self::assertSame(SyncStatus::RateLimited, $this->sync($board, $provider)->status);
    }
}
