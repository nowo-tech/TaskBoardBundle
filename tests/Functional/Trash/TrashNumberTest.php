<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Tests\Functional\Number\TaskNumberTestCase;

/**
 * Since 3.15.0 (spec 274): a task in the trash is not found by its number (the number stays its own: no other task takes
 * it, and a restore gives it back).
 */
final class TrashNumberTest extends TaskNumberTestCase
{
    use TrashesRows;

    public function testTheLedgerFindsNoTrashedTask(): void
    {
        $board  = $this->board('Ops', tenantKey: 'acme');
        $kept   = $this->task($board, 'Kept');
        $binned = $this->task($board, 'Binned');
        self::assertSame([1, 2], [$kept->getNumber(), $binned->getNumber()]);
        $this->trashTask($binned);

        self::assertSame($kept->getId(), $this->ledger()->find('acme', 1)?->getId());
        self::assertNull($this->ledger()->find('acme', 2));
        self::assertSame([], $this->ledger()->findInScopes(['acme'], 2));
        self::assertSame(3, $this->task($board, 'Next')->getNumber(), 'the number stays taken');
    }
}
