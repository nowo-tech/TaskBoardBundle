<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use function array_column;

/**
 * Since 3.20.0: without `client_api.web_url_resolver` the `webUrl` is the bundle's own board or task page — over https
 * only (an http page gives null).
 */
final class ClientApiWebUrlDefaultTest extends ClientApiTestCase
{
    public function testTheBundlesOwnPagesOverHttpsOnly(): void
    {
        $board = $this->board('Roadmap', tenantKey: 'tenant-a');
        $task  = $this->task($board, 'Linked');

        $this->call('GET', '/tasks/' . $task->getId(), headers: ['HTTPS' => 'on']);
        self::assertSame('https://localhost/tools/task-board/task/' . $task->getId(), $this->json()['task']['webUrl']);
        $this->call('GET', '/boards', headers: ['HTTPS' => 'on']);
        self::assertSame(['https://localhost/tools/task-board/board/' . $board->getId()], array_column($this->json()['boards'], 'webUrl'));

        // A relative request URI is resolved against the previous one (https): start a fresh history for plain http.
        $this->client->getHistory()->clear();
        $this->call('GET', '/tasks/' . $task->getId());
        self::assertNull($this->json()['task']['webUrl']);
    }
}
