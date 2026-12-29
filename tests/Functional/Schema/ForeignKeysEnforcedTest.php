<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Schema;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\BigIntType;
use Doctrine\DBAL\Types\IntegerType;
use Doctrine\DBAL\Types\SmallIntType;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskVote;
use Nowo\TaskBoardBundle\Entity\Team;
use Nowo\TaskBoardBundle\Entity\TeamMember;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TeamRole;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Tests\Integration\Mapping\ForeignKeyIndexOrderTest;

use function array_map;
use function array_slice;
use function count;
use function implode;
use function sprintf;
use function strlen;
use function substr;

/**
 * Since 3.34.0 (audit ZRO-v2-M1): every foreign key of the bundle's schema is enforced by the database the suite runs on.
 * MySQL 9.x with foreign keys checked in the SQL layer (`innodb_native_foreign_keys=OFF`) skips the child-side check
 * when the first index led by the key's columns is composite and the row has NULL in a later column of it:
 * `task_board_tasks.column_id` (live-order index, `archived_at`) and `task_board_custom_fields.board_id` (unique
 * index with `source_ref`). Each key whose table has a row is given a value no parent row has, with NULL in the later
 * nullable columns of the indexes the key leads; the database must refuse it. {@see ForeignKeyIndexOrderTest} checks
 * every key of every mapping group without rows.
 */
final class ForeignKeysEnforcedTest extends FunctionalTestCase
{
    private const string BOGUS_ID = '00000000-0000-4000-8000-00000000dead';

    public function testEveryForeignKeyRefusesAMissingParentWithoutTheTrash(): void
    {
        $this->assertEveryForeignKeyIsEnforced();
    }

    public function testEveryForeignKeyRefusesAMissingParentWithTheTrash(): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = ['trash' => ['enabled' => true]];
        $this->setUp();

        $this->assertEveryForeignKeyIsEnforced();
    }

    public function testATaskCannotBeInsertedIntoAColumnThatDoesNotExist(): void
    {
        $db    = $this->enforcing();
        $board = $this->board();
        $task  = $this->task($board, 'Copied');
        $table = $this->em->getClassMetadata(Task::class)->getTableName();
        $row   = $db->fetchAssociative(sprintf('SELECT * FROM %s WHERE id = ?', $table), [$task->getId()]);
        self::assertIsArray($row);
        $row['id']        = 'fk-insert-probe';
        $row['column_id'] = self::BOGUS_ID;

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $db->insert($table, $row);
    }

    private function assertEveryForeignKeyIsEnforced(): void
    {
        $db = $this->enforcing();
        $this->scene();

        $checked  = [];
        $accepted = [];
        foreach ($db->createSchemaManager()->introspectSchema()->getTables() as $table) {
            foreach ($table->getForeignKeys() as $key) {
                $columns = $key->getLocalColumns();
                $where   = implode(' AND ', array_map(static fn (string $column): string => $column . ' IS NOT NULL', $columns));
                $current = $db->fetchAssociative(sprintf('SELECT %s FROM %s WHERE %s', implode(', ', $columns), $table->getName(), $where));
                if ($current === false) {
                    continue;
                }
                $name      = $table->getName() . '(' . implode(', ', $columns) . ') -> ' . $key->getForeignTableName();
                $checked[] = $name;
                $set       = [];
                foreach ($columns as $column) {
                    $set[$column] = $this->bogus($table, $column);
                }
                // NULL in the later nullable columns of every index led by the key (what MySQL 9.x skipped the check for).
                foreach ($table->getIndexes() as $index) {
                    $indexed = $index->getColumns();
                    if (array_slice($indexed, 0, count($columns)) !== $columns) {
                        continue;
                    }
                    foreach (array_slice($indexed, count($columns)) as $later) {
                        if (!$table->getColumn($later)->getNotnull()) {
                            $set[$later] = null;
                        }
                    }
                }

                try {
                    $db->update($table->getName(), $set, $current);
                    $accepted[] = $name;
                } catch (ForeignKeyConstraintViolationException) {
                }
            }
        }

        self::assertContains('task_board_tasks(column_id) -> task_board_columns', $checked, implode("\n", $checked));
        self::assertSame([], $accepted, 'foreign keys the database did not enforce, out of: ' . implode(', ', $checked));
    }

    /** The connection, with SQLite told to enforce foreign keys (off by default there). */
    private function enforcing(): Connection
    {
        $db = $this->em->getConnection();
        if ($db->getDatabasePlatform() instanceof SQLitePlatform) {
            $db->executeStatement('PRAGMA foreign_keys = ON');
        }

        return $db;
    }

    /** A value of the column's type that no parent row holds. */
    private function bogus(Table $table, string $column): int|string
    {
        $definition = $table->getColumn($column);
        $type       = $definition->getType();
        if ($type instanceof IntegerType || $type instanceof BigIntType || $type instanceof SmallIntType) {
            return 2_000_000_000;
        }
        $length = $definition->getLength();

        return $length === null || $length >= strlen(self::BOGUS_ID) ? self::BOGUS_ID : substr(self::BOGUS_ID, 0, $length);
    }

    /** One row in each table a board's ordinary use writes (tasks, members, comments, history, links, fields, teams). */
    private function scene(): void
    {
        $team = new Team('Core');
        $this->em->persist($team);
        $this->em->persist(new TeamMember($team, $this->owner, TeamRole::Manager));
        $board = $this->board();
        $board->setTeam($team);
        $parent = $this->task($board, 'Parent');
        $child  = $this->task($board, 'Child', 1, $parent);
        $field  = new TaskCustomField('Size', CustomFieldType::Text, board: $board);
        $this->em->persist($field);
        foreach ([
            new TaskMember($child, $this->owner, TaskMemberRole::Assignee),
            new TaskComment($child, $this->owner, 'Hello'),
            new TaskChangeHistory($child, $this->owner, TaskChangeType::Title, 'Old', 'New'),
            new TaskDependency($parent, $child, TaskDependencyType::Blocks),
            new TaskLink($child, TaskLinkType::Url, 'https://example.com'),
            new TaskVote($child, $this->owner),
            new TaskDocument($child, 'Notes', 'Body', $this->owner),
            new TaskCustomFieldValue($child, $field),
        ] as $row) {
            $this->em->persist($row);
        }
        $this->em->flush();
    }
}
