<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Integration\Mapping;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardMetadataListener;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_diff;
use function array_filter;
use function array_map;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function dirname;
use function implode;
use function sprintf;
use function strtolower;
use function sys_get_temp_dir;

use const PHP_VERSION_ID;

/**
 * Since 3.34.0 (audit ZRO-v2-M1): no foreign key of the bundle's schema can be skipped by MySQL 9.x. With foreign keys
 * checked in the SQL layer (`innodb_native_foreign_keys=OFF`), MySQL checks a child row through the first index led by
 * the key's columns, and skips the check when the row has NULL in a later column of that index. MySQL lists the primary
 * key first, then the unique indexes (those without a nullable column first), then the others in the order
 * `CREATE TABLE` gives them. Every mapping group, attributes and XML, with the trash on and off.
 */
final class ForeignKeyIndexOrderTest extends TestCase
{
    private const array GROUPS = [
        'core'              => ['Entity', 'Nowo\\TaskBoardBundle\\Entity'],
        'sync'              => ['Sync/Entity', 'Nowo\\TaskBoardBundle\\Sync\\Entity'],
        'sync-diagnostics'  => ['Sync/Diagnostics/Entity', 'Nowo\\TaskBoardBundle\\Sync\\Diagnostics\\Entity'],
        'sync-backlog'      => ['Sync/Backlog/Entity', 'Nowo\\TaskBoardBundle\\Sync\\Backlog\\Entity'],
        'api'               => ['Api/Entity', 'Nowo\\TaskBoardBundle\\Api\\Entity'],
        'recurrence'        => ['Recurrence/Entity', 'Nowo\\TaskBoardBundle\\Recurrence\\Entity'],
        'template'          => ['Template/Entity', 'Nowo\\TaskBoardBundle\\Template\\Entity'],
        'question'          => ['Question/Entity', 'Nowo\\TaskBoardBundle\\Question\\Entity'],
        'question-reminder' => ['Question/Reminder/Entity', 'Nowo\\TaskBoardBundle\\Question\\Reminder\\Entity'],
        'number'            => ['Number/Entity', 'Nowo\\TaskBoardBundle\\Number\\Entity'],
        'trash'             => ['Trash/Entity', 'Nowo\\TaskBoardBundle\\Trash\\Entity'],
    ];

    /**
     * @return iterable<string, array{0: bool, 1: bool}>
     */
    public static function mappings(): iterable
    {
        foreach ([false, true] as $xml) {
            foreach ([false, true] as $trash) {
                yield sprintf('%s, trash %s', $xml ? 'xml' : 'attributes', $trash ? 'on' : 'off') => [$xml, $trash];
            }
        }
    }

    #[DataProvider('mappings')]
    public function testTheFirstIndexOfEveryForeignKeyHasNoNullableColumnAfterTheKey(bool $xml, bool $trash): void
    {
        $em     = $this->manager($xml, $trash);
        $tables = (new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata())->getTables();
        self::assertGreaterThan(40, count($tables), 'every mapping group is loaded');

        $skipped = [];
        $keys    = 0;
        foreach ($tables as $table) {
            foreach ($table->getForeignKeys() as $key) {
                ++$keys;
                $columns = array_map(strtolower(...), $key->getLocalColumns());
                $first   = self::firstIndexLedBy($table, $columns);
                self::assertNotNull($first, $table->getName() . ' has no index for (' . implode(', ', $columns) . ')');
                $nullable = array_values(array_filter(
                    array_diff(array_map(strtolower(...), $first->getColumns()), $columns),
                    static fn (string $column): bool => !$table->getColumn($column)->getNotnull(),
                ));
                if ($nullable !== []) {
                    $skipped[] = sprintf('%s(%s) through %s (%s)', $table->getName(), implode(', ', $columns), $first->getName(), implode(', ', $first->getColumns()));
                }
            }
        }

        self::assertGreaterThan(50, $keys);
        self::assertSame([], $skipped, 'foreign keys MySQL 9.x would not check for a row with NULL in a later index column');
    }

    /**
     * The first index MySQL keeps for the table whose leading columns are the key's, in MySQL's order of indexes.
     *
     * @param list<string> $columns
     */
    private static function firstIndexLedBy(Table $table, array $columns): ?Index
    {
        $primary  = [];
        $complete = [];
        $nullable = [];
        $plain    = [];
        foreach ($table->getIndexes() as $index) {
            if ($index->isPrimary()) {
                $primary[] = $index;
            } elseif (!$index->isUnique()) {
                $plain[] = $index;
            } elseif (array_filter($index->getColumns(), static fn (string $column): bool => !$table->getColumn($column)->getNotnull()) === []) {
                $complete[] = $index;
            } else {
                $nullable[] = $index;
            }
        }
        foreach (array_merge($primary, $complete, $nullable, $plain) as $index) {
            if (array_slice(array_map(strtolower(...), $index->getColumns()), 0, count($columns)) === $columns) {
                return $index;
            }
        }

        return null;
    }

    private function manager(bool $xml, bool $trash): EntityManager
    {
        $config = ORMSetup::createConfiguration(true);
        if (PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        } else {
            $config->setProxyDir(sys_get_temp_dir() . '/nowo-task-board-fk-order/proxies');
            $config->setProxyNamespace('NowoTaskBoardFkOrderProxies');
        }
        $src   = dirname(__DIR__, 3) . '/src';
        $chain = new MappingDriverChain();
        foreach (self::GROUPS as $group => [$dir, $namespace]) {
            $chain->addDriver($xml
                ? new SimplifiedXmlDriver([$src . '/Resources/config/doctrine-xml/' . $group => $namespace])
                : new AttributeDriver([$src . '/' . $dir]), $namespace);
        }
        $chain->addDriver(new AttributeDriver([dirname(__DIR__, 2) . '/Functional/App/Entity']), 'Nowo\\TaskBoardBundle\\Tests\\Functional\\App\\Entity');
        $config->setMetadataDriverImpl($chain);
        $events = new EventManager();
        $events->addEventListener(Events::loadClassMetadata, new TaskBoardMetadataListener('task_board_tasks', 'task_board_boards', 'task_board_teams', 'task_board_team_members', AppUser::class, trashEnabled: $trash));

        // MySQL's schema, never connected (the server version is given).
        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '9.7.0'], $config), $config, $events);
    }
}
