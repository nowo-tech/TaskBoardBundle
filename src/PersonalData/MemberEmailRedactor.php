<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\PersonalData;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestionAnswer;
use Nowo\TaskBoardBundle\Recurrence\Entity\TaskRecurrence;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\MemberLabelPrivacy;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\User\TaskBoardUserLocator;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\UserRef;

use function array_keys;
use function array_search;
use function count;
use function explode;
use function implode;
use function is_object;
use function is_scalar;
use function is_string;
use function preg_match;

/**
 * Since 3.34.0 (owner decision 2026-12-28, Q9 b): rewrites the user names stored as an e-mail before 3.34.0 (activity
 * member values and author, creator and answerer snapshots) to the current {@see UserLabel::display()} of their user,
 * `#<id>` when that user is gone but its id is known, or null when no user is left. Data minimisation at rest (GDPR
 * Art. 5(1)(c)); the `nowo_task_board_safe_label` filter masks the same values at render time meanwhile.
 *
 * Batched keyset reads by id (a plain `SELECT … WHERE id > :after ORDER BY id`, no locking read), then one `UPDATE … WHERE
 * id = :id AND <column> = <old value>` per rewritten value: it never inserts, never locks rows ahead, and a value someone
 * changed meanwhile is left alone. Idempotent: a rewritten value is no longer e-mail-shaped. Works in both
 * `database.user_reference` modes, with or without the trash columns (only the columns below are read).
 *
 * Stateless (every run is built from its arguments): FrankenPHP worker safe.
 */
