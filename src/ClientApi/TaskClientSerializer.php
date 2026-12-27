<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiChecklistOperations;
use Nowo\TaskBoardBundle\Api\Security\TaskApiGuard;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTaskPage;
use Nowo\TaskBoardBundle\Api\Value\TaskApiUser;
use Nowo\TaskBoardBundle\ClientApi\Text\TaskTextTokens;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\TaskBoardWebUrls;
use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Link\TaskObjectLinkResolver;
use Nowo\TaskBoardBundle\Link\TaskObjectLinkVisibilityInterface;
use Nowo\TaskBoardBundle\Member\MemberBadge;
use Nowo\TaskBoardBundle\Member\MemberBadges;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskCommentPolicy;
use Nowo\TaskBoardBundle\Support\ColumnTypes;

use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function intdiv;
use function mb_strlen;
use function mb_strtoupper;
use function mb_substr;
use function preg_match;
use function str_starts_with;
use function trim;
use function usort;

/**
 * Since 3.4.0 (client API v1, §4.4 / §4.5 of the Beacon Desktop tasks design): the JSON of a task card, a task's detail,
 * a board and a person, for the reader of the request (R2). People are the host's public ids with the name and avatar
 * the host shows this reader (never an e-mail); another task (parent, subtask, dependency) is shown only when the reader
 * may open it, else `{visible: false}` with nothing else; a host-object link only when
 * {@see TaskObjectLinkVisibilityInterface} lets the reader see it (deny by default); text as tokens/1. Dates RFC 3339
 * in UTC (`Z`). Stateless.
 *
 * @internal
 */
