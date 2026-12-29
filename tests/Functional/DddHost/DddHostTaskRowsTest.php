<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\DddHost;

use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Service\TaskBoardQueryInterface;
use Nowo\TaskBoardBundle\Tests\Functional\HostPorts\ComparesTaskRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Since 3.34.0 (perf proposal §1.5), `database.user_reference: id` (the DDD host, XML mapping): {@see ComparesTaskRows}
 * with the creator column holding the user's id.
 */
final class DddHostTaskRowsTest extends KernelTestCase
{
    use ComparesTaskRows;

    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new DddHostKernel();
    }

    public function testTheRowsGiveTheViewsOfTheEntities(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get('app.task_board_em');
        self::assertInstanceOf(TaskBoardEntityManager::class, $em);
        $tool = new SchemaTool($em);
        $tool->dropDatabase();
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());
        $query = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);

        $ana   = DddUsers::all()['u-ana'];
        $board = new TaskBoard('Rows', 'rows', $ana);
        $board->setTenantKey('acme');
        $board->addColumn(new BoardColumn($board, 'To do', 0));
        $board->addColumn(new BoardColumn($board, 'Done', 1));
        $em->persist($board);
        $em->flush();
        $ids = $this->rowFixtures($em, $board, $ana);

        $this->assertRowsMatchEntities($em, $query, $board->getId(), $ids, 'u-ana');
        $this->assertNothingHydrated($em, $query, $board->getId(), $ids);
        // The creator filter compares the id exactly (another case is another user).
        self::assertCount(2, $query->findTasks(TaskCriteria::forTenants(['acme'])->withArchived(null)->createdBy('u-ana'))->items);
        self::assertSame([], $query->findTasks(TaskCriteria::forTenants(['acme'])->createdBy('U-ANA'))->items);
    }
}
