<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;

use function array_chunk;
use function array_keys;
use function intdiv;
use function is_numeric;
use function is_scalar;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the default {@see TaskTimeTotalsInterface} — one `SUM(minutes) … GROUP BY task`
 * per 500 tasks over the entries that are not voided. A task whose `timeEntries` are already in memory (initialised, or a
 * new task) is summed in PHP, so an entry added in this request and not flushed yet still counts, as with
 * {@see Task::getLoggedMinutes()}. Plain SELECTs, no lock; it keeps nothing between calls (worker safe).
 */
final readonly class DoctrineTaskTimeTotals implements TaskTimeTotalsInterface
{
    /** Ids per query (the SQLite parameter limit), as the repository's other id lists. */
    public const ID_CHUNK = 500;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function loggedMinutes(iterable $tasks): array
    {
        $totals  = [];
        $pending = [];
        foreach ($tasks as $task) {
            $entries = $task->getTimeEntries();
            if ($entries instanceof PersistentCollection && !$entries->isInitialized()) {
                $totals[$task->getId()]  = intdiv($task->getTotalTimeSeconds(), 60);
                $pending[$task->getId()] = true;

                continue;
            }
            $totals[$task->getId()] = $task->getLoggedMinutes();
        }

        foreach (array_chunk(array_keys($pending), self::ID_CHUNK) as $chunk) {
            /** @var list<array{task: mixed, minutes: mixed}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(e.task) AS task', 'SUM(e.minutes) AS minutes')
                ->from(TaskTimeEntry::class, 'e')
                ->where('e.task IN (:ids)')
                ->andWhere('e.voidedAt IS NULL')
                ->groupBy('e.task')
                ->setParameter('ids', $chunk)
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as $row) {
                $id = is_scalar($row['task']) ? (string) $row['task'] : null;
                if ($id !== null && isset($totals[$id]) && is_numeric($row['minutes'])) {
                    $totals[$id] += (int) $row['minutes'];
                }
            }
        }

        return $totals;
    }
}
