<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrain;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\View\SyncProgressPresenter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

use const DATE_ATOM;
use const PHP_INT_MAX;

/**
 * Since 3.35.1: what a report says about a run that is going — the tasks done inside a page, what its total is worth, the
 * details left and the time they need — and that no number is shown that nobody knows.
 */
final class SyncProgressTest extends TestCase
{
    public function testATaskCountsOnceItsFilesAndCommentsAreDone(): void
    {
        $report = $this->report(['created' => 60, 'unchanged' => 10, 'progress' => ['phase' => SyncProgress::CONTENTS, 'left' => 25, 'at' => '2031-01-01T10:00:00+00:00']]);
        self::assertSame(45, $report->processed());
        self::assertSame(['phase' => 'contents', 'left' => 25, 'at' => '2031-01-01T10:00:00+00:00'], $report->toArray()['progress']);

        // A run recorded by an older version, or broken data: as before.
        self::assertSame(70, $this->report(['created' => 60, 'unchanged' => 10])->processed());
        self::assertNull($this->report([])->progress);
        self::assertSame(['phase' => 'tasks', 'left' => 0, 'at' => null], SyncProgress::fromValue(['phase' => 'x', 'left' => -4, 'at' => 'never'])?->toArray());
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('totals')]
    public function testWhatTheTotalIsWorth(string $kind, array $data): void
    {
        self::assertSame($kind, $this->report($data)->totalKind());
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function totals(): iterable
    {
        yield 'none given' => ['unknown', ['created' => 4]];
        yield 'zero' => ['unknown', ['total' => 0]];
        yield 'the provider\'s count' => ['estimated', ['total' => 10, 'created' => 4]];
        yield 'past it: subtasks and closed tasks were not counted' => ['unknown', ['total' => 10, 'created' => 11]];
        yield 'every task read' => ['exact', ['total' => 10, 'created' => 11, 'progress' => ['phase' => SyncProgress::DELETIONS]]];
        yield 'ended' => ['estimated', ['status' => 'succeeded', 'total' => 10, 'created' => 10]];
    }

    public function testTheTimeLeftIsMeasuredOrNotSaid(): void
    {
        $stats = [SyncReport::DETAILS_DUE => 90, SyncReport::DETAILS_DUE_UNITS => 60, SyncReport::DETAILS_UNITS => 20, SyncReport::DETAILS_SINCE => 1000, SyncReport::DETAILS_UNTIL => 1060];
        self::assertSame(3, $this->report(['stats' => $stats])->detailsMinutes(), '60 requests at 20 a minute');
        self::assertSame(1, $this->report(['stats' => $stats])->detailsMinutes(2));
        foreach ([[SyncReport::DETAILS_UNITS => 0], [SyncReport::DETAILS_DUE_UNITS => 0], [SyncReport::DETAILS_UNTIL => 1009], [SyncReport::DETAILS_UNTIL => 0]] as $without) {
            self::assertNull($this->report(['stats' => $without + $stats])->detailsMinutes());
        }
    }

    public function testNothingIsShownThatNobodyKnows(): void
    {
        $presenter = $this->presenter();
        $at        = new DateTimeImmutable('2031-01-01T10:00:00+00:00');

        $unknown = $presenter->present($this->report(['created' => 1, 'progress' => ['phase' => SyncProgress::TASKS, 'left' => 0, 'at' => $at->format(DATE_ATOM)]]), SyncStatus::Running);
        self::assertSame([null, 'unknown', 'Importing tasks: 1 task so far'], [$unknown['bar'], $unknown['totalKind'], $unknown['line']]);
        self::assertEquals($at, $unknown['at']);

        $known = $presenter->present($this->report(['created' => 3, 'total' => 10, 'progress' => ['phase' => SyncProgress::TASKS]]), SyncStatus::Running);
        self::assertSame([['value' => 3, 'max' => 10], 'Importing tasks: 3 of about 10 tasks'], [$known['bar'], $known['line']]);

        $time = $presenter->present($this->report(['progress' => ['phase' => SyncProgress::TIME]]), SyncStatus::Running);
        self::assertSame([null, 'Reading tracked time'], [$time['bar'], $time['line']]);
        self::assertSame([null, null], [$presenter->json($time)['lastProgressAt'], $presenter->json($time)['lastProgress']]);
        self::assertSame($at->format(DATE_ATOM), $presenter->json($unknown)['lastProgressAt']);
    }

    public function testTheDetailsLeftAreSaidAndNeverCompleted(): void
    {
        $presenter = $this->presenter();
        $stats     = [SyncReport::DETAILS_DUE => 30, SyncReport::DETAILS_DUE_UNITS => 30, SyncBacklogDrainer::STAT_DRAINED => 10];
        $data      = ['progress' => ['phase' => SyncProgress::DETAILS], 'stats' => $stats];

        $view = $presenter->present($this->report($data), SyncStatus::Running);
        self::assertSame([['pending' => 30, 'minutes' => null], ['value' => 10, 'max' => 40], 'Tasks imported; completing details (30 pending).'], [$view['details'], $view['bar'], $view['line']]);

        $measured = $presenter->present($this->report(['status' => 'rate_limited', 'progress' => ['phase' => SyncProgress::DETAILS], 'stats' => $stats + [SyncReport::DETAILS_UNITS => 10, SyncReport::DETAILS_SINCE => 1000, SyncReport::DETAILS_UNTIL => 1060]]), SyncStatus::RateLimited);
        self::assertStringEndsWith('· Tasks imported; completing details (30 pending). About 3 minutes left.', $measured['line']);

        // The run ended: its details are not "being completed" any more.
        self::assertFalse($this->report(['status' => 'succeeded'] + $data)->completingDetails());
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('ends')]
    public function testARunThatEndedSaysHowAndNeverTheStepItWasAt(?string $outcome, string $line, SyncStatus $status, array $data): void
    {
        $presenter = $this->presenter();
        $report    = $this->report($data + ['status' => $status->value, 'created' => 5, 'total' => 24, 'progress' => ['phase' => SyncProgress::TASKS]]);

        self::assertSame($outcome, $presenter->outcome($report, $status));
        self::assertSame([$line, ['value' => 5, 'max' => 24]], [$presenter->present($report, $status)['line'], $presenter->present($report, $status)['bar']]);
    }

    /** @return iterable<string, array{string|null, string, SyncStatus, array<string, mixed>}> */
    public static function ends(): iterable
    {
        $timeout  = 'The sync failed. The provider did not answer in time.';
        $internal = 'The sync failed. The sync stopped because of an error. Nothing of the page in progress was written.';
        $limit    = 'A limit stopped the sync: nothing of the page in progress was written.';
        $pending  = '1 item is still to read from the provider; the next runs continue.';
        yield 'failed, and why' => [$timeout, $timeout, SyncStatus::Failed, ['errors' => [['code' => 'timeout', 'params' => []]]]];
        yield 'failed, a code nobody wrote a text for' => [$internal, $internal, SyncStatus::Failed, ['errors' => [['code' => 'no_such_code', 'params' => []]]]];
        yield 'failed without a code' => [$internal, $internal, SyncStatus::Failed, []];
        yield 'stopped' => ['The sync was stopped.', 'The sync was stopped.', SyncStatus::Cancelled, []];
        yield 'refused' => ['The storage limit was reached.', 'The storage limit was reached.', SyncStatus::Refused, ['refusalCode' => 'storage']];
        yield 'refused with a code of the host' => [$limit, $limit, SyncStatus::Refused, ['refusalCode' => 'host_code']];
        yield 'refused without a code' => [$limit, $limit, SyncStatus::Refused, []];
        yield 'details left' => [$pending, $pending, SyncStatus::Succeeded, ['warnings' => [['code' => 'backlog_failed', 'params' => []], ['code' => 'backlog_pending', 'params' => ['%count%' => '1']]]]];
        yield 'ended well' => [null, 'Finished', SyncStatus::Succeeded, []];
    }

    public function testWhoDoesNotManageTheConnectionIsNotToldWhy(): void
    {
        $presenter = $this->presenter();
        self::assertSame('The sync failed.', $presenter->outcome($this->report(['errors' => [['code' => 'auth_failed', 'params' => []]]]), SyncStatus::Failed, false));
        self::assertNull($presenter->outcome($this->report([]), SyncStatus::Running));
    }

    public function testADrainSharesItsUnitsAndItsTime(): void
    {
        $drain = new SyncBacklogDrain(5, null, 100);
        $drain->halve(40);
        self::assertSame([2, false, true], [$drain->available(), $drain->isOver(69), $drain->isOver(70)]);
        $drain->whole();
        self::assertSame([5, false, true], [$drain->available(), $drain->isOver(99), $drain->isOver(100)]);

        $free = new SyncBacklogDrain(4, null, null);
        $free->halve(40);
        self::assertSame([2, false], [$free->available(), $free->isOver(PHP_INT_MAX)]);
    }

    /** @param array<string, mixed> $data */
    private function report(array $data): SyncReport
    {
        return SyncReport::fromArray($data + ['status' => 'running']);
    }

    private function presenter(): SyncProgressPresenter
    {
        $translator = new Translator('en');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__ . '/../../../src/Resources/translations/NowoTaskBoardBundle.en.yaml', 'en', 'NowoTaskBoardBundle');

        return new SyncProgressPresenter($translator);
    }
}
