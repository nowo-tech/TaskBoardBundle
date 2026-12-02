<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Service\TaskBoardEraser;

/**
 * Since 1.25: one slice of {@see TaskBoardEraser}. `deleted` = tasks removed by this
 * call; `remaining` = tasks still on the board; call again with `cursor` until `done`.
 *
 * Since 3.15.0 (spec 274): a purge of the trash also reports the ids of the tasks it erased and of their documents
 * (`taskIds`, `documentIds`), so the host drops what it keeps for them; empty for every other erase.
 */
final readonly class EraseProgress
{
    public function __construct(
        public int $deleted,
        public int $remaining,
        public bool $done,
        public ?EraseCursor $cursor,
        /** @var list<string> */
        public array $taskIds = [],
        /** @var list<string> */
        public array $documentIds = [],
        /** Since 3.15.0 (audit ZHF-H-1): a purge of the trash stopped because the batch was restored or purged meanwhile. */
        public bool $aborted = false,
    ) {
    }
}
