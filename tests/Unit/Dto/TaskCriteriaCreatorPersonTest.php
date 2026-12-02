<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Dto;

use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use PHPUnit\Framework\TestCase;

/**
 * Since 3.16.0 (TB-SYNC-CREATOR): a `person:<id>` creator token names a provider person.
 */
final class TaskCriteriaCreatorPersonTest extends TestCase
{
    public function testThePersonOfACreatorToken(): void
    {
        $criteria = TaskCriteria::forBoards(['b1']);

        self::assertNull($criteria->creatorPersonId());
        self::assertNull($criteria->createdBy('42')->creatorPersonId());
        self::assertNull($criteria->createdBy('person:')->creatorPersonId());
        self::assertSame('p-1', $criteria->createdBy('person:p-1')->creatorPersonId());
        self::assertSame('person:p-1', $criteria->createdBy('person:p-1')->creatorId);
    }
}
