<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklog;
use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;

use function array_replace_recursive;

/**
 * Since 3.31.0 (ClickUp P1; FrankenPHP worker mode, kernel reset false): ONE kept-alive kernel, two boards with their
 * own connection alternate over many runs. Each run drains only its own connection's backlog, the drain and the store
 * keep nothing between runs (the run state is the run's context and the table), and no row leaks across connections.
 */
final class SyncBacklogWorkerTest extends SyncFunctionalTestCase
{
    use BacklogTestHelpers;

    private const ITERATIONS = 12;

    private const OTHER_LIST = 'L2';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'backlog'  => ['enabled' => true, 'max_items_per_run' => 1],
            'watchers' => ['max_detail_calls_per_run' => 0],
        ]]);
    }

    public function testTwoConnectionsAlternateWithoutTheResetter(): void
    {
        $provider = $this->full();
        $provider->addContainer(new RemoteContainer(self::OTHER_LIST, 'Other', ContainerType::List, null, true, false, 0));
        $boards  = ['a' => $this->board('Board A'), 'b' => $this->board('Board B')];
        $lists   = ['a' => self::LIST, 'b' => self::OTHER_LIST];
        $drainer = self::getContainer()->get(SyncBacklogDrainer::class);
        $backlog = self::getContainer()->get(SyncBacklog::class);

        for ($i = 0; $i < self::ITERATIONS; ++$i) {
            foreach ($boards as $name => $board) {
                // Two new tasks per run whose detail and files are left to the backlog (no detail budget in the page).
                foreach (['x', 'y'] as $suffix) {
                    $id = $name . $i . $suffix;
                    $provider->putTask($lists[$name], $this->row($id, 100 + $i, attachmentsKnown: false));
                    $provider->details[$id] = $this->row($id, 100 + $i);
                }
                $other       = $name === 'a' ? 'b' : 'a';
                $otherBefore = $this->pending($boards[$other]);

                $report = $this->service()->run($this->freshBoard($board), $provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), $lists[$name], new SyncOptions(actor: $this->owner));
                $this->refreshOwner();

                self::assertSame(2, $report->stat(SyncBacklogDrainer::STAT_DRAINED), 'iteration ' . $i . ': ' . $name . ' drains its own oldest task');
                self::assertSame($otherBefore, $this->pending($boards[$other]), 'iteration ' . $i . ': ' . $name . ' never drains the other connection');
                self::assertSame(2 * ($i + 1), $this->pending($board), 'iteration ' . $i . ': ' . $name . ' one task more waits after each run (one unit per run)');
            }
            // The same stateless services serve every run.
            self::assertSame($drainer, self::getContainer()->get(SyncBacklogDrainer::class));
            self::assertSame($backlog, self::getContainer()->get(SyncBacklog::class));
            $this->em->clear();
        }
    }

    private function pending(TaskBoard $board): int
    {
        $connection = $this->connectionOf($this->freshBoard($board));
        if (!$connection instanceof TaskBoardConnection) {
            return 0;
        }

        return (int) $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM task_board_sync_backlog WHERE connection_id = ? AND state <> 'done'", [$connection->getId()]);
    }
}
