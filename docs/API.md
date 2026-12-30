# Task API

A REST API shaped like ClickUp API v2, for scripts and agents with a personal token (spec 213, since 2.2). Off unless `api.enabled: true`. **Audit IA (2026-11-08): Pass-Low at `637494e`.**

With `api.enabled: false` a host gets no route, service, listener, parameter or table. Paths below are relative to `api.prefix` (default `/api/tasks`).

## Table of contents

- [Turning it on](#turning-it-on)
- [What a host provides](#what-a-host-provides)
- [Firewall](#firewall)
- [Access](#access)
  - [Logging time](#logging-time)
- [Read endpoints](#read-endpoints)
  - [Task numbers](#task-numbers)
  - [Several spaces at once (in process, since 2.22)](#several-spaces-at-once-in-process-since-222)
- [Write endpoints](#write-endpoints)
- [Column transitions, revisions and bulk updates (since 2.16)](#column-transitions-revisions-and-bulk-updates-since-216)
- [Management endpoints (Full)](#management-endpoints-full)
- [Trash (since 3.15)](#trash-since-315)
- [Task templates (since 2.16)](#task-templates-since-216)
- [Questions on tasks (since 2.23)](#questions-on-tasks-since-223)
- [Provenance fields (since 2.18)](#provenance-fields-since-218)
- [Changing a task's parent (since 2.20)](#changing-a-tasks-parent-since-220)
- [Idempotency](#idempotency)
- [Errors](#errors)
- [Differences from ClickUp](#differences-from-clickup)
  - [What the contract test pins](#what-the-contract-test-pins)
  - [Other differences](#other-differences)
- [Known differences from the UI](#known-differences-from-the-ui)
- [Material for a host's manual](#material-for-a-hosts-manual)

## Turning it on

1. Implement the hooks below and set them under `api.hooks`. Only `authenticator` is required to build; every other default denies, so a host sets them all.
2. Put the prefix behind a stateless firewall that authenticates the token (below).
3. Listen to `TaskBoardEvents::API_WRITE` (audit) and to `TaskBoardEvents::QUOTA_CHECK` (plan limits for task and board creates).
4. Create the `task_board_api_idempotency` table (`doctrine:migrations:diff`), unless you set `api.hooks.idempotency_store`; schedule `nowo:task-board:api:purge-idempotency`; call `forget()` when a token is revoked or its person erased.
5. Make the listeners of `TASK_ERASED` and `BOARD_DELETED` idempotent: a board deleted twice at once can fire them twice.

The full contract is `docs/openapi.yaml` (OpenAPI 3.1), kept in step with the routes by `ApiOpenApiTest`.

## What a host provides

The bundle stores no tokens. `api.hooks.authenticator` is required with `enabled: true`; every other hook has a default, and every default denies.

| `api.hooks.*` | Interface in `Nowo\TaskBoardBundle\Api\Hook` | Without it |
|---|---|---|
| `authenticator` | `TaskApiRequestAuthenticatorInterface` | The container does not build |
| `rate_limiter` | `TaskApiRateLimiterInterface` (since 3.10.0 optionally also `TaskApiKindRateLimiterInterface`: per-kind budgets `write`, `create`, `comment`, see [CLIENT-API](CLIENT-API.md#budgets)) | Every request 429 |
| `plan_gate` | `TaskApiPlanGateInterface` | 403 `PLAN_001` |
| `workspace` | `TaskApiWorkspaceInterface` | No teams or spaces, every board 404 |
| `users` | `TaskApiUsersInterface` | Nobody is known |
| `time_entries` | `TaskApiTimeStoreInterface` (list and log; tracked time is never deleted through the API) | 403 `TIME_001` |
| `attachments` | `TaskApiAttachmentStoreInterface` | 403 `FILE_001` |
| `idempotency_store` | `TaskApiIdempotencyStoreInterface` | The bundle's store, when writes arrive |

A listener on `TaskBoardEvents::API_WRITE` (`TaskApiWriteEvent`) audits each write. Since 3.25.0 (Beacon spec 235) a `task.update` or `task.bulk_update` also carries `changes`: `{field: {from, to}}` of the task fields that changed (a description only as `{changed: true, from_len, to_len}`, never its text; see USAGE "Events after writes"). Since 2.4.0 the event's `channel` (from `TaskApiPrincipal::$channel`) says where the call came from: `api` (default) or `mcp`, when the host's authenticator builds the principal for its MCP server with `channel: TaskApiPrincipal::CHANNEL_MCP`, derived from the call path and never from anything the client sends. The channel is a lowercase label (`[a-z][a-z0-9_]{0,31}`, else `InvalidArgumentException`) and changes no access decision.

## Firewall

The API must sit behind a **stateless firewall** whose security user is the token's user, as the access checkers read the security token. `security: false` answers 500 `SERVER_001` on every request. For a bad token the firewall lets the request through with no user, and adds no redirecting `access_control` on the path: the bundle answers, so all refusals share one shape.

```yaml
nowo_task_board:
    api:
        enabled: true
        prefix: /api/tasks
        host_decides_access: true   # only with security.resource_scoping: false, when your listeners decide access
        hooks:
            authenticator: App\Api\TaskApiAuthenticator
```

The build refuses `security.allow_unauthenticated: true`, and `security.resource_scoping: false` without `host_decides_access: true`: both would open every board to every token.

## Access

Each request: level ∩ the person's access ∩ where. In this order, and the first failure answers:

| Check | Answer |
|---|---|
| Out of reach: missing, outside where, no space for its tenant, no view access, for My tasks not its own | 404 `ACCESS_001`, always the same |
| The tasks module is not in the plan | 403 `PLAN_001` |
| The level may not | 403 `TOKEN_001` |
| The person may not | 403 `ACCESS_002` |

Levels are not a chain: *Read* changes nothing, while *My tasks* works on its own tasks. See `TaskApiCapability`.

**Where only narrows.** `TaskApiWhere::everything()` grants the person's whole reach: map a token's explicit "everything I can reach" to it, and **never an empty, missing or unreadable scope**, which must be `TaskApiWhere::limitedTo([], [])` (nothing). Access itself always comes from the checkers.

**Where.** `TaskApiWhere::limitedTo($tenantKeys, $boardIds)`: each entry grants on its own. A named tenant reaches all its boards; a named board is reached even when its tenant is not listed. Nothing else widens: the person's access, the workspace hook and the tenant check apply to it too.

**Tenancy.** With `tenancy.enabled`, a board is reached only when the bundle's tenant resolver opens its tenant for the person (the slug being the key), as the UI asks of the tenant in its URL, whatever the workspace hook answers. A board without a tenant is not served then, as in the UI.

**Notes for hosts.** The security-user check compares ids, not classes: a firewall user of another class with the same id would pass, so use one user class for the API's firewall. An `access_control` refusal on the API's path answers 403 `ACCESS_002`, not 401: add none there. A token whose user the access checker refuses answers 401 like a bad token and counts as a failed token.

### Logging time

Since 2.4.0, `POST /v2/team/{team_id}/time_entries` with a `tid` checks `TaskBoardResourceAccessChecker::canTrackTime()` where other task writes check `canEditTask()`. It dispatches `TASK_ACCESS_CHECK` with `TaskAccessCheckEvent::ACTION_TRACK_TIME` (`track_time`): `grant()` allows a person who may view the task to log time on it without editing it, `deny()` refuses an editor too (403 `ACCESS_002`) and sticks against a later listener's `grant()`, and with no answer (or a grant marked read-only) the edit right decides, as before 2.4.0. Reach and level are checked first, as for every task: *My tasks* logs time on its own tasks only, *Read* is refused (`TOKEN_001`). Listing time needs only the read level and is unchanged; deleting time is always refused (410 since 3.9.0: void it).

A `track_time` grant ignores a read-only board (as any explicit task grant does), so a listener that freezes boards should check that itself. A read-only mark from any listener on the `track_time` event cancels the grant and falls back to the edit right: listeners that mark tasks read-only should return early on `ACTION_TRACK_TIME` when the grant should apply. The task page's *Log time* form still needs the edit right.

## Read endpoints

Paths after `api.prefix`. *Level* is the least a token needs; the person's access and where still apply.

| Endpoint | Level | Notes |
|---|---|---|
| `GET /v2/user`, `GET /v2/team` | My tasks | A team lists no members |
| `GET /v2/team/{team_id}/space`, `GET /v2/space/{id}` | My tasks | Spaces where reaches and whose plan holds the module |
| `GET /v2/space/{id}/folder` | My tasks | Since 2.19.0: the space's folders, each with its `lists` (the boards in it the token may view) and a Markdown `content`; a where limited to boards sees only the folders that hold one of them (before 2.19.0 always empty) |
| `GET /v2/folder/{id}`, `GET /v2/folder/{id}/list` | My tasks | Since 2.19.0: one folder, or its lists. Another tenant's folder is 404 `ACCESS_001` |
| `GET /v2/space/{id}/list`, `GET /v2/list/{id}` | My tasks | Since 2.19.0 the space lists only its folderless boards, as ClickUp (`include_folders=true`, or `api.lists_include_folders: true` as the default, lists every board); a board's `folder` is its folder (`hidden: false`) or ClickUp's hidden folder. `task_count` counts only what the token may read; columns are `statuses`; `type` is the column's type since 2.19.0 (`open`, `custom`, `done`, `closed`; a board without types: first `open`, last `closed`, the rest `custom`) |
| `GET /v2/list/{id}/task`, `GET /v2/team/{team_id}/task` | My tasks (its own) | 100 per page from `page=0`, `last_page`; `archived`, `subtasks`, `include_closed`, `statuses[]`, `assignees[]`, `tags[]`, `due_date_gt`/`_lt`, `date_created_*`, `date_updated_*`, `date_done_*`, `order_by` (`id`, `created`, `updated`, `due_date`, `votes` since 3.21.0), `reverse`, `include_markdown_description`; on a team also `space_ids[]`, `list_ids[]` |
| `GET /v2/task/{id}` | My tasks (its own) | `include_subtasks`, `include_markdown_description`. Since 2.10.0, `custom_task_ids=true` with `space_id` or `list_id`: `{id}` is the task's number (see [Task numbers](#task-numbers)) |
| `GET /v2/task/{id}/comment` | My tasks (its own) | 25 per page, newest first; `start` and `start_id` of the oldest one shown give the next page |
| `GET /v2/task/{id}/member` | Read | Everyone attached to the task |
| `GET /v2/space/{id}/tag` | Read | Tags of the open tasks the token reaches |
| `GET /v2/list/{id}/field` | My tasks | Since 3.32.0 the level of `GET /v2/list/{id}` (*Read* before); definitions only, never a task's value. *My tasks* tokens receive the field definitions of every board they can view, including every option name of native and synced dropdown/labels fields, even fields none of their own tasks carry; hosts handing *My tasks* tokens to guests should take that into account. Since 2.19.0 the board's native fields first (its tenant's, then its own: `short_text`, `number`, `drop_down` with coloured options, `writable: true`), then the fields a provider sync imported (read-only) |
| `GET /v2/team/{team_id}/time_entries` | My tasks | The host's time store answers; `start_date`, `end_date`, `assignee`, `task_id` |

A malformed filter value is 400 `INPUT_002`. Unknown query parameters are ignored on reads. Each list answers in the same number of queries whatever the page holds (8 for a list's tasks, measured at 25 and 100 tasks), the tag filter included.

**Cost per board.** A team's lists and tasks ask the host's access decision once per board the team reaches (`BOARD_ACCESS_CHECK`, in Beacon a voter), and the plan gate once per space. The bundle's own queries stay the same with 1 board or 10; the host's checks grow with the boards.

**Time entries.** Without `task_id`, the bundle checks only the team: the host's time hook must keep to what the token's level and where reach, and to the people whose time the person may see. With `task_id`, the task goes through the guard first.

**What a page shows of other tasks.** Subtasks, dependencies and links are shown only when the token may open the other task too. For *My tasks*, the checklist items of its own tasks are shown whoever created them, as it manages those checklists.

**Order of checklist items and subtasks** (since 3.20.0). By `position`, then `created_at`, then `id` — in v1, v2, the client API and the web UI. Ticking an item moves it to the done column at that column's next free position, so siblings can share a position; positions are column-scoped and are not renumbered per parent (that would reorder the board's columns).

**Web links** (since 3.20.0). The client API (`/task-board/v1`) answers `webUrl` on boards, task cards, the task detail and comments, from the host port `TaskBoardWebUrlResolverInterface` (`client_api.web_url_resolver`), https only and null when the reader may not open the page: see [CLIENT-API](CLIENT-API.md#weburl). This API (v1/v2, ClickUp-compatible) keeps its `url` fields unchanged.

### Task numbers

Since 2.10.0 (spec 214), with `task_numbers.enabled`, every task body carries `number` (the `#123` the UI shows; null without the option or before the backfill reached the task). `custom_id` stays null.

To look a task up by its number, the API follows ClickUp's convention for custom task ids, `custom_task_ids=true` (ClickUp's `team_id` is accepted and ignored):

```text
GET /v2/task/123?custom_task_ids=true&space_id=SPACE_ID   numbers per tenant (task_numbers.scope: tenant)
GET /v2/task/%23123?custom_task_ids=true&list_id=LIST_ID  any scope; "#123" works URL-encoded
```

Why a space or a list: ClickUp's custom ids (`DEV-123`) are unique in a workspace because they carry the space's prefix; here a number is unique only in its sequence, which is a tenant (one space) or, with `scope: board` or a board without tenant, one list. `space_id` of a space whose numbers are per list is 400 `INPUT_002`, as is neither parameter. A number not in that sequence, a number a moved task left behind (it now has a number in its new sequence, and only that one answers, even after it moved back), or any number without the option is 404, the same as a task the token may not see; access, level and plan are then checked as for `GET /v2/task/{id}`. The provider's custom id of a synced task (`DEV-123`) is not looked up here.

### Several spaces at once (in process, since 2.22)

`TaskApiReadOperations::boardsOfTeam($principal, $teamId)` returns what `boards()` returns for each space of a team the
token may list (one `TaskApiBoardList` per space, in the host's order), in one batch: the host's spaces (one call), the
active boards of their tenants with their columns (one query) and the task counts (one query), instead of `spaces()`
then `boards()` per space (about three queries per space, plus the columns of each board). The same decisions apply:
`where`, the plan per tenant, the tenant check and `canViewBoard()`.

## Write endpoints

Every write goes through the services the UI uses: its plan limits, events (notifications, mentions, activity), history and validation. Each answers like ClickUp; a field nothing read is listed in `warnings` (`unknown`, or `not_supported` for a ClickUp field with no equivalent here) and is never saved.

| Endpoint | Level | Notes |
|---|---|---|
| `POST /v2/list/{id}/task` | Tasks | `name`, `description` / `markdown_content`, `status` (a column's name), `priority` (1 urgent to 4 low), `due_date`, `start_date`, `time_estimate`, `tags`, `assignees`, `parent` (same board; since 2.20.0 within `max_subtask_depth`, else 409 `PARENT_005`). Asks the host's plan limit |
| `PUT /v2/task/{id}` | My tasks (own: `status`, dates, `description` only) | `name`, `priority`, `time_estimate`, `assignees` and `watchers` (`add`, `rem`), `archived` need Tasks. Since 2.20.0 `parent` (an id, or null) re-parents the task, Tasks level: see [Changing a task's parent](#changing-a-tasks-parent-since-220). A status change moves the task as the board does: the done column completes it, leaving it reopens it within the host's limit |
| `DELETE /v2/task/{id}` | Tasks | Erases the task and its subtasks; tracked time is kept, detached. The board's manage decision is needed. A task that follows a provider: 409 `TASK_002` |
| `POST /v2/task/{id}/comment` | My tasks (own) | `comment_text`. Mentions work as in the UI's comment box: each candidate written `@Label` in the text is mentioned, so `TASK_COMMENT`, `TASK_MENTION` and the host's notifications follow |
| `POST`, `DELETE /v2/task/{id}/tag/{name}` | Tasks | The task form's rules: a name of 1 to 64 characters, at most 20 tags. `PUT /v2/task/{id}` does not take `tags` (a warning) |
| `PUT`, `DELETE /v2/task/{id}/vote` | My tasks | Since 3.21.0, boards with votes on. Idempotent: answers `{"votes": n, "voted": bool}`. 409 `VOTE_001` (votes off), `VOTE_002` (archived task). The task carries `votes` and `voted`; lists take `order_by=votes` |
| `POST /v2/task/{id}/field/{field_id}` | Tasks | Since 2.19.0 a native field of the task's board: `{"value": …}` (text; number; dropdown option id or name; `null` clears), 400 `INPUT_002` when it does not fit. Any other field (a provider's) stays 409 `FIELD_001` |
| `POST /v2/task/{id}/dependency`, `DELETE` with `?depends_on=` or `?dependency_of=` | Tasks | Within a board (`LINK_002`); no cycle or duplicate (`LINK_001`) |
| `POST`, `DELETE /v2/task/{id}/link/{links_to}` | Tasks | A `Related` relation |
| `POST /v2/task/{id}/checklist`, `PUT`, `DELETE /v2/checklist/{id}` | My tasks (own) | A checklist with no item is not stored. Deleting archives its items |
| `POST /v2/checklist/{id}/checklist_item`, `PUT`, `DELETE …/checklist_item/{item}` | My tasks (own) | An item is a subtask tagged `checklist:<name>`, counted against the plan's active tasks. `resolved` moves it to the done column or back to the first. *My tasks* assigns an item only to its own person. Deleting archives it. Items are edited under the parent task's right, whoever created them; any editor who tags a subtask `checklist:<name>` makes it an item, visible to a *My tasks* token of the parent |
| `POST /v2/task/{id}/attachment` | Tasks | Multipart, field `attachment`. The host stores it through `TaskApiAttachmentStoreInterface`, with all its upload checks (content sniffing, plan storage, sizes); its refusal is the answer. The file's bytes are part of an idempotency key's request |
| `POST /v2/team/{team_id}/time_entries` | My tasks (own task) | `start` and `duration` (1 minute to 7 days) in milliseconds, `tid`, `description`. The token's own person's time only: another `assignee` is 403 `TOKEN_001`. With `tid`, the person needs the time-tracking decision, not the edit right (since 2.4.0; see [Logging time](#logging-time)). Without `tid`, the host's time store decides; `ManualTaskApiTimeEntries` needs a task. Since 2.12.0 `billable` (boolean; absent or null = the host default). Since 3.13.0, with `ManualTaskApiTimeEntries`: a day in a locked or submitted period is 409 `TIME_004`; with `time_entries.host_store` the time goes into the host's store (the answer's `id` is the host's entry id, its `start` the requested day at 00:00) and its refusals answer 409 `TIME_004` / `TIME_005` or 422 `TIME_006`, each with `reason` (the code). The list, `PUT` (billable) and void / unvoid routes of `ManualTaskApiTimeEntries` serve the bundle's own entries only, not the host store's |
| `PUT /v2/team/{team_id}/time_entries/{id}` | My tasks (own task) | Since 2.12.0: `billable` (required boolean) of one of the token's own entries; other fields are warnings. Own entries only (another person's is 404); the board-manager path is the task page. The edit right on the task applies (403 `ACCESS_002`); 409 `TIME_004` when its period is locked or submitted (TimeTrack timesheets); 403 `TIME_003` when the time store does not implement `TaskApiTimeEntryBillableInterface` |
| `POST /v2/team/{team_id}/time_entries/{id}/void` | My tasks (own task) | Since 3.9.0 (owner D-20261129-21): voids one of the token's own entries — kept and listed (`voided: true`, `voided_at`, `void_reason`), counted in no total. `reason` (required, 1–500 characters; else 400 `INPUT_002`). Own entries only (another person's is 404); the edit right on the task applies (403 `ACCESS_002`); 409 `TIME_004` in a locked or submitted period; 403 `TIME_003` when the time store does not implement `TaskApiTimeEntryVoidInterface`. Voiding a voided entry changes nothing |
| `POST /v2/team/{team_id}/time_entries/{id}/unvoid` | My tasks (own task) | Since 3.9.0: a voided own entry counts again; same rules as `void` |
| `DELETE /v2/team/{team_id}/time_entries/{id}` | — | Always refused before anything is looked up: tracked time is never deleted through the API. Since 3.9.0 **410** `TIME_002` (was 403): void it instead |

## Column transitions, revisions and bulk updates (since 2.16)

Beacon spec 234 (AI Flow). Every write that sets a status asks the host's `column_transition_policy` first, with the
principal's channel (`api`, or `mcp` for an in-process caller) and the operation (`create`, `move`, `bulk`,
`checklist`). A refusal is 403 with the policy's code and message, e.g. `{"err": "Only people can move tasks into this
status", "ECODE": "STATUS_HUMANS_ONLY"}` or a host's `WIP_LIMIT`; nothing is written. The bundled `HumansOnlyColumnTransitionPolicy` is
strict: ticking a checklist item into a humans-only column is refused too, unless `humans_only_policy.allow_checklist`.
Since audit PC the policy is also asked when the tags of a task that stays in its column change (operation `retag`:
`POST` / `DELETE /v2/task/{id}/tag/{name}`, a bulk item's `tags`, a checklist rename) and for every task a column
deletion moves (operation `column_delete`, all or none). A refusal decided while a bulk update writes is still 409
`BULK_001` with that item in `failures`.

**Since 3.27.0 (Beacon minor B).** A `WIP_LIMIT` refusal is **409** (`{"err", "ECODE": "WIP_LIMIT", "limit"?}`; it was
403). With `column_transition_requirements`, a status whose transition requires fields answers **422**
`{"err": "Fill in the fields this status requires", "ECODE": "STATUS_FIELDS_REQUIRED", "fields": [{"kind", "id",
"name", "type"}]}` (only the empty ones, only fields the board shows); send them in `transition` on the same write
(`POST /v2/list/{id}/task`, `PUT /v2/task/{id}`, a bulk item):

```json
{"status": "review", "transition": {"reason": "Ready for review", "custom_fields": [{"id": "<field id>", "value": "Cache"}]}}
```

The reason becomes a comment by the caller (plain text through the comment pipeline: mentions as in a comment, never
HTML) and the values are written as `POST /v2/task/{id}/field/{field_id}` would, in the same transaction; another shape
is 400 `INPUT_002` "Invalid transition". Only the fields the status's transition requires (or the host's policy names)
are taken, each with a value, at most 100: another field id, a `null` or blank value, or `transition` values without a
status change (no `status`, or the task's own) are 400 `INPUT_002` and nothing is written, so a *My tasks* token fills
the fields a status asks for and no other. The policy and the requirements are decided again under the write's locks: a
field required meanwhile is still 422 and nothing is written. In a bulk update a 422 item is 409 `BULK_001` with that
item (`status: 422`, `fields`) in `failures`. `GET /v2/task/{task_id}/status/{status_id}/requirements` answers
`{required, missing, allowed, ECODE}` before the write (the access of a status change; a task or status out of reach is
404 `ACCESS_001`; a hint only).

| Endpoint | Level | Notes |
|---|---|---|
| `GET /v2/task/{id}` | My tasks | Since 2.16.0 the task carries `revision` (an integer, +1 on every change but a reorder; since 2.17.0 incremented by the database, so every write, with or without `If-Match`, gets a number no other write has) and the answer `ETag: "<revision>"` |
| `PUT /v2/task/{id}` | as before | `If-Match: "<revision>"` (also `n`, `W/"n"`; `*` = any) or `base_revision` in the body: the row is locked and compared; another revision is 409 `{"err", "ECODE": "TASK_409", "current_revision": n}` and nothing is written. The answer carries the new `ETag` |
| `POST /v2/task/bulk` | My tasks (own fields) / Tasks | `{"tasks": [{"id", "base_revision"?, "description" \| "markdown_content", "status", "tags" (the whole list), "priority", "due_date", "start_date", "assignees": {"add", "rem"}}]}`: 1 to 50 tasks of one space, all or none, one transaction. 200 `{"tasks": [<task>, …]}` in the request's order. Any refusal: `{"err", "ECODE": "BULK_001", "failures": [{"index", "id", "status", "ECODE", "err", "current_revision"?}]}` always with HTTP 409 (each item's own status and ECODE are in `failures`), nothing written. Any other field of an item is refused (`INPUT_002`). After the commit: one `API_WRITE` per task and one `API_BULK_WRITE` with the count |
| `PUT /v2/comment/{id}` | My tasks (own task) | `comment_text`; the comment's task must be one the token may comment on, then `api.hooks.comment_edit_policy` decides (default: its author). Answers `{}`. Missing, deleted, out of reach or not editable: 404 `ACCESS_001` alike |
| `GET /v2/team/{id}/member` | any | The team's members (`api.hooks.members`): `{"members": [{"id", "username", "email", "color", "initials", "profilePicture", "service_account"}]}`; `email` only on the viewer's own row. With `?name=`: a prefix of the name or of one of its words, case and accents aside, at most 20, `{"id", "username", "service_account"}` only. A lookup never assigns anyone by name. A team the viewer is not in: 404 |
| `GET /v2/team/{id}/task?query=…`, `GET /v2/list/{id}/task?query=…` | as the list | Since 2.16.0: every word (white space separated, at most 8, `query` ≤ 200 characters) in the title or description (`search.comments`: or a comment). Only within the boards the token reaches, before any page; the other filters and *My tasks* apply. More than `search.max_matches`: 400 `SEARCH_001` |

`GET /v2/team` lists each team's `members` the same way (`[{"user": {…, "service_account": bool}}]`; `[]` without
`api.hooks.members`). Status objects carry `humans_only`; `POST` / `PUT /v2/list/{id}/status…` accept `humans_only`
(boolean). Audit PC-M1: an `api` / `mcp` principal may not lift the gate through the statuses: another `humans_only`
value on `PUT …/status/{status_id}`, `humans_only: true` on `POST …/status`, a new status while the last one is
humans-only (it would become the completion column), `DELETE` of a humans-only status, or `PUT …/status/order` that
moves a humans-only last status away from the end answer 403 `{"err": "Only people can move tasks into this status",
"ECODE": "STATUS_HUMANS_ONLY"}` and change nothing. Sending a status's current `humans_only` value is accepted.
Since 3.10.0 (Beacon request 2026-12-01) such a principal may **raise** a gate unless `api.machine_may_tighten_humans_only`
is false: `humans_only: true` on `POST …/status` (also as the new last status, which then takes the completion behind
its own gate), and false to true on `PUT …/status/{status_id}`; the `API_WRITE` event then names `humans_only` in
`changedFields`. Lowering a gate (true to false, `DELETE`, a reorder or retype that moves the completion away from a
flagged status, a new plain status after a flagged last one) is refused as above.

## Management endpoints (Full)

Every management write needs a *Full* token and the board's manage decision (`BoardAccessCheckEvent::ACTION_MANAGE`; in Beacon `project.tasks.manage`, `organization.tasks.manage`, or a personal board's owner); since 2.5.0 the status (column) paths also need the column decision (`BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS`, granted by default); a new board needs the host's create check for the space's tenant and the board plan limit.

| Endpoint | Notes |
|---|---|
| `POST /v2/space/{id}/list` | `name`, `content` / `markdown_content`. The token must reach the whole tenant (naming one board of it is not enough). The board gets the default columns, as from the UI |
| `PUT /v2/list/{id}` | `name`, `content`; the slug stays. `status`, `priority`, `assignee`, `due_date` are warned about |
| `DELETE /v2/list/{id}` | Erases every task, tracked time kept and detached, then the columns and the board. Works within a time budget: 200 `{}` when done, otherwise 202 `{"status": "in_progress"}` with `Retry-After`; call again until 200. A 202 is not kept for an idempotency key. A board that follows a provider: 409 `LIST_002`. Two deletes of one board at the same time may both pick the same tasks, so `TASK_ERASED` (with its file refs) and `BOARD_DELETED` can come twice: a host's listeners must delete files idempotently |
| `POST /v2/list/{id}/status` | **Not in ClickUp's API.** A column at the end: `status` (its name), `color` (hex), since 2.19.0 `type` (`open`, `custom`, `done`, `closed`; at most two closed, else 400 `INPUT_002`), since 2.9.0 `icon` (one emoji of at most 16 bytes, or one of `board.column_icons` / `board.default_columns` icon ids such as `tabler:bug`; anything else is 400 `INPUT_002`) |
| `PUT /v2/list/{id}/status/{status_id}` | **Not in ClickUp's API.** Renames, recolours or (since 2.9.0) sets the `icon` of a column (`null` or `""` removes it); what is not given stays. Since 2.21.1 a retype (`type`) that finds a task of the column changed by a concurrent write answers 409 `STATUS_409` and writes nothing |
| `PUT /v2/list/{id}/status/order` | **Not in ClickUp's API.** `order` lists every column id once |
| `DELETE /v2/list/{id}/status/{status_id}` | **Not in ClickUp's API.** Its tasks move to the first remaining column (completed or reopened as the board's last column says, within the host's limit); the last column stays (409 `LIST_001`). Since 2.21.1 a task of the column changed by a concurrent write meanwhile is 409 `STATUS_409`: nothing was written; read the list again |

**Folders (since 2.19.0, Beacon spec 234 FR-031).** The token must reach the whole tenant; the restructure policy
(`restructure.policy`, default: the host's create-board decision for the tenant) decides, else 403 `ACCESS_002`.

| Endpoint | Notes |
|---|---|
| `POST /v2/space/{id}/folder` | `name` (required, at most 255 characters), `content` / `markdown_content` (Markdown), `orderindex` (default: after the last folder) |
| `PUT /v2/folder/{id}` | Same fields; what is not given stays |
| `DELETE /v2/folder/{id}` | Only an empty folder: 409 `FOLDER_001` while a board (archived ones too) is in it |
| `POST /v2/folder/{id}/list` | A board created as `POST /v2/space/{id}/list` does, then put in the folder |

Moving a board into or out of a folder, and moving tasks between boards, go through
`Nowo\TaskBoardBundle\Folder\TaskBoardRestructureInterface` (see [UPGRADING](UPGRADING.md#to-2170)).

Tags exist on tasks only: there is no space tag to create, rename or delete. Board members are not managed through the API.

**Time store.** `api.hooks.time_entries` lists and logs time; it has no delete. Since 3.9.0 a store that also implements `Api\Hook\TaskApiTimeEntryVoidInterface` voids and unvoids the token's own entries (`void()` / `unvoid()`, the reason already checked); `ManualTaskApiTimeEntries` does, through `TaskTimeVoidService`. A host without its own may use `Nowo\TaskBoardBundle\Api\Hook\ManualTaskApiTimeEntries`: the bundle's manual entries, logged through `TaskTimeLogger` as the task page logs them, and listed for the token's own person on tasks the token may open (at most 500).

**Before any write.** A host must listen to `TaskBoardEvents::API_WRITE` (else 503 `AUDIT_001`), and, with `api.quota_listener_required` (the default), to `QUOTA_CHECK` for creates (else 403 `PLAN_002`). A refused limit is 403 `PLAN_002` with the host's reason.

**Several changes in one request are not one transaction.** They are saved one service at a time, as the UI's separate forms are, and each service's events go out after its save. Everything that can be refused is asked first (people, status, dates, limits), so a refusal changes nothing; a database failure between two saves can leave the first one saved. A client retrying with the same `Idempotency-Key` gets a fresh run after such a failure, since errors are not kept. **Known narrow race:** the limit is asked once before the first save, and the restore and the move ask it again as they save; if another write fills the limit in between, the restore is saved and the move then answers 500. Retrying the same request completes it.

## Trash (since 3.15)

With `trash.enabled` (Beacon spec 274), *delete* moves to the trash:

- `DELETE /v2/list/{list_id}` moves the list and its tasks to the trash at once: `200 {"trashed": true, "batch_id", "purge_on"}`
  (Unix milliseconds) instead of `{}` / `202`. `DELETE /v2/task/{task_id}` moves the task and its subtasks: the same answer.
  A list or task already in the trash is `404` like an unknown one; a list or task that follows a provider is
  `409 LIST_002` / `TASK_002`.
- `POST /v2/list/{list_id}/empty` (Full): every task of the list to the trash, the list stays. Answer: the batch.
  `409 TRASH_002` when the list has no task.
- `GET /v2/trash?space_id=…&page=…` (Full): the space's batches the person may restore (manage decision), newest first, 50
  a page: `{"trash": [{"id", "kind": "board"|"board_tasks"|"task", "list_id", "task_id", "name", "task_count",
  "trashed_by", "date_trashed", "purge_on", "channel"}]}`. Without `space_id`, or a `page` that is not a whole number:
  `400 TRASH_000`.
- `POST /v2/trash/{batch_id}/restore` (Full): the batch back. `404 ACCESS_001` for an unknown batch (or one the token
  does not reach); `409 TRASH_003` while its list is in the trash (restore the list first); `409 TRASH_004` when the host
  refuses it (`err`: its reason, e.g. a plan limit).
- `POST /v2/task/trash` (since 3.17.0, Full): `{"task_ids": ["…", …]}` — 1 to 50 tasks of one list to the trash in one
  batch, all or nothing. Each id is checked as `DELETE /v2/task/{id}` checks it (exact ids); any refusal answers
  `409 BULK_001` with `failures` (`index`, `id`, `status`, `ECODE`, `err`) and moves nothing; an empty list or an id
  given twice is `400 INPUT_002`, more than 50 `400 BULK_003`, tasks of two lists `400 BULK_004`, a task that follows a
  provider `409 TASK_002`, a task another request trashed meanwhile `409 TRASH_001`. Answer: the batch (as a row of
  `GET /v2/trash`); `Idempotency-Key` applies. In process: `TaskApiTaskOperations::trashMany()`.
- **No purge.** Deleting for good is for people on the trash page only; batches go after their retention.

Every list and read of the API leaves trashed lists and tasks out. In process (MCP), `TaskApiBoardOperations::trashBoard()`
/ `emptyBoard()`, `TaskApiTaskOperations::trash()` and `TaskApiTrashOperations::list()` / `restore()` do the same with a
principal of channel `mcp` (the batch's `channel`).

## Task templates (since 2.16)

With `task_templates.enabled` (Beacon spec 234, FR-061):

- `GET /v2/list/{list_id}/taskTemplate` — the templates the board offers the token's person: the board's own, then its tenant's, each by name, each allowed by `TaskTemplatePermissionInterface::canUse()`. The board is reached as for creating a task in it (level Full, else 403; a board the token does not reach is 404). Answer: `{"templates": [{"id", "name", "scope": "board"|"tenant", "description" (the Markdown body), "tags": [{"name"}], "status" (the default column as a task's status, or null: for a tenant template, the board's column with exactly the template's `default_column_name`; no such column means the board's first column)}]}`.
- `POST /v2/list/{list_id}/task` accepts `template_id`. The template fills only what the body leaves out: `markdown_content` / `description`, `tags` and `status` set in the body win (an explicit `""` or `[]` too). Any id the board does not offer — unknown, of another board or tenant, a look-alike, or not allowed — is the same `400 INPUT_002 "Invalid template_id"`, before anything is written. The audit's `API_WRITE` names it in `targetIds['template']`. The default column takes the same create path as a `status`, so the [column transition policy](#column-transitions-revisions-and-bulk-updates-since-216) decides on it too: a template pointing at a *humans only* column is refused for an `api` / `mcp` caller with that policy's code and message, byte for byte the answer the same `status` would give.

Without the option the route does not exist and `template_id` is an unknown field (warned).

## Questions on tasks (since 2.23)

With `task_questions.enabled` (Beacon spec 242). **Not in ClickUp's API.** Under the same `{api.prefix}/v2` as the rest
(Beacon: `/api/tasks/v2`). Reach, tenant, plan and level are checked as for comments; then the person's right
([USAGE](USAGE.md#questions-on-tasks-since-223)). A question that does not exist, is on a task the token does not reach
or on another tenant is `404 ACCESS_001` alike.

| Route | Level | Body / query | Answer |
|---|---|---|---|
| `GET /v2/task/{task_id}/question` | My tasks (own) | `state` = `open`, `answered` or `withdrawn` (optional) | `{"questions": [question…]}`, oldest first |
| `POST /v2/task/{task_id}/question` | My tasks (own) | `text`, `context` (Markdown), `options` (`[{"label", "description", "recommended"}]`, none or 2 to 4), `choice` (`single` default, `multiple`), `allow_other`, `recipients` (subject ids, at least one), `due_date` (`YYYY-MM-DD`) | the question |
| `POST /v2/question/{question_id}/answer` | My tasks (own) | `options` (option ids), `other_text`, `version` (the version read; without it the question must still be open) | the question |
| `POST /v2/question/{question_id}/withdraw` | My tasks (own) | `reason` (required), `version` | the question |
| `GET /v2/list/{list_id}/question` | Read | `state=answered` (the only state listed), `answered_since` (Unix ms), `start_id` (the last id of the previous page) | `{"questions": [...], "last_page"}`, 100 per page, by answer time |
| `GET /v2/user/question` | My tasks | — | the token user's open questions on tasks it reaches (100 at most) |

A question: `id`, `task_id`, `list_id`, `text`, `context` (Markdown as stored, never HTML), `choice`, `allow_other`,
`state` (`open`, `answered`, `withdrawn`), `options` (`[{"id", "label", "description", "recommended"}]`), `recipients`
(`[{"id", "label", "external"}]`), `due_date`, `asked_by` (`{"id", "name"}` or null), `asked_at` (ms), `answer` (the one
in force or null), `answers` (all, newest first: `{"id", "options", "option_labels", "other_text", "subject_id",
"answered_by", "via", "answered_at", "superseded_at"}`), `withdrawn` (`{"reason", "by", "at"}` or null; `by` is `{"id", "name"}` or null), `published`
(`{"url", "label", "at"}` or null), `version`.

**A racing answer.** Two first answers to the same question: the later one is `409 CONFLICT_002` with
`current_version` and no `Retry-After` — read the question again; send `version` to supersede the answer you read. A
stale `version` on an answer or a withdraw is the same 409. A **missing** `version` is accepted on an answer and a
withdraw (backward compatibility since 2.23.0: no version check, the open question is answered or withdrawn; audit
ZGI-I4), here and through MCP (`TaskApiQuestionOperations`); the client API requires it. The task's status never changes. The writes go through
`API_WRITE` (`question.create`, `question.answer`, `question.withdraw`, `targetIds['question']`) and `Idempotency-Key`;
`via` of an answer is the principal's channel (`api` or `mcp`).

In process (an MCP server): `Api\Operation\TaskApiQuestionOperations` (public) — `taskQuestions()`, `ask()`, `answer()`,
`withdraw()`, `boardQuestions()`, `myQuestions()`.

## Provenance fields (since 2.18)

Beacon spec 234 (D-20261114-05). Every task answer (`GET /v2/task/{id}`, the task pages, the write answers that return a
task) and every comment of `GET /v2/task/{id}/comment` carries four more fields; every other field is unchanged:

| Field | Value |
|---|---|
| `created_by` | The API id of the creator (task) or author (comment), as `creator.id` / `user.id`; null when the account is gone or the host does not show that person |
| `updated_by` | The API id of who made the last recorded write (task) or wrote / last edited the comment; null for rows written before 2.18, an erased account or a person the host does not show |
| `channel` | `web`, `app`, `api` or `mcp`: where the last write came from, as the host's `write_provenance_provider` said; null without one |
| `token_name` | The host's plain-text label of that write's actor (e.g. the API token's name, at most 120 characters); null without one, and null when the writer is not shown to you (the host's `profiles()` leaves them out, or `updated_by` is null; audit PS-M1, FR-010). Never the token |

The channel is decided by the host from the path it serves, never from the request: a `channel` or `token_name` field,
query parameter or header sent by a client is ignored. `token_name` is a JSON string as stored (no HTML entities); the
JSON encoding escapes `<`, `>`, `&` and quotes as `\u003C` etc., so it is safe to embed, and a client that renders it as
HTML must escape it. The answers of `POST /v2/task/{id}/comment` and `PUT /v2/comment/{id}` stay as ClickUp's.

## Changing a task's parent (since 2.20)

`PUT /v2/task/{id}` with `parent` moves the task, with all its subtasks, under another task of the same board, or detaches
it to the top level with `"parent": null` (Beacon: MCP `task_update` `parent`). The other fields of the body may come
along: every check of the update runs first, then the parent change is the first write, and the whole update is one
transaction, so a refusal writes nothing (and leaves nothing changed in a kept-alive worker's memory).

```json
PUT /v2/task/9c1f…   {"parent": "4be0…"}       // under 4be0…
PUT /v2/task/9c1f…   {"parent": null}          // to the top level
```

- **Access.** A *Tasks* or *Full* token (*My tasks* and *Read*: 403 `TOKEN_001`), and the edit right on the task and on
  the new parent (403 `ACCESS_002`), exactly as `parent` on create. In Beacon that is `project.tasks.manage` on project
  boards, `organization.tasks.edit` on organization boards, and the owner on a personal board. A parent the task
  already has needs no right on it (a client that echoes the task back changes nothing). Since 3.34.1 a task's `parent` is
  null when the token may not open it; sending that null back changes nothing while that is so, but it detaches the
  task once the token may open the parent, so send `parent` only to change it. A parent out of reach is 404
  `ACCESS_001`, the same answer as an unknown id; a value that is not a string or null is 400 `INPUT_002`.
- **Rules**, one domain service for every caller (`Tree\TaskReparenterInterface`; the Task API, imports and provider
  syncs): the same board only; never the task itself; never one of its subtasks at any depth; with
  [`max_subtask_depth`](CONFIGURATION.md#subtask-depth-since-220), the new parent's depth + 1 + the height of the moved
  subtree within the limit (a move that takes the task no deeper is always allowed).
- **Concurrency.** The task's row and then the new parent's and each ancestor's are locked (`SELECT … FOR UPDATE`) and read
  as committed before the check, inside the transaction; a concurrent change of the same path waits or, when the
  database aborts one of two crossing changes (deadlock, lock wait timeout), answers `PARENT_004`. Send it again.
- **Effects.** One history row (`parent`: old and new parent titles, `context` `task:<id>` of the new parent, with `from:<id>` of the previous one since 3.34.1; also between
  two parents with the same title) with the write's provenance (`channel`, `token_name`), a new `revision` (ETag),
  `TASK_UPDATED` with the changed field `parent`, and `API_WRITE` `task.update` with `parent` among the changed fields and
  `{"parent": id}` as target (none on a detach). With other fields the update saves twice: the revision goes up by 2 and
  `TASK_UPDATED` is dispatched for the parent and for the fields, as for a status with fields. The same parent again changes
  nothing. A bulk update does not take `parent` (`BULK_001`).

| ECODE | HTTP | When |
|---|---|---|
| `PARENT_001` | 400 | The new parent is on another board |
| `PARENT_002` | 400 | The new parent is the task itself |
| `PARENT_003` | 409 | The new parent is one of the task's subtasks (at any depth), or a loop already in the data: it would close a cycle |
| `PARENT_004` | 409 | A concurrent change of the task tree held the rows (deadlock or lock wait timeout); nothing was written |
| `PARENT_005` | 409 | Deeper than `max_subtask_depth`: a new subtask (`POST /v2/list/{id}/task` with `parent`, a checklist item) or a parent change, counting the moved subtree |

## Idempotency

Any write may carry `Idempotency-Key` (1 to 255 characters, else 400 `IDEMP_003`):

- **Scope:** the token. The same key from another token is another key.
- **Expiry:** 24 hours from the first attempt.
- **Retry of the same request** (method, path and body; JSON compared with its keys sorted): the first answer, its status and body, with `Idempotency-Replayed: true`. The write does not run again.
- **Same key, different request:** 409 `IDEMP_002`. While the first attempt runs: 409 `IDEMP_001`; a claim left for 5 minutes by a process that died is taken over.
- **Refusals and errors are not kept:** a retry is decided afresh.
- **A replay is checked again:** the pipeline, and whether the token still reaches what the write touched (a board that is gone leaves its tenant), else 404.
- **What a replay does not do:** it does not ask the level or the plan again (the first request did, and a replay writes nothing); it does ask the pipeline (token, rate limit) and the reach.
- **Storage:** the bundle's table `task_board_api_idempotency` (hashes of the token id and key, never either; the answer, which can hold task text). Expired rows go on each claim and with `nowo:task-board:api:purge-idempotency`. `forget()` clears one token's answers: text from a task may sit in other tokens' answers for up to 24 hours. On revoking a token or erasing its person, call `TaskApiIdempotencyStoreInterface::forget()` with the scope `sha256('nowo-task-board-api|' . $tokenId)`. A host may replace the store with `api.hooks.idempotency_store`; the table is then not mapped. A store that fails refuses keyed writes with 503 `IDEMP_004`.

## Errors

Every refusal is `{"err": "…", "ECODE": "…"}` (since 2.16.0 `TASK_409` adds `current_revision`, `BULK_001` adds `failures`, and `TASK_003` adds `task_id` and `scope`); `err` names no id or person. Answers carry `X-RateLimit-Limit`, `-Remaining`, `-Reset` (Unix seconds), `Cache-Control: no-store, private` and `X-Content-Type-Options: nosniff`. The credential is read only from the `Authorization` header, with or without `Bearer`, and never logged.

| ECODE | HTTP | When |
|---|---|---|
| `OAUTH_017` | 401 | No `Authorization` header |
| `OAUTH_019` | 401 | Token not valid: unknown, revoked, expired, disabled or erased account, or a user the access checker refuses. One answer for every reason |
| `API_001` | 404 | The host's instance switch is off |
| `ACCESS_001` | 404 | Out of reach, or an unknown path under the prefix |
| `ACCESS_002` | 403 | The person may not do this write |
| `TOKEN_001` | 403 | The token's level may not |
| `PLAN_001` | 403 | The tasks module is not in the plan |
| `PLAN_002` | 403 | A plan limit (the host's reason in `err`), or no `QUOTA_CHECK` listener |
| `RATE_001`, `RATE_002` | 429 | The token's limit; failed tokens from this IP |
| `INPUT_001` | 400 | Malformed JSON, not an object, or too large (`api.max_body_bytes`) |
| `INPUT_002` | 400 | A field or filter that is not valid; `err` names it |
| `LIST_001` | 409 | The last column of a board |
| `LIST_002` | 409 | Deleting a board that follows a provider |
| `FOLDER_001` | 409 | Since 2.19.0: deleting a folder that still holds boards |
| `TASK_002` | 409 | Deleting a task that follows a provider |
| `TASK_003` | 409 | Since 2.15.1: the task cannot be numbered — its scope's counter belongs to a look-alike scope (`scope_key` still folding, see [UPGRADING](UPGRADING.md#to-2151)). Since 2.16.0 the answer adds `task_id` (the task that could not be numbered; for a create, the id it would have had) and `scope` (the scope **the caller's own board asks for**, never the look-alike key stored for someone else). It stays a **request-level** refusal, never an entry of a bulk update's `failures`: the write is all or none, so nothing may read as "the other items landed" |
| `LINK_001`, `LINK_002` | 400 | A dependency on itself, duplicated or closing a cycle; across boards |
| `FIELD_001` | 409 | Setting a provider's custom field (native fields are writable since 2.19.0) |
| `FILE_001` | 403 | No attachment store; the host's store may answer its own `FILE_*` |
| `TIME_001` | 403 | No time store; the host's store may answer its own `TIME_*` |
| `TIME_002` | 410 | Deleting a time entry (403 before 3.9.0): void it |
| `TIME_003` | 403 | Since 2.12.0: the time store cannot change an entry's `billable` flag |
| `TIME_004` | 409 | Since 2.12.0: the time entry's period is locked or waiting for approval. Since 3.13.0 also a log on such a day (`reason`: `period_locked` / `period_submitted`) |
| `TIME_005` | 409 | Since 3.13.0: the host's time store refused a log that overlaps time already tracked that day (`reason`: `overlap`) |
| `TIME_006` | 422 | Since 3.13.0: the host's time store refused a log (`reason`: `not_trackable`, `too_old`, `future`, `too_long` or `invalid`) |
| `IDEMP_001` … `IDEMP_004` | 409, 409, 400, 503 | Idempotency: in flight, another request, bad key, store down |
| `AUDIT_001` | 503 | No `API_WRITE` listener |
| `STATUS_HUMANS_ONLY`, `STATUS_REFUSED`, a policy's own code | 403 | Since 2.16.0: the column transition policy refused the status (its message in `err`) |
| `STATUS_409` | 409 | Since 2.21.1: a status (column) delete or retype found one of its tasks changed by a concurrent write; nothing was written. Read the list again and retry. No `current_revision`: a status has none |
| `TASK_409` | 409 | Since 2.16.0: `If-Match` / `base_revision` is not the task's revision (`current_revision`). Since 2.21.0 also a status change (task, bulk item, checklist item) whose task a concurrent write changed meanwhile (another column, board, archive or completion state): nothing was written; read the task again |
| `BULK_001`, `BULK_002`, `BULK_003` | 409, 400, 400 | Since 2.16.0: a bulk item refused (`failures`), tasks of several spaces, more than 50 tasks |
| `SEARCH_001` | 400 | Since 2.16.0: the text search matched more than `search.max_matches` tasks |
| `PARENT_001`, `PARENT_002` | 400 | Since 2.20.0: a new parent on another board; the task itself ([parent changes](#changing-a-tasks-parent-since-220)) |
| `PARENT_003`, `PARENT_004`, `PARENT_005` | 409 | Since 2.20.0: a new parent among the task's subtasks; a concurrent tree change (send it again); deeper than `max_subtask_depth` |
| `CONFLICT_001` | 409 (or 503) | Since 2.22.0: the request met a database lock conflict (deadlock, lock wait timeout, a write unit that gave up; anywhere in the failure's chain). Nothing was saved: send the same request again after `Retry-After` seconds. The status is nowo-tech/transaction-doctrine's shared policy (409 by default, 503 when the host keeps it; was 500 `SERVER_001`) |
| `CONFLICT_002` | 409 (or 503) | Since 2.22.0: the same, after the request already committed part of its work (counted by transaction-doctrine's commit ledger, a write unit's `committed`, a lost savepoint): **no** `Retry-After`; read the task again before trying. The idempotency key keeps this answer: the same key replays it and writes nothing Since 2.23.0 also a question whose `version` moved (a racing answer or withdraw): `current_version` is the question's version, read it again. |
| `QUESTION_001` | 400 | Since 2.23.0: an invalid question (`field`: `text`, `context`, `options`, `choice`, `recipients`, `due_date`, `reason`) |
| `QUESTION_002` | 400 | Since 2.23.0: an invalid answer (`field`: `options`, `other_text`, `answers`) |
| `QUESTION_003` | 409 | Since 2.23.0: the question is withdrawn |
| `QUESTION_004` | 403 | Since 2.23.0: the person may not do this on the question (not a recipient; not the asker or a manager) |
| `QUESTION_005` | 409 | Since 2.23.0: the task takes no more questions (archived, or `max_open_per_task` reached) |
| `SERVER_001` | 500 | Anything else, including a security user that is not the token's user. No detail |

## Differences from ClickUp

### What the contract test pins

`tests/Functional/Api/ApiClickUpContractTest` sends this API the request each ClickUp reference page describes and compares the answer's shape (field names and JSON types, never values) with the shape of the response example published on that page. **The ClickUp side comes from published examples, not live recordings**: `tests/Fixtures/clickup/shapes.json` was derived on 2026-11-08 from developer.clickup.com, without calling ClickUp. Where ClickUp's own examples disagree with each other, that is said below. A field present on both sides but empty (`null`) is not compared. Any difference not in this table fails the test, and so does a row that no longer applies. `*` stands for any text.

| Difference (`page: path: kind`) | Why |
|---|---|
| `*: *id: string, not number` | Ids are strings: the bundle's UUIDs, the host's ids for people. |
| `*: *.creator.initials: extra` | A creator has initials, as other people do. |
| `*: *.creator.email: extra` | A creator has an email field (null unless the host shows it). |
| `*: *.profileInfo: missing` | No profile details beyond name, email, colour and picture. |
| `getauthorizeduser: .user.*: missing` | No timezone, week start or font settings. |
| `gettimeentrieswithinadaterange: .data[].void*: extra` | Since 3.9.0 voided entries stay listed: voided, voided_at, void_reason. |
| `*: *custom_item_id: missing` | No task types. |
| `*: *.locations: missing` | A task is on one board. |
| `*: *permission_level: missing` | Permissions are the host's; not reported per object. |
| `*: *.sharing: missing` | No public sharing. |
| `*: *.attachments: missing` | Files are the host's: not listed on the task. |
| `*: *.markdown_description: missing` | Given only with include_markdown_description. |
| `*: *.subtasks: missing` | Subtasks are given with include_subtasks=true only. |
| `*: *.tags[].creator: missing` | Tags have no creator. |
| `*: *.dependencies[].*: missing` | Dependencies have no chain, user or workspace id. |
| `*: *.linked_tasks[].userid: missing` | Links have no user id. |
| `*: *.custom_fields[].*: missing` | A task's custom field values carry id, name, type and value only. |
| `getaccessiblecustomfields: .fields[].*: missing` | Imported fields carry the options the provider gave; no per-type config. |
| `getaccessiblecustomfields: .fields[].required: extra` | Imported fields say they are not required. |
| `*: *inbound_address: missing` | No email-in address for boards. |
| `*: .due_date_time: missing` | Boards have no dates. |
| `*: .start_date_time: missing` | Boards have no dates. |
| `*: *.date_created: missing` | Checklists and their items carry no creation date of their own. |
| `*: *statuses[].id: extra` | Statuses are columns and have ids (used by the status paths). |
| `*: *statuses[].icon: extra` | Since 2.9.0: a status carries its column's icon (one emoji or an icon id), or null. |
| `*: *.status.icon: extra` | Since 2.9.0: a task's status carries its column's icon too. |
| `*: *statuses[].humans_only: extra` | Since 2.16.0 (spec 234): a status says whether only people may move tasks into it. |
| `*: *.status.humans_only: extra` | Since 2.16.0 (spec 234): a task's status says it too. |
| `*: *.revision: extra` | Since 2.16.0 (spec 234): a task carries its optimistic-lock revision (If-Match / base_revision). |
| `*: *.created_by: extra` | Since 2.18.0 (Beacon spec 234): a task or comment carries the API id of its creator / author. |
| `*: *.updated_by: extra` | Since 2.18.0 (Beacon spec 234): the API id of who made the last recorded write. |
| `*: *.channel: extra` | Since 2.18.0 (Beacon spec 234): where the last write came from (web, app, api, mcp), as the host said. |
| `*: *.token_name: extra` | Since 2.18.0 (Beacon spec 234): the host's plain-text label of the last write's actor. |
| `*: *.number: extra` | Since 2.10.0 (spec 214): a task carries its readable number (#123), or null without task numbers. |
| `getfolderlesslists: .lists[].statuses: extra` | Each list carries its statuses (columns). |
| `*: .archived: extra` | Boards say whether they are archived. |
| `*: .override_statuses: extra` | Every board has its own statuses. |
| `*tasklink: .task.*: extra` | A link answers the whole task, not ClickUp's short form. |
| `getfolderlesslists: .lists[].task_count: number, not string` | ClickUp's schema says string; its list example and this API use a number. |
| `getfilteredteamtasks: .last_page: extra` | ClickUp's example of this page omits last_page, which its list page has. |
| `getfilteredteamtasks: .tasks[].*: extra` | ClickUp's example of this page is shorter than its list page's. |
| `getfilteredteamtasks: .tasks[].priority: object, not number` | ClickUp's example of this page shows a number; its list page an object, as here. |
| `gettaskcomments: .comments[].reply_count: number, not string` | A count is a number here. |
| `createatimeentry: *` | ClickUp's published example for this page is the request; this API answers {"data": entry} as the list does. |
| `gettimeentrieswithinadaterange: .data[].*: missing` | Entries carry the host's fields: no tags, source, location or task URL; the person is {id}. |
| `gettimeentrieswithinadaterange: .data[].*: string, not number` | Start and end are millisecond strings, as every other date here. |
| `getspace: .*: extra` | ClickUp's example of one space is shorter than its list of spaces; both are answered alike here. |
| `*: *.checklists[].creator: missing` | A checklist has no row of its own, so no creator. |
| `*: *.checklists[].orderindex: number, not string` | ClickUp's task examples show a string, its checklist examples a number, as here. |
| `getfilteredteamtasks: .tasks[].time_estimate: string, not number` | ClickUp's example of this page shows a number; its task examples a string, as here. |
| `setcustomfieldvalue: .: object, not list` | Custom fields are read-only: 409 FIELD_001 (owner). |

### Other differences

- Ids are strings: the bundle's UUIDs, and the host's ids for people.
- Dates are Unix milliseconds as strings, at the precision the database keeps (seconds).
- No group assignees, points, task URL or custom task id (`null` or empty).
- Checklists are subtasks tagged `checklist:<name>`; a checklist's id encodes its task and name.
- Tags have no colours (`tag_fg`, `tag_bg` are null).
- `GET /v2/task/{id}/member` lists the task's members, not everyone who can open it.
- Dependencies stay within a board; `Related` and `Duplicates` read as `linked_tasks`.
- Task order defaults to `created` ascending; `reverse=true` flips it.
- `priority: null` reads as normal: every task has a priority.
- Deleting a checklist or an item archives it.
- ClickUp's structured comment fields (`notify_all`, `assignee`, `group_assignee`) are not read; mentions come from the text, as in the UI.
- A task without a column, on a board that has columns, goes to the first column on any update (the task form does the same). Tasks get a column when created, so this concerns only rows made outside the bundle.
- **Deleting a board takes several calls** when it holds many tasks: `DELETE /v2/list/{id}` answers 202 with `Retry-After` until it is done, then 200. A ClickUp client expects one call; it must repeat while it gets 202.
- **Time logged without a task** (`POST /v2/team/{id}/time_entries` with no `tid`) means what the host's time store makes of it; the bundle checks only the team and the level.
- Personal tokens expire (the host's rule; Beacon: 90 days by default, 1 year at most); ClickUp's never do.
- Columns are managed on this API's own `/v2/list/{id}/status…` paths, which ClickUp has not.

## Known differences from the UI

Task text is returned raw. A description or comment that embeds a host file (in Beacon, a `beacon-file:` image) shows an API reader the image's alt text and its UUID, which the UI hides from a viewer who may not open the file. The file's bytes stay behind the host's download check. Wiki and document references are not resolved in task text, so they show nothing more.

## Material for a host's manual

What a person using tokens needs to know, for a host to put in its own words (Beacon's manual, English and Spanish):

- **What a token is.** A personal secret for scripts and agents. It acts as the person, never with more than the person may do, and only where the token says. Losing access to a project or organization takes effect on the next request.
- **Levels.**

| Level | May | May not |
|---|---|---|
| *My tasks* | Read the tasks it created or is assigned; change their status, dates and description; comment; manage their checklists; log its own time | Create tasks, reassign, see anyone else's tasks |
| *Read* | Read every task, board, comment, member, tag, field and time entry the person can see | Change anything, even its own tasks |
| *Tasks* | Everything above, plus create, edit, assign, tag, link, attach files to and delete tasks, where the person may | Manage boards or columns |
| *Full management* | Everything above, plus create, rename and delete boards, and manage their columns, where the person may manage the board | Reach provider connections, tokens, billing or roles |

- **Where.** Everything the person reaches, or a list of projects, organizations or boards. Naming a board reaches that board only; creating a board needs its whole project or organization.
- **What is never possible.** Deleting tracked time; reaching provider connections or their tokens; anything the person cannot do in the app.
- **Examples** (the token is a placeholder):

```bash
curl -H "Authorization: bt_placeholder" https://beacon.example/api/tasks/v2/team
curl -H "Authorization: bt_placeholder" "https://beacon.example/api/tasks/v2/list/LIST_ID/task?statuses[]=doing"
curl -X PUT -H "Authorization: bt_placeholder" -H "Content-Type: application/json" -H "Idempotency-Key: move-1" \
     -d '{"status": "Done"}' https://beacon.example/api/tasks/v2/task/TASK_ID
```

- **When something is refused.** 404 means "not there, or not yours to see"; 403 names what is missing (`TOKEN_001` the level, `ACCESS_002` the person's right, `PLAN_001` the plan); 429 means slow down. A retry with the same `Idempotency-Key` never does a write twice.
- **Coming from ClickUp.** Change the base URL and the token. Ids are strings, folders exist since 2.19.0, columns are statuses, and the rest is in *Differences from ClickUp*.
