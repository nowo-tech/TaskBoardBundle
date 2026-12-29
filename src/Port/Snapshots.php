<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Port;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Support\MemberLabelPrivacy;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\ValueObject\BoardColumnSnapshot;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardSnapshot;
use Nowo\TaskBoardBundle\ValueObject\TaskChangeSnapshot;
use Nowo\TaskBoardBundle\ValueObject\TaskCommentSnapshot;
use Nowo\TaskBoardBundle\ValueObject\TaskSnapshot;
use Nowo\TaskBoardBundle\ValueObject\TaskSyncDirectorySnapshot;
use Nowo\TaskBoardBundle\View\BoardCardView;

use function array_values;
use function in_array;

/**
 * Since 2.15.0: copies the bundle's entities into the snapshot value objects of the framework-free ports. Reads getters
 * only (no lazy collection is initialised) and keeps no reference to the entity. Stateless. Since 3.34.0 (audit ZRO-L2) a
 * name snapshot or member history value stored as an e-mail before 3.34.0 is handed out as null
 * ({@see MemberLabelPrivacy::orNull()}); the person's id stays.
 *
 * @internal
 */
final class Snapshots
{
    public static function board(TaskBoard $board): TaskBoardSnapshot
    {
        return new TaskBoardSnapshot(
            $board->getId(),
            $board->getSlug(),
            $board->getName(),
            $board->getTenantKey(),
            ActorId::of($board->getCreator()),
            MemberLabelPrivacy::orNull($board->getCreatorName()),
            $board->isArchived(),
            $board->getCreatedAt(),
        );
    }

    /**
     * Since 2.16.0 (spec 234): `$last` is whether it is the board's last ("done") column.
     */
    /**
     * @param list<BoardColumn>|null $columns since 2.19.0: the board's columns by position the type is read among
     *                                        (default: the column's board's)
     */
    public static function column(BoardColumn $column, bool $last, ?array $columns = null): BoardColumnSnapshot
    {
        return new BoardColumnSnapshot(
            $column->getId(),
            $column->getBoard()->getId(),
            $column->getName(),
            $column->getPosition(),
            $column->isHumansOnly(),
            $last,
            ColumnTypes::of($column, $columns)->value,
        );
    }

    public static function task(Task $task): TaskSnapshot
    {
        $board = $task->getBoard();

        return new TaskSnapshot(
            $task->getId(),
            $board->getId(),
            $board->getTenantKey(),
            $task->getTitle(),
            $task->getNumber(),
            $task->getColumn()?->getId(),
            $task->getParent()?->getId(),
            ActorId::of($task->getCreator()),
            MemberLabelPrivacy::orNull($task->getCreatorName()),
            $task->getPriority(),
            $task->isCompleted(),
            $task->isArchived(),
            $task->getStartAt(),
            $task->getDueAt(),
            array_values($task->getTags()),
            $task->getExternalId(),
            $task->getCreatedAt(),
            $task->getUpdatedAt(),
        );
    }

    /**
     * Since 3.34.0: the snapshot of a read-model board card (the same values as {@see self::task()} for its task; the external
     * id is not read for a card and is null).
     */
    public static function card(BoardCardView $card): TaskSnapshot
    {
        $board = $card->getBoard();

        return new TaskSnapshot(
            $card->getId(),
            $board->getId(),
            $board->getTenantKey(),
            $card->getTitle(),
            $card->getNumber(),
            $card->getColumn()?->getId(),
            $card->getParentId(),
            $card->getCreatorId(),
            MemberLabelPrivacy::orNull($card->getCreatorName()),
            $card->getPriority(),
            $card->isCompleted(),
            $card->isArchived(),
            $card->getStartAt(),
            $card->getDueAt(),
            $card->getTags(),
            null,
            $card->getCreatedAt(),
            $card->getUpdatedAt(),
        );
    }

    public static function comment(TaskComment $comment): TaskCommentSnapshot
    {
        $task = $comment->getTask();

        return new TaskCommentSnapshot(
            $comment->getId(),
            $task->getId(),
            $task->getBoard()->getId(),
            ActorId::of($comment->getAuthor()),
            MemberLabelPrivacy::orNull($comment->getAuthorName()),
            $comment->getBody(),
            $comment->getCause(),
            $comment->isDeleted(),
            $comment->getCreatedAt(),
            $comment->getEditedAt(),
        );
    }

    public static function change(TaskChangeHistory $entry): TaskChangeSnapshot
    {
        $task = $entry->getTask();
        // Since 3.34.0 (audit ZRO-L2): a member value stored before 3.34.0 could be an e-mail.
        $member = in_array($entry->getChangeType(), [TaskChangeType::MemberAdded, TaskChangeType::MemberRemoved, TaskChangeType::MemberNotCopied], true);

        return new TaskChangeSnapshot(
            $entry->getId(),
            $task->getId(),
            $task->getBoard()->getId(),
            ActorId::of($entry->getUser()),
            MemberLabelPrivacy::orNull($entry->getUserName()),
            $entry->getChangeType(),
            $member ? MemberLabelPrivacy::orNull($entry->getOldValue()) : $entry->getOldValue(),
            $member ? MemberLabelPrivacy::orNull($entry->getNewValue()) : $entry->getNewValue(),
            $entry->getContext(),
            $entry->getCause(),
            $entry->getCreatedAt(),
        );
    }

    public static function directory(TaskSyncDirectory $directory): TaskSyncDirectorySnapshot
    {
        return new TaskSyncDirectorySnapshot(
            $directory->getId(),
            $directory->getProvider(),
            $directory->getScopeKey(),
            $directory->getWorkspaceId(),
        );
    }
}