final readonly class MemberEmailRedactor
{
    public const DEFAULT_BATCH = 500;

    /** How a target finds its user: a user relation / reference, a plain id column, or the history `context`. */
    private const RELATION = 'relation';

    private const PLAIN_ID = 'id';

    private const CONTEXT = 'context';

    /**
     * The columns, in the order a run walks them: key => [entity, label field, user field, how, member values only].
     *
     * @var array<string, array{0: class-string, 1: string, 2: string, 3: string, 4: bool}>
     */
    public const TARGETS = [
        'history.user_name'          => [TaskChangeHistory::class, 'userName', 'user', self::RELATION, false],
        'history.old_value'          => [TaskChangeHistory::class, 'oldValue', 'context', self::CONTEXT, true],
        'history.new_value'          => [TaskChangeHistory::class, 'newValue', 'context', self::CONTEXT, true],
        'task.creator_name'          => [Task::class, 'creatorName', 'creator', self::RELATION, false],
        'board.creator_name'         => [TaskBoard::class, 'creatorName', 'creator', self::RELATION, false],
        'comment.author_name'        => [TaskComment::class, 'authorName', 'author', self::RELATION, false],
        'question.asked_by_name'     => [TaskQuestion::class, 'askedByName', 'askedBy', self::RELATION, false],
        'question.withdrawn_by_name' => [TaskQuestion::class, 'withdrawnByName', 'withdrawnBy', self::RELATION, false],
        'answer.answered_by_name'    => [TaskQuestionAnswer::class, 'answeredByName', 'answeredBy', self::RELATION, false],
        'document.creator_name'      => [TaskDocument::class, 'creatorName', 'creator', self::RELATION, false],
        'time_entry.user_name'       => [TaskTimeEntry::class, 'userName', 'user', self::RELATION, false],
        'time_entry.voided_by_name'  => [TaskTimeEntry::class, 'voidedByName', 'voidedById', self::PLAIN_ID, false],
        'recurrence.author_name'     => [TaskRecurrence::class, 'authorName', 'author', self::RELATION, false],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUserLocator $locator,
        private TaskBoardUsers $users,
    ) {
    }

    /**
     * Parses a cursor (`<target>@<id>`, as {@see self::run()} reports it).
     *
     * @throws InvalidArgumentException for an unknown target or an empty id
     *
     * @return array{0: string, 1: string}
     */
    public static function cursor(string $cursor): array
    {
        $parts = explode('@', $cursor, 2);
        if (count($parts) !== 2 || !isset(self::TARGETS[$parts[0]]) || $parts[1] === '') {
            throw new InvalidArgumentException('A cursor is <target>@<id>, with a target of: ' . implode(', ', array_keys(self::TARGETS)) . '.');
        }

        return [$parts[0], $parts[1]];
    }

    /**
     * Walks every mapped target from `$after` (a cursor: that target from after that id, the targets before it skipped).
     * `$progress` gets, after each batch, the target, the cursor to resume from, the rows read (values holding an "@") and the values rewritten (to be rewritten, in a dry run) so far in that target.
     *
     * @param callable(string, string, int, int): void|null $progress
     *
     * @throws InvalidArgumentException for a batch below 1 or a bad cursor
     *
     * @return array<string, array{scanned: int, changed: int}> by target (mapped targets only): rows read, values rewritten
     */
    public function run(int $batch = self::DEFAULT_BATCH, bool $dryRun = false, ?string $after = null, ?callable $progress = null): array
    {
        if ($batch < 1) {
            throw new InvalidArgumentException('The batch size must be at least 1.');
        }
        [$from, $fromId] = $after === null ? [null, ''] : self::cursor($after);
        $keys            = array_keys(self::TARGETS);
        $start           = $from === null ? 0 : (int) array_search($from, $keys, true);
        $report          = [];
        foreach ($keys as $index => $key) {
            if ($index < $start || $this->entityManager->getMetadataFactory()->isTransient(self::TARGETS[$key][0])) {
                continue;
            }
            $report[$key] = $this->target($key, $batch, $dryRun, $index === $start ? $fromId : '', $progress);
        }

        return $report;
    }

    /**
     * @param callable(string, string, int, int): void|null $progress
     *
     * @return array{scanned: int, changed: int}
     */
    private function target(string $key, int $batch, bool $dryRun, string $afterId, ?callable $progress): array
    {
        [$class, $field, $userField, $how, $membersOnly] = self::TARGETS[$key];
        $user                                            = match ($how) {
            self::RELATION => $this->users->identity('x.' . $userField),
            default        => 'x.' . $userField,
        };
        $scanned = 0;
        $changed = 0;
        do {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('x.id AS id', 'x.' . $field . ' AS label', $user . ' AS owner')
                ->from($class, 'x')
                ->where('x.id > :after')
                ->andWhere('x.' . $field . " LIKE '%@%'")
                ->orderBy('x.id', 'ASC')
                ->setParameter('after', $afterId)
                ->setMaxResults($batch);
            if ($membersOnly) {
                $builder->andWhere('x.changeType IN (:types)')->setParameter('types', [TaskChangeType::MemberAdded, TaskChangeType::MemberRemoved, TaskChangeType::MemberNotCopied]);
            }
            /** @var list<array{id: mixed, label: mixed, owner: mixed}> $rows */
            $rows = $builder->getQuery()->getArrayResult();
            $scanned += count($rows);
            foreach ($rows as $row) {
                $afterId = (string) $row['id'];
                $label   = is_string($row['label']) ? $row['label'] : null;
                if (!MemberLabelPrivacy::isEmailShaped($label)) {
                    continue;
                }
                $value = $this->replacement($this->ownerId($row['owner'], $how), $how === self::CONTEXT);
                if (!$dryRun) {
                    $this->entityManager->createQuery('UPDATE ' . $class . ' x SET x.' . $field . ' = :value WHERE x.id = :id AND x.' . $field . ' = :old')
                        ->setParameter('value', $value)->setParameter('id', $afterId)->setParameter('old', $label)->execute();
                }
                ++$changed;
            }
            if ($rows !== [] && $progress !== null) {
                $progress($key, $key . '@' . $afterId, $scanned, $changed);
            }
        } while (count($rows) === $batch);

        return ['scanned' => $scanned, 'changed' => $changed];
    }

    /** The user id behind a row's owner value: a relation id, a reference, a plain id, or `… user:<id>` of a context. */
    private function ownerId(mixed $owner, string $how): ?string
    {
        if ($how === self::CONTEXT) {
            return is_string($owner) && preg_match('/(?:^|\s)user:(\S+)$/', $owner, $match) === 1 ? $match[1] : null;
        }
        if (is_object($owner)) {
            return ActorId::of($owner);
        }

        return is_scalar($owner) && (string) $owner !== '' ? (string) $owner : null;
    }

    /** The current label of the user (cut to the snapshot length unless it is a history value), `#<id>`, or null. */
    private function replacement(?string $id, bool $historyValue): ?string
    {
        if ($id === null) {
            return null;
        }
        $user  = UserRef::isValid($id) ? $this->locator->find(UserRef::ofId($id)) : null;
        $label = $user === null ? '#' . $id : UserLabel::display($user);

        return $historyValue ? $label : Text::cut($label, Task::USER_NAME_MAX);
    }
}
