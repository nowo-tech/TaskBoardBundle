<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskApiWriteEvent;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiAuditRecorder;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;

use function array_map;
use function array_values;
use function end;
use function usort;

/**
 * Since 3.10.0 (Beacon request 2026-12-01, `api.machine_may_tighten_humans_only`, default true): an `api` / `mcp` caller
 * may raise a *humans only* gate — on a new column, or false to true on an existing one; a flagged new column may take the
 * completion — and still never lower one (clear, delete, reorder away). `API_WRITE` names `humans_only` when it is set.
 */
final class ApiHumansOnlyTightenTest extends ApiTestCase
{
    private const HUMANS_ONLY = ['err' => 'Only people can move tasks into this status', 'ECODE' => 'STATUS_HUMANS_ONLY'];

    private TaskBoard $board;

    protected function setUp(): void
    {
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $this->board          = $this->board('Flow', ['To do', 'Doing', 'Done'], tenantKey: 'tenant-a');
        $this->issueToken();
        ApiTestHost::$tokens['bt_mcp'] = ['channel' => TaskApiPrincipal::CHANNEL_MCP] + ApiTestHost::$tokens[self::TOKEN];
    }

    public function testAMachineMayRaiseAGateButNeverLowerIt(): void
    {
        foreach ([self::TOKEN, 'bt_mcp'] as $index => $token) {
            $column = $index === 0 ? 'To do' : 'Doing';
            $this->send('PUT', $this->path($column), ['humans_only' => true], [], $token);
            self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
            self::assertSame(['humans_only'], $this->lastWrite()->changedFields);
            $this->send('PUT', $this->path($column), ['humans_only' => false], [], $token);
            self::assertResponseStatusCodeSame(403);
            self::assertSame(self::HUMANS_ONLY, $this->json());
        }
        // Sending the current value changes nothing and names nothing.
        $this->send('PUT', $this->path('Doing'), ['humans_only' => true, 'color' => '#00aa00'], [], 'bt_mcp');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->lastWrite()->changedFields);
        // Deleting a flagged column still lowers the gate: refused.
        $this->send('DELETE', $this->path('Doing'), null, [], 'bt_mcp');
        self::assertSame(self::HUMANS_ONLY, $this->json());

        $this->em->clear();
        self::assertSame([true, true, false], $this->flags());
    }

    public function testANewFlaggedColumnMayTakeTheCompletionOfAnUntypedBoard(): void
    {
        $path = '/api/tasks/v2/list/' . $this->board->getId() . '/status';
        $this->send('POST', $path, ['status' => 'Approved', 'humans_only' => true], [], 'bt_mcp');
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame(['humans_only'], $this->lastWrite()->changedFields);
        // The flagged last column keeps the completion: a plain column after it is refused, a flagged one is not.
        $this->send('POST', $path, ['status' => 'Shipped'], [], 'bt_mcp');
        self::assertSame(self::HUMANS_ONLY, $this->json());
        $this->send('POST', $path, ['status' => 'Archived', 'humans_only' => true], [], 'bt_mcp');
        self::assertResponseIsSuccessful();
        $this->send('POST', $path, ['status' => 'Plain', 'humans_only' => false], [], 'bt_mcp');
        self::assertSame(self::HUMANS_ONLY, $this->json());

        $this->em->clear();
        self::assertSame([false, false, false, true, true], $this->flags());
        $fresh = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $fresh);
        $ids = array_map(static fn (BoardColumn $column): string => $column->getId(), $this->ordered($fresh));
        // Reordering the flagged last column away from the end is still refused.
        $this->send('PUT', $path . '/order', ['order' => [$ids[4], $ids[0], $ids[1], $ids[2], $ids[3]]], [], 'bt_mcp');
        self::assertSame(self::HUMANS_ONLY, $this->json());
    }

    private function lastWrite(): TaskApiWriteEvent
    {
        $audit = self::getContainer()->get('app.api_audit');
        self::assertInstanceOf(ApiAuditRecorder::class, $audit);
        $events = $audit->events;
        $last   = end($events);
        self::assertInstanceOf(TaskApiWriteEvent::class, $last);

        return $last;
    }

    /**
     * @return list<bool>
     */
    private function flags(): array
    {
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);

        return array_map(static fn (BoardColumn $column): bool => $column->isHumansOnly(), $this->ordered($board));
    }

    /**
     * @return list<BoardColumn>
     */
    private function ordered(TaskBoard $board): array
    {
        $columns = array_values($board->getColumns()->toArray());
        usort($columns, static fn (BoardColumn $a, BoardColumn $b): int => $a->getPosition() <=> $b->getPosition());

        return $columns;
    }

    private function path(string $name): string
    {
        $board = $this->em->find(TaskBoard::class, $this->board->getId()) ?? $this->board;
        foreach ($board->getColumns() as $column) {
            if ($column->getName() === $name) {
                return '/api/tasks/v2/list/' . $this->board->getId() . '/status/' . $column->getId();
            }
        }
        self::fail('No column ' . $name);
    }
}
