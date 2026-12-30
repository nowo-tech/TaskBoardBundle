<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\Like;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use SortDirection;

use function max;
use function mb_strtolower;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the default {@see TaskChoiceSearchInterface} — one bounded DQL query (the board's
 * live-order index), `LIKE … ESCAPE '!'` on the lower-cased title. Plain SELECTs, no lock; it keeps nothing between calls
 * (worker safe).
 */
final readonly class DoctrineTaskChoiceSearch implements TaskChoiceSearchInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function search(TaskBoard $board, string $term, ?int $number, int $limit, array $exclude = [], int $offset = 0): array
    {
        $qb = $this->query($board, $limit, $offset);
        if ($term !== '' || $number !== null) {
            $qb->andWhere($number !== null ? "(LOWER(t.title) LIKE :term ESCAPE '!' OR t.number = :number)" : "LOWER(t.title) LIKE :term ESCAPE '!'")
                ->setParameter('term', '%' . Like::literal(mb_strtolower($term)) . '%');
            if ($number !== null) {
                // The task with that number first, whatever its place: `$limit` titles that contain it never push it out.
                $qb->addSelect('CASE WHEN t.number = :number THEN 0 ELSE 1 END AS HIDDEN numberRank')
                    ->orderBy('numberRank', SortDirection::Ascending)
                    ->addOrderBy('t.position', SortDirection::Ascending)
                    ->addOrderBy('t.createdAt', SortDirection::Ascending)
                    ->addOrderBy('t.id', SortDirection::Ascending)
                    ->setParameter('number', $number);
            }
        }
        if ($exclude !== []) {
            $qb->andWhere('t.id NOT IN (:exclude)')->setParameter('exclude', $exclude);
        }

        /** @var list<Task> $tasks */
        $tasks = $qb->getQuery()->getResult();

        return $tasks;
    }

    public function findByTitle(TaskBoard $board, string $title, int $limit, int $offset = 0): array
    {
        /** @var list<Task> $tasks */
        $tasks = $this->query($board, $limit, $offset)
            ->andWhere('LOWER(t.title) = :title')
            ->setParameter('title', mb_strtolower($title))
            ->getQuery()
            ->getResult();

        return $tasks;
    }

    private function query(TaskBoard $board, int $limit, int $offset): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            // The column is each option's description.
            ->select('t', 'c')
            ->from(Task::class, 't')
            ->leftJoin('t.column', 'c')
            ->where('t.board = :board')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere(TrashedRows::live($this->entityManager, 't'))
            ->setParameter('board', $board->getId())
            ->orderBy('t.position', SortDirection::Ascending)
            ->addOrderBy('t.createdAt', SortDirection::Ascending)
            ->addOrderBy('t.id', SortDirection::Ascending)
            ->setMaxResults(max(1, $limit))
            ->setFirstResult(max(0, $offset));
    }
}
