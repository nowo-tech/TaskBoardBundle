<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonAnonymisedEvent;

/**
 * Since 3.28.0 (ClickUp P0, Q-CK-2): a person of a directory forgotten (the People page, an erasure) takes every
 * diagnostic sample of the directory's connections with it — a `redacted` sample may hold a short text of theirs.
 * Listens to {@see TaskBoardEvents::SYNC_PERSON_ANONYMISED}; registered only with `sync.diagnostics.enabled`.
 */
final readonly class SyncCaptureEraser
{
    public function __construct(private SyncDiagnostics $diagnostics)
    {
    }

    public function __invoke(SyncPersonAnonymisedEvent $event): void
    {
        $this->diagnostics->forgetDirectory($event->directoryId);
    }
}
