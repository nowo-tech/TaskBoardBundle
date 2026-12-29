<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Port;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardSnapshot;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class SnapshotsTest extends TestCase
{
    use PortFixtures;

    public function testBoard(): void
    {
        $board    = $this->board();
        $snapshot = Snapshots::board($board);

        self::assertSame($board->getId(), $snapshot->id);
        self::assertSame('roadmap', $snapshot->slug);
        self::assertSame('Roadmap', $snapshot->name);
        self::assertSame('acme', $snapshot->tenantKey);
        self::assertSame('u-7', $snapshot->creatorId);
        self::assertSame($board->getCreatorName(), $snapshot->creatorName);
        self::assertFalse($snapshot->archived);
        self::assertSame($board->getCreatedAt(), $snapshot->createdAt);
    }

    public function testTheBoardSnapshotsPublicConstructorUsesTheSameMapping(): void
    {
        $board = $this->board();

        self::assertEquals(Snapshots::board($board), TaskBoardSnapshot::of($board));
        self::assertSame('roadmap', TaskBoardSnapshot::of($board)->slug);

        $board->archive();
        self::assertTrue(TaskBoardSnapshot::of($board)->archived);
        self::assertEquals(Snapshots::board($board), TaskBoardSnapshot::of($board));
    }

    public function testTask(): void
    {
        $task     = $this->task();
        $snapshot = Snapshots::task($task);

        self::assertSame($task->getId(), $snapshot->id);
        self::assertSame($task->getBoard()->getId(), $snapshot->boardId);
        self::assertSame('acme', $snapshot->tenantKey);
        self::assertSame('Ship it', $snapshot->title);
        self::assertNull($snapshot->number);
        self::assertSame($task->getColumn()?->getId(), $snapshot->columnId);
        self::assertSame($task->getParent()?->getId(), $snapshot->parentId);
        self::assertSame('u-7', $snapshot->creatorId);
        self::assertSame($task->getCreatorName(), $snapshot->creatorName);
        self::assertSame(TaskPriority::High, $snapshot->priority);
        self::assertFalse($snapshot->completed);
        self::assertFalse($snapshot->archived);
        self::assertNull($snapshot->startAt);
        self::assertSame($task->getDueAt(), $snapshot->dueAt);
        self::assertSame($task->getTags(), $snapshot->tags);
        self::assertNull($snapshot->externalId);
        self::assertSame($task->getCreatedAt(), $snapshot->createdAt);
        self::assertSame($task->getUpdatedAt(), $snapshot->updatedAt);
    }

    public function testTaskWithoutColumnParentOrCreator(): void
    {
        $snapshot = Snapshots::task(new Task($this->board(), 'Bare', null));

        self::assertNull($snapshot->columnId);
        self::assertNull($snapshot->parentId);
        self::assertNull($snapshot->creatorId);
    }

    public function testComment(): void
    {
        $comment  = $this->comment();
        $snapshot = Snapshots::comment($comment);

        self::assertSame($comment->getId(), $snapshot->id);
        self::assertSame($comment->getTask()->getId(), $snapshot->taskId);
        self::assertSame($comment->getTask()->getBoard()->getId(), $snapshot->boardId);
        self::assertSame('u-7', $snapshot->authorId);
        self::assertSame($comment->getAuthorName(), $snapshot->authorName);
        self::assertSame('Looks good', $snapshot->body);
        self::assertSame('rule:42', $snapshot->cause);
        self::assertFalse($snapshot->deleted);
        self::assertSame($comment->getCreatedAt(), $snapshot->createdAt);
        self::assertNull($snapshot->editedAt);
    }

    public function testChange(): void
    {
        $change   = $this->change();
        $snapshot = Snapshots::change($change);

        self::assertSame($change->getId(), $snapshot->id);
        self::assertSame($change->getTask()->getId(), $snapshot->taskId);
        self::assertSame($change->getTask()->getBoard()->getId(), $snapshot->boardId);
        self::assertSame('u-7', $snapshot->userId);
        self::assertSame($change->getUserName(), $snapshot->userName);
        self::assertSame(TaskChangeType::Title, $snapshot->changeType);
        self::assertSame('old', $snapshot->oldValue);
        self::assertSame('new', $snapshot->newValue);
        self::assertSame('title', $snapshot->context);
        self::assertSame('rule:7', $snapshot->cause);
        self::assertSame($change->getCreatedAt(), $snapshot->createdAt);
    }

    public function testDirectory(): void
    {
        $directory = $this->directory();
        $snapshot  = Snapshots::directory($directory);

        self::assertSame($directory->getId(), $snapshot->id);
        self::assertSame('clickup', $snapshot->provider);
        self::assertSame('project:1', $snapshot->scopeKey);
        self::assertSame('ws-1', $snapshot->workspaceId);
    }

    /**
     * Audit ZRO-L2: a name snapshot or member value stored as an e-mail before 3.34.0 reaches the host ports and
     * listeners as null; the person's id stays, and any other value is unchanged.
     */
    public function testEmailShapedNamesStoredBefore334AreNull(): void
    {
        $board = $this->board();
        (new ReflectionProperty(TaskBoard::class, 'creatorName'))->setValue($board, 'ana@example.com');
        self::assertNull(Snapshots::board($board)->creatorName);
        self::assertSame('u-7', Snapshots::board($board)->creatorId);

        $task = $this->task();
        (new ReflectionProperty(Task::class, 'creatorName'))->setValue($task, ' ana@example.com ');
        self::assertNull(Snapshots::task($task)->creatorName);

        $comment = $this->comment();
        (new ReflectionProperty(TaskComment::class, 'authorName'))->setValue($comment, 'ana@example.com');
        self::assertNull(Snapshots::comment($comment)->authorName);
        self::assertSame('u-7', Snapshots::comment($comment)->authorId);

        $member = new TaskChangeHistory($this->task(), $this->user(), TaskChangeType::MemberAdded, 'Old Name', 'bob@example.com');
        (new ReflectionProperty(TaskChangeHistory::class, 'userName'))->setValue($member, 'ana@example.com');
        $snapshot = Snapshots::change($member);
        self::assertNull($snapshot->userName);
        self::assertSame('Old Name', $snapshot->oldValue);
        self::assertNull($snapshot->newValue);
        self::assertNull(Snapshots::change(new TaskChangeHistory($this->task(), $this->user(), TaskChangeType::MemberRemoved, 'bob@example.com', null))->oldValue);

        // Audit ZRO-v-L1: a member left out of a copy is a label too (its context is the role).
        self::assertNull(Snapshots::change(new TaskChangeHistory($this->task(), $this->user(), TaskChangeType::MemberNotCopied, null, 'bob@example.com', 'watcher'))->newValue);

        // Only member values are labels: an e-mail typed into a title stays.
        self::assertSame('bob@example.com', Snapshots::change(new TaskChangeHistory($this->task(), $this->user(), TaskChangeType::Title, 'a', 'bob@example.com'))->newValue);
    }
}
