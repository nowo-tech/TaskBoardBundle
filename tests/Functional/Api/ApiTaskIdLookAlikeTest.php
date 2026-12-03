<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;

use function strtoupper;

/**
 * Since 3.17.0 (audit ZHX-I1, REQ-SEC-006): every `/v2/task/{id}` route compares the id exactly — an upper-cased alias of
 * a task id, which a case-insensitive collation (MySQL, MariaDB) would match, is `404` like an unknown id, and nothing is
 * written. Runs on every database of the matrix.
 */
final class ApiTaskIdLookAlikeTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $this->issueToken();
    }

    public function testAnUpperCasedAliasIsNotFound(): void
    {
        $task  = $this->task($this->board('Roadmap', tenantKey: 'tenant-a'), 'Exact');
        $alias = strtoupper($task->getId());
        self::assertNotSame($task->getId(), $alias);

        $this->get('/api/tasks/v2/task/' . $alias);
        $this->assertRefused(404, 'ACCESS_001');
        $this->send('PUT', '/api/tasks/v2/task/' . $alias, ['name' => 'Renamed']);
        $this->assertRefused(404, 'ACCESS_001');
        $this->send('POST', '/api/tasks/v2/task/' . $alias . '/comment', ['comment_text' => 'Hello']);
        $this->assertRefused(404, 'ACCESS_001');
        $this->send('DELETE', '/api/tasks/v2/task/' . $alias);
        $this->assertRefused(404, 'ACCESS_001');

        $this->get('/api/tasks/v2/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        self::assertSame('Exact', $this->json()['name']);
    }
}
