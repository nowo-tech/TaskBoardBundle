<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskTimeLoggedEvent;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Support\ActorId;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function in_array;
use function preg_match;
use function str_starts_with;
use function strlen;
use function strncasecmp;
use function substr;
use function trim;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): *Log time* into the host's store (`time_entries.host_store`). Registered only
 * when a store is configured; the task page and `ManualTaskApiTimeEntries` then call it instead of
 * {@see TaskTimeLogger::log()}, so the bundle writes no `task_board_task_time_entries` row.
 *
 * Like the logger it trusts its caller for access (the controller and the API check it first). The store applies the
 * period lock and its own rules; a refusal ({@see TaskTimeLogRefusedException}) writes nothing here. An accepted log is
 * recorded in the task's history (`time_logged`, as the bundle's own entries) and dispatches `TASK_TIME_LOGGED` with the
 * host's entry id after the save ({@see TaskEventDeferral}). The task's total is not touched: the host's store counts it
 * (TimeTrack's entry events reach TaskBoard's ledger), so it is never counted twice. Stateless (REQ-RUNTIME-003).
 *
 * Ordering (audit ZHA-I2): the host's store writes (and commits) its entry first; the history row is saved afterwards in
 * the bundle's own unit of work. A failure after the store's commit leaves the host's entry without the history row and
 * the event (the time itself is kept and counted); a refusal writes nothing.
 */
final readonly class TaskTimeHostLogger
{
    /** The most host rows the task's Time section lists. */
    public const ROWS_LIMIT = 200;

    public function __construct(
        private TaskTimeHostStoreInterface $store,
        private TaskRepositoryInterface $taskRepository,
        private TaskChangeRecorder $changeRecorder,
        private ?EventDispatcherInterface $eventDispatcher = null,
        // TaskBoard rows the application's manager holds are read again by id at each write entry (as the logger).
        private ?TaskBoardEntityManager $rows = null,
    ) {
    }

    /**
     * Logs the time in the host's store; returns the host's entry id.
     *
     * @throws TaskTimeLogRefusedException
     */
    public function log(Task $task, object $user, int $minutes, DateTimeImmutable $day, ?string $note = null, ?bool $billable = null): string
    {
        $task = $this->rows instanceof TaskBoardEntityManager ? $this->rows->attach($task) : $task;
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $day  = $day->setTime(0, 0);
        // @igor-ignore - Delegates to the host's store; this service keeps nothing.
        $id = $this->store->log(Snapshots::task($task), $user, $minutes, $day, $note, $billable);

        $this->changeRecorder->record($task, $user, TaskChangeType::TimeLogged, null, (string) $minutes, $day->format('Y-m-d'));
        $this->taskRepository->save($task);
        $board = $task->getBoard();
        $actor = ActorId::of($user);
        $event = new TaskTimeLoggedEvent($id, $task->getId(), $board->getId(), $board->getTenantKey(), $actor, $minutes, $day->format('Y-m-d'), $actor, $this->changeRecorder->currentCause());
        if ($this->eventDispatcher instanceof TaskEventDeferral) {
            $this->eventDispatcher->dispatchSaved($event, TaskBoardEvents::TASK_TIME_LOGGED);

            return $id;
        }
        $this->eventDispatcher?->dispatch($event, TaskBoardEvents::TASK_TIME_LOGGED);

        return $id;
    }

    /**
     * The host's entries of the task the viewer may see (at most {@see self::ROWS_LIMIT}). `$origin`: the request's
     * `scheme://host[:port]`, the only absolute origin a row's links may point at (audit ZHA-L4).
     *
     * @return list<TaskTimeHostRow>
     */
    public function rows(Task $task, object $viewer, ?string $origin = null): array
    {
        $rows = $this->store->rows(Snapshots::task($task), $viewer, self::ROWS_LIMIT);

        // Only rows, and a store that answers more than it was asked for is cut (never trusted to page itself).
        $rows = array_slice(array_values(array_filter($rows, static fn (mixed $row): bool => $row instanceof TaskTimeHostRow)), 0, self::ROWS_LIMIT);

        // Audit ZHA-L4: the action links stay only when they are local (path-absolute or same-origin http(s)).
        return array_map(fn (TaskTimeHostRow $row): TaskTimeHostRow => $this->safeLinks($row, $origin), $rows);
    }

    /**
     * Since 3.13.0 (audit ZHA-L4): a link the page may render — a path-absolute URL (`/…`, never `//…` or `/\…`) or an
     * http(s) URL of `$origin` (the request's scheme and host); anything else (another host, `javascript:`, a relative
     * path) is null, so the row shows no action.
     */
    public static function safeUrl(?string $url, ?string $origin): ?string
    {
        if ($url === null || $url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return null;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }
        if ($origin === null || preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }
        $length = strlen($origin);

        return strncasecmp($url, $origin, $length) === 0 && in_array(substr($url, $length, 1), ['', '/', '?', '#'], true) ? $url : null;
    }

    private function safeLinks(TaskTimeHostRow $row, ?string $origin): TaskTimeHostRow
    {
        $void     = self::safeUrl($row->voidUrl, $origin);
        $billable = self::safeUrl($row->billableUrl, $origin);
        if ($void === $row->voidUrl && $billable === $row->billableUrl) {
            return $row;
        }

        return new TaskTimeHostRow($row->id, $row->userLabel, $row->day, $row->minutes, $row->note, $row->billable, $row->voided, $row->locked, $void, $billable);
    }
}
