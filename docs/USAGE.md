# Usage

## Table of contents

- [Manage UI](#manage-ui)
  - [Task and column menus](#task-and-column-menus)
  - [Focus mode (since 2.22)](#focus-mode-since-222)
  - [Votes on cards (since 3.21)](#votes-on-cards-since-321)
- [Task operations](#task-operations)
  - [Move and duplicate (since 2.3)](#move-and-duplicate-since-23)
  - [Changing a task's parent (since 2.20)](#changing-a-tasks-parent-since-220)
  - [Why a change happens (since 2.3)](#why-a-change-happens-since-23)
  - [Recurring tasks (since 2.3)](#recurring-tasks-since-23)
  - [Task templates (since 2.16)](#task-templates-since-216)
  - [Deleting and renaming outside the UI (since 2.2)](#deleting-and-renaming-outside-the-ui-since-22)
- [TimeTrack integration (optional)](#timetrack-integration-optional)
  - [Billable manual entries (since 2.12)](#billable-manual-entries-since-212)
  - [Voided time entries (since 3.9)](#voided-time-entries-since-39)
  - [Voids: Standard Symfony host](#voids-standard-symfony-host)
  - [Voids: DDD / hexagonal host](#voids-ddd--hexagonal-host)
  - [Task totals follow TimeTrack (since 3.9)](#task-totals-follow-timetrack-since-39)
- [Teams](#teams)
- [Import tasks from ClickUp, Jira, or Trello](#import-tasks-from-clickup-jira-or-trello)
  - [Your own Import dialog (since 3.24.0)](#your-own-import-dialog-since-3240)
- [Custom access control](#custom-access-control)
  - [Route-level checker](#route-level-checker)
  - [Event listeners](#event-listeners)
- [Twig overrides](#twig-overrides)
  - [Forms (REQ-TWIG-005)](#forms-req-twig-005)
- [Task API (since 2.2)](#task-api-since-22)
- [Host hooks (since 2.0.0)](#host-hooks-since-200)
- [Task page sections and tabs (since 3.8.0)](#task-page-sections-and-tabs-since-380)
  - [Sections and tabs: Standard Symfony host](#sections-and-tabs-standard-symfony-host)
  - [Sections and tabs: DDD / hexagonal host](#sections-and-tabs-ddd--hexagonal-host)
- [Layout without forking pages](#layout-without-forking-pages)
- [Multi-tenant hosts (since 1.10)](#multi-tenant-hosts-since-110)
  - [Boards per tenant (`tenancy`)](#boards-per-tenant-tenancy)
  - [Read-only access (since 1.10)](#read-only-access-since-110)
  - [Links to host objects](#links-to-host-objects)
  - [Who may be assigned](#who-may-be-assigned)
  - [Events after writes](#events-after-writes)
  - [Template blocks and partials](#template-blocks-and-partials)
- [Using it from a DDD / hexagonal application](#using-it-from-a-ddd--hexagonal-application)
  - [Host ports by id (since 2.29)](#host-ports-by-id-since-229)
- [Board index and default view (since 1.24)](#board-index-and-default-view-since-124)
- [Edit and delete boards (since 3.11)](#edit-and-delete-boards-since-311)
  - [Standard Symfony host](#board-management-standard-symfony-host)
  - [DDD / hexagonal host](#board-management-ddd--hexagonal-host)
- [Trash: restore and delete for good (since 3.15)](#trash-restore-and-delete-for-good-since-315)
  - [Trash: Standard Symfony host](#trash-standard-symfony-host)
  - [Trash: DDD / hexagonal host](#trash-ddd--hexagonal-host)
- [Columns, column sets and the task panel (since 1.11)](#columns-column-sets-and-the-task-panel-since-111)
  - [Column icon, rename, colour, delete](#column-icon-rename-colour-delete)
  - [Column sets](#column-sets)
  - [Several boards per tenant and boards owned by a user](#several-boards-per-tenant-and-boards-owned-by-a-user)
  - [Task panel in a side drawer](#task-panel-in-a-side-drawer)
  - [Dialogs of the task panel keep it open (since 3.16.0)](#dialogs-of-the-task-panel-keep-it-open-since-3160)
  - [Previous / next task (since 1.20)](#previous--next-task-since-120)
  - [Task page hook (since 1.25.1)](#task-page-hook-since-1251)
  - [No inline styles](#no-inline-styles)
- [Look and feel: views, theming and icons (since 1.12)](#look-and-feel-views-theming-and-icons-since-112)
  - [Theming with design tokens](#theming-with-design-tokens)
  - [Icons](#icons)
  - [Inline new task](#inline-new-task)
- [Task colour and dialogs (since 1.14)](#task-colour-and-dialogs-since-114)
- [Board header and the task form (since 3.33.0)](#board-header-and-the-task-form-since-3330)
  - [Add task form layout](#add-task-form-layout)
  - [Quick add into a column that requires fields](#quick-add-into-a-column-that-requires-fields)
  - [Add column as a labelled slot](#add-column-as-a-labelled-slot)
  - [Column header and empty column](#column-header-and-empty-column)
  - [Board description](#board-description)
  - [Manage actions without the page header](#manage-actions-without-the-page-header)
  - [Edit column dialog](#edit-column-dialog)
  - [Dialog pages without JavaScript](#dialog-pages-without-javascript)
- [Comments and @mentions (since 1.16)](#comments-and-mentions-since-116)
- [Dependencies, time and Gantt scales (since 1.15)](#dependencies-time-and-gantt-scales-since-115)
  - [Dependencies](#dependencies)
  - [Time tracking and deviation](#time-tracking-and-deviation)
  - [List: folding filters and time columns](#list-folding-filters-and-time-columns)
  - [Gantt scales and week start](#gantt-scales-and-week-start)
  - [Folding subtasks in the Gantt and the List (since 3.16.0)](#folding-subtasks-in-the-gantt-and-the-list-since-3160)
  - [Start date, parent path, sorting and tall columns](#start-date-parent-path-sorting-and-tall-columns)
  - [Collapsible sections](#collapsible-sections)
- [Provider connections and archived tasks (since 1.23)](#provider-connections-and-archived-tasks-since-123)
  - [The remote creator on cards and list rows (since 3.16.0)](#the-remote-creator-on-cards-and-list-rows-since-3160)
- [Task member pictures (since 1.23)](#task-member-pictures-since-123)
- [Task numbers and calendar (since 2.1)](#task-numbers-and-calendar-since-21)
- [Calendar: working days, holidays and leave (since 2.14)](#calendar-working-days-holidays-and-leave-since-214)
  - [Calendar annotations: Standard Symfony host](#calendar-annotations-standard-symfony-host)
  - [Calendar annotations: DDD / hexagonal host](#calendar-annotations-ddd--hexagonal-host)
- [Calendar: events of other sources (since 2.24)](#calendar-events-of-other-sources-since-224)
  - [What the calendar shows](#what-the-calendar-shows)
  - [Moving an event](#moving-an-event)
  - [Implementing a source: Standard Symfony host](#implementing-a-source-standard-symfony-host)
  - [Implementing a source: DDD / hexagonal host](#implementing-a-source-ddd--hexagonal-host)
- [Multi-board task list (since 2.13)](#multi-board-task-list-since-213)
  - [Standard Symfony host](#standard-symfony-host)
  - [DDD / hexagonal host](#ddd--hexagonal-host)
  - [Filters, sort, workload and export](#filters-sort-workload-and-export)
  - [Task hierarchy (since 3.29)](#task-hierarchy-since-329)
- [Member badges and write provenance (since 2.18)](#member-badges-and-write-provenance-since-218)
  - [Standard Symfony host](#standard-symfony-host-1)
  - [DDD / hexagonal host](#ddd--hexagonal-host-1)
- [Questions on tasks (since 2.23)](#questions-on-tasks-since-223)
  - [Questions: Standard Symfony host](#questions-standard-symfony-host)
  - [Questions: DDD / hexagonal host](#questions-ddd--hexagonal-host)
- [Custom fields page (since 3.3.0)](#custom-fields-page-since-330)
- [Personal-data export (since 3.4.0)](#personal-data-export-since-340)
- [Forget this person (since 3.4.0)](#forget-this-person-since-340)
- [Client API v1 (since 3.4.0)](#client-api-v1-since-340)
- [Header search (since 2.25)](#header-search-since-225)
  - [Narrowing the scope: the search scope event](#narrowing-the-scope-the-search-scope-event)
  - [SearchKit groups: tasks and boards](#searchkit-groups-tasks-and-boards)
- [Translations](#translations)
- [Browser console](#browser-console)

## Manage UI

Authenticated users open the manage UI (default `/tools/task-board`):

- **Index** — list active boards and create new boards (default columns: To do, In progress, Done).
- **Kanban board** — drag-and-drop tasks between columns; create tasks and columns.
- **List view** — filterable task table with status, priority, assignee, and due date. Completed tasks (last column) are included; filter by column to hide them.
- **Gantt view** — timeline with task bars and blocking dependencies. Completed tasks are drawn as finished bars; subtasks whose parent is not on the board's timeline appear at root level.
- **Task detail** — description, subtasks, members, links, change history, and aggregated time.

### Task and column menus

*(Since 2.22.)* Every board card and list row has a «⋮» menu (UiKit's `menu` partial), and every board column header too.
Only the entries the signed-in user may use are printed, and each write is checked again on the server:

| Entry | Shown when | What it does |
|-------|------------|--------------|
| Open | always | the task page |
| Edit | `canEditTask()` | the task page's edit form |
| Assign › Assign to me / Remove me / Other people… | `canEditTask()`, task not archived | adds or removes the user as assignee (`TaskMemberAssigner`, the assignee policy applies); "Other people…" opens the task page |
| Status › (the board's other columns) | `canEditTask()`, task not archived | `TaskManager::moveToColumn()` (transition policy, reopen limits, the 2.21 ordered locking) |
| Priority › (the other priorities) | `canEditTask()`, task not archived | `TaskManager::updatePriority()` |
| Due date › Today / Tomorrow / In a week / No due date | `canEditTask()`, task not archived | `TaskManager::reschedule()` (refused before the start date) |
| Tags… | `canEditTask()`, task not archived | the task page's edit form |
| Start timer | the TimeTrack integration (TimeTrack's `TimerService`), `canTrackTime()`, task not archived | starts the user's timer on the task (never replaces a running one) |
| Copy link | always | copies the task page's absolute URL (UiKit clipboard) |
| Duplicate… / Move to… | `move.enabled`, `canEditTask()` and `canEditBoard()` | the Duplicate / Move pages |
| Archive | `canEditTask()`, task not archived | `TaskManager::archive()` |
| Delete | `canManageBoard()` | `TaskBoardEraserInterface::eraseTask()` after a confirmation (time is kept) |
| Column › Rename | `canManageColumns()` | the column dialog |
| Column › Add task | `canEditBoard()` | the task dialog for that column |
| Column › Hide / collapse | always | folds the column in this browser (remembered per board in `localStorage`; no server write) |

The writes post to the `task_menu` route (`POST /tools/task-board/menu/task`): the page prints one CSRF-only form,
`nowo-task-menu-form` (token `task_board_task_menu`), and each entry is one of its submit buttons with
`action=<task id>|<operation>[:<value>]`. The route only accepts same-origin requests (`Sec-Fetch-Site: same-origin`,
else a matching `Origin`), checks the user's right for the operation again (403 otherwise, also for an entry the menu
did not offer) and goes back to the page (`_target_path`, a local path) with a flash.

**Context menu.** With UiKit's `theme.context_menus: true`, or `nowo_task_board.web_ui.context_menus: true`, a
right-click, Shift+F10 / the ContextMenu key or a long press on a card, row or column header opens the same items at
the pointer: UiKit mirrors the kebab, so there is one list. Cards, rows and headers are focusable for the keyboard, and
the kebab's toggle is reachable with Tab. `web_ui.context_menus: false` keeps the browser's menu on TaskBoard's pages
whatever the theme says. The board and list pages load UiKit's `nowo-ui-context-menu.js` when the bundle option is
`true`; under the theme flag UiKit's `scripts` partial loads it.

**Templates.** `manage/_task_menu.html.twig` (variables `menu`, `taskMenuFormReady`, `taskContextMenu`, `menuFrom`),
`manage/_column_menu.html.twig` and `manage/_task_menu_shared.html.twig`: the Status, Priority and Due date lists are printed
once per page and copied by task-board.js into a menu's hidden slot (`data-nowo-task-menu-shared`) before it opens
(without JavaScript those three submenus are not there; the task page still has the fields). A page that includes cards outside the board page gets no menu unless it sets
`taskMenuContext = nowo_task_board_menu_context(board)` and prints `nowo_task_board_menu_form(...)` as the board page
does. The decisions of a page are taken once (`TaskBoardResourceAccessChecker::taskEditDecider()`), not per card.

**User HTML.** Whatever your `TaskTextRendererInterface` returns for descriptions and comments goes through
`Text\ReservedAttributeStripper`: UiKit's `data-nowo-ui-context-menu*` and `data-nowo-ui-card` never reach the page from
user content (see [SECURITY](SECURITY.md)).

### Board cards (since 3.34)

The board page shows every top-level card up to `board.cards.max` (5000). With `board.cards.model: view` (what `auto`
resolves to when no card template is overridden) the cards are `View\BoardCardView` objects: the same getters as
`Task` for what a card prints (title, column, priority, colour, dates, estimate, tags, number, members with
`getUser().getDisplayName()`), no description and no entity. Template overrides of the card that need more than that
keep `board.cards.model: entity`.

- **Progressive columns** (`board.cards.progressive: true`): each column renders `first_batch` cards; "Show N more"
  under a column is a real link to its cards page (works without JavaScript). With JavaScript the next cards are
  appended in place, and the board's `?sort=` goes with every batch. Listen for `nowo-task-board:cards-complete` on
  `.nowo-task-board` to know every card is on the page; `nowo-task-board-column-cards:loaded` / `:failed` per column.
- After a create, the board opens at `#nowo-task-card-<id>`.
- **Shared card menu** (`board.cards.menu: shared`): the card toggle carries `data-nowo-task-menu-flags`: `e` edit,
  `am` assign me, `um` remove me, `ao` assign others, `s` status/priority/due, `tg` tags, `q` ask a question, `ti`
  timer, `c` duplicate and move, `ar` archive, `d` delete. Write flags (`am`, `um`, `ao`, `s`, `ti`, `ar`, `d`) appear
  only when the page printed the menu form; the server re-checks every write. The template placeholders are `__TASK__`
  (task id) and `__TITLE__` (card title). Host scripts that need the built menu rely on the card's first focus, hover or
  right-click.
- **Own people source**: alias `member_card_directory` to a `Member\MemberCardDirectoryInterface` that returns a
  `Member\MemberCard` (id, display name, avatar URL) per user; never select e-mail or credential columns.
- **Own task repository**: a host repository that decorates the bundle's implements
  `Repository\BoardCardRepositoryInterface` (four methods, delegate them) to keep the read-model board; without it the
  board uses entities. For the task page, the Gantt and the pickers (since 3.35) see
  [CONFIGURATION.md](CONFIGURATION.md#your-own-task-repository-since-335).
- **Host pages with the task panel or its dialogs** (since 3.35): load `asset('js/nowo-ui-combobox.js', 'nowo_ui_kit')`
  with the panel's scripts, else the task pickers are plain text fields (a number or a whole title still works).

### Member names and e-mail privacy (since 3.34)

A member's e-mail is shown only to that member (owner decision 2026-12-28).

- `UserLabel::display($user)` is the label for anything another person sees (display name, full name, a username
  without "@", else `#id`); `UserLabel::of()` is for matching only (a dev PHPStan rule forbids it in output layers).
  Pickers use `UserLabel::options()` / `choiceLabel()`: "Ana", "Ana (#2)".
- In templates use `memberUi.member_label(user)`; pass stored names through
  `|nowo_task_board_safe_label(user_or_id_or_context)`; `nowo_task_board_own_email(user)` returns the viewer's own
  e-mail, or null.
- Task API: `email` is only filled on the viewer's own profile.
- `bin/console nowo:task-board:redact-member-emails [--dry-run] [--batch=N] [--after=<target>@<id>]` rewrites names
  stored as e-mails before 3.34 (targets in `MemberEmailRedactor::TARGETS`). Idempotent; rerun with the last printed
  cursor after an interruption.
- Exception: the remote provider person's e-mail on the sync People mapping page, for board managers.

### Focus mode (since 2.22)

The board, list, calendar and task pages include UiKit 2.55's focus mode toggle (`area: 'tasks'`), through
`manage/_focus_mode_toggle.html.twig` (block `nowo_task_board_focus_mode` on the board, list and calendar pages). It
renders nothing until the host turns focus mode on:

```yaml
nowo_ui_kit:
    theme:
        focus_mode:
            enabled: true
```

### Votes on cards (since 3.21)

Turn on **Votes** in a board's settings (off by default) and every card and list row shows a vote button with the count
(`aria-pressed`, one shared CSRF form per page). One vote per person and card; pressing again takes it back. Whoever can
see a card and may comment on it can vote (readers do unless `comments.readers_can_comment` is false; then only editors of
the task, with the button shown disabled to the others and 403 on the route, as the Task API refuses them); a board with
votes off and a card the person cannot see answer 404, an archived card keeps its votes and refuses changes. Votes cast
before a board switched voting off are kept but ignored by every sort. Sort with `?sort=votes` (a link on the page), through the Task API with
`order_by=votes&reverse=true`, or from the host read port with `TaskSort::VotesDesc`. Listen to
`TaskBoardEvents::TASK_VOTED` / `TASK_UNVOTED` for audit. The personal-data export has a `votes` section and the
erasure deletes the person's votes.

Since 3.22 the client API (Beacon Desktop) votes too: `PUT` / `DELETE /api/task-board/v1/tasks/{id}/vote` (scope
`task-board:write`, the same right as the web route) answer `200 {ok, votes, voted}` and are idempotent; boards carry
`votesEnabled`, cards and the detail `votes`, `voted` and `permissions.canVote`, and `GET boards/{id}/tasks?sort=votes`
(alias `order_by=votes`) sorts by votes. See [CLIENT-API.md](CLIENT-API.md).

## Task operations

| Action | Route key | Description |
|--------|-----------|-------------|
| Import tasks | `board_import` | Upload CSV/JSON from ClickUp, Jira, Trello, etc. |
| Move column | `task_move` | Drag task to another column (POST); positions in the target column are renumbered 0..n-1 |
| Advance / regress | `task_advance` | Move to next/previous column |
| Add link | `task_link` | Attach external URL (GitLab MR URLs are parsed) |
| Edit link | `task_link_update` | Change type, URL, label or external id of a link |
| Remove link | `task_link_remove` | Delete a link (POST + CSRF) |
| Add member | `task_member` | Assign team member with role |
| Remove member | `task_member_remove` | Unassign a member (POST + CSRF) |
| Add subtask | `task_subtask` | Create child task |
| Set priority | `task_priority` | Update task priority |
| Add dependency | `task_dependency` | Since 1.15: "this task blocks / is blocked by / relates to / duplicates" another task of the board (POST + CSRF) |
| Remove dependency | `task_dependency_remove` | Since 1.15 (POST + CSRF) |
| Log time | `task_time` | Since 1.15: minutes, day and note (POST + CSRF) |
| Remove time entry | `task_time_remove` | Since 1.15 (POST + CSRF) |
| Move to another board | `task_move_board` | Since 2.3, with `move.enabled`: GET choices and preview, POST + CSRF to confirm |
| Duplicate | `task_duplicate` | Since 2.3, with `move.enabled`: GET choices and preview, POST + CSRF to confirm |
| Repeat | `task_recurrence`, `task_recurrence_action` | Since 2.3, with `recurrence.enabled`: make recurring, edit; pause, resume, stop, skip, undo a skip (POST + CSRF per action) |

### Move and duplicate (since 2.3)

`move.enabled: true` adds *Move to another board* and *Duplicate* to the task panel, for who may edit the task and its board. Each page chooses with a GET form and shows the preview under it, what is lost first; the confirmation posts the preview's fingerprint, so a preview out of date moves nothing and is shown again. The target boards come from `move.targets` (`TaskBoardTargetIdsInterface`); any other answers 404.

From code, with no request: `TaskCopier::copy($task, new TaskCopyOptions(...), $actor)` (and `preview()`), `TaskMovePlanner::plan($task, $target, $columnMap)` then `TaskMover::move($task, $target, $columnMap, $plan->fingerprint, $actor)`. Check access first. Refusals are `TaskCopyRefusedException` with a `reason`, nothing written.

| What | Move | Duplicate |
| --- | --- | --- |
| Subtasks | The whole tree, always | Open subtasks, by option (archived ones left out) |
| Comments, documents, links | Stay on the task | Documents copied; comments and links never |
| Tracked time | Stays on the task, never deleted; snapshots follow | Never copied (the copy starts at 0) |
| Members | Kept when assignable on the target, else removed (without an assignee provider, everyone is assignable) | Copied when assignable, by option |
| Access | `canEditTask()` on every task that moves, else refused | Subtasks the user cannot view are left out |
| Imported fields | Kept on the task, hidden on the target board (the panel, the list search and the Task API show only the fields of the task's own board); nothing is deleted, and the source board's erasure still reaches them | Never copied |
| Dependencies | Kept inside the tree; with tasks that stay, removed (since 3.34.1 the preview names only the tasks the person may read, and says in one line that others go too) | Never copied |
| Column | Same name, or chosen; completed tasks to the last column | The same rule, always open |
| Provider link | Detached for good | Never copied |
| Number | Kept in the scope; a new one with the old as alias across scopes | A new one |
| Events | `TASK_BOARD_CHANGED` after the commit, no `TASK_MOVED` | `TASK_CREATED` per task, `TASK_MEMBER_ADDED` |

### Changing a task's parent (since 2.20)

`Nowo\TaskBoardBundle\Tree\TaskReparenterInterface` (public service) moves a task, with its subtasks, under another task
of the same board, or to the top level with a null parent. It is the one domain service for every caller: the Task API's
`parent` on `PUT /v2/task/{id}` (MCP `task_update`) goes through it, and so can a host's own code. Plain PHP, ids only:

```php
use Nowo\TaskBoardBundle\Tree\TaskTreeRefusedException;
use Nowo\TaskBoardBundle\Tree\TaskReparenterInterface;

// Standard Symfony host: check access as the API does, then call the port.
if (!$access->canEditTask($user, $task) || ($parent !== null && !$access->canEditTask($user, $parent))) {
    throw $this->createAccessDeniedException();
}
try {
    $result = $reparenter->reparent($task->getId(), $parent?->getId(), $user); // TaskReparentResult
} catch (TaskTreeRefusedException $refused) {
    // $refused->reason: other_board, self, descendant, not_found, conflict (try again)
}
```

On a DDD host the application service depends on the same interface and passes its own user object (with
`database.user_reference: id` the history row stores its id); the private entity manager carries the write.

- **Rules:** the same board; never the task itself nor one of its descendants; with `max_subtask_depth`, the moved
  subtree's deepest task within the limit (`too_deep`; a move that takes the task no deeper is always allowed). Imports
  and provider syncs change parents through this port too.
- **Inside your own transaction** the port joins it (no savepoint): wrap your transaction in
  `TaskEventDeferral::defer()` (public service) so `TASK_UPDATED` waits for your commit and is dropped on your rollback.
  `defer()` drops the events only when the closure throws: roll back by throwing out of it, not by returning.
- **Transaction and locks:** the task's row, then the new parent's and every ancestor's up to the root, are locked and read
  as committed (never the identity map, so a kept-alive worker with a stale copy is safe) before the cycle check. Two
  changes on the same path run one after the other; two crossing changes (A under B, B under A) lock in opposite orders
  and the database aborts one, which is refused as `conflict` with nothing written. Called inside your own transaction,
  a lock error reaches you as the driver raised it, since your transaction owns the outcome.
- **Effects:** one history row `parent` (old and new parent titles, `context` `task:<id>` of the new parent and, since
  3.34.1, `from:<id>` of the previous one) with your
  `write_provenance_provider`'s channel and label, a new revision, and `TASK_UPDATED` (changed field `parent`) after the
  commit. The same parent again writes nothing (`$result->changed` false).
- **Worker mode:** the service and its store keep no state between calls (FrankenPHP, kernel reset false).

The board UI has no re-parent action (*Move to another board* detaches the moved task, see above); a host page that
offers one calls this port.

### Why a change happens (since 2.3)

```php
$context->run('rule:' . $rule->getId(), fn () => $taskManager->moveToColumn($task, $columnId, $author));
```

Every history row written inside keeps the cause (`TaskChangeHistory::getCause()`); the listeners of the events dispatched inside read `TaskChangeContext::current()`. The history shows it only through `history.cause_labeler`, whose text is escaped. `TaskUpdatedEvent::getPreviousValue('priority')`, `getAddedTags()` and `getRemovedTags()` give the values before the write.

Since 2.10, a comment added inside keeps the cause too (`TaskComment::getCause()`), shown next to its author through `comments.cause_labeler` (a `TaskCommentCauseTextInterface`; one class may label both). The id-only events below carry it as `cause`.

**Cause format.** A free string of 1 to 191 characters the bundle never parses. Use `<kind>:<id>`, as Beacon does (`rule:42` for an automation rule); the bundle's own writes use none, and `recurring` is the context of a recurring task's *created* history row, not a cause.

### Recurring tasks (since 2.3)

`recurrence.enabled: true` adds the *Repeat* section to the task panel (block `nowo_task_repeat`: text only without `canEditTask()`), the Repeat page and a repeat icon on cards and list rows. The bundle schedules nothing: see [UPGRADING](UPGRADING.md#recurring-tasks-what-a-host-does). Each occurrence is a copy of the latest one (the `TaskCopier` rules), created as the series' author.

| Write path | Asks |
| --- | --- |
| `createOccurrence()` | `QUOTA_CHECK` `task_create` with the tasks it creates; the host checks its own plan and the author first |
| Make recurring, edit, pause, resume, skip, stop | `canEditTask()`; nothing is created by them |

### Task templates (since 2.16)

`task_templates.enabled: true` (Beacon spec 234, FR-061). A template belongs to **one board** or to **one tenant** (the boards with that `tenant_key`, byte for byte; null = the boards without a tenant). It has a name, a Markdown description body, default tags and a default column: for a board template a column of that board (by id), for a tenant template a column **name** (`default_column_name`). A tenant template's name is applied on a board only when the board has a column of exactly that name (`===`: `doing` or `Doing ` is not `Doing`); otherwise the task goes to the board's first column — a soft default, never an error. A board offers its own templates and its tenant's; a template of another board or tenant is never offered, listed or accepted.

- **Add-task dialog.** When the board offers templates, the dialog shows a *Template* picker (`TaskTemplatePickerType`, a GET form of its own). Choosing one reloads the board with `?taskTemplate=<id>` (plus the title typed so far); the dialog opens again with the description, tags and column filled in, every field still editable. An id the board does not offer is ignored.
- **Settings screen.** The bundle has no board settings page, so the host builds it on `Template\TaskTemplateManager` (public service): `createForBoard()`, `createForTenant()`, `update()`, `delete()` (each asks `TaskTemplatePermissionInterface::canManage()` first and throws `AccessDeniedException`; bad input throws `InvalidTaskTemplateException` with the field, before anything is written), `boardTemplates()`, `tenantTemplates()`, `find()`, `canManage()`.
- **Using one in code.** `usableOn($user, $board)` (what the picker offers), `usable($user, $board, $id)` (null for any id the board does not offer) and `prefill($template, $board, $data, description:, tags:, column:)` on a `TaskFormData` before `TaskManager::create()`; a `false` keeps what the caller set.
- **Permission.** Implement `TaskTemplatePermissionInterface` (framework-free: `TaskTemplateScope`, `TaskBoardSnapshot`, `TaskTemplateSnapshot`) and set `task_templates.permission`; without it the existing rights decide (see [CONFIGURATION](CONFIGURATION.md#task-templates-since-216)).
- **MCP tools.** `Api\Operation\TaskApiTemplateOperations::snapshots($principal, $boardId)` lists a board's templates for a principal as `TaskTemplateSnapshot`s (the `GET …/taskTemplate` rules), and `TaskApiTaskOperations::createTask()` reads `template_id` (see [API](API.md#task-templates-since-216)).
- **Templates as data (configuration presets).** `export($board)` / `export(null, $tenantKey)` gives every template of a scope as `TaskTemplateSnapshot` (`toArray()`: `id`, `name`, `scope`, `board_id`, `tenant_key`, `body`, `default_tags`, `default_column_id`, `default_column_name`). `replaceAll($actor, $board, $tenantKey, $templates)` makes a scope hold exactly the given `TaskTemplateData` list (`TaskTemplateData::fromArray()` reads that array): matched by name, a listed name is changed in place (its id stays), a new name is created and an unlisted one deleted; one permission check, every entry checked first, one flush. The default column travels by name, so data exported from one board applies to another with the same column names (for a board scope an unknown name is refused: it is explicit configuration; a tenant template keeps the name as given, since its boards are not known). Beacon's work-method presets (block W) and the TaskBoard 2.17 board configuration exporter/applier call these two methods.

The rows hold no user and nothing per request is kept (worker mode): every call reads what it needs.

### Deleting and renaming outside the UI (since 2.2)

The UI has no delete task or rename board. A host calling the services can: `TaskBoardEraser::eraseTask($task, $actor)` deletes a task and its subtasks and keeps tracked time, detached (a task that follows a provider is refused); `TaskBoardEditor::update($board, $name, $description, $actor)` keeps the slug and dispatches `BOARD_UPDATED`. Check access first with `TaskBoardResourceAccessChecker`, and validate with `Validation\TaskConstraints`, the rules the forms use.

## TimeTrack integration (optional)

When TimeTrack is installed and configured with `nowo_task_board.task_provider`:

- Users can start/stop timers on trackable tasks (assignee or team member).
- On timer stop, `TimeSpentAggregatorListener` adds duration to `task.total_time_seconds`. Since 3.9.0 the total also
  follows TimeTrack 2.5's voids, unvoids and corrections ([below](#task-totals-follow-timetrack-since-39)).
- Team context for TimeTrack comes from `nowo_task_board.team_context_provider`.
- Since 2.28.0 both services implement TimeTrack's framework-free 1.23 interfaces (`TaskDirectoryInterface`,
  `TeamDirectoryInterface`): TaskBoard needs `nowo-tech/time-track-bundle` `^1.23 || ^2.0`.

### Billable manual entries (since 2.12)

Manual entries (*Log time*) carry a nullable `billable` flag (Beacon D-20261111-12). The dialog has a *Billable* switch
preset to the host default; each entry shows a badge, and its author or a board manager can switch it.

| Piece | Without TimeTrack | With TimeTrack installed |
|---|---|---|
| Default of a new entry (`TaskTimeBillableDefaultProviderInterface`) | none (`NullTaskTimeBillableDefaultProvider`): an entry logged with the switch off stays "not set" | TimeTrack 1.21's `TimeEntryBillableDefaultProviderInterface`, asked with the task's TimeTrack scope (`''` without one) |
| Period lock (`TaskTimePeriodLockInterface`) | none (`NoTaskTimePeriodLock`) | TimeTrack's `PeriodLockGuard` (>= 1.13): a locked or submitted timesheet of the entry's user covering its day refuses the change |

Alias either port to your own service to answer differently (no framework type in either: the host user object, ids, a
date).

`Service\TaskTimeBillableService::change(Task $task, string $entryId, object $actor, ?bool $billable)` is the setter the
task page and the Task API use (public for hosts):

| Refusal (`TaskTimeBillableRefusedException`) | When |
|---|---|
| `not_found` | the task has no entry with that id |
| `anonymised` | the entry's user was deleted: it never changes |
| `forbidden` | the actor is neither its author nor a manager of the board, or cannot edit the task (`canEditTimeEntry()`) |
| `period_locked` | its period is locked or waiting for approval |

Each change is recorded in the task's activity (`time_billable`, old → new, the entry's day) and dispatched as
`TaskBoardEvents::TASK_TIME_BILLABLE_CHANGED` (`TaskTimeBillableChangedEvent`: `entryId`, `taskId`, `boardId`,
`tenantKey`, `userId`, `actorId`, `oldBillable`, `newBillable`, `cause`) after the save:

```php
#[AsEventListener(event: TaskBoardEvents::TASK_TIME_BILLABLE_CHANGED)]
public function onBillable(TaskTimeBillableChangedEvent $event): void
{
    $this->audit->record('task_time.billable', $event->entryId, $event->actorId, ['from' => $event->oldBillable, 'to' => $event->newBillable]);
}
```

Task API: `billable` on `POST /v2/team/{team_id}/time_entries`, and `PUT /v2/team/{team_id}/time_entries/{timer_id}`
`{"billable": true}` for the token's own entries (see [openapi.yaml](openapi.yaml)). Time entries are never deleted
through the API.

### Voided time entries (since 3.9)

Owner decision D-20261129-21: tracked time is **voided, never deleted**. A manual entry (*Log time*) has *Void* and,
once voided, *Restore* — each a dialog (loaded on demand, `task_time_void` / `task_time_unvoid`, GET + POST + CSRF) that
asks a **required reason** (1–500 characters). A voided entry:

- stays in the task's list, struck through and marked **Voided** with who voided it, when and why;
- counts in **no total**: `Task::getLoggedMinutes()` (the task page, the deviation, the subtasks' sum), the Task API's
  manual minutes, the copy and move previews (`TaskTimeEntry::getCountedMinutes()` is 0);
- is listed by the Task API with `voided: true`, `voided_at` and `void_reason`.

Who: the entry's author or a manager of the board, with the edit right on the task (`canEditTimeEntry()`, as the billable
switch); never an entry whose person was deleted, never in a locked or submitted period (`TaskTimePeriodLockInterface`:
TimeTrack's `PeriodLockGuard` when installed).

Audit: each real change is a history row (`time_voided` / `time_unvoided`: the minutes, the reason, the day) and a
post-commit event — `TaskBoardEvents::TASK_TIME_VOIDED` (`TaskTimeVoidedEvent`) or `TASK_TIME_UNVOIDED`
(`TaskTimeUnvoidedEvent`), ids and scalars: `entryId`, `taskId`, `boardId`, `tenantKey`, `userId` (whose time),
`actorId` (who), `minutes`, `loggedOn`, `reason`, `occurredAt`, `cause`. Inside a host transaction they wait for its
commit (`events.after_host_commit`). Voiding a voided entry (or restoring a counting one) writes and dispatches nothing.

The old `task_time_remove` route stays registered and answers **410 Gone** (nothing is read or deleted); the Task API's
`DELETE /v2/team/{team_id}/time_entries/{timer_id}` answers **410** `TIME_002`. See [UPGRADING](UPGRADING.md#to-390).

### Voids: Standard Symfony host

Nothing to do: the task page draws *Void* / *Restore* for whoever may use them. To void from your own code, call the
public service:

```php
use Nowo\TaskBoardBundle\Exception\TaskTimeVoidRefusedException;
use Nowo\TaskBoardBundle\Service\TaskTimeVoidService;

final class CorrectionController extends AbstractController
{
    public function __construct(private readonly TaskTimeVoidService $voids) {}

    public function __invoke(Task $task, string $entryId, Request $request): Response
    {
        try {
            $this->voids->void($task, $entryId, $this->getUser(), (string) $request->request->get('reason'));
        } catch (TaskTimeVoidRefusedException $e) {
            // not_found, forbidden, anonymised, period_locked, reason_required
            $this->addFlash('error', 'time.' . $e->errorCode);
        }

        return $this->redirectToRoute('nowo_task_board_task', ['taskId' => $task->getId()]);
    }
}
```

An audit listener stores the event as it is:

```php
#[AsEventListener(event: TaskBoardEvents::TASK_TIME_VOIDED)]
public function onVoided(TaskTimeVoidedEvent $event): void
{
    $this->audit->record('task_time.voided', $event->entryId, $event->actorId, ['reason' => $event->reason, 'minutes' => $event->minutes]);
}
```

### Voids: DDD / hexagonal host

Your application layer depends on the service (or wraps it behind a port of yours) and never on the entity's fields: the
events carry ids and scalars only (REQ-ARCH-001 rule 4), so an audit or projection adapter in your infrastructure maps
them to your own records. A host time store of the Task API (`api.hooks.time_entries`, `TaskApiTimeStoreInterface`) that
can void entries implements the optional `Api\Hook\TaskApiTimeEntryVoidInterface` (`void()` / `unvoid()` of the token's
own entry, the reason already checked); without it the void routes answer 403 `TIME_003`. The bundle's own
`ManualTaskApiTimeEntries` has it.

### Log time into a host store (since 3.13)

Beacon spec 273 (TB-1, owner D-20261201-25): a host that keeps tracked time in its own store (TimeTrack) sets
`time_entries.host_store` to a service implementing `Service\TaskTimeHostStoreInterface`:

```php
interface TaskTimeHostStoreInterface
{
    /** @throws TaskTimeLogRefusedException  @return string the host's entry id */
    public function log(TaskSnapshot $task, object $user, int $minutes, DateTimeImmutable $day, ?string $note, ?bool $billable): string;

    /** @return list<TaskTimeHostRow> newest first, at most $limit */
    public function rows(TaskSnapshot $task, object $viewer, int $limit): array;
}
```

| | Without a store (default) | With `time_entries.host_store` |
|---|---|---|
| *Log time* (task page), `ManualTaskApiTimeEntries::log()` and `TaskCommandsInterface::logTime()` | `TaskTimeLogger::log()`: a `task_board_task_time_entries` row | the store's `log()` (the command port inside its own unit of work); the bundle writes **no** row. A host that calls `TaskTimeLogger` / `TaskTimeLoggerInterface::log()` directly still writes a bundle row: call `TaskCommandsInterface::logTime()` instead |
| Period lock | `TaskTimePeriodLockInterface` asked inside the write's transaction (since 3.13.0, as void and billable) | the store applies its own (and its overlap, age and access rules) |
| History and event | `time_logged` row, `TASK_TIME_LOGGED` with the bundle's id | the same, with the **host's** entry id |
| Task total | the entry's minutes (`getLoggedMinutes()`) | not touched by the bundle: a TimeTrack store's entry reaches `task.total_time_seconds` through TimeTrack's `TIME_ENTRY_CREATED` and TaskBoard's ledger ([below](#task-totals-follow-timetrack-since-39)) — its TimeTrack `taskId` must be the TaskBoard task's id |
| Time section | `task.timeEntries` | the bundle's rows (older entries: void / billable through `TaskTimeVoidService` / `TaskTimeBillableService`, period lock unchanged) and the store's `rows()` (at most 200), by day, newest first |

A host row (`Service\TaskTimeHostRow`: `id`, `userLabel`, `day`, `minutes`, `note` (null when the viewer may not read
it), `billable`, `voided`, `locked`, `voidUrl`, `billableUrl`) is only shown: its Void / Restore and billable links are
the host's **GET** routes that answer the host's dialog (opened on demand); the host's dialog posts with its own CSRF
token and its own access check. A link is kept only when it is path-absolute (`/…`, never `//…` or `/\…`) or an http(s)
URL of the page's own origin; any other is dropped (audit ZHA-L4). No link is offered while `locked` (a submitted or
approved period) or to a viewer who cannot edit the task. The access checks of *Log time* do not change (the edit right on the task, CSRF,
tenant scoping; `canTrackTime()` for the API).

A refusal is a `Exception\TaskTimeLogRefusedException` with one of these codes (an unknown code reads `invalid`):

| Code | Task page | Task API |
|---|---|---|
| `period_locked`, `period_submitted` | `task_board.time.error.<code>` (in the dialog, 422; else a flash) | 409 `TIME_004` |
| `overlap` | same | 409 `TIME_005` |
| `not_trackable`, `too_old`, `future`, `too_long`, `invalid` | same | 422 `TIME_006` |

The API answer carries the code as `reason`. Without a store, `TaskTimeLogger::log()` refuses `period_locked` the same
way, so a host with TimeTrack timesheets keeps the lock on every path.

**Ownerless entries and the period lock (TT-6).** With TimeTrack, `TimeTrackTaskTimePeriodLock` does not decide a user
without an id itself: it asks TimeTrack's own rule, `PeriodLockGuard::isOwnerlessBlocked($scopeKey, $day)` (TimeTrack
>= 2.8: blocked where the scope keeps timesheets — `TimesheetScopeActivityInterface::hasTimesheets()` of the host's
policy — or where a submitted or locked timesheet of the scope covers the day). With an older TimeTrack, without a scope,
or when asking fails, it stays locked (fail closed, as before).

### Task totals follow TimeTrack (since 3.9)

`Task::$totalTimeSeconds` (the time TimeTrack tracked on the task) follows every later change TimeTrack 2.5 makes to an
entry, from **every channel** (web, desktop, extension, api, mcp, cli, system):

| TimeTrack event | The task total |
|---|---|
| `TIMER_STOP`, `TIME_ENTRY_CREATED` | + the entry's seconds |
| `TIME_ENTRY_IMPORTED` | the entry's seconds on its task (minus what it counted before, on its previous task) |
| `TIME_ENTRIES_REMOVED` | − the per-task sums |
| `TIME_ENTRY_VOIDED` (>= 2.5) | − the entry's seconds |
| `TIME_ENTRY_UNVOIDED` (>= 2.5) | + the entry's seconds |
| `TIME_ENTRY_CORRECTED` (>= 2.5) | the difference; old task − / new task + when the task changed; nothing for a voided entry |

Each change goes through `Service\TaskTimeTrackTotals` and its per-entry ledger (`task_board_time_track_counts`: what
each entry counts now, and since when): the total moves by the difference only, so a repeated event moves nothing and an
event older than the one applied is ignored. An entry counted before 3.9.0 (no ledger row yet) is taken from the event's
own "before". Concurrency: see [CONCURRENCY](CONCURRENCY.md#task-totals-from-timetrack-39).

Since 3.9.1 (audits ZFT-L1 / ZFT-L2) the event only names the entry: under the ledger lock the entry is read again
through TimeTrack's public read port (`TimeEntryQueryInterface::find()`) and the totals move from what the ledger says it
counts to what it counts in TimeTrack now. Events handled out of order — a void and an unvoid of the same second, a void
before the entry's `TIMER_STOP`, a correction racing a void, a replay — end at TimeTrack's state. An entry the port does
not return (ownerless, anonymised) keeps the rule above, and an import's own "before" is authoritative for an entry
TimeTrack wrote before the ledger's epoch (since 3.9.2 never for a later one, so an "Updated" import handled before its
"Created" import still ends at TimeTrack's state; for an entry the port hides, the import's entity gives the creation
time).
`TIME_ENTRIES_REMOVED` also prunes the ledger rows of entries TimeTrack's store confirms are gone.

**TaskBoard owns these totals from 3.9.0 on.** A host must not move them itself for TimeTrack's changes, or they move
twice: drop a bridging listener that called `TaskCommandsInterface::adjustTotalTime()` on void / unvoid / correction
events, and the `adjustTotalTime()` call of a correction page that goes through `TimeEntryOperationsInterface::correct()`
(the bundle follows the resulting `TIME_ENTRY_CORRECTED`). `adjustTotalTime()` stays for other host adjustments.

With TimeTrack 1.x (no void events) only the first four rows apply, as before.

Upgrading from TaskBoard <= 3.8 on TimeTrack >= 2.5 without a bridge of your own: run
`nowo:task-board:time-track:recompute-totals` once (see [UPGRADING](UPGRADING.md#timetrack-hosts-taskboard-owns-the-task-totals)).

## Teams

Boards can be linked to a `Team`. Team members (manager/member roles) can track time on team tasks via `TaskAccessGuard`.

Configure a custom `team_membership_resolver` for advanced team ACL — see [CONFIGURATION.md](CONFIGURATION.md).

## Import tasks from ClickUp, Jira, or Trello

1. Open a board → **Import tasks** (or `/tools/task-board/board/{boardId}/import`).
2. Choose the source format and upload the export file.
3. Enable **Create missing status columns** to map ClickUp/Jira statuses to new kanban columns.
4. Import again whenever you like: since 1.22 an import is an idempotent upsert — rows imported before update their
   task (the source wins for the fields it has, empty fields keep your changes), the same file twice changes nothing,
   and the summary counts created / updated / unchanged / skipped rows. See
   [Re-importing](import/README.md#re-importing-idempotent-upsert-since-122).

CLI:

```bash
php bin/console nowo:task-board:import <board-uuid> /path/to/export.csv --source=clickup_csv
```

Supported `--source` values: `clickup_csv`, `clickup_json`, `jira_csv`, `trello_json`, and since 1.18 the bundle's own
`taskboard_csv` / `taskboard_json` (subtask tree, start dates, Gantt relations: [docs/import/taskboard.md](import/taskboard.md)).

Since 1.18 the import page and the task page have a **How to import** help modal (`manage/_import_help.html.twig`):
what each format imports, the own format's columns and examples. **Import subtasks** on a task (route `task_import`,
editors only) imports a file as that task's subtask tree, with its Gantt relations.

**Export guides (English):** [docs/import/](import/README.md) — step-by-step instructions for [ClickUp](import/clickup.md), [Jira](import/jira.md), and [Trello](import/trello.md).

**Your own help under the source select (since 1.22.1).** Both import forms have a place for the host's help right
under the **Source** select:

- The board import page has an empty `import_help` block. Point `templates.import` at a page that extends the bundle's
  and fills only that block:

  ```twig
  {# templates/tasks/import.html.twig — nowo_task_board.templates.import: 'tasks/import.html.twig' #}
  {% extends '@NowoTaskBoardBundle/manage/import.html.twig' %}

  {% block import_help %}
      <p><a href="{{ path('app_manual', {page: 'import'}) }}">Format and examples</a></p>
  {% endblock %}
  ```
- The **Import subtasks** dialog is loaded on demand from `task_import` (since 2.31.0), so its block cannot be overridden from outside. Both
  forms also render an optional link `{url, label}`: the `help_link` include parameter, or the Twig global
  `nowo_task_board_import_help_link` for every page at once. The label is escaped, and the URL must be http(s) or a path
  on the site (`/…`); anything else becomes `#`.

  ```yaml
  # config/packages/twig.yaml
  twig:
      globals:
          nowo_task_board_import_help_link: { url: '/manual/tasks/import', label: 'Format and examples' }
  ```
- Since 1.24, `anchor_from: source` makes the link's `#anchor` follow the selected import source: `taskboard_json`
  opens `…#taskboard-json` (lowercase, underscores to hyphens; the current fragment of the URL is replaced). The page
  renders the anchor of the selected source and the `nowo-task-board-select-anchor` Stimulus controller updates it when
  the select changes. Default `null`: the URL is used as given.

  ```yaml
  twig:
      globals:
          nowo_task_board_import_help_link: { url: '/manual/tasks/import', label: 'Format and examples', anchor_from: source }
  ```

### Your own Import dialog (since 3.24.0)

The board's **Import** action opens a remote dialog that loads its content on open: a `GET` of `board_import`
(`/tools/task-board/board/{boardId}/import`, or the tenant copy of the route) with UiKit's dialog header
(`X-Nowo-Dialog: 1`). The route runs its own checks first (the board is found for the viewer, then
`canImportTasks`): a person who may not import gets the 404 / 403 and the template is never rendered. A host that builds
its own *Import* entry point opens a UiKit `remote_form_dialog` shell on that URL; nothing renders the form on the page
before the dialog is opened.

- **`web_ui.templates.import_dialog`** (or `templates.import_dialog`; default
  `@NowoTaskBoardBundle/manage/_import_dialog.html.twig`): the content the route answers to a dialog request. Its
  Twig context:

  | Variable | Type | Value |
  | --- | --- | --- |
  | `board` | `TaskBoard` | the board (already checked) |
  | `importForm` | `FormView` | `TaskImportFormType` (fields `source`, `file`, `createMissingColumns`, the CSRF token); its errors after a refused upload |
  | `action` | `string` | the form's action URL (`board_import` of this board, the tenant copy included) |
  | `help_link` | `null` | the bundle's template falls back to the Twig global `nowo_task_board_import_help_link`, then `import.help_link` (`nowo_task_board_configured_help_link()`) |
  | `help_id` | `string` | `board-<boardId>`: the format help dialog is `nowo-task-import-help-<help_id>` |
  | `actions_order` | `string` | `web_ui.import_dialog.actions_order`: `primary_first` or `cancel_first` |
  | `dialog` | `bool` | `true` |

  The answers do not change with the template: `200` on the GET, `422` with the template and the form's errors on a
  refused upload, `204` + `X-Nowo-Redirect` to the board after a done import (the summary is a flash), `Vary:
  X-Nowo-Dialog`. A request without the dialog header still gets the import page (`templates.import`).
- **Format help.** Include `@NowoTaskBoardBundle/manage/_import_help.html.twig` with `{scope: 'board', helpId: help_id}`
  and open it with `data-nowo-ui-dialog-open="nowo-task-import-help-{{ help_id }}"`; the id is stable for a board.
- **Native post.** A host form marked `data-nowo-ui-remote-form-native` posts as a normal form: the board with the
  import summary flashed after a done import, the import page with the errors after a refused one. The route answers
  both; nothing to configure.
- **`web_ui.import_dialog.actions_order`** (default `primary_first`): the order of the buttons at the end of the bundle's
  footer (Help stays on the left). `primary_first` = *Import*, then *Cancel* (3.17 to 3.23); `cancel_first` = *Cancel*,
  then *Import* last, on the right, like UiKit's dialog footers. The DOM order is the visual and the focus order.

```yaml
nowo_task_board:
    web_ui:
        templates:
            import_dialog: 'tasks/_import_dialog_form.html.twig'
        import_dialog:
            actions_order: cancel_first
```

## Custom access control

Two layers:

| Layer | Interface / event | Question |
|-------|-------------------|----------|
| Route features | `TaskBoardAccessCheckerInterface` | Can the user open manage UI, create boards, or list boards? |
| Per board/task | `TaskBoardResourceAccessChecker` (`security.manage_roles`, `security.resource_scoping`) + `BoardAccessCheckEvent`, `TaskAccessCheckEvent` | Can the user view or edit this board/task? Default: board creator, team members, task members and `manage_roles`. |

### Route-level checker

```yaml
nowo_task_board:
    security:
        access_checker: App\Security\TeamTaskBoardAccessChecker
```

Since 1.24 a checker may implement `TenantAwareTaskBoardAccessCheckerInterface` instead: its
`canCreateBoard(object $user, ?string $tenantKey = null)` receives the tenant key of the request (`tenancy`), so "may
create a board in this project" needs no listener on the create route. The board index asks it too and shows *New
board* only to whoever may create a board there. The bundle's checkers implement it and ignore the tenant; a checker
that only implements `TaskBoardAccessCheckerInterface` is asked without the tenant, as before.

```php
final class ProjectBoardAccessChecker implements TenantAwareTaskBoardAccessCheckerInterface
{
    public function canCreateBoard(object $user, ?string $tenantKey = null): bool
    {
        return $tenantKey !== null && $this->projects->userMayManageTasks($user, $tenantKey);
    }
    // canAccess(), canListBoards() …
}
```

### Event listeners

Register Symfony event listeners for fine-grained ACL — see [CONFIGURATION.md](CONFIGURATION.md#access-events).

## Twig overrides

Place templates under:

```
templates/bundles/NowoTaskBoardBundle/
├── manage/index.html.twig
├── manage/board.html.twig
├── manage/list.html.twig
├── manage/gantt.html.twig
├── manage/task.html.twig
├── manage/import.html.twig
└── layout.html.twig
```

Or configure paths in `nowo_task_board.templates.*`.

**Prefer config over full-file overrides** for chrome: set `templates.layout` to your project layout so you keep receiving UI fixes on package upgrades. A full copy of a manage page hides vendor updates for that file until you merge them.

### Forms (REQ-TWIG-005)

Every control of the manage UI is a Symfony Form (types under `Nowo\TaskBoardBundle\Form`, FormKit options on the editors) rendered with `form_start`, the child loop and `form_end`. Besides the editor forms, the controller always passes:

| Template | Variable | Type |
|----------|----------|------|
| `manage/list.html.twig` | `filterForm` | `TaskListFilterType` — unmapped, client-side filters (Stimulus targets kept) |
| `manage/task.html.twig` | `advanceForm` | `CsrfActionType` (`task_board_task_advance`; the status buttons post into `#nowo-task-advance-form`) |
| `manage/_task_links_modal.html.twig` (the link dialog, since 2.31.0 only from its route) | `linkRemoveForm` | `CsrfActionType` (`task_board_task_link_remove`; the edit dialog sets the action on the server) |
| `manage/_task_members_modal.html.twig` (the People dialog, since 2.31.0 only from its route) | `memberRemoveForms` (keyed by member id) | `CsrfActionType` (`task_board_task_member_remove_<id>`) |
| `manage/_task_priority_modal.html.twig` (the Priority dialog, since 2.31.0 only from its route) | `priorityForm` | `TaskPriorityFormType` (flat `priority` radios + `_token`) |
| `manage/list.html.twig` (since 2.31.0) | `restoreForm` | `CsrfActionType` (`task_board_task_restore`; every Restore button posts it with its own `formaction`) |

Overrides and demos must not reintroduce raw `<form>` / `<input>` / `<select>` / `<textarea>` markup (`make check-no-raw-html-form`, part of `release-check`). Pattern:

```twig
{{ form_start(advanceForm, {attr: {id: 'nowo-task-advance-form', class: 'd-none'}}) }}
    {% for child in advanceForm %}
        {% if not child.rendered %}
            {{ form_row(child) }}
        {% endif %}
    {% endfor %}
{{ form_end(advanceForm) }}
```

## Task API (since 2.2)

A REST API shaped like ClickUp's, off by default: see [API](API.md).

## Host hooks (since 2.0.0)

```yaml
nowo_task_board:
    tenancy:
        open_single_board: true            # a tenant index opens the only board the user sees; ?boards=1 keeps the list
        tenant_paths:                      # since 2.6.0 an entry may set its own open_single_board (wins over the global one)
            - { path: '/tasks/{tenantSlug}', name_prefix: 'general_', slug_prefix: 'user-', open_single_board: false }
            - { path: '/projects/{tenantSlug}/tasks', name_prefix: 'app_project_', open_single_board: true }
        first_board_provisioner: App\Tasks\FirstBoard   # FirstBoardProvisioningInterface, called on an empty tenant index
    import:
        help_link:
            route: app_manual              # or url
            label: tasks.import.help       # translated with translation_domain
            anchor_from: source            # the #anchor follows the import source
            access_attribute: ROLE_MANUAL  # is_granted() before rendering
            external: auto                 # auto: a new tab for a URL on another host
    templates:
        task_time_before: tasks/_timer.html.twig   # before the Time section of the task page and panel (since 3.8.0 the first before_time section)
```

**Chrome a host draws itself.** `templates.page_header: false` leaves the header out of the board, list, Gantt and import pages. `board.toolbar: false` leaves the strip above the board out; its dialogs stay, and any element with `data-nowo-task-board-open="column-set-save"` or `"column-set-apply"` opens them. `task_panel.toolbar: false` leaves the trail and actions out of the panel. Since 2.6.0 the panel root says whether the viewer may edit the task in `data-nowo-task-can-edit="true|false"` (toolbar or not), and with `board.toolbar: false` the board keeps its reorder hint for screen readers.

**Quota.** `TaskBoardEvents::QUOTA_CHECK` asks before a write. `TaskBoardQuotaCheckEvent` holds `action` (`board_create`, `task_create`, `import`, since 2.3 `task_move`), `tenantKey`, `board`, `count` and `actor`; `deny($reason)` refuses it and shows the reason, which you pass translated.

| Write path | Asks | On refusal |
| --- | --- | --- |
| New board | `board_create` | Flash and redirect, or 422 with the form on a dialog request |
| First board on a visit (`single_board`, `first_board_provisioner`) | `board_create` | The empty index |
| New task, inline add | `task_create` | Flash and redirect |
| New subtask | `task_create` | Flash and redirect |
| Import into a board or a task, web and command | `import`, with the tasks the file would create, before anything is written | The reason as the import's error |
| Duplicate (page, or `TaskCopier` called by host code), since 2.3 | `task_create`, with every task the copy creates, before anything is written | The reason on the page; `TaskCopyRefusedException` (`quota`) from code |
| Recurring occurrence (`TaskRecurrenceManager::createOccurrence()`), since 2.3 | `task_create`, with every task it creates, before anything is written | `TaskCopyRefusedException` (`quota`); the host calls `block()` |
| Move to another board (page, or `TaskMover`), since 2.3 | `task_move`, with the open tasks that arrive (none: not asked) | The reason on the page; `TaskCopyRefusedException` (`quota`) from code |
| Provider sync, restoring or reopening a task | No: `SyncQuotaPolicyInterface` | See [sync](sync.md) |
| `TaskManager::create()` called by host code | No: the host asks | |

**Tenant list check.** A `TenantAwareTaskBoardAccessCheckerInterface` answers `canListBoards($user, $tenantKey)`. With a tenant, a refusal is a 404 on its index and create route.

**Emoji picker.** `board.icon_form_type: Nowo\UiKitBundle\Form\EmojiPickerType` swaps the icon field. The bundle's constraints still apply.

**Remote dialogs.** TaskBoard answers redirects. Set `nowo_ui_kit.remote_dialog.convert_redirects: true`, and `step_routes` for steps, to answer a dialog request with 204 and the redirect header.

**Dialogs load on demand (since 2.31.0).** The task page and panel never render a dialog the user has not opened (owner
rule 2026-11-23). They carry one empty UiKit `remote_form_dialog` (`taskDialogId`, `data-testid="nowo-task-dialog"`);
each opener is a link to the GET of the dialog's write route, which answers the fragment for `X-Nowo-Dialog: 1` and a
page with the same form otherwise (`manage/dialog/page.html.twig`):

| Dialog | Route (GET = dialog, POST = write) | Access (same as the write) |
| --- | --- | --- |
| People | `task_member` | edit the task |
| Priority | `task_priority` | edit the task |
| Import subtasks | `task_import` | edit the task and the `ACTION_IMPORT_TASKS` decision |
| Log time | `task_time` | edit the task (404 without the time logger) |
| Add dependency | `task_dependency` | edit the task (404 without dependencies) |
| Add link / Edit link | `task_link` / `task_link_update` | edit the task (404 for a link not on it) |
| Answer / Withdraw / Publish decision | `task_question_answer` / `_withdraw` / `_publish` | the card's rights (403 otherwise) |

A post from the dialog answers `422` with the form and its errors when it is invalid, and `204` + `X-Nowo-Redirect`
(the same target as a page post, the flash kept) once saved; without the dialog header every answer is the 2.30 one.
The answer and withdraw links carry `?version=` (the version the card showed), so a late answer is still refused.

## Task page sections and tabs (since 3.8.0)

A host adds its own parts to a task without overriding the task templates: **sections** drawn inside the task page and
the task panel, and **tabs** above the task page that link to host pages about the task (a client thread, files, an
invoice...).

```yaml
nowo_task_board:
    templates:
        task_time_before: tasks/_timer.html.twig       # kept: the first before_time section (key task_time_before)
        task_sections:
            - { key: notice, template: tasks/_quarantine_notice.html.twig, position: before_time, order: -10 }
            - { key: client, template: tasks/_client.html.twig, position: after_activity, label: tasks.client, label_domain: messages, icon: users }
        task_tabs:
            - { key: email, label: tasks.tab.email, label_domain: messages, icon: mail, route: app_task_email, route_parameters: { taskId: '{taskId}' } }
```

**Positions.** `before_time` (before the Time section, where `task_time_before` is drawn), `after_subtasks`,
`before_relations` (before the links, dependencies, documentation and activity) and `after_activity` (the end). Within a
position, lower `order` first, then configuration order: `task_time_before`, `task_sections`, then the providers in tag
order.

**What a section template gets.** The page variables (`task`, `taskRouteExtra` for the panel's write routes, `panel`,
`canEditTask`...), `hostSection` (the `TaskSection`) and, for a provider's section, its `variables` (configured
sections have none). The `variables` win over a page variable of the same name, so do not reuse `task`, `panel` or
`taskRouteExtra` there unless you mean to replace them. Without a `label` the template is
included as it is and draws its own markup (a timer); with a `label` the bundle draws a task section
(`data-nowo-task-host-section="<key>"`, a heading with the translated label and the icon) and includes the template as
its body. Use the UiKit components and the bundle's classes, no inline style or script (REQ-UI).

**Tabs.** When at least one host tab is visible, the task page draws a tab row (UiKit `tabs` partial, `level:
secondary`, `data-testid="nowo-task-tabs"`): the task's own tab (current) and the host tabs by `order`, each
`data-nowo-task-tab="<key>"`. In `route_parameters` the values `{taskId}`, `{boardId}` and `{tenantKey}` are replaced by
the task's. The panel draws no tab row. A tab is only a link: hiding it does not protect the host page. The host route checks
access itself (the task exists, belongs to the request's tenant, the viewer may view it, for example with
`TaskBoardResourceAccessChecker::canViewTask()`, plus your own rule). The host page of a tab draws the same row with its
tab current:

```twig
{{ include('@NowoTaskBoardBundle/manage/_task_tabs.html.twig', {task: task, current: 'email'}, with_context: false) }}
```

**Who sees what.** Nothing is drawn unless the viewer may view the task (the task page's own check, with its
`TASK_ACCESS_CHECK` listeners) and, with tenancy, the task belongs to the request's tenant. Then:

| Part | Shown when |
| --- | --- |
| `task_time_before`, `task_sections` | Always, for that viewer |
| A provider's section | The provider returned it for this viewer (it applies its own check) |
| A tab | A `TaskTabVisibilityInterface` answered true, and no `TaskBoardEvents::TASK_TAB_CHECK` listener denied it; a listener may also grant it. Deny by default |

A provider or visibility check that throws is logged (its class at warning level) and counts as nothing. A section that
fails to render (a missing template, a template or an icon that throws) and a tab whose route cannot be built (unknown
route, missing or invalid parameter, `{tenantKey}` without tenancy) are dropped and logged at warning level (the key, the
template or route name and the exception class; the message at debug only). In every case the page and the panel still
render; check the log when a section or tab does not show. A section whose key is taken (by the configuration or an earlier provider) is left out and logged. Section and
tab keys are 1 to 64 characters of `a-z`, `0-9`, `_`, `.` and `-`; `task` is the task's own tab.

Twig: `nowo_task_board_task_sections(task)` (the sections by position) and `nowo_task_board_task_tabs(task)` (the
visible host tabs with their `href`); block `nowo_task_tabs` of `_task_blocks.html.twig`.

### Sections and tabs: Standard Symfony host

```php
use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface;
use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;

// Autoconfigured: tagged nowo_task_board.task_section_provider and nowo_task_board.task_tab_visibility.
final class ClientSections implements TaskSectionProviderInterface, TaskTabVisibilityInterface
{
    public function __construct(private readonly ClientAccess $access) {}

    public function sections(TaskSectionViewer $viewer): iterable
    {
        if ($this->access->mayRead($viewer->userId, $viewer->taskId, $viewer->tenantKey)) {
            yield new TaskSection('client', 'tasks/_client.html.twig', TaskSectionPosition::AfterActivity, label: 'tasks.client', icon: 'users');
        }
    }

    public function isTabVisible(string $tabKey, TaskSectionViewer $viewer): bool
    {
        return $tabKey === 'email' && $this->access->mayRead($viewer->userId, $viewer->taskId, $viewer->tenantKey);
    }
}
```

Or a listener: `#[AsEventListener(event: TaskBoardEvents::TASK_TAB_CHECK)]` on `TaskTabCheckEvent` (`getTabKey()`,
`getTaskId()`, `getUserId()`, `getViewer()`, `isDefaultGranted()`, `grant()`, `deny()`; the last call wins). The event
is dispatched once per host tab: check `getTabKey()` before you call `grant()`, or the listener shows every host tab to
every viewer of the task. When several listeners decide the same tab, order them with the listener priority.

Resolve everything per call: the services are shared across requests in worker mode, so keep no viewer, task or answer
in a property (REQ-RUNTIME-002). The provider is asked once per page or panel render.

### Sections and tabs: DDD / hexagonal host

The ports take and return bundle-owned values only: `TaskSectionViewer` (`userId`, `taskId`, `boardId`, `tenantKey`),
`TaskSection` and a string tab key. No entity, user object or framework type reaches the host (REQ-ARCH-001 rule 3). Tag
the services by hand when `autoconfigure` is off:

```yaml
services:
    App\Infrastructure\Tasks\ClientSections:
        tags: [nowo_task_board.task_section_provider, nowo_task_board.task_tab_visibility]
```

## Layout without forking pages

Since 2.0.0: set `nowo_task_board.web_ui.layout_template` to a layout that renders the UiKit canonical blocks, or leave it null for `nowo_ui_kit.layouts.admin`. See [TEMPLATES](TEMPLATES.md) and [UPGRADING](UPGRADING.md#to-200-uikit-page-contract).

## Multi-tenant hosts (since 1.10)

Everything in this section is opt-in: without the options below the bundle behaves as in 1.9.

### Boards per tenant (`tenancy`)

A host whose boards belong to a tenant (a project, a customer, a workspace) maps one or several boards to each tenant
without decorating the router or overriding controllers:

```yaml
# config/packages/nowo_task_board.yaml
nowo_task_board:
    tenancy:
        enabled: true
        single_board: true            # the tenant index opens its board, created on the first visit
        resolver: App\Task\ProjectTaskBoardTenantResolver
        tenant_paths:
            - path: /projects/{tenantSlug}/tasks
              name_prefix: app_project_
              slug_requirement: '\d+'
    board:
        default_columns:              # columns of a new board, the last one is "done"
            - { name: To do }
            - { name: In progress }
            - { name: Review }
            - { name: Done, color: '#22c55e' }
        top_level_only: true          # the Kanban board shows top-level tasks; subtasks are counted on their card
```

- Every manage route is copied under each `tenant_paths` entry as `<name_prefix><route name>`, e.g.
  `app_project_nowo_task_board_board` → `/projects/{tenantSlug}/tasks/board/{boardId}`. The first entry whose
  `slug_prefix` (default `''`: every slug) the slug starts with serves it.
- The router is decorated (only when `tenancy.enabled`): `path('nowo_task_board_board', {boardId: id})` inside a
  tenant page links to the tenant copy and fills `{tenantSlug}` from the current request; from a host page pass it
  (`path('nowo_task_board_task', {taskId: id, tenantSlug: project.id})`). `Nowo\TaskBoardBundle\Routing\TenantPaths`
  maps a copied route name back to the bundle route (`bundleRoute()`), for host listeners.
- `TaskBoardTenantResolverInterface::resolve(string $tenantSlug, object $user): ?TaskBoardTenant` maps the slug to the
  tenant (`key` stored on its boards, `slug`, `label` used as the board name with `single_board`), or returns null
  for a slug the user may not open (404). Without a resolver the slug is the tenant.
- A board or task of another tenant answers **404**; the tenant-less routes answer 404 too while tenancy is on. New
  boards get the tenant key (`TaskBoard::getTenantKey()`); `TaskBoardRepositoryInterface::findOneByTenant()` /
  `findActiveByTenant()` look them up. Per-board resource scoping (`security.resource_scoping`) still applies: a host
  that authorizes by tenant usually sets it to `false` and checks its own permission in a `kernel.request` /
  `kernel.controller` listener on the copied routes.

### Read-only access (since 1.10)

Board writes (columns, new tasks, import) need `TaskBoardResourceAccessChecker::canEditBoard()`; task writes need
`canEditTask()`. A `BOARD_ACCESS_CHECK` listener gives read-only access with `grant()` + `markReadOnly()` (the tasks of
the board become read-only too, unless a `TASK_ACCESS_CHECK` listener grants a task explicitly):

```php
#[AsEventListener(event: TaskBoardEvents::BOARD_ACCESS_CHECK)]
public function onBoardAccess(BoardAccessCheckEvent $event): void
{
    $project = $this->projects->forTenantKey($event->getBoard()->getTenantKey());
    if (!$this->security->isGranted('project.tasks.view', $project)) {
        $event->deny();

        return;
    }

    $event->grant();
    if (!$this->security->isGranted('project.tasks.manage', $project)) {
        $event->markReadOnly();
    }
}
```

### Links to host objects

A task can link to an object of the host (an issue, an order, a ticket) with `TaskLinkType::HostObject`:

```php
$linkAttacher->attachObject($task, 'issue', (string) $issue->getId(), $user, 'BEACON-12');   // idempotent
$linkAttacher->detachObject($task, 'issue', (string) $issue->getId(), $user);
$tasks = $taskRepository->findByHostObject('issue', (string) $issue->getId());              // the tasks of an object
```

Implement `Nowo\TaskBoardBundle\Link\TaskObjectLinkResolverInterface` (autoconfigured, tag
`nowo_task_board.object_link_resolver`) to describe the objects: `supports($type)`, `label($type, $id)`,
`url($type, $id)`, `badge($type, $id)` (a `TaskObjectBadge` with a label and a colour variant). The task page shows the
label, link and badge; Twig has `nowo_task_board_link_label(link)`, `nowo_task_board_link_url(link)` and
`nowo_task_board_link_badge(link)`. Host object links are not offered in the link form (`TaskLinkType::userChoices()`).

### Who may be assigned

`assignee_provider: App\Task\ProjectMemberAssigneeProvider` (a `Nowo\TaskBoardBundle\Assignee\TaskAssigneePolicyInterface`)
limits the member picker to `assignableUsers(TaskBoard $board)` and makes `TaskMemberAssigner::assign()` throw
`UnassignableUserException` (flash `task_board.flash.member_not_assignable`) for a user `canBeAssigned()` refuses.

### Events after writes

Dispatched after the change is flushed (listen with `#[AsEventListener(event: TaskBoardEvents::TASK_CREATED)]`):

| Constant | Event | Payload (besides `getTask()`, `getActor()`) |
|---|---|---|
| `TASK_CREATED` | `TaskCreatedEvent` | — (also for subtasks: `getTask()->getParent()`) |
| `TASK_UPDATED` | `TaskUpdatedEvent` | `getChangedFields()` (title, description, priority, column, estimatedMinutes, dueAt, tags), `hasChanged()`; since 3.25.0 `getChanges()` |
| `TASK_MOVED` | `TaskMovedEvent` | `getFromColumn()`, `getToColumn()` (a reorder in the same column is not a move); since 3.25.0 `getChanges()` |
| `TASK_COMPLETED` | `TaskCompletedEvent` | — (moved to the last column) |
| `TASK_REOPENED` | `TaskReopenedEvent` | — (left the last column) |
| `TASK_MEMBER_ADDED` | `TaskMemberAddedEvent` | `getMember()`, `getUser()` |

**Before → after (since 3.25.0, Beacon spec 235).** Every task event has `getChanges()`: `{field: {from, to}}` for the
fields the write changed (empty for an event that changes none, e.g. `TaskCreatedEvent`). `TaskUpdatedEvent` covers its
changed fields, `TaskMovedEvent` gives `column`, an edited `TaskCommentEvent` gives `body`; `TaskApiWriteEvent::$changes`
does the same for `task.update` and `task.bulk_update`. The shape is AuditKit's `ChangeSet` (a host stores it as is):
scalars as they are, enums as their value (`priority: {from: low, to: high}`), dates in RFC 3339 UTC, a column or a parent
as its id, tags as the list; a description, a comment body or any string over 500 characters is only
`{changed: true, from_len, to_len}` — never the text (`from_len` is left out when an edited `TaskCommentEvent` was built
without the previous length); a list holding a string over 500 characters is only `{changed: true}`. Values are taken
when the event is made. `from` is the value the writer saw: an API update with a base revision (or a new parent) reads
it under the row lock, so it is exact; one without (last write wins) reads it from the copy that request loaded, so under
a concurrent write `from` can be that copy's value, as `TaskUpdatedEvent::getPreviousValue()` always was.

Since 2.10 (spec 216, DDD audit G2/G3), id-only events: public readonly scalars, no entity and no user object, so a host translates them into its own messages without touching the bundle's entities. `actorId` is the acting user's `getId()` as a string (null without one, e.g. a sync worker or a caller that passes none); `cause` is `TaskChangeContext::current()` at the write. They are dispatched after the write is saved, through `TaskEventDeferral`: inside `defer()`, a sync page or an import, after the commit, and not at all on a rollback or a dry run. Every held event is dispatched even if a listener throws; after a sync page or an import, whose rows are already committed, the failure is logged (`error`) and the write still succeeds, while `defer()` rethrows the first failure once all are sent.

| Constant | Event | Payload |
|---|---|---|
| `TASK_ARCHIVED` | `TaskArchivedEvent` | `taskId`, `boardId`, `tenantKey`, `number`, `actorId`, `cause` — archived by hand (board, API; a provider's archive is `TASK_REMOTE_ARCHIVED`) |
| `TASK_RESTORED` | `TaskRestoredEvent` | the same — restored by hand (`TaskManager::restore()` / `recordRestored()`) |
| `TASK_COMMENT_DELETED` | `TaskCommentDeletedEvent` | `commentId`, `taskId`, `boardId`, `tenantKey`, `actorId`, `cause` (`TASK_COMMENT` stays created / edited) |
| `COLUMN_CREATED` | `ColumnCreatedEvent` | `boardId`, `tenantKey`, `columnId`, `name`, `position`, `actorId`, `cause` (board, API, sync or import) |
| `COLUMN_UPDATED` | `ColumnUpdatedEvent` | `columnId`, `name`, `previousName`, `changedFields` (`name`, `color`, `icon`), `isRenamed()`; not dispatched when nothing changed |
| `COLUMN_DELETED` | `ColumnDeletedEvent` | `columnId`, `name`, `targetColumnId` (where its tasks went), `movedTaskIds` |
| `COLUMNS_REORDERED` | `ColumnsReorderedEvent` | `columnIds` in the new order; not dispatched when the order is the same |
| `TASK_TIME_LOGGED` | `TaskTimeLoggedEvent` | since 2.11: `entryId`, `taskId`, `boardId`, `tenantKey`, `userId` (whose time), `minutes`, `loggedOn` (`Y-m-d`), `actorId`, `cause` |
| `TASK_TIME_REMOVED` | `TaskTimeRemovedEvent` | since 2.11: the same, for the entry as it was |
| `TASK_DEPENDENCY_ADDED` | `TaskDependencyAddedEvent` | since 2.11: `dependencyId`, `taskId` (the task it was made on), `sourceTaskId`, `targetTaskId`, `type` (`blocks`, `blocked_by`, `related`, `duplicates`), `boardId`, `tenantKey`, `actorId`, `cause` (board, API, sync or import) |
| `TASK_DEPENDENCY_REMOVED` | `TaskDependencyRemovedEvent` | since 2.11: the same, for the dependency as it was |
| `TASK_LINK_ADDED` | `TaskLinkAddedEvent` | since 2.11: `linkId`, `taskId`, `boardId`, `tenantKey`, `linkType`, `objectType` / `objectId` (host object links), `actorId`, `cause`; no URL or label. Not dispatched when `attachObject()` returns an existing link |
| `TASK_LINK_UPDATED` | `TaskLinkUpdatedEvent` | since 2.11: the same, after an edit |
| `TASK_LINK_REMOVED` | `TaskLinkRemovedEvent` | since 2.11: the same, for the link as it was (`remove()`, `detachObject()`) |
| `TASK_MEMBER_REMOVED` | `TaskMemberRemovedEvent` | since 2.11: `memberId`, `taskId`, `boardId`, `tenantKey`, `userId`, `role`, `actorId`, `cause` |

**Where the 2.11 events come from (audit KO-T-L1).** `TASK_TIME_*`, `TASK_DEPENDENCY_*`, `TASK_LINK_*` and `TASK_MEMBER_REMOVED` (like `TASK_MEMBER_ADDED`) are dispatched by the board and API actions, i.e. the calls to `TaskTimeLogger`, `TaskDependencyManager`, `TaskLinkAttacher` and `TaskMemberAssigner` (an import's dependencies go through `TaskDependencyManager` too). A provider sync (`SyncTaskWriter`), the people sync (`PeopleProjection`, `SyncPeopleWriter`), the import updater (`ImportedTaskUpdater`) and the move to another board (`TaskMover`, which drops members and dependencies the target cannot keep) change members, links and dependencies **without** these events, and erasing a task or a board dispatches only `TASK_ERASED` and `BOARD_EMPTIED` / `BOARD_DELETED`. A host projection built from the ADDED / REMOVED pairs alone drifts: rebuild the affected task from the `TASK_REMOTE_*` / `SYNC_*` events, `TASK_BOARD_CHANGED` and `TASK_ERASED` (or reload the task). Events for those paths are a follow-up. `TASK_ERASED` is dispatched **inside** the erase's transaction (since 2.22.0 one transaction for a whole API delete), so it may still roll back: act on anything irreversible, such as deleting stored files, after the commit (audit SU2-I4).

Outside a deferred write (the board UI, the API) these 2.11 events are dispatched right after the save, and since 2.11 a listener that throws is logged as an error (`TaskBoard: a listener failed after the write was committed`) instead of failing the saved write (audit KO-T-L2). The older events (`TASK_CREATED`, `TASK_MEMBER_ADDED`, …) keep propagating a listener's exception at depth 0, as before: their listeners must not throw.

A decision event, `COLUMN_DELETE_CHECK` (`ColumnDeleteCheckEvent`: `boardId`, `tenantKey`, `columnIds`, `user`), lets the host warn before a column is deleted: `addWarning($columnId, $text)` adds plain-text lines that the edit-column dialog shows above *Delete column* and repeats in its confirmation. It is dispatched once per board page, for a person who may manage the columns of a board with more than one column; it never refuses the deletion (who may delete stays the access checker's `canManageColumns()`).

### Template blocks and partials

Restyle a page by extending it and overriding a block instead of copying it:

| Page | Blocks |
|---|---|
| `manage/index.html.twig` | `nowo_task_board_toolbar` |
| `manage/board.html.twig` | `nowo_task_board_toolbar`, `nowo_task_board_flashes`, `nowo_task_board_columns`, `nowo_task_board_column` (per column) |
| `manage/list.html.twig` | `nowo_task_board_toolbar`, `nowo_task_board_list` |
| `manage/task.html.twig` | `nowo_task_panel`, `nowo_task_toolbar`, `nowo_task_subtasks`, `nowo_task_relations` (since 1.11 defined in `_task_blocks.html.twig`, imported with `{% use %}` by the task page and the task panel; override them in a template extending `task.html.twig` as before) |

Partials: `_board_column.html.twig` (`column`, `tasks`), `_task_card.html.twig` (`task`, optional `taskTree` for the
subtask counter) and `_subtask_tree.html.twig` (`tasks`, `taskTree`, `depth`): a recursive tree of any depth with a
done / total counter per node and `<details>` to expand / collapse. The controller passes `taskTree`
(`Nowo\TaskBoardBundle\Support\TaskTree`, built from the board's tasks in one query) to the board, list and task pages;
`nowo_task_board_subtask_progress(task)` gives done / total from `task.subtasks` when no tree is at hand (every stored subtask, whoever asks). Semantic
classes: `nowo-task-column`, `nowo-task-card` (`__title`, `__meta`, `__priority`, `__subtasks`), `nowo-task-subtree`
(`__item`, `__row`, `__progress`, `__children`), `nowo-task-panel`, `nowo-task-link--host-object`.

## Using it from a DDD / hexagonal application

TaskBoard is a **bounded context with its own model and persistence**: its own Doctrine entities (`Task`,
`TaskBoard`, `BoardColumn`, `TaskComment`, ...), mapped by the bundle on `database.entity_manager`, plus its own UI
and optional API. Keep it beside your domain, not inside it: your domain never references TaskBoard entities, and
TaskBoard never needs your domain classes.

**What the bundle needs from you**

- `user_class`: a Doctrine entity **in the same entity manager** as the TaskBoard tables, with a scalar `getId()`.
  TaskBoard maps creator, member, author and time-entry users as `ManyToOne` to it (rewritten at
  `loadClassMetadata`; no `resolve_target_entities` needed). In a hexagonal app this can be your infrastructure
  user record, not your domain `User`. Labels come from `getDisplayName()`, `getFullName()`, `getEmail()`,
  `getUsername()` or `getUserIdentifier()`; the web UI expects Symfony `UserInterface`.
- Tenants and host objects are plain strings: a board's `tenantKey`, and task links to host objects
  (`objectType` + `objectId`, `TaskLink::forHostObject()`), resolved by your `TaskObjectLinkResolverInterface`.

**Ports you implement** (service ids in config). Since 2.15 every port that took a bundle entity, the HTTP `Request`
or an `UploadedFile` has a framework-free twin that takes value objects (snapshots with ids, a request context, an
upload): implement the twin in a DDD host; see [ARCHITECTURE](ARCHITECTURE.md#host-ports) for the full table.

| Concern | Interface |
|---|---|
| Who may be assigned | `Assignee\TaskAssigneePolicyInterface` |
| Access | `Security\TaskBoardAccessCheckerInterface`, `TenantAwareTaskBoardAccessCheckerInterface`, `TaskBoardTeamMembershipResolverInterface` |
| Tenancy | `Tenancy\TaskBoardTenantResolverInterface`, `FirstBoardProvisioningInterface`, `Board\BoardScopeProviderInterface` |
| Links to your objects | `Link\TaskObjectLinkResolverInterface` |
| Boards of the multi-board list (since 2.13) | `MultiBoard\MultiBoardScopeProviderInterface` (values only) |
| API | `Api\Hook\TaskApiRequestAuthenticatorInterface`, `TaskApiAttachmentStoreInterface`, `TaskApiTimeStoreInterface` (twins), users, workspace, plan gate, rate limiter, ... |
| Provider sync | `Sync\Hook\ProviderCredentialSourceInterface`, `SyncPersonDirectoryInterface`, `SyncedFileStorageInterface`, ... (twins) |

Policy decisions can also be answered by listening to `TaskBoardEvents::BOARD_ACCESS_CHECK`, `TASK_ACCESS_CHECK`,
`BOARD_LIST_QUERY` and `QUOTA_CHECK`.

**Events you translate** (after flush; listen in your infrastructure layer and map to your own messages):
`TASK_CREATED`, `TASK_UPDATED`, `TASK_MOVED`, `TASK_COMPLETED`, `TASK_REOPENED`, `TASK_MEMBER_ADDED`,
`TASK_COMMENT`, `TASK_MENTION`, `TASK_BOARD_CHANGED`, `TASK_ERASED`, `BOARD_CREATED`, `BOARD_UPDATED`,
`BOARD_EMPTIED`, `BOARD_DELETED`, `API_WRITE`, and the `SYNC_*` events. Since 2.10 also `TASK_ARCHIVED`,
`TASK_RESTORED`, `TASK_COMMENT_DELETED`, `COLUMN_CREATED`, `COLUMN_UPDATED`, `COLUMN_DELETED` and `COLUMNS_REORDERED`,
and since 2.11 `TASK_TIME_LOGGED`, `TASK_TIME_REMOVED`, `TASK_DEPENDENCY_ADDED`, `TASK_DEPENDENCY_REMOVED`,
`TASK_LINK_ADDED`, `TASK_LINK_UPDATED`, `TASK_LINK_REMOVED` and `TASK_MEMBER_REMOVED`, which carry scalars only (see
[Events after writes](#events-after-writes)).

Since 2.10 every task event also has scalar getters, taken when the event is made: `getTaskId()`, `getBoardId()`,
`getTenantKey()`, `getTaskNumber()`, `getActorId()` (the actor's `getId()` as a string), plus
`TaskMovedEvent::getFromColumnId()` / `getToColumnId()`, `TaskCommentEvent::getCommentId()`,
`TaskMentionEvent::getMentionedUserIds()`, `TaskMemberAddedEvent::getMemberId()` / `getUserId()` / `getRole()`; the
board events have `getBoardId()`, `getTenantKey()`, `getActorId()`. A translator then never touches an entity:

```php
#[AsEventListener(event: TaskBoardEvents::TASK_COMPLETED)]
final class TaskCompletedTranslator
{
    public function __construct(private MessageBusInterface $bus) {}

    public function __invoke(TaskCompletedEvent $event): void
    {
        $this->bus->dispatch(new WorkItemCompleted(       // your own message
            taskId: $event->getTaskId(),
            tenantKey: $event->getTenantKey(),
            actorId: $event->getActorId(),
        ));
    }
}
```

**Commands** go through the bundle services. Since 2.10 the main ones have ports, aliased to the bundle's classes:
`Service\TaskManagerInterface`, `TaskBoardCreatorInterface`, `TaskBoardEditorInterface`, `TaskCommentManagerInterface`,
`TaskTimeLoggerInterface` and `BoardColumnManagerInterface`, and since 2.11 `Move\TaskMoverInterface` and
`Service\TaskBoardEraserInterface`: type-hint them, double them in tests, decorate them (a decorator wraps your calls;
the bundle's own controllers and API keep calling the classes). For account erasure, call
`TaskSyncPeopleReassigner::detachUser()` from your erasure flow.

**The ports check nothing.** Like the classes, they trust their caller: no access, tenant, plan, quota or CSRF check.
Before calling one from your own endpoint, check what the bundle's controllers check: `TaskBoardResourceAccessChecker`
(`canEditTask()`, `canEditBoard()`, `canManageBoard()`, `canManageColumns()`, `canTrackTime()`), that the board belongs
to the current tenant and its plan has the module, comment rights (`comments.readers_can_comment`, the author rules of
`TaskCommentManager::isAuthor()`), and `TaskManagerInterface::activeTaskRefusal()` before a `create()` or `restore()`.
Otherwise any signed-in user could change another tenant's tasks. `TaskMoverInterface` is no exception: check
`canViewTask()` / `canEditTask()` on the task, `canEditBoard()` on both boards, that the target is one of
`TaskBoardTargetIdsInterface::targets()` and the tenant, as `TaskCopyController` does.

**The eraser's port is the exception: it checks access itself.** `TaskBoardEraserInterface::emptyBoard()`,
`deleteBoard()` and `eraseTask()` refuse with `AccessDeniedException` unless `canManageBoard($actor, $board)` allows it,
before anything is deleted, and a resumed cursor must be the signed cursor of the same board, actor and operation. A
decorator or replacement must keep both checks (delegate to the bundle's class, or repeat them); the port never relaxes
them. You still check the tenant, the plan and CSRF, as the API does.

**Known limitations**

- Since 2.15 users need not be a Doctrine entity: with `database.user_reference: id` the rows keep the user's id and
  `user_directory` finds the user again (see [ARCHITECTURE](ARCHITECTURE.md#mapping-and-user-references)); the default
  is still the relation to a Doctrine `user_class`. `database.mapping_type: xml` and the private entity manager (the only
  mode since 3.0) complete the DDD path.
- The events carry ids, the actor object and `get*Snapshot()` accessors; since 3.0 no entity getter or public entity
  property (deprecated since 2.15, removed in 3.0).
- The remaining services (`TaskLinkAttacher`, `TaskDependencyManager`, `TaskMemberAssigner`, `TaskCopier`, ...) are
  `final` without a port and take the bundle's entities. Since 2.29 the id-based ports below cover the writes a host
  needs (create, update, move, complete, members, comments, links, dependencies, documents, time, columns).

### Host ports by id (since 2.29)

Four public services let a host use TaskBoard **by id only** (DDD-host checklist B1, B4, B7, B8): no entity, no user
object and no DQL over TaskBoard tables in your code.

| Port | What |
|---|---|
| `Service\TaskCommandsInterface` | writes, as a user given by id; returns `View\TaskView` or the new row's id |
| `Service\TaskBoardAccessInterface` | the bundle's access decisions by id |
| `Service\TaskBoardQueryInterface` | lists and counts (system read, no access check) |
| `Service\TaskFlowStatsInterface` | flow statistics for analytics (system read) |

**The user: `ValueObject\UserRef`.** `UserRef::ofId('42')` (or `UserRef::of($user)`) holds the id only. TaskBoard looks
it up again on every call (`user_directory` with `database.user_reference: id`, the `user_class` entity otherwise; the
answer must have exactly that id) and judges that user with that user's own roles, never the signed-in session's.

```php
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Exception\TaskBoardAccessDeniedException;
use Nowo\TaskBoardBundle\Exception\TaskChangedException;
use Nowo\TaskBoardBundle\Service\TaskCommandsInterface;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Nowo\TransactionContract\TransientStorageFailure;

final class EscalateIncident
{
    public function __construct(private TaskCommandsInterface $tasks)
    {
    }

    public function __invoke(string $boardId, string $actorId, string $assigneeId, string $title): string
    {
        $actor = UserRef::ofId($actorId);
        $task  = $this->tasks->createTask($actor, $boardId, new TaskFormData($title, tags: ['incident']));
        $this->tasks->addMember($actor, $task->id, UserRef::ofId($assigneeId), TaskMemberRole::Assignee);
        $this->tasks->addHostObjectLink($actor, $task->id, 'monitor', '17', 'API monitor');

        return $task->id;
    }
}
```

**Commands** (`TaskCommandsInterface`): `createTask` (all task form fields, a parent, `completed: true` to create it
done), `updateTask`, `moveTask`, `completeTask` (also on a board without columns), `archiveTask`, `restoreTask`,
`deleteTask`, `addMember` / `removeMember`, `addComment`, `addLink`, `addHostObjectLink` (`TaskLink::forHostObject()`),
`addDependency`, `addDocument`, `logTime`, `addColumn` (at a position) and `reorderColumns`. Two **system calls** take no
user and check no access: `adjustTotalTime(taskId, deltaSeconds)` (one atomic `UPDATE`, clamped at 0: concurrent
adjustments never lose one) and `clearTimeEntrySnapshotsForUser(userId)` (erasure: clears the task title and external id
copies of the user's detached time entries, in batches; idempotent).

- **Access at every call.** The rule of the page: the global gate (`security.access_roles` or your checker), then edit
  rights on the board (create, columns: also `canManageColumns`) or the task (every task change), comment rights for a
  comment (`comments.readers_can_comment`), `canTrackTime` for time, the board's manage right to delete; your
  `BOARD_ACCESS_CHECK` / `TASK_ACCESS_CHECK` listeners decide as on the pages. An unknown user, an unknown id (ids are
  compared byte for byte) and a refusal all throw `TaskBoardAccessDeniedException` with the same message.
- **Tenancy.** With `tenancy.enabled` a board (and its tasks) is reached only through a tenant the user may open: the
  board must have a tenant key and your tenant resolver must answer that tenant for the user, as on the pages and in
  the Task API. A user your resolver no longer opens the tenant to, a team member from another tenant and a holder of a
  global `security.manage_roles` role outside the tenant are refused; so is any board without a tenant. The access port
  answers `false` the same way.
- **One write unit per call.** One transaction, or a savepoint inside yours; the task events are held until it
  commits and dropped when it rolls back.
- **Concurrency.** A task write locks the task's row first (after the column it enters, in the bundle's fixed lock
  order). Pass the `TaskView::$revision` you read as `$expectedRevision` to `updateTask` / `moveTask`: a task changed
  meanwhile throws `TaskChangedException` (map it to **409 Conflict** with `X-Conflict-Code: TaskChangedException::CODE`,
  i.e. `CONFLICT_001`, and `currentRevision`) and nothing is written.
  A lock conflict (deadlock, lock wait timeout) throws `Nowo\TransactionContract\TransientStorageFailure`: nothing was
  written, retry (an HTTP edge answers 503 with `Retry-After`).
- The other errors are the pages' ones: `TaskReopenRefusedException` (your active-task limit),
  `ColumnTransitionRefusedException`, `UnassignableUserException`, `TaskLinkedToProviderException`, and
  `InvalidArgumentException` for invalid input (checked before anything is written). Since 2.30.2 the input goes through
  the same `Validation\TaskConstraints` as the page forms: link URLs http(s) only, task colour `#rrggbb`, column colour
  hex, at most 20 tags of at most 64 characters, comment, time note, link label and external id lengths. Map it to
  **422** at an HTTP edge, as the Task API does for its validation errors.

**Access by id** (`TaskBoardAccessInterface`): `canAccess`, `canViewBoard`, `canEditBoard`, `canManageBoard`,
`canViewTask`, `canEditTask`, `canTrackTime`, `filterBoardIds` (at most 500). An unknown user or id answers `false`.

**Queries** (`TaskBoardQueryInterface`): `findBoards(BoardCriteria)`, `findBoardById`, `countActiveBoards(tenantKeys)`,
`findTasks(TaskCriteria)` / `countTasks`, `findTaskById`, `findTasksByIds`, `countOpenTasks(tenantKeys)` and
`tagCounts(tenantKeys)`. `TaskCriteria::forTenants([...])` or `forBoards([...])`, then `withCompleted()`,
`withArchived()`, `dueBetween($from, $to)`, `inColumn()`, `createdBy($userId)`, `topLevelOnly()`, `sortedBy(TaskSort)`
and `page($offset, $limit)` (at most 500 per page; every order ends with the id, so pages are stable). Tenant keys and
ids are matched **byte for byte**: the database selects candidates and PHP keeps only the rows whose key is `===` one
you asked, so a case-insensitive collation never mixes `acme` and `ACME`; counts are summed per exact key. Since 3.34
`findTasks()` / `findTasksByIds()` read scalar rows (no entity hydrated; what the database holds, not unflushed
changes), and `withoutDescription()` keeps the description out of the query for callers that never show it
(automations, reminders): each `TaskView` then has `description` null and `descriptionLoaded` false.

```php
$due = $query->findTasks(
    TaskCriteria::forTenants(['org-7'])
        ->withCompleted(false)
        ->dueBetween(new DateTimeImmutable('today'), new DateTimeImmutable('+1 day'))
        ->sortedBy(TaskSort::DueAsc)
        ->page(0, 100),
);
foreach ($due->items as $task) { /* TaskView: ids, scalars, dates */ }
$open = $query->countOpenTasks(['org-7', 'org-8']); // ['org-7' => 12, 'org-8' => 0]
```

**Flow statistics** (`TaskFlowStatsInterface`): `dailyFlow(tenantKeys, from, to, timeZone)` (created and completed per
tenant and day), `completedSamples(...)` (created and completed dates of the tasks completed in the window: lead time)
and `firstEntries(tenantKeys, columnName, from, to)` (the first time each task entered a column, from the task history).
Windows are `[from, to)`, at most 400 days; at most 5,000 samples per call.

**Events after your commit.** With `events.after_host_commit: true` (opt-in)
and doctrine/dbal 4, a TaskBoard write you wrap in your own transaction dispatches its change events after **your**
commit, and never when you roll back ([CONFIGURATION](CONFIGURATION.md#database)). The three hook events that carried
objects only also have ids now: `BoardListQueryEvent::getSubjectId()`, `ColumnDeleteCheckEvent::getUserId()`,
`AbstractColumnEvent::getActorId()`, each with `getOccurredAt()`; the object accessors were removed in 3.0.

**Your entities that point at TaskBoard rows.** TaskBoard rows live in TaskBoard's own
unit of work. An entity of yours with a `ManyToOne` to `Task`, `TaskComment`, `TaskBoard`, ... gets the row as a
**reference by id**, and never cascades persist to it:

```php
$note->task = $entityManager->getReference(Task::class, $taskId); // no query, no TaskBoard entity in your unit of work
$entityManager->persist($note);
$entityManager->flush(); // writes your row and its foreign key; never inserts or updates a TaskBoard row
```

Read the task through `TaskBoardQueryInterface` when you need its fields; write it through `TaskCommandsInterface`.

## Board index and default view (since 1.24)

The board index (`templates.index`, `manage/index.html.twig`) is a list page: the header with its actions, one panel with the boards or an empty state, *New board* for whoever may
create a board here (since 2.1.1 one button: in the header when there are boards, else in the empty state), and the **New board**
dialog (`nowo-task-board-dialog`), with a `<noscript>` copy of the form under the list. Blocks for a page extending it:

| Block | Content |
|-------|---------|
| `nowo_ui_page_header` | The whole header (UiKit's), from `page.header`: *New board* when there are boards, *Back* with `dashboard_route` |
| `nowo_ui_list_row` | One board as table cells (`row`, `loop` in context); default `manage/_board_row.html.twig` |
| `nowo_ui_list_after` | After the list: the `<noscript>` New board form |
| `nowo_ui_modals` | The New board dialog |

With no boards, the scaffold draws `page.empty` (the message and, for creators, *New board*) through UiKit's `empty` partial.
Since 2.0.0 `nowo_task_board_toolbar`, `index_actions`, `index_board_item` and `index_empty` are gone from the index
([UPGRADING](UPGRADING.md#to-200-uikit-page-contract)).

Partials for host pages: `manage/_board_list.html.twig` (`boards`: the same items, e.g. in a board switcher dialog;
it prints whatever it gets, so pass boards already filtered with `TaskBoardResourceAccessChecker::filterBoards()`),
`manage/_board_list_item.html.twig` (`board`: name, description, Board / List / Gantt links with icons, each with an
`aria-label` naming the board, in a group named after it) and `manage/_board_create_form.html.twig` (`form`;
`in_dialog` adds *Cancel*; `id_prefix` for a second copy on the page; since 1.26 the form's id is
`<id_prefix>nowo-task-board-create-form`, `with_actions: false` leaves out the action row so a dialog can render it in
its footer with `form="nowo-task-board-create-form"`, and the action row of `in_dialog` carries
`data-nowo-ui-dialog-actions` for a host dialog). Since 2.7.0 *Back* and *Cancel* show `arrow-left` and `x` like
Create's `plus`; `back_icon`, `cancel_icon`, `create_icon` (a Tabler name, or `false`) change them, `step_testid_prefix`
(default `nowo-task-board-create`) renames the `-scopes`, `-next`, `-details`, `-advanced` and `-back` testids and
`form_class` adds classes to the form. `manage/_board_create_actions.html.twig` (the footer for `with_actions: false`)
takes the same icons and `back_testid` / `step_testid_prefix`.

**Invalid New board.** The create action answers `422` with the values and errors: the index page with the dialog open
(and an error flash), or — when the request carries the `board.create_dialog_header` header (a host dialog that posts
with `fetch`) — only `_board_create_form.html.twig`, with `Vary` on that header. A POST without the form still goes
back to the index. `?new=1` opens the dialog on load.

**Default view.** `board.default_view_resolver` names a `TaskBoardDefaultViewPolicyInterface` service:
`defaultView($user, $board)` answers `board`, `list` or `gantt` (null = board). A main GET of the plain board route
then redirects to the board's list or Gantt route (the query string is kept, without route variables or `_` keys), except with `?view=board`, an XHR
request, or a same-origin `Referer` under the board's own path (the user chose the board view from another page of
the board). The bundle's Board links (index, list and Gantt view switches) carry `?view=board`.

```yaml
nowo_task_board:
    board:
        default_view_resolver: App\Tasks\PreferredTaskViewResolver
        create_dialog_header: X-Beacon-Dialog
```

## Edit and delete boards (since 3.11)

Beacon request 2026-12-01. Whoever may **manage** a board (`TaskBoardResourceAccessChecker::canManageBoard()`: by default
its creator and `security.manage_roles` holders; a host decides with `BoardAccessCheckEvent::ACTION_MANAGE`) gets
*Edit board* and *Delete board*:

- in the header of the board, list, Gantt and calendar pages (`nowo_task_board_manage_actions(board)`, merged into the
  header's actions);
- on each row of the board index and of `manage/_board_list.html.twig` / `_board_list_item.html.twig` (a host's board
  switcher), through `manage/_board_manage_actions.html.twig` (`board`, `target_path`: where a save comes back to;
  `_board_list.html.twig` passes its `manage_target_path`). The links name the board for a screen reader.

Both open on-demand UiKit remote dialogs whose empty shells are `manage/_board_manage_dialogs.html.twig` (the bundle's
pages render them; **a host page with a board list includes that partial once**). Without JavaScript (or from a host
link) the same routes are full pages: `templates.board_settings` and `templates.board_delete`, with the board in the
trail (`breadcrumbsMode: auto`: a host's BreadcrumbKit trail wins).

| Route (`routes.*`) | Path | What |
|--------------------|------|------|
| `board_settings` | `/tools/task-board/board/{boardId}/settings` (GET, POST) | Name, icon (`board.icon`), description (`board.description_form_type`) and, under *Advanced*, the slug — the New board form (`TaskBoardFormType` with `settings: true`). Save is first. An empty slug keeps the current one; another board's slug in the tenant is `422`; a board saved meanwhile is `409` (the dialog's `baseDigest`), nothing written. `BOARD_UPDATED` names `name`, `icon`, `description`, `slug`. |
| `board_delete` | `/tools/task-board/board/{boardId}/delete` (GET, POST) | The tasks it erases (tracked time is kept, detached), the host's warnings, and the board's name typed again (`TaskBoardDeleteFormType`, CSRF `task_board_board_delete`); *Delete board* stays disabled until it matches. A board that follows a provider is refused (unlink it first); a host may refuse too (`409`). Then the boards (`index?boards=1`) with a flash. |

The answers: the fragment for `X-Nowo-Dialog: 1`, 204 + `X-Nowo-Redirect` after a write from the dialog, a redirect
otherwise; `422` / `409` with the form and the error. A board the person cannot see (or of another tenant) is `404`, one
they may not manage `403`, on GET and POST.

**Big boards.** The request runs one slice of `TaskBoardEraser::deleteBoard()` (its time budget); when the board is not
gone yet, the flash says the rest is deleted in the background and `TaskBoardDeleteContinuationInterface::schedule()`
takes over: by default `TerminateTaskBoardDeleteContinuation` goes on at `kernel.terminate` (after the response, same
person, up to 15 slices; a board still there afterwards is deleted again by the next *Delete board*). The last board of
a project may be deleted: a first-board provisioner (`tenancy.first_board_provisioner`) creates one on the next visit.

**Hooks.**

| Hook | Use |
|------|-----|
| `BOARD_ACCESS_CHECK` with `ACTION_MANAGE` | Who sees and may use both dialogs (also the eraser, the Task API's board update / delete) |
| `BOARD_DELETE_CHECK` (`BoardDeleteCheckEvent`) | `addWarning()` lines in the Delete board dialog; `refuse($reason)` shows the reason and deletes nothing |
| `BOARD_UPDATED`, `BOARD_DELETED` | The audit trail after the commit (ids, changed fields, counts) |
| `board.delete_continuation` | Your own end of a big board's deletion (e.g. Messenger) |
| `templates.board_settings`, `templates.board_delete` | The full pages (your breadcrumbs, your layout) |

### Board management: Standard Symfony host

```php
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\BoardDeleteCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class ProjectBoardRules
{
    #[AsEventListener(event: TaskBoardEvents::BOARD_ACCESS_CHECK)]
    public function manage(BoardAccessCheckEvent $event): void
    {
        if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE && !$this->projects->mayManageBoards($event->getSubject(), $event->getBoardSnapshot())) {
            $event->deny();
        }
    }

    #[AsEventListener(event: TaskBoardEvents::BOARD_DELETE_CHECK)]
    public function beforeDelete(BoardDeleteCheckEvent $event): void
    {
        $rules = $this->automations->countForBoard($event->boardId);
        if ($rules > 0) {
            $event->addWarning(sprintf('%d automations use this board; they will stop.', $rules));
        }
    }
}
```

On a page with your own board list: `{{ include('@NowoTaskBoardBundle/manage/_board_list.html.twig', {boards: boards, manage_target_path: app.request.requestUri}) }}`
and once on the page `{{ include('@NowoTaskBoardBundle/manage/_board_manage_dialogs.html.twig') }}`.

### Board management: DDD / hexagonal host

Write through the ports, after your own checks (manage decision, tenant, CSRF of your form):
`Service\TaskBoardSettingsEditorInterface::update($board, TaskBoardFormData, $actor)` (throws
`TaskBoardSettingsRefusedException` `changed` / `slug_taken`; set `$data->baseDigest = BoardSettingsDigest::of($board)`
when you showed the board to someone) and `Service\TaskBoardEraserInterface::deleteBoard()` (it checks the manage
decision itself). A Messenger continuation implements `TaskBoardDeleteContinuationInterface` and keeps the signed cursor
in the message (never in a browser).

**Quick add of several tasks and the parent on create.** The *New task* box of a column (`_inline_task_add.html.twig`) is
a textarea: one task per line, in order, in that column (at most 50 lines of at most 255 characters; one quota check
with the number of lines). Enter adds, Shift+Enter starts another line (IME-safe), and the box of the same column has
the focus again when the page comes back. The add task dialog (`_add_task_modal.html.twig`) chooses the column and,
since 3.11, a parent among the board's active tasks (`taskForm.parentId`).

## Trash: restore and delete for good (since 3.15)

Beacon spec 274 block A. Off by default (`trash.enabled: false`: every delete is final, as before). With it on,
*Delete* moves to the trash everywhere — the board's *Delete board* (now *Move to trash*, no name to type), the task
menu's *Delete* (the next page offers *Undo*), the Task API's `DELETE` of a list or a task, and the operations
(`TaskApiBoardOperations::deleteBoard()`, `TaskApiTaskOperations::deleteTask()`, `TaskCommands::deleteTask()`). A board,
the tasks of a board (*Empty board*) or tasks with their live subtasks go as one **batch**
(`Trash\Entity\TaskBoardTrashEntry`, table `task_board_trash`); columns, comments, documents, dependencies, links,
custom values, history and members stay on the rows and follow them. Every read of the bundle leaves trashed rows out
(a trashed board or task URL is a `404`, or the *In the trash* page with `trash.show_trashed_page`).

| Route (`routes.*`) | Path | What |
|--------------------|------|------|
| `board_empty` | `/tools/task-board/board/{boardId}/empty` (GET, POST) | *Empty board*: every live task to the trash, the board and its columns stay; the board's name typed (CSRF `task_board_board_empty`). In the board's header and rows. |
| `board_trash` | `/tools/task-board/trash` (GET) | The trash of the current tenant (`trash.page`, default on; `templates.board_trash`): the batches the person may manage, newest first, 50 a page, with *Restore* and *Delete for good*. Linked from the board index. |
| `board_trash_restore` | `/tools/task-board/trash/{batchId}/restore` (POST, CSRF `task_board_trash`) | Restores a batch; back to `_target_path`, else the board. A refusal (the host's `RESTORE_CHECK`, the board in the trash) is a flash. |
| `board_trash_purge` | `/tools/task-board/trash/{batchId}/purge` (GET, POST) | *Delete for good*: the name typed (CSRF `task_board_trash_purge`), the purge permission; one slice of the eraser per request (tracked time kept, detached), the flash says how many tasks remain. |

**Rules.** Whoever may manage the board (`canManageBoard()`) may trash and restore; *Delete for good* needs the purge
permission too (`trash.purge_permission`, default: the managers) and is **never** in the Task API or the operations. A
board or task that follows a provider is refused. A restore puts a task whose column is gone in the first column and
one whose parent is not live at the top level; an archived task stays archived; a board's slug stays taken while it is
in the trash, and task numbers are never reused. Batches older than their tenant's retention (`trash.retention_days`,
default 30; `trash.retention_resolver` per tenant) are purged by `nowo:task-board:trash:purge` (cron) or
`purgeExpired()` (a Messenger handler).

**Hooks.**

| Hook | Use |
|------|-----|
| `TaskBoardEvents::TRASHED`, `RESTORED` (`TaskBoardTrashEvent`) | The audit trail: the batch entry, the actor, the channel (`web`, `api`, `mcp`) |
| `TaskBoardEvents::RESTORE_CHECK` (`TaskBoardTrashRestoreCheckEvent`) | `refuse($reason)`: a plan limit; nothing restored |
| `TaskBoardEvents::PURGED` (`TaskBoardTrashPurgedEvent`) | Per slice: the erased `taskIds` and `documentIds` (drop your files), `done`, `boardDeleted`; since 3.17.0 `attachments` (`TaskBoardPurgedAttachment`: task id, link id, url, the stored copy's `storedRef` to delete from your storage, name) |
| `trash.retention_resolver` | `TaskBoardTrashRetentionInterface::retentionDays($tenantKey)`: days per project / organisation |
| `trash.purge_permission` | `TaskBoardTrashPurgePermissionInterface::canPurge($actor, $entry)` |
| `templates.board_empty`, `templates.board_trash`, `templates.board_trashed` | The full pages |

**Points to know (audit ZHF).**

- `RESTORE_CHECK` runs **before** the restore takes its locks: a plan-limit listener counts what is live at that moment,
  so two restores at once can both pass. A host that must hold a hard limit re-checks after `RESTORED` (or takes its own
  lock, e.g. on the project row, in the listener and keeps it to the end of the request's transaction).
- Purging a **whole board** erases every task on it, also tasks of other batches of that board (trashed one by one
  earlier): those batches go without a `PURGED` of their own — their task and document ids are in the board's `PURGED`
  slices (and each task has its `TASK_ERASED`).
- A purge re-reads its batch under the board's lock at every slice: a batch restored (or purged) meanwhile stops the
  purge with no further deletion and no `PURGED`.
- A move (to another board, or a board restructure) leaves the moving tree's subtasks in the trash where they are, at
  the top level; a restore brings back only the tasks still on the batch's board. A re-import does not match a task in
  the trash on the same board: it creates the row again (a subtask of the file hangs on the new live parent). A task in
  the trash on *another* board of the tenant still counts as imported there (the row is skipped, as for a live one)
  until it is purged. Restoring the old batch after such a re-import leaves two tasks with the same external id: the next
  re-import updates only one of them (the first it finds); delete or merge the other by hand.
- A restore while a whole board is being purged brings the board back with what the purge had not erased yet: the
  slices already erased stay erased.
- A move (task move or board restructure) locks the source and target boards first: a board that went to the trash
  meanwhile, or a task or subtask of the tree that did, refuses the move as *changed since* (`stale`); the user retries.
  Moving tasks to the trash flags only the rows on the batch's board, and a restore that finds none of the batch's tasks
  left is refused as *no longer in the trash* (no `RESTORED`).

### Trash: Standard Symfony host

```php
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskBoardTrashRestoreCheckEvent;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrashRetentionInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class ProjectTrashRules implements TaskBoardTrashRetentionInterface
{
    public function retentionDays(string $tenantKey): int
    {
        return $this->projects->trashDays($tenantKey) ?? 30; // asked on every purge run, never kept
    }

    #[AsEventListener(event: TaskBoardEvents::RESTORE_CHECK)]
    public function planLimit(TaskBoardTrashRestoreCheckEvent $event): void
    {
        if (!$this->plans->allowsMoreTasks($event->entry->getTenantKey(), $event->entry->getTaskCount())) {
            $event->refuse('Your plan allows no more tasks.');
        }
    }
}
```

```yaml
nowo_task_board:
    trash: { enabled: true, retention_resolver: App\TaskBoard\ProjectTrashRules }
```

### Trash: DDD / hexagonal host

Depend on `Trash\TaskBoardTrashInterface`: `trashBoard()`, `trashBoardTasks()`, `trashTasks()`, `restore()`, `purge()`
(people only), `purgeExpired()` and `entries([$tenantKey, …])` — exactly those tenant keys (`''` for the boards outside
any tenant), for your common trash page; then set `trash.page: false`. Every method checks the manage decision itself;
your application layer still checks the tenant and CSRF.

## Columns, column sets and the task panel (since 1.11)

All opt-in or backward compatible: a host that does nothing keeps the 1.10 pages, plus the column icon field and the
column set buttons for board editors.

### Column icon, rename, colour, delete

Board editors (`canEditBoard`) rename, recolour and give an icon to a column in the edit dialog, and delete it there
(`column_delete`, CSRF token id `task_board_column_delete`): its tasks move to the end of the first remaining column
(completed when that column is the last one, reopened otherwise) and the last column of a board is never deleted
(flash `task_board.flash.column_last`). Read-only users see none of these controls and get 403 on the routes.

`BoardColumn::$icon` holds a name such as `tabler:bug`, picked from `board.column_icons`. The column header renders it
through `manage/_column_icon.html.twig` → UiKit `components/_icon.html.twig`: with `nowo_ui_kit.icon_set: ux_icon` the
full name goes to `ux_icon()` (import the icons you offer in the host, e.g. `bin/console ux:icons:import tabler:bug`),
with the webfont sets the bare name (`ti ti-bug`); `icon_set: none` shows no icon.

Since 2.9.0 a column icon may also be **one emoji**, printed as text (`aria-hidden="true"`, the column name stays the
accessible text, with any icon set). `board.column_icon_form_type` gives the dialogs the host's widget instead of the
grid; the bundle validates the value on every write path (form, API, config, column sets): one emoji of at most 16 bytes
or an id of `board.column_icons` / `board.default_columns`. The Beacon setup:

```yaml
nowo_task_board:
    board:
        column_icon_form_type: Nowo\UiKitBundle\Form\EmojiPickerType
        column_icon_form_options: { max_bytes: 16 }
        default_columns:
            - { name: 'To do', color: '#94a3b8', icon: '📝' }
            - { name: 'In progress', color: '#3b82f6', icon: '🚧' }
            - { name: 'Review', color: '#f59e0b', icon: '👀' }
            - { name: 'Done', color: '#22c55e', icon: '✅' }
```

New boards get these icons. For boards that already exist:

```bash
bin/console nowo:task-board:apply-default-column-icons --dry-run          # every active board: what would change
bin/console nowo:task-board:apply-default-column-icons --tenant=project-42 # one tenant's boards
bin/console nowo:task-board:apply-default-column-icons --board=BOARD_ID    # one board (add --tenant to require its tenant)
bin/console nowo:task-board:apply-default-column-icons --board=BOARD_ID --include-archived  # an archived board
```

Runs over every board and per tenant cover active boards only; `--board` skips an archived board (and says so) unless
`--include-archived` is given. An empty `--tenant` (e.g. an unset shell variable) is an error, not "every tenant".

With the default grid, a column whose icon the grid does not offer (such an emoji) shows it as the selected choice in the
edit dialog and keeps it on save; *No icon* removes it.

The command only fills columns with **no** icon, so it is safe to run again and never replaces an icon a user picked.
A column keeps no key of the `default_columns` entry it was created from, so it is matched by its **exact name** (case
and spaces included): a renamed column is left alone. Each change is logged as a `column_update` write (no event, as a
column edit in the dialog).

### Column sets

A column set (`Nowo\TaskBoardBundle\Entity\ColumnSet`, table `task_board_column_sets`) is a named, ordered list of
`{name, color, icon}`. On the board page editors get **Save columns as set** (`column_set_create`) and **Add columns
from set** (`column_set_apply`: copies appended after the board's columns; the dialog also lists the sets with a delete
button for those `canDeleteColumnSet()` allows, `column_set_delete`). The new board form offers the sets
(`TaskBoardFormData::$columnSetId`); `TaskBoardCreator::create($data, $creator, $tenantKey, $columnSet)` uses the set's
columns instead of `board.default_columns`. Boards always get copies: editing a board never changes a set.

`Nowo\TaskBoardBundle\Service\ColumnSetManager` does the work (`available()`, `find()`, `saveFromBoard()`,
`applyToBoard()`, `delete()`). Which sets a user sees — and the scope stored on a new set — come from
`TaskBoardEvents::COLUMN_SET_QUERY`: the default scope is the board's tenant key (a tenant's sets stay in the tenant),
null without tenancy. A host that shares the sets across tenants sets it to null:

```php
#[AsEventListener(event: TaskBoardEvents::COLUMN_SET_QUERY)]
public function shareColumnSets(ColumnSetQueryEvent $event): void
{
    $event->setScopeKey(null);           // or overrideList([...]) to pick the sets yourself
}
```

Deleting a set: its creator or a `security.manage_roles` role, or what a `COLUMN_SET_ACCESS_CHECK` listener decides
(`ColumnSetAccessCheckEvent::grant()` / `deny()`).

### Several boards per tenant and boards owned by a user

With `tenancy.single_board: false` the tenant index lists the tenant's boards (`findActiveByTenant()`, filtered by
`BOARD_ACCESS_CHECK`; `BoardListQueryEvent::getTenantKey()` names the tenant, since 1.11) next to the **New board**
form, which stores the tenant key and offers the column sets. A board "owned by a user" is a tenant like any other: a
resolver that maps `user-<id>` slugs to a `TaskBoardTenant` (and returns it for the users the boards are shared with),
plus a `BOARD_ACCESS_CHECK` listener that grants the owner and the people a board is shared with (`markReadOnly()` for
view-only shares) and denies everyone else, is all the bundle needs.

### Task panel in a side drawer

`GET task_panel` (`…/task/{taskId}/panel`) renders `templates.task_panel` (`manage/task_panel.html.twig`): the task
page's blocks (edit form, members, priority, column, subtasks, links) without the layout. Board cards, list rows and
Gantt bars carry `data-task-panel-url` (the panel URL with `_target_path` = the current page); the title links keep
opening the task page without JavaScript. Host JavaScript opens its drawer with that URL:

```js
document.addEventListener('click', async (event) => {
    const link = event.target.closest('[data-task-panel-url] a[href]');
    if (!link) return;
    event.preventDefault();
    const url = link.closest('[data-task-panel-url]').dataset.taskPanelUrl;
    drawer.innerHTML = await (await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}})).text();
    drawer.showModal();
});
```

Every form of the panel posts to the usual routes with `?_target_path=<page>`: without fetch they redirect back there
(only a local path is followed: no scheme, no `//`, no backslash); sent with fetch (`X-Requested-With: XMLHttpRequest`
or a `Turbo-Frame` header) they answer the refreshed panel (an invalid edit answers 422 with the errors), so the drawer
replaces its content and the host reloads the board when it closes. The task page itself answers the panel to a fetch
too. The page around the drawer must load `task-board.css` / `task-board.js` (the board, list and Gantt pages do).

### Dialogs of the task panel keep it open (since 3.16.0)

With `web_ui.drawer_stay: true` (default `false`) a dialog opened from the panel no longer sends the page behind
to the place the dialog names (which closed a host's drawer and lost the task): the panel stays open on the task.

- The panel carries `data-nowo-task-drawer-stay` and `data-nowo-task-panel-url` (its own URL with `_drawer=1`); its
  links and forms carry `_drawer=1`, and so do the forms of the dialogs they open.
- Covered dialogs: *Manage people* (add, and the remove buttons inside it), *Priority*, *Import subtasks*, *Log time*,
  *Void* / *Restore* a time entry, *Add link* and *Edit link*, *Add dependency*, the questions' *Answer*, *Withdraw*
  and *Publish*, and a host's dialogs of its time rows (`time_entries.host_store`). Each section of the panel is
  marked `data-nowo-task-section` (`people`, `priority`, `subtasks`, `time`, `links`, `dependencies`, `questions`).
- After a save (UiKit's cancelable `nowo-ui:remote-form:saved`), `task-board.js` loads the panel again, swaps it in
  place, opens the section the dialog changed (a `<details>` is opened), scrolls it into view and moves the focus to
  its heading, then dispatches `nowo-task-board:drawer-refreshed` (`detail.taskId`, `detail.section`) on the new
  panel, so a host can mark its page stale. The panel loaded that way shows the write's flash message.
- A 422 (a cycle, an invalid field) still answers in the dialog, unchanged.
- The write answers the page behind with `nowo_task=<task id>&nowo_task_section=<section>` added. When that page loads
  — a native post (*Remove link*), no JavaScript, a failed refresh — `task-board.js` removes the two parameters from the
  address and dispatches `nowo-task-board:drawer-reopen` on `document` (`detail.taskId`, `detail.section`,
  `detail.panelUrl` = the `data-task-panel-url` of the task's card or row on the page): open the drawer again there.
- A save that goes elsewhere (another task, another page) is followed as before.
- The two parameters are appended to the target's own query, which is kept byte for byte (earlier `nowo_task` /
  `nowo_task_section` pairs are dropped); an unsafe `_target_path` (`//host`, a backslash, an absolute URL, a `..`
  segment) falls back to the task page as without the option.
- Off means off: `task-board.js` only reads `nowo_task` from the address (and only cleans it) on a page that carries a
  `data-nowo-task-drawer-stay` marker. The bundle's pages put it on their `task-board.js` script tag when the option is
  on; a host page that loads `task-board.js` itself and wants the reopen event adds the same attribute to its tag
  (`{% if nowo_task_board_ui.drawer_stay %}data-nowo-task-drawer-stay{% endif %}`).
- Flashes: a panel loaded with `_drawer=1` shows, and so consumes, the session's pending success and error flash
  messages (the write's own, but also any other one still pending), so the page behind no longer shows them on its
  next load. A host that keeps other flashes for its page reads them before the drawer loads, or keeps the option off.

```js
document.addEventListener('nowo-task-board:drawer-reopen', ({detail}) => {
    if (detail.panelUrl) openDrawer(detail.panelUrl); // the host's own drawer
});
```

### Previous / next task (since 1.20)

The task page shows where the task sits and steps to its neighbours (`manage/_task_navigation.html.twig`, block
`nowo_task_navigation`, view variable `taskNavigation` built by `Support\TaskNavigator`):

- **Board order** (default): the columns left to right, each column's cards top to bottom — the last card of a column
  steps on to the first of the next one. With `board.top_level_only` only top-level cards count. Position: *3/14 · In
  progress*.
- **List order**: `?from=list` (the list view's title links add it) follows the list's groups, subtasks included, then
  the tasks without a column. The step links keep `from`. The list's client-side filters and sort stay in the browser:
  the page follows the server order; a drawer on the list page walks the rows as filtered and sorted.
- **Subtasks**: a subtask steps through its parent's subtasks (*Subtask 2/5*) and links back up to the parent; a task
  with subtasks offers *First subtask*.
- **Access** (since 3.34.1): the steps, positions and totals count the tasks the person may read; a parent they may not
  read gives no subtask steps. The breadcrumb of parents (`taskAncestors`) and the subtask tree, its counters and time
  follow the same decision (`Security\TaskRelationAccess::reader()`, asked once per task and page; since 3.35.0
  `boardReader()` with the board's ids, and together with `security.access_batch`).
- **Keyboard**: Alt+← / Alt+→ (not inside a multi-line text, where they move by word) and K / J (outside any field);
  leaving unsaved edits of the task form asks first. The ends are disabled steps (`aria-disabled`).

In the task panel only the subtask steps render (`[data-nowo-task-nav-context="panel"]`, also `.nowo-task-nav--panel`), with `data-task-panel-url` on their links.
Since 2.5.0 (TB-11b) the public hooks are `data-nowo-task-nav="view|subtasks"` on each group, `data-nowo-task-nav-position`
on its position text and `data-nowo-task-edit-form` on the task form (the id `nowo-task-edit-form` stays):
a drawer opens them in place, and can use them for its own ‹ › when the open task is not one of its view's. Cards, list
rows and Gantt bars carry `data-title` and `data-column-name` for a drawer's heading and position.

### Task page hook (since 1.25.1)

The full task page wraps its content in `<div class="nowo-task-page" data-task-id="…">`, a stable hook for
integrations (for example the TimeTrack browser extension) to find the open task. The panel fragment keeps its own
`.nowo-task-panel-fragment[data-task-id]` hook and does not carry `.nowo-task-page`. The wrapper has no styles.

### No inline styles

The templates carry no `style=""` (CSP without `'unsafe-inline'`): colours, Gantt positions and depths are CSS custom
properties written as JSON in `data-nowo-task-vars` and set by `task-board.js` through the CSSOM (also inside panels
inserted later). The subtask progress is a native `<progress>`. New semantic classes: `nowo-task-column--colored`,
`nowo-task-column__icon`, `__header`, `__title`, `__name`, `__count`, `__edit`, `__tasks`, `__empty`, `__add-task`,
`nowo-task-column-sets` (`__item`, `__delete`, `__empty`), `nowo-task-dialog` (`--native`, `__header`, `__body`,
`__actions`, `__footer` since 1.26, `__danger` up to 1.25), `nowo-task-progress`, `nowo-task-list__row`, `nowo-task-panel-fragment`.

## Look and feel: views, theming and icons (since 1.12)

The views share one way of working; their look is the host's:

- **Task detail** (page and panel): a status pill in the column's colour (its menu moves the task; the arrows step to the
  previous / next column, the check completes it), the priority flag, the title edited in place, then one grid of
  attributes (people, due date, time, tags) and the description; below, the subtasks as a checklist with an inline
  *Add subtask* (Enter adds), links, dependencies, documentation and the activity stream.
- **Board**: cards with tags, priority flag (only when not *normal*), due date (late dates in the danger colour),
  estimate, subtask progress and assignee avatars; an inline *+ New task* at the foot of every column.
- **List**: one collapsible group per column (its colour, icon and count) with the tasks as rows — title, people, due
  date, priority, tags — and an inline *+ New task* per group; tasks without a column close the list.

The templates lay out with the bundle's own classes (`nowo-task-detail__*`, `nowo-task-section*`, `nowo-task-rows`,
`nowo-task-activity`, `nowo-task-list__*`, `nowo-task-card__*`, `nowo-task-inline-add`, `nowo-task-avatar(s)`,
`nowo-task-priority--*`, `nowo-task-tags`, `nowo-task-sr-only`) styled by `task-board.css`, so they need no CSS framework
utilities; `btn` / `badge` classes stay for hosts whose framework styles them.

### Theming with design tokens

Every colour, border and radius of `task-board.css` reads a `--nowo-task-*` token, then the Tabler variable, then a
neutral value. Set the tokens on any ancestor to give the board, list, Gantt, task page and panel your look:

```css
:root {
    --nowo-task-surface: #ffffff;       /* cards, sections */
    --nowo-task-surface-muted: #f8fafc; /* columns */
    --nowo-task-border: #e6e7e9;
    --nowo-task-ink: #1d273b;
    --nowo-task-muted: #626976;
    --nowo-task-hover: #f1f5f9;
    --nowo-task-accent: #206bc4;        /* links, focus, avatars */
    --nowo-task-accent-soft: #eff6ff;
    --nowo-task-radius: 8px;
    --nowo-task-radius-sm: 4px;
    --nowo-task-success: #22c55e;       /* also -danger, -warning, -info, -purple, each with a -soft variant */
    --nowo-task-overlay: rgb(15 23 42 / 0.55); /* dialog backdrop (since 1.13.1), with --nowo-task-overlay-blur */
}
```

A dark theme redefines them under its own selector (e.g. `[data-theme="dark"]`).

### Icons

The icons go through UiKit's `components/_icon.html.twig` with `nowo_ui_kit_icon_set` — no icon webfont is needed:
with `ux_icon` the bundle asks for `tabler:<name>`; with the Tabler webfont `ti ti-<name>`. A host on `ux_icon` imports
the icons once (`php bin/console ux:icons:import tabler:<name> …`): arrow-left, arrow-right, api, arrows-sort, browser, building, calendar,
calendar-event, chart-bar, check, chevron-down, chevron-up, corner-left-up, chevron-left, chevron-right, circle, circle-check, circle-dot, clock, clock-play, hourglass,
columns, device-desktop, device-floppy, download, external-link, flag, folder, git-branch, grip-vertical, history, layout-columns, layout-grid, layout-kanban,
help, link, arrows-move, copy, repeat, list, list-tree, message-circle, notes, palette, pencil, plug, plug-connected, plus, refresh, robot, subtask, tags, terminal-2, thumb-up, trash, unlink, upload, user-check, user-minus, user-plus,
users, x. With `icon_set: bootstrap-icons` (since 2.9.0) the bundle prints the Bootstrap Icons 1.13 name of each of these
(and of the default `board.column_icons`) where Tabler's name does not exist there, e.g. `device-floppy` → `floppy`,
`circle-check` → `check-circle`, `layout-kanban` → `kanban` (`Support\IconNames::BOOTSTRAP`); a host page still loads
the Bootstrap Icons stylesheet itself. Mapping `create`, `chevron_up` or `chevron_down` in `nowo_ui_kit.action_icons` replaces New board's `plus` and the filter fold's chevrons (since 2.0.2).

Each icon of `board.column_icons` is imported too, since every board page draws them in its column dialogs. The default is the 30 in `Configuration::DEFAULT_COLUMN_ICONS`; set `board.column_icons` to a shorter list to import fewer.

### Inline new task

The board and list actions pass `inlineTaskForms` (column id → a compact task form, editors only). It posts to
`task_create` with `?inline=1&_target_path=<page>`: the compact form (title and the hidden column, normal priority)
creates the task in that column and the page comes back (`_target_path` must be a local path). Since 3.11 the title is
a textarea and each line is a task ([Edit and delete boards](#edit-and-delete-boards-since-311)). The *Add task* dialog
stays for hosts whose controller does not pass the forms.

## Task colour and dialogs (since 1.14)

**Task colour.** A task may have its own colour (`Task::getColor()`, `#rrggbb` or null). It is picked in the task
detail ("Colour" row) and in the *Add task* dialog with the same palette as the column dialogs, a custom colour and
*No colour*. Where it shows:

- **Gantt**: the task's bar takes the colour (border and tinted background through `--nowo-task-bar-color`); a task
  without one keeps the priority colours.
- **Board**: the card shows the colour on its left edge (`nowo-task-card--colored`, `--nowo-task-card-color`).
- **Activity**: a change is recorded (`TaskChangeType::Color`) and shown as swatches; `TaskUpdatedEvent` lists `color`.

A native colour input cannot be empty, so `TaskFormType` keeps the value in a hidden `color` field (`#rrggbb` only,
empty = no colour) and adds an unmapped `customColor` (`ColorType`); the `nowo-task-board-picker` controller writes
the swatch or the custom colour into the hidden field. Custom templates include the shared partial:

```twig
{{ include('@NowoTaskBoardBundle/manage/_colour_picker.html.twig', {
    field: taskForm.color,
    custom: taskForm.customColor,
    groupLabel: 'task_board.form.task.color'|trans({}, 'NowoTaskBoardBundle'),
}) }}
```

**Dialogs.** Every dialog of the bundle is a native `<dialog class="nowo-task-dialog nowo-task-dialog--native">`
(*Add column*, *Edit column*, column sets since 1.13; *Add task*, *Manage people*, *Change priority*, *Add / edit link*
since 1.14): opened with `showModal()` by its Stimulus controller (top layer, Escape and the focus trap from the
browser, a click on the backdrop closes it), coloured by the `--nowo-task-*` tokens with the `--nowo-task-overlay`
backdrop, laid out with the bundle's classes (`nowo-task-dialog__header`, `__title`, `__close`, `__body`, `__grid`,
`__section`, `__actions`, `nowo-task-field`, `nowo-task-members__*`). Overrides that kept the Bootstrap `.modal`
markup still open through the controllers' legacy branch.

**Dialog anatomy and sizes (since 1.26, dialog rule v2).** Every dialog is header (`__header`: `__title` and the ×
`__close`, tinted), body (`__body`, the only part that scrolls) and footer (`__footer __actions`, tinted, **outside the
body**: its submit buttons name their form with `form="…"`). The footer holds Cancel / Close first and **one primary**
last; a secondary destructive action (*Delete column*, *Remove link*) is a danger-outline button on the left
(`__actions--split`); a destructive confirmation (*Unlink*, *Archive anyway*) has the solid danger button as its one
primary. Widths are the kits' shared tokens — `--nowo-dialog-width-md` (default `min(40rem, 100vw - 2rem)`) and, for
`nowo-task-dialog--wide` (add task, people, links, dependency, import help), `--nowo-dialog-width-wide`
(`min(56rem, 100vw - 2rem)`); the height follows the content, capped at `--nowo-dialog-height-md` / `-wide`
(`min(36rem, 100dvh - 2rem)` / `min(52rem, 100dvh - 2rem)`) and never taller than the viewport minus 2rem. The bundle
sets no size of its own: a host sets the tokens once on `:root` for every kit.

The footer buttons read the UiKit theme slots `btn_secondary` (Cancel / Close), `btn_primary`, `btn_danger`
(secondary destructive) and `btn_danger_solid` of the theme bundle `NowoTaskBoardBundle` through the Twig function
`nowo_ui_class(slot, 'NowoTaskBoardBundle')` (`nowo_task_board_btn_class(slot)` until 2.x, removed in 3.0), so a host restyles them in `nowo_ui_kit.theme.bundles.NowoTaskBoardBundle.classes`;
without UiKit's theme extension (UiKit 1.x) they keep the Bootstrap classes of 1.25 (`btn btn-outline-secondary`,
`btn btn-primary`, `btn btn-outline-danger`, `btn btn-danger`).

## Board header and the task form (since 3.33.0)

TB-HEADER-FORM and TB-COLUMN-DIALOG (Beacon 2026-12-28). Every option defaults to the 3.32 output; the bug fixes (the
dialog page footer, the Edit column dialog, the quick add into a column that requires fields) apply to everyone.

### Add task form layout

`web_ui.add_task.layout` (`classic` | `grouped`) and `web_ui.add_task.description_rows` (2 to 20, or `null`) shape
`manage/_add_task_modal.html.twig`, the dialog and its page without JavaScript. Every field wrapper names its form child
in both layouts (`data-nowo-task-field="title|columnId|priority|parentId|description|startAt|dueAt|estimatedMinutes|tags|color"`),
so a host stylesheet or test can target a field without depending on the order.

With `grouped` the form gets `nowo-task-form--grouped` and its fields sit in rows, in this DOM order (the order shown is
the reading and tab order):

| Row (`data-nowo-task-form-row`) | Fields |
|---|---|
| `title` | Title |
| `place` | Column, Priority |
| `parent` | Parent |
| `description` | Description |
| `schedule` | Start, Due, Estimate |
| `tags` | Tags |
| `colour` | Colour |

Then the fields the start column requires (3.27) and the rest of the form. A row holds only the fields the form has
(`data-nowo-task-form-cols`): a board without columns or without `startAt` gets a narrower row, never a hole. The form is
an inline-size container; below `36rem` every row is one column (`@container`), in the 56rem dialog and on the page alike.
Tokens: `--nowo-task-form-gap` (`1rem`), `--nowo-task-form-row-cols`. A host can still replace the template.

The column field's label is *Column* (it read *Column ID*); a host override of `task_board.form.task.column` still wins.

### Quick add into a column that requires fields

With `column_transition_requirements` set, the board and the list ask once per column whether creating a task there
requires fields (the same check the Add task dialog makes). Such a column's quick add:

- carries `data-nowo-task-board-quick-add-dialog-url-value` (the column's `task_new` URL) and a hidden opener
  (`data-nowo-task-board-quick-add-target="dialogOpener"`, the `add_task` dialog opener);
- describes itself with `task_board.quick_add.requires_fields` ("This column asks for more details: Enter opens the full
  form.");
- does not post: Enter or the button opens the Add task dialog with the **first line** as `?taskTitle=`; the other lines
  stay in the box. On a page without the dialog shell (the list) the full Add task page opens instead.

`task_new` now fills the title from `?taskTitle=` without a template too (its first line, at most 255 characters).
Without JavaScript, or when a requirement appears after the page was drawn, the quick add's post answers `303` to
`task_new?column=<id>&taskTitle=<first line>` (it used to flash and go back to the board); nothing is written. Columns
without requirements behave as before.

### Add column as a labelled slot

`board.add_column_display: icon_text` replaces the round *Add column* button with a column-wide dashed slot:
`data-nowo-task-board-add-column="icon_text"` on the wrapper, `nowo-task-board__add-column-btn--slot` on the button, an
`aria-hidden` icon and the visible `nowo-task-board__add-column-label` (`task_board.board.add_column`), which is the
accessible name (no `aria-label`, no `title`, so the two cannot drift). The focus ring stays and the target is at least
44 px. Tokens: `--nowo-task-add-column-width` (`13rem`), `--nowo-task-add-column-min-height` (`3.25rem`),
`--nowo-task-add-column-border` (`1px dashed` border colour), `--nowo-task-add-column-radius`.

### Column header and empty column

A column name clamped to two lines (`data-nowo-task-clamp-title`) gets `title="<name>"` from `task-board.js` only while it
is cut (a ResizeObserver re-checks it); the accessible name does not change. Tokens, with the 3.32 values as defaults:

| Token | Default |
|---|---|
| `--nowo-task-column-header-gap` | `0.35rem` |
| `--nowo-task-column-header-margin` | `0.75rem` (block end) |
| `--nowo-task-column-title-size` | `0.875rem` |
| `--nowo-task-column-title-line-height` | `inherit` |
| `--nowo-task-column-title-letter-spacing` | `0.04em` |
| `--nowo-task-column-empty-margin` | `0.5rem 0` |
| `--nowo-task-column-empty-padding` | `0.5rem` |
| `--nowo-task-column-empty-font-size` | `0.8125rem` |
| `--nowo-task-column-empty-border` | `0` |
| `--nowo-task-column-empty-radius` | `var(--nowo-task-radius-sm, var(--nowo-ui-radius))` |
| `--nowo-task-column-list-min-height` | `3rem` |
| `--nowo-task-column-empty-list-min-height` | `var(--nowo-task-column-list-min-height, 3rem)` (the list of an empty column) |

### Board description

`board.description_lines` (1 to 6, default 3) folds the description after that many lines (`_board_description.html.twig`,
UiKit `show_more`). `board.description_placement: content` shows a text description under the header too (escaped, line
breaks kept, `board.description|e|nl2br`), full width and folded the same way, also with `templates.page_header: false`;
the header then has no intro. The wrapper says the format (`data-nowo-task-board-description-format="text|markdown"`);
token `--nowo-task-board-description-max-width` (`none`).

**In a place of your own** (since 3.35.0). `board.description_placement: none` prints no description on the board, List,
Gantt and Calendar pages; it is still edited in the board form and shown in the boards index. Print it with
`nowo_task_board_description(board, true)`, which is safe HTML for both formats: a text one is escaped and its line breaks
become `<br>`; a Markdown one goes through your `TaskTextRendererInterface`. Without the second argument a text keeps its
newline characters, as before 3.35 (`white-space: pre-line` shows them).

Show it only to whoever may open the board: the function checks nothing. A page or tab of the host asks what the board page
asks, the tenant and the view right:

```php
#[Route('/tools/task-board/board/{boardId}/description', name: 'app_board_description', methods: ['GET'])]
public function description(
    string $boardId,
    TaskBoardRepositoryInterface $boards,
    TaskBoardTenantContext $tenants,
    TaskBoardResourceAccessChecker $access,
    #[CurrentUser] UserInterface $user,
): Response {
    $board = $boards->findById($boardId);
    if (!$board instanceof TaskBoard || !$tenants->owns($board, $user) || !$access->canViewBoard($user, $board)) {
        throw $this->createNotFoundException();
    }

    return $this->render('board/description.html.twig', ['board' => $board]);
}
```

```twig
{% if board.description %}
    <div class="nowo-task-board-description nowo-task-text">{{ nowo_task_board_description(board, true) }}</div>
{% endif %}
```

### Manage actions without the page header

`nowo_task_board_manage_actions(board, targetPath = null)` is stable public API: a list of
`{href, label: Label, icon, variant?, attributes}` (Edit board, Delete board / Move to trash, Empty board with the trash),
whose `attributes` hold the remote-form opener and the test ids `nowo-task-board-settings`, `nowo-task-board-delete`,
`nowo-task-board-empty`; it is empty for whoever may not manage the board. The board, list, Gantt and calendar pages
include the dialogs whenever the list is not empty, and open their `nowo_ui_content` with an empty block
`nowo_task_board_manage_actions`, so a page that extends them (e.g. with `templates.page_header: false`) can place the
actions:

```twig
{% extends '@NowoTaskBoardBundle/manage/board.html.twig' %}
{% block nowo_task_board_manage_actions %}
    {% for action in nowo_task_board_manage_actions(board) %}
        <a href="{{ action.href }}" {{ nowo_ui_html_attrs(action.attributes) }}>{{ action.label|nowo_ui_trans }}</a>
    {% endfor %}
{% endblock %}
```

### Edit column dialog

- The body no longer scrolls: the delete help was a 14rem-tall paragraph (`flex: 1 1 14rem` inside UiKit's column
  flexbox form); `.nowo-task-dialog__danger-help` is `flex: none`, and the hidden delete form stays hidden
  (`form.nowo-task-column-delete-form[hidden] { display: none }`).
- *People only* has a visible label beside its box (`.nowo-task-field__check`, `data-nowo-task-field="humansOnly"`), the
  help as its description; token `--nowo-task-check-gap`.
- *Delete column* and its help sit together at the start of the footer: `.nowo-task-column-delete`
  (`data-testid="nowo-task-column-delete"`), the button `nowo-task-column-delete-button` (`btn_secondary` +
  `nowo-task-btn--danger-outline`, an outline danger button whatever the host maps `btn_danger` to) and
  `.nowo-task-column-delete__help`. Tokens: `--nowo-task-column-delete-gap`, `--nowo-task-column-delete-max-width`,
  `--nowo-task-btn-danger-outline-border`, `--nowo-task-btn-danger-outline-text`, `--nowo-task-btn-danger-outline-hover-bg`.
- The custom colour is a round swatch of the swatches' size (`--nowo-task-picker-swatch-size`, `1.75rem`), marked
  `is-selected` with the pressed swatches' ring (`--nowo-task-picker-selected-ring`) when the colour is not in the palette,
  in the column dialogs too.
- The title quotes the column name (`Edit column “To do”`; `task_board.board.edit_column_title` and the pencil's
  `task_board.board.edit_column_named`).

### Dialog pages without JavaScript

The page of a dialog route opened without JavaScript (`manage/dialog/page.html.twig`) is laid out like the dialog: a grid
(`--nowo-task-dialog-page-gap`, `1.25rem`) of *Back* (`nowo-task-dialog-page__back`), the form (body gap
`--nowo-task-dialog-gap`, `1rem`) and its footer last, right-aligned (`--nowo-task-dialog-actions-gap`, `0.5rem`;
`--nowo-task-dialog-page-footer-border`, `0`, for a separator line). The Add task footer's *Cancel* is a link back there.

## Comments and @mentions (since 1.16)

The activity stream of the task detail and panel holds the **comments** interleaved with the history (time order),
with an *All activity / Comments* toggle, and closes with a comment box. A comment is plain text (line breaks kept,
no HTML or Markdown), up to 5000 characters. Its author edits it in place; its author or an editor of the task deletes
it (it stays as "Comment deleted"). Board cards and list rows show the comment count.

**Who comments.** Everyone who may read the task, unless `comments.readers_can_comment: false` (then only the people
who may edit it). The write routes check CSRF and `TASK_ACCESS_CHECK` like every other task write.

**@mentions.** Typing `@` in the box lists the people who can read the task; ↑ ↓ move, Enter or Tab pick, Escape
closes (a combobox: `aria-expanded`, `aria-activedescendant`). The server keeps a mention only for a candidate whose
"@Name" is still in the text; the rest stays plain text. Mentions show as chips and a comment that mentions the viewer
is highlighted. The candidates come from your `TaskMentionCandidatesProviderInterface`:

```php
final readonly class ProjectMentionCandidates implements TaskMentionCandidatesProviderInterface
{
    public function candidates(TaskSnapshot $task): array
    {
        return array_map(
            static fn (User $user): MentionCandidate => new MentionCandidate((string) $user->getId(), $user->getDisplayName(), $user),
            $this->readersOfBoard($task->boardId),
        );
    }
}
```

**Events** (after flush): `TaskBoardEvents::TASK_COMMENT` (`TaskCommentEvent`: `getCommentId()`, `getCommentSnapshot()`, `getAction()` created
/ edited) and `TaskBoardEvents::TASK_MENTION` (`TaskMentionEvent::getMentionedUsers()`: the people mentioned — on an
edit only the ones it adds, never the author). The bundle sends no notification: notify from these events.

**Theming**: `--nowo-task-mention-bg`, `--nowo-task-mention-ink` (the chip), `--nowo-task-mention-me` (the highlight).

## Dependencies, time and Gantt scales (since 1.15)

One new column (`task_board_tasks.start_at`, see UPGRADING); the dependencies (`task_board_task_dependencies`) and the manual time entries
(`task_board_task_time_entries`) already had their tables.

### Dependencies

The task detail and panel list the task's dependencies in both directions ("Blocks", "Blocked by", "Related to",
"Duplicates", "Duplicated by"). Editors get **Add dependency** — a native dialog with the relation and a list of the
board's other tasks filtered as you type (`nowo-task-board-option-filter` controller) — and a remove button per row.
Since 3.34.1 the section, the dialog's list, the count and the remove action cover only the dependencies whose other task
the person may read (`Security\TaskRelationAccess`: the decision of that task's own page).
`TaskDependencyManager` refuses, with a flash message:

| Refusal | Flash key |
|---------|-----------|
| The task itself | `task_board.flash.dependency_self` |
| A task of another board | `task_board.flash.dependency_other_board` |
| The same link again (also "A blocks B" after "B blocked by A", "related" either way) | `task_board.flash.dependency_duplicate` |
| A cycle of "blocks" links (A blocks B blocks … A) | `task_board.flash.dependency_cycle`; since 3.34.1 `task_board.flash.dependency_invalid` when the person may not read a task of it |

Writes need edit access (`TASK_ACCESS_CHECK`; read-only boards answer 403) and are recorded in the activity
(`TaskChangeType::DependencyAdded` / `DependencyRemoved`, the relation and, since 3.34.1, the other task's id in the
entry's context: `blocks task:<id>`). The activity names the other task only to a person who may read it. The Gantt draws
the "blocks" links between two tasks of the chart; a Gantt bar opens the task panel, where the dependency can be added.

### Time tracking and deviation

The detail's **Time tracking** section shows the estimate, the time spent (TimeTrack timers plus manual entries) and
the deviation — the difference in time and %, coloured *on track* / *over* / *under* (`Support\TaskDeviation`: *over*
when more was spent than estimated, *under* when a completed task used less than 90 % of it) — the subtasks' sum
beside the task's own, the manual entries and **Log time** (minutes, day, note; `TaskTimeLogger`, recorded as
`TimeLogged`; since 3.9.0 entries are voided, never removed: [Voided time entries](#voided-time-entries-since-39)). Durations read "45 min", "2 h", "1 h 30 min" (Twig filter `nowo_task_board_duration`,
function `nowo_task_board_deviation(task)`).

### List: folding filters and time columns

The list filters fold behind a **Filters** toggle (the disclosure chevron, `aria-expanded`, the state per board in
localStorage, open while a filter is active; `nowo-task-board-filter-collapse` controller). Two more fields:
**Over estimate** (only the tasks that took longer than estimated) and **Show time** (the Estimate, Spent and Deviation
columns, remembered per board), with the totals of the shown rows at the foot of every group and below the list.

### Gantt scales and week start

`?scale=hours|days|weeks|months` (default `days`) picks the column unit; the toolbar offers the four scales and the
last one used is remembered per board (localStorage). Each scale draws at least and at most a number of columns
(`GanttScale::minSlots()` / `maxSlots()`: 48 to 168 hours, 21 to 366 days, 12 to 104 weeks, 12 to 60 months); a
longer plan is clamped to a window around now and the chart says so (`TaskGanttTimeline::$clamped`; bars running past
it are clipped, bars outside it are not drawn). In the Hours scale a task whose due date carries a time runs from the
hour it was created to its due time; date-only tasks span whole days. Weekends are shaded in the Hours and Days scales.

Bars show the time spent against the estimate as a fill (capped at the bar's end) with an over-run marker past 100 %,
and the numbers in the bar's tooltip. New template data: `timeline.slots` (`TaskGanttSlot`), `timeline.scale`,
`timeline.weekStart`, `timeline.clamped`, `timeline.todayIndex`, `scales`; `TaskGanttItem` gains the estimate, spent,
`spentPercent`, `deviationStatus`, `overrun`, `visible`, `clippedStart` / `clippedEnd`, `startTime` / `endTime`.

The **week start** (`monday` or `sunday`) sets the Weeks scale columns and the week separators of the Days scale.
`gantt.week_start` sets it for everyone; a host answers per request (e.g. a user preference) by implementing
`Nowo\TaskBoardBundle\Gantt\WeekStartResolverInterface` and naming it in `gantt.week_start_resolver`:

```php
final readonly class UserWeekStartResolver implements WeekStartResolverInterface
{
    public function __construct(private Security $security) {}

    public function resolve(): WeekStart
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->weekStartsOnSunday() ? WeekStart::Sunday : WeekStart::Monday;
    }
}
```

### Folding subtasks in the Gantt and the List (since 3.16.0)

With `web_ui.tree_fold: true` (default `false`) a task with subtasks folds them, as ClickUp does; nothing is fetched:

- **Toggle.** Every parent row gets a chevron before its title: a `<button>` with `aria-expanded` and `aria-controls`
  (its subtask rows), labelled *Fold/unfold subtasks of <title>*. Folded, its descendants' rows and bars leave the
  layout and the parent shows how many it hides (*+3*). Rows without subtasks keep a spacer of the toggle's width, so
  no title moves. In the List a parent folds the subtasks of its own group; a subtask in another column stays.
- **Dependency lines** (Gantt) whose end is folded away attach to the nearest visible ancestor, thinner and dotted
  (`.nowo-task-gantt__link-path--rolled`), each pair drawn once; lines inside one folded branch are not drawn. They are
  redrawn at every fold, in every scale.
- **Toolbar.** *Fold all*, *Unfold all* and *Fold to level N*: 1 shows the top-level tasks only, 2 their subtasks too,
  up to the deepest level of the rows.
- **Keyboard.** On a row's toggle or title, → unfolds a folded parent, then moves to its first subtask; ← folds an
  unfolded parent, then moves to the parent. With a modifier, or with nothing to do, the key is left to the browser.
- **State.** The folded tasks are kept per person and board. Without a host store they live in `localStorage`
  (`nowo-task-board.tree-fold`, key `<person key>:<board id>`; the person key is an opaque HMAC, never the login);
  a host keeps them itself with:

```js
window.NowoTaskBoardFoldStore = {
    read: (key) => preferences.get(`fold:${key}`) ?? [],   // the folded task ids
    write: (key, ids) => preferences.set(`fold:${key}`, ids),
};
```

A template that overrides the Gantt or a list row includes `manage/_tree_toggle.html.twig` (`taskId`, `title`,
`parent`), `manage/_tree_fold_toolbar.html.twig` (`depth`) and `manage/_tree_fold_attrs.html.twig` (`board`) on the
element with `data-controller="nowo-task-board-tree-fold"`; rows are `data-nowo-task-board-tree-fold-target="row"`
with `data-task-id` and `data-tree-parent`.

### Start date, parent path, sorting and tall columns

- **Start date** (`Task::$startAt`, nullable): next to the due date in the detail and the *Add task* dialog; the Gantt
  bar starts there in every scale (`Task::getPlannedStart()` = the start date, else the creation). A start after the
  due date is a form error.
- **Parent path**: a subtask's detail shows its parents ("Epic › Story › this task"), from
  `nowo_task_board_ancestors(task)`.
- **List sorting**: the *Sort* select of the filters orders the rows inside every group by title, priority (urgent
  first), due date (none last) or column; empty keeps the board order.
- **Tall columns**: `--nowo-task-column-max-height: 70vh; --nowo-task-column-overflow: auto;` on the board (or an
  ancestor) makes a long column scroll inside itself.
- **A board that fits the screen** (since 3.14.0): `board.fit_viewport: true` measures the room under the board in its
  scroll container and sets `--nowo-task-board-height` (at least `--nowo-task-board-min-height`, `18rem`), so the page does not
  scroll and each column scrolls inside itself. The tokens above keep working when it is off.
- **Drag to pan** (since 3.14.0): `board.pan: true`. Drag the board's background (mouse or pen, after 4 px) to scroll
  sideways; cards, links, buttons and fields are not handles. The board is a focusable region
  (`aria-label` = `task_board.board.scroller_label`), so the arrow keys scroll it. Style the scrollbar with
  `--nowo-task-scrollbar`.
- **Column width** (since 3.14.0): `--nowo-task-column-width` (default `280px`) and `--nowo-task-column-grow` (default `0`) on the board or an ancestor, or per board in
  *Edit board* → *Column width* (`narrow` 14rem, `normal` 19rem, `wide` 24rem, or 224 to 480 px). With `board.column_resize: true`, drag the right edge of a
  column header (or focus it and press `←` / `→`, 16 px a step; double-click resets) to resize every column for yourself:
  kept in local storage per person and board, or in your own store with `board.column_width_preference` and the
  `nowo-task-board:column-width` event (see UPGRADING "To 3.14.0"). Column names wrap to two lines before the ellipsis.
- **Humans-only mark**: a `user-check` icon in the column header (the text is for screen readers and the tooltip).
- **Lengths**: titles and names are limited to their column (`TaskFormType::TITLE_MAX` = 255) with `maxlength`.

### Collapsible sections

Every collapsible of the task detail and panel (Documentation, Activity, the subtask tree's children) and the list
filters use the platform disclosure toggle: UiKit's `_disclosure_icon` partial with its morph icon, through
`@NowoTaskBoardBundle/manage/_disclosure.html.twig`, and `data-controller="disclosure-icon"` on the `<summary>` or
button (register UiKit's `disclosure-icon` peer for the animation; the static icons follow the state without it).

**Theming.** New optional tokens: `--nowo-task-gantt-spent` (the spent fill), `--nowo-task-overrun` (over-estimate
marks, default the danger colour), `--nowo-task-on-track` and `--nowo-task-under` (deviation colours, default success
and warning). **Icons** (`ux_icon` hosts): `tabler:hourglass`, `tabler:filter` and `tabler:calendar-event`.

## Provider connections and archived tasks (since 1.23)

A board can follow a list of another tool (ClickUp first): the first run imports it, later runs create, update,
archive and restore its tasks. It is opt-in (`sync.enabled`) and the host keeps the tokens. Everything — hooks,
configuration, the field and conflict rules, the mass-archive guard, files, background runs, the command, the UI and
the events — is in [sync.md](sync.md).

**Connect with ClickUp (since 3.1.0).** Besides a pasted personal token, a host can connect ClickUp by OAuth: its
credential source implements `OAuthConnectionStartInterface`, the connection page shows *Connect with ClickUp*, and
the host's own start / callback routes use `ClickUpOAuthClient` and store the token encrypted. OAuth connections are
labelled "OAuth" in the picker. Recipe: [sync.md](sync.md#connecting-clickup-with-oauth-since-310).

**Jira Cloud (since 3.12.0).** With `sync.providers.jira.enabled`, the connection page lists *Jira* next to ClickUp:
the host's token page stores a Jira Cloud connection (site `https://<name>.atlassian.net`, account e-mail, API token)
and its credential source gives it as a `basic` credential. A board then follows a Jira project or one of its boards,
read only. Setup and mapping: [sync.md](sync.md#jira-cloud-since-3120).

**Connect with Jira (since 3.18.0).** Besides an API token, a host can connect Jira Cloud by OAuth 2.0 (3LO): its
credential source returns a start route from `connectUrl($board, 'jira', $returnTo)`, the connection page shows
*Connect with Jira*, and the host's own routes use `JiraOAuthClient` (consent, code exchange, site choice with
`resolveSite()`, refresh) and store the tokens encrypted. The board then reads Jira through
`https://api.atlassian.com/ex/jira/<cloud id>` with a Bearer token; API-token connections keep working unchanged.
Recipe: [sync.md](sync.md#connecting-jira-with-oauth-since-3180).

**Trello (since 3.19.0).** With `sync.providers.trello.enabled`, the connection page lists *Trello*: the host's token page
stores a Trello connection (API key + user token) and its credential source gives it as a `key_token` credential. A board
then follows a Trello list or a whole Trello board (each list a column), read only; checklists become sub-tasks. Setup and
mapping: [sync.md](sync.md#trello-since-3190).

**Import from ClickUp (since 3.2.0).** With `sync.plans.enabled`, users granted `import_plan` (default:
`security.manage_roles`) see *Import from ClickUp* on the board index: a guided import of several ClickUp lists of
one workspace into boards of the tenant — connect, workspace, tree, boards, statuses, fields, people, preview with a
duration estimate, then a background run with progress and a summary (re-import, retry failed lists, JSON report).
One board per list by default; one per folder or one for everything as options. Re-running a plan never duplicates a
board, task or comment. Host setup: [sync.md](sync.md#guided-import-from-clickup-import-plans-since-320).
Since 3.26.0: every step shows a stepper and a sticky Back / Next footer, every option says what it does, the Lists tree
opens levels in place, and a per-folder or single-board plan asks whether **lists become tags** (`list:<name>` on each
task; stored on the connection, it wins over `sync.list_as_tag`, Q-IU-6).

**What a linked board brings (since 1.27.0).** Managers map remote people to host users on the *People* page of the
connection; a candidate of the same name is suggested, never selected for them. The task panel shows the typed custom fields and a read-only *From ClickUp* section: custom task id
(also found by the list search), points, done and closed dates, location, estimate per assignee, recurrence and time in
status. Linked tasks appear as *related* relations, and archived tasks are imported archived. After each run the
connection page lists every field of the provider's answers: imported, skipped (with the reason) or *Not imported yet*.
What a run could not read is listed as *Not read* or *Unavailable*. Hosts choose which custom field types are imported
(`sync.custom_fields.exclude_types`) and own erasure and access requests: [SECURITY](SECURITY.md#personal-data-in-synced-tasks-rgpd--lopdgdd).
**Tracked time is never deleted by a sync, or when a task, a board or a user is deleted**: the entries stay, detached. A manual
entry is removed only by its author or a board manager. Removing
imported time is an explicit manager action in TimeTrack.

**Archived tasks** (every host): `Task::archive()` / `restore()` / `isArchived()`. An archived task is hidden from the
board, the list, the Gantt and the counts (`findByBoard()`, `findByBoardWithin()`, `countByBoard()`); the list view shows
the archived tasks in a folded "Archived tasks" section with *Restore* for editors (route `task_restore`, CSRF token id
`task_board_task_restore`), and an archived task opened by URL says so. File imports match archived tasks too (they are
updated, never duplicated, and stay archived).

### The remote creator on cards and list rows (since 3.16.0)

Since 1.25 the task page says *Created by <name> in <provider>*. With `sync.creator.on_cards` and
`sync.creator.on_list` (both default `false`) the board's cards and the List's rows say it too, for the creators who
are no member here — external, unmatched, or mapped to someone who cannot view the board (Beacon spec 208 FR-010):

- **Card.** *<name> · <provider>* under the tags, with the *no access to this board* badge when the person is mapped
  without access; a forgotten person reads *Former <provider> user #n*. Never an e-mail, never a picture.
- **List.** A *Created by* column (the remote person by the same rule, else the host user who created the task), shown
  when the viewer ticks *Show creator* (remembered per board), and a *Created by* filter with the host users and the
  provider people who created the listed tasks. Each row carries `data-created-by` (`user:<id>`, `person:<id>`); the
  filter matches a value exactly. Only readers of the board see the list, so only they see the names.
- **One query per page** for the sync items of the page's tasks with their creator people and directories
  (`SyncPeopleViewProvider::preloadCreators()`), and one access decision per person and board; both are memoised per
  request and cleared at every request, message and command boundary and on `kernel.reset` (FrankenPHP worker mode).

**Standard Symfony host.** Turn the options on; `task_board_sync_creators(tasks)` (task id => `SyncPersonView`) and
`manage/_task_creator.html.twig` serve a host's own card or row.

**DDD / hexagonal host.** The query port filters by a remote person too: `TaskCriteria::forBoards([$id])->createdBy('person:'
. $personId)` through `TaskBoardQueryInterface::findTasks()` / `countTasks()` (the person's id matched byte for byte; no
task without `sync.enabled`).

## Task member pictures (since 1.23)

The member chips (cards, list, task members, the members dialog, comments, history) show the initial. To show
pictures, alias `Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface` to your service:

```php
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface;
use Nowo\TaskBoardBundle\Avatar\TaskMemberKey;

final class ProfilePictures implements TaskMemberAvatarResolverInterface
{
    public function urlFor(object $user, int $size): ?string
    {
        return $this->urlsFor([$user], $size)[TaskMemberKey::of($user)] ?? null;
    }

    /** One call per page: load the pictures of all these users in one query. */
    public function urlsFor(array $users, int $size): array
    {
        $urls = [];
        foreach ($this->pictures->forUsers($users) as $user => $fileId) {   // your storage
            $urls[TaskMemberKey::of($user)] = '/files/' . $fileId . '/s64';  // stable, access-checked when fetched
        }

        return $urls;
    }
}
```

```yaml
# config/services.yaml
Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface:
    alias: App\Tasks\ProfilePictures
```

- The bundle asks for size 32 (its chips are 24 and 32 px), once per page, after its access checks: the board and the
  list resolve only the 3 chips each card shows; the task page and panel resolve its members, comment authors and
  history users. Key your answer with `TaskMemberKey::of($user)`.
- Allowed URLs: `https://host[:port]/…` without user info, or a path on the site starting with one `/`. Anything else
  is dropped and the initial stays: `http:`, `data:` (also `data:image`), `javascript:`, `blob:`, `//…`, relative paths
  (`avatars/1.png`, `./a.png`), IPv6 literals, a port that is empty or outside 1–65535, backslashes, quotes, `<`, `>`,
  backticks, control characters or white space (a trailing line feed too), and more than 2048 bytes (UTF-8). An
  `asset()` package with a protocol-relative `base_urls` gives `//…` and falls back too. **Never pass a URL a user
  typed:** every viewer's browser fetches it. Return a **stable** URL: a page that is open for a while asks for it again (a short `private, max-age` on a
  redirect to a signed link is fine).
- A picture that fails to load (403, 404, expired link) goes back to the initial: `task-board.js` has one capturing
  `error` listener and does not retry that URL while the page is open. No inline handler, so CSP stays strict. Your
  `img-src` must allow the origins your URLs point or redirect to.
- Accessibility: the `<img>` is always `alt=""`. Card and list chips (no name next to them) are `role="img"` with the
  member's name as `aria-label`; chips next to a printed name are `aria-hidden`.
- Draw your own chip: override `templates/bundles/NowoTaskBoardBundle/manage/_task_member_avatar.html.twig` (variables
  `user`, `class`, `size`, `labelled`) or call `nowo_task_board_member_avatar_url(user)` in your templates.

## Task numbers and calendar (since 2.1)

Both are opt-in, and neither needs the other.

```yaml
nowo_task_board:
    task_numbers:
        enabled: true
        scope: tenant   # or board
    calendar:
        enabled: true
```

**Numbers.** Every task gets `#123` when it is persisted, whichever way it was created. Print it with `nowo_task_board_number(task)` (null: option off, or no number yet); read it with `Task::getNumber()`. A provider's custom id and an import's external id stay separate references, and never become the number. To find a task by number in your own search:

```php
$tasks = $taskNumberLedger->findInScopes($scopeKeysTheViewerMayRead, 123); // current numbers and aliases, one query
```

Check that the viewer may read what it returns: the ledger does not. The route `task_by_number` does: `/projects/<slug>/tasks/n/123` redirects to the task page; with `scope: board`, or a board outside any tenant, add `?board=<board id>`.

**Calendar.** `/board/{boardId}/calendar?mode=month|week|list&date=Y-m-d`, with the filters `assignee`, `priority`, `tag`, `column`, `completed=1` and `subtasks=1`. A link reproduces the view. Completed tasks and subtasks are hidden unless asked for. A task shows as a bar with both dates, on its day with one, and not at all with none.

Editors change dates four ways, all through `task_schedule` (`start`, `due`, `_token`; an empty date clears it, and both are required): drag the body, drag an edge, *Reschedule*, or `TaskManager::reschedule()` from code. The server checks `canEditTask()` on every write: read-only answers 403, out of reach 404.

## Calendar: working days, holidays and leave (since 2.14)

Beacon spec 204. The host knows who works when; the board's calendar (`calendar.enabled`) only draws it. With
`calendar.day_annotation_provider` set:

- **Day shading.** `viewerDays(CalendarViewer, CalendarDateRange)` returns the viewer's days. A non-working day is shaded
  (`is-non-working`, `is-day-holiday|weekend|absent|other`, `data-non-working="1"`) and every annotated day shows its
  label (`_calendar_day_label.html.twig`), in the month, week and list modes.
- **Task warnings.** `assigneeDays(CalendarViewer, list<string> $assigneeIds, CalendarDateRange)` is called **once per
  page** with every assignee of the page's tasks (one query finds them). A task whose assignee is off (`nonWorking`) on its
  due date, its start or a day between, within the page, gets `has-off-day` and a badge with the first such label, "+n"
  for more, and the date in its tooltip (`_calendar_off_day.html.twig`). A working annotation (a training day) is a label
  only, never a warning.
- **Snapping.** `calendar.skip_non_working_days: true` makes a drag (the bar or one edge) land on the next working day of
  the viewer's shading (the bar keeps its length; at most 31 days ahead). The Reschedule dialog and the server keep the
  dates as typed. Off by default.
- **Privacy.** The bundle prints the label it gets, escaped by Twig, and nothing else; the JavaScript never writes a label.
  Return only what this viewer may read, and never a medical or other special category reason: use "Absent"
  (Beacon shows *Absent* to everyone without `leave.manage`). A label is at most 80 printable characters.
- **Defaults.** Without a provider nothing is called and the markup is the 2.13 markup. A provider that returns nothing
  changes nothing either. Since 2.14.1 an exception from the provider no longer fails the page: the calendar renders
  without annotations (the 2.13 page) and the failure is logged as a warning (`TaskBoard calendar day annotations
  failed`, with the exception).
- **Per-task access.** The calendar query (since 2.1) reads the board's tasks without asking `TASK_ACCESS_CHECK` for each
  one: board access decides what the calendar shows, and the tasks passed to `assigneeDays()` (and their assignee ids)
  are those of the visible page. A host that denies single tasks with a `TASK_ACCESS_CHECK` listener must apply the
  same rule in its annotation provider (return nothing for the assignees of tasks the viewer may not read) and should
  not rely on the calendar to hide those tasks.

### Calendar annotations: Standard Symfony host

```php
use Nowo\TaskBoardBundle\Calendar\CalendarDateRange;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotation;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotationProviderInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotations;
use Nowo\TaskBoardBundle\Calendar\CalendarDayKind;
use Nowo\TaskBoardBundle\Calendar\CalendarViewer;

final readonly class TaskCalendarDays implements CalendarDayAnnotationProviderInterface
{
    public function __construct(private HolidayRepository $holidays, private LeaveRepository $leave) {}

    public function viewerDays(CalendarViewer $viewer, CalendarDateRange $range): CalendarDayAnnotations
    {
        $days = [];
        foreach ($this->holidays->forUser($viewer->userId, $range->from, $range->to) as $holiday) {
            $days[] = new CalendarDayAnnotation($holiday->date(), true, $holiday->name(), CalendarDayKind::Holiday);
        }

        return new CalendarDayAnnotations($days);
    }

    public function assigneeDays(CalendarViewer $viewer, array $assigneeIds, CalendarDateRange $range): array
    {
        $byPerson = [];
        // One query for everyone; the label the viewer may see ("Absent", never the reason).
        foreach ($this->leave->approvedDays($assigneeIds, $range->from, $range->to) as $day) {
            $byPerson[$day->userId()][] = new CalendarDayAnnotation($day->date(), true, 'Absent', CalendarDayKind::Absent);
        }

        return array_map(static fn (array $days): CalendarDayAnnotations => new CalendarDayAnnotations($days), $byPerson);
    }
}
```

```yaml
nowo_task_board:
    calendar:
        enabled: true
        day_annotation_provider: App\Leave\TaskCalendarDays
```

### Calendar annotations: DDD / hexagonal host

The port and its values carry no framework type (REQ-ARCH-001): the adapter gets the viewer's user id, the board id and
its tenant key (`CalendarViewer`), the visible days as `Y-m-d` strings (`CalendarDateRange`) and assignee ids as strings,
and returns `CalendarDayAnnotations`. Keep it in your infrastructure layer and map your own leave and holiday read models;
nothing in it needs a bundle entity. Resolve per call (FrankenPHP worker mode): no viewer in a property.

## Calendar: events of other sources (since 2.24)

A board's calendar (`calendar.enabled`) can show **timed events** that live elsewhere in the application (meetings, calls,
bookings, visits) next to the board's tasks, and let the viewer move them to another day. Each kind of event comes from a
**calendar event source**: a service of the host or of another bundle that implements
`Nowo\TaskBoardBundle\Calendar\CalendarEventSourceInterface`. With `autoconfigure` (the Symfony default) the service is
tagged `nowo_task_board.calendar_event_source`; without it, add the tag. Several sources can exist; each has its own `key()`.
Options (timezone, limit per source): [CONFIGURATION](CONFIGURATION.md#task-numbers-and-calendar-since-21). Without a source
the calendar is the 2.23 calendar.

### What the calendar shows

- **Once per page and source.** `events(CalendarViewer $viewer, CalendarEventRange $range)` gets the viewer (user id, board
  id and the board's tenant key, from the board the viewer opened) and the page's days: `range.days` (`Y-m-d`, both
  included) and the same span as instants, `range.from` (included) to `range.to` (excluded), in the calendar's timezone
  (`range.timezone`). It returns `CalendarEvent` values. Filter by `CalendarEventRange` in the source (in its query): the
  bundle drops events outside the range, but reading them costs the source's time and counts toward the drop cap of the page.
- **The source decides who sees what.** Return only the events this viewer may read, in this tenant. The bundle never adds an
  event the source did not return for this viewer. On top of that it drops, and logs as one notice per page and source: a value
  that is not a `CalendarEvent`, an event whose `tenantKey` is not the viewer's (compared byte for byte; `null` without
  tenancy), an event outside the page, and a repeated id. At most `calendar.events.max_per_source` events (500) per source are
  drawn; the rest are logged as a warning. A source is read for at most four times that many values, and stops after that
  many dropped ones (an endless generator never holds the request or a worker).
- **A failing source never breaks the page.** An exception from `events()` leaves that source out (warning `TaskBoard calendar
  event source {source} failed: {class}` with the exception class; the message is logged at debug only); the other sources and the tasks still render. A source whose key is invalid or already taken
  by an earlier source is ignored (error log).
- **How an event looks.** In the month and week grids and in the list, each day has a list of its events above its tasks
  (`_calendar_events.html.twig`, `_calendar_event.html.twig`): the time range (or *All day*), the title (a link with `url`),
  a dashed accent in the event's `color` (or the neutral border colour), the class `nowo-task-cal__event--{category}`,
  `is-continued` / `is-continuing` on an event of several days. Screen readers hear "Event:" before it, and "(read-only)" when
  it cannot move. The month grid draws three events a day and counts the rest in "+n more" (the link opens the day in the
  list); on a phone the month shows only the counts of tasks, as before, and the list shows the events. Titles are printed as
  given, escaped by Twig; the JavaScript never writes one.
- **Timezones.** `start` and `end` are instants in any timezone; the calendar shows them in `calendar.events.timezone` (the PHP
  default when not set). A timed event that ends at midnight is on its own day only. An all-day event (`allDay: true`) is the
  days from the date of `start` to the date of `end`, both included, read as given (never converted).

`CalendarEvent` values (all validated; a bad value throws `InvalidArgumentException` in the source):

| Argument | Meaning |
| --- | --- |
| `id` | The source's id, 1 to 128 printable characters (no control or format character — bidirectional, zero-width, soft hyphen, tag —, no line or paragraph separator, no Hangul filler), unique within the source |
| `title` | 1 to 200 printable characters after cleaning: format characters (bidirectional, zero-width, soft hyphen, tag), line and paragraph separators and Hangul fillers are removed, tabs and line breaks become spaces, the edges are trimmed; any other control character is refused |
| `start`, `end` | `DateTimeImmutable`; `end >= start` (an all-day event compares dates) |
| `allDay` | `false` (default): timed; `true`: whole days |
| `url` | `https://`, `http://` or a local path (`/...`, not `//...`); `null`: no link |
| `color` | `#rgb` or `#rrggbb`; `null`: the default accent |
| `category` | 1 to 32 of `a-z`, `0-9`, `_`, `-`: a CSS class for the host's own styles |
| `readOnly` | `true` (default): never moves. `false`: movable when the source can reschedule |
| `version` | An opaque concurrency token sent back with a move; `null`: none |
| `tenantKey` | The event's tenant; must be the viewer's, or the event is dropped |

### Moving an event

A source that also implements `CalendarEventReschedulerInterface` (it extends the source interface) lets the viewer move its
events that are not `readOnly`:

- **Drag** an event to another day in the month or week grid (mouse or pen; not on a phone or a touch screen), or press its
  **Move** button (keyboard, touch, any mode) and pick the new first day in the dialog: no move needs a pointer
  (WCAG 2.5.7). Escape cancels a drag. After a move a toast offers **Undo** for a few seconds, and the days are drawn again.
- **What changes.** The calendar moves an event by whole days: a timed event keeps its time of day (in the calendar's
  timezone) and its duration in seconds, across a daylight-saving change too; an all-day event keeps its number of days. The
  route `calendar_event_reschedule` (a form-encoded POST, JSON answer) computes the new `start` and `end` from the stored event; the browser never does.
- **The browser's values are only compared.** The bundle checks the CSRF token, the signed-in user and that the viewer may open
  the board (else 403 or 404). Then it reads the event again through `events()`, for this viewer, on the day the page showed
  it (a target day outside the calendar's years answers 400 first, and the source is not read; on this re-read an event
  outside that day does not count toward the drop cap): not returned answers 404, `readOnly` answers 403 (`CALENDAR_EVENT_FORBIDDEN`), and a start, end, all-day flag or version
  other than what the page showed answers 409 (`CALENDAR_EVENT_CHANGED`). In those cases `reschedule()` is never called and
  nothing is written. The new start and end are computed from the stored event, so a request cannot stretch an event or turn
  it into an all-day one.
- **Who decides.** Then the bundle calls `reschedule(CalendarViewer $viewer, CalendarEventReschedule $change)`, with the stored
  values as `expectedStart` / `expectedEnd` / `expectedVersion`. The event may change between that read and the write, so
  the source looks the event up again within the viewer's tenant, repeats its own permission check (do not rely on
  `readOnly` alone), and compares the expected values with what it has, inside its own transaction (optimistic concurrency).
- **Answers.** The source returns a `CalendarEventRescheduleResult`, and the route answers `{message, code}` (plus `start`,
  `end`, `version` when moved):

| Result | HTTP | Headers |
| --- | --- | --- |
| `ok(?string $version)` | 200 | |
| `conflict(string $code = 'CALENDAR_EVENT_CHANGED')`: changed meanwhile, nothing written | 409 | `X-Error-Code: <code>` |
| `lockConflict(committed: false, ?int $retryAfterSeconds)`: a database lock conflict, nothing written | 409 (or the shared `conflict_response` status, 503) | `X-Conflict-Code: CONFLICT_001`, `Retry-After` |
| `lockConflict(committed: true)`: part of the work was saved | the same | `X-Conflict-Code: CONFLICT_002`, no `Retry-After` |
| `forbidden(string $code = 'CALENDAR_EVENT_FORBIDDEN')` | 403 | `X-Error-Code: <code>` |
| `notFound()`: unknown, of another tenant, or not this viewer's | 404 | `X-Error-Code: CALENDAR_EVENT_NOT_FOUND` |

  A malformed request answers 400 `CALENDAR_EVENT_INVALID`; an unknown source key, or a source without the reschedule
  interface, 404. An exception thrown by `reschedule()` whose chain holds a lock conflict (a write unit's
  `ConcurrencyConflict`, a `TransientStorageFailure`, a DBAL deadlock or lock wait timeout) answers like `lockConflict()`
  (REQ-RUNTIME-003 rule 6); any other exception is not caught. A lock conflict thrown by `events()` while the event is read
  again answers `CONFLICT_001` with `Retry-After` (nothing was written yet); any other exception from `events()` during that
  re-read is not caught either, so a non-conflict failure answers 500. Codes are 1 to 64 of `A-Z`, `0-9`, `_`, never
  `CONFLICT` or `CONFLICT_…` (reserved for lock conflicts); `Retry-After` is at least 1 second.

### Implementing a source: Standard Symfony host

```php
use App\Agenda\MeetingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Nowo\TaskBoardBundle\Calendar\CalendarEvent;
use Nowo\TaskBoardBundle\Calendar\CalendarEventRange;
use Nowo\TaskBoardBundle\Calendar\CalendarEventReschedule;
use Nowo\TaskBoardBundle\Calendar\CalendarEventReschedulerInterface;
use Nowo\TaskBoardBundle\Calendar\CalendarEventRescheduleResult;
use Nowo\TaskBoardBundle\Calendar\CalendarViewer;

final readonly class MeetingCalendarSource implements CalendarEventReschedulerInterface
{
    public function __construct(private MeetingRepository $meetings, private EntityManagerInterface $em) {}

    public function key(): string
    {
        return 'meetings';
    }

    public function events(CalendarViewer $viewer, CalendarEventRange $range): iterable
    {
        // One query: the viewer's meetings of this tenant that overlap the page.
        foreach ($this->meetings->visibleTo($viewer->userId, $viewer->tenantKey, $range->from, $range->to) as $meeting) {
            yield new CalendarEvent(
                id: $meeting->getId(),
                title: $meeting->getSubject(),
                start: $meeting->getStartsAt(),
                end: $meeting->getEndsAt(),
                url: '/agenda/meetings/' . $meeting->getId(),
                category: 'meeting',
                readOnly: !$meeting->isOrganisedBy($viewer->userId),
                version: (string) $meeting->getVersion(),
                tenantKey: $meeting->getTenantKey(),
            );
        }
    }

    public function reschedule(CalendarViewer $viewer, CalendarEventReschedule $change): CalendarEventRescheduleResult
    {
        return $this->em->wrapInTransaction(function () use ($viewer, $change): CalendarEventRescheduleResult {
            // Within the viewer's tenant, with a row lock.
            $meeting = $this->meetings->findForUpdate($change->eventId, $viewer->tenantKey);
            if ($meeting === null || !$meeting->isVisibleTo($viewer->userId)) {
                return CalendarEventRescheduleResult::notFound();
            }
            if (!$meeting->isOrganisedBy($viewer->userId)) {
                return CalendarEventRescheduleResult::forbidden();
            }
            if ($meeting->getStartsAt() != $change->expectedStart || $meeting->getEndsAt() != $change->expectedEnd
                || (string) $meeting->getVersion() !== $change->expectedVersion) {
                return CalendarEventRescheduleResult::conflict();
            }
            $meeting->moveTo($change->start, $change->end);

            return CalendarEventRescheduleResult::ok((string) ($meeting->getVersion() + 1));
        });
    }
}
```

No configuration is needed with `autoconfigure`. A read-only source implements `CalendarEventSourceInterface` only.

### Implementing a source: DDD / hexagonal host

The ports and their values carry no framework type (REQ-ARCH-001): the adapter gets the viewer's user id, the board id and its
tenant key (`CalendarViewer`), the range as `Y-m-d` days and `DateTimeImmutable` instants (`CalendarEventRange`) and the move
as plain values (`CalendarEventReschedule`); it returns `CalendarEvent` and `CalendarEventRescheduleResult`. Keep the adapter in
the infrastructure layer: `events()` maps your read model, `reschedule()` dispatches your own command (move the meeting) and
maps its outcome: a stale version or start to `conflict()`, a policy refusal to `forbidden()`, a missing aggregate to
`notFound()`, a lock conflict to `lockConflict()` (or let it be thrown). Nothing in it needs a bundle entity.

**Worker mode (FrankenPHP, kernel kept between requests).** The bundle's collector is stateless; the source must be too:
resolve the viewer, the tenant and the data per call, and keep no result in a property.

## Multi-board task list (since 2.13)

"All tasks" of an organisation (Beacon D-20261112-01): the tasks of several boards in one list, with a Board / Project
column, filters, server-side sort and pagination, the workload per person and a CSV / XLSX export. Opt-in
(`multi_board.enabled`); options in [CONFIGURATION](CONFIGURATION.md#multi-board-task-list-since-213).

**Who sees what.** The host says which boards a viewer may read; the bundle never opens one the viewer cannot already
read:

1. the manage UI checks (`canAccess()`, `canListBoards()` of the access checker), else 403;
2. `multi_board.scope_provider` returns the boards for the viewer (no provider, or none: an empty list, and the export
   answers 404);
3. each of those boards is re-checked with `TaskBoardResourceAccessChecker::canViewBoard()` (creator, team,
   `security.manage_roles` of the signed-in user, `BOARD_ACCESS_CHECK` listeners); a board it refuses is left out. With
   `tenancy`, the board's tenant must also resolve for the viewer (`TaskBoardTenantContext::tenantOfKey()`, as the Task
   API does), and an entry's `tenantSlug` must be that tenant's slug;
4. the filters only narrow that set: a `board` outside it is ignored, and so is an `assignee` who has no task on those
   boards.

**The provider is authoritative for some viewers.** Step 3 only drops what the bundle's own rules refuse. For a holder of
`security.manage_roles`, with `security.resource_scoping: false`, or where a `BOARD_ACCESS_CHECK` listener grants every
board of a tenant, `canViewBoard()` grants every board the provider lists: the provider is then the only filter, so it
must return only boards the viewer may read. Per-task rules (`TASK_ACCESS_CHECK`) are not applied to the rows: the list
and the export show every task of a readable board, as the board page does.

### Standard Symfony host

```php
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardScope;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardScopeEntry;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardScopeProviderInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;

final readonly class OrganisationBoardScope implements MultiBoardScopeProviderInterface
{
    public function __construct(private ProjectRepository $projects) {}

    public function readableBoards(MultiBoardViewer $viewer): MultiBoardScope
    {
        $entries = [];
        // One query: the projects of the organisation in the URL the user may read tasks of.
        foreach ($this->projects->readableTaskBoards($viewer->userId, $viewer->context('organisation')) as $project) {
            $entries[] = new MultiBoardScopeEntry($project->taskBoardId(), $project->name(), (string) $project->id());
        }

        return new MultiBoardScope($entries);   // MultiBoardScope::none() for anyone else
    }
}
```

```yaml
nowo_task_board:
    multi_board:
        enabled: true
        scope_provider: App\Tasks\OrganisationBoardScope
        path: /organisations/{organisation}/tasks
```

- `MultiBoardViewer::$userId` is the signed-in user's `getId()` as a string; `$context` holds the route variables of
  `multi_board.path` (here `organisation`), never `_` attributes.
- `MultiBoardScopeEntry::$label` is what the Board / Project column shows (null: the board's name). With `tenancy`,
  `$tenantSlug` makes the task and board links go to the tenant copies (`/projects/<slug>/tasks/task/<id>`); the list
  itself is not copied under the tenant paths.
- Called once per page, workload or export, never per row. Resolve per call: no viewer in a property (FrankenPHP
  worker mode).
- The page is UiKit's list scaffold (`web_ui.templates.tasks`, `manage/tasks.html.twig`); one row is
  `manage/_multi_task_row.html.twig` (`row`: a `MultiBoardTaskRow`) or `_multi_workload_row.html.twig`.

### DDD / hexagonal host

The port and its values carry no framework type (REQ-ARCH-001): the adapter receives a `MultiBoardViewer` (ids and
strings) and returns ids. To read the list from your own application layer (a report, a message handler, an API of
yours), call the read port by ids; it returns read models, never entities:

```php
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskListInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;

$viewer = new MultiBoardViewer($userId, ['organisation' => 'acme']);
$page   = $tasks->page($viewer, MultiBoardTaskFilter::fromQuery(['status' => 'all', 'sort' => 'due']), 1, 50);
foreach ($page->rows as $row) {            // MultiBoardTaskRow: ids, title, board label, column, dates, assignees
    // ...
}
$workload = $tasks->workload($viewer, new MultiBoardTaskFilter());   // MultiBoardWorkloadRow per assignee
$export   = $tasks->export($viewer, new MultiBoardTaskFilter(), 1000); // null: no board; rows() is a generator
```

Unlike the command ports, `MultiBoardTaskListInterface` **checks access itself** on every call (steps 2 to 4 above, for
the user whose id the viewer carries; an id of nobody reads nothing). **Call it for the signed-in user.**
`security.manage_roles` are the roles of the current security token: they apply only when the viewer's id is the token
user's id. For another viewer (or outside a request, with no token) the manager shortcut is skipped and only that
user's own rights count (creator, team, listeners).

### Filters, sort, workload and export

| Query | Meaning |
|-------|---------|
| `board` | One board of the scope (ignored otherwise) |
| `assignee` | A user id, or `none` for unassigned tasks |
| `column` | A column name (any board; case-insensitive) |
| `status` | `open` (default), `done` or `all` |
| `priority` | `low`, `normal`, `high`, `urgent` |
| `due_from`, `due_to` | `Y-m-d`, both inclusive |
| `overdue=1` | Open tasks due before now |
| `label` | One tag (case-insensitive) |
| `q` | Title contains (`LIKE`, escaped), or `#123` / `123`: that number; since 3.29 also `<PREFIX>-<n>` (`WEB-42`, any case): task n of the boards of the list with that numbering prefix |
| `number` | Since 3.29: the task with that number (with `board`: on that board) |
| `sort`, `dir` | `due` (no date last), `priority`, `title`, `board` (board name), `column`, `number`, `created`, `updated`; since 3.29 `column_type` (open, custom, done, closed as each board resolves its columns; no column last) and `assignee` (the first assignee's name, as the row lists them; unassigned last); `asc` / `desc` |
| `page`, `per_page` | 1-based page; 10, 25, 50 or 100 (default `multi_board.per_page`) |
| `view=people` | The workload: per assignee (and *Unassigned*), open, overdue and done tasks, the estimate of the open ones and the time logged; a task with two assignees counts for both; the status filter does not apply |

Archived tasks and archived boards never show. Subtasks are listed like any task (see
[Task hierarchy](#task-hierarchy-since-329) for top-level rows). Since 3.29 a row's `parentId` follows the same visibility
rules as the rows: it is null when the parent is archived, trashed or outside the boards the list reads.

**Export.** `<path>/export.csv` and `<path>/export.xlsx` take the same query (the header buttons carry the current one)
and write the filtered, sorted set: number, title, board / project, column, status, priority, assignees, start, due,
overdue, labels, estimate and logged minutes, task id. Same visibility as the list (no board: 404). Streamed in batches
of 500, at most `multi_board.export.max_rows` rows (then `X-Task-Board-Export-Truncated: <max>`), `Cache-Control:
no-store, private`. With a label filter that stopped at `multi_board.scan_max_rows`, the file may miss matches and the
response carries `X-Task-Board-Export-Partial: 1`; such an export reads up to `scan_max_rows` tasks twice (a first pass
counts the matches, so the truncation header is known before the body), hence the 50000 ceiling of that option. Text that
a spreadsheet could run as a formula (starting with `=`, `+`, `-`, `@`, a tab or a carriage return, also behind leading
whitespace, and also after a `;`, `,`, `|`, tab or line break inside the cell, so each joined assignee and label) gets a
`'` before it (the bundle's guard, then ControllerKit `CsvSafeWriter`), in the CSV and in the XLSX alike; numbers stay
numbers. The XLSX holds inline strings only, never a formula.

**Queries.** One query for the boards of the scope, one `COUNT` and one page query over `board_id IN (...)` (indexes
`task_board_tasks_board_archived_idx` and `task_board_tasks_board_open_due_idx`), then one query for the page's assignees
and one for their names; the filter choices are two more (assignees and column names of the scope). The workload is one
grouped query. An export reads 500 tasks per query. The label filter is the exception: tags are a JSON column no portable
query searches, so the matching tasks are read in batches and compared in PHP, at most `multi_board.scan_max_rows`
(the page then says the result may be incomplete).


### Task hierarchy (since 3.29)

Beacon spec 326 §1: the list as a tree, for "All tasks of a folder or a space" with an expandable *n sub-tasks* chip.
`MultiBoardTaskHierarchyInterface` extends `MultiBoardTaskListInterface` (the bundle's `MultiBoardTaskList` implements
both; a host that implements only the 2.13 port keeps working). Inject it by its interface (autowirable alias). The
bundle's own page does not use the tree mode; it only gained the two sorts.

```php
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskHierarchyInterface;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;

$viewer = new MultiBoardViewer($userId, ['organisation' => 'acme']);
$filter = MultiBoardTaskFilter::fromQuery($request->query->all())->withTopLevelOnly();

$page = $tree->page($viewer, $filter, 1, 50);   // top-level rows; $page->total rows, $page->matchCount matches
foreach ($page->rows as $row) {
    $row->matches;            // false: a context row (shown dimmed, "does not match")
    $row->subtaskCount;       // its direct sub-tasks
    $row->subtaskMatchCount;  // those that match, or lead to a sub-task that does
    $row->matchingChildIds;   // their ids (at most 100)
    $row->columnType;         // ColumnType (open, custom, done, closed) or null; also $row->columnColor
}
$children = $tree->children($viewer, $row->taskId, $filter);       // one level, at most 500 rows
$level    = $tree->childrenPage($viewer, $row->taskId, $filter);   // 3.30: the same rows, and $level->capped
$tags     = $tree->labels($viewer, $filter, contains: 'list:', limit: 200);

// Since 3.32.0: MultiBoardLabelFacetInterface (extends the tree port; the bundle's list implements it).
$facet = $facets->labelFacet($viewer, $filter, contains: 'list:', limit: 200);
$facet->labels;   // what labels() returns
$facet->partial;  // the scan stopped at scan_max_rows with matching tasks left, or the limit cut the list
$facet->scanned;  // the tasks read, within the readable boards
```

- **Top level.** With `topLevelOnly`, a row is a task whose parent is not a live task of a board the list reads: a
  parent the viewer cannot read, archived or in the trash makes its child top level (and `parentId` null), and such a
  parent is never a context row. A `board` filter narrows the tree to that board: a sub-task whose parent is on another
  board of the list is top level there (its `parentId` stays). Tasks caught in a parent cycle left by old data (writes
  refuse cycles) are never top level, so they do not show in the tree.
- **Context rows.** Every condition of the filter except the board narrows the matches (a done parent with open
  sub-tasks shows under the default `status=open`). A top-level task with a matching sub-task, at most
  `min(max_subtask_depth ?? 7, 10)` levels down, comes back with `matches: false`. Deeper matches are not followed: they
  count in `matchCount` but do not bring their top-level task back. Since 3.30.0 the page then says so: `partial` is
  true when a matching task lies deeper than that under its top-level task (one query that follows one level more;
  a task caught in a legacy parent cycle sets it too). Before 3.30.0 `partial` did not flag them.
- **Counts.** `total` counts the rows (matching top-level tasks and context parents, which take a place on the page);
  `matchCount` counts the matching tasks at any level, for the count above the list. Neither counts a task the viewer
  cannot read. `subtaskCount`, `subtaskMatchCount`, `matchingChildIds` and `children()` count and return only
  sub-tasks on the boards of the list.
- **`children($viewer, $parentId, $filter)`** returns the direct sub-tasks that match or lead to a match (every one with
  `status: all` and no other condition), in the filter's sort, each with its own hierarchy fields, so the tree opens
  level by level. A parent the viewer cannot read, or that does not exist, gives `[]`. It returns at most 500 rows and
  follows at most 5000 matching sub-tasks under the parent.
- **`childrenPage($viewer, $parentId, $filter)`** (since 3.30.0) returns `MultiBoardTaskChildren`: the same `rows` as
  `children()` and `capped`, true when either cap cut the list (more than 500 such sub-tasks, or 5000 matching
  sub-tasks followed) or, with a `label` filter, when the label scan stopped (`scan_max_rows` read, or more than 1000
  label matches), so a client can say "more sub-tasks than shown" instead of comparing lengths. Same queries.
- **`labels($viewer, $filter, $contains, $limit)`** returns the distinct tags of the tasks that match the filter (its own
  `label` ignored) on the readable boards, merged case-insensitively, sorted, at most `$limit` (1 to 1000). Tags are a
  JSON column: at most `multi_board.scan_max_rows` tasks are read.
- **`labelFacet($viewer, $filter, $contains, $limit)`** (since 3.32.0, `MultiBoardLabelFacetInterface`, which extends
  `MultiBoardTaskHierarchyInterface`) returns `MultiBoardLabelFacet`: the same `labels`, `partial` (the scan stopped at
  `scan_max_rows` with more matching tasks left, the rule of the page's `partial`, or `$limit` cut the list) and
  `scanned` (the tasks read). It reads only live tasks of the readable boards, applies `$contains` after that, and makes
  the same queries as `labels()` (the scan's last batch asks for one task more to tell a stop). With `topLevelOnly` the
  labels come from the matching tasks at any level. `labels()` is unchanged and returns `labelFacet()->labels`.
  Overriding the `MultiBoardTaskHierarchyInterface` alias does not re-point `MultiBoardLabelFacetInterface`: it stays
  on the bundle's `MultiBoardTaskList` unless you alias it too.
- **Sub-task counts in a flat page** (since 3.32.0). `page()` without `topLevelOnly` fills `subtaskCount` too (one more
  grouped query per page, the one the tree uses: live sub-tasks on the boards of the list only), with or without a
  `label` filter. `subtaskMatchCount`, `matches` and `matchingChildIds` keep their defaults there. Every row carries
  `hierarchyFilled`: true when the counts were computed (flat and tree pages, `children()`), false in the export, so a
  0 is never mistaken for "not computed".
- **Label filter.** With `topLevelOnly` and `label`, the matches come from the bounded scan and at most 1000 of them are
  followed up the tree; past that, or when the scan stopped, `partial` is true. On MySQL 8 with a scope of many boards
  this is the slow case: each tree query holds the board list and the matched ids on the same table, and the server
  spends seconds planning it (about 4 s per query at 2000 boards and 900 matches, measured on MySQL 8.4 and 9.7; tens
  of milliseconds with 50 boards; MariaDB, PostgreSQL and SQLite are not affected). Keep `max_boards` near its default
  there, or prefer the other filters.
- **Path cap.** One page follows at most 5000 matching sub-tasks up the tree; past that the sub-task match counts may be
  short and `partial` is true (never silently).
- **Cost.** A tree page makes a fixed number of queries whatever the scope or the page holds: the two counts, the page,
  which page rows match, the sub-task counts (grouped, over the foreign-key index of `parent_id`) and one query that
  follows the ancestors of the matching tasks with self-joins (no recursive CTE). The `assignee` sort ranks at most 1000
  people by name (the others sort after them). Portable DQL: MySQL 8+, MariaDB, PostgreSQL, SQLite 3.32+.
- **Parameters** (since 3.30.0). A tree call first reads which boards of the list hold the parent of a task on another
  board (one query). The ancestor joins then accept a parent on its child's board or on one of those boards, instead of
  binding the whole board list once per level: a query binds the board list at most twice, plus the cross-board boards
  once per level. With 2000 boards at depth 10, a `column_type` page with a label filter went from 30 003 parameters
  (3.29.0) to 6015, far below SQLite's 32766. A scope where nearly every board holds a cross-board parent binds about
  33 000 at 2000 boards and depth 10, above SQLite's limit: on SQLite keep `max_boards` at most 1500 when many boards
  hold cross-board parents. The rows, counts and visibility rules are the same.
- **Access** is the list's (steps 2 to 4 above). Per-task rules (`TASK_ACCESS_CHECK`) are not applied, as in the list.
- **Export** rows carry `columnType` and `columnColor`; the hierarchy fields keep their defaults there.

## Member badges and write provenance (since 2.18)

Beacon spec 234 (D-20261114-05): a host-decided pill next to a member's name (Beacon: an **Agent** pill for service
accounts), and where each write came from (`web`, `app`, `api`, `mcp`) with a plain-text label of its actor (an API
token's name). Both are opt-in ports; without them nothing is asked, the columns stay `NULL` and every page renders
exactly as in 2.17. The schema change is in [UPGRADING](UPGRADING.md#to-2180).

```yaml
nowo_task_board:
    member_badge_provider: App\TaskBoard\MemberBadges          # Member\MemberBadgeProviderInterface
    write_provenance_provider: App\TaskBoard\WriteProvenance  # Provenance\WriteProvenanceProviderInterface
```

**Member badges.** `badgesForMany(list<TaskBoardUserRef>)` answers `MemberBadge` values by member id; the bundle asks
it **once per task page** for the people the page shows (members, comment authors, history users) and keeps the answer
for that request only (`Member\MemberBadges`, reset at every request, message and command boundary and by
`kernel.reset`). A member the page did not announce is asked alone, once. `badgesFor()` answers one member.

- `MemberBadge(label, variant = 'neutral', title = null)`: the label is plain text of 1 to 40 characters, the title at
  most 120; control and format characters are refused. `variant` is an allow-list (`neutral`, `info`, `success`,
  `warning`, `agent`; `Member\MemberBadgeVariant`), never a CSS class.
- No HTML from the host: the templates print `label` and `title` escaped. Anything that is not a `MemberBadge` in an
  answer is dropped; a provider that throws gives no badge and a warning in the log.
- Where: the history, the comments and the task's assignee / watcher chips (`member_label(user, true)` in
  `manage/_task_member_label.html.twig`). Since 3.25.0 (Beacon spec 234) also the board cards' assignee chips (one call
  for every card of the board), the "Manage people" list, the comment box's @mention list and the client API's people
  (`member_badges(user)` prints only the badges). Other places (avatar titles, sort keys) keep the plain name.
- Since 3.25.0 `MemberBadge(label, variant, title, icon)`: `icon` is an optional Tabler icon name (`robot`,
  `shield-check`), drawn before the label through the UiKit icon set (hosts on `ux_icon` import it like the bundle's
  icons); anything else is refused. `toArray()` gives `{label, variant, title, icon}`. The names come from your provider,
  so import every one you return (`bin/console ux:icons:import tabler:robot`): an icon the set cannot draw (with
  `ux_icon`, one never imported that on-demand Iconify cannot fetch) is left out and the badge shows its label only —
  never a failed page (`nowo_task_board_badge_icon()`, audit ZPS-L1). With on-demand Iconify on, the first page that
  draws a name not yet imported fetches it from Iconify while it renders. The @mention list shows text-only badges.
- JSON payloads (since 3.25.0): the @mention candidates (`data-nowo-task-board-mention-candidates-value`) are
  `[{id, label, badges: [{label, variant, title, icon, class}]}]` — `class` is the UiKit badge class of the variant,
  the script prints the label with `textContent`; the client API's cards' `assignees[]`, detail `members[].user` and
  comment `author` carry `badges: [{label, variant, title, icon}]`.
- Presentation: override `manage/_member_label_suffix.html.twig` and its `member_label_suffix` block
  (`{% extends '@!NowoTaskBoardBundle/manage/_member_label_suffix.html.twig' %}`); it receives `badges`.

**Write provenance.** `current(): ?WriteProvenance` is asked at every write that leaves a task history row (create,
update, move, members, dependencies, time, ...) and at every comment added or edited. The answer is stored on the
history row (`channel`, `actor_label`), and on the task and the comment as their **last** write, with who made it
(`updated_by_id`, the actor the bundle already receives). The history keeps every write; the task and comment columns
describe the latest one.

- The **channel** comes from the request path the host serves (its web UI, its app, its Task API route, its MCP
  endpoint), never from a header, query or body field the client sends. The bundle never reads a channel from the
  request. With the Task API, the principal's channel (`TaskApiPrincipal::$channel`, set by your authenticator) is a
  good source.
- The **actor label** is plain text: control and format characters are removed, the edges trimmed, and a label over 120
  characters is **cut** to 120 when stored (never refused, so a long token name never blocks a write). It is printed
  escaped in the pages and returned as a plain JSON string by the Task API (`token_name`). Never put a secret in it.
- `null`: nothing to say: since 3.7.0 the channel the entry point declared is stored instead (below); outside any
  entry point the columns stay `NULL`.
- Called inside the write, possibly several times per request: keep it cheap, without queries and without state across
  requests (FrankenPHP worker mode, kernel not reset).

Since 3.14.0 the history and the comments show the channel as an icon (`history.channel_icons`; its name is the `title` and
hidden text, visible text with `icon_set: none` or `svg_inline`) and then the actor's label, e.g. `<icon> · <label>`
(translations `task_board.history.channel.*`). The Task API answers carry `created_by`, `updated_by`, `channel` and `token_name` on
tasks and comments ([API](API.md#provenance-fields-since-218)).

**Declared channel and correlation id (since 3.7.0, Beacon spec 235 FR-004).** When the host's provider answers
null (or there is none), the bundle stores the channel its own entry point declared, without a label:

| Entry point | Channel |
|---|---|
| The board pages (every bundle web controller that writes) | `web` |
| The Task API (`/api/tasks/v2` write, management and question controllers) | `api` |
| The client API of a first-party app (`/task-board/v1`, Beacon Desktop) | `app` |
| `nowo:task-board:import`, `nowo:task-board:sync` | `cli` |

The values are `Provenance\WriteChannel` (`web`, `app`, `api`, `mcp`, `cli`); all fit the 8-character `channel` columns,
so no column changes. A controller declares its channel with `#[Provenance\Attribute\AsWriteChannel(WriteChannel::Web)]`
on its class or one action (`WriteChannelControllerListener`, the last `kernel.controller_arguments` listener, runs the
action inside the scope). Any other entry point — an in-process MCP server calling the Task API operations, a message
handler, a host command — wraps its own call:

```php
$scope->run(WriteChannel::Mcp, fn () => $operations->update($principal, $taskId, $input)); // Provenance\WriteChannelScope
```

Writes made outside the wrapped call carry no declared channel (audit ZDX-TB-I3): async Messenger handlers (a sync
handler inherits its caller's), `StreamedResponse` callbacks and `kernel.view` / `kernel.response` /
`kernel.exception` / `kernel.terminate` listeners; wrap them with `run()` if they write tasks. Column follow-ups and
board moves of an import or sync now report `cli` (before: the `web` fallback) to a host `ColumnTransitionPolicyInterface`;
the built-in policies treat only `api` and `mcp` as machine channels, so their answers are unchanged. A question answered
inside a `cli` scope stores `via = cli` (`TaskQuestionAnswer::VIAS`, Task API `via` enum).

The scope is call-scoped, never global: the channel is popped when the call returns or throws, calls nest (the
innermost wins), and `kernel.reset` plus the request / message / command boundaries clear it (FrankenPHP worker mode).
The host's provider still wins whole (channel and label) whenever it answers.

Every history row also stores `correlation_id` (`TaskChangeHistory::getCorrelationId()`, 1 to 64 characters of
`[A-Za-z0-9._:-]`): the id of the request, message or command that made it, from
`Nowo\CorrelationContract\CorrelationIdProviderInterface::current()` (nowo-tech/correlation-contract ^0.1). The
bundle autowires that interface when the host registers it (an alias or a service with that id, e.g. AuditKit's
provider); without one the column stays `NULL` (`NullCorrelationIdProvider` behaviour). It is indexed
(`task_board_change_history_correlation_idx`) so a timeline can list the rows of one id. It is not personal data and
survives an erasure. The bundle's pages do not print it (Beacon spec 235 FR-030 shows ids only to readers allowed to see
them, a decision the host's timeline makes); the history is not part of the Task API or client API answers.

**Timeline source (since 3.7.0, AuditKit 2.2).** With nowo-tech/audit-kit-bundle ^2.2 installed (a soft dependency:
suggested, not required), `Bridge\AuditKit\TaskTimelineSource` is registered and tagged
`nowo_audit_kit.timeline_source`, so AuditKit's `TimelineMerger` merges a task's changes and comments with the action
log and the other sources:

```php
$page = $timelineMerger->page(new TimelineSubject('task', $taskId), new TimelineCriteria(correlationId: $id), TimelineCursor::fromToken($cursor ?? ''), 50);
```

- Source name `task_board`; subject type `task` only. `user`, `scope`, `correlation` and any other type give nothing:
  the source never reads across tasks or tenants. For "one unit of work" on a task use the correlation filter.
- Visibility: the **signed-in user** must pass the task page's checks — task board access
  (`TaskBoardAccessCheckerInterface`), the request's tenant (`TaskBoardTenantContext::owns()`) and `canViewTask()`.
  Otherwise, without a signed-in user, or for an unknown task, the answer is the same empty list. Call it in the
  reader's request (not from a worker without a security token).
- Entries: `history:<uuid>`, kind `task.<change type>` (`task.title`, `task.column`, …), `changes`
  `{<type>: {from, to}}` (a description, or a value over 500 characters, as `{changed: true, from_len, to_len}`),
  `actorId`, `channel`, `tokenLabel`, `correlationId`, payload `{task_id, actor_name, context, cause}`; and
  `comment:<uuid>`, kind `comment.added`, payload `{task_id, comment_id, actor_name, deleted, edited}` (never the body).
  Treat payloads as personal data (`actor_name`).
- Filters: `kinds` (`[]` matches nothing), `since` / `until` (inclusive), `correlationId` (byte for byte; comments have
  no correlation id, so a correlation filter returns history rows only).
- Visibility follows the **web task page** (audit ZDX-TB-I4): history rows show what its activity stream shows, including
  (since 3.34.1) the title of another task only when the signed-in user may read it, else null, and the host's label of
  host-object links (`link_*` rows) — the client API's `link_visibility` port is not applied. Do not
  serve this timeline through a client surface without filtering those rows. Comments are listed only while the comments
  repository is wired.
- Rows are read as arrays (nothing enters the entity manager's identity map; ZDX-TB-I5). With a correlation filter the
  column is compared case-insensitively in SQL and exactly in PHP; look-alike rows never take a slot (the next keyset
  batch is read), and a call returns up to 1000 entries, so AuditKit's merger (500 + 1) always learns there is a next page
  (ZDX-TB-L1).
- Order and cursor: newest first, ties by id descending. Rows are stored at whole seconds in the server's timezone: the
  source compares a cursor there and treats a cursor with a fraction of a second (another source's) as just after its
  whole second, per `TimelineCursor::boundFor()`; every `occurredAt` is a whole second. At most 1000 entries per call.
  Stateless (worker mode).

**Last write, together.** The three last-write columns of a task or comment (`updated_by_id`, `channel`,
`actor_label`) are always written in one UPDATE, so two overlapping writes never leave one person's id next to another's
label; when they overlap, the later flush wins whole. A `channel` value outside the list in the database reads as
`null`. On a comment the "via" line describes its **last** write: with the default author-only edit rules that is the
author, but a wider `api.hooks.comment_edit_policy` can make it an editor's (the API's `updated_by` names them), and an
edit by a provider sync changes the text without changing the provenance.

**Personal data.** The actor label may name a person. `TaskSyncPeopleReassigner::detachUser()` drops the person from
`updated_by_id` of tasks and comments; with `$anonymise` it also clears `actor_label` on the history rows, tasks and
comments that person wrote (as it clears the name snapshots). Residuals, as for the name snapshots: a row an earlier,
non-anonymising erasure already detached keeps its label, and so does a row whose user was deleted directly (the
foreign key's `ON DELETE SET NULL`) without `detachUser()`. The channel is not personal data and stays. The Task API
answers `token_name` only when the host shows the writer to the viewer (`profiles()`, FR-010). **Export:** since 3.4.0
the personal-data export lists the tasks and comments the user last wrote (`last_writes`, by id) — see
[Personal-data export](#personal-data-export-since-340); the actor labels themselves are not exported.

### Standard Symfony host

```php
use Nowo\TaskBoardBundle\Member\MemberBadge;
use Nowo\TaskBoardBundle\Member\MemberBadgeProviderInterface;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteProvenance;
use Nowo\TaskBoardBundle\Provenance\WriteProvenanceProviderInterface;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class MemberBadges implements MemberBadgeProviderInterface
{
    public function __construct(private UserRepository $users) {}

    public function badgesFor(TaskBoardUserRef $member): array
    {
        return $this->badgesForMany([$member])[$member->id] ?? [];
    }

    public function badgesForMany(array $members): array
    {
        $ids = array_map(static fn (TaskBoardUserRef $member): string => $member->id, $members);
        $answer = [];
        foreach ($this->users->serviceAccountIds($ids) as $id) {   // one query
            $answer[$id] = [new MemberBadge('Agent', 'agent', 'Service account')];
        }

        return $answer;
    }
}

final readonly class WriteProvenance implements WriteProvenanceProviderInterface
{
    public function __construct(private RequestStack $requests, private ApiTokenContext $tokens) {}

    public function current(): ?WriteProvenance
    {
        $request = $this->requests->getMainRequest();
        if ($request === null) {
            return null; // console, Messenger: nothing recorded
        }
        // getPathInfo() is the path as sent; the router matches it decoded once, so compare it decoded once too.
        $path = rawurldecode($request->getPathInfo());

        return match (true) {
            str_starts_with($path, '/api/')   => new WriteProvenance(WriteChannel::Api, $this->tokens->currentName()),
            str_starts_with($path, '/mcp/')   => new WriteProvenance(WriteChannel::Mcp, $this->tokens->currentName()),
            default                           => new WriteProvenance(WriteChannel::Web),
        };
    }
}
```

### DDD / hexagonal host

Both ports are framework-free: they take and return only the bundle's values (`TaskBoardUserRef`, `MemberBadge`,
`WriteProvenance`, `WriteChannel`), so the adapters live in your infrastructure layer and ask your application layer
(the service-account flag, the channel your entry point recorded). With `database.user_reference: id`, `updated_by_id`
holds the user's id like the other user columns and `Task::getUpdatedBy()` / `TaskComment::getUpdatedBy()` return a
`TaskBoardUserRef`. The test kernel `tests/Functional/DddHost` (`DddProvenance`) is a working example.

## Questions on tasks (since 2.23)

Beacon spec 242 (D-20261117-23): next to the comments, a task can carry **questions** for the business to answer, with
options, one of them recommended, and a free-text *Other* answer. Off by default; with `task_questions.enabled: false`
nothing changes (no table, route, service, menu entry or output). The schema is in [UPGRADING](UPGRADING.md#to-2230).

```yaml
nowo_task_board:
    task_questions:
        enabled: true
        recipient_resolver: App\TaskBoard\QuestionRecipients    # Question\TaskQuestionRecipientResolverInterface (optional)
        external_answers: App\TaskBoard\SignedAnswerLinks       # Question\TaskQuestionExternalAnswerInterface (optional)
        decision_publisher: App\TaskBoard\PublishToWiki         # Question\TaskQuestionDecisionPublisherInterface (optional)
        max_recipients: 20
        max_open_per_task: 20
        my_questions_per_page: 25
```

**A question** has a text (1 to 500 characters), an optional Markdown context (at most 20 000), no options or two to
four (label up to 120 characters, description up to 500, at most one *Recommended*), single or multiple choice, an
optional *Other* answer (always on for a question without options), one or more recipients and an optional due date
(today or later; a date, no time). Its state is **open**, then **answered** (a later answer **supersedes** the one in
force, and both are kept), or **withdrawn** with a reason (final; its answers stay readable). A due date never changes
the state: an open question past it shows *Overdue*.

**Who.** Through `TaskBoardResourceAccessChecker` (actions `ask_question`, `answer_question`, `withdraw_question`;
`getQuestionId()` names the question). View access is always needed. On the generic `TASK_ACCESS_CHECK` a listener may
only **refuse** a question action (`deny()`, which sticks): a `grant()` there is ignored, so a listener written before
2.23 that grants every action never widens who may ask, answer or withdraw (audit TE-M2). To widen a rule (a manager
answering on someone's behalf), listen to `TaskBoardEvents::TASK_QUESTION_ACCESS_CHECK` (the same
`TaskAccessCheckEvent`, question actions only): `grant()` allows, `deny()` refuses and sticks, no answer keeps the
default:

| Right | Default |
|---|---|
| Ask (`canAskQuestion()`) | the comment right: every viewer with `comments.readers_can_comment` (the default), else editors; never on an archived task |
| Answer (`canAnswerQuestion()`) | a viewer who answers for one of the question's recipients (`subjectIdsOf()`); never a withdrawn question |
| Withdraw (`canWithdrawQuestion()`) | its asker (by id) or a manager of the board (`canManageBoard()`) |
| Publish the decision (`canPublishDecision()`) | an editor of the task, on an answered question, when the publisher shows its button |

**Racing answers.** Every answer carries the question's `version` it was given (the form's hidden field, the API's
`version`). Two first answers race: the second one is refused (*Someone answered meanwhile*), nothing is overwritten.
To supersede an answer, send the version you read.

**Where.** The task page and drawer get a *Questions* section before the comments (anchor `#nowo-task-questions`)
with **Ask a question** (also next to the comment box and, with the context menus, in the card's and row's «⋮» and
right-click menu); each question card shows its options, the answer form for its recipients, the earlier answers and
*Withdraw* for its asker and the board's managers. Cards and list rows show *Waiting for answer* (one query per page),
the list filter has *Waiting for answer*, and **My open questions** (`routes.my_questions`, default
`/tools/task-board/questions`) lists, in two tabs, the open questions addressed to the viewer and the ones they asked,
on every board they may see (inside a tenant URL: that tenant's boards). Since 2.23.1 it denies by default under
tenancy: a tenant URL whose tenant does not resolve for the viewer answers 404, and outside a tenant URL only boards of
tenants the resolver opens to the viewer by key count; every row needs `canViewTask()` ([SECURITY](SECURITY.md)).
A dashboard includes the same list:

```twig
{{ include('@NowoTaskBoardBundle/manage/_my_questions.html.twig', {limit: 5}) }}   {# tab: 'asked' for the other list; an empty list is UiKit's `empty` (one sentence), on the page and in the component #}
```

**Badge.** Since 2.32.0 a menu badge counts the `to_answer` rows without reading them:
`TaskQuestionView::countToAnswer()` (or `Question\TaskQuestionCountsInterface`, its public alias) gives the same number
as `count(mine())` under the same rules, in a constant number of queries (no question read, no URL built). In Twig:

```twig
{% set to_answer = nowo_task_board_questions_enabled() ? nowo_task_board_my_questions_count() : 0 %}
{% if to_answer > 0 %}<span class="badge" aria-label="{{ to_answer }} questions to answer">{{ to_answer }}</span>{% endif %}
```

From a DDD host's menu (the signed-in viewer; register it only with `task_questions.enabled`):

```php
use Nowo\TaskBoardBundle\Question\TaskQuestionCountsInterface;

final readonly class QuestionsBadge
{
    public function __construct(private TaskQuestionCountsInterface $questions) {}

    public function count(): int { return $this->questions->countToAnswer(); }
}
```

Twig functions: `nowo_task_board_questions_enabled()`, `nowo_task_board_questions(task)`,
`nowo_task_board_open_questions(tasks)`, `nowo_task_board_my_questions(limit, tab)`,
`nowo_task_board_my_questions_count()` (since 2.32.0). Templates:
`manage/_task_questions_section.html.twig`, `manage/_task_question_card.html.twig`, `manage/my_questions.html.twig`
(`web_ui.templates.my_questions`), `manage/_my_questions.html.twig`.

**Never.** The task's status never changes: no column move, no completion, no archive, no revision bump. The bundle
sends no notification: the host listens to `TASK_QUESTION_ASKED`, `TASK_QUESTION_ANSWERED` and
`TASK_QUESTION_WITHDRAWN` (snapshots only, after the commit) for its notifications, reminders and chat notices. Questions
are never synced to a provider.

**Activity.** Asking, answering and withdrawing leave history rows (`question_asked`, `question_answered` with the
earlier answer as the old value, `question_withdrawn` with the reason; `context` `question:<id>`), immutable like every
history row.

**In process.** `Question\TaskQuestionManager` (public): `ask()`, `answer()`, `answerAsSubject()` (external, see below),
`withdraw()`, `publish()`, `detachUser()` and `forgetSubject()` (erasure). Each write checks everything before it
writes (`TaskQuestionRefusedException` with `reason` and `field`), then runs in one
transaction at the connection's current level (a savepoint inside yours or inside a transaction-doctrine write unit),
locks the question's row and compares its version (`TaskQuestionConflictException`:
read it again; a write unit never replays it). `Question\TaskQuestionQuery` (public): `forTask()`, `openCounts()`,
`answeredOnBoard($boardId, $since, $limit, $afterId)` — the answered questions of a board as
`TaskQuestionSnapshot`s (a *Decisions* view, an export), keyset-paginated, with no permission decision (the caller
decides). Since 3.17.0: `answeredOnBoards(list $boardIds, TaskQuestionDecisionFilter $filter, $limit, $afterId)` — the
same across several boards (pass only those the viewer may read), newest answer first, with filters (answer date from /
to, the task as `#123` / `PREFIX-123` or title text, the answerer's name) and `TaskQuestionDecisionSnapshot` rows (the
snapshot, the task's number label, the board's name); `openDueBetween($from, $to, $limit, $notRemindedAs)` — the open questions due
between two dates on live, not archived tasks and boards (with `$notRemindedAs`, a reminder kind, those not yet reminded of
it for their due date — reminders on only). `answerAsSubject()` (2.24+) records the answerer label you
pass (shown as *answered by* and matched by the decisions filter).

**Due reminders (since 3.17.0).** With `task_questions.reminders.enabled: true` (a new table: run a migration),
schedule `php bin/console nowo:task-board:questions:remind` (e.g. daily; `--before=1` days before the due date,
`--after=1` days after it, `--lookback=7` more days back for a missed run, `--limit=500`, `--dry-run`) and listen to
`TaskBoardEvents::QUESTION_DUE` (`TaskQuestionDueEvent`: `kind` `due_soon` / `overdue`, the `question` snapshot with its
recipients, `today`) to notify the recipients. Each question, kind and due date is announced at most once (two
overlapping runs included); a new due date reminds again; a listener failure is logged and not retried.

**External answers (signed links).** `answerUrl(TaskQuestionSnapshot, $subjectId): ?string` gives the link where an
external recipient (`TaskQuestionRecipientCandidate::$external`) answers; the card shows *Copy answer link* to the asker
and the board's managers and never stores or logs it. The host's page behind the link checks the signature, then calls
`TaskQuestionManager::answerAsSubject($questionId, $subjectId, $answererName, new TaskQuestionAnswerInput(...),
$version)`: the bundle checks only that the subject is one of the recipients and that the question is not withdrawn.
**Pass `$version`** — the question's `version` the page showed — as the client API requires it since 3.10.0 (audit
ZGD-L1): with it, an answer written after a newer one is `TaskQuestionConflictException` (read again), never a silent
replacement. Without it (`null`, kept for backward compatibility) only a still open question is answered: a question
already answered is refused with the conflict, so a page that lets the recipient change an answer must send the
version.

**Publish decision.** `targetLabel()` gives the button's label (null hides it), `publish()` writes the decision where the
host decides (a wiki page) and returns a `TaskQuestionPublication(url, label)`; the bundle calls it outside its own
transaction and then stores the link on the question (http / https only).

### Questions: Standard Symfony host

```php
use Nowo\TaskBoardBundle\Question\TaskQuestionRecipientCandidate;
use Nowo\TaskBoardBundle\Question\TaskQuestionRecipientResolverInterface;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardSnapshot;
use Nowo\TaskBoardBundle\ValueObject\TaskSnapshot;

final readonly class QuestionRecipients implements TaskQuestionRecipientResolverInterface
{
    public function __construct(private ProjectMembers $members, private ClientContacts $contacts) {}

    public function candidates(TaskSnapshot $task, TaskBoardSnapshot $board, object $asker): array
    {
        $people = [];
        foreach ($this->members->ofTenant($board->tenantKey) as $member) {       // one query
            $people[] = new TaskQuestionRecipientCandidate('user:' . $member->id, $member->name);
        }
        foreach ($this->contacts->ofTenant($board->tenantKey) as $contact) {
            $people[] = new TaskQuestionRecipientCandidate('contact:' . $contact->id, $contact->name, external: true);
        }

        return $people;
    }

    public function subjectIdsOf(object $user, ?string $tenantKey): array
    {
        return ['user:' . $user->getId()];
    }
}
```

The default, `DefaultTaskQuestionRecipientResolver`, offers the task's @mention candidates (`comments.mention_resolver`)
as `user:<id>`, without the asker. Ids are opaque to the bundle (1 to 191 characters, compared byte for byte); a bad id
from the resolver is dropped and logged, never stored.

### Questions: DDD / hexagonal host

The three ports take and return only values (`TaskSnapshot`, `TaskBoardSnapshot`, `TaskQuestionSnapshot`,
`TaskQuestionAnswerSnapshot`, `TaskQuestionRecipientCandidate`, `TaskQuestionPublication`) and your own user object, so
the adapters live in your infrastructure layer. With `database.mapping_type: xml` the tables come from
`Resources/config/doctrine-xml/question/`; with `database.user_reference: id` the asker, answerer and withdrawer are
user ids. Every question write goes through the bundle's private manager (the only mode since 3.0).

## Custom fields page (since 3.3.0)

A board's native custom fields (text, number, drop-down; since 2.19) are managed on its **Custom fields** page
(`/tools/task-board/board/{boardId}/fields`), linked from the board and list views for users the restructure policy lets
restructure the board (by default its manage right):

- the tenant's fields are listed (read-only there: they belong to every board) with the board's own;
- **Add field**: name, type and, for a drop-down, its options one per line (`Urgent #e03131` sets a colour);
- **Edit**: name and, for a drop-down, each option as a row (rename, recolour, remove — removing clears the tasks' values
  that held it) plus new options; the type stays;
- **Delete** opens an inline confirmation (no JavaScript needed) and removes the field and every value of it. A field
  that came from an import also stops being imported — no values, not even read-only — and is listed under *Deleted
  imported fields* until you choose *Import it again*; the next sync then reads every task again and brings the field
  and its values back. While a sync of the board runs, *Import it again* asks you to try again when it ends.

Every save carries the field's version: when someone else saved the field meanwhile, the page says so and nothing is
written (reload and save again). A field created by a ClickUp import shows *from ClickUp*; renaming it here is safe (a
re-import finds it by its origin). Values are edited on the task form and filtered in the list view as before.
`web_ui.custom_fields_page: false` removes the page and its action (a host with its own screens uses
`TaskCustomFieldManager` directly: pass `$expectedVersion` to `update()` / `delete()`).

## Personal-data export (since 3.4.0)

`PersonalData\TaskBoardPersonalDataExporterInterface::export($user)` returns one person's TaskBoard data for an access
or portability request (RGPD Art. 15 / 20), as plain arrays: `boards`, `tasks_created`, `task_memberships`, `comments`,
`documents`, `history`, `member_history`, `last_writes`, `custom_field_values`, `time_entries`, `questions`,
`recurrence`, `import_plans`, `sync_people` (every key always present). Ids, dates, roles and the names the person gave
(board name, task and document titles); never a body, a secret, a token or a connection reference. **The host
authorises the caller.**

- With nowo-tech/user-kit-bundle it is UserKit's `task_board` section (automatic; `personal_data.user_kit: false` to
  call it yourself).
- A DDD host calls the interface (a public service) from its own export.
- Parity with the erasure: each step of `TaskSyncPeopleReassigner::detachUser()` (`ERASURE_STEPS`) and
  `TaskRecurrenceManager::forgetAuthor()` has its section (`TaskBoardPersonalDataExporter::ERASURE_SECTIONS`); after
  them those sections are empty. `task_memberships` and `custom_field_values` are not erasure steps (the database removes
  the assignments with the user's row; values stay on the task).

## Forget this person (since 3.4.0)

With `sync.people_forget: true`, the People page of a linked board shows **Forget** on each remote person not forgotten
yet, behind a confirm dialog (Cancel first). It clears the person's name and e-mail
(`TaskSyncPeopleDirectoryService::anonymise()`; references and the mapping stay, views show a former person). Who may:
whoever manages the board's connection **and** is allowed by a listener of `TaskBoardEvents::SYNC_PERSON_FORGET_CHECK`:

```php
#[AsEventListener(event: TaskBoardEvents::SYNC_PERSON_FORGET_CHECK)]
public function onForgetCheck(SyncPersonForgetCheckEvent $event): void
{
    if ($this->isManagerOfTenant($event->actor, $event->tenantKey)) {
        $event->allow();
    }
}
```

Denied by default. The page asks once with `personId` null; the POST asks again with the person's id. Idempotent; the
log line and `SYNC_PERSON_ANONYMISED` carry ids only.

## Client API v1 (since 3.4.0)

A versioned client API for a first-party app (Beacon Desktop's Tasks module) at `<client_api.prefix>/v1`: see
[CLIENT-API](CLIENT-API.md).

Since 3.10.0 (Beacon Desktop BD-4):

- **Live updates.** Set `change_publisher` to a service implementing `Realtime\TaskBoardChangePublisherInterface`;
  it receives, after each request, command or message, the committed changes as `TaskBoardChange` (ids only). Publish
  them asynchronously on `/nowo-task-board/users/<public id>` of each person who may read the task now, and wire
  `client_api.realtime` (`TaskClientRealtimeInterface`) to hand the app a subscribe-only token for its own topic.

  ```php
  final class TaskChangePublisher implements TaskBoardChangePublisherInterface
  {
      public function __construct(private MessageBusInterface $bus) {}

      public function publish(array $changes): void
      {
          $this->bus->dispatch(new PublishTaskChanges(array_map(static fn (TaskBoardChange $c): array => $c->toArray(), $changes)));
      }
  }
  ```
- **Files.** Implement `TaskClientFileUrlResolverInterface::fileUrl()` on the `file_resolver` service: check the file
  belongs to the task and answer a signed `https://` URL valid at most 300 seconds.
- **Comments and questions** need nothing new (`task_questions.enabled` for questions).
- **Budgets per kind.** Implement `TaskApiKindRateLimiterInterface` on the rate limiter; a host route under the prefix
  names its kinds with the `TaskClientApiListener::ROUTE_BUDGET` default.

## Header search (since 2.25)

The bundle ships the parts a site-wide search box (a SearchKit palette, for instance) needs to find tasks and boards. They are
services a provider calls; they never answer HTTP themselves.

| Service | What it does |
| --- | --- |
| `Search\Header\TaskHeaderSearch::search(SearchViewer, string $text, int $limit)` | Tasks whose title or description holds every word of `$text`, or (since 2.26) that `$text` names by number, key or external id, on the boards the viewer may open |
| `Search\Header\BoardHeaderSearch::search(SearchViewer, string $text, int $limit)` | Boards whose name holds every word of `$text`, among the boards the viewer may open |
| `Search\Header\SearchBoardScope::boards(SearchViewer, string $group)` | The boards the viewer may open for a group (`tasks` or `boards`), used by both |
| `Search\Header\SearchViewers::forIdentifier(string $userIdentifier)` | The signed-in user as a `SearchViewer` when the identifier is theirs, else null |

Both searches answer `SearchHits`: at most `$limit` rows (1 to 50) of `SearchHit` (kind, id, title, URL of the task or board
page, a subtitle with the task's `#number`, board and tenant, a plain-text excerpt of the description, the last change), the number of visible
matches and whether the search is partial (a scan stopped at its bound, so there may be more visible matches than the
total; this holds for an empty result too). Every text is plain (control and format characters removed; script and style
contents, HTML tags, entities and Markdown marks stripped from excerpts); the search box escapes it.

How a search runs, and why it never hints at a hidden row:

1. `TaskBoardEvents::SEARCH_SCOPE` (`SearchScopeEvent`) lets the host narrow the scope, or deny it.
2. `BOARD_LIST_QUERY` overrides apply: when the host lists other boards on a tenant's index (`overrideList()`), only those
   boards of that tenant are searched (one event per searched tenant, or one without tenancy).
3. The boards of that scope that are not archived are read in batches (tenants, boards, exclusions, the host's lists and, for
   boards, the words of the name, all in SQL), the most recently changed first, until `search_kit.max_boards` visible boards
   are kept (configurable, default 200) or `search_kit.max_scanned_boards` are read (configurable, default 1000); a search
   that stops there is partial. The default rule (the viewer's own boards and their teams' boards; every board for
   `security.manage_roles`) filters in SQL when no `BOARD_ACCESS_CHECK` listener is registered, and otherwise only puts
   those boards first, so a listener's grant still counts. Keys are then compared exactly, with tenancy each board's tenant
   must resolve for the viewer, and each board passes the bundle's view check: creator, team, `security.manage_roles` when
   the viewer is the signed-in user, then `BOARD_ACCESS_CHECK`. The viewer's teams and roles are read once per search
   (`TaskBoardResourceAccessChecker::defaultBoardReach()`, `boardViewDecider()`).
4. For tasks, one query reads the matching tasks of those boards that are not archived, at most `search_kit.max_candidates`
   (configurable, default 100), newest change first. Each one then passes `TASK_ACCESS_CHECK` (`taskViewDecider()`): a deny
   hides it.
5. The rows are cut to the limit after these checks, and the total counts only rows that passed them. A refused scope, a
   denied board or a denied task looks exactly like no match: empty rows, no count.

Since 2.26 the text condition of a task search (`Search\Header\TaskTextMatch`) is:

- **Title words**: every word of the query (lower case, at most eight) must be in the title or, below, in the description.
- **Description words**: only words of at least `search_kit.description_min_length` characters (configurable, default 3)
  are matched in descriptions, so a one- or two-letter query never scans descriptions. With `search.fulltext` on MySQL /
  MariaDB (the FULLTEXT index of [UPGRADING](UPGRADING.md)), a description word of letters and digits at least
  `search.min_token_length` long uses that index (`MATCH … AGAINST ('+word*' IN BOOLEAN MODE)`); every other word, and
  every word on PostgreSQL and SQLite, is an escaped `LIKE`.
- **References**: a query of one token also finds, by exact match on bound parameters and within the same visible
  boards, the task it names by number (`#123` or `123`), by board key (`DEV-123`: the board's numbering prefix, typed in
  any case, and the number; needs `task_numbers.enabled`), or by an external id an import or a provider sync stored on
  the task (a task link with an import source, e.g. a ClickUp id). Number and key matches come first. An external id
  matches exactly on PostgreSQL and SQLite; on MySQL / MariaDB the column's collation decides: a `_ci` collation also
  matches another letter case, an `_ai_ci` one also ignores accents, and a PAD SPACE collation ignores trailing spaces.
  Either way only tasks of boards the viewer may open, that pass `TASK_ACCESS_CHECK`, are found.
- **Comment words** (since 3.25.0, Beacon spec 240, opt-in `search_kit.comments: true`): a word long enough for
  descriptions also matches the body of one of the task's comments that is not deleted — an escaped `LIKE`, or with
  `search.fulltext` and `search.comments` on MySQL / MariaDB the comments' FULLTEXT index. The comment is only a way to
  the task: the same tenants, boards, archive and trash filters and `TASK_ACCESS_CHECK` apply, so a comment never shows
  a task the viewer could not find by its title. A row whose title and description miss a query word gets
  `SearchHit::$commentId` and, as `$excerpt`, a plain-text cut of the newest comment that holds one of those missing
  words (one query for the shown rows, `TaskSearchExtras::commentMatches()`, and one more, bounded, for the rows still
  without one when a busy task fills the first read's `MAX_COMMENT_ROWS`; with `search.fulltext` on MySQL / MariaDB a
  description holds a word only at a word start, as the FULLTEXT match does); its URL ends with `#nowo-task-comment-<id>`. SearchKit shows it as
  "Comment: …".

Each task row also carries its column name (`SearchHit::$status`), whether it is done (`$done`) and the initials of its
assignees (`$assignees`, at most three, then `+n`). The task page shows a task's assignees to every viewer of the task,
so a row the viewer may see shows them too; only initials are given (a user label may be an e-mail address). They are
loaded once per search for the shown rows.

Words only ever reach `LIKE … ESCAPE '!'` with `!`, `%` and `_` escaped, or FULLTEXT as `+word*` of letters and digits. A search costs a
fixed number of queries whatever the number of boards or tasks (three for tasks plus one for the assignees of the shown rows, two for boards; one more per batch of boards
only when boards the viewer cannot open fill a batch). With `database.user_reference: id`, the assignee initials also cost one
host user-directory lookup per distinct assignee (memoised per unit of work); an assignee the directory does not know
shows as `#`. That budget does not count the host's tenant resolver and listeners;
the resolver is asked once per distinct tenant key and viewer within one request (`Search\Header\SearchTenants`), however
many boards and rows the tenant has. The services keep nothing between calls (FrankenPHP worker mode).

### Narrowing the scope: the search scope event

```php
use Nowo\TaskBoardBundle\Event\SearchScopeEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: TaskBoardEvents::SEARCH_SCOPE)]
final class TaskSearchScope
{
    public function __construct(private ProjectFeatures $features)
    {
    }

    public function __invoke(SearchScopeEvent $event): void
    {
        // The viewer's projects whose task feature is on: the only tenants searched.
        $event->onlyTenants($this->features->projectsWithTasks($event->getSubjectId()));
    }
}
```

| Method | Effect |
| --- | --- |
| `onlyTenants(list<string>)` | Only these tenant keys; a second call keeps the keys both name |
| `excludeTenants(list<string>)` | Leaves these tenants out |
| `onlyBoards(list<string>)` | Only these board ids; a second call keeps the ids both name |
| `excludeBoards(list<string>)` | Leaves these boards out |
| `deny()` | Nothing for this viewer |

The event can only narrow: nothing in it grants access, and every board and task found is still checked as above. It carries
the viewer (`getSubject()`, `getSubjectId()`), the group (`getGroup()`: `tasks` or `boards`), the scope id the search box sent
(`getScope()`: client input, never a permission) and, on a tenant page, the request's tenant key (`getRequestTenantKey()`).

- **With `tenancy.enabled`** and no `onlyTenants()` answer, only the current request's tenant is searched, and nothing outside a
  tenant page (deny by default). A tenant page whose slug does not resolve for the viewer finds nothing. A host whose search
  palette runs on SearchKit's own route (no tenant page) must add a listener that names the viewer's current tenant (for
  instance the organisation or project in the session); a list of every tenant the viewer belongs to makes the palette
  search across tenants.
- **Scopes of the search box.** The bundle applies its own: `board:<board id>` (one board, as `onlyBoards()`) and
  `tenant:<tenant key>` (one tenant, intersected with the tenants the listeners or the request allow: it never widens them,
  so `tenant:globex` on an `acme` page finds nothing). A host scope (a project chip, for instance) counts only when a listener
  narrows the event for it and calls `acceptScope()`; any other scope finds nothing.
- **Bounds.** An allow list longer than 500 entries keeps its first 500 (logged as a warning). An exclusion list longer than
  500 cannot be applied in one SQL list, so the search finds nothing (fail closed, logged as a warning). A search that
  stops at `max_boards` visible boards or `max_scanned_boards` read boards reports a partial result (logged as a warning).

### SearchKit groups: tasks and boards

With `nowo-tech/search-kit-bundle` installed (1.9 or later; suggested and tested ^1.11, which reports a bounded search as partial; PHP 8.3 or later; `composer require nowo-tech/search-kit-bundle`),
the bundle registers two SearchKit groups, built on SearchKit's `EntitySearchDefinition`:

| Group | Searches | Row |
| --- | --- | --- |
| `tasks` (`Bridge\SearchKit\TaskSearchDefinition`) | task title and description, number, key and external id (2.26) | the title; the number (`#12`, or `DEV-12` with a prefix), board and tenant, an excerpt of the description and the assignee initials in the subtitle; the column name, or "Done" (tone `success`), as the badge (2.26); a number or key match scores first (see below); the task page. Sensitive by default (`search_kit.tasks.sensitive`): SearchKit keeps it off while its recents keep titles in the browser without revalidation |
| `boards` (`Bridge\SearchKit\BoardSearchDefinition`) | board name | the name; the tenant and an excerpt of the description; the board page |

They follow the rules above. The viewer is the signed-in user whose identifier the query carries; any other identifier gets
nothing, so `searchFor()` finds nothing either. The tenant SearchKit sees is the key of the current tenant page, or `*`
elsewhere. Outside a tenant page, the tenants that are searched are the ones `SEARCH_SCOPE` allows. A tenant page whose slug
does not resolve for the viewer has no tenant, and SearchKit answers nothing. The feature gate is the access checker's
`canAccess()`. Boards are checked with `BOARD_ACCESS_CHECK` before the tasks are read. Each candidate task then passes
`TASK_ACCESS_CHECK`, and SearchKit's own `ITEM_VISIBILITY` event follows (subject types `task_board_task` and
`task_board_board`). Recents are revalidated by id (`t.id`, `b.id`, UUIDs only) when SearchKit's `recent.revalidate` is on.
There is no "see all" link, because no list page searches across boards by text. Everything the bundle
decides itself is filtered in SQL (the boards the viewer may open, archived tasks, the scope); a host's `TASK_ACCESS_CHECK`
veto runs in PHP on the candidates, so vetoed tasks still take slots of SearchKit's candidate window
(`search_kit.max_candidates`) and can make its total a lower bound. SearchKit computes the total within its
candidate window. With SearchKit 1.11 or later, a scope that stopped at `max_boards` / `max_scanned_boards` (or at the team
cap) marks the search partial (`SearchCandidateContext::markPartial()`), so the group's total is shown as inexact; with
1.9 or 1.10 its total counts only the boards that were read.

A task the query names exactly by number or key gets `TaskSearchDefinition::NUMBER_MATCH_SCORE` (10.0). That keeps it
first in its group, and also places it above every other group's rows in SearchKit's cross-group top results: an exact
reference is the best hit, by design. It stays above SearchKit's recency boost only while `recency_weight` is below
about 9 (the boost is at most `recency_weight`).

Options: [CONFIGURATION](CONFIGURATION.md#header-search-and-searchkit-groups-since-225).

## Translations

Domain: `NowoTaskBoardBundle`. Bundled locales: **en**, **es**, **de**, **fr**, **it**, **nl**, **pt**. Override in `translations/bundles/NowoTaskBoardBundle/` or `translations/NowoTaskBoardBundle.en.yaml`.

## Browser console

The bundle's script logs one line when it loads (`📦 [task-board] script loaded, build: 2026-11-23 14:05 UTC`) so a developer can tell which build a page runs. To silence it, set `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` before the script loads; nothing is printed then. The default is unchanged.
