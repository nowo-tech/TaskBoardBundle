<?php

declare(strict_types=1);

namespace App\TaskBoard;

use Nowo\TaskBoardBundle\Event\BoardDeleteCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Since TaskBoard 3.11.0: the demo's answer to *Delete board* — one warning line in the dialog, as a host adds its own
 * consequences (Beacon: automations, links from other projects). A host may also `refuse('why')`: the dialog then shows
 * the reason and deletes nothing.
 */
#[AsEventListener(event: TaskBoardEvents::BOARD_DELETE_CHECK)]
final class DemoBoardDeleteCheck
{
    public function __invoke(BoardDeleteCheckEvent $event): void
    {
        $event->addWarning('Demo: the board is deleted for every demo visitor until the demo data is loaded again.');
    }
}
