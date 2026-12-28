<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Repository;

use Nowo\TaskBoardBundle\Dto\BoardCardCursor;
use Nowo\TaskBoardBundle\Dto\BoardCardScope;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Member\MemberCardDirectoryInterface;
use Nowo\TaskBoardBundle\View\BoardCardView;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): the cards of the Kanban board page as read models — live tasks in a column of the
 * board (`$scope`: every one or the top-level ones), in position order `(position, createdAt, id)`, with their member
 * rows, read as scalars (no `Task`, `TaskMember` or user object hydrated, no description). Implemented by
 * {@see DoctrineOrmTaskRepository}; a host that decorates the task repository implements it too and delegates, or the
 * board keeps the 3.33 path (`board.cards.query: auto`). Member cards (`BoardCardMemberView::$user`) are filled by the
 * caller through {@see MemberCardDirectoryInterface}; the repository leaves them neutral.
 */
interface BoardCardRepositoryInterface
{
    /**
     * At most `$limit` cards of the board.
     *
     * @return list<BoardCardView>
     */
    public function findBoardCards(TaskBoard $board, BoardCardScope $scope, int $limit): array;

    /**
     * The first `$perColumn` cards of every column of the board (one bounded query per column), in column order.
     *
     * @return list<BoardCardView>
     */
    public function findFirstCardsPerColumn(TaskBoard $board, BoardCardScope $scope, int $perColumn): array;

    /**
     * The next `$limit` cards of `$column` after `$after` (null: from the first).
     *
     * @return list<BoardCardView>
     */
    public function findColumnCards(TaskBoard $board, BoardColumn $column, BoardCardScope $scope, ?BoardCardCursor $after, int $limit): array;

    /**
     * Cards per column (a column without cards is absent).
     *
     * @return array<string, int> column id => count
     */
    public function countCardsByColumn(TaskBoard $board, BoardCardScope $scope): array;
}
