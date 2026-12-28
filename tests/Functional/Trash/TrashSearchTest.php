<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\SearchKitBundle\Model\SearchGroup;
use Nowo\SearchKitBundle\Model\SearchItem;
use Nowo\SearchKitBundle\Model\SearchQuery;
use Nowo\SearchKitBundle\Provider\Entity\EntitySearchDefinition;
use Nowo\SearchKitBundle\Provider\Entity\EntitySearchProvider;
use Nowo\TaskBoardBundle\Bridge\SearchKit\BoardSearchDefinition;
use Nowo\TaskBoardBundle\Bridge\SearchKit\TaskSearchDefinition;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\Search\HeaderSearchTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function array_map;
use function class_exists;

/**
 * Since 3.15.0 (spec 274): the header search and the SearchKit groups find no board or task in the trash.
 */
final class TrashSearchTest extends HeaderSearchTestCase
{
    use TrashesRows;

    private TaskBoard $gone;

    private Task $binned;

    protected function setUp(): void
    {
        parent::setUp();
        $live = $this->board('Roadmap live');
        $this->described($live, 'Kept roadmap', null);
        $this->binned = $this->described($live, 'Binned roadmap', null);
        $this->gone   = $this->board('Roadmap gone');
        $this->described($this->gone, 'Gone board roadmap', null);
        $this->em->flush();
        $this->trashTask($this->binned);
        $this->trashBoard($this->gone);
    }

    public function testTheHeaderSearchFindsNoTrashedTaskOrBoard(): void
    {
        self::assertSame(['Kept roadmap'], self::titles($this->tasks()->search($this->viewer($this->owner), 'roadmap', 10)->hits));
        self::assertSame(['Roadmap live'], self::titles($this->boards()->search($this->viewer($this->owner), 'roadmap', 10)->hits));
    }

    public function testTheSearchKitGroupsFindNoTrashedTaskOrBoard(): void
    {
        if (!class_exists(EntitySearchDefinition::class)) {
            self::markTestSkipped('nowo-tech/search-kit-bundle >= 1.9 is not installed (PHP >= 8.3).');
        }
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $query = SearchQuery::forUserIdentifier('owner@example.com', 'roadmap', 10);

        $tasks = (new EntitySearchProvider($this->definition(TaskSearchDefinition::class)))->search($query);
        self::assertInstanceOf(SearchGroup::class, $tasks);
        self::assertSame(['Kept roadmap'], array_map(static fn (SearchItem $item): string => $item->title, $tasks->items));
        $boards = (new EntitySearchProvider($this->definition(BoardSearchDefinition::class)))->search($query);
        self::assertInstanceOf(SearchGroup::class, $boards);
        self::assertSame(['Roadmap live'], array_map(static fn (SearchItem $item): string => $item->title, $boards->items));
    }

    /**
     * @template T of EntitySearchDefinition
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function definition(string $class): EntitySearchDefinition
    {
        $definition = self::getContainer()->get($class);
        self::assertInstanceOf($class, $definition);

        return $definition;
    }
}
