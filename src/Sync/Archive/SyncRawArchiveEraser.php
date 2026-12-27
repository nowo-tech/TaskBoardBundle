<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Archive;

use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonAnonymisedEvent;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;

/**
 * Since 3.31.0 (ClickUp P5): a person of a directory forgotten (the People page, an erasure) takes with them what the
 * host's raw archive keeps for every connection of that directory — an archived description or comment may be theirs.
 * Listens to {@see TaskBoardEvents::SYNC_PERSON_ANONYMISED}; registered only with `sync.raw_archive.service`.
 *
 * @internal
 */
final readonly class SyncRawArchiveEraser
{
    public function __construct(private SyncStore $store, private SyncRawArchiver $archiver)
    {
    }

    public function __invoke(SyncPersonAnonymisedEvent $event): void
    {
        /** @var list<string> $ids */
        $ids = $this->store->entityManager()->createQueryBuilder()->select('c.id')->from(TaskBoardConnection::class, 'c')
            ->where('IDENTITY(c.directory) = :directory')->setParameter('directory', $event->directoryId)
            ->getQuery()->getSingleColumnResult();
        foreach ($ids as $id) {
            $this->archiver->forgetConnection($id);
        }
    }
}
