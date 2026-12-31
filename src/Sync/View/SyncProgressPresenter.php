<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\View;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\CoreExtension;

use function date_default_timezone_get;
use function in_array;
use function min;

/**
 * Since 3.35.1: how a run that is still going is shown, the same on the connection page, the plan page, the board strip and
 * in their JSON: the step, the tasks done, the details left and the pace. A number nobody measured is not shown: no bar
 * value without a total, no time left without a pace. A run that ended says how ({@see outcome()}), never the step it was at.
 * Stateless.
 *
 * @phpstan-type ProgressView array{phase: string, phaseLabel: string, totalKind: string, bar: array{value: int, max: int}|null, details: array{pending: int, minutes: int|null}|null, at: DateTimeImmutable|null, line: string}
 */
final readonly class SyncProgressPresenter
{
    private const DOMAIN = 'NowoTaskBoardBundle';

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return ProgressView
     */
    public function present(SyncReport $report, SyncStatus $status): array
    {
        $phase   = $report->progress->phase ?? SyncProgress::TASKS;
        $label   = $this->trans('task_board.sync.progress.phase.' . $phase);
        $details = $report->completingDetails() ? ['pending' => $report->detailsPending(), 'minutes' => $report->detailsMinutes()] : null;
        $kind    = $report->totalKind();
        $bar     = null;
        $line    = $label;
        if ($details !== null) {
            $line    = $this->details($details['pending'], $details['minutes']);
            $drained = $report->stat(SyncBacklogDrainer::STAT_DRAINED);
            $bar     = $drained > 0 ? ['value' => $drained, 'max' => $drained + $details['pending']] : null;
        } elseif (in_array($phase, [SyncProgress::TASKS, SyncProgress::CONTENTS], true)) {
            $done = $report->processed();
            if ($kind !== 'unknown') {
                $bar = ['value' => min($done, (int) $report->total), 'max' => (int) $report->total];
            }
            $line .= ': ' . $this->tasks($done, $kind === 'unknown' ? null : $report->total);
        }
        if ($status->isTerminal()) {
            $line = $this->outcome($report, $status) ?? $this->trans('task_board.sync.progress.phase.' . SyncProgress::DONE);
        } elseif ($status === SyncStatus::RateLimited) {
            $line = $this->trans('task_board.sync.status.rate_limited') . ' · ' . $line;
        }

        return ['phase' => $phase, 'phaseLabel' => $label, 'totalKind' => $kind, 'bar' => $bar, 'details' => $details, 'at' => $report->progress?->at, 'line' => $line];
    }

    /**
     * How a run ended, when there is something to say: it failed (and why: a translated code of the report, never what the
     * provider answered; left out for whoever does not manage the connection), it was stopped, a limit refused it, or it ended
     * with details still to read. Null for a run that is going or that left nothing.
     */
    public function outcome(SyncReport $report, SyncStatus $status, bool $reasons = true): ?string
    {
        return match ($status) {
            SyncStatus::Failed    => $this->trans('task_board.sync.outcome.failed') . ($reasons ? ' ' . $this->reason($report) : ''),
            SyncStatus::Cancelled => $this->trans('task_board.sync.outcome.cancelled'),
            SyncStatus::Refused   => $this->known('task_board.sync.refusal.' . ($report->refusalCode ?? 'limit')) ?? $this->trans('task_board.sync.refusal.limit'),
            SyncStatus::Succeeded => $this->pending($report),
            default               => null,
        };
    }

    private function reason(SyncReport $report): string
    {
        $error = $report->errors[0] ?? null;

        return ($error === null ? null : $this->known($error->messageKey(), $error->params)) ?? $this->trans('task_board.sync.error.internal');
    }

    private function pending(SyncReport $report): ?string
    {
        foreach ($report->warnings as $warning) {
            if ($warning->code === 'backlog_pending') {
                return $this->trans($warning->messageKey(), $warning->params);
            }
        }

        return null;
    }

    /**
     * The text of a key, or null when nobody wrote it (a host's own code).
     *
     * @param array<string, int|string> $parameters
     */
    private function known(string $key, array $parameters = []): ?string
    {
        $text = $this->trans($key, $parameters);

        return $text === $key ? null : $text;
    }

    /** "Tasks imported; completing details (N pending)", with the time left when it was measured. */
    public function details(int $pending, ?int $minutes): string
    {
        $text = $this->trans('task_board.sync.progress.details', ['%count%' => $pending]);

        return $minutes === null ? $text : $text . ' ' . $this->trans('task_board.sync.progress.details_minutes', ['%count%' => $minutes]);
    }

    /** "N of about M tasks", or "N tasks so far" when nobody knows the total. */
    public function tasks(int $done, ?int $total): string
    {
        return $total === null
            ? $this->trans('task_board.sync.progress.tasks_so_far', ['%count%' => $done])
            : $this->trans('task_board.sync.progress.tasks_of', ['%done%' => (string) $done, '%count%' => $total]);
    }

    /**
     * The keys the progress endpoints add to their answer (`$twig`: whose time zone the pages use).
     *
     * @param ProgressView $view
     *
     * @return array{phase: string, phaseLabel: string, totalKind: string, bar: array{value: int, max: int}|null, details: array{pending: int, minutes: int|null}|null, line: string, lastProgressAt: string|null, lastProgress: string|null}
     */
    public function json(array $view, ?Environment $twig = null): array
    {
        $at = $view['at'];
        unset($view['at']);

        return $view + ['lastProgressAt' => $at?->format(DateTimeInterface::ATOM), 'lastProgress' => $at?->setTimezone($twig?->getExtension(CoreExtension::class)->getTimezone() ?? new DateTimeZone(date_default_timezone_get()))->format('H:i:s')];
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, self::DOMAIN);
    }
}
