<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_replace_recursive;
use function json_decode;
use function json_encode;

/**
 * Since 3.35.1: how a run ended is said where it was followed — the strip, the connection page and the JSON an open page
 * polls — with why it failed and what to do; never the step it was at.
 */
final class SyncOutcomeTest extends SyncFunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    private const FAILED = 'The sync failed. The provider did not answer in time.';

    private const RETRY = 'What was imported stays. “Refresh from ClickUp” tries again.';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['badge' => ['style' => 'strip', 'progress' => true]]]);
    }

    public function testAFailedRunSaysThatItFailedWhyAndWhatToDo(): void
    {
        [$board, $runId] = $this->failed();
        $this->login($this->owner);

        $region = $this->region($board);
        self::assertSame(self::FAILED . ' ' . self::RETRY, $region->filter('[data-testid="nowo-task-sync-outcome"]')->text());
        self::assertCount(0, $region->filter('progress'));
        self::assertStringNotContainsString('Importing tasks', $region->text());
        self::assertCount(1, $region->filter('[data-testid="nowo-task-sync-header-refresh"]:not([disabled])'));

        $crawler = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        $outcome = $crawler->filter('[data-testid="nowo-task-sync-outcome"]');
        self::assertSame(self::FAILED . ' ' . self::RETRY, $outcome->text());
        self::assertStringContainsString('nowo-ui-flash--error', (string) $outcome->attr('class'));
        self::assertStringContainsString('1 created', $crawler->filter('[data-testid="nowo-task-sync-summary"]')->text());

        // An open page is told the same, with the real numbers.
        $json = $this->json($board, $runId);
        self::assertSame(['failed', true, 'failed', self::FAILED, self::FAILED], [$json['status'], $json['terminal'], $json['state'], $json['outcome'], $json['line']]);
        self::assertSame(['value' => 1, 'max' => 2], $json['bar']);
    }

    public function testAReaderIsNotToldWhyNorWhatToDo(): void
    {
        [$board]    = $this->failed();
        $reader     = $this->user('reader@example.com');
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($reader): void {
            if ($event->getSubjectId() === (string) $reader->getId() && $event->getAction() === BoardAccessCheckEvent::ACTION_VIEW) {
                $event->grant();
            }
        });
        $this->login($reader);

        self::assertSame('The sync failed.', $this->region($board)->filter('[data-testid="nowo-task-sync-outcome"]')->text());
    }

    public function testAStoppedRunSaysSo(): void
    {
        [$board, $runId] = $this->paused();
        self::assertTrue($this->service()->requestCancel($this->freshBoard($board), $runId));
        $this->em->clear();
        $this->refreshOwner();
        $this->login($this->owner);

        self::assertStringStartsWith('The sync was stopped.', $this->region($board)->filter('[data-testid="nowo-task-sync-outcome"]')->text());
        $crawler = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        self::assertSame('The sync was stopped. ' . self::RETRY, $crawler->filter('[data-testid="nowo-task-sync-outcome"]')->text());
        self::assertSame('The sync was stopped.', $this->json($board, $runId)['line']);
    }

    public function testARunThatLeftDetailsSaysThem(): void
    {
        $board = $this->board();
        $this->put($this->remote('d1', 'Done', 1));
        $report = $this->sync($board);
        self::assertSame(SyncStatus::Succeeded, $report->status);
        $this->login($this->owner);
        self::assertCount(0, $this->region($board)->filter('[data-testid="nowo-task-sync-outcome"]'), 'nothing to say');
        self::assertSame([null, 'Finished'], [$this->json($board, $report->runId)['outcome'], $this->json($board, $report->runId)['line']]);

        $data = ['warnings' => [['code' => 'backlog_pending', 'params' => ['%count%' => '3']]]] + $report->toArray();
        $this->em->getConnection()->executeStatement('UPDATE task_board_sync_runs SET report = ? WHERE id = ?', [json_encode($data), $report->runId]);
        $this->em->clear();

        $region = $this->region($board);
        self::assertSame('3 items are still to read from the provider; the next runs continue.', $region->filter('[data-testid="nowo-task-sync-outcome"]')->text());
        self::assertStringContainsString('Last synced', $region->text());
        self::assertSame('3 items are still to read from the provider; the next runs continue.', $this->json($board, $report->runId)['outcome']);
    }

    public function testATrialRunIsNotTheOutcomeOfTheBoard(): void
    {
        $board = $this->board();
        $this->put($this->remote('d1', 'Done', 1));
        $this->sync($board);
        $this->provider->failOn('fetchTasks:L1', new ProviderException(ProviderErrorCode::Timeout));
        self::assertSame(SyncStatus::Failed, $this->sync($board, dryRun: true)->status);
        $this->login($this->owner);

        self::assertCount(0, $this->region($board)->filter('[data-testid="nowo-task-sync-outcome"]'));
    }

    /** The strip inside the region the script replaces, next to its announcer. */
    private function region(TaskBoard $board): Crawler
    {
        $crawler = $this->client->request('GET', self::BASE . $board->getId() . '?view=board');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-nowo-task-sync-announcer="badge-' . $board->getId() . '"][role="status"]'));
        $region = $crawler->filter('[data-nowo-task-sync-region="badge-' . $board->getId() . '"]');
        self::assertCount(1, $region->filter('[data-testid="nowo-task-sync-badge"]'));

        return $region;
    }

    /** @return array<string, mixed> */
    private function json(TaskBoard $board, string $runId): array
    {
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/progress/' . $runId);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);

        return $json;
    }

    /** @return array{0: TaskBoard, 1: string} a run that failed at its second page */
    private function failed(): array
    {
        [$board] = $this->paused();
        $this->provider->failOn('fetchTasks:L1', new ProviderException(ProviderErrorCode::Timeout));
        $report = $this->sync($board);
        self::assertSame(SyncStatus::Failed, $report->status);

        return [$board, $report->runId];
    }

    /** @return array{0: TaskBoard, 1: string} */
    private function paused(): array
    {
        $board          = $this->board();
        $this->provider = new InMemoryTaskProvider(pageSize: 1);
        $this->provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 2));
        $this->put($this->remote('z1', 'One', 1), $this->remote('z2', 'Two', 2));
        $report = $this->sync($board, maxPages: 1);
        self::assertSame(SyncStatus::Paused, $report->status);

        return [$board, $report->runId];
    }
}
