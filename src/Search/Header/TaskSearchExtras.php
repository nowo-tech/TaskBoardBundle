<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Search\Header;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use SortDirection;

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function is_string;
use function mb_stripos;
use function mb_strlen;
use function mb_strtoupper;
use function mb_substr;
use function min;
use function preg_split;
use function sort;
use function str_contains;
use function strstr;

use const PREG_SPLIT_NO_EMPTY;

/**
 * Since 2.26.0 (header search): the assignees of the shown tasks, in **one** query for all of them (no query per row),
 * as initials in alphabetical order: the task page shows a task's assignees to whoever may view the task, so a search row the viewer may see
 * may show them too; only initials leave this class (a label may be an e-mail address). The column and the done flag
 * come from the task itself (the search query fetch-joins the column). Stateless (FrankenPHP worker mode).
 */
final readonly class TaskSearchExtras
{
    /** The most assignees a row names; the rest is counted ("+2"). */
    public const MAX_ASSIGNEES = 3;

    /**
     * Since 3.25.0: the most comment rows {@see self::commentMatches()} reads for one page (the newest first), so a task
     * with many matching comments never floods the request; a task left without one shows its description excerpt.
     */
    public const MAX_COMMENT_ROWS = 200;

    /**
     * @param bool $comments since 3.25.0: `search_kit.comments` (else {@see self::commentMatches()} reads nothing)
     * @param int $descriptionMinLength since 3.25.0: `search_kit.description_min_length` (shorter words never match comments)
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?TaskBoardUsers $users = null,
        private bool $comments = false,
        private int $descriptionMinLength = 3,
    ) {
    }

    /**
     * Since 3.25.0 (Beacon spec 240, T019, `search_kit.comments`): for each shown task whose title and description miss
     * a query word (so that word matched through a comment), the newest comment that is not deleted and holds one of the
     * missing words (the excerpt is cut around it), in **one** query for the page (at most {@see self::MAX_COMMENT_ROWS} rows, read as arrays). Only the tasks the
     * caller already shows are read: a comment adds no access rule of its own.
     *
     * @param list<Task> $tasks
     * @param list<string> $words the query words ({@see SearchText::words()})
     *
     * @return array<string, TaskCommentMatch> by task id
     */
    public function commentMatches(array $tasks, array $words): array
    {
        $long = array_values(array_filter($words, fn (string $word): bool => mb_strlen($word) >= $this->descriptionMinLength));
        if (!$this->comments || $long === []) {
            return [];
        }
        // The words each task holds neither in its title nor in its description: those came from a comment.
        $missing = [];
        foreach ($tasks as $task) {
            $text  = $task->getTitle() . ' ' . ($task->getDescription() ?? '');
            $words = array_values(array_filter($long, static fn (string $word): bool => mb_stripos($text, $word) === false));
            if ($words !== []) {
                $missing[$task->getId()] = $words;
            }
        }
        if ($missing === []) {
            return [];
        }
        $qb = $this->entityManager->createQueryBuilder()
            ->select('c.id AS id', 'IDENTITY(c.task) AS task', 'c.body AS body')
            ->from(TaskComment::class, 'c')
            ->where('c.task IN (:tasks)')
            ->andWhere('c.deletedAt IS NULL')
            ->setParameter('tasks', array_keys($missing))
            ->orderBy('c.createdAt', SortDirection::Descending)
            ->addOrderBy('c.id', SortDirection::Descending)
            ->setMaxResults(min(self::MAX_COMMENT_ROWS, count($missing) * 10));
        $any = [];
        foreach (array_values(array_unique(array_merge(...array_values($missing)))) as $index => $word) {
            $any[] = "LOWER(c.body) LIKE :tbCommentWord{$index} ESCAPE '!'";
            $qb->setParameter('tbCommentWord' . $index, SearchText::contains($word));
        }
        $qb->andWhere('(' . implode(' OR ', $any) . ')');
        $matches = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $task = is_string($row['task'] ?? null) ? $row['task'] : '';
            $body = is_string($row['body'] ?? null) ? $row['body'] : '';
            // The newest comment that holds one of the words this task is missing.
            if (isset($matches[$task]) || !isset($missing[$task]) || !self::mentions($body, $missing[$task])) {
                continue;
            }
            $excerpt = SearchText::excerpt($body, $missing[$task]);
            if ($excerpt !== null) {
                $matches[$task] = new TaskCommentMatch((string) $row['id'], $excerpt);
            }
        }

        return $matches;
    }

    /**
     * The assignee initials of each task, by task id (tasks without an assignee are left out).
     *
     * @param list<Task> $tasks
     *
     * @return array<string, list<string>>
     */
    public function assigneeInitials(array $tasks): array
    {
        if ($tasks === []) {
            return [];
        }
        $qb = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(TaskMember::class, 'm')
            ->where('m.task IN (:tasks)')
            ->andWhere('m.memberRole = :role')
            ->setParameter('tasks', array_map(static fn (Task $task): string => $task->getId(), $tasks))
            ->setParameter('role', TaskMemberRole::Assignee)
            ->orderBy('m.createdAt', SortDirection::Ascending)
            ->addOrderBy('m.id', SortDirection::Ascending);
        if ($this->users instanceof TaskBoardUsers) {
            $this->users->eager($qb, 'm.user', 'searchAssignee');
        } else {
            $qb->leftJoin('m.user', 'searchAssignee')->addSelect('searchAssignee');
        }
        $names = [];
        foreach ($qb->getQuery()->getResult() as $member) {
            if ($member instanceof TaskMember) {
                $user                                 = $this->users?->resolve($member->getUser()) ?? $member->getUser();
                $names[$member->getTask()->getId()][] = self::initials(UserLabel::of($user));
            }
        }

        return array_map(static function (array $initials): array {
            // Alphabetical: the same row reads the same on every search, whatever order the members were added in.
            sort($initials);
            $shown = array_slice($initials, 0, self::MAX_ASSIGNEES);
            if (count($initials) > self::MAX_ASSIGNEES) {
                $shown[] = '+' . (count($initials) - self::MAX_ASSIGNEES);
            }

            return $shown;
        }, $names);
    }

    /** Up to two initials of a label: the first letters of its first two words (an e-mail address: of its local part). */
    public static function initials(string $label): string
    {
        $name  = str_contains($label, '@') ? (string) strstr($label, '@', true) : $label;
        $words = preg_split('/[\s._-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = array_slice($words, 0, 2);

        return $first === [] ? '?' : mb_strtoupper(implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), $first)));
    }

    /**
     * Whether `$text` holds one of `$words` (case-insensitive).
     *
     * @param list<string> $words
     */
    private static function mentions(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (mb_stripos($text, $word) !== false) {
                return true;
            }
        }

        return false;
    }
}
