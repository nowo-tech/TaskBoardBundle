<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\TaskQuestionAnswerInput;
use Nowo\TaskBoardBundle\Question\TaskQuestionSnapshot;
use Nowo\TaskBoardBundle\Tests\Functional\Question\QuestionTestCase;

use function array_map;

/**
 * Since 3.15.0 (spec 274): the questions of a task (or board) in the trash are in no list or count — the person's
 * questions to answer and asked, the boards and tasks waiting for them, a board's answered questions — and the question
 * itself is not found.
 */
final class TrashQuestionsTest extends QuestionTestCase
{
    use TrashesRows;

    private Task $binned;

    private TaskQuestion $live;

    private TaskQuestion $gone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->binned = $this->task($this->roadmap, 'Binned task');
        $this->binned->addMember(new TaskMember($this->binned, $this->bob, TaskMemberRole::Assignee));
        $this->em->flush();
        $this->em->refresh($this->roadmap);
        $this->live = $this->ask();
        $this->gone = $this->ask($this->binned);
    }

    public function testOpenQuestionsOfATrashedTaskAreInNoListOrCount(): void
    {
        $this->trashTask($this->binned);
        $bob = [$this->subject($this->bob)];

        self::assertSame([$this->live->getId()], $this->ids($this->query()->openForSubjects($bob)));
        self::assertSame([$this->live->getId()], $this->ids($this->query()->openAskedBy($this->owner)));
        self::assertSame([$this->task->getId()], array_map(static fn (Task $task): string => $task->getId(), $this->query()->tasksOpenForSubjects($bob, [$this->roadmap->getId()])));
        self::assertSame(1, $this->query()->countOpenForSubjects($bob, [$this->roadmap->getId()]));
        self::assertSame(1, $this->query()->countOpenOnTasks($bob, [$this->task->getId(), $this->binned->getId()]));
        self::assertSame([$this->roadmap->getId()], array_map(static fn (TaskBoard $board): string => $board->getId(), $this->query()->boardsOpenForSubjects($bob)));

        self::assertNull($this->manager()->find($this->gone->getId()));
        self::assertSame($this->live, $this->manager()->find($this->live->getId()));

        // Once the live task goes to the trash too, the board waits on nothing.
        $this->trashTask($this->task);
        self::assertSame([], $this->query()->boardsOpenForSubjects($bob));
    }

    public function testABoardInTheTrashWaitsOnNothing(): void
    {
        $this->trashBoard($this->roadmap);

        self::assertSame([], $this->query()->boardsOpenForSubjects([$this->subject($this->bob)]));
        self::assertSame([], $this->query()->openForSubjects([$this->subject($this->bob)]));
    }

    public function testAnsweredQuestionsOfATrashedTaskAreNotListed(): void
    {
        foreach ([$this->live, $this->gone] as $question) {
            $this->manager()->answer($this->bob, $question, new TaskQuestionAnswerInput([$question->getOptions()[0]->getId()]));
        }
        $this->trashTask($this->binned);

        self::assertSame([$this->live->getId()], array_map(static fn (TaskQuestionSnapshot $snapshot): string => $snapshot->id, $this->query()->answeredOnBoard($this->roadmap->getId())));
    }

    /**
     * @param list<TaskQuestion> $questions
     *
     * @return list<string>
     */
    private function ids(array $questions): array
    {
        return array_map(static fn (TaskQuestion $question): string => $question->getId(), $questions);
    }
}
