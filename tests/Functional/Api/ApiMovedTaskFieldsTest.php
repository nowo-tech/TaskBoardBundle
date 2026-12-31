<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Api\TaskApiWhere;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Move\TaskMovePlanner;
use Nowo\TaskBoardBundle\Move\TaskMover;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;

use function array_column;

/**
 * Since 3.35.0: a task moved to a board of another tenant answers with the fields of the new board, and nowhere with a
 * value the move dropped.
 */
final class ApiMovedTaskFieldsTest extends ApiTestCase
{
    public function testAMovedTaskAnswersWithTheFieldsOfItsBoardOnly(): void
    {
        ApiTestHost::$tenants = ['tenant-a', 'tenant-b'];
        $fields               = self::getContainer()->get(TaskCustomFieldManager::class);
        $planner              = self::getContainer()->get(TaskMovePlanner::class);
        $mover                = self::getContainer()->get(TaskMover::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        self::assertInstanceOf(TaskMovePlanner::class, $planner);
        self::assertInstanceOf(TaskMover::class, $mover);
        $source = $this->board('Source', tenantKey: 'tenant-a');
        $target = $this->board('Target', tenantKey: 'tenant-b');
        $task   = $this->task($source, 'Moved');
        $fields->setField($task, $fields->define($this->owner, null, 'tenant-a', 'Team', CustomFieldType::Text)->getId(), 'carried', $this->owner);
        $fields->setField($task, $fields->define($this->owner, null, 'tenant-a', 'Budget', CustomFieldType::Text)->getId(), 'dropped-shared', $this->owner);
        $fields->define($this->owner, null, 'tenant-b', 'Team', CustomFieldType::Text);
        $mover->move($task, $target, [], $planner->plan($task, $target)->fingerprint, $this->owner);
        $this->em->clear();

        $this->issueToken(TaskApiLevel::Full, TaskApiWhere::limitedTo(['tenant-b'], []));
        foreach (['/api/tasks/v2/task/' . $task->getId(), '/api/tasks/v2/list/' . $target->getId() . '/task'] as $path) {
            $this->get($path);
            self::assertResponseIsSuccessful();
            $shown = $this->json();
            $shown = $shown['tasks'][0] ?? $shown;
            self::assertSame(['Team' => 'carried'], array_column($shown['custom_fields'], 'value', 'name'));
            $body = (string) $this->client->getResponse()->getContent();
            self::assertStringNotContainsString('dropped-', $body);
            self::assertStringNotContainsString('Budget', $body);
        }
    }
}
