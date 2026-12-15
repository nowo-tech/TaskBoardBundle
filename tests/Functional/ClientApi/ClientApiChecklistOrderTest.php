<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;

use function array_column;
use function strcmp;
use function usort;

/**
 * Since 3.20.0 (Beacon 2026-12-14): checklist items (and subtasks) that share a position — a checked item moves to the
 * done column's next free position, so siblings can tie — keep one order everywhere: position, then created_at, then id.
 */
final class ClientApiChecklistOrderTest extends ClientApiTestCase
{
    public function testTiedPositionsAreOrderedByCreationThenId(): void
    {
        $board  = $this->board('Roadmap', tenantKey: 'tenant-a');
        $parent = $this->task($board, 'Launch');
        $items  = [];
        foreach (['Late' => '2026-01-01 11:00', 'Early one' => '2026-01-01 10:00', 'Early two' => '2026-01-01 10:00', 'First' => '2026-01-01 12:00'] as $title => $at) {
            $item = $this->task($board, $title, 0, $parent, $title === 'First' ? -1 : 0);
            $item->setTags(['checklist:Launch'])->importCreatedAt(new DateTimeImmutable($at));
            $items[$title] = $item;
        }
        $this->em->flush();
        $early = [$items['Early one'], $items['Early two']];
        usort($early, static fn (Task $a, Task $b): int => strcmp($a->getId(), $b->getId()));
        $expected = ['First', $early[0]->getTitle(), $early[1]->getTitle(), 'Late'];

        $this->call('GET', '/tasks/' . $parent->getId());
        self::assertResponseIsSuccessful();
        self::assertSame($expected, array_column($this->json()['task']['checklists'][0]['items'], 'title'));
        $this->call('GET', '/tasks/' . $parent->getId() . '/subtasks');
        self::assertSame($expected, array_column($this->json()['tasks'], 'title'));
        // Paged two by two, the keyset (position, created_at, id) walks the ties without a gap or a repeat.
        $this->call('GET', '/tasks/' . $parent->getId() . '/subtasks?limit=2');
        $first  = array_column($this->json()['tasks'], 'title');
        $cursor = $this->json()['nextCursor'];
        self::assertIsString($cursor);
        $this->call('GET', '/tasks/' . $parent->getId() . '/subtasks?limit=2&cursor=' . $cursor);
        self::assertSame($expected, [...$first, ...array_column($this->json()['tasks'], 'title')]);
        self::assertNull($this->json()['nextCursor']);

        // The entity's children (the task page and panel) in the same order.
        $this->em->clear();
        $fresh = $this->em->find(Task::class, $parent->getId());
        self::assertInstanceOf(Task::class, $fresh);
        self::assertSame($expected, $fresh->getSubtasks()->map(static fn (Task $task): string => $task->getTitle())->getValues());
    }
}
