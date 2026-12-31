<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync\Plan;

use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlan;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlanItem;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanItemStatus;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanStatus;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusTime;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingPlanRunner;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\BacklogTestHelpers;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\BulkTaskProvider;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

use function array_filter;
use function array_map;
use function array_replace_recursive;
use function json_decode;
use function json_encode;
use function range;
use function sort;

/**
 * Since 3.35.1: what the import pages say while a plan runs, waits and ends — the JSON's `state` is what tells an open page
 * to bring its new notices and buttons, so it must change with them and with nothing else — and what the wizard keeps and
 * counts.
 */
final class ImportPlanLivePagesTest extends ImportPlanTestCase
{
    use BacklogTestHelpers;
    use ClockSensitiveTrait;

    private const BASE = '/tools/task-board/import-plans/';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['__memory_provider' => BulkTaskProvider::class, 'sync' => [
            'backlog'        => ['enabled' => true, 'max_items_per_run' => 200],
            'watchers'       => ['max_detail_calls_per_run' => 0],
            'status_history' => ['max_calls_per_run' => 0],
        ]]);
    }

    protected static function planConfig(): array
    {
        return ['runner' => 'app.plan_runner', 'preview_max_pages' => 1];
    }

    public function testTheStateFollowsAWaitAResumeAndTheEnd(): void
    {
        $plan = $this->startedPlan([self::LIST]);
        $this->login($this->admin);
        self::assertSame('active:0', $this->progress($plan)['state']);

        $this->provider->failOn('fetchTasks:L1', new ProviderException(ProviderErrorCode::Timeout));
        $this->runner()->runSlice($plan->getId(), 60);
        $waiting = $this->progress($plan);
        self::assertSame(['paused:timeout', false], [$waiting['state'], $waiting['terminal']]);
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorExists('[data-testid="nowo-task-plan-code"]');
        self::assertSelectorExists('[data-testid="nowo-task-plan-resume"]');
        self::assertSelectorExists('[data-nowo-task-sync-region="plan"] [data-nowo-task-board-sync-progress-state-value="paused:timeout"]');
        self::assertSelectorExists('[data-nowo-task-sync-announcer="plan"][role="status"]');

        // Resumed: the notice of the wait goes with it, before any slice runs.
        $this->client->request('POST', self::BASE . $plan->getId() . '/resume', ['_token' => PredictableCsrfTokenManager::value('task_board_import_plan_resume')]);
        $this->client->followRedirect();
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-code"]');
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-resume"]');
        self::assertSame('active:0', $this->progress($plan)['state']);

        $this->runner()->runSlice($plan->getId(), 60);
        $this->sql('UPDATE task_board_sync_backlog SET state = ?', ['done']);
        $this->finish($plan);
        $end = $this->progress($plan);
        self::assertSame(['succeeded:', true], [$end['state'], $end['terminal']]);
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorExists('[data-testid="nowo-task-plan-reimport"]');
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-progress"]');
    }

    public function testBetweenTwoSlicesThePlanIsImportingAndALateOneCanBeAskedFor(): void
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $plan  = $this->startedPlan([self::LIST, 'L2']);
        self::assertSame(ImportPlanStatus::Paused, $this->runner()->runSlice($plan->getId(), 0));
        $this->login($this->admin);

        $between = $this->progress($plan);
        self::assertSame('active:0', $between['state']);
        self::assertStringStartsWith('Importing: 0 of 2 boards done', $between['summary']);
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-resume"]');

        $clock->sleep(180);
        self::assertSame('paused:', $this->progress($plan)['state'], 'no worker took it');
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorExists('[data-testid="nowo-task-plan-resume"]');
    }

    public function testTheNumbersOfTheBoardBeingImportedAreItsRunsOwn(): void
    {
        $plan = $this->startedPlan([self::LIST]);
        $this->provider->failOn('fetchTasks:L1', new ProviderException(ProviderErrorCode::Timeout));
        $this->runner()->runSlice($plan->getId(), 60);
        $connectionId = (string) $this->itemsOf($plan)[0]->getConnectionId();
        // What a slice leaves in the database while its page is being read.
        $this->sql("UPDATE task_board_sync_import_plans SET status = 'running', error_code = NULL WHERE id = ?", [$plan->getId()]);
        $running = function (int $left, string $at) use ($connectionId): void {
            $this->sql('UPDATE task_board_connections SET running_run_id = (SELECT id FROM task_board_sync_runs WHERE connection_id = ?) WHERE id = ?', [$connectionId, $connectionId]);
            $this->sql("UPDATE task_board_sync_runs SET status = 'running', report = ? WHERE connection_id = ?", [json_encode(['status' => 'running', 'created' => 100, 'progress' => ['phase' => SyncProgress::CONTENTS, 'left' => $left, 'at' => $at]]), $connectionId]);
            $this->em->clear();
        };
        $this->login($this->admin);

        $running(90, '2031-01-01T10:00:00+00:00');
        $first = $this->progress($plan);
        $running(70, '2031-01-01T10:00:05+00:00');
        $second = $this->progress($plan);

        self::assertSame([10, 30], [$first['processed'], $second['processed']], 'the page has not ended');
        self::assertStringContainsString('Backlog · Reading the files and comments of the tasks: 30 tasks so far', $second['line']);
        self::assertNull($second['bar'], 'nobody gave a total: no value');
        self::assertNotSame($first['lastProgressAt'], $second['lastProgressAt']);
        self::assertSame($first['state'], $second['state'], 'the page itself is the same');
        $crawler = $this->client->request('GET', self::BASE . $plan->getId());
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-plan-progress"] progress:not([value])'));
        self::assertStringContainsString('Last progress:', $crawler->filter('[data-testid="nowo-task-sync-line"]')->text());
    }

    public function testTheOtherBoardsAreImportedBeforeTheDetailsOfTheFirst(): void
    {
        self::mockTime('2031-01-01 10:00:00 UTC');
        self::assertInstanceOf(BulkTaskProvider::class, $this->provider);
        foreach (range(1, 40) as $i) {
            $this->provider->putTask(self::LIST, $this->row('x' . $i, 100 + $i, attachmentsKnown: false));
            $this->provider->history['x' . $i] = [new RemoteStatusTime('To do', null, 1, true)];
        }
        foreach (['p1', 'p2', 'b1'] as $id) {
            $this->provider->history[$id] = [new RemoteStatusTime('To do', null, 1, true)];
        }
        $this->provider->onDetail = static fn () => Clock::get()->sleep(4);
        $plan                     = $this->startedPlan([self::LIST, 'L2']);

        self::assertSame(ImportPlanStatus::Paused, $this->runner()->runSlice($plan->getId(), 60));
        [$first, $second] = $this->itemsOf($plan);
        self::assertSame(ImportPlanItemStatus::Running, $first->getStatus());
        self::assertGreaterThan(0, $first->getReport()[TaskSyncImportPlanItem::REPORT_DETAILS] ?? 0);

        // The page says what is left, not "Done".
        $this->login($this->admin);
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorTextContains('[data-testid="nowo-task-plan-item-details"]', 'Tasks imported; completing details (');
        $json = $this->progress($plan);
        self::assertSame(SyncProgress::DETAILS, $json['phase']);

        // The next slice takes the second board first.
        if ($second->getStatus() !== ImportPlanItemStatus::Succeeded) {
            $this->runner()->runSlice($plan->getId(), 60);
            self::assertNotSame(ImportPlanItemStatus::Pending, $this->itemsOf($plan)[1]->getStatus());
            self::assertSame(ImportPlanItemStatus::Running, $this->itemsOf($plan)[0]->getStatus());
        }
        $this->finish($plan);
        self::assertSame(ImportPlanStatus::Succeeded, $this->fresh($plan)->getStatus());
        self::assertSame([], array_filter(array_map(static fn (TaskSyncImportPlanItem $item): int => (int) ($item->getReport()[TaskSyncImportPlanItem::REPORT_DETAILS] ?? 0), $this->itemsOf($plan))));
    }

    public function testTheNameOfTheSourceIsShownOnceWhenTheBoardHasTheSame(): void
    {
        $plan = $this->preparedPlan([self::LIST, 'L2']);
        $this->sql('UPDATE task_board_sync_import_plan_items SET board_name = ? WHERE id = ?', ['Another name', $this->store()->items($plan)[1]->getId()]);
        $plan = $this->fresh($plan);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);
        $this->login($this->admin);

        $rows = $this->client->request('GET', self::BASE . $plan->getId())->filter('[data-testid="nowo-task-plan-item"]');
        self::assertCount(0, $rows->eq(0)->filter('[data-testid="nowo-task-plan-item-source"]'), 'Backlog, once');
        self::assertSame('Bugs', $rows->eq(1)->filter('[data-testid="nowo-task-plan-item-source"]')->text());
    }

    public function testAPreviewWithoutATotalSaysAtLeast(): void
    {
        foreach (range(1, 100) as $i) {
            $this->provider->putTask(self::LIST, $this->remote('m' . $i, 'Many ' . $i, 10 + $i));
        }
        $this->provider->addContainer(new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, 's:1', true, false, null, ['Space 1']));
        $plan = $this->preparedPlan([self::LIST]);
        $this->login($this->admin);

        $crawler = $this->client->request('GET', self::BASE . $plan->getId());

        self::assertStringContainsString('at least 100', $crawler->filter('[data-testid="nowo-task-plan-preview-row"]')->text());
        self::assertSame('at least 100', $crawler->filter('[data-testid="nowo-task-plan-preview-total"]')->text());
        self::assertStringStartsWith('At least ', $crawler->filter('[data-testid="nowo-task-plan-eta"]')->text());
        self::assertSelectorExists('[data-testid="nowo-task-plan-warning-at_least"]');
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-warning-estimated"]');
        self::assertStringContainsString('1 board will be filled from ClickUp. 1 is new.', $crawler->filter('#nowo-task-plan-start')->text());
        self::assertStringContainsString('Total (1 new board)', $crawler->filter('[data-testid="nowo-task-plan-preview"] tfoot')->text());
    }

    public function testAPreviewWithACountIsScaledToIt(): void
    {
        foreach (range(1, 100) as $i) {
            $this->provider->putTask(self::LIST, $this->remote('m' . $i, 'Many ' . $i, 10 + $i));
        }
        $location = RemoteLocation::fromContainerId(self::LIST);
        self::assertInstanceOf(RemoteLocation::class, $location);
        $this->provider->addSource(new RemoteSource($location, 'Backlog', null, ['Space 1'], 1, 300), [self::LIST]);
        $plan = $this->preparedPlan([self::LIST]);
        $this->login($this->admin);

        $crawler = $this->client->request('GET', self::BASE . $plan->getId());

        self::assertSame('300', $crawler->filter('[data-testid="nowo-task-plan-preview-total"]')->text());
        self::assertSelectorExists('[data-testid="nowo-task-plan-warning-estimated"]');
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-warning-at_least"]');
    }

    public function testASaveWithAnErrorKeepsTheExactTicks(): void
    {
        $plan = $this->treePlan();
        $this->login($this->admin);
        $url = self::BASE . $plan->getId() . '/step/tree';

        // One board needs one source: two lists are refused, and come back ticked, with nothing else ticked.
        $crawler = $this->client->request('POST', $url, $this->treeForm($plan, ['L1', 'L2'], 's:1,f:1', 'nowhere'));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['L1', 'L2'], $this->ticked($crawler));

        // A folder and a list of it: the folder covers the list; one source, not two.
        $crawler = $this->client->request('POST', $url, $this->treeForm($plan, ['f:1', 'L2'], 's:1,f:1', 'nowhere'));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['L2', 'f:1'], $this->ticked($crawler));
        self::assertSame('1', $crawler->filter('[data-testid="nowo-task-plan-node-check"][value="L2"]')->closest('li')?->attr('data-covered'));
        self::assertStringContainsString('1 folder', $crawler->filter('[data-testid="nowo-task-plan-tree-summary"]')->text());
        self::assertStringNotContainsString('list', $crawler->filter('[data-testid="nowo-task-plan-tree-summary"]')->text());

        $this->client->request('POST', $url, $this->treeForm($plan, ['f:1', 'L2'], 's:1,f:1', 'per_list'));
        self::assertResponseRedirects();
        self::assertSame(['L2'], array_map(static fn (TaskSyncImportPlanItem $item): string => $item->getSourceId(), $this->itemsOf($plan)));

        // Back to the step: the folder ticked, as it was left, in its open level.
        $crawler = $this->client->request('GET', self::BASE . $plan->getId() . '?step=tree');
        self::assertSame(['f:1'], $this->ticked($crawler));
    }

    /** @param list<string> $sources */
    private function startedPlan(array $sources): TaskSyncImportPlan
    {
        $plan = $this->preparedPlan($sources);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);

        return $plan;
    }

    private function finish(TaskSyncImportPlan $plan): void
    {
        for ($slice = 0; $slice < 20 && $this->fresh($plan)->getStatus()->isActive(); ++$slice) {
            $this->plans()->resume($this->fresh($plan));
            $this->runner()->runSlice($plan->getId(), 60);
        }
    }

    /** @return array<string, mixed> */
    private function progress(TaskSyncImportPlan $plan): array
    {
        RecordingPlanRunner::$onPoll = false;
        $this->em->clear();
        $this->client->request('GET', self::BASE . $plan->getId() . '/progress');
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);

        return $json;
    }

    private function treePlan(): TaskSyncImportPlan
    {
        $plan = $this->plans()->draft(null, $this->admin, 'clickup');
        $this->plans()->chooseConnection($plan, $plan->getVersion(), $this->plans()->connections($plan, $this->admin)[0]);
        $this->plans()->chooseWorkspace($plan, $plan->getVersion(), 'w:1', $this->admin);

        return $this->fresh($plan);
    }

    /**
     * @param list<string> $ticked
     *
     * @return array<string, mixed>
     */
    private function treeForm(TaskSyncImportPlan $plan, array $ticked, string $opened, string $layout): array
    {
        return ['task_board_import_plan' => ['version' => (string) $this->fresh($plan)->getVersion(), 'opened' => $opened, 'layout' => $layout, 'containers' => $ticked, '_token' => PredictableCsrfTokenManager::value('task_board_import_plan_tree')]];
    }

    /** @return list<string> */
    private function ticked(Crawler $crawler): array
    {
        $ids = $crawler->filter('[data-testid="nowo-task-plan-node-check"][checked]')->each(static fn (Crawler $box): string => (string) $box->attr('value'));
        sort($ids);

        return $ids;
    }
}
