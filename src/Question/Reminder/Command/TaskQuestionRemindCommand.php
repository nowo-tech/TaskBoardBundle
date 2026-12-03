<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Question\Reminder\Command;

use Nowo\TaskBoardBundle\Question\Reminder\TaskQuestionReminder;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function ctype_digit;
use function is_string;
use function sprintf;

/**
 * Since 3.17.0 (Beacon spec 242 T004, `task_questions.reminders.enabled`): announces the due reminders of open questions
 * ({@see TaskQuestionReminder}): run it from cron once a day or more often — each reminder goes out once.
 */
#[AsCommand(name: 'nowo:task-board:questions:remind', description: 'Announce the due-soon and overdue reminders of open questions (each once)')]
final class TaskQuestionRemindCommand extends Command
{
    public function __construct(
        private readonly TaskQuestionReminder $reminder,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('before', null, InputOption::VALUE_REQUIRED, 'Days before the due date for "due soon" (0 – 365)', '1')
            ->addOption('after', null, InputOption::VALUE_REQUIRED, 'Days after the due date for "overdue" (1 – 365)', '1')
            ->addOption('lookback', null, InputOption::VALUE_REQUIRED, 'How many more days back "overdue" looks (0 – 365)', '7')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'The most questions of each kind one run reads (1 – 500)', '500')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count the reminders; write and announce nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $before   = $this->days($input, $output, 'before', 0, TaskQuestionReminder::MAX_DAYS);
        $after    = $this->days($input, $output, 'after', 1, TaskQuestionReminder::MAX_DAYS);
        $lookback = $this->days($input, $output, 'lookback', 0, TaskQuestionReminder::MAX_DAYS);
        $limit    = $this->days($input, $output, 'limit', 1, 500);
        if ($before === null || $after === null || $lookback === null || $limit === null) {
            return Command::INVALID;
        }
        $dryRun = (bool) $input->getOption('dry-run');
        $result = $this->reminder->remind($this->clock->now(), $before, $after, $lookback, $limit, $dryRun);
        $output->writeln(sprintf($dryRun ? '%d due-soon and %d overdue reminders would be announced.' : '%d due-soon and %d overdue reminders announced.', $result['due_soon'], $result['overdue']));

        return Command::SUCCESS;
    }

    /** The option as a whole number from `$min` to `$max`, or null (and the error written once). */
    private function days(InputInterface $input, OutputInterface $output, string $name, int $min, int $max): ?int
    {
        $value = $input->getOption($name);
        if (!is_string($value) || !ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            $output->writeln(sprintf('<error>--%s must be a whole number from %d to %d.</error>', $name, $min, $max));

            return null;
        }

        return (int) $value;
    }
}
