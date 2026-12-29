<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HostPorts;

use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Service\TaskBoardQueryInterface;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;

use function is_array;
use function is_string;
use function str_contains;

/**
 * Since 3.34.0 (perf proposal §1.5), `database.user_reference: entity` (the default): {@see ComparesTaskRows}, and
 * `withoutDescription()` keeps the description column out of the SQL.
 */
final class TaskQueryScalarRowsTest extends FunctionalTestCase
{
    use ComparesTaskRows;

    public function testTheRowsGiveTheViewsOfTheEntities(): void
    {
        $query = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);
        $board = $this->board('Rows', tenantKey: 'acme');
        $ids   = $this->rowFixtures($this->em, $board, $this->owner);

        $this->assertRowsMatchEntities($this->em, $query, $board->getId(), $ids, (string) $this->owner->getId());
        $this->assertNothingHydrated($this->em, $query, $board->getId(), $ids);
        // The creator filter compares the converted id (an int user id, as a string).
        self::assertCount(2, $query->findTasks(TaskCriteria::forTenants(['acme'])->withArchived(null)->createdBy((string) $this->owner->getId()))->items);
        self::assertSame([], $query->findTasks(TaskCriteria::forTenants(['acme'])->createdBy('999'))->items);
    }

    public function testWithoutDescriptionTheColumnIsNotSelected(): void
    {
        $query = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);
        $board = $this->board('Light');
        $this->task($board, 'One');
        $criteria = TaskCriteria::forBoards([$board->getId()]);

        self::assertTrue($this->selects($query, $criteria), 'by default the description is read');
        self::assertFalse($this->selects($query, $criteria->withoutDescription()));
        self::assertTrue($criteria->withDescription, 'immutable: the original criteria still read it');
    }

    /** Whether the task query of `findTasks()` names the description column. */
    private function selects(TaskBoardQueryInterface $query, TaskCriteria $criteria): bool
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();
        self::assertCount(1, $query->findTasks($criteria)->items);
        $found = 0;
        $named = false;
        foreach ($holder->getData() as $queries) {
            foreach (is_array($queries) ? $queries : [] as $entry) {
                $sql = is_array($entry) && is_string($entry['sql'] ?? null) ? $entry['sql'] : '';
                if (str_contains($sql, 'task_board_tasks') && !str_contains($sql, 'COUNT(')) {
                    ++$found;
                    $named = $named || str_contains($sql, 'description');
                }
            }
        }
        self::assertSame(1, $found, 'one page query');

        return $named;
    }
}
