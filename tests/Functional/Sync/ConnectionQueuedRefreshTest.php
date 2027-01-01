<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestSyncLimitChecker;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function array_replace_recursive;

/**
 * Since 3.35.1: on a host with a worker *Refresh* only queues a run: until one starts the page says so (never the notice of
 * the run before) and carries the script that follows it.
 */
final class ConnectionQueuedRefreshTest extends SyncFunctionalTestCase
{
    use ClockSensitiveTrait;

    private const BASE = '/tools/task-board/board/';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['runner' => 'app.sync_runner']]);
    }

    public function testARefreshOfARefusedRunIsQueuedUntilTheWorkerTakesIt(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->refused();
        $this->login($this->owner);
        self::assertCount(1, $this->client->request('GET', self::BASE . $board->getId() . '/connection')->filter('[data-testid="nowo-task-sync-refusal"]'));

        $url     = $this->refresh($board);
        $crawler = $this->client->request('GET', $url);
        $queued  = $crawler->filter('[data-nowo-task-sync-region="connection"] [data-testid="nowo-task-sync-queued"]');
        self::assertStringStartsWith('The refresh is queued', $queued->text());
        self::assertSame('nowo-task-board-sync-queued', $queued->attr('data-controller'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-refusal"], [data-testid="nowo-task-sync-summary"], [data-testid="nowo-task-sync-outcome"]'));
        self::assertStringContainsString('The refresh is queued.', $crawler->filter('body')->text());
        self::assertStringNotContainsString('The refresh has started', $crawler->filter('body')->text());

        // The worker goes on with it, one page: the same address shows the run.
        $clock->sleep(5);
        TestSyncLimitChecker::$refuseTasks = false;
        self::assertSame(SyncStatus::Paused, $this->sync($board, maxPages: 1)->status);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $url);
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-queued"]'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-sync-progress"] [data-nowo-task-sync-news]'));

        // It ended: the same address says so.
        $clock->sleep(5);
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $url);
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-queued"], [data-testid="nowo-task-sync-progress"]'));
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-sync-summary"][data-nowo-task-sync-news]'));
    }

    public function testNobodyTookItForLongAndAMarkThatIsNone(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->refused();
        $this->login($this->owner);
        $url = $this->refresh($board);

        $clock->sleep(899);
        self::assertCount(1, $this->client->request('GET', $url)->filter('[data-testid="nowo-task-sync-queued"]'));
        $clock->sleep(1);
        self::assertCount(1, $this->client->request('GET', $url)->filter('[data-testid="nowo-task-sync-refusal"]'), 'the latest run again');
        foreach (['x', '9999999999.0123456789ab', $clock->now()->getTimestamp() . '.0123456789ab'] as $mark) {
            self::assertCount(0, $this->client->request('GET', self::BASE . $board->getId() . '/connection?queued=' . $mark)->filter('[data-testid="nowo-task-sync-queued"]'), $mark);
        }
    }

    public function testAMarkOfAServerWhoseClockIsALittleAheadIsFollowed(): void
    {
        self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->refused();
        $this->login($this->owner);
        $url = $this->refresh($board);

        foreach (['2031-01-01 09:59:50 UTC' => 1, '2031-01-01 09:59:49 UTC' => 0] as $now => $shown) {
            self::mockTime($now);
            self::assertCount($shown, $this->client->request('GET', $url)->filter('[data-testid="nowo-task-sync-queued"]'), $now);
        }
    }

    public function testTheFirstImportIsQueuedToo(): void
    {
        $board = $this->board();
        $this->login($this->owner);
        $this->client->request('POST', self::BASE . $board->getId() . '/connection/link', ['task_board_sync_link' => [
            'provider' => 'clickup', 'connection' => 'conn-1', 'container' => self::LIST, 'createMissingColumns' => '1',
            '_token'   => PredictableCsrfTokenManager::value('task_board_connection_link'),
        ]]);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-sync-queued"]'));
        self::assertStringContainsString('The import is queued', $crawler->filter('body')->text());
    }

    /** @return string where the answer sends the person */
    private function refresh(TaskBoard $board): string
    {
        $this->client->request('POST', self::BASE . $board->getId() . '/connection/refresh', ['task_board_sync_refresh' => ['_token' => PredictableCsrfTokenManager::value('task_board_connection_refresh')]]);
        self::assertResponseRedirects();
        $url = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('/\?queued=\d+\.[0-9a-f]{12}$/', $url);

        return $url;
    }

    private function refused(): TaskBoard
    {
        $board          = $this->board();
        $this->provider = new InMemoryTaskProvider(pageSize: 1);
        $this->provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 3));
        $this->put($this->remote('z1', 'One', 1), $this->remote('z2', 'Two', 2), $this->remote('z3', 'Three', 3));
        $this->sync($board, maxPages: 1);
        TestSyncLimitChecker::$refuseTasks = true;
        self::assertSame(SyncStatus::Refused, $this->sync($board)->status);

        return $board;
    }
}
