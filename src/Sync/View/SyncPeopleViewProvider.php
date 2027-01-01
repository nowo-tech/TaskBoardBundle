<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\View;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\EventListener\TaskBoardRequestBoundarySubscriber;
use Nowo\TaskBoardBundle\Port\Internal\SyncPersonResolverInterface;
use Nowo\TaskBoardBundle\Port\Ports;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncComment;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPerson;
use Nowo\TaskBoardBundle\Sync\People\PersonToken;
use Nowo\TaskBoardBundle\Sync\SyncTaskDetailsWriter;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use SortDirection;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_chunk;
use function array_keys;
use function array_map;
use function explode;
use function is_array;
use function is_string;
use function iterator_to_array;
use function spl_object_id;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Since 1.25: view models of the remote people of a synced task (Twig `task_board_sync_creator(task)`,
 * `task_board_sync_comment_author(comment)`, `task_board_sync_unmatched(task, role)`). Reads the sync rows only;
 * memoised per request (cleared at every request, message and command boundary by
 * {@see TaskBoardRequestBoundarySubscriber} and by `kernel.reset`, so a worker
 * never serves an earlier request's rows). Names are shown, never logged.
 */
final class SyncPeopleViewProvider implements ResetInterface
{
    /** Since 3.16.0: the most tasks one creator query reads (an IN list every database accepts). */
    public const BATCH = 500;

    /** @var array<string, false|TaskSyncItem> */
    private array $items = [];

    /** @var array<string, false|TaskSyncComment> Since 3.35.1: by comment id (false: a local comment). */
    private array $comments = [];

    /** @var array<string, TaskSyncComment> Since 3.35.1: by sync item and remote id, to find the comment a reply answers. */
    private array $remoteComments = [];

    /** @var array<string, array{0: bool, 1: bool}> Since 3.16.0: per user and board (the access decisions of a page's cards). */
    private array $views = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TaskBoardResourceAccessChecker $accessChecker,
        private readonly ?TranslatorInterface $translator = null,
        private readonly ?string $userClass = null,
        // Since 1.28.0: tells who is shown for attribution only.
        private readonly ?SyncPersonResolverInterface $resolver = null,
        // Since 2.15.0 (database.user_reference).
        private readonly ?TaskBoardUsers $users = null,
    ) {
    }

    /** The remote creator of an imported task; null for a task the sync did not create or whose creator is unknown. */
    public function creatorOf(Task $task): ?SyncPersonView
    {
        $person = $this->item($task)?->getCreatorPerson();

        return $person instanceof TaskSyncPerson ? $this->view($person, $task) : null;
    }

    /**
     * Since 3.16.0 (TB-SYNC-CREATOR): reads the sync items of `$tasks` and their creator people (and directories) in one
     * query per {@see self::BATCH} tasks, so the {@see self::creatorOf()} / {@see self::externalCreatorsOf()} calls of a
     * page's cards and rows read memory. Tasks already read are skipped.
     *
     * @param iterable<Task> $tasks
     */
    public function preloadCreators(iterable $tasks): void
    {
        $ids = [];
        foreach ($tasks as $task) {
            if (!isset($this->items[$task->getId()])) {
                $ids[$task->getId()] = $task;
            }
        }
        foreach (array_chunk(array_map(strval(...), array_keys($ids)), self::BATCH) as $chunk) {
            /** @var list<TaskSyncItem> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('i', 'p', 'd')->from(TaskSyncItem::class, 'i')
                ->leftJoin('i.creatorPerson', 'p')->leftJoin('p.directory', 'd')
                ->where('i.task IN (:tasks) OR i.detachedTask IN (:tasks)')->setParameter('tasks', $chunk)
                ->orderBy('i.remoteUpdatedAt', SortDirection::Descending)
                ->getQuery()->getResult();
            // Most recent first: the first item of a task wins, as in item().
            foreach ($rows as $row) {
                foreach ([$row->getTask(), $row->getDetachedTask()] as $owner) {
                    $key = $owner?->getId();
                    if ($key !== null && isset($ids[$key]) && !isset($this->items[$key])) {
                        $this->items[$key] = $row;
                    }
                }
            }
            foreach ($chunk as $id) {
                $this->items[$id] ??= false;
            }
        }
    }

    /**
     * Since 3.16.0 (TB-SYNC-CREATOR): the remote creators of `$tasks` who are no member here — external, unmatched, or
     * mapped to someone who cannot view the board (`SyncPersonView::$external`), by task id; tasks whose creator is a
     * member (or unknown, or that the sync did not create) are left out. Batched ({@see self::preloadCreators()}).
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, SyncPersonView>
     */
    public function externalCreatorsOf(iterable $tasks): array
    {
        $tasks = is_array($tasks) ? $tasks : iterator_to_array($tasks, false);
        $this->preloadCreators($tasks);
        $creators = [];
        foreach ($tasks as $task) {
            $view = $this->creatorOf($task);
            if ($view instanceof SyncPersonView && $view->external) {
                $creators[$task->getId()] = $view;
            }
        }

        return $creators;
    }

    /**
     * Since 3.16.0 (TB-SYNC-CREATOR): the options of the list's *Created by* filter for `$tasks`, token => label
     * ({@see TaskCreatorChoices::choices()}). Batched.
     *
     * @param iterable<Task> $tasks
     *
     * @return array<string, string>
     */
    public function creatorChoices(iterable $tasks): array
    {
        $tasks = is_array($tasks) ? $tasks : iterator_to_array($tasks, false);

        return TaskCreatorChoices::choices($tasks, $this->externalCreatorsOf($tasks), $this->translator, $this->users);
    }

    /**
     * Since 3.35.1: reads the sync rows of `$comments`, of the comments they answer, and the people of both, in one query
     * per {@see self::BATCH} comments, so {@see self::commentAuthorOf()} and {@see self::commentMetaOf()} read memory.
     * Comments already read are skipped.
     *
     * @param iterable<TaskComment> $comments
     */
    public function preloadComments(iterable $comments): void
    {
        $ids = [];
        foreach ($comments as $comment) {
            if (!isset($this->comments[$comment->getId()])) {
                $ids[$comment->getId()] = true;
            }
        }
        foreach (array_chunk(array_map(strval(...), array_keys($ids)), self::BATCH) as $chunk) {
            /** @var list<TaskSyncComment|null> $rows the comments and, next to each, the one it answers */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('c', 'a', 'ad', 's', 'sd', 'p', 'pa', 'pad')->from(TaskSyncComment::class, 'c')
                ->leftJoin('c.authorPerson', 'a')->leftJoin('a.directory', 'ad')
                ->leftJoin('c.assigneePerson', 's')->leftJoin('s.directory', 'sd')
                ->leftJoin(TaskSyncComment::class, 'p', Join::WITH, 'p.item = c.item AND p.remoteId = c.parentRemoteId')
                ->leftJoin('p.authorPerson', 'pa')->leftJoin('pa.directory', 'pad')
                ->where('c.comment IN (:comments)')->setParameter('comments', $chunk)
                ->getQuery()->getResult();
            foreach ($rows as $row) {
                if ($row instanceof TaskSyncComment) {
                    $this->comments[$row->getComment()->getId()]                                 = $row;
                    $this->remoteComments[$row->getItem()->getId() . "\0" . $row->getRemoteId()] = $row;
                }
            }
            foreach ($chunk as $id) {
                $this->comments[$id] ??= false;
            }
        }
    }

    private function syncComment(TaskComment $comment): ?TaskSyncComment
    {
        $this->preloadComments([$comment]);
        $sync = $this->comments[$comment->getId()] ?? false;

        return $sync instanceof TaskSyncComment ? $sync : null;
    }

    /** The remote author of an imported comment; null for a local comment or a 1.23 one with the prefix line. */
    public function commentAuthorOf(TaskComment $comment): ?SyncPersonView
    {
        $person = $this->syncComment($comment)?->getAuthorPerson();

        return $person instanceof TaskSyncPerson ? $this->view($person, $comment->getTask()) : null;
    }

    /**
     * Since 1.27.0 (TB-SYNC-3): what the provider has besides the synced fields (the item's `remote_meta`): customId,
     * points, doneAt / closedAt, startHasTime / dueHasTime, path, estimates (`{name, minutes}`), recurrence and
     * statusHistory (`{status, since, minutes, current}`), plus `provider`. Empty for a task the sync did not write.
     *
     * @return array<string, mixed>
     */
    public function detailsOf(Task $task): array
    {
        $item = $this->item($task);
        $meta = $item?->getRemoteMeta() ?? [];

        unset($meta[SyncTaskDetailsWriter::META_DETAIL_READ], $meta[SyncTaskDetailsWriter::META_REPLIES_READ], $meta[SyncTaskDetailsWriter::META_REPLIES_PROGRESS]);
        if (!$item instanceof TaskSyncItem || ($meta === [] && $item->getCustomId() === null)) {
            return [];
        }
        if ($item->getCustomId() !== null) {
            $meta['customId'] = $item->getCustomId();
        }
        if (is_array($meta['estimates'] ?? null)) {
            $meta['estimates'] = array_map(fn (array $estimate): array => ['name' => $this->personLabel((string) $estimate['person']), 'minutes' => $estimate['minutes']], $meta['estimates']);
        }

        // Since 1.28.0: stored JSON is read back as if remote: a colour reaches a style attribute only as plain hex.
        if (is_array($meta['tagColours'] ?? null)) {
            $meta['tagColours'] = array_filter(array_map(static fn (mixed $colours): array => is_array($colours) ? array_filter($colours, static fn (mixed $value): bool => is_string($value) && preg_match('/^#[0-9A-Fa-f]{3,8}$/D', $value) === 1) : [], $meta['tagColours']));
        }

        return $meta + ['provider' => $item->getConnection()->getProvider()];
    }

    /**
     * Since 1.27.0: the label of a {@see PersonToken}: the person's name (anonymised when forgotten), `#<id>` without a
     * directory, `—` for a person no longer there.
     */
    public function personLabel(string $token): string
    {
        if (str_starts_with($token, PersonToken::REF_PREFIX)) {
            return '#' . substr($token, strlen(PersonToken::REF_PREFIX));
        }
        $label = $this->tokenLabel($token);

        return $label === $token ? '—' : $label;
    }

    /**
     * Since 1.27.0 (TB-SYNC-3): the thread and action item of an imported comment — `reply` (it answers another
     * comment), `replyTo` (that comment's remote author, when known), `resolved` (null = not an action item),
     * `assignee` (who it is assigned to) and `remoteEditedAt`. Null for a local comment.
     *
     * @return array{reply: bool, replyTo: SyncPersonView|null, resolved: bool|null, assignee: SyncPersonView|null, remoteEditedAt: DateTimeImmutable|null}|null
     */
    public function commentMetaOf(TaskComment $comment): ?array
    {
        $sync = $this->syncComment($comment);
        if (!$sync instanceof TaskSyncComment) {
            return null;
        }
        $task     = $comment->getTask();
        $parentId = $sync->getParentRemoteId();
        $parent   = $parentId === null ? null : $this->remoteComments[$sync->getItem()->getId() . "\0" . $parentId] ?? null;
        $replyTo  = $parent?->getAuthorPerson();
        $assignee = $sync->getAssigneePerson();

        return [
            'reply'          => $parentId !== null,
            'replyTo'        => $replyTo instanceof TaskSyncPerson ? $this->view($replyTo, $task) : null,
            'resolved'       => $sync->isResolved(),
            'assignee'       => $assignee instanceof TaskSyncPerson ? $this->view($assignee, $task) : null,
            'remoteEditedAt' => $sync->getRemoteUpdatedAt(),
        ];
    }

    /**
     * People assigned (or watching) in the provider who are not written as task members ("Also assigned in ClickUp").
     *
     * @return list<SyncPersonView>
     */
    public function unmatchedOf(Task $task, string $role = 'assignee'): array
    {
        $item = $this->item($task);
        if (!$item instanceof TaskSyncItem || TaskMemberRole::tryFrom($role) === null) {
            return [];
        }
        $views = [];
        foreach ($item->unmatchedPeople($role) as $personId) {
            $person = $this->entityManager->find(TaskSyncPerson::class, $personId);
            if ($person instanceof TaskSyncPerson) {
                $views[] = $this->view($person, $task);
            }
        }

        return $views;
    }

    /**
     * A history token as a label: `person:<id>` → the person's name (anonymised when forgotten), `user:<id>` → the
     * user's label; anything else unchanged.
     */
    public function tokenLabel(string $token): string
    {
        [$kind, $id] = explode(':', $token, 2) + [1 => ''];
        if ($kind === 'person') {
            $person = $this->entityManager->find(TaskSyncPerson::class, $id);

            return $person instanceof TaskSyncPerson ? $this->name($person) : $token;
        }
        if ($kind === 'user' && $this->userClass !== null && $id !== '') {
            /** @var class-string $class */
            $class = $this->userClass;
            // Since 2.15.0: through user_directory with user_reference: id (user_class is no Doctrine entity).
            $user = $this->users instanceof TaskBoardUsers && $this->users->idMode() ? $this->users->find($id) : $this->entityManager->find($class, $id);

            return $user !== null ? UserLabel::display($user) : $token;
        }

        return $token;
    }

    public function reset(): void
    {
        $this->items          = [];
        $this->comments       = [];
        $this->remoteComments = [];
        $this->views          = [];
    }

    private function item(Task $task): ?TaskSyncItem
    {
        $key = $task->getId();
        // Since 2.3.0 (spec 217): a task moved off its board still reads its tombstone, read-only. One query either way.
        $item = $this->items[$key] ??= $this->entityManager->createQueryBuilder()
            ->select('i')->from(TaskSyncItem::class, 'i')
            ->where('i.task = :task OR i.detachedTask = :task')->setParameter('task', $task)
            ->orderBy('i.remoteUpdatedAt', SortDirection::Descending)->setMaxResults(1)
            ->getQuery()->getOneOrNullResult() ?? false;

        return $item instanceof TaskSyncItem ? $item : null;
    }

    private function view(TaskSyncPerson $person, Task $task): SyncPersonView
    {
        $provider = $person->getDirectory()->getProvider();
        $user     = $person->getMappedUser();
        $access   = null;
        // Since 1.28.0: attribution to a host user the board does not give access to: their label, nothing else.
        $attribution = false;
        if ($user !== null) {
            [$access, $attributionOnly] = $this->accessOf($user, $task);
            $attribution                = $attributionOnly && !$person->isAnonymised();
        }
        if ($attribution) {
            $access = false;
        }

        return new SyncPersonView(
            personId: $person->getId(),
            name: $attribution && $user !== null ? UserLabel::display($user) : $this->name($person),
            provider: $provider,
            external: $access !== true,
            anonymised: $person->isAnonymised(),
            boardAccess: $access,
            attributionOnly: $attribution,
        );
    }

    /**
     * Since 3.16.0: whether a host user may view the task's board, and whether they are shown for attribution only —
     * decided once per user and board for a page of cards (memoised per request, cleared with the items).
     *
     * @return array{0: bool, 1: bool}
     */
    private function accessOf(object $user, Task $task): array
    {
        $board = $task->getBoard();

        $key = $user::class . "\0" . (ActorId::of($user) ?? '#' . spl_object_id($user)) . "\0" . $board->getId();

        return $this->views[$key] ??= [
            $this->accessChecker->canViewBoard($user, $board),
            $this->resolver instanceof SyncPersonResolverInterface && Ports::isAttributionOnly($this->resolver, $board, $user),
        ];
    }

    /** The display name; an anonymised person is "Former <provider> user #n" (translated). */
    private function name(TaskSyncPerson $person): string
    {
        if (!$person->isAnonymised()) {
            return $person->getName();
        }
        $number   = (string) $person->anonymousNumber();
        $provider = $person->getDirectory()->getProvider();
        if (!$this->translator instanceof TranslatorInterface) {
            return 'Former ' . $provider . ' user #' . $number;
        }

        return $this->translator->trans('task_board.sync.people.former_user', ['%provider%' => $this->translator->trans('task_board.sync.provider.' . $provider, [], 'NowoTaskBoardBundle'), '%number%' => $number], 'NowoTaskBoardBundle');
    }
}
