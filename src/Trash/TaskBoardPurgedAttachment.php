<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Nowo\TaskBoardBundle\Event\TaskBoardTrashPurgedEvent;

/**
 * Since 3.17.0 (TB-TRASH-BATCH, Beacon 2026-12-02): an attachment a purge of the trash erased with its task, as
 * {@see TaskBoardTrashPurgedEvent::$attachments} carries it, so the host deletes the stored file at once. Values only —
 * the references the bundle kept, never the file's content: the attachment link's id and URL (the host storage's address
 * of the file) and, for a file a provider sync stored, the storage key the host's `SyncedFileStorageInterface` returned.
 */
final readonly class TaskBoardPurgedAttachment
{
    public function __construct(
        /** The erased task the attachment hung on. */
        public string $taskId,
        /** The attachment link (`TaskLink` of type `attachment`); null for a stored file with no link left. */
        public ?string $linkId,
        /** The file's address in the host storage (the link's URL, else the stored URL). */
        public ?string $url,
        /** The storage key of a file a provider sync stored (`StoredAttachment::$ref`); null for any other attachment. */
        public ?string $storedRef,
        /** The file name shown on the task, when one was kept. */
        public ?string $name,
    ) {
    }
}
