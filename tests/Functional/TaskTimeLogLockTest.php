<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Service\TaskTimePeriodLockInterface;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeBillable;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeHostStore;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): without a host store *Log time* keeps the bundle's own entries, now refused in a
 * locked or submitted period ({@see TaskTimePeriodLockInterface}), as void and billable.
 */
final class TaskTimeLogLockTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board/';

    protected function setUp(): void
    {
        parent::setUp();
        ScriptedTimeBillable::reset();
        ScriptedTimeHostStore::reset();
    }

    protected function tearDown(): void
    {
        ScriptedTimeBillable::reset();
        parent::tearDown();
    }

    public function testALockedDayIsRefusedAndAnOpenDayLogged(): void
    {
        $task   = $this->task($this->board(), 'Work');
        $taskId = $task->getId();
        $this->login($this->owner);
        ScriptedTimeBillable::$lockedDays = ['2026-11-04'];

        $this->post($taskId, '2026-11-04');
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertStringContainsString('This time can no longer be logged: its period is locked.', (string) $this->client->getResponse()->getContent());
        $this->post($taskId, '2026-11-04', ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(TaskTimeEntry::class)->count([]), 'nothing written in a locked period');

        $this->post($taskId, '2026-11-05');
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertSame(25, $this->em->find(Task::class, $taskId)?->getLoggedMinutes(), 'an open day is logged as before');
        self::assertSame([], ScriptedTimeHostStore::$logged, 'no host store configured');
    }

    /**
     * @param array<string, string> $server
     */
    private function post(string $taskId, string $day, array $server = []): void
    {
        $this->client->request('POST', self::BASE . 'task/' . $taskId . '/time', ['task_time_entry' => ['minutes' => '25', 'loggedAt' => $day, 'note' => '', '_token' => PredictableCsrfTokenManager::value('task_time_entry')]], server: $server);
    }
}
