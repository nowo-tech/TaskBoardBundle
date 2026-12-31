<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Closure;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePerson;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteRole;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingTimeSink;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

use function array_diff_key;
use function array_filter;
use function array_flip;
use function array_map;
use function array_replace_recursive;
use function array_values;
use function count;
use function in_array;
use function json_encode;
use function max;
use function range;

use const ARRAY_FILTER_USE_BOTH;
use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.1: a host's worker queues the next slice as soon as one answers `paused`. Whatever the provider does, every
 * run ends, every `paused` left something in the database that was not there before, and a limit always says how long to
 * wait.
 */
final class SyncRunEndsTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;
    use ClockSensitiveTrait;

    private const MOST_SLICES = 150;

    private int $pageSize = 100;

    /** Seconds between the end of a slice and the start of the next. */
    private int $gap = 0;

    /** @var list<SyncReport> */
    private array $slices = [];

    /** @var (Closure(int): void)|null what happens at the source before the n-th slice after the first */
    private ?Closure $meanwhile = null;

    /** The most `paused` slices in a row that stored nothing and settled no row or attempt for the first time. */
    private int $idle = 0;

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'runner'         => 'app.sync_runner',
            'backlog'        => ['enabled' => true, 'max_items_per_run' => 200, 'max_attempts' => 3, 'retry_seconds' => 3600],
            'comments'       => ['max_reply_calls_per_run' => 2],
            'watchers'       => ['max_detail_calls_per_run' => 0],
            'status_history' => ['max_calls_per_run' => 0],
            'people'         => ['require_verified_email' => false],
            'time_entries'   => ['sink' => 'app.time_sink'],
        ]]);
    }

    protected function setUp(): void
    {
        RecordingTimeSink::reset();
        parent::setUp();
    }

    #[DataProvider('manyThreads')]
    public function testATaskWithMoreThreadsThanTheReplyBudgetIsReadSliceAfterSlice(bool $needsDetail, bool $emptyThreads): void
    {
        [$board, $provider]     = $this->tasks(1, details: $needsDetail);
        $provider->threads      = ['c1' => 1, 'c2' => 2, 'c3' => 1, 'c4' => 1, 'c5' => 1];
        $provider->emptyThreads = $emptyThreads;

        $report = $this->host($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame([], $this->pendingKinds($board));
        self::assertSame(5, $provider->requests['replies'] ?? 0, 'each thread once');
        self::assertSame($emptyThreads ? 5 : 11, $this->commentsKept());
        self::assertNotContains('backlog_pending', $this->codes($report));
        self::assertFalse($this->item($board, 't1')->hasPendingRead(TaskSyncItem::PENDING_REPLIES));
        self::assertArrayNotHasKey('repliesProgress', $this->item($board, 't1')->getRemoteMeta());

        // An hour later the scheduled run has nothing left to do.
        Clock::get()->sleep(3700);
        $this->host($board, $provider);
        self::assertCount(1, $this->slices);
        self::assertSame(5, $provider->requests['replies'] ?? 0);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function manyThreads(): iterable
    {
        yield 'the detail is known' => [false, false];
        yield 'the task also needs its detail' => [true, false];
        yield 'the replies are no longer there' => [false, true];
    }

    public function testAnAdapterThatDoesNotSayWhichThreadItReadsCountsAttempts(): void
    {
        [$board, $provider] = $this->tasks(1, details: false);
        $provider->threads  = ['c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1, 'c5' => 1];
        $provider->asks     = false;

        $report = $this->host($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertContains('backlog_pending', $this->codes($report));
        self::assertSame([[1, 'pending', SyncBacklogDrainer::NO_PROGRESS]], $this->states($board), 'it waits its turn');
        self::assertLessThan(5, count($this->slices));
    }

    #[DataProvider('versions')]
    public function testATaskThatNeverStopsChangingDoesNotKeepTheRun(int $every, bool $asks, bool $missingFirst, int $kept): void
    {
        [$board, $provider]     = $this->tasks(1, details: false);
        $provider->threads      = ['c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1, 'c5' => 1, 'c6' => 1];
        $provider->asks         = $asks;
        $provider->missingFirst = $missingFirst;
        $this->meanwhile        = function (int $slice) use ($provider, $every): void {
            if ($slice % $every === 0) {
                $provider->details['t1'] = $this->row('t1', 100 + $slice);
                $provider->putTask(self::LIST, $provider->details['t1']);
            }
        };

        $report = $this->host($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertLessThanOrEqual(6, count($this->slices));
        self::assertSame($kept, $this->commentsKept(), 'six comments, and the replies the adapter reaches');
        if (!$asks) {
            self::assertSame([[1, 'pending', SyncBacklogDrainer::NO_PROGRESS]], $this->states($board), 'it waits its turn');
        }
    }

    /** @return iterable<string, array{int, bool, bool, int}> */
    public static function versions(): iterable
    {
        foreach ([1 => 8, 2 => 8, 3 => 10, 5 => 12] as $every => $inOrder) {
            yield 'a new version every ' . $every . ' slices' => [$every, true, true, 12];
            yield 'a new version every ' . $every . ' slices, threads in the order they come' => [$every, true, false, $inOrder];
            yield 'a new version every ' . $every . ' slices, an adapter that does not say which thread it reads' => [$every, false, false, 8];
        }
    }

    public function testAttemptsAreCountedAlsoAfterOneChangeOfTheTask(): void
    {
        [$board, $provider] = $this->tasks(1, details: false);
        $provider->threads  = ['c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1, 'c5' => 1];
        $provider->asks     = false;
        $this->host($board, $provider);
        // Changed since the page read it: only the detail says so.
        $provider->details['t1'] = $this->row('t1', 500);
        $attempts                = [];
        for ($run = 0; $run < 3; ++$run) {
            $attempts[] = $this->states($board)[0];
            $this->due();
            $this->host($board, $provider);
        }

        self::assertSame([[1, 'pending', SyncBacklogDrainer::NO_PROGRESS], [2, 'pending', SyncBacklogDrainer::NO_PROGRESS], [3, 'unavailable', SyncBacklogDrainer::NO_PROGRESS]], $attempts);
    }

    #[DataProvider('rounds')]
    public function testCursorsThatGoRoundDoNotKeepTheRun(int $length): void
    {
        [$board, $provider] = $this->tasks(1, details: false);
        $provider->next     = ['' => 'p1', 'p' . $length => 'p1'];
        for ($i = 1; $i < $length; ++$i) {
            $provider->next['p' . $i] = 'p' . ($i + 1);
        }
        $provider->olderComments = true;

        $report = $this->host($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertContains('backlog_pending', $this->codes($report));
        self::assertSame($length + 1, $this->commentsKept(), 'all of them were read once');
        self::assertSame(2, $this->idle);
    }

    /** @return iterable<string, array{int}> */
    public static function rounds(): iterable
    {
        foreach ([2, 3, 7] as $length) {
            yield $length . ' cursors' => [$length];
        }
    }

    public function testALongImportThatStoresSomethingNewInEachSliceIsNotCut(): void
    {
        // Sixty reads of older comments, one per slice, while the task changes all the time.
        [$board, $provider]      = $this->tasks(1, details: false);
        $provider->olderComments = true;
        $provider->next          = ['' => 'p1'];
        for ($i = 1; $i < 60; ++$i) {
            $provider->next['p' . $i] = 'p' . ($i + 1);
        }
        $this->meanwhile = function (int $slice) use ($provider): void {
            $provider->details['t1'] = $this->row('t1', 100 + $slice);
        };

        $report = $this->host($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame(61, $this->commentsKept());
        self::assertSame([], $this->pendingKinds($board));
        self::assertNotContains('backlog_pending', $this->codes($report));
        self::assertGreaterThan(50, count($this->slices));
        self::assertSame(0, $this->idle);
    }

    public function testALongImportOfDetailsWithNothingToStoreIsNotCut(): void
    {
        // Each slice reads one detail that brings no comment and no file: the rows settled are the progress.
        [$board, $provider]  = $this->tasks(80);
        $provider->onRequest = static function (string $name): void {
            if ($name === 'detail') {
                Clock::get()->sleep(25);
            }
        };

        $report = $this->host($board, $provider);

        self::assertSame(SyncStatus::Succeeded, $report->status);
        self::assertSame([], $this->pendingKinds($board));
        self::assertGreaterThan(70, count($this->slices));
        self::assertSame(0, $this->idle);
    }

    /**
     * @param Closure(string, string): void $onRequest
     */
    #[DataProvider('hosts')]
    public function testEveryRunEnds(Closure $onRequest, SyncStatus $ends, int $tasks = 60, int $pageSize = 100, int $gap = 0, bool $time = false): void
    {
        $this->pageSize      = $pageSize;
        $this->gap           = $gap;
        [$board, $provider]  = $this->tasks($tasks);
        $provider->onRequest = $onRequest;
        if ($time) {
            $provider->withWorkspace('9000001', [new RemotePerson('9001', 'User 9001', null, RemoteRole::Member)])->withTimeEntries([]);
        }

        $report = $this->host($board, $provider, $time);

        self::assertSame($ends, $report->status, (string) json_encode(array_map(static fn (SyncReport $r): string => $r->status->value, $this->slices)));
    }

    /** @return iterable<string, array{0: Closure(string, string): void, 1: SyncStatus, tasks?: int, pageSize?: int, gap?: int, time?: bool}> */
    public static function hosts(): iterable
    {
        $takes = static fn (int $seconds, string ...$names): Closure => static function (string $name) use ($seconds, $names): void {
            if ($names === [] || in_array($name, $names, true)) {
                Clock::get()->sleep($seconds);
            }
        };
        $fails = static fn (int $seconds, ProviderException|RuntimeException $error, string ...$names): Closure => static function (string $name) use ($seconds, $error, $names): void {
            if (in_array($name, $names, true)) {
                Clock::get()->sleep($seconds);

                throw $error;
            }
        };
        $timeout = new ProviderException(ProviderErrorCode::Timeout);
        yield 'the details time out, 10 s each' => [$fails(10, $timeout, 'detail'), SyncStatus::Succeeded, 'tasks' => 5];
        yield 'the details time out, 30 s each' => [$fails(30, $timeout, 'detail'), SyncStatus::Succeeded, 'tasks' => 5];
        yield 'the details and the time in status time out' => [$fails(10, $timeout, 'detail', 'bulk', 'history'), SyncStatus::Succeeded, 'tasks' => 5];
        yield 'the time in status times out' => [$fails(10, $timeout, 'bulk'), SyncStatus::Succeeded];
        yield 'an unexpected error on a detail' => [$fails(1, new RuntimeException('x'), 'detail'), SyncStatus::Succeeded];
        yield 'no detail is found' => [$fails(1, new ProviderException(ProviderErrorCode::NotFound), 'detail'), SyncStatus::Succeeded];
        yield 'every request takes longer than the slice' => [$takes(30), SyncStatus::Succeeded, 'tasks' => 9];
        yield 'more pages than a slice reads' => [$takes(0), SyncStatus::Succeeded, 'tasks' => 45, 'pageSize' => 1];
        yield 'the changes take the whole slice, and the queue is prompt' => [$takes(20, 'tasks', 'detail'), SyncStatus::Succeeded];
        yield 'the changes take the whole slice, and slices start late' => [$takes(30, 'tasks', 'detail'), SyncStatus::Succeeded, 'tasks' => 20, 'gap' => 960];
        yield 'the same with tracked time' => [$takes(30, 'tasks', 'detail', 'time'), SyncStatus::Succeeded, 'tasks' => 10, 'gap' => 960, 'time' => true];
        yield 'the comments time out' => [$fails(1, $timeout, 'comments'), SyncStatus::Failed];
        yield 'the tracked time times out' => [$fails(1, $timeout, 'time'), SyncStatus::Failed, 'time' => true];

        foreach (['tasks', 'scan', 'detail', 'comments', 'bulk', 'time'] as $name) {
            yield 'refused for ever at: ' . $name => [static fn (string $asked): mixed => $asked === $name ? throw new RateLimitedException(30) : null, in_array($name, ['detail', 'bulk'], true) ? SyncStatus::Succeeded : SyncStatus::RateLimited, 'time' => $name === 'time'];
        }
        // One request a minute is the page of tasks, read again each time.
        foreach ([1, 2, 3, 5, 7] as $quota) {
            foreach ([0, 9] as $seconds) {
                yield $quota . ' requests a minute, ' . $seconds . ' s each' => [self::quota($quota, $seconds), $quota === 1 ? SyncStatus::RateLimited : SyncStatus::Succeeded, 'tasks' => 20];
            }
        }
    }

    /** What the host queues: the next slice at once after `paused`, after the wait the report gives when limited. */
    private function host(TaskBoard $board, ScriptedTaskProvider $provider, bool $time = false): SyncReport
    {
        $this->slices = [];
        $this->idle   = 0;
        $before       = $this->durable($board);
        $idle         = 0;
        $most         = [];
        for ($slice = 1;; ++$slice) {
            if ($slice > 1 && $this->meanwhile instanceof Closure) {
                ($this->meanwhile)($slice);
            }
            $report         = $this->sync($board, $provider, timeBudgetSeconds: 25, maxPages: 20, timeEntries: $time);
            $this->slices[] = $report;
            if (!$report->status->isResumable()) {
                return $report;
            }
            $now = $this->durable($board);
            if ($report->status === SyncStatus::Paused) {
                self::assertNotSame($before, $now, 'slice ' . $slice . ' answered paused and kept nothing new');
                $new        = array_filter($this->reached($report), static fn (int $value, string $what): bool => $value > ($most[$what] ?? 0), ARRAY_FILTER_USE_BOTH);
                $most       = [...$most, ...$new];
                $idle       = $new === [] ? $idle + 1 : 0;
                $this->idle = max($this->idle, $idle);
                self::assertLessThanOrEqual(2, $idle, 'slices queued at once with nothing new in them');
            } else {
                self::assertGreaterThanOrEqual(1, $report->retryAfterSeconds, 'a limit says how long to wait');
                Clock::get()->sleep((int) $report->retryAfterSeconds);
                if ($slice === self::MOST_SLICES - 1) {
                    return $report; // Refused for ever, each time with a wait: no loop.
                }
            }
            self::assertLessThan(self::MOST_SLICES, $slice, 'the run does not end');
            $before = $now;
            Clock::get()->sleep($this->gap);
        }
    }

    /**
     * How far a run got: numbers that only grow when something is stored, or read or tried for the first time.
     *
     * @return array<string, int>
     */
    private function reached(SyncReport $report): array
    {
        $db = $this->em->getConnection();

        return [
            'pages'    => $report->completingDetails() ? 0 : count($this->slices),
            'comments' => $this->commentsKept(),
            'rows'     => (int) $db->fetchOne("SELECT COUNT(*) FROM task_board_sync_backlog WHERE state = 'done'"),
            'attempts' => (int) $db->fetchOne('SELECT SUM(attempts) FROM task_board_sync_backlog'),
        ];
    }

    /** Everything the run keeps, without what only counts its slices. */
    private function durable(TaskBoard $board): string
    {
        $db     = $this->em->getConnection();
        $cursor = $this->connectionOf($board)?->getCursor()?->toArray() ?? [];

        return json_encode([
            $db->fetchAllAssociative('SELECT kind, item_id, state, attempts, cursor_value, remote_marker FROM task_board_sync_backlog ORDER BY kind, item_id'),
            $db->fetchAllAssociative('SELECT external_id, remote_meta, pending_reads FROM task_board_sync_items ORDER BY external_id'),
            $this->commentsKept(),
            count(RecordingTimeSink::$calls),
            array_diff_key($cursor, array_flip(['drainStalls', 'drainLeast', 'drainStored', 'caughtUp'])),
        ], JSON_THROW_ON_ERROR);
    }

    private function commentsKept(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_sync_comments');
    }

    /** A provider that serves `$quota` requests per minute, each of which takes `$seconds`. */
    private static function quota(int $quota, int $seconds): Closure
    {
        $served = [];

        return static function () use ($quota, $seconds, &$served): void {
            $now    = Clock::get()->now()->getTimestamp();
            $served = array_values(array_filter($served, static fn (int $at): bool => $at > $now - 60));
            if (count($served) >= $quota) {
                throw new RateLimitedException($served[0] + 60 - $now);
            }
            $served[] = $now;
            Clock::get()->sleep($seconds);
        };
    }

    /**
     * @return array{0: TaskBoard, 1: ScriptedTaskProvider}
     */
    private function tasks(int $count, bool $details = true): array
    {
        self::mockTime('2031-01-01 10:00:00 UTC');
        $board    = $this->board();
        $provider = new ScriptedTaskProvider(pageSize: $this->pageSize);
        $provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, null, true, false, $count));
        $this->provider = $provider;
        foreach (range(1, $count) as $i) {
            $provider->putTask(self::LIST, $this->row('t' . $i, $i, attachmentsKnown: !$details));
            $provider->details['t' . $i] = $this->row('t' . $i, $i);
        }

        return [$board, $provider];
    }
}
