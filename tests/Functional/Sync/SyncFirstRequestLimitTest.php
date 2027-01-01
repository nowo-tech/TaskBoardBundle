<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncMode;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.1: the provider's limit met before the tasks are read (the list's name, its total) is a wait like any other:
 * the run answers `rate_limited` with the seconds to wait, keeps its place and goes on, however often the limit comes back.
 */
final class SyncFirstRequestLimitTest extends SyncFunctionalTestCase
{
    use ClockSensitiveTrait;

    private const BASE = '/tools/task-board/board/';

    private const TOTAL = 'findContainer:' . self::LIST;

    public function testTheFirstRunOfALinkedBoardWaitsAndGoesOn(): void
    {
        $board = $this->linked();
        $this->provider->failOn(self::TOTAL, new RateLimitedException(90));

        $limited = $this->sync($board);

        self::assertSame([SyncStatus::RateLimited, 90, []], [$limited->status, $limited->retryAfterSeconds, $limited->errors]);
        self::assertTrue($limited->status->isResumable());
        self::assertSame($limited->runId, $this->connectionOf($board)?->getCursor()?->runId);
        self::assertNull($this->connectionOf($board)?->getRunningRunId());

        $report = $this->sync($board);
        self::assertSame([SyncStatus::Succeeded, $limited->runId, 2, null], [$report->status, $report->runId, $report->created, $report->total]);
        self::assertSame([SyncStatus::Succeeded], $this->statuses($board), 'one run, not two');
    }

    public function testAFullRunWaitsAndStaysFull(): void
    {
        $board = $this->linked();
        $this->sync($board);
        $this->provider->failOn(self::TOTAL, new RateLimitedException(45));

        $limited = $this->sync($board, full: true);
        self::assertSame([SyncStatus::RateLimited, 45, SyncMode::Full], [$limited->status, $limited->retryAfterSeconds, $limited->mode]);

        $report = $this->sync($board);
        self::assertSame([SyncStatus::Succeeded, SyncMode::Full, $limited->runId, 2], [$report->status, $report->mode, $report->runId, $report->unchanged]);
    }

    public function testALimitThatAlwaysComesBackAtTheTotalDoesNotHoldTheRun(): void
    {
        $board    = $this->linked();
        $statuses = [];
        for ($slice = 0; $slice < 2; ++$slice) {
            $this->provider->failOn(self::TOTAL, new RateLimitedException(30));
            $statuses[] = $this->sync($board)->status;
        }

        self::assertSame([SyncStatus::RateLimited, SyncStatus::Succeeded], $statuses, 'the second slice does without the total');
        self::assertCount(2, $this->tasksOf($board));
    }

    public function testABoardNotLinkedYetAnswersTheWaitEachTimeAndLinksOnce(): void
    {
        $board = $this->board();
        $this->put($this->remote('f1', 'One', 1));
        foreach ([20, 40, 60] as $seconds) {
            $this->provider->failOn(self::TOTAL, new RateLimitedException($seconds));
            $limited = $this->sync($board);
            self::assertSame([SyncStatus::RateLimited, $seconds, []], [$limited->status, $limited->retryAfterSeconds, $limited->errors]);
            self::assertNull($this->connectionOf($board));
        }

        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status);
        self::assertSame('Backlog', $this->connectionOf($board)?->getContainerLabel(), 'never linked under its id only');
    }

    public function testAnotherErrorAtTheTotalStillFailsTheRun(): void
    {
        $board = $this->linked();
        $this->provider->failOn(self::TOTAL, new ProviderException(ProviderErrorCode::Timeout));

        $report = $this->sync($board);

        self::assertSame([SyncStatus::Failed, 'timeout'], [$report->status, $report->errors[0]->code]);
    }

    public function testWithoutAWorkerAnOpenPageGoesOnOnceTheWaitIsOver(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->linked();
        $this->provider->failOn(self::TOTAL, new RateLimitedException(90));
        $limited = $this->sync($board);
        $this->login($this->owner);

        $clock->sleep(89);
        self::assertSame(['rate_limited', false], $this->poll($board, $limited));
        $clock->sleep(1);
        self::assertSame(['succeeded', true], $this->poll($board, $limited));
    }

    public function testAnOpenPageLeavesALimitedRunOfAnEarlierVersionWaiting(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $board = $this->linked();
        $this->provider->failOn(self::TOTAL, new RateLimitedException(90));
        $limited = $this->sync($board);
        $db      = $this->em->getConnection();
        $cursor  = json_decode((string) $db->fetchOne('SELECT sync_cursor FROM task_board_connections'), true);
        self::assertIsArray($cursor);
        unset($cursor['createOnly'], $cursor['timeEntries'], $cursor['timeFrom'], $cursor['timeFallbackPerTask']);
        $db->executeStatement('UPDATE task_board_connections SET sync_cursor = ?', [json_encode($cursor, JSON_THROW_ON_ERROR)]);
        $this->em->clear();
        $this->refreshOwner();
        $this->login($this->owner);
        $clock->sleep(3600);

        self::assertSame(['rate_limited', false], $this->poll($board, $limited), 'nobody knows what it was asked for');
        self::assertSame(SyncStatus::Succeeded, $this->sync($board)->status, 'whoever asks for it goes on with it');
    }

    private function linked(): TaskBoard
    {
        $board = $this->board();
        $this->put($this->remote('f1', 'One', 1), $this->remote('f2', 'Two', 2));
        $this->service()->link($board, $this->provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false), $this->owner);
        self::assertInstanceOf(TaskBoardConnection::class, $this->connectionOf($board));

        return $board;
    }

    /** @return array{0: mixed, 1: mixed} status and whether it ended */
    private function poll(TaskBoard $board, SyncReport $run): array
    {
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/progress/' . $run->runId);
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);

        return [$json['status'], $json['terminal']];
    }

    /** @return list<SyncStatus> */
    private function statuses(TaskBoard $board): array
    {
        $this->em->clear();
        $statuses = [];
        foreach ($this->em->getRepository(TaskSyncRun::class)->findBy(['boardId' => $board->getId()]) as $run) {
            $statuses[] = $run->getStatus();
        }
        $this->refreshOwner();

        return $statuses;
    }
}
