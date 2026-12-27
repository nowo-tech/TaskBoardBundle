<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Backlog\SyncBacklogDrainer;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklist;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklistItem;

use function array_replace_recursive;
use function json_encode;

/**
 * Since 3.31.0 (audit ZQU-v-L6): checklist subtasks the run's budget held back wait in the backlog; the drain does not
 * revisit their task in the run that spent the budget (no unit, no attempt).
 */
final class SyncChecklistBacklogBudgetTest extends SyncPeopleFunctionalTestCase
{
    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => [
            'checklists' => ['max_items_per_run' => 2],
            'backlog'    => ['enabled' => true, 'max_items_per_run' => 5],
        ]]);
    }

    public function testTheDrainWaitsForTheNextRunsChecklistBudget(): void
    {
        $this->workspace();
        $board = $this->boardWithColumns('To do', 'Done');
        $items = [new RemoteChecklistItem('i1', 'One', 0), new RemoteChecklistItem('i2', 'Two', 1), new RemoteChecklistItem('i3', 'Three', 2)];
        $this->put($this->row('t1', 'Parent', 1, checklists: [new RemoteChecklist('cl1', 'Steps', 0, $items)]));

        $report = $this->sync($board);

        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->toArray()));
        self::assertSame(2, $report->stat('checklist.created'));
        self::assertSame(0, $report->stat(SyncBacklogDrainer::STAT_DRAINED));
        $row = $this->em->getConnection()->fetchAssociative('SELECT state, attempts, last_error_code FROM task_board_sync_backlog WHERE kind = ?', ['checklist_items']);
        self::assertIsArray($row);
        self::assertSame(['pending', 0, null], [(string) $row['state'], (int) $row['attempts'], $row['last_error_code']], 'not revisited: no attempt');
    }
}
