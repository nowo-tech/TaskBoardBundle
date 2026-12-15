<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Repository;

use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Repository\BoardIndexSummaries;
use Nowo\TaskBoardBundle\User\TaskBoardUserDirectoryInterface;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use function array_filter;
use function array_keys;

/**
 * Since 3.20.0: the edges of the board index meta line that the database suites do not reach — the id mode's people,
 * member ids that are no user, and dates read back as strings.
 */
final class BoardIndexSummariesTest extends TestCase
{
    public function testInTheIdModeThePeopleComeFromTheDirectoryOrStayReferences(): void
    {
        $known = new class {
            public function getId(): string
            {
                return 'u1';
            }
        };
        $directory = $this->createStub(TaskBoardUserDirectoryInterface::class);
        $directory->method('find')->willReturnCallback(static fn (string $id): ?object => $id === 'u1' ? $known : null);
        $summaries = new BoardIndexSummaries($this->createStub(EntityManagerInterface::class), new TaskBoardUsers(TaskBoardUsers::ID, $directory));

        $people = (new ReflectionMethod($summaries, 'people'))->invoke($summaries, ['b1' => ['u1', 'u2'], 'b2' => ['u2', "bad\0id"]]);

        self::assertIsArray($people);
        self::assertSame(['u2'], array_keys(array_filter($people, static fn (object $p): bool => $p instanceof TaskBoardUserRef)));
        self::assertSame(['u1', 'u2'], array_keys($people));
        self::assertSame($known, $people['u1']);
        self::assertSame([], (new ReflectionMethod($summaries, 'people'))->invoke($summaries, []));
    }

    public function testAMemberIdIsAStringOrNothing(): void
    {
        $userId = new ReflectionMethod(BoardIndexSummaries::class, 'userId');

        self::assertSame('7', $userId->invoke(null, 7));
        self::assertSame('u1', $userId->invoke(null, new TaskBoardUserRef('u1')));
        self::assertNull($userId->invoke(null, null));
        self::assertNull($userId->invoke(null, ''));
    }

    public function testDatesReadBackAsObjectsOrStrings(): void
    {
        $date = new ReflectionMethod(BoardIndexSummaries::class, 'date');

        self::assertEquals(new DateTimeImmutable('2026-01-01 10:00:00'), $date->invoke(null, new DateTime('2026-01-01 10:00:00')));
        self::assertEquals(new DateTimeImmutable('2026-01-01 10:00:00'), $date->invoke(null, '2026-01-01 10:00:00'));
        self::assertNull($date->invoke(null, ''));
        self::assertNull($date->invoke(null, null));
        self::assertNull($date->invoke(null, 'not a date'));
    }
}
