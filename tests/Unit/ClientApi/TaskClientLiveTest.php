<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\ClientApi;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\Api\TaskApiLevel;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiWhere;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskClientRealtimeInterface;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\ClientApi\TaskClientApiException;
use Nowo\TaskBoardBundle\ClientApi\TaskClientCall;
use Nowo\TaskBoardBundle\ClientApi\TaskClientLive;
use Nowo\TaskBoardBundle\ClientApi\TaskClientReader;
use Nowo\TaskBoardBundle\Tests\Stub\RecordingLogger;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

/**
 * Since 3.10.0: a public id that cannot stand in a topic is a host error, and the realtime port is never asked.
 */
final class TaskClientLiveTest extends TestCase
{
    public function testAnUnfitPublicIdIsAHostError(): void
    {
        $users = $this->createStub(TaskApiUsersInterface::class);
        $users->method('apiId')->willReturn('a/b');
        $realtime = $this->createMock(TaskClientRealtimeInterface::class);
        $realtime->expects(self::never())->method('subscription');
        $logger = new RecordingLogger();
        $reader = (new ReflectionClass(TaskClientReader::class))->newInstanceWithoutConstructor();
        $live   = new TaskClientLive($reader, $users, $realtime, null, $logger);
        $user   = new stdClass();
        $call   = new TaskClientCall(new TaskClientPrincipal($user, [TaskClientPrincipal::SCOPE_READ], 't', 'Desk'), new TaskApiPrincipal($user, TaskApiLevel::Read, TaskApiWhere::limitedTo(['a'], []), 't', 'Desk'), 'personal');

        try {
            $live->realtime($call);
            self::fail('Expected a refusal');
        } catch (TaskClientApiException $refusal) {
            self::assertSame([500, 'server_error'], [$refusal->status, $refusal->error]);
        }
        self::assertStringContainsString('apiId()', $logger->lines()[0]);
        self::assertTrue($live->hasRealtime());
        self::assertFalse($live->hasFiles());
    }
}
