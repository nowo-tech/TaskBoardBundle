# Security

## Table of contents

- [Attack surface](#attack-surface)
- [Threats and mitigations](#threats-and-mitigations)
- [Access control model](#access-control-model)
- [Provider sync: host duties and known limits](#provider-sync-host-duties-and-known-limits)
- [ClickUp OAuth connection (since 3.1.0)](#clickup-oauth-connection-since-310)
- [ClickUp import plans (since 3.2.0)](#clickup-import-plans-since-320)
- [Jira Cloud provider (since 3.12.0)](#jira-cloud-provider-since-3120)
- [Trello provider (since 3.19.0)](#trello-provider-since-3190)
- [Jira OAuth 2.0 (3LO) (since 3.18.0)](#jira-oauth-20-3lo-since-3180)
- [Sync writes by e-mail (fixed in 1.28.0)](#sync-writes-by-e-mail-fixed-in-1280)
- [New board scope step (since 1.30)](#new-board-scope-step-since-130)
- [Unmatched columns (since 1.28.0)](#unmatched-columns-since-1280)
- [Task types, tag colours and descriptions (since 1.28.0)](#task-types-tag-colours-and-descriptions-since-1280)
- [Task numbers and calendar (since 2.1)](#task-numbers-and-calendar-since-21)
- [Move and duplicate (2.3)](#move-and-duplicate-23)
- [Recurring tasks (2.3)](#recurring-tasks-23)
- [UiKit migration (2.0.0)](#uikit-migration-200)
- [Beacon override reduction (2.5)](#beacon-override-reduction-25)
- [Beacon override reduction (2.6)](#beacon-override-reduction-26)
- [Task API (2.2)](#task-api-22)
- [Shared write rules (2.2)](#shared-write-rules-22)
- [Concurrency: fixed lock order (2.21)](#concurrency-fixed-lock-order-221)
- [Sync backlog and raw archive (3.31.0)](#sync-backlog-and-raw-archive-3310)
- [Sync diagnostics (3.28.0)](#sync-diagnostics-3280)
- [Column transition requirements (3.27.0)](#column-transition-requirements-3270)
- [Task menus, context menus and focus mode (2.22)](#task-menus-context-menus-and-focus-mode-222)
- [Lock conflicts: 409 + Retry-After (2.22)](#lock-conflicts-409--retry-after-222)
- [Member badges and write provenance (since 2.18)](#member-badges-and-write-provenance-since-218)
- [Questions on tasks (2.23)](#questions-on-tasks-223)
- [Logging and personal data](#logging-and-personal-data)
- [Personal data in synced tasks (RGPD / LOPDGDD)](#personal-data-in-synced-tasks-rgpd--lopdgdd)
- [Client API v1 (since 3.4.0)](#client-api-v1-since-340)
  - [Client API: descriptionSource (since 3.30.0)](#client-api-descriptionsource-since-3300)
- [Personal-data export and "Forget this person" (since 3.4.0)](#personal-data-export-and-forget-this-person-since-340)
- [Dependencies](#dependencies)
- [Reporting](#reporting)
- [Release security checklist](#release-security-checklist)
- [Native custom fields and the Custom fields page (since 3.3.0)](#native-custom-fields-and-the-custom-fields-page-since-330)

## Attack surface

| Input | Description |
|-------|-------------|
| **Manage routes** | Authenticated CRUD for boards, columns, tasks, members, and links under `/tools/task-board`. |
| **Task import** | Authenticated file upload (CSV/JSON) on `board_import`; parsed server-side by tagged importers. |
| **Task forms** | Symfony forms for board/task creation and updates (title, description, links, members). |
| **Configuration** | `nowo_task_board` YAML (routes, table prefix, access checker, team resolver). |
| **Provider sync (since 1.23, opt-in)** | Server-side calls to a task provider's API with the host's token, file downloads from the provider's attachment hosts, remote text stored as Markdown. |
| **Task API (since 2.2, opt-in)** | Stateless routes under `api.prefix`, off by default. Token authentication is the host's; `Api\Security\TaskApiRequestListener` and `TaskApiGuard` fail closed. Audit IA: a token whose user the access checker refuses counts as a failed token (L1); with tenancy the guard asks the bundle's tenant resolver too (L2); the security-user check compares ids, not classes, and an `access_control` refusal reads as 403 (I2, I3, documented in [API](API.md)). `TaskManager::archive()` dispatches no domain event, as no UI archive exists; the API's write audit is `API_WRITE` (I5). Writes (2.2, S4): the guard's capability table per write, `API_WRITE` required, the plan limit refused when no `QUOTA_CHECK` listener answers, idempotency keys scoped to the token with hashes only and a replay checked again; the kept answers hold task text for 24 hours (`forget()` on revocation or erasure). Audit IA (2026-11-08): Pass-Low at `637494e`. |
| **TimeTrack bridge** | Optional. When TimeTrack is installed, task provider exposes trackable tasks; access gated by `TaskAccessGuard`. |

## Threats and mitigations

| Threat | Risk | Mitigation |
|--------|------|------------|
| **Unauthorized board access** | Anonymous users open manage UI. | Symfony firewall + `access_control` on `/tools/task-board` and, since 3.35, on the pickers' route `/api/taskboard/v1/board/{boardId}/task-choices` (`routes.task_choices`); `TaskBoardAccessCheckerInterface`. Keep `security.allow_unauthenticated: false` in production (demo-only bypass). |
| **IDOR on tasks/boards** | User reads or edits another user's board, task, column, link or member by id. | `TaskBoardResourceAccessChecker` on every id-based action: creator, team members, task members and `security.manage_roles` only (403 otherwise, 404 for unknown ids); the index lists accessible boards only. Extend with `BoardAccessCheckEvent` / `TaskAccessCheckEvent` listeners. |
| **Task pickers' search (since 3.35)** | A person searches for the titles of tasks they may not read. | `task_choices` (GET, session user): the board must be of the request's tenant; parents need the board and each listed task editable; dependencies need the edited task (of that board) editable and each listed task viewable. At most 20 titles, `private, no-store`, `nosniff`. Tasks they may not pick are stepped over and never named; the pick is checked again on the post. Known limit: a search reads at most 2 040 matches, so for a person who may read only some tasks of a board, a longer run of unreadable matches (or a slower answer) can tell that many exist, never which. |
| **Script URLs in task links** | `javascript:` / `data:` URL stored as a link and rendered in `href`. | `Url(protocols: [http, https])` on the link form; render-time `nowo_task_board_safe_url` filter outputs `#` for any other scheme. |
| **CSS injection via column colour** | Arbitrary string rendered inside `style="…"`. | Hex-colour `Regex` on the column form; render-time `nowo_task_board_safe_color` filter drops non-hex values. |
| **Malformed kanban input** | Column id of another board or nested `columnOrder[]` arrays. | `TaskManager::move()` throws `ColumnNotFoundException` (HTTP 400); non-string `columnOrder` entries → HTTP 400. |
| **Unauthorized time tracking** | User tracks time on tasks they cannot access. | `TaskAccessGuard::canTrack()` checks assignee and team membership before TimeTrack provider returns tasks. |
| **XSS in task content** | Malicious HTML in task descriptions. | Twig auto-escaping; rich text via TiptapEditorBundle when configured. |
| **CSRF on forms** | Cross-site form submission. | Symfony CSRF tokens on all manage forms (`form_start` / `form_end`). |
| **CSRF on AJAX / bare POSTs** | Cross-site drag-and-drop move/reorder, advance, priority, remove link/member. | Explicit `isCsrfTokenValid` (fail-closed) on `reorderColumns`, `advanceTask`, `moveTask`, `removeLink`, `removeMember`, `updatePriority`. Twig/`fetch` send `_token` (REQ-SEC-005). Token ids: `task_board_column_reorder`, `task_board_task_move`, `task_board_task_advance`, `task_board_task_priority`, `task_board_task_link_remove`, `task_board_task_member_remove_{memberId}`. |
| **Provider tokens (sync, since 1.23)** | A token in logs, events, the profiler, exceptions, the database or a page. | The bundle never stores a token (the host's `ProviderCredentialResolverInterface` gives one per run). `ProviderCredential` redacts its debug output and refuses serialization; adapters send it only to the provider's fixed API host; provider errors are fixed messages with no chained exception; logs, events, the run history and cursors hold ids, codes and counts only; the HTTP client is the bundle's own (not the profiler-traced `http_client`). A canary-token test checks every one of these. |
| **SSRF through synced files (since 1.23)** | A remote attachment or image URL pointing at internal services. | `RemoteFileFetcher`: https only, the provider's attachment hosts only, no user info / port / IP literal, private and metadata addresses refused after DNS (`NoPrivateNetworkHttpClient`, plus nowo-tech/outbound-url-guard-bundle when installed), redirects followed manually and re-checked, no credential sent, size capped while streaming, type sniffed; SVG, HTML, scripts and executables always refused. |
| **Script in synced text (since 1.23)** | HTML, `javascript:` links or bidi tricks in remote descriptions and comments. | `RemoteContentSanitizer` stores Markdown without raw HTML, keeps only http(s) / mailto link targets, removes controls and bidi overrides and caps the length; the host's `TaskTextRendererInterface` still escapes or sanitizes on output. |
| **Who manages a connection (since 1.23)** | A board editor links, refreshes or unlinks without the right. | `canManageBoardConnection()` (`BOARD_ACCESS_CHECK` with `ACTION_MANAGE_CONNECTION`; default: board creator or `manage_roles`), 404 for others, re-checked for every run (scheduled runs stop when the user loses the right); per-task writes still need `canEditTask()`. Every action is a POST with its own CSRF token. |
| **Mass archive (since 1.23)** | A token that lost access makes a sync archive a whole board. | Only a complete id scan of the same run archives; an empty scan or more than `max_archive_ratio` of the linked tasks is held until a manager confirms; nothing is ever deleted. |
| **Who maps people (since 1.25)** | A user without manage rights reads the people (e-mails) or re-maps them. | Every directory operation and scan needs `canManageBoardConnection()` on **every** board of the directory (`PeopleMappingDeniedException`, routes 404); host routes add CSRF. |
| **Access through a mapping (since 1.25)** | Mapping a remote person to a user who cannot see the board makes them creator or member, and the participant rule grants the task. | Projection rule: `canViewBoard()` before any creator / member / comment author is written; otherwise the person stays a reference. Re-projection only where the user can view the board at execution time. |
| **Privilege by re-mapping (since 1.25)** | Content re-pointed to a teammate who gains authorship and edit rights. | Only an explicit `reassign()` by an authorised actor moves imported content; the target is re-checked as a candidate and viewer per board; `SYNC_PERSON_REASSIGNED` and per-task history. Automatic matching never moves content. |
| **E-mail takeover (since 1.25)** | Someone registers a victim's ClickUp e-mail and gets auto-mapped. | `auto` only with `verified = true` from the host (`require_verified_email`, default true), else `suggested` (human confirmation); candidates scoped by the host; exactly one match; a changed e-mail never re-maps automatically. |
| **Double identity / cross-tenant (since 1.25)** | One remote identity mapped to two users, or one tenant seeing another's people. | One person row per (scope, provider, workspace, remote id) (unique index); `directoryScope()` in the directory key; `candidateById($board, …)` is the only user lookup; reassign touches only the directory's boards. |
| **Silent mapping change (since 1.25)** | Mappings change without trace. | `SYNC_PERSON_MAPPED` on every change (automatic ones with a null actor), reassign / anonymise / review / reproject events; history stores `person:` / `user:` tokens, never names. |
| **Hard delete of a user (since 1.25)** | Deleting a user cascades the boards, tasks, documents and comments they created (with everyone's tasks on their boards). | Since 1.25 (audits FP-M1 / FP-L7) the board, task and document creators and the comment author are `ON DELETE SET NULL` with a name snapshot: no board, task, subtask, document or comment goes with the user. `detachUser()` before the delete detaches them explicitly (and, with `anonymise`, clears the names); erasure order in UPGRADING. Still cascaded: memberships, the user's history entries and their own manual time. A delete without `detachUser()` keeps the name snapshot (FP-I11). |
| **Token scope for time (since 1.25)** | Importing time needs an admin token, which is more powerful. | Every provider call is a `GET` to the constant base URI (`ProviderHttpClient` has no other verb); `assignee` ids come only from the directory; the run stores only `time_mode`. ClickUp tokens have no read-only scope: read-only is a bundle guarantee. |
| **Resource abuse (since 1.25)** | Huge workspaces, endless window splits, mass reassign. | `max_windows_per_run`, window halving down to one hour, assignee chunks, the E5 cap, scans ≤ 15 calls, list search ≤ 40 calls, reassign batches with a cursor. |
| **Remote names and descriptions (since 1.25)** | Controls, bidi or markup in names. | Names are one sanitised line (≤ 120); ids are pattern-checked; time-entry descriptions are plain text (controls and bidi stripped) and passed to the host only, never stored or logged by the bundle. |
| **New provider calls (since 1.27.0)** | More outbound calls with the host's token; a remote answer that makes a run ask without end. | All `GET` through `ProviderHttpClient` to the constant base URI, with pattern-checked ids: `task/{id}/time_in_status` (`sync.status_history.max_calls_per_run`, only for tasks a run wrote; budget kept across slices), `comment/{id}/reply` (`max_comments_per_task`), the archived pass of `list/{id}/task` and `team/{id}/task` (same page caps and paging guard). The token never enters `remote_meta`, the stats or a cursor; cursors are `<n>` / `a<n>`. |
| **Personal data in read-only data (since 1.27.0)** | Names copied into JSON escape `anonymise()`. | Estimates per assignee and `people` custom fields store `person:<id>` (or `ref:<provider user id>` without a directory); names are read from `task_board_sync_people` when shown. Test: the raw columns hold no name, and a forgotten person disappears from the panel. |
| **Remote custom fields (since 1.27.0)** | Script, `javascript:` links, huge values or forged types. | `ClickUpCustomFieldParser`: types checked, text sanitised and cut, only http(s) URLs, valid e-mails without `?` or `&`, finite numbers, hex colours; choices capped; what does not fit is kept as text. A misfit never redefines the board's field, and `SyncFieldViewProvider` and the template re-check a URL before drawing a link (audit GW-L1). Rendered escaped; the `mailto:` value is URL-encoded. E-mail, phone and text values are personal data when they name someone: see [below](#personal-data-in-synced-tasks-rgpd--lopdgdd). |
| **Files of comments (since 1.27.0)** | A copied file that erasure does not know stays in the host's storage. | Tracked in `task_board_sync_attachments` (key `comment:<hash>:<hash>`), so `TaskErasedEvent::$attachmentRefs` names it; reused while unchanged; replaced and removed copies are deleted; nothing is downloaded for a comment in conflict; same `RemoteFileFetcher` allow-list (audit GW-M2). |
| **Lost work and rate limits (since 1.27.0)** | A provider error, or a token that may not read an endpoint, burns requests or silently skips tasks. | A failed page defers every task not finished (GW-L2, also in 1.26.3). Budgets: `status_history.max_calls_per_run`, `comments.max_reply_calls_per_run`, `watchers.max_detail_calls_per_run`; a 403 on time in status stops those requests for the run. What was not read is reported as such. |
| **Remote keys in stats (since 1.27.0)** | An answer with thousands of keys grows the stored report, or injects markup into it. | Keys must match `[a-z0-9_]{1,40}`; at most 200 keys per run (`SyncTaskDetailsWriter::MAX_KEYS`); rendered escaped; values are never stored, only counts. |
| **People page (since 1.27.0)** | A viewer reads remote e-mails, or re-maps someone. | `canManageBoardConnection` on every board of the directory (404 otherwise), CSRF on save, candidates only from the host's resolver, a same-name candidate is only suggested (a remote person chooses their name; GW-L3), a row absent from the POST is left alone (GW-L4), `SYNC_PEOPLE_MAPPING_CHANGED` with ids only; a mapping grants no access (projection rule). |
| **Board settings and Delete board (since 3.11.0)** | A user who may only view or edit a board renames it, changes its slug or deletes it; a forged request; a stale dialog overwrites someone else's settings. | Both routes need the access checker, then `canViewBoard()` (404 otherwise, also for another tenant's board) and `canManageBoard()` (`BOARD_ACCESS_CHECK` with `ACTION_MANAGE`; 403) on GET and POST alike; the eraser checks the manage decision again on every slice. CSRF on both forms (`task_board_settings`, `task_board_board_delete`). Settings: the base digest is compared on the locked row (409, nothing written); a slug of another board of the tenant is refused (422) and the unique index catches a race. Delete: the board's name typed again (server-side compare), a provider-linked board refused, the host's `BOARD_DELETE_CHECK` may refuse; tracked time is kept (detached). Answers with typed values are `no-store`. |
| **Big board deletion after the response (since 3.11.0)** | The rest of a deletion runs unchecked or leaks into the next request of a worker. | The default continuation keeps the eraser's signed cursor in memory only (never sent to the browser), runs at `kernel.terminate` of the same request with the same person (the eraser re-checks `canManageBoard()` and the cursor's board, actor and operation), at most 15 slices, and is emptied by `reset()` (`kernel.reset`). A host continuation (`board.delete_continuation`) keeps the cursor server-side too. |
| **Quick add of several tasks (since 3.11.0)** | One post creates many tasks past the quota, or a huge text. | One quota check for all the lines (`count` = the number of lines); at most 50 lines of at most 255 characters each (`TaskConstraints::quickAddTitles()`); the edit right on the board as before; CSRF of the task form. A parent chosen in the add task dialog must be one of the offered active tasks of the same board. |
| **Malicious import files** | Oversized or crafted CSV/JSON uploads. | Authenticated route only; Symfony file upload limits; parsers validate structure; import runs in orchestrator with explicit source selection. |

## Access control model

1. **Route level** — `TaskBoardAccessCheckerInterface` (default: role-based via `ConfigurableTaskBoardAccessChecker`).
2. **Resource level** — `TaskBoardResourceAccessChecker` (board creator, team members, task members, `security.manage_roles`; toggle with `security.resource_scoping`), overridable by `BOARD_LIST_QUERY`, `BOARD_ACCESS_CHECK` and `TASK_ACCESS_CHECK` listeners. The board, the list and the Gantt show every task of a board the person may open; the task page also asks per task, for its own task and, since 3.34.1, for every other task it names.
3. **Managing columns** (since 2.5.0) — `canManageColumns()`: `canEditBoard()` plus the host's `BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS` decision (granted by default). Every path that changes a board's columns asks it: the seven column and column-set routes, the Task API status paths, a file import that would add columns, a provider sync (its actor) and `updateStatusColumnMap()` (no actor: no column). `deny()` sticks against a later `grant()`; `markReadOnly()` on the event refuses it too. Controls, the reorder URL and its token are not rendered when it is refused. Not column management, by design (audit IM-I5): creating a board (its default columns or a column set: `canCreateBoard()` and the quota) and emptying or deleting a board (`ACTION_MANAGE`). A listener that denies unknown actions denies this one too (see UPGRADING, To 2.5.0).
4. **Logging time through the Task API** (since 2.4.0) — `canTrackTime()`: view access plus the host's `TaskAccessCheckEvent::ACTION_TRACK_TIME` decision; with no answer (or a grant marked read-only), the edit right, as before. `deny()` refuses even an editor and sticks against a later `grant()`.
5. **Time tracking** — when TimeTrack is installed, `TaskAccessGuard` validates assignee or team membership before exposing tasks to TimeTrack.

## Provider sync: host duties and known limits

Since 1.23 (audit Appendix EG). What the host must do, and what the bundle does not do:

- **Render remote Markdown safely.** `RemoteContentSanitizer` empties every link target that is not http, https or
  mailto and removes raw HTML outside code (EG-L3), but it is the second line of defence. A host rendering task text
  with league/commonmark must set `allow_unsafe_links: false` (and `html_input: escape` or `strip`), or sanitize the
  HTML afterwards (symfony/html-sanitizer).
- **Serve stored files safely (EG-I2).** `TaskAttachmentStorageInterface::store()` gets the sniffed MIME type, which
  depends on libmagic: HTML after a long text prefix can be sniffed as `text/plain`. Serve stored files with the stored
  type, `X-Content-Type-Options: nosniff`, and `Content-Disposition: attachment` for anything that is not an image.
- **Keep URLs out of logs (EG-L4).** The bundle's own HTTP clients get no logger. A client given through
  `sync.http.client` must not log URLs either (signed attachment URLs carry their signature in the query).
- **Long pages and the lock (EG-I4).** The run's heartbeat is written between pages. A page of 100 tasks with many
  large files can exceed the 10-minute stale window; a concurrent run may then take the lock (the database keys still
  prevent duplicates). Keep `sync.attachments.max_bytes_per_run` and the time slice (`inline_slice_pages`) modest.
- **The actor's rights (EG-I5).** `canManageBoardConnection()` checks the board creator and `security.manage_roles`
  through the **session** user's roles. A custom `SyncActorResolverInterface` that returns another user than the one
  clicking inherits the clicking user's role check; per-task writes still require `canEditTask()` for the actor.
  Worker runs (no session) only pass for the board creator.
- **Outbound guard settings (EG-I6).** `OutboundUrlGuardAdapter` builds `OutboundUrlGuard` with its own (strict)
  defaults, not the host's configured guard service: host allow / deny lists of that bundle do not apply to synced files.
- **Candidates without a resolver (FP-I1).** Without `sync.people.resolver` and without `assignee_provider`,
  `DefaultSyncPersonResolver::isCandidate()` is true for every user and `candidateById()` finds any user id: a board
  manager can map a remote person, and so route imported time through the sink, to any account of the host.
  Multi-tenant hosts must set `sync.people.resolver` (or at least `assignee_provider`).
- **Time and auto-matching (FP-I2).** Only people mapped to a user reach the time sink. Auto-matching trusts the
  provider's (validated, ASCII) e-mail: a linked workspace's admin can attribute time to a verified candidate of the
  board. Hosts that want time only for human decisions accept only `manual` mappings in their sink.
- **Listeners that grant everything (FP-I3).** A `BOARD_ACCESS_CHECK` listener that calls `grant()` without reading
  `getAction()` also grants `manage` (empty or delete a board, since 1.25) and `import_tasks`. With scoping off,
  `manage` defaults to every editor. Check the action.
- **The eraser and the connection (FP-I4).** `TaskBoardEraser` unlinks the board after `canManageBoard()` (`manage`)
  only, without asking `manage_connection`: the board goes (or is emptied) anyway. Deny `manage` to whoever must not
  drop the link that way.
- **CLI imports are operator-trusted (FP-I5).** `nowo:task-board:import` runs as the console operator: it asks neither
  `import_tasks` nor `canEditBoard()`. Do not expose it to untrusted callers (e.g. through a web-triggered process).
- **Shared lookup cache (FP-I6).** The list-search cache is keyed by `connectionRef`; keep that unique per stored
  token across tenants that share `sync.lookup.cache_pool`.
- **The erase cursor (FP-L3, FP-I9, FP-I10).** It is signed (HMAC with a key derived from `kernel.secret`) and bound
  to the board, the actor, the operation and its run (run id, issue time, TTL); still keep it server-side (a
  Messenger message), never in a browser round trip.
- **Erase-cursor residuals (FP-I13).** The TTL counts from the issuing node's clock (a node whose clock runs ahead
  extends it by the skew; keep worker clocks in sync). Within the TTL, an unfinished run resumed after new tasks were
  added erases them too (`canManageBoard()` is re-checked on every call, so never more than a fresh run by the same
  actor could). Two copies of one cursor resumed in parallel may undercount, or dispatch `BOARD_EMPTIED` /
  `BOARD_DELETED` twice: de-duplicate `BoardErasedEvent` by its `runId`.
- **Progress polling (EG-I7).** `GET …/connection/progress/{runId}` advances an inline run by one slice (contract §6.1).
  It needs the unguessable run id and the manage right; it is not a practical CSRF target, but it is a GET with an
  effect.

## ClickUp OAuth connection (since 3.1.0)

- The bundle has no OAuth route and stores no token or client secret; the host owns the start / callback routes, the
  `state` in its session and the encrypted token (design Q-CU-1).
- ClickUp has **no PKCE and no scopes** (Q-CU-4): protection is the confidential client plus the single-use,
  constant-time `OAuthState` bound to session, actor, tenant and purpose. **Residual risk**: an OAuth token can write
  wherever its user can; TaskBoard's adapter only sends `GET` (tested) and refuses unknown credential schemes before a
  request. A stolen token stays dangerous in ClickUp until the user removes the app there (no revoke endpoint).
- The code exchange posts the secret in the body (never the query string), follows no redirects, times out after 10 s
  and reads at most 16 KiB. `OAuthGrant` and `ProviderCredential` are redacted in dumps and cannot be serialized;
  OAuth exceptions carry a code and HTTP status, never a body or a chained client exception.
- `describe()` runs in the interactive callback with its own budget (two GETs of 5 s, no retry, no inline wait; 429 →
  `oauth_rate_limited`), never the sync retry policy (audit ZBT-L2). The host recipe authorizes both routes in code
  (ZBT-L1); set `framework.trusted_hosts` because the callback URL is built from the request host.
- Redirect URIs must be `https://` (loopback `http://` only with `kernel.debug`), without user info or fragment; the
  `returnTo` path is checked with `OAuthReturnPath::isSafe()`; host links the page shows must be `https://` or
  same-origin paths.

## Sync writes by e-mail (fixed in 1.28.0)

A sync that has no people session or no person reference for a row (`SyncOptions::people` false, no directory attached, a row or comment with an e-mail but no valid id) matches users by e-mail or name. From 1.23.0 to 1.27.0 that path wrote the match as task member and comment author without asking whether the user could view the board, and a member row gives the task through `isTaskParticipant`. Since 1.28.0 it writes only a user who can view the board and is not attribution only (audit HI-M2; `emailPath.notWritten` counts the others). Until a host upgrades: make `TaskAssigneeProviderInterface::canBeAssigned()` refuse users without board access, have the import user resolver return null for them, and deny non-members through `TASK_ACCESS_CHECK`. No advisory: it needs a provider anomaly or a host's own setting, and the match is on the host's own users. The answer is kept per user for one slice, so a permission removed during a slice applies from the next.

## New board scope step (since 1.30)

Any scope offers New board on the index without asking `canCreateBoard()`. A provider returns `[]` on a tenant's page where the user may not create, so that the check decides the button and the create route ([CONFIGURATION](CONFIGURATION.md#new-board-since-130)). `[]` is not a denial: with a checker that allows the tenant (the default), the button shows and the create route creates there without calling `resolve()`. Access stays the checker's. A button is not a permission: the create route still checks the tenant. 2.1.1 documents this and changes no check. Audit HZ (2026-11-07): Pass (good) / Low.

The scope and its fields come from the browser. A select refuses a value it did not offer, `BoardScopeProviderInterface::resolve()` must check permissions again, and the bundle then asks `canCreateBoard()` for the resolved tenant. Refusals share one message, so they do not say whether a tenant exists. Slugs are unique per tenant so that a suffix tells nothing about another tenant. A board icon is validated as one emoji and printed escaped, marked decorative. A Markdown description goes through the host's text renderer, which must escape what the user typed; the output is printed raw, as for task text. A board with no tenant has no database check on its slug: NULL is distinct in a unique index, so two creates at the same moment can store the same slug. The bundle routes by id, so nothing breaks in it; a host reading by slug alone should not rely on one row.

## Unmatched columns (since 1.28.0)

`unmatchedColumns: delete` deletes board structure from a background run. It checks `canEditBoard` for the run's actor at that moment. The empty check and the delete share a transaction under `SELECT … FOR UPDATE` on the column row, because `task.column_id` is `ON DELETE SET NULL`: a task written at the same time waits, then is seen or refused. Audit HI, verified on MySQL and PostgreSQL with a second connection, including a stress run with no task left without a column.

## Task types, tag colours and descriptions (since 1.28.0)

Remote text: type and list names are single clean lines, escaped by Twig. A list's description is sanitized Markdown stored on the connection and printed as escaped text. A tag colour reaches the page through `data-nowo-task-vars`, like column colours, and is checked as plain hex (`#` and 3 to 8 hex digits) in the adapter and again when read back from `remote_meta`. A task mention builds its address only from an id matching the adapter's id pattern.

## Task numbers and calendar (since 2.1)

Both opt-in.

| Area | What it does |
| --- | --- |
| `task_by_number` | A number names a task only inside the tenant of the URL, or `?board=` after the board's own checks. The task then passes `canViewTask()`. Unknown, retired, unreadable and bad input answer the same 404, so a number's existence does not leak |
| Alias across tenants | The redirect needs `canViewTask()` and the tenant resolver accepting the task's tenant for this user. Otherwise 404 |
| `task_schedule` | CSRF (`task_board_task_schedule`), then 404 out of tenant or unreadable, 403 without `canEditTask()`. Both dates are required, so a partial request never clears one; dates are strict `Y-m-d` in years 1970 to 2200, with start not after due |
| `TaskNumberLedger` | No access check: hosts check what `find()` and `findInScopes()` return. `purgeScope()` deletes a scope's numbers, is the host's to call on a tenant that is gone for good, and refuses while a task still carries a number there |
| Second connection | A reservation inside a caller's transaction opens a short-lived connection with the same parameters, and writes only the counter. If that fails, it falls back to the caller's transaction: a gap at most, never a duplicate |
| Calendar page | Reads only tasks of a board the user may view. URL filters are checked against what the board offers. Task titles reach the page through Twig escaping and the client redraws from the server's HTML (`DOMParser`, `importNode`) of its own same-origin page |
| Calendar event sources (2.24) | Asked only after the board passed its view checks, with the viewer and the board's tenant key; the source decides what the viewer sees. The bundle also drops values that are not `CalendarEvent`, events whose `tenantKey` is not the viewer's (byte for byte), events outside the page and repeated ids. Titles are escaped by Twig; a URL is `http(s)://` with a host or a local path (no `javascript:`, no `//host`, no backslash or control character); a colour is `#rgb` / `#rrggbb` passed as a CSS variable; a category is a token. A failing source is left out and logged (its exception class as a warning, the message only at debug); a source is read for at most four times `max_per_source` values and stops after `max_per_source` dropped ones, so an endless generator cannot hold a request or a worker |
| `calendar_event_reschedule` (2.24) | Form-encoded POST with CSRF (`task_board_calendar_event_reschedule`), JSON answer; the signed-in user, then the board's view checks (404 out of tenant, 403 without access), then an exact source key (else 404). Ids, versions, days and instants are strictly parsed (400 otherwise, a target day outside the calendar's years before the source is read; ids and versions refuse control and format characters, line and paragraph separators and Hangul fillers). The browser's start, end, all-day flag and version are only compared: the event is read again through the source's `events()` for the viewer and the board's tenant (not returned: 404; `readOnly`: 403; any difference: 409 `CALENDAR_EVENT_CHANGED`, nothing written, `reschedule()` not called), and the new times are computed from the stored event, so a request cannot stretch an event or change its all-day flag. The source then re-checks the event within the viewer's tenant, the right to move it (404 / 403) and the expected values (409 `X-Error-Code`) in its transaction; lock conflicts answer `X-Conflict-Code` per REQ-RUNTIME-003 rule 6, `Retry-After` at least 1. A lock conflict of the re-read answers `CONFLICT_001` (nothing written). Domain codes are validated (`A-Z0-9_`, never `CONFLICT` or `CONFLICT_…`), so a source cannot inject a header or pose as a lock conflict |

## Move and duplicate (2.3)

Off unless `move.enabled: true`. Audited for 2.3.0 (Appendix IC, Pass/Info).

| Threat | Mitigation |
|---|---|
| Moving or copying into a board the user may not edit | The target must be one of `TaskBoardTargetsInterface::targets()` (default: `canEditBoard()` in the task's tenant), any other answers 404; the source needs `canEditTask()` and `canEditBoard()`, else 403; a task the user cannot see answers 404 |
| A forged confirmation | Per-form CSRF tokens (`task_board_task_move_board`, `task_board_task_duplicate`); the GET choices write nothing |
| Confirming a preview that no longer holds | The POST carries the preview's fingerprint; when the facts changed, nothing is written and the new preview is shown |
| Plan limits skipped by a new write path | A duplicate asks `QUOTA_CHECK` `task_create` with every task it creates, a move `task_move` with the open tasks that arrive, before writing. A worker calling `TaskCopier` with no listener must ask its own limits |
| Tracked time lost | A move never deletes a time entry: manual entries stay on their task with a new board snapshot; TimeTrack's rows point at the task id. A copy never copies time |
| A partial move | One transaction: a failure changes no board, member or dependency (`TaskMoverTest`) |
| A subtask moved or copied beyond the user's rights (audit IC-L1) | A move needs `canEditTask()` on every task of the subtree, else it is refused (a hidden task is not named). A duplicate leaves out what the user cannot view, with its subtasks, and the preview counts it |
| A write between the plan and the move (audit IC-L2) | Inside the transaction every task row of the tree is locked (`SELECT … FOR UPDATE`, a level at a time; audit IC-L2r), so a concurrent dependency, member or subtask on any of them waits for the commit, and the tree's facts (tasks, completion, archive, every dependency and member touching them) are read again from the database; any change refuses the move as `stale`, rolled back with the entity manager still usable |
| A host's targets offering too much (audit IC-I1) | The answer of `move.targets` is narrowed to active boards passing `canEditBoard()`. Not to the tenant: spec 217 lets a host offer other tenants. The source gate is `canEditTask` + `canEditBoard`, as spec 217 decides, not the board's manage decision |
| Members on the target (audit IC-I2) | Kept or copied when `canBeAssigned()` allows. Without an assignee provider every user may be assigned, so every member stays, as anywhere in the bundle |
| Listeners acting on a rolled-back copy (audit IC-I3) | The task events of a copy wait for its commit (`TaskEventDeferral`) and are dropped if it fails |
| A deadlock or lock wait during a move (audit IC-I9, IC-I9r) | Every lock conflict is answered as `stale`, the same "changed since" refusal, after the rollback: nothing was written. That covers Doctrine's deadlock and lock-wait-timeout exceptions (MySQL 1213 / 1205, PostgreSQL 40001 / 40P01, SQLite "locked"), PostgreSQL's `lock_timeout` (SQLSTATE `55P03`, which Doctrine DBAL does not map, so the mover checks it; since 2.3.1), and a MySQL deadlock raised during the flush: InnoDB has already rolled the whole transaction back, so the flush's `ROLLBACK TO SAVEPOINT` fails with 1305 and that error replaces the deadlock; a 1305 on a `SAVEPOINT` (the server ended the transaction, normally by rolling it back; host code that commits implicitly inside the flush would also end it, audit IG-I1) is answered as `stale` too, and the connection is closed to reset DBAL's nesting level (the next query reconnects; since 2.3.1). Only a move that owns the whole transaction does this: called inside a transaction the caller opened, the move rolls back its own levels, never closes the connection and rethrows the driver error, since a MySQL deadlock has rolled back the caller's earlier writes too (audit IG-L1). Any other 1305 (for example a missing function) and every other error still reach the caller. Once the move has started to change the entities (`apply()`), any failure closes the entity manager, as Doctrine does when the flush fails, so a later `flush()` in the same request throws instead of writing a half-applied move outside the transaction (since 2.3.1; the next request has a new entity manager). A failure before that (the row locks, the re-read) leaves it open, so the page can show the new preview (`MoveLockFailureTest`). PostgreSQL has no `lock_timeout` by default, so a move then waits on a concurrent write of its tree until that write ends (its deadlock detection still applies). 2.3.1: audited in Appendix IG (Pass / Low, IG-L1 fixed) |
| The imported values as a document (audit IC-I8) | In the sync's `text` and `both` modes the "Fields" document holds the same values as text. A move records the board they came from on it: the document is hidden on the target, kept, and reached by the source board's `eraseBoard()` / `eraseByValue()` only. Residuals (audit IC-I8r, Info): a *Fields* document written before 1.28 and never synced since has no `syncFields` mark, so a move does not record its origin: it stays visible on the target, and the target's `eraseBoard()` can reach it (the sync marks such documents on its next run). With sync off and no `detached_task_id` column (an earlier sync's table, not migrated; IC-I5's DBAL path), the tombstone does not remember the task, so the source board's `eraseBoard()` / `eraseByValue()` no longer find the moved task's document, even once sync is back on; a global `eraseByValue()` (`board = null`) still does. Hosts that keep an earlier sync's table add the column before moving (UPGRADING, To 2.3.0, item 5) |
| Move and plan limits (audit IC-I7) | `QUOTA_CHECK` `task_move` is new: a listener that knows only the older actions lets it through. Safe while `move.targets` stays within one payer (spec 217, FR-011); a host whose targets cross payers handles `task_move`, and a host that limits by route needs no entry for the move route only while that holds |
| A sync turned back on (audit IC-I5) | Items are tombstoned whenever they exist: through the ORM while the sync tables are mapped, through DBAL when sync is off but the table is there (with `detached_task_id` when that column exists). The preview counts them either way |
| A sync rewriting a moved task | The sync item becomes a tombstone, so a later run neither updates nor recreates it; a move is refused while a run holds either board |
| Personal data in copies | A copy is an ordinary task of its creator, with members added through the assigner: the account erasure that reaches the source reaches it. Member names left out are history rows like any member change |
| Information about other boards | The preview lists only titles of tasks the user may read (since 3.34.1; another dependency that goes is told without its task) and the names of members being removed |
| Provider data of a moved task (audit IC-I4) | Stays on the tombstone item, which keeps the task in `detached_task_id`: the panel shows it read-only and the people directory tools erase it there. Imported field values stay on the task under the source board's fields, hidden on the target board (the panel, the list search and the Task API read only the task's own board's fields), so `eraseBoard(source)` and `eraseByValue(…, source)` still reach them; the *Fields* document moves with the task and is reached through the target board or `null` |

## Recurring tasks (2.3)

Off unless `recurrence.enabled: true`. Audited for 2.3.0 (Appendix IC, Pass/Info).

| Threat | Mitigation |
|---|---|
| Changing a series without the right | The page and every action need `canEditTask()`; an unseen task answers 404, a read-only one 403; each action has its own CSRF token |
| A task participant as author (audit IC-I6) | Spec 215 lets whoever may edit the task make it recurring, so a participant without `canEditBoard()` can become an author. The host re-checks the author's `canEditBoard()` before each `createOccurrence()` (spec 215, FR-014) and pauses the series otherwise. Keys come from `dueKey()` and `completionKey()` only; a `done:` key whose task is not an occurrence of the series creates nothing |
| A worker creating tasks nobody may create | No scheduler in the bundle: the host checks its plan and the author's access before `createOccurrence()`; the copier still asks `QUOTA_CHECK` and refuses before writing. An author erased or gone pauses the series (`forgetAuthor()`, or no author at run time) |
| Duplicate occurrences | One row per series and key, unique, written with the task in one transaction; retries, re-runs and redeliveries create nothing more. A lost race returns null after Doctrine closes the entity manager: the worker resets it |
| A refusal leaving the worker unusable, listeners acting too early (audit IC-I3) | Every refusal of `createOccurrence()`, the host's quota included, comes before its transaction, so `block()` still works; the new tasks' events wait for the commit and are dropped if it fails |
| A flood after downtime | Only the latest missed date is created; older ones are recorded as missed |
| Copying what must not travel | The `TaskCopier` rules: never comments, time, history, dependencies, links, sync rows or the number; members only while assignable |
| Personal data | The author's name is a snapshot; `forgetAuthor()` clears it and the author; the user's deletion sets `author_id` to null |
| A synced task rewritten by its provider | Refused (`synced_task`) |

**Change causes (spec 216, FR-013).** The cause is the host's text, set only by code around a write, never from a request. It is shown only through the host's labeler, escaped by Twig. It is not personal data by design: a host stores an id (`rule:42`), not a name. `TaskManager::addTag()` applies the task form's tag rules (64 characters, 20 tags) and throws otherwise (audit IC-L3), so a rule cannot write what the form refuses. `TaskChangeContext` is reset between the requests of a worker and popped in `finally`, so a failed write never leaks its cause into the next one.

## Beacon override reduction (2.5)

| Threat | Mitigation |
|---|---|
| The redirect of a moved task's old address telling that a task exists (TB-14) | Only a `GET` of a full page whose task is in another tenant, for a user who passes `canViewTask()` and may open that tenant (`tenantOfKey()`), answers 302. Everyone else, a task outside any tenant, a panel fetch and a `POST` keep the same 404 as an unknown id |
| A host action of the New board form (TB-15) | `action` is the host's template value, not request input; the CSRF token, the create check and the quota still run on the route that receives it |
| A host close attribute printed into the dialog footer (TB-15) | `close_attribute` must match `data-[a-z0-9-]+` to the end of the string (no trailing line break), else the kit's `data-nowo-ui-dialog-close` is used (no `on*` handler) |
| The progress URL of the strip (TB-16) | Given only to whoever manages the connection (`progressUrl` as before), and polled only with `sync.badge.progress` (audit IM-I11); readers get an indeterminate bar. The meter's attributes pass UiKit's `nowo_ui_safe_attrs()` |
| A help link URL from a host service (TB-17) | The `url_resolver` result goes through the same template guard as `url` (http(s) or a path on this site, no white space, control characters or backslashes; anything else renders `#`), after the `access_attribute` check |

## Beacon override reduction (2.6)

Audit status: Appendix IT (batch, 2026-11-08) **Pass**; IT-I1..I6 Info (IT-I1/I2 documented in UPGRADING).

| Threat | Mitigation |
|---|---|
| `data-nowo-task-can-edit` claiming an edit the user may not make (TB-19) | Printed from `canEditTask()`, the same decision the edit route checks (403 otherwise); `"true"` only when that value is exactly `true`, so a host template without it prints `"false"`. It drives display only: no write trusts it |
| A tenant index opening a board the user may not see (TB-18) | The per-path switch only chooses whether the index redirects; the board is one of `filterBoards()` for that user and tenant, exactly as the global switch, and the first board still needs the create check and the quota |
| A path setting picked from request input (TB-18) | The setting is chosen by the matched route name (`<name_prefix><routes.index.name>`), set by the router from configuration, not by the slug or the query |

## UiKit migration (2.0.0)

- **Quota event.** `TaskBoardEvents::QUOTA_CHECK` is a host hook, not a permission. The paths that do not ask are listed in [USAGE](USAGE.md#host-hooks-since-200). An import's count is taken before it writes, inside its transaction.
- **First board on a GET.** `first_board_provisioner` runs only for a user the create check and the quota accept. A provisioner writes on a GET: it must be idempotent, as a repeated visit finds a board and does not call it again. Two visits at the same moment can both find none: a host's provisioner handles that.
- **Tenant list check.** A refusal with a tenant answers 404, so the tenant's existence is not told apart.
- **Help link.** `import.help_link` keeps the URL guard of 1.22.1 for `url`. `access_attribute` needs `security.authorization_checker`; without it the link is not shown.
- **Runtime confirm.** `window.confirm` stays only when UiKit's confirm script is missing, so a destructive action never goes unasked.
- **Avatars.** Pictures now pass UiKit's `AvatarUrlPolicy`: https without userinfo, or a same-origin path.
- **Subtask nodes.** Titles reach `tree` as text, escaped by the partial, and in `data-*` attributes through `nowo_ui_safe_attrs`.

## Task API (2.2)

Off unless `api.enabled: true`. Audit IA (2026-11-08): Pass-Low at `637494e`: independent audit IA (2026-11-07 and 08) covered the skeleton, reads, writes, files, time, management, the contract test and the docs; every finding was fixed or documented.

| Threat | Mitigation |
|---|---|
| A host widening a token by mistake | `TaskApiWhere::everything()` grants the person's whole reach: a host maps only a token's explicit "everything I can reach" to it, never an empty, missing or unreadable scope (`limitedTo([], [])`). Where only narrows; access comes from the checkers |
| A token reaching more than its person | Level ∩ the person's access ∩ where, per request, in `TaskApiGuard`; the access checkers judge the security user, which must be the token's user (else 500). Out of reach is always the same 404 |
| A token reaching another tenant | With tenancy, the bundle's tenant resolver is asked for each board's tenant, whatever the workspace hook answers |
| Brute-forcing tokens | Failed tokens per IP (`registerFailedToken`), including a valid token whose user is refused; the token's own rate limit |
| A credential in logs | Read from `Authorization` only; never logged or echoed; errors log the exception class only |
| Writes skipping the UI's rules | The UI's services and the forms' constraints (`TaskConstraints`); the plan limit refused when no `QUOTA_CHECK` listener answers; an unaudited write refused (503) |
| A retry writing twice, or a replay leaking | Idempotency keys per token, hashed; the request (method, path, query, body, upload bytes, name and type) fingerprinted; refusals not kept; a replay re-checks the token and the reach |
| Tracked time lost | Deleting tasks and boards keeps time, detached; deleting time is never offered (403) |
| Telling MCP calls apart in the audit (2.4.0, spec 219) | `TaskApiPrincipal::$channel` (`api` default, `mcp` set by the host's authenticator) reaches `TaskApiWriteEvent::$channel`. It is a label for the audit only, set by the host from the call path (never from client input), limited to `[a-z][a-z0-9_]{0,31}`, and grants nothing. Appendix II |
| Time logged by someone who may not (2.4.0) | `POST …/time_entries` with a `tid` asks `canTrackTime()`: view access, the token's level (My tasks: own tasks only), then the host's `track_time` decision, else the edit right. A listener blind to the action answers it as it answers viewing, so the old result holds; only a listener that grants `track_time` on purpose widens it, to time logging only. A `track_time` deny sticks against a later grant (II-L1). The grant ignores a read-only board and is cancelled by any read-only mark (II-I1, II-I2). The task page's *Log time* form still uses the edit right, and the TimeTrack bridge its own rule (II-I3). Appendix II |
| Provider data | Provider connections are never reachable; linked tasks and boards are not deleted; stored files of an erased task are named to the host |
| Raw task text | Returned as stored: an API reader sees the alt text and id of an embedded host image the UI hides; the file stays behind the host's download check |

Known and documented: a multi-field update is not one transaction (refusals are checked first); a narrow race between a restore and a move can answer 500 after the restore; concurrent board deletes may dispatch `TASK_ERASED` and `BOARD_DELETED` twice; `forget()` clears one token's kept answers.

## Shared write rules (2.2)

Spec 213 gives the comment rules, the restore limit and the field constraints one home (`TaskCommentPolicy`, `TaskManager::restore()`, `TaskConstraints`), so a write path other than the forms cannot apply different ones. `TaskBoardEraser::eraseTask()` asks the board's manage decision itself, erases leaf-first so the `PreRemove` that keeps time runs for every subtask (`parent_id` is `ON DELETE CASCADE`, which would skip it), and refuses a task that follows a provider. After an unlink, the files a sync stored for the subtree are named in `TaskErasedEvent::$attachmentRefs` and their rows removed, on every database (audit IA-M1): the host deletes them, as for `deleteBoard()`. `tests/Functional/Characterization` pins the UI's output.

**Edit form column change (2.2.1; Audit IB (2026-11-08): Pass (good) / Low at `0d4f804` (Appendix IB; audited at `4539b80`, IB-L1 fixed in `0d4f804`)).** `TaskManager::update()` moved a task to the column the edit form posted without the reopen limit, the completion sync or the completed / reopened events of `moveToColumn()`, so a posted column reopened a completed task past the host's plan limit (bug class: a limit hook skipped by another write path). It now shares `moveToColumn()`'s limit check, before any field changes, and its completion and events (`TaskEditFormColumnTest`, `TaskEventsTest`). The form posts the column its page showed (`columnIdShown`), so a stale page cannot move a task back, and an unknown column is refused rather than clearing the column. A write of fields from `TaskFormData::fromTask()` never moves the task, even one without a column, and the Task API maps every limit refusal to 403 `PLAN_002` (audit IB-L1). Write paths of a task's column: board drag and the column buttons (`move()`, `moveTo*()`), the edit form and the Task API's field update (`update()`, the API passing the column its `moveToColumn()` left), the Task API's status and checklist items (`moveToColumn()`, `moveToDone()`), column delete (`BoardColumnManager::delete()`, own limit check), import (`ImportedTaskUpdater`, no limit by design) and provider sync (`SyncTaskWriter` / `SyncChecklistWriter`, own limit checks and provider completion).

## Concurrency: fixed lock order (2.21)

Beacon spec 239, block B, FR-013 (audit SF). The multi-row writes of tasks and columns take their locks in one fixed order before the first write: the board columns, then the tasks, each by ascending id (`SELECT … ORDER BY id FOR UPDATE`). SQLite serialises writers, so nothing is locked there. Two of them can no longer hold one row each while waiting for the other's (MySQL 1213, PostgreSQL 40P01).

- **Column first.** Every write that puts a task in a column or changes a column's tasks first locks that column's row: `move()`, `moveTo*()`, a column-changing `update()`, a subtask created with `max_subtask_depth` (before the parent's rows), the Task API's locked updates with `status`, and a column reorder, delete or retype (every column of the board). Writes on one column therefore queue on its row.
- **Read after the lock.** The write then reads the column's tasks (and its own task) as committed, with a locking read on the column's `column_id` index, and refreshes out-of-date copies.
  - Positions come from that read, so concurrent writes never compute from values read before another one committed.
  - A column delete moves the tasks the column holds once its lock is granted.
  - A copy that is out of date and holds unsaved changes is refused, never refreshed: refreshing would drop the changes.
- **Changed meanwhile.** A move whose task changed board, column, archive or completion state after its checks writes nothing and throws `TaskTreeRefusedException` (`conflict`). The Task API answers 409 `TASK_409` with `current_revision`; the board shows the message and reloads.
- **Conflicts reach the caller.** A deadlock or lock wait timeout that still happens (see the limits below) reaches the caller as the driver's `DeadlockException` / `LockWaitTimeoutException`, also when MySQL hid it behind a failed savepoint rollback (1305). A host may retry it (Beacon retries 1213 / 1205).
- **Gap locks (MySQL, InnoDB).** The locking read of a column's tasks walks the `column_id` index (checked with `EXPLAIN`: `ref` on the foreign-key index, ordered by the primary key it carries, no filesort). Under REPEATABLE READ it also takes next-key locks on that index range. A new task created in the same column waits for the write's commit; other columns and boards are not touched. No extra index is needed.
- **Known limit: a caller's own transaction.** The fixed order holds inside the bundle's writes and the Task API, which locks the columns its `status` fields enter before its tasks. A host that locks task rows in its own transaction and then calls one of these writes takes those rows before the column. Such a host can still cross a concurrent move in that column; the database rolls one of the two back for the caller to retry. Lock the column first (`OrderedRowLockInterface` is internal; take the column's row with `SELECT … FOR UPDATE`), or retry.
- **Known limit: import and provider sync.** The import batches (`TaskImportOrchestrator` / `ImportedTaskUpdater`) and the provider sync writers (`SyncTaskWriter`, `SyncChecklistWriter`) write in file or remote order, inside their own long transaction, without the fixed order or the read after the lock. Only one run per board goes at a time. A board move or a column change during a run can still deadlock against it, and one of the two is rolled back (the run reports it; nothing is half-written). New tasks, imported rows and synced rows take the column's next position without the column lock.

## Sync backlog and raw archive (3.31.0)

- **Backlog (`sync.backlog.enabled`, off by default).** `task_board_sync_backlog` holds, per connection, remote task ids,
  ClickUp comment cursors (`<epoch ms>:<comment id>`) and the time fallback's position (a TaskBoard row id) — no text,
  no person, no token. Rows hang off `connection_id` (`ON DELETE CASCADE`) and are deleted with the unlink. The
  connection page's **Still pending** section answers only to someone who manages the board's connection. Error codes
  are the provider error enum values; exceptions are never stored or logged with their message.
- **Raw archive (`sync.raw_archive.service`, none by default).** Only when the host sets a service: a description or a
  comment body cut to fit is handed over whole, with the board and connection ids. The payload is remote content
  (it may hold personal data); the host decides where it is stored and for how long. A failing archive is logged with the
  exception class only (never the payload). Erasure: unlink and a forgotten person of the connection's directory call
  `forgetConnection()`; the host must delete everything it keeps for that connection id. This is per directory, not
  per person, and permanent: the other people's payloads of those connections go too (no author reference is carried
  yet). The payload may hold signed attachment URLs from the remote text: store it as private as the board.
- **ClickUp read port.** GET only, on the tenant's own connection, to two fixed base URIs with a validated relative path
  (no host, scheme, traversal or encoded characters) — not a general HTTP proxy. The token stays in the request header;
  the "feature off" flag is cached under an HMAC of the connection reference, workspace and kind (`kernel.secret`), never
  the token. Of a `400` body only a bounded `ECODE` is read (first 4 KiB); the body is never kept or returned. The host
  must hand it ClickUp references only: credentials ClickUp does not take are refused, any other is sent to ClickUp.

## Sync diagnostics (3.28.0)

Opt-in (`sync.diagnostics.enabled`, off by default; off, there is no table mapping, route or button, and
`nowo:task-board:sync --diagnose` exits 4 without reading anything).

- **What is read.** A "Diagnostic run" (connection page, POST + CSRF `task_board_connection_diagnose`) or
  `nowo:task-board:sync <boardId> --diagnose` makes a few read-only provider calls through the adapter, under the
  board's sync lock (its heartbeat kept before each step) and the sync's rate budget: containers, the first page of the source's tasks, then for at most
  `samples_per_kind` of them the detail, comments and replies, one status history, the workspace's people, 7 days of
  tracked time and the source's fields. Nothing is imported and no cursor moves.
- **What is kept.** The adapter hands over the API path, the query and the decoded answer
  (`ResponseCaptureInterface::observe()`); never a header, the token or the base URL. The endpoint is stored with its
  ids replaced (`task/{id}/comment`) and the query's keys only. `shape` (default) keeps key paths and value types:
  no value except the short enum value of `type` / `source` / `kind` / `mode`, the host of a URL, and whether a string
  is numeric; a key path keeps only lower snake case keys (`^[a-z][a-z0-9_]{0,63}$`, without four digits in a row),
  any other key is `{key}`. `redacted` also keeps a copy of the answer: ids are `<id>`, e-mails `<email>`, URLs
  `<url@host>`, secret-like keys (token, secret, password, authorization, cookie, signature, credential, api key,
  sharing, inbound) `<redacted>` in both modes; every value under a person (user, userid, creator, assignee…,
  watchers, members…, and the items of such lists, ids included) and every `username` / `email` / `initials` /
  name-like key is `<person>`, except its role and type (one lower-case word) and colour; every key of a custom field
  but the ones that describe it (`id`, `name`, `type`, `type_config`…) — `value`, `value_richtext` and any other —
  stays only as its `type` allows (since 3.28.1): a date field as epoch milliseconds or ISO 8601, a number, currency,
  rating or progress field as a number, a drop-down as its option index or `<id>`, labels as `<id>`, a checkbox as a
  boolean; any other type (phone, e-mail, URL, location, text…) is `<value>`, and without a type a string is
  `<value>` while a number or boolean stays; a token pasted into a
  text (`pk_…`, `Bearer …`) is `<redacted>`; other text is cut to 40 characters, lists to 3 items.
- **Bounds.** At most `samples_per_kind` (1–20) answers per kind, each payload at most 64 KiB as JSON (paths cut, the
  redacted copy dropped first, marked `truncated`); depth 12, 200 keys per object. A connection keeps only its latest
  run.
- **Where.** `task_board_sync_captures`, one row per sample and one per run (`kind = run`: how each step ended), keyed
  by connection (foreign key `ON DELETE CASCADE`).
- **Who sees it.** The Verification panel, its JSON download (`Cache-Control: no-store`, `nosniff`, attachment) and
  "Delete samples" (POST + CSRF `task_board_connection_diagnostics_delete`) answer only to someone who manages the
  board's connection (`findManagedBoard`), like the rest of the connection page; the command needs the console. The
  run is logged with the board id, the run id and the step outcomes only.
- **When it goes.** After `ttl_days` (1–30, default 7): hidden at once, deleted by the next sync or diagnostic run; when
  a newer run is saved; with "Delete samples"; with the connection (unlink, and the foreign key); and when a person of
  the connection's people directory is forgotten (People page, or an erasure through
  `TaskSyncPeopleReassigner::detachUser(…, anonymise: true)`), which deletes every sample of that directory's
  connections.
- **Known limit.** `redacted` keeps up to 40 characters of other text (task names, comment text, status names) as
  the ClickUp import contract (Q-CK) asks, so a person's name or a secret typed into such a text without a known
  token form can stay there; use `shape` (the default) where that is not wanted. Expired rows are deleted on the
  sync's prune path (every sync run, next to the run history's `history_keep`) and by each diagnostic run; a host that
  runs neither after `ttl_days` keeps them, never shown, until the next one.

## Column transition requirements (3.27.0)

- **Reads with the write's access.** `GET /v2/task/{id}/status/{statusId}/requirements` (a status change's capability),
  the client API's `GET tasks/{id}/move-requirements` (scope `task-board:write`, the edit right) and the board's
  "Move task" form (`task_transition`) check what the move checks. A task or column the actor cannot reach (another
  board's, another tenant's, unknown) is 404 alike; a read-only task is 403 on the form. A required field the board
  does not show (another board's or tenant's id from a host SPI or policy) is dropped before any answer, so `fields`
  never names a custom field the actor cannot see.
- **The reason is a comment.** It is stored through `TaskCommentManager` (trimmed, plain text, escaped on output,
  mentions resolved among the board's people) with a comment's visibility; never raw HTML. At most 1000 characters.
- **Decided under the lock.** The board's column row is locked first (fixed order: columns, then tasks by id); the
  policy is asked again with the committed task count (`toTaskCount`) and the stored field values are read again under
  row locks by primary key. A create locks the column's row before any read of the transaction and then counts and
  positions with plain reads, so on InnoDB (REPEATABLE READ) its snapshot starts after the lock and no locking read
  covers the range its INSERT writes into (the MySQL / MariaDB gap-lock rule). The bundle's own callers that open a
  unit around the create lock the columns their tasks enter as the unit's first statement (audit ZQC M2):
  `TaskCommandsInterface::createTask()`, Duplicate (`TaskCopier::copyChecked()`, every column of the copied tree, by
  id) and a recurring task's occurrence; `TaskManager::create()` called inside an open transaction locks its column
  before it reads anything else. Known limit: when the host opens the transaction itself and reads before calling the
  bundle, that snapshot is older than the lock; such a host should lock the column first (`OrderedRowLockInterface::lockColumns()`)
  or call outside its own transaction.
- **The input writes only what the transition requires (audit ZQC M1).** A transition's values are taken only for the
  fields the requirements name, or the host's policy names (asked without the input, outside the locks), each with a
  non-blank value (Unicode white space is blank, as in the locked check), at most 100: another field id, a null or blank
  value (a clear) and values sent without a status change are refused (400 `INPUT_002` / `invalid_field`) and nothing is
  written. So a token or person that may change a status but not edit fields (a *My tasks* token: a direct field write
  is 403 `TOKEN_001`) can fill the fields the transition asks for and nothing else. A reason is a comment, as the actor
  could write anyway. A policy's `fieldsRequired()` naming nothing the board shows is a plain refusal (403
  `STATUS_REFUSED`), never a 422 that names nothing.
- **Forms.** The "Move task" form and the add task dialog keep their CSRF tokens (`task_board_task_transition`,
  `task_form`); a refused post answers 422 with every value entered and a new token field. After a move the dialog's
  `X-Nowo-Redirect` (or the page's 303) goes to the board's URL built from the route, never from request input.

## Task menus, context menus and focus mode (2.22)

- **No new authorization surface in the browser.** The card, row and column menus print only the entries the user may
  use (`Menu\TaskMenuBuilder`, the bundle's own decisions); UiKit's context menu only mirrors and clicks the entries of
  that kebab (UiKit 2.54 SECURITY), so it can show and run nothing more.
- **Every write is checked again on the server.** `task_menu` (`POST /tools/task-board/menu/task`) refuses a
  cross-origin request (`Sec-Fetch-Site` other than `same-origin`, else an `Origin` that is not this scheme, host and
  port: 403), a missing or wrong CSRF token (`task_board_task_menu`: 403), an unknown action (400), a task out of reach
  (404, another tenant's included) and an operation the user may not do (403): edit rights on a task that is not
  archived for status, priority, due date, assignment and archive; `canManageBoard()` for delete (the eraser checks it
  too); the TimeTrack integration and `canTrackTime()` for the timer. Then the service's own rules apply (transition
  policy, reopen limits, assignee policy, period lock). A refusal is logged as a warning with the reason, never the token.
- **No open redirect.** The page to go back to (`_target_path`) is used only when it is a local path.
- **User HTML cannot drive a context menu.** Task descriptions, comment bodies and Markdown board descriptions go through
  `Text\ReservedAttributeStripper` after the host's `TaskTextRendererInterface`: `data-nowo-ui-context-menu*` and
  `data-nowo-ui-card` are removed from every tag (read as the HTML tokenizer reads it), then renamed `data-removed-…`
  anywhere they are left (comments, raw-text elements, text), failing closed as ChatKit 1.33 does. The task cards and
  rows print titles and tags escaped, never user HTML.
- **Focus mode** sends nothing: UiKit's script keeps the state in `localStorage` (`nowo-ui-focus:tasks`).
- **Collapsed columns** are a view setting kept in `localStorage` (`nowo-task-board:collapsed:<board id>`, column ids
  only); nothing is written on the server.
- **Worker mode.** The per-page decisions (`TaskMenuContext`) are values built per request; the builder, controller and
  Twig extension keep no state (FrankenPHP with the kernel not reset).

## Lock conflicts: 409 + Retry-After (2.22)

A Task API failure with a database lock conflict anywhere in its chain answers transaction-doctrine's shared policy
(409 by default, 503 when the host keeps it) with `Retry-After` and `CONFLICT_001` only when nothing of the request was
committed. Anything the request already committed — known from transaction-doctrine's commit ledger (every COMMIT and
write outside a transaction on the connections, counted from the moment the API's controller is chosen), a write unit's
`committed` flag, or a MySQL lost savepoint without a deadlock or lock wait timeout — answers `CONFLICT_002` without
`Retry-After`, and the idempotency key keeps that answer, so the same key cannot write twice (audit SU-L1). Task creates
(with their assignees) and deletes are one transaction; their events are dispatched after the commit and a failing
listener is logged, not reported as a failed write. Limit: when transaction-doctrine's responder answers first
(`controller_routes`), the `Retry-After` header is its own write unit's decision; the body still says `CONFLICT_002`.
Limit (audit SU2-I2): the ledger sees only DBAL writes on DoctrineBundle connections. A side effect the request already
made through Messenger to another transport, an HTTP call, a mail or a raw PDO outside DoctrineBundle is not counted and
still answers `CONFLICT_001`; keep such side effects after the commit (an event listener) or idempotent. Since 2.23.0
(audit SU2-I1) a replayed attachment upload reuses the host's stored file only when its `store()` moved the ledger (its
work is committed); a store that writes its record in the request's transaction is asked again, never answered with a
record the rollback removed. The answer names no table, SQL or parameter; the log line carries the exception class only.

## Questions on tasks (2.23)

- **Off by default.** With `task_questions.enabled: false` there is no table, route, service or output.
- **Every write is checked on the server.** The page routes (`task_question_ask`, `…_answer`, `…_withdraw`, `…_publish`)
  are POST with their own CSRF token (`task_board_question_ask`, `task_board_question_answer_<id>`,
  `task_board_question_withdraw_<id>`, `task_board_question_publish_<id>`;
  a missing or wrong token or extra fields: 403), load the task through the tenant context and view access (404 for
  another tenant's or an unseen task), take the question **on that task only** (compared exactly; another task's
  question: 404) and let `TaskQuestionManager` check the right again (`canAskQuestion()`, `canAnswerQuestion()`,
  `canWithdrawQuestion()`, `canPublishDecision()`; refused: 403). The Task API goes through `TaskApiGuard` (reach,
  tenant, plan, level) first: a question out of reach is `404 ACCESS_001` like an unknown one.
- **My open questions deny by default (since 2.23.1).** A tenant copy of the page (or a host widget calling
  `nowo_task_board_my_questions()`) whose `{tenantSlug}` does not resolve for the viewer — unknown, or a tenant the
  resolver does not open to them — answers 404 (the widget: no rows). A tenant that resolves lists only its rows, each
  with `canViewTask()`; `canListBoards()` is the board index's decision and is not asked, so a sharee of one board keeps
  their questions. Outside a tenant URL with tenancy on, a row counts only when its board's tenant is one `tenantOfKey()`
  opens to the viewer and `canViewTask()` allows it (the Task API's rule); a board without a tenant never counts. 2.23.0
  read an unresolved tenant as "no tenant" and listed the questions of every board the access checks let through
  (CHANGELOG, Security). `TASK_QUESTION_ACCESS_CHECK` decides the question actions only, never what a list shows. The
  Questions section (`nowo_task_board_questions()`) is empty for a viewer who may not see the task or, with tenancy, open
  its tenant, whoever renders it. Hosts: the tenant resolver is the membership check — it must return null for a user
  who may not open the tenant.
- **Recipients are opaque ids from the host** (`TaskQuestionRecipientResolverInterface`); an ask may only name ids the
  resolver offers for that task and asker, compared byte for byte (binary NO PAD collation on MySQL / MariaDB,
  `TaskBoardMetadataListener::KEY_FIELDS`; rows read back are compared with `===`). A look-alike id is refused, never
  matched. Ids the resolver returns that cannot be matched exactly are dropped and logged.
- **The host's listeners may only narrow the question rights (audit TE-M2).** On `TASK_ACCESS_CHECK` the question
  actions (`ask_question`, `answer_question`, `withdraw_question`) honour `deny()` only; a `grant()` there never makes a
  non-recipient an answerer or a non-asker a withdrawer. Widening goes through the dedicated
  `TASK_QUESTION_ACCESS_CHECK` event, which a host registers on purpose. A host whose `TASK_ACCESS_CHECK` listener
  grants every action (as many written before 2.23 do) keeps the bundle's rules for questions.
- **External answers trust the host's signed link.** `TaskQuestionManager::answerAsSubject()` checks only that the
  subject is a recipient and that the question is not withdrawn: **the host must verify its link's signature, expiry and
  binding to that question and subject before calling it.** It accepts any recipient of the question, internal ones
  (`external: false`) included, not only those the resolver marked external (audit TE-I4): the link is the permission,
  so the host signs links only for the subjects it means to let answer that way. The link from `TaskQuestionExternalAnswerInterface` is a
  bearer secret: the bundle prints it on the card for the asker and the board's managers only (http / https only), and
  never stores or logs it.
- **No lost answer.** Every answer carries the version read; the row is locked and compared, so a racing answer is
  refused (409 `CONFLICT_002` in the API), never overwritten. Since the audit TE-M1 fix this holds inside a host's
  outer transaction too: when the row locked is newer than what a REPEATABLE READ snapshot (MySQL / MariaDB) gives back,
  the write is refused (a conflict, or *withdrawn*), never made from the stale copy. The task's open questions
  (`max_open_per_task`) and a question's answers are counted again under the task's and the question's lock (TE-L1).
  See [CONCURRENCY.md](CONCURRENCY.md). Answers are never edited or deleted; a later one supersedes.
- **Text.** The Markdown context renders only through the host's `TaskTextRendererInterface` followed by
  `ReservedAttributeStripper` (2.22); the text, option labels and descriptions, recipient labels, the Other answer, the
  withdraw reason and the published label are plain text, escaped. The published URL must be http / https (else the
  publish is refused) and opens with `rel="noopener noreferrer"`. The API returns the raw Markdown, never HTML.
- **Personal data.** Questions keep the asker's, answerer's and withdrawer's name snapshots and the recipients' labels.
  `TaskQuestionManager::detachUser($user, $forgetName)` drops a user from them (in the id mode by exact id, audit
  TE-L2), and with `$forgetName` also forgets the user's own subject ids (`user:<id>` and the resolver's): their
  recipient rows and the answers given for them. `TaskSyncPeopleReassigner::detachUser()` (the account-erasure helper)
  calls it. `forgetSubject($subjectId)` turns an external contact into `forgotten:<hash>` (recipient id and label, the
  answers' subject, the name on its answers and on their activity entries). Answer contents stay (they are the
  decision). The hash is a plain SHA-256 prefix of the id: pseudonymisation, not anonymisation, for guessable ids.
- **Worker mode.** The manager, query, view, controller and API operations are `final readonly` and keep nothing between
  calls; a failed write rolls back to the entry level, drops its events, resets a closed manager and detaches what it
  added (FrankenPHP with the kernel not reset).
- **The task's status never changes** through a question.

## Logging and personal data

REQ-OBS-001 (since 1.21): every successful board / task write logs one `info` line, an invalid CSRF token one `warning`,
and every import its start, result and failure ([CONFIGURATION — Logging](CONFIGURATION.md#logging-since-121)). The
context holds only the action, the ids of the board objects (UUIDs) and counts. The bundle never logs user ids, names,
e-mails, task titles or descriptions, comment bodies, link URLs, uploaded file names or contents, nor tokens.
Since 1.25 the never-logged list also covers the sync's people: person names and e-mails, provider user ids together
with names, and time-entry descriptions (logs and events carry directory, person and board ids and counts only). Names
and e-mails of remote people live only in `task_board_sync_people` (cleared by `anonymise()`); no avatar URL is stored.
Since 1.27.0 `task_board_sync_items.remote_meta` and `people` custom fields keep references to those rows, not names. The
exports `exportFor()` / `exportDirectory()` list the people, not their estimates per task. There is
no `dump()`, `var_dump()` or `error_log()` in `src/`.

## Member badges and write provenance (since 2.18)

- **No HTML from the host.** `MemberBadge` takes plain text (control and format characters refused) and an allow-listed
  variant, never a CSS class; the templates print label and title escaped. The actor label of a write is plain text, cut
  to 120 characters when stored, printed escaped in the pages and returned as a JSON string by the Task API.
- **Channel from the host, not the client.** The bundle never reads a channel or label from the request; the host's
  `write_provenance_provider` decides from the path it serves. A forged `channel` / `token_name` field, query or header is
  ignored (tested).
- **No secret.** The label is a name the host chooses (an API token's name); a host must never pass the token.
- **Worker mode.** Badges are memoised per request in `Member\MemberBadges` (`ResetInterface`, cleared at every
  boundary): a badge of one request never shows in another.
- **Personal data.** The actor label may name a person: the account erasure clears it with `$anonymise` (USAGE); the
  Task API answers it only when the host shows the writer to the viewer (audit PS-M1); there is no bundle export of it
  (read `getActorLabel()` for an access request).

## Personal data in synced tasks (RGPD / LOPDGDD)

An auditor's reading for owners and counsel (audit GW, 2026-11-06), not legal advice.

**AI security audit (REQ-SEC-004), latest: Appendix ZU (2026-11-23), 2.30.2 (host-port input checks, tag `ae7de7e`): Pass (good), risk Low, no Critical, High, Medium or Low, no advisory.** ZD-L1 is closed: `TaskCommandsInterface` checks its input with the page forms' `TaskConstraints` before any write. Open Info ZU-I1: the ports do not repeat the form-only start-after-due rule and the host object link type / id lengths (bounded by the columns). Appendix ZD (2026-11-22) covers 2.29.0 to 2.30.1: Pass, ZD-L1 Low fixed in 2.30.2. Appendices VV, WA and XP cover 2.26 to 2.28.

Earlier: Appendix NN (2026-11-12), 2.14.0 (calendar day annotations, audited at `7cc4f1b`): Pass, no High or Medium, no advisory; follow-ups L1, L2 and I1..I4 went to 2.14.1. Appendix NI (2026-11-12), 2.13.0 (multi-board task list, immediate audit of permissions and export): NI-1..NI-7 fixed before release, no out-of-scope board leaks. Appendix KO (2026-11-10), 2.11.0: OK to tag, Info only. Appendix JY (2026-11-10), 2.10.0 and 2.10.1: OK to tag, JY-L1..L3 fixed. 2.15.0 adds framework-free host ports and event accessors with no new route, template, upload or outbound call and has no separate audit appendix. Grade recorded in the Nowo monorepo `BUNDLES_SECURITY_ANALYSIS.md`.

Earlier audits: 2.2.1: Audit IB (2026-11-08): Pass (good) / Low at `0d4f804` (Appendix IB; audited at `4539b80`, IB-L1 fixed in `0d4f804`). Pass (good) / Low at `4ac4848` (Appendix HZ, 2026-11-07), for 2.1.1.** 2.1.0: Pass (good) / Low at `3c105a1` (Appendix HY). 2.0.2: Pass (good) / Low at `a510f4f` (Appendix HY). 2.0.1: Pass (good) / Low at `f2fa0d4` (Appendix HY). 2.0.0: Pass (good) / Low at `08e51a4` (Appendix HX).

**Default, for the owner to see: everything is imported.** That includes e-mail, phone and free-text custom fields,
estimates per assignee and archived tasks. `sync.custom_fields.exclude_types` and `sync.import_archived: false` reduce it
(Art. 5(1)(c) and 25 RGPD). Which default suits a deployment is the host's decision.

What the bundle does and does not do:

| Duty | State |
| --- | --- |
| Erasure, Art. 17 and 19 RGPD; Art. 15 LOPDGDD | `SyncFieldValueEraser::eraseByValue()` / `eraseBoard()`, called by the host, which authorises the caller; `eraseByValue()` with a null board crosses every tenant, so a multi-tenant host passes the board. An erased value does not return on a re-sync while the provider has the same one; a different one is imported, also for `people` and `checkbox` values. Clear it at the source too. A suppression record stays in the row: an HMAC with a subkey of `kernel.secret`, over the stored value. Without the secret it cannot be tested against guesses; with the secret it can, so it may still be personal data (GWd-L2). Changing `kernel.secret` makes erased values importable again if the provider still has them: a host that must keep a value out keeps its erasure log and runs it again after rotating. Since 1.28.0 the eraser also removes the lines of the *Fields* document in `text` and `both` modes and `exportByValue()` / `exportBoard()` read them (see the residual below). |
| Blocking, Art. 32 LOPDGDD | The bundle has no blocking state. Erasure in Spain implies blocking for the limitation periods: the host keeps this outside and defines its policy. |
| Access and portability, Art. 15 and 20 RGPD; Art. 13 and 17 LOPDGDD | Since 3.4.0: `TaskBoardPersonalDataExporterInterface` (UserKit section `task_board`), one section per erasure step. Also `SyncFieldValueEraser::exportByValue()` / `exportBoard()` for field values, `TaskSyncPersonRepository::exportPerson()` for one person's row, estimates, comment assignments and people fields (GWd), `exportFor()` / `exportDirectory()` for people. Since 1.28.0 `exportPerson()` also names the comments they wrote, the tasks they created and the tasks they are assigned to or watch, by id. **Not in any export:** comment bodies and task text; the host adds them if it must. |
| Minimisation and by default, Art. 5(1)(c) and 25 RGPD | See the default above. |
| Storage limitation, Art. 5(1)(e) RGPD | After an unlink, tasks, their field values and the rows that track stored files stay; a later deletion of the task or board names the files (GWd-M1). Run `eraseBoard()` when the host's retention rule asks for it. |
| Information, Art. 14 RGPD; Art. 11 LOPDGDD | Data arrives indirectly from the provider. The people concerned, who may be customers and not staff, must be informed within a month or an exception documented. Host side. |
| Roles and records, Art. 28 and 30 RGPD | The host is usually a processor for its tenants, and the import is a processing activity to record. Host side. |
| Workplace, Art. 87 LOPDGDD and Art. 20 bis ET | Estimates and imported time per person can serve to monitor workers. Hosts must say so and limit their use. For counsel. |

What `anonymise()` is: **pseudonymisation**. Name and e-mail go from the person row, so every view that reads references
shows *Former user*. `provider_user_id`, the remote role, dates and `person:` links stay, so someone with access to the
provider can re-identify the person. It does **not** reach field values other than `people`, comment bodies and
`@mentions`, task titles and descriptions, the *Fields* document of `text` and `both` modes, or files. The name on a manual time
entry is cleared with `detachUser(..., anonymise: true)`, see below.

Pruning a directory deletes a person referenced only from JSON (an estimate or a people field); views then show `—`.

**Tracked time (owner rule).** Deleting a task, a board **or a user** keeps all manual time. An entry whose user is gone keeps
the name it was logged with (`user_name`) until it is forgotten: `detachUser(..., anonymise: true)`,
`TaskTimeEntrySnapshotPurger::detachUser($user, true)` or `forgetUserName($user)` (or `forgetUserName($name)`). Since 3.34.0 that name is the user's display label (never an e-mail); rows written before 3.34.0 may hold the e-mail of a user without a display name, which `forgetUserName($user)` clears too. The entry's own description is free text and stays; so does the task title snapshot unless it is purged. An entry is removed only by its author or a
manager of the board, or by a manager alone when the author is gone; the removal is recorded in the task's history (GWd-M2).

Accepted residuals (audit GW, all pre-existing unless noted):

- Low (since 1.27.0). In `text` and `both` modes `anonymise()` does not reach the *Fields* document. `eraseByValue()` and `eraseBoard()` do, and keep a suppression record of each line, so the same value does not return on a re-sync, also under a renamed field; a different value does, as for typed values. A value under 8 characters with no `@`, such as "yes" or a short name, is recorded with its field name, so it can return if that field is renamed. A value of 8 characters or more, or with `@`, stays out under every field of that document, including another field that holds the same value. The record of such a value ignores case since 1.29.0. A log that keeps no value repeats an erasure with `SyncFieldValueEraser::eraseField($task, $fieldName)`, which the host authorises; after a secret change, run a full sync first. A document holds at most 200 records. Past that the oldest line can return, as can every line if `kernel.secret` changes. `eraseBoard()` with types cannot tell a type from a line, so `text` mode is only erased as a whole. Clear the value at the source too. `users` values there hold names, no e-mails.
- Low (since 1.28.0). The *Fields* document is marked when the sync writes it. One written before 1.28.0 and not written since is recognised only strictly, by its title in the bundle's locales with the label `(ClickUp)` and nothing but `- **name**: value` lines; a person's added line keeps it from being recognised until the next write. Run one full sync before erasing. A person's document with such a title and only such lines is treated as the sync's. A title under another provider's label, or a host's own translation, is not recognised before the mark.
- Low. `anonymise: true` clears the user's reference and name on history rows, and since 1.29.0 the member rows that name them by id (values and `context`). Rows from before 1.29.0 have no id, so they go by the user's current label: a value under an earlier label stays, the match is global, and a user who takes another person's label and is erased clears that person's name from those older rows; the rows stay.
- Host note: attribution only is read by the sync. Keep flagged users out of your assignable lists; file imports and the member UI do not consult it.
- Host note: a `BOARD_ACCESS_CHECK` listener that grants every action makes every editor a board manager, including for removing another user's time entry.
- `TimeTrackBundle` entries (`TimeEntry.user`) are that bundle's own; this rule and this audit do not reach them.
- CSRF token ids are bound to the action, not the target (REQ-SEC-005 asks for that).

## Client API v1 (since 3.4.0)

New authenticated surface (immediate audit per the Beacon Desktop plan): `/task-board/v1`, off unless
`client_api.principal_resolver` is set. [CLIENT-API](CLIENT-API.md) has the full contract.

| Threat | Mitigation |
|---|---|
| A token of another family (time, chat), a revoked or expired one | The host's resolver answers null; `401 invalid_token`, never a redirect; the resolver is asked once per request and never cached (worker mode). Tokens over 4096 bytes never reach it. |
| A token that reaches another tenant | Every request names a context the host's policy allows **now**; `where` comes from the context (never `everything()`; a context whose `where` is everything lists nothing). A bound token never opens another context. Unknown and foreign contexts are one answer (`403 context_forbidden`). |
| Reading what the person may not see (R2) | Lists are narrowed by `where`, the plan gate and the person's view rights before paging and counting; a single object out of reach is `404 not_found`, the same as unknown (REQ-SEC-006: ids compared exactly, a collation's look-alike never answers). Parents, subtasks and dependencies the reader may not open are `{visible: false}`; host-object links, references and images are shown only when the host's ports say so (deny by default); the title written in a reference is never shown. |
| HTML or script reaching the app | Text is `tokens/1` (strings only); links are `http(s)` / `mailto`; reference URLs and avatars are same-origin or `https://` only. |
| Writing beyond the person's rights | `task-board:write` maps to level Tasks (never Full: no board or column management); every write runs the Task API's guard (`ACCESS_002`), the column transition policy (channel `app`, a person: *humans only* lets it in, Q-BD-24), the plan limits and the audit (`503` without an `API_WRITE` listener). |
| Lost updates between devices | `If-Match` required (428), compared on the locked row (409). |
| Replay of a create | `Idempotency-Key` required on creates; keyed to the token; a replay re-checks reach. |
| CSRF / sessions | Bearer only; cookies, sessions and CSRF are never read; answers never set a cookie; `Cache-Control: no-store, private`, `nosniff`. |
| Hidden rows in cursors and counts | Cursors are sealed (encrypted and authenticated with keys from `kernel.secret`, audit ZCS-L2); `counts.open` counts the tasks the reader may open, and only on `GET boards/{id}`. |
| The board index's meta line | The index meta line counts a listed board's tasks as the board page shows them (every live task of a board the reader may view), not per-task access as `counts.open` does (audit ZKQ-I-1). Only boards that passed the list's access filter are summarised. |
| A heavy description | tokens/1 is linear and bounded (4 KB lines, 16 KB, 256 spans, 64 KB cut on a character; audit ZCS-M1, ZCS-I4). |
| A host context of everything | Refused: `500 server_error`, logged (audit ZCS-L1). |
| Probing | Every refusal (including each `404` of an authenticated call) dispatches `TaskClientApiDeniedEvent` (ids, codes and the `/24` or `/64` network only). |
| A host that forgot the firewall | The API fails closed (`500 server_error`, logged) instead of answering as nobody. |
| 3.10.0: a realtime token wider than one person's topic | The bundle builds the topic from the person's public id and reads the host's JWT claims before answering: `mercure.subscribe` must be exactly `[topic]`, no `mercure.publish` (or empty), `exp` within 900 s, a signing algorithm other than `none`, a hub on `https://` (`http://` only for `localhost`, `127.0.0.1` or `[::1]`, development); anything else is `500 server_error`, logged, and the client gets no token (no wildcard, no other person's topic, no publish right). |
| 3.10.0: realtime payloads leaking content | `TaskBoardChange` carries a type, ids and a UTC time only (never a title, text or name); the host picks the readers **now** and publishes on their topics. A failing publisher is logged and never fails the request. |
| 3.10.0: a file URL that outlives access or leaks credentials | The task is checked in the context on every request (`404` otherwise), then the host checks the file belongs to it; the bundle refuses a URL that is not `https://` or lives over 300 s, strips control characters from the name and sends an unknown media type as `application/octet-stream`. Unknown, foreign, removed: one `404`. |
| 3.10.0: a task linked to a chat message the person cannot read | The host's source link decides **now**, before anything is written; refused or unknown is `403 source_forbidden` and nothing is created. |
| 3.10.0: flooding writes, comments, searches, files, previews | Per-person, per-kind budgets (`TaskApiKindRateLimiterInterface`) on top of the person's budget, spent before every other check; `429 rate_limited` + `Retry-After`; `request_id` on every error for support without personal data. |
| 3.20.0: a `webUrl` that leads elsewhere or reveals an item | Given only for an item the reader may open (`canViewBoard()` / `canViewTask()`); the host's resolver gets scalars only; the bundle keeps only absolute `https://` URLs of at most 2048 bytes with an ASCII host without `%`, no user info, no `\\`, no whitespace, control, format or separator character and valid UTF-8 (ChatKit ZKA-L1 rules), else null; a failing resolver is logged by class name only (no ids in the message) and gives null. |
| 3.10.0: an agent lowering a *humans only* gate | `api` / `mcp` may only raise a gate (`api.machine_may_tighten_humans_only`, default true; false = no change at all); clearing, deleting a flagged column, reordering or retyping it away from the completion stays `403 STATUS_HUMANS_ONLY`, and `API_WRITE.changedFields` names `humans_only` when an agent sets it. |

### Client API: descriptionSource (since 3.30.0)

Beacon Desktop spec 318 FR-005, owner approval Q-DS-1..6 (2026-12-26). The task detail carries `descriptionSource`,
the stored Markdown exactly as saved ([CLIENT-API](CLIENT-API.md#descriptionsource-since-3300)).

- **What the raw source can hold** that tokens/1 hides from this reader: host references `#[title](type:id)` the
  reference resolver denies (their written title and id), embedded file ids the file resolver would not show, and any
  HTML or unusual Markdown as typed.
- **Who gets it.** Only a call with the write level (`task-board:write`) whose person `canEditTask()` allows on this
  task: the rule of `permissions.canEdit`, so a host's `TASK_ACCESS_CHECK` listener that marks the task read-only (a
  locked task) also withholds it. Everyone else gets `null`: a read-only token, a write token without the edit right,
  and every card or list (the key is never there).
- **Why that is acceptable.** Those people already see and edit the same raw source in the web editor (the task page's
  description field holds it as saved), so the API exposes nothing they could not read there. Editing needs it: a round
  trip must keep the references and files the editor cannot resolve, and only the raw source makes that possible; a
  rebuild from tokens/1 would drop them on save.
- **No new write path.** The source is read-only output; a change still goes through `PATCH tasks/{id}` with the
  detail's `revision` (`If-Match`, `409` when stale) and every check of the client API's writes.
- **Caching and storage.** Every client API answer is `Cache-Control: no-store, private` (also the `PATCH` and other
  write answers that carry a detail; a test asserts the `GET` and the `PATCH`). An answer kept for an
  `Idempotency-Key` replay holds the detail as sent (scoped to the token, 24 hours, dropped by the host's `forget()` on
  revocation or erasure; a replay re-checks reach first). The bundle never logs it. The Desktop keeps it in memory for
  the open editor only (CLIENTS confirmation).
- **Size.** At most `TaskClientInput::DESCRIPTION_MAX` (100 000 characters): a longer stored text (only possible from
  another channel) is `null`, never cut.

## Personal-data export and "Forget this person" (since 3.4.0)

- `TaskBoardPersonalDataExporterInterface` / UserKit's `task_board` section: the host authorises the caller (UserKit:
  the person themself). Ids, dates and metadata only; never a secret, a token, a connection reference, a run token or a
  body; the rows of exactly the user (REQ-SEC-006). A remote person only suggested to the user (an unverified e-mail
  match) is exported by ids only (audit ZCS-L4). Owner decision 2026-11-27: metadata only, no bodies. Each section matches an erasure step, pinned by a test.
- "Forget this person": `sync.people_forget` off by default; deny by default (`SYNC_PERSON_FORGET_CHECK`), on top of
  the connection-manage right; CSRF POST behind a confirm dialog; the person of exactly this id in exactly this
  board's directory (else `404`); logged and audited by id only; pseudonymisation as described above.
- The token page's way back: only a same-origin path (`OAuthReturnPath::isSafe()`) is ever passed to the host.

## Dependencies

Run `composer audit` and Dependabot before releases.

TaskBoard has no required dependency on TimeTrack. Install `nowo-tech/time-track-bundle` only when you need timer integration.

## Reporting

See [.github/SECURITY.md](../.github/SECURITY.md) for coordinated disclosure.

## Release security checklist

- [ ] No secrets in repo or demo `.env` committed
- [ ] `composer audit` clean
- [ ] Manage routes documented in INSTALLATION
- [ ] Access checker and events documented for integrators
- [ ] Input/output validation + Twig escaping for task content
- [ ] CSRF on all session mutations (forms + bare POSTs / kanban `fetch`) — REQ-SEC-005
- [ ] No secrets in logs
- [ ] AI security audit grade recorded (see `BUNDLES_SECURITY_ANALYSIS.md` — REQ-SEC-004)

## Jira Cloud provider (since 3.12.0)

- Opt-in (`sync.providers.jira.enabled`). Only `basic` credentials (API token + `site` + `email`); the site must be
  `https://<name>.atlassian.net` (strict pattern, no path, port, user info or other host) and is checked before every
  request (`unsafe_url` otherwise). The `Authorization: Basic` header goes to that site only; every call is a GET with
  no redirect followed and the usual timeouts, size cap, JSON depth and per-token budget.
- Attachments: the credential is used once per file to read the site's redirect to Jira's media host; the download itself
  carries no credential and passes the fetcher's checks (https, allow-listed host — `*.atlassian.net`,
  `api.media.atlassian.com`, host-extendable —, no IP literal, private networks refused, size and sniffed type, SVG / HTML
  / executables refused). A file whose address is not on the credential's site is never resolved.
- Rich text (ADF) is rendered from an allow-list; texts are escaped, links limited to http / https / mailto, code fenced
  safely, depth and node budgets; then sanitized as every provider's text. Names are one clean line; e-mails are
  validated.
- Paging is bounded everywhere; a repeated or malformed `nextPageToken` is refused, so a partial id scan never archives.
- Debug output of a credential redacts the token and the e-mail; logs of unexpected answers hold keys only.
- Residual risk: a token is the user's full Jira access (Atlassian API tokens have no read-only scope); read-only is the
  bundle's guarantee (GET only). Unconfirmed points against the live API are listed in UPGRADING (To 3.12.0).

## Jira OAuth 2.0 (3LO) (since 3.18.0)

- Same contract as ClickUp OAuth: the bundle has no callback route and stores no token and no client secret; the host's
  start / callback routes authorize the user for the board (deny path 404), keep the single-use `OAuthState` bound to
  session, actor, tenant and purpose (TTL 600 s), and store the tokens encrypted. Atlassian documents no PKCE for 3LO:
  the protection is the confidential client plus the state.
- SSRF: `JiraOAuthClient` calls only `auth.atlassian.com` (consent, token, revoke) and `api.atlassian.com`
  (`/oauth/token/accessible-resources`, `/me`), constants; the adapter calls only
  `https://api.atlassian.com/ex/jira/<cloud id>` for an `oauth` credential (the cloud id must be a UUID, so it cannot add
  a path) and the `https://<name>.atlassian.net` site for `basic`, as before. `max_redirects: 0` on every call; a
  redirect is an error, never followed to another host.
- Cloud id: never taken from the request. `resolveSite($credential, $site)` matches the site the user chose against the
  token's accessible resources and returns Atlassian's cloud id for it (`oauth_site_not_accessible` otherwise); the
  host stores that pair and never builds it from form input. The adapter trusts the stored pair (no extra call per
  run); the site keeps naming links, the workspace and the import scope, and a relinked site is refused as before
  (`foreign_workspace`).
- Tokens: access token (1 hour) and rotating refresh token returned as an `OAuthGrant` (redacted dumps, not
  serializable). Exceptions carry a code and the HTTP status only — never a body, a token, the code or the secret,
  never a chained HTTP client exception. The token endpoint parameters go in the JSON body, never the query string.
- Refresh races (REQ-RUNTIME-003): rotation disables the refresh token sent. The host refreshes under a lock per
  connection, re-reads the stored grant inside the lock (another worker may have refreshed already), and writes the new
  access token, refresh token and expiry in one statement (compare-and-swap on the old refresh token). See
  [sync.md](sync.md#refreshing-jira-tokens).
- Rate limits: the interactive helper fails a 429 at once (`oauth_rate_limited`); the adapter's calls keep
  `ProviderHttpClient`'s `Retry-After` handling and the per-connection request budget.
- Scopes: read-only (`read:jira-work`, `read:jira-user`, `read:board-scope:jira-software`, `read:project:jira`, `read:me`,
  `offline_access`); the adapter sends GET only. Revocation is best effort (Atlassian documents no revoke endpoint):
  the host deletes the stored tokens and points the user to *Connected apps* in their Atlassian account.

## Trello provider (since 3.19.0)

- Opt-in (`sync.providers.trello.enabled`). Only `key_token` credentials (user token as the secret, `api_key` option). Every
  call goes to the constant `https://api.trello.com/1`, GET only, no redirect followed, with the usual timeouts, size cap,
  JSON depth and per-token budget.
- **The key and the token never leave the `Authorization` header** (`OAuth oauth_consumer_key=…, oauth_token=…`): Trello's
  `key` / `token` query parameters are not used, so they cannot appear in a logged request address, an exception message
  (fixed sentences, nothing chained), a stored address or a redirect `Location`. Debug output redacts the token and the key;
  logs of unexpected answers hold keys only.
- Attachments: the credential is used once per uploaded file, on the card's own download path (built from validated ids),
  to read the redirect; the download carries no credential and passes the fetcher's checks (https, host allow-list —
  Trello's hosts and attachment storage, host-extendable —, no IP literal, private networks refused, size and sniffed
  type). Link attachments are never downloaded; an address that is not the card's download path is never called with the
  credential.
- Paging is bounded; a deletions scan that does not advance or an answer that is no list is refused, so a partial scan
  never archives. Texts are sanitized like every provider's; names are one clean line.
- Residual risk: a Trello token is the user's access (scopes `read` or `read,write` at authorization); read-only is the
  bundle's guarantee (GET only). Unconfirmed points are listed in UPGRADING (To 3.19.0).

## ClickUp import plans (since 3.2.0)

- Deny by default: the tenant action `import_plan` (`TENANT_ACCESS_CHECK`) is granted only to `security.manage_roles`
  holders unless a listener decides; every plan route answers 404 when denied and for a plan of another tenant (the
  tenant key compared exactly). Creating boards asks the board-create right and the host's quota; filling an existing
  board asks `canManageBoardConnection()` and `canImportTasks()`, at the Boards step and again at start.
- Every step is a POST with its own CSRF token (`task_board_import_plan_<step>`) and the plan's version; only offered
  values are accepted; a tree level opens by a POST (no provider call on a GET).
- Plans, their items, events, Messenger messages, the progress JSON and the downloadable report hold ids and counts
  only — no token, no names or e-mails. The credential is resolved per slice through the host and never stored.
- The worker always acts as the plan's starter (never the user polling or resuming) and re-checks at each board that
  they exist, are enabled, hold `import_plan` and may connect and import into the board; otherwise the plan fails
  (`actor`) — no other user is substituted. A credential failure stops the plan.
- Starting a plan needs a connection the host offers to the starter; chosen containers must belong to the plan's
  workspace; the board quota is asked per board at creation.
- The rate budget's cache key is an HMAC of the connection reference with `kernel.secret`.
- Personal data: the people directory of the tenant and workspace holds ClickUp names and e-mails, as before;
  `TaskSyncPeopleReassigner::detachUser()` also clears the user's id from plans (string ids: no database cascade);
  `ImportPlanStore::exportFor()` lists a user's plans for an access request; plans are pruned after `keep_days`.

## Native custom fields and the Custom fields page (since 3.3.0)

- **Who may change definitions.** The page and every write answer 404 for a board the user cannot see (or another
  tenant's) and 403 unless `TaskBoardRestructurePolicyInterface::mayRestructureBoard()` allows (default: the board's
  manage right). Only the board's own fields are edited there; tenant fields are read-only on a board. Every write has
  its CSRF token (`task_board_custom_field`, `task_board_custom_field_delete`) and the definition's version; option
  names and colours are validated (unique names; colours `#RGB` or `#RRGGBB`, hex digits in either case), rendered
  escaped; a colour reaches only a CSS custom
  property of the escaped `style` attribute after the same check.
- **Imported fields.** An import creates a field, or lands values on an existing one (and adds its drop-down options),
  only with the right the Custom fields page asks of the run's actor (audit ZCF-L1: `mayRestructureBoard()` for a board's
  field, `mayManageFolders()` for a tenant's); otherwise it warns `native_field_refused`, leaves the definition untouched
  and keeps the values synced, read-only. The wizard offers only the fields its user may change. Names and option names
  come from ClickUp, sanitised and cut by the adapter, escaped where shown. The provenance marker is `<provider>:<id>`
  (checked pattern); a re-import never overwrites a value changed here. An imported field deleted here leaves a
  tombstone (board, marker, name): a re-import imports neither the field nor its values, not even as a synced,
  read-only field (audits ZCF-L2, ZCFv-L1), until *Import it again* (same right, its own CSRF token). The delete
  confirmation says so.
- **Personal data.** A native text value may name a person, typed here or imported. `TaskCustomFieldPersonalData`
  answers access requests (`exportByValue()`, `exportBoard()`) and erases by value (`eraseByValue()`); the host
  authorises the caller and passes the board on a multi-tenant installation (null crosses tenants). An erased imported
  value is not written again by a re-import while ClickUp keeps the same value (the erasure counts as a change here);
  clear it at the source too. **Not reached:** the task history keeps earlier values as text (`custom_field` changes)
  and the comment a conflict note wrote; the host's history retention or account erasure covers them.
- **Search** of native text values is opt-in (`search_kit.custom_fields`), on the boards the viewer may open only, with
  escaped `LIKE` patterns and bound parameters.
- **Export.** The multi-board export's *Custom fields* cell is guarded against formula injection like the others.
- **Known limitations (audit ZCF, accepted for 3.3.0).**
  - ZCF-I1: `TaskCustomFieldPersonalData` with a null board crosses every tenant (as `SyncFieldValueEraser`); the
    by-value paths load every match at once. A multi-tenant host passes the board.
  - ZCF-I2: after an erasure the sync item keeps an unsalted SHA-256 of the erased value as its baseline (key
    `native:<field id>`), which a short value can be guessed from; drop-down option labels and field names that name a
    person are neither exported nor erased by value. Delete the field (its tombstone holds no value) or rename the option.
  - ZCF-I4: a native target saved on the Fields step is not checked again at *Start* (going back to the Boards step can
    leave a target that no longer fits); the run then warns `native_field_unavailable` and keeps the values synced.
  - ZCF-I6: a person's value write that read a drop-down's options before a concurrent definition edit removed that
    option may store the removed option id (shown empty). Contention only; since 2.31.
  - ZCFv-I2: a ClickUp field that fell back to a synced field (refused or unavailable for a while) keeps that synced copy
    with its last values once it lands on a native field; it stops updating. A host removes it with
    `SyncFieldValueEraser::eraseField()` (per task, by the field's name) or leaves it.
