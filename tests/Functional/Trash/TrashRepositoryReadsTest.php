<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Api\Repository\TaskApiQueryRepository;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTaskFilter;
use Nowo\TaskBoardBundle\ClientApi\TaskClientQueries;
use Nowo\TaskBoardBundle\Dto\BoardCriteria;
use Nowo\TaskBoardBundle\Dto\TaskCalendarFilter;
use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskBoardFolder;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Folder\TaskBoardFolderManager;
use Nowo\TaskBoardBundle\MultiBoard\DoctrineMultiBoardTaskQuery;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskBoardRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskDependencyRepository;
use Nowo\TaskBoardBundle\Repository\DoctrineOrmTaskRepository;
use Nowo\TaskBoardBundle\Search\DoctrineTaskTextSearch;
use Nowo\TaskBoardBundle\Service\TaskBoardAccessInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardIdAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskBoardQuery;
use Nowo\TaskBoardBundle\Service\TaskChangeRecorder;
use Nowo\TaskBoardBundle\Service\TaskDependencyManager;
use Nowo\TaskBoardBundle\Service\TaskFlowStats;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\ValueObject\TaskTextQuery;
use Nowo\TaskBoardBundle\View\BoardView;
use Nowo\TaskBoardBundle\View\TaskColumnEntry;
use Nowo\TaskBoardBundle\View\TaskCompletionSample;
use Nowo\TaskBoardBundle\View\TaskView;

use function array_keys;
use function array_map;
use function array_values;
use function sort;

/**
 * Since 3.15.0 (spec 274): every repository and query service of the bundle leaves out the boards and tasks in the trash
 * (`trashedAt` set), and still answers the live ones exactly as before.
 */
final class TrashRepositoryReadsTest extends FunctionalTestCase
{
    use TrashesRows;

    private TaskBoard $live;

    private TaskBoard $gone;

    private Task $kept;

    private Task $binned;

    protected function setUp(): void
    {
        parent::setUp();
        $this->live   = $this->board('Live', tenantKey: 'acme');
        $this->gone   = $this->board('Gone', tenantKey: 'acme');
        $this->kept   = $this->task($this->live, 'Kept report');
        $this->binned = $this->task($this->live, 'Binned report', position: 1);
        $this->task($this->gone, 'Report on a binned board');
        foreach ([$this->kept, $this->binned] as $task) {
            $task->setDueAt(new DateTimeImmutable('2026-12-10'))->setTags(['ops']);
            $task->addMember(new TaskMember(task: $task, user: $this->owner, memberRole: TaskMemberRole::Assignee));
        }
        $this->em->flush();
    }

    public function testBoardRepositorySkipsTrashedBoards(): void
    {
        $this->trashBoard($this->gone);
        $boards = new DoctrineOrmTaskBoardRepository($this->em);

        self::assertNull($boards->findById($this->gone->getId()));
        self::assertSame($this->live, $boards->findById($this->live->getId()));
        self::assertSame(['Live'], $this->names($boards->findAllActive()));
        self::assertSame(['Live'], $this->names($boards->findActiveByTenant('acme')));
        self::assertNull($boards->findBySlug($this->gone->getSlug()));
        self::assertNull($boards->findBySlugInTenant($this->gone->getSlug(), 'acme'));
        self::assertSame($this->live, $boards->findBySlugInTenant($this->live->getSlug(), 'acme'));
        self::assertTrue($boards->isSlugTaken($this->gone->getSlug(), 'acme'), 'the slug stays taken until the purge');

        // The oldest board of the tenant is in the trash: the next one opens.
        $this->trashBoard($this->live);
        self::assertNull($boards->findOneByTenant('acme'));
        $other = $this->board('Other', tenantKey: 'acme');
        self::assertSame($other->getId(), $boards->findOneByTenant('acme')?->getId());
    }

