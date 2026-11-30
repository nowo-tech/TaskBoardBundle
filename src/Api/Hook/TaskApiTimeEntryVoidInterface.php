<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Hook;

use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiTimeEntry;

/**
 * Since 3.9.0 (owner D-20261129-21): optional capability of the time store (`api.hooks.time_entries`) — void and unvoid
 * one of the token's own entries (`POST /v2/team/{team_id}/time_entries/{timer_id}/void` and `/unvoid`, with a required
 * `reason` the bundle already checked: 1–500 characters, trimmed). A voided entry stays listed (`voided: true`) and counts
 * in no total. A store without it answers both routes with 403 `TIME_003`. {@see ManualTaskApiTimeEntries} has it.
 * Own entries only (another person's entry is 404); the edit right on the task still applies (403), and never in a locked
 * or submitted period (409 `TIME_004`). Voiding a voided entry (or unvoiding a counting one) changes nothing and answers
 * the entry as it is.
 */
interface TaskApiTimeEntryVoidInterface
{
    /**
     * @throws TaskApiRefusal
     */
    public function void(TaskApiPrincipal $principal, string $entryId, string $reason): TaskApiTimeEntry;

    /**
     * @throws TaskApiRefusal
     */
    public function unvoid(TaskApiPrincipal $principal, string $entryId, string $reason): TaskApiTimeEntry;
}
