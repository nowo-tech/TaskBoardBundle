<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Comment\DefaultTaskMentionCandidatesResolver;
use Nowo\TaskBoardBundle\Comment\MentionCandidate;
use Nowo\TaskBoardBundle\Copy\TaskCopier;
use Nowo\TaskBoardBundle\Dto\TaskGanttItem;
use Nowo\TaskBoardBundle\Dto\TaskGanttLink;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Service\TaskGanttBuilder;
use Nowo\TaskBoardBundle\Support\SubtaskProgress;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

use function array_map;

/**
 * Since 3.15.0 (spec 274): what the pages build from loaded collections (`task.subtasks`, `task.outgoingDependencies`,
 * `board.tasks`) leaves out the tasks in the trash: the subtask tree and its counters, the Gantt bars and links, the people
 * offered for a mention and the subtasks a copy takes.
 */
final class TrashViewModelsTest extends FunctionalTestCase
{
    use TrashesRows;

    private TaskBoard $roadmap;

    private Task $parent;

    private Task $done;

    private Task $binned;

    private Task $after;

    private Task $binnedAfter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roadmap     = $this->board();
        $this->parent      = $this->task($this->roadmap, 'Parent');
        $this->done        = $this->task($this->roadmap, 'Done subtask', parent: $this->parent);
        $this->binned      = $this->task($this->roadmap, 'Binned subtask', parent: $this->parent, position: 1);
        $this->after       = $this->task($this->roadmap, 'After');
        $this->binnedAfter = $this->task($this->roadmap, 'Binned after');
        $this->done->markCompleted();
        $eve = $this->user('eve@example.com');
        $this->binned->addMember(new TaskMember(task: $this->binned, user: $eve, memberRole: TaskMemberRole::Assignee));
        foreach ([$this->parent, $this->after, $this->binnedAfter] as $task) {
            $task->setStartAt(new DateTimeImmutable('2026-12-01'))->setDueAt(new DateTimeImmutable('2026-12-05'));
        }
        $this->em->persist(new TaskDependency($this->parent, $this->after, TaskDependencyType::Blocks));
        $this->em->persist(new TaskDependency($this->parent, $this->binnedAfter, TaskDependencyType::Blocks));
        $this->em->flush();
        $this->trashTask($this->binned);
        $this->trashTask($this->binnedAfter);
        // The pages read the rows afresh: their collections hold the rows in the trash too.
        $this->em->clear();
        $this->parent  = $this->em->find(Task::class, $this->parent->getId()) ?? self::fail('the parent is there');
        $this->roadmap = $this->parent->getBoard();
        $owner         = $this->em->find(AppUser::class, $this->owner->getId());
        self::assertInstanceOf(AppUser::class, $owner);
        $this->owner = $owner;
    }

    public function testTheSubtaskTreeAndItsCountersSkipTrashedSubtasks(): void
    {
        self::assertCount(2, $this->parent->getSubtasks(), 'the collection still holds the row in the trash');
        self::assertSame(['Done subtask'], $this->titles(TaskTree::fromTasks($this->parent->getSubtasks()->toArray())->roots()));
        $progress = SubtaskProgress::of($this->parent);
        self::assertSame([1, 1], [$progress->done, $progress->total]);

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $extension = $twig->getExtension(TaskBoardTwigExtension::class);
        // Without a tree the subtasks are those the signed-in person may read.
        $tokens = self::getContainer()->get('security.untracked_token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main'));
        $nodes = $extension->subtaskNodes($this->parent->getSubtasks()->toArray());
        self::assertSame(['Done subtask'], array_map(static fn (array $node): mixed => $node['label'], $nodes));
    }

    public function testTheGanttDrawsNoTrashedTaskNorALinkToOne(): void
    {
        $after    = $this->em->find(Task::class, $this->after->getId()) ?? self::fail('the task is there');
        $binned   = $this->em->find(Task::class, $this->binnedAfter->getId()) ?? self::fail('the task is there');
        $timeline = (new TaskGanttBuilder())->build([$this->parent, $after, $binned]);

        self::assertSame(['Parent', 'After'], array_map(static fn (TaskGanttItem $item): string => $item->title, $timeline->items));
        self::assertSame([[$this->parent->getId(), $after->getId()]], array_map(static fn (TaskGanttLink $link): array => [$link->fromId, $link->toId], $timeline->links));
    }

    public function testMentionCandidatesSkipThePeopleOfTrashedTasks(): void
    {
        $candidates = (new DefaultTaskMentionCandidatesResolver())->candidates($this->parent);

        // Since 3.34.0 the label is UserLabel::display() (the owner has no name), never the e-mail.
        self::assertSame(['#' . $this->owner->getId()], array_map(static fn (MentionCandidate $candidate): string => $candidate->label, $candidates));
    }

    public function testACopyLeavesTrashedSubtasksBehind(): void
    {
        $copier = self::getContainer()->get(TaskCopier::class);
        self::assertInstanceOf(TaskCopier::class, $copier);

        self::assertSame(2, $copier->preview($this->parent, actor: $this->owner)->tasks, 'the parent and its live subtask');
    }

    /**
     * @param list<Task> $tasks
     *
     * @return list<string>
     */
    private function titles(array $tasks): array
    {
        return array_map(static fn (Task $task): string => $task->getTitle(), $tasks);
    }
}
