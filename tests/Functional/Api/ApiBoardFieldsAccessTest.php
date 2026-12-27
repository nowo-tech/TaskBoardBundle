<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiReadOperations;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\TaskApiWhere;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncField;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncFieldValue;
use Nowo\TaskBoardBundle\Sync\Field\SyncFieldType;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\Sync\SyncFunctionalTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function array_map;

/**
 * Since 3.32.0: `GET /v2/list/{id}/field` (`TaskApiReadOperations::allBoardFields()`) asks what `GET /v2/list/{id}`
 * asks (`ReadOwn`), so a *My tasks* token reads the field definitions of a board it may open: the native fields of the
 * board's tenant and of that board, then those a provider sync defined on it. Never a task's value, never another
 * board's or another tenant's definitions, and a board out of reach stays 404.
 *
 * Boards: Roadmap (tenant-a, readable), Secret (tenant-a, refused by the host's access decision), Theirs (tenant-b,
 * outside the token's where when it names tenant-a only). The token's person owns no task on any of them.
 */
final class ApiBoardFieldsAccessTest extends ApiTestCase
{
    private TaskBoard $roadmap;

    private TaskBoard $secret;

    private TaskBoard $theirs;

    protected function setUp(): void
    {
        self::$hostConfig = SyncFunctionalTestCase::SYNC_CONFIG;
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a', 'tenant-b'];
        $colleague            = $this->user('colleague@example.com');
        $this->roadmap        = $this->board('Roadmap', tenantKey: 'tenant-a');
        $this->secret         = $this->board('Secret', tenantKey: 'tenant-a');
        $this->theirs         = $this->board('Theirs', tenantKey: 'tenant-b');

        $fields = $this->fields();
        $shared = $fields->define($this->owner, null, 'tenant-a', 'Shared', CustomFieldType::Text);
        $own    = $fields->define($this->owner, $this->roadmap, null, 'Roadmap only', CustomFieldType::Dropdown, [['name' => 'alpha', 'color' => null]]);
        $hidden = $fields->define($this->owner, $this->secret, null, 'Secret board field', CustomFieldType::Text);
        $fields->define($this->owner, $this->theirs, null, 'Their board field', CustomFieldType::Text);
        $fields->define($this->owner, null, 'tenant-b', 'Their tenant field', CustomFieldType::Text);

        // Values on tasks the token's person does not own, on the readable board and on the refused one.
        $onRoadmap = $this->othersTask($this->roadmap, $colleague, 'Colleague task');
        $onSecret  = $this->othersTask($this->secret, $colleague, 'Secret task');
        $fields->setField($onRoadmap, $shared->getId(), 'VALUE-ROADMAP', $this->owner);
        $fields->setField($onRoadmap, $own->getId(), 'alpha', $this->owner);
        $fields->setField($onSecret, $hidden->getId(), 'VALUE-SECRET', $this->owner);

        $now = new DateTimeImmutable('@1790000000');
        $this->synced($this->roadmap, 'cf-1', 'Story points', $onRoadmap, 'SYNCED-VALUE-ROADMAP', $now);
        $this->synced($this->secret, 'cf-2', 'Secret synced', $onSecret, 'SYNCED-VALUE-SECRET', $now);
        $this->em->flush();

        // The host refuses the Secret board to everyone.
        $secretId   = $this->secret->getId();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($secretId): void {
            if ($event->getBoardId() === $secretId) {
                $event->deny();
            }
        });
    }

    public function testAMyTasksTokenReadsTheDefinitionsOfAReadableBoardOnly(): void
    {
        $this->issueToken(TaskApiLevel::MyTasks, TaskApiWhere::limitedTo(['tenant-a'], []));

        $this->get('/api/tasks/v2/list/' . $this->roadmap->getId() . '/field');
        self::assertResponseIsSuccessful();
        self::assertSame(['Shared', 'Roadmap only', 'Story points'], array_column($this->listOf('fields'), 'name'));
        $body = (string) $this->client->getResponse()->getContent();
        foreach (['VALUE-ROADMAP', 'SYNCED-VALUE-ROADMAP', 'Secret', 'Their', '"value"'] as $leak) {
            self::assertStringNotContainsString($leak, $body, 'no task value, no other board, no other tenant');
        }

        // The board the host refuses and the board of another tenant: 404, nothing of them.
        foreach ([$this->secret, $this->theirs] as $board) {
            $this->get('/api/tasks/v2/list/' . $board->getId() . '/field');
            $this->assertRefused(404, 'ACCESS_001');
            $body = (string) $this->client->getResponse()->getContent();
            foreach (['Secret board field', 'Secret synced', 'VALUE-SECRET', 'Their'] as $leak) {
                self::assertStringNotContainsString($leak, $body);
            }
        }
    }

    public function testAWhereLimitedToAnotherBoardKeepsTheBoardOutOfReach(): void
    {
        $this->issueToken(TaskApiLevel::MyTasks, TaskApiWhere::limitedTo([], [$this->secret->getId()]));
        $this->get('/api/tasks/v2/list/' . $this->roadmap->getId() . '/field');
        $this->assertRefused(404, 'ACCESS_001');

        $this->issueToken(TaskApiLevel::MyTasks, TaskApiWhere::limitedTo(['tenant-b'], []));
        $this->get('/api/tasks/v2/list/' . $this->roadmap->getId() . '/field');
        $this->assertRefused(404, 'ACCESS_001');
    }

    public function testEveryLevelGetsTheSameDefinitions(): void
    {
        foreach (TaskApiLevel::cases() as $level) {
            $this->issueToken($level);
            $this->get('/api/tasks/v2/list/' . $this->roadmap->getId() . '/field');
            self::assertResponseIsSuccessful($level->value);
            self::assertSame(['Shared', 'Roadmap only', 'Story points'], array_column($this->listOf('fields'), 'name'), $level->value);
        }
    }

    public function testTheOperationReturnsDefinitionsOnlyForAMyTasksPrincipal(): void
    {
        $reads = self::getContainer()->get(TaskApiReadOperations::class);
        self::assertInstanceOf(TaskApiReadOperations::class, $reads);
        $principal = new TaskApiPrincipal($this->owner, TaskApiLevel::MyTasks, TaskApiWhere::everything(), 'id', 'name');

        $fields = $reads->allBoardFields($principal, $this->roadmap->getId());
        self::assertSame(['Shared', 'Roadmap only'], array_map(static fn (TaskCustomField $field): string => $field->getName(), $fields['native']));
        self::assertSame(['Story points'], array_map(static fn (TaskSyncField $field): string => $field->getName(), $fields['synced']));

        try {
            $reads->allBoardFields($principal, $this->secret->getId());
            self::fail('a refused board');
        } catch (TaskApiRefusal $refusal) {
            self::assertSame([404, 'ACCESS_001'], [$refusal->status, $refusal->ecode]);
        }
    }

    private function othersTask(TaskBoard $board, AppUser $creator, string $title): Task
    {
        $task = new Task(board: $board, title: $title, creator: $creator);
        $this->em->persist($task);
        $this->em->flush();

        return $task;
    }

    private function synced(TaskBoard $board, string $remoteId, string $name, Task $task, string $value, DateTimeImmutable $now): void
    {
        $field = new TaskSyncField($board, 'clickup', $remoteId, $now);
        $field->define($name, SyncFieldType::Text, 'short_text', [], [], 0, $now);
        $this->em->persist($field);
        $this->em->persist(new TaskSyncFieldValue($field, $task, $value, $value, $now));
    }

    private function fields(): TaskCustomFieldManager
    {
        $service = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $service);

        return $service;
    }
}
