<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Bridge\TimeTrack;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Service\TaskTimeTrackTotals;
use Nowo\TimeTrackBundle\Repository\TaskEffortRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_map;
use function count;
use function is_string;
use function sprintf;

/**
 * Since 3.9.0 (audit ZFT-I1): sets every task's `total_time_seconds` to what TimeTrack counts for it now — the sum of its
 * non-voided entries (`TaskEffortRepositoryInterface::loggedSecondsByTask()`, TimeTrack >= 2.5). For a host that voided or
 * corrected entries with TimeTrack >= 2.5 while on TaskBoard <= 3.8 (whose totals did not follow): run it once after the
 * upgrade, while no time is being tracked. 500 tasks a unit, keyset on the id; `--board` one board, `--dry-run` counts only.
 * Manual entries are not part of this total (they are added when read). Registered with TimeTrack >= 2.5 only.
 * Since 3.9.1 each unit also drops the ledger rows of its tasks and moves the ledger's epoch to now
 * ({@see TaskTimeTrackTotals::recompute()}), so a later change of those entries starts from the recomputed total.
 */
#[AsCommand(
    name: 'nowo:task-board:time-track:recompute-totals',
    description: 'Set each task\'s tracked total to the sum of its non-voided TimeTrack entries (one-off, after upgrading to 3.9 from a TimeTrack >= 2.5 setup).',
)]
final class TaskBoardRecomputeTimeTrackTotalsCommand extends Command
{
    private const BATCH = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TaskTimeTrackTotals $totals,
        // TimeTrack's entry repository (its TimeEntryRepositoryInterface service); null when TimeTrack has none.
        private readonly ?TaskEffortRepositoryInterface $effort = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('board', null, InputOption::VALUE_REQUIRED, 'Only the tasks of this board (its id)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count the totals that differ, change nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->effort instanceof TaskEffortRepositoryInterface) {
            $io->error('TimeTrack\'s entry repository (TaskEffortRepositoryInterface) is not available.');

            return Command::FAILURE;
        }
        $effort  = $this->effort;
        $board   = $input->getOption('board');
        $dryRun  = $input->getOption('dry-run') === true;
        $after   = '';
        $seen    = 0;
        $changed = 0;
        do {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('t.id AS id', 't.totalTimeSeconds AS total')
                ->from(Task::class, 't')
                ->where('t.id > :after')
                ->setParameter('after', $after)
                ->orderBy('t.id', 'ASC')
                ->setMaxResults(self::BATCH);
            if (is_string($board) && $board !== '') {
                $builder->andWhere('IDENTITY(t.board) = :board')->setParameter('board', $board);
            }
            /** @var list<array{id: string, total: int|string}> $rows */
            $rows = $builder->getQuery()->getArrayResult();
            if ($rows === []) {
                break;
            }
            $ids     = array_map(static fn (array $row): string => (string) $row['id'], $rows);
            $seconds = $effort->loggedSecondsByTask($ids);
            $seen += count($rows);
            if ($dryRun) {
                foreach ($rows as $row) {
                    $changed += (int) ((int) $row['total'] !== ($seconds[(string) $row['id']] ?? 0));
                }
            } else {
                $changed += count($this->totals->recompute($ids, $seconds));
            }
            $after = $ids[count($ids) - 1];
            $this->entityManager->clear();
        } while (count($rows) === self::BATCH);

        $io->success(sprintf($dryRun ? '%d of %d task totals differ from TimeTrack (dry run: nothing changed).' : '%d of %d task totals set to what TimeTrack counts.', $changed, $seen));

        return Command::SUCCESS;
    }
}
