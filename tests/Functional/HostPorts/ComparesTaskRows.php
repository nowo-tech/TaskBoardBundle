<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HostPorts;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Enum\TaskSort;
use Nowo\TaskBoardBundle\Service\TaskBoardQueryInterface;
use Nowo\TaskBoardBundle\View\TaskView;
use Nowo\TaskBoardBundle\View\Views;
use PHPUnit\Framework\Assert;

use function array_keys;
use function array_map;
use function array_replace;
use function array_values;
use function get_object_vars;
use function sort;

/**
 * Since 3.34.0 (perf proposal §1.5): the scalar-row path of {@see TaskBoardQueryInterface::findTasks()} and
 * `findTasksByIds()` gives the same {@see TaskView} as the entity path ({@see Views::task()}) on the same rows, in both
 * `database.user_reference` modes: enums, dates, JSON tags (an object in the column too), nulls and the creator id.
 */
trait ComparesTaskRows
{
    /**
     * Three tasks on `$board`: every field set, a subtask with nulls only (no column, creator, description) and an archived
     * one. Returns their ids; the manager is cleared.
     *
     * @return list<string>
     */
    private function rowFixtures(EntityManagerInterface $em, TaskBoard $board, ?object $creator): array
    {
        $full = new Task(
            board: $board,
            title: 'Full',
            creator: $creator,
            column: $board->getColumns()->get(1),
            description: "Body\nwith ünïcode",
            priority: TaskPriority::Urgent,
            estimatedMinutes: 90,
            dueAt: new DateTimeImmutable('2026-12-24 18:30:00'),
            tags: ['zeta', 'alpha'],
            createdAt: new DateTimeImmutable('2026-01-02 03:04:05'),
        );
        $full->setStartAt(new DateTimeImmutable('2026-12-01 08:00:00'));
        $full->setColor('#112233');
        $full->assignNumber(7);
        $full->addTimeSeconds(125);
        $full->markCompleted(new DateTimeImmutable('2026-12-20 10:11:12'));
        $child = new Task(board: $board, title: 'Child', creator: null, parent: $full, priority: TaskPriority::Low, createdAt: new DateTimeImmutable('2026-01-03 00:00:00'));
        $gone  = new Task(board: $board, title: 'Archived', creator: $creator, column: $board->getColumns()->get(0), description: '', createdAt: new DateTimeImmutable('2026-01-04 00:00:00'));
        $gone->archive();
        $em->persist($full);
        $em->persist($child);
        $em->persist($gone);
        $em->flush();
        // A second write: revision 2 on the full task.
        $full->setTitle('Full v2');
        $em->flush();
        // A JSON object in the tags column (a row written by an older version or by hand): both paths list its values.
        $em->getConnection()->executeStatement('UPDATE task_board_tasks SET tags = ? WHERE id = ?', ['{"b":"beta","a":"alpha"}', $gone->getId()]);
        $ids = [$full->getId(), $child->getId(), $gone->getId()];
        $em->clear();

        return $ids;
    }

    /**
     * @param list<string> $ids
     */
    private function assertRowsMatchEntities(EntityManagerInterface $em, TaskBoardQueryInterface $query, string $boardId, array $ids, ?string $creatorId): void
    {
        $expected = [];
        foreach ($ids as $id) {
            $task = $em->find(Task::class, $id);
            Assert::assertInstanceOf(Task::class, $task);
            $expected[$id] = self::flat(Views::task($task));
        }
        $em->clear();
        // Not a vacuous comparison: the fixtures hold every kind of value.
        Assert::assertSame([$creatorId, null, $creatorId], array_map(static fn (array $view): mixed => $view['creatorId'], array_values($expected)));
        Assert::assertSame(["Body\nwith ünïcode", null, ''], array_map(static fn (array $view): mixed => $view['description'], array_values($expected)));
        // The JSON object's values in its stored order (MySQL's JSON type keeps its keys sorted: alpha, beta).
        $tags = array_map(static fn (array $view): mixed => $view['tags'], array_values($expected));
        Assert::assertSame([['alpha', 'zeta'], []], [$tags[0], $tags[1]]);
        Assert::assertContains($tags[2], [['beta', 'alpha'], ['alpha', 'beta']]);

        $byIds = $query->findTasksByIds($ids);
        Assert::assertSame(array_map(self::flat(...), $byIds), array_values($expected));

        $page = $query->findTasks(TaskCriteria::forBoards([$boardId])->withArchived(null)->sortedBy(TaskSort::CreatedAsc));
        Assert::assertSame(array_values($expected), array_map(self::flat(...), $page->items));
        Assert::assertTrue($page->items[0]->descriptionLoaded);

        // Without the description: the same view, description null and not loaded.
        $light = $query->findTasks(TaskCriteria::forBoards([$boardId])->withArchived(null)->sortedBy(TaskSort::CreatedAsc)->withoutDescription());
        $want  = array_map(static fn (array $view): array => array_replace($view, ['description' => null, 'descriptionLoaded' => false]), array_values($expected));
        Assert::assertSame($want, array_map(self::flat(...), $light->items));
    }

    /**
     * Since 3.34.0: after the scalar queries the unit of work holds no task and no board (nothing was hydrated).
     *
     * @param list<string> $ids
     */
    private function assertNothingHydrated(EntityManagerInterface $em, TaskBoardQueryInterface $query, string $boardId, array $ids): void
    {
        $em->clear();
        foreach (TaskSort::cases() as $sort) {
            $query->findTasks(TaskCriteria::forBoards([$boardId])->withArchived(null)->sortedBy($sort));
        }
        $query->findTasksByIds($ids);
        $map = $em->getUnitOfWork()->getIdentityMap();
        Assert::assertArrayNotHasKey(Task::class, $map, 'no task entity');
        Assert::assertArrayNotHasKey(TaskBoard::class, $map, 'no board entity');
        // The same manager: the entity read of findTaskById() does fill it.
        $query->findTaskById($ids[0]);
        Assert::assertArrayHasKey(Task::class, $em->getUnitOfWork()->getIdentityMap());
        $em->clear();
    }

    /**
     * The view as plain values (dates with their zone, the enum by value), compared with assertSame.
     *
     * @return array<string, mixed>
     */
    private static function flat(TaskView $view): array
    {
        $out = [];
        foreach (get_object_vars($view) as $key => $value) {
            $out[$key] = match (true) {
                $value instanceof DateTimeImmutable => $value->format('Y-m-d H:i:s.u e'),
                $value instanceof TaskPriority      => 'priority:' . $value->value,
                default                             => $value,
            };
        }
        $keys = array_keys($out);
        sort($keys);
        $sorted = [];
        foreach ($keys as $key) {
            $sorted[$key] = $out[$key];
        }

        return $sorted;
    }
}
