<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Views;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Comment\DefaultTaskMentionCandidatesResolver;
use Nowo\TaskBoardBundle\Comment\MentionCandidate;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskDependencyRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskChoiceSearch;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskPageTree;
use Nowo\TaskBoardBundle\Repository\DoctrineTaskTimeTotals;
use Nowo\TaskBoardBundle\Repository\TaskChoiceSearchInterface;
use Nowo\TaskBoardBundle\Repository\TaskDependencyLinksInterface;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Repository\TaskTimeTotalsInterface;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Trash\TrashesRows;

use function array_column;
use function array_map;
use function range;
use function sort;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the read ports of the List, Gantt and task page — logged time by aggregate, the
 * Gantt links of many tasks in one query, the task page's family (recursive CTE) and the board order as ids, and the
 * remote pickers' search — on the test database (SQLite by default; the DB matrix runs it on MySQL, MariaDB and PG).
 */
final class ViewPortsTest extends FunctionalTestCase
{
    use TrashesRows;

    public function testTheServicesAreTheDoctrinePorts(): void
    {
        self::assertInstanceOf(DoctrineTaskTimeTotals::class, self::getContainer()->get(TaskTimeTotalsInterface::class));
        self::assertInstanceOf(DoctrineTaskPageTree::class, self::getContainer()->get(TaskPageTreeInterface::class));
        self::assertInstanceOf(DoctrineTaskChoiceSearch::class, self::getContainer()->get(TaskChoiceSearchInterface::class));
        self::assertInstanceOf(DoctrineOrmTaskDependencyRepository::class, self::getContainer()->get(TaskDependencyLinksInterface::class));
    }

    public function testLoggedMinutesAreSummedWithoutLoadingTheEntries(): void
    {
        $board = $this->board();
        $timed = $this->task($board, 'Timed');
        $empty = $this->task($board, 'Empty', position: 1);
        $timed->addTimeSeconds(150);
        $this->entry($timed, 30);
        $this->entry($timed, 15);
        $voided = $this->entry($timed, 500);
        $this->em->flush();
        $this->em->createQuery('UPDATE ' . TaskTimeEntry::class . ' e SET e.voidedAt = :at WHERE e.id = :id')
            ->setParameter('at', new DateTimeImmutable('2026-12-01'), 'datetime_immutable')->setParameter('id', $voided->getId())->execute();
        $this->em->clear();

        $totals = $this->service(TaskTimeTotalsInterface::class);
        $tasks  = [$this->em->find(Task::class, $timed->getId()), $this->em->find(Task::class, $empty->getId())];
        self::assertSame([$timed->getId() => 47, $empty->getId() => 0], $totals->loggedMinutes(array_filter($tasks)));

        // A task whose entries are already loaded (or a new one) is summed in memory.
        $loaded = $this->em->find(Task::class, $timed->getId());
        self::assertInstanceOf(Task::class, $loaded);
        $loaded->getTimeEntries()->count();
        $fresh = new Task($board, 'Fresh', $this->owner);
        self::assertSame([$timed->getId() => 47, $fresh->getId() => 0], $totals->loggedMinutes([$loaded, $fresh]));
        self::assertSame([], $totals->loggedMinutes([]));
    }

    public function testTheGanttLinksOfManyTasksInOneQuery(): void
    {
        $board   = $this->board();
        $a       = $this->task($board, 'A');
        $b       = $this->task($board, 'B', position: 1);
        $c       = $this->task($board, 'C', position: 2);
        $trashed = $this->task($board, 'Trashed', position: 3);
        foreach ([[$a, $b, TaskDependencyType::Blocks], [$c, $a, TaskDependencyType::BlockedBy], [$a, $c, TaskDependencyType::Related], [$b, $trashed, TaskDependencyType::Blocks]] as [$source, $target, $type]) {
            $this->em->persist(new TaskDependency($source, $target, $type));
        }
        $this->em->flush();
        $this->trashTask($trashed);

        $links = $this->service(TaskDependencyLinksInterface::class);
        $found = array_map(static fn (array $link): string => $link['source'] . '>' . $link['target'] . ':' . $link['type']->value, $links->outgoingOf([$a->getId(), $b->getId(), $c->getId(), $a->getId()]));
        self::assertSame($found, array_map(static fn (array $link): string => $link['source'] . '>' . $link['target'] . ':' . $link['type']->value, $links->outgoingOf([$c->getId(), $b->getId(), $a->getId()])), 'the same order each time');
        sort($found);
        $expected = [$a->getId() . '>' . $b->getId() . ':blocks', $a->getId() . '>' . $c->getId() . ':related', $c->getId() . '>' . $a->getId() . ':blocked_by'];
        sort($expected);
        self::assertSame($expected, $found);
        self::assertSame([], $links->outgoingOf([]));
        // More ids than one chunk.
        self::assertCount(2, $links->outgoingOf([...array_map(static fn (int $i): string => 'missing-' . $i, range(1, DoctrineOrmTaskDependencyRepository::ID_CHUNK)), $a->getId()]));
    }

