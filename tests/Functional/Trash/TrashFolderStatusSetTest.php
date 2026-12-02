<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Configuration\BoardColumnSpec;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\ColumnType;
use Nowo\TaskBoardBundle\Folder\FolderStatusSets;
use Nowo\TaskBoardBundle\Folder\TaskBoardRestructureInterface;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function array_map;

/**
 * Since 3.15.0 (spec 274): a board in the trash is out of its folder's lists, and of its shared statuses: changing them, or
 * a board joining the folder, needs no right on it and leaves its columns as they were (the board is not found while it
 * is in the trash, so a right on it could never be checked).
 */
final class TrashFolderStatusSetTest extends FunctionalTestCase
{
    use TrashesRows;

    public function testTheSharedStatusesSkipABoardInTheTrash(): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $restructure = self::getContainer()->get(TaskBoardRestructureInterface::class);
        self::assertInstanceOf(TaskBoardRestructureInterface::class, $restructure);
        $sets = self::getContainer()->get(FolderStatusSets::class);
        self::assertInstanceOf(FolderStatusSets::class, $sets);

        $folder = $restructure->createFolder($this->owner, 'acme', 'Epic');
        $live   = $this->board('Live', ['Todo', 'Done'], tenantKey: 'acme');
        $gone   = $this->board('Gone', ['Todo', 'Done'], tenantKey: 'acme');
        $restructure->moveBoardToFolder($this->owner, $live->getId(), $folder->id);
        $restructure->moveBoardToFolder($this->owner, $gone->getId(), $folder->id);
        $this->trashBoard($gone);
        self::assertSame([$live->getId()], $restructure->folder($folder->id)?->boardIds);

        $sets->setStatusSet($this->owner, $folder->id, [new BoardColumnSpec('Todo', ColumnType::Open), new BoardColumnSpec('Hecho', ColumnType::Closed)]);
        $newcomer = $this->board('Newcomer', ['Todo', 'Done'], tenantKey: 'acme');
        $restructure->moveBoardToFolder($this->owner, $newcomer->getId(), $folder->id, ['Done' => 'Hecho']);

        $this->em->clear();
        foreach (['Live' => ['Todo', 'Hecho'], 'Newcomer' => ['Todo', 'Hecho'], 'Gone' => ['Todo', 'Done']] as $name => $columns) {
            $fresh = $this->em->getRepository(TaskBoard::class)->findOneBy(['name' => $name]);
            self::assertInstanceOf(TaskBoard::class, $fresh);
            self::assertSame($columns, array_map(static fn (BoardColumn $column): string => $column->getName(), ColumnTypes::ordered($fresh)), $name);
        }
    }
}
