<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Support;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Support\TaskReferenceContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

use function strlen;

final class TaskReferenceContextTest extends TestCase
{
    public function testWhatIsWrittenIsReadBackAndFitsTheColumn(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $one   = new Task($board, 'One', new stdClass());
        $two   = new Task($board, 'Two', new stdClass());

        foreach (TaskDependencyType::cases() as $type) {
            foreach ([true, false] as $incoming) {
                $context = TaskReferenceContext::dependency($type->relation($incoming), $one);
                self::assertSame($type->relation($incoming), TaskReferenceContext::relation($context));
                self::assertSame($one->getId(), TaskReferenceContext::newTaskId(TaskChangeType::DependencyAdded, $context));
                self::assertSame($one->getId(), TaskReferenceContext::oldTaskId(TaskChangeType::DependencyRemoved, $context));
                self::assertLessThanOrEqual(255, strlen($context));
            }
        }

        $both = (string) TaskReferenceContext::parent($one, $two);
        self::assertSame([$one->getId(), $two->getId()], [TaskReferenceContext::oldTaskId(TaskChangeType::Parent, $both), TaskReferenceContext::newTaskId(TaskChangeType::Parent, $both)]);
        self::assertLessThanOrEqual(255, strlen($both));
        self::assertSame('task:' . $two->getId(), TaskReferenceContext::parent(null, $two), 'the form of 2.20');
        self::assertNull(TaskReferenceContext::parent(null, null));
    }

    #[DataProvider('stored')]
    public function testStoredContextsAreReadAsTheyAre(TaskChangeType $type, ?string $context, ?string $relation, ?string $old, ?string $new): void
    {
        self::assertSame([$relation, $old, $new], [TaskReferenceContext::relation($context), TaskReferenceContext::oldTaskId($type, $context), TaskReferenceContext::newTaskId($type, $context)]);
    }

    /** @return iterable<string, array{TaskChangeType, string|null, string|null, string|null, string|null}> */
    public static function stored(): iterable
    {
        yield 'dependency before 3.34.1' => [TaskChangeType::DependencyAdded, 'blocks', 'blocks', null, null];
        yield 'dependency' => [TaskChangeType::DependencyRemoved, 'blocked_by task:a', 'blocked_by', 'a', null];
        yield 'dependency without a context' => [TaskChangeType::DependencyAdded, null, null, null, null];
        yield 'parent before 3.34.1' => [TaskChangeType::Parent, 'task:a', null, null, 'a'];
        yield 'to the top level' => [TaskChangeType::Parent, 'from:b', null, 'b', null];
        yield 'copy' => [TaskChangeType::Duplicated, 'task:a recurring', null, 'a', null];
        yield 'another row' => [TaskChangeType::MemberAdded, 'assignee user:7', 'assignee', null, null];
    }
}
