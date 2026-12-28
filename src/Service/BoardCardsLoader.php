<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatars;
use Nowo\TaskBoardBundle\Dto\BoardCardCursor;
use Nowo\TaskBoardBundle\Dto\BoardCards;
use Nowo\TaskBoardBundle\Dto\BoardCardScope;
use Nowo\TaskBoardBundle\Dto\TaskWindow;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Member\MemberBadges;
use Nowo\TaskBoardBundle\Member\MemberCard;
use Nowo\TaskBoardBundle\Member\MemberCardDirectoryInterface;
use Nowo\TaskBoardBundle\Repository\BoardCardRepositoryInterface;
use Nowo\TaskBoardBundle\Repository\SubtaskCountsInterface;
use Nowo\TaskBoardBundle\Support\SubtaskCountMap;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Nowo\TaskBoardBundle\View\BoardCardMemberView;
use Nowo\TaskBoardBundle\View\BoardCardView;

use function array_key_last;
use function array_keys;
use function array_map;
use function array_slice;
use function array_sum;
use function array_values;
use function count;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): the cards of the Kanban board page and of its column batches, read through
 * {@see BoardCardRepositoryInterface} (scalar rows, no entity): every top-level card up to `board.cards.max`, or with
 * `board.cards.progressive` the first `first_batch` of each column and the rest in batches of `batch_size`. The labels
 * and avatars of the people shown come from one {@see MemberCardDirectoryInterface} call, the subtask counters from one
 * {@see SubtaskCountsInterface} call. Configuration only (scalars); nothing kept between calls (FrankenPHP worker safe).
 */
final readonly class BoardCardsLoader
{
    /** The member chips a card shows (the rest is "+N"). */
    public const CHIPS = 3;

    public function __construct(
        private SubtaskCountsInterface $subtasks,
        private MemberCardDirectoryInterface $directory,
        private ?MemberBadges $memberBadges = null,
        private bool $topLevelOnly = false,
        private int $max = 5000,
        private bool $progressive = false,
        private int $firstBatch = 50,
        private int $batchSize = 100,
    ) {
    }

    public function scope(): BoardCardScope
    {
        return new BoardCardScope($this->topLevelOnly);
    }

    /** Whether the page loads its columns in batches (`board.cards.progressive`, never with `?sort=votes`). */
    public function isProgressive(bool $sortByVotes): bool
    {
        return $this->progressive && !$sortByVotes;
    }

    public function batchSize(): int
    {
        return $this->batchSize;
    }

    public function max(): int
    {
        return $this->max;
    }

    /** The cards of the board page. */
    public function board(BoardCardRepositoryInterface $repository, TaskBoard $board, bool $sortByVotes): BoardCards
    {
        $scope = $this->scope();
        if ($this->isProgressive($sortByVotes)) {
            $cards   = $this->withPeople($repository->findFirstCardsPerColumn($board, $scope, $this->firstBatch));
            $counts  = $repository->countCardsByColumn($board, $scope);
            $columns = $this->byColumn($cards);
            $cursors = [];
            foreach ($board->getColumns() as $column) {
                $loaded                      = $columns[$column->getId()] ?? [];
                $cursors[$column->getId()]   = $loaded !== [] && count($loaded) < ($counts[$column->getId()] ?? 0) ? BoardCardCursor::after($loaded[array_key_last($loaded)])->toToken() : null;
            }

            // Each column completes itself: never "Showing N of M".
            return new BoardCards($cards, $columns, $counts, $cursors, new TaskWindow(count($cards), count($cards), $this->max), true, $this->subtaskCounts($board, $cards));
        }

        $cards = $this->withPeople($repository->findBoardCards($board, $scope, $this->max));
        $byCol = $this->byColumn($cards);
        // The count query only when the window is full: otherwise the cards are every card.
        $counts = count($cards) < $this->max ? array_map(count(...), $byCol) : $repository->countCardsByColumn($board, $scope);

        return new BoardCards($cards, $byCol, $counts, [], new TaskWindow(count($cards), array_sum($counts), $this->max), false, $this->subtaskCounts($board, $cards));
    }

    /**
     * The next batch of one column after `$after`: the cards, the token of the batch after it (null: the column is
     * complete) and the column's count.
     *
     * @return array{cards: list<BoardCardView>, next: string|null, total: int, subtasks: SubtaskCountMap}
     */
    public function column(BoardCardRepositoryInterface $repository, TaskBoard $board, BoardColumn $column, ?BoardCardCursor $after): array
    {
        $scope = $this->scope();
        // One more than the batch tells whether the column goes on, without a second query.
        $rows  = $repository->findColumnCards($board, $column, $scope, $after, $this->batchSize + 1);
        $more  = count($rows) > $this->batchSize;
        $cards = $this->withPeople(array_slice($rows, 0, $this->batchSize));
        $total = $repository->countCardsByColumn($board, $scope)[$column->getId()] ?? 0;

        return [
            'cards'    => $cards,
            'next'     => $more && $cards !== [] ? BoardCardCursor::after($cards[array_key_last($cards)])->toToken() : null,
            'total'    => $total,
            'subtasks' => $this->subtaskCounts($board, $cards),
        ];
    }

    /**
     * The cards with the labels and avatars of their first {@see self::CHIPS} members (one directory call for the page),
     * and the member badges asked once for the same people.
     *
     * @param list<BoardCardView> $cards
     *
     * @return list<BoardCardView>
     */
    public function withPeople(array $cards): array
    {
        $refs = [];
        foreach ($cards as $card) {
            foreach (array_slice($card->getMembers(), 0, self::CHIPS) as $member) {
                $refs[$member->userId] ??= new TaskBoardUserRef($member->userId);
            }
        }
        if ($refs === []) {
            return $cards;
        }
        $people = $this->directory->cardsFor(array_values($refs), TaskMemberAvatars::SIZE);
        $cards  = array_map(static fn (BoardCardView $card): BoardCardView => $card->getMembers() === [] ? $card : $card->withMembers(array_map(
            static fn (BoardCardMemberView $member): BoardCardMemberView => new BoardCardMemberView($member->id, $member->taskId, $member->userId, $member->role, $people[$member->userId] ?? new MemberCard($member->userId, '')),
            $card->getMembers(),
        )), $cards);
        $this->memberBadges?->prime(array_map(static fn (string $id): MemberCard => $people[$id] ?? new MemberCard($id, ''), array_keys($refs)));

        return $cards;
    }

    /**
     * @param list<BoardCardView> $cards
     *
     * @return array<string, list<BoardCardView>>
     */
    private function byColumn(array $cards): array
    {
        $columns = [];
        foreach ($cards as $card) {
            $column = $card->getColumn();
            if ($column instanceof BoardColumn) {
                $columns[$column->getId()][] = $card;
            }
        }

        return $columns;
    }

    /** @param list<BoardCardView> $cards */
    private function subtaskCounts(TaskBoard $board, array $cards): SubtaskCountMap
    {
        return $cards === [] ? new SubtaskCountMap() : $this->subtasks->countsFor($board, array_map(static fn (BoardCardView $card): string => $card->id, $cards));
    }
}