    public function testTheFamilyOfATaskAndTheBoardOrder(): void
    {
        $board     = $this->board();
        $epic      = $this->task($board, 'Epic');
        $story     = $this->task($board, 'Story', parent: $epic, position: 1);
        $sibling   = $this->task($board, 'Sibling', parent: $epic, position: 2);
        $archived  = $this->task($board, 'Archived sibling', parent: $epic, position: 3);
        $gone      = $this->task($board, 'Trashed sibling', parent: $epic, position: 4);
        $sub       = $this->task($board, 'Sub', parent: $story, position: 5);
        $subsub    = $this->task($board, 'Sub sub', parent: $sub, position: 6);
        $unrelated = $this->task($board, 'Unrelated', column: 1, position: 7);
        $this->em->persist($archived->archive());
        $this->em->flush();
        $this->trashTask($gone);
        $this->em->clear();

        $tree = $this->service(TaskPageTreeInterface::class);
        $task = $this->em->find(Task::class, $story->getId());
        self::assertInstanceOf(Task::class, $task);
        $titles = array_map(static fn (Task $member): string => $member->getTitle(), $tree->familyOf($task));
        self::assertSame(['Epic', 'Story', 'Sibling', 'Sub', 'Sub sub'], $titles);

        // A top-level task: itself and its descendants; an archived task keeps itself.
        $root = $this->em->find(Task::class, $epic->getId());
        self::assertInstanceOf(Task::class, $root);
        self::assertSame(['Epic', 'Story', 'Sibling', 'Sub', 'Sub sub'], array_map(static fn (Task $member): string => $member->getTitle(), $tree->familyOf($root)));
        $alone = $this->em->find(Task::class, $archived->getId());
        self::assertInstanceOf(Task::class, $alone);
        self::assertContains('Archived sibling', array_map(static fn (Task $member): string => $member->getTitle(), $tree->familyOf($alone)));

        $rows = $tree->orderRows($board, 100);
        self::assertSame([$epic->getId(), $story->getId(), $sibling->getId(), $sub->getId(), $subsub->getId(), $unrelated->getId()], array_column($rows, 'id'));
        self::assertNull($rows[0]['parent']);
        self::assertSame($epic->getId(), $rows[1]['parent']);
        self::assertSame($board->getColumns()->get(1)?->getId(), $rows[5]['column']);
        self::assertCount(1, $tree->orderRows($board, 0));
    }

    public function testTheChoicesSearch(): void
    {
        $board = $this->board();
        $a     = $this->task($board, 'Alpha 50% off');
        $b     = $this->task($board, 'alpha_beta', position: 1);
        $c     = $this->task($board, 'Gamma', position: 2);
        $this->task($board, 'Archived alpha', position: 3)->archive();
        $this->em->flush();
        $this->task($this->board('Other'), 'Alpha elsewhere');
        $c->assignNumber(42);
        $this->em->flush();

        $search = $this->service(TaskChoiceSearchInterface::class);
        $titles = static fn (array $tasks): array => array_map(static fn (Task $task): string => $task->getTitle(), $tasks);
        self::assertSame(['Alpha 50% off', 'alpha_beta'], $titles($search->search($board, 'ALPHA', null, 10)));
        self::assertSame(['Alpha 50% off'], $titles($search->search($board, '50%', null, 10)));
        self::assertSame(['alpha_beta'], $titles($search->search($board, 'a_b', null, 10)));
        self::assertSame(['Gamma'], $titles($search->search($board, '42', 42, 10)));
        self::assertSame(['alpha_beta', 'Gamma'], $titles($search->search($board, '', null, 10, [$a->getId()])));
        self::assertSame(['Alpha 50% off'], $titles($search->search($board, '', null, 1)));
        self::assertSame(['Alpha 50% off'], $titles($search->search($board, '', null, 0)));
        // The next matches, in the same order; none after the last one.
        self::assertSame(['alpha_beta', 'Gamma'], $titles($search->search($board, '', null, 5, [], 1)));
        self::assertSame([], $search->search($board, 'alpha', null, 5, [], 2));
        self::assertSame([], $search->findByTitle($board, 'alpha_beta', 2, 1));
        self::assertSame(['alpha_beta'], $titles($search->findByTitle($board, 'ALPHA_BETA', 2)));
        self::assertSame([], $search->findByTitle($board, 'alpha', 2));
        self::assertSame($b->getId(), $search->findByTitle($board, 'alpha_beta', 2)[0]->getId());
    }

    public function testTheMentionCandidatesReadTheMembersInOneQuery(): void
    {
        $board = $this->board();
        $task  = $this->task($board, 'Task');
        $gone  = $this->task($board, 'Gone', position: 1);
        $alice = $this->user('alice@example.com');
        $bob   = $this->user('bob@example.com');
        foreach ([[$task, $alice], [$gone, $bob]] as [$on, $who]) {
            $member = new TaskMember($on, $who, TaskMemberRole::Assignee);
            $on->addMember($member);
            $this->em->persist($member);
        }
        $this->em->flush();
        $this->trashTask($gone);
        $this->em->clear();

        $resolver = $this->service(DefaultTaskMentionCandidatesResolver::class);
        $loaded   = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $loaded);
        $ids = array_map(static fn (MentionCandidate $candidate): string => $candidate->id, $resolver->candidates($loaded));
        sort($ids);
        $expected = [(string) $this->owner->getId(), (string) $alice->getId()];
        sort($expected);
        self::assertSame($expected, $ids);
        self::assertFalse($loaded->getBoard()->getTasks()->isInitialized(), 'the board\'s tasks are not loaded');
    }

    private function entry(Task $task, int $minutes): TaskTimeEntry
    {
        $entry = new TaskTimeEntry($task, $this->owner, $minutes, new DateTimeImmutable('2026-12-01'));
        $task->addTimeEntry($entry);
        $this->em->persist($entry);
        $this->em->flush();

        return $entry;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
