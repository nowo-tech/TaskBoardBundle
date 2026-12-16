<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Since 3.22.0: a reader of a host that turned `comments.readers_can_comment` off (and who only reads the board) may not
 * vote: `403 forbidden`, no vote stored, `permissions.canVote` false.
 */
final class ClientApiVoteReadersTest extends ClientApiTestCase
{
    private TaskBoard $board;

    private Task $task;

    protected function setUp(): void
    {
        self::$hostConfig = ['comments' => ['readers_can_comment' => false]];
        parent::setUp();
        $this->board = $this->board('Feedback', tenantKey: 'tenant-a');
        $this->board->setVotesEnabled(true);
        $this->em->flush();
        $this->task = $this->task($this->board, 'Dark mode');
    }

    public function testAReaderWhoMayNotCommentMayNotVote(): void
    {
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $events->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_VIEW) {
                $event->grant();
                $event->markReadOnly();
            } else {
                $event->deny();
            }
        });

        $this->call('PUT', '/tasks/' . $this->task->getId() . '/vote');
        $this->assertError(403, 'forbidden');
        self::assertSame(['ok' => false, 'error' => 'forbidden', 'request_id' => null], $this->json());
        $this->call('DELETE', '/tasks/' . $this->task->getId() . '/vote');
        $this->assertError(403, 'forbidden');
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));

        $this->call('GET', '/tasks/' . $this->task->getId());
        self::assertResponseIsSuccessful();
        self::assertFalse($this->json()['task']['permissions']['canVote']);
    }
}
