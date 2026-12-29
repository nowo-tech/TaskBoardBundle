<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\DddHost;

use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Dto\BoardCardScope;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Member\MemberCardDirectoryInterface;
use Nowo\TaskBoardBundle\Repository\BoardCardRepositoryInterface;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Nowo\TaskBoardBundle\View\BoardCardMemberView;
use Nowo\TaskBoardBundle\View\BoardCardView;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

use function array_map;
use function sort;

/**
 * Since 3.34.0: read-model board cards with `database.user_reference: id` — the creator and member ids are the
 * stored strings (exact case), a task without creator has none, and the people come from the host's user directory.
 */
final class DddHostBoardCardsTest extends KernelTestCase
{
    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new DddHostKernel();
    }

    public function testTheCardsCarryTheStoredIds(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get('app.task_board_em');
        self::assertInstanceOf(TaskBoardEntityManager::class, $em);
        $tool = new SchemaTool($em);
        $tool->dropDatabase();
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $users = DddUsers::all();
        $board = new TaskBoard('Cards', 'cards', $users['u-ana']);
        $board->addColumn(new BoardColumn($board, 'To do', 0));
        $em->persist($board);
        $first = new Task(board: $board, title: 'Mine', creator: $users['u-ana'], column: $board->getColumns()->get(0), position: 0);
        $first->addMember(new TaskMember($first, $users['u-bruno'], TaskMemberRole::Assignee));
        $first->addMember(new TaskMember($first, $users['U-ANA'], TaskMemberRole::Watcher));
        $em->persist($first);
        $em->persist(new Task(board: $board, title: 'Nobody', creator: null, column: $board->getColumns()->get(0), position: 1));
        $em->flush();
        $em->clear();

        $repository = self::getContainer()->get(BoardCardRepositoryInterface::class);
        self::assertInstanceOf(BoardCardRepositoryInterface::class, $repository);
        $board = $em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $cards = $repository->findBoardCards($board, BoardCardScope::all(), 10);

        self::assertSame(['Mine', 'Nobody'], array_map(static fn (BoardCardView $card): string => $card->title, $cards));
        self::assertSame('u-ana', $cards[0]->creatorId);
        self::assertNull($cards[1]->creatorId);
        $memberIds = array_map(static fn (BoardCardMemberView $member): string => $member->userId, $cards[0]->getMembers());
        sort($memberIds);
        self::assertSame(['U-ANA', 'u-bruno'], $memberIds);

        $directory = self::getContainer()->get(MemberCardDirectoryInterface::class);
        self::assertInstanceOf(MemberCardDirectoryInterface::class, $directory);
        $people = $directory->cardsFor([new TaskBoardUserRef('u-bruno'), new TaskBoardUserRef('U-ANA'), new TaskBoardUserRef('u-gone')], 32);
        self::assertSame('Bruno Domain', $people['u-bruno']->displayName);
        self::assertSame('Upper Ana', $people['U-ANA']->displayName);
    }
}
