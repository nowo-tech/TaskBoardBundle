<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Nowo\TaskBoardBundle\View\BoardIndexSummary;
use Throwable;

use function array_keys;
use function array_map;
use function count;
use function is_scalar;
use function is_string;

/**
 * Since 3.20.0 (Beacon 2026-12-15, "Your boards" list): the meta line of every board of an index page in a fixed number
 * of queries, whatever the number of boards (no query per row):
 *
 * 1. the open and total tasks and the last change of a task, grouped by board (archived tasks and the trash left out);
 * 2. the distinct people on those tasks (any member role), by board;
 * 3. the host users of the first {@see self::MEMBERS_SHOWN} of each board, in one `IN` query (entity mode), or through
 *    `user_directory` in the id mode (as every page of the bundle shows a referenced user).
 *
 * The last activity is the latest of the board's own change and its tasks'. Stateless (worker mode).
 */
final readonly class BoardIndexSummaries
{
    /** People shown per board (the count says how many there are). */
    public const MEMBERS_SHOWN = 4;

    /**
     * @param class-string|null $userClass `user_class` (entity mode: the users are loaded by id from it)
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUsers $users,
        private ?string $userClass = null,
    ) {
    }

    /**
     * @param list<TaskBoard> $boards
     *
     * @return array<string, BoardIndexSummary> by board id (every board given has one)
     */
    public function of(array $boards): array
    {
        if ($boards === []) {
            return [];
        }
        $ids                        = array_map(static fn (TaskBoard $board): string => $board->getId(), $boards);
        $stats                      = $this->stats($ids);
        [$memberIds, $memberCounts] = $this->memberIds($ids);
        $people                     = $this->people($memberIds);

        $summaries = [];
        foreach ($boards as $board) {
            $id      = $board->getId();
            $row     = $stats[$id] ?? ['open' => 0, 'total' => 0, 'last' => null];
            $last    = $row['last'] instanceof DateTimeImmutable && $row['last'] > $board->getUpdatedAt() ? $row['last'] : $board->getUpdatedAt();
            $members = [];
            foreach ($memberIds[$id] ?? [] as $userId) {
                if (isset($people[$userId])) {
                    $members[] = $people[$userId];
                }
            }
            $summaries[$id] = new BoardIndexSummary($row['open'], $row['total'], $last, $members, $memberCounts[$id] ?? 0);
        }

        return $summaries;
    }

    /**
     * @param list<string> $boardIds
     *
     * @return array<string, array{open: int, total: int, last: DateTimeImmutable|null}>
     */
    private function stats(array $boardIds): array
    {
        /** @var list<array{boardId: mixed, total: mixed, open: mixed, last: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(t.board) AS boardId', 'COUNT(t.id) AS total', 'SUM(CASE WHEN t.completedAt IS NULL THEN 1 ELSE 0 END) AS open', 'MAX(t.updatedAt) AS last')
            ->from(Task::class, 't')
            ->where('t.board IN (:boards)')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('boards', $boardIds)
            ->groupBy('t.board')
            ->getQuery()
            ->getArrayResult();
        $stats = [];
        foreach ($rows as $row) {
            $stats[(string) $row['boardId']] = ['open' => (int) $row['open'], 'total' => (int) $row['total'], 'last' => self::date($row['last'])];
        }

        return $stats;
    }

    /**
     * The first people of each board (in id order) and how many there are.
     *
     * @param list<string> $boardIds
     *
     * @return array{0: array<string, list<string>>, 1: array<string, int>}
     */
    private function memberIds(array $boardIds): array
    {
        /** @var list<array{boardId: mixed, userId: mixed}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(t.board) AS boardId', $this->users->identity('m.user') . ' AS userId')
            ->distinct()
            ->from(TaskMember::class, 'm')
            ->join('m.task', 't')
            ->where('t.board IN (:boards)')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('boards', $boardIds)
            ->getQuery()
            ->getArrayResult();
        $shown  = [];
        $counts = [];
        foreach ($rows as $row) {
            $user  = self::userId($row['userId']);
            $board = (string) $row['boardId'];
            if ($user !== null) {
                $counts[$board] = ($counts[$board] ?? 0) + 1;
                if (count($shown[$board] ?? []) < self::MEMBERS_SHOWN) {
                    $shown[$board][] = $user;
                }
            }
        }

        return [$shown, $counts];
    }

    /**
     * @param array<string, list<string>> $memberIds
     *
     * @return array<string, object> by user id
     */
    private function people(array $memberIds): array
    {
        $ids = [];
        foreach ($memberIds as $list) {
            foreach ($list as $id) {
                $ids[$id] = true;
            }
        }
        if ($ids === []) {
            return [];
        }
        $people = [];
        if ($this->users->idMode() || !is_string($this->userClass) || $this->userClass === '') {
            foreach (array_keys($ids) as $id) {
                $id = (string) $id;
                if (TaskBoardUserRef::isValid($id)) {
                    $people[$id] = $this->users->find($id) ?? new TaskBoardUserRef($id);
                }
            }

            return $people;
        }
        $metadata = $this->entityManager->getClassMetadata($this->userClass);
        $field    = $metadata->getSingleIdentifierFieldName();
        foreach ($this->entityManager->getRepository($this->userClass)->findBy([$field => array_map(strval(...), array_keys($ids))]) as $user) {
            $id = $metadata->getIdentifierValues($user)[$field] ?? null;
            if (is_scalar($id)) {
                $people[(string) $id] = $user;
            }
        }

        return $people;
    }

    /** A member's user id as a string (a reference in the id mode, a scalar otherwise); null for none. */
    private static function userId(mixed $value): ?string
    {
        $user = $value instanceof TaskBoardUserRef ? $value->id : $value;

        return is_scalar($user) && (string) $user !== '' ? (string) $user : null;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }
}
