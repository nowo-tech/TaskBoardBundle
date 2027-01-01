<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanStatus;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\Plan\ImportPlanTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function array_replace_recursive;
use function array_values;
use function json_decode;

/**
 * Since 3.35.1: a host's adapter may ask its provider for the import scope: a limit met there is a wait too, for a sync, for
 * a board being linked and for an import.
 */
final class SyncScopeLimitTest extends ImportPlanTestCase
{
    use ClockSensitiveTrait;

    private const BASE = '/tools/task-board/board/';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['__memory_provider' => ScopeLimitedProvider::class]);
    }

    protected static function planConfig(): array
    {
        return ['runner' => 'app.plan_runner'];
    }

    public function testABoardIsLinkedAfterTheWait(): void
    {
        $board = $this->board();
        $this->limits(20, 30);
        foreach ([20, 30] as $seconds) {
            self::assertSame([SyncStatus::RateLimited, $seconds], $this->answer($this->sync($board)));
            self::assertNull($this->connectionOf($board));
        }

        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
    }

    public function testASyncAnswersTheWaitAndAddsNoRunThatNobodyGoesOnWith(): void
    {
        $board = $this->board();
        $this->sync($board);
        $this->limits(70);

        self::assertSame([SyncStatus::RateLimited, 70], $this->answer($this->sync($board)));

        self::assertCount(1, $this->em->getRepository(TaskSyncRun::class)->findAll());
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
    }

    public function testARunThatWaitsForItsNextSliceWaitsLongerAndAPollDoesNotAskBefore(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->board();
        for ($i = 1; $i <= 120; ++$i) {
            $this->put($this->remote('s' . $i, 'Task ' . $i, $i));
        }
        $paused = $this->sync($board, maxPages: 1);
        self::assertSame(SyncStatus::Paused, $paused->status);
        $this->login($this->owner);
        $provider = $this->limits(70);
        $url      = self::BASE . $board->getId() . '/connection/progress/' . $paused->runId;

        self::assertSame('rate_limited', $this->progressStatus($url));
        $asked = $provider->asked;
        $clock->sleep(69);
        self::assertSame('rate_limited', $this->progressStatus($url));
        self::assertSame($asked, $provider->asked, 'not asked before the wait is over');
        $clock->sleep(1);
        self::assertSame('succeeded', $this->progressStatus($url));
    }

    public function testTheLinkFormSaysItAndLinksNothing(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $this->limits(20);

        $this->client->request('POST', self::BASE . $board->getId() . '/connection/link', ['task_board_sync_link' => [
            'provider'       => 'clickup', 'connection' => 'conn-1', 'container' => self::LIST, 'createMissingColumns' => '1',
            'importComments' => '1', 'importAttachments' => '1', 'archiveRemoteDeletions' => '1',
            '_token'         => PredictableCsrfTokenManager::value('task_board_connection_link'),
        ]]);
        $this->client->followRedirect();

        self::assertStringContainsString('The provider asked to slow down. Try again in a few minutes.', (string) $this->client->getResponse()->getContent());
        self::assertNull($this->connectionOf($board));
    }

    public function testAnImportWaits(): void
    {
        $plan = $this->preparedPlan(['L1', 'L2']);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);
        $this->limits(40);

        self::assertSame(ImportPlanStatus::RateLimited, $this->runner()->runSlice($plan->getId(), 60));
        $this->plans()->resume($this->fresh($plan));
        self::assertSame(ImportPlanStatus::Succeeded, $this->runner()->runSlice($plan->getId(), 60));
        self::assertSame(3, $this->fresh($plan)->reportInt('created'));
    }

    private function limits(int ...$seconds): ScopeLimitedProvider
    {
        self::assertInstanceOf(ScopeLimitedProvider::class, $this->provider);
        $this->provider->waits = array_values($seconds);

        return $this->provider;
    }

    /** @return array{0: SyncStatus, 1: int|null} */
    private function answer(SyncReport $report): array
    {
        return [$report->status, $report->retryAfterSeconds];
    }

    private function progressStatus(string $url): mixed
    {
        $this->client->request('GET', $url);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);

        return $json['status'];
    }
}
