<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\View;

use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Symfony\Contracts\Translation\TranslatorInterface;

use function asort;

use const SORT_FLAG_CASE;
use const SORT_STRING;

/**
 * Since 3.16.0 (TB-SYNC-CREATOR, `sync.creator.on_list`): the *Created by* values of the list view. A task is created by
 * its host creator (`user:<id>`) and, when a sync imported it from a creator who is no member here, by that provider
 * person (`person:<id>`, the token `TaskCriteria::createdBy()` accepts). Names only: a person's e-mail is never shown.
 * Stateless.
 */
final class TaskCreatorChoices
{
    public const USER_PREFIX = 'user:';

    /**
     * The creator tokens of one task.
     *
     * @return list<string>
     */
    public static function tokens(Task $task, ?SyncPersonView $external): array
    {
        $tokens = [];
        $userId = ActorId::of($task->getCreator());
        if ($userId !== null) {
            $tokens[] = self::USER_PREFIX . $userId;
        }
        if ($external instanceof SyncPersonView) {
            $tokens[] = TaskCriteria::PERSON_PREFIX . $external->personId;
        }

        return $tokens;
    }

    /**
     * The filter's options, token => label sorted by label: the host users who created the tasks and the provider people
     * who created them ("<name> (<provider>)").
     *
     * @param iterable<Task> $tasks
     * @param array<string, SyncPersonView> $external the external creators by task id (SyncPeopleViewProvider::externalCreatorsOf())
     * @param TaskBoardUsers|null $users the host users behind user references
     *
     * @return array<string, string>
     */
    public static function choices(iterable $tasks, array $external, ?TranslatorInterface $translator = null, ?TaskBoardUsers $users = null): array
    {
        $choices = [];
        foreach ($tasks as $task) {
            $creator = $task->getCreator();
            $userId  = ActorId::of($creator);
            if ($creator !== null && $userId !== null) {
                // A user reference (database.user_reference: id) reads the host user's name.
                $choices[self::USER_PREFIX . $userId] ??= UserLabel::display($users?->resolve($creator) ?? $creator);
            }
            $person = $external[$task->getId()] ?? null;
            if ($person instanceof SyncPersonView) {
                $provider = $translator?->trans('task_board.sync.provider.' . $person->provider, [], 'NowoTaskBoardBundle') ?? $person->provider;

                // A forgotten person's name already says the provider ("Former ClickUp user #3").
                $choices[TaskCriteria::PERSON_PREFIX . $person->personId] ??= $person->anonymised ? $person->name : $person->name . ' (' . $provider . ')';
            }
        }
        asort($choices, SORT_STRING | SORT_FLAG_CASE);

        return $choices;
    }
}
