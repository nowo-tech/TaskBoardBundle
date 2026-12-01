<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Question;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\PrivateEntityManagerPass;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Since 3.11.1 (audit ZGN-L2): with `events.after_host_commit`, the question events and the eraser's TASK_ERASED wait for
 * the application's commit like every other change event, so a rolled-back write is never announced (the realtime
 * collector publishes what it collected when a message fails).
 */
final class QuestionEventsAfterHostCommitTest extends QuestionTestCase
{
    /** @var list<string> */
    private array $erased = [];

    protected function setUp(): void
    {
        self::$taskBoardConfig = ['task_questions' => ['enabled' => true], 'events' => ['after_host_commit' => true]];
        parent::setUp();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_ERASED, function (): void {
            $this->erased[] = TaskBoardEvents::TASK_ERASED;
        });
    }

    public function testARolledBackQuestionAndErasureAreNotAnnounced(): void
    {
        $held       = PrivateEntityManagerPass::supportsRollbackMiddleware();
        $connection = $this->hostManager()->getConnection();
        $eraser     = self::getContainer()->get(TaskBoardEraser::class);
        self::assertInstanceOf(TaskBoardEraser::class, $eraser);

        $connection->beginTransaction();
        $this->ask();
        $eraser->eraseTask($this->task($this->roadmap, 'Erased'), $this->owner);
        self::assertSame($held ? [] : ['nowo_task_board.task_question_asked'], $this->eventNames(), 'held while the application\'s transaction is open');
        $connection->rollBack();
        $this->em->clear();

        // The next write outside a transaction is an idle point: nothing of the rolled-back transaction comes out.
        $task = $this->em->find(Task::class, $this->task->getId());
        self::assertInstanceOf(Task::class, $task);
        $this->ask($task);
        self::assertSame($held ? ['nowo_task_board.task_question_asked'] : ['nowo_task_board.task_question_asked', 'nowo_task_board.task_question_asked'], $this->eventNames());
        self::assertSame($held ? [] : [TaskBoardEvents::TASK_ERASED], $this->erased);
    }

    private function hostManager(): EntityManagerInterface
    {
        $host = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $host);

        return $host;
    }
}
