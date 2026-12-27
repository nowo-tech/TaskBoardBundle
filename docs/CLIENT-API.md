# Client API v1 (`/task-board/v1`)

Since 3.4.0. A stateless, versioned API for a **first-party app** — Beacon Desktop's Tasks module (phase BD-3b of
[`BEACON_DESKTOP_TASKS.md`](https://github.com/nowo-tech/beacon-desktop/blob/main/docs/design/BEACON_DESKTOP_TASKS.md)) —
built as a thin facade over the [Task API](API.md)'s guard, operations, audit and idempotency store. It adds the app's
shape (contexts, cursors, buckets, `tokens/1` text, per-reader references) and adds **no second copy of any rule**: reach,
plan, the person's rights, the column transition policy, revisions, history, notifications and the audit are the ones
the web UI and the Task API use.

`/api/tasks/v2` (the ClickUp-shaped Task API for scripts, agents and the MCP server) is unchanged.

The contract is [`openapi/task-board-client-v1.yaml`](openapi/task-board-client-v1.yaml) (OpenAPI 3.1), kept in step with
the routes by `ClientApiOpenApiTest`.

## Table of contents

- [Turning it on](#turning-it-on)
- [Ports the host implements](#ports-the-host-implements)
- [Conventions](#conventions)
- [Routes](#routes)
- [Host routes under the prefix](#host-routes-under-the-prefix)
- [Realtime and changes](#realtime-and-changes)
- [Budgets](#budgets)
- [Text: tokens/1](#text-tokens1)
- [descriptionSource (since 3.30.0)](#descriptionsource-since-3300)
- [Permission filtering per reader (R2)](#permission-filtering-per-reader-r2)
- [webUrl](#weburl)
- [Writes, revisions and idempotency](#writes-revisions-and-idempotency)
- [Errors](#errors)
- [Worker mode and concurrency](#worker-mode-and-concurrency)
- [Not in v1 yet](#not-in-v1-yet)

## Turning it on

Off by default: without `client_api.principal_resolver` there is no route, service, listener or parameter. It needs
`api.enabled` (with its hooks: rate limiter, plan gate, workspace, users, members) and a context policy.

```yaml
nowo_task_board:
    api:
        enabled: true
        # … the Task API hooks (see API.md)
    client_api:
        principal_resolver: App\Tasks\DesktopTaskTokens      # TaskClientPrincipalResolverInterface
        context_policy: App\Tasks\DesktopTaskTokens          # TaskClientContextPolicyInterface
        reference_resolver: App\Tasks\DesktopTaskReferences  # optional, tokens/1 references
        link_visibility: App\Tasks\DesktopTaskReferences     # optional, host-object links
        file_resolver: App\Tasks\DesktopTaskFiles            # optional, tokens/1 images
        source_link: App\Tasks\DesktopTaskSources            # optional, POST tasks with source
        file_scheme: beacon-file                             # the scheme of host files in Markdown images
        token_revoker: App\Tasks\DesktopTaskTokens          # optional (3.7.0), POST logout revokes the token
        realtime: App\Tasks\DesktopTaskRealtime             # optional (3.10.0), GET realtime (subscribe-only Mercure JWT)
    change_publisher: App\Tasks\TaskChangePublisher          # optional (3.10.0), committed changes, ids only
        prefix: /api/task-board                              # routes under /api/task-board/v1
        context_header: X-Beacon-Context
```

TaskBoard's access checkers read the security token, so the client API sits behind a **stateless firewall** whose
authenticator is the bundle's (`nowo_task_board.client_api.authenticator`), listed **before** a firewall that would
match the same prefix (for example the Task API's `^/api/`):

```yaml
security:
    firewalls:
        task_board_client:
            pattern: ^/api/task-board/v1/          # ^%nowo_task_board.client_api.v1_path_prefix%/
            stateless: true
            provider: app_users
            custom_authenticators: [nowo_task_board.client_api.authenticator]
            entry_point: nowo_task_board.client_api.authenticator
```

Without that firewall the API fails closed (`500 server_error`, logged).

## Ports the host implements

| Port | Required | What it answers |
|---|---|---|
| `ClientApi\Contract\TaskClientPrincipalResolverInterface::resolve($bearer, $request)` | yes | The `TaskClientPrincipal` of a valid token of the tasks family **now** (user = the host's security user, scopes, a non-secret token id, the device label, a bound context or null); null otherwise (unknown, expired, revoked, another family). Called once per request, never cached. |
| `ClientApi\Contract\TaskClientContextPolicyInterface` | yes | `contextsFor()` (the switcher), `allows($principal, $key)` (every request), `whereFor($principal, $key)` (the tenants of the context as `TaskApiWhere::limitedTo(...)`; never `everything()` — a context whose `where` is everything lists nothing, fail closed). |
| `ClientApi\Contract\TaskClientReferenceResolverInterface::reference($reader, $type, $id)` | no | A `#[title](type:id)` reference as the reader may see it (`TaskClientReference`: type, id, the host's title, a same-origin or `https://` URL), or null. Without it every reference is `{visible: false}`. |
| `Link\TaskObjectLinkVisibilityInterface::visibleTo($viewer, $type, $id)` | no | Whether a host-object link of a task is shown to this reader. Without it every host-object link is `{visible: false}` in the client API (the web UI is unchanged). |
| `ClientApi\Contract\TaskClientFileResolverInterface::canView($reader, $fileId)` | no | Whether an image `![alt](<file_scheme>:<id>)` is shown (`{visible: true, fileId, alt}`); otherwise `{visible: false}` with no id and no alt. |
| `ClientApi\Contract\TaskClientFileUrlResolverInterface::fileUrl($principal, $taskId, $fileId)` | no (3.10.0) | On the `file_resolver` service (it extends `TaskClientFileResolverInterface`): a signed GET URL of a file of **that** task the person may read now (`TaskClientFileUrl`: `https://` URL, expiry at most 300 s, name, size, media type), or null (`404`). Called only after the bundle checked the task. Without it `GET tasks/{id}/files/{fileId}` is `404` and `me.features.files` false. |
| `ClientApi\Contract\TaskClientSourceLinkInterface::link($principal, $source)` | no | The host object a new task links to for its `source` (Beacon: `{type: "chat_message", id: "<uuid>"}`, a chat message the person may read **now**), or null: since 3.10.0 `403 source_forbidden` and nothing is created (3.4–3.9: `422 source_not_visible`). Without it `source` is `400 invalid_field`. |
| `ClientApi\Contract\TaskClientRealtimeInterface::subscription($principal, $topic)` | no (3.10.0) | `client_api.realtime`: a `TaskClientRealtimeSubscription(hubUrl, token, expiresIn)` for exactly `$topic` (`/nowo-task-board/users/<public id>`), or null (`404`). See [Realtime](#realtime-and-changes). |
| `ClientApi\Contract\TaskBoardWebUrlResolverInterface::urlFor($target)` | no (3.20.0) | `client_api.web_url_resolver`: the absolute `https://` web page of a board or task (`TaskBoardWebUrlTarget`: type, the reader's public id, board, tenant, task, context; scalars only), or null. Asked only for items the reader may open. Without it: the bundle's own pages. See [webUrl](#weburl). |
| `Realtime\TaskBoardChangePublisherInterface::publish($changes)` | no (3.10.0) | Root key `change_publisher`: the committed changes, ids only. See [Realtime](#realtime-and-changes). |
| `Api\Hook\TaskApiKindRateLimiterInterface::consumeKind($principal, $kind)` | no (3.10.0) | On the `api.hooks.rate_limiter` service: per-kind budgets. See [Budgets](#budgets). |
| `ClientApi\Contract\TaskClientTokenRevokerInterface::revoke($bearer, $principal, $request)` | no (3.7.0) | Revokes the one token `POST logout` presents (`$bearer` is `#[SensitiveParameter]`, as in `resolve()`) (Beacon: TimeTrack's `ClientFamilyTokenAuthenticator::revoke('tasks', …)`): only that token, never another family's, idempotent (an already revoked, expired or unknown token is a no-op), committed before it returns, a transient failure propagated (never swallowed). Without it logout answers 204 but the token stays valid until it expires (`me.features.serverLogout` false). |

The principal becomes a `TaskApiPrincipal` per request: level **Read** with `task-board:read`, **Tasks** with
`task-board:write` too (never Full, never My tasks), `where` from the context, channel **`app`**
(`ColumnTransitionVia::APP`; not a machine channel, so *humans only* columns let it in, Q-BD-24), token name = the
device label. The person's budgets come from `api.hooks.rate_limiter` (`consume()`, shared with the personal tokens).

## Conventions

- **Stateless**: Bearer only (at most 4096 bytes); cookies, sessions and CSRF are never read; answers are
  `Cache-Control: no-store, private` and `X-Content-Type-Options: nosniff`, and never set a cookie. No CORS.
- **Context**: `X-Beacon-Context: personal` or `org:<uuid>` on every request (unless the token is bound to one, then a
  header naming another context is refused). Unknown, revoked and foreign contexts are one answer: `403
  context_forbidden`. A `whereFor()` that answers `TaskApiWhere::everything()` is a host error: `500 server_error`,
  logged (audit ZCS-L1).
- **Throttling before authentication** (audit ZCS-I6, ZDF-L1 from 3.5): the person's budget is spent as soon as the
  token resolved, before the access (401 / 403 `module_forbidden`), scope and context refusals, so a client looping on a
  refusal is bounded per token. Unknown tokens are not counted by the bundle: the host throttles them per IP (the denied
  event carries the `/24` or `/64`) or at its firewall, as Beacon's family authenticator does.
- **Ids** are the bundle's UUIDs; people are the host's public ids (`TaskApiUsersInterface::apiId()`); never an e-mail.
  Since 3.25.0 (Beacon spec 234) a card's assignees, a detail's members (`members[].user`) and a comment's author carry
  `badges: [{label, variant, title, icon}]` from the host's `member_badge_provider` (`[]` without one), asked once per
  answer; plain text, print it escaped.
- **Dates** are RFC 3339; answers in UTC (`Z`). `allDay: true` when the task's dates are midnight UTC (the bundle's
  date-only dates); a write with `allDay: true` keeps the date part only.
- **Cursors** are opaque and **sealed** (audit ZCS-L2): the sort values of the last scanned row are encrypted and
  authenticated with keys derived from `kernel.secret` (HMAC-SHA-256 in counter mode, a random nonce, a 128-bit tag),
  bound to their list, sort and context; a changed cursor, one of another list or one made with another secret is `400
  invalid_cursor`. Rotating `kernel.secret` invalidates the cursors in flight (the app reloads the list). Since 3.4.1
  the client API refuses an empty `kernel.secret` (build or first request) and pads the sealed values to 32 bytes, so
  a cursor's length does not tell a value's digit count. `limit` 1–100.
  A page may hold fewer rows than `limit` when rows it scanned are not visible to the reader. `nextCursor: null` at the
  end.
- **Repeatable query parameters** (`priority`, `tag`) are read as `?tag=a&tag=b` or `?tag[]=a&tag[]=b`.

## Routes

Read routes need `task-board:read`, writes `task-board:write` (else `403 insufficient_scope`); `POST logout` needs no
scope.

| Method and path | Notes |
|---|---|
| `GET me` | `{apiVersion: 1, user, scopes, context, contexts, features, limits, enums}`; `features.templates` and `activity` are false; `features.serverLogout` (3.7.0) says whether `POST logout` revokes the token on the server; since 3.10.0 `features.realtime` (a realtime port) and `features.files` (a file URL resolver) say whether those routes answer; since 3.30.0 `features.descriptionSource` (always `true`) says the task detail carries [`descriptionSource`](#descriptionsource-since-3300) |
| `GET my-tasks?bucket=&today=&cursor=&limit=` | The caller's open tasks (open or custom column, not completed, not archived) as **assignee** in the context's boards; `bucket` = `overdue`, `today`, `upcoming` (the next 14 days), `no_date`, `review` (as **reviewer**), `all` (default). `today` = the client's local date, within a day of the server's UTC date (else `400 invalid_date`). Sorted by due date, priority, id. The first page also returns `counts {overdue, today, upcoming, review}`. At most 2000 open assignments are read per request. |
| `GET boards?cursor=&limit=&q=` | The context's boards the person may view, by name; `group` = the board's folder, else the host's space of its tenant (`{type: folder\|space, id, label}`). No counts in the list (audit ZCS-L2). |
| `GET boards/{id}` | The board with `counts {open, capped}` (open tasks the reader may open; at most 2000 are read, `capped` says when there were more), the people the caller may assign there (100 at most) and the tags in use (50 at most). |
| `GET boards/{id}/tasks?column=&sort=&cursor=&limit=&assignee=me&priority=&tag=&q=&due=&parent=` | With `column`: that column's top-level cards in board order (30 by default). Without: the list view, `sort` = `position` (default), `due`, `priority`, `updated`, `number`, `votes` (since 3.22.0: most votes first, ties by id; boards with votes off count none; `order_by` is an alias of `sort`, both given must agree). `due` = `overdue`, `today`, `week`, `none` (UTC days); `q` = the Task API's search (`search.max_matches`, else `400 search_too_broad`); `parent=<id>` lists one task's subtasks. |
| `GET tasks/{id}` | The task's detail with `ETag: "<revision>"`. `GET tasks/123?board=<id>` (or `#123`) looks it up by number. Since 3.30.0 it carries [`descriptionSource`](#descriptionsource-since-3300) (a string for an editor, else `null`). |
| `GET tasks/{id}/subtasks?cursor=&limit=` | One level, board order. |
| `GET tasks/{id}/comments?before=&limit=` | Newest first (20 by default); bodies as tokens/1. |
| `GET tasks/{id}/questions?state=` | With `task_questions.enabled` (else `404`): the Task API's question shape, `context` as tokens/1, `waitingForMe`. Since 3.11.1 every person in it is named by public id: `recipients[].id` and `answer(s)[].subject_id` are `user:<public id>` (`null` for an external recipient or a subject the bundle cannot map to a person), `asked_by.id`, `answered_by.id` and `withdrawn.by.id` are public ids (or `null`); never the host's internal id. |
| `GET tasks/{id}/questions/recipients` | Since 3.11.1, with `task_questions.enabled`: the people the caller may ask on the task, in the host's order: `200 {recipients: [{subjectId: "user:<public id>", label, user?}]}` (`user` is the person shape of `assignees`, absent when the host gives no profile). `subjectId` is opaque: send it back unchanged in `POST tasks/{id}/questions` `recipients[]`. External recipients (a signed link, no person) are not listed, nor are people the host gives no public id (`TaskApiUsersInterface::apiId()` refuses); a person the host gives no profile (`profiles()` leaves them out) is listed without `user` — show the `label` (audit ZGS-I5). Questions off, a task out of reach or an older server: one `404 not_found`; a caller who may not ask (token level below `Comment`, or the person's right): `403 forbidden`. |
| `GET questions/waiting` | Open questions addressed to the caller on tasks of the context (100 at most). |
| `GET people?q=&board=` | People the caller may assign on the board whose name starts with `q` (20 at most; the Task API's member lookup minus service accounts). |
| `GET changes?since=&limit=` | Polling: tasks of the context the reader may open changed since the cursor (`[{taskId, boardId, revision}]`, at most 200), `nextCursor`, `reset` (true without `since`, when the cursor is older than 24 hours, or when more than `limit` changed: reload what is shown). No tombstones. |
| `POST tasks` | Quick create (`Idempotency-Key` required). Body: `boardId`, `title`, optional `columnId` (else the first open column), `description`, `priority`, `dueAt`, `startAt`, `allDay`, `estimateMinutes`, `tags`, `assignees` (`"me"` or public ids), `parentId`, `source`. `201 {task}` + `ETag`. |
| `PATCH tasks/{id}` | Any of `title`, `description`, `priority`, `color`, `tags` (the whole list), `dueAt`, `startAt`, `allDay`, `estimateMinutes`, `archived`; `If-Match` required. |
| `POST tasks/{id}/move` | `{columnId, beforeTaskId?, afterTaskId?}`. A column change needs `If-Match: "<revision>"`; a reorder inside the same column accepts `If-Match: *` (last writer wins, no revision bump, as the web board's drag and drop). The column transition policy decides with operation `move` and channel `app`; a refusal is `403 transition_refused {policyCode, message}`. 3.27.0: `409 wip_limit {code, message, limit?}` for `WIP_LIMIT`; `422 fields_required {code, message, fields}` when the column requires fields, sent as `transition: {reason?, customFields?: {"<id>": value}}` (also on `POST tasks`; only the fields the column requires or the host's policy names, each with a value, at most 100: anything else, or `transition` on a move within the task's own column, is `400 invalid_field` `transition`, nothing written); `GET tasks/{id}/move-requirements?columnId=` answers `{required, missing, allowed, code}` with the move's scope and access (404 out of reach). |
| `PUT tasks/{id}/members/{userId}` / `DELETE …` | `{role: assignee\|reviewer\|stakeholder\|watcher}` (`userId` may be `me`); the board's assignee rule applies; `If-Match` required. `DELETE` removes every role of that person. |
| `POST tasks/{id}/checklist-items` | `{checklist, title}` (a subtask tagged `checklist:<name>`); `Idempotency-Key` required; `201 {task (the parent), itemId}`. |
| `PATCH tasks/{id}/checklist-items/{itemId}` | `{title?, done?}` with the **item's** `If-Match`; `done` moves it to the done column or back to the first. `200 {task, itemId, itemRevision}`. |
| `PUT tasks/{id}/vote` / `DELETE …` | Since 3.22.0 (scope `task-board:write`): vote for the card or take the vote back. Needs the right to vote (`TaskCommentPolicy::canVote()`: view + comment right, as the web route and `PUT /v2/task/{id}/vote`) on a board with votes on and a card that is not archived. No body. `200 {ok: true, votes, voted}`; both are idempotent (voting twice, or taking back a vote there is none, is the same answer, `200` with the current state). `Idempotency-Key` optional; budget `write`. Refusals: `404 not_found` (card out of reach, unknown or out of the context: nothing tells it exists), `403 forbidden` (no comment right), `409 votes_disabled`, `409 task_archived`. The cards (since 3.21.0) and the detail carry `votes` (null on a board with votes off) and `voted`; boards carry `votesEnabled`; cards and detail carry `permissions.canVote` (false for a read-only token, votes off, an archived card or a person without the right). |
| `GET realtime` | Since 3.10.0 (contract C-3): `{hubUrl, topic, token, expiresIn}` — a subscribe-only Mercure JWT for the caller's topic `/nowo-task-board/users/<public id>`, at most 900 s; call again to renew. `404` without `client_api.realtime`. See [Realtime](#realtime-and-changes). |
| `GET tasks/{id}/files/{fileId}` | Since 3.10.0 (contract C-5): `{url, expiresAt, name, size, mime}`, a signed `https://` GET URL valid at most 300 s. The task is checked first (in the context, now), then the host checks the file belongs to it. Unknown, removed, another task's or out of reach: one `404 not_found`. Budget `file`. |
| `POST tasks/{id}/comments` | Since 3.10.0: `{text}` (`Idempotency-Key` required; "@Label" mentions as in the web box). `201 {comment}` (the shape of `GET tasks/{id}/comments`). Budgets `write` and `comment`. |
| `POST tasks/{id}/questions` | Since 3.10.0, with `task_questions.enabled` (else `404`): `{text, recipients: [subjectId], options?: [{label, description?, recommended?}], choice?: single\|multiple, allowOther?, context?, dueOn?: "YYYY-MM-DD"}` (`Idempotency-Key` required). `201 {question}` (the shape of `GET tasks/{id}/questions`). Budgets `write` and `comment`. Since 3.11.1 each recipient is a `subjectId` of `GET tasks/{id}/questions/recipients` (`user:<public id>`): an unknown person or one the caller may not ask is `422 invalid_recipient` (`field: recipients`) and nothing is stored. For 3.10 clients, the host resolver's own id of a candidate is still accepted as it is; an entry whose two readings (public id, resolver id) name different candidates is `422 invalid_recipient` with `reason: ambiguous` (audit ZGS-L3: hosts whose public ids can equal the resolver's subject ids should rely on the `subjectId` of the recipients route only). A caller who may not ask is `403 forbidden` before any recipient is read (audit ZGS-L1). |
| `POST questions/{id}/answer` | Since 3.10.0: `{options: [optionId], otherText?, version}` — `version` (the question's `version` as read) is required, else `400 invalid_field` (`field: version`), so an answer never replaces a newer one unseen (audit ZGD-L1). The Task API and MCP (`POST /v2/question/{id}/answer` /
`withdraw`, `TaskApiQuestionOperations`) still accept a missing `version` for backward compatibility since 2.23.0 (no
version check then; audit ZGI-I4): only the client API requires it (`Idempotency-Key` optional). `200 {question}`; a newer version is `409 conflict {currentVersion}`, a withdrawn question `409 question_withdrawn`, a closed task `409 task_closed`, someone who may not answer `403 forbidden`. Budget `write`. |
| `POST logout` | Since 3.7.0 (Beacon Desktop BDA13-L2, as ChatKit 2.4.1 and the TimeTrack client API): signs the client out. The host's revoker revokes the presented token, and only it, then `TaskBoardEvents::CLIENT_API_LOGGED_OUT` (`TaskClientLoggedOutEvent`: token id, user id, `revoked`, network; ids only) is dispatched. **Always `204` with no body** when a Bearer token is sent — also for a token already revoked, expired or unknown (no oracle, no event, nothing revoked), so the client may retry freely; no Bearer token is `401 invalid_token`. No scope, account, context or budget check (a token may always be given up, also after the person lost Tasks); the context header is ignored. Afterwards every call with that token is `401 invalid_token`. A failing revoker is `500 server_error` (`409 unavailable` on a lock conflict): retry, the token is still valid. **Budgets** (audit ZDX-TB-L2, as ChatKit's): an IP whose failed-token budget (`api.hooks.rate_limiter` `failedTokenState()`) is spent gets `429 rate_limited` + `Retry-After` before the resolver is asked; a refused token still answers `204` but is counted (`registerFailedToken()`) and reported (`TaskClientApiDeniedEvent` reason `logout_unknown_token`, no token id), so probing is visible; a valid token spends a logout budget of its own (`consume()` with token id `logout:<tokenId>`, apart from its reads, so they never starve its sign-out): `429` + `Retry-After`, the token is not revoked yet. **Account checks:** the bundle runs none, but a firewall `user_checker` that refuses a disabled account (`AccountStatusException`) makes logout answer `401` without revoking: revoke a person's client tokens when you disable the account (audit ZDX-TB-I2). Route `nowo_task_board_client_v1_logout`. |

Every answer that shows one task carries its revision as `ETag`.

## Host routes under the prefix

Since 3.9.0 this is a documented guarantee (covered by `ClientApiHostRoutesTest`). A host may add its own routes under
`<client_api.prefix>/v1` (for example a notifications preview for Beacon Desktop). To get the client API's checks — the
Bearer token through your principal resolver, the account check, the scope, the context header and its policy, the
person's budget, `Cache-Control: no-store, private`, no cookie and the client API's error shape — a host route sets the
default `Nowo\TaskBoardBundle\ClientApi\Security\TaskClientApiListener::ROUTE_SCOPE` (`_nowo_task_board_client_scope`) to the
scope it needs (`TaskClientPrincipal::SCOPE_READ` or `SCOPE_WRITE`):

```php
// config/routes.php
$routes->add('app_desktop_notification_preview', '/api/task-board/v1/notifications/preview/{id}')
    ->controller(NotificationPreviewController::class)
    ->defaults([TaskClientApiListener::ROUTE_SCOPE => TaskClientPrincipal::SCOPE_READ, '_format' => 'json'])
    ->methods(['GET']);
```

Your controller then reads the checked call from the request (`TaskClientCall::of($request)`: the host's principal, the
`TaskApiPrincipal` with its `where`, and the context), and a `TaskClientApiException` it throws is answered in the client
API's shape (with `request_id`). Since 3.10.0 a host route also names its budgets with the default
`TaskClientApiListener::ROUTE_BUDGET` (`_nowo_task_board_client_budget`), a list of
`TaskApiKindRateLimiterInterface::KIND_*` — Beacon's notifications preview (spec 267 FR-017, contract C-4) uses
`['preview']`:

```php
->defaults([
    TaskClientApiListener::ROUTE_SCOPE  => TaskClientPrincipal::SCOPE_READ,
    TaskClientApiListener::ROUTE_BUDGET => [TaskApiKindRateLimiterInterface::KIND_PREVIEW],
    '_format' => 'json',
])
```
 A host route under the
prefix **without** that default is not the client API's: the listener leaves it alone and only your firewall protects
it. The bundle never routes a path under `notifications/` (it takes none of `notifications/preview/{id}`), and its own
paths are the ones in the table above.

## Realtime and changes

Since 3.10.0 (Beacon Desktop BD-4, Beacon spec 267 block C, contract C-3).

**Token.** `GET realtime` builds the caller's topic, `/nowo-task-board/users/` + `TaskApiUsersInterface::apiId()` (the
public id; never the integer id or an e-mail), and asks `client_api.realtime` for a subscription. The bundle reads the
JWT's claims before it answers and refuses (`500 server_error`, logged; the client gets nothing) a token that is not a
signed JWT, whose `mercure.subscribe` is not exactly `[topic]`, that carries a non-empty `mercure.publish`, or whose
`exp` is not within the next 900 seconds, and a hub URL that is not `https://` (`http://` only for a local hub: `localhost`, `127.0.0.1` or `[::1]`, for development). No
wildcard, no other person's topic, no publish right ever reaches the client. Renewal = calling again (a read budget).

**Events.** With the root key `change_publisher` the bundle collects its own task events of each request, console
command or handled Messenger message (a failed message's changes are dropped: its writes may have been rolled back,
audit ZGD-L3; since 3.11.0, with `events.after_host_commit` only committed changes reach the collector, so a failed
message publishes them; without it, what an earlier handler or transaction of that failed message committed is only in
`GET changes`, audit ZGI-L1) — created, updated, moved, status changed, completed, reopened, members, archive (also a provider sync's
archive and restore), links, dependencies, time, comment deleted, the tasks a column deletion moved (`task.changed`), comment added (`comment.added`), question asked / answered / withdrawn
(`question.changed`), task erased (`task.deleted`) — as `Realtime\TaskBoardChange {type, taskId, boardId, at}` (ids and
a UTC time only), one per type, task and board (since 3.11.0, audit ZGI-I1; a deleted task keeps only its
`task.deleted` row, ZGI-I2), and calls `publish()` once the unit of work is over (`kernel.terminate`, after
the response was sent; `console.terminate`; after each handled Messenger message), in batches of at most 500. A task
moved to another board gives one `task.changed` row per board (the new one and the one it left, audit ZGD-L2), so the
host can tell the readers of the old board too (only ids; they refetch and get `404`); a restructure inside one board
gives one row (audit ZGI-I3). A publisher that
throws is logged by class and dropped: the request never fails for it, and clients fall back to `GET changes`. At most
10 000 distinct changes are kept per unit of work. The **host** decides who receives each change (who may read the task
**now**) and publishes it on those people's topics; the payload it sends must stay ids only.

## Budgets

Since 3.10.0 (Beacon spec 267 block B, contract C-7). Every request spends the person's budget
(`TaskApiRateLimiterInterface::consume()`, as before). When the same service also implements
`TaskApiKindRateLimiterInterface`, a request then spends one request of each budget kind of its route:

| Kind | Client API routes | Task API (`/v2`) |
|---|---|---|
| `write` | every write (incl. `PUT`/`DELETE tasks/{id}/vote`) | every non-GET request |
| `create` | `POST tasks`, `POST tasks/{id}/checklist-items` | task, checklist, checklist item create, bulk |
| `comment` | `POST tasks/{id}/comments`, `POST tasks/{id}/questions` | comment create, question ask |
| `search` | `GET boards/{id}/tasks` with a non-empty `q` | — |
| `file` | `GET tasks/{id}/files/{fileId}` | — |
| `preview`, `heartbeat` | host routes (`ROUTE_BUDGET`) | — |

`heartbeat` spends **only** its own budget (a keep-alive never starves the reads); every other kind is spent on top of
the person's budget. Key the budgets by the person and the kind so the Desktop token and the person's personal tokens
share them. Over any budget: `429 {ok: false, error: "rate_limited", request_id}`, `Retry-After` (whole seconds, at least
1) and that budget's `X-RateLimit-*`; the Task API answers `429 RATE_001`. Without the interface nothing changes.

## Text: tokens/1

Descriptions, comments and question contexts are `{format: "tokens/1", blocks: [...]}` — the format of ChatKit's client
API (Q-BD-16, Q-BD-25), produced by TaskBoard's own converter (`ClientApi\Text\TaskTextTokens`):

- blocks: `paragraph`, `heading` (`level` 1–3), `quote`, `list` (`ordered`, `items`; a task list adds `checked`), `code`,
  `rule`;
- inline tokens: `text` (`marks`: `bold`, `italic`, `strike`), `break`, `code`, `link` (`http(s)` and `mailto` only),
  `reference`, `image`.

A `reference` (`#[title](type:id)`) is the host's for this reader: `{visible: true, refType, id, title, url}` (the title
the host returns; the one written in the text is never shown), else `{visible: false, text: "Content not visible"}`.
References inside code are never resolved. An `image` is `{visible: true, fileId, alt}` only for a host file the reader
may open; any other image is `{visible: false}`. Mentions stay text (TaskBoard keeps a comment's mentioned users beside
the body). The app renders every string as a text node.

Limits (audit ZCS-M1, ZCS-I4): a text is read up to 64 KB, cut on a character boundary (the body then carries
`truncated: true`); emphasis (`bold`, `italic`, `strike`) is read on lines of at most 4 KB, over the first 16 KB of a
text and for at most 256 spans, each at most 2000 characters — beyond that the text is plain `text` tokens. The
conversion is linear: one pass over each line, only a span's inside read again.

## descriptionSource (since 3.30.0)

Beacon Desktop spec 318 FR-005 (Q-DS-1..6): an editor needs the text as saved to edit it without losing what tokens/1
cannot rebuild (embeds, HTML blocks, unusual lists, references it cannot resolve).

- **Where.** Every TaskDetail: `GET tasks/{id}` and every write that answers `{task}` (`POST tasks`, `PATCH tasks/{id}`,
  `POST tasks/{id}/move`, `PUT` / `DELETE tasks/{id}/members/{userId}`, `POST` / `PATCH` checklist items, whose answer
  is the parent's detail). The key is always there. Never on a card or in a list (`my-tasks`, `boards/{id}/tasks`,
  `subtasks`, `changes`).
- **Value.** A string only when the call has the write level (`task-board:write`) **and** `canEditTask()` allows the
  task (the rule of `permissions.canEdit`, so the host's `TASK_ACCESS_CHECK` listener can make it read-only); else
  `null`, so a read-only client gets nothing more than tokens/1. The string is the stored description byte for byte:
  no normalisation, no reference or file resolution, `""` without a description. A stored text longer than a `PATCH`
  accepts (`TaskClientInput::DESCRIPTION_MAX`, 100 000 characters; only text saved by another channel) is `null`.
- **Edits.** No source revision: send the detail's `revision` as `If-Match` with `PATCH tasks/{id} {description}`; an
  edit based on a stale source is `409 conflict {currentRevision}`, nothing written.
- **Headers.** Like every client API answer: `Cache-Control: no-store, private` (on the `GET`, the `PATCH` and every
  other answer carrying a detail). A replay of an `Idempotency-Key` returns the stored answer (same token, 24 hours).
- **Client.** Use it only when `me.features.descriptionSource` is true and the value is a string; display still comes
  from `description` (tokens/1). Keep it in memory for the open editor only. Why this is acceptable:
  [SECURITY](SECURITY.md#client-api-descriptionsource-since-3300).

## Permission filtering per reader (R2)

- Every list is narrowed by the context's `where`, then by the person's access (the guard's reach, `canViewBoard()`,
  `canViewTask()`, the `BOARD_ACCESS_CHECK` / `TASK_ACCESS_CHECK` listeners, the plan gate) **before** it is paged or
  counted. A single object out of reach, unknown or of another context is `404 not_found` (one answer); every 404 of an
  authenticated call dispatches `TaskClientApiDeniedEvent` (`not_found`).
- A parent, subtask or dependency the reader may not open is `{visible: false}` with no id, number or title.
- Host-object links: `{visible: false}` unless `TaskObjectLinkVisibilityInterface` says yes; attachment links are
  `{visible: false}` in 3.4.0.
- People: the host's profile for this reader (`TaskApiUsersInterface::profiles()`); an avatar URL is kept only when it
  is same-origin or `https://`.

## webUrl

Since 3.20.0 boards (`GET boards`, `GET boards/{id}`), task cards (every task list), the task detail and comments carry
`webUrl`: where the item opens in the web UI for this reader, or `null`.

- From `client_api.web_url_resolver` (`TaskBoardWebUrlResolverInterface`); without it the bundle's own board and task
  routes, absolute (a route that needs more than the id gives null).
- The default URLs are the router's absolute URLs, so their host comes from the request: set `framework.trusted_hosts`
  (a host behind a proxy must also configure its trusted proxies), or use `client_api.web_url_resolver`, which takes no
  request input (audit ZKQ-I-2).
- A comment's URL is its task's URL with its fragment replaced by `#nowo-task-comment-<comment id>`, the id of the
  comment's item on the task page.
- `null` when the reader may not open the page (`canViewBoard()` / `canViewTask()`, the access events), when the
  resolver throws or the users hook refuses the reader's id (logged by class name only; the default resolver never asks
  for the id), and for any URL that is not safe: only absolute `https://` with an ASCII
  host, at most 2048 bytes; refused: `\`, whitespace and any control, format or separator character (`[\p{C}\p{Z}]`,
  so U+202E, U+2028, U+0085, U+00A0), invalid UTF-8, `%` in the host, user info. A client opens it in the browser and
  never uses it for API calls.
- The checklist items and subtasks of a task are in `position`, `created_at`, `id` order (3.20.0: a checked item takes
  the done column's next free position, so siblings may share one). `GET tasks/{id}/subtasks` pages over the same keys
  (a cursor from 3.19 or older is `400 invalid_cursor`: start again); a board's task lists keep their `position`, `id`
  keyset.

## Writes, revisions and idempotency

- **`If-Match: "<revision>"`** is required on every change of an existing task (Q-BD-29): missing is `428
  precondition_required`; another revision is `409 conflict {currentRevision}` and nothing is written.
- **`Idempotency-Key`** is required on `POST tasks` and `POST tasks/{id}/checklist-items`, optional on the other writes:
  the Task API's store (`api.hooks.idempotency_store`), 24 hours, scoped to the token exactly as the Task API scopes it
  (`sha256('nowo-task-board-api|' . tokenId)`), so `TaskApiIdempotencyStoreInterface::forget()` on revocation or erasure
  drops both APIs' answers. Another request with the same key (another body, query, context or `If-Match`: a fresh revision needs a fresh key, audit ZCS-I3) is `409 idempotency_mismatch`; while it runs, `409
  idempotency_in_flight`. A replay answers `Idempotency-Replayed: true` and re-checks reach first.
- Every write dispatches `API_WRITE` with `channel: app` (without a listener: `503 audit_unavailable`); creates ask the
  host's plan limits (`403 plan_limit`).

## Errors

`{ok: false, error: <code>, request_id}` plus the fields noted. Since 3.10.0 every error answer carries `request_id`: the
host's correlation id of the request (`Nowo\CorrelationContract\CorrelationIdProviderInterface`, Beacon spec 235), or
null without one.

| Status | Codes |
|---|---|
| 400 | `invalid_context`, `context_required`, `invalid_cursor`, `invalid_limit`, `invalid_json`, `invalid_field` (`field`), `invalid_date`, `search_too_broad`, `parent_refused` (`reason`) |
| 401 | `invalid_token` (missing, unknown, expired or revoked token, or a disabled or anonymised account) (+ `WWW-Authenticate: Bearer error="invalid_token"`) |
| 403 | `insufficient_scope` (+ `WWW-Authenticate`), 3.5 `module_forbidden` (`message`, `module: tasks`; valid token, the host signalled with `TaskBoardModuleForbiddenException` that the person lost the Tasks permission; no `WWW-Authenticate`: hide the module, do not sign out), `context_forbidden`, `forbidden`, `plan_limit` (`reason`: `tasks_module`, `limit`), `transition_refused` (`policyCode`, `message`), 3.10 `source_forbidden` (the host refused or does not know the `source`; nothing created) |
| 404 | `not_found` |
| 409 | 3.27.0 `wip_limit` (`code: WIP_LIMIT`, `message`, `limit`), `conflict` (`currentRevision`; on an answer `currentVersion`), 3.10 `question_withdrawn`, `task_closed`, 3.22 `votes_disabled`, `task_archived`, `parent_refused` (`reason`), `idempotency_mismatch`, `idempotency_in_flight`, `unavailable` (`code: CONFLICT_001`, `Retry-After`), `partial` (`code: CONFLICT_002`: read again) |
| 413 | `invalid_json` (a body over `api.max_body_bytes`) |
| 422 | 3.27.0 `fields_required` (`code: STATUS_FIELDS_REQUIRED`, `message`, `fields`: the empty fields the column requires, a dropdown's `options` inline; nothing written), 3.11.1 `invalid_recipient` (`field: recipients`, `reason: ambiguous` when the entry names two different candidates; a question recipient the caller may not ask; nothing stored) |
| 428 | `precondition_required` |
| 429 | `rate_limited` (+ `Retry-After`) |
| 500 | `server_error` |
| 503 | `audit_unavailable`, `idempotency_unavailable` |

Every refusal from authentication on dispatches `TaskBoardEvents::CLIENT_API_DENIED` (`TaskClientApiDeniedEvent`: the
reason, the token id and user id when known, the `/24` or `/64` network; ids and codes only).

## Worker mode and concurrency

- FrankenPHP worker mode with the kernel kept alive (REQ-RUNTIME-002): the principal lives in a request attribute, the
  context and `where` are request data, references and files are memoised per text conversion only; no static cache.
  `ClientApiWorkerTest`: one kernel, 500 rounds, two people in two contexts, a board grant flipped every round, a token
  revoked and a membership removed half-way, flat memory.
- REQ-RUNTIME-003: every change runs in one short transaction (`TaskApiTransaction`: rollback to the entry level, the
  connection closed when that rollback fails, the original exception rethrown, the events held until the commit); the
  column a move or a checklist tick enters is locked before the task's (or item's) row (the Task API's order, audit
  ZCS-L3), then `If-Match` is compared on the locked row and the change is built from the row as locked (audit
  ZCS-I1); the host's source link is asked before the transaction (no I/O under the locks). See [CONCURRENCY](CONCURRENCY.md).

## Not in v1 yet

Parent changes of an existing task, templates and the activity panel. (Since 3.10.0: realtime, the change publisher,
comments, questions, files and per-kind budgets; subtasks are created with `POST tasks` and `parentId` since 3.4.0.)
Never in v1: deleting tasks (archive instead), board and column
management, dependencies and links editing, custom field values, uploads, time entries (the TimeTrack client API owns
time), bulk updates.
