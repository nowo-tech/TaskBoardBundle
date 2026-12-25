<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Event;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Event\TaskChangeMap;
use Nowo\TaskBoardBundle\Event\TaskCommentEvent;
use Nowo\TaskBoardBundle\Event\TaskCreatedEvent;
use Nowo\TaskBoardBundle\Event\TaskMovedEvent;
use Nowo\TaskBoardBundle\Event\TaskUpdatedEvent;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use PHPUnit\Framework\TestCase;
use stdClass;
use Stringable;

use function str_repeat;

/**
 * Since 3.25.0 (Beacon spec 235): task events carry `changes` — `{field: {from, to}}` in the shape of AuditKit's ChangeSet,
 * a description or a comment body only as `{changed: true, from_len, to_len}`. A new key: the existing getters keep
 * their answers.
 */
final class TaskEventChangesTest extends TestCase
{
    public function testAnUpdateGivesFromAndToOfEachChangedField(): void
    {
        $ana    = new TestUser('7', 'ana');
        $board  = new TaskBoard('Board', 'board', $ana);
        $todo   = new BoardColumn($board, 'To do', 0);
        $done   = new BoardColumn($board, 'Done', 1);
        $parent = new Task($board, 'Parent', $ana);
        $task   = new Task($board, 'New title', $ana);
        $task->setDescription('A secret plan, now longer')
            ->setPriority(TaskPriority::High)
            ->setColumn($done)
            ->setEstimatedMinutes(90)
            ->setDueAt(new DateTimeImmutable('2026-12-24 12:00:00', new DateTimeZone('Europe/Madrid')))
            ->setTags(['b', 'a'])
            ->setColor('#ff0000');

        $event = new TaskUpdatedEvent($task, $ana, ['title', 'description', 'priority', 'column', 'estimatedMinutes', 'startAt', 'dueAt', 'tags', 'color', 'parent'], [
            'title'       => 'Old title',
            'description' => 'A secret plan',
            'priority'    => TaskPriority::Low,
            'column'      => $todo,
            'tags'        => ['a'],
            'parent'      => $parent,
        ]);
        $task->setTitle('Later')->setColumn($todo);

        self::assertSame([
            'title'            => ['from' => 'Old title', 'to' => 'New title'],
            'description'      => ['changed' => true, 'from_len' => 13, 'to_len' => 25],
            'priority'         => ['from' => 'low', 'to' => 'high'],
            'column'           => ['from' => $todo->getId(), 'to' => $done->getId()],
            'estimatedMinutes' => ['from' => null, 'to' => 90],
            'startAt'          => ['from' => null, 'to' => null],
            'dueAt'            => ['from' => null, 'to' => '2026-12-24T11:00:00Z'],
            'tags'             => ['from' => ['a'], 'to' => ['a', 'b']],
            'color'            => ['from' => null, 'to' => '#ff0000'],
            'parent'           => ['from' => $parent->getId(), 'to' => null],
        ], $event->getChanges(), 'presented when the event is made: never the description text');
        self::assertSame(['a'], $event->getPreviousValue('tags'), 'the existing getters keep their answers');
        self::assertSame(['b'], $event->getAddedTags());
        self::assertSame(['title' => ['from' => 'x', 'to' => 'Later']], (new TaskUpdatedEvent($task, $ana, ['title'], ['title' => 'x']))->getChanges(), 'only the changed fields');
    }

    public function testMovesAndCommentEditsAndOtherEvents(): void
    {
        $ana   = new TestUser('7', 'ana');
        $board = new TaskBoard('Board', 'board', $ana);
        $todo  = new BoardColumn($board, 'To do', 0);
        $task  = new Task($board, 'Task', $ana);

        self::assertSame(['column' => ['from' => $todo->getId(), 'to' => null]], (new TaskMovedEvent($task, $ana, $todo, null))->getChanges());

        $comment = new TaskComment($task, $ana, 'Edited body');
        self::assertSame(['body' => ['changed' => true, 'from_len' => 4, 'to_len' => 11]], (new TaskCommentEvent($ana, $comment, TaskCommentEvent::EDITED, 4))->getChanges(), 'never the text');
        self::assertSame(['body' => ['changed' => true, 'to_len' => 11]], (new TaskCommentEvent($ana, $comment, TaskCommentEvent::EDITED))->getChanges(), 'no previous length: no from_len');
        self::assertSame([], (new TaskCommentEvent($ana, $comment, TaskCommentEvent::CREATED))->getChanges());
        self::assertSame([], (new TaskCreatedEvent($task, $ana))->getChanges());
    }

    public function testTheMapPresentsValuesLikeAuditKit(): void
    {
        $long     = str_repeat('é', TaskChangeMap::VALUE_MAX + 1);
        $stringId = new class {
            public function getId(): Stringable
            {
                return new class implements Stringable {
                    public function __toString(): string
                    {
                        return 'uuid-1';
                    }
                };
            }
        };
        $intId = new class {
            public function getId(): int
            {
                return 5;
            }
        };
        $noId = new class {
            public function getId(): ?string
            {
                return null;
            }
        };

        self::assertSame(['changed' => true, 'from_len' => 3, 'to_len' => TaskChangeMap::VALUE_MAX + 1], TaskChangeMap::entry('title', 'abc', $long), 'a string over the limit: only lengths');
        self::assertSame(['changed' => true, 'from_len' => 0, 'to_len' => 2], TaskChangeMap::entry('body', null, 'hi'));
        self::assertSame(['changed' => true], TaskChangeMap::entry('tags', ['a'], ['a', $long]), 'a list item over the limit: no values');
        self::assertSame(['from' => ['a'], 'to' => ['a', 'b']], TaskChangeMap::entry('tags', ['a'], ['a', 'b']));
        self::assertSame(['from' => 'uuid-1', 'to' => 5], TaskChangeMap::entry('x', $stringId, $intId));
        self::assertSame(['from' => 'ReadOwn', 'to' => 'reviewer'], TaskChangeMap::entry('x', TaskApiCapability::ReadOwn, TaskMemberRole::Reviewer));
        self::assertSame(['from' => 1.5, 'to' => true], TaskChangeMap::entry('x', 1.5, true));
        self::assertSame(['changed' => true], TaskChangeMap::entry('x', $noId, null), 'an id-less object');
        self::assertSame(['changed' => true], TaskChangeMap::entry('x', new stdClass(), null));
        self::assertSame(['changed' => true], TaskChangeMap::entry('x', [['nested']], []), 'a nested list');
        self::assertSame(['changed' => true], TaskChangeMap::entry('x', ['key' => 'map'], []), 'a map');
        self::assertSame(['from' => [], 'to' => ['a', 1]], TaskChangeMap::entry('x', [], ['a', 1]));
        self::assertSame(['a' => ['from' => 1, 'to' => null]], TaskChangeMap::of(['a' => 1], []));
    }
}
