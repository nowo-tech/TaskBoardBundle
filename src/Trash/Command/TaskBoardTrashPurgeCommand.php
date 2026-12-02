<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash\Command;

use Nowo\TaskBoardBundle\Trash\TaskBoardTrashInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_numeric;
use function sprintf;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.enabled`): the retention purge — erases the trash batches older than their tenant's
 * retention ({@see TaskBoardTrashInterface::purgeExpired()}), oldest first, tracked time kept (detached). Run it from cron,
 * or call purgeExpired() from a Messenger handler.
 */
#[AsCommand(name: 'nowo:task-board:trash:purge', description: 'Delete for good the trash batches past their retention (tracked time is kept)')]
final class TaskBoardTrashPurgeCommand extends Command
{
    public function __construct(
        private readonly TaskBoardTrashInterface $trash,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would be deleted; delete nothing')
            ->addOption('max-batches', null, InputOption::VALUE_REQUIRED, 'The most batches one run deletes', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $max = $input->getOption('max-batches');
        if (!is_numeric($max) || (int) $max < 1) {
            $output->writeln('<error>--max-batches must be a positive integer.</error>');

            return Command::INVALID;
        }
        $dryRun = (bool) $input->getOption('dry-run');
        $result = $this->trash->purgeExpired($this->clock->now(), (int) $max, $dryRun);
        $output->writeln(sprintf($dryRun ? '%d expired batches (%d tasks) would be deleted.' : '%d expired batches deleted (%d tasks).', $result['batches'], $result['tasks']));

        return Command::SUCCESS;
    }
}
