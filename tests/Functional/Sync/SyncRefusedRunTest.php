<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestSyncLimitChecker;

use function array_filter;
use function array_replace_recursive;
use function json_decode;
use function str_starts_with;

/**
 * Since 3.35.1: a run a limit of the host stopped is over until someone resumes it: no page shows it as going, all say
 * why, and *Refresh* goes on where it stopped.
 */
final class SyncRefusedRunTest extends SyncFunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['badge' => ['style' => 'strip', 'progress' => true]]]);
    }

    public function testNoPageShowsItAsGoingAndTheReasonAndTheButtonAreThere(): void
    {
        [$board, $runId] = $this->refused();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-progress"]'), 'nothing is running');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-sync-refusal"]'));
        self::assertStringContainsString('goes on where it stopped', $crawler->filter('[data-testid="nowo-task-sync-refusal"]')->text());
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-sync-refresh"]:not([disabled])'));

        $strip = $this->client->request('GET', self::BASE . $board->getId() . '?view=board')->filter('[data-testid="nowo-task-sync-badge"]');
        self::assertCount(0, $strip->filter('progress'));
        self::assertStringNotContainsString('is-running', (string) $strip->attr('class'));
        self::assertCount(1, $strip->filter('[data-testid="nowo-task-sync-refusal"]'));
        self::assertCount(1, $strip->filter('[data-testid="nowo-task-sync-header-refresh"]:not([disabled])'));

        // A page that polls it is told that it ended, and how.
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/progress/' . $runId);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);
        self::assertSame(['refused', true, 'refused'], [$json['status'], $json['terminal'], $json['state']]);
    }

    public function testItGoesOnWhereItStopped(): void
    {
        [$board, $runId]                   = $this->refused();
        TestSyncLimitChecker::$refuseTasks = false;
        $this->provider->calls             = [];

        $report = $this->sync($board);

        self::assertSame([SyncStatus::Succeeded, $runId, 2], [$report->status, $report->runId, $report->created]);
        self::assertCount(1, array_filter($this->provider->calls, static fn (string $call): bool => str_starts_with($call, 'fetchTasks:')), 'the first page is not read again');
        $this->em->clear();
        self::assertNull($this->connectionOf($board)?->getCursor());
        $this->refreshOwner();
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-sync-refusal"]'));
    }

    public function testItCanBeCancelled(): void
    {
        [$board, $runId] = $this->refused();
        self::assertTrue($this->service()->requestCancel($this->freshBoard($board), $runId));
        $this->em->clear();
        self::assertNull($this->connectionOf($board)?->getCursor());
        self::assertSame(SyncStatus::Cancelled, $this->em->getRepository(TaskSyncRun::class)->find($runId)?->getStatus());
    }

    /** @return array{0: TaskBoard, 1: string} a run refused at its second page */
    private function refused(): array
    {
        $board          = $this->board();
        $this->provider = new InMemoryTaskProvider(pageSize: 1);
        $this->provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, 2));
        $this->put($this->remote('z1', 'One', 1), $this->remote('z2', 'Two', 2));
        $this->sync($board, maxPages: 1);
        TestSyncLimitChecker::$refuseTasks = true;
        $report                            = $this->sync($board);
        self::assertSame(SyncStatus::Refused, $report->status);
        self::assertTrue($report->status->isTerminal());
        self::assertTrue($report->status->isResumable());

        return [$board, $report->runId];
    }
}
