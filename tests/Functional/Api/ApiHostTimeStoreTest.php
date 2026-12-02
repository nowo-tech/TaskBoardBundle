<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use Nowo\TaskBoardBundle\Api\Hook\ManualTaskApiTimeEntries;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Exception\TaskTimeLogRefusedException;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTimeHostStore;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): `ManualTaskApiTimeEntries::log()` with `time_entries.host_store` writes into the
 * host's store (the answer carries its id, no bundle row); each refusal code maps to 409 / 422 with the code as `reason`.
 */
final class ApiHostTimeStoreTest extends ApiTestCase
{
    protected function setUp(): void
    {
        self::$api = ['host_decides_access' => true, 'hooks' => [
            'authenticator' => 'app.api_host',
            'rate_limiter'  => 'app.api_host',
            'plan_gate'     => 'app.api_host',
            'workspace'     => 'app.api_host',
            'users'         => 'app.api_host',
            'time_entries'  => ManualTaskApiTimeEntries::class,
        ]];
        self::$hostConfig = ['time_entries' => ['host_store' => 'app.time_host_store']];
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        ScriptedTimeHostStore::reset();
    }

    protected function tearDown(): void
    {
        ScriptedTimeHostStore::reset();
        parent::tearDown();
    }

    public function testALogGoesIntoTheHostStore(): void
    {
        $task = $this->task($this->board(tenantKey: 'tenant-a'), 'Timed');
        $this->issueToken(TaskApiLevel::MyTasks);

        $this->send('POST', '/api/tasks/v2/team/team-1/time_entries', ['tid' => $task->getId(), 'start' => 1790000000000, 'duration' => 5400000, 'description' => ' Deep work ', 'billable' => true]);
        self::assertResponseIsSuccessful();
        $data = $this->json()['data'];
        self::assertSame(['host-1', '5400000', 'Deep work', true], [$data['id'], $data['duration'], $data['description'], $data['billable']]);
        self::assertCount(1, ScriptedTimeHostStore::$logged);
        self::assertSame([90, 'Deep work', true], [ScriptedTimeHostStore::$logged[0]['minutes'], ScriptedTimeHostStore::$logged[0]['note'], ScriptedTimeHostStore::$logged[0]['billable']]);
        self::assertSame(0, $this->em->getRepository(TaskTimeEntry::class)->count([]), 'no bundle row');

        $this->send('POST', '/api/tasks/v2/team/team-1/time_entries', ['tid' => $task->getId(), 'start' => 1790000000000, 'duration' => 60000, 'description' => '   ']);
        self::assertResponseIsSuccessful();
        self::assertSame('', $this->json()['data']['description'] ?? '', 'a blank note is none');
        self::assertNull(ScriptedTimeHostStore::$logged[1]['note']);
    }

    public function testEachRefusalCodeMapsToItsStatus(): void
    {
        $task = $this->task($this->board(tenantKey: 'tenant-a'), 'Timed');
        $this->issueToken(TaskApiLevel::MyTasks);
        $expected = [
            TaskTimeLogRefusedException::PERIOD_LOCKED    => [409, 'TIME_004'],
            TaskTimeLogRefusedException::PERIOD_SUBMITTED => [409, 'TIME_004'],
            TaskTimeLogRefusedException::OVERLAP          => [409, 'TIME_005'],
            TaskTimeLogRefusedException::NOT_TRACKABLE    => [422, 'TIME_006'],
            TaskTimeLogRefusedException::TOO_OLD          => [422, 'TIME_006'],
            TaskTimeLogRefusedException::FUTURE           => [422, 'TIME_006'],
            TaskTimeLogRefusedException::TOO_LONG         => [422, 'TIME_006'],
            TaskTimeLogRefusedException::INVALID          => [422, 'TIME_006'],
        ];
        foreach ($expected as $code => [$status, $ecode]) {
            ScriptedTimeHostStore::$refuse = $code;
            $this->send('POST', '/api/tasks/v2/team/team-1/time_entries', ['tid' => $task->getId(), 'start' => 1790000000000, 'duration' => 60000]);
            self::assertResponseStatusCodeSame($status);
            self::assertSame([$ecode, $code], [$this->json()['ECODE'] ?? null, $this->json()['reason'] ?? null], $code);
        }
        self::assertSame([], ScriptedTimeHostStore::$logged);
    }
}
