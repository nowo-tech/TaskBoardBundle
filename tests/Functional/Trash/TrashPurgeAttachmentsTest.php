<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashPurgedEvent;
use Nowo\TaskBoardBundle\Event\TaskErasedEvent;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncAttachment;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\SyncFunctionalTestCase;
use Nowo\TaskBoardBundle\Trash\TaskBoardPurgedAttachment;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function usort;

/**
 * Since 3.17.0 (TB-TRASH-BATCH): the PURGED event of a slice lists the attachments erased with its tasks — the
 * attachment links (url, label) and, with sync, the stored copies' references the host deletes from its storage
 * (merged into their link, or on their own for an inline image). Other links are not attachments.
 */
final class TrashPurgeAttachmentsTest extends SyncFunctionalTestCase
{
    /** @var list<object> */
    private array $purged = [];

    /** @var list<object> */
    private array $erased = [];

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    protected static function syncConfig(): array
    {
        return self::SYNC_CONFIG + ['trash' => ['enabled' => true]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->dispatcher()->addListener(TaskBoardEvents::PURGED, function (object $event): void {
            $this->purged[] = $event;
        });
        $this->dispatcher()->addListener(TaskBoardEvents::TASK_ERASED, function (object $event): void {
            $this->erased[] = $event;
        });
    }

    public function testThePurgeAnnouncesTheErasedAttachmentsAndTheirStoredCopies(): void
    {
        $board  = $this->board('Files');
        $task   = $this->task($board, 'With files');
        $live   = $this->task($board, 'Kept');
        $plain  = new TaskLink($task, TaskLinkType::Attachment, 'https://files.example.com/plain.pdf', 'Plain');
        $stored = new TaskLink($task, TaskLinkType::Attachment, 'https://files.example.com/stored.png', 'Stored');
        $kept   = new TaskLink($live, TaskLinkType::Attachment, 'https://files.example.com/kept.pdf', 'Kept');
        $other  = new TaskLink($task, TaskLinkType::Url, 'https://example.com/page', 'Not a file');
        foreach ([$plain, $stored, $kept, $other] as $link) {
            $this->em->persist($link);
        }
        // Copies of a board that was unlinked since (no sync item): one shown as a link, one inline image.
        $this->em->persist(new TaskSyncAttachment(null, $task, 'att-1', 10, null, 'ref/stored', 'https://storage.example.com/stored', 'stored.png', 'image/png', 10, link: $stored));
        $this->em->persist(new TaskSyncAttachment(null, $task, 'att-2', 20, null, 'ref/inline', 'https://storage.example.com/inline', 'inline.png', 'image/png', 20));
        $this->em->persist(new TaskSyncAttachment(null, $live, 'att-3', 30, null, 'ref/kept', 'https://storage.example.com/kept', 'kept.png', 'image/png', 30));
        $this->em->flush();
        $taskId = $task->getId();

        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $entry    = $trash->trashTasks([$task], $this->owner);
        $progress = $trash->purge($entry->getId(), $this->owner);
        self::assertTrue($progress->done);

        self::assertCount(1, $this->purged);
        $event = $this->purged[0];
        self::assertInstanceOf(TaskBoardTrashPurgedEvent::class, $event);
        $attachments = $event->attachments;
        usort($attachments, static fn (TaskBoardPurgedAttachment $a, TaskBoardPurgedAttachment $b): int => [$a->name, $a->url] <=> [$b->name, $b->url]);
        self::assertSame(
            [
                [$taskId, $plain->getId(), 'https://files.example.com/plain.pdf', null, 'Plain'],
                [$taskId, $stored->getId(), 'https://files.example.com/stored.png', 'ref/stored', 'Stored'],
                [$taskId, null, 'https://storage.example.com/inline', 'ref/inline', 'inline.png'],
            ],
            array_map(static fn (TaskBoardPurgedAttachment $a): array => [$a->taskId, $a->linkId, $a->url, $a->storedRef, $a->name], $attachments),
        );
        self::assertCount(3, $progress->attachments);

        // TASK_ERASED names the stored copies too.
        self::assertCount(1, $this->erased);
        self::assertInstanceOf(TaskErasedEvent::class, $this->erased[0]);
        self::assertContains('ref/stored', $this->erased[0]->attachmentRefs);
        self::assertContains('ref/inline', $this->erased[0]->attachmentRefs);

        // The live task keeps its link and its stored copy.
        $this->em->clear();
        self::assertInstanceOf(TaskLink::class, $this->em->find(TaskLink::class, $kept->getId()));
        self::assertCount(1, $this->em->getRepository(TaskSyncAttachment::class)->findAll());
    }

    public function testAPurgeWithoutAttachmentsAnnouncesNone(): void
    {
        $board = $this->board('Empty');
        $trash = self::getContainer()->get(TaskBoardTrash::class);
        self::assertInstanceOf(TaskBoardTrash::class, $trash);
        $entry = $trash->trashTasks([$this->task($board, 'Bare')], $this->owner);
        $trash->purge($entry->getId(), $this->owner);
        self::assertCount(1, $this->purged);
        self::assertInstanceOf(TaskBoardTrashPurgedEvent::class, $this->purged[0]);
        self::assertSame([], $this->purged[0]->attachments);
    }
}