    public function testTaskRepositorySkipsTrashedTasks(): void
    {
        $this->trashTask($this->binned);
        $tasks = new DoctrineOrmTaskRepository($this->em);

        self::assertNull($tasks->findById($this->binned->getId()));
        self::assertSame($this->kept, $tasks->findById($this->kept->getId()));
        self::assertNull($tasks->findForDetail($this->binned->getId()));
        self::assertSame($this->kept, $tasks->findForDetail($this->kept->getId()));
        self::assertSame(['Kept report'], $this->titles($tasks->findByBoard($this->live)));
        self::assertSame(['Kept report'], $this->titles($tasks->findByBoardWithin($this->live, true, 10)));
        self::assertSame(1, $tasks->countByBoard($this->live, true));
        self::assertSame(['Kept report'], $this->titles($tasks->findTrackableForUser((string) $this->owner->getId(), 'report', 10, 0)));
        // Audit ZHF-L-3: the import does not match a task in the trash (a re-import creates the row again).
        self::assertCount(1, $tasks->findByBoardIncludingArchived($this->live));

        $this->em->persist(TaskLink::forHostObject($this->kept, 'issue', '42'));
        $this->em->persist(TaskLink::forHostObject($this->binned, 'issue', '42'));
        $this->em->flush();
        self::assertSame(['Kept report'], $this->titles($tasks->findByHostObject('issue', '42')));

        $archived = $this->task($this->live, 'Archived report');
        $archived->archive();
        $binnedArchive = $this->task($this->live, 'Archived and binned');
        $binnedArchive->archive();
        $this->em->flush();
        $this->trashTask($binnedArchive);
        self::assertSame(['Archived report'], $this->titles($tasks->findArchivedByBoard($this->live, 10)));
    }

    public function testCalendarSkipsTrashedTasks(): void
    {
        $undated = $this->task($this->live, 'Undated binned');
        $this->trashTask($this->binned);
        $this->trashTask($undated);
        $tasks  = new DoctrineOrmTaskRepository($this->em);
        $filter = new TaskCalendarFilter();
        $from   = new DateTimeImmutable('2026-12-01');
        $to     = new DateTimeImmutable('2027-01-01');

        self::assertSame(['Kept report'], $this->titles($tasks->findForCalendar($this->live, $from, $to, $filter, 10)));
        self::assertSame(['Kept report'], $this->titles($tasks->findForCalendar($this->live, $from, $to, new TaskCalendarFilter(tag: 'ops'), 10)));
        self::assertSame(1, $tasks->countForCalendar($this->live, $from, $to, $filter));
        self::assertSame(0, $tasks->countUndated($this->live, $filter));
        self::assertSame([(string) $this->owner->getId()], array_map(strval(...), array_keys($tasks->findCalendarAssignees($this->live))));

        $this->trashTask($this->kept);
        self::assertSame([], $tasks->findCalendarAssignees($this->live), 'the assignee of a task in the trash only is not offered');
    }

    public function testDependentsAndTheirFallbackSkipTrashedTasks(): void
    {
        $waiting = $this->task($this->live, 'Waiting');
        $this->em->persist(new TaskDependency($this->kept, $waiting, TaskDependencyType::Blocks));
        $this->em->persist(new TaskDependency($this->kept, $this->binned, TaskDependencyType::Blocks));
        $this->em->flush();
        $this->trashTask($this->binned);
        $this->em->refresh($this->kept);

        self::assertSame(['Waiting'], $this->titles((new DoctrineOrmTaskDependencyRepository($this->em))->dependentsOf($this->kept)));
        $fallback = new TaskDependencyManager(new DoctrineOrmTaskRepository($this->em), new TaskChangeRecorder());
        self::assertSame(['Waiting'], $this->titles($fallback->dependentsOf($this->kept)));
    }

