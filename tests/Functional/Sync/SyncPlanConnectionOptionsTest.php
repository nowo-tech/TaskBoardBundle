<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncAttachment;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklist;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklistItem;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;

use function json_encode;

/**
 * Unreleased (Q-C-2, Q-C-3): an import plan's choices stay on the connection, so the board's later runs (board Refresh,
 * the People save) keep them — "no checklists" holds, and "no attachments" copies no inline picture either. Two boards
 * in one kernel (worker mode, kernel reset off): each run reads its own connection, nothing leaks between them.
 */
final class SyncPlanConnectionOptionsTest extends SyncPeopleFunctionalTestCase
{
    private const IMG = 'https://t000.p.clickup-attachments.com/fixture/9/pic.png';

    public function testAConnectionWithoutChecklistsKeepsThemOutOnEveryLaterRun(): void
    {
        $this->workspace();
        $off = $this->boardWithColumns('To do', 'Done');
        $this->linkWith($off, [TaskBoardConnection::OPTION_CHECKLISTS => false, TaskBoardConnection::OPTION_TIME_ENTRIES => true]);
        $connection = $this->connectionOf($off);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertFalse($connection->option(TaskBoardConnection::OPTION_CHECKLISTS, true));
        self::assertTrue($connection->option(TaskBoardConnection::OPTION_TIME_ENTRIES, false), 'the time choice is recorded');
        $this->put($this->row('t1', 'Parent', 1, checklists: [new RemoteChecklist('cl1', 'Steps', 0, [new RemoteChecklistItem('i1', 'Write', 0)])]));

        foreach ([1, 2] as $run) {
            $report = $this->refresh($off);
            self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->toArray()));
            self::assertSame(0, $report->stat('checklist.created'), 'run ' . $run);
        }
        self::assertNull($this->em->getRepository(TaskSyncItem::class)->findOneBy(['externalId' => 't1#i1']));

        // The next board of the same kernel has no such choice: its checklist comes in.
        $on = $this->boardWithColumns('To do', 'Done');
        $this->provider->putTask('L2', $this->row('t2', 'Other parent', 1, checklists: [new RemoteChecklist('cl2', 'Steps', 0, [new RemoteChecklistItem('i2', 'Read', 0)])]));
        $this->linkWith($on, [], 'L2');
        $report = $this->refresh($on);
        self::assertSame(1, $report->stat('checklist.created'), (string) json_encode($report->toArray()));
    }

    public function testAConnectionWithoutAttachmentsCopiesNoInlinePicture(): void
    {
        $off = $this->boardWithColumns('To do');
        $this->linkWith($off, ['importAttachments' => false]);
        $this->put($this->remote('a1', 'Shot', 1, 'To do', 'Look ![s](' . self::IMG . ')', images: [self::IMG]));

        $report = $this->refresh($off);
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->toArray()));
        self::assertSame(0, $report->files->copied);
        self::assertSame(0, $this->rows(TaskSyncAttachment::class));

        // The same picture on a board that copies files (the same kernel): stored there.
        $on = $this->boardWithColumns('To do');
        $this->provider->putTask('L2', $this->remote('a2', 'Shot', 1, 'To do', 'Look ![s](' . self::IMG . ')', images: [self::IMG]));
        $this->linkWith($on, [], 'L2');
        $report = $this->refresh($on);
        self::assertSame(1, $report->files->copied, (string) json_encode($report->toArray()));
        self::assertSame(1, $this->rows(TaskSyncAttachment::class));
    }

    /**
     * @param array<string, bool|string|null> $options
     */
    private function linkWith(TaskBoard $board, array $options, string $list = self::LIST): void
    {
        $this->service()->link($this->freshBoard($board), $this->provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), new RemoteContainer($list, 'Backlog', ContainerType::List, 's:1', true, false), $this->owner, $options);
    }

    private function refresh(TaskBoard $board): SyncReport
    {
        $report = $this->service()->runLinked($this->freshBoard($board), new SyncOptions(actor: $this->owner));
        $this->refreshOwner();
        $this->em->clear();

        return $report;
    }
}
