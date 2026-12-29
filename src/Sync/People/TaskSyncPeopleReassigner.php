<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\People;

use DateInterval;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardSavepoint;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\PersonalData\TaskBoardPersonalDataExporter;
use Nowo\TaskBoardBundle\Port\Internal\SyncPersonResolverInterface;
use Nowo\TaskBoardBundle\Question\TaskQuestionManager;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskTimeEntrySnapshotPurger;
use Nowo\TaskBoardBundle\Service\TaskVoteManager;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPerson;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPersonMapping;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Event\SyncPeopleReprojectedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonMappedEvent;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonReassignedEvent;
use Nowo\TaskBoardBundle\Sync\Repository\ImportPlanStore;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function max;

/**
 * Since 1.25: re-association (§2.4 / §5.7 of the contract). `reassign()` maps a person to another user (or external)
 * and moves what was already imported, on every board of the directory; `reprojectForUser()` turns references into
 * real rows once a user can view a board; `detachUser()` is the account-erasure helper. Batched and resumable (call
 * again with the returned cursor until it is null); each board is processed under its sync lock; no notification.
 * Losing board access deletes nothing: rows simply stop granting access, because access is board-driven.
 */
final readonly class TaskSyncPeopleReassigner
{
    private const STALE_AFTER = 'PT10M';

    private TaskTimeEntrySnapshotPurger $timeEntries;

    /**
     * Since 3.4.0: the steps of {@see self::detachUser()}, in order — each changes what one section of the personal-data
     * export lists ({@see TaskBoardPersonalDataExporter::ERASURE_SECTIONS}, pinned by a test). `TaskRecurrenceManager::
     * forgetAuthor()` is the other eraser of an account (`recurrence`). A new step here needs its export section.
     */
    public const ERASURE_STEPS = ['sync_people', 'questions', 'import_plans', 'tasks', 'comments', 'boards', 'documents', 'history', 'last_writes', 'member_rows', 'time_entries', 'votes'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskSyncPersonRepository $people,
        private TaskSyncPeopleDirectoryService $directories,
        private PeopleProjection $projection,
        private SyncStore $store,
        private SyncPersonResolverInterface $resolver,
        private TaskBoardResourceAccessChecker $accessChecker,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ClockInterface $clock = new NativeClock(),
        private int $defaultBatchSize = 500,
        ?TaskTimeEntrySnapshotPurger $timeEntries = null,
        // Since 2.15.0 (database.user_reference).
        private ?TaskBoardUsers $users = null,
        // Since 2.23.0 (audit TE-L2): with task_questions.enabled, the user's questions, answers and recipient rows too.
        private ?TaskQuestionManager $questions = null,
        // Since 3.0.0 (audit ZAS-W1): TaskBoard rows the application's manager holds are read again by id at each write
        // entry (none: a service built by hand works on the rows it is given, as in 2.x).
        private ?TaskBoardEntityManager $rows = null,
        // Since 3.2.0 (CU-2): the import plans the user created or started lose the user's id.
        private ?ImportPlanStore $plans = null,
        // Since 3.21.0: the person's votes go with the account.
        private ?TaskVoteManager $votes = null,
    ) {
        $this->timeEntries = $timeEntries ?? new TaskTimeEntrySnapshotPurger($entityManager);
    }

    /**
     * Maps the person to `$newUser` (null = keep as external) and moves creator, comment authors and sync members on
     * every board of its directory. The actor must manage every board; the new user must be a candidate of each.
     *
     * @throws PeopleMappingDeniedException
     * @throws InvalidMappingException
     */
    public function reassign(TaskSyncPerson $person, ?object $newUser, object $actor, ?int $batchSize = null, ?ReassignCursor $cursor = null): ReassignReport
    {
        $person    = $this->own($person);
        $directory = $person->getDirectory();
        $boards    = $this->directories->assertCanManage($directory, $actor, null);
        if (!$cursor instanceof ReassignCursor) {
            if ($person->isAnonymised() && $newUser !== null) {
                throw new InvalidMappingException('anonymised');
            }
            if ($newUser !== null) {
                $newUser = $this->directories->candidate($boards, (string) SyncUser::id($newUser));
            }
            $pending = $person->getReassignId();
            if ($pending !== null && ($person->isReassignExternal() !== ($newUser === null) || ($newUser !== null && !SyncUser::same($person->getReassignToUser(), $newUser)))) {
                throw new ReassignInProgressException();
            }
            // A re-association left unfinished (worker restart) resumes under its id; the walk is idempotent.
            $cursor = new ReassignCursor($pending ?? TaskSyncRun::newId(), SyncUser::id($person->getMappedUser()));
            // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-W1); not service state.
            $person->setPendingReassign($cursor->reassignId, $newUser, $newUser === null);
            $mapping = $newUser === null ? TaskSyncPersonMapping::External : TaskSyncPersonMapping::Manual;
            if ($person->getMapping() !== $mapping || !SyncUser::same($person->getMappedUser(), $newUser)) {
                $this->directories->changeMapping($person, $mapping, $newUser, $actor, $newUser === null ? SyncPersonMappedEvent::REASON_EXTERNAL : SyncPersonMappedEvent::REASON_MANUAL);
            }
            $this->entityManager->flush();
        }
        $target = $person->getMappedUser();
        if ($target !== null) {
            foreach ($boards as $board) {
                if (!$this->resolver->isCandidate($board, $target)) {
                    throw new InvalidMappingException('not_candidate');
                }
            }
        }

        $report = $this->walk($person, $target, $actor, $this->people->connectionsOf($directory), $batchSize, $cursor);
        if ($report->isDone()) {
            // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-W1); not service state.
            $person->setPendingReassign(null, null, false);
            $this->entityManager->flush();
            $this->eventDispatcher?->dispatch(new SyncPersonReassignedEvent($directory->getId(), $person->getId(), $cursor->previousUserId, SyncUser::id($target), SyncUser::id($actor), $cursor->reassignId, $report), TaskBoardEvents::SYNC_PERSON_REASSIGNED);
        }

        return $report;
    }

    /**
     * Forgets an unfinished re-association (what it already moved stays; call `reassign()` again to finish or undo).
     *
     * @throws PeopleMappingDeniedException
     */
    public function cancelReassign(TaskSyncPerson $person, object $actor): void
    {
        $person = $this->own($person);
        $this->directories->assertCanManage($person->getDirectory(), $actor, null);
        // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-W1); not service state.
        $person->setPendingReassign(null, null, false);
        $this->entityManager->flush();
    }

    /**
     * Turns the references of every person mapped (auto / manual) to `$user` into real rows on the boards the user can
     * view **now** (all boards of their directories, or only `$board`). Called by the host on its membership events;
     * idempotent; audited by {@see SyncPeopleReprojectedEvent}.
     */
    public function reprojectForUser(object $user, ?TaskBoard $board = null, string $trigger = 'membership', ?int $batchSize = null, ?ReassignCursor $cursor = null): ReassignReport
    {
        $cursor ??= new ReassignCursor(TaskSyncRun::newId());
        $people = $this->people->linkedToUser($user, false);
        $total  = new ReassignReport();
        $boards = [];
        for ($index = $cursor->personIndex; $index < count($people); ++$index) {
            $person      = $people[$index];
            $connections = [];
            foreach ($this->people->connectionsOf($person->getDirectory()) as $connection) {
                if (!$board instanceof TaskBoard || $connection->getBoard()->getId() === $board->getId()) {
                    $connections[]                            = $connection;
                    $boards[$connection->getBoard()->getId()] = true;
                }
            }
            $step  = $this->walk($person, $user, $user, $connections, $batchSize, $index === $cursor->personIndex ? $cursor : new ReassignCursor($cursor->reassignId), true);
            $total = $total->plus($step->withCursor(null));
            if (!$step->isDone()) {
                return $total->withCursor(new ReassignCursor($cursor->reassignId, null, $index, (int) $step->cursor?->boardIndex, (string) $step->cursor?->lastItemId));
            }
        }
        $this->eventDispatcher?->dispatch(new SyncPeopleReprojectedEvent((string) SyncUser::id($user), array_keys($boards), $total, $trigger), TaskBoardEvents::SYNC_PEOPLE_REPROJECTED);

        return $total;
    }

    /**
     * Account erasure (run it **before** the user is deleted): every person mapped or suggested to `$user` becomes
     * external (optionally anonymised) and what was written for them goes back to `$actor` plus the person reference.
     * Then (audits FP-M1 / FP-L7) every board and task the user created and every comment they wrote, synced, unlinked
     * or never synced, stops pointing at the user: it keeps the name snapshot (`creator_name` / `author_name`, forgotten
     * with `$anonymise`), so deleting the user deletes no task, subtask or comment. No authorization check: a host
     * erasure path calls it.
     */
    public function detachUser(object $user, object $actor, bool $anonymise = false, ?int $batchSize = null, ?ReassignCursor $cursor = null): ReassignReport
    {
        $cursor ??= new ReassignCursor(TaskSyncRun::newId());
        $total = new ReassignReport();
        // A person stays mapped until its content is moved, so a resumed call finds it first again.
        foreach ($this->people->linkedToUser($user) as $index => $person) {
            $step  = $this->walk($person, null, $actor, $this->people->connectionsOf($person->getDirectory()), $batchSize, $index === 0 ? $cursor : new ReassignCursor($cursor->reassignId));
            $total = $total->plus($step->withCursor(null));
            if (!$step->isDone()) {
                return $total->withCursor($step->cursor);
            }
            $this->directories->changeMapping($person, TaskSyncPersonMapping::External, null, $actor, SyncPersonMappedEvent::REASON_ERASED);
            if ($anonymise) {
                $this->directories->forget($person, SyncUser::id($actor));
            }
            $this->entityManager->flush();
        }

        // Since 2.23.0 (audit TE-L2): the questions they asked, answered or withdrew keep their content and lose the user;
        // with `$anonymise` their name goes from those rows and from the recipient rows of their subject ids.
        $this->questions?->detachUser($user, $anonymise);
        // Since 3.2.0 (CU-2, design §16): created_by_id / started_by_id of import plans go.
        $userId = SyncUser::id($user);
        if ($userId !== null) {
            $this->plans?->forgetUser($userId);
        }

        return $total->plus($this->detachContent($user, $anonymise))
            // Owner rule (audit GWd-M2): the user's manual time stays, with their name unless it is forgotten.
            ->plus(new ReassignReport(timeEntries: $this->timeEntries->detachUser($user, $anonymise)))
            // Since 3.21.0: a vote names the person, so it is deleted (the task's count follows).
            ->plus(new ReassignReport(votes: $this->votes?->forgetUser($user) ?? 0));
    }

    /**
     * Audit FP-M1: tasks and comments of the user that no sync row leads to (an unlinked board, a manual task) keep their
     * name snapshot and lose the user reference. Idempotent; loaded rows follow.
     */
    private function detachContent(object $user, bool $forgetName): ReassignReport
    {
        // Since 2.15.0: in a savepoint inside the host's transaction with the private entity manager (no-op otherwise).
        return TaskBoardSavepoint::write($this->entityManager, fn (): ReassignReport => $this->detachContentNow($user, $forgetName));
    }

    private function detachContentNow(object $user, bool $forgetName): ReassignReport
    {
        $label  = Text::cut(UserLabel::display($user), Task::USER_NAME_MAX);
        $counts = [];
        foreach ([[Task::class, 'creator', 'creatorName'], [TaskComment::class, 'author', 'authorName'], [TaskBoard::class, 'creator', 'creatorName'], [TaskDocument::class, 'creator', 'creatorName'], [TaskChangeHistory::class, 'user', 'userName']] as [$class, $field, $name]) {
            // Since 2.15.0 (audit OC-M2, user_reference: id): the rows of exactly this id, by primary key.
            // Since 2.15.1 (audit OC Low): the primary keys go 500 per statement, far below PostgreSQL's 65,535 parameters.
            [$where, $batches] = $this->users instanceof TaskBoardUsers && $this->users->idMode()
                ? ['x.id IN (:match)', array_chunk(TaskBoardUsers::exactRowIds($this->entityManager, $class, $field, TaskBoardUsers::exactId($user)), ExactKey::CHUNK)]
                : ['x.' . $field . ' = :match', [$user]];
            $count = 0;
            foreach ($batches as $match) {
                // Rows written before 1.25 have no snapshot yet: they get the current name first.
                $this->entityManager->createQuery('UPDATE ' . $class . ' x SET x.' . $name . ' = :label WHERE ' . $where . ' AND x.' . $name . ' IS NULL')
                    ->setParameter('label', $forgetName ? null : $label)->setParameter('match', $match)->execute();
                // Since 2.18.0: a forgotten history row loses its actor label too (it may name the person).
                $forget = $forgetName ? ', x.' . $name . ' = NULL' . ($class === TaskChangeHistory::class ? ', x.actorLabel = NULL' : '') : '';
                $count += (int) $this->entityManager->createQuery('UPDATE ' . $class . ' x SET x.' . $field . ' = NULL' . $forget . ' WHERE ' . $where)
                    ->setParameter('match', $match)->execute();
            }
            $counts[] = $count;
        }
        // Since 2.18.0 (Beacon spec 234): the last writer of tasks and comments, and with `$forgetName` that write's actor label.
        foreach ([Task::class, TaskComment::class] as $class) {
            [$where, $batches] = $this->users instanceof TaskBoardUsers && $this->users->idMode()
                ? ['x.id IN (:match)', array_chunk(TaskBoardUsers::exactRowIds($this->entityManager, $class, 'updatedBy', TaskBoardUsers::exactId($user)), ExactKey::CHUNK)]
                : ['x.updatedBy = :match', [$user]];
            foreach ($batches as $match) {
                $this->entityManager->createQuery('UPDATE ' . $class . ' x SET x.updatedBy = NULL' . ($forgetName ? ', x.actorLabel = NULL' : '') . ' WHERE ' . $where)
                    ->setParameter('match', $match)->execute();
            }
        }
        if ($forgetName) {
            $this->forgetMemberRows($user);
        }
        // The bulk updates bypass the identity map: loaded tasks and comments follow.
        $map = $this->entityManager->getUnitOfWork()->getIdentityMap();
        foreach ($map[Task::class] ?? [] as $task) {
            if ($task instanceof Task && SyncUser::same($task->getCreator(), $user)) {
                $task->detachCreator($forgetName);
            }
            if ($task instanceof Task && SyncUser::same($task->getUpdatedBy(), $user)) {
                $task->detachUpdatedBy($forgetName);
            }
        }
        foreach ([...$map[TaskBoard::class] ?? [], ...$map[TaskDocument::class] ?? []] as $row) {
            if (($row instanceof TaskBoard || $row instanceof TaskDocument) && SyncUser::same($row->getCreator(), $user)) {
                $row->detachCreator($forgetName);
            }
        }
        foreach ($map[TaskChangeHistory::class] ?? [] as $entry) {
            if ($entry instanceof TaskChangeHistory && SyncUser::same($entry->getUser(), $user)) {
                $entry->detachUser($forgetName);
            }
        }
        foreach ($map[TaskComment::class] ?? [] as $comment) {
            if ($comment instanceof TaskComment && SyncUser::same($comment->getAuthor(), $user)) {
                $comment->detachAuthor($forgetName);
            }
            if ($comment instanceof TaskComment && SyncUser::same($comment->getUpdatedBy(), $user)) {
                $comment->detachUpdatedBy($forgetName);
            }
        }
        $this->entityManager->flush();

        return new ReassignReport(creators: $counts[0], comments: $counts[1], boards: $counts[2], documents: $counts[3]);
    }

    /**
     * Audit HId-L4: since 1.29.0 a member row names its member by id in `context`; only older rows go by label.
     */
    private function forgetMemberRows(object $user): void
    {
        $types = [TaskChangeType::MemberAdded, TaskChangeType::MemberRemoved];
        // Exact values, not LIKE: an id may hold `_` or `%` (audit HN-L1).
        $id = SyncUser::id($user);
        if ($id !== null) {
            $contexts = array_map(static fn (TaskMemberRole $role): string => $role->value . ' user:' . $id, TaskMemberRole::cases());
            $this->entityManager->createQuery('UPDATE ' . TaskChangeHistory::class . ' h SET h.oldValue = NULL, h.newValue = NULL, h.context = NULL WHERE h.changeType IN (:types) AND h.context IN (:contexts)')
                ->setParameter('types', $types)->setParameter('contexts', $contexts)->execute();
        }
        foreach (['oldValue', 'newValue'] as $field) {
            // Since 3.34.0: the shown label, and the e-mail-first label older rows were written with (matching only).
            $this->entityManager->createQuery('UPDATE ' . TaskChangeHistory::class . ' h SET h.' . $field . ' = NULL WHERE h.changeType IN (:types) AND h.' . $field . ' IN (:labels) AND (h.context IS NULL OR h.context NOT LIKE :marked)')
                ->setParameter('types', $types)->setParameter('labels', array_values(array_unique([UserLabel::display($user), UserLabel::of($user)])))->setParameter('marked', '% user:%')->execute();
        }
    }

    /**
     * The person on each connection from the cursor on, one batch at a time, under each board's lock.
     *
     * @param list<TaskBoardConnection> $connections
     * @param bool $projectOnly re-projection: a board the target cannot view is skipped
     */
    private function walk(TaskSyncPerson $person, ?object $target, object $fallback, array $connections, ?int $batchSize, ReassignCursor $cursor, bool $projectOnly = false): ReassignReport
    {
        $batchSize = max(1, $batchSize ?? $this->defaultBatchSize);
        $report    = new ReassignReport();
        $last      = $cursor->lastItemId;
        for ($index = $cursor->boardIndex; $index < count($connections); ++$index) {
            $connection = $connections[$index];
            $board      = $connection->getBoard();
            $projected  = $target !== null && $this->accessChecker->canViewBoard($target, $board) && $this->resolver->isCandidate($board, $target) && !$this->directories->isAttributionOnly($board, $target) ? $target : null;
            if ($target !== null && $projected === null) {
                $report = $report->plus(new ReassignReport(notProjected: 1));
                // Re-projection only ever adds rows where the user can view the board now; it never rewrites others.
                if ($projectOnly) {
                    $last = '';
                    continue;
                }
            }
            $now = $this->clock->now();
            if (!$this->store->acquireLock($connection, $cursor->reassignId, $now, $now->sub(new DateInterval(self::STALE_AFTER)))) {
                return $report->plus(new ReassignReport(busyBoards: 1))->withCursor(new ReassignCursor($cursor->reassignId, $cursor->previousUserId, $cursor->personIndex, $index, $last));
            }
            try {
                $step = $this->projection->apply($person, $projected, $fallback, $connection, $last, $batchSize);
            } finally {
                $this->store->releaseLock($connection->getId(), $cursor->reassignId);
            }
            $report = $report->plus($step['report']);
            if (!$step['done']) {
                return $report->withCursor(new ReassignCursor($cursor->reassignId, $cursor->previousUserId, $cursor->personIndex, $index, $step['lastItemId']));
            }
            $last = '';
        }

        return $report->withCursor(null);
    }

    /**
     * @template T of object
     *
     * @param T $row
     *
     * @return T
     */
    private function own(object $row): object
    {
        return $this->rows instanceof TaskBoardEntityManager ? $this->rows->attach($row) : $row;
    }
}
