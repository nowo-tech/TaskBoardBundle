<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Question;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Question\Reminder\Entity\TaskQuestionReminderMark;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;

use function array_filter;
use function array_values;
use function explode;
use function file_get_contents;
use function str_contains;
use function str_starts_with;
use function strpos;
use function substr;
use function trim;

/**
 * Since 3.17.0 (audit ZHX-L2): the DDL of UPGRADING "Schema change when you turn question reminders on", applied on the
 * database of the run (SQLite, MySQL, MariaDB, PostgreSQL), leaves nothing for `SchemaTool` to change on the table.
 */
final class TaskQuestionReminderSchemaTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        self::$taskBoardConfig = ['task_questions' => ['enabled' => true, 'reminders' => ['enabled' => true]]];
        parent::setUp();
    }

    public function testTheUpgradingDdlMatchesTheMapping(): void
    {
        $connection = $this->em->getConnection();
        $platform   = $connection->getDatabasePlatform();
        $section    = $platform instanceof AbstractMySQLPlatform ? 'MySQL' : ($platform instanceof PostgreSQLPlatform ? 'PostgreSQL' : 'SQLite');

        $connection->executeStatement('DROP TABLE ' . TaskQuestionReminderMark::TABLE);
        $statements = $this->ddl($section);
        self::assertNotSame([], $statements);
        foreach ($statements as $sql) {
            $connection->executeStatement($sql);
        }

        $diff = array_values(array_filter(
            (new SchemaTool($this->em))->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata()),
            static fn (string $sql): bool => str_contains($sql, TaskQuestionReminderMark::TABLE),
        ));
        self::assertSame([], $diff, $section);
    }

    /**
     * @return list<string> the statements of the platform's part of the SQL block
     */
    private function ddl(string $section): array
    {
        $upgrading = (string) file_get_contents(__DIR__ . '/../../../docs/UPGRADING.md');
        $start     = (int) strpos($upgrading, '### Schema change when you turn question reminders on');
        $block     = substr($upgrading, (int) strpos($upgrading, '```sql', $start) + 6);
        $block     = substr($block, 0, (int) strpos($block, '```'));
        $current   = null;
        $found     = [];
        foreach (explode("\n", $block) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '-- ')) {
                $current = str_starts_with($line, '-- ' . $section) ? $section : null;
            } elseif ($line !== '' && $current !== null) {
                $found[] = substr($line, 0, -1);
            }
        }

        return $found;
    }
}
