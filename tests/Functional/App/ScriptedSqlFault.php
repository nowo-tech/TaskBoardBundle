<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use SensitiveParameter;
use Throwable;

use function array_splice;
use function str_contains;

/**
 * Since 3.9.0: a DBAL middleware of the functional kernel that throws a scripted failure for the next statement whose SQL
 * contains a given text (once), so the failure branches of a write unit (a lock conflict, a unique key race) run on
 * SQLite too. Static and reset by the tests that use it; no statement is changed otherwise.
 */
final class ScriptedSqlFault implements Middleware
{
    /** @var list<array{0: string, 1: Throwable}> */
    private static array $faults = [];

    public static function failNext(string $sqlContains, Throwable $failure): void
    {
        self::$faults[] = [$sqlContains, $failure];
    }

    /**
     * Since 3.20.0: the statements seen since record() (null: not recording), for query-count tests.
     *
     * @var list<string>|null
     */
    private static ?array $recorded = null;

    public static function reset(): void
    {
        self::$faults   = [];
        self::$recorded = null;
    }

    /** Since 3.20.0: starts (again) recording the statements. */
    public static function record(): void
    {
        self::$recorded = [];
    }

    /**
     * Since 3.20.0: the statements seen since record().
     *
     * @return list<string>
     */
    public static function recorded(): array
    {
        return self::$recorded ?? [];
    }

    public static function check(string $sql): void
    {
        if (self::$recorded !== null) {
            self::$recorded[] = $sql;
        }
        foreach (self::$faults as $index => [$text, $failure]) {
            if (str_contains($sql, $text)) {
                array_splice(self::$faults, $index, 1);

                throw $failure;
            }
        }
    }

    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[SensitiveParameter] array $params): DriverConnection
            {
                return new class(parent::connect($params)) extends AbstractConnectionMiddleware {
                    public function prepare(string $sql): Statement
                    {
                        ScriptedSqlFault::check($sql);

                        return parent::prepare($sql);
                    }

                    public function query(string $sql): Result
                    {
                        ScriptedSqlFault::check($sql);

                        return parent::query($sql);
                    }

                    public function exec(string $sql): int|string
                    {
                        ScriptedSqlFault::check($sql);

                        return parent::exec($sql);
                    }
                };
            }
        };
    }
}
