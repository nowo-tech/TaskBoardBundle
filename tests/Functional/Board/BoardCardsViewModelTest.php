<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Board;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Dto\BoardCardScope;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Repository\BoardCardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\SubtaskCountsInterface;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Tests\Functional\Trash\TrashesRows;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

use function array_filter;
use function array_keys;
use function array_map;
use function array_sum;
use function count;
use function dirname;
use function fwrite;
use function is_array;
use function is_string;
use function json_encode;
use function preg_match;
use function preg_replace_callback;
use function sort;
use function sprintf;
use function str_contains;
use function strlen;

use const STDERR;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, Beacon perf): the board page with read-model cards (`board.cards.model: view`) —
 * the same card HTML as the entity path, every top-level card past the old 500-task window, no `Task` / `TaskMember` /
 * user object in the unit of work, no description nor credential column in the SQL, a bounded number of queries, and
 * subtask counters equal to {@see TaskTree::progress()}.
 */
final class BoardCardsViewModelTest extends FunctionalTestCase
{
    use TrashesRows;

    /** The query budget of the board page on the fixture (cards, members, people, subtasks, comments, recurrence…). */
    private const QUERY_BUDGET = 9;

    public function testTheViewAndTheEntityPathRenderTheSameCards(): void
    {
        $html = [];
        foreach (['view', 'entity'] as $model) {
            $this->boot(['board' => ['top_level_only' => true, 'cards' => ['model' => $model]], 'task_numbers' => ['enabled' => true]]);
            $board = $this->fixture();
            $this->login($this->owner);
            $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '?view=board');
            self::assertResponseIsSuccessful();
            $html[$model] = $this->cards((string) $this->client->getResponse()->getContent());
        }

