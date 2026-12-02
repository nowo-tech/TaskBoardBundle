<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Events;
use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Exception\TaskBoardSettingsRefusedException;
use Nowo\TaskBoardBundle\Service\TaskBoardDeleteContinuationInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardSettingsEditorInterface;
use Nowo\TaskBoardBundle\Service\TerminateTaskBoardDeleteContinuation;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;

use function array_map;
use function array_values;
use function count;

/**
 * Since 3.11.0: the board settings port on the real database — the locked row, a board deleted meanwhile, a slug a
 * concurrent write took between the check and the flush (the unique index), and the default deletion continuation's
 * failure and reset.
 */
final class BoardSettingsEditorTest extends FunctionalTestCase
{
    public function testABoardDeletedMeanwhileIsRefused(): void
    {
        $board = $this->board();
        $this->em->getConnection()->executeStatement('DELETE FROM task_board_boards WHERE id = ?', [$board->getId()]);

        try {
            $this->editor()->update($board, new TaskBoardFormData(name: 'Renamed'), $this->owner);
            self::fail('refused');
        } catch (TaskBoardSettingsRefusedException $refused) {
            self::assertSame(TaskBoardSettingsRefusedException::CHANGED, $refused->reason);
        }
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel());
    }

    public function testASlugTakenByAConcurrentWriteIsRefusedByTheUniqueIndex(): void
    {
        $board      = $this->board(tenantKey: 'acme');
        $connection = $this->em->getConnection();
        $listener   = new class($connection) {
            public function __construct(private readonly Connection $connection)
            {
            }

            public function preUpdate(): void
            {
                // Another request creates a board with that slug in the same tenant, between the check and the flush.
                $this->connection->executeStatement("INSERT INTO task_board_boards (id, created_at, updated_at, tenant_key, name, slug) VALUES ('race-board', '2026-12-01 10:00:00', '2026-12-01 10:00:00', 'acme', 'Race', 'taken')");
            }
        };
        $this->em->getEventManager()->addEventListener(Events::preUpdate, $listener);

        try {
            $this->editor()->update($board, new TaskBoardFormData(name: 'Roadmap', slug: 'taken'), $this->owner);
            self::fail('refused');
        } catch (TaskBoardSettingsRefusedException $refused) {
            self::assertSame(TaskBoardSettingsRefusedException::SLUG_TAKEN, $refused->reason);
            self::assertNotNull($refused->getPrevious());
        } finally {
            $this->em->getEventManager()->removeEventListener(Events::preUpdate, $listener);
        }
        self::assertSame(0, $connection->getTransactionNestingLevel());
        self::assertSame(0, (int) $connection->fetchOne("SELECT COUNT(*) FROM task_board_boards WHERE id = 'race-board'"), 'rolled back');
    }

    public function testAnIconAndAnEmptyDescriptionAreSavedAsGiven(): void
    {
        $board   = $this->board();
        $changed = $this->editor()->update($board, new TaskBoardFormData(name: 'Roadmap', slug: '  ', description: '  ', icon: '🚀'), $this->owner);
        self::assertSame(['icon'], $changed);
        $this->em->clear();
        $saved = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $saved);
        self::assertSame('🚀', $saved->getIcon());
        self::assertNull($saved->getDescription());
    }

    public function testTheColumnWidthIsSavedChangedAndLeftAloneByACallerFromBefore(): void
    {
        $board = $this->board();

        // A caller from before 3.14 (no width in the data) never touches the board's width.
        $board->setColumnWidth('wide');
        $this->em->flush();
        self::assertSame([], $this->editor()->update($board, new TaskBoardFormData(name: $board->getName(), slug: $board->getSlug()), $this->owner));
        self::assertSame('wide', $board->getColumnWidth());

        $data = new TaskBoardFormData(name: $board->getName(), slug: $board->getSlug());
        $data->showColumnWidth('wide');
        $data->columnWidthPx = 300;
        self::assertSame(['column_width'], $this->editor()->update($board, $data, $this->owner));
        $this->em->clear();
        $saved = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $saved);
        self::assertSame('300', $saved->getColumnWidth());
        self::assertSame('300', $this->em->getConnection()->fetchOne('SELECT column_width FROM task_board_boards WHERE id = ?', [$board->getId()]));

        // An invalid width keeps the board's; the default (empty) clears it.
        $invalid                  = new TaskBoardFormData(name: $saved->getName(), slug: $saved->getSlug());
        $invalid->withColumnWidth = true;
        $invalid->columnWidth     = 'huge';
        self::assertSame([], $this->editor()->update($saved, $invalid, $this->owner));
        self::assertSame('300', $saved->getColumnWidth());

        $cleared = new TaskBoardFormData(name: $saved->getName(), slug: $saved->getSlug());
        $cleared->showColumnWidth(null);
        self::assertSame(['column_width'], $this->editor()->update($saved, $cleared, $this->owner));
        self::assertNull($saved->getColumnWidth());
    }

    public function testAnInvalidStoredWidthCountsAsNoneAndNeverThrows(): void
    {
        $board = $this->board();
        $this->em->getConnection()->executeStatement("UPDATE task_board_boards SET column_width = 'bogus' WHERE id = ?", [$board->getId()]);
        $this->em->clear();
        $loaded = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $loaded);

        // A caller from before 3.14 and a form that sends no width: the bad value is repaired to none.
        self::assertSame(['column_width'], $this->editor()->update($loaded, new TaskBoardFormData(name: $loaded->getName(), slug: $loaded->getSlug()), $this->owner));
        self::assertNull($loaded->getColumnWidth());
    }

    public function testASettingsFormThatShowedAnotherWidthIsRefused(): void
    {
        $board = $this->board();
        $data  = new TaskBoardFormData(name: 'Renamed');
        $data->showColumnWidth('wide');
        $data->baseDigest = BoardSettingsDigest::of($board);
        // Someone else saved a width after the form was shown.
        $this->em->getConnection()->executeStatement("UPDATE task_board_boards SET column_width = 'narrow' WHERE id = ?", [$board->getId()]);

        $this->expectException(TaskBoardSettingsRefusedException::class);
        $this->editor()->update($board, $data, $this->owner);
    }

    public function testTheDefaultContinuationLogsAFailureAndForgetsBetweenRequests(): void
    {
        $continuation = self::getContainer()->get(TaskBoardDeleteContinuationInterface::class);
        self::assertInstanceOf(TerminateTaskBoardDeleteContinuation::class, $continuation);
        $board = $this->board();

        // A person who may not manage the board: the eraser refuses, the failure is logged by class.
        $continuation->schedule($board, $this->user('stranger@example.com'), new EraseCursor());
        $continuation->onTerminate();
        self::assertContains('error TaskBoard: a board deletion failed after the response; delete the board again to go on.', $this->logLines());
        self::assertInstanceOf(TaskBoard::class, $this->em->find(TaskBoard::class, $board->getId()));

        // reset() drops what a request scheduled.
        $before = count($this->logger()->records);
        $continuation->schedule($board, $this->owner, new EraseCursor());
        $continuation->reset();
        $continuation->onTerminate();
        self::assertCount($before, $this->logger()->records);
        self::assertSame([['onTerminate', -512]], array_values(TerminateTaskBoardDeleteContinuation::getSubscribedEvents()));
    }

    /** @return list<string> "<level> <message>" of every record */
    private function logLines(): array
    {
        return array_map(static fn (array $record): string => $record['level'] . ' ' . $record['message'], $this->logger()->records);
    }

    private function editor(): TaskBoardSettingsEditorInterface
    {
        $editor = self::getContainer()->get(TaskBoardSettingsEditorInterface::class);
        self::assertInstanceOf(TaskBoardSettingsEditorInterface::class, $editor);

        return $editor;
    }
}
