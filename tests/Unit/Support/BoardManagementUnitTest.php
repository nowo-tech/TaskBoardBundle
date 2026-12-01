<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Support;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardDeleteCheckEvent;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_map;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the plain parts of the board management UI.
 */
final class BoardManagementUnitTest extends TestCase
{
    public function testTheSettingsDigestFollowsTheFourFields(): void
    {
        $board  = new TaskBoard('Roadmap', 'roadmap', new stdClass(), 'Plans');
        $digest = BoardSettingsDigest::of($board);
        self::assertSame($digest, BoardSettingsDigest::ofValues('Roadmap', null, 'Plans', 'roadmap'));
        $board->setIcon('🚀');
        self::assertNotSame($digest, BoardSettingsDigest::of($board));
    }

    public function testTheDeleteCheckKeepsWarningsAndTheFirstRefusal(): void
    {
        $user = new class {
            public function getId(): int
            {
                return 7;
            }
        };
        $event = new BoardDeleteCheckEvent('b-1', 'acme', 3, $user);
        self::assertSame('7', $event->getUserId());
        self::assertSame(3, $event->taskCount);
        self::assertFalse($event->isRefused());
        self::assertNull($event->getRefusal());
        $event->addWarning(' Automations stop. ');
        $event->addWarning('');
        self::assertSame(['Automations stop.'], $event->getWarnings());
        $event->refuse();
        $event->refuse('Archive the project first.');
        self::assertTrue($event->isRefused());
        self::assertSame('Archive the project first.', $event->getRefusal(), 'a blank refusal gives way to a reason');
        $event->refuse('Another reason');
        self::assertSame('Archive the project first.', $event->getRefusal());
    }

    public function testTheTreeIsWalkedDepthFirstOnceEach(): void
    {
        $board = new TaskBoard('Roadmap', 'roadmap', new stdClass());
        $epic  = new Task(board: $board, title: 'Epic', creator: null);
        $story = new Task(board: $board, title: 'Story', creator: null, parent: $epic);
        $other = new Task(board: $board, title: 'Other', creator: null);
        $rows  = TaskTree::fromTasks([$epic, $other, $story, $story])->ordered();
        self::assertSame([['Epic', 0], ['Story', 1], ['Other', 0]], array_map(static fn (array $row): array => [$row[0]->getTitle(), $row[1]], $rows));
    }

    public function testNoManageActionsWithoutARouterOrAPerson(): void
    {
        $board = new TaskBoard('Roadmap', 'roadmap', new stdClass());
        $twig  = new TaskBoardTwigExtension();
        self::assertSame([], $twig->manageActions($board));
        self::assertFalse($twig->canManageBoard($board));
    }
}
