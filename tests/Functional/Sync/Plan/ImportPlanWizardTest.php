<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync\Plan;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Controller\TaskSyncImportPlanController;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlan;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlanItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Hook\ConnectionChoice;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanLayout;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanStatus;
use Nowo\TaskBoardBundle\Sync\Plan\ReimportMode;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\RecordingPlanRunner;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use Symfony\Component\DomCrawler\Crawler;

use function array_filter;
use function array_map;
use function array_replace_recursive;
use function array_slice;
use function array_values;
use function explode;
use function implode;
use function is_string;
use function range;
use function str_starts_with;

/**
 * Unreleased (import-plan wizard 3.27): the shell and the stepper, the Lists tree's fragment protocol (§4), the inline
 * errors of the Lists step, "Lists become tags" (Q-IU-6), the simple form of a single board, the Connect and Workspace
 * steps, the field type names (Q-C-8), the run page's hint (Q-C-4) and the People save of a plan's board (Q-C-5).
 */
final class ImportPlanWizardTest extends ImportPlanTestCase
{
    private const BASE = '/tools/task-board/import-plans/';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['people' => ['resolver' => 'app.people_resolver', 'step' => true]]]);
    }

    protected static function planConfig(): array
    {
        return ['runner' => 'app.plan_runner'];
    }

    public function testTheStepperTheTitleAndTheConnectStep(): void
    {
        $this->login($this->admin);
        TestCredentialResolver::$choices = [new ConnectionChoice('conn-1', 'Team token', '…oken', connectedAt: new DateTimeImmutable('2026-12-01 10:00:00'))];
        $plan                            = $this->plans()->draft(null, $this->admin, 'clickup');

        $crawler = $this->client->request('GET', self::BASE . $plan->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Import from');
        $wide = $crawler->filter('[data-testid="nowo-task-plan-steps-wide"] .nowo-ui-steps__item');
        self::assertCount(8, $wide);
        self::assertSame('step', $wide->eq(0)->attr('aria-current'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-plan-steps-wide"] a'), 'nothing done yet');
        self::assertStringContainsString('Available after saving', $wide->eq(1)->text());
        self::assertSelectorTextContains('[data-testid="nowo-task-plan-steps-compact"] summary', 'Step 1 of 8');
        self::assertStringContainsString('connected on 2026-12-01', $crawler->filter('[data-testid="nowo-task-plan"]')->text());
        self::assertSelectorExists('[data-testid="nowo-task-plan-next"]');

        // Further on: the steps before the page shown link back; the only workspace is shown read-only.
        $this->plans()->chooseConnection($plan = $this->fresh($plan), $plan->getVersion(), $this->plans()->connections($plan, $this->admin)[0]);
        $crawler = $this->client->request('GET', self::BASE . $plan->getId() . '?step=workspace');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-plan-steps-wide"] a'));
        self::assertSelectorExists('[data-testid="nowo-task-plan-workspace-only"]');
        self::assertSelectorExists('[data-testid="nowo-task-plan-workspace-change"]');
        $this->plans()->chooseWorkspace($plan = $this->fresh($plan), $plan->getVersion(), 'w:1', $this->admin);
        $crawler = $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSame('step', $crawler->filter('[data-testid="nowo-task-plan-steps-wide"] .nowo-ui-steps__item')->eq(2)->attr('aria-current'));
        self::assertSelectorTextContains('[data-testid="nowo-task-plan-tree-summary"]', 'Nothing selected yet.');
        self::assertSelectorExists('[data-testid="nowo-task-plan-danger"]');

        // A started plan: every marker done, none a link.
        $ready = $this->preparedPlan(['L1']);
        $this->plans()->start($ready, $ready->getVersion(), $this->admin);
        $crawler = $this->client->request('GET', self::BASE . $ready->getId());
        self::assertCount(8, $crawler->filter('[data-testid="nowo-task-plan-steps-wide"] .nowo-ui-steps__item--done'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-plan-steps-wide"] a'));
    }

    public function testATreeLevelComesBackAsAFragment(): void
    {
        $plan = $this->treePlan();
        $url  = self::BASE . $plan->getId() . '/step/tree';
        $this->login($this->admin);

        $this->client->request('POST', $url, $this->level($plan, 's:1'));
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<html', $html);
        self::assertStringContainsString('Backlog', $html);
        self::assertStringContainsString('Roadmap', $html);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame('nosniff', $this->client->getResponse()->headers->get('X-Content-Type-Options'));
        $level = new Crawler($html);
        self::assertSame('2', $level->filter('.nowo-task-plan-tree__group')->attr('data-depth'));
        self::assertSame('folder', $level->filter('[data-testid="nowo-task-plan-node-check"][value="f:1"]')->attr('data-type'));

        // A level of the tree read before, deeper: its depth follows.
        $this->client->request('POST', $url, $this->level($plan, 'f:1', 's:1'));
        self::assertSame('3', (new Crawler((string) $this->client->getResponse()->getContent()))->filter('.nowo-task-plan-tree__group')->attr('data-depth'));

        // Refusals: no token 403; an unknown level, the marker without a level 404; a provider failure 422.
        $this->client->request('POST', $url, $this->level($plan, 's:1', token: null));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $url, $this->level($plan, 'f:404'));
        self::assertResponseStatusCodeSame(404);
        $posted = $this->level($plan, 's:1');
        unset($posted['open']);
        $this->client->request('POST', $url, $posted);
        self::assertResponseStatusCodeSame(404);
        TestCredentialResolver::$available = false;
        $this->client->request('POST', $url, $this->level($plan, 's:1'));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-testid="nowo-task-plan-tree-error"]');
        TestCredentialResolver::$available = true;

        // Without the marker the same chevron answers with the page (the no-script path).
        $posted = $this->level($plan, 's:1');
        unset($posted[TaskSyncImportPlanController::FRAGMENT_FIELD]);
        $crawler = $this->client->request('POST', $url, $posted);
        self::assertResponseIsSuccessful();
        self::assertSame('true', $crawler->filter('[data-testid="nowo-task-plan-node-open"][value="s:1"]')->attr('aria-expanded'));

        // Another user: 404, the plan is not theirs.
        $this->login($this->user('bob@example.com', ['ROLE_USER']));
        $this->client->request('POST', $url, $this->level($plan, 's:1'));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAClosedLevelKeepsItsTicksOnSave(): void
    {
        // Audit ZPY M2: the script opens "Space 1" in place, a list in it is ticked, the level is closed again — the
        // level stays in `opened`, so the save accepts the tick.
        $plan = $this->treePlan();
        $url  = self::BASE . $plan->getId() . '/step/tree';
        $this->login($this->admin);
        $this->client->request('POST', $url, $this->level($plan, 's:1'));
        self::assertResponseIsSuccessful();
        self::assertSame(TaskSyncImportPlanController::FRAGMENT_LEVEL, $this->client->getResponse()->headers->get(TaskSyncImportPlanController::FRAGMENT_HEADER));

        $this->client->request('POST', $url, ['task_board_import_plan' => [
            'version'    => (string) $this->fresh($plan)->getVersion(),
            'opened'     => 's:1',
            'layout'     => 'per_list',
            'containers' => [self::LIST],
            '_token'     => PredictableCsrfTokenManager::value('task_board_import_plan_tree'),
        ]]);
        self::assertResponseRedirects();
        self::assertSame([self::LIST], array_map(static fn (TaskSyncImportPlanItem $item): string => $item->getSourceId(), $this->itemsOf($plan)));
    }

    public function testTheOrderOfOpenedLevelsDoesNotMatter(): void
    {
        // Audit ZPY-v M1: a parent closed and opened again used to move behind its folder ("f:1,s:1").
        $plan = $this->treePlan();
        $this->login($this->admin);
        $this->client->request('POST', self::BASE . $plan->getId() . '/step/tree', ['task_board_import_plan' => [
            'version'    => (string) $this->fresh($plan)->getVersion(),
            'opened'     => 'f:1,s:1',
            'layout'     => 'per_list',
            'containers' => ['L2'],
            '_token'     => PredictableCsrfTokenManager::value('task_board_import_plan_tree'),
        ]]);
        self::assertResponseRedirects();
        self::assertSame(['L2'], array_map(static fn (TaskSyncImportPlanItem $item): string => $item->getSourceId(), $this->itemsOf($plan)));
    }

    public function testPastTheBoundTheSpaceAboveTheFoldersStays(): void
    {
        // Audit ZPY-v L1: 22 folders under one space, all opened: the space is never the level that goes.
        for ($i = 1; $i <= 22; ++$i) {
            $this->provider->addContainer(new RemoteContainer('f:x' . $i, 'Folder ' . $i, ContainerType::Folder, 's:1', false, true, null, ['Space 1']));
        }
        $plan = $this->treePlan();
        $this->login($this->admin);
        $folders = array_map(static fn (int $i): string => 'f:x' . $i, range(1, 21));
        $crawler = $this->client->request('POST', self::BASE . $plan->getId() . '/step/tree', [
            'open'                   => 'f:x22',
            'task_board_import_plan' => [
                'version'    => (string) $this->fresh($plan)->getVersion(),
                'opened'     => implode(',', ['s:1', ...$folders]),
                'containers' => [self::LIST],
                '_token'     => PredictableCsrfTokenManager::value('task_board_import_plan_tree'),
            ],
        ]);
        self::assertResponseIsSuccessful();
        $opened = explode(',', (string) $crawler->filter('input[name="task_board_import_plan[opened]"]')->attr('value'));
        self::assertCount(20, $opened);
        self::assertSame('s:1', $opened[0]);
        self::assertContains('f:x22', $opened);
        self::assertSame('true', $crawler->filter('[data-testid="nowo-task-plan-node-open"][value="f:x22"]')->attr('aria-expanded'));

        $this->client->request('POST', self::BASE . $plan->getId() . '/step/tree', ['task_board_import_plan' => [
            'version'    => (string) $this->fresh($plan)->getVersion(),
            'opened'     => implode(',', $opened),
            'layout'     => 'per_list',
            'containers' => [self::LIST],
            '_token'     => PredictableCsrfTokenManager::value('task_board_import_plan_tree'),
        ]]);
        self::assertResponseRedirects();
        self::assertSame([self::LIST], array_map(static fn (TaskSyncImportPlanItem $item): string => $item->getSourceId(), $this->itemsOf($plan)));
    }

    public function testPastTheBoundEveryChoiceKeepsTheAncestors(): void
    {
        // Audit ZPY-v2 L2: with a box ticked in every folder none goes and the page says why (422, ticks kept); a
        // chain of MAX_OPEN levels above the one asked for keeps them all and says the same; one unticked folder goes;
        // a level opened again keeps the list as it is.
        for ($i = 1; $i <= 21; ++$i) {
            $this->provider->addContainer(new RemoteContainer('f:x' . $i, 'Folder ' . $i, ContainerType::Folder, 's:1', false, true, null, ['Space 1']));
            $this->provider->addContainer(new RemoteContainer('Lx' . $i, 'List ' . $i, ContainerType::List, 'f:x' . $i, true, false, 0, ['Space 1', 'Folder ' . $i]));
        }
        $this->provider->addContainer(new RemoteContainer('f:c1', 'Chain 1', ContainerType::Folder, 's:1', false, true, null, ['Space 1']));
        for ($i = 2; $i <= 20; ++$i) {
            $this->provider->addContainer(new RemoteContainer('f:c' . $i, 'Chain ' . $i, ContainerType::Folder, 'f:c' . ($i - 1), false, true, null, ['Space 1']));
        }
        $plan = $this->treePlan();
        $this->login($this->admin);
        $url  = self::BASE . $plan->getId() . '/step/tree';
        $page = function (string $open, array $opened, array $ticked = [], int $status = 200) use ($plan, $url): array {
            $crawler = $this->client->request('POST', $url, [
                'open'                   => $open,
                'task_board_import_plan' => [
                    'version'    => (string) $this->fresh($plan)->getVersion(),
                    'opened'     => implode(',', $opened),
                    'containers' => $ticked,
                    '_token'     => PredictableCsrfTokenManager::value('task_board_import_plan_tree'),
                ],
            ]);
            self::assertResponseStatusCodeSame($status);
            if ($status === 422) {
                self::assertStringContainsString('Up to 20 levels can be open at once', $crawler->filter('[data-testid="nowo-task-plan-tree-errors"]')->text());
                // Audit ZQA nit: the tree names the error that says why, by its id.
                $describedBy = (string) $crawler->filter('[data-testid="nowo-task-plan-tree"]')->attr('aria-describedby');
                self::assertSame('task_board_import_plan_containers_error1', $describedBy);
                self::assertStringContainsString('Up to 20 levels can be open at once', $crawler->filter('[data-testid="nowo-task-plan-tree-errors"] [id="' . $describedBy . '"]')->text());
            }

            return explode(',', (string) $crawler->filter('input[name="task_board_import_plan[opened]"]')->attr('value'));
        };

        $folders = array_map(static fn (int $i): string => 'f:x' . $i, range(1, 19));
        $ticks   = array_map(static fn (int $i): string => 'Lx' . $i, range(1, 19));
        self::assertSame(['s:1', ...$folders], $page('f:x21', ['s:1', ...$folders], $ticks, 422), 'every folder has a tick: none goes');
        foreach ($ticks as $tick) {
            self::assertSame('checked', $this->client->getCrawler()->filter('[data-testid="nowo-task-plan-node-check"][value="' . $tick . '"]')->attr('checked'), $tick . ' stays ticked');
        }
        self::assertSame('false', $this->client->getCrawler()->filter('[data-testid="nowo-task-plan-node-open"][value="f:x21"]')->attr('aria-expanded'));

        $opened = $page('f:x21', ['s:1', ...$folders], array_slice($ticks, 1));
        self::assertSame(['s:1', ...array_slice($folders, 1), 'f:x21'], $opened, 'the unticked folder went');

        $chain = ['s:1', ...array_map(static fn (int $i): string => 'f:c' . $i, range(1, 19))];
        self::assertSame($chain, $page('f:c20', $chain, [], 422), 'all ancestors of the level asked for: it is not opened');

        self::assertSame(['s:1', 'f:1'], $page('f:1', ['s:1', 'f:1', 'f:gone']), 'opened again: the list stays, unknown ids go');
    }

    public function testTheFragmentReadsOnlyTheLevelsItNeeds(): void
    {
        // Audit ZPY L2 / N1: opening the folder reads the workspace, its space and the folder — not every opened level;
        // a long opened list keeps the level asked for.
        $this->provider->addContainer(new RemoteContainer('s:2', 'Space 2', ContainerType::Space, 'w:1', false, true));
        $plan = $this->treePlan();
        $this->login($this->admin);
        $opened                = implode(',', [...array_map(static fn (int $i): string => 'f:9' . $i, range(1, 25)), 's:1', 's:2']);
        $this->provider->calls = [];
        $this->client->request('POST', self::BASE . $plan->getId() . '/step/tree', $this->level($plan, 'f:1', $opened));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Bugs', (string) $this->client->getResponse()->getContent());
        self::assertSame(['listContainers:w:1', 'listContainers:s:1', 'listContainers:f:1'], array_values(array_filter(
            $this->provider->calls,
            static fn (string $call): bool => str_starts_with($call, 'listContainers:'),
        )), 'Space 2, opened too, is not read for this fragment');

        // Without the fragment the page keeps the newly opened level although the list is past its bound.
        $posted = $this->level($plan, 'f:1', $opened);
        unset($posted[TaskSyncImportPlanController::FRAGMENT_FIELD]);
        $crawler = $this->client->request('POST', self::BASE . $plan->getId() . '/step/tree', $posted);
        self::assertResponseIsSuccessful();
        self::assertSame('true', $crawler->filter('[data-testid="nowo-task-plan-node-open"][value="f:1"]')->attr('aria-expanded'));
    }

    public function testTheFragmentReadsTheAncestorsFirst(): void
    {
        // Audit ZPY-v2 L1: 19 other opened spaces come first in `opened`; the posted path reads "Space 1" first, so the
        // budget is not spent before "Folder 1" is known.
        for ($i = 2; $i <= 21; ++$i) {
            $this->provider->addContainer(new RemoteContainer('s:' . $i, 'Space ' . $i, ContainerType::Space, 'w:1', false, true));
        }
        $plan   = $this->treePlan();
        $url    = self::BASE . $plan->getId() . '/step/tree';
        $opened = implode(',', [...array_map(static fn (int $i): string => 's:' . $i, range(2, 21)), 's:1']);
        $this->login($this->admin);

        $this->client->request('POST', $url, $this->level($plan, 'f:1', $opened));
        self::assertResponseStatusCodeSame(404, 'without the path the budget goes to the other spaces');

        $this->provider->calls = [];
        $this->client->request('POST', $url, ['path' => 's:1'] + $this->level($plan, 'f:1', $opened));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Bugs', (string) $this->client->getResponse()->getContent());
        self::assertSame(['listContainers:w:1', 'listContainers:s:1', 'listContainers:f:1'], array_values(array_filter(
            $this->provider->calls,
            static fn (string $call): bool => str_starts_with($call, 'listContainers:'),
        )));

        // A path id the page did not open is ignored (the fragment reads only opened levels).
        $this->client->request('POST', $url, ['path' => 's:1'] + $this->level($plan, 'f:1', implode(',', array_map(static fn (int $i): string => 's:' . $i, range(2, 21)))));
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheFragmentRefusesOtherTenantsListsAndLevelsNotOpened(): void
    {
        $this->login($this->admin);
        $plan = $this->treePlan();
        $url  = self::BASE . $plan->getId() . '/step/tree';
        // A list is not a level; a folder whose space was not opened is not one either.
        $this->client->request('POST', $url, $this->level($plan, self::LIST));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $url, $this->level($plan, 'f:1'));
        self::assertResponseStatusCodeSame(404);

        // A plan of another tenant: 404 for this importer.
        $other = $this->plans()->draft('other', $this->admin, 'clickup');
        $this->plans()->chooseConnection($other, $other->getVersion(), $this->plans()->connections($other, $this->admin)[0]);
        $this->plans()->chooseWorkspace($other = $this->fresh($other), $other->getVersion(), 'w:1', $this->admin);
        $this->client->request('POST', self::BASE . $other->getId() . '/step/tree', $this->level($other, 's:1'));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAPlanOfAProviderNoLongerOfferedKeepsItsName(): void
    {
        $this->login($this->admin);
        $plan = $this->plans()->draft(null, $this->admin, 'clickup');
        $this->sql('UPDATE task_board_sync_import_plans SET provider = ? WHERE id = ?', ['gone', $plan->getId()]);
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorTextContains('title', 'gone');
    }

    public function testTheMarkerOnAnotherStepSavesTheStep(): void
    {
        $this->login($this->admin);
        $plan = $this->plans()->draft(null, $this->admin, 'clickup');
        $this->client->request('POST', self::BASE . $plan->getId() . '/step/connect', [
            TaskSyncImportPlanController::FRAGMENT_FIELD => TaskSyncImportPlanController::FRAGMENT_LEVEL,
            'open'                                       => 's:1',
            'task_board_import_plan'                     => ['version' => '1', 'connection' => 'conn-1', '_token' => PredictableCsrfTokenManager::value('task_board_import_plan_connect')],
        ]);
        self::assertResponseRedirects();
        self::assertSame('conn-1', $this->fresh($plan)->getConnectionRef());
    }

    public function testListsBecomeTagsIsOfferedForFolderSourcesAndReachesTheConnection(): void
    {
        $this->login($this->admin);
        $plan = $this->treePlan();
        $this->plans()->chooseSources($plan, $plan->getVersion(), ['f:1'], ImportPlanLayout::PerFolder, []);
        $crawler = $this->client->request('GET', self::BASE . $plan->getId() . '?step=boards');
        self::assertSelectorExists('[data-testid="nowo-task-plan-lists-as-tags"]');
        self::assertSame('checked', $crawler->filter('input[name="task_board_import_plan[listsAsTags]"]')->attr('checked'), 'on by default');
        self::assertNotNull($crawler->filter('input[name="task_board_import_plan[listsAsTags]"]')->attr('aria-describedby'));

        $this->plans()->chooseBoards($plan = $this->fresh($plan), $plan->getVersion(), [], $this->admin, false);
        self::assertFalse($this->fresh($plan)->option(TaskSyncImportPlan::OPTION_LISTS_AS_TAGS, true));
        $plan = $this->fresh($plan);
        $this->plans()->mapStatuses($plan, $plan->getVersion(), []);
        $this->plans()->chooseFields($plan, $plan->getVersion(), []);
        $this->plans()->choosePeople($plan, $plan->getVersion(), false);
        $this->plans()->confirmPreview($plan, $plan->getVersion(), ReimportMode::UpdateChanged);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);
        $this->runner()->runSlice($plan->getId(), 60);
        $connection = $this->em->getRepository(TaskBoardConnection::class)->findOneBy(['containerId' => 'f:1']);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertFalse($connection->listAsTag());
        self::assertTrue($connection->option(TaskBoardConnection::OPTION_CHECKLISTS, false), 'Q-C-2: the checklist choice is kept');
        self::assertFalse($connection->option(TaskBoardConnection::OPTION_TIME_ENTRIES, true));

        // Per list: not offered; the list's own board keeps the global flag.
        $perList = $this->treePlan();
        $this->plans()->chooseSources($perList, $perList->getVersion(), ['s:1'], ImportPlanLayout::PerList, []);
        $this->client->request('GET', self::BASE . $perList->getId() . '?step=boards');
        self::assertSelectorNotExists('[data-testid="nowo-task-plan-lists-as-tags"]');
    }

    public function testASingleBoardGetsTheSimpleForm(): void
    {
        $this->login($this->admin);
        $plan = $this->treePlan();
        $this->plans()->chooseSources($plan, $plan->getVersion(), ['s:1'], ImportPlanLayout::Single, []);
        $crawler = $this->client->request('GET', self::BASE . $plan->getId() . '?step=boards');
        self::assertSelectorExists('[data-testid="nowo-task-plan-board-single"]');
        self::assertSelectorExists('[data-testid="nowo-task-plan-board-contains"]');
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-plan-board-row"]'));
    }

    public function testTheFieldsStepNamesTheTypes(): void
    {
        $this->login($this->admin);
        $plan = $this->treePlan();
        $this->plans()->chooseSources($plan, $plan->getVersion(), [self::LIST], ImportPlanLayout::PerList, []);
        $this->plans()->chooseBoards($plan = $this->fresh($plan), $plan->getVersion(), [], $this->admin);
        $this->plans()->mapStatuses($plan = $this->fresh($plan), $plan->getVersion(), []);
        $crawler = $this->client->request('GET', self::BASE . $plan->getId() . '?step=fields');
        self::assertSame('Text', $crawler->filter('[data-testid="nowo-task-plan-field-type"]')->first()->text());
        self::assertSelectorExists('[data-testid="nowo-task-plan-field-legend"]');
    }

    public function testTheRunPageSaysWhetherThePageMustStayOpen(): void
    {
        $plan = $this->preparedPlan([self::LIST]);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);
        $this->login($this->admin);

        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorTextContains('[data-testid="nowo-task-plan-run-hint"]', 'You can leave this page');
        RecordingPlanRunner::$onPoll = true;
        $this->client->request('GET', self::BASE . $plan->getId());
        self::assertSelectorTextContains('[data-testid="nowo-task-plan-run-hint"]', 'Keep this page open');
    }

    public function testThePeopleSaveOfAPlansBoardLeavesTheImportToThePlan(): void
    {
        $plan = $this->preparedPlan([self::LIST], options: ['peopleFirst' => true]);
        $this->plans()->start($plan, $plan->getVersion(), $this->admin);
        $this->runner()->runSlice($plan->getId(), 60);
        $plan  = $this->fresh($plan);
        $board = $plan->getReport()['people_board'] ?? null;
        self::assertSame(ImportPlanStatus::Paused, $plan->getStatus());
        self::assertTrue(is_string($board) && $board !== '');
        self::assertTrue($this->store()->boardInActivePlan($board));
        self::assertSame(0, $this->em->getRepository(TaskSyncRun::class)->count([]));

        $this->login($this->admin);
        $this->client->request('POST', '/tools/task-board/board/' . $board . '/connection/people/save', ['task_board_sync_people' => ['_token' => PredictableCsrfTokenManager::value('task_board_connection_people')]]);
        self::assertResponseRedirects();
        self::assertStringStartsWith('/tools/task-board/board/' . $board . '/connection/people', (string) $this->client->getResponse()->headers->get('Location'), 'back to the People page, no import started');
        self::assertSame(0, $this->em->getRepository(TaskSyncRun::class)->count([]), 'the plan imports the board, not the People page');

        // Once the plan is over the board is no longer a plan's.
        $this->plans()->cancel($this->fresh($plan));
        self::assertFalse($this->store()->boardInActivePlan($board));
    }

    private function treePlan(): TaskSyncImportPlan
    {
        $plan = $this->plans()->draft(null, $this->admin, 'clickup');
        $this->plans()->chooseConnection($plan, $plan->getVersion(), $this->plans()->connections($plan, $this->admin)[0]);
        $this->plans()->chooseWorkspace($plan, $plan->getVersion(), 'w:1', $this->admin);

        return $this->fresh($plan);
    }

    /**
     * @return array<string, mixed>
     */
    private function level(TaskSyncImportPlan $plan, string $open, string $opened = '', ?string $token = 'task_board_import_plan_tree'): array
    {
        $form = ['version' => (string) $this->fresh($plan)->getVersion(), 'opened' => $opened];
        if ($token !== null) {
            $form['_token'] = PredictableCsrfTokenManager::value($token);
        }

        return [
            'open'                                       => $open,
            TaskSyncImportPlanController::FRAGMENT_FIELD => TaskSyncImportPlanController::FRAGMENT_LEVEL,
            'task_board_import_plan'                     => $form,
        ];
    }
}
