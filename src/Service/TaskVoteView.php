<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\View\BoardCardView;
use Nowo\TaskBoardBundle\Entity\TaskBoard;

use function array_map;
use function usort;

/**
 * Since 3.21.0: what the board and list pages need to show votes — the vote counts and the person's votes of the page's
 * tasks (two queries), and the "most votes first" order of `?sort=votes`. A board with votes off gets nothing: the tasks
 * stay as they are and the page carries no vote variable that turns a control on. Stateless.
 */
final readonly class TaskVoteView
{
    /** The query parameter of the sort and its value for the vote order. */
    public const SORT_PARAMETER = 'sort';

    public const SORT_VOTES = 'votes';

    public function __construct(private TaskVoteManager $votes, private TaskCommentPolicy $comments)
    {
    }

    /**
     * Since 3.34.0 the cards may be read models ({@see BoardCardView}).
     *
     * @template T of Task|BoardCardView
     *
     * @param list<T> $tasks the page's tasks, in the page's own order
     *
     * @return array{tasks: list<T>, view: array<string, mixed>} the tasks (most votes first, ties keep the page's order,
     *                                                              with `?sort=votes`) and the variables of the templates
     */
    public function page(TaskBoard $board, object $user, array $tasks, mixed $sort): array
    {
        if (!$board->isVotesEnabled()) {
            return ['tasks' => $tasks, 'view' => ['votesEnabled' => false]];
        }
        $ids    = array_map(static fn (Task|BoardCardView $task): string => $task->getId(), $tasks);
        $counts = $this->votes->counts($ids);
        $bySort = $sort === self::SORT_VOTES;
        if ($bySort) {
            usort($tasks, static fn (Task|BoardCardView $a, Task|BoardCardView $b): int => ($counts[$b->getId()] ?? 0) <=> ($counts[$a->getId()] ?? 0));
        }

        return ['tasks' => $tasks, 'view' => [
            'votesEnabled' => true,
            'voteCounts'   => $counts,
            'votedTasks'   => $this->votes->votedBy($user, $ids),
            'voteSort'     => $bySort,
            // Since 3.21.0 (ZLG-L-1): the cards whose vote button is shown but disabled (the person may not vote on them).
            'voteLocked' => array_fill_keys(array_map(static fn (Task|BoardCardView $task): string => $task->getId(), array_filter($tasks, fn (Task|BoardCardView $task): bool => !$this->comments->canVote($user, $task))), true),
        ]];
    }
}
