<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync\Plan;

use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;

/**
 * Since 3.25.1: the import plan's tree uses its own `nowo-task-browse-tree__*` classes. The tree-fold of the list and
 * gantt views owns `nowo-task-tree__toggle` (a fixed 1.5rem square), and a text button sharing it collapsed into a column.
 */
final class ImportPlanBrowseTreeClassesTest extends ImportPlanTestCase
{
    private const BASE = '/tools/task-board/import-plans/';

    public function testEveryToggleOfTheTreeStepIsABrowseTreeToggle(): void
    {
        $this->provider->addContainer(new RemoteContainer('s:2', 'Space 2', ContainerType::Space, 'w:1', false, true));
        $plan = $this->plans()->draft(null, $this->admin, 'clickup');
        $this->plans()->chooseConnection($plan, $plan->getVersion(), $this->plans()->connections($plan, $this->admin)[0]);
        $this->plans()->chooseWorkspace($plan, $plan->getVersion(), 'w:1', $this->admin);
        $this->login($this->admin);

        $crawler = $this->client->request('GET', self::BASE . $plan->getId());
        self::assertResponseIsSuccessful();
        $toggles = $crawler->filter('[data-testid="nowo-task-plan-node-open"]');
        self::assertCount(2, $toggles, 'one disclosure button per space');
        foreach ($toggles as $toggle) {
            self::assertStringContainsString('nowo-task-browse-tree__toggle', (string) $toggle->getAttribute('class'));
        }
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-plan"] .nowo-task-tree__toggle'));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-plan"] [class*="nowo-task-tree__"]'));
        self::assertGreaterThan(0, $crawler->filter('.nowo-task-browse-tree__group')->count());

        // A level opened by the no-script POST: the nested toggles and groups keep the same block.
        $form    = $toggles->first()->form();
        $crawler = $this->client->submit($form);
        self::assertResponseIsSuccessful();
        foreach ($crawler->filter('[data-testid="nowo-task-plan-node-open"]') as $toggle) {
            self::assertStringContainsString('nowo-task-browse-tree__toggle', (string) $toggle->getAttribute('class'));
        }
        self::assertGreaterThan(0, $crawler->filter('.nowo-task-browse-tree__children .nowo-task-browse-tree__node')->count());
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-plan"] [class*="nowo-task-tree__"]'));
    }
}
