<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\TaskBoardWebUrls;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ClientApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;

/**
 * Since 3.20.0 (Beacon Desktop): `webUrl` of boards, tasks and comments from the host's resolver
 * (`client_api.web_url_resolver`), null when the reader may not open the page, when the resolver fails or answers a URL
 * that is not a safe https one.
 */
final class ClientApiWebUrlTest extends ClientApiTestCase
{
    protected const CLIENT_CONFIG = parent::CLIENT_CONFIG + ['web_url_resolver' => 'app.client_host'];

    private TaskBoard $roadmap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roadmap = $this->board('Roadmap', tenantKey: 'tenant-a');
    }

    public function testBoardsTasksAndCommentsCarryTheHostsUrl(): void
    {
        $task                       = $this->task($this->roadmap, 'Linked');
        $board                      = $this->roadmap->getId();
        ClientApiTestHost::$webUrls = [
            'board:' . $board        => 'https://app.example/b/' . $board,
            'task:' . $task->getId() => 'https://app.example/t/' . $task->getId() . '#old',
        ];
        $comment = new TaskComment($this->em->find(Task::class, $task->getId()) ?? $task, $this->em->find(AppUser::class, $this->owner->getId()), 'Hi', [], new DateTimeImmutable('2026-01-01 10:00:00'));
        $this->em->persist($comment);
        $this->em->flush();

        $this->call('GET', '/boards');
        self::assertSame(['https://app.example/b/' . $board], array_column($this->json()['boards'], 'webUrl'));
        $this->call('GET', '/boards/' . $board);
        self::assertSame('https://app.example/b/' . $board, $this->json()['board']['webUrl']);
        $this->call('GET', '/boards/' . $board . '/tasks');
        self::assertSame(['https://app.example/t/' . $task->getId() . '#old'], array_column($this->json()['tasks'], 'webUrl'));
        $this->call('GET', '/tasks/' . $task->getId());
        self::assertSame('https://app.example/t/' . $task->getId() . '#old', $this->json()['task']['webUrl']);
        $this->call('GET', '/tasks/' . $task->getId() . '/comments');
        self::assertSame(['https://app.example/t/' . $task->getId() . '#' . TaskBoardWebUrlTarget::commentAnchor($comment->getId())], array_column($this->json()['comments'], 'webUrl'));

        $target = ClientApiTestHost::$webUrlTargets[0];
        self::assertSame([TaskBoardWebUrlTarget::BOARD, 'uuid-' . $this->owner->getId(), $board, 'tenant-a', null, 'personal'], [$target->type, $target->viewerPublicId, $target->boardId, $target->tenantKey, $target->taskId, $target->contextKey]);
    }

    /** The API answers 404 for both; the service itself refuses them (a comment's task URL is the task's). */
    public function testNoUrlForWhatTheReaderMayNotOpen(): void
    {
        $task                       = $this->task($this->roadmap, 'Hidden from the web');
        ClientApiTestHost::$webUrls = ['board:' . $this->roadmap->getId() => 'https://app.example/b', 'task:' . $task->getId() => 'https://app.example/t'];
        $owner                      = $this->em->find(AppUser::class, $this->owner->getId()) ?? $this->owner;
        $board                      = $this->em->find(TaskBoard::class, $this->roadmap->getId()) ?? $this->roadmap;
        $fresh                      = $this->em->find(Task::class, $task->getId()) ?? $task;
        self::assertSame('https://app.example/b', $this->webUrls()->board($owner, $board, 'personal'));
        self::assertSame('https://app.example/t', $this->webUrls()->task($owner, $fresh));

        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $events->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static fn (BoardAccessCheckEvent $event) => $event->deny());
        $events->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, static fn (TaskAccessCheckEvent $event) => $event->deny());
        self::assertNull($this->webUrls()->board($owner, $board));
        self::assertNull($this->webUrls()->task($owner, $fresh));
        self::assertNull(TaskBoardWebUrls::comment(null, 'c1'));
    }

    public function testAFailingResolverOrAnUnsafeUrlGivesNull(): void
    {
        $task                       = $this->task($this->roadmap, 'Unsafe');
        $other                      = $this->task($this->roadmap, 'Failing');
        ClientApiTestHost::$webUrls = [
            'board:' . $this->roadmap->getId() => 'http://app.example/b',
            'task:' . $task->getId()           => 'https://user@app.example/t',
            'task:' . $other->getId()          => 'throw',
        ];

        $this->call('GET', '/boards/' . $this->roadmap->getId());
        self::assertResponseIsSuccessful();
        self::assertNull($this->json()['board']['webUrl']);
        $this->call('GET', '/tasks/' . $task->getId());
        self::assertNull($this->json()['task']['webUrl']);
        $this->call('GET', '/tasks/' . $other->getId());
        self::assertResponseIsSuccessful();
        self::assertNull($this->json()['task']['webUrl']);
        $this->call('GET', '/tasks/' . $other->getId() . '/comments');
        self::assertSame([], $this->json()['comments']);
    }

    private function webUrls(): TaskBoardWebUrls
    {
        $service = self::getContainer()->get(TaskBoardWebUrls::class);
        self::assertInstanceOf(TaskBoardWebUrls::class, $service);

        return $service;
    }
}