final readonly class TaskClientSerializer
{
    public function __construct(
        private TaskTextTokens $text,
        private TaskApiGuard $guard,
        private TaskBoardResourceAccessChecker $access,
        private TaskObjectLinkResolver $objectLinks,
        // Since 3.22.0: `permissions.canVote`.
        private TaskCommentPolicy $comments,
        private ?TaskObjectLinkVisibilityInterface $linkVisibility = null,
        // Since 3.20.0 (Beacon Desktop): `webUrl` of boards, tasks and comments.
        private ?TaskBoardWebUrls $webUrls = null,
        // Since 3.25.0 (Beacon spec 234): the people's `badges` (the host's member_badge_provider).
        private ?MemberBadges $badges = null,
    ) {
    }

    /**
     * Since 3.25.0 (Beacon spec 234): one member badge call for the members of `$tasks` and `$users` (comment authors),
     * before their cards, details or comments are serialized. Without a provider nothing is asked.
     *
     * @param iterable<Task> $tasks
     * @param iterable<object|null> $users
     */
    public function primeBadges(iterable $tasks, iterable $users = []): void
    {
        $people = [];
        foreach ($tasks as $task) {
            foreach ($task->getMembers() as $member) {
                $people[] = $member->getUser();
            }
        }
        foreach ($users as $user) {
            $people[] = $user;
        }
        $this->badges?->prime($people);
    }

    /**
     * A person as the reader may see them: `{id, name, initials, avatarUrl}`; null when the host leaves them out.
     *
     * @return array{id: string, name: string, initials: string, avatarUrl: string|null}|null
     */
    public function user(?TaskApiUser $user): ?array
    {
        if (!$user instanceof TaskApiUser) {
            return null;
        }
        $initials = '';
        foreach (array_values(array_filter(explode(' ', trim($user->username)), static fn (string $word): bool => $word !== '')) as $index => $word) {
            if ($index < 2) {
                $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            }
        }

        return ['id' => $user->id, 'name' => $user->username, 'initials' => $initials, 'avatarUrl' => TaskTextTokens::safeUrl($user->profilePicture)];
    }

    /**
     * A column: `{id, name, color, icon, type, humansOnly, position}`.
     *
     * @param list<BoardColumn> $columns the board's columns in order
     *
     * @return array<string, mixed>
     */
    public function column(BoardColumn $column, array $columns): array
    {
        return [
            'id'         => $column->getId(),
            'name'       => $column->getName(),
            'color'      => $column->getColor(),
            'icon'       => $column->getIcon(),
            'type'       => ColumnTypes::of($column, $columns)->value,
            'humansOnly' => $column->isHumansOnly(),
        ];
    }

    /**
     * A board: `{id, title, icon, color, archived, group, columns, permissions, votesEnabled, webUrl}` (since 3.22.0
     * `votesEnabled`: whether its cards take votes), and `counts` when given (the open
     * tasks the reader may open; only `GET boards/{id}` counts, audit ZCS-L2). Since 3.20.0 `webUrl` ({@see TaskBoardWebUrls}).
     *
     * @param array{open: int, capped: bool}|null $counts
     * @param array{type: string, id: string, label: string}|null $group
     * @param string|null $contextKey since 3.20.0: the client API context of the request, for the web URL resolver
     *
     * @return array<string, mixed>
     */
    public function board(TaskBoard $board, object $reader, ?array $counts, ?array $group, ?string $contextKey = null): array
    {
        $columns = ColumnTypes::ordered($board);
        $canEdit = $this->access->canEditBoard($reader, $board);

        return [
            'id'           => $board->getId(),
            'title'        => $board->getName(),
            'icon'         => $board->getIcon(),
            'color'        => null,
            'archived'     => false,
            'group'        => $group,
            'columns'      => array_map(fn (BoardColumn $column): array => $this->column($column, $columns), $columns),
            'permissions'  => ['canCreate' => $canEdit, 'canMove' => $canEdit],
            'votesEnabled' => $board->isVotesEnabled(),
            'webUrl'       => $this->webUrls?->board($reader, $board, $contextKey),
        ] + ($counts === null ? [] : ['counts' => $counts]);
    }

    /**
     * A task card (lists and board columns). Since 3.20.0 `webUrl` ({@see TaskBoardWebUrls}; null without a reader).
     *
     * @param array<string, int> $openQuestions by task id
     * @param array<string, true> $waiting task ids with a question waiting for the reader
     * @param array<string, int> $commentCounts by task id
     * @param object|null $reader since 3.20.0: the reader, for `webUrl`
     * @param string|null $contextKey since 3.20.0: the client API context of the request
     * @param bool $writes since 3.22.0: whether the token may write (scope `task-board:write`), for `permissions.canVote`
     *
     * @return array<string, mixed>
     */
    public function card(Task $task, TaskApiTaskPage $page, array $openQuestions = [], array $waiting = [], array $commentCounts = [], ?object $reader = null, ?string $contextKey = null, bool $writes = false): array
    {
        $board   = $task->getBoard();
        $columns = ColumnTypes::ordered($board);
        $column  = $task->getColumn();
        $subtask = ['total' => 0, 'done' => 0];
        $items   = ['total' => 0, 'done' => 0];
        // The page's subtasks are the open (not archived) ones.
        foreach ($page->subtasks[$task->getId()] ?? [] as $child) {
            $done = $child->isCompleted() ? 1 : 0;
            if (TaskApiChecklistOperations::checklistNameOf($child) !== null) {
                $items = ['total' => $items['total'] + 1, 'done' => $items['done'] + $done];
            } else {
                $subtask = ['total' => $subtask['total'] + 1, 'done' => $subtask['done'] + $done];
            }
        }
        $spentSeconds = $task->getTotalTimeSeconds() + ($page->manualMinutes[$task->getId()] ?? 0) * 60;

        return [
            'id'               => $task->getId(),
            'number'           => $task->getNumber(),
            'title'            => $task->getTitle(),
            'boardId'          => $board->getId(),
            'column'           => $column instanceof BoardColumn ? ['id' => $column->getId(), 'name' => $column->getName(), 'icon' => $column->getIcon(), 'type' => ColumnTypes::of($column, $columns)->value] : null,
            'priority'         => $task->getPriority()->value,
            'color'            => $task->getColor(),
            'tags'             => array_values(array_filter($task->getTags(), static fn (string $tag): bool => !str_starts_with($tag, TaskApiChecklistOperations::TAG_PREFIX))),
            'startAt'          => self::date($task->getStartAt()),
            'dueAt'            => self::date($task->getDueAt()),
            'allDay'           => self::allDay($task),
            'assignees'        => $this->people($task, $page, TaskMemberRole::Assignee),
            'subtaskSummary'   => $subtask,
            'checklistSummary' => $items,
            'openQuestions'    => $openQuestions[$task->getId()] ?? 0,
            'waitingForMe'     => isset($waiting[$task->getId()]),
            'comments'         => $commentCounts[$task->getId()] ?? 0,
            'estimateMinutes'  => $task->getEstimatedMinutes(),
            'timeSpentMinutes' => intdiv($spentSeconds, 60),
            'archived'         => $task->isArchived(),
            'completed'        => $task->isCompleted(),
            'revision'         => $task->getRevision(),
            // Since 3.21.0: the votes of a card on a board with votes on (null: votes off) and whether the reader voted.
            'votes'     => $page->voteCounts[$task->getId()] ?? null,
            'voted'     => isset($page->votedTasks[$task->getId()]),
            'updatedAt' => self::date($task->getUpdatedAt()),
            'webUrl'    => $reader === null ? null : $this->webUrls?->task($reader, $task, $contextKey),
            // Since 3.22.0: whether the vote button works for this reader (the same rule as the vote route).
            'permissions' => ['canVote' => $writes && $reader !== null && $board->isVotesEnabled() && !$task->isArchived() && $this->comments->canVote($reader, $task)],
        ];
    }

    /**
     * A task's detail: the card plus its text, parent, members, checklists, links, dependencies, provenance and what the
     * reader may do.
     *
     * @param array<string, int> $openQuestions
     * @param array<string, true> $waiting
     * @param array<string, int> $commentCounts
     * @param list<TaskDependency> $dependencies every dependency of the task (the other end shown only when visible)
     *
     * @return array<string, mixed>
     */
    public function detail(Task $task, TaskApiTaskPage $page, TaskClientCall $call, array $openQuestions = [], array $waiting = [], array $commentCounts = [], array $dependencies = []): array
    {
        $reader    = $call->principal->user;
        $parent    = $task->getParent();
        $canEdit   = $this->access->canEditTask($reader, $task);
        $writes    = $call->principal->level->value === 'tasks';
        $checklist = [];
        foreach ($page->subtasks[$task->getId()] ?? [] as $child) {
            $name = TaskApiChecklistOperations::checklistNameOf($child);
            if ($name === null || $child->isArchived()) {
                continue;
            }
            $checklist[$name]['name']    = $name;
            $checklist[$name]['items'][] = ['id' => $child->getId(), 'title' => $child->getTitle(), 'done' => $child->isCompleted(), 'revision' => $child->getRevision()];
        }
        $members = [];
        foreach ($task->getMembers() as $member) {
            $profile = $this->user($page->profileOf($member->getUser()));
            if ($profile !== null) {
                $members[] = ['user' => $profile + ['badges' => $this->badgesOf($member->getUser())], 'role' => $member->getMemberRole()->value];
            }
        }

        $card = $this->card($task, $page, $openQuestions, $waiting, $commentCounts, $reader, $call->contextKey, $writes);
        $card['permissions'] += [
            'canEdit'      => $writes && $canEdit,
            'canMove'      => $writes && $canEdit,
            'canComment'   => false,
            'canAssign'    => $writes && $canEdit,
            'canAsk'       => false,
            'canTrackTime' => $this->access->canTrackTime($reader, $task),
        ];

        return $card + [
            'description' => $this->text->of($task->getDescription(), $reader),
            // Since 3.30.0 (Beacon Desktop spec 318 FR-005): the stored Markdown as saved, byte for byte ("" without a
            // description), only for a caller who may edit the task (the `canEdit` rule); null for every other reader.
            // Raw source may hold references this reader cannot resolve: editors already see it in the web editor and a
            // round trip must keep them (SECURITY.md). Never on cards or lists; the detail's `revision` guards the PATCH.
            'descriptionSource' => $writes && $canEdit ? self::source($task->getDescription()) : null,
            'parent'            => $parent instanceof Task ? $this->otherTask($call, $parent) : null,
            'members'           => $members,
            'checklists'        => array_values($checklist),
            'links'             => array_map(fn (TaskLink $link): array => $this->link($link, $reader), self::ordered($task->getLinks()->toArray())),
            'dependencies'      => $this->dependencies($task, $dependencies, $call),
            'questions'         => ['open' => $openQuestions[$task->getId()] ?? 0, 'waitingForMe' => isset($waiting[$task->getId()])],
            'createdBy'         => $this->user($page->profileOf($task->getCreator())),
            'updatedBy'         => $this->user($page->profileOf($task->getUpdatedBy())),
            'channel'           => $task->getChannel()?->value,
            'createdAt'         => self::date($task->getCreatedAt()),
        ];
    }

    /**
     * Since 3.30.0: the stored description for `descriptionSource`, never changed: `""` without one, null when it is longer
     * than a `PATCH` accepts (`TaskClientInput::DESCRIPTION_MAX`, only possible for text saved by another channel), so the
     * client never gets a source it could not save back and falls back to tokens/1.
     */
    private static function source(?string $description): ?string
    {
        $description ??= '';

        return mb_strlen($description) > TaskClientInput::DESCRIPTION_MAX ? null : $description;
    }

    /**
     * A comment: `{id, author, body (tokens/1), createdAt, editedAt, canEdit, webUrl}`. Since 3.25.0 the author carries
     * `badges` (as the cards' assignees and the detail's members). Since 3.20.0 `webUrl`: its task's
     * `webUrl` (`$taskWebUrl`, asked once per page) with the comment's anchor.
     *
     * @return array<string, mixed>
     */
    public function comment(TaskComment $comment, ?TaskApiUser $author, object $reader, ?string $taskWebUrl = null): array
    {
        return [
            'id'        => $comment->getId(),
            'author'    => ($profile = $this->user($author)) === null ? null : $profile + ['badges' => $this->badgesOf($comment->getAuthor())],
            'body'      => $this->text->of($comment->getBody(), $reader),
            'createdAt' => self::date($comment->getCreatedAt()),
            'editedAt'  => self::date($comment->getEditedAt()),
            'canEdit'   => false,
            'webUrl'    => TaskBoardWebUrls::comment($taskWebUrl, $comment->getId()),
        ];
    }

    /**
     * Since 3.20.0: a task's `webUrl` for the reader (null without the web URL service), e.g. once for a page of comments.
     */
    public function taskWebUrl(object $reader, Task $task, ?string $contextKey = null): ?string
    {
        return $this->webUrls?->task($reader, $task, $contextKey);
    }

    /**
     * Another task as the reader may see it: `{id, number, title, visible: true}` or `{visible: false}`.
     *
     * @return array<string, mixed>
     */
    public function otherTask(TaskClientCall $call, Task $other): array
    {
        return $this->guard->canSeeTask($call->principal, $other)
            ? ['id' => $other->getId(), 'number' => $other->getNumber(), 'title' => $other->getTitle(), 'visible' => true]
            : ['visible' => false];
    }

    /**
     * Links in the order they were added (then by id): the same answer on every database.
     *
     * @param array<array-key, TaskLink> $links
     *
     * @return list<TaskLink>
     */
    private static function ordered(array $links): array
    {
        $links = array_values($links);
        usort($links, static fn (TaskLink $a, TaskLink $b): int => [$a->getCreatedAt(), $a->getId()] <=> [$b->getCreatedAt(), $b->getId()]);

        return $links;
    }

    /** RFC 3339 in UTC (`Z`), or null. */
    public static function date(?DateTimeInterface $date): ?string
    {
        return $date instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : null;
    }

    /** Whether the task's dates are days (midnight UTC): the bundle's date-only dates. */
    public static function allDay(Task $task): bool
    {
        $dates = array_values(array_filter([$task->getDueAt(), $task->getStartAt()]));
        foreach ($dates as $date) {
            if (DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format('H:i:s') !== '00:00:00') {
                return false;
            }
        }

        return $dates !== [];
    }

    /**
     * Since 3.25.0 (Beacon spec 234): a person's member badges, `[{label, variant, title, icon}]` (plain text, an
     * allow-listed variant); `[]` without a provider. Asked from the memo of {@see self::primeBadges()}.
     *
     * @return list<array{label: string, variant: string, title: string|null, icon: string|null}>
     */
    private function badgesOf(?object $user): array
    {
        return array_map(static fn (MemberBadge $badge): array => $badge->toArray(), $this->badges?->of($user) ?? []);
    }

    /**
     * Since 3.25.0 each person carries `badges` ({@see self::badgesOf()}).
     *
     * @return list<array{id: string, name: string, initials: string, avatarUrl: string|null, badges: list<array<string, string|null>>}>
     */
    private function people(Task $task, TaskApiTaskPage $page, TaskMemberRole $role): array
    {
        $people = [];
        foreach ($task->getMembers() as $member) {
            if ($member->getMemberRole() === $role) {
                $profile = $this->user($page->profileOf($member->getUser()));
                if ($profile !== null) {
                    $people[] = $profile + ['badges' => $this->badgesOf($member->getUser())];
                }
            }
        }

        return $people;
    }

    /**
     * @return array<string, mixed>
     */
    private function link(TaskLink $link, object $reader): array
    {
        $type = $link->getLinkType();
        if ($type === TaskLinkType::Attachment) {
            // Files through the client API come with 3.5.0.
            return ['type' => $type->value, 'visible' => false];
        }
        if ($link->isHostObject()) {
            $objectType = (string) $link->getObjectType();
            $objectId   = (string) $link->getObjectId();
            if (!$this->linkVisibility instanceof TaskObjectLinkVisibilityInterface || !$this->linkVisibility->visibleTo($reader, $objectType, $objectId)) {
                return ['type' => $type->value, 'visible' => false];
            }

            return ['type' => $type->value, 'objectType' => $objectType, 'url' => TaskTextTokens::safeUrl($this->objectLinks->url($link)), 'title' => $this->objectLinks->label($link), 'visible' => true];
        }
        $url = $link->getUrl();

        return ['type' => $type->value, 'url' => preg_match('~^https?://~i', $url) === 1 ? $url : null, 'title' => $link->getLabel() ?? $url, 'visible' => true];
    }

    /**
     * @param list<TaskDependency> $dependencies
     *
     * @return list<array<string, mixed>>
     */
    private function dependencies(Task $task, array $dependencies, TaskClientCall $call): array
    {
        $shown = [];
        foreach ($dependencies as $dependency) {
            // The caller passes the dependencies touching `$task` only.
            $outgoing = $dependency->getSourceTask()->getId() === $task->getId();
            $incoming = !$outgoing;
            $other    = $outgoing ? $dependency->getTargetTask() : $dependency->getSourceTask();
            $shown[]  = ['type' => $dependency->getDependencyType()->relation($incoming), 'task' => $this->otherTask($call, $other)];
        }

        return $shown;
    }
}
