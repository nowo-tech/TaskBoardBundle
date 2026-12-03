<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Question;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\TaskQuestionAnswerInput;
use Nowo\TaskBoardBundle\Question\TaskQuestionDecisionFilter;
use Nowo\TaskBoardBundle\Question\TaskQuestionDecisionSnapshot;
use Nowo\TaskBoardBundle\Question\TaskQuestionQuery;
use Nowo\TaskBoardBundle\Question\TaskQuestionSnapshot;

use function array_map;
use function strtoupper;

/**
 * Since 3.17.0 (Beacon spec 242 T003 / T004): {@see TaskQuestionQuery::answeredOnBoards()}
 * — the answered questions of the boards given, newest answer first, with the filters and keyset pages of a Decisions page
 * — and {@see TaskQuestionQuery::openDueBetween()}.
 */
final class TaskQuestionDecisionsTest extends QuestionTestCase
{
    private TaskBoard $ops;

    private Task $deploy;

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['task_questions' => ['enabled' => true], 'trash' => ['enabled' => true]];
        parent::setUp();
        $this->ops    = $this->board('Ops', tenantKey: 'acme');
        $this->deploy = $this->task($this->ops, 'Deploy the API');
        $this->deploy->addMember(new TaskMember($this->deploy, $this->bob, TaskMemberRole::Assignee));
        $this->ops->setNumberPrefix('OPS');
        $this->deploy->assignNumber(7);
        $this->task->assignNumber(3);
        $this->em->flush();
        $this->em->refresh($this->ops);
    }

    public function testTheAnsweredQuestionsOfTheBoardsNewestFirstWithTheirLabels(): void
    {
        [$roadmap, $ops, $hidden] = $this->decisions();

        $rows = $this->query()->answeredOnBoards([$this->roadmap->getId(), $this->ops->getId()]);
        self::assertSame([$ops->getId(), $roadmap->getId()], $this->ids($rows));
        self::assertSame(['OPS-7', '#3'], array_map(static fn (TaskQuestionDecisionSnapshot $row): ?string => $row->taskNumberLabel, $rows));
        self::assertSame(['Ops', 'Roadmap'], array_map(static fn (TaskQuestionDecisionSnapshot $row): string => $row->boardName, $rows));
        self::assertSame('Alice', $rows[0]->question->currentAnswer?->answeredByName);

        // Exact board ids only (REQ-SEC-006), none given or an empty one: nothing.
        self::assertSame([], $this->query()->answeredOnBoards([]));
        self::assertSame([], $this->query()->answeredOnBoards(['']));
        self::assertSame([], $this->query()->answeredOnBoards([strtoupper($this->roadmap->getId())]));
        self::assertSame([$hidden->getId()], $this->ids($this->query()->answeredOnBoards([$hidden->getTask()->getBoard()->getId()])));

        // A task without a number has no label.
        $this->em->getConnection()->executeStatement('UPDATE task_board_tasks SET number = NULL WHERE id = ?', [$this->task->getId()]);
        $this->em->clear();
        self::assertNull($this->query()->answeredOnBoards([$this->roadmap->getId()])[0]->taskNumberLabel);

        // A task or a board in the trash leaves the list.
        $this->em->getConnection()->executeStatement("UPDATE task_board_tasks SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$this->deploy->getId()]);
        self::assertSame([$roadmap->getId()], $this->ids($this->query()->answeredOnBoards([$this->roadmap->getId(), $this->ops->getId()])));
        $this->em->getConnection()->executeStatement("UPDATE task_board_boards SET trashed_at = '2026-12-01 10:00:00' WHERE id = ?", [$this->roadmap->getId()]);
        self::assertSame([], $this->query()->answeredOnBoards([$this->roadmap->getId(), $this->ops->getId()]));
    }

    public function testTheFilters(): void
    {
        [$roadmap, $ops] = $this->decisions();
        $both            = [$this->roadmap->getId(), $this->ops->getId()];
        $find            = fn (TaskQuestionDecisionFilter $filter): array => $this->ids($this->query()->answeredOnBoards($both, $filter));

        self::assertSame([$ops->getId()], $find(new TaskQuestionDecisionFilter(answeredFrom: new DateTimeImmutable('2026-11-02 00:00:00'))));
        self::assertSame([$roadmap->getId()], $find(new TaskQuestionDecisionFilter(answeredTo: new DateTimeImmutable('2026-11-01 23:59:59'))));
        self::assertSame([$ops->getId()], $find(new TaskQuestionDecisionFilter(taskText: ' deploy ')));
        self::assertSame([$ops->getId()], $find(new TaskQuestionDecisionFilter(taskText: 'OPS-7')));
        self::assertSame([$roadmap->getId()], $find(new TaskQuestionDecisionFilter(taskText: '#3')));
        self::assertSame([], $find(new TaskQuestionDecisionFilter(taskText: '#99')));
        // A bare number is title text, and LIKE wildcards are literal.
        self::assertSame([], $find(new TaskQuestionDecisionFilter(taskText: '3')));
        self::assertSame([], $find(new TaskQuestionDecisionFilter(taskText: '%')));
        self::assertSame([$roadmap->getId()], $find(new TaskQuestionDecisionFilter(answererText: 'BOB')));
        self::assertSame([], $find(new TaskQuestionDecisionFilter(answererText: '_')));
        self::assertSame([$ops->getId(), $roadmap->getId()], $find(new TaskQuestionDecisionFilter(taskText: ' ', answererText: '')));
    }

    public function testKeysetPages(): void
    {
        $open                     = $this->ask();
        [$roadmap, $ops, $hidden] = $this->decisions();
        $both                     = [$this->roadmap->getId(), $this->ops->getId()];

        self::assertSame([$ops->getId()], $this->ids($this->query()->answeredOnBoards($both, limit: 1)));
        self::assertSame([$roadmap->getId()], $this->ids($this->query()->answeredOnBoards($both, limit: 0, afterId: $ops->getId())));
        self::assertSame([], $this->ids($this->query()->answeredOnBoards($both, afterId: $roadmap->getId())));
        // A cursor of another board, an unknown one or an open question is ignored.
        foreach ([$hidden->getId(), 'unknown', '', $open->getId()] as $cursor) {
            self::assertSame([$ops->getId(), $roadmap->getId()], $this->ids($this->query()->answeredOnBoards($both, afterId: $cursor)));
        }
    }

    public function testTheOpenQuestionsDueBetweenTwoDates(): void
    {
        $soon  = $this->dueOn($this->ask(), '2026-12-05');
        $first = $this->dueOn($this->ask($this->deploy), '2026-12-03');
        $later = $this->dueOn($this->ask(), '2026-12-10');
        $past  = $this->dueOn($this->ask(), '2026-11-30');
        $this->ask();
        $answered = $this->dueOn($this->ask(), '2026-12-04');
        $this->manager()->answerAsSubject($answered->getId(), $this->subject($this->bob), 'Bob', new TaskQuestionAnswerInput([$answered->getOptions()[0]->getId()]));
        $archivedTask = $this->task($this->roadmap, 'Closed');
        $archivedTask->addMember(new TaskMember($archivedTask, $this->bob, TaskMemberRole::Assignee));
        $this->em->flush();
        $this->em->refresh($this->roadmap);
        $closed = $this->dueOn($this->ask($archivedTask), '2026-12-04');
        $this->em->getConnection()->executeStatement("UPDATE task_board_tasks SET archived_at = '2026-12-01 10:00:00' WHERE id = ?", [$archivedTask->getId()]);
        $this->em->clear();

        $due = $this->query()->openDueBetween(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-05'));
        self::assertSame([$first->getId(), $soon->getId()], array_map(static fn (TaskQuestionSnapshot $question): string => $question->id, $due));
        self::assertSame('2026-12-03', $due[0]->dueOn?->format('Y-m-d'));
        self::assertNotSame([], $due[0]->recipients);
        self::assertCount(1, $this->query()->openDueBetween(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'), 1));
        self::assertSame([$past->getId()], array_map(static fn (TaskQuestionSnapshot $question): string => $question->id, $this->query()->openDueBetween(new DateTimeImmutable('2026-11-30'), new DateTimeImmutable('2026-11-30'))));
        self::assertNotContains($later->getId(), array_map(static fn (TaskQuestionSnapshot $question): string => $question->id, $due));
        self::assertNotContains($closed->getId(), array_map(static fn (TaskQuestionSnapshot $question): string => $question->id, $due));
    }

    /**
     * Three answered questions — Roadmap (bob, 1 Nov), Ops (Alice, 2 Nov), a third board (3 Nov) — and an open and a
     * withdrawn one on Roadmap.
     *
     * @return array{0: TaskQuestion, 1: TaskQuestion, 2: TaskQuestion}
     */
    private function decisions(): array
    {
        $hiddenBoard = $this->board('Hidden', tenantKey: 'acme');
        $hiddenTask  = $this->task($hiddenBoard, 'Secret');
        $hiddenTask->addMember(new TaskMember($hiddenTask, $this->bob, TaskMemberRole::Assignee));
        $this->em->flush();
        $this->em->refresh($hiddenBoard);

        $roadmap = $this->answered($this->ask(), 'Bob Builder', '2026-11-01 10:00:00');
        $ops     = $this->answered($this->ask($this->deploy), 'Alice', '2026-11-02 10:00:00');
        $hidden  = $this->answered($this->ask($hiddenTask), 'Carol', '2026-11-03 10:00:00');
        $this->ask();
        $withdrawn = $this->ask();
        $this->manager()->withdraw($this->owner, $withdrawn, 'Not needed');
        $this->em->clear();

        return [$roadmap, $ops, $hidden];
    }

    private function answered(TaskQuestion $question, string $answerer, string $at): TaskQuestion
    {
        $this->manager()->answerAsSubject($question->getId(), $this->subject($this->bob), $answerer, new TaskQuestionAnswerInput([$question->getOptions()[0]->getId()]));
        $this->em->getConnection()->executeStatement('UPDATE ' . TaskQuestion::TABLE . ' SET answered_at = ? WHERE id = ?', [$at, $question->getId()]);

        return $question;
    }

    private function dueOn(TaskQuestion $question, string $date): TaskQuestion
    {
        $this->em->getConnection()->executeStatement('UPDATE ' . TaskQuestion::TABLE . ' SET due_on = ? WHERE id = ?', [$date, $question->getId()]);

        return $question;
    }

    /**
     * @param list<TaskQuestionDecisionSnapshot> $rows
     *
     * @return list<string>
     */
    private function ids(array $rows): array
    {
        return array_map(static fn (TaskQuestionDecisionSnapshot $row): string => $row->question->id, $rows);
    }
}