        self::assertStringContainsString('Bob Builder', $html['view']);
        self::assertStringContainsString('nowo-task-card__subtasks', $html['view']);
        self::assertSame($html['entity'], $html['view']);
    }

    public function testEveryTopLevelCardShowsPastTheOldTaskWindow(): void
    {
        $this->boot(['board' => ['top_level_only' => true, 'max_tasks' => 3]]);
        $board  = $this->board();
        $parent = $this->task($board, 'Parent', position: 0);
        foreach (['a', 'b', 'c', 'd'] as $i => $title) {
            $this->task($board, 'Sub ' . $title, parent: $parent, position: $i + 1);
        }
        $this->task($board, 'Late root', 1, position: 9);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '?view=board');

        self::assertSame(['Late root', 'Parent'], $this->titles($crawler->filter('li.nowo-task-card .nowo-task-card__title')->each(static fn ($node): string => $node->text())));
        self::assertSelectorNotExists('[data-testid="task-board-window-notice"]');
        self::assertSelectorTextContains('li.nowo-task-card[data-nowo-task-title="Parent"] .nowo-task-card__subtasks', '0/4');
    }

    public function testNoTaskMemberOrUserObjectIsHydratedAndTheSqlStaysNarrow(): void
    {
        $this->boot(['board' => ['top_level_only' => true], '__null_avatars' => true]);
        $board = $this->fixture();
        $this->login($this->owner);

        $classes    = [];
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::RESPONSE, function (ResponseEvent $event) use (&$classes): void {
            foreach ($this->em->getUnitOfWork()->getIdentityMap() as $class => $objects) {
                $classes[$class] = array_keys($objects);
            }
        }, 10000);
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();

        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '?view=board');
        self::assertResponseIsSuccessful();

        self::assertArrayNotHasKey(Task::class, $classes);
        self::assertArrayNotHasKey(TaskMember::class, $classes);
        // Only the signed-in viewer (the security token and the board's creator check): no member's user row.
        self::assertSame([(string) $this->owner->getId()], array_map(strval(...), $classes[AppUser::class] ?? [(string) $this->owner->getId()]), json_encode($classes));

        $taskBoardQueries = 0;
        foreach ($this->sql($holder) as $sql) {
            if (str_contains($sql, 'task_board_tasks')) {
                self::assertStringNotContainsString('description', $sql, $sql);
            }
            // The people of the cards: one query over the allow-listed label columns (the security token's refresh reads
            // its own user by id, outside the bundle).
            if (str_contains($sql, 'app_user') && str_contains($sql, ' IN (')) {
                self::assertStringNotContainsString('email', $sql, $sql);
                self::assertStringNotContainsString('roles', $sql, $sql);
            }
            if (preg_match('/task_board_|app_user/', $sql) === 1 && preg_match('/^\s*SELECT/i', $sql) === 1 && !str_contains($sql, 'app_user t0 WHERE t0.id = ?')) {
                ++$taskBoardQueries;
            }
        }
        self::assertLessThanOrEqual(self::QUERY_BUDGET, $taskBoardQueries, sprintf('%d board page queries', $taskBoardQueries));
        fwrite(STDERR, sprintf("\n[board.cards.model view] board page: %d queries, %d B\n", $taskBoardQueries, strlen((string) $this->client->getResponse()->getContent())));
    }

    /**
     * Audit ZRO (info): the board page's queries do not grow with its cards — 2 and 40 cards, each with three members and
     * a subtask, read with the same number of SELECTs.
     */
    public function testTheQueryCountDoesNotGrowWithTheCards(): void
    {
        $this->boot(['board' => ['top_level_only' => true]]);
        $small = $this->boardWith(2);
        $big   = $this->boardWith(40);
        $this->login($this->owner);
        $this->client->request('GET', '/tools/task-board/board/' . $small->getId() . '?view=board');

        self::assertSame($this->selectsOf($small), $this->selectsOf($big));
    }

    public function testTheCountersMatchTheTreeOfEntities(): void
    {
        $this->boot([]);
        $board = $this->fixture();
        $other = $this->board('Other');
        $this->task($other, 'Elsewhere child', parent: $this->em->find(Task::class, $this->taskId('Root A')));
        $tasks = self::getContainer()->get(TaskRepositoryInterface::class);
        self::assertInstanceOf(TaskRepositoryInterface::class, $tasks);
        $counts = self::getContainer()->get(SubtaskCountsInterface::class);
        self::assertInstanceOf(SubtaskCountsInterface::class, $counts);

        $all  = $tasks->findByBoard($board, true);
        $tree = TaskTree::fromTasks($all);
        $map  = $counts->countsFor($board, array_map(static fn (Task $task): string => $task->getId(), $all));
        foreach ($all as $task) {
            self::assertEquals($tree->progress($task), $map->progress($task), $task->getTitle());
        }
        self::assertSame(3, $map->of($this->taskId('Root A'))->total);
        self::assertSame(2, $map->of($this->taskId('Root A'))->done);
        self::assertSame(0, $counts->countsFor($board, [])->of('x')->total);
    }

    public function testTheTopLevelRuleFollowsTheTaskTree(): void
    {
        $this->boot([]);
        $board = $this->fixture();
        $cards = self::getContainer()->get(BoardCardRepositoryInterface::class);
        self::assertInstanceOf(BoardCardRepositoryInterface::class, $cards);

        $titles = static fn (array $views): array => array_map(static fn ($card): string => $card->title, $views);
        // The parent on another board, the archived parent and the trashed parent do not hide their child.
        self::assertSame(['Root A', 'Cross child', 'Orphan of archived', 'Orphan of trashed', 'Root D'], $titles($cards->findBoardCards($board, BoardCardScope::topLevel(), 50)));
        self::assertCount(8, $cards->findBoardCards($board, BoardCardScope::all(), 50));
        self::assertSame(['Root A'], $titles($cards->findBoardCards($board, BoardCardScope::topLevel(), 1)));
        self::assertSame(['Root A', 'Cross child', 'Orphan of archived', 'Orphan of trashed'], $titles($cards->findBoardCards($board, new BoardCardScope(true, false), 50)));
        $counts = $cards->countCardsByColumn($board, BoardCardScope::topLevel());
        self::assertSame(5, array_sum($counts));
        $first = $cards->findFirstCardsPerColumn($board, BoardCardScope::topLevel(), 1);
        self::assertSame(count($counts), count($first));
    }

    public function testAutoKeepsTheEntityPathWhenTheHostOverridesACardTemplate(): void
    {
        $this->boot(['__twig_paths' => [dirname(__DIR__, 2) . '/Fixtures/CardMenuOverride' => 'NowoTaskBoardBundle']]);
        self::assertSame('entity', self::getContainer()->getParameter('nowo_task_board.board.cards.model_resolved'));
        $this->boot(['templates' => ['board' => '@NowoTaskBoardBundle/manage/board.html.twig']]);
        self::assertSame('view', self::getContainer()->getParameter('nowo_task_board.board.cards.model_resolved'));
        $this->boot(['templates' => ['board' => '@NowoTaskBoardBundle/manage/tasks.html.twig']]);
        self::assertSame('entity', self::getContainer()->getParameter('nowo_task_board.board.cards.model_resolved'));
        $this->boot(['board' => ['cards' => ['model' => 'view', 'menu' => 'inline']], '__twig_paths' => [dirname(__DIR__, 2) . '/Fixtures/CardMenuOverride' => 'NowoTaskBoardBundle']]);
        self::assertSame('view', self::getContainer()->getParameter('nowo_task_board.board.cards.model_resolved'));
        self::assertSame('inline', self::getContainer()->getParameter('nowo_task_board.board.cards.menu_resolved'));
    }

    /**
     * Board "Roadmap": Root A (1 member, 3 subtasks at depth 1 and 2, 2 done, a high priority, tags, due date, estimate,
     * colour), Cross child (1 member; its parent is on another board), Orphan of archived / of trashed, Root D (completed), an
     * archived task (no card) and a subtask without a column.
     */
    private function fixture(): TaskBoard
    {
        $this->owner->setDisplayName('Olivia Owner');
        $bob = $this->user('bob@example.com');
        $bob->setDisplayName('Bob Builder');
        $this->em->flush();

        $board = $this->board();
        $other = $this->board('Elsewhere');
        $rootA = $this->task($board, 'Root A', position: 0);
        $rootA->setPriority(TaskPriority::High)->setTags(['ops', 'q4'])->setDueAt(new DateTimeImmutable('2030-01-15'))->setEstimatedMinutes(90)->setColor('#3366ff');
        $rootA->addMember(new TaskMember($rootA, $this->owner, TaskMemberRole::Assignee));
        $sub1 = $this->task($board, 'Sub 1', parent: $rootA, position: 1);
        $sub1->markCompleted();
        $deep = $this->task($board, 'Deep', parent: $sub1, position: 2);
        $deep->markCompleted();
        $this->task($board, 'Sub 2', parent: $rootA, position: 3);
        $foreign = $this->task($other, 'Foreign parent');
        // One member per card: the order of a card's members is the database's on both paths (not specified).
        $crossChild = $this->task($board, 'Cross child', 1, parent: $foreign, position: 4);
        $crossChild->addMember(new TaskMember($crossChild, $bob, TaskMemberRole::Watcher));
        $archivedParent = $this->task($board, 'Archived parent', 1, position: 5);
        $archivedParent->archive();
        $this->task($board, 'Orphan of archived', 1, parent: $archivedParent, position: 6);
        $trashedParent = $this->task($board, 'Trashed parent', 2, position: 7);
        $this->task($board, 'Orphan of trashed', 2, parent: $trashedParent, position: 8);
        $rootD = $this->task($board, 'Root D', 2, position: 9);
        $rootD->markCompleted();
        $this->em->flush();
        $this->trashTask($trashedParent);
        $this->em->clear();

        return $this->em->find(TaskBoard::class, $board->getId()) ?? $board;
    }

    private function taskId(string $title): string
    {
        $task = $this->em->getRepository(Task::class)->findOneBy(['title' => $title]);
        self::assertInstanceOf(Task::class, $task);

        return $task->getId();
    }

    /** The cards of a board page, task ids and tokens replaced by their order of appearance. */
    private function cards(string $html): string
    {
        self::assertSame(1, preg_match('#<section\s[^>]*class="nowo-task-board__column.*</section>#s', $html, $match));
        $ids = [];

        return (string) preg_replace_callback('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32}/', static function (array $m) use (&$ids): string {
            $ids[$m[0]] ??= 'ID' . count($ids);

            return $ids[$m[0]];
        }, $match[0]);
    }

    /**
     * @param list<string> $titles
     *
     * @return list<string>
     */
    private function titles(array $titles): array
    {
        sort($titles);

        return $titles;
    }

    private function boardWith(int $cards): TaskBoard
    {
        $board = $this->board('B' . $cards);
        $users = [];
        for ($u = 0; $u < 3; ++$u) {
            $users[] = $this->user('u' . $cards . '-' . $u . '@example.com')->setDisplayName('User ' . $u);
        }
        $this->em->flush();
        for ($i = 0; $i < $cards; ++$i) {
            $task = $this->task($board, 'Card ' . $i, $i % 3, position: $i);
            foreach ($users as $k => $user) {
                $task->addMember(new TaskMember($task, $user, $k === 0 ? TaskMemberRole::Assignee : TaskMemberRole::Watcher));
            }
            $this->task($board, 'Sub ' . $i, $i % 3, parent: $task, position: 100 + $i);
        }
        $this->em->flush();
        $this->em->clear();

        return $this->em->find(TaskBoard::class, $board->getId()) ?? $board;
    }

    private function selectsOf(TaskBoard $board): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();
        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '?view=board');
        self::assertResponseIsSuccessful();

        return count(array_filter($this->sql($holder), static fn (string $sql): bool => preg_match('/^\s*(SELECT|WITH)/i', $sql) === 1));
    }

    /** @return list<string> */
    private function sql(DebugDataHolder $holder): array
    {
        $out = [];
        foreach ($holder->getData() as $queries) {
            foreach (is_array($queries) ? $queries : [] as $entry) {
                if (is_array($entry) && is_string($entry['sql'] ?? null)) {
                    $out[] = $entry['sql'];
                }
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = $config;
        $this->setUp();
    }
}
