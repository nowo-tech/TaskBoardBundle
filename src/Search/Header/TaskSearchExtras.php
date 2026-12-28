<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Search\Header;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use SortDirection;

use function array_diff_key;
use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function is_array;
use function is_string;
use function mb_stripos;
use function mb_strlen;
use function mb_strtoupper;
use function mb_substr;
use function min;
use function preg_match;
use function preg_quote;
use function preg_split;
use function sort;
use function str_contains;
use function str_starts_with;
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
     * @param bool $fulltext since 3.25.0: `search.fulltext` — on MySQL / MariaDB a description word of letters and
     *                       digits at least `$minTokenLength` long matched at a word start (`+word*`), as in
     *                       {@see TaskTextMatch}, so a description holds such a word only where one of its words starts
     *                       with it (a title, and the escaped `LIKE`, anywhere)
     * @param int $minTokenLength since 3.25.0: `search.min_token_length`
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?TaskBoardUsers $users = null,
        private bool $comments = false,
        private int $descriptionMinLength = 3,
        private bool $fulltext = false,
        private int $minTokenLength = 3,
    ) {
    }

    /**
     * Since 3.25.0 (Beacon spec 240, T019, `search_kit.comments`): for each shown task whose title and description miss
     * a query word (so that word matched through a comment), the newest comment that is not deleted and holds one of
     * **that task's** missing words (the excerpt is cut around it). One query for the page reads at most
     * {@see self::MAX_COMMENT_ROWS} rows as arrays; when one busy task fills that cap, one more bounded query reads the
     * tasks still without a comment (audit ZPS-L2), so two queries at most. Only the tasks the caller already shows are
     * read: a comment adds no access rule of its own.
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
        $missing   = [];
        $wordStart = $this->fulltext && $this->entityManager->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform;
        foreach ($tasks as $task) {
            $notHeld = array_values(array_filter($long, fn (string $word): bool => !$this->holds($task, $word, $wordStart)));
            if ($notHeld !== []) {
                $missing[$task->getId()] = $notHeld;
            }
        }
        $matches = [];
        for ($pass = 0; $pass < 2 && $missing !== []; ++$pass) {
            $limit = min(self::MAX_COMMENT_ROWS, count($missing) * 10);
            $rows  = $this->commentRows($missing, $limit);
            foreach ($rows as $row) {
                $task    = is_string($row['task'] ?? null) ? $row['task'] : '';
                $body    = is_string($row['body'] ?? null) ? $row['body'] : '';
                $excerpt = isset($matches[$task]) || !isset($missing[$task]) ? null : SearchText::excerpt($body, $missing[$task]);
                // The newest comment that holds one of the words this task is missing.
                if ($excerpt !== null) {
                    $matches[$task] = new TaskCommentMatch((string) $row['id'], $excerpt);
                }
            }
            // Only a full read can have left a task out: the second pass reads the tasks still without a comment.
            $missing = count($rows) < $limit ? [] : array_diff_key($missing, $matches);
        }

        return $matches;
    }

    /**
     * The newest comments that are not deleted and hold one of their own task's missing words: tasks missing the same
     * words share one condition (`c.task IN (…) AND (LOWER(c.body) LIKE … OR …)`), every word a bound parameter.
     *
     * @param non-empty-array<string, list<string>> $missing the missing words by task id
     *
     * @return list<array<mixed>>
     */
    private function commentRows(array $missing, int $limit): array
    {
        $groups = [];
        foreach ($missing as $taskId => $taskWords) {
            $groups[implode("\0", $taskWords)]['words']   = $taskWords;
            $groups[implode("\0", $taskWords)]['tasks'][] = $taskId;
        }
        $qb = $this->entityManager->createQueryBuilder()
            ->select('c.id AS id', 'IDENTITY(c.task) AS task', 'c.body AS body')
            ->from(TaskComment::class, 'c')
            ->where('c.deletedAt IS NULL')
            ->orderBy('c.createdAt', SortDirection::Descending)
            ->addOrderBy('c.id', SortDirection::Descending)
            ->setMaxResults($limit);
        $any = [];
        $n   = 0;
        foreach (array_values($groups) as $index => $group) {
            $like = [];
            foreach ($group['words'] as $word) {
                $like[] = "LOWER(c.body) LIKE :tbCommentWord{$n} ESCAPE '!'";
                $qb->setParameter('tbCommentWord' . $n++, SearchText::contains($word));
            }
            $any[] = "(c.task IN (:tbCommentTasks{$index}) AND (" . implode(' OR ', $like) . '))';
            $qb->setParameter('tbCommentTasks' . $index, $group['tasks']);
        }
        $qb->andWhere(implode(' OR ', $any));

        $rows = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $rows[] = is_array($row) ? $row : [];
        }

        return $rows;
    }

    /**
     * Whether the task's title or description holds `$word` the way {@see TaskTextMatch} matched it: the title and the
     * `LIKE` anywhere, the description's FULLTEXT (`$wordStart`, MySQL / MariaDB) at a word start only.
     */
    private function holds(Task $task, string $word, bool $wordStart): bool
    {
        $description = $task->getDescription() ?? '';
        if (mb_stripos($task->getTitle(), $word) !== false) {
            return true;
        }
        // MySQL / MariaDB only: covered by the MySQL and MariaDB jobs (HeaderSearchCommentFulltextTest).
        // @codeCoverageIgnoreStart
        if ($wordStart && mb_strlen($word) >= $this->minTokenLength && preg_match('/^[\p{L}\p{N}]+$/uD', $word) === 1) {
            return preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '/iu', $description) === 1;
        }
        // @codeCoverageIgnoreEnd

        return mb_stripos($description, $word) !== false;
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
                $names[$member->getTask()->getId()][] = self::initials(UserLabel::display($user));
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
        // Since 3.34.0: a person without a name ("#7", UserLabel::display()) has no initials.
        if (str_starts_with($label, '#')) {
            return '?';
        }
        $name  = str_contains($label, '@') ? (string) strstr($label, '@', true) : $label;
        $words = preg_split('/[\s._-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = array_slice($words, 0, 2);

        return $first === [] ? '?' : mb_strtoupper(implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), $first)));
    }
}
