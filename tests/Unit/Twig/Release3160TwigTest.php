<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\View\SyncPersonView;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function hash_hmac;
use function substr;

/**
 * Since 3.16.0: the Twig side of TB-GANTT-FOLD (the person key, the list's levels, the rows' parents), TB-SYNC-CREATOR
 * (the row tokens; nothing without sync) and the switches of TB-DRAWER-STAY.
 */
final class Release3160TwigTest extends TestCase
{
    public function testTheSwitchesDefaultToOffAndTheCreatorOnesNeedSync(): void
    {
        $off = (new TaskBoardTwigExtension())->getGlobals()['nowo_task_board_ui'];
        self::assertFalse($off['tree_fold']);
        self::assertFalse($off['drawer_stay']);
        self::assertFalse($off['sync_creator_on_cards']);
        self::assertFalse($off['sync_creator_on_list']);

        $on = (new TaskBoardTwigExtension(treeFold: true, drawerStay: true, syncCreatorOnCards: true, syncCreatorOnList: true))->getGlobals()['nowo_task_board_ui'];
        self::assertTrue($on['tree_fold']);
        self::assertTrue($on['drawer_stay']);
        self::assertFalse($on['sync_creator_on_cards'], 'no sync: nothing to show');
        self::assertFalse($on['sync_creator_on_list']);
        self::assertSame([], (new TaskBoardTwigExtension(syncCreatorOnCards: true))->syncCreators([]));
    }

    public function testThePersonKeyIsOpaqueAndNullWithoutAPerson(): void
    {
        self::assertNull((new TaskBoardTwigExtension())->userKey());
        $user  = new TestUser('u1', 'someone@example.com');
        $token = new TokenStorage();
        $token->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        self::assertSame(substr(hash_hmac('sha256', 'someone@example.com', 's3cret'), 0, 16), (new TaskBoardTwigExtension(tokenStorage: $token, userKeySecret: 's3cret'))->userKey());
    }

    public function testTheDepthOfAListCountsItsOwnRowsOnly(): void
    {
        $board   = new TaskBoard('Demo', 'demo', new stdClass());
        $epic    = new Task($board, 'Epic', new stdClass());
        $story   = new Task($board, 'Story', new stdClass(), parent: $epic);
        $subtask = new Task($board, 'Subtask', new stdClass(), parent: $story);

        self::assertSame(2, TaskBoardTwigExtension::treeDepth([$epic, $story, $subtask]));
        self::assertSame(1, TaskBoardTwigExtension::treeDepth([$story, $subtask]), 'the epic is not a row');
        self::assertSame(0, TaskBoardTwigExtension::treeDepth([$subtask]));
        self::assertSame(0, TaskBoardTwigExtension::treeDepth([]));

        // Corrupted cyclic data stops at 50 levels.
        $a = new Task($board, 'A', new stdClass());
        $b = new Task($board, 'B', new stdClass(), parent: $a);
        (new ReflectionProperty(Task::class, 'parent'))->setValue($a, $b);
        self::assertSame(50, TaskBoardTwigExtension::treeDepth([$a, $b]));
    }

    public function testTheCreatorTokensOfARow(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $task  = new Task($board, 'A', new TestUser('u7', 'seven@example.com'));
        $view  = new SyncPersonView('p1', 'Grace', 'clickup', true, false);

        self::assertSame('["user:u7"]', (new TaskBoardTwigExtension())->creatorTokens($task));
        self::assertSame('["user:u7","person:p1"]', (new TaskBoardTwigExtension())->creatorTokens($task, [$task->getId() => $view]));
    }

    public function testTheListRowsCarryTheirParentWithTheFold(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $epic  = new Task($board, 'Epic', new stdClass());
        $story = new Task($board, 'Story', new stdClass(), parent: $epic);

        $table           = (new TaskBoardTwigExtension(treeFold: true))->listTable([$epic, $story]);
        $epicAttributes  = $table->rowAttributes($epic);
        $storyAttributes = $table->rowAttributes($story);
        self::assertSame('row', $epicAttributes['data-nowo-task-board-tree-fold-target']);
        self::assertSame('', $epicAttributes['data-tree-parent']);
        self::assertSame($epic->getId(), $storyAttributes['data-tree-parent']);
        self::assertArrayNotHasKey('data-created-by', $storyAttributes);

        $plain = (new TaskBoardTwigExtension())->listTable((static fn () => yield $story)());
        self::assertArrayNotHasKey('data-tree-parent', $plain->rowAttributes($story));
    }
}
