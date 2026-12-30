# Configuration

## Table of contents

- [Required](#required)
- [Database](#database)
- [Routes](#routes)
  - [Attribute routes and the route loader (REQ-SF-004)](#attribute-routes-and-the-route-loader-req-sf-004)
- [Task API (since 2.2)](#task-api-since-22)
- [Client API v1 (since 3.4)](#client-api-v1-since-34)
- [Personal-data export (since 3.4)](#personal-data-export-since-34)
- [Member badges and write provenance (since 2.18)](#member-badges-and-write-provenance-since-218)
- [Subtask depth (since 2.20)](#subtask-depth-since-220)
- [Column transitions, humans-only columns and text search (since 2.16)](#column-transitions-humans-only-columns-and-text-search-since-216)
- [Security](#security)
  - [Firewall](#firewall)
  - [Access checker](#access-checker)
  - [Per-board / per-task authorization](#per-board--per-task-authorization)
  - [Team membership resolver](#team-membership-resolver)
  - [Access events](#access-events)
- [Templates](#templates)
- [Layout integration (REQ-UI-001)](#layout-integration-req-ui-001)
  - [CSS framework](#css-framework)
  - [FormKit profile (REQ-TWIG-005)](#formkit-profile-req-twig-005)
- [Other options](#other-options)
  - [Tenancy, boards and assignees (since 1.10)](#tenancy-boards-and-assignees-since-110)
  - [Query budget (since 1.21)](#query-budget-since-121)
  - [Logging (since 1.21)](#logging-since-121)
  - [Comments (since 1.16)](#comments-since-116)
  - [Gantt (since 1.15)](#gantt-since-115)
  - [Rich description editor (Tiptap profile `task`)](#rich-description-editor-tiptap-profile-task)
- [TimeTrack integration (optional)](#timetrack-integration-optional)
  - [Log time into a host store (since 3.13)](#log-time-into-a-host-store-since-313)
- [Task import](#task-import)
  - [Assignee resolver](#assignee-resolver)
  - [Custom importers](#custom-importers)
  - [Assignees by name (since 1.22)](#assignees-by-name-since-122)
  - [Import limits (since 1.22)](#import-limits-since-122)
  - [Cross-board lookup (since 1.22)](#cross-board-lookup-since-122)
- [Provider sync (since 1.23)](#provider-sync-since-123)
  - [Timeout hierarchy (FrankenPHP / PHP-FPM, REQ-RUNTIME-001)](#timeout-hierarchy-frankenphp--php-fpm-req-runtime-001)
- [Assets](#assets)
- [Move and duplicate (since 2.3)](#move-and-duplicate-since-23)
- [Recurring tasks (since 2.3)](#recurring-tasks-since-23)
- [Trash (since 3.15)](#trash-since-315)
- [Task templates (since 2.16)](#task-templates-since-216)
- [Questions on tasks (since 2.23)](#questions-on-tasks-since-223)
- [Task numbers and calendar (since 2.1)](#task-numbers-and-calendar-since-21)
- [New board (since 1.30)](#new-board-since-130)
- [Multi-board task list (since 2.13)](#multi-board-task-list-since-213)
  - [Standard Symfony host](#standard-symfony-host)
  - [DDD / hexagonal host](#ddd--hexagonal-host)
- [Header search and SearchKit groups (since 2.25)](#header-search-and-searchkit-groups-since-225)

## Required

| Option | Description |
|--------|-------------|
| `user_class` | FQCN of your User entity (`UserInterface` + `getId()`). Used for creator/assignee relations. |

## Database

| Option | Default | Description |
|--------|---------|-------------|
| `table_prefix` | `task_board_` | Prefix for Doctrine table names. |
| `database.entity_manager` | `default` | Doctrine ORM entity manager name. |
| `database.mapping_type` | `attribute` | Since 2.15.0 (REQ-ARCH-001 rule 2). `xml`: the TaskBoard entities are mapped from `Resources/config/doctrine-xml` (same tables) instead of the ORM attributes. |
| `database.user_reference` | `entity` | Since 2.15.0 (REQ-ARCH-001 rule 2). `id`: the rows keep the host user's id in a string column instead of a relation to `user_class` (which then need not be a Doctrine entity); needs `user_directory`. Changes the schema of the user columns. |
| `user_directory` | `null` | Since 2.15.0: service id of a `User\\TaskBoardUserDirectoryInterface` (finds a host user by id). Required with `database.user_reference: id`. |
| `database.private_entity_manager` | `null` | Since 3.0.0 the private entity manager is the only mode (REQ-ARCH-001 rule 6): the bundle reads and writes its rows through a private entity manager created on the connection, mapping, caches and event manager of `database.entity_manager`, so a TaskBoard write never flushes, clears or closes the application's manager (see [Architecture](ARCHITECTURE.md#persistence)). `true` is accepted as a no-op (deprecated, remove it; removed in 4.0); `false` fails the build. |
| `events.after_host_commit` | `false` | Since 2.29.0 (REQ-ARCH-001 rule 7, DDD-host checklist B4). Opt-in, recommended for DDD hosts. With doctrine/dbal 4: when your application wrapped a TaskBoard write in its own transaction, the task, member, comment, time, dependency, link and column change events wait for **your** commit (and are dropped when you roll back), then run at the next idle point (the next TaskBoard event outside a transaction, the main request's `kernel.response`, or the end of the request / message / command). Without an open transaction they are dispatched at once. `false`: dispatched after TaskBoard's own write, inside your transaction when there is one (2.28 behaviour). Ignored with doctrine/dbal 3. See [USAGE "Host ports by id"](USAGE.md#host-ports-by-id-since-229). |

Tables created by the bundle (with default prefix):

| Table | Entity |
|-------|--------|
| `task_board_boards` | `TaskBoard` |
| `task_board_columns` | `BoardColumn` |
| `task_board_tasks` | `Task` |
| `task_board_teams` | `Team` |
| `task_board_team_members` | `TeamMember` |
| `task_board_task_members` | `TaskMember` |
| `task_board_task_links` | `TaskLink` |
| `task_board_task_dependencies` | `TaskDependency` |
| `task_board_task_documents` | `TaskDocument` |
| `task_board_task_change_history` | `TaskChangeHistory` |
| `task_board_task_time_entries` | `TaskTimeEntry` |
| `task_board_column_sets` | `ColumnSet` (since 1.11) |

Example:

```yaml
nowo_task_board:
    user_class: App\Entity\User
    table_prefix: task_board_
    database:
        entity_manager: default
        private_entity_manager: null   # since 2.15.0; true = the bundle's own unit of work
        mapping_type: attribute        # since 2.15.0; xml = Resources/config/doctrine-xml
        user_reference: entity         # since 2.15.0; id = user ids in string columns (needs user_directory)
    events:
        after_host_commit: false       # since 2.29.0; true = change events after your transaction's commit
```

## Routes

Each route has `path` and `name`. Optional `route_prefix` is prepended to every path (e.g. `/admin`).

| Key | Default path | Default name |
|-----|--------------|--------------|
| `routes.index` | `/tools/task-board` | `nowo_task_board_index` |
| `routes.board` | `/tools/task-board/board/{boardId}` | `nowo_task_board_board` |
| `routes.list` | `/tools/task-board/board/{boardId}/list` | `nowo_task_board_list` |
| `routes.board_column_cards` | `/tools/task-board/board/{boardId}/column/{columnId}/cards` | `nowo_task_board_board_column_cards` (since 3.34) |
| `routes.task_choices` | `/api/taskboard/v1/board/{boardId}/task-choices` | `nowo_task_board_task_choices` (since 3.35) |
| `routes.gantt` | `/tools/task-board/board/{boardId}/gantt` | `nowo_task_board_gantt` |
| `routes.task` | `/tools/task-board/task/{taskId}` | `nowo_task_board_task` |
| `routes.board_create` | `/tools/task-board/create` | `nowo_task_board_board_create` |
| `routes.board_settings` | `/tools/task-board/board/{boardId}/settings` | `nowo_task_board_board_settings` (since 3.11.0) |
| `routes.board_delete` | `/tools/task-board/board/{boardId}/delete` | `nowo_task_board_board_delete` (since 3.11.0) |
| `routes.task_create` | `/tools/task-board/board/{boardId}/create` | `nowo_task_board_task_create` |
| `routes.task_move` | `/tools/task-board/task/{taskId}/move` | `nowo_task_board_task_move` |
| `routes.task_transition` | `/tools/task-board/task/{taskId}/transition` | `nowo_task_board_task_transition` (3.27.0: the "Move task" form) |
| `routes.task_advance` | `/tools/task-board/task/{taskId}/advance` | `nowo_task_board_task_advance` |
| `routes.task_link` | `/tools/task-board/task/{taskId}/link` | `nowo_task_board_task_link` |
| `routes.task_link_update` | `/tools/task-board/task/{taskId}/link/{linkId}` | `nowo_task_board_task_link_update` |
| `routes.task_link_remove` | `/tools/task-board/task/{taskId}/link/{linkId}/remove` | `nowo_task_board_task_link_remove` |
| `routes.task_member` | `/tools/task-board/task/{taskId}/member` | `nowo_task_board_task_member` |
| `routes.task_member_remove` | `/tools/task-board/task/{taskId}/member/{memberId}/remove` | `nowo_task_board_task_member_remove` |
| `routes.task_subtask` | `/tools/task-board/task/{taskId}/subtask` | `nowo_task_board_task_subtask` |
| `routes.task_priority` | `/tools/task-board/task/{taskId}/priority` | `nowo_task_board_task_priority` |
| `routes.column_create` | `/tools/task-board/board/{boardId}/column` | `nowo_task_board_column_create` |
| `routes.column_update` | `/tools/task-board/board/{boardId}/column/{columnId}` | `nowo_task_board_column_update` |
| `routes.column_reorder` | `/tools/task-board/board/{boardId}/columns/reorder` | `nowo_task_board_column_reorder` |
| `routes.board_import` | `/tools/task-board/board/{boardId}/import` | `nowo_task_board_board_import` |
| `routes.column_delete` (1.11) | `/tools/task-board/board/{boardId}/column/{columnId}/delete` | `nowo_task_board_column_delete` |
| `routes.column_set_create` (1.11) | `/tools/task-board/board/{boardId}/column-sets` | `nowo_task_board_column_set_create` |
| `routes.column_set_apply` (1.11) | `/tools/task-board/board/{boardId}/column-sets/apply` | `nowo_task_board_column_set_apply` |
| `routes.column_set_delete` (1.11) | `/tools/task-board/board/{boardId}/column-sets/{setId}/delete` | `nowo_task_board_column_set_delete` |
| `routes.task_panel` (1.11, GET) | `/tools/task-board/task/{taskId}/panel` | `nowo_task_board_task_panel` |
| `routes.task_comment` (1.16) | `/tools/task-board/task/{taskId}/comment` | `nowo_task_board_task_comment` |
| `routes.task_comment_edit` (1.16) | `/tools/task-board/task/{taskId}/comment/{commentId}` | `nowo_task_board_task_comment_edit` |
| `routes.task_comment_delete` (1.16) | `/tools/task-board/task/{taskId}/comment/{commentId}/delete` | `nowo_task_board_task_comment_delete` |
| `routes.task_dependency` (1.15) | `/tools/task-board/task/{taskId}/dependency` | `nowo_task_board_task_dependency` |
| `routes.task_import` (1.18, POST) | `/tools/task-board/task/{taskId}/import` | `nowo_task_board_task_import` |
| `routes.task_dependency_remove` (1.15) | `/tools/task-board/task/{taskId}/dependency/{dependencyId}/remove` | `nowo_task_board_task_dependency_remove` |
| `routes.task_time` (1.15) | `/tools/task-board/task/{taskId}/time` | `nowo_task_board_task_time` |
| `routes.task_time_remove` (1.15; since 3.9.0 answers 410 Gone) | `/tools/task-board/task/{taskId}/time/{entryId}/remove` | `nowo_task_board_task_time_remove` |
| `routes.task_time_void` (3.9.0, GET dialog + POST) | `/tools/task-board/task/{taskId}/time/{entryId}/void` | `nowo_task_board_task_time_void` |
| `routes.task_time_unvoid` (3.9.0, GET dialog + POST) | `/tools/task-board/task/{taskId}/time/{entryId}/unvoid` | `nowo_task_board_task_time_unvoid` |

Renaming a route (`routes.<key>.name`) is fully supported: the bundle templates never hard-code route names, they resolve them with the Twig function `nowo_task_board_route('<key>')` (e.g. `path(nowo_task_board_route('board'), {boardId: board.id})`). Use the same function in overridden templates.

Import routes:

```yaml
# config/routes/nowo_task_board.yaml
nowo_task_board:
    resource: .
    type: nowo_task_board
```

### Attribute routes and the route loader (REQ-SF-004)

Since 2.21.1 (owner approval 2026-11-17) the routes are declared with `#[Route]` attributes on the controllers
(`TaskBoardManageController`, `TaskCopyController`, `TaskRecurrenceController`, `TaskBoardConnectionController`,
`TaskBoardMultiBoardController`, `TaskQuestionController` (2.23) and the `Api\Controller\TaskApi*Controller` classes): HTTP methods, requirements,
defaults, the default path and the default name of each action. `Routing\TaskBoardRouteLoader` (`type: nowo_task_board`)
reads them through an internal `ControllerAttributeRouteLoader` and applies this configuration, as before:

- **Names and paths stay configuration** (`routes.<key>.name`, `routes.<key>.path`, `route_prefix`, `multi_board.path`,
  `api.prefix`). The attributes hold the defaults only; hosts that rename or move routes keep doing it here.
- **Feature switches** (`sync`, `task_numbers`, `calendar`, `move`, `recurrence`, `task_questions`, `multi_board`, `api`,
  `task_templates`, `trash`) still decide which routes exist.
- **Tenancy copies every manage route** once per `tenancy.tenant_paths` entry (`<name_prefix><name>`, `{tenantSlug}` in
  the path, a slug requirement per entry), as before.
- **Routes stay opt-in (REQ-SF-004 rule 7).** The controller services are not autoconfigured (they are tagged
  `controller.service_arguments`, plus `container.service_subscriber` for the `AbstractController` ones, explicitly), so
  `routing.controllers` (Symfony >= 7.3) never loads them; only the documented `type: nowo_task_board` import does.
  `tests/Unit/Routing/HostRoutingControllersTest` boots a kernel whose only routing is `routing.controllers` and
  asserts that no bundle route exists.
- **Nothing changes for a host.** Every route keeps its name, path, methods, requirements, defaults, options and order:
  `tests/Integration/Routing/RouteCollectionFixtureTest` compares the router's collection with a dump of 2.21.0
  (`tests/Fixtures/Routing/route-collections.json`).

Do not import the controllers with `type: attribute` (or `routing.controllers`) instead of the loader: that skips
`route_prefix`, your names and paths, the tenant copies and the feature switches.

## Task API (since 2.2)

Off by default. `api.enabled`, `api.prefix`, `api.host_decides_access`, `api.quota_listener_required`, `api.max_body_bytes`, `api.lists_include_folders` (since 2.19.0) and `api.hooks.*`: see [API](API.md).

Since 2.16.0 (Beacon spec 234): `api.hooks.members` (`TaskApiMembersInterface`; null: teams list no members) and
`api.hooks.comment_edit_policy` (`TaskApiCommentEditPolicyInterface`; null: a comment's author only).

## Client API v1 (since 3.4)

Off until `client_api.principal_resolver` is set; needs `api.enabled` and `client_api.context_policy`. See
[CLIENT-API](CLIENT-API.md) for the ports, the firewall and the routes.

```yaml
nowo_task_board:
    client_api:
        principal_resolver: null       # ClientApi\Contract\TaskClientPrincipalResolverInterface (null: off, no route)
        context_policy: null           # ClientApi\Contract\TaskClientContextPolicyInterface (required with the resolver)
        reference_resolver: null       # tokens/1 references (null: every reference visible: false)
        link_visibility: null          # Link\TaskObjectLinkVisibilityInterface (null: host-object links visible: false)
        file_resolver: null            # tokens/1 images (null: every image visible: false)
        source_link: null              # POST tasks with source (null: 400 invalid_field; refused: 403 source_forbidden)
        realtime: null                 # 3.10.0: ClientApi\Contract\TaskClientRealtimeInterface, GET realtime (null: 404)
        token_revoker: null            # 3.7.0: POST logout revokes the token
        web_url_resolver: null         # 3.20.0: ClientApi\Contract\TaskBoardWebUrlResolverInterface, webUrl of boards/tasks/comments (null: the bundle's own pages over https)
        file_scheme: null              # the scheme of host files in Markdown images, e.g. beacon-file
        prefix: /api/task-board        # the routes live under <prefix>/v1
        context_header: X-Beacon-Context
```

The parameter `nowo_task_board.client_api.v1_path_prefix` holds `<prefix>/v1` for the firewall pattern.

Since 3.10.0, two more keys (Beacon Desktop BD-4; settings of wiring, not runtime values: they name services, so they
stay in the bundle configuration and are not REQ-RUNTIME-004 runtime settings):

```yaml
nowo_task_board:
    change_publisher: null             # Realtime\TaskBoardChangePublisherInterface: committed changes, ids only (null: off)
    api:
        machine_may_tighten_humans_only: true   # api / mcp may raise a humans only gate, never lower it (false: 3.9 rule)
```

`api.machine_may_tighten_humans_only` is a security control: it stays in the configuration (env-only class of
REQ-RUNTIME-004), never a database setting.

## Personal-data export (since 3.4)

```yaml
nowo_task_board:
    personal_data:
        user_kit: true                 # UserKit's export section task_board when nowo-tech/user-kit-bundle is installed
```

`PersonalData\TaskBoardPersonalDataExporterInterface` is always registered (public) for a host's own export.

## Member badges and write provenance (since 2.18)

```yaml
nowo_task_board:
    # Service id of a Nowo\TaskBoardBundle\Member\MemberBadgeProviderInterface: plain-text badges next to a member's name
    # (history, comments, assignees), asked once per task page. null = no badge, nothing is asked.
    member_badge_provider: ~
    # Service id of a Nowo\TaskBoardBundle\Provenance\WriteProvenanceProviderInterface: the channel (web, app, api, mcp)
    # and actor label of every task history row, task and comment write. null = the columns stay NULL.
    write_provenance_provider: ~
```

See [USAGE](USAGE.md#member-badges-and-write-provenance-since-218).

## Subtask depth (since 2.20)

```yaml
nowo_task_board:
    max_subtask_depth: ~   # int >= 1; null (default) = no limit
```

The most ancestors a task may have: a top-level task has 0, its subtasks 1 (Beacon sets `7`). A write that would put a
task deeper is refused: the Task API answers 409 `PARENT_005` (create with `parent`, a checklist item, a parent change
counting the moved subtree), the board UI flashes it, `TaskManager::create()` throws `Tree\TaskTreeRefusedException`
(`too_deep`), copies and recurring occurrences throw `TaskCopyRefusedException` (`too_deep`). Imports and provider syncs
place a too-deep row under its deepest allowed ancestor, or keep a task's parent, with a warning (`parent_too_deep`).
Trees saved deeper before the limit stay readable and editable, and may move up. With or without it, every tree walk is
iterative and stops at 10,000 levels (`TaskTreeLimits::SAFETY_CAP`); a loop in the data fails closed.

Which reads are locked: the Task API, the board UI, `TaskManager::create()` and every parent change read the depth
from the committed rows, locked, so a concurrent move cannot take them past the limit; copies and recurring occurrences
create through `TaskManager::create()`, so each copied task is checked that way too (the up-front check reads the loaded
tree). New rows of an import or a provider sync (and synced checklist items) are placed from the loaded tree of the
run: an existing ancestor that another request moves deeper while the run is going can leave those new rows one level
past the limit (audit PX-L5; never a cycle, and the next parent change of such a row is checked under lock).

## Column transitions, humans-only columns and text search (since 2.16)

```yaml
nowo_task_board:
    # Service id of a Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface: asked before every move (board UI,
    # Task API, MCP, bulk). null = every move is allowed.
    column_transition_policy: Nowo\TaskBoardBundle\Transition\HumansOnlyColumnTransitionPolicy
    # Since 3.27.0: service id of a Nowo\TaskBoardBundle\Transition\ColumnTransitionRequirementsInterface: the fields
    # (reason, native custom fields) a move into a column requires. null = none.
    column_transition_requirements: ~
    humans_only_policy:
        allow_checklist: false # true: the Task API / MCP may still tick checklist items into a humans-only column
    board:
        # The "Only people can move tasks here" toggle of the column dialogs. null = shown when a policy is set.
        column_humans_only_field: ~
    search:
        provider: ~            # a Nowo\TaskBoardBundle\Search\TaskTextSearchInterface; null = DoctrineTaskTextSearch
        fulltext: false        # MySQL / MariaDB: map and use the FULLTEXT indexes (run the migration first)
        comments: false        # also match the tasks' comments (not deleted)
        min_token_length: 3    # the server's innodb_ft_min_token_size; shorter words use LIKE
        max_matches: 500       # more matches answer 400 SEARCH_001; never a silently cut list
```

The policy returns a `ColumnTransitionDecision` (`allow()`, or `refuse($code, $message)`); see [API](API.md#column-transitions-revisions-and-bulk-updates-since-216)
and [UPGRADING](UPGRADING.md#to-2160).

Since 3.27.0 the policy and the requirements are asked twice per write: before anything changes
(`ColumnTransition::$locked` false) and inside the write's transaction once the column's row is locked (`locked` true,
`toTaskCount` the column's committed task count). Both must be stateless. `ColumnTransitionDecision::wipLimit($message,
$limit)` answers 409 `WIP_LIMIT`; `requiredFieldsFor(ColumnTransition)` returns `TransitionField::reason()` and
`TransitionField::customField($fieldId)` items (a field the board does not show is dropped, never asked for).

## Security

### Firewall

Manage routes require an authenticated user on your main firewall:

```yaml
# config/packages/security.yaml (example)
security:
    access_control:
        - { path: ^/tools/task-board, roles: ROLE_USER }
```

### Access checker

Replace the default role-based checker with your own service implementing `TaskBoardAccessCheckerInterface`:

```yaml
nowo_task_board:
    security:
        access_checker: App\Security\TeamTaskBoardAccessChecker
```

Default role configuration:

| Option | Default | Purpose |
|--------|---------|---------|
| `security.access_checker` | `null` | Custom `TaskBoardAccessCheckerInterface` service id (since 1.24 a `TenantAwareTaskBoardAccessCheckerInterface` also gets the tenant key in `canCreateBoard()`) |
| `security.access_roles` | `[ROLE_USER]` | Open manage UI (hosts may set `ROLE_ADMIN` for admin-only) |
| `security.create_roles` | `[ROLE_USER]` | Create boards |
| `security.list_roles` | `[ROLE_USER]` | List boards |
| `security.resource_scoping` | `true` | Per-board/per-task authorization (see below). `false` restores the legacy "every user sees every board" behaviour — not recommended |
| `security.manage_roles` | `[ROLE_ADMIN]` | Roles that can view and edit **every** board regardless of ownership or team |
| `security.allow_unauthenticated` | `false` | DEV/DEMO only — wires AllowAll checker and disables resource scoping; production MUST keep `false`. Configuration file only, literal `true` or `false`, or a `%parameter%` that holds one: it is read while the container is built, so `%env(bool:NAME)%` is refused, also when `access_checker` is set. Use `when@dev` or `config/packages/dev/` to set it per environment |

When `allow_unauthenticated` is `false`, `symfony/security-bundle` is required (compile-time `LogicException` otherwise).

**Configuration file only.** The switches that decide which services and routes exist are read while the container is built: write
`true` or `false`, not an environment variable. Among them: `api.enabled`,
`api.machine_may_tighten_humans_only`, `sync.*`, `trash.*`, `recurrence.enabled`, `calendar.enabled` and `task_questions.enabled`. With a variable the build stops, or the switch counts as `true` whatever the variable
says. `security.resource_scoping` as a variable also counts as `true`.

### Per-board / per-task authorization

Every manage action that loads a board or task by id (board, list, Gantt, import, columns, tasks, links, members, subtasks) goes through `TaskBoardResourceAccessChecker`:

- **Board** — visible/editable by its creator, by members of the board's team (`TeamMember` rows or the `team_membership_resolver`), and by users with one of `security.manage_roles`.
- **Task** — board access as above, plus the task creator and any user attached to the task as a member (assignee, reviewer…).
- The board index only lists boards the user can access (and is empty when the user lacks `security.list_roles`).
- Unknown ids return **404**; existing boards/tasks the user cannot access return **403**.

Listeners on `BOARD_ACCESS_CHECK` / `TASK_ACCESS_CHECK` can override the default decision (see [Access events](#access-events)).

### Team membership resolver

Optional service implementing `TaskBoardTeamMembershipResolverInterface` for team-aware ACL:

```yaml
nowo_task_board:
    team_membership_resolver: App\Security\TeamMembershipResolver
```

When not configured, a null resolver is used and `TaskAccessGuard` falls back to assignee/team membership checks via repositories.

A board's team (`TaskBoard::getTeam()`) is what both checks compare against. The manage UI has no team picker: assign it in your own code (`$board->setTeam($team)` and persist), e.g. from an admin form, a fixture or a listener on board creation. Boards without a team are only visible to their creator and `security.manage_roles`; task creators and task members can still open (and edit) their own tasks, but not the board.

### Access events

Events dispatched by `TaskBoardResourceAccessChecker` (requires the `event_dispatcher` service):

| Event | Constant | Purpose |
|-------|----------|---------|
| `BoardListQueryEvent` | `TaskBoardEvents::BOARD_LIST_QUERY` | Replace the candidate board list on the index (`overrideList()`); the result is still filtered by board access |
| `BoardAccessCheckEvent` | `TaskBoardEvents::BOARD_ACCESS_CHECK` | `grant()` / `deny()` board access; `isDefaultGranted()` exposes the built-in decision |
| `TaskAccessCheckEvent` | `TaskBoardEvents::TASK_ACCESS_CHECK` | `grant()` / `deny()` task access; `markReadOnly()` blocks every mutation on the task (403) while keeping it viewable. Since 2.4.0, `getAction()`: `ACTION_VIEW` (default) or `ACTION_TRACK_TIME` (logging time through the Task API; no answer falls back to the edit right) |
| `ColumnSetQueryEvent` (1.11) | `TaskBoardEvents::COLUMN_SET_QUERY` | Scope of the column sets listed and saved (`setScopeKey()`; default the board's tenant key, null without tenancy) or `overrideList()`; dispatched by `ColumnSetManager` |
| `ColumnSetAccessCheckEvent` (1.11) | `TaskBoardEvents::COLUMN_SET_ACCESS_CHECK` | `grant()` / `deny()` deleting a column set; default: its creator or a `security.manage_roles` role |

`deny()` always wins over the built-in rules; `grant()` opens a board/task the built-in rules would refuse.

The never-dispatched constants `BOARD_LIST_RESULT`, `TASK_LIST_QUERY`, `TASK_LIST_RESULT`, `TASK_READ_ONLY_RESOLVE` and `MEMBER_LIST_QUERY` were removed in 3.0; use `TaskAccessCheckEvent::markReadOnly()` for read-only tasks.

```php
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: TaskBoardEvents::TASK_ACCESS_CHECK)]
final class MyTaskAccessListener
{
    public function __invoke(\Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent $event): void
    {
        // grant() or deny() based on your rules
    }
}
```

## Templates

Override via `templates/bundles/NowoTaskBoardBundle/` or config:

```yaml
nowo_task_board:
    web_ui:
        layout_template: null        # see Layout integration below
        custom_fields_page: true     # since 3.3.0: a board's Custom fields page (false = no routes, no header action)
    templates:
        index: '@NowoTaskBoardBundle/manage/index.html.twig'
        board: '@NowoTaskBoardBundle/manage/board.html.twig'
        list: '@NowoTaskBoardBundle/manage/list.html.twig'
        gantt: '@NowoTaskBoardBundle/manage/gantt.html.twig'
        task: '@NowoTaskBoardBundle/manage/task.html.twig'
        import: '@NowoTaskBoardBundle/manage/import.html.twig'
        import_dialog: '@NowoTaskBoardBundle/manage/_import_dialog.html.twig'   # since 3.24.0, no layout
        task_panel: '@NowoTaskBoardBundle/manage/task_panel.html.twig'   # since 1.11, no layout
        filters_collapse: null       # since 1.17, host partial folding the list filters
        filters_form_class: ''       # since 1.17, extra classes on the list filter form
```

| Option | Default | Description |
|--------|---------|-------------|
| `web_ui.layout_template` | `null` | Since 2.0.0: layout of the pages; null = `nowo_ui_kit.layouts.admin`. |
| `web_ui.templates.<page>` | none | Since 2.0.0: template per page; wins over `templates.<page>`. |
| `web_ui.context_menus` | `null` | Since 2.22.0: the context menu of the board cards, list rows and column headers (right-click, Shift+F10 / ContextMenu key, long press) with the items of their «⋮» menu. `null` follows UiKit's `theme.context_menus`; `true` / `false` force it on or off for TaskBoard's pages (`true` also loads UiKit's `nowo-ui-context-menu.js` there). The «⋮» menus are always there. See [USAGE](USAGE.md#task-and-column-menus). |
| `templates.page_header` | `true` | Since 2.0.0: `false` leaves the header out of the board, list, Gantt and import pages. |
| `board.toolbar` | `true` | Since 2.0.0: `false` leaves the strip above the board out. |
| `board.fit_viewport` | `false` | Since 3.14.0: `true` = the board takes the room left under it in its scroll container (`--nowo-task-board-height`, at least `--nowo-task-board-min-height`, `18rem`); the columns scroll inside themselves. |
| `board.pan` | `false` | Since 3.14.0: `true` = dragging the board background with a mouse or pen pans it sideways (after 4 px); the board is a focusable `role="region"` the arrow keys scroll. |
| `board.add_column_display` | `icon` | Since 3.33.0 (TB-HEADER-FORM): `icon` = the round *Add column* button (its name in `aria-label` and `title`). `icon_text` = a column-wide slot with the icon and the visible text, which is its accessible name (no `aria-label`, no `title`); tokens `--nowo-task-add-column-width` (`13rem`), `--nowo-task-add-column-min-height` (`3.25rem`, never under 44 px), `--nowo-task-add-column-border`, `--nowo-task-add-column-radius`. Twig: `nowo_task_board_ui.board_add_column_display`. |
| `board.description_lines` | `3` | Since 3.33.0: the lines of the board description shown before *Show more* (UiKit `show_more`, 1 to 6). Twig: `nowo_task_board_ui.board_description_lines`. |
| `board.description_placement` | `header` | Since 3.33.0: `header` = a text description is the page header's intro, a Markdown one sits at the top of the content (as before). `content` = both formats at the top of the content, full width, folded after `description_lines` (also with `templates.page_header: false`); the header has no intro. `none` (since 3.35.0, TB-DESC-NONE) = the board pages print no description, text or Markdown, on any view, and the board page does not load `js/nowo-ui-show-more.js`; the host prints it with `nowo_task_board_description(board, true)` ([USAGE](USAGE.md#board-description)). The boards index and the edit form keep it with every value. Twig: `nowo_task_board_ui.board_description_placement`. |
| `history.channel_icons` | `{web: tabler:browser, app: tabler:device-desktop, api: tabler:api, mcp: tabler:robot, cli: tabler:terminal-2}` | Since 3.14.0: the icon of each write channel before the actor in the history and the comments (`<set>:<name>` or a bare Tabler name; entries replace the default of that channel). `icon_set: none` and `svg_inline` keep the text visible. With `icon_set: ux_icon` only `tabler:` and `bi:` ids (or a bare Tabler name) can be drawn, and each id must be imported (`ux:icons:import`); another prefix (e.g. `lucide:`) is accepted by the configuration but fails when the icon is rendered. |
| `web_ui.tree_fold` | `false` | Since 3.16.0 (TB-GANTT-FOLD): `true` = in the Gantt and the List a task with subtasks folds them (a toggle per parent row, *Fold all* / *Unfold all* / *Fold to level N*, ← / →); folded dependency lines attach to the nearest visible ancestor; the state is kept per person and board (`window.NowoTaskBoardFoldStore` or `localStorage`). Client side only. See [USAGE](USAGE.md#folding-subtasks-in-the-gantt-and-the-list-since-3160). |
| `web_ui.drawer_stay` | `false` | Since 3.16.0 (TB-DRAWER-STAY): `true` = a dialog saved from the task panel (people, priority, import subtasks, time, links, dependencies, questions, a host's time-row dialogs) keeps the panel open on the task, refreshed in place with the changed section open, instead of loading the page behind. See [USAGE](USAGE.md#dialogs-of-the-task-panel-keep-it-open-since-3160). |
| `web_ui.index.card_title` | `true` | Since 3.23.0 (TB-INDEX-EMPTY): the "Boards" title in the header of the boards index card (organization, personal and project indexes). `false` = no title (a host whose page or tab already says "Boards"): the header holds only Trash (N) and New board, at the end, and is not drawn while the list is empty (the illustrated empty state carries New board, `nowo-task-board-new-empty`). |
| `web_ui.import_dialog.actions_order` | `primary_first` | Since 3.24.0 (TB-IMPORT-HOST): the order of the buttons at the end of the Import dialog footer (Help stays on the left). `primary_first` = *Import*, then *Cancel* (as in 3.17 to 3.23); `cancel_first` = *Cancel*, then *Import* last, on the right (UiKit's dialog footers). The template gets it as `actions_order`. See [USAGE](USAGE.md#your-own-import-dialog-since-3240). |
| `web_ui.templates.import_dialog` | `@NowoTaskBoardBundle/manage/_import_dialog.html.twig` | Since 3.24.0 (TB-IMPORT-HOST): the content `board_import` answers to a remote dialog request (`X-Nowo-Dialog: 1`), after its access checks. Context: `board`, `importForm`, `action`, `help_link`, `help_id`, `actions_order`, `dialog`. Same key under `templates`. See [USAGE](USAGE.md#your-own-import-dialog-since-3240). |
| `web_ui.add_task.layout` | `classic` | Since 3.33.0 (TB-HEADER-FORM): the Add task form (the dialog and its page without JavaScript). `classic` = the 3.32 markup and order. `grouped` = rows in reading order — Title; Column \| Priority; Parent; Description; Start \| Due \| Estimate; Tags; Colour — each a grid of as many columns as it has fields (`data-nowo-task-form-row`, `data-nowo-task-form-cols`), one column below a `36rem` wide form (container query). The DOM is reordered, so the tab order is the order shown. Twig: `nowo_task_board_ui.add_task_layout`. See [USAGE](USAGE.md#add-task-form-layout). |
| `web_ui.add_task.description_rows` | `null` | Since 3.33.0: the description's height, 2 to 20 rows: the textarea's `rows`, or the Tiptap editor's `min_height` of rows × 1.5em. `null` = 8 rows / `220px`, as before. |
| `web_ui.dialog_direct_get` | `true` | Since 3.17.0 (TB-MODAL-ONLY): with UiKit installed, a direct top-level GET of a form dialog route (`board_settings`, `board_delete`, `board_empty`, `board_import`, `board_field_new`, `board_field_edit`, `board_trash_purge`, and their tenant copies) answers `302` to its page with the dialog open (UiKit `remote_dialog.direct_get`), after the access checks. Links inside the app keep the form page. `false`: the 3.16 answers. A host entry of `nowo_ui_kit.remote_dialog.direct_get.routes` for one of these routes replaces the bundle's. |
| `board.column_resize` | `false` | Since 3.14.0: `true` = each column header has a resize handle (drag its right edge, or focus it and press `←` / `→`); the width is per person and board. |
| `board.column_width_preference` | `null` | Since 3.14.0: service id of a `Nowo\TaskBoardBundle\View\TaskBoardColumnWidthPreferenceInterface` (the column width a person dragged on a board, pixels 224 to 480). `null` = the browser's local storage, per person and board. |
| `task_panel.toolbar` | `true` | Since 2.0.0: `false` leaves the trail and actions out of the panel. The panel root keeps `data-nowo-task-can-edit` (since 2.6.0). |
| `templates.index` | `@NowoTaskBoardBundle/manage/index.html.twig` | Boards index page. |
| `templates.board` | `@NowoTaskBoardBundle/manage/board.html.twig` | Kanban board page. |
| `templates.board_column_cards` | `@NowoTaskBoardBundle/manage/board_column_cards.html.twig` | Since 3.34: the next cards of a column without JavaScript (route `nowo_task_board_board_column_cards`). |
| `templates.list` | `@NowoTaskBoardBundle/manage/list.html.twig` | List view page. |
| `templates.gantt` | `@NowoTaskBoardBundle/manage/gantt.html.twig` | Gantt view page. |
| `templates.task` | `@NowoTaskBoardBundle/manage/task.html.twig` | Task detail page. |
| `templates.import` | `@NowoTaskBoardBundle/manage/import.html.twig` | Import page. |
| `templates.board_settings` | `@NowoTaskBoardBundle/manage/board_settings.html.twig` | Since 3.11.0: the Edit board page (the dialog without JavaScript or from a host link). |
| `templates.board_delete` | `@NowoTaskBoardBundle/manage/board_delete.html.twig` | Since 3.11.0: the Delete board page. |
| `templates.task_panel` | `@NowoTaskBoardBundle/manage/task_panel.html.twig` | Task editing panel without layout (since 1.11), for side drawers. |
| `templates.filters_collapse` | `null` | Since 1.17: host partial that folds the list view filters (e.g. `@NowoUiKitBundle/partials/_filters_collapse.html.twig`), included first in the filter form with `key` / `fold_key` and `form` / `filter_form`. Null keeps the bundle's "Filters" toggle. |
| `templates.filters_form_class` | `''` | Since 1.17: extra classes on the list view filter form (the host's filter card). |

**UiKit `card_primary_action: never` (since UiKit 2.93.0).** `nowo_ui_kit.theme.pages.list.card_primary_action: never`
removes the copy of *New board* from the boards card header (`nowo-task-board-new-card`); *Trash (N)*, the page header's
*New board* and the empty state's `nowo-task-board-new-empty` stay. TaskBoard needs no option and no constraint bump (UiKit
`^2.86` keeps working; `never` needs 2.93 on the host).

## Layout integration (REQ-UI-001)

Since 2.0.0 the pages fill the UiKit canonical blocks (`nowo_ui_page_header`, `nowo_ui_flashes`, `nowo_ui_content`,
`nowo_ui_modals`), see [TEMPLATES](TEMPLATES.md). `web_ui.layout_template` names your layout (null =
`nowo_ui_kit.layouts.admin`); the CSS stack is UiKit's (`nowo_ui_kit.css_framework`).

```yaml
nowo_task_board:
    web_ui:
        layout_template: 'admin/layout.html.twig'   # renders the UiKit canonical blocks
```

Since 3.0.0 a layout without the canonical blocks fails when a page is rendered (the 2.x bridge for such layouts, and
the keys `templates.layout` / `templates.css_framework`, were removed), see
[UPGRADING](UPGRADING.md#templates-twig-and-layout).

### FormKit profile (REQ-TWIG-005)

Every manage form (task, board, column, column sets, links, members, import, priority, time entry, dependency,
comment, list filter, CSRF-only actions) is a Symfony Form Type built with FormKit (`#[FormKitConfig('task_board')]`),
rendered with `form_start` / the child `form_row` loop / `form_end` — never raw `<form>` / `<input>` (keep it that way
in overrides). Fields added through FormKit take their options from the profile `nowo_form_kit.profiles.task_board`,
which the extension prepends when FormKitBundle is registered and the host does not define it (translation domain
`NowoTaskBoardBundle`, `nowo-ui-input form-control` text controls, `form-select` choices, `form-check` checkboxes).
Define `profiles.task_board` in your own `nowo_form_kit` config to theme the forms; the bundle then does not prepend its
default. The priority, time entry, dependency, comment and list filter forms keep their explicit classes and Stimulus
hooks (the profile does not add classes or convention keys to them).

## Other options

| Option | Default | Description |
|--------|---------|-------------|
| `route_prefix` | `''` | Prepended to all route paths |
| `dashboard_route` | `null` | Route name for "back" link in manage UI |

### Tenancy, boards and assignees (since 1.10)

All optional; the defaults keep the 1.9 behaviour. See [Multi-tenant hosts](USAGE.md#multi-tenant-hosts-since-110).

| Option | Default | Description |
|--------|---------|-------------|
| `tenancy.enabled` | `false` | Boards per host tenant: manage routes copied under `tenancy.tenant_paths`, router decorated, boards / tasks of another tenant answer 404. Needs at least one `tenant_paths` entry |
| `tenancy.tenant_paths[].path` | — (required) | Base path of the copies; must hold `{tenantSlug}` (e.g. `/projects/{tenantSlug}/tasks`). Replaces `routes.index.path` in every route path |
| `tenancy.tenant_paths[].name_prefix` | — (required) | Prefix of the copied route names (`app_project_` → `app_project_nowo_task_board_board`) |
| `tenancy.tenant_paths[].slug_prefix` | `''` | Slugs this entry serves (prefix match, first entry wins); `''` = every slug |
| `tenancy.tenant_paths[].slug_requirement` | `null` | Route requirement of `{tenantSlug}`; `null` = the slug prefix then `[A-Za-z0-9_-]+` |
| `tenancy.tenant_paths[].open_single_board` | not set | Since 2.6.0: `tenancy.open_single_board` for the indexes of this path only (`true` / `false`); not set = the global value |
| `tenancy.open_single_board` | `false` | Since 2.0.0: a tenant index opens the only board the user sees (`?boards=1` keeps the list). A `tenant_paths` entry may override it |
| `tenancy.single_board` | `false` | One board per tenant: the tenant index opens it (created with `board.default_columns` and the tenant label as name on the first visit) |
| `tenancy.resolver` | `null` | Service id of a `TaskBoardTenantResolverInterface` (slug → tenant, or null = 404). `null` = the slug is the tenant |
| `assignee_provider` | `null` | Service id of a `TaskAssigneePolicyInterface`: who may be a member of a task on a board. `null` = every `user_class` user |
| `board.default_columns` | To do, In progress, Done | Columns of a new board (`name`, optional `color`, optional `icon` since 1.11), in order; the last one is "done". Since 2.9.0 `icon` may be one emoji (e.g. `📝`), validated (one emoji of at most 16 bytes, `<set>:<name>` or a bare lowercase name); the name stays the name. Existing boards: `nowo:task-board:apply-default-column-icons` |
| `board.column_icons` | 30 Tabler icons (`Configuration::DEFAULT_COLUMN_ICONS`) | Since 1.11: icons offered in the add / edit column dialogs, as `<set>:<name>` (e.g. `tabler:bug`), rendered through UiKit `components/_icon` (`ux_icon()` with `icon_set: ux_icon`, the bare name with the webfont sets). With `ux_icon` only `tabler:` and `bi:` ids can be drawn (any other prefix fails when rendered). `[]` = no icon field |
| `board.column_icon_form_type` | `null` | Since 2.9.0: form type of the column icon in the add / edit column dialogs, e.g. `Nowo\UiKitBundle\Form\EmojiPickerType`. The bundle's constraint always applies (one emoji, or an id of `board.column_icons` / `board.default_columns`). `null` = the grid of `board.column_icons` |
| `board.column_icon_form_options` | `{}` | Since 2.9.0: options of `column_icon_form_type` (e.g. `{max_bytes: 16}` for the emoji picker) |
| `board.top_level_only` | `false` | The Kanban board shows top-level tasks only, with a done / total subtask counter on the card |
| `board.max_tasks` | `500` | Since 1.21 ([REQ-PERF-001](#query-budget-since-121)): the most tasks the list, Gantt and task pages load per board (since 3.34 the board page uses `board.cards.max`, unless `board.cards.query: legacy`) |
| `board.cards.query` | `auto` | Since 3.34: `auto` = the board page reads its cards through `BoardCardRepositoryInterface` when the task repository implements it (else the legacy path); `legacy` = the 3.33 board (`board.max_tasks`) |
| `board.cards.max` | `5000` | Since 3.34 (1-20000): the most top-level cards the board page shows (past it: "Showing N of M cards"); in progressive mode also the most one column auto-loads |
| `board.cards.model` | `auto` | Since 3.34: `view` = read-model cards (`BoardCardView`, no entity hydrated); `entity` = `Task` entities (within `cards.max`); `auto` = `view` unless the host overrides `manage/board`, `_board_column`, `_task_card`, `_task_member_avatar`, `_task_member_label` or `_task_menu`, sets `templates.board`, or turns on `sync.creator.on_cards` |
| `board.cards.menu` | `auto` | Since 3.34: `shared` = the task menu entries printed once per page (`<template id="nowo-task-menu-items">`), built per card in the browser; each card carries a toggle (a link to the task page without JavaScript); `inline` = the whole menu in every card (3.33); `auto` = `shared` unless the host overrides `manage/_task_menu` or `manage/_task_card`. Hosts whose task routes have a `taskId` requirement use `inline` |
| `board.cards.progressive` | `false` | Since 3.34 (view model only): the board renders `first_batch` cards per column and the script loads the rest in batches of `batch_size` from `nowo_task_board_board_column_cards` |
| `board.cards.first_batch` | `50` | Since 3.34 (1-500): cards per column on the first render, progressive mode |
| `board.cards.batch_size` | `100` | Since 3.34 (1-500): cards per column request (and per page of the no-JavaScript cards page) |
| `board.cards.prefetch` | `visible` | Since 3.34: `visible` loads when the column's end (or its scroller's end with `fit_viewport`) is within one viewport; `eager` loads in the background, 2 requests at a time per board, collapsed columns when expanded |
| `member_card_directory` | `null` | Since 3.34: service id of a `Member\MemberCardDirectoryInterface` (the name and avatar of the people on read-model cards). `null` = `DoctrineMemberCardDirectory` (the `user_class` `displayName` / `fullName` columns only, or `TaskBoardUsers` in id mode); never reads an e-mail or credential column |
| `board.default_view_resolver` | `null` | Since 1.24: service id of a `TaskBoardDefaultViewPolicyInterface` (the view a board opens in for a user: `board`, `list` or `gantt`). The plain board route redirects to the list / Gantt route; `?view=board`, XHR and links from the same board keep the board view. `null` = always the board view |
| `board.create_dialog_header` | `null` | Since 1.24: request header of the host's dialogs (e.g. `X-Beacon-Dialog`). An invalid *New board* carrying it answers `422` with only `manage/_board_create_form.html.twig`; without it, `422` with the index page and the dialog open |
| `board.delete_continuation` | `null` | Since 3.11.0: service id of a `Service\TaskBoardDeleteContinuationInterface` that finishes a *Delete board* of the web UI the first request could not finish (a big board), e.g. through Messenger. `null` = the bundle's `TerminateTaskBoardDeleteContinuation` (after the response, at `kernel.terminate`, same person, up to 15 eraser slices) |

Host object link resolvers (`TaskObjectLinkResolverInterface`) need no option: they are autoconfigured.

### Query budget (since 1.21)

REQ-PERF-001: a page never loads an unbounded number of tasks.

| Page | Query | Bound |
|------|-------|-------|
| Board (since 3.34, `board.cards.model: view`) | The top-level cards as scalar rows (`board.cards.max`), their members (one query per 500 cards), the people of the first three members of each card (one query), the subtask counters (one recursive CTE per 500 cards), then comments / questions / recurrence counters; measured: 7 queries on the fixture board, test budget 9 | `board.cards.max` (default **5000**); progressive: `first_batch` per column, then `batch_size` per request |
| List, Gantt (and the board with `model: entity` or `query: legacy`) | The board's tasks in position order (the first cards of every column), then their members and the members' users in one query | `board.max_tasks` (default **500**); above it the page says "Showing N of M tasks" (`manage/_task_window_notice.html.twig`, variable `taskWindow`) and counts the board's tasks with one `COUNT` query |
| Task page and panel | The task with board, column and parent, then one query per relation the page shows (members + users, links, documents, dependencies + their tasks, history + users, time entries); navigation, subtasks and dependency choices reuse the bounded board tasks | Fixed number of queries per task |
| Comments | One query per task (authors fetched with them); the board and list counters are one grouped query | — |

A host that aliases `TaskRepositoryInterface` to its own repository without `BoundedTaskRepositoryInterface` keeps the
1.20 behaviour (every task of the board). Since 3.35 see also [your own task repository](#your-own-task-repository-since-335).

```yaml
nowo_task_board:
    board:
        max_tasks: 1000   # very large boards; keep it bounded
```

Since 3.34 the board page itself:

```yaml
nowo_task_board:
    board:
        top_level_only: true
        cards:
            max: 5000          # top-level cards on the board page
            model: auto        # view unless a card template is overridden
            menu: auto         # shared unless _task_menu / _task_card is overridden
            progressive: true  # first_batch cards per column, the rest in batches
            first_batch: 50
            batch_size: 100
            prefetch: visible  # or eager
```

With `trash.enabled: false` the live-order indexes `task_board_tasks_board_live_order_idx` and
`task_board_tasks_column_live_order_idx` are created without `trashed_at`.

Since 3.35 the List, the Gantt and the task page (TB-VIEWS-ALL-TASKS):

```yaml
nowo_task_board:
    board:
        views:
            query: auto        # legacy = the 3.34 queries and pickers
            pickers: auto      # remote | choices; auto = remote unless _add_task_modal / _task_dependency_dialog is overridden
            list:
                progressive: false  # true = first_batch rows per group, the rest drawn in batches (nothing fetched)
                first_batch: 100
                batch_size: 200
    security:
        access_batch: null     # service id of a TaskBoardAccessBatchInterface (many tasks in one call)
```

| Option | Default | Description |
|--------|---------|-------------|
| `board.views.query` | `auto` | `auto`: the logged time of the List, Gantt and task page rows is one `SUM … GROUP BY task_id` query (no time entry collection per row), the Gantt links one query, the task page reads its task's family with one recursive query and the board order as ids (prev / next load two tasks), and the pickers below are remote. Measured on 510 and 650 tasks: List 13 and 13 queries (legacy 512), Gantt 10 and 10 (legacy 1008), task page 21 and 21 (a TASK_ACCESS_CHECK listener without `security.access_batch` is asked about every task of the board, loaded for it). `legacy`: the 3.34 queries and pickers; the @mention candidates (one query), the request's board verdicts and the List's shared menu are not part of this option. A host with its own task repository: see below. |
| `board.views.pickers` | `auto` | `remote`: the Add task dialog's parent and the Add dependency dialog's task are searched as the user types (UiKit combobox on `routes.task_choices`, `/api/taskboard/v1/board/{boardId}/task-choices`, at most 20 tasks per answer, only tasks the user may pick, in board order, the task with the typed number first; the parent field is left out when there is none). The matches the user may not pick are stepped over, up to 2 040 matches per search (40, then 4 × 500, read only while the answer is not full): a task of theirs behind more than that many others needs more of its title, or its number. Text typed without picking (no JavaScript) names a task only when one task alone has it, as its number (`12`, `#12`, or `PRJ-12` with the board's own prefix) or as its whole title; letter case in titles is compared as the database does (SQLite folds ASCII letters only); `choices`: a list of every task of the board (3.34). `auto` keeps `choices` when the host overrides one of the two dialog templates. |
| `board.views.list.progressive` | `false` | `true`: each List group draws `first_batch` rows; the others wait in an inert `<template>` and are drawn `batch_size` at a time between frames. The first filter, sort or fold input draws every row first. |
| `security.access_batch` | `null` | A `TaskBoardAccessBatchInterface` service: `canViewMany()` / `canEditMany()` decide many tasks of one board in one call (the List and board menus, the pickers, the other tasks a task page names, the relations of a Task API page). Its answer is final for the ids it gets; an id left out is refused. It is asked only about boards the user may view, at most 500 ids per call. |

The board view verdict (BOARD_ACCESS_CHECK `view`) is asked once per request for each user (class and id) and board. It is
kept in the request's attributes and dropped after every Doctrine flush and on a new security token. While a
transaction is open on any connection that DoctrineBundle configures, savepoints and nested transactions included, the verdict is neither
kept nor used and the event is asked every time (once per task on a page drawn inside a transaction, as before 3.35); a
verdict from before the transaction answers again after it, unless a flush dropped it. A membership written without a flush
(DBAL, a bulk DQL update) does not drop it: call `TaskBoardAccessVerdicts::forget()` after the write, once its transaction
has ended, when the same request reads on. Do the same after the rollback of a transaction begun elsewhere (the native PDO
object, a connection you build yourself). The manage, column, import and connection events are
dispatched every time; the view and read-only verdict those decisions start from is the kept one.

#### Your own task repository (since 3.35)

`auto` never reads past a host's `TaskRepositoryInterface`. It is decided when the container is built: when that
interface is aliased to, or decorated by, a class of the host, each new read port is used only when the host serves it.

| Port | Without it |
|------|------------|
| `TaskPageTreeInterface` | The task page loads the board's tasks through the repository (3.34) |
| `TaskChoiceSearchInterface` | `pickers: choices` (the 3.34 lists), also when `remote` is configured; the search route answers 404 |
| `TaskTimeTotalsInterface` | Each task's time entries (3.34) |
| `TaskDependencyLinksInterface` | Each task's dependencies (3.34) |

The host serves a port when its repository implements it (every decorator of the chain, when there are several), or when it
aliases or decorates the port itself. A repository built by a factory counts as one without the ports. The bundle's
`DoctrineTaskPageTree`, `DoctrineTaskChoiceSearch`, `DoctrineTaskTimeTotals` and `DoctrineOrmTaskDependencyRepository` can
be injected to delegate to; a repository that narrows the tasks must apply its rule to what they return.

### Logging (since 1.21)

REQ-OBS-001: the bundle logs through the autowired `Psr\Log\LoggerInterface` (a `NullLogger` when the container has
none). Route it with Monolog like any `app` log:

| Level | Message | Context |
|-------|---------|---------|
| info | `TaskBoard write: {action}` | `bundle`, `action` (route key, e.g. `task_move`), the ids of the board objects (`board_id`, `task_id`, `column_id`, …), counts |
| warning | `TaskBoard write refused: {reason}` | `bundle`, `reason` (`csrf_invalid`), `route` |
| info / warning | `TaskBoard import started` / `finished` / `refused` | `bundle`, `board_id`, `task_id`, `source`, `bytes`, created / skipped / columns / dependencies / warnings / errors counts |
| error | `TaskBoard import failed` | same, plus the exception class |

Never logged: user ids, names or e-mails, task titles, descriptions, comments, link URLs, uploaded file names or
contents, CSRF tokens. See [SECURITY.md](SECURITY.md#logging-and-personal-data).

### Comments (since 1.16)

| Option | Default | Description |
|--------|---------|-------------|
| `comments.readers_can_comment` | `true` | People who may read a task but not edit it (read-only boards) may comment (comment-only access). `false` = editors only |
| `comments.cause_labeler` | `null` | Since 2.10 (spec 216): service id of a `Comment\TaskCommentCauseTextInterface`: how a comment shows why it was written (`TaskChangeContext`, e.g. an automation rule); null = no cause is shown |
| `comments.mention_resolver` | `null` | Service id of a `Nowo\TaskBoardBundle\Comment\TaskMentionCandidatesProviderInterface`: who may be @mentioned (the people who can read the task). `null` = the board's assignable users, else its creator and task members |

### Gantt (since 1.15)

| Option | Default | Description |
|--------|---------|-------------|
| `gantt.week_start` | `monday` | First day of the week (`monday` or `sunday`): the columns of the Weeks scale and the week separators of the Days scale |
| `gantt.week_start_resolver` | `null` | Service id of a `Nowo\TaskBoardBundle\Gantt\WeekStartResolverInterface` answering the week start per request (e.g. a user preference). `null` = `gantt.week_start` |

```yaml
nowo_task_board:
    gantt:
        week_start: sunday                                  # every user
        week_start_resolver: App\Task\UserWeekStartResolver  # or per user
```

See [Gantt scales and week start](USAGE.md#gantt-scales-and-week-start).

### Rich description editor (Tiptap profile `task`)

When `nowo-tech/tiptap-editor-bundle` is installed, `TaskFormType` renders the description with the Tiptap profile **`task`**. The bundle seeds that profile automatically (prepend) unless your app defines `nowo_tiptap_editor.profiles.task` itself:

```yaml
# Seeded by TaskBoardBundle — no host config needed
nowo_tiptap_editor:
    profiles:
        task:
            variant: simple
            toolbar: true
            min_height: 220px
            form_theme: <your default profile's form_theme, when set>
```

To customise it, declare the profile in `config/packages/nowo_tiptap_editor.yaml` (your definition wins and nothing is seeded):

```yaml
nowo_tiptap_editor:
    profiles:
        default:
            form_theme: bootstrap_5_layout.html.twig
        task:
            variant: notion
            min_height: 320px
            form_theme: bootstrap_5_layout.html.twig
```

Without the Tiptap bundle the description falls back to a plain `<textarea>`.

## TimeTrack integration (optional)

When [TimeTrack Bundle](https://github.com/nowo-tech/TimeTrackBundle) is installed, the extension registers these service aliases:

| Alias | Service |
|-------|---------|
| `nowo_task_board.task_provider` | `TaskBoardTaskDirectory` (since 2.28.0; TimeTrack's framework-free `TaskDirectoryInterface`) |
| `nowo_task_board.team_context_provider` | `TaskBoardTeamDirectory` (since 2.28.0; TimeTrack's framework-free `TeamDirectoryInterface`) |

Since 2.28.0 TaskBoard needs TimeTrack 1.23 or later (`^1.23 || ^2.0`). The 1.x classes `TaskBoardTaskProvider` and
`TaskBoardTeamContextProvider` (deprecated since 2.28.0) were removed in 3.0.

Wire them in `nowo_time_track` config — see [INSTALLATION.md](INSTALLATION.md).

If TimeTrack is not installed, no aliases or bridge services are registered.

### Log time into a host store (since 3.13)

```yaml
nowo_task_board:
    time_entries:
        host_store: App\Tasks\Infrastructure\TimeTrackTaskTimeStore   # a Service\TaskTimeHostStoreInterface; null (default) = the bundle's own entries
```

With `host_store` set, the task page's *Log time* and the Task API's `ManualTaskApiTimeEntries::log()` write into that
service (no `task_board_task_time_entries` row), and the task's Time section lists its rows beside the bundle's. See
[USAGE](USAGE.md#log-time-into-a-host-store-since-313).

See [Import export guides](import/README.md) for step-by-step ClickUp, Jira, and Trello export instructions.

## Task import

Import tasks from ClickUp, Jira, or Trello exports. Route defaults:

| Key | Default path | Default name |
|-----|--------------|--------------|
| `routes.board_import` | `/tools/task-board/board/{boardId}/import` | `nowo_task_board_board_import` |

Template override: `nowo_task_board.templates.import` (default `@NowoTaskBoardBundle/manage/import.html.twig`).

### Assignee resolver

By default, `NullTaskImportUserResolver` ignores assignee emails. Replace the alias to map emails to users:

```yaml
services:
    App\TaskBoard\ImportUserResolver: ~

    Nowo\TaskBoardBundle\Import\TaskImportUserResolverInterface:
        alias: App\TaskBoard\ImportUserResolver
```

### Custom importers

Implement `TaskImporterInterface` and tag the service:

```yaml
services:
    App\TaskBoard\CustomImporter:
        tags: [{ name: nowo_task_board.task_importer }]
```

Since 1.22 every import is an idempotent upsert ([Re-importing](import/README.md#re-importing-idempotent-upsert-since-122)).
A custom importer must return the same `ImportedTaskDto`s for the same file (read dates with
`ImportFieldMapper::parseDate()`, never "now"), leave a field null / empty when the source has no value (a re-import
then keeps the task's value), and set `hasPriority: false` when the row has no priority. Its rows are matched under the
scope of the `TaskImportSource` it supports.

### Assignees by name (since 1.22)

Rows that name assignees instead of giving an e-mail (ClickUp, Jira, Trello, the own format) are resolved through
`assignee_provider` (`TaskAssigneePolicyInterface::assignableUsers()` of the board): the one user whose display name
(`UserLabel::of()`: `displayName`, `fullName`, e-mail, username, identifier) equals the name, ignoring case and
spaces. Without an `assignee_provider`, names are not resolved and the import warns.

### Import limits (since 1.22)

```yaml
nowo_task_board:
    import:
        max_rows: 5000          # rows (tasks) per file; a larger file is refused
        max_cell_length: 65536  # bytes per CSV cell; a file with a longer cell is refused
        max_columns: 512        # since 1.22.1: columns of a CSV header or row; a wider file is refused
        max_cells: 1000000      # since 1.22.1: cells of a CSV file (columns × rows, empty ones too); a larger file is refused
        max_json_nodes: 4000000 # since 1.22.1: weight of a JSON file before decoding (about 16 bytes of peak decoded memory per unit)
```

Every limit is checked before anything is built (CSV: one pass over the raw bytes; JSON: before `json_decode()`, and
the items again before they are mapped). Blank CSV lines count as rows. Raise the limits together with PHP's
`memory_limit`. The errors are translated
(`task_board.import.error.*`).

Measured through the import controller with a production kernel (no query logging) and an 18 MB request baseline,
an import keeps a flat memory since 1.22.2 (tasks are written in batches of 200), and a `memory_limit` of 128 MB takes:

- **CSV:** 5 000 rows, the default `max_rows` (peak +32 MB);
- **Trello JSON:** 5 000 cards with their checklists and no actions (≈ 5.7 MB, weight ≈ 3.1 M; peak +68 MB);
  a board export with its actions (Trello adds the last 1 000 by default) weighs more: 5 000 cards plus 1 000 actions weigh about 4.3 M and are refused cleanly; export without actions, or set `max_json_nodes: 4500000` with a `memory_limit` of 256 MB;
- **the bundle's JSON:** 5 000 tasks;
- **ClickUp API JSON:** about 2 700 tasks (≈ 5.7 MB; peak +61 MB). A 5 000-task export (10.5 MB, weight ≈ 7.4 M)
  is refused cleanly by the default weight: decoding it alone needs more than 128 MB. Import it with
  `max_json_nodes: 7500000` and a `memory_limit` of 256 MB.

The default `max_json_nodes` (4 000 000) keeps every hostile JSON shape the audits tried under +70 MB at that limit.
A host whose requests already use more than about 55 MB before the import should lower `max_json_nodes` (to about 2 500 000) or raise `memory_limit`.

- **Jira "all fields" CSV exports** (about 250–300 columns × 5 000 rows = 1.25–1.5 M cells): `max_cells: 2000000`
  (and `max_columns: 1024` past 512 columns), or export fewer columns; a kept cell costs about 70 bytes, so raise
  `memory_limit` with it.

An import runs in one database transaction: if it fails anywhere, nothing of it is kept. Two imports into the same board at the same time can each create a task for the same source id (they do not lock the board; this was already so before 1.22.2): import one file at a time.

See [UPGRADING](UPGRADING.md#to-1300) for the measurements.

### Cross-board lookup (since 1.22)

`Nowo\TaskBoardBundle\Import\TaskImportLinkFinderInterface` (default `DoctrineTaskImportLinkLookup`) tells the import
which source ids (and fingerprints of rows without an id) are already imported into another board of the same
tenant; those rows are skipped. The bundle's own format is not checked. Alias it to
your own service to change the rule (return `[]` to allow copies across boards).

## Provider sync (since 1.23)

Opt-in: with `enabled: false` (the default) there are no sync routes, services, Doctrine mapping or header change. See
[sync.md](sync.md).

Since 3.1.0 *Connect with ClickUp* (OAuth) needs **no bundle key**: the host owns the flow and passes its instance-wide
ClickUp app's client id and secret to `Sync\OAuth\ClickUpOAuthClient` on each call. Keep them as instance runtime
settings (InstanceSettings: env by default, DB switchable, the secret encrypted), never in configuration files committed
to a repository. Redirect URIs on `http://localhost` / `127.0.0.1` are accepted only with `kernel.debug`. See
[sync.md](sync.md#connecting-clickup-with-oauth-since-310).

Since 3.16.0 (TB-SYNC-CREATOR, Beacon spec 208 FR-010) the remote creator of an imported task outside the task page:

```yaml
nowo_task_board:
    sync:
        creator:
            on_cards: false   # true = a card shows "<name> · <provider>" when its creator there is no member here
            on_list: false    # true = the List's Created by column (ticked by the viewer) and Created by filter
```

| Option | Default | Description |
|--------|---------|-------------|
| `sync.creator.on_cards` | `false` | The board card of an imported task whose creator in the provider is no member here (external, unmatched, or mapped to someone without access to the board) shows *<name> · <provider>* and the *no access to this board* badge; a forgotten person reads *Former <provider> user #n*. One query per board page. |
| `sync.creator.on_list` | `false` | The List gains a *Created by* column (shown when the viewer ticks *Show creator*, remembered per board) and a *Created by* filter: the host users and the provider people who created the listed tasks (`user:<id>` / `person:<id>`), names only. One query per list page. |

Since 3.2.0 (CU-2) the guided import from ClickUp (import plans) and the shared per-token request budget:

```yaml
nowo_task_board:
    sync:
        plans:
            enabled: false             # true = the import plan routes and "Import from ClickUp" (users granted import_plan)
            runner: null               # a Sync\Plan\ImportPlanRunnerInterface; null = Messenger runner when enabled, else inline
            inline_slice_seconds: 20   # one inline slice (keep it below max_execution_time)
            messenger:
                enabled: false         # Q-CU-9: RunImportPlanSlice on the host's bus (needs symfony/messenger)
                slice_seconds: 120     # one queued slice (at most 300: half the 10-minute takeover window)
            keep_days: 90              # Q-CU-13: finished plans and abandoned drafts are pruned after this
            preview_max_pages: 3       # task pages the preview reads per board; beyond them counts are estimated
            preview_max_requests: 60   # provider requests one preview page view may make; later boards are shown unread
            preview_seconds: 15        # seconds one preview page view may read from the provider
            max_items: 200             # the most boards one plan fills
        rate_limit:
            enabled: true              # the per-token budget shared by every process (ClickUp: 100 requests a minute)
            storage: null              # a PSR-6 pool every process shares (Redis across servers); null = cache.app
            default_limit: 100         # until the provider's X-RateLimit-Limit is seen
            margin: 0.1                # share of the limit left unused
```

The ten routes `import_plans`, `import_plan_new`, `import_plan`, `import_plan_step`, `import_plan_start`,
`import_plan_progress`, `import_plan_cancel`, `import_plan_resume`, `import_plan_delete` and `import_plan_report`
(`routes.*`, paths under `/tools/task-board/import-plans`) exist only with `sync.enabled` and `sync.plans.enabled`; the
templates are `templates.import_plans` and `templates.import_plan`. See
[sync.md](sync.md#guided-import-from-clickup-import-plans-since-320).

```yaml
nowo_task_board:
    sync:
        enabled: false
        credential_resolver: ~        # REQUIRED when enabled: ProviderCredentialSourceInterface service id
        attachment_storage: ~         # SyncedFileStorageInterface; null = files refused (storage_disabled)
        inline_image_rewriter: ~      # SyncedImageRewriterInterface; null = MapInlineImageRewriter
        limit_checker: ~              # SyncQuotaPolicyInterface (host quotas); null = none
        runner: ~                     # SyncRunnerInterface (e.g. Messenger); null = InlineSyncRunner
        actor_resolver: ~             # SyncActorProviderInterface; null = request user, else who linked the board (disabled users refused, 1.24)
        actor_checker: ~              # since 1.24: UserCheckerInterface run with checkPreAuth() on the default resolver's actor
        providers:
            clickup:
                enabled: true
                attachment_hosts: ['*.clickup-attachments.com', 'attachments.clickup.com', 'attachments2.clickup.com']
            jira:                     # since 3.12.0: Jira Cloud with an API token (`basic` credentials); since 3.18.0 also
                                      # OAuth 2.0 (3LO, `oauth` credentials with `site` + `cloud_id`) and the
                                      # JiraOAuthClient service (no key: the Atlassian app's id / secret live in the host); see sync.md
                enabled: false
                attachment_hosts: ['*.atlassian.net', 'api.media.atlassian.com']
            trello:                   # since 3.19.0: Trello with an API key + token (`key_token` credentials); see sync.md
                enabled: false
                attachment_hosts: ['trello.com', 'api.trello.com', 'trello-attachments.s3.amazonaws.com', 'd2k1ftgv7pobq7.cloudfront.net']
        http:
            client: ~                 # an untraced HttpClientInterface service (proxy); null = the bundle's own client
            timeout: 10               # idle seconds per API call
            max_duration: 30          # seconds per API call
            max_response_bytes: 8388608
            max_inline_wait: 30       # a longer rate-limit wait pauses the run (rate_limited, resumable)
        attachments:
            enabled: true
            max_bytes: 26214400       # per file
            max_bytes_per_run: 1073741824
            max_redirects: 3
            allowed_mime_types: [image/png, image/jpeg, image/gif, image/webp, application/pdf, text/plain, text/csv, …]
        max_tasks_per_run: 5000       # reaching it pauses the slice (resumable)
        max_pages_per_run: 1000       # since audit EG-L2: task pages of one run over all its slices; past it the run fails
        max_comments_per_task: 500
        max_description_length: 100000
        max_archive_ratio: 0.5        # the mass-archive guard
        history_keep: 50              # runs kept per board
        container_cache_ttl: 300      # seconds a level of the container browser is cached (cache.app)
        inline_slice_pages: 5         # task pages the inline runner writes per request
        progress:
            poll_interval_ms: 2000
        badge:
            connect_link: true        # since 1.25.2: false = an unlinked board shows no badge (no "Connect provider" link)
            progress: false           # since 1.26.3: true = the bundle's badge shows a determinate bar of the running run
            style: badge              # since 2.5.0: badge | strip (one UiKit notice with the status, a progress bar while a run goes, Refresh and Connection)
        custom_fields:
            mode: typed               # since 1.27.0: typed (field definitions + typed values) | text (1.23 "Fields" document) | both
            exclude_types: []         # since 1.27.0: field types never imported, e.g. [email, phone, text]. Default: none (everything is imported); see SECURITY.md
        comments:
            max_reply_calls_per_run: 500 # since 1.27.0: requests for comment threads per run (0 = no replies); the rest is reported
        import_archived: true         # since 1.27.0: archived provider tasks are read and imported archived (false = 1.26)
        include_multi_list_tasks: false  # since 1.28.0: a ClickUp list source also reads tasks added to it from other lists (include_timl)
        full_sync_rereads_details: false # since 1.28.0: a full sync reads each task's detail again even if its date did not move
        people_bulk_former: false     # since 1.28.0: People page button "Mark every unmapped person as a former person"
        people_forget: false          # since 3.4.0: People page "Forget this person" (a SYNC_PERSON_FORGET_CHECK listener must allow it)
        unmatched_columns_choice: false # since 1.28.0: draw "Columns no status uses" on the link page (a posted value is accepted either way)
        status_history:
            max_calls_per_run: 200    # since 1.27.0: "time in status" requests per run for the tasks it writes (0 = never)
        # Since 1.25 (ClickUp full import; see sync.md):
        list_as_tag: false            # tag "list:<name>" on tasks of a folder / space source (an import plan's own "Lists become tags" choice wins, since 3.26.0, Q-IU-6)
        diagnostics:                  # since 3.28.0 (ClickUp P0): the diagnostic run and its Verification panel
            enabled: false            # with true: table task_board_sync_captures (UPGRADING), 3 routes, --diagnose
            mode: shape               # shape: key paths and types only; redacted: also values (text cut, ids/secrets/people removed)
            samples_per_kind: 5       # 1..20 answers kept per kind (teams, tasks, comments, ...), 64 KiB each
            ttl_days: 7               # 1..30; older samples are removed on the next diagnostic or sync run; only the latest run is kept
        backlog:                      # since 3.31.0 (ClickUp P1): per-run budgets, the rest drained by the next runs (sync.md "Backlog")
            enabled: false            # with true: table task_board_sync_backlog (UPGRADING), "Still pending" on the connection page
            max_items_per_run: 200    # 1..10000 units one run drains (a task revisited, or one time-in-status request)
            max_attempts: 5           # failed attempts before a row is unavailable (asked again a day later)
            retry_seconds: 3600       # wait before a failed row is tried again
        raw_archive:                  # since 3.31.0 (ClickUp P5): texts cut to fit, kept whole by the host
            service: ~                # SyncRawArchiveInterface service id; null = NullSyncRawArchive (nothing kept)
            max_bytes: 16777216       # larger payloads are not sent (archive.too_large)
        lookup:
            cache_pool: ~             # PSR-6 pool for the list search (300 s, keyed by a hash of the connection ref); null = no cache
        people:
            resolver: ~               # SyncPersonDirectoryInterface; null = DefaultSyncPersonResolver (1.23 e-mail semantics, one directory per board)
            require_verified_email: true   # false = an unverified e-mail match is applied as `auto` (1.23 parity)
            reassign_batch_size: 500  # 50–2000
            # Since 1.27.0 (TB-SYNC-2): the People page / step (see sync.md "People page and step")
            step: false               # true = linking scans the people and opens the People page; its save starts the import
            inviter: ~                # PeopleInvitationInterface ("Invite by e-mail"); null = no invite option
            page_size: 50             # people per page (10–200)
            candidate_limit: 200      # host users offered per select (1–1000)
            reapply_seconds: 10       # seconds a save (and the end of each sync) spends re-applying changed mappings (0–60)
            scan:
                max_task_pages: 1     # 1–5
                max_comment_tasks: 10 # 0–50
                time_window: true     # one 30-day window in the pre-scan with an admin token
        watchers:
            enabled: true
            max_detail_calls_per_run: 500   # GET task/{id} (E5) for rows without watchers / checklists
        checklists:
            enabled: true
            max_items_per_run: 2000   # new checklist subtasks per run (also asked from sync.limit_checker)
        time_entries:
            sink: ~                   # ImportedTimeEntryReceiverInterface; null = the time phase never runs
            window_days: 30           # 1–30
            max_assignees_per_call: 25     # 1–100 (upstream limit TO CONFIRM)
            max_entries_per_window: 10000  # at or above it the window is halved (upstream cap TO CONFIRM)
            max_windows_per_run: 200
            fallback_max_tasks_per_run: 500
            max_calls_per_run: 500    # time-entry requests per slice, splits included (then the run pauses)
```

Since 1.25 the sync tables gain a people directory (schema in [UPGRADING — To 1.25.0](UPGRADING.md#schema-change-with-syncenabled-true-only)).

New routes (configurable like the others, copied under `tenancy.tenant_paths`): `board_connection` (GET),
`board_connection_containers`, `board_connection_link`, `board_connection_refresh`, `board_connection_cancel`,
`board_connection_unlink` (POST, CSRF), `board_connection_progress` (GET, JSON), and `task_restore` (POST, always on).
Since 2.22.0 `task_menu` (`POST /tools/task-board/menu/task`, CSRF `task_board_task_menu`, same origin only, always on)
takes the writes of the task menus.
New templates: `connection`, `connection_containers`, `connection_badge`, `connection_progress`, `connection_history`;
since 1.27.0 `connection_people` (the People page) and `connection_people_summary` (its line on the connection page).
Since 1.27.0 the routes `board_connection_people` (GET) and `board_connection_people_save` (POST, CSRF) are added.
Since 1.28.0 `board_connection_people_former` (POST, CSRF) is added; it answers 404 unless `sync.people_bulk_former` is true.
Since 3.4.0 `board_connection_people_forget` (POST `…/connection/people/{personId}/forget`, CSRF id
`task_board_connection_people_forget`) is added; it answers 404 unless `sync.people_forget` is true, and 403 unless a
`TaskBoardEvents::SYNC_PERSON_FORGET_CHECK` listener allows it (deny by default).
Since 3.28.0 (ClickUp P0) `board_connection_diagnose` (POST `…/connection/diagnose`, CSRF id
`task_board_connection_diagnose`), `board_connection_diagnostics` (GET `…/connection/diagnostics.json`) and
`board_connection_diagnostics_delete` (POST `…/connection/diagnostics/delete`, CSRF id
`task_board_connection_diagnostics_delete`) are added only with `sync.diagnostics.enabled`; the connection page includes
`manage/_connection_diagnostics.html.twig` (variable `diagnostics`).
Since 1.27.0 the partials `manage/_connection_completeness.html.twig` (variable `completeness`, on the connection page)
and `manage/_task_sync_details.html.twig` / `_task_sync_fields.html.twig` (task panel) are included by the bundle's
templates; a host with its own `templates.connection` includes the first one itself.
`sync.import_archived` and `sync.status_history.max_calls_per_run` cost provider requests: one more pass (at least one
request per run) and one request per task written, see [sync.md](sync.md#everything-a-clickup-task-has-since-1270).

Since 1.25.2, `sync.badge.connect_link: false` hides the board / list / Gantt header badge of an **unlinked** board
(the *Connect provider* link and its strip) for hosts that offer the connection elsewhere (e.g. an import menu linking
`board_connection`); a linked board keeps its badge. Default `true` renders exactly as 1.25.1. No template override is
needed; the bundle partial reads the Twig global `nowo_task_board_sync_badge_connect_link`, which a host's own
`templates.connection_badge` partial may read too.

Since 2.5.0 (TB-16), `sync.badge.style: strip` draws the connection as one UiKit notice strip
(`manage/_connection_strip.html.twig`, through the default `templates.connection_badge`): provider · list and the status on
the left, UiKit's `progress` partial while a run is going (with `sync.badge.progress: true`, determinate and polled for whoever
manages the connection; otherwise, and for readers, indeterminate and never polled), *Refresh* and *Connection* on the
right. The Twig global
is `nowo_task_board_sync_badge_style`.

Since 1.26.3 (TB-SYNC-1) the badge data (`nowo_task_board_connection(board)`) also carries the running run:

| Key | Value |
| --- | --- |
| `activeRunId` | id of the run in progress (running or paused), else `null` |
| `progressUrl` | `board_connection_progress` of that run, **only for users who may manage the connection** (the endpoint answers 404 to the others), else `null` |
| `total` / `processed` | the run's latest counters (`total` is `null` when the provider gave no task count: indeterminate bar) |
| `pollInterval` | `sync.progress.poll_interval_ms` |
| `progress` | `sync.badge.progress` |

A host badge can hand them to the bundle's `nowo-task-board-sync-progress` Stimulus controller (targets `bar`, `status`,
`done`, optional `cancel`; values `url`, `interval`): the bar fills from the polled counters, the polite live region
changes at most every 5 s, and the `done` element is shown when the run ends.

```twig
{% if sync.running and sync.progressUrl %}
    <div data-controller="nowo-task-board-sync-progress"
         data-nowo-task-board-sync-progress-url-value="{{ sync.progressUrl }}"
         data-nowo-task-board-sync-progress-interval-value="{{ sync.pollInterval }}">
        <progress {% if sync.total %}max="{{ sync.total }}" value="{{ min(sync.processed, sync.total) }}"{% endif %} data-nowo-task-board-sync-progress-target="bar"></progress>
        <p role="status" aria-live="polite" aria-atomic="true" data-nowo-task-board-sync-progress-target="status">…</p>
        <a href="{{ path(nowo_task_board_route('board_connection'), {boardId: board.id}) }}" hidden data-nowo-task-board-sync-progress-target="done">Show the result</a>
    </div>
{% endif %}
```

`sync.badge.progress: true` makes the bundle's own `_connection_badge.html.twig` render that bar (the default `false`
renders as 1.26.2).

### Timeout hierarchy (FrankenPHP / PHP-FPM, REQ-RUNTIME-001)

The only blocking I/O of the bundle is the provider sync (outbound HTTP to the provider API and attachment downloads).
Every call is bounded, and a run is split into resumable slices, so no request waits for a whole import:

| Layer | Bound | Where |
| --- | --- | --- |
| One API call | `sync.http.timeout` (idle, default 10 s) and `sync.http.max_duration` (total, default 30 s) | `ProviderHttpClient` |
| Rate-limit wait inside a request | `sync.http.max_inline_wait` (default 30 s); a longer wait pauses the run (`rate_limited`, resumable) | provider adapters |
| One inline slice | `sync.inline_slice_pages` task pages per request (default 5), plus the per-run caps (`max_tasks_per_run`, `max_pages_per_run`, attachment byte caps) | `InlineSyncRunner` |
| One import plan slice | `sync.plans.inline_slice_seconds` (default 20 s) inline, `sync.plans.messenger.slice_seconds` (default 120 s) queued | `InlinePlanRunner`, `RunImportPlanSliceHandler` |
| PHP | `max_execution_time` of the host, **above** the worst inline slice | host `php.ini` |
| HTTP server | FrankenPHP / Caddy `write` timeout (or the FPM / proxy read timeout), **above** PHP's limit | host Caddyfile / proxy |

Keep the order **operation < PHP < server**: lower `inline_slice_pages` (or raise PHP's limit) if one slice of your
provider can exceed `max_execution_time`. For long imports set `sync.runner` to a Messenger runner, so slices run in a
worker instead of an HTTP request. A failed or paused slice leaves a stored cursor; the next slice resumes from it, and
the `TaskBoardSyncCommand` CLI runs a board to completion with the same caps.

## Assets

The bundle ships Stimulus controllers built to `src/Resources/public/js/task-board.js` (asset package `nowo_task_board`, installed under `public/bundles/taskboard/`).

Rebuild after changes:

```bash
pnpm install && pnpm run build
```

## Move and duplicate (since 2.3)

| Key | Default | What it does |
| --- | --- | --- |
| `move.enabled` | `false` | The routes `task_move_board` and `task_duplicate`, and the panel's two actions |
| `move.max_subtasks` | `200` | The most subtasks a move or a duplicate carries; more is refused with the count |
| `move.targets` | `null` | Service id of a `Move\TaskBoardTargetIdsInterface`. null: the active boards of the task's tenant the user may edit |
| `routes.task_move_board` | `/tools/task-board/task/{taskId}/move-board` | With `move.enabled`. GET, POST |
| `routes.task_duplicate` | `/tools/task-board/task/{taskId}/duplicate` | With `move.enabled`. GET, POST |
| `web_ui.templates.task_move` / `task_duplicate` | `@NowoTaskBoardBundle/manage/task_move.html.twig` / `task_duplicate.html.twig` | The two pages |

## Recurring tasks (since 2.3)

| Key | Default | What it does |
| --- | --- | --- |
| `history.cause_labeler` | `null` | Since 2.3 (spec 216): service id of a `History\TaskChangeCauseTextInterface`; null = the history shows no cause |
| `recurrence.enabled` | `false` | The two tables, `TaskRecurrenceManager`, the Repeat section, page and icon, and the routes below |
| `recurrence.max_subtasks` | `200` | The most subtasks an occurrence copies; a series over it is refused |
| `routes.task_recurrence` | `/tools/task-board/task/{taskId}/recurrence` | GET, POST |
| `routes.task_recurrence_action` | `/tools/task-board/task/{taskId}/recurrence/{action}` | POST; `pause`, `resume`, `stop`, `skip`, `unskip` |
| `web_ui.templates.task_recurrence` | `@NowoTaskBoardBundle/manage/task_recurrence.html.twig` | The Repeat page |

## Trash (since 3.15)

Beacon spec 274. Opt-in: with `enabled: false` nothing is mapped, registered or rendered, and every delete is final.
See [USAGE](USAGE.md#trash-restore-and-delete-for-good-since-315) and [UPGRADING "To 3.15.0"](UPGRADING.md#to-3150).

| Key | Default | What it does |
| --- | --- | --- |
| `trash.enabled` | `false` | Delete moves to the trash (web, Task API, operations): the trash columns of boards and tasks (unmapped without it), the table `task_board_trash` (mapping group `trash`), `Trash\TaskBoardTrashInterface`, *Empty board*, the routes below, `nowo:task-board:trash:purge` and the API's trash routes |
| `trash.retention_days` | `30` | 1 – 3650: days a batch stays before the retention purge |
| `trash.retention_resolver` | `null` | Service id of a `Trash\TaskBoardTrashRetentionInterface` (days per tenant, asked on every run). null: `retention_days` |
| `trash.purge_permission` | `null` | Service id of a `Trash\TaskBoardTrashPurgePermissionInterface` (who may *Delete for good*, after the manage decision). null: every manager |
| `trash.page` | `true` | The bundle's trash page and its link on the index; false: the host's own page (`entries()`) |
| `trash.show_trashed_page` | `false` | A trashed board or task URL answers the *In the trash* page (status 404) instead of the plain 404 |
| `routes.board_empty` | `/tools/task-board/board/{boardId}/empty` | GET, POST |
| `routes.board_trash` | `/tools/task-board/trash` | GET (with `trash.page`) |
| `routes.board_trash_restore` | `/tools/task-board/trash/{batchId}/restore` | POST |
| `routes.board_trash_purge` | `/tools/task-board/trash/{batchId}/purge` | GET, POST |
| `web_ui.templates.board_empty` / `board_trash` / `board_trashed` | `@NowoTaskBoardBundle/manage/board_empty.html.twig` / `board_trash.html.twig` / `board_trashed.html.twig` | The pages |

## Task templates (since 2.16)

Beacon spec 234, FR-061. Opt-in: with `enabled: false` nothing is mapped, registered or rendered.

| Key | Default | What it does |
| --- | --- | --- |
| `task_templates.enabled` | `false` | The table `task_board_task_templates`, `Template\TaskTemplateManager`, the *Template* picker of the add-task dialog and, with `api.enabled`, `GET {api.prefix}/v2/list/{id}/taskTemplate` and `template_id` on a new task |
| `task_templates.permission` | `null` | Service id of a `Template\TaskTemplatePermissionInterface` (`canManage`, `canUse`). null: `DefaultTaskTemplatePermission` — a board's templates are managed with the right to manage the board (`canManageBoard`), a tenant's with `security.manage_roles` (anyone with `security.resource_scoping: false`), and a template is used with the right to add tasks to the board (`canEditBoard`) |

The schema change is additive (one new table): see [UPGRADING "To 2.16.0"](UPGRADING.md#to-2160). Both mapping types are shipped (`database.mapping_type: attribute` or `xml`, group `template`), and the private entity manager (`database.private_entity_manager: true`) covers the table too.

## Questions on tasks (since 2.23)

Beacon spec 242. Opt-in: with `enabled: false` nothing is mapped, registered, routed or rendered.

| Key | Default | What it does |
| --- | --- | --- |
| `task_questions.enabled` | `false` | The tables `task_board_task_questions`, `…_question_options`, `…_question_recipients`, `…_question_answers`; `Question\TaskQuestionManager` and `Question\TaskQuestionQuery`; the *Questions* section of the task page and drawer; the *Waiting for answer* badge and list filter; *Ask a question…* in the task menus; the routes `task_question_ask`, `task_question_answer`, `task_question_withdraw`, `task_question_publish` and `my_questions`; with `api.enabled`, the question routes of the Task API |
| `task_questions.recipient_resolver` | `null` | Service id of a `Question\TaskQuestionRecipientResolverInterface` (`candidates()`, `subjectIdsOf()`). null: `DefaultTaskQuestionRecipientResolver` — the task's @mention candidates as `user:<id>`, without the asker |
| `task_questions.external_answers` | `null` | Service id of a `Question\TaskQuestionExternalAnswerInterface`: the host-signed link where an external recipient answers (*Copy answer link* for the asker and the board's managers). null: none |
| `task_questions.decision_publisher` | `null` | Service id of a `Question\TaskQuestionDecisionPublisherInterface`: the *Publish decision* button of answered questions. null: none |
| `task_questions.reminders.enabled` | `false` | Since 3.17.0: the table `task_board_task_question_reminders`, `Question\Reminder\TaskQuestionReminder` and the command `nowo:task-board:questions:remind` (`--before`, `--after`, `--lookback`, `--limit`, `--dry-run`), which dispatches `nowo_task_board.question_due` (`TaskQuestionDueEvent`, `due_soon` / `overdue`) once per question, kind and due date. Schedule the command yourself |
| `task_questions.max_recipients` | `20` | 1 to 100 recipients per question |
| `task_questions.max_open_per_task` | `20` | 1 to 200 open questions per task |
| `task_questions.my_questions_per_page` | `25` | 10, 25, 50 or 100 rows per page of *My open questions* |

Routes (`routes.*`, each `path` and `name`; copied under `tenancy.tenant_paths` like every manage route):
`task_question_ask` (`/tools/task-board/task/{taskId}/question`), `task_question_answer`
(`…/question/{questionId}/answer`), `task_question_withdraw` (`…/withdraw`), `task_question_publish` (`…/publish`),
`my_questions` (`/tools/task-board/questions`). Template: `web_ui.templates.my_questions`.

Since 3.30.0 (Beacon D-20261226-14) `routes.my_questions.host_path` (default `null`) sets the path of the host-level
*My open questions* route only (`route_prefix` still applies), so a host can place it under its own menu (for example
`/tasks/questions` under a *Tasks* section) without moving the tenant copies, which keep being built from
`routes.my_questions.path`. The route name does not change, so links and menus keep working; a host that moves the
path should redirect the old one (301) itself if it was published. It must start with `/`. The schema change is additive
(four new tables): see [UPGRADING "To 2.23.0"](UPGRADING.md#to-2230). Both mapping types are shipped (group `question`),
user references by id work, and the private entity manager covers the tables too. See
[USAGE — Questions on tasks](USAGE.md#questions-on-tasks-since-223).

## Task numbers and calendar (since 2.1)

| Option | Default | Meaning |
| --- | --- | --- |
| `task_numbers.enabled` | `false` | A readable `#123` per task: the mapping of the counter and the ledger, the listener, `nowo:task-board:numbers-backfill`, the route `task_by_number` and the numbers on the pages |
| `task_numbers.scope` | `tenant` | `tenant`: one sequence per `TaskBoard::$tenantKey` (a board without one uses its id). `board`: one per board |
| `calendar.enabled` | `false` | The route `calendar` and `task_schedule`, and the Calendar tab |
| `calendar.day_annotation_provider` | `null` | Since 2.14.0: service id of a `Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotationProviderInterface` (working days, holidays, leave; see [USAGE](USAGE.md#calendar-working-days-holidays-and-leave-since-214)). `null`: the 2.13 calendar |
| `calendar.skip_non_working_days` | `false` | Since 2.14.0, with a provider: a dragged task lands on the next working day of the viewer |
| `calendar.events.timezone` | `null` | Since 2.24.0: the timezone the calendar shows the times of the calendar event sources in, and moves events by (an IANA name, e.g. `Europe/Madrid`). `null`: the PHP default timezone, read per request. See [USAGE](USAGE.md#calendar-events-of-other-sources-since-224) |
| `calendar.events.max_per_source` | `500` | Since 2.24.0: the most events one source draws on a page (1 to 5000); the rest are left out and logged |
| `routes.task_by_number` | `/tools/task-board/n/{number}` | With `task_numbers.enabled`. A tenant copy is `<tenant path>/n/{number}` |
| `routes.calendar` | `/tools/task-board/board/{boardId}/calendar` | With `calendar.enabled` |
| `routes.task_schedule` | `/tools/task-board/task/{taskId}/schedule` | With `calendar.enabled`. POST |
| `routes.calendar_event_reschedule` | `/tools/task-board/board/{boardId}/calendar/event-reschedule` | Since 2.24.0, with `calendar.enabled`. A form-encoded POST, JSON answer: moves an event of a calendar event source |
| `web_ui.templates.calendar` | `@NowoTaskBoardBundle/manage/calendar.html.twig` | The calendar page |
| `board.default_view_resolver` | `null` | May answer `calendar`, honoured with `calendar.enabled` |

**Calendar event sources (since 2.24.0).** A service implementing `Nowo\TaskBoardBundle\Calendar\CalendarEventSourceInterface`
(optionally `CalendarEventReschedulerInterface`) is tagged `nowo_task_board.calendar_event_source` by autoconfiguration; no
option names it. Without a source nothing changes. See [USAGE](USAGE.md#calendar-events-of-other-sources-since-224).

## New board (since 1.30)

All off by default, under `nowo_task_board.board`:

| Option | Default | What it does |
| --- | --- | --- |
| `icon` | `false` | The New board form asks for an icon. An icon a board already has always shows |
| `icon_form_type`, `icon_form_options` | `null`, `{}` | The icon widget, such as an emoji picker. The bundle's constraints always apply |
| `description_format` | `text` | `markdown` for new boards: rendered through `TaskTextRendererInterface`, which must escape, and folded after three lines |
| `description_form_type`, `description_form_options` | `null`, `{}` | The description widget, with no Twig override |
| `advanced_slug` | `false` | Folds the slug under *Advanced* and transliterates it |
| `scope_provider` | `null` | Service id of a `Nowo\TaskBoardBundle\Board\BoardScopeProviderInterface` |
| `tenant_label_provider` | `null` | Service id of a `Nowo\TaskBoardBundle\Board\BoardTenantLabelProviderInterface` |

**Who sees New board.** With a provider, any scope shows the button on the index, without asking `canCreateBoard()`. A scope that is always there, such as a personal one, therefore shows it to someone who only reads the tenant of the page. On a tenant's page where the user may not create, `scopes()` returns `[]`: `canCreateBoard()` then decides the button and the create route, and that page offers no other scope either. `[]` is not a denial: unless `canCreateBoard()` refuses that tenant, the button shows and the create route creates there without calling `resolve()`. Access stays the checker's, so a host whose rules live only in `resolve()` must put them in its access checker too.

**Scope step.** `scopes()` lists what the user may create in now; none means no step, one means step 1 is skipped. `BoardScope::$fields` are drawn per scope and posted as `task_board_form[scopeFields][<scope>][<field>]`; the bundle forces them to `required: false` and drops their `constraints`, because they sit in a branch the user may not have chosen, so `resolve()` validates. A select's choices still refuse a forged value. Without JavaScript all the fields show. `nowo-task-board-create-steps:step-shown` fires on the form when step 2 opens.

**Back button.** It carries `data-nowo-ui-dialog-back`, so a dialog that lifts it can place it; until then it sits with the other actions.

**Widgets in step 2.** A widget in step 2 mounts while the step is hidden. Tested in a real browser (Chromium) with `MilkdownEditorType` on 2026-11-07: it needs no mounting on reveal, typing and saving work after the step opens, after Back, and after a 422. A widget that measures itself can listen to `step-shown`.

## Multi-board task list (since 2.13)

All off by default, under `nowo_task_board.multi_board`. Usage, access rules and the export: [USAGE](USAGE.md#multi-board-task-list-since-213).

| Option | Default | What it does |
| --- | --- | --- |
| `enabled` | `false` | The routes `nowo_task_board_tasks` (`path`) and `nowo_task_board_tasks_export` (`<path>/export.{format}`, `csv` or `xlsx`), and their services. `false`: nothing is registered |
| `scope_provider` | `null` | Service id of a `Nowo\TaskBoardBundle\MultiBoard\MultiBoardScopeProviderInterface`. `null`: no board for anyone (deny by default) |
| `path` | `/tools/task-board/tasks` | Path of the list, after `route_prefix`. May hold route variables (`/organisations/{organisation}/tasks`), passed to the provider in `MultiBoardViewer::$context`. Must start with `/`; `{format}` is reserved. Never copied under `tenancy.tenant_paths` |
| `per_page` | `25` | Rows per page by default: 10, 25, 50 or 100 |
| `max_boards` | `500` | The most boards of one scope read (in the provider's order; the rest is left out and logged as a warning). Bounds the IN-list and the per-board access checks. Since 3.30.0 the task hierarchy binds the board list a fixed number of times (not once per ancestor level), plus the boards that hold a cross-board parent once per level: with few such boards, values up to 2000 fit SQLite's 32766 parameters; on SQLite keep it at most 1500 when many boards of a scope hold cross-board parents (about 33 000 parameters at 2000 boards and depth 10) |
| `scan_max_rows` | `10000` | The most tasks a label filter compares in PHP per page, workload or export (max 50000; an export reads them twice). Above it the page says the result is partial and the export sends `X-Task-Board-Export-Partial: 1` |
| `export.max_rows` | `5000` | The most rows of one export (max 100000) |
| `web_ui.templates.tasks` | `@NowoTaskBoardBundle/manage/tasks.html.twig` | The page |

Since 3.29 the task tree (`MultiBoardTaskHierarchyInterface`, see [USAGE](USAGE.md#task-hierarchy-since-329)) has no
option of its own: it follows `min(max_subtask_depth ?? 7, 10)` levels of sub-tasks and reads at most `scan_max_rows`
tasks for `labels()` (and `labelFacet()`, since 3.32.0, which says when it stopped there) and a label filter.

Protect `path` like the other manage routes in `security.yaml`. Runtime requirements: `nowo-tech/controller-kit-bundle`
(static CSV helpers; its bundle need not be registered) and `ext-zlib` (XLSX).

### Standard Symfony host

```yaml
# config/packages/nowo_task_board.yaml
nowo_task_board:
    multi_board:
        enabled: true
        scope_provider: App\Tasks\OrganisationBoardScope   # an autowired service of yours
```

### DDD / hexagonal host

Same options. The provider is an adapter of your infrastructure layer that maps your project memberships (by ids) to
`MultiBoardScopeEntry` values; nothing in it needs a Symfony, Doctrine or bundle entity type. Your application layer may
call `Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskListInterface` (autowirable alias) by ids, see
[USAGE](USAGE.md#ddd--hexagonal-host).

**Beacon** (organisation "All tasks"): `path: /organisations/{organisation}/tasks` (or the path of its organisation
area), `scope_provider` = an adapter that returns, for the organisation in the URL, the task boards of the projects where
the user holds the tasks-view permission, each with the project name as `label` and the project slug as `tenantSlug`.

## Header search and SearchKit groups (since 2.25)

```yaml
nowo_task_board:
    search_kit:
        enabled: true          # false = no SearchKit group of this bundle
        tasks:                 # the "tasks" group (task title and description); false = off
            sensitive: true    # titles and excerpts may hold personal data: off while SearchKit recents keep titles unrevalidated
        boards: true           # the "boards" group (board name); false = off
        priority: 40           # tag priority among the SearchKit providers (boards: one less)
        max_boards: 200        # 1-500: the most visible boards one search keeps, most recently changed first
        max_scanned_boards: 1000  # 1-10000: the most boards one search reads, in batches, to find them (at least max_boards)
        max_candidates: 100    # 1-1000: the most matching rows one search reads and checks (TASK_ACCESS_CHECK)
        description_min_length: 3  # 1-32 (2.26): shorter words match task titles only, never descriptions
        custom_fields: false   # since 3.3.0: words also match the tasks' native text field values (off: personal data, no index)
        comments: false        # since 3.25.0: words also match the tasks' comments that are not deleted (off: personal data); excerpt "Comment: …"
```

The header search services (`Search\Header\*`) are always registered. The SearchKit groups `tasks` and `boards` are
registered only when `nowo-tech/search-kit-bundle` 1.9 or later is installed (suggested and tested: ^1.11, which reports a bounded search as partial; it needs PHP 8.3; it is a `suggest`) and
`enabled` is true. SearchKit's own `nowo_search_kit.groups.tasks` / `.boards` (`enabled`, `priority`) switch or reorder
them as well. `enabled`, `tasks` and `boards` are read while the container is built: write `true` or `false`, not an environment
variable. With `tenancy.enabled`, a search outside a tenant page (SearchKit's own route, for instance) finds nothing
until a `TaskBoardEvents::SEARCH_SCOPE` listener names the viewer's current tenant (see
[USAGE](USAGE.md#header-search-since-225)). A search that stops at `max_boards` or `max_scanned_boards` is partial. Since 2.26, with `search.fulltext` on MySQL /
MariaDB the task search matches description words through the FULLTEXT index (`search.min_token_length` applies); the
other platforms keep an escaped `LIKE`. Since 3.25.0, with `search_kit.comments`, the same words also match the body of
the tasks' comments that are not deleted (through the comments' FULLTEXT index when `search.fulltext` and
`search.comments` are both on, else an escaped `LIKE`); a comment adds no access rule of its own, it is found only
through a task the viewer may see. Index DDL per platform: [UPGRADING](UPGRADING.md#to-3250).
