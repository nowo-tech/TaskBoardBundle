<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\ClientApi\TaskClientInput;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function is_array;
use function str_repeat;

/**
 * Since 3.30.0 (Beacon Desktop spec 318 FR-005, Q-DS-1..6): `descriptionSource` in the task detail — the stored Markdown,
 * byte for byte, only for a caller with the write level who may edit the task; `null` for everyone else; never on a card
 * or list; the detail's `revision` still guards the PATCH; `no-store, private` on every answer that carries it.
 */
final class ClientApiDescriptionSourceTest extends ClientApiTestCase
{
    /** CRLF, tabs, trailing spaces, a zero-width space, a reference and a file this reader cannot resolve. */
    private const SOURCE = "# Plan\r\n\r\n  See #[secret](issue:99) and ![shot](beacon-file:f9)\u{200B}  \n\n- [ ] todo\t\n\n```\n#[t](issue:42)\n```\n ";

    private TaskBoard $roadmap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roadmap = $this->board('Roadmap', tenantKey: 'tenant-a');
    }

    public function testTheMeFeaturesAnnounceTheKey(): void
    {
        $this->call('GET', '/me');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->json()['features']['descriptionSource']);
    }

    public function testAnEditorGetsTheStoredSourceByteForByteAndTheAnswerIsNeverCached(): void
    {
        $task = $this->task($this->roadmap, 'Source');
        $this->edit($task, static fn (Task $task): Task => $task->setDescription(self::SOURCE));

        $this->call('GET', '/tasks/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        $detail = $this->json()['task'];
        self::assertTrue($detail['permissions']['canEdit']);
        self::assertSame(self::SOURCE, $detail['descriptionSource']);
        // tokens/1 still hides what this reader cannot resolve.
        self::assertSame(['type' => 'reference', 'visible' => false, 'text' => 'Content not visible'], $detail['description']['blocks'][1]['tokens'][1]);
    }

    public function testATaskWithoutDescriptionIsAnEmptyString(): void
    {
        $task = $this->task($this->roadmap, 'Empty');

        $this->call('GET', '/tasks/' . $task->getId());
        self::assertSame('', $this->json()['task']['descriptionSource']);
    }

    public function testAReadOnlyTokenGetsNull(): void
    {
        $task = $this->task($this->roadmap, 'Read only');
        $this->edit($task, static fn (Task $task): Task => $task->setDescription(self::SOURCE));
        $this->clientToken([TaskClientPrincipal::SCOPE_READ]);

        $this->call('GET', '/tasks/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('descriptionSource', $this->json()['task']);
        self::assertNull($this->json()['task']['descriptionSource']);
        self::assertFalse($this->json()['task']['permissions']['canEdit']);
    }

    public function testAWriteTokenWithoutCanEditTaskGetsNull(): void
    {
        $task = $this->task($this->roadmap, 'Locked');
        $this->edit($task, static fn (Task $task): Task => $task->setDescription(self::SOURCE));
        $this->readOnly($task);

        $this->call('GET', '/tasks/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertFalse($this->json()['task']['permissions']['canEdit']);
        self::assertNull($this->json()['task']['descriptionSource']);
    }

    public function testAnArchivedOrLockedTaskGetsNullWhenCanEditIsFalse(): void
    {
        $archived = $this->task($this->roadmap, 'Archived');
        $this->edit($archived, static fn (Task $task): Task => $task->setDescription(self::SOURCE)->archive());

        // Archived alone keeps the edit rule (an editor may still unarchive it through PATCH): the source is there.
        $this->call('GET', '/tasks/' . $archived->getId());
        self::assertTrue($this->json()['task']['archived']);
        self::assertTrue($this->json()['task']['permissions']['canEdit']);
        self::assertSame(self::SOURCE, $this->json()['task']['descriptionSource']);

        // Locked (the host's access listener makes it read-only): canEdit is false, so the source is null.
        $this->readOnly($archived);
        $this->call('GET', '/tasks/' . $archived->getId());
        self::assertFalse($this->json()['task']['permissions']['canEdit']);
        self::assertNull($this->json()['task']['descriptionSource']);
    }

    public function testTheKeyNeverAppearsInLists(): void
    {
        $task  = $this->task($this->roadmap, 'Listed');
        $child = $this->task($this->roadmap, 'Child', 0, $task);
        $owner = $this->em->find(AppUser::class, $this->owner->getId()) ?? $this->owner;
        $this->edit($task, static fn (Task $task): Task => $task->setDescription(self::SOURCE)->addMember(new TaskMember($task, $owner, TaskMemberRole::Assignee)));
        $this->edit($child, static fn (Task $task): Task => $task->setDescription(self::SOURCE));
        $this->edit($task, static fn (Task $task) => (new ReflectionProperty(Task::class, 'updatedAt'))->setValue($task, new DateTimeImmutable('+1 minute')));
        $column = $this->roadmap->getColumns()->first();
        self::assertNotFalse($column);

        foreach ([
            '/boards/' . $this->roadmap->getId() . '/tasks?column=' . $column->getId(),
            '/boards/' . $this->roadmap->getId() . '/tasks',
            '/boards/' . $this->roadmap->getId() . '/tasks?parent=' . $task->getId(),
            '/tasks/' . $task->getId() . '/subtasks',
            '/my-tasks',
            '/changes',
        ] as $path) {
            $this->call('GET', $path);
            self::assertResponseIsSuccessful($path);
            self::assertFalse(self::hasKey($this->json(), 'descriptionSource'), $path);
        }
        // The list view did show the task (the key is missing, not the card).
        $this->call('GET', '/boards/' . $this->roadmap->getId() . '/tasks');
        self::assertNotSame([], $this->json()['tasks']);
    }

    public function testTheRevisionRoundTripStillRefusesAStaleEditAndThePatchAnswerIsNeverCached(): void
    {
        $task = $this->task($this->roadmap, 'Round trip');
        $this->edit($task, static fn (Task $task): Task => $task->setDescription(self::SOURCE));
        $path = '/tasks/' . $task->getId();

        $this->call('GET', $path);
        $read = $this->json()['task'];
        self::assertSame(self::SOURCE, $read['descriptionSource']);

        $edited = $read['descriptionSource'] . "\nMore.";
        $this->call('PATCH', $path, ['description' => $edited], ['HTTP_IF_MATCH' => '"' . $read['revision'] . '"']);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame($edited, $this->json()['task']['descriptionSource']);
        self::assertSame($read['revision'] + 1, $this->json()['task']['revision']);

        // An edit based on the source read before is stale: 409, nothing written.
        $this->call('PATCH', $path, ['description' => self::SOURCE . 'Lost'], ['HTTP_IF_MATCH' => '"' . $read['revision'] . '"']);
        $this->assertError(409, 'conflict');
        $this->call('GET', $path);
        self::assertSame($edited, $this->json()['task']['descriptionSource']);
    }

    public function testAStoredTextLongerThanAPatchAcceptsIsNull(): void
    {
        if ($this->em->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::markTestSkipped('A MySQL/MariaDB TEXT column holds at most 65 535 bytes: never longer than DESCRIPTION_MAX.');
        }
        $task = $this->task($this->roadmap, 'Long');
        $this->edit($task, static fn (Task $task): Task => $task->setDescription(str_repeat('a', TaskClientInput::DESCRIPTION_MAX + 1)));

        $this->call('GET', '/tasks/' . $task->getId());
        self::assertTrue($this->json()['task']['permissions']['canEdit']);
        self::assertNull($this->json()['task']['descriptionSource']);

        $this->edit($task, static fn (Task $task): Task => $task->setDescription(str_repeat('é', TaskClientInput::DESCRIPTION_MAX)));
        $this->call('GET', '/tasks/' . $task->getId());
        self::assertSame(str_repeat('é', TaskClientInput::DESCRIPTION_MAX), $this->json()['task']['descriptionSource']);
    }

    /** The host's access listener grants the task read-only (a locked task: visible, not editable). */
    private function readOnly(Task $task): void
    {
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $id = $task->getId();
        $events->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use ($id): void {
            if ($event->getTaskId() === $id) {
                $event->grant();
                $event->markReadOnly();
            }
        });
    }

    /**
     * @param callable(Task): mixed $change
     */
    private function edit(Task $task, callable $change): void
    {
        $fresh = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $fresh);
        $change($fresh);
        $this->em->flush();
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function hasKey(array $data, string $key): bool
    {
        if (array_key_exists($key, $data)) {
            return true;
        }
        foreach ($data as $value) {
            if (is_array($value) && self::hasKey($value, $key)) {
                return true;
            }
        }

        return false;
    }
}
