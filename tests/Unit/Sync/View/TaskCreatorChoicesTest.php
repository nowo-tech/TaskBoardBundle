<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync\View;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\View\SyncPersonView;
use Nowo\TaskBoardBundle\Sync\View\TaskCreatorChoices;
use Nowo\TaskBoardBundle\User\TaskBoardUserDirectoryInterface;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Since 3.16.0 (TB-SYNC-CREATOR): the Created by tokens of a row and the options of the list's filter.
 */
final class TaskCreatorChoicesTest extends TestCase
{
    public function testTheTokensOfARow(): void
    {
        $board = new TaskBoard('Demo', 'demo', new stdClass());
        $task  = new Task($board, 'Imported', $this->user(7, 'Ada'));
        $none  = new Task($board, 'No creator', new stdClass());

        self::assertSame(['user:7'], TaskCreatorChoices::tokens($task, null));
        self::assertSame(['user:7', 'person:p1'], TaskCreatorChoices::tokens($task, $this->person('p1', 'Grace')));
        self::assertSame(['person:p1'], TaskCreatorChoices::tokens($none, $this->person('p1', 'Grace')));
        self::assertSame([], TaskCreatorChoices::tokens($none, null));
    }

    public function testTheOptionsAreUniqueSortedAndNamesOnly(): void
    {
        $board      = new TaskBoard('Demo', 'demo', new stdClass());
        $zed        = $this->user(2, 'Zed');
        $a          = new Task($board, 'A', $zed);
        $b          = new Task($board, 'B', $zed);
        $c          = new Task($board, 'C', $this->user(3, 'amy'));
        $d          = new Task($board, 'D', new stdClass());
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('ClickUp');

        $choices = TaskCreatorChoices::choices([$a, $b, $c, $d], [$b->getId() => $this->person('p1', 'Mallory'), $d->getId() => $this->person('p1', 'Mallory')], $translator);
        self::assertSame(['user:3' => 'amy', 'person:p1' => 'Mallory (ClickUp)', 'user:2' => 'Zed'], $choices);
        // Without a translator the provider key is shown.
        self::assertSame(['person:p1' => 'Mallory (clickup)'], TaskCreatorChoices::choices([$d], [$d->getId() => $this->person('p1', 'Mallory')]));
        // A forgotten person's name already names the provider.
        self::assertSame(['person:p2' => 'Former ClickUp user #1'], TaskCreatorChoices::choices([$d], [$d->getId() => new SyncPersonView('p2', 'Former ClickUp user #1', 'clickup', true, true)]));
    }

    public function testAUserReferenceReadsTheHostUser(): void
    {
        $board     = new TaskBoard('Demo', 'demo', new stdClass());
        $task      = new Task($board, 'A', new TaskBoardUserRef('42'));
        $directory = $this->createStub(TaskBoardUserDirectoryInterface::class);
        $directory->method('find')->willReturn($this->user(42, 'Host user'));
        $users = new TaskBoardUsers(TaskBoardUsers::ID, $directory);

        self::assertSame(['user:42' => 'Host user'], TaskCreatorChoices::choices([$task], [], null, $users));
        self::assertSame(['user:42' => '#42'], TaskCreatorChoices::choices([$task], []));
    }

    private function person(string $id, string $name): SyncPersonView
    {
        return new SyncPersonView($id, $name, 'clickup', true, false);
    }

    private function user(int $id, string $name): object
    {
        return new class($id, $name) {
            public function __construct(private readonly int $id, private readonly string $name)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getDisplayName(): string
            {
                return $this->name;
            }
        };
    }
}
