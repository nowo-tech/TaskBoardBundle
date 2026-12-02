<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Tests\Functional\MultiBoard\MultiBoardTestCase;

/**
 * Since 3.15.0 (spec 274): the multi-board list and its export leave out the tasks and boards in the trash.
 */
final class TrashMultiBoardTest extends MultiBoardTestCase
{
    use TrashesRows;

    public function testTheListAndTheExportLeaveTheTrashOut(): void
    {
        $live = $this->board('Live');
        $gone = $this->board('Gone');
        $this->make($live, 'Kept task', ['tags' => ['ops']]);
        $binned = $this->make($live, 'Binned task', ['tags' => ['ops']]);
        $this->make($gone, 'Task of the gone board', ['tags' => ['ops']]);
        $this->allow($this->owner, $live, $gone);
        $this->trashTask($binned);
        $this->trashBoard($gone);
        $this->login($this->owner);

        $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();
        self::assertSame(['Kept task'], $this->titles());

        foreach (['', 'label=ops'] as $query) {
            $csv = $this->export('csv', $query);
            self::assertStringContainsString('Kept task', $csv, $query);
            self::assertStringNotContainsString('Binned task', $csv, $query);
            self::assertStringNotContainsString('gone board', $csv, $query);
        }
    }
}
