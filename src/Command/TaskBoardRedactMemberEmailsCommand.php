<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Command;

use InvalidArgumentException;
use Nowo\TaskBoardBundle\PersonalData\MemberEmailRedactor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_column;
use function array_keys;
use function array_map;
use function array_sum;
use function ctype_digit;
use function is_string;
use function sprintf;

/**
 * Since 3.34.0 (owner decision 2026-12-28, Q9 b): rewrites the user names stored as an e-mail before 3.34.0 to the user's
 * current name ({@see MemberEmailRedactor}). Run it once after the upgrade (a deploy step); safe to run again (a second run
 * changes nothing). `--after` resumes an interrupted run from the last cursor it printed.
 */
#[AsCommand(
    name: 'nowo:task-board:redact-member-emails',
    description: 'Rewrite user names stored as an e-mail (activity, authors, creators, answerers) to the user\'s current name. Safe to run again.',
)]
final class TaskBoardRedactMemberEmailsCommand extends Command
{
    public function __construct(private readonly MemberEmailRedactor $redactor)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count what would be rewritten, change nothing')
            ->addOption('batch', null, InputOption::VALUE_REQUIRED, 'Rows read per query', (string) MemberEmailRedactor::DEFAULT_BATCH)
            ->addOption('after', null, InputOption::VALUE_REQUIRED, 'Resume after this cursor (<target>@<id>, as a previous run printed it)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io     = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run') === true;
        $batch  = $input->getOption('batch');
        if (!is_string($batch) || !ctype_digit($batch) || (int) $batch < 1) {
            $io->error('--batch must be a positive integer.');

            return Command::INVALID;
        }
        $after = $input->getOption('after');
        try {
            $report = $this->redactor->run((int) $batch, $dryRun, is_string($after) && $after !== '' ? $after : null, static function (string $target, string $cursor, int $scanned, int $changed) use ($output, $dryRun): void {
                // After every batch: an interrupted run resumes with --after=<the last cursor printed>.
                $output->writeln(sprintf('%s: %d row(s) read, %d value(s) %s. Cursor: %s', $target, $scanned, $changed, $dryRun ? 'to rewrite' : 'rewritten', $cursor));
            });
        } catch (InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $io->table(['Column', 'Rows read', $dryRun ? 'Would rewrite' : 'Rewritten'], array_map(static fn (string $target, array $row): array => [$target, $row['scanned'], $row['changed']], array_keys($report), $report));
        $changed = array_sum(array_column($report, 'changed'));
        $io->success(sprintf($dryRun ? 'Dry run: %d value(s) would be rewritten. Nothing was changed.' : '%d value(s) rewritten.', $changed));

        return Command::SUCCESS;
    }
}
