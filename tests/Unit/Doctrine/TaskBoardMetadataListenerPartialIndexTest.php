<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Doctrine;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\DefaultNamingStrategy;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardMetadataListener;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * Since 3.34.0 (audit ZRO-M1): the partial live-order index of a column exists on PostgreSQL only, with the predicate
 * PostgreSQL reports back (no perpetual schema diff); MySQL, MariaDB and SQLite do not map it.
 */
final class TaskBoardMetadataListenerPartialIndexTest extends TestCase
{
    private const NAME = 'task_board_tasks_column_live_order_pg_idx';

    public function testPostgreSqlWritesThePredicateAsItReportsItWithTheTrash(): void
    {
        $index = $this->metadata(Task::class, new PostgreSQLPlatform(), true)->table['indexes'][self::NAME] ?? null;

        self::assertSame(['column_id', 'position', 'created_at', 'id'], $index['columns'] ?? null);
        self::assertSame('((archived_at IS NULL) AND (trashed_at IS NULL))', $index['options']['where'] ?? null);
    }

    public function testPostgreSqlLeavesTheTrashColumnOutOfThePredicateWithoutTheTrash(): void
    {
        self::assertSame('(archived_at IS NULL)', $this->metadata(Task::class, new PostgreSQLPlatform(), false)->table['indexes'][self::NAME]['options']['where'] ?? null);
    }

    #[DataProvider('platformsWithoutTheIndex')]
    public function testOtherPlatformsDoNotMapTheIndex(AbstractPlatform $platform): void
    {
        foreach ([true, false] as $trash) {
            $indexes = $this->metadata(Task::class, $platform, $trash)->table['indexes'];
            self::assertArrayNotHasKey(self::NAME, $indexes);
            self::assertArrayHasKey('task_board_tasks_column_live_order_idx', $indexes, 'the full live-order index stays');
        }
    }

    public function testAnEntityWithoutTheIndexIsLeftAlone(): void
    {
        $metadata = $this->metadata(Task::class, new PostgreSQLPlatform(), true, withoutIndex: true);

        self::assertArrayNotHasKey(self::NAME, $metadata->table['indexes']);
    }

    /**
     * @return iterable<string, array{AbstractPlatform}>
     */
    public static function platformsWithoutTheIndex(): iterable
    {
        yield 'MySQL' => [new MySQL80Platform()];
        yield 'MariaDB' => [new MariaDBPlatform()];
        yield 'SQLite' => [new SQLitePlatform()];
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function metadata(string $class, AbstractPlatform $platform, bool $trash, bool $withoutIndex = false): ClassMetadata
    {
        $metadata = new ClassMetadata($class, new DefaultNamingStrategy());
        $metadata->initializeReflection(new RuntimeReflectionService());
        (new AttributeDriver([dirname(__DIR__, 3) . '/src/Entity']))->loadMetadataForClass($class, $metadata);
        if ($withoutIndex) {
            unset($metadata->table['indexes'][self::NAME]);
        }
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        (new TaskBoardMetadataListener('task_board_tasks', 'b', 'teams', 'members', User::class, TaskBoardUsers::ENTITY, null, $trash))->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $manager));

        return $metadata;
    }
}
