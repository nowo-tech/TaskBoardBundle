<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync\Plan;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlan;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlanItem;
use Nowo\TaskBoardBundle\Sync\Event\ImportPlanEvent;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanItemStatus;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanStatus;
use Nowo\TaskBoardBundle\Sync\Plan\ReimportMode;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function array_map;
use function array_sum;
use function array_values;
use function json_decode;
use function time;

/**
 * Since 3.35.1: the provider's limit makes a plan wait wherever it meets it (linking a board, its total, its people): no
 * board fails for it. And a plan that starts again starts its counts again, on the page, in the JSON and in the event.
 */
final class ImportPlanLimitTest extends ImportPlanTestCase
{
    use ClockSensitiveTrait;

    private const BASE = '/tools/task-board/import-plans/';

    protected static function planConfig(): array
    {
        return ['runner' => 'app.plan_runner'];
    }

    protected function tearDown(): void
    {
        TestCredentialResolver::$available = true;
        parent::tearDown();
    }

    public function testALimitWhileLinkingMakesThePlanWaitEachTime(): void
    {
        $plan = $this->startedPlan();
        // Again and again, at the first board and then at the second one.
        foreach (['findSource:L1', 'findSource:L1', 'findSource:L1', 'findSource:L2'] as $request) {
            $this->provider->failOn($request, new RateLimitedException(50));
            $this->waits($plan, 50);
            self::assertNotContains(ImportPlanItemStatus::Failed, $this->itemStatuses($plan), $request);
        }
        self::assertSame([ImportPlanItemStatus::Succeeded, ImportPlanItemStatus::Pending], $this->itemStatuses($plan));

        $this->endsWell($plan);
    }

    public function testALimitAtTheTotalOfABoardMakesThePlanWait(): void
    {
        $plan = $this->startedPlan();
        foreach (['findContainer:L1', 'findContainer:L2'] as $request) {
            $this->provider->failOn($request, new RateLimitedException(40));
            $this->waits($plan, 40);
        }

        $this->endsWell($plan);
    }

    public function testALimitWhileReadingThePeopleComesBackToThePeopleStep(): void
    {
        $plan = $this->startedPlan(people: true);
        foreach ([30, 30] as $seconds) {
            $this->provider->failOn('fetchPeople:1', new RateLimitedException($seconds));
            $this->waits($plan, $seconds);
        }

        self::assertSame(ImportPlanStatus::Paused, $this->runner()->runSlice($plan->getId(), 60));
        self::assertSame('people_mapping_required', $this->fresh($plan)->getErrorCode());
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_sync_people'), 'the people are there to map');
        $this->plans()->resume($this->fresh($plan));
        $this->endsWell($plan);
    }

    public function testAPreviewStoppedByTheLimitDoesNotSayThatItGoesOn(): void
    {
        $plan = $this->preparedPlan(['L1', 'L2']);
        $this->login($this->admin);
        $this->provider->failOn('findSource:L1', new RateLimitedException(50));

        $page = $this->client->request('GET', self::BASE . $plan->getId());

        self::assertSame('The provider asked to slow down. Try again in a few minutes.', $page->filter('[data-testid="nowo-task-plan-preview-error"]')->first()->text());
    }

