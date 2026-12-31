<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Views;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Entity\Team;
use Nowo\TaskBoardBundle\Entity\TeamMember;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TeamRole;
use Nowo\TaskBoardBundle\Tests\Fixtures\AccessBatch\ListedTasksBatch;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\DomCrawler\Crawler;

use function dirname;
use function fwrite;
use function is_array;
use function is_string;
use function json_encode;
use function preg_match;
use function sprintf;
use function strlen;
use function trim;

use const JSON_THROW_ON_ERROR;
use const STDERR;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon 2026-12-29): `board.views.query`. With `auto` the List, the Gantt and the task
 * page run the same number of queries for 510 and for 650 tasks (the logged time, the Gantt links and the task page's
 * family in fixed queries), the task page navigates as with `legacy`, the Gantt rows hold no day cells, and the host's
 * access hook of many tasks (`security.access_batch`) decides the menus of a page in one call.
 */
final class ViewsQueryModesTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    public function testTheQueriesDoNotGrowWithTheTasks(): void
    {
        $counts = [];
        foreach (['auto', 'legacy'] as $mode) {
            $this->boot(['board' => ['views' => ['query' => $mode]]]);
            foreach ([510, 650] as $size) {
                [$board, $task] = $this->bigBoard($size);
                $this->login($this->owner);
                $counts[$mode][$size] = [
                    'list'  => $this->selects(self::BASE . '/board/' . $board->getId() . '/list'),
                    'gantt' => $this->selects(self::BASE . '/board/' . $board->getId() . '/gantt'),
                    'task'  => $this->selects(self::BASE . '/task/' . $task->getId()),
                ];
            }
        }
        fwrite(STDERR, sprintf(
            "\n[board.views.query] SELECTs 510 → 650 tasks: auto list %d→%d, gantt %d→%d, task %d→%d; legacy list %d→%d, gantt %d→%d, task %d→%d\n",
            $counts['auto'][510]['list'],
            $counts['auto'][650]['list'],
            $counts['auto'][510]['gantt'],
            $counts['auto'][650]['gantt'],
            $counts['auto'][510]['task'],
            $counts['auto'][650]['task'],
            $counts['legacy'][510]['list'],
            $counts['legacy'][650]['list'],
            $counts['legacy'][510]['gantt'],
            $counts['legacy'][650]['gantt'],
            $counts['legacy'][510]['task'],
            $counts['legacy'][650]['task'],
        ));
        self::assertSame($counts['auto'][510], $counts['auto'][650]);
    }

    /** A person who opens the board through their team: no access query per row, on any of these pages. */
    public function testATeamMemberPaysNoQueryPerTask(): void
    {
        $this->boot(['board' => ['views' => ['list' => ['progressive' => true, 'first_batch' => 10]]]]);
        $member = $this->user('member@example.com');
        $team   = new Team('Crew');
        $this->em->persist($team);
        $this->em->persist(new TeamMember($team, $member, TeamRole::Member));
        $this->em->flush();
        $counts = [];
        foreach ([120, 240] as $size) {
            [$board, $task] = $this->bigBoard($size);
            $board->setTeam($this->em->find(Team::class, $team->getId()));
            $this->em->flush();
            $this->login($member);
            $choices = '/api/taskboard/v1/board/' . $board->getId() . '/task-choices?purpose=';
            foreach ([
                'list'            => self::BASE . '/board/' . $board->getId() . '/list',
                'gantt'           => self::BASE . '/board/' . $board->getId() . '/gantt',
                'task'            => self::BASE . '/task/' . $task->getId(),
                'panel'           => self::BASE . '/task/' . $task->getId() . '/panel',
                'add task'        => self::BASE . '/board/' . $board->getId() . '/task/new',
                'parents, all'    => $choices . 'parent',
                'parents, one'    => $choices . 'parent&q=Task%2017',
                'dependency, all' => $choices . 'dependency&task=' . $task->getId(),
                'dependency, one' => $choices . 'dependency&q=Task%2017&task=' . $task->getId(),
            ] as $page => $url) {
                $counts[$size][$page] = $this->selects($url);
            }
        }
        fwrite(STDERR, "\n[team member] SELECTs with 120 and 240 tasks: " . json_encode($counts, JSON_THROW_ON_ERROR) . "\n");
        self::assertSame($counts[120], $counts[240]);
        self::assertSame($counts[240]['parents, one'], $counts[240]['parents, all'], 'one task offered costs as twenty');
        self::assertSame($counts[240]['dependency, one'], $counts[240]['dependency, all']);
    }

    /** The rows that wait hold the tasks, the values and the menus of the list drawn at once, no more. */
    public function testTheProgressiveListHoldsTheRowsOfTheWholeOne(): void
    {
        $rows = [];
        foreach ([false, true] as $progressive) {
            $this->boot(['board' => ['views' => ['list' => ['progressive' => $progressive, 'first_batch' => 10]]]]);
            [$board] = $this->bigBoard(120);
            $this->login($this->owner);
            $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/list');
            self::assertCount($progressive ? 3 : 0, $crawler->filter('[data-testid="nowo-task-list-rest"]'));
            $rows[] = $crawler->filter('tr[data-task-id]')->each(static fn (Crawler $row): string => $row->text(null, true));
        }
        self::assertCount(120, $rows[0]);
        self::assertSame($rows[0], $rows[1]);
    }

    public function testTheTaskPageNavigatesAsTheLegacyQueries(): void
    {
        $seen = [];
        foreach ([['query' => 'auto'], ['query' => 'legacy']] as $views) {
            foreach ([false, true] as $topLevel) {
                $this->boot(['board' => ['views' => $views, 'top_level_only' => $topLevel]]);
                $board = $this->board();
                $epic  = $this->task($board, 'Epic');
                $this->task($board, 'Story', parent: $epic, position: 1);
                $second = $this->task($board, 'Second', position: 2);
                $this->task($board, 'Doing', column: 1, position: 3);
                $this->login($this->owner);
                foreach (['', '?from=list'] as $query) {
                    foreach ([$epic, $second] as $task) {
                        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . $query);
                        self::assertResponseIsSuccessful();
                        $seen[$views['query']][] = $this->navigation($crawler);
                    }
                }
            }
        }
        self::assertSame($seen['legacy'], $seen['auto']);
        self::assertContains('Epic|2/3 · To do|Doing', $seen['auto'], 'top-level only: the subtask is skipped');
    }

    public function testTheGanttRowsHoldNoDayCells(): void
    {
        $this->boot([]);
        [$board] = $this->bigBoard(200);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/gantt');
        self::assertResponseIsSuccessful();
        $rows  = $crawler->filter('.nowo-task-gantt__track-row')->count();
        $slots = $crawler->filter('.nowo-task-gantt__day')->count();
        self::assertGreaterThan(0, $rows);
        self::assertCount(0, $crawler->filter('.nowo-task-gantt__track-row .nowo-task-gantt__cell'));
        self::assertMatchesRegularExpression('/--gantt-grid-marks/', (string) $this->client->getResponse()->getContent());
        // The 3.34 row cell: one <div class="nowo-task-gantt__cell…"></div> per row and column.
        fwrite(STDERR, sprintf("\n[gantt grid] 200 tasks: %d rows, %d head columns, %d B (3.34 drew %d more cells, about %d B)\n", $rows, $slots, strlen((string) $this->client->getResponse()->getContent()), $rows * $slots, $rows * $slots * strlen('<div class="nowo-task-gantt__cell"></div>')));
    }

    public function testTheAccessHookDecidesThePageMenusInOneCall(): void
    {
        $this->boot(['security' => ['access_batch' => ListedTasksBatch::class], '__register' => [ListedTasksBatch::class], 'board' => ['cards' => ['menu' => 'inline']]]);
        $board                     = $this->board();
        $open                      = $this->task($board, 'Open');
        $locked                    = $this->task($board, 'Locked', position: 1);
        ListedTasksBatch::$allowed = [$open->getId()];
        ListedTasksBatch::$calls   = 0;
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/list');
        self::assertResponseIsSuccessful();
        self::assertSame(1, ListedTasksBatch::$calls);
        self::assertCount(1, $crawler->filter('tr[data-task-id="' . $open->getId() . '"] [data-nowo-task-menu="edit"]'));
        self::assertCount(0, $crawler->filter('tr[data-task-id="' . $locked->getId() . '"] [data-nowo-task-menu="edit"]'));
    }

    public function testLegacyAndAnOverriddenDialogKeepTheChoices(): void
    {
        $this->boot(['board' => ['views' => ['query' => 'legacy', 'pickers' => 'remote']]]);
        self::assertSame('choices', self::getContainer()->getParameter('nowo_task_board.board.views.pickers_resolved'));
        self::assertSame('legacy', self::getContainer()->getParameter('nowo_task_board.board.views.query'));

        $this->boot(['__twig_paths' => [dirname(__DIR__, 2) . '/Fixtures/PickerOverride' => 'NowoTaskBoardBundle']]);
        self::assertSame('choices', self::getContainer()->getParameter('nowo_task_board.board.views.pickers_resolved'));
        $this->boot(['__twig_paths' => [dirname(__DIR__, 2) . '/Fixtures/PickerOverride' => 'NowoTaskBoardBundle'], 'board' => ['views' => ['pickers' => 'remote']]]);
        self::assertSame('remote', self::getContainer()->getParameter('nowo_task_board.board.views.pickers_resolved'));
        $this->boot([]);
        self::assertSame('remote', self::getContainer()->getParameter('nowo_task_board.board.views.pickers_resolved'));
        self::assertSame(['progressive' => false, 'first_batch' => 100, 'batch_size' => 200], self::getContainer()->getParameter('nowo_task_board.board.views.list'));
    }

    public function testTheChoicesPickerStillAddsADependency(): void
    {
        $this->boot(['board' => ['views' => ['pickers' => 'choices']]]);
        $board = $this->board();
        $main  = $this->task($board, 'Main');
        $other = $this->task($board, 'Other', position: 1);
        $this->login($this->owner);

        $this->client->request('POST', self::BASE . '/task/' . $main->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', 'taskId' => $other->getId(), '_token' => PredictableCsrfTokenManager::value('task_dependency')]]);
        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(TaskDependency::class)->findAll());
    }

    /** @return array{0: TaskBoard, 1: Task} a board of `$size` tasks (a tenth with a subtask, time and a dependency) and a subtask */
    private function bigBoard(int $size): array
    {
        $board  = $this->board('Big ' . $size);
        $board  = $this->em->find(TaskBoard::class, $board->getId()) ?? $board;
        $parent = null;
        $prev   = null;
        $pick   = null;
        for ($i = 0; $i < $size; ++$i) {
            $sub  = $i % 10 === 1 && $parent instanceof Task;
            $task = new Task(board: $board, title: 'Task ' . $i, creator: $this->owner, column: $board->getColumns()->get($i % 3), parent: $sub ? $parent : null, position: $i);
            $task->setEstimatedMinutes(60);
            $this->em->persist($task);
            if ($i % 10 === 0) {
                $entry = new TaskTimeEntry($task, $this->owner, 30, new DateTimeImmutable('2026-12-01'));
                $task->addTimeEntry($entry);
                $this->em->persist($entry);
                if ($prev instanceof Task) {
                    $this->em->persist(new TaskDependency($prev, $task, TaskDependencyType::Blocks));
                }
                $prev   = $task;
                $parent = $task;
            }
            if ($sub && $i > 100) {
                $pick = $task;
            }
        }
        $this->em->flush();
        self::assertInstanceOf(Task::class, $pick);

        return [$board, $pick];
    }

    private function selects(string $url): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $count = 0;
        foreach ($holder->getData() as $queries) {
            foreach (is_array($queries) ? $queries : [] as $entry) {
                if (is_array($entry) && is_string($entry['sql'] ?? null) && preg_match('/^\s*(SELECT|WITH)/i', $entry['sql']) === 1) {
                    ++$count;
                }
            }
        }

        return $count;
    }

    private function navigation(Crawler $crawler): string
    {
        $view = $crawler->filter('[data-nowo-task-nav="view"]');
        if ($view->count() === 0) {
            return 'none';
        }
        $step = static fn (string $rel): string => $view->filter('a[rel="' . $rel . '"]')->count() > 0 ? (string) $view->filter('a[rel="' . $rel . '"]')->attr('data-title') : '-';

        return $step('prev') . '|' . trim($view->filter('[data-nowo-task-nav-position]')->text()) . '|' . $step('next');
    }

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = $config;
        $this->setUp();
    }
}
