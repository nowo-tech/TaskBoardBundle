<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Service\TaskTimeHostRow;
use Nowo\TaskBoardBundle\Service\TaskTimeHostStoreInterface;
use Nowo\TaskBoardBundle\ValueObject\TaskSnapshot;

use function count;
use function sprintf;

/**
 * Since 3.13.0 (TB-1): the host's time store of the functional kernels (used when a test sets time_entries.host_store).
 * It keeps what it is asked to log (static, reset by each test) and refuses with `$refuse` when a test sets one.
 */
final class ScriptedTimeHostStore implements TaskTimeHostStoreInterface
{
    /** @var list<array{task: string, tenant: ?string, user: object, minutes: int, day: string, note: ?string, billable: ?bool}> */
    public static array $logged = [];

    /** @var list<TaskTimeHostRow> rows answered by rows() (besides one per logged entry) */
    public static array $rows = [];

    /** A refusal code the next logs throw (null: accepted). */
    public static ?string $refuse = null;

    /** @var list<array{task: string, limit: int}> */
    public static array $asked = [];

    public static function reset(): void
    {
        self::$logged = [];
        self::$rows   = [];
        self::$refuse = null;
        self::$asked  = [];
    }

    public function log(TaskSnapshot $task, object $user, int $minutes, DateTimeImmutable $day, ?string $note, ?bool $billable): string
    {
        if (self::$refuse !== null) {
            throw new TaskTimeLogRefusedException(self::$refuse);
        }
        self::$logged[] = ['task' => $task->id, 'tenant' => $task->tenantKey, 'user' => $user, 'minutes' => $minutes, 'day' => $day->format('Y-m-d H:i'), 'note' => $note, 'billable' => $billable];

        return sprintf('host-%d', count(self::$logged));
    }

    public function rows(TaskSnapshot $task, object $viewer, int $limit): array
    {
        self::$asked[] = ['task' => $task->id, 'limit' => $limit];
        $rows          = self::$rows;
        foreach (self::$logged as $i => $entry) {
            if ($entry['task'] === $task->id) {
                $rows[] = new TaskTimeHostRow(sprintf('host-%d', $i + 1), 'Host person', new DateTimeImmutable($entry['day']), $entry['minutes'], $entry['note'], $entry['billable'], false, false, null, null);
            }
        }

        return $rows;
    }
}