    public function testHostQueryServiceSkipsTrashedRows(): void
    {
        $this->task($this->live, 'Report on a binned board');
        $this->trashTask($this->binned);
        $this->trashBoard($this->gone);
        $query = new TaskBoardQuery($this->em);

        self::assertSame(['Live'], array_map(static fn (BoardView $view): string => $view->name, $query->findBoards(BoardCriteria::forTenants(['acme']))->items));
        self::assertSame(1, $query->findBoards(BoardCriteria::forTenants(['acme']))->total);
        self::assertNull($query->findBoardById($this->gone->getId()));
        self::assertNotNull($query->findBoardById($this->live->getId()));
        self::assertSame(['acme' => 1], $query->countActiveBoards(['acme']));
        $page = $query->findTasks(TaskCriteria::forTenants(['acme']));
        self::assertSame(['Kept report', 'Report on a binned board'], $this->viewTitles($page->items));
        self::assertSame(2, $page->total);
        self::assertSame(2, $query->countTasks(TaskCriteria::forBoards([$this->live->getId(), $this->gone->getId()])));
        self::assertNull($query->findTaskById($this->binned->getId()));
        self::assertNotNull($query->findTaskById($this->kept->getId()));
        self::assertSame(['Kept report'], $this->viewTitles($query->findTasksByIds([$this->kept->getId(), $this->binned->getId()])));
        self::assertSame(['acme' => 2], $query->countOpenTasks(['acme']));
        self::assertSame(['ops' => 1], $query->tagCounts(['acme']));
    }

    public function testFlowStatsSkipTrashedTasks(): void
    {
        $this->kept->markCompleted(new DateTimeImmutable('2026-12-02 09:00'));
        $this->binned->markCompleted(new DateTimeImmutable('2026-12-02 10:00'));
        foreach ([$this->kept, $this->binned] as $task) {
            $this->em->persist(new TaskChangeHistory($task, $this->owner, TaskChangeType::Column, 'To do', 'Done'));
        }
        $this->em->flush();
        $this->trashTask($this->binned);
        $stats = new TaskFlowStats($this->em);
        $from  = new DateTimeImmutable('-200 days');
        $to    = new DateTimeImmutable('+100 days');

        $created = 0;
        foreach ($stats->dailyFlow(['acme'], $from, $to) as $day) {
            $created += $day->created;
        }
        self::assertSame(2, $created, 'the kept task and the one of the live board');
        self::assertSame([$this->kept->getId()], array_map(static fn (TaskCompletionSample $sample): string => $sample->taskId, $stats->completedSamples(['acme'], $from, $to)));
        self::assertSame([$this->kept->getId()], array_map(static fn (TaskColumnEntry $entry): string => $entry->taskId, $stats->firstEntries(['acme'], 'Done', $from, $to)));
    }

    public function testIdAccessCheckerFindsNoTrashedRow(): void
    {
        $this->trashTask($this->binned);
        $this->trashBoard($this->gone);
        $access = self::getContainer()->get(TaskBoardAccessInterface::class);
        self::assertInstanceOf(TaskBoardIdAccessChecker::class, $access);

        self::assertNull($access->board($this->gone->getId()));
        self::assertNotNull($access->board($this->live->getId()));
        self::assertNull($access->task($this->binned->getId()));
        self::assertNotNull($access->task($this->kept->getId()));
    }

    public function testFolderListsSkipTrashedBoards(): void
    {
        $folder = new TaskBoardFolder('Ops', 'acme');
        $this->em->persist($folder);
        $this->live->changeFolder($folder);
        $this->gone->changeFolder($folder);
        $this->em->flush();
        $this->trashBoard($this->gone);
        $folders = self::getContainer()->get(TaskBoardFolderManager::class);
        self::assertInstanceOf(TaskBoardFolderManager::class, $folders);

        self::assertSame(['Live'], $this->names($folders->boardsIn($folder)));
        self::assertSame(['Live'], $this->names($folders->boardsIn($folder, true)));
        self::assertSame([$this->live->getId()], $folders->boardIds($folder));
    }

