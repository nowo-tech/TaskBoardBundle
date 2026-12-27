# Feature Specification: TaskBoardBundle baseline (100% code coverage)

**Feature Branch**: `001-baseline`  
**Created**: 2026-07-07  
**Status**: Active (refreshed 2026-12-17 for releases 1.10–3.22)  
**Input**: Backfill GitHub Spec Kit baseline documenting 100% of production code in `src/`.

**Related docs**: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md), [`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md), [`docs/USAGE.md`](../../docs/USAGE.md)  
**Code inventory (traceability)**: [`code-inventory.md`](code-inventory.md)

---

## User Scenarios & Testing

### User Story 1 — Kanban board (Priority: P1)

As a team member, I create a board with columns and drag tasks between columns on the kanban view.

**Independent Test**: Open `/tools/task-board/board/{id}` → add column/task → drag task → column change persisted.

**Acceptance Scenarios**:

1. **Given** access roles satisfied, **When** board loads, **Then** `TaskBoardManageController` renders columns with tasks grouped by `BoardColumn`.
2. **Given** Stimulus `board-controller`, **When** card dropped, **Then** POST updates task column via `TaskManager`.

---

### User Story 2 — Task detail, links, and members (Priority: P1)

As a developer, I attach MR/PR links, assign members with roles, and record change history on a task.

**Acceptance Scenarios**:

1. **Given** GitLab MR URL, **When** link added, **Then** `GitLabMergeRequestLinkParser` may enrich metadata; `TaskLinkAttacher` persists typed `TaskLink`.
2. **Given** assignee/reviewer/watcher roles, **When** members saved, **Then** `TaskMemberAssigner` stores `TaskMember` rows; `TaskChangeRecorder` logs changes.

---

### User Story 3 — List, Gantt, import (Priority: P2)

As a project lead, I filter tasks in list view, inspect dependencies in Gantt, and import from ClickUp/Jira/Trello.

**Acceptance Scenarios**:

1. **Given** list view, **When** filters applied, **Then** `list-filter-controller` + utils narrow DOM rows client-side; server query respects `TaskAccessGuard`.
2. **Given** CSV/JSON export file, **When** import form or `nowo:task-board:import` runs, **Then** `TaskImportOrchestrator` selects importer by source and reports `TaskImportResult`.
3. **Given** task dependencies, **When** Gantt renders, **Then** `TaskGanttBuilder` supplies timeline items/links to `gantt-controller`.

---

### User Story 4 — Integration & ACL (Priority: P2)

As an integrator, I configure routes, table prefix, templates, and event-driven ACL; optionally wire TimeTrack providers.

**Acceptance Scenarios**:

1. **Given** `TaskBoardRouteLoader`, **When** routes imported with `type: nowo_task_board`, **Then** paths/names reflect `nowo_task_board.routes.*` config.
2. **Given** `TaskAccessCheckEvent`, **When** listener denies, **Then** task/board hidden from queries.
3. **Given** TimeTrack installed, **When** timer stops, **Then** `TimeSpentAggregatorListener` updates task `total_time_seconds`; bridge services register via `services_timetrack.yaml`.

---

### User Story 5 — Tenants, comments, planning (Priority: P2, releases 1.10–1.21)

As a host integrator and a team member, I serve boards per tenant, discuss tasks with @mentions, reuse column sets,
plan with dependencies, estimates and time entries, import subtasks, and move between tasks without going back to
the board.

**Acceptance Scenarios**:

1. **Given** `tenancy.enabled` and a tenant path, **When** a route of another tenant's board or task is requested,
   **Then** it answers 404 (`TaskBoardTenantContext::owns()`), and every manage route also exists under the tenant path.
2. **Given** a reader of a task and `comments.readers_can_comment`, **When** they comment with an @mention of a
   candidate, **Then** the comment is stored, a `TaskMentionEvent` is dispatched, and only the author edits it.
3. **Given** a board with more than `board.max_tasks` tasks, **When** the board, list or Gantt page renders, **Then**
   it loads the first `board.max_tasks` cards and says "Showing N of M tasks".
4. **Given** a task page, **When** previous / next is used, **Then** `TaskNavigator` moves in the board (or list)
   order and among the parent's subtasks.

---

## Requirements

### Bundle & platform

- **FR-BUNDLE-001**: `TaskBoardBundle` registers extension alias `nowo_task_board` and `TwigPathsPass`.
- **FR-CFG-001**: `Configuration` MUST require `user_class`; define `table_prefix`, team resolver, routes, security roles, templates, import settings.
- **FR-CFG-002**: `TaskBoardExtension` loads services and optional TimeTrack bridge YAML.
- **FR-DI-001**: Core `services.yaml` wires repositories, services, controller, forms, route loader.
- **FR-DI-002**: `services_timetrack.yaml` registers TimeTrack bridge when package present.
- **FR-TWIG-001**: `TwigPathsPass` registers `NowoTaskBoardBundle` view namespace with app override support.
- **FR-ROUTE-001**: `TaskBoardRouteLoader` exposes index, board, list, gantt, task, import routes from config. Since 2.21.1 (REQ-SF-004) the routes are `#[Route]` attributes on the controllers, read by the loader, which still applies the configured names / paths, `route_prefix`, feature switches and tenant copies; the collection is pinned against 2.21.0.
- **FR-DOCTRINE-001**: `TaskBoardMetadataListener` applies configurable table prefix to all bundle entities.
- **FR-DOCTRINE-002**: Flushing repositories and import orchestration recover a closed EntityManager via `RecoveringFlusher` / `ManagerRegistry` so FrankenPHP workers without kernel reset stay usable after a failed flush; security/timer paths refresh managed entities before deciding or mutating.

### Domain model

- **FR-ENTITY-001 … FR-ENTITY-011**: Doctrine entities for board, column, task hierarchy, links, dependencies, documents, members, time entries, teams — see [`code-inventory.md`](code-inventory.md).
- **FR-ENTITY-012**: `ColumnSet` — named list of columns, with its creator and an optional scope key (tenant), offered to the boards of that scope (since 1.11).
- **FR-ENTITY-013**: `TaskComment` — body, mentions, edited / soft-deleted timestamps (since 1.16).
- **FR-ENUM-001**: `TaskPriority`, `TaskStatus`, `TaskLinkType`, `TaskDependencyType`, `TaskMemberRole`, `TeamRole`, `TaskChangeType`, `GanttScale`, `WeekStart`.
- **FR-DTO-001**: Form DTOs for board/column/task/import/link/member and Gantt/navigation structures.
- **FR-VO-001**: `Uuid` value object for identifiers.

### Persistence

- **FR-REPO-001**: Repository interfaces for each aggregate.
- **FR-REPO-002**: Doctrine ORM implementations with board-scoped queries.

### Services

- **FR-SVC-001**: `BoardColumnManager` — column CRUD and ordering.
- **FR-SVC-002**: `TaskAccessGuard` — dispatches access events, enforces grants.
- **FR-SVC-003**: `TaskBoardCreator` — board bootstrap.
- **FR-SVC-004**: `TaskChangeRecorder` — audit trail rows.
- **FR-SVC-005**: `TaskGanttBuilder` — Gantt DTO graph.
- **FR-SVC-006**: `TaskLinkAttacher` — typed external links.
- **FR-SVC-007**: `TaskManager` — task CRUD, column moves, status/priority updates.
- **FR-SVC-008**: `TaskMemberAssigner` — member roles on tasks.

### Security & events

- **FR-SEC-001 … FR-SEC-004**: Access checker and team membership resolver interfaces + default implementations.
- **FR-SEC-005**: `TaskBoardResourceAccessChecker` authorizes per board / task in the manage UI (creator, team member or manage role by default); listeners on `BoardAccessCheckEvent` / `TaskAccessCheckEvent` may override the decision.
- **FR-EVT-001**: `TaskBoardEvents` constants.
- **FR-EVT-002**: Query/access events (`BoardListQueryEvent`, `TaskAccessCheckEvent`, `ColumnSetQueryEvent`, `ColumnSetAccessCheckEvent`, etc.).
- **FR-EVT-003** (since 1.10): events after writes (`TaskCreatedEvent`, `TaskUpdatedEvent`, `TaskMovedEvent`, `TaskCompletedEvent`, `TaskReopenedEvent`, `TaskMemberAddedEvent`; since 1.16 `TaskCommentEvent`, `TaskMentionEvent`), dispatched after the flush.

### Releases 1.10–1.21

- **FR-TENANT-001** (1.10): `tenancy` — the tenant of the request (`TaskBoardTenantContext`, `TaskBoardTenantResolverInterface`, default `SlugTaskBoardTenantResolver`), a copy of every manage route per `tenancy.tenant_paths` entry (`TaskBoardRouteLoader`, `TenantPaths`), URL generation that keeps the request's `tenantSlug` (`TenantPathUrlGenerator`), boards and tasks of another tenant answer 404, optional `single_board`.
- **FR-ASSIGNEE-001** (1.10): `assignee_provider` (`TaskAssigneeProviderInterface`) restricts who may be a member of a task on a board; others are refused (`UnassignableUserException`).
- **FR-LINK-001** (1.10): links to host objects (`TaskLinkType::HostObject`) resolved by tagged `TaskObjectLinkResolverInterface` services into `TaskObjectBadge`s.
- **FR-TREE-001** (1.10): subtask tree of a board in one query (`TaskTree`, `SubtaskProgress`); `board.top_level_only` shows parents only with a done / total counter.
- **FR-COLSET-001** (1.11): column sets — save a board's columns, add a set's columns to a board, choose a set for a new board, delete (creator or manage role, `ColumnSetAccessCheckEvent`); column icon, colour, rename and delete.
- **FR-PANEL-001** (1.11): `task_panel` — the task editing fragment without layout for side drawers; its writes come back to a local `_target_path` or answer the refreshed fragment.
- **FR-DEP-001** (1.15): task dependencies (`TaskDependencyType`: blocks, blocked by, related, duplicates) inside one board; self, duplicate, cross-board and cyclic dependencies are refused (`InvalidTaskDependencyException`).
- **FR-TIME-001** (1.15): manual time entries per task (`TaskTimeLogger`), CSRF-protected add by editors (remove until 3.8; since 3.9.0 void, FR-TIME-003).
- **FR-TIME-005** (3.13.0, Beacon spec 273 TB-1, owner D-20261201-25): `time_entries.host_store` — the task page's Log
  time and `ManualTaskApiTimeEntries::log()` write into the host's `TaskTimeHostStoreInterface` (no bundle row), through
  `TaskTimeHostLogger` (history row, `TASK_TIME_LOGGED` with the host id, no total change); the Time section merges the
  store's `TaskTimeHostRow`s by day; refusals `TaskTimeLogRefusedException` (8 codes) → `task_board.time.error.<code>` /
  409 `TIME_004` / `TIME_005` / 422 `TIME_006`. `TaskTimeLogger::log()` asks `TaskTimePeriodLockInterface` (refuses
  `period_locked`). TT-6 (audit ZHA-L1): `TimeTrackTaskTimePeriodLock` asks TimeTrack 2.8's `PeriodLockGuard::isOwnerlessBlocked()` for
  a user without an id, fail closed otherwise; `TaskCommandsInterface::logTime()` uses the host store too (ZHA-L3); host
  row links only path-absolute or same-origin (ZHA-L4).
- **FR-TIME-002** (1.15): estimate vs spent deviation of a task and of its subtasks (`TaskDeviation`).
- **FR-TIME-003** (3.9.0, owner D-20261129-21): manual time entries are voided, never deleted — `TaskTimeVoidService`
  void / unvoid with a required reason, actor and time (its author or a board manager, never an anonymised entry, never in
  a locked period; one conditional UPDATE, idempotent); a voided entry stays listed, marked voided, and counts in no total;
  history rows `time_voided` / `time_unvoided` and post-commit `TASK_TIME_VOIDED` / `TASK_TIME_UNVOIDED`; the remove
  route answers 410; Task API `POST …/time_entries/{id}/void|unvoid` (optional `TaskApiTimeEntryVoidInterface`),
  `DELETE` 410 `TIME_002`.
- **FR-TIME-004** (3.9.0, Beacon D-20261129-07): `Task::$totalTimeSeconds` follows TimeTrack's created, imported,
  removed, voided, unvoided and corrected entries through `TaskTimeTrackTotals` and the per-entry ledger
  `task_board_time_track_counts` (task rows locked in id order, atomic clamped UPDATEs, idempotent, late events ignored;
  REQ-RUNTIME-003).
- **FR-GANTT-001** (1.15): Gantt scales (hours, days, weeks, months), week start from config or a `WeekStartResolverInterface`, dependency arrows.
- **FR-COMMENT-001** (1.16): comments on a task — readers too unless `comments.readers_can_comment: false`; the author edits, the author or an editor deletes (soft delete); mentions are validated against the candidates and dispatched once.
- **FR-COMMENT-002** (1.16): @mention candidates (`TaskMentionCandidatesResolverInterface`, default `DefaultTaskMentionCandidatesResolver`: assignable users, else creator and members).
- **FR-IMPORT-007** (1.18): the bundle's own CSV / JSON format (`TaskBoardCsvImporter`, `TaskBoardJsonImporter`, `TaskBoardRowMapper`) and importing a file as subtasks of a task, with their dependencies (editors only).
- **FR-TEXT-001** (1.19): comments and plain-text descriptions render through `TaskTextRendererInterface` (default `PlainTaskTextRenderer`: escaped text with line breaks); hosts alias it to their own renderer and own its output.
- **FR-NAV-001** (1.20): previous / next task in the board or list order and among the parent's subtasks (`TaskNavigator`, `TaskNavigation`, `TaskPosition`).
- **FR-DUR-001** (1.20): duration estimates entered and shown as "1d 2h 30m" (`MinutesToDurationTransformer`, `nowo_task_board_duration`).
- **FR-PERF-001** (1.21): board, list, Gantt and task pages load at most `board.max_tasks` tasks (members fetched with them), print "Showing N of M tasks" when capped, and the task page fetches its relations in a fixed number of queries (`BoundedTaskRepositoryInterface`, `TaskWindow`).
- **FR-OBS-001** (1.21): writes, refused CSRF tokens and imports are logged through the injected `LoggerInterface` with ids and counts only (no personal data).
- **FR-CLOCK-001** (1.21): time-dependent services take `ClockInterface` (`TaskGanttBuilder`, the controller's default time-entry day).

### Provider sync 1.27.0 (older sync behaviour: `docs/sync.md`)

- **FR-SYNC-PEOPLE-001** (1.27): People page and step of a connection: every remote person with a host-user select fed by the host's candidates, pre-filled by e-mail then name, saved only by a manager (`canManageBoardConnection` on every board of the directory); a saved change re-applies to imported tasks within a time budget and resumes after runs; `PeopleMappingChangedEvent`.
- **FR-SYNC-FIELD-001** (1.27): typed custom fields per board and values per task, read-only, in the task panel and the list search; unknown types and misfits stay as text; `sync.custom_fields.mode`.
- **FR-SYNC-COMMENT-001** (1.27): threaded replies, files under the comment, action items (assignee, resolved) and remote edit date.
- **FR-SYNC-DETAIL-001** (1.27): custom id (searchable), points, done / closed dates (completion date), time flags, location, estimates per assignee, recurrence and time in status (bounded by `sync.status_history.max_calls_per_run`), read-only in `task_board_sync_items.remote_meta`; linked tasks as `related` relations; archived tasks imported archived (`sync.import_archived`).
- **FR-SYNC-PRIVACY-001** (1.27): remote people in read-only JSON are references (`PersonToken`), never names or e-mails; `anonymise()` is enough to remove a name from every view.
- **FR-SYNC-PRIVACY-002** (1.27): `sync.custom_fields.exclude_types` (default none) and `SyncFieldValueEraser` for erasure and access of field values; files of comments are tracked, so erasure names them.
- **FR-SYNC-REPORT-001** (1.27): a per-key completeness report after each run (`FieldCoverageProviderInterface`), covering every task read, at most 200 keys per run; what could not be read is shown as *Not read* or *Unavailable*, never as imported.
- **FR-SYNC-BUDGET-001** (1.27): reply requests (`sync.comments.max_reply_calls_per_run`), task details (`sync.watchers.max_detail_calls_per_run`) and time in status are bounded per run; a failed page defers every task not finished.
- **FR-SYNC-VIEW-001** (1.27): the list reads custom fields and custom ids only for the rows drawn, never `remote_meta`.
- **FR-SYNC-TIME-001** (owner rule): deleting a task, a board or a user keeps all tracked time (manual and imported), detached, with the user's name until it is forgotten; a sync never deletes it; a manual entry is voided (since 3.9.0 never removed, FR-TIME-003) only by its author or a board manager, and never once its person was deleted; imported time is deleted only by an explicit manager action in TimeTrack.

### Import

- **FR-IMPORT-001**: `TaskImportOrchestrator` coordinates source detection and persistence.
- **FR-IMPORT-002**: Importer interfaces and `TaskImportSource` enum.
- **FR-IMPORT-003**: `NullTaskImportUserResolver` default.
- **FR-IMPORT-004**: CSV/delimited parsers and field mapper.
- **FR-IMPORT-005**: ClickUp, Jira, Trello importers.
- **FR-IMPORT-006**: Import result DTOs.
- **FR-IMPORT-008** (1.22): every import is an idempotent upsert for every source. A row is matched on (import scope,
  source id) stored on the task link (`task_board_task_links.import_source` + `external_id`); the scope is the tool
  (`clickup`, `jira`, `trello`; CSV and JSON of one tool share it) or, for the bundle's own format, `taskboard` /
  `taskboard@<task id>` (file-local ids). A match is updated (`ImportedTaskUpdater`: the source wins for every field it
  has a value for, empty fields keep the application's value; parents follow the source's parent row; dependencies are
  only added), anything else is created. Importing the same file twice changes nothing and `TaskImportResult` reports
  created / updated / unchanged / skipped.
- **FR-IMPORT-009** (1.22): rows without an id are matched by a deterministic fingerprint (scope, parent, normalized
  title, source creation date; the n-th identical row gets `-n`) and the import warns that they are.
- **FR-IMPORT-010** (1.22): cross-board rule (board imports) — a source id already imported into another board of the same tenant
  (`TaskImportLinkLookupInterface`, `DoctrineTaskImportLinkLookup`) is skipped with a warning, never moved or copied;
  fingerprint rows of those tools follow the same rule; the own format is board- / task-local.
- **FR-IMPORT-011** (1.22): only links an import wrote (`import_source`) are matched; the link form cannot change an
  import link's external id; pre-1.22 links need the documented one-off backfill.
- **FR-IMPORT-012** (1.22): ClickUp CSV / JSON map start date, creation date (the start of a new task without a start
  date, on create only), dependencies (Dependencies / Waiting On →
  blocked by, Blocking → blocks; API `dependencies`) and assignees by name; Jira CSV maps start date, Created, "Blocks"
  issue links and names; Trello maps `start` and members; names resolve through `TaskAssigneeProviderInterface` by
  display name when exactly one user matches (`ImportAssigneeResolver`), else a warning. Dates read millisecond and
  second timestamps, ISO, day-first / month-first numeric and ClickUp / Jira text formats deterministically; CSV cells
  may span lines, a BOM is dropped and repeated headers join their values.
- **FR-IMPORT-013** (1.22): `TaskImportOptions::$skipExisting`, `TaskImportFormData::$skipExisting` and the command's
  `--force` are deprecated and ignored; the import form has no "skip existing" checkbox.
- **FR-IMPORT-014** (1.22, audit DL): an import updates, moves, re-assigns or links only tasks the actor may edit
  (`TaskBoardResourceAccessChecker::canEditTask()`); others are skipped and counted without titles. An import into a
  task uses scope `<provider>@<task id>` for every source. Warnings name no other board and no stored title; e-mail
  assignees respect `canBeAssigned()`.
- **FR-IMPORT-015** (1.22, audit DL): `import.max_rows` / `import.max_cell_length` limits, linear de-duplication,
  iterative row ordering, exact ancestor check on moves, dates bounded to 1970-2200.
- **FR-CLI-001**: `nowo:task-board:import` console command.

### HTTP UI

- **FR-CTRL-001**: `TaskBoardManageController` — all manage actions (board, list, gantt, task CRUD, import UI).
- **FR-FORM-001**: Symfony form types for board, column, task, import, link, member, priority, list filters, column sets, dependencies, time entries and comments (FormKit profile `task_board`).
- **FR-FORM-002**: `CsrfActionType` — root-less CSRF-only form of the bare POST actions (REQ-TWIG-005).
- **FR-TPL-001**: Twig layout, manage pages, modals, partials (44 templates).
- **FR-I18N-001**: Translation catalogs (`de`, `en`, `es`, `fr`, `it`, `nl`, `pt`).

### Frontend (Stimulus + Vite)

- **FR-UI-001**: `task-board.ts` entry registers controllers and loads CSS.
- **FR-UI-002**: `board-controller` — kanban drag-and-drop.
- **FR-UI-003**: `gantt-controller` — timeline interactions.
- **FR-UI-004**: `list-filter-controller` + `list-filter-utils` — table filtering.
- **FR-UI-005**: `subtask-tree-controller` — nested task tree.
- **FR-UI-006**: `task-status-controller` — inline status updates.
- **FR-UI-007**: Modal controllers (add/edit column/task, links, members, priority).
- **FR-UI-008**: Remaining Stimulus controllers and helpers wired by manage templates (activity filter, mentions, pickers, option filters, task navigation keys, time utilities, CSS variables, storage).
- **FR-UI-010**: `task-board.css` styles.
- **FR-LEGACY-001**: Published `Resources/public/js|css` fallbacks.

### TimeTrack bridge

- **FR-BRIDGE-001**: `TaskBoardTaskProvider`, `TaskBoardTeamContextProvider` implement TimeTrack integration interfaces.
- **FR-BRIDGE-002**: `TimeSpentAggregatorListener` aggregates elapsed time onto tasks.
- **FR-SUP-001**: `SlugGenerator`, `UserIdResolver`, `GitLabMergeRequestLinkParser`.

---

### Additions 1.23–2.20

- **FR-API-001**: Task API v2 (spec 213, 2.2+): ClickUp-compatible REST endpoints (`Api/Controller`, `Api/Operation`, `Api/Serializer`, `Api/Value`, `Api/Repository`) behind bearer-token principals and capabilities (`Api/*` value types); thin controllers, one operation per request, bounded queries.
- **FR-API-002**: API security and idempotency: `TaskApiGuard` checks every id-based target per request, `TaskApiRequestListener` resolves the principal, `Idempotency-Key` writes are kept 24 h (`TaskApiIdempotencyRecord`, `DoctrineTaskApiIdempotencyStore`, `TaskApiIdempotencyListener`, purge command); `TaskConstraints` holds the write rules; `JsonTextFunction` DQL helper.
- **FR-API-003**: API host hooks (`Api/Hook`): deny-by-default attachments, plan gate, comment edit policy and other host decisions, each with a safe default implementation.
- **FR-SYNC-010**: Provider sync (1.23+): `TaskBoardConnection` links a board to one remote list; `Sync/Provider` adapters (ClickUp, in-memory test provider) read through `ProviderHttpClient` (fixed base URI, timeouts, retries via `SleeperInterface`); `Sync/Entity`, `Sync/Repository`, `Sync/Dto`, `Sync/Event`, `Sync/Exception` (fixed English messages, no provider payload) and `TaskBoardSyncCommand` run resumable slices.
- **FR-SYNC-011**: Sync host hooks (`Sync/Hook`) and people directory (`Sync/People`, `Sync/View`): person resolution, attribution-only mode, mapping decisions, legacy-author migration and view models of remote people.
- **FR-SYNC-012**: Sync content safety: `RemoteContentSanitizer` stores provider text as safe Markdown; `Sync/File` downloads attachments only from allow-listed hosts with size / type checks and SSRF guards.
- **FR-SYNC-013**: Sync status, checklists and tracked time: `Sync/Status` maps remote statuses to columns and cleans unmatched columns after the first import; `SyncChecklistWriter` keeps ClickUp checklists as subtasks; `Sync/Time` hands read-only time entries to the host by window.
- **FR-SYNC-014**: ClickUp OAuth connection (3.1.0, design CLICKUP_IMPORT CU-1): `Sync/OAuth/ClickUpOAuthClient` (consent URL, code exchange by POST with the secret in the body, `/user` + `/team` identity) is stateless and host-driven (no bundle route, no stored token or client secret); `OAuthState` is single use and compared in constant time; `OAuthGrant` is redacted and not serializable (optional expiry / refresh fields, unused); `ProviderCredential` `scheme` (`CredentialScheme`: `personal` raw header, `oauth` Bearer, anything else refused); the ClickUp adapter only sends GET; `OAuthConnectionStartInterface` (optional on the credential source) puts *Connect with ClickUp* on the connection page.
- **FR-SYNC-015**: ClickUp import plans (3.2.0, design CLICKUP_IMPORT CU-2): `Sync/Plan` (`ImportPlanService` wizard steps with a version compare-and-set, `ImportPlanPreviewer` dry run from the provider with a duration estimate, `ImportPlanRunner` resumable slices with a claim, heartbeat and per-workspace lock key, inline and optional Messenger runners), tables `task_board_sync_import_plans` / `_items`, the guided import pages (`TaskSyncImportPlanController`, no-JS steps), one people directory per tenant and workspace, re-import modes update / add new only (`SyncOptions::$createOnly`), per-field exclusion, tenant action `import_plan` (`TenantAccessCheckEvent`, deny by default), tenant connections (`TenantCredentialSourceInterface`), retention `keep_days`, and the shared per-token budget `ProviderRateBudget`.
- **FR-PORT-001**: Framework-free host ports (REQ-ARCH-001, 2.15+): `Port/*` gates call the host twins (`*Interface` VO-typed successors under `Assignee`, `Comment`, `History`, `Import`, `Move`, `Tenancy`, `View`, `User`), wired by `TaskBoardPortsPass`; `TaskBoardUsers` / `TaskBoardUserDirectoryInterface` / `TaskBoardUserRefType` reference host users by id when `database.user_reference: id`.
- **FR-ORM-010**: Persistence options: XML mapping alternative for every entity (`Resources/config/doctrine-xml`), optional private entity manager (`PrivateEntityManagerPass`, `PrivateEntityManagerReferencesPass`), `Doctrine/*` helpers (key collation for REQ-SEC-006, lock-conflict detection, manager lookup), repositories that see archived tasks and slug uniqueness checks.
- **FR-EVT-010**: Domain events with ids only (`Event/*`, 2.10+): task lifecycle, column and dependency events dispatched after commit so hosts can react without entities.
- **FR-NUM-001**: Task numbers (spec 214, `task_numbers.enabled`): `TaskNumberCounter` / `TaskNumberEntry` ledger per scope, listener numbering on persist, aliases resolved by `TaskNumberLedger`, backfill service and command.
- **FR-CAL-001**: Calendar (spec 214, 2.1+ / 2.14): calendar modes, week chips and host day annotations (`Calendar/*`, `CalendarMode`).
- **FR-REC-001**: Recurring tasks (spec 215, `recurrence.enabled`): `TaskRecurrence` / `TaskOccurrence`, a pure date planner, the series manager and the board-move listener.
- **FR-MOVE-001**: Move and duplicate (specs 215/217): `TaskCopier` with `TaskCopyOptions`, column rules, target boards (`Move/*`), `TaskCopyController`.
- **FR-MULTI-001**: Multi-board list and export (2.13, `multi_board.enabled`): bounded per-board queries, read checks, CSV / streamed XLSX export (`MultiBoard/*`, `TaskBoardMultiBoardController`); since 3.29 the task tree (`MultiBoardTaskHierarchyInterface`: `topLevelOnly` rows with context parents, `children()`, `labels()`, sorts `column_type` / `assignee`, `<PREFIX>-<n>` search) in a fixed number of queries; since 3.30 `childrenPage()` (`capped`), `partial` for matches deeper than the tree and the board list bound a fixed number of times per query (cross-board parents read once).
- **FR-FIELD-001**: Native custom fields (2.19, FR-028): `TaskCustomField` / `TaskCustomFieldValue`, filter conditions with operators, form rows and list columns (`Field/*`, `CustomFieldOperator`).
- **FR-FIELD-002**: Native custom fields from the ClickUp import and the board's Custom fields page (3.3.0, design CLICKUP_IMPORT CU-3): Fields step choices synced / excluded / native (create or an existing field of the type), `SyncNativeFieldWriter` (provenance marker `source_ref` unique per board, provider option map `source_options`, re-import rule without overwrite: a value changed here wins and is noted as a conflict, an empty provider value clears nothing; since the audit ZCF the restructure right for any definition change, tombstones of deleted imported fields, and a synced fallback for fields that cannot land), the definition `version` compare-and-set under the row lock (REQ-RUNTIME-003), `TaskCustomFieldController` / `TaskCustomFieldDefinitionFormType` (list, add, edit, delete under the restructure policy, `web_ui.custom_fields_page`), `TaskCustomFieldPersonalData` (access and erasure of native values), opt-in search of native text values (`search_kit.custom_fields`) and the multi-board export's Custom fields column.
- **FR-FOLDER-001**: Board folders and shared status sets (2.19, FR-031/FR-034): `TaskBoardFolder`, `Folder/*`, `Configuration/*` column specs applied by `BoardColumnsApplier` without stranding tasks, `ColumnType`, restructure policy.
- **FR-TPL-002**: Task templates (2.16, FR-061, `task_templates.enabled`): `TaskTemplate` entity, manager, data and permission port (`Template/*`).
- **FR-TRANS-001**: Column transition policies (2.16, FR-014/015): `ColumnTransitionPolicyInterface` with allow-all default and opt-in humans-only policy; refusals carry codes (`Transition/*`, `ValueObject/ColumnTransition*`).
- **FR-SEARCH-001**: Task text search (2.16, FR-026): `TaskTextSearchInterface`, Doctrine default search and optional FULLTEXT metadata (`Search/*`).
- **FR-TREE-002**: Task tree (2.20, T004): reparent port and domain service with bounded walks and `max_subtask_depth` (`Tree/*`, `DoctrineOrmTaskTreeStore`).
- **FR-MEMBER-001**: Members, avatars and provenance (1.23-2.18): avatar URL policy and resolver port (`Avatar/*`), member badges (`Member/*`), write provenance channel (`Provenance/*`).
- **FR-BOARD-010**: Board creation scope and icons (spec 211, 2.9): scope steps and fields from the host (`Board/*`), board / column icons and default icon filler (`Support/*`, `DefaultColumnIconFiller`, apply-icons command).
- **FR-SVC-010**: Supporting services and DTOs of 1.23-2.20: column manager port, period lock defaults, eraser with signed cursor (`Dto/Erase*`, `EraseCursorSigner`), TimeTrack bridges (`Bridge/TimeTrack`), import helpers (`Import/*`), exceptions, view resolvers and UiKit page plumbing (`TaskBoardPages`).
- **FR-WORKER-002**: Request boundary for kept-alive kernels (REQ-RUNTIME-002): `TaskBoardRequestBoundarySubscriber` + `UnitOfWorkFrames` empty request memos at every unit-of-work boundary.
- **FR-UI-020**: Manage UI templates of 1.23-2.20 (`Resources/views/manage/*`: board create steps, lists, connection dialogs, calendar, multi-board, templates, custom fields) on the UiKit page contract.
- **FR-ASSET-010**: TypeScript sources and co-located Vitest tests added in 1.23-2.20 (`Resources/assets/src/*`: board create steps, openers, confirm dialogs, anchors and other Stimulus controllers).
- **FR-DI-010**: Optional service files per feature (`services_api.yaml`, `services_multi_board.yaml`, `services_numbers.yaml`, `services_recurrence.yaml`, `services_sync.yaml`, `services_templates.yaml`), loaded only when the feature is enabled.

### Additions 2.21-2.30

- **FR-LOCK-001** (2.21, Beacon spec 239 block B, FR-013): `Service\OrderedRowLockInterface` / `Repository\DoctrineOrmOrderedRowLock` fix the lock order of multi-row writes: columns before tasks, ascending id order, ids only (`SELECT ... WHERE id IN (...) ORDER BY id FOR UPDATE`) inside one transaction, so racing writers never wait on a row the other holds.
- **FR-MENU-001** (2.22, context menus): `Menu\TaskMenu`, `TaskMenuBuilder`, `TaskMenuContext`, `TaskMenuOperation` and `Twig\TaskMenuTwigExtension` print only the entries the signed-in user may use on cards, list rows and column headers (templates `_task_menu`, `_task_menu_shared`, `_column_menu`; `task-menu-shared.ts` prints the Status, Priority and Due date lists once per page, `column-collapse.ts` folds columns in this browser only); `Controller\TaskMenuController` re-checks every write on the server through the services the pages use; `Text\ReservedAttributeStripper` removes UiKit's context-menu attributes and card marker from user HTML; `_focus_mode_toggle` adds UiKit's shell focus mode toggle; "Start timer" goes through `Menu\TaskTimerStarterInterface` / `TaskTimerStart` (`Bridge\TimeTrack\TimeTrackTaskTimerStarter`, a running timer is never replaced).
- **FR-API-004** (2.22, owner decision, transaction-doctrine 1.3, audit SU-L1): Task API lock-conflict answers: `Api\Security\TaskApiConflictResponseFormatter` (`{"err", "ECODE": "CONFLICT_001"}` with `Retry-After`, or `CONFLICT_002` without it when part of the work committed), `TaskApiCommitWatermark` (whether the request already committed), `TaskApiActors` (the principal's user as the bundle's manager manages it now, replay safe) and `Doctrine\LockConflictChain` (reads a failure's previous chain for a retryable database lock conflict).
- **FR-QUEST-001** (2.23, Beacon spec 242, `task_questions.enabled`): questions on tasks: entities `Question\Entity\TaskQuestion`, `TaskQuestionOption` (0 or 2-4, one recommended, immutable once asked), `TaskQuestionRecipient` (opaque subject id compared byte for byte) and `TaskQuestionAnswer` (+ XML mappings under `doctrine-xml/question/`); `TaskQuestionManager` asks, answers, withdraws and records where a decision was published (inputs `TaskQuestionInput`, `TaskQuestionOptionInput`, `TaskQuestionAnswerInput`; refusals `TaskQuestionRefusedException`, stale version `TaskQuestionConflictException`; states `TaskQuestionState`, `TaskQuestionChoiceMode`; `TaskQuestionPublication`); `TaskQuestionQuery` and `TaskQuestionView` for the pages; framework-free `TaskQuestionSnapshot` / `OptionSnapshot` / `RecipientSnapshot` / `AnswerSnapshot`; host ports `TaskQuestionRecipientResolverInterface` (default `DefaultTaskQuestionRecipientResolver`), `TaskQuestionExternalAnswerInterface` and `TaskQuestionDecisionPublisherInterface`; events `AbstractTaskQuestionEvent`, `TaskQuestionAskedEvent`, `TaskQuestionAnsweredEvent`, `TaskQuestionWithdrawnEvent` after commit with ids and snapshots only; `services_questions.yaml` loaded only when enabled.
- **FR-QUEST-002** (2.23): question UI: `Controller\TaskQuestionController` (ask, answer, withdraw, publish decision, *My open questions*), forms `TaskQuestionFormType` / `TaskQuestionAnswerFormType` / `TaskQuestionWithdrawFormType` with DTOs `TaskQuestionFormData` / `TaskQuestionAnswerFormData` / `TaskQuestionWithdrawFormData`, templates `_task_questions_section`, `_task_question_card`, `_my_questions`, `_my_question_row`, `my_questions` (Markdown context through the host text renderer and the reserved-attribute stripper), `task-questions.ts` (opens the ask disclosure, "Waiting for answer" filter); API routes `Api\Controller\TaskApiQuestionController` and `Api\Operation\TaskApiQuestionOperations` (not in ClickUp's API), every call through `TaskApiGuard`.
- **FR-CAL-002** (2.24): calendar event sources: `Calendar\CalendarEventSourceInterface` (tag `nowo_task_board.calendar_event_source`), `CalendarEvent`, `CalendarEventRange`, `CalendarEventCollector` (keeps only safe events: overlapping the page, viewer's tenant byte for byte, one per source and id, at most `calendar.events.max_per_source`), optional `CalendarEventReschedulerInterface` with `CalendarEventReschedule`, `CalendarEventRescheduleResult` / `Status` and `CalendarEventShown` (audit UW-TB-1, only compared with what the source returns again), drag or Move dialog (`Form\CalendarEventMoveFormType`, `_calendar_event`, `_calendar_events`, `_calendar_event_move_dialog`, `Dto\TaskCalendarEventEntry`).
- **FR-SRCH-010** (2.25, 2.26): header search: `Search\Header\BoardHeaderSearch` / `TaskHeaderSearch` over `SearchBoardScope` / `SearchableBoards` / `SearchableBoard` (boards the viewer may open within the host scope, `Event\SearchScopeEvent`, `Security\BoardViewReach`), `SearchViewer` / `SearchViewers`, `SearchTenants` (audit VL-3), `SearchText` (words escaped for `LIKE ... ESCAPE '!'`), `TaskReference` (`#123`, `DEV-123`, external id), `TaskTextMatch` / `TaskTextMatchFunction` (`NOWO_TB_FULLTEXT`), `TaskSearchExtras` (assignees in one query), `SearchHit` / `SearchHits` / `SearchHitMapper` (plain text only); SearchKit groups `tasks` and `boards` in `Bridge\SearchKit\TaskBoardSearchDefinition`, `TaskSearchDefinition`, `BoardSearchDefinition`.
- **FR-ORM-011** (2.27, 2.28, 2.29; `RolledBackHostRows` and `TaskBoardHostFlushProbe` removed in 3.0): `Doctrine\RolledBackHostRows` (audit WA-2: application rows written inside a deliberately rolled-back transaction are detached), `Doctrine\TaskBoardHostFlushProbe` (migration list of a host without the private manager, registered only in that mode) and `Doctrine\HostCommitEventRelay` (opt-in `events.after_host_commit: true`, REQ-ARCH-001 rule 7: change events after the application's commit).
- **FR-TT-001** (2.28, REQ-ARCH-001 rule 3): TimeTrack framework-free directories `Bridge\TimeTrack\TaskBoardTaskDirectory` and `TaskBoardTeamDirectory` (same answers as the task provider and team context provider, keyed by TimeTrack's user reference) and `TimeTrackScopeKeys` (the tenant scope of a task through whichever scope port TimeTrack serves).
- **FR-ID-001** (2.29, DDD-host checklist B1/B7/B8): id-based host ports: `ValueObject\UserRef`; `Service\TaskCommandsInterface` / `TaskCommands` (user looked up again by id, resources by exact id, the page's access rule, one write unit, events held until commit, optimistic `$expectedRevision` refusing with `Exception\TaskChangedException`; refusals `TaskBoardAccessDeniedException` (one answer for unknown user, missing or forbidden) and `TaskBoardQuotaRefusedException`); `TaskBoardAccessInterface` / `TaskBoardIdAccessChecker` (same checkers as the pages); `TaskBoardQueryInterface` / `TaskBoardQuery` with `Dto\BoardCriteria`, `TaskCriteria`, `Enum\TaskSort` (ending on the task id), `View\BoardPage`, `TaskPage`, `BoardView`, `TaskView` and `View\Views` (no entity, collection or user object); `TaskFlowStatsInterface` / `TaskFlowStats` with `View\TaskFlowDay`, `TaskCompletionSample`, `TaskColumnEntry` (keyset batches, system read); `User\TaskBoardUserLocator` (exact id) and `Security\UserRoleCheck` / `RoleHolderUser` (role rules for a user that is not the signed-in one); all stateless.

### Additions 2.31–3.0

- **FR-LOCK-002** (2.31, REQ-RUNTIME-003): the task edit form never overwrites a save made meanwhile: `Service\TaskRevisionLockInterface` reads the task's row under lock and `Support\TaskContentDigest` compares what the form showed with what is stored.
- **FR-QUEST-003** (2.32): `Question\TaskQuestionCountsInterface` (`countToAnswer()`), a cheap to-answer badge count.
- **FR-ASSET-011** (2.32, REQ-ASSETS-005): `Resources/assets/src/logger.ts` prints the "script loaded" console line with the build date (quiet switch `data-nowo-console="quiet"`).
- **FR-VAL-001** (2.31): import and link constraint messages in the `validators` translation domain (`Resources/translations/validators.*.yaml`, seven locales).
- **FR-UI-021** (2.31, owner rule 2026-11-23): task dialogs load on demand: `manage/dialog/page`, `fragment` and `_cancel`, and the time, dependency and question dialogs.
- **FR-ARCH-301** (3.0, REQ-ARCH-001 rule 3): the 22 entity-typed host interfaces are no longer public: they live as `@internal` seams under `Port/Internal/` implemented only by bundle classes, hosts implement the framework-free twins, and `DependencyInjection\Compiler\RemovedPortsPass` fails the build with the twin to use when an application still aliases, decorates or implements a removed id.
- **FR-ARCH-302** (3.0, REQ-ARCH-001 rule 6): the private entity manager is the only mode; write services re-read rows the application's manager holds (`TaskBoardEntityManager::attach()`); with TimeTrack 2.0, `DependencyInjection\Compiler\TimeTrackScopePortPass` fails the build when TimeTrack's scope slot exists but `TimesheetScopePolicyInterface` does not.

### Additions 3.4.0

- **FR-TRASH-001** (3.15.0, Beacon spec 274 block A, `trash.enabled`): *Delete* moves boards, a board's tasks (*Empty
  board*) and tasks with their live subtasks to the trash as one batch (`TaskBoardTrashInterface`, table
  `task_board_trash`) on the web, the Task API and the operations; every read leaves trashed rows out; restore (first
  column / top level fall-backs, `RESTORE_CHECK`), purge through the eraser in signed slices (time detached, never deleted;
  people only, `trash.purge_permission`), retention per tenant (`trash.retention_resolver`,
  `nowo:task-board:trash:purge`), `TRASHED` / `RESTORED` / `PURGED` events, the trash page and the *In the trash* page.
  Concurrency (audit ZHF): each purge slice re-reads the batch row FOR UPDATE under the board lock (a batch restored or
  purged meanwhile stops the purge, no `PURGED`), the whole-board cursor is signed for its batch, a task batch is
  restored only onto a live board and only on the batch's board, a move leaves trashed subtasks on the source board, a
  re-import never matches a task in the trash. Audit ZHJ: a move or restructure locks the source and target board rows
  by id before the task rows (also without the trash) and is stale when a task, subtask or board went to the trash since
  its plan; moving tasks to the trash reads the tree under the board lock and flags only that board's rows; a restore
  that finds nothing on its board is refused.
- **FR-BOARD-MANAGE-001** (3.11.0, Beacon request 2026-12-01): *Edit board* (`board_settings`: name, icon,
  description, slug under Advanced; `TaskBoardSettingsEditor` on the write-locked row with the dialog's
  `BoardSettingsDigest`, 409 when changed meanwhile, a tenant's taken slug 422) and *Delete board* (`board_delete`: the
  typed name, CSRF, a provider-linked board refused, `BOARD_DELETE_CHECK` warnings / refusal, one eraser slice then
  `TaskBoardDeleteContinuationInterface`, default `TerminateTaskBoardDeleteContinuation` at `kernel.terminate`) as
  on-demand dialogs and full pages, offered in the board headers and the board lists' rows to whoever
  `canManageBoard()` allows (404 / 403 otherwise).
- **FR-BOARD-MANAGE-002** (3.11.0): the quick add of a column takes one task per line (at most 50, one quota check,
  IME-safe Enter, focus back on the same column), and the add task dialog chooses a parent among the board's active
  tasks.
- **FR-CLIENT-008** (3.11.1, Beacon Desktop, CLIENTS 2026-12-01): `GET tasks/{id}/questions/recipients` lists the
  people the caller may ask as `{subjectId: "user:<public id>", label, user?}` (404 off / hidden, 403 may not ask);
  `POST tasks/{id}/questions` translates `user:<public id>` through `TaskApiUsersInterface` and the resolver's
  `subjectIdsOf()` (unknown or non-candidate: `422 invalid_recipient`, nothing stored; the resolver's own id still
  accepted); question rows name people by public id only (`TaskClientQuestionPeople`).
- **FR-CLIENT-007** (3.11.0, audits ZGI-L1, ZGI-I1 – I3): realtime rows per type, task and board; a deleted task keeps
  only its `task.deleted` row; a failed Messenger message publishes its changes with `events.after_host_commit`.
- **FR-CLIENT-003** (3.10.0, Beacon spec 267 block C, contract C-3): `GET realtime` over `TaskClientRealtimeInterface`
  (`client_api.realtime`), topic `/nowo-task-board/users/<public id>`, the host's JWT checked claim by claim (exactly one
  topic, no publish, at most 900 s, signed, `https://` hub; else `500`); root key `change_publisher`:
  `TaskBoardChangeCollector` publishes `TaskBoardChange {type, taskId, boardId, at}` (ids only) after the unit of work in
  batches of 500, never failing the request.
- **FR-CLIENT-004** (3.10.0, block D, contract C-5): `GET tasks/{id}/files/{fileId}` over
  `TaskClientFileUrlResolverInterface` after the task check; `https://`, at most 300 s; one `404` otherwise.
- **FR-CLIENT-005** (3.10.0, block B, contract C-7): per-kind budgets (`TaskApiKindRateLimiterInterface`: write, create,
  comment, search, file, preview, heartbeat; `TaskClientApiListener::ROUTE_BUDGET` for host routes), `429 rate_limited`
  with `request_id` and `Retry-After`; the Task API spends write, create, comment; `request_id` on every client API error.
- **FR-CLIENT-006** (3.10.0, block E, contract C-6): comments, ask and answer from the client; a refused `source` is
  `403 source_forbidden` (was `422 source_not_visible`), nothing created.
- **FR-API-HUMANS-002** (3.10.0, Beacon request 2026-12-01): `api.machine_may_tighten_humans_only` (default true): `api`
  / `mcp` may raise a *humans only* gate, never lower it; `API_WRITE.changedFields` names `humans_only`.
- **FR-CLIENT-002** (3.9.0): host routes under `<client_api.prefix>/v1` that set `TaskClientApiListener::ROUTE_SCOPE`
  get the client API's checks; the bundle routes no `notifications/…` path (docs/CLIENT-API.md).
- **FR-CLIENT-001** (3.4.0, Beacon Desktop BD-3b, `BEACON_DESKTOP_TASKS.md`): the client API v1 at `<client_api.prefix>/v1`, a stateless facade over the Task API's guard, operations, audit and idempotency store — ports `TaskClientPrincipalResolverInterface`, `TaskClientContextPolicyInterface` (required), `TaskClientReferenceResolverInterface`, `TaskClientFileResolverInterface`, `TaskClientSourceLinkInterface`, `TaskObjectLinkVisibilityInterface` (optional, deny by default); the stateless authenticator `nowo_task_board.client_api.authenticator`; scopes `task-board:read` (level Read) and `task-board:write` (level Tasks), channel `app` (`ColumnTransitionVia::APP`, a person for *humans only*); read routes me, my-tasks, boards, board, board tasks, task, subtasks, comments, questions, waiting questions, people, changes; core writes create, patch, move, members, checklist items, with `If-Match` required (428 / 409) and `Idempotency-Key` required on creates; tokens/1 text with per-reader references and images (R2); `TaskClientApiDeniedEvent`; OpenAPI 3.1 `docs/openapi/task-board-client-v1.yaml`; worker test (REQ-RUNTIME-002) and two-connection race tests (REQ-RUNTIME-003). Since 3.30.0 the task detail carries `descriptionSource` (raw Markdown for an editor with the write level, else null) and `me.features.descriptionSource`.
- **FR-PD-001** (3.4.0, Beacon WORKLIST): `TaskBoardPersonalDataExporterInterface`, one export section per account-erasure step (`ERASURE_SECTIONS` pinned against `TaskSyncPeopleReassigner::ERASURE_STEPS` and `TaskRecurrenceManager::forgetAuthor()`), ids and metadata only, never a secret or token; UserKit's `task_board` section when UserKit is installed (`personal_data.user_kit`).
- **FR-SYNC-016** (3.4.0, Beacon spec 208 E): "Forget this person" on the People page (`sync.people_forget`): `SyncPersonForgetCheckEvent` (deny by default), CSRF POST behind a UiKit confirm dialog, `TaskSyncPeopleDirectoryService::anonymise()` in a short locked transaction (directory, then person), idempotent, audited by id.
- **FR-SYNC-018** (3.12.0, Beacon spec 195 T012, request 2026-12-01, D-20261130-24): Jira Cloud provider `Sync/Provider/Jira/JiraTaskProvider` (id `jira`, opt-in `sync.providers.jira`), on the ClickUp contract (`TaskProviderInterface` + people, time entries (worklogs), sources, detail (watchers), task types, workspace scope, field coverage, API gaps); `CredentialScheme::Basic` with options `site` and `email` (`email` redacted in `__debugInfo()`), `JiraAuthorization` site guard `^https://[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.atlassian\.net$` (`unsafe_url`), Basic header to the site only, GET only, no redirects; `JiraAdfRenderer` ADF → escaped Markdown (allow-list, depth / node budgets); `JiraIssueMapper`; bounded `nextPageToken` / `startAt` paging; optional `AttachmentUrlResolverInterface` + `ProviderHttpClient::redirectLocation()` (the credential reads the media redirect; the fetcher downloads without it, hosts `*.atlassian.net`, `api.media.atlassian.com`); `InMemoryTaskProvider::jira()` for e2e; import scope per site `jira:<16 hex of SHA-256(site)>` (audit ZGV-M1: ids repeat across sites; relinks never cross sites; Jira CSV scope `jira` not adopted); stateless (worker mode), no new writes.
- **FR-SYNC-019** (3.18.0, TB-JIRA-OAUTH, Beacon request 2026-12-03): Jira Cloud OAuth 2.0 (3LO) as a second credential scheme of the Jira provider, on the ClickUp OAuth contract (host routes, session state, encrypted store; no bundle route, no stored token or secret). `Sync/OAuth/JiraOAuthClient` (service with `sync.providers.jira.enabled`): `authorizationUrl()` (`https://auth.atlassian.com/authorize`, `audience=api.atlassian.com`, `response_type=code`, `prompt=consent`, read-only `DEFAULT_SCOPES` + `offline_access`, single-use `OAuthState`), `exchange()` / `refresh()` (`POST https://auth.atlassian.com/oauth/token`, JSON body, 10 s, 64 KiB, no redirect; `OAuthGrant` with `expiresAt` and the rotated refresh token), best-effort `revoke()`, `accessibleSites()` / `resolveSite()` (`GET https://api.atlassian.com/oauth/token/accessible-resources`; UUID cloud id, `https://<name>.atlassian.net` URL, a Jira scope; the cloud id comes only from Atlassian's answer for the chosen site, else `oauth_site_not_accessible`), `describe()` (`GET /me` + sites). The adapter takes `oauth` credentials with `site` + `cloud_id` (`CredentialScheme::OPTION_CLOUD_ID`) and calls `https://api.atlassian.com/ex/jira/<cloud id>/rest/...` with `Bearer`; links, workspace and import scope keep naming the site; `basic` unchanged. `OAuthErrorCode` `oauth_refresh_rejected`, `oauth_refresh_failed`, `oauth_site_not_accessible` (7 locales); `OAuthGrant::expiresWithin()`. Interactive calls: one bounded request, no retry or wait (429 = `oauth_rate_limited`); run calls keep `ProviderHttpClient` 429 / `Retry-After` and the per-connection budget. Exceptions carry a code and the HTTP status only. Stateless (worker mode); REQ-RUNTIME-003 refresh race is a documented host duty (lock per connection, re-read, compare-and-swap write of the rotated tokens).
- **FR-SYNC-020** (3.19.0, Beacon spec 195 T012, TB-PROVIDERS block 1): Trello provider `Sync/Provider/Trello/TrelloTaskProvider` (id `trello`, opt-in `sync.providers.trello`), on the ClickUp contract (`TaskProviderInterface` + people, sources, detail, workspace scope, field coverage, API gaps, attachment URL resolver); `CredentialScheme::KeyToken` with option `api_key` (redacted in `__debugInfo()`); `TrelloAuthorization` sends key and token in the `Authorization: OAuth …` header only, never as query parameters (no key or token in addresses, exceptions or logs); constant base `https://api.trello.com/1`, GET only, no redirects; tree workspace → board (`f:<id>`) → list, list = status, checklists → `RemoteChecklist`, uploaded files only, resolved from the card's download path and downloaded without the credential on the host allow-list; bounded paging by card / action id, deletions scan refuses a non-advancing page; import scope `trello` (shared with the Trello JSON import); `InMemoryTaskProvider::trello()` for e2e; stateless (worker mode), no writes.
- **FR-TITLE-001** (3.19.1, TB-NARROW): the title of the task page and panel is a one-row wrapping textarea (`field-sizing: content`, form option `wrap_title`, Stimulus `nowo-task-board-title-field`): Enter saves, an IME-confirming Enter sends nothing, a pasted line break becomes a space; the server flattens it too. Tests: `Resources/assets/src/title-field.test.ts`.
- **FR-WEBURL-001** (3.20.0, 3.20.1): client API v1 `webUrl` on boards, task cards, task detail and comments (a comment's is its task's URL plus `#nowo-task-comment-<id>`), through the host port `ClientApi\Contract\TaskBoardWebUrlResolverInterface` (`client_api.web_url_resolver`; default `NullTaskBoardWebUrlResolver`: the bundle's own board and task pages). Null when the reader may not open the page, when the resolver throws (logged by class name; a throwing users hook gives null, audit ZKQ-L-1) and for any URL that is not a safe `https://` one (no `\`, whitespace, control or format characters, no user info, at most 2048 bytes).
- **FR-HEADER-001** (3.20.0, Beacon spec 284, UiKit 2.84): board pages (board, list, Gantt, calendar) and the task page and panel render the host header actions slot for `Ui\TaskBoardHeaderSubjects::BOARD` / `TASK` (`_header_slot.html.twig`, Twig block `nowo_task_header_actions`); the viewer is the signed-in user and UiKit drops hidden and unsafe actions.
- **FR-INDEX-001** (3.20.0, 3.20.1, Beacon 2026-12-15): the "Your boards" row is the link and carries a muted meta line (open / total tasks, last activity, people) built by `Repository\BoardIndexSummaries` in a fixed number of queries (`View\BoardIndexSummary`); the card header holds the quiet Trash (N) and the primary New board; no trash query when `trash.page` is false or there is no `board_trash` route.
- **FR-VOTE-001** (3.21.0): votes on cards, a board setting (`votes_enabled`, off by default): a button with the count on cards and list rows, one vote per person and card (`TaskVote`, unique (task, user), count read from the rows, a lost race is an idempotent "already voted"), `?sort=votes`, route `nowo_task_board_task_vote` (`POST /tools/task-board/task/{taskId}/vote`, CSRF id `task_board_vote`, `vote=up|down`, JSON answer on request); a board with votes off and a task the person cannot see answer 404; an archived card refuses changes and keeps its votes; voting takes the comment right (`TaskCommentPolicy::canVote()`).
- **FR-VOTE-002** (3.21.0): `TaskVotedEvent` / `TaskUnvotedEvent` (`TaskBoardEvents::TASK_VOTED`, `TASK_UNVOTED`), dispatched after the host commit and only for a real change; the personal-data export has a `votes` section and the erasure and `TaskSyncPeopleReassigner` delete the person's votes.
- **FR-VOTE-003** (3.21.0, 3.22.0): Task API `PUT` / `DELETE /v2/task/{id}/vote`, `votes` / `voted` and `order_by=votes`; client API `PUT` / `DELETE /api/task-board/v1/tasks/{id}/vote` (scope `task-board:write`, idempotent both ways, refusals `404 not_found`, `403 forbidden`, `409 votes_disabled`, `409 task_archived`), boards carry `votesEnabled`, cards and detail carry `permissions.canVote`, `votes` and `voted`, `GET boards/{id}/tasks?sort=votes`; documented in `docs/openapi/task-board-client-v1.yaml`, `docs/CLIENT-API.md` and `docs/USAGE.md`.
- **FR-SRCH-011** (3.25.0, Beacon spec 240 T019): with `search_kit.comments`, the header search and the SearchKit `tasks` group also match the body of a task's comments that are not deleted (`TaskTextMatch`, escaped `LIKE`, or `NOWO_TB_COMMENT_FULLTEXT` / `Search\Header\TaskCommentTextMatchFunction` on the comments' FULLTEXT index with `search.fulltext` and `search.comments`); a comment adds no access rule (same tenants, boards, archive / trash filters and `TASK_ACCESS_CHECK` as the task); a row matched only through a comment carries `SearchHit::$commentId`, a plain-text excerpt of the newest matching comment (`TaskSearchExtras::commentMatches()`, one query per page, `Search\Header\TaskCommentMatch`) and a URL to `#nowo-task-comment-<id>`; SearchKit subtitle "Comment: …" (`task_board.search.comment_excerpt`).
- **FR-MEMBER-002** (3.25.0, Beacon spec 234): member badges on the board cards' assignee chips (primed once for the board), the "Manage people" list, the @mention candidates payload (`badges: [{label, variant, title, icon, class}]`, joined to the task page's one call) and the client API's people (`TaskClientSerializer::primeBadges()`, one call per answer); `MemberBadge::$icon` (Tabler name, allow-listed pattern) and `toArray()`; Twig macro `member_badges(user)`.
- **FR-AUDIT-002** (3.25.0, Beacon spec 235): `changes` before → after in AuditKit `ChangeSet` shape (`Event\TaskChangeMap`): `AbstractTaskEvent::getChanges()` (empty default), `TaskUpdatedEvent`, `TaskMovedEvent`, edited `TaskCommentEvent` (body lengths only), `TaskApiWriteEvent::$changes` for `task.update` / `task.bulk_update`; descriptions, comment bodies and strings over 500 characters only as `{changed: true, from_len, to_len}`.
- **FR-SYNC-017** (3.4.0): `TenantCredentialReturnAwareSourceInterface::tenantCredentialFormUrlWithReturn()`, optional: the import plan's Connect step passes its path (same origin, `OAuthReturnPath::isSafe()`) to the host's token page; `TenantCredentialSourceInterface` unchanged.
- **FR-AUDIT-001** (3.7.0, Beacon spec 235 T003): `Bridge\AuditKit\TaskTimelineSource`, an AuditKit 2.2 timeline source for the changes and comments of one task (subject type `task` only; any other subject gives no entry, so it never reads across tasks or tenants); registered only when AuditKit's `TimelineSourceInterface` exists.
- **FR-SECTION-001** (3.8.0): host sections and tabs of the task page: `templates.task_sections` and tagged `Section\TaskSectionProviderInterface` services (`TaskSection`, `TaskSectionPosition`: `before_time`, `after_subtasks`, `before_relations`, `after_activity`; `templates.task_time_before` is the first `before_time` section), `templates.task_tabs` shown only when a tagged `Section\TaskTabVisibilityInterface` or a `TASK_TAB_CHECK` listener (`Event\TaskTabCheckEvent`) allows it (deny by default); `Section\TaskHostSections` asks nothing unless the viewer may view the task of the request's tenant, ports get the ids-only `TaskSectionViewer`; `Twig\TaskHostSectionsTwigExtension`, templates `_task_host_sections`, `_task_host_section` (a section or tab route that fails is dropped and logged, the page still renders), `_task_tabs`.

- **FR-BOARD-FIT-001** (3.14.0, Beacon request 2026-12-01, TB-FIT): `board.fit_viewport` (default false): the board takes the room left under it in its scroll container (`--nowo-task-board-height`, never below `--nowo-task-board-min-height`), recomputed on window resize and a `ResizeObserver`; the task lists scroll inside the columns (`Resources/assets/src/board-layout.ts`, `FitViewport`).
- **FR-BOARD-PAN-001** (3.14.0, TB-PAN): `board.pan` (default false): a mouse or pen press on the board background pans it after 4 px; cards, draggable and interactive elements are never pan handles; the board is a focusable `role="region"` scroll area (`BoardPan`).
- **FR-BOARD-WIDTH-001** (3.14.0, TB-WIDTH): column width: token `--nowo-task-column-width` (default 280px) and `--nowo-task-column-grow`; the board setting `TaskBoard::getColumnWidth()` (`narrow`, `normal`, `wide` or 224 to 480 px, `Support\BoardColumnWidth`, column `task_board_boards.column_width`) in the settings dialog and the digest, written only when the request carries it; opt-in `board.column_resize` handle (`ColumnResize`, keyboard steps, double click resets) kept per person in local storage or by the host port `View\TaskBoardColumnWidthPreferenceInterface` (`board.column_width_preference`) through the `nowo-task-board:column-width` event.
- **FR-HUMANS-ICON-001** (3.14.0, TB-HUMANS): the humans-only mark of a column is the `user-check` icon (text for screen readers and the `title`), never shrinking the column name.
- **FR-VIA-ICON-001** (3.14.0, TB-VIA-ICON): the write channel of a history row and a comment is an icon from `history.channel_icons` (`Support\ChannelIcons`, `nowo_task_board_channel_icon()`, partial `manage/_via.html.twig`, `data-channel`), its translated name as `title` and hidden text; visible text with `icon_set: none` or `svg_inline`; a channel without an icon gets the generic icon and its text; on `ux_icon` only `tabler:` and `bi:` ids can be drawn.
- **FR-TREE-FOLD-001** (3.16.0, Beacon request TB-GANTT-FOLD 2026-12-02, `web_ui.tree_fold`, default false): in the Gantt and the List a task with subtasks folds them client side: a toggle per parent row (`<button>`, `aria-expanded`, `aria-controls` = its subtask rows, translated label), a spacer on the other rows, the hidden count while folded, *Fold all* / *Unfold all* / *Fold to level N*, ← / → with tree-grid semantics (left to the browser with a modifier or nothing to do); in the List a parent folds only its own group's subtasks; the state per person (opaque HMAC key) and board in `window.NowoTaskBoardFoldStore` or `localStorage` (guarded); `TaskGanttItem::$parentId`; queries unchanged (`tree-fold.ts`, `tree-fold-controller.ts`, `_tree_toggle`, `_tree_fold_toolbar`, `_tree_fold_attrs`).
- **FR-TREE-FOLD-002** (3.16.0, TB-GANTT-FOLD): a Gantt dependency line whose end is folded away attaches to the nearest visible ancestor (`--rolled`: thinner, dotted), lines collapsing onto one row are dropped and equal lines drawn once (a direct line wins); redrawn on every fold and resize, in every scale.
- **FR-SYNC-CREATOR-001** (3.16.0, Beacon spec 208 FR-010 / T009, TB-SYNC-CREATOR, `sync.creator.on_cards` / `sync.creator.on_list`, default false, nothing without sync): the remote creator who is no member here (external, unmatched, mapped without board access; forgotten = *Former <provider> user #n*) on the board cards and as the List's optional *Created by* column (else the host creator), names only; the List's *Created by* filter (`user:<id>` / `person:<id>`, exact match); one query per page for the sync items, creator people and directories and one access decision per person and board, memoised per request and reset at every boundary (`SyncPeopleViewProvider::preloadCreators()`, `externalCreatorsOf()`, `creatorChoices()`, `Sync\View\TaskCreatorChoices`, `_task_creator.html.twig`).
- **FR-SYNC-CREATOR-002** (3.16.0, TB-SYNC-CREATOR): `TaskCriteria::createdBy('person:<id>')` (`PERSON_PREFIX`, `creatorPersonId()`): `TaskBoardQueryInterface::findTasks()` / `countTasks()` return the imported tasks whose remote creator is that person, the id compared byte for byte after the database (REQ-SEC-006); nothing without the sync mapping or for an empty id.
- **FR-DRAWER-STAY-001** (3.16.0, Beacon request TB-DRAWER-STAY 2026-12-02, `web_ui.drawer_stay`, default false): the task panel's links and forms carry `_drawer=1` (`Support\TaskDrawerStay`), passed on to the forms of every dialog they open (people add / remove, priority, import subtasks, log time, void / restore, add / edit / remove link, add dependency, the questions' answer / withdraw / publish); a write that carries it answers the page behind with `nowo_task` / `nowo_task_section`; a 422 is unchanged; the panel loaded with `_drawer=1` shows the write's flash.
- **FR-DRAWER-STAY-002** (3.16.0, TB-DRAWER-STAY): `drawer-stay.ts` keeps a save of a dialog inside (or opened from) a drawer-stay panel in the panel — it cancels UiKit's `nowo-ui:remote-form:saved` when the save goes to this task or the page behind, loads `data-nowo-task-panel-url`, swaps the panel, opens and shows the `data-nowo-task-section` changed and focuses its heading, dispatches `nowo-task-board:drawer-refreshed`; on failure it goes where the dialog would have; a page loaded with `nowo_task` dispatches `nowo-task-board:drawer-reopen` and cleans its address.
- **FR-MODAL-ONLY-001** (3.17.0, Beacon D-20261202-14, TB-MODAL-ONLY, `web_ui.dialog_direct_get`, default true): the form
  pages *Edit board*, *Delete board* / *Move to trash*, *Empty board*, *Import*, *Add / Edit field* and *Delete for good*
  open as UiKit remote dialogs where they are triggered (new: the *Import* opener and dialog shell on the board, the
  field dialog on the *Custom fields* page with a `422` fragment and `204` + `X-Nowo-Redirect` on save); with UiKit the
  extension prepends `nowo_ui_kit.remote_dialog.direct_get.routes` (each route as configured and each tenant copy, the
  2.73 list form) so a direct top-level GET answers `302` to its page with `?_dialog[…]` after the controller's checks
  (a denied person keeps the `404` / `403`); `Sec-Fetch-Site: same-origin` keeps the form page (no JavaScript); CSRF,
  access checks and redirects unchanged; the board skips its default-view redirect while it reopens a dialog.
- **FR-TRASH-002** (3.17.0, TB-TRASH-BATCH): `POST /v2/task/trash` (`task_ids`, 1 – 50, one list) and
  `TaskApiTaskOperations::trashMany()`: every id checked as `DELETE /v2/task/{id}` (exact ids, REQ-SEC-006), any failure
  `409 BULK_001` with the failures by index and nothing moved (`INPUT_002` empty / twice, `BULK_003` over 50, `BULK_004`
  two lists, `TASK_002` a linked task); `TaskBoardTrash::trashTasks()` checks under the board's lock that every task named
  is still live on the board (else `alreadyTrashed`, nothing moved), counts a task named twice once and writes the rows in
  id order, in one transaction (REQ-RUNTIME-003).
- **FR-TRASH-003** (3.17.0, TB-TRASH-BATCH): `TaskBoardTrashPurgedEvent::$attachments` / `EraseProgress::$attachments`
  (`TaskBoardPurgedAttachment`: task id, link id, url, stored reference, name): the attachment links of the slice's tasks
  and, with sync, the stored copies (merged into their link, else on their own); the sync attachment rows are deleted
  with the slice and `TASK_ERASED` carries their references.
- **FR-QUESTION-DECISIONS-001** (3.17.0, Beacon spec 242 T003, FR-008): `TaskQuestionQuery::answeredOnBoards()` — the
  answered questions of the boards given (exact ids, live tasks and boards), newest answer first (answer time, id),
  filters `TaskQuestionDecisionFilter` (answer from / to, task `#N` / `PREFIX-N` or title text, answerer name; LIKE
  wildcards literal), keyset cursor ignored outside the boards, 1 – 500 a page, `TaskQuestionDecisionSnapshot` with the
  task number label and board name.
- **FR-QUESTION-REMIND-001** (3.17.0, Beacon spec 242 T004, FR-005, `task_questions.reminders.enabled`, default false):
  `TaskQuestionQuery::openDueBetween()`; `TaskQuestionReminder::remind()` and `nowo:task-board:questions:remind`
  dispatch `QUESTION_DUE` (`TaskQuestionDueEvent`, `due_soon` / `overdue`) at most once per question, kind and due date
  (marker table `task_board_task_question_reminders`, unique key; the marker is written first, a listener failure is
  logged by class and not retried); the questions already reminded are left out in the query, so `--limit` counts only
  those still to remind (audit ZHX-L1); archived or trashed tasks and boards are skipped; stateless (worker mode).

## Success Criteria

- **SC-001**: **1328/1328** production files (1358 tracked, 30 co-located Vitest excluded) mapped in [`code-inventory.md`](code-inventory.md), audited 2026-12-17 on 3.22.0 (`git ls-files src | wc -l`; `git ls-files src | grep -vc '\.test\.ts$'`).
- **SC-002**: Config keys match `Configuration.php` and Flex recipe defaults.
- **SC-003**: PHPUnit + Vitest + PHPStan pass in CI.
- **SC-004**: Demo with TimeTrack: board + timer + aggregated time on task.

---

## Explicit non-goals

- Native mobile clients.
- Real-time multi-user cursors on kanban (server push).
- Built-in email notifications (host app responsibility).
- Clearing the Doctrine identity map on every request under FrankenPHP worker mode without `services_resetter` (host responsibility; see `docs/FRANKENPHP-WORKER-AUDIT.md`).

---

## Validation

| Check | Command |
| --- | --- |
| Full QA | `composer qa` |
| Demo + TimeTrack | `make -C TimeTrackBundle/demo up-symfony8` |
| Inventory | `find src -type f ! -name '*.test.ts' \| wc -l` |