    public function testAnImportThatStartsAgainCountsFromZeroEverywhere(): void
    {
        $plan = $this->startedPlan();
        $this->endsWell($plan);
        $events     = [];
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::SYNC_IMPORT_PLAN_FAILED, static function (ImportPlanEvent $event) use (&$events): void {
            $events[] = $event;
        });
        $plan = $this->fresh($plan);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);
        self::assertSame([[], []], array_map(static fn (TaskSyncImportPlanItem $item): array => $item->getReport(), $this->itemsOf($plan)));
        // The first board is gone, and the connection with it before the second: no run at all. Written behind the
        // services' back, as another process would: the runner must not see the items this test loaded before.
        $this->sql('UPDATE task_board_sync_import_plan_items SET board_id = NULL WHERE id = ?', [$this->itemsOf($plan)[0]->getId()]);
        $this->em->clear();
        TestCredentialResolver::$available = false;

        self::assertSame(ImportPlanStatus::Failed, $this->runner()->runSlice($plan->getId(), 60));

        self::assertSame([ImportPlanItemStatus::Failed, 'board_unavailable'], [$this->itemsOf($plan)[0]->getStatus(), $this->itemsOf($plan)[0]->getErrorCode()]);
        self::assertCount(1, $events);
        self::assertSame([0, 0], [$events[0]->counts['created'] ?? 0, $this->fresh($plan)->reportInt('created')]);
        $this->login($this->admin);
        $this->client->request('GET', self::BASE . $plan->getId() . '/progress');
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);
        self::assertSame(0, array_sum(array_column($json['items'], 'created')));
        self::assertStringContainsString('0 tasks created', (string) $json['summary']);
        $page = $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSame(['0', '0'], $page->filter('[data-nowo-task-plan-count$=":created"]')->each(static fn (Crawler $cell): string => $cell->text()));
    }

    public function testOpenPagesLeaveTheRunOfAPlanToThePlan(): void
    {
        [$plan, $clock, $urls] = $this->addingOnly();
        // Two tabs, after the provider's wait and before the plan's next slice.
        foreach ([$urls['board'], $urls['board'], $urls['plan']] as $url) {
            self::assertFalse($this->json($url)['terminal']);
        }
        self::assertSame(ImportPlanStatus::RateLimited, $this->fresh($plan)->getStatus());
        self::assertSame([], $this->titled('Added later'));

        $clock->sleep(20);
        self::assertSame(ImportPlanStatus::Succeeded, $this->runner()->runSlice($plan->getId(), 60));
        self::assertSame(['succeeded', true], [$this->json($urls['board'])['status'], $this->json($urls['plan'])['terminal']]);
        $this->assertOnlyAdded();
    }

    public function testWhoeverGoesOnWithTheRunOfAPlanThatEndedOnlyAddsToo(): void
    {
        [$plan, , $urls] = $this->addingOnly();
        $this->ended($plan);

        self::assertSame('succeeded', $this->json($urls['board'])['status']);

        $this->assertOnlyAdded();
    }

    public function testACancelledPlanEndsTheRunOfItsBoard(): void
    {
        [$plan, , $urls] = $this->addingOnly();
        $this->plans()->cancel($this->fresh($plan));

        self::assertSame('cancelled', $this->json($urls['board'])['status']);
        self::assertSame([], $this->titled('Added later'));
    }

    public function testAnImportThatUpdatesDoesNotGoOnWithARunThatOnlyAdds(): void
    {
        [$plan] = $this->addingOnly();
        $first  = (string) $this->itemsOf($plan)[0]->getRunId();
        $this->ended($plan);
        $plan = $this->fresh($plan);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin, ReimportMode::UpdateChanged);

        self::assertSame(ImportPlanStatus::Succeeded, $this->runner()->runSlice($plan->getId(), 60));

        self::assertCount(1, $this->titled('Changed at the source'));
        self::assertCount(1, $this->titled('Added later'));
        self::assertSame('cancelled', $this->runStatus($first));
        self::assertNotSame($first, $this->itemsOf($plan)[0]->getRunId());
    }

    public function testAnImportThatUpdatesCancelsNothingWhileTheBoardIsBusy(): void
    {
        [$plan, $clock] = $this->addingOnly();
        $first          = (string) $this->itemsOf($plan)[0]->getRunId();
        $this->ended($plan);
        $this->sql('UPDATE task_board_connections SET running_run_id = ?, heartbeat_at = ? WHERE id = ?', [$first, $clock->now()->format('Y-m-d H:i:s'), $this->itemsOf($plan)[0]->getConnectionId()]);
        $plan = $this->fresh($plan);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin, ReimportMode::UpdateChanged);

        self::assertSame(ImportPlanStatus::Paused, $this->runner()->runSlice($plan->getId(), 60));

        self::assertSame('board_busy', $this->fresh($plan)->getErrorCode());
        self::assertSame('rate_limited', $this->runStatus($first));
        // Free again: the import ends that run and starts its own.
        $this->sql('UPDATE task_board_connections SET running_run_id = NULL, heartbeat_at = NULL');
        $this->plans()->resume($this->fresh($plan));
        self::assertSame(ImportPlanStatus::Succeeded, $this->runner()->runSlice($plan->getId(), 60));
        self::assertCount(1, $this->titled('Changed at the source'));
    }

    public function testAPlanThatWaitsForItsPeopleLeavesTheRunSomebodyStartedToThePages(): void
    {
        $plan  = $this->startedPlan(people: true);
        $board = (string) $this->itemsOf($plan)[0]->getBoardId();
        $this->provider->failOn('fetchPeople:1', new RateLimitedException(30));
        self::assertSame(ImportPlanStatus::RateLimited, $this->runner()->runSlice($plan->getId(), 60));
        self::assertTrue($this->store()->isImporting($board), 'it goes on by itself');
        $this->plans()->resume($this->fresh($plan));
        self::assertSame(ImportPlanStatus::Paused, $this->runner()->runSlice($plan->getId(), 60));

        self::assertFalse($this->store()->isImporting($board), 'it waits for somebody');
        self::assertTrue($this->store()->boardInActivePlan($board));
    }

    /** The plan ended without a cancel (its starter lost the right), and the run of its board waits. */
    private function ended(TaskSyncImportPlan $plan): void
    {
        $this->sql("UPDATE task_board_sync_import_plans SET status = 'failed', error_code = 'actor', lock_key = NULL, resume_at = NULL WHERE id = ?", [$plan->getId()]);
        $this->em->clear();
        $this->refreshOwner();
    }

    private function runStatus(string $runId): string
    {
        return (string) $this->em->getConnection()->fetchOne('SELECT status FROM task_board_sync_runs WHERE id = ?', [$runId]);
    }

    /**
     * *Add new only* over an imported list with a task changed, one deleted and one added; the provider's limit stops it.
     *
     * @return array{0: TaskSyncImportPlan, 1: ClockInterface, 2: array{board: string, plan: string}}
     */
    private function addingOnly(): array
    {
        $clock = self::mockTime('2031-01-01 10:00:00 UTC');
        $plan  = $this->startedPlan();
        $this->endsWell($plan);
        $this->put($this->remote('p1', 'Changed at the source', 100), $this->remote('p3', 'Added later', 101));
        $this->provider->removeTask(self::LIST, 'p2');
        $plan = $this->fresh($plan);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin, ReimportMode::AddNewOnly);
        $this->provider->failOn('fetchTasks:L1', new RateLimitedException(50));
        self::assertSame(ImportPlanStatus::RateLimited, $this->runner()->runSlice($plan->getId(), 60));
        $clock->sleep(50);
        $item = $this->itemsOf($plan)[0];
        $this->login($this->admin);

        return [$plan, $clock, ['board' => '/tools/task-board/board/' . $item->getBoardId() . '/connection/progress/' . $item->getRunId(), 'plan' => self::BASE . $plan->getId() . '/progress']];
    }

    private function assertOnlyAdded(): void
    {
        self::assertCount(1, $this->titled('Added later'));
        self::assertCount(1, $this->titled('Plan the release'), 'not updated');
        self::assertSame([], $this->titled('Changed at the source'));
        self::assertFalse($this->titled('Write notes')[0]->isArchived(), 'not archived');
    }

    /** @return list<Task> */
    private function titled(string $title): array
    {
        $this->em->clear();
        $this->refreshOwner();

        return array_values($this->em->getRepository(Task::class)->findBy(['title' => $title]));
    }

    /** @return array<string, mixed> */
    private function json(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);

        return $json;
    }

    /** One slice that meets a limit of `$seconds`: the plan waits at least that long, then somebody resumes it. */
    private function waits(TaskSyncImportPlan $plan, int $seconds): void
    {
        $before = time();
        self::assertSame(ImportPlanStatus::RateLimited, $this->runner()->runSlice($plan->getId(), 60));
        $held = $this->fresh($plan);
        self::assertSame('rate_limited', $held->getErrorCode());
        self::assertGreaterThanOrEqual($before + $seconds, $held->getResumeAt()?->getTimestamp());
        self::assertNull($this->runner()->runSlice($plan->getId(), 60), 'not due yet');
        $this->plans()->resume($this->fresh($plan));
    }

    private function endsWell(TaskSyncImportPlan $plan): void
    {
        self::assertSame(ImportPlanStatus::Succeeded, $this->runner()->runSlice($plan->getId(), 60));
        self::assertSame([ImportPlanItemStatus::Succeeded, ImportPlanItemStatus::Succeeded], $this->itemStatuses($plan));
        self::assertSame(3, $this->fresh($plan)->reportInt('created'));
    }

    /** @return list<ImportPlanItemStatus> */
    private function itemStatuses(TaskSyncImportPlan $plan): array
    {
        return array_map(static fn (TaskSyncImportPlanItem $item): ImportPlanItemStatus => $item->getStatus(), $this->itemsOf($plan));
    }

    private function startedPlan(bool $people = false): TaskSyncImportPlan
    {
        $plan = $this->preparedPlan(['L1', 'L2'], options: $people ? ['peopleFirst' => true] : []);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);

        return $this->fresh($plan);
    }
}