    public function testMultiBoardListAndTextSearchAndSyncCountsSkipTrashedRows(): void
    {
        $this->trashTask($this->binned);
        $this->trashBoard($this->gone);
        $multi = new DoctrineMultiBoardTaskQuery($this->em, AppUser::class);
        $ids   = [$this->live->getId(), $this->gone->getId()];
        $now   = new DateTimeImmutable('2026-12-01');

        self::assertSame(['Live'], $this->names($multi->boards($ids)));
        self::assertSame(1, $multi->count($ids, new MultiBoardTaskFilter(), $now));
        self::assertSame(['Kept report'], array_map(static fn (array $row): mixed => $row['title'], $multi->rows($ids, new MultiBoardTaskFilter(), $now, 0, 10)));

        self::assertSame([$this->kept->getId()], (new DoctrineTaskTextSearch($this->em))->matchingTaskIds(new TaskTextQuery('report', $ids, 10)));

        $counts = (new SyncStore($this->em))->tasksPerColumn($this->live);
        self::assertSame([1], array_values($counts));
    }

    public function testRestApiQueriesSkipTrashedRows(): void
    {
        $sub       = $this->task($this->live, 'Live subtask', parent: $this->kept);
        $binnedSub = $this->task($this->live, 'Binned subtask', parent: $this->kept);
        $waiting   = $this->task($this->live, 'Waiting');
        $this->em->persist(new TaskDependency($this->kept, $waiting, TaskDependencyType::Blocks));
        $this->em->persist(new TaskDependency($this->binned, $this->kept, TaskDependencyType::Blocks));
        $this->em->flush();
        $this->trashTask($this->binned);
        $this->trashTask($binnedSub);
        $this->trashBoard($this->gone);
        $queries = new TaskApiQueryRepository($this->em);
        $ids     = [$this->live->getId(), $this->gone->getId()];

        self::assertSame(['Live'], $this->names($queries->activeBoardsOfTenants(['acme'])));
        self::assertSame([$this->live->getId() => 3], $queries->countByBoard($ids, null));
        self::assertSame(['ops'], $queries->tagsOf($ids));
        self::assertSame([$waiting->getId()], array_map(static fn (TaskDependency $dependency): string => $dependency->getTargetTask()->getId(), $queries->dependenciesOf([$this->kept->getId()])));
        self::assertSame([$sub->getId()], array_map(static fn (Task $task): string => $task->getId(), $queries->subtasksOf([$this->kept->getId()])));
        self::assertSame(['Kept report'], $this->titles($queries->load([$this->kept->getId(), $this->binned->getId()])));
        $page = $queries->taskPage($ids, new TaskApiTaskFilter(), [], null);
        self::assertSame(['Kept report', 'Waiting'], $this->sorted($this->titles($page['tasks'])));
    }

    public function testClientApiQueriesSkipTrashedRows(): void
    {
        $this->trashTask($this->binned);
        $column = $this->live->getColumns()->get(0);
        self::assertNotNull($column);
        $queries = new TaskClientQueries($this->em);

        self::assertSame([$this->kept->getId()], $queries->myTaskIds([$this->live->getId()], $this->owner));
        self::assertSame([$this->kept->getId()], array_map(static fn (array $row): string => $row['id'], $queries->boardPage($this->live->getId(), 'position', [], null, 10)));
        self::assertSame([$this->kept->getId()], $queries->openTaskIds($this->live->getId(), 10));
        $other = $this->task($this->live, 'Other');
        self::assertSame([$this->kept->getId()], $queries->columnTaskIds($this->live->getId(), $column->getId(), null, $other->getId()));
        self::assertSame($this->sorted([$this->kept->getId(), $other->getId()]), $this->sorted(array_map(static fn (array $row): string => $row['id'], $queries->changes([$this->live->getId()], null, 10))));
    }

    /**
     * @param list<TaskBoard> $boards
     *
     * @return list<string>
     */
    private function names(array $boards): array
    {
        return array_map(static fn (TaskBoard $board): string => $board->getName(), $boards);
    }

    /**
     * @param iterable<Task> $tasks
     *
     * @return list<string>
     */
    private function titles(iterable $tasks): array
    {
        $titles = [];
        foreach ($tasks as $task) {
            $titles[] = $task->getTitle();
        }

        return $titles;
    }

    /**
     * @param list<TaskView> $views
     *
     * @return list<string>
     */
    private function viewTitles(array $views): array
    {
        $titles = array_map(static fn (TaskView $view): string => $view->title, $views);
        sort($titles);

        return $titles;
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
