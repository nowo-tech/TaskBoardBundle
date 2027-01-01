# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Table of contents

- [[Unreleased]](#unreleased)
- [[3.35.1] - 2027-01-01](#3351---2027-01-01)
- [[3.35.0] - 2026-12-31](#3350---2026-12-31)
- [[3.34.1] - 2026-12-30](#3341---2026-12-30)
- [[3.34.0] - 2026-12-29](#3340---2026-12-29)
- [[3.33.0] - 2026-12-28](#3330---2026-12-28)
- [[3.32.0] - 2026-12-27](#3320---2026-12-27)
- [[3.31.1] - 2026-12-27](#3311---2026-12-27)
- [[3.31.0] - 2026-12-27](#3310---2026-12-27)
- [[3.30.0] - 2026-12-27](#3300---2026-12-27)
- [[3.29.0] - 2026-12-27](#3290---2026-12-27)
- [[3.28.1] - 2026-12-27](#3281---2026-12-27)
- [[3.28.0] - 2026-12-27](#3280---2026-12-27)
- [[3.27.0] - 2026-12-25](#3270---2026-12-25)
- [[3.26.1] - 2026-12-25](#3261---2026-12-25)
- [[3.26.0] - 2026-12-25](#3260---2026-12-25)
- [[3.25.1] - 2026-12-25](#3251---2026-12-25)
- [[3.25.0] - 2026-12-25](#3250---2026-12-25)
- [[3.24.1] - 2026-12-21](#3241---2026-12-21)
- [[3.24.0] - 2026-12-19](#3240---2026-12-19)
- [[3.23.0] - 2026-12-18](#3230---2026-12-18)
- [[3.22.0] - 2026-12-16](#3220---2026-12-16)
- [[3.21.0] - 2026-12-16](#3210---2026-12-16)
- [[3.20.1] - 2026-12-16](#3201---2026-12-16)
- [[3.20.0] - 2026-12-15](#3200---2026-12-15)
- [[3.19.1] - 2026-12-14](#3191---2026-12-14)
- [[3.19.0] - 2026-12-13](#3190---2026-12-13)
- [[3.18.0] - 2026-12-13](#3180---2026-12-13)
- [[3.17.0] - 2026-12-03](#3170---2026-12-03)
- [[3.16.0] - 2026-12-02](#3160---2026-12-02)
- [[3.15.0] - 2026-12-02](#3150---2026-12-02)
- [[3.14.0] - 2026-12-02](#3140---2026-12-02)
- [[3.13.0] - 2026-12-02](#3130---2026-12-02)
- [[3.12.0] - 2026-12-01](#3120---2026-12-01)
- [[3.11.1] - 2026-12-01](#3111---2026-12-01)
- [[3.11.0] - 2026-12-01](#3110---2026-12-01)
- [[3.10.0] - 2026-12-01](#3100---2026-12-01)
- [[3.9.2] - 2026-12-01](#392---2026-12-01)
- [[3.9.1] - 2026-12-01](#391---2026-12-01)
- [[3.9.0] - 2026-12-01](#390---2026-12-01)
- [[3.8.1] - 2026-11-29](#381---2026-11-29)
- [[3.8.0] - 2026-11-28](#380---2026-11-28)
- [[3.7.0] - 2026-11-28](#370---2026-11-28)
- [[3.6.0] - 2026-11-27](#360---2026-11-27)
- [[3.5.0] - 2026-11-27](#350---2026-11-27)
- [[3.4.1] - 2026-11-27](#341---2026-11-27)
- [[3.4.0] - 2026-11-27](#340---2026-11-27)
- [[3.3.0] - 2026-11-26](#330---2026-11-26)
- [[3.2.0] - 2026-11-26](#320---2026-11-26)
- [[3.1.0] - 2026-11-25](#310---2026-11-25)
- [[3.0.0] - 2026-11-25](#300---2026-11-25)
- [[2.32.0] - 2026-11-23](#2320---2026-11-23)
- [[2.31.0] - 2026-11-23](#2310---2026-11-23)
- [[2.30.2] - 2026-11-22](#2302---2026-11-22)
- [[2.30.1] - 2026-11-22](#2301---2026-11-22)
- [[2.30.0] - 2026-11-22](#2300---2026-11-22)
- [[2.29.1] - 2026-11-21](#2291---2026-11-21)
- [[2.29.0] - 2026-11-21](#2290---2026-11-21)
- [[2.28.0] - 2026-11-21](#2280---2026-11-21)
- [[2.27.1] - 2026-11-21](#2271---2026-11-21)
- [[2.27.0] - 2026-11-20](#2270---2026-11-20)
- [[2.26.1] - 2026-11-20](#2261---2026-11-20)
- [[2.26.0] - 2026-11-20](#2260---2026-11-20)
- [[2.25.1] - 2026-11-20](#2251---2026-11-20)
- [[2.25.0] - 2026-11-19](#2250---2026-11-19)
- [[2.24.0] - 2026-11-19](#2240---2026-11-19)
- [[2.23.1] - 2026-11-19](#2231---2026-11-19)
- [[2.23.0] - 2026-11-19](#2230---2026-11-19)
- [[2.22.0] - 2026-11-18](#2220---2026-11-18)
- [[2.21.1] - 2026-11-17](#2211---2026-11-17)
- [[2.21.0] - 2026-11-17](#2210---2026-11-17)
- [[2.20.0] - 2026-11-15](#2200---2026-11-15)
- [[2.19.0] - 2026-11-15](#2190---2026-11-15)
- [[2.18.0] - 2026-11-14](#2180---2026-11-14)
- [[2.17.0] - 2026-11-14](#2170---2026-11-14)
- [[2.16.0] - 2026-11-13](#2160---2026-11-13)
- [[2.15.1] - 2026-11-13](#2151---2026-11-13)
- [[2.15.0] - 2026-11-13](#2150---2026-11-13)
- [[2.14.1] - 2026-11-12](#2141---2026-11-12)
- [[2.14.0] - 2026-11-12](#2140---2026-11-12)
- [[2.13.0] - 2026-11-12](#2130---2026-11-12)
- [[2.12.0] - 2026-11-12](#2120---2026-11-12)
- [[2.11.1] - 2026-11-12](#2111---2026-11-12)
- [[2.11.0] - 2026-11-10](#2110---2026-11-10)
- [[2.10.1] - 2026-11-10](#2101---2026-11-10)
- [[2.10.0] - 2026-11-10](#2100---2026-11-10)
- [[2.9.1] - 2026-11-09](#291---2026-11-09)
- [[2.9.0] - 2026-11-09](#290---2026-11-09)
- [[2.8.1] - 2026-11-09](#281---2026-11-09)
- [[2.8.0] - 2026-11-09](#280---2026-11-09)
- [[2.7.0] - 2026-11-09](#270---2026-11-09)
- [[2.6.0] - 2026-11-08](#260---2026-11-08)
- [[2.5.0] - 2026-11-08](#250---2026-11-08)
- [[2.4.0] - 2026-11-08](#240---2026-11-08)
- [[2.3.1] - 2026-11-08](#231---2026-11-08)
- [[2.3.0] - 2026-11-08](#230---2026-11-08)
- [[2.2.1] - 2026-11-08](#221---2026-11-08)
- [[2.2.0] - 2026-11-08](#220---2026-11-08)
- [[2.1.1] - 2026-11-07](#211---2026-11-07)
- [[2.1.0] - 2026-11-07](#210---2026-11-07)
- [[2.0.2] - 2026-11-07](#202---2026-11-07)
- [[2.0.1] - 2026-11-07](#201---2026-11-07)
- [[2.0.0] - 2026-11-07](#200---2026-11-07)
- [[1.30.0] - 2026-11-07](#1300---2026-11-07)
- [[1.29.0] - 2026-11-07](#1290---2026-11-07)
- [[1.28.0] - 2026-11-06](#1280---2026-11-06)
- [[1.27.0] - 2026-11-06](#1270---2026-11-06)
- [[1.26.3] - 2026-11-06](#1263---2026-11-06)
- [[1.26.2] - 2026-11-06](#1262---2026-11-06)
- [[1.26.1] - 2026-11-06](#1261---2026-11-06)
- [[1.26.0] - 2026-11-06](#1260---2026-11-06)
- [[1.25.2] - 2026-11-05](#1252---2026-11-05)
- [[1.25.1] - 2026-11-05](#1251---2026-11-05)
- [[1.25.0] - 2026-11-05](#1250---2026-11-05)
- [[1.24.0] - 2026-11-05](#1240---2026-11-05)
- [[1.23.2] - 2026-11-05](#1232---2026-11-05)
- [[1.23.1] - 2026-11-04](#1231---2026-11-04)
- [[1.23.0] - 2026-11-04](#1230---2026-11-04)
- [[1.22.2] - 2026-11-04](#1222---2026-11-04)
- [[1.22.1] - 2026-11-04](#1221---2026-11-04)
- [[1.22.0] - 2026-11-03](#1220---2026-11-03)
- [[1.21.0] - 2026-11-03](#1210---2026-11-03)
- [[1.20.1] - 2026-10-30](#1201---2026-10-30)
- [[1.20.0] - 2026-10-30](#1200---2026-10-30)
- [[1.19.1] - 2026-10-30](#1191---2026-10-30)
- [[1.19.0] - 2026-10-30](#1190---2026-10-30)
- [[1.18.1] - 2026-10-30](#1181---2026-10-30)
- [[1.18.0] - 2026-10-30](#1180---2026-10-30)
- [[1.17.1] - 2026-10-30](#1171---2026-10-30)
- [[1.17.0] - 2026-10-30](#1170---2026-10-30)
- [[1.16.1] - 2026-10-29](#1161---2026-10-29)
- [[1.16.0] - 2026-10-29](#1160---2026-10-29)
- [[1.15.0] - 2026-10-29](#1150---2026-10-29)
- [[1.14.1] - 2026-10-29](#1141---2026-10-29)
- [[1.14.0] - 2026-10-28](#1140---2026-10-28)
- [[1.13.1] - 2026-10-28](#1131---2026-10-28)
- [[1.13.0] - 2026-10-28](#1130---2026-10-28)
- [[1.12.0] - 2026-10-28](#1120---2026-10-28)
- [[1.11.1] - 2026-10-28](#1111---2026-10-28)
- [[1.11.0] - 2026-10-28](#1110---2026-10-28)
- [[1.10.1] - 2026-10-28](#1101---2026-10-28)
- [[1.10.0] - 2026-10-28](#1100---2026-10-28)
- [[1.9.0] - 2026-10-26](#190---2026-10-26)
- [[1.8.4] - 2026-10-25](#184---2026-10-25)
- [[1.8.3] - 2026-10-24](#183---2026-10-24)
- [[1.8.2] - 2026-10-21](#182---2026-10-21)
- [[1.8.1] - 2026-10-18](#181---2026-10-18)
- [[1.8.0] - 2026-10-13](#180---2026-10-13)
- [[1.7.2] - 2026-10-13](#172---2026-10-13)
- [[1.7.1] - 2026-10-13](#171---2026-10-13)
- [[1.7.0] - 2026-10-13](#170---2026-10-13)
- [[1.6.0] - 2026-10-13](#160---2026-10-13)
- [[1.5.8] - 2026-10-09](#158---2026-10-09)
- [[1.5.7] - 2026-09-27](#157---2026-09-27)
- [[1.5.6] - 2026-09-25](#156---2026-09-25)
- [[1.5.5] - 2026-08-24](#155---2026-08-24)
- [[1.5.4] - 2026-08-19](#154---2026-08-19)
- [[1.5.3] - 2026-08-19](#153---2026-08-19)
- [[1.5.2] - 2026-08-18](#152---2026-08-18)
- [[1.5.1] - 2026-08-07](#151---2026-08-07)
- [[1.5.0] - 2026-08-04](#150---2026-08-04)
- [[1.4.0] - 2026-08-03](#140---2026-08-03)
- [[1.3.1] - 2026-07-30](#131---2026-07-30)
- [[1.3.0] - 2026-07-30](#130---2026-07-30)
- [[1.2.4] - 2026-07-29](#124---2026-07-29)
- [[1.2.3] - 2026-07-16](#123---2026-07-16)
- [[1.2.2] - 2026-07-13](#122---2026-07-13)
- [[1.2.1] - 2026-07-08](#121---2026-07-08)
- [[1.2.0] - 2026-07-07](#120---2026-07-07)
- [[1.1.1] - 2026-07-07](#111---2026-07-07)
- [[1.1.0] - 2026-07-06](#110---2026-07-06)
- [[1.0.1] - 2026-07-06](#101---2026-07-06)
- [[1.0.0] - 2026-07-06](#100---2026-07-06)

## [Unreleased]

## [3.35.1] - 2027-01-01

### Fixed (import and sync, after 3.35.0)

- **The numbers of a running import move while a page is being read.** The step (tasks, files and comments, deletions,
  details, tracked time), the tasks done and the time of the last advance are written every 4 s at most, by one statement
  of their own after the page's transaction, on the connection page, the plan page and the board strip. Without a total from
  the provider the bar has no value and the text says "N tasks so far".
- **The pages of a running import follow it without a reload**: a pause, a resume, a failure and the end bring their own
  notices and buttons (JSON key `state`; the region `data-nowo-task-sync-region` is replaced by the page's own HTML, the
  focus and the boxes you ticked stay, one polite announcement). The notice of a wait goes when the plan is resumed. Between two slices a plan
  reads *Importing*, and *Resume* is offered when it waits for a reason or when the next slice is two minutes late.
- **A run that a limit of the host stopped (`refused`) is no longer shown as running.** The connection page and the strip
  say why, *Refresh* is available and goes on where it stopped, and the run can be cancelled. See
  [UPGRADING](UPGRADING.md#to-3351).
- **A run with a time budget reads its pending details to the end**, slice after slice, instead of leaving them for the next
  sync (`sync.backlog.enabled`). The pages say "Tasks imported; completing details (N pending)", with the time left at the
  pace the run measured. The board counts as synced, and its tracked time is read, before those slices. Task details and time
  in status both advance in each slice. A slice that makes no progress ends the run; rows waiting for a retry do not hold it.
  Without a time budget a run ends as before. Progress is what is kept, not the requests made: a run that keeps nothing new
  ends after a few slices with *Still pending*.
- **A task with more comment threads than `sync.comments.max_reply_calls_per_run`**: the threads of the comments that one read
  brings (`sync.max_comments_per_task`) are now all read, over several reads. The budget goes first to the threads with replies
  not kept here, and each read goes on where the last one stopped; before, each sync read the same threads again. Replies to
  older comments than those may still stay unread until the task changes.
- **"Still pending" says why**: how many rows wait for a retry and when it is, how many are unavailable and the reason, and
  what to turn on in ClickUp. "The next runs continue" is said only of rows a run will read (new warning
  `backlog_unavailable` for the others).
- **ClickUp's bulk time in status**: a request that cannot be used is told apart (`unexpected_status`,
  `unreadable_answer`, `nothing_asked_for`) and logged with the HTTP status and the shape of the answer, never an id or a
  value; the run then asks one task (and a second one when the first is not found), and if that works reads the rest task by task within its budget. The diagnostic run
  tries the bulk request too (`status_history_bulk`). Rows given up on with `invalid_response` are read on the first sync.
- **The import wizard**: a board with its source's name shows it once; the Lists step keeps the exact ticks after an error
  and when you come back, and a ticked space or folder shows what it already includes; the preview says "at least N tasks"
  when the provider gives no count, and its texts agree in number.
- **Notices without configuration names**: the capped board, list and comments, and the subtask level, say what the person
  can do.
- **The task page reads the provider data of its comments in one query**, with the comments they answer (it was one or two
  per comment).
- A custom field value is always written with the field of the board the task is on.
- **The tables of the connection and import pages are read whole on a phone and at a 200% zoom**: *Still pending*, the sync
  history, what the last run imported, the verification, the people, the import list and the wizard's tables. Where a table has
  less than 40rem each row is a card of labelled cells (UiKit's `cards` table); a wider one scrolls inside its named,
  focusable region.
- **A refresh on a host with a worker says that it is queued and is followed**: the connection page no longer shows the notice
  of the run before, asks for itself until the run starts, and goes on with its progress without a reload. After 15 minutes
  without a worker it shows the latest run again.
- **A run that failed or was stopped says so** on the board strip and badge, the connection page and the progress JSON (new key
  `outcome`), live and after a reload: why, when it is known (for whoever manages the connection), and what to do. Details left
  to read are said on the strip, the badge and in the JSON; the connection page has them in *Still pending*. The bar is full only
  after a run that ended well. An import that ended early says which boards it stopped at and which it did not start, and a
  board that failed no longer says that its import continues.
- **The provider's limit is a wait wherever a run meets it.** At its first request (the list's total, or its name when a sync links
  the board) the run failed and the seconds to wait were lost; in an import, a limit while linking a board failed that board, and
  one while reading the people left the People step without them. The run now answers `rate_limited` with its wait, and the import
  waits and goes on. Without a worker, an open page goes on with the run once the wait is over, but not with the run of an
  import, which is the import's. A limit met by an adapter of the host that asks its provider for the import scope waits too. The texts of a limit that nothing
  retries say to try again in a few minutes.
- **A refresh the worker refuses before it starts says why** on the connection page and in the history (the connection is gone, its
  user may no longer manage it), instead of *queued* for 15 minutes.
- **A run goes on as it was started, whoever asks for its next slice**: *Add new only* and tracked time are kept with it. Before, a
  page or a *Refresh* that went on with the run of an import updated tasks that import had to leave alone. An import with *Update
  changed* ends an unfinished *Add new only* run and starts its own.
- **The changes an *Add new only* import skips are no longer lost**: the next sync that updates reads them, once,
  within the page limit of a run (`sync.max_pages_per_run`; past it the next syncs go on, and the report says when some may stay unread). See
  [UPGRADING](UPGRADING.md#to-3351) for boards imported that way before.
- **The board strip and badge no longer say *running* for a run that failed and can be resumed**: they give the reason, and *Refresh*
  is available, as on the connection page.
- **An import that starts again counts from zero** on its page, in its JSON and in the events: a board it did not reach kept the
  numbers of the import before.
- The page of a queued refresh accepts a clock up to 10 seconds ahead on another server.
- **An import counts once**: the sentence of the plan page and its table are the same numbers, also between two pages (before,
  "0 tasks created" above a table with 24). The progress JSON has `created`, `updated` and `skipped` per item.

## [3.35.0] - 2026-12-31

### Added

- **Views of boards with many tasks** (TB-VIEWS-ALL-TASKS), `board.views.query: auto` (default;
  `legacy` keeps 3.34). Measured with 510 and 650 tasks, queries per page: List 13 → 13 (3.34: 512), Gantt 10 → 10 (3.34:
  1008), task page 21 → 21.
  - The logged time of the List, Gantt and task page subtasks is one `SUM(minutes) … GROUP BY task_id` query
    (`TaskTimeTotalsInterface`); the Gantt links one query (`TaskDependencyLinksInterface`).
  - The task page and panel read the task's family with one recursive query and the board order as ids
    (`TaskPageTreeInterface`): no load of the whole board. The steps, their totals and the subtask counters cover the
    tasks the person may read, as in 3.34.1; the board's tasks are loaded only when a TASK_ACCESS_CHECK listener without
    `security.access_batch` has to be asked about each one, or for a person who may not open the board.
  - The Gantt day grid is a CSS background of each row, not one cell per day and task (200 tasks × 21 days: 4 200
    elements fewer).
  - Remote pickers (`board.views.pickers`): the Add task parent and the Add dependency task are searched as the user types
    (UiKit combobox) on `nowo_task_board_task_choices` (`/api/taskboard/v1/board/{boardId}/task-choices`): session user,
    GET, deny by default (the board in the user's scope; parents the user may edit, dependencies the user may view; at
    most 20), `Cache-Control: private, no-store`, `nosniff`. The posted pick is checked again; without JavaScript the
    typed text is resolved when one task alone has it as its number (with the board's own prefix) or its whole title.
  - A host's own `TaskRepositoryInterface` (alias or decorator) keeps the 3.34 queries and lists, unless it implements the
    new read ports.
  - The List's rows use the shared task menu (`board.cards.menu: shared`): one template per page, filled when it opens.
  - `board.views.list.progressive` (off by default): each List group draws `first_batch` rows, the rest in batches.
  - `security.access_batch`: a `TaskBoardAccessBatchInterface` (`canViewMany`, `canEditMany`) decides the page's tasks in
    one call (menus, pickers, the other tasks a task page names, and the parents, subtasks and dependencies of a page of
    the Task API); the BOARD_ACCESS_CHECK view verdict is kept for the request (request attributes, dropped after a flush and
    on a new token, neither kept nor used while a transaction is open on a connection of DoctrineBundle; worker-mode safe).
- **`board.description_placement: none`** (TB-DESC-NONE): the board pages print no description, text or Markdown, on any
  view, and the board page leaves the script of *Show more* out. `header` (default) and `content` are unchanged; the boards
  index and the edit form keep the description. `nowo_task_board_description(board, true)`: the new optional argument
  gives a text description its line breaks as `<br>`; without it the output is as before.

### Fixed

- **`security.allow_unauthenticated` takes a literal value.** It chooses the access checker and the resource scoping while
  the container is built, so the value of an environment variable (`%env(bool:NAME)%`) was not taken into account. The build
  now stops with a message that names the option. A literal, or a `%parameter%` that holds a literal, works as before. See
  [UPGRADING](UPGRADING.md#to-3350).
- **A task moved to a board of another tenant takes only the custom field values the new board has**: a value of a shared
  field goes to the field of the same name and type (the board's own first, then its tenant's; a drop-down value to the
  option of the same name), else it is dropped with a row in the task's history, which names the field, not the value.
  A move inside one tenant is as before. The lists, search, exports and the Task API read the values of the fields of the
  task's board only (`TaskCustomFieldManager::valuesOf()`, `hasValues()`, `filter()`).
- **The activity names the custom field a row is about** (*changed the field “Stage”*, in the 7 languages; before, *changed
  a custom field*), from the row itself, and says when a move to another board did not keep the value. A row without a name
  reads as before.
- **The task page's @mention candidates were one query per task of the board**: `DefaultTaskMentionCandidatesResolver`
  reads the board's members in one query when the tasks are not loaded.
- **The task and column ⋮ menus open in the top layer** (TB-ROW-MENU-TOP-LAYER): the menu of the
  List's last rows was cut at the group card (only *Open* and half of *Edit* showed) and sat over the tags column.
  `manage/_task_menu.html.twig`, `_column_menu.html.twig` and the shared board menu (`_task_menu_shared.html.twig`) pass
  `popover: true` to UiKit's `menu` partial instead of `popover: false`: the panel is a native `[popover]` in the browser
  top layer, placed by UiKit's `popover` runtime (one of its default scripts) under the ⋮ (above it without room), never
  clipped by the table scroller or a card, nor taller than the larger of the two rooms (`--nowo-task-menu-room`, set
  when it opens): in a low window it scrolls inside. Each menu has its own panel id (`nowo-task-menu-<task id>-…`,
  `nowo-task-column-menu-<column id>`; a shared-menu copy gets `nowo-task-menu-<task id>`). This holds whatever
  `nowo_ui_kit.theme.popover_menus` says (also `false`), as the board's manage actions already did; a host that removed
  UiKit's `popover` script still gets the browser's own popover, unplaced. The shared submenus, the context menus, the
  menu keyboard and the CSS (`.nowo-task-menu > .nowo-ui-popover`) are unchanged; a menu built on demand opens its panel
  (`openPopoverPanel()`), and *Rename* / *Hide / collapse* of a column menu close it (`closeMenuOf()`). Markup change for
  host CSS or tests: the toggle is a `<button popovertarget>` (`[data-nowo-ui-popover-trigger]`), not a `<summary>`, and
  the root a `<div data-nowo-ui-popover-menu>`, not a `<details>`. UiKit 2.95.0 places an open panel again when it
  grows (a submenu unfolds); with an older UiKit the panel keeps the place it opened in.
- **List view: the task title keeps a readable width** (TB-LIST-TITLE-WIDTH). Beside many tags or a side panel the title
  column shrank to one word per line. The title box is now at least `--nowo-task-list-title-min-width` (16rem) wide and
  its link takes two lines at most (the whole title in its `title`, on keyboard focus and on the task page). Below 56rem
  of the group's own width the *Tags* column gives way, below 40rem *People* too; the rest scrolls inside the card.
  `--nowo-task-list-tags-narrow` and `--nowo-task-list-people-narrow`, set to `table-cell`, keep them. This replaces the
  rule that hid every column from the fourth one in windows up to 640px, the ⋮ menu included. The columns have classes
  (`nowo-task-list__title-col`, `__people-col`, `__due-col`, `__priority-col`, `__tags-col`), the totals row a cell of its
  own for each column that can hide, so a total stays under its column. A host copy of `_list_row_cells.html.twig`
  without the classes keeps every column.
- **List view: the hover of a group header follows the card's rounded corners** (TB-LIST-GROUP-HOVER-RADIUS).
  `.nowo-task-list__group-header` rounds its top corners to the card's inner radius
  (`calc(var(--nowo-task-radius, var(--nowo-ui-radius)) - 1px)`), and a collapsed group its bottom corners too (was
  `inherit`, the outer radius); the `:focus-visible` outline follows the same curve. The group still does not clip, so
  the rows' ⋮ menus stay whole.

## [3.34.1] - 2026-12-30

Planned as **3.34.1**. No schema change, no configuration change.

### Fixed

- The task page and panel (the previous / next and subtask steps, the parents above the title, the subtask tree with its
  counters and time, the Dependencies section with its Add and Remove actions, and the activity), the *Move to another
  board* and *Duplicate* previews and the AuditKit timeline source apply the view decision of every related task, the
  same way as the Task API. A host application that hides no board or task sees no difference, except that the activity
  shows the current title of a related task.
- The activity rows that name another task store its id in `context`: `<relation> task:<id>` (`dependency_added`,
  `dependency_removed`) and `task:<new parent> from:<previous parent>` (`parent`). Rows written before are shown as
  UPGRADING, To 3.34.1, describes.
- The add task dialog indents a parent choice under the choices the person may read.
- A refused dependency is told as a cycle only to a person who may read every task of it; else the task page answers
  *Choose another task of this board.* The Task API keeps its one answer (`LINK_001`).
- Task API v2: `parent` is null for a parent the token may not open, and such a parent's id is an unknown one on update.
- The Gantt draws a dependency only between two tasks of the chart.

### Added

- `Security\TaskRelationAccess` (which related tasks a person may read), the Twig function
  `nowo_task_board_task_relations(task)` and the template variables `taskRelations` and `taskAncestors`.
- `TaskNavigator::navigate()` takes `$visible`, the tasks to step through; `InvalidTaskDependencyException::REASON_INVALID`.
- `TaskMovePlan::$unnamedDependencies`: the move also removes a dependency whose task the person may not read; the
  preview says so in one line.
- Translations `task_board.history.other_task` and `task_board.copy.dependency_removed_unnamed`, in the 7 languages.

## [3.34.0] - 2026-12-29

TB-BOARD-ALL-TASKS, the board-card performance amendment and the member e-mail privacy decision (Beacon 2026-12-28),
planned as **3.34.0**.

### Added

- `board.cards` options: `query` (`auto` | `legacy`, default `auto`), `max` (default 5000, 1-20000), `model` (`auto` |
  `view` | `entity`, default `auto`), `menu` (`auto` | `inline` | `shared`, default `auto`), `progressive` (default
  `false`), `first_batch` (50), `batch_size` (100), `prefetch` (`visible` | `eager`). Top-level `member_card_directory`
  (service id, default `null`).
- The board page shows **every top-level card** up to `board.cards.max` (it was bounded by `board.max_tasks`, 500). The
  list, Gantt and task pages keep `board.max_tasks`. Past `cards.max` the notice reads "Showing N of M cards".
- Read-model cards (`board.cards.model: view`, what `auto` resolves to unless a card template is overridden): the board
  reads the cards as scalar rows (`View\BoardCardView`, `View\BoardCardMemberView`), the people of their first three
  members through `Member\MemberCardDirectoryInterface` (`Member\MemberCard`: id, display name, avatar URL; never an
  e-mail or credential column; default `Member\DoctrineMemberCardDirectory`), and the subtask counters with one recursive
  CTE (`Repository\SubtaskCountsInterface`, `Repository\DoctrineSubtaskCounts`). No `Task`, `TaskMember` or user entity
  is hydrated, and the description is not read. The card HTML is the same as the entity path (golden test).
- `Repository\BoardCardRepositoryInterface` (`findBoardCards`, `findFirstCardsPerColumn`, `findColumnCards`,
  `countCardsByColumn`), implemented by `DoctrineOrmTaskRepository`; `Service\BoardCardsLoader`; DTOs `BoardCards`,
  `BoardCardScope`, `BoardCardCursor` (opaque keyset token: position, created at, id).
- Route `nowo_task_board_board_column_cards` (`/tools/task-board/board/{boardId}/column/{columnId}/cards?after=…`): the
  next cards of a column, a page without JavaScript (`templates.board_column_cards`), the fragment
  `manage/_board_column_cards.html.twig` with `X-Nowo-Task-Board-Cards: 1` (headers `X-Nowo-Task-Board-Next`,
  `X-Nowo-Task-Board-Total`). Always `private, no-store`.
- With `board.cards.progressive: true`, the board's script loads each column's next cards in batches
  (`nowo-task-board-column-cards`). With `prefetch: visible` it loads when the column's end nears the viewport (or the
  end of the column's own scroller with `board.fit_viewport`); with `eager` it loads right away, at most 2 requests at a
  time per board and at low fetch priority; a collapsed column waits until it is expanded. Cards already on the page are
  skipped, a failed batch shows "Try again", requests are aborted when the page leaves, auto-loading stops after
  `board.cards.max`, and `aria-busy` is set on the list while loading. "Show N more" is a real link without JavaScript.
- Events `nowo-task-board-column-cards:loaded` {columnId, loaded, total, complete},
  `nowo-task-board-column-cards:failed` {columnId}, and `nowo-task-board:cards-complete` on the board once every
  progressive column is complete (`data-nowo-task-board-cards-complete="true"`).
- `board.cards.menu: shared`: the board page prints the task menu entries once in `<template id="nowo-task-menu-items">`
  and each card only its toggle (`manage/_task_menu_toggle.html.twig`, `data-nowo-task-menu-flags`); task-board.js
  builds the card's menu on the first pointer, focus, key (Enter, Space, ArrowDown, Shift+F10, ContextMenu), click,
  right-click or long press, then reuses it. A 50-card board page goes from 244.9 KB to 124.0 KB.
- `data-nowo-task-board-move-url-template` on the board element (`__TASK__` = the card's `data-task-id`); cards carry
  `id="nowo-task-card-<id>"`.
- Indexes `task_board_tasks_board_live_order_idx (board_id, archived_at, trashed_at, position, created_at, id)` and
  `task_board_tasks_column_live_order_idx (column_id, archived_at, trashed_at, position, created_at, id)`; with
  `trash.enabled: false` the same names without `trashed_at`. And (Q3: PostgreSQL 16 EXPLAIN showed a Sort for a column's
  next cards), on PostgreSQL only, the partial index `task_board_tasks_column_live_order_pg_idx (column_id, position,
  created_at, id) WHERE ((archived_at IS NULL) AND (trashed_at IS NULL))` (`WHERE (archived_at IS NULL)` without the
  trash); MySQL, MariaDB and SQLite do not get it. The exact DDL per platform is in UPGRADING.
- `TaskCriteria::withoutDescription()` and `TaskView::$descriptionLoaded` (trailing constructor argument, default `true`).
- Privacy: `Support\MemberLabelPrivacy` (`isEmailShaped()`, `orNull()`), the one rule for names stored as e-mails before
  3.34.
- Twig functions `nowo_task_board_task_path_template(key)` and `nowo_task_board_task_path_template_refused(key)`: a task
  route's path with `__TASK__` as its `taskId`, or null / true when the route's requirement refuses the placeholder.
- Privacy: `UserLabel::display()` (display name, full name, a username without "@", else `#id`), `options()`,
  `unique()`, `choiceLabel()`; Twig filter `nowo_task_board_safe_label` (masks a name stored as an e-mail before 3.34 as
  the user's current name, else "Unnamed member") and function `nowo_task_board_own_email()`.
- Console command `nowo:task-board:redact-member-emails [--dry-run] [--batch=500] [--after=<target>@<id>]`: rewrites
  stored e-mail names at rest (activity, comments, answers, time entries incl. `voided_by_name`, …). Idempotent and
  resumable; no locking read before a write.
- CSS: `.nowo-task-column__more`, `.nowo-task-column__load-error` (tokens `--nowo-task-column-more-margin`, `-padding`,
  `-color`, `-font-size`, `-hover-bg`) and an optional `--nowo-task-card-content-visibility` (default `visible`).
- Translations (7 locales): `task_board.board.column_more`, `column_loading`, `column_load_failed`, `column_load_retry`,
  `cards_capped`, `column_cards_title`, `column_cards_next`, `task_board.task.unnamed_member`.
- Dev: a PHPStan rule forbids `UserLabel::of()` in the Entity, Twig, Api, ClientApi, View, Form and Controller layers.

### Changed

- **Privacy (owner decision 2026-12-28): a member's e-mail is shown only to that member.** Every label shown to someone
  else uses `UserLabel::display()`: pickers, calendar filter, multi-board and workload labels, creator filter,
  copy/move dialogs, sync People views, @mention candidates, header search initials, activity member values and every
  stored author/creator/answerer/time name. Pickers show the name only; people with the same name read "Ana",
  "Ana (#2)". `member_label` shows the display name, the full name, the viewer's own e-mail (to that viewer only), else
  "Unnamed member". The one exception: the remote provider person's e-mail on the sync People mapping page, for board
  managers.
- Task API: `email` is set only on the viewer's own profile and `null` for everyone else (team members, creator,
  assignees, watchers, task members, comment users); the key is kept.
- `TaskBoardQueryInterface::findTasks()` and `findTasksByIds()` read scalar rows: no task or board entity is hydrated
  and the board description is not read. The `TaskView` output is unchanged.
- Creating a task from the board (quick add or Add task) redirects to `…#nowo-task-card-<id>`; in progressive mode the
  columns load until that card is on the page, then scroll it into view.
- A drop on the board posts `placement=end` (plus `position` for older servers): the card goes to the real end of the
  column, also when the column has not finished loading. Cards no longer print `data-move-url` (a host card that prints
  it is still honoured).
- `TaskAccessCheckEvent`, `TaskBoardResourceAccessChecker`, `TaskCommentPolicy`, `TaskVoteView`, `TaskMenuBuilder`,
  `TaskMenu`, `TaskMenuContext`, `TaskRecurrenceView` and the Twig `taskNumber` / `repeats` accept a `BoardCardView`
  as well as a `Task`. With a view, `TaskAccessCheckEvent::getTaskSnapshot()` has `externalId` `null`.
- @mentions still match an "@e-mail" typed in the text (API clients); the stored mention label is the name.
- A name stored as an e-mail before 3.34 (creator, author, asker, answerer, withdrawer, history actor) and a member
  history value stored as an e-mail are `null` in the host port / event snapshots (`TaskSnapshot`, `TaskBoardSnapshot`,
  `TaskCommentSnapshot`, `TaskChangeSnapshot`, `TaskQuestionSnapshot`, `TaskQuestionAnswerSnapshot`), in the AuditKit
  timeline (`actor_name`, `member_added` / `member_removed` `from` / `to`) and in the API's `asked_by.name`,
  `answered_by.name` and `withdrawn.by.name`; the person's id stays (audit ZRO-L2).
- `TaskTimeEntrySnapshotPurger::forgetUserName()` also takes the user object: it then clears both the 3.34 name and the
  label stored before 3.34 (the e-mail of a user without a name) in time entries and the task history (audit ZRO-L5).

### Deprecated

- `BoardCardView::getDescription()` always returns `null` and triggers a deprecation (cards never read the
  description); read the task instead.

### Fixed

- A move whose position is past the end of the column is clamped before it is written (a drop "at the end" sends
  `PHP_INT_MAX`, out of range for the integer column on PostgreSQL / MySQL / MariaDB when a sibling's save flushed it).
- Cards a column adds after the page load can be dragged (drag listeners attach per card target).
- Symfony 8.1+: the write-channel listener passes the replaced controller's attributes as a flat list in declaration
  order (`getAttributes('*')`, audit ZRO-v2-L2), no longer the deprecated array grouped by class; 7.4 / 8.0 keep the
  grouped array.
- The partial live-order index no longer shows up in every schema diff (audit ZRO-M1): DBAL compares the `WHERE` text,
  so its predicate is now mapped as PostgreSQL reports it back, and the index is mapped on PostgreSQL only (MySQL /
  MariaDB dropped and re-added it, SQLite rebuilt the table, on every `doctrine:schema:update` / `make:migration`).
- A forged column-cards cursor with a position outside the 32-bit range or a year below 1000 (or above 9999) is a 400,
  no longer a database error (a 500 on PostgreSQL) (audit ZRO-L1).
- A host whose `task_move` route has a `taskId` requirement that refuses `__TASK__` no longer gets a 500 on the board:
  the board prints no move URL template and every card carries its own `data-move-url` (audit ZRO-L3).
- `model: view` names the people on the cards by the user's getters when `user_class` maps neither `displayName` nor
  `fullName` (a computed name), as `model: entity` does; before it showed them as unnamed (audit ZRO-L4).
- `board.cards.model` / `menu: auto` are resolved again when a host adds or removes a card template override (the
  files are container resources).
- `board.cards.menu: auto` falls back to `inline` when the host's `task`, `task_duplicate` or `task_move_board` route
  refuses `__TASK__` as its `taskId` (a requirement; an exception with `strict_requirements: true`, an empty path with
  `false`), instead of a 500 from the shared menu (audit ZRO-v-L2).
- A "left out of the copy" history row stored before 3.34 with the person's e-mail is masked on the task page (its own
  line: the name and the role badge), `null` in the AuditKit timeline and in `TaskChangeSnapshot`, and cleared by
  `nowo:task-board:redact-member-emails` (audit ZRO-v-L1).
- MySQL 9.x (`innodb_native_foreign_keys=OFF`): every foreign key is checked again (audit ZRO-v2-M1). MySQL skips the
  check when the first index led by the key's column is composite and the row has NULL in a later column of it:
  `task_board_tasks.column_id` (the new live-order index: a task could point to a deleted column) and, since 3.3.0,
  `task_board_custom_fields.board_id` (the unique index with `source_ref`). The column's foreign-key index is named
  `task_board_tasks_column_idx` and listed first; `uniq_task_board_custom_fields_source` is `(source_ref, board_id)`.
  See UPGRADING (orphan check, DDL). Tests: every foreign key with a row refuses a missing parent on the DB matrix, every
  mapping group's first foreign-key index has no nullable later column, and a writer that waits past the "unmatched
  columns" cleaner's commit is refused.

## [3.33.0] - 2026-12-28

TB-HEADER-FORM and TB-COLUMN-DIALOG (Beacon 2026-12-28). Every new option defaults to the 3.32 output.

### Added

- `web_ui.add_task.layout` (`classic` | `grouped`, default `classic`): the Add task form in rows (Title; Column |
  Priority; Parent; Description; Start | Due | Estimate; Tags; Colour), DOM reordered, one column below a `36rem` form
  (container query). `web_ui.add_task.description_rows` (2-20, default `null`): the description's height (textarea `rows`,
  Tiptap `min_height` of rows × 1.5em). `TaskFormType` option `description_rows`. Every field wrapper of the form names its
  field (`data-nowo-task-field`).
- `board.add_column_display` (`icon` | `icon_text`, default `icon`): *Add column* as a column-wide slot whose visible text
  is its accessible name; tokens `--nowo-task-add-column-width`, `-min-height`, `-border`, `-radius`.
- `board.description_lines` (1-6, default 3) and `board.description_placement` (`header` | `content`, default `header`):
  the board description's fold, and a text description under the header (also with `templates.page_header: false`);
  `data-nowo-task-board-description-format`, token `--nowo-task-board-description-max-width`.
- A clamped column name gets its full text as a tooltip while it is cut (`data-nowo-task-clamp-title`, ResizeObserver).
  Column header and empty-column tokens (`--nowo-task-column-header-gap`, `-header-margin`, `-title-size`,
  `-title-line-height`, `-title-letter-spacing`, `-empty-margin`, `-empty-padding`, `-empty-font-size`, `-empty-border`,
  `-empty-radius`, `-list-min-height`, `-empty-list-min-height`), defaults the 3.32 values.
- An empty `nowo_task_board_manage_actions` block at the start of `nowo_ui_content` on the board, list, Gantt and
  calendar pages; `nowo_task_board_manage_actions()` documented as stable public API.
- `task_new` fills the title from `?taskTitle=` without a template too (first line, at most 255 characters).
- Translation `task_board.quick_add.requires_fields` (7 locales).
- Documented UiKit 2.93's `card_primary_action: never` (no `nowo-task-board-new-card`; no TaskBoard option, no constraint
  bump).

### Changed

- With `column_transition_requirements` set, the quick add of a column whose create requires fields opens the Add task
  dialog with its first line (the other lines stay in the box) instead of posting; its post (no JavaScript) answers `303`
  to the full Add task form instead of a flash. Columns without requirements are unchanged.
- The task column field reads *Column* (was *Column ID*) in the 7 locales.
- The Edit column title and the pencil's name quote the column name (`Edit column “To do”`).

### Fixed

- The page of a dialog without JavaScript is laid out like the dialog (body gap, footer last and right-aligned, Cancel a
  link back); tokens `--nowo-task-dialog-gap`, `--nowo-task-dialog-actions-gap`, `--nowo-task-dialog-page-gap`,
  `--nowo-task-dialog-page-footer-border`.
- Edit column dialog: no scrollbar (the delete help was 14rem tall in UiKit's column flexbox form; `flex: none`), the
  hidden delete form stays hidden, *People only* has a visible label, *Delete column* and its help sit together in the
  footer as an outline danger secondary (`nowo-task-btn--danger-outline`, test ids `nowo-task-column-delete`,
  `nowo-task-column-delete-button`), and the custom colour is a round swatch marked when picked (also in the column
  dialogs, which had no `custom` target).
- The two `.nowo-task-column__empty` rules are one (same computed result).

## [3.32.0] - 2026-12-27

### Added

- **Multi-board label facet** (Beacon spec 326 B). New port `MultiBoardLabelFacetInterface` (extends
  `MultiBoardTaskHierarchyInterface`) with `labelFacet($viewer, $filter, $contains, $limit)`, returning
  `MultiBoardLabelFacet` (`labels`, `partial`, `scanned`): `partial` is true when the label scan stopped at
  `multi_board.scan_max_rows` with more matching tasks left, or when `$limit` cut the list. Same queries as
  `labels()`, which keeps its output and now returns `labelFacet()->labels`. The bundle's `MultiBoardTaskList`
  implements it.
- **Sub-task counts in a flat multi-board page.** `page()` without `topLevelOnly` fills `MultiBoardTaskRow::$subtaskCount`
  with one grouped query per page (live sub-tasks on the boards of the list only). New
  `MultiBoardTaskRow::$hierarchyFilled`, true when the counts were computed (flat and tree pages, `children()`), false
  in the export.

### Changed

- **Task API: field definitions at the board's read level.** `GET /v2/list/{id}/field`
  (`TaskApiReadOperations::allBoardFields()`) asks the same level as `GET /v2/list/{id}` (*My tasks* and up; *Read*
  before). The board must still be within reach (404 otherwise), and the answer holds field definitions only: the
  native fields of the board's tenant and of that board, then those a provider sync defined on it, never a task's
  value. *My tasks* tokens now receive the field definitions of every board they can view, including every option
  name of native and synced dropdown/labels fields, even fields none of their own tasks carry; hosts handing *My tasks*
  tokens to guests should take that into account.

### Deprecated

- `TaskApiReadOperations::boardFields()`: use `allBoardFields()` (its `synced` list). Its level is unchanged.
- **Sync backlog: bulk status history probe.** When both halves of a refused chunk are refused, the task asked alone in
  each half is drawn at random instead of being the first one, so a retried chunk does not always ask the same tasks.

## [3.31.1] - 2026-12-27

### Fixed

- **Sync backlog: rows without a cursor.** A `replies` or `checklist_items` row read again and queued again now counts a
  `no_progress` attempt only when the revisit moved nothing (no reply request, no subtask created, no file bytes); a
  revisit that made progress keeps the row pending without an attempt.
- **Sync backlog: bulk status history probe.** When both halves of a refused chunk are refused, the first task of each
  half is asked alone; the feature is considered off only when both are refused. A refused probe is that task, and the
  rest of its half is asked again, so one refused task no longer marks the whole chunk unavailable.
- **Sync backlog: slices with no time left.** When the slice's time budget is already spent before the drain and rows
  are due, the run pauses with `drainPending` in its cursor (`SyncCursor::$drainPending`, new last constructor
  argument); the next slice drains first, with its own time, and does not scan for deletions again.

## [3.31.0] - 2026-12-27

### Added

- **ClickUp read port (ClickUp complete import, hooks beyond tasks).** New public service `ClickUpReadInterface`
  (`Sync\Provider\ClickUp\Read`, implemented by `ClickUpReader`; registered with `sync.providers.clickup.enabled`):
  `get(TenantRef $tenant, string $connectionRef, string $version, string $path, array $query = []): ClickUpReadResult`
  and `pages(…, ?string $cursor = null, int $maxPages = 10): iterable<ClickUpReadResult>` (at most 100 pages; v3 follows
  `next_cursor` / `cursor`, v2 the `page` number). GET only, on the connection of the tenant (never another tenant's,
  never the token), through the sync's HTTP client and the token's shared request budget (`clickup:<ref>`). The path is
  relative to `https://api.clickup.com/api/v2/` or `…/v3/` and checked segment by segment (no absolute URL, host,
  `.`/`..`, encoded characters, query or fragment); query values are scalars or lists of scalars; credentials ClickUp
  does not take (`basic`, `key_token`) are refused. A v3 `400` on the first page (no `cursor`) is `unavailable:<kind>`
  (the feature is off for the workspace) and that workspace and kind is not asked again for a day (PSR-6, keyed by an
  HMAC of the connection reference, workspace, kind and generation); a `400` with a cursor is `failed:invalid_response`.
  A first-page `400` caused by a bad id or parameter flags that workspace and kind the same way: validate ids, read
  `providerCode`, or call `forget()`. `forget(string $connectionRef)` drops a connection's flags (called on link and
  unlink). `pages()` stops on a page equal
  to the previous one. `429` waits inline up to the client's limit, else `rate_limited` with the wait. Results:
  `ClickUpReadResult` (`status` `ClickUpReadStatus`, `data`, `nextCursor`, `kind`, `retryAfterSeconds`, `reason`,
  `providerCode` — ClickUp's bounded `ECODE` of a `400`, never the body —, `code()`), `ClickUpApiVersion`.
- **Sync backlog (ClickUp P1, opt-in `sync.backlog`).** With `sync.backlog.enabled`, what a run's budgets leave unread
  is kept in the new table `task_board_sync_backlog` and every run (incremental included, never a dry run) drains it,
  oldest first, within `sync.backlog.max_items_per_run` units (a task revisited, or one time-in-status request). The
  per-run caps become budgets, not totals (Q-CK-4). Live kinds: `detail` (`sync.watchers.max_detail_calls_per_run`),
  `attachments_detail` (files a list row leaves out), `comments` (older comments past `sync.max_comments_per_task`, from
  a `start:start_id` cursor), `replies` (`sync.comments.max_reply_calls_per_run`), `checklist_items`
  (`sync.checklists.max_items_per_run`), `status_history` (`sync.status_history.max_calls_per_run`; with ClickUp, 100
  tasks per request through `GET task/bulk_time_in_status/task_ids`) and `time_fallback` (the member fallback goes on
  from the task after the last one read). Registered for later minors, never written yet: `estimates_v3`, `points_v3`,
  `group_watchers_v3`, `comment_files_v3`, `rich_overflow`, `field_overflow`. A provider error counts an attempt
  (`max_attempts`, then unavailable for a day); a refusal (`400`, `403`, `404`) is unavailable at once; a rate limit
  stops the drain (`backlog_rate_limited`), any other error ends it with `backlog_failed` (never the run). The drain
  heartbeats the run every 10 units and stops at the slice's time budget; a task whose rows all wait for a budget the run
  already spent is skipped, and one deferred again with the same cursor and remote date counts an attempt
  (`no_progress`). One deadline covers the whole slice (pages, drain, time phase). Bulk status history settles only the
  tasks the answer holds (`not_answered` counts an attempt) and narrows a refused chunk down by halves (one task asked
  alone tells a refused request from refused tasks; at most 2·⌈log2 n⌉ + 4 requests and the deadline, the tasks not
  reached count an attempt, `narrow_stopped`). `sync.max_comments_per_task` is a total: threads past it are reported
  (`comments_capped`, stat `comments.replies_capped`), never deferred. Checklist subtasks past the run's budget wait
  without spending a unit. A queued need written again for the same remote date keeps its
  attempts and back-off. While rows remain the run warns `backlog_pending` and the connection page
  shows **Still pending** (per kind: count, unavailable rows, oldest item, estimated minutes at the token's rate), and
  the completeness rows of those kinds read `still_pending`, never imported. The `PENDING_*` bits are kept. Rows hold
  remote ids and cursors only, hang off `connection_id` (cascade) and go with the unlink. See
  [sync](sync.md#backlog-since-3310).
- **Raw archive port (ClickUp P5, optional).** New `SyncRawArchiveInterface` (`archive(SyncRawArchiveItem)`,
  `forgetConnection(string $connectionId)`), `NullSyncRawArchive` by default; set `sync.raw_archive.service` to a host
  service (Beacon: StorageKit context `taskboard_sync_archive`). A task description over the description limit and a
  comment body over 5000 bytes go whole to it (`SyncRawArchiveKind::TaskDescription` / `CommentBody`; `rich_segments`,
  `field_value` and `audit_log` reserved, audit logs off — Q-CK-11), at most `sync.raw_archive.max_bytes`; a failure is
  logged (class only) and counted (`archive.failed`), never breaking the run. Unlink and a forgotten person
  (`SYNC_PERSON_ANONYMISED`) call `forgetConnection()` for each connection concerned: per directory and permanent (other
  people's payloads of those connections go too).
- `ProviderBadRequestException` (a `400`, still `invalid_response`, with the bounded `providerCode`), `BulkStatusHistoryProviderInterface`,
  `RemoteTask::$rawDescription`, `RemoteComment::$rawBody`, `ReplyBudget::$from` / `$next`.

## [3.30.0] - 2026-12-27

### Added

- **Client API: `descriptionSource` in the task detail (Beacon Desktop spec 318 FR-005, Q-DS-1..6).** Every answer that
  carries a TaskDetail (`GET tasks/{id}`, `PATCH tasks/{id}`, the move, member and checklist writes, `POST tasks`) has
  the key `descriptionSource`: the stored Markdown exactly as saved (`""` without a description), only when the call
  has the write level (`task-board:write`) and `canEditTask()` allows it (the rule of `permissions.canEdit`), else
  `null`. A stored text longer than a `PATCH` accepts (`TaskClientInput::DESCRIPTION_MAX`, only possible for text
  saved by another channel) is `null` too. No normalisation or reference resolution; the detail's `revision` still
  guards the edit (a stale `If-Match` is `409 conflict`). `GET me` announces it (`features.descriptionSource: true`).
  Never on cards or lists; `description` (tokens/1) is unchanged. Why the raw source is acceptable for editors:
  [SECURITY](SECURITY.md#client-api-descriptionsource-since-3300).
- **Multi-board tree: `childrenPage()` (audit ZQP-L2).** `MultiBoardTaskHierarchyInterface::childrenPage()` returns
  `MultiBoardTaskChildren` (`rows`, `capped`): `children()` with a flag that says when the 500-row or the 5000-path cap
  cut the sub-tasks, or when the label scan stopped (`scan_max_rows`, or more than 1000 label matches; audit ZQV-L2).
  `children()` is unchanged (it returns `childrenPage()->rows`).
- **`routes.my_questions.host_path` (Beacon D-20261226-14).** The path of the host-level *My open questions* route only
  (the route prefix still applies); tenant copies keep the path built from `routes.my_questions.path`. Default `null`:
  nothing moves.

### Fixed

- **Multi-board tree: a match too deep sets `partial` (audit ZQP-L1).** A matching task more than
  `min(max_subtask_depth ?? 7, 10)` levels under its top-level task cannot bring that task back; the page now says so
  with `partial: true` (it was counted in `matchCount` silently). A task caught in a legacy parent cycle sets it too.
- **Multi-board tree on SQLite with many boards (audit ZQP-L3).** The tree queries no longer bind the board list once
  per ancestor level: an ancestor is on the boards of the list when it is on its child's board or on one of the boards
  that hold a cross-board parent (read once per tree call, one extra query). With few such boards, 2000 boards at
  depth 10 stay well under SQLite's 32766 parameters (6015 instead of 30 003). The cross-board list is still bound once
  per level, so a scope where nearly every board holds a cross-board parent binds about 33 000 at 2000 boards and depth
  10: on SQLite keep `multi_board.max_boards` at most 1500 when many boards hold cross-board parents. Same rows, counts
  and visibility rules (an unreadable, archived or trashed parent is never followed or named).

## [3.29.0] - 2026-12-27

### Added

- **Task hierarchy in the multi-board list (Beacon spec 326 §1).** New port `MultiBoardTaskHierarchyInterface`
  (extends `MultiBoardTaskListInterface`; the bundle's `MultiBoardTaskList` implements it): `page()` with
  `MultiBoardTaskFilter::$topLevelOnly` (`withTopLevelOnly()`) lists top-level tasks and brings the parent of a matching
  sub-task as a context row (`MultiBoardTaskRow::$matches = false`), `children()` opens the tree one level at a time (at
  most 500 rows) and `labels()` returns the tags of the readable boards (for an autocomplete). New row fields
  `subtaskCount`, `subtaskMatchCount`, `matchingChildIds` (at most 100), `columnType` and `columnColor`;
  `MultiBoardTaskPage::$matchCount` (matches at any level); `MultiBoardBoard::$numberPrefix`; `ColumnTypes::ofValues()`.
  New filter `number` and sorts `column_type` and `assignee` (the bundle's page sorts by assignee from the Assignees
  header; `column_type` is accepted from the URL). The search `q` also finds `<PREFIX>-<n>` among the boards of the list. A fixed number of queries per page
  (portable DQL, no recursive CTE); no schema change. See [USAGE](USAGE.md#task-hierarchy-since-329).

### Fixed

- **Multi-board rows: `parentId`.** `parentId` now follows the same visibility rules as the rows of the list: it is null
  when the parent is archived, trashed or outside the boards the list reads.

### Changed

- **`MultiBoardTaskFilter` copies are named.** `withoutBoard()` / `withoutAssignee()` and the internal copies pass every
  field by name, so the new fields (`topLevelOnly`, `number`) are never dropped; the new fields come last in the
  constructor. Internal: `DoctrineMultiBoardTaskQuery::columnNames()` became `columns()`.

## [3.28.1] - 2026-12-27

### Fixed

- **Sync diagnostics, `redacted` mode.** Every key of a custom field other than those that describe it (`id`, `name`,
  `type`, `type_config`…) now goes through the value allow-list, including `value_richtext`, which kept its first 40
  characters. A custom field value is kept only as its `type` allows: a date as epoch milliseconds or ISO 8601, a
  number, currency, rating or progress as a number, a drop-down or labels as option ids, a checkbox as a boolean; any
  other type (phone, e-mail, URL, text…) is `<value>`, so a 13-digit phone number is no longer kept as a date. Without
  a type a string is `<value>`. A role or type under a person is kept only as one lower-case word.

## [3.28.0] - 2026-12-27

### Added

- **Sync diagnostics (ClickUp P0, opt-in `sync.diagnostics`).** A manager may start a diagnostic run of a linked board
  from the connection page or with `nowo:task-board:sync --diagnose`: a few read-only provider calls under the board's
  sync lock (containers, the first page of tasks, details, comments and replies, status history, people, the last 7
  days of tracked time, custom fields), nothing imported; the lock's heartbeat is kept between the calls. Each answer
  is kept as a shape (key paths of lower snake case keys, and types; mode `redacted` also keeps values cut to 40
  characters, never ids, tokens (also pasted into a text), secrets, e-mails, people (their ids included) or custom
  field values other than numbers, dates and option ids), at most
  `samples_per_kind` per kind and 64 KiB each, for `ttl_days`; a connection keeps only its latest run. The new
  "Verification" panel shows the checks V1–V13 (seen, absent, not sampled), a JSON download and "Delete samples".
  New table `task_board_sync_captures` (only when enabled), routes `board_connection_diagnose`,
  `board_connection_diagnostics` and `board_connection_diagnostics_delete`, `ResponseCaptureInterface` and an optional
  `capture` on `ProviderCredential`. The samples go with the connection, with a person forgotten from its directory,
  with "Delete samples" and after `ttl_days`. See [SECURITY.md](SECURITY.md#sync-diagnostics-3280).

### Fixed

- **ClickUp's completeness report no longer lists `time_spent` as imported.** No value of it was stored; it now reads
  "not supported".
- **After a refused save the task panel shows the task as stored (audit ZQC-v2 nit).** A save from the panel whose
  required value someone changed meanwhile (or any other refusal) was rolled back, but the panel answered with the
  values of that save. The bundle's Doctrine task repository now reads the task again (new optional
  `Repository\ReloadableTaskRepositoryInterface`; a host repository without it keeps the old behaviour).

### Changed

- **Import wizard nits (audit ZQA).** A posted `opened` / `path` list is split at most as many times as ids are looked
  at (`explode` limit); the Tree step's 422 test names the error by its id; the list-tag baseline rule is
  `Sync\ListTagBaseline` (internal), tested without reflection.

## [3.27.0] - 2026-12-25

### Added

- **Required fields of a column transition (Beacon minor B).** A host names the fields a move into a column needs with
  the new SPI `Transition\ColumnTransitionRequirementsInterface::requiredFieldsFor(ColumnTransition)` (config
  `column_transition_requirements: <service id>`, default none): the reason (`TransitionField::reason()`) and native
  custom fields of the board (`TransitionField::customField($id)`). The caller sends them with the write
  (`Transition\TransitionInput`: the reason and field id => value); the reason is stored as a task comment by the actor
  through the comment pipeline (plain text, mentions, the same visibility as any comment, never raw HTML) and given on
  `TASK_STATUS_CHANGED` (new `TaskStatusChangedEvent::$reason`); the values are written as `setField()` writes them, in
  the same transaction. A field the board does not show (another board's, another tenant's) is never asked for nor
  named, also when a host policy returns `ColumnTransitionDecision::fieldsRequired()` itself. Asked on every move,
  status change and create (not on a retag).
- **Decided again under the write's locks.** The policy and the requirements are asked before anything changes and
  again inside the write's transaction, once the column's row is locked (`ColumnTransition::$locked`), with the column's
  task count as committed (`ColumnTransition::$toTaskCount`), so a work-in-progress limit decides on the committed column;
  the task's stored values are read again under row locks by primary key. A create locks the column's row first and then
  counts and positions with plain reads (no locking read on the range its INSERT writes into, the MySQL/MariaDB rule);
  the subtask create with `max_subtask_depth` follows the same plan (Q-B-8).
- **New decisions.** `ColumnTransitionDecision::fieldsRequired($fields, $message)` (`STATUS_FIELDS_REQUIRED`, with
  `$fields`) and `ColumnTransitionDecision::wipLimit($message, $limit)` (`WIP_LIMIT`, optional `$limit`);
  `ColumnTransitionRefusedException::missingFields()` / `isWipLimit()`.
- **Task API.** 422 `STATUS_FIELDS_REQUIRED` with `fields` (`kind`, `id`, `name`, `type`); a `transition` object on
  `POST /v2/list/{id}/task`, `PUT /v2/task/{id}` and each bulk item (`{"reason", "custom_fields": [{"id", "value"}]}`);
  `GET /v2/task/{task_id}/status/{status_id}/requirements` (`{required, missing, allowed, ECODE}`, the access of a status
  change, 404 out of reach).
- **Client API.** `422 fields_required` (`code`, `message`, `fields`, a dropdown's `options` inline) and `409 wip_limit`
  (`code`, `message`, `limit`); `transition` on `POST tasks` and `POST tasks/{id}/move`
  (`{"reason", "customFields": {"<id>": value}}`); `GET tasks/{id}/move-requirements?columnId=` (the move's scope and
  access, 404 out of reach).
- **Board UI.** The "Move task" form (`nowo_task_board_task_transition`, `routes.task_transition`,
  `GET|POST /tools/task-board/task/{taskId}/transition?columnId=&position=`): the remote dialog the drag opens (it now
  answers 422 with `fields` and `dialogUrl`) and the same form as a page without JavaScript, where the column buttons and
  the card menu go. CSRF token `task_board_task_transition`; a refused post (or a field required meanwhile) shows the form
  again with 422 and every value entered; afterwards the board, a URL built from the route. The add task dialog asks for
  the start column's fields (`TaskFormType` options `transition_reason` and `required_custom_fields`), answers a refused
  post with 422 in place, and `task_new` has a page without JavaScript. Duplicate and Repeat open in the task's remote
  dialog (Q-B-9). 7 locales.
- **Port for DDD hosts.** `Transition\TaskTransitionRequirementsInterface` (`requiredFieldsFor()`,
  `requiredFieldsForCreate()`, `moveTask(UserRef, taskId, columnId, position, TransitionInput, ?expectedRevision)`),
  implemented by `Service\TaskTransitionRequirements` with the access of `TaskCommandsInterface`.
- **MariaDB 11.4** in `make test-with-db` (as the CI's mariadb job), and real two-connection tests on MySQL, MariaDB and
  PostgreSQL: two moves or two creates into a column at its limit less one end with one write and one 409 `WIP_LIMIT`;
  a field required (or emptied) by another connection between the pre-check and the lock refuses with 422 and writes
  nothing.

### Changed

- **`WIP_LIMIT` is 409, no longer 403** (Task API; client API `409 wip_limit` instead of `403 transition_refused`),
  also for a policy's `refuse('WIP_LIMIT', …)`. The board's drag keeps 409 for every refusal but required fields (422).
- **A column transition policy is asked twice per write** (before the locks and under them). A policy must stay
  stateless; one with side effects runs them twice.
- `task_new` answers a request that is not a remote dialog with its page (it redirected to the board); `task_create`
  answers a refused dialog post with 422 and the form (it flashed and redirected; the quick add still does).

### Security

- **A transition writes only what it requires (audit ZQC M1).** `transition.custom_fields` (Task API),
  `transition.customFields` (client API) and `TransitionInput` take only the fields the column's transition requires
  (the requirements, or the fields the host's policy names), each with a value, at most 100: another field id, an
  empty value (a clear) or values sent without a status change are 400 `INPUT_002` / `invalid_field` and nothing is
  written. Before, a *My tasks* token (which may not edit fields) could set or clear any field of the board through it.
- **The column's committed count inside a caller's unit (audit ZQC M2).** `TaskCommandsInterface::createTask()`, Duplicate
  and a recurring task's occurrence lock the columns their tasks enter as their transaction's first statement, and
  `TaskManager::create()` inside an open transaction locks its column before it reads anything: the work-in-progress
  count and the position are read as committed on MySQL / MariaDB (REPEATABLE READ) too.

### Fixed

- The add task dialog, Duplicate and the edit form say why a column refused them (a value the field does not take, a
  field a copy cannot fill, the host's policy), and the edit form's column change takes the required values of its own
  custom field rows (only those the person changed or that are still empty, each written only while the stored value
  is still the one the form showed), so the person's other edits are not lost (audit ZQC L1, L3). A client API move
  within the task's own column that carries `transition` is `400 invalid_field`, as on the Task API. A policy's `fieldsRequired()` that
  names nothing the board shows is a plain refusal (`STATUS_REFUSED`), never a 422 with nothing to fill; the fields
  only the policy names are asked for by the "Move task" form and the requirement reads; a blank value is blank with
  Unicode white space alike before and under the locks.

## [3.26.1] - 2026-12-25

### Fixed

- **A tree level opened in place no longer comes back as "not found" when many levels are open (audit ZPY-v2 L1).**
  The fragment request now sends the level's ancestors (`path`, top first); those among the opened levels are read
  first, so the read budget is never spent on other opened levels before the level asked for is known. Ids outside
  `opened` are ignored. Before, the plain page fallback opened the level, so nothing was lost.
- **Past 20 open levels a ticked box is no longer dropped without notice (audit ZPY-v2 L2).** A level with a ticked box
  is never closed to make room. When every level that could go holds a tick, the level asked for is not opened and the
  Lists step answers 422 with "Up to 20 levels can be open at once…" next to the tree, every tick kept
  (`task_board.import_plan.tree.too_many_open`, 7 locales). The script does the same check and lets the page say it.
- **The list-tag upgrade rule compares the list tag by value (audit ZPY-v2 N1).** Whether a tags baseline predates the
  list tag no longer depends on the list tag being the last of the task's tags.

## [3.26.0] - 2026-12-25

### Added

- **Import-plan wizard UX (TaskBoard 3.27 contract, owner Q-W-1..15).** The guided import (`import_plan.html.twig`)
  gets one shell: a stepper of the eight steps (UiKit `steps`; the page shown is `aria-current="step"`, the steps before
  it link back while the plan is a draft, the next step says what opens it; on a narrow container a disclosure
  "Step 3 of 8 · Lists"), the title "Import from ClickUp" with the workspace and source under it, and a sticky footer
  on every step (Back on the left, the primary on the right; UiKit `form_actions`). The page passes
  `nowo_ui_chrome: 'compact'` so a host layout may fold its own header.
- **Every option says what it does.** Each radio, checkbox and select of the wizard has a one- or two-sentence
  description under its label, linked with `aria-describedby`; the risky ones (delete unused columns, the *Update*
  re-import mode) use the warning tone. Keys `task_board.import_plan.<area>.<option>_help` in the 7 locales; a host
  translation overrides any of them (`option.timeEntries_help` is meant to be overridden by a host that keeps time
  elsewhere). Two host slots ship empty and render only when a host fills them: `people.match_rule_help` and
  `connect.storage_help`. The Statuses and Fields steps get a short legend of their choices.
- **The Lists tree opens in place.** The tree has its own block (`nowo-task-plan-tree__*`): a chevron button per space
  or folder (`aria-expanded`, a 44 px target), the checkbox, the name and a type badge. With script, opening a level
  posts the same form with `fragment=level` and only that level comes back (HTML fragment, `Cache-Control: no-store`,
  `nosniff`); without script the page comes back with the level open, as before. "Select all" / "Select none" and a
  live summary ("Selected: 1 folder, 2 lists"). The fragment answers 404 for an unknown level or a plan that is not the
  user's, 403 without the CSRF token and 422 with a message when the provider cannot be read.
- **"Lists become tags" (Q-IU-6).** A per-folder or single-board plan with a folder or space source offers it on the
  Boards step (on by default): each task gets `list:<list name>`. The choice is stored on the connection and wins over
  the global `sync.list_as_tag` for that sync; per-list plans and list sources keep the global flag.
- **One board, one simple form.** A single-board plan's Boards step is a short form (the board's name, or an existing
  board) instead of a one-row table. Connect shows each connection as a card (with its connection date when the host
  gives `ConnectionChoice::$connectedAt`); a workspace that is the only one is shown chosen, with a *Change* link.
- **Field types by name (Q-C-8).** The Fields step shows "Text", "Drop-down", "Linked tasks"… (`fields.type.<type>`,
  14 keys) instead of the provider's raw type; an unknown type keeps the raw value.
- **The run page tells whether to stay (Q-C-4).** With the inline runner (it advances only while the page polls) the
  page says "Keep this page open"; with a worker it keeps "You can leave this page".

### Fixed

- **The list tag was dropped on update (F4).** A task's `list:<name>` tag is now part of every update, so a provider tag
  change no longer removes it. A task written before (its tags baseline has no list tag) keeps its own tags on the
  first such update: the result is its tags plus the provider's, with no conflict note (a provider tag equal to the
  list tag is not taken for an old baseline).
- **Closing a tree level no longer breaks the save (audit ZPY M2).** A level opened in place and closed again stays
  among the read levels, so its ticks are saved. A tree fragment is swapped in only when it carries
  `X-Nowo-Task-Plan-Fragment: level` (an expired session's login page falls back to the plain submit), reads only the
  levels above the one opened, and the newest opened level is kept past 20. The order of the opened levels no longer
  matters (a space closed and opened again stays before its folders), and past 20 the level that goes is never the
  space or folder above a kept one: first a closed one with nothing ticked, then the oldest (audit ZPY-v).
- **Errors of the Lists step are shown in place (F5).** "Tick exactly one…", "Tick at least one…" and "Too many…" are
  shown in the tree (422, the ticks kept) instead of a flash message after a redirect.
- **A plan's choices hold for the board's later runs (Q-C-2).** The plan's *Checklists* and *Tracked time* choices are
  stored on the connection; a later board Refresh or People save honours *no checklists* (tracked time still comes in
  plan runs only).
- **"Attachments" off also skips inline pictures (Q-C-3).** Pictures inside descriptions and comments are no longer
  copied when the plan (or the connection) imports no attachments; a picture copied before is still reused, any other
  shows as "[image not copied]" (never the provider's link).
- **The People save of a plan's board no longer starts an import (Q-C-5).** While the board belongs to an active import
  plan, saving its People page only saves the mapping; the plan imports the board (Resume on the plan's page).

## [3.25.1] - 2026-12-25

### Fixed

- **The import plan and connection container trees no longer inherit the tree-fold toggle size.** Both provider browsers
  shared the `nowo-task-tree__*` classes with the tree-fold of the list and gantt views, whose `.nowo-task-tree__toggle`
  (a fixed 1.5rem square, no padding) collapsed their text buttons into a column and spilled the text over the next rows.
  Their classes are now `nowo-task-browse-tree__group`, `__node`, `__node--list`, `__toggle` and `__children`, so hosts
  that styled the old classes inside those two trees should rename them. The tree-fold keeps `nowo-task-tree__*`.

## [3.25.0] - 2026-12-25

### Added

- **Comment search in the header search and the SearchKit `tasks` group (Beacon spec 240, T019).** With the new option
  `search_kit.comments: true` (off by default: comments may hold personal data), a query word of
  `search_kit.description_min_length` characters or more also matches the body of a task's comment that is not
  deleted: an escaped `LIKE`, or on MySQL / MariaDB with `search.fulltext` and `search.comments` the comments' FULLTEXT
  index (`task_board_comments_text_idx`, the one the Task API search already uses; new DQL function
  `NOWO_TB_COMMENT_FULLTEXT`). A comment is only found through its task, so a hit follows exactly the task's
  visibility: tenants, the boards the viewer may open (board membership, private boards), `TASK_ACCESS_CHECK`; never a
  deleted comment, never an archived or trashed task. A row found that way shows a plain-text excerpt of the newest
  comment holding a word its title and description miss (tags, scripts, entities and Markdown marks removed; never HTML) — in SearchKit as
  "Comment: …" (`task_board.search.comment_excerpt`, 7 locales) — and links to the comment
  (`#nowo-task-comment-<id>`). One more query per results page reads those excerpts (at most
  `TaskSearchExtras::MAX_COMMENT_ROWS` rows; when one busy task fills them, one more bounded query reads the tasks
  still without one). New: `SearchHit::$commentId`, `Search\Header\TaskCommentMatch`,
  `TaskSearchExtras::commentMatches()`.
- **Member badges in more places (Beacon spec 234).** The host's `member_badge_provider` badges now also show on the
  board cards' assignee chips, in the "Manage people" list, in the comment box's @mention list (the
  `data-nowo-task-board-mention-candidates-value` payload: each candidate gains `badges: [{label, variant, title, icon,
  class}]`) and in the client API's people (`badges` on the cards' assignees, the detail's members and the comments'
  authors). Still one `badgesForMany()` call per page or answer, never one per member (the task page asks the mention
  candidates in the same call). `MemberBadge` gains an optional `icon` (a Tabler icon name, drawn through the UiKit icon
  set; an icon the set cannot draw is left out, never a failed page) and `toArray()`. New Twig macro
  `member_badges(user)` in `manage/_task_member_label.html.twig` and function `nowo_task_board_badge_icon()`.
- **Before → after in task audit events (Beacon spec 235).** `AbstractTaskEvent::getChanges()` (empty by default);
  `TaskUpdatedEvent` gives `{field: {from, to}}` for every changed field, `TaskMovedEvent` `{column: {from, to}}`,
  an edited `TaskCommentEvent` `{body: {changed: true, from_len, to_len}}`; `TaskApiWriteEvent` gains `changes` for
  `task.update` and `task.bulk_update`. The shape is AuditKit's `ChangeSet` and the bundle's timeline source: scalars as
  they are, enums as their value, dates in RFC 3339 UTC, a column or parent as its id, tags as the list, and a
  description, a comment body or any string over 500 characters only as `{changed: true, from_len, to_len}` — never
  the text (`Event\TaskChangeMap`; a list item over 500 characters makes the entry `{changed: true}`).

### Changed

- **`TaskApiWriteEvent` now carries values (Beacon spec 235).** Until 3.24.x it was documented to hold "ids and field
  names, never values"; its new `changes` holds bounded before → after values of `task.update` and
  `task.bulk_update` (titles, tags, dates, ids — descriptions only as lengths, any string over 500 characters only as
  lengths), the same data `TaskUpdatedEvent::getPreviousValue()` has given since 2.3.0. A listener that stores the whole
  event (`get_object_vars()`, a serializer) now stores those values: apply your audit log's retention and erasure rules,
  or drop `changes`. See UPGRADING.
- `TaskBoardSearchDefinition` (the SearchKit bridge's base class) is marked `@internal`: its protected `translated()`
  gained an optional `$parameters` argument.

## [3.24.1] - 2026-12-21

### Fixed

- **Client API and Task API: a request path with percent-encoded characters is recognised like the plain one.** The client
  API's authenticator and the listeners of both APIs compared the path as sent, while Symfony's router and firewall match
  it decoded once. For such a path the client API answered `500 server_error` (with an error log line) whatever the
  token, without asking the host's resolver, and an unknown path under either prefix got the host's 404 page instead of
  the API's JSON. They now go by the matched route and, without one, by the path decoded once.
- **Every answer of both APIs carries `X-Content-Type-Options: nosniff`**, next to `Cache-Control: no-store, private`.
  Before, only the client API's logout did.
- **Documentation:** the write provenance example in [USAGE](USAGE.md) compared the path as sent; it now decodes it
  first. A host that copied the example should correct its copy, see [UPGRADING](UPGRADING.md#to-3241).

## [3.24.0] - 2026-12-19

### Added

- **`web_ui.templates.import_dialog` (TB-IMPORT-HOST, default `@NowoTaskBoardBundle/manage/_import_dialog.html.twig`).**
  The content `board_import` answers to a remote dialog request is now configurable (also `templates.import_dialog`), so
  a host application loads its own Import dialog on open from the bundle's route without re-implementing its access
  checks (the board lookup and `canImportTasks` still run first). The template gets `board`, `importForm`, `action`,
  `help_link` (`null`), `help_id` (`board-<id>`, the format help dialog's id suffix), `actions_order` and `dialog`
  (`true`). Status codes, `Vary`, `204` + `X-Nowo-Redirect` and `422` are unchanged. A host form marked
  `data-nowo-ui-remote-form-native` posts as a normal form, documented in USAGE.
- **`web_ui.import_dialog.actions_order` (TB-IMPORT-HOST, default `primary_first`).** `cancel_first` puts *Cancel* first
  and *Import* last in the bundle's Import dialog footer (UiKit's dialog footer order). The default keeps the 3.23 order.
- **`data-testid="nowo-task-board-import-cancel"`** on the Import dialog's *Cancel*.

## [3.23.0] - 2026-12-18

### Added

- **`web_ui.index.card_title` (TB-INDEX-EMPTY, default `true`).** `false` drops the "Boards" title from the header of the
  boards index card (it repeated the page title and, in a host's organization view, the active tab): the header then holds
  only Trash (N) and New board at the end, and is not drawn while the list is empty. `true` keeps the 3.22 markup.
- **Illustrated empty state with its own New board.** The empty index is UiKit's illustrated layout (a `layout-kanban` icon
  in a circle, the title, the hint, a primary New board, generous padding); the button is
  `data-testid="nowo-task-board-new-empty"` and opens the same dialog as the page header's. A viewer who may not create
  boards sees the icon and the title only. Existing translations in every locale.

### Changed

- **Index card header alignment.** `.nowo-task-board-index__header` has no `padding-inline` of its own (it sat 16 px right of the
  rows inside the list card's own inset): the title, the rows and the empty text share one left edge. The CSS custom
  property `--nowo-task-board-index-inset` (default `0`) sets it back for a card that does not inset its content. Hosts
  with custom CSS on that header: see UPGRADING, "To 3.23.0".
- **One New board while the list is empty.** The card header no longer repeats New board over an empty list (it is in the
  empty state, per the empty-state pattern); Trash (N) stays in the header only when the trash holds something. With boards
  nothing changes: Trash (N) and New board at the top right.

## [3.22.0] - 2026-12-16

### Added

- **Client API votes (Beacon Desktop, 3.22.0).** `PUT` and `DELETE /api/task-board/v1/tasks/{id}/vote` (scope
  `task-board:write`, budget `write`, `Idempotency-Key` optional): `200 {ok, votes, voted}`, idempotent both ways, through the
  Task API's vote operation (the right to vote is `TaskCommentPolicy::canVote()`: view + comment, as the web route and
  `PUT /v2/task/{id}/vote`; the audit and the vote manager are shared). Refusals in the client's shape: `404 not_found`
  (out of reach: nothing tells the card exists), `403 forbidden`, `409 votes_disabled`, `409 task_archived`.
- Boards carry `votesEnabled`; cards and the task detail carry `permissions.canVote` (write scope, votes on, card not
  archived, the right to vote), and the detail `votes` / `voted`; `GET boards/{id}/tasks?sort=votes` (alias `order_by=votes`)
  sorts by votes with the 3.21.0 subselect (`TaskVoteManager::COUNT_DQL`, boards with votes off count none).
- `docs/openapi/task-board-client-v1.yaml` documents the routes, `docs/CLIENT-API.md` and `docs/USAGE.md` the behaviour.

### Changed

- `TaskClientSerializer` takes `TaskCommentPolicy` (new required argument, wired by the bundle). The detail's `permissions`
  object now starts with `canVote`.

## [3.21.0] - 2026-12-16

### Added

- **Votes on cards** (a board setting, off by default). A board with `votes_enabled` shows a vote button with the count on
  its cards and list rows (a button with `aria-pressed`, keyboard accessible, one shared CSRF form per page), lets every
  person who can see a card vote or take the vote back (one vote per person and card), and sorts by votes
  (`?sort=votes` on the board and list views, a link on the page). Votes live in the new `task_board_task_votes` table with
  a unique `(task_id, user_id)` index and foreign keys with `ON DELETE CASCADE`; the count is always read from the rows,
  so concurrent votes neither get lost nor counted twice (a lost race is an idempotent "already voted" and never closes
  the private entity manager). A board with votes off, or a card the person cannot see, answers 404. An archived card
  refuses changes and keeps its votes. Route `nowo_task_board_task_vote` (`POST /tools/task-board/task/{taskId}/vote`,
  CSRF id `task_board_vote`, field `vote=up|down`, JSON answer with `Accept: application/json`).
- **Events** `TaskVotedEvent` / `TaskUnvotedEvent` (`TaskBoardEvents::TASK_VOTED`, `TASK_UNVOTED`), dispatched only for a
  real change, after the host commit like the other task events.
- **Task API**: `PUT` and `DELETE /v2/task/{id}/vote` (least level: My tasks, as comments), `votes` and `voted` on every task
  of a board with votes on, `order_by=votes` (`reverse=true`: most votes first). 409 `VOTE_001` (votes off) and
  `VOTE_002` (archived task). Client API cards and detail carry `votes` (null when off) and `voted`.
- **Host read port**: `TaskSort::VotesDesc`.
- **Personal data**: the export has a `votes` section and the erasure and `TaskSyncPeopleReassigner` delete the person's
  votes (`ReassignReport::$votes`).
- Voting takes the comment right: the web route answers 403 and the button is disabled for a reader of a host with
  `comments.readers_can_comment: false`, as the Task API does (`TaskCommentPolicy::canVote()`). `order_by=votes` and
  `TaskSort::VotesDesc` ignore the votes of a board with voting off. A board that switches voting off between the check
  and the vote answers "Voting is off on this board." instead of "archived".
- The `thumb-up` icon name, translations in every locale and the demo migration `Version20261216100000`.

## [3.20.1] - 2026-12-16

### Fixed

- **`webUrl` of a refused reader is `null`, not an error (audit ZKQ-L-1).** The target of a board or task `webUrl` is now
  built inside the resolver's `try`, so a users hook whose `apiId()` throws `TaskApiRefusal` gives `webUrl: null` (and a
  log line by class name) instead of failing the whole list or detail. The default resolver does not look the reader's
  public id up at all.
- **No Trash (N) count without a Trash link (audit ZKQ-I-3).** The board index no longer queries the trash (one query and
  up to 51 `canManageBoard` checks) when `trash.page` is `false` or there is no `board_trash` route; `trashCount` is
  `null` there. The orphaned EX-L1 docblock is back above `DEFAULT_VIEW_DROPPED_KEYS`.

### Documentation

- SECURITY: the index meta line counts a board's tasks as the board page shows them (ZKQ-I-1). CLIENT-API: the default
  `webUrl` follows `framework.trusted_hosts` (ZKQ-I-2).

### Tests

- Negative tests for Trash (N): another manager's batch and another tenant's batch are not counted (ZKQ-L-2); a users
  hook that refuses the reader gives a null `webUrl`.

## [3.20.0] - 2026-12-15

### Added

- **`webUrl` in the client API** (Beacon Desktop, 2026-12-14): boards (`GET boards`, `GET boards/{id}`), task cards
  (every task list), the task detail and comments carry `webUrl`, the web page of the item for the reader, or null. A
  comment's URL is its task's plus `#nowo-task-comment-<id>` (the task page's comment items have that id). New host port
  `ClientApi\Contract\TaskBoardWebUrlResolverInterface::urlFor(TaskBoardWebUrlTarget)` (scalars only: type, the
  reader's public id, board, tenant, task, context), configured with `client_api.web_url_resolver`; the default
  (`NullTaskBoardWebUrlResolver`) keeps the bundle's own board and task pages. Null when the reader may not open the page
  (`canViewBoard()` / `canViewTask()`), when the resolver throws (logged by class name) and for any URL that is not a
  safe `https://` one (ChatKit ZKA-L1 rules: no `\`, no whitespace, control, format or separator character, invalid
  UTF-8 refused, ASCII host without `%`, no user info, at most 2048 bytes).
- **Header actions slot** (UiKit 2.84): the board pages (board, list, Gantt, calendar) append the host's
  `HeaderActionsProviderInterface` actions for subject `TaskBoardHeaderSubjects::BOARD` (`task_board`) to their page
  actions; the task page and panel render the slot for `TaskBoardHeaderSubjects::TASK` (`task`) in their actions row
  (overridable Twig block `nowo_task_header_actions`). The viewer is the signed-in user; UiKit's filter drops hidden and
  unsafe actions. `TaskBoardPages::header()` takes a new `slot_actions` key.

### Changed

- **"Your boards" list** (Beacon 2026-12-15): the row is the link — the large name opens the board's default view for
  the viewer (its hit area covers the row) — with a muted meta line (open / total tasks, last activity, the people on its
  tasks: UiKit `avatar_group`), the views as one group of icons with tooltips and accessible names (the default view
  marked, no *Views* heading), and Edit, Move to trash (neutral, undone from the Undo toast) and Empty board (red, behind
  its confirm naming the board and its task count) in the row's kebab (UiKit `kebab`, popover menu, bottom sheet on a
  phone); nothing red inline. The list has a card header: *Boards*, a quiet *Trash (N)* (also in the page header, from one definition,
  so both show it or neither does) and *New board*. *New board* follows UiKit 2.86's CARD-PRIMARY contract: the page's
  action is marked `cardPrimary` and the same `View\Action` instance is drawn again at the top right of the list card
  (`ListPage::$cardPrimaryAction`), test id `nowo-task-board-new-card`; the permission is asked once and both open the
  same dialog. An empty list sits inside the card (`emptyEmbedded`), whose header keeps *New board*: the empty state
  no longer carries its own button (`nowo-task-board-new-empty` is gone). The Undo notice is a persistent UiKit toast. The meta comes from three queries for the whole page
  (`Repository\BoardIndexSummaries`), whatever the number of boards. Existing test ids kept; new ones:
  `nowo-task-board-row-menu`, `-row-meta`, `-row-tasks`, `-row-activity`, `-row-people`, `-index-header`, `-new-card`,
  `-trash-action`. The Move to trash dialog's submit is neutral.
- **Checklist and subtask order** (Beacon 2026-12-14): items that share a position (a checked item takes the done
  column's next free position) are ordered by `position`, then `created_at`, then `id` everywhere — Task API v1/v2,
  client API (`GET tasks/{id}` checklists, `GET tasks/{id}/subtasks`, the anchors of `beforeTaskId` / `afterTaskId`), the
  task page and panel (`Task::$children`), the board's task lists. A `GET tasks/{id}/subtasks` cursor of 3.19 or older
  answers `400 invalid_cursor` (start the list again); the board list cursors are unchanged.
- `nowo-tech/ui-kit-bundle` constraint `^2.86` (was `^2.74.1`): `View\Action::$cardPrimary`, the card copy and the embedded empty state.

### Fixed

- **Ask a question on a phone** (Beacon TB-QFIELDSET): the options fieldset kept the browser default
  `min-inline-size: min-content` and ran 1 px past a 390 px screen with its option rows; it now follows its form
  (`min-inline-size: 0` on the fieldset and the option grid's cells).

## [3.19.1] - 2026-12-14

### Fixed

- **The task panel and page at narrow widths, and the column buttons** (Beacon UX audit v1.200 #2 and #27, TB-NARROW; Beacon
  overrides E1c and E1d can go): `.nowo-task-detail__head` has one `minmax(0, 1fr)` track and its children `min-width: 0`, so a long
  status name (the label ellipsises) no longer widens the panel past a 390 px phone; the title of the task page and panel is a
  one-row `<textarea>` with `field-sizing: content` that wraps (Enter saves, a line break becomes a space, new form option
  `wrap_title`, Stimulus `nowo-task-board-title-field`); `.nowo-task-board__column-edit` and the column menu toggle are square
  at `--nowo-task-icon-button-size` (`1.75rem`, `2.75rem` under `(pointer: coarse), (max-width: 640px)`); the column quick add
  keeps its icon, box and button on one row (`flex: 1 1 0`). Phone e2e at 390, 360 and 320 px.

## [3.19.0] - 2026-12-13

### Added

- **Trello sync provider** (Beacon spec 195 T012, TB-PROVIDERS block 1): `Sync\Provider\Trello\TrelloTaskProvider` (id `trello`,
  opt-in with `sync.providers.trello.enabled`) on the ClickUp contract — tree workspace → board (`f:<id>`, every list) → list;
  cards with the list as status, labels as tags, members as assignees, start / due, archived cards of a board source,
  checklists as `RemoteChecklist`, uploaded files as attachments, comments, people with their role, statuses, URL lookup
  (`trello.com/b/…`), board search, card detail, completeness report. Import scope `trello` (shared with the Trello JSON
  import). Trello has no change filter on card lists: every run reads the whole source.
- `CredentialScheme::KeyToken` (`key_token`) with the non-secret option `api_key` (`CredentialScheme::OPTION_API_KEY`); the
  user token is the secret. `ProviderCredential::__debugInfo()` redacts `api_key`.
- `InMemoryTaskProvider::trello()`: a Trello stand-in for e2e suites that checks the credential like the adapter.
- `task_board.sync.provider.trello` in the 7 catalogues; provisional fixtures `tests/Fixtures/Trello`.

### Security

- The Trello adapter calls only `https://api.trello.com/1`, GET only, no redirect followed. The API key and the token travel
  in the `Authorization: OAuth …` header only, never as `key` / `token` query parameters: they cannot reach a logged address,
  an exception message, a stored address or a redirect target. Attachments are resolved from the card's own download path
  with the credential; the download itself carries none and passes the fetcher's checks and the host allow-list
  (`sync.providers.trello.attachment_hosts`, host-extendable). Paging is bounded and a deletions scan that does not advance
  is refused. ClickUp and Jira refuse a `key_token` credential with `unsupported_credential`.

## [3.18.0] - 2026-12-13

### Added

- **Jira Cloud OAuth 2.0 (3LO)** (TB-JIRA-OAUTH, Beacon request 2026-12-03): `Sync\OAuth\JiraOAuthClient` (service with
  `sync.providers.jira.enabled`), the stateless helper for the host's own start / callback routes on the ClickUp OAuth
  contract — `authorizationUrl()` (`auth.atlassian.com`, `audience=api.atlassian.com`, `prompt=consent`, read-only scopes
  plus `offline_access`, single-use `OAuthState`), `exchange()`, `refresh()` (rotating refresh tokens), best-effort
  `revoke()`, `accessibleSites()` / `resolveSite()` (the cloud id from `accessible-resources` for the chosen site) and
  `describe()` (`/me` + sites). New value object `Sync\OAuth\JiraCloudSite`.
- The Jira adapter takes `oauth` credentials with the options `site` and `cloud_id` (`CredentialScheme::OPTION_CLOUD_ID`):
  calls go to `https://api.atlassian.com/ex/jira/<cloud id>/rest/...` with `Authorization: Bearer`; links, the workspace
  and the import scope still name the site (a site moving from an API token to OAuth keeps its tasks). `basic` is
  unchanged. `JiraAuthorization::apiBase()`, `cloudId()` and `normalizeSite()`.
- `OAuthGrant::expiresWithin()`; `OAuthErrorCode::RefreshRejected` (`oauth_refresh_rejected`), `RefreshFailed`
  (`oauth_refresh_failed`) and `SiteNotAccessible` (`oauth_site_not_accessible`) with translations in the 7 locales.
- Demo: `DemoJiraOAuthController` (stub start / callback, no network) and *Connect with Jira* in the demo credential
  source.

### Security

- Jira OAuth calls only `auth.atlassian.com` and `api.atlassian.com` (constants), never follow a redirect, put the
  client secret, code and refresh token in the JSON body (never the query string), and raise exceptions with a code and
  the HTTP status only. The cloud id is never taken from the request: only from Atlassian's answer for the chosen site,
  and it must be a UUID. The interactive calls never retry or wait (429 = `oauth_rate_limited`). The host's refresh duty
  (lock per connection, re-read, compare-and-swap write of the rotated tokens) is documented in docs/sync.md
  ("Refreshing Jira tokens").
- Token answers are strict (audit ZID-2): a code exchange without a refresh token (`offline_access` not granted) is
  `oauth_exchange_failed`; a `token_type` other than `Bearer` (any case) is refused; a missing or unusable `expires_in`
  counts as one hour (`JiraOAuthClient::DEFAULT_EXPIRES_IN`), so `expiresAt` is always set and the host refreshes in time.

## [3.17.0] - 2026-12-03

### Added

- **Modal-only form pages** (Beacon D-20261202-14, TB-MODAL-ONLY), on by default with the new
  `web_ui.dialog_direct_get` (`true`; `false` = the 3.16 answers). The form pages of the bundle open as UiKit remote
  dialogs where they are triggered, and a direct GET of one (the address bar, a bookmark, a link from another site)
  answers a `302` to its page with the dialog open, through UiKit's `remote_dialog.direct_get` (2.73 list form, no
  build-time mapping check). Converted: *Edit board* and *Delete board* / *Move to trash* (→ the board), *Empty board*
  (→ the board, with `trash.enabled`), *Import* (→ the board; new dialog opener in the board header, help on the left
  of the footer, *Import* first), *Add field* / *Edit field* (→ the *Custom fields* page; new dialog, `204` +
  `X-Nowo-Redirect` on save, `422` fragment on an invalid post), *Delete for good* (→ the trash page, with
  `trash.page`). The tenant copies of these routes are marked too. Access checks run first (a denied person keeps the
  `404` / `403`, never a redirect), CSRF and redirects are unchanged, and a link followed inside the app keeps the form
  page (the no-JavaScript path). *New board* already opened its dialog on the index (`?new=1`). A board opened to
  reopen a dialog keeps the board view (no default-view redirect). **Caveat:** a host that overrides
  `board.html.twig` or `board_fields.html.twig` without the dialog shells (`_dialog_shells.html.twig` with
  `import: true`, the `nowo_ui_modals` block of the fields page) gets the redirect to a page that has no dialog to
  open: add the shells, or opt out with `web_ui.dialog_direct_get: false` (the 3.16 answers).
- **Trash a batch of tasks** (TB-TRASH-BATCH): `POST /v2/task/trash` (`task_ids`, at most 50, one list) and
  `TaskApiTaskOperations::trashMany()` move the tasks to the trash in one batch, all or nothing: every id is checked as
  `DELETE /v2/task/{id}` checks it (exact ids, REQ-SEC-006); any refusal (`BULK_001` with the failures by index, an
  id twice → `INPUT_002`, two lists → `BULK_004`, over 50 → `BULK_003`) moves nothing, and under the board's lock a
  task another request trashed meanwhile refuses the batch (`TRASH_001`). Rows are written in id order.
- **`TaskBoardTrashPurgedEvent::$attachments`** (and `EraseProgress::$attachments`): the attachments erased with the
  slice's tasks (`TaskBoardPurgedAttachment`: task id, link id, url, stored reference, name) — the attachment links and,
  with sync, the stored copies' references the host deletes from its storage. `TASK_ERASED` of a purge carries the
  stored references too.
- **Decisions and question reminders** (Beacon spec 242 T003 / T004): `TaskQuestionQuery::answeredOnBoards()` (the
  answered questions of the boards given, newest answer first, filters by answer date, task number / title and
  answerer, keyset pages, with the task's number label and the board's name) and `openDueBetween()` (open questions
  due between two dates). With `task_questions.reminders.enabled` (default `false`, a new table),
  `nowo:task-board:questions:remind` (`--before`, `--after`, `--lookback`, `--limit`, `--dry-run`) dispatches
  `TaskBoardEvents::QUESTION_DUE` (`TaskQuestionDueEvent`, `due_soon` / `overdue`) once per question, kind and due date.

### Changed

- The Task API guard compares a task id exactly (audit ZHX-I1, REQ-SEC-006): every `/v2/task/{id}` route answers
  `404 ACCESS_001` for an upper-cased alias of an id that a case-insensitive collation (MySQL, MariaDB) matched before.
- `scripts/check-coverage.php` compares the raw covered and total counts for a 100 % threshold (a rounded 100.00 % with
  one line uncovered fails).
- `TaskBoardTrash::trashTasks()` counts a task named twice once, refuses the whole batch when one of the tasks is no
  longer live on the board under its lock, and writes the rows in id order (REQ-RUNTIME-003).

## [3.16.0] - 2026-12-02

### Added

- **Fold tasks with subtasks in the Gantt and the List** (Beacon request TB-GANTT-FOLD 2026-12-02), opt-in with
  `web_ui.tree_fold` (default `false`: the 3.15 pages). Client side only — no query changes:
  - every parent row gets a fold toggle before its title (a `<button>` with `aria-expanded`, `aria-controls` = its
    subtask rows, the label *Fold/unfold subtasks of <title>*); a folded parent hides all its descendants' rows and
    bars and shows how many it hides (*+3*); the other rows keep a spacer of the same width, so nothing moves;
  - in the List a parent folds the subtasks of its own group (column); in the Gantt a dependency line whose end is
    folded away attaches to the nearest visible ancestor (thinner, dotted, drawn once) instead of disappearing, and the
    lines are redrawn at every fold, in every scale (hours, days, weeks, months);
  - a toolbar with *Fold all*, *Unfold all* and *Fold to level N* (1 = the top-level tasks only, up to the deepest
    level of the rows);
  - ← / → on a row's toggle or title follow tree-grid semantics (→ unfolds, then moves to the first subtask; ← folds,
    then moves to the parent); a modifier or nothing to do leaves the key to the browser (it still scrolls);
  - the folded tasks are remembered per person and board: `window.NowoTaskBoardFoldStore` (`read(key)` /
    `write(key, ids)`) when the host sets one, else `localStorage` (`nowo-task-board.tree-fold`, every access guarded);
    the person is an opaque HMAC key (`nowo_task_board_user_key()`, the key of the 3.14 column width);
  - `TaskGanttItem::$parentId` (appended, default `null`): the parent's id when the parent is a row of the timeline;
    partials `manage/_tree_toggle.html.twig`, `_tree_fold_toolbar.html.twig`, `_tree_fold_attrs.html.twig`; Stimulus
    controller `nowo-task-board-tree-fold`; Twig `nowo_task_board_tree_depth(tasks)`.
- **The remote creator on cards and list rows** (Beacon spec 208 FR-010 / T009, request TB-SYNC-CREATOR), opt-in with
  `sync.creator.on_cards` and `sync.creator.on_list` (both default `false`; nothing without `sync.enabled`):
  - a card shows *<name> · <provider>* (with the *no access to this board* badge of the task page) when the task's
    creator in the provider is no member here — external, unmatched, or mapped to someone who cannot view the board; a
    forgotten person reads *Former <provider> user #n*; never an e-mail, never an avatar (`manage/_task_creator.html.twig`);
  - the List gains a *Created by* column (shown when the viewer ticks *Show creator*, remembered per board) and a
    *Created by* filter: the host users who created the listed tasks and the provider people who did, as `user:<id>` /
    `person:<id>` values matched byte for byte (`data-created-by` on each row, a JSON array, so an id that holds a
    space never splits);
  - one query per page for the sync items, their creator people and directories
    (`SyncPeopleViewProvider::preloadCreators()`, `externalCreatorsOf()`, `creatorChoices()`; batches of 500), and one
    access decision per person and board, both memoised per request and cleared at every boundary and on
    `kernel.reset` (FrankenPHP worker mode); Twig `task_board_sync_creators(tasks)`, `nowo_task_board_creator_tokens()`;
  - `TaskCriteria::createdBy('person:<id>')` (`TaskCriteria::PERSON_PREFIX`, `creatorPersonId()`): the query port
    (`TaskBoardQueryInterface::findTasks()` / `countTasks()`) returns the imported tasks whose remote creator is that
    person, matched exactly in PHP after the database; none without sync.
- **The task panel stays open after a dialog save** (Beacon request TB-DRAWER-STAY 2026-12-02), opt-in with
  `web_ui.drawer_stay` (default `false`). The panel's links and forms carry `_drawer=1`; every dialog opened from it —
  *Manage people* (add and remove), *Priority*, *Import subtasks*, *Log time*, *Void* / *Restore* a time entry, *Add
  link* / *Edit link* (and its *Remove*), *Add dependency*, the questions' *Answer* / *Withdraw* / *Publish*, and a
  host's time-row dialogs — keeps the panel on the task: `task-board.js` cancels UiKit's `nowo-ui:remote-form:saved`,
  loads the panel again (`data-nowo-task-panel-url`), swaps it in place, opens and scrolls to the changed section
  (`data-nowo-task-section`) and moves the focus to its heading, then dispatches `nowo-task-board:drawer-refreshed`.
  The write answers the page behind with `nowo_task=<id>&nowo_task_section=<section>` added (`Support\TaskDrawerStay`),
  so a page that loads (a native post, no JavaScript, a failed refresh) announces `nowo-task-board:drawer-reopen` for
  the host's drawer (only on a page marked `data-nowo-task-drawer-stay`: the bundle's script tag carries it with the
  option on, so with it off the address is never touched). The two parameters are appended to the target's own query,
  kept byte for byte. The refreshed panel shows the write's flash (and consumes the other pending success / error
  flashes). A 422 still answers in the dialog.

## [3.15.0] - 2026-12-02

### Added

- **Trash for boards and tasks** (Beacon spec 274 block A, request TB-TRASH 2026-12-02), opt-in with `trash.enabled`
  (default `false`: nothing is registered and every delete stays final, as before). *Delete* becomes *Move to trash*
  everywhere — the *Delete board* dialog (no name to type any more), the task menu (*Undo* on the next page), the Task
  API's `DELETE /v2/list/{id}` and `DELETE /v2/task/{id}` (the answer adds `trashed`, `batch_id`, `purge_on`), the
  operations a host exposes (`TaskApiBoardOperations::deleteBoard()` / `trashBoard()` / `emptyBoard()`,
  `TaskApiTaskOperations::deleteTask()` / `trash()`, `TaskCommands::deleteTask()`):
  - `Trash\TaskBoardTrashInterface` (`TaskBoardTrash`): `trashBoard()`, `trashBoardTasks()` (*Empty board*),
    `trashTasks()` (each with its live subtasks, one batch), `restore()`, `purge()`, `purgeExpired()`, `entries()`. Same
    access contract as the eraser (`canManageBoard()` first; provider-linked boards and tasks refused). A trash and a
    restore are one transaction of set-based UPDATEs bounded by the board or the batch, under the board row's lock (the
    house lost-savepoint pattern; a lock conflict is a `TransientStorageFailure`). A restore puts a task whose column is
    gone in the first column and one whose parent is not live at the top level; an archived task stays archived.
  - The purge goes through `TaskBoardEraser` in signed slices (new `@internal` `purgeTrashed()`): **tracked time is
    detached, never deleted**. `EraseProgress` gains `taskIds` / `documentIds` (empty for every other erase).
  - Retention: `trash.retention_days` (30, 1 – 3650) and `trash.retention_resolver`
    (`TaskBoardTrashRetentionInterface::retentionDays(string $tenantKey)`, asked once per tenant on every run, never
    kept); `nowo:task-board:trash:purge [--dry-run] [--max-batches=N]`.
  - Who may *Delete for good*: `trash.purge_permission` (`TaskBoardTrashPurgePermissionInterface`; default: every manager
    of the board). Never in the Task API or the operations.
  - Events `TaskBoardEvents::TRASHED`, `RESTORE_CHECK` (a host refuses a restore, e.g. a plan limit), `RESTORED`, `PURGED`
    (per slice, with the erased task and document ids).
  - Pages: *Empty board* (route `board_empty`, the board's name typed), the trash page (route `board_trash`,
    `templates.board_trash`; hide it with `trash.page: false`), *Restore* (`board_trash_restore`) and *Delete for good*
    (`board_trash_purge`, the name typed), and with `trash.show_trashed_page` an *In the trash* page (still a 404) for a
    trashed board or task URL.
  - Task API: `POST /v2/list/{id}/empty`, `GET /v2/trash?space_id=…`, `POST /v2/trash/{batch_id}/restore` (`TRASH_000` –
    `TRASH_004`); `TaskApiTrashOperations::{list, restore}` for a host's in-process callers.
  - Personal data: with the trash, `boards` and `tasks_created` rows carry `trashed_at` and the export adds a `trash`
    section; `TaskBoardTrash::forgetActor()` clears the actor id of a person's batches.

### Changed

- **Every read leaves trashed rows out** (boards and tasks with `trashed_at` set): board lists and switcher, the board,
  list, Gantt and calendar views, search (header search, SearchKit, the list search), task numbers, dependencies and links
  seen from the other side, folders, the Task API v2 and client API reads, the multi-board list and its export,
  questions, recurrence, the TimeTrack task pickers and the AuditKit timeline (`Trash\TrashedRows`). Without
  `trash.enabled` the condition is a no-op and the results are the same. Repository `findById()` answers null for a
  trashed row.

### Pre-tag audit ZHF (verdict NO-SHIP, fixed)

- **ZHF-H-1** (purge vs restore race): every purge slice re-reads the batch's trash row FOR UPDATE under the board row's
  lock and, for a whole board, checks the board is still in the trash with that batch; a batch restored (or purged)
  meanwhile ends the purge with no deletion and no `PURGED` (`EraseProgress::$aborted`); a task batch is announced
  `done` only when its row was still there to delete. The whole-board cursor is signed for its batch (a cursor of a
  restored and re-trashed board resumes nothing).
- **ZHF-M-1**: a move or a board restructure no longer carries subtasks in the trash: they stay on the source board at
  the top level (`TaskMovePlanner::liftTrashedSubtasks()`), and the previews, limits and quotas leave them out; a
  restore is bounded by the batch's board.
- **ZHF-L-1**: the tasks of a batch are restored only onto a live board (locked); a task of a board in the trash is not
  found by `findById()` / `TaskBoardIdAccessChecker` either.
- **ZHF-L-2**: *Delete for good* and *Restore* of a batch gone meanwhile, or hit by a lock conflict, answer with a flash
  (`task_board.trash.busy` in the 7 locales) instead of an error page.
- **ZHF-L-3**: a re-import does not match a task in the trash: it creates the row again.
- **ZHF-I**: USAGE / UPGRADING say that `RESTORE_CHECK` runs before the locks, and that a whole-board purge drops the
  board's other batches without their own `PURGED`.

### Pre-tag audit ZHJ (verdict SHIP, Lows folded)

- **ZHJ-L1**: a task or subtask moved to the trash between a move's plan and the move makes the move stale (its trash
  state and the task's board are in the move snapshot; the restructure refuses a root in the trash).
- **ZHJ-L2**: moving tasks to the trash reads the tree under the board's lock and flags only rows on that board.
- **ZHJ-L3**: a move (task move or board restructure) locks the source and target board rows first, by id; a board in
  the trash refuses the move as stale.
- **ZHJ-I2**: restoring a task batch none of whose tasks is left on its board is refused (`not_found`, no `RESTORED`).
- **ZHJ-I3 / ZHJ-I5**: USAGE notes on a restore during a board purge and on a re-import followed by a restore.
- **ZHR-I2 (all hosts, also with `trash.enabled: false`)**: a task move or a board restructure now locks the source
  and target board rows (by id) before the task rows, so it waits for a settings save or an erase of the same board and
  a board deleted meanwhile answers `stale` instead of a foreign-key error.
- **ZHR-I1**: a refused empty restore still removes its trash entry; no `PURGED` is sent for it (the purge that
  emptied it already announced its ids).

### Schema

- **Only with `trash.enabled`:** `task_board_boards` and `task_board_tasks` gain `trashed_at` and `trash_batch_id`
  (nullable), `task_board_tasks` an index on `trash_batch_id`, and the new table `task_board_trash`. With the trash off
  the columns are not mapped: no migration. See [UPGRADING](UPGRADING.md#to-3150).

## [3.14.0] - 2026-12-02

### Added

- **A board that fits the screen** (Beacon request 2026-12-01, TB-FIT): `board.fit_viewport: true` makes the board take the
  room left under it in its scroll container (the nearest ancestor with `overflow-y: auto | scroll`, else the document),
  minus what follows it. The script sets `--nowo-task-board-height` on `.nowo-task-board.is-viewport-fit` (never below
  `--nowo-task-board-min-height`, `18rem`), again on window resize and on a `ResizeObserver` of the container's content;
  the columns are flex columns whose header, empty line and *New task* control do not shrink, and whose task list scrolls
  inside them. Default `false`; the 1.15 `--nowo-task-column-max-height` / `--nowo-task-column-overflow` tokens keep working
  when it is off.
- **Drag the board background to pan it** (TB-PAN): `board.pan: true`. A mouse or pen press (primary button) on the
  background of a board wider than its box pans it after 4 px (`is-panning`: `cursor: grabbing; user-select: none`, pointer
  capture), and the click that ends a pan is swallowed. Cards, `[draggable="true"]` elements and interactive elements
  inside the board (`a[href]`, `button`, `input`, `select`, `textarea`, `label`, `summary`, `[contenteditable]`,
  `[role=button|menu]`, `[tabindex]`) are never pan handles; the page's focusable `<main>` does not count. The board becomes a
  focusable scroll region (`tabindex="0"`, `role="region"`, `aria-label` from the new key `task_board.board.scroller_label`)
  the arrow keys scroll, with a visible scrollbar (`--nowo-task-scrollbar`). Touch pans natively; there is no animation.
  Default `false`.
- **Column width** (TB-WIDTH): the token `--nowo-task-column-width` (default `280px`, unchanged) sets the width of a column
  and `--nowo-task-column-grow` (default `0`: columns do not grow) lets them share spare room
  (`flex: var(--nowo-task-column-grow, 0) 0 <width>`). A board setting `columnWidth` (`TaskBoard::getColumnWidth()`:
  `narrow` 14rem, `normal` 19rem, `wide` 24rem or 224 to 480 pixels; `null` is the default) is in the board settings dialog
  (a preset and a custom-pixels field), is part of the settings digest and of `BOARD_UPDATED`'s `changed` list
  (`column_width`) and is printed as `--nowo-task-column-width` on the board. New nullable column
  `task_board_boards.column_width VARCHAR(8)` (demo migration `Version20261202100000`). Dragging the right edge of a column
  header (a 6 px `role="separator"` handle with `aria-valuenow`, `←` / `→` in 16 px steps, double-click resets; **opt-in** with
  `board.column_resize: true`, default `false`, so a default board prints no handle) resizes every column for that person: saved in the browser's local storage per person and board (every storage failure is ignored), or,
  with the optional host port `board.column_width_preference` (`TaskBoardColumnWidthPreferenceInterface`), read from the host
  and reported through the bubbling `nowo-task-board:column-width` event for the host to save (only when the width changed;
  `width: null` means the person reset it). The storage key uses an HMAC of the person with `kernel.secret`. A column name wraps to two
  lines before its ellipsis; the icon, the humans-only mark and the count stay on the first line.
- **Channel icon on every history change** (Beacon 2026-12-02, TB-VIA-ICON): the write channel of a history row and of a
  comment (`.nowo-task-activity__via`, shared partial `manage/_via.html.twig`) is an icon with `data-channel="<value>"`; the
  translated channel name (`task_board.history.channel.*`, existing keys, all 7 locales) is its `title` and visually hidden
  text. New option `history.channel_icons` (default `web: tabler:browser`, `app: tabler:device-desktop`, `api: tabler:api`,
  `mcp: tabler:robot`, `cli: tabler:terminal-2`; entries you give replace the default of that channel; values are
  `<set>:<name>` or a bare Tabler name, letters, digits and dashes only). Icons go through the house icon set (ux_icon or the
  webfont / Bootstrap mapping); with `icon_set: none` the translated text stays visible; a channel with no icon in the map
  gets a generic icon (`tabler:circle`) and its visible text; no channel renders nothing, as before. Twig function
  `nowo_task_board_channel_icon()`.
- New translation keys in all 7 locales: `task_board.board.scroller_label`, `task_board.board.resize_column(_help)`,
  `task_board.form.board.column_width(_help|_default|_narrow|_normal|_wide|_px|_px_help)`.

### Fixed

- **Channel on `svg_inline` hosts** (audit ZHE-L1): UiKit's `svg_inline` set draws the same icon for every name, so the
  channel (`manage/_via.html.twig`) is the visible translated text there, as with `icon_set: none`.
- **Board settings without the width fields** (ZHE-I1): the board settings write the column width only when the request
  carries `columnWidth` or `columnWidthPx`; a host settings template without them no longer resets the width on save.
- **Column drag guard** (ZHE-I2): the dead `isResizeHandle(event.target)` check of the column `dragstart` is replaced by
  `ColumnResize.resizing` (set on `pointerdown`, cleared on `pointerup` and `pointercancel`); `isResizeHandle()` is removed.
- **Docs** (ZHE-L3, ZHE-I3): the channel line in USAGE, the icons a `ux_icon` host imports (`api`, `browser`,
  `device-desktop`, `robot`, `terminal-2`), UPGRADING's three options, and that `ux_icon` hosts draw only `tabler:` and
  `bi:` ids for the channel and column icons. Spec Kit: code inventory rows and FR-BOARD-FIT-001 .. FR-VIA-ICON-001 (ZHE-L2).

### Changed

- **The humans-only mark of a column is the `user-check` icon** (TB-HUMANS), not a text pill: the text stays for screen
  readers (`nowo-task-sr-only`) and the `title` tooltip, and the mark never shrinks the column name below its content.
  `user-check` joins the icons a `ux_icon` host imports (`tabler:user-check`, and for the channel icons `tabler:browser`, `tabler:device-desktop`, `tabler:api`, `tabler:robot`, `tabler:terminal-2`, `tabler:circle`); `bootstrap-icons` maps it to `person-check`.

## [3.13.0] - 2026-12-02

Target 3.13.0 (minor: Beacon spec 273 block B, TB-1 and the TaskBoard part of TT-6, owner D-20261201-25).

### Added

- **Log time into a host store** (`time_entries.host_store`, a `Service\TaskTimeHostStoreInterface` service id; null by
  default). With a store, the task page's *Log time* and `ManualTaskApiTimeEntries::log()` write into it (no
  `task_board_task_time_entries` row), record `time_logged` in the task's history and dispatch `TASK_TIME_LOGGED` with
  the host's entry id; the Time section lists the store's rows (`Service\TaskTimeHostRow`) beside the bundle's, by day.
  The task total is not moved by the bundle (a TimeTrack store's entries already reach the ledger through
  `TIME_ENTRY_CREATED`). New `Service\TaskTimeHostLogger`.
- **`Exception\TaskTimeLogRefusedException`** with the codes `period_locked`, `period_submitted`, `not_trackable`,
  `overlap`, `too_old`, `future`, `too_long`, `invalid`: the task page shows `task_board.time.error.<code>` (7 locales;
  in the Log time dialog, 422), the Task API answers 409 `TIME_004` / `TIME_005` or 422 `TIME_006` with `reason`.

### Changed

- **`TaskTimeLogger::log()` asks `TaskTimePeriodLockInterface`** (as `TaskTimeVoidService` and `TaskTimeBillableService`
  do): a day in a locked or submitted period is refused (`TaskTimeLogRefusedException` `period_locked`), the check and
  the save in one transaction of the bundle's entity manager. The task page shows the refusal; the Task API answers 409
  `TIME_004`.
- **TimeTrack period lock, user without an id (TT-6)**: locked only where its scope keeps timesheets, when TimeTrack's
  scope policy implements TimeTrack 2.8's optional `TimesheetScopeActivityInterface`; fail closed otherwise (no scope, or
  an older TimeTrack). No TimeTrack requirement change.

### Pre-tag audit ZHA (verdict SHIP)

- **ZHA-L1**: the ownerless rule is TimeTrack's own: `TimeTrackTaskTimePeriodLock` asks
  `PeriodLockGuard::isOwnerlessBlocked(?string $scopeKey, DateTimeInterface $startedAt)` (TimeTrack 2.8 signature,
  checked by reflection) with the entry's day; an older TimeTrack, another signature or any failure (also of the scope
  lookup) is blocked. TaskBoard no longer re-implements it.
- **ZHA-L3**: `TaskCommandsInterface::logTime()` writes into the host store too (inside its unit of work); direct
  `TaskTimeLoggerInterface` callers still write bundle rows (documented).
- **ZHA-L4**: a host row's `voidUrl` / `billableUrl` are rendered only when path-absolute or same-origin http(s)
  (`TaskTimeHostLogger::safeUrl()`), else dropped.
- **ZHA-I1**: a container test with TimeTrack >= 2.8 (`scope_mode: provider`) checks the period lock asks the host's
  policy; the dev dependency is TimeTrack `^2.8` (require-dev only: hosts keep `^1.23 || ^2.0`). **ZHA-I2 / I4 / I5**: docs (store commit before the history
  row, host ids in `TASK_TIME_LOGGED`, the API answer's `start` and the bundle-only list / void / billable routes).

## [3.12.0] - 2026-12-01

### Added

- **Jira Cloud sync provider** (Beacon spec 195 T012, request 2026-12-01): `Sync\Provider\Jira\JiraTaskProvider` (id `jira`,
  opt-in with `sync.providers.jira.enabled`) on the same contract as ClickUp — tree site → project → project issues or a
  board (its filter); `findContainer()` from a project id, a key or a browse address; issues through
  `GET rest/api/3/search/jql` (`nextPageToken` paging, `updated >=` for a refresh), sub-tasks as subtasks, status → column by
  `statusCategory`, priority, due date, labels as tags, description and comments from ADF to safe Markdown
  (`JiraAdfRenderer`), issue links as dependencies, original estimate, time spent, people (`accountId`), watchers (detail
  call), comments, attachments, worklogs (`TimeEntryProviderInterface`), statuses, URL lookup, project search, issue types,
  completeness report. Rate limits (429 + `Retry-After`) go through `ProviderHttpClient` as for ClickUp.
- `CredentialScheme::Basic` (`basic`) with the non-secret options `site` (`https://<name>.atlassian.net`) and `email`;
  sent as `Authorization: Basic base64(email:token)` by the Jira adapter only.
- Optional `Sync\Provider\AttachmentUrlResolverInterface`: a provider whose attachment addresses need the credential
  hands out the short-lived download address just before the download (Jira: the redirect to its media host);
  `ProviderHttpClient::redirectLocation()` reads a redirect without following it.
- `InMemoryTaskProvider::jira()` (and the `$basicCredential` constructor flag): a Jira stand-in for e2e suites that checks
  the credential like the adapter.
- `task_board.sync.provider.jira` in the 7 catalogues; provisional Jira fixtures (`tests/Fixtures/Jira`) and
  `scripts/record-jira-fixtures.php` (`make record-jira-fixtures`) to record them from a throwaway site.

### Security

- The Jira adapter calls only the credential's site, and only when it matches
  `^https://[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.atlassian\.net$` (anything else: `unsafe_url`, before any request), with
  GET only and no redirect followed; the credential never reaches the attachment download, which stays on the
  allow-listed hosts (`*.atlassian.net`, `api.media.atlassian.com`, host-extendable). Search, id, comment, people and
  worklog paging are bounded and a token that comes back is refused.
- ADF is rendered from an allow-list of nodes and marks, every text escaped, link targets limited to http, https and
  mailto, code fences longer than any backtick run inside, depth and node budgets; the result is sanitized again.
- The import scope is per site (`jira:<16 hex of the site's SHA-256>`, audit ZGV-M1): issue ids repeat across sites, so
  two sites never share tasks, a relink to another site never updates the first site's tasks, and Jira CSV imports
  (scope `jira`) never collide. Only a file of the site is resolved with the credential; other addresses (external
  inline images) are downloaded as they are (ZGV-L1). A search answer without `issues` fails the deletions scan and the
  time window instead of looking complete (ZGV-L2). Table rows and cells count against the ADF node budget (ZGV-I2).
- A run whose credential names another site than the board's link (same connection reference, site changed) is refused
  before any request with `foreign_workspace` (audit ZGW-L1); a new site needs a new connection.
- `ProviderCredential::__debugInfo()` redacts the `email` option like the secret. ClickUp keeps refusing a `basic`
  credential with `unsupported_credential`.

## [3.11.1] - 2026-12-01

Target 3.11.1 (patch: audit ZGN follow-ups; Beacon Desktop client-API question recipients, CLIENTS 2026-12-01).

### Added

- **Client API question recipients.** `GET <prefix>/v1/tasks/{id}/questions/recipients` answers
  `200 {recipients: [{subjectId: "user:<public id>", label, user?}]}`: the people the caller may ask on the task, in the
  host resolver's order (`user` is the person shape of `assignees`, absent when the host gives no profile; external
  recipients are not listed). `subjectId` is opaque and goes back unchanged in `POST tasks/{id}/questions`
  `recipients[]`. Questions off, a hidden task or an older server: one `404 not_found`; a caller who may not ask (token
  level below `Comment`, or the person's right): `403 forbidden`. Translated through the existing
  `Api\Hook\TaskApiUsersInterface` (`find()` / `apiId()`, the port that maps assignees); no new host port.

### Changed

- **Client API questions speak of people by public id.** `POST tasks/{id}/questions` takes `recipients` as
  `user:<public id>` and translates each to the resolver's subject the person answers for; an unknown person or one the
  caller may not ask is `422 invalid_recipient` (`field: recipients`) and nothing is stored. For 3.10 clients, the
  resolver's own id of a candidate is still accepted as it is (no BC break). The question rows of the client API
  (`GET tasks/{id}/questions`, `GET questions/waiting`, the ask / answer answers) now show `recipients[].id` and
  `answer(s)[].subject_id` as `user:<public id>` (`null` for an external recipient or a subject that is no person) and
  `asked_by.id`, `answered_by.id`, `withdrawn.by.id` as public ids (or `null`), never the host's internal id. The Task
  API, MCP and the services are unchanged.

### Fixed

- **ZGN-L1.** The add-task dialog offers as parent only the tasks the user may edit (`taskEditDecider()`, the subtask
  route's rule), and the write checks `canEditTask()` on the parent again: a host's per-task deny or read-only is no
  longer bypassed (flash *you may not edit the chosen parent task*, nothing created).
- **ZGN-L2.** With `events.after_host_commit`, `TASK_ERASED` (eraser), `TASK_BOARD_CHANGED` (task mover),
  `TASK_REMOTE_ARCHIVED` / `TASK_REMOTE_RESTORED` (sync) and the `TASK_QUESTION_*` events go through `TaskEventDeferral`
  and wait for the application's commit (`HostCommitEventRelay::DEFERRED`): a rolled-back write is no longer announced
  by the realtime collector.
- **ZGN-L3.** The delete confirmation and `BoardDeleteCheckEvent::$taskCount` count every task the eraser erases,
  archived ones included (`TaskBoardEraser::taskCount()`).
- **ZGN-L4.** `TerminateTaskBoardDeleteContinuation` reads the board's provider link again before each slice after the
  response; a board linked since the delete was confirmed stops the deletion (warning logged, tasks and link kept).
- **ZGN-I4.** The board settings and delete forms force CSRF protection whatever the framework's forms default.
- **ZGN-I5.** The quick add's raw text is bounded (`TaskConstraints::QUICK_ADD_MAX_LENGTH`, 50 × 256 characters,
  blank lines included) before it is split, and the textarea carries `maxlength`.
- **ZGN-I6.** `manage/_edit_column_modal.html.twig` passes twig-cs-fixer (single-quoted separator).
- **ZGN-I8.** Two eraser runs on one board (a double delete, a delete during a continuation) take turns: each batch of
  tasks, and the columns with the board, are read and deleted in one transaction holding the board row's write lock
  (rolled back to the entry level on failure, original exception rethrown). No task is erased or announced twice, and a
  run that finds the board gone ends without a second `BOARD_DELETED`.
- Audit ZGS (folded in before the tag):
  - **L1** `POST tasks/{id}/questions`: a caller who may not ask is `403 forbidden` before any recipient is read (the
    `422` no longer tells a non-asker who is a candidate); an archived task still answers `409 task_closed`.
  - **L2** a resumed `TaskBoardEraser::emptyBoard()` / `deleteBoard()` call (with a cursor: the host's
    `board.delete_continuation`, a Messenger handler) whose board was linked to a provider since the run started throws
    `TaskLinkedToProviderException::forBoard()` before touching anything, instead of unlinking it
    (`TaskBoardSyncService::isLinked()`).
  - **L3** a recipient whose public-id and resolver-id readings name different candidates is `422 invalid_recipient`
    (`reason: ambiguous`); otherwise the reading that names a candidate wins.
  - **I3** the quick add's length counts a CRLF line break once (as the textarea's `maxlength`).
  - **I7** `TaskBoardSyncService`: the dispatcher of the remote archive / restore events no longer reuses `$events`.
  - **I2, I4, I5** documented (CONCURRENCY lock order and per-run counts; CLIENT-API people without profile).

### Documentation

- **ZGN-I1.** CONCURRENCY: a NULL-tenant board's slug has no unique-index guarantee on edit either.
- **ZGN-I2 / I3.** CONCURRENCY and `TerminateTaskBoardDeleteContinuation`: the continuation holds the worker after the
  response and runs with no current request; Messenger through `board.delete_continuation` is recommended for big
  boards.
- **ZGN-I7.** Tests: another tenant's board is `404` on the settings and delete routes (GET, dialog and page, POST).
- **`answerAsSubject()` and `version`.** USAGE: pass the question's `version` the page showed (the client API requires
  it since 3.10.0); without it only an open question is answered and an answered one is a conflict.
- CLIENT-API and OpenAPI document the recipients route, the `user:<public id>` shapes and `422 invalid_recipient`.

## [3.11.0] - 2026-12-01

Target 3.11.0 (Beacon request 2026-12-01: "manage boards and add tasks from the dashboard"; audit ZGI follow-ups).

### Added

- **Edit board (board settings dialog).** `GET|POST /tools/task-board/board/{boardId}/settings` (`routes.board_settings`,
  `nowo_task_board_board_settings`): the New board form's icon (`board.icon`), name and description, and the slug under
  *Advanced*. An on-demand UiKit remote dialog (`X-Nowo-Dialog: 1`, Save first), a full page otherwise
  (`templates.board_settings`, no JavaScript or a host link; BreadcrumbKit's trail wins with `breadcrumbsMode: auto`).
  The dialog posts the digest of the settings it showed (`Support\BoardSettingsDigest`): a board saved meanwhile is
  refused with 409 and a message, nothing written (REQ-RUNTIME-003 rule 4; the committed row is read with a write lock).
  An empty slug keeps the current one; another board's slug in the same tenant is refused (422), also when a concurrent
  write takes it (the unique index). The write is the new port `Service\TaskBoardSettingsEditorInterface`
  (`TaskBoardSettingsEditor`); `BOARD_UPDATED` names `name`, `icon`, `description` and `slug` in `changed`.
- **Delete board with the typed name.** `GET|POST /tools/task-board/board/{boardId}/delete` (`routes.board_delete`,
  `templates.board_delete`): what the deletion erases (the tasks; tracked time is kept, detached), the host's warnings,
  and the board's name to type again (trimmed, exact; `Form\TaskBoardDeleteFormType`, CSRF `task_board_board_delete`).
  *Delete board* stays disabled until the name matches (Stimulus `nowo-task-board-delete-confirm`; the server checks it
  again). A board that follows a provider is refused (unlink it first, as the Task API's `LIST_002`). The first request
  runs one slice of `TaskBoardEraser::deleteBoard()`; a big board is finished after the response
  (`Service\TerminateTaskBoardDeleteContinuation` at `kernel.terminate`, up to 15 slices, same person) with a flash that
  says so, or by the host's `board.delete_continuation` (`Service\TaskBoardDeleteContinuationInterface`, e.g. Messenger).
  The project's last board may be deleted (a first-board provisioner creates one on the next visit). Afterwards the page
  goes to the boards (`?boards=1`), never back to the deleted board.
- **`TaskBoardEvents::BOARD_DELETE_CHECK`** (`Event\BoardDeleteCheckEvent`): a host adds warning lines to the Delete
  board dialog or refuses the deletion with a reason (409, nothing erased). Access stays the manage decision.
- **Edit / Delete in board lists.** The board, list, Gantt and calendar headers and each row of the board index and of
  `_board_list.html.twig` (a host's "All boards…" switcher) offer *Edit board* and *Delete board* to whoever may manage the
  board (`TaskBoardResourceAccessChecker::canManageBoard()`, `BoardAccessCheckEvent::ACTION_MANAGE`). Twig:
  `nowo_task_board_can_manage_board(board)`, `nowo_task_board_manage_actions(board, targetPath)`; partials
  `_board_manage_actions.html.twig` and `_board_manage_dialogs.html.twig` (the two empty dialog shells; a host page with
  a board list includes it once).
- **Quick add of several tasks.** The *New task* box of a column (and of a list group) takes one task per line: a pasted
  list adds them all, in order, in that column, after one quota check (`count` = the number of lines); at most 50 lines of
  at most 255 characters (`TaskConstraints::quickAddTitles()`). Enter adds, Shift+Enter starts another line, an Enter that
  confirms an IME composition sends nothing, and the box of the same column has the focus again when the page comes back
  (Stimulus `nowo-task-board-quick-add`, sessionStorage). The box grows with its lines (`field-sizing: content`).
- **Parent on create.** The add task dialog chooses the column and, new, a parent among the board's active tasks (indented
  by depth; `TaskFormType` option `parent_choices`, `TaskFormData::$parentId`). A parent at `max_subtask_depth` is refused
  with the subtask message.

### Fixed

- **Realtime rows per board (audits ZGI-I1 – I3).** `TaskBoardChangeCollector` keys a change by type, task **and board**:
  a task changed on one board and moved to another keeps the new board's row; a deleted task drops every `task.changed`
  row of it; a restructure inside one board gives one row.
- **A failed Messenger message with `events.after_host_commit` (audit ZGI-L1).** Its collected changes are published
  (every one was committed: the relay drops a rolled-back write's events). Without the option they are still dropped and
  what an earlier handler of that message committed is only in `GET changes` (documented in CLIENT-API and CONCURRENCY).

### Documentation

- **Answer / withdraw versions (audit ZGI-I4).** CLIENT-API and API document that the Task API and MCP `answer` /
  `withdraw` accept a missing `version` (BC since 2.23.0: no check), while the client API requires it.

## [3.10.0] - 2026-12-01

Target 3.10.0 (Beacon Desktop BD-4, Beacon spec 267 blocks B–F; Beacon request 2026-12-01).

### Added

- **Realtime (contract C-3).** `GET <prefix>/v1/realtime` answers `{hubUrl, topic, token, expiresIn}` from the host's
  `ClientApi\Contract\TaskClientRealtimeInterface` (`client_api.realtime`): the topic is
  `/nowo-task-board/users/<public id>`; the bundle reads the JWT's claims and refuses (`500`, logged) any token that
  subscribes to anything but exactly that topic, carries a publish right, lives over 900 s or is unsigned, and a hub URL
  that is not `https://`. `me.features.realtime`.
- **Change publisher (FR-010 – FR-012).** Root key `change_publisher` (`Realtime\TaskBoardChangePublisherInterface`):
  `Realtime\TaskBoardChangeCollector` turns the bundle's task events into `TaskBoardChange {type, taskId, boardId, at}`
  (`task.changed`, `task.deleted`, `comment.added`, `question.changed`; ids only), one per type and task, and publishes
  them after the unit of work (`kernel.terminate`, `console.terminate`, after each Messenger message) in batches of 500;
  a failing publisher is logged and dropped, never failing the request.
- **Files (contract C-5).** `GET <prefix>/v1/tasks/{id}/files/{fileId}`: after the task check, the host's
  `TaskClientFileUrlResolverInterface` (extends `TaskClientFileResolverInterface`, on `client_api.file_resolver`) answers
  a signed URL; the bundle refuses one that is not `https://` or lives over 300 s. `{url, expiresAt, name, size, mime}`;
  anything else one `404`. `me.features.files`.
- **Comments and questions from the client.** `POST tasks/{id}/comments` `{text}`, `POST tasks/{id}/questions` (ask) and
  `POST questions/{id}/answer` `{options, otherText?, version}`, through the Task API's operations (`409 conflict
  {currentVersion}`, `question_withdrawn`, `task_closed`).
- **Per-kind budgets (FR-007, FR-008, contract C-7).** `Api\Hook\TaskApiKindRateLimiterInterface::consumeKind()` on the
  host's limiter: `write`, `create`, `comment`, `search`, `file` (bundle routes, client API and Task API), `preview` and
  `heartbeat` (host routes, `TaskClientApiListener::ROUTE_BUDGET`; a heartbeat spends only its own budget). `429
  {ok: false, error: "rate_limited", request_id}` + `Retry-After`.
- Audit ZGD (folded in before the tag): `POST questions/{id}/answer` requires `version` (L1); the collector also announces
  status changes, a provider sync's archive / restore, the tasks a column deletion moves, and the board a task left
  (L2); a failed Messenger message's changes are dropped, not announced (L3); CI gates (Igor notes, Rector).
- **`request_id` on every client API error** (the host's correlation id, Beacon spec 235).
- **Humans only: agents may raise a gate** (Beacon request 2026-12-01). `api.machine_may_tighten_humans_only` (default
  true): an `api` / `mcp` caller may set `humans_only: true` on a new column or from false to true; lowering a gate stays
  `403 STATUS_HUMANS_ONLY`; `API_WRITE.changedFields` names `humans_only`. `false` keeps the 3.9 rule.

### Changed

- A refused or unknown `source` on `POST tasks` is `403 source_forbidden` (contract C-6; was `422 source_not_visible`).
  Nothing is created, as before. See UPGRADING.

### Documentation

- CONCURRENCY: the recompute-second mirror case of the epoch (audit ZFT-v4-L1); realtime, comments, questions, budgets.
- UPGRADING: CLI, workers and web must share `date.timezone` and an NTP-synchronised clock (audit ZFT-v4-I2).
- CLIENT-API (Realtime and changes, Budgets, host routes' `ROUTE_BUDGET`), OpenAPI 3.10.0, USAGE, SECURITY,
  CONFIGURATION, API.

## [3.9.2] - 2026-12-01

### Fixed

- Audit ZFT-v2-L1 (Low): an imported entry whose "Updated" import was handled before its "Created" import (one
  entry's import events out of order) no longer ends undercounted. `TaskTimeTrackTotals::follow()` applies an
  authoritative "before" (`beforeIsKnown`, the import's previous task and duration) only to an entry TimeTrack wrote
  before the ledger's epoch; an entry written after it starts from nothing, so the totals end at what TimeTrack holds
  (900, not 900 - 600 = 300). Since the read port's `gone()` (3.9.1) an ownerless entry's row is never pruned, so a
  person mapped later and re-imported is still counted once. 3.9.0 and 3.9.1 behaved the same way. Regression test:
  probe V6.
- Audit ZFT-v3-L2 (Low): the same rule now applies to an entry TimeTrack's read port hides (ownerless, anonymised).
  The import listener passes the event entity's creation time (`follow(..., createdAt: ...)`, a new optional argument),
  and an unknown hidden entry written at or after the epoch starts from nothing. V6 on an ownerless entry now ends at
  900 too.
- Audit ZFT-v3-L1 (Low): `recompute()` (`nowo:task-board:time-track:recompute-totals`) writes the epoch one second after
  now. TimeTrack stores `created_at` in whole seconds and the rule is strict (`created_at < epoch`), so an entry written
  in the recompute's own second, already counted by the sums, is no longer taken as not yet counted. Its next import
  used to count it twice (1200 instead of 600, probe P3b).
- Audit ZFT-v-I4: the reconcile path is now also tested through TimeTrack's real Doctrine store
  (`TimeEntryQueryInterface::find()` and the store's `findById()` on TimeTrack's own entity manager over the same
  connection) — creation, correction, void and unvoid, a removal next to an ownerless entry, an entry written before
  the epoch (`created_at` read back from TimeTrack's column) and the out-of-order cases — on every database.

## [3.9.1] - 2026-12-01

### Fixed

- Audit ZFT-L1 / ZFT-L2 (Low): `TaskTimeTrackTotals` no longer trusts the order of TimeTrack's events. Under the
  ledger lock (task rows in ascending id, then the ledger row, as before) it reads the entry's current state through
  TimeTrack's public read port (`TimeEntryQueryInterface::find()`: task, seconds, void mark) and moves the totals from
  what the ledger row says the entry counts to what it counts now, so every event is an idempotent reconcile of one
  entry. A void and an unvoid of the same second handled the other way round no longer leave the entry uncounted for
  good (L1), and a void handled before the entry's `TIMER_STOP` / creation event no longer takes off time that was never
  counted (L2); a correction racing a void and replays end at TimeTrack's state too. An entry the ledger does not know
  counts nothing yet when TimeTrack wrote it after the ledger's epoch (a reserved ledger row written on first use), and
  its event's "before" when written earlier (counted by TaskBoard <= 3.8). When the ledger row or TimeTrack names a task
  the unit did not lock, the unit is rolled back and run again with it locked (at most 3 runs, then
  `TransientStorageFailure`). Without the read port, or for an entry it does not return (ownerless, anonymised), the
  3.9.0 rule applies. Clamp at 0 kept.
- Audit ZFT-I2: no ledger row is written for an entry that never counted on a TaskBoard task;
  `TIME_ENTRIES_REMOVED` now prunes the ledger rows of the removed entries (`TaskTimeTrackTotals::prune()`); the
  `READ_ONLY` assumption behind subtracting the removal's sums is pinned in `ImportedTimeAggregatorListener`.
- Audit ZFT-v-L1: a row is pruned only when TimeTrack's store confirms the entry is gone
  (`TimeTrackEntryStateReaderInterface::gone()`), never for an ownerless or anonymised entry the read port hides; and an
  import's "before" is authoritative for an entry without a ledger row (`follow(..., beforeIsKnown: true)`), so an
  ownerless import whose person is mapped later and re-imported is counted once (was twice).
- Audit ZFT-v-I1 / I2: `follow()` refuses the epoch's reserved id; inside a host's transaction a task that changed
  before the locks is a `TransientStorageFailure` at once instead of a rerun (the savepoint keeps the locks taken).
- `nowo:task-board:time-track:recompute-totals` also drops the ledger rows of the tasks it sets and moves the ledger's
  epoch, so a later change of those entries starts from the recomputed total instead of a stale row.

### Added

- Audit ZFT-I3: personal-data export section `voids_made` — the voids the person made on anyone's manual entries
  (entry id, task, `voided_at`, `void_reason`), exact id match (REQ-SEC-006); the `time_entries` erasure step clears it
  (`TaskBoardPersonalDataExporter::ALSO_ERASED_SECTIONS`). Void reasons are free text kept with the entry, like comment
  bodies (documented in SECURITY).
- `Service\TimeTrackEntryStateReaderInterface` / `TimeTrackEntryState` and `Bridge\TimeTrack\TimeTrackEntryStateReader`
  (registered with TimeTrack >= 2.5); `TaskTimeTrackTotals` takes it as an optional third argument.

## [3.9.0] - 2026-12-01

Target 3.9.0.

### Added

- Owner D-20261129-21: manual time entries are **voided, never deleted**. *Void* and *Restore* (unvoid) on the task's
  time list, each a dialog loaded on demand (`routes.task_time_void` / `task_time_unvoid`, GET + POST + CSRF,
  `TaskTimeVoidFormType`) with a required reason (1–500 characters). A voided entry stays listed, struck through and
  marked *Voided* with who, when and why, and counts in no total (`Task::getLoggedMinutes()`, the deviation, the Task
  API's manual minutes, the copy and move previews). New columns on `task_board_task_time_entries`: `voided_at`,
  `voided_by_id`, `voided_by_name`, `void_reason`; `TaskTimeEntry::isVoided()`, `getCountedMinutes()`, `getVoidedAt()`,
  `getVoidedById()`, `getVoidedByName()`, `getVoidReason()`.
- `Service\TaskTimeVoidService::void()` / `unvoid()` (public): its author or a board manager with the edit right, never an
  anonymised entry, never in a locked period; one conditional UPDATE in one transaction with the period-lock check
  (REQ-RUNTIME-003: of two concurrent voids exactly one changes the entry; a repeated call writes nothing).
  Refusals: `TaskTimeVoidRefusedException` (`not_found`, `forbidden`, `anonymised`, `period_locked`, `reason_required`).
- Audit: history rows `time_voided` / `time_unvoided` (minutes, reason, day) and post-commit events
  `TaskBoardEvents::TASK_TIME_VOIDED` / `TASK_TIME_UNVOIDED` (`TaskTimeVoidedEvent` / `TaskTimeUnvoidedEvent`, ids and
  scalars: entry, task, board, tenant, user, actor, minutes, day, reason, occurredAt, cause), relayed after the host's
  commit with `events.after_host_commit`.
- Task API: `POST /v2/team/{team_id}/time_entries/{timer_id}/void` and `/unvoid` (`reason` required) for the token's own
  entries; time entries answer `voided`, `voided_at`, `void_reason`. Optional time-store capability
  `Api\Hook\TaskApiTimeEntryVoidInterface` (implemented by `ManualTaskApiTimeEntries`; without it 403 `TIME_003`).
- Beacon D-20261129-07: `Task::$totalTimeSeconds` follows TimeTrack 2.5's `TIME_ENTRY_VOIDED`, `TIME_ENTRY_UNVOIDED` and
  `TIME_ENTRY_CORRECTED` from every channel (`Bridge\TimeTrack\TimeEntryChangesTotalListener`, registered only with
  TimeTrack >= 2.5): a void subtracts the entry's seconds, an unvoid adds them back, a correction moves the difference (old
  task − / new task + when the task changed; a voided entry moves nothing).
- `Service\TaskTimeTrackTotals` and the per-entry ledger table `task_board_time_track_counts` (entry id, task id,
  seconds counted, applied at): every TimeTrack change moves the totals by the difference only, under the task rows'
  locks (ascending id) with atomic clamped UPDATEs — idempotent, late events ignored, entries counted before 3.9.0 taken
  from the event's "before".
- docs/CLIENT-API.md "Host routes under the prefix": a host route under `<client_api.prefix>/v1` that sets
  `TaskClientApiListener::ROUTE_SCOPE` gets the client API's checks (guaranteed by `ClientApiHostRoutesTest`); the bundle
  routes no `notifications/…` path.
- Translations (7 locales) for void / restore, the dialog, flashes and history.

- `nowo:task-board:time-track:recompute-totals` (`--dry-run`, `--board`; TimeTrack >= 2.5): sets each task's tracked
  total to the sum of its non-voided TimeTrack entries, once, for a host that voided or corrected entries on TaskBoard
  <= 3.8 (audit ZFT-I1); `TaskTimeTrackTotals::recompute()`.
- Demo: migration `Version20261130120000` for the 3.9.0 schema (audit ZFT-L5).

### Changed

- **BC:** `routes.task_time_remove` (`TaskBoardManageController::removeTimeEntry()`) answers **410 Gone** and deletes
  nothing; the task page no longer draws a remove button (`removableTimeEntryIds` is always empty; the new
  `voidableTimeEntryIds` drives *Void* / *Restore*).
- **BC:** the Task API's `DELETE /v2/team/{team_id}/time_entries/{timer_id}` answers **410** `TIME_002` (was 403).
- `TimeSpentAggregatorListener` and `ImportedTimeAggregatorListener` move the total through `TaskTimeTrackTotals` (atomic
  UPDATE under the task's lock, ledger) instead of refreshing the task and saving it from PHP (REQ-RUNTIME-003: a
  concurrent change of the total could be lost); their constructors take `TaskTimeTrackTotals`.
- Personal-data export: `time_entries` rows carry `voided_at` and `void_reason`; erasing a user clears the
  `voided_by_id` of the entries they voided (and the name, with `forgetName`).
- Dev: `nowo-tech/time-track-bundle` `^2.5` in `require-dev` (runtime still `^1.23 || ^2.0`).
- Demo: Symfony 8.2.

### Fixed (audit ZFT, before the tag)

- ZFT-L3: a void or unvoid whose reason equals the entry's minutes ("30" on a 30-minute entry) is recorded in the
  history too (`TaskChangeRecorder` no longer skips `time_voided` / `time_unvoided` when old and new values match).
- ZFT-L4 (REQ-SEC-006): erasing a person clears `voided_by_id` only on rows whose id is equal byte for byte (look-alike
  ids a `*_ci` column also matches keep their voider), by primary key; loaded entries follow. `voided_by_id` and the
  ledger's `entry_id` / `task_id` are key columns (binary collation on MySQL / MariaDB).

### Deprecated

- `TaskTimeLoggerInterface::remove()` / `TaskTimeLogger::remove()`: no bundle route or API calls it any more (tracked time
  is voided); it will be removed in 4.0.

## [3.8.1] - 2026-11-29

### Fixed

- `TaskApiAudit` types its dispatcher with `Symfony\Contracts\EventDispatcher\EventDispatcherInterface` (was the
  component interface): Symfony 8.2 deprecates autowiring the component interface, so every container build of a host on
  8.2 logged a deprecation. Works on Symfony 7.4, 8.1 and 8.2. A dispatcher that cannot list its listeners is assumed to
  have one (the kernel's dispatcher always can). No behaviour change.

## [3.8.0] - 2026-11-28

### Added

- Host sections on the task page and panel: `templates.task_sections` (each `{ key, template, position, order, label,
  label_domain, icon }`, `position` one of `before_time`, `after_subtasks`, `before_relations`, `after_activity`) and
  tagged `Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface` services (tag
  `nowo_task_board.task_section_provider`, autoconfigured) returning `TaskSection` values for a `TaskSectionViewer`
  (user, task, board and tenant ids). A section without a label includes its template as it is; with a label it is drawn
  as a task section with that heading. Sections are shown only to a viewer who may view the task, of the request's tenant,
  and only those a provider returns for that viewer; a failing provider is logged and left out.
- Host tabs on the task page: `templates.task_tabs` (each `{ key, label, label_domain, icon, route, route_parameters,
  order }`, with `{taskId}`, `{boardId}` and `{tenantKey}` replaced in `route_parameters`) drawn after the task's own tab
  with UiKit's tabs partial (`level: secondary`). Deny by default: a tab shows only when a
  `Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface` service (tag `nowo_task_board.task_tab_visibility`,
  autoconfigured) allows it, and `TaskBoardEvents::TASK_TAB_CHECK` (`TaskTabCheckEvent`) can grant or deny it. A host
  page draws the same row with `@NowoTaskBoardBundle/manage/_task_tabs.html.twig` and its tab as `current`.
- Twig functions `nowo_task_board_task_sections(task)` and `nowo_task_board_task_tabs(task)`; block `nowo_task_tabs`.
- A section that fails to render (a missing template, a template or icon that throws) and a tab whose route cannot be
  built are dropped and logged at warning level (key, template or route name and the exception class); the task page
  and panel still render.
- Demo: a "Demo host section" (three UiKit chips) after the activity of every task page and panel.

### Changed

- PHP 8.6: `composer.json` allows PHP below 8.7 (was below 8.6). CI adds a forward-compatibility workflow with a
  PHP 8.6 cell and a Symfony 8.2 cell (both stable, no allowed failures).
- PHP 8.6: `spl_object_hash()` (deprecated in PHP 8.6) is replaced by `spl_object_id()` in the sync writer's fallback
  user id; a JSON error test accepts the PHP 8.6 message, which adds the error location.

### Documentation

- Spec Kit code inventory (`specs/001-baseline/code-inventory.md`) covers all 1179 production files: 13 files of 3.3.0 to 3.7.0 added, the removed `add-column-modal-controller.ts` row dropped, `FR-AUDIT-001` added, SC-001 and the coverage summary recounted.
- Spec Kit: `FR-SECTION-001` (host sections and tabs); the code inventory covers all 1191 production files of 3.8.0 (12 added), SC-001 and the coverage summary recounted.

## [3.7.0] - 2026-11-28

### Added

- **Correlation id on task history (Beacon spec 235 T003 / FR-004).** `TaskChangeHistory` gets a nullable
  `correlation_id` (`VARCHAR(64)`, indexed `task_board_change_history_correlation_idx`; `getCorrelationId()`), filled
  from the host's `Nowo\CorrelationContract\CorrelationIdProviderInterface::current()` (nowo-tech/correlation-contract
  ^0.1, new dependency), autowired when the host registers one; `NULL` otherwise. Not personal data: kept by an erasure.
  Schema change in UPGRADING.
- **Declared write channel.** When the host's `write_provenance_provider` says nothing, history rows, tasks and comments
  store the channel the bundle's entry point declares: board pages `web`, Task API writes `api`, client API `app`,
  import / sync commands `cli` (new `WriteChannel::Cli`). Call-scoped `Provenance\WriteChannelScope` (popped in
  `finally`, `kernel.reset` and the unit-of-work boundaries clear it), `#[Provenance\Attribute\AsWriteChannel]` on
  controllers (applied by `WriteChannelControllerListener`), `ScopedWriteProvenance` (the host's provider first). Every
  value fits the existing 8-character columns. Translations `task_board.history.channel.cli` (7 locales).
- **Client API `POST logout` (Beacon Desktop BDA13-L2).** `nowo_task_board_client_v1_logout`: `204` always when a Bearer
  token is sent (never an oracle), the host's new optional `client_api.token_revoker`
  (`ClientApi\Contract\TaskClientTokenRevokerInterface`) revokes that token only, then `TaskClientLoggedOutEvent`
  (`TaskBoardEvents::CLIENT_API_LOGGED_OUT`, ids only). No scope, account, context or budget check; a failing revoker is
  an error answer (retry). `me.features.serverLogout`. OpenAPI document updated (`ClientApiOpenApiTest`: 20 routes).
- **AuditKit timeline source (Beacon spec 235 T003).** `Bridge\AuditKit\TaskTimelineSource` (source `task_board`,
  subject type `task`) gives a task's history rows (`task.<change type>`, with `changes`, channel, token label and
  correlation id) and comments (`comment.added`, no body) to AuditKit 2.2's timeline merger. Soft dependency: registered
  and tagged `nowo_audit_kit.timeline_source` only when `Nowo\AuditKitBundle\Timeline\TimelineSourceInterface` exists
  (composer `suggest` nowo-tech/audit-kit-bundle ^2.2). The signed-in user must pass the task page's checks (task board
  access, the request's tenant, `canViewTask()`); other subject types (`user`, `scope`, `correlation`) give nothing, so
  it never reads across tasks or tenants. Keyset per `TimelineCursor::boundFor()` at whole seconds in the server's
  timezone; `TimelineCriteria` kinds, dates and correlation id (byte for byte; comments have none). Audit ZDX: up to
  1000 entries per call so the merger's 500 + 1 sees its next page, look-alike correlation ids never take a slot
  (keyset refill), rows read as arrays (nothing in the identity map), comments only with the comments repository.
- **Audit ZDX follow-ups.** Logout budgets as ChatKit's: per-IP failed-token budget before the resolver (`429`), a refused
  token counted and reported (`TaskClientApiDeniedEvent` reason `logout_unknown_token`, still `204`), a per-token logout
  budget (`logout:<tokenId>`, `429` + `Retry-After`). `cli` added to the Task API OpenAPI `channel` and `via` enums and to
  `TaskQuestionAnswer::VIAS`. `#[SensitiveParameter]` on `$bearer` of `TaskClientPrincipalResolverInterface::resolve()`
  and `TaskClientTokenRevokerInterface::revoke()` (no BC break for implementers).

## [3.6.0] - 2026-11-27

### Changed

- **Add task, add column and edit column load when they open** (owner rule 2026-11-23, every dialog loads its content on
  demand; the task page did since 2.31.0). The board and the calendar print three empty remote dialogs and their openers; the
  forms are the GET of three new routes, each with the access of its write: `task_new` (`/board/{boardId}/task/new`,
  pre-filled from `?column=`, `?due=`, `?taskTemplate=`; `?calendar=1&_target_path=` bring it back to the calendar),
  `column_new` and `column_edit` (`/board/{boardId}/column/{columnId}/edit`: the column's own values, its delete form and the
  host's delete warnings; a column of another board is a 404). The page carries no per-column data attributes any more and the
  board no longer builds `taskForm`, `columnForm`, `editColumnForm`, `columnDeleteForm` or `columnDeleteWarnings`.
- **Writes from those dialogs answer `204` + `X-Nowo-Redirect`** (create task, create / update / delete column), so the dialog
  closes and the page goes where the redirect went; a post without the dialog header keeps its redirect. The routes are in the
  `routes` configuration as `task_new`, `column_new` and `column_edit`.
- **New board and Import from file can load when they open**: `board_create` and `board_import` answer `GET` with their form as a
  fragment for a host that opens them in a UiKit remote dialog (the bundle's own index still renders the New board dialog
  pre-built, and the board header's Import stays a page link). The fragment is served when UiKit's remote dialog header (`X-Nowo-Dialog: 1`) is present (a plain `GET` of `board_create` goes to the index with the
  dialog open, the import page is unchanged), with the gates of their `POST`; an invalid post answers `422` with the form and its
  errors, a saved one `204` + `X-Nowo-Redirect`. A UiKit dialog request counts as a host dialog request for the create form
  (`board.create_dialog_header` stays for hosts with their own dialog).
- **Assets**: `AddColumnModalController` is removed; `AddTaskModalController` and `EditColumnModalController` keep only what
  the fragment and the page need. Rebuild `task-board.js` if you build your own copy.

## [3.5.0] - 2026-11-27

Target: 3.5.0.

### Added

- **`TaskBoardModuleForbiddenException`** (`Nowo\TaskBoardBundle\ClientApi\Exception`, BC-promised): the host's explicit
  signal "valid token, this person lost the Tasks permission" (Beacon spec 262 block B, Desktop permission parity). Throw
  it from `TaskClientPrincipalResolverInterface::resolve()` only, with the token's principal (never from
  `TaskBoardAccessCheckerInterface::canAccess()`: that port is shared with the web UI and commands). The client API then answers
  `403 {ok: false, error: "module_forbidden", message: "Tasks is not available for this account.", module: "tasks"}` with
  `Cache-Control: no-store, private` and no `WWW-Authenticate`, so the client hides the module and keeps its session.
  The audit event `TaskClientApiDeniedEvent` carries the reason `module_forbidden` (and the token id).

### Changed

- **The person's budget is consumed right after the token resolved** (audit ZDF-L1), before the access, scope and
  context refusals, so a client looping on a 401 or 403 is bounded per token. A request refused by one of those checks
  now spends one request of the budget (before: only requests that passed them).
- A disabled or anonymised account (`canAccess()` false, or the resolver returns null) still gets `401 invalid_token`,
  audit reason `account_inactive`, unchanged (audit ZDF-M1: only the explicit signal is a 403), and the account check
  always runs: an inactive account is a 401 even when the resolver signals (audit ZDH-L1).
- For client API calls, `TaskApiRateLimiterInterface::consume()` now receives the token's principal with an empty
  `where` (no context yet), since the budget is spent before the context is resolved (a limiter keyed on the token id
  is unaffected).

### Tests

- Inactive account 401; the signal 403 on a read and a write route, with audit reason and token id; the budget consumed
  before the refusal (and 429 first when spent); signal plus inactive account is 401; a signal with a principal whose
  user is not a security user is 401; a checker-thrown signal is still read as 403 (safety net, unit).

## [3.4.1] - 2026-11-27

Patch 3.4.1: follow-ups of the 3.4.0 client API re-audit (ZCS-v). No BC break for a host with a `kernel.secret`.

### Security

- **The client API refuses an empty `kernel.secret`** (audit ZCS-v-I4). Its cursors are sealed with keys derived from
  the secret; with an empty secret those keys are public, so anyone could read and forge cursors. With
  `client_api.principal_resolver` set, a literal empty (or missing) `kernel.secret` now fails the container build
  (`ClientApiSecretPass`), and a secret read from an env var that turns out empty fails when the cursor service is built
  (the first client API request), with a `LogicException` naming `framework.secret` / `APP_SECRET`. Hosts with a secret
  are not affected; hosts without one and the client API on were not safe (see UPGRADING).
- **Cursor length no longer tells a value's digit count** (audit ZCS-v-I2): the sealed plaintext is padded with JSON
  whitespace to a multiple of 32 bytes. Cursors issued by 3.4.0 still decode.

### Fixed

- **Emphasis conversion is linear** (audit ZCS-v-I1): `TaskTextTokens` keeps each emphasis pattern's leftmost match and
  asks a pattern again only when a span went past it; a pattern with no match is not asked again on that text, so each
  pattern tries each start position at most once per level (each start reads a bounded span body). An
  unclosed marker beside closed ones (`~~a _b_ ` repeated) no longer re-walks the rest of the line on every span: 64 KB
  of it now takes about 6 ms instead of about 0.55 s. The wall-clock unit test (0.5 s, flaky on slow runners) is
  replaced by a deterministic bound on the search start positions the patterns try.
- **The board list can be paged past a long board name** (audit ZCY-L1, since 3.4.0). `GET boards` keys its cursor by
  the lowercased board name, and a cursor refused string values over 191 bytes, so a page that ended on a name of 64+
  CJK (or 96+ accented) characters handed out a cursor its next call refused (`400 invalid_cursor`, or `400
  invalid_field` once the cursor passed the 256-character limit of query values). Cursor string values may now be up
  to 1024 bytes (`TaskClientCursor::MAX_VALUE_BYTES`), and a cursor (`cursor`, `before`, `since`) up to 3072
  characters (`TaskClientCursor::MAX_LENGTH`, was 1024; OpenAPI `maxLength` updated).

## [3.4.0] - 2026-11-27

Beacon's requests for 3.4.0 (owner-approved): the client API v1 for Beacon Desktop's Tasks module (BD-3b of
`BEACON_DESKTOP_TASKS.md`, Q-BD-20 … Q-BD-37), the personal-data export (Beacon WORKLIST), the token page's way back
to the import plan, and "Forget this person" on the People page (Beacon spec 208 E, owner decision 2026-11-26). No BC
break: every new option is off or additive, every new constructor argument optional and appended. **Schema change**:
two indexes (see UPGRADING).

### Added

- **Client API v1** (`client_api.*`, off by default; [CLIENT-API](CLIENT-API.md), OpenAPI 3.1
  [`openapi/task-board-client-v1.yaml`](openapi/task-board-client-v1.yaml) pinned by `ClientApiOpenApiTest`): a
  stateless facade at `<client_api.prefix>/v1` (default `/api/task-board/v1`, house rule `/<segment>/v<N>`) over the
  Task API's guard, operations, audit and idempotency store. Read routes (`task-board:read`): `me`, `my-tasks`
  (buckets overdue / today / upcoming / no_date / review / all, counts), `boards`, `boards/{id}`, `boards/{id}/tasks`
  (per-column cursor paging, list view sorts and filters), `tasks/{id}` (detail, `ETag`, lookup by number),
  `tasks/{id}/subtasks`, `tasks/{id}/comments`, `tasks/{id}/questions`, `questions/waiting`, `people`, `changes`
  (polling). Core writes (`task-board:write`): `POST tasks`, `PATCH tasks/{id}`, `POST tasks/{id}/move`,
  `PUT|DELETE tasks/{id}/members/{userId}`, `POST tasks/{id}/checklist-items`,
  `PATCH tasks/{id}/checklist-items/{itemId}`; `If-Match` required on changes (`428` / `409 conflict`),
  `Idempotency-Key` required on creates (the Task API's store and token scope, so `forget()` drops both).
- Ports: `ClientApi\Contract\TaskClientPrincipalResolverInterface`, `TaskClientContextPolicyInterface` (required),
  `TaskClientReferenceResolverInterface`, `TaskClientFileResolverInterface`, `TaskClientSourceLinkInterface` and
  `Link\TaskObjectLinkVisibilityInterface` (optional, deny by default); the stateless Symfony authenticator
  `nowo_task_board.client_api.authenticator` (`TaskClientAuthenticator`, `401 invalid_token`, never a redirect);
  `TaskClientApiListener` (scope, context, the person's budget, the error shape, `Cache-Control: no-store, private`,
  no cookie); `TaskBoardEvents::CLIENT_API_DENIED` (`TaskClientApiDeniedEvent`, ids and codes only).
- `ClientApi\Text\TaskTextTokens`: task text as `tokens/1` (ChatKit's format; headings, rules and task lists added),
  references and images resolved per reader (R2).
- `ColumnTransitionVia::APP` (`app`): the client API's channel; not a machine channel, so *humans only* columns let it
  in (Q-BD-24).
- `TaskApiWhere::tenantKeys()` / `boardIds()`, `TaskApiGuard::canSeeBoard()`,
  `TaskApiChecklistOperations::createItemTask()` / `itemOf()` / `updateItemTask()` / `checklistNameOf()` (additive).
- **Personal-data export** (RGPD Art. 15 / 20): `PersonalData\TaskBoardPersonalDataExporterInterface` (framework-free
  port, always registered, public) and UserKit's export section `task_board`
  (`Bridge\UserKit\TaskBoardUserKitExportProvider`, registered only when nowo-tech/user-kit-bundle is installed and
  `personal_data.user_kit` is true, the default). One section per account-erasure step
  (`TaskBoardPersonalDataExporter::ERASURE_SECTIONS`, pinned against `TaskSyncPeopleReassigner::ERASURE_STEPS` and
  `TaskRecurrenceManager::forgetAuthor()` by `PersonalDataExportTest`) plus the assignments and the custom field values
  the person set. Ids, dates and metadata; never a secret, a token, a connection reference or a body.
- **The token page's way back** (Beacon request): `Sync\Hook\TenantCredentialReturnAwareSourceInterface::
  tenantCredentialFormUrlWithReturn(TenantRef, string $provider, ?string $returnTo): ?string`, optional. When the
  credential source implements it, the import plan's Connect step passes its own path (checked with
  `OAuthReturnPath::isSafe()`); otherwise the link is `tenantCredentialFormUrl()` as before.
  `TenantCredentialSourceInterface` is unchanged.
- **"Forget this person"** on the People page (`sync.people_forget`, off by default; route
  `board_connection_people_forget`, `POST …/connection/people/{personId}/forget`): a UiKit confirm dialog (Cancel
  first) and a CSRF-only form per person shown, backed by `TaskSyncPeopleDirectoryService::anonymise()`. Allowed by a
  `TaskBoardEvents::SYNC_PERSON_FORGET_CHECK` listener (`SyncPersonForgetCheckEvent`, **deny by default**) on top of the
  connection-manage right; idempotent; logged and audited by id (`SYNC_PERSON_ANONYMISED`). Seven languages.

### Security (pre-release audit ZCS, no advisory: first shipped in 3.4.0)

- **ZCS-M1:** tokens/1 emphasis is linear and bounded (one pass per line; lines up to 4 KB, 16 KB and 256 spans per text,
  spans up to 2000 characters); a 64 KB adversarial description no longer exhausts memory or CPU.
- **ZCS-L1:** a context whose `whereFor()` is `everything()` is refused (`500 server_error`, logged).
- **ZCS-L2:** cursors are sealed with keys derived from `kernel.secret`; a changed one is `400 invalid_cursor`. The board
  list has no counts; `GET boards/{id}` counts only the open tasks the reader may open (`counts {open, capped}`).
- **ZCS-L3:** a checklist tick locks the column it enters before the item's row.
- **ZCS-L4:** the export lists a person only suggested to the user by ids.
- ZCS-I1 (form data built after the lock), I2 (exact id re-compare in the writes), I3 (`If-Match` in the idempotency
  fingerprint), I4 (64 KB cut on a character boundary, `truncated: true`).

### Changed

- `TaskSyncPeopleDirectoryService::anonymise()` (REQ-RUNTIME-003): one short transaction that locks the directory's row,
  then the person's, reads both as committed and anonymises only when no concurrent call did; the audit event after the
  commit, once; the lost-savepoint rollback (`TransactionRollback`), a closed manager reset (new optional
  `$managerRegistry`, appended).
- `TaskBoardConnectionController`: new optional `$peopleForget` and `$events` (appended).
- `TaskBoardRouteLoader`: new optional `$clientApiPrefix` (appended).
- `ImportPlanService::credentialFormUrl()`: new optional `$returnTo` (appended).
- Indexes `task_board_tasks_board_updated_idx` (`board_id`, `updated_at`) and `task_board_member_user_role_idx`
  (`user_id`, `member_role`) for `changes` and `my-tasks`.
- require-dev: nowo-tech/user-kit-bundle `^1.24`.

## [3.3.0] - 2026-11-26

Native custom fields from the ClickUp import, phase CU-3 of [design/CLICKUP_IMPORT.md](design/CLICKUP_IMPORT.md)
(Beacon D-20261124-07; owner decisions Q-CU-1 … Q-CU-16 of 2026-11-25: text, number and drop-down only, no overwrite
mode), and a *Custom fields* page per board. **Schema change** (three columns and a unique index on
`task_board_custom_fields`): see UPGRADING "To 3.3.0".

### Added

- Import plans, Fields step: one choice per ClickUp field — *Synced, read-only* (default), *Do not import* and, for
  `text` / `short_text`, `number` and `drop_down` fields, *Native field: create “name”* or an existing native field of
  the same type (the tenant's fields, and the board's own when every item fills the same existing board;
  `ImportPlanService::nativeTargets()`). Other types show *synced only*. The plan keeps the choices
  (`TaskSyncImportPlan::getNativeFields()` / `getFieldChoices()`; the 3.2 `field_map` list is still read) and the
  runner hands them to the board connection (option `nativeFields`, `TaskBoardConnection::nativeFields()`).
- Preview: the fields line (native / synced / not imported) and the fields of other types, listed as imported synced.
- `Sync\Field\SyncNativeFieldWriter`: the values of those fields land on the native fields. A created field carries the
  provenance marker `clickup:<field id>` (`TaskCustomField::getSourceRef()`, unique per board) and is found again by it on
  every re-import, whatever its name; drop-down options are followed by the provider's option id
  (`TaskCustomField::getSourceOptions()`), so renamed options stay the same option, new ones are added, and an option
  deleted here is never recreated (the value becomes a conflict note). **Re-import rule:** the provider's value is
  written only while nobody changed the task's value here since the last import; a value changed here — or one that
  existed before the provider had one — is kept and the provider's value is noted once in a comment (as the other
  fields' conflicts); an empty provider value never clears one. Run stats `fields.native_fields`,
  `fields.native_values`, `fields.native_conflicts`, `fields.native_misfit`, `fields.native_invalid`; warnings
  `native_field_refused` (the run's actor may not change the board's fields) and `native_field_unavailable`.
- `TaskCustomFieldManager::defineFromSource()`, `adoptSourceOptions()`, `sourceField()`; `TaskCustomField::markSource()`,
  `mapSourceOption()`, `getVersion()`.
- A board's *Custom fields* page (`TaskCustomFieldController`, templates `board_fields` / `board_field`, FormKit
  `TaskCustomFieldDefinitionFormType`, routes `board_fields`, `board_field_new`, `board_field_edit`,
  `board_field_delete`): the tenant's fields (read-only there) and the board's own — add (text, number, drop-down with
  options, one per line, colour optional), edit (options as rows: rename, recolour, remove; new ones added), delete
  (inline disclosure, no JavaScript needed). For users the restructure policy lets restructure the board (the board's
  manage right by default); the board and list views show the action to them. `web_ui.custom_fields_page: false` removes
  the routes and the action.
- `Field\TaskCustomFieldPersonalData` (public service): `exportByValue()`, `exportBoard()` and `eraseByValue()` for native
  values (RGPD Art. 15, 17, 20), next to the synced fields' `SyncFieldValueEraser`.
- `search_kit.custom_fields` (default `false`): the header search and the SearchKit `tasks` group also match the
  tasks' native text values.
- Multi-board export (CSV / XLSX): a last column *Custom fields* (`Name: value; …`), guarded against formula injection
  like the other cells.

### Changed

- REQ-RUNTIME-003: a field definition has a `version`. `TaskCustomFieldManager::update()` and `delete()` lock the
  field's row, read it again and raise the version; with the new `$expectedVersion` argument an edit or a delete made
  from an older version is refused (`TaskCustomFieldRefusedException::CHANGED`, nothing written). The page's forms send
  it. A refused definition (bad name or options) is now refused before the transaction starts.
- `TaskCustomFieldManager::trimDecimal()` is public (static).
- Requires UiKit `^2.74.1` and FormKit `^2.25.1` (their latest minors).

### Security (audit ZCF, before the release)

- ZCF-L1: the import lands values on an existing native field, and adds its drop-down options, only with the right the
  Custom fields page asks of the run's actor (`TaskCustomFieldManager::mayChange()`; `adoptSourceOptions()` takes the
  actor and asks the restructure policy). Otherwise it warns `native_field_refused`, leaves the definition untouched and
  keeps the values synced. The wizard offers only the fields its user may change (`nativeTargets($plan, $actor)`).
- ZCF-L2: an imported field deleted here leaves a tombstone (`task_board_custom_field_tombstones`,
  `TaskCustomFieldTombstone`; also when a board configuration drops it): a re-import does not create it again (warning
  `native_field_deleted`; ZCFv-L1: its values are not imported either) until *Import it again* on the Custom fields page (route
  `board_field_reimport`, `TaskCustomFieldManager::clearTombstone()`).
- ZCF-L3 (REQ-RUNTIME-003): the import reads and decides a task's values before writing them and writes through
  `TaskCustomFieldManager::setFieldIfUnchanged()` (no rollback when a person's change wins); the marker's field is inserted
  in a savepoint of its own, so a duplicate on the unique key is read again and never fails the sync page. Both losing
  sides are tested with a second process (MySQL, MariaDB, PostgreSQL) and in process on every database; the lock order is
  in CONCURRENCY.md.
- ZCF-I3: two ClickUp fields may not target one existing native field; conflict notes are keyed by field id.
- Any field that could not land on a native field (no right, unavailable) stays a synced, read-only field.
- ZCFv-L1: an imported field deleted here is not imported at all any more — neither native nor synced — until *Import
  it again*; the delete confirmation says so.
- ZCFv-L2 (REQ-RUNTIME-003): a definition's version is read by the locking read itself; a change made from a caller's
  transaction whose snapshot is older than the locked row is refused (`changed`), so an option merge or an edit never
  writes over a newer committed definition (two-connection test on MySQL, MariaDB and PostgreSQL). The import warns
  `native_field_changed` and imports those values at the next run.
- ZCFv2-L1: those promises hold for an incremental sync too. A run whose definition changed under it defers the tasks
  that carry the field (their remote date is reset, counter `fields.native_deferred`) and keeps the previous watermark,
  so the next run reads them again. *Import it again* clears the connection's watermark and resets every task's remote
  date (`SyncNativeFieldReread`, with `sync.enabled`): the next sync reads every task and brings the field and all its
  values back, also on the tasks that did not change in ClickUp.
- ZCFv3-L1 (REQ-RUNTIME-003): *Import it again* is refused (`TaskCustomFieldRefusedException::SYNC_RUNNING`, a flash
  on the page) while a sync of the board holds its run lock; the check runs under a lock of the connection row, so a
  sync cannot start between the check and the commit.
- ZCFv2-I1: the marker's field is hydrated by the locking read itself, so an older snapshot cannot hide it.
- ZCFv2-I2: deleting an imported field locks the board's row before the field's, as creating one does.
- ZCFv-I3: the marker's field is looked up again with a locking read under the board lock and after a lost unique key.
- ZCFv-I1: the new imported field's row is written in a named savepoint of its own, so a duplicate marker is read again
  on DBAL 3 without `use_savepoints` too (it failed the whole unit there); tested on DBAL 3 and 4.

### Known limitations

- ZCF-I1, ZCF-I2, ZCF-I4, ZCF-I6 and ZCFv-I2 (a synced fallback copy left after the field lands natively) are
  accepted for 3.3.0 and described in SECURITY.md (native custom fields).

## [3.2.0] - 2026-11-26

Import plans and the guided import from ClickUp, phase CU-2 of [design/CLICKUP_IMPORT.md](design/CLICKUP_IMPORT.md)
(Beacon D-20261124-07; owner decisions Q-CU-1 … Q-CU-16 of 2026-11-25), and a request budget per provider token.
**Schema change for hosts with `sync.enabled`** (two new tables): see UPGRADING "To 3.2.0". Opt-in pages
(`sync.plans.enabled: false` by default); see [sync.md](sync.md#guided-import-from-clickup-import-plans-since-320).

### Added

- Import plans (`Sync\Plan`): several boards from one ClickUp workspace in one resumable job. Tables
  `task_board_sync_import_plans` and `task_board_sync_import_plan_items` (`TaskSyncImportPlan`,
  `TaskSyncImportPlanItem`; attribute and XML mapping). Each item, once linked, is an ordinary board connection
  (badge, history, People page, completeness report, unlink).
- The guided import (`TaskSyncImportPlanController`, templates `import_plans` / `import_plan`, UiKit steps, dialogs
  and progress, FormKit `ImportPlanStepFormType`): connect → workspace → tree → boards → statuses → fields → people →
  preview → run → summary. Every step works without JavaScript, has its own CSRF token and checks the plan's
  `version` (a stale step is refused). The index page shows *Import from ClickUp* to users allowed to import.
- Board layouts (Q-CU-5): one board per list (default), one per folder (its lists as tags), or one board for the one
  chosen space, folder or list. New boards are created when the plan starts, each in one transaction with its item;
  existing boards of the tenant can be filled instead.
- One people directory per tenant and workspace for every plan board (Q-CU-6,
  `TaskSyncPeopleDirectoryService::directoryForTenant()`), and the option to stop after the first board is linked so
  people are mapped before tasks are imported.
- Re-import modes (Q-CU-8): *Update changed tasks* (default, the field-hash rule) and *Only add new tasks*
  (`SyncOptions::$createOnly`: imported tasks untouched, deletions not archived). No overwrite mode. *Re-import now*,
  *Retry the failed lists* and *Download report (JSON)* (ids and counts only) on the summary.
- Fields step: the provider fields of the chosen lists can be left out (`TaskBoardConnection::excludedFields()`,
  connection option `excludedFields`); the others are imported as synced read-only fields (native fields: CU-3).
  New optional `Sync\Provider\CustomFieldListProviderInterface` (ClickUp: `GET list|folder|space/{id}/field`).
- Preview (dry run from the provider, no write): tasks, subtasks, closed, archived, files, new columns per board
  (estimated beyond `sync.plans.preview_max_pages`), the requests and minutes at the token's rate, the host's board
  quota, and warnings: member token imports only its own time (Q-CU-15), workspace already imported by the tenant
  (Q-CU-12), another import of it running, people still to map.
- Plan runners (`Sync\Plan\ImportPlanRunnerInterface`): `InlinePlanRunner` (default; one slice per request, the
  progress page advances it) and the optional Messenger runner (`sync.plans.messenger.enabled`, off by default,
  Q-CU-9): message `RunImportPlanSlice` (ids only), handler `RunImportPlanSliceHandler` (re-queues itself with a
  delay while the plan is due). `sync.plans.runner` takes a host runner.
- `Sync\Http\ProviderRateBudget`: a shared request budget per provider token (`sync.rate_limit`, on by default):
  one-minute windows in a PSR-6 pool (default `cache.app`), sized from the last `X-RateLimit-Limit` (default 100) less
  a 10 % margin, keyed by an HMAC of the connection reference (never the token). `ProviderHttpClient::getJson()` takes
  an optional budget key; the ClickUp adapter passes `clickup:<connection ref>`.
- Tenant-level access check: event `TenantAccessCheckEvent` on `TaskBoardEvents::TENANT_ACCESS_CHECK`, action
  `import_plan`, and `TaskBoardResourceAccessChecker::canImportPlan()` — deny by default, granted to
  `security.manage_roles` holders (Q-CU-10).
- Optional host port `Sync\Hook\TenantCredentialSourceInterface` (on the `credential_resolver` service) and value
  object `ValueObject\TenantRef`: the connections, credential, token page and OAuth start of a tenant, before any of
  its boards exists. Without it the plan pages answer 404.
- Events `SYNC_IMPORT_PLAN_STARTED`, `SYNC_IMPORT_PLAN_FINISHED` and `SYNC_IMPORT_PLAN_FAILED` (`ImportPlanEvent`: ids
  and counts only).
- Configuration `sync.plans.*` (`enabled`, `runner`, `inline_slice_seconds`, `messenger.enabled`,
  `messenger.slice_seconds`, `keep_days`, `preview_max_pages`, `preview_max_requests`, `preview_seconds`, `max_items`), `sync.rate_limit.*` (`enabled`,
  `storage`, `default_limit`, `margin`), ten `routes.import_plan*` entries and `templates.import_plans` /
  `templates.import_plan`.
- `InMemoryTaskProvider::withFieldDefinitions()` and `failOn()` (tests and demos).
- Translations of the wizard in the seven locales.

### Changed

- Retention (Q-CU-13): finished plans and abandoned drafts are deleted after `sync.plans.keep_days` (90), pruned when
  a plan ends or a draft is created; the imported boards and tasks stay.
- Erasing a user (`TaskSyncPeopleReassigner::detachUser()`) also clears `created_by_id` / `started_by_id` of their
  plans; `ImportPlanStore::exportFor($userId)` lists them for an access request (ids, dates, states).

### Security

- REQ-RUNTIME-003: one active plan per tenant, provider and workspace (a unique lock key, taken in one
  compare-and-set with the plan's version); one worker per plan (a compare-and-set claim with a heartbeat, taken over
  after ten minutes); every wizard step is a compare-and-set on the plan's version; board creation and the item update
  share one transaction. Plans never hold a credential: the runner resolves it per slice through the host.
- The slices always run as the user who started the plan (`started_by_id`), never as whoever polls the progress
  page or presses *Resume* (audit ZBY-M1). At every board the runner checks again that this user exists, is enabled,
  still holds `import_plan` in the tenant and may connect and import into the board; otherwise the plan ends
  `failed` with code `actor` — no other user is ever substituted. `PlanRunRequest` and `RunImportPlanSlice` carry
  the plan id only.
- Fencing (audit ZBY-L2): the claim hands each slice a token (`run_token` column); heartbeat, report, hold and end
  are conditional on it, so a slice that was taken over cannot overwrite the plan or free the workspace lock. On MySQL
  and MariaDB, which count changed rather than matched rows, a write that leaves the row unchanged still counts as
  held (the guard is re-checked) — only for writes that can leave the row as it was, never for a status change.
  Cancel is one decision under the row lock (a waiting plan ends, a running one is asked), and a slice can no longer
  pause past a cancel: it ends the plan `cancelled` instead (audit ZBYv-L2). *Resume* is a compare-and-set on the
  status. `sync.plans.messenger.slice_seconds` is at most 300 (half the
  10-minute takeover window). Each wizard step is one transaction.
- The Tree step opens only levels listed from the plan's workspace, and the chosen containers are checked to belong
  to it (audit ZBY-L1): more containers than `sync.plans.max_items` are refused before any call, and the new optional
  `WorkspaceScopeProviderInterface` checks them in bounded calls — ClickUp reads the workspace's spaces once, then one
  call per list or folder (was three or more each, audit ZBYv-L1); other providers fall back to
  `PeopleProviderInterface::workspaceOf()`. The board quota is asked again for each board right
  before it is created (ZBY-L3). Provider errors of the Workspace and Fields steps are messages, and the preview reads
  at most `sync.plans.preview_max_requests` requests for `sync.plans.preview_seconds` (ZBY-L4). A re-import leaves a
  board linked again elsewhere alone, and adopts only a link made since the plan started (ZBY-I1). Starting a plan
  needs a connection the host offers to the starter (ZBY-I3). A connection that no longer works stops the plan
  (`failed: credential`); an outage pauses it (1, 2, 4, 8 then 15 minutes); a failed list never stops the others.
- Known limit (audit ZBYv-I1, fix planned for 3.2.x): plan item rows are not yet fenced by the run token; a slice that
  was taken over may write its current item's status once more. No task is imported twice (the board's run lock); see
  `docs/CONCURRENCY.md`.

## [3.1.0] - 2026-11-25

ClickUp OAuth connection, phase CU-1 of [design/CLICKUP_IMPORT.md](design/CLICKUP_IMPORT.md) (Beacon D-20261124-07;
owner decisions Q-CU-1 … Q-CU-16 of 2026-11-25). No schema change, no new configuration key. See UPGRADING "To 3.1.0"
and [sync.md](sync.md#connecting-clickup-with-oauth-since-310).

### Added

- `Sync\OAuth\ClickUpOAuthClient`: the stateless helper a host calls from its own start and callback routes:
  `authorizationUrl()` (constant consent URL, `state` always sent, redirect URI checked: `https://`, no user info or
  fragment; `http://localhost` only with `kernel.debug`), `exchange()` (POST with the client id, secret and code in the
  JSON body, no redirects, 10 s, 16 KiB cap, one printable `access_token`) and `describe()` (`GET /user` + `GET /team`:
  user id, name and authorised workspaces, never the e-mail). The bundle has no callback route and stores no token and
  no client secret (Q-CU-1 option A).
- `Sync\OAuth\OAuthState` (single-use `state`, 43 base64url characters, constant-time compare; a copy of TimeTrack's
  helper, no TimeTrack dependency, Q-CU-3), `OAuthGrant` (redacted, not serializable; optional `expiresAt` and refresh
  token, always null today, Q-CU-16), `OAuthIdentity`, `OAuthWorkspace`, `OAuthException` + `OAuthErrorCode` and
  `OAuthReturnPath::isSafe()`.
- `ProviderCredential::scheme()` and `Sync\Provider\CredentialScheme`: `options['scheme'] = 'oauth'` makes the ClickUp
  adapter send `Authorization: Bearer <token>`; without the option (or `personal`) personal tokens work as before.
- `Sync\Hook\OAuthConnectionStartInterface` (optional, on the `credential_resolver` service): the connection page links
  the host's start route as *Connect with ClickUp*, and as *Connect again* after `auth_failed` / `forbidden`.
- `ConnectionChoice` optional `kind` (`CredentialScheme`) and `workspaceIds`: OAuth connections are labelled "OAuth"
  in the picker.
- `ProviderErrorCode::UnsupportedCredential` (`unsupported_credential`) and translations (7 locales) for the new texts
  and the OAuth error codes (`task_board.sync.oauth.error.*`).
- Demo: a no-network OAuth stub of the host's two routes (`DemoClickUpOAuthController`), labelled demo-only (not a
  template).
- `OAuthErrorCode::RateLimited` (`oauth_rate_limited`, audit ZBT-L2).

### Security

- The ClickUp adapter refuses a credential with an unknown `scheme` before any request, and only ever sends `GET`
  (tested): ClickUp OAuth has no scopes or PKCE, so read-only is the adapter's rule; residual risk documented in
  sync.md (Q-CU-4).
- Audit ZBT (pre-release): `ClickUpOAuthClient::describe()` no longer uses the sync client's retry policy in the
  interactive callback: two GETs of at most 5 s each, no retry, no inline rate-limit wait (a 429 fails at once as
  `oauth_rate_limited`), no redirect, 2 MiB cap (ZBT-L2). The host recipe in sync.md now authorizes both routes in
  code (board connection managers only, re-checked before the exchange, `purpose` compared, `returnTo` limited to
  the board's connection page, deny path shown; ZBT-L1), and documents trusted hosts, the untraced client and the
  session-handler caveat (ZBT-I2, I3, I6).

## [3.0.0] - 2026-11-25

TaskBoard 3.0 (REQ-ARCH-001 rules 3 and 6): only what 2.x announced through deprecation notices is removed. See
UPGRADING "To 3.0.0".

### Added

- `ValueObject\TaskBoardSnapshot::of(TaskBoard $board)`: the public way to build a board's snapshot for the
  framework-free ports that take one (for example `SyncActorProviderInterface::actorFor()`, the replacement of the
  removed `SyncActorResolverInterface`). It uses the same mapping as the bundle's own ports (`Port\Snapshots`,
  internal), so the two cannot drift.

### Removed

- **BREAKING:** the application's-manager mode. `database.private_entity_manager` unset or `false` (deprecated since
  2.28.0 / 2.15.0) made every TaskBoard write flush `database.entity_manager`, the application's manager. TaskBoard now
  always reads and writes through its private entity manager (as with `true` since 2.15): your pending changes are no
  longer flushed by TaskBoard. The host-flush probe of 2.28 (`Doctrine\TaskBoardHostFlushProbe`, internal), its notice
  and the 2.27 code that detached only the unreferenced TaskBoard rows from the application's manager
  (`Doctrine\RolledBackHostRows` and the host branch of `Doctrine\BundleEntityDetacher`, internal) are gone.
- **BREAKING:** the 22 entity-typed host interfaces of 2.14 (deprecated since 2.15.0): `Api\Hook\TaskApiAuthenticatorInterface`,
  `TaskApiAttachmentsInterface`, `TaskApiTimeEntriesInterface`, `Assignee\TaskAssigneeProviderInterface`,
  `Comment\TaskCommentCauseLabelerInterface`, `TaskMentionCandidatesResolverInterface`,
  `History\TaskChangeCauseLabelerInterface`, `Import\BoardAwareTaskImportUserResolverInterface`,
  `TaskImportLinkLookupInterface`, `Move\TaskBoardTargetsInterface`, `View\TaskBoardDefaultViewResolverInterface`,
  `Tenancy\FirstBoardProvisionerInterface`, `Sync\Hook\AttributionOnlyResolverInterface`,
  `ImportedTimeEntrySinkInterface`, `OwnerlessTimeEntrySinkInterface`, `InlineImageRewriterInterface`,
  `PeopleInviterInterface`, `ProviderCredentialResolverInterface`, `SyncActorResolverInterface`,
  `SyncLimitCheckerInterface`, `SyncPersonResolverInterface`, `TaskAttachmentStorageInterface`. Implement their 2.15
  framework-free twins (same configuration keys). The bundle's own defaults and gates use internal seams
  (`Port\Internal\*`, `@internal`).
- **BREAKING:** the entity getters and public entity properties of the events (deprecated since 2.15.0 / 2.29.0):
  `getTask()` of the task events and `TaskAccessCheckEvent`, `TaskMovedEvent::getFromColumn()` / `getToColumn()`,
  `TaskMemberAddedEvent::getMember()`, `TaskCommentEvent::getComment()`, `TaskMentionEvent::getComment()`,
  `BoardAccessCheckEvent::getBoard()`, `ColumnSetQueryEvent::getBoard()`, `ColumnSetAccessCheckEvent::getColumnSet()`,
  `BoardListQueryEvent::getSubject()`; the public `$board` of `BoardCreatedEvent`, `BoardUpdatedEvent`,
  `TaskBoardQuotaCheckEvent` and the sync events, `$task` of `TaskRemoteArchivedEvent` / `TaskRemoteRestoredEvent`,
  `$user` of `ColumnDeleteCheckEvent`, `$actor` of the column events, `$person` / `$task` of
  `Sync\Time\ImportedTimeEntryCandidate` (now private; constructors unchanged).
- **BREAKING:** `TaskBoardEvents::BOARD_LIST_RESULT`, `TASK_LIST_QUERY`, `TASK_LIST_RESULT`, `TASK_READ_ONLY_RESOLVE`,
  `MEMBER_LIST_QUERY` (deprecated since 2.10.0, never dispatched) and `Api\TaskApiWhere::reachesBoard()` (2.15.0).
- **BREAKING:** the 2.0 layout bridge (`manage/_legacy_layout.html.twig`, the Twig functions
  `nowo_task_board_legacy_layout()` / `nowo_task_board_legacy_blocks()`, `Ui\TaskBoardPages::LEGACY_ADMIN_BRIDGE` /
  `legacyLayout()` / `legacyBlocks()`): a `web_ui.layout_template` without the UiKit
  canonical blocks now fails when a page is rendered, naming the layout. The Twig function
  `nowo_task_board_btn_class()` and `TaskBoardTwigExtension::buttonClass()` (deprecated since 2.0.0).
  `TaskBoardExtension::unsetPrivateEntityManagerNotice()` (the 2.28 notice text).
- **BREAKING:** the 2.30 inline dialogs (deprecated since 2.31.0): the task page partials ignore `memberForm`,
  `linkForm`, `priorityForm`, `dependencyForm`, `subtaskImportForm` and `timeEntryForm`; the board pages no longer pass
  `restoreForms` / `columnSetDeleteForms`; `TaskQuestionView::section()` lost `$withForms` and the cards their
  `answerForm` / `withdrawForm` / `publishForm`.
- **BREAKING:** the configuration keys `firewall` (deprecated since 1.7, no effect; also the parameter
  `nowo_task_board.firewall`), `templates.layout` and `templates.css_framework` (2.0.0). Each fails the build naming
  its replacement.
- **BREAKING:** `Bridge\TimeTrack\TaskBoardTaskProvider` and `TaskBoardTeamContextProvider` (deprecated since 2.28.0)
  and the extension's `TIME_TRACK_LEGACY_TASK_PROVIDER` / `TIME_TRACK_LEGACY_TEAM_PROVIDER`: TimeTrack asks
  `nowo_task_board.task_provider` / `team_context_provider` (its 1.23 directories). Works with
  `nowo-tech/time-track-bundle` `^1.23 || ^2.0`.

### Changed

- **BREAKING:** `database.private_entity_manager`: `false` fails the build; `true` is accepted as a deprecated no-op
  (removed in 4.0). The parameter `nowo_task_board.database.private_entity_manager` is always `true`.
- **BREAKING:** a service that still uses a removed host interface fails the container build (new internal
  `DependencyInjection\Compiler\RemovedPortsPass`, run before optimization at priority 1000 and again at 99): an alias
  or a decorator of a removed id, an autodiscovered class that implements one (Symfony would drop it silently, and a
  host decorator that restricted access would vanish), and the service a port's configuration key names.
- The private manager refuses, with a clear message and before anything is written: a TaskBoard row the application's
  manager holds handed to a TaskBoard write that persists it (was a duplicate INSERT), an application user not saved yet
  on a TaskBoard row (was Doctrine's "A new entity was found through the relationship"), an object of the wrong class on
  a to-one, and a reference that cannot be found. A TaskBoard row the application's manager holds, set on a to-one of a
  new TaskBoard row, is re-resolved by id (audit lessons XS / W1-2).
- The import link lookup (no configuration key): a host aliases `Import\TaskImportLinkFinderInterface` to its service
  (in 2.x it aliased the removed `Import\TaskImportLinkLookupInterface`); `TaskBoardPortsPass` then asks it through its
  gate. Without the alias the bundle's `DoctrineTaskImportLinkLookup` answers, as before.
- Audit ZAS-1 / ZAS-2: the write services `TaskManager`, `BoardColumnManager`, `TaskMemberAssigner`, `TaskTimeLogger`,
  `TaskDependencyManager`, `TaskLinkAttacher` and `TaskCommentManager` read a board, task, column or comment that the
  application's manager holds again by id at their entry (new optional constructor argument, autowired): TaskBoard
  writes its own copy and never changes the application's instance or its collections, so the application's next flush
  neither fails on TaskBoard's new row nor writes a row TaskBoard wrote or refused.
- Audit ZAS-V1: the same re-read at the entry of `TaskBoardEditor::update()`, `TaskTimeBillableService::change()`,
  `ColumnSetManager::applyToBoard()` / `delete()`, `TaskBoardEraser` (`eraseTask()`, `emptyBoard()`, `deleteBoard()`),
  `TaskQuestionManager` (ask, answer, withdraw, publish), `TaskCustomFieldManager` (define, update, delete, setField,
  setFieldUnlessChanged, followBoardMove), `TaskRecurrenceManager` (create and the series writes), `TaskTemplateManager`
  (createForBoard, update, delete, replaceAll), `TaskMover::move()`, `TaskBoardFolderManager` (update, delete,
  moveBoard, applyColumns), `BoardConfigurationApplier::apply()`, `BoardColumnsApplier::apply()`, `TaskCopier` (copy,
  copyChecked) and `Sync\TaskBoardSyncService` (link, updateStatusColumnMap, unlink, run, runLinked). `TaskBoardEraser`
  dispatches `TaskErasedEvent` (whose storage refs the host deletes) only after the flush that deleted the task
  succeeds: a failed erase no longer makes the host delete the files of a task that still exists.
- Audit ZAS-W1 / ZAS-W2: the people and sync-field writes `TaskSyncPeopleReassigner` (reassign, cancelReassign),
  `TaskSyncPeopleDirectoryService` (anonymise, markReviewed, applyMapping), `PeopleMappingService` (save,
  markUnmappedAsFormer) and `SyncFieldValueEraser::eraseField()` read a person, directory, board or task the
  application's manager holds again by id too, so an anonymisation or an erased field line is really written before its
  audit event or count; `TaskImportOrchestrator::import()` re-reads the board and parent task it is given. A service
  built by hand without the manager keeps the 2.x behaviour.
- Audit ZAS-X1 / ZAS-X2: `TaskSyncPeopleDirectoryService::directoryFor()` (the connection) and `pruneDirectory()` (the
  directory) read a row the application's manager holds again by id too, so the directory is attached and the pruned
  people and directory are removed for real. Host-held DB tests now also cover `reassign()`,
  `PeopleMappingService::save()` and `TaskImportOrchestrator::import()`.
- Audit ZAS-V2: a TaskBoard row the application persisted but did not flush is refused as `… not saved yet. Flush it
  first …` instead of `… no longer exists`.
- Audit ZAS-3: with TimeTrack 2.0, a TimeTrack scope port that is not served as `TimesheetScopePolicyInterface` fails
  the build (new internal `DependencyInjection\Compiler\TimeTrackScopePortPass`) instead of resolving the scope of
  manual entries to nothing. CI: a job runs the suite against TimeTrack 2.0.
- `Number\TaskNumberBackfiller`: the `$logger` argument (2.27, for the removed mode) is ignored (deprecated, removed in
  4.0).
- `composer.json` `conflict`: `nowo-tech/time-track-bundle` `<1.23 || >=3.0` (TaskBoard 3.0 is tested with TimeTrack
  1.23+ and 2.x; an untested TimeTrack 3 is refused, audit ZBG-L2).
- `docs/UPGRADING.md`: the 3.0 section is headed `## To 3.0.0` (anchor `#to-300`), the name every 3.0 error message
  points to; the release promotion keeps it (audit ZBG-I2).
- Code style (REQ-CS-009): the PHP-CS-Fixer ruleset is `@PER-CS` + `@PER-CS:risky` instead of `@PSR12` (`@Symfony` and
  the house overrides stay; the fixer changes no file). The Flex-managed `demo/*/config/bundles.php` and
  `reference.php` are excluded from the finder.

### Fixed

- Audit ZBG-L1: when `sync.actor_resolver` names a factory-built or synthetic service (class unknown at compile time),
  the public `SyncActorProviderInterface` alias now resolves to that service through a fail-closed factory
  (`Port\Ports::actorProvider()`, internal): a service that does not implement `SyncActorProviderInterface` throws a
  `LogicException` naming it. Before, the alias stayed on the bundle's more permissive default resolver
  (`ConnectionCreatorActorResolver`), so a host handler that injected it bypassed the configured rule (since 2.15.1).
- Audit ZBG-I1: the help text of `events.after_host_commit` describes 3.0 (the default stays `false`; no mention of the
  removed application's-manager mode).
- Browser console (REQ-ASSETS-005): the `📦 [task-board] script loaded, build: …` line is printed once per page, also
  when the script runs twice (a Turbo visit, two copies of the bundle).

### Kept

- `Dto\TaskMemberFormData::$user` (announced for 3.0 in a 2.29 docblock only): kept; a 3.x minor deprecates it at
  runtime and 4.0 removes it. `events.after_host_commit` keeps `false`; 4.0 flips it after a 3.x notice.
- `TaskImportOptions::$skipExisting`, `TaskImportFormData::$skipExisting` and the import command's `--force`
  (`@deprecated since 1.22`, ignored): kept; a 3.x minor deprecates them at runtime and 4.0 removes them.

### Security

- 2.x support: after 3.0.0 the 2.x line receives security fixes for 6 months (Moderate and above backported to the
  last 2.x minor; Low fixed in 3.x only).

## [2.32.0] - 2026-11-23

### Added

- Beacon request, **a cheap *to answer* count for a menu badge**: `TaskQuestionView::countToAnswer()` answers how many
  rows *My open questions* lists in its `to_answer` tab (`mine()`) for the signed-in viewer, with the same rules: the
  viewer's subject ids (compared byte for byte, REQ-SEC-006), the tenant rule (deny by default: 0 on a tenant URL that
  does not resolve for the viewer; outside one, boards of tenants the resolver opens to them by key) and
  `canViewTask()`. It reads no question and builds no URL: one query reads the boards of the viewer's open questions,
  each passes the board rule (BOARD_ACCESS_CHECK, the viewer's teams read once); without a TASK_ACCESS_CHECK listener one
  query counts on the boards the viewer may see. On the other boards (on every board with such a listener) one query
  reads the candidate tasks with their members, each is decided in PHP exactly as `canViewTask()` decides it
  (TASK_ACCESS_CHECK, the board, then the participants compared byte for byte: audit ZAK-1), then one query counts on
  the visible ones. The number of queries does not grow with the number of open questions (tested at 5 and 300). Unlike
  the list, the count is not cut at `TaskQuestionQuery::MY_QUESTIONS_CAP` (500) candidates.
  - `Question\TaskQuestionCountsInterface` (public alias of the view, with `task_questions.enabled`) for a DDD host's
    badge; the bundle implements it, hosts do not.
  - Twig: `nowo_task_board_my_questions_count()` (0 with the feature off).
  - `TaskQuestionQuery::boardsOpenForSubjects()`, `tasksOpenForSubjects()`, `countOpenForSubjects()`,
    `countOpenOnTasks()` and `TaskBoardResourceAccessChecker::taskListenersMayDecide()`.
- **Console**: `task-board.js` (the same build time is still stamped on `<html data-task-board-build>`) logs one line on load, `📦 [task-board] script loaded, build: 2026-11-23 14:05 UTC`, with the house `createBundleLogger`. The build time is read from the committed `build-info.json` (`{sourceHash, builtAt}`): it is reused while the sources are unchanged and renewed only when they change, so rebuilding unchanged sources never rewrites the committed assets (no wall-clock stamp, no user data). Quiet switch: `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` prints nothing; the default is unchanged.

### Fixed

- *My open questions*, tab *Asked* (`TaskQuestionQuery::openAskedBy()`, the page, the widget and `mine('asked')`):
  the asker is bound as `TaskBoardUsers::parameter()` (the user entity in relation mode, so Doctrine converts its id with
  the id's own type) instead of its id as a string. With `database.user_reference: entity` and a user key stored as
  binary (a binary Uuid), the tab listed none of the viewer's questions (audit ZAK-2; fails closed, no leak). The rows
  are still compared exactly in PHP.
- A `_target_path` with dot segments (`/tools/task-board/../x`, `%2e`) no longer turns a committed dialog write into a 500 (audit TB-L1). `safeTargetPath()` (manage and menu controllers) and `TaskQuestionController::targetPath()` validate the target with UiKit's `RemoteDialogTarget::tryPath()` (same rules as the dialog redirect); a refused target falls back to the default task URL, so the dialog closes normally and the user is not invited to submit a second time (a duplicate time entry).

## [2.31.0] - 2026-11-23

### Changed

- Owner rule 2026-11-23 (symfony-beacon), **every dialog loads its content on demand**: hidden per-row forms had made
  one Beacon page 474 MB in dev and the FrankenPHP workers ran out of memory. The task page (and the task panel) no
  longer renders the body or the form of a dialog the user has not opened. It carries one empty UiKit
  `remote_form_dialog` (`data-testid="nowo-task-dialog"`), and each opener is a real link to the dialog's own page: the
  GET of its write route, which now also answers GET (paths and names unchanged):
  - People: `task_member` (`/task/{taskId}/member`), with the per-member remove forms only inside it;
  - Priority: `task_priority`; Import subtasks: `task_import` (with its format help); Log time: `task_time`;
    Add dependency: `task_dependency`; Add link: `task_link`; Edit link: `task_link_update` (filled on the server,
    with Remove link);
  - Questions (with `task_questions.enabled`): Answer, Withdraw and Publish decision are links to the GET of
    `task_question_answer`, `_withdraw` and `_publish`; a card renders no form. The answer and withdraw links carry
    the version the card showed (`?version=`), so an answer written after a newer one is still refused however late
    the dialog was opened (REQ-RUNTIME-003 unchanged).

  With `X-Nowo-Dialog: 1` (UiKit's remote dialog; the configured header name is honoured) a dialog route answers the
  fragment (`Vary: X-Nowo-Dialog`), else a page with the same form (`manage/dialog/page.html.twig`), so the link works
  without JavaScript. A post from the dialog answers `422` with the form and its errors in place when it is invalid
  (time, link, member, dependency, subtask import, answer, withdraw), and `204` + `X-Nowo-Redirect` once saved (the
  same target and flash as a page post). Each dialog route applies exactly the access decision of its write (404 for
  a task or link the user may not find, 403 without edit rights, the import and question rights). CSRF tokens, the
  409 lock conflicts and every answer to a request without the dialog header are unchanged.
- The list's archived tasks share one CSRF-only Restore form (`restoreForm`; each row's button posts it with its own
  `formaction`) instead of one form per row built in the controller; the Apply column set dialog does the same for
  the delete buttons (`columnSetDeleteForm`, `columnSetDeletable`).
- Measured with 50 rows (functional kernel, before → after): task page with 50 members and 50 links 266,964 → 164,250
  bytes, 67 → 9 forms, 7 → 1 dialogs (empty); task page with 50 questions (a recipient) 364,146 → 269,475 bytes, 67 → 9
  forms; list with 50 archived tasks 70,933 → 62,816 bytes, 55 → 6 forms (`tests/Functional/LazyDialogsTest`).

### Deprecated

- Template variables kept for host templates, removed in 3.0: `restoreForms` and `columnSetDeleteForms` (always empty
  now), `memberRemoveForms` on the task page (empty; the members dialog has its own). The task page no longer passes
  `memberForm`, `linkForm`, `linkRemoveForm`, `priorityForm`, `dependencyForm`, `subtaskImportForm` and
  `timeEntryForm`; a host template that still passes them to the bundle's partials gets the 2.30 inline dialogs
  (deprecated). `TaskQuestionView::section()` builds the 2.30 per-card forms only with `withForms: true`
  (deprecated). See UPGRADING.

### Added

- `manage/dialog/fragment.html.twig`, `manage/dialog/page.html.twig` and `manage/dialog/_cancel.html.twig`; the
  partials `_task_time_dialog.html.twig`, `_task_dependency_dialog.html.twig` and `_task_question_dialog.html.twig`;
  `TaskQuestionView::dialogForm()` and the card keys `answerUrl`, `withdrawUrl`, `publishUrl`. The task dialog
  partials render their body and `[data-nowo-ui-dialog-actions]` with `dialog_fragment: true`.

### Fixed

- REQ-RUNTIME-003 (lost update): two people saving the task edit form of the same task silently lost the first save:
  the form posts every field, so the second save wrote back the title, description, priority, estimate, dates, tags
  and colour it had loaded. The edit form now posts the content digest of the task it showed (hidden `baseDigest`,
  rendered by `form_end()`, no template change). `TaskManager::update()` refuses a save whose task no longer has that
  content, and, under the task's row lock (columns first, then the task), one whose revision moved between the
  request's load and its lock. The person sees "The task changed meanwhile: nothing was saved. Try again." (the
  existing `task_board.flash.task_changed_meanwhile`) and the page shows the task as it is now; nothing of the
  refused save is written or recorded in the history. A card only moved meanwhile still saves the edit and stays where
  it is (2.2.1 behaviour). Writes without a digest (the Task API, `TaskCommandsInterface`, host forms built without the
  new `base_digest` option) are unchanged. Additive API: `TaskFormData::$baseDigest`, the `base_digest` option of
  `TaskFormType`, `Support\TaskContentDigest`, and the internal SPI `Service\TaskRevisionLockInterface`
  (implemented by `DoctrineOrmOrderedRowLock`). No schema change. Tests: `tests/Functional/TaskEditFormRaceTest`
  (stale form, a save committed between load and lock, a second process holding the row, a lock wait, a deleted task;
  the two-connection cases on MySQL 8.4 / 9, MariaDB 11.4 and PostgreSQL 16).
- REQ-RUNTIME-003 (lost update, since 2.19): the task edit form's custom fields compared the posted value with the
  stored one, so a form left open wrote its old value back over a change someone made meanwhile. The edit form now
  posts the values it showed (hidden, unmapped `customFieldBase`; no template change). A field the person did not
  touch is never written; a field the person changed that someone else changed too refuses the whole save before
  anything is written ("The task changed meanwhile: nothing was saved. Try again."); a change committed between those
  checks and the field's write is not overwritten (the field is skipped with the new warning
  `task_board.custom_field.changed_meanwhile`, all 7 locales). Every custom field write
  (`TaskCustomFieldManager::setField()`, the Task API's `POST /v2/task/{id}/field/{field_id}`, the form) now locks the
  task's row before reading the value, so two writes of one field run one after the other (no lost update, no
  duplicate first value on the unique key). New `TaskCustomFieldManager::setFieldUnlessChanged()`. Host forms without
  the shown values keep the 2.30 behaviour. No schema change. Tests: `tests/Functional/Field/CustomFieldEditRaceTest`
  (a second process holding the task's row on MySQL 8.4 / 9, MariaDB 11.4 and PostgreSQL 16).
- The board import form showed the raw key `task_board.import.form.file_invalid` instead of "Upload a valid CSV or JSON export (max 20 MB)." when the uploaded file had a wrong type: Symfony translates constraint messages in the `validators` domain, and the text only existed in `NowoTaskBoardBundle.<locale>.yaml`. The same key-as-text applied to `task_board.sync.browser.pick_list` ("Choose a list.", the link form's list field), which is not shown today because the connection controller turns an invalid link form into the `task_board.sync.flash.pick_list` flash. Both now ship in `validators.<locale>.yaml` (de, en, es, fr, it, nl, pt; text unchanged) and are removed from the bundle domain. **Overrides:** a host that overrode these two keys in `NowoTaskBoardBundle.<locale>.yaml` never took effect on them; put them in `validators.<locale>.yaml`.

### Tests

- Regression test: every dotted literal passed as a constraint message in `src/` (outside controllers) exists in the `validators` catalogue of every shipped locale, and the import and link forms render translated text in each locale. `TranslationKeysTest` no longer expects those constraint-message keys in the bundle domain (it asked for the wrong domain, which is how the bug passed review); they are checked against `validators` instead.

### Changed

- CI only: new `release-gates` job (full mode, after PHPStan) runs the four `make release-check` gates on every PR and push: `rector-dry`, `validate-phpdoc`, `validate-translations` and `check-twig-extra`, so a green CI can no longer fail at release time.
- Internal, no behaviour change and no public signature change: `make rector-dry` is clean again. Applied Rector's internal refactors: private static helpers made non-static, `!== null` on object-typed values written as `instanceof`, `'strval'`-style callables as first-class callables, redundant casts, assignments and loops removed (`TaskQuestionAnswer::selects()` uses a strict `in_array()`), attribute named arguments sorted; in tests also `static::` to `self::` (final test classes only), closure and arrow-function types. Skipped narrowly in `rector.php`, with the reason: `RecastingRemovalRector` in `TaskApiReadSerializer` (checklist names are array keys, a numeric name becomes an int and needs its `(string)` cast) `RemoveUnusedPublicMethodParameterRector` on `TaskBoardResourceAccessChecker::canManageTenantTemplates()` (public method, waits for 3.0) and `NarrowObjectReturnTypeRector` on `TaskQuestionController` (it would narrow the public actions to `RedirectResponse`).
- CI only, no runtime change: the MySQL 8.4 and MySQL 9 jobs now keep the throwaway server's data directory on tmpfs and relax its durability (`innodb_flush_log_at_trx_commit=0`, `sync_binlog=0`). The functional suite drops and creates the schema before every test and was bound by fsync on the runner's disk (about 70 minutes on MySQL 8.4 against 15 on MariaDB). The same MySQL versions, the same tests and the same required checks run; locking and isolation are untouched.

## [2.30.2] - 2026-11-22

### Added

- `TaskChangedException::CODE` (`CONFLICT_001`): the conflict code a host answers with (409, `X-Conflict-Code`) when a host-port write finds the task changed (audit ZD-I5).

### Fixed

- Security (audit ZD-L1, Low): `TaskCommandsInterface` now checks its input with the same `Validation\TaskConstraints` as the page forms before anything is written: `addLink()` refuses URLs that are not http(s) (`javascript:`, `data:` …) and over-long labels / external ids, `createTask()` / `updateTask()` refuse a colour that is not `#rrggbb`, more than 20 tags and tags over 64 characters, `addComment()` a body over the comment limit, `logTime()` a note over 512 characters, `addHostObjectLink()` a label over 255 characters, and `addColumn()` a colour that is not hex. A refused value is an `InvalidArgumentException`, as the other invalid input of the port. Before, a host passing user input could store values the forms refuse (the bundle's own pages escaped or neutralised them; host templates, the Task API task output, the change history and events got them raw). Affected: 2.29.0 to 2.30.1.

## [2.30.1] - 2026-11-22

### Fixed

- Translations: `task_board.list.title` is now "Liste" (fr), `task_board.task.links` is now "Koppelingen" (nl) and "Link" (it), `task_board.member.stakeholder` is now "Parte interesada" (es) and "Parte interessata" (it), and `task_board.recurrence.skipped` is now "Ignorada: %date%" (pt, it was the Spanish "Saltada"). `TranslationCatalogueTest` also fails now on a non-es value identical to the Spanish one (longer than 12 characters) unless allow-listed per locale as genuinely shared, and on stale entries of that allow-list. 

## [2.30.0] - 2026-11-22

### Changed

- My open questions: the empty list is one sentence through UiKit's `empty` partial. The page passed the sentence as the empty state's *title*, so UiKit printed its default "No items found." as a second line under it; it is now the message, alone. The dashboard component (`manage/_my_questions.html.twig`) renders its empty list through the same partial instead of a muted paragraph. Texts are unchanged.

## [2.29.1] - 2026-11-21

### Fixed

- Untranslated strings in the de/fr/it/nl/pt catalogues: the board index subtitle, drag and reorder hints, task-moved flash messages, empty-state texts, subtask-created flash, slug and external-id help, the import page (subtitle, form, ClickUp steps, supported formats) and related messages. A new `TranslationCatalogueTest` fails on missing keys and on non-en values identical to English of any length unless allow-listed per locale (brands, loanwords, cognates); the short labels (titles, buttons, filters, headings) are translated too.

## [2.29.0] - 2026-11-21

### Added

- **Host ports by id (DDD-host checklist B1, B7, B8; Beacon's list for `private_entity_manager: true`).** Four public
  services so a host uses TaskBoard by id only, without entities, user objects or DQL over TaskBoard tables (see
  USAGE "Host ports by id"):
  - `Service\TaskCommandsInterface` (`TaskCommands`): `createTask` (all task form fields, a parent, `completed: true`),
    `updateTask` / `moveTask` (optional expected revision: `TaskChangedException`, 409), `completeTask` (also on a board
    without columns), `archiveTask`, `restoreTask`, `deleteTask`, `addMember` / `removeMember`, `addComment`, `addLink`,
    `addHostObjectLink`, `addDependency`, `addDocument`, `logTime`, `addColumn` (at a position), `reorderColumns`, and
    the system calls `adjustTotalTime` (atomic, clamped at 0) and `clearTimeEntrySnapshotsForUser` (erasure, batched,
    idempotent). The user is a `ValueObject\UserRef` (id only, looked up again per call); each call re-checks the page's
    access rule, runs in one write unit (a savepoint inside the host's transaction) with row locks in the bundle's
    fixed order, and returns a `View\TaskView` or an id. With `tenancy.enabled` a board is reached only through a tenant
    the user may open (audit YJ-M1, as the pages and the Task API); a task deleted meanwhile is the one refusal, one moved
    to another board meanwhile a `TaskChangedException`. Unknown user, unknown id and refusal are one
    `TaskBoardAccessDeniedException`; a lock conflict is `TransientStorageFailure`.
  - `Service\TaskBoardAccessInterface` (`TaskBoardIdAccessChecker`): `canAccess`, `canViewBoard`, `canEditBoard`,
    `canManageBoard`, `canViewTask`, `canEditTask`, `canTrackTime`, `filterBoardIds` by `UserRef` and id.
  - `Service\TaskBoardQueryInterface` (`TaskBoardQuery`): boards and tasks by tenant keys or board ids
    (`Dto\BoardCriteria`, `Dto\TaskCriteria`: completed, archived, due window, column, creator, top level, `Enum\TaskSort`,
    pages of at most 500), counts per tenant (`countActiveBoards`, `countOpenTasks`), `tagCounts`, look-ups by id.
    Tenant keys and ids are matched byte for byte (the database selects candidates, PHP keeps the `===` ones).
  - `Service\TaskFlowStatsInterface` (`TaskFlowStats`): created / completed per tenant and day (time zone aware),
    completion samples (lead time) and the first entry of each task into a column.
- **Events after the host's commit (DDD-host checklist B4), opt-in.** `events.after_host_commit: true` (default false;
  with `database.private_entity_manager: true` and doctrine/dbal 4): the change events of a TaskBoard write inside the
  application's transaction wait for its commit and are dropped on its rollback (internal `Doctrine\HostCommitEventRelay`,
  fed by the private manager's DBAL middleware; released or dropped at every unit-of-work boundary and at `kernel.reset`).
- `TaskMemberFormData::$userId` (the member by id); `TaskManager::complete()`; `TaskAccessGuard::canTrack()` accepts any
  user object; id getters and `getOccurredAt()` on the three hook events that carried objects only:
  `BoardListQueryEvent::getSubjectId()`, `ColumnDeleteCheckEvent::getUserId()`, `AbstractColumnEvent::getActorId()` /
  `getBoardId()`.
- Docs: USAGE "Host ports by id" (with host entities that point at TaskBoard rows: `getReference()` by id, no cascade
  persist, under the private manager), CONFIGURATION `events.after_host_commit`, CONCURRENCY, FRANKENPHP-WORKER-AUDIT,
  UPGRADING "To 2.29.0".
- Tests: `HostPortsTest`, `EventsAfterHostCommitTest` (incl. a host entity flushed with a reference to a task: its
  foreign key written, no TaskBoard row inserted), `EventsInsideHostTransactionTest`, `HostPortsConcurrencyTest` (group
  `host-ports-db`: two processes, two connections), `HostPortsWorkerTest` (kept-alive kernel without the resetter),
  `HostCommitEventRelayTest`.

### Changed

- Demo: runs in UiKit's demo platform shell (`nowo-tech/ui-kit-bundle` ^2.60; shared top bar, aside, page header and section cards; no demo stylesheet or `<style>`). Demo only, no bundle change.

### Deprecated

- `BoardListQueryEvent::getSubject()`, `ColumnDeleteCheckEvent::$user`, `AbstractColumnEvent::$actor` and
  `TaskMemberFormData::$user`: use the id getters / `$userId` (docblock only; removed in 3.0).

### Fixed

- **Role rules judged the signed-in user instead of the user asked about (DDD-host audit B8).**
  `ConfigurableTaskBoardAccessChecker` (`security.access_roles`, `create_roles`, `list_roles`) and the
  `security.manage_roles` bypass of `TaskBoardResourceAccessChecker` asked `isGranted()` on the **current token**,
  whatever user they were given. A check made on behalf of another user during an administrator's request was granted
  with the administrator's roles (a cross-user permission leak for a host that checks other users, e.g. a list of who
  may see a board, or a handler that runs inside such a request), and a check without a token (Messenger handler,
  console command, worker) refused every user. The roles are now those of the given user: the signed-in user (the
  token's user object, or an object with exactly the same `getId()`) is still judged by the token, as before; any other
  user by Symfony's `isGrantedForUser()` with their own roles (role hierarchy and voters apply); a host user object that
  is not a Symfony `UserInterface` by the roles its `getRoles()` reports, and a user without roles holds none. Requests
  where the bundle checks the signed-in user (every page and the API) answer as before. A hand-built checker without
  the new optional `$tokenStorage` argument keeps the 2.28 rule; the container always passes it. Internal
  `Security\UserRoleCheck`. Tests: `RolesOfTheGivenUserTest`.
- `TaskMemberAssigner::assign()` recognises an existing member by exact user id too, not only by the same object: with
  the private entity manager, assigning a user again through the application's copy of that user no longer fails on the
  members' unique key.

## [2.28.0] - 2026-11-21

### Added

- **Host-flush probe (REQ-ARCH-001 rule 6 deprecation layer).** Without `database.private_entity_manager: true` every
  TaskBoard write flushes `database.entity_manager`, which is the application's manager, and so also writes what the
  application left pending there; 3.0 writes only through the private manager and no longer does. Right before each
  TaskBoard flush of that manager (Doctrine `preFlush`; the code that called `flush()` is a TaskBoard class), the shared
  nowo-tech/transaction-doctrine 1.9 `HostFlushProbe` lists the application's entity classes with pending work and
  triggers one `E_USER_DEPRECATED` per class and unit of work: "Your pending changes to App\Entity\X were flushed by
  NowoTaskBoardBundle; 2.0 no longer does." (the major that drops this mode is TaskBoard 3.0). A flush the application
  runs itself is never reported. Internal `Doctrine\TaskBoardHostFlushProbe`, registered only without the private
  manager. It only reads: it never flushes, clears, closes, resets or detaches anything, and a failed inspection never
  stops the write (transaction-doctrine 1.9.1). Its state is emptied at the start of every main request, at every
  request, message and command boundary of the bundle and at `kernel.reset` (FrankenPHP worker mode with kernel reset
  off included); transaction-doctrine's bundle resets its shared probe itself when it is registered.
- **TimeTrack bridge on TimeTrack's 1.23 framework-free twins.** `nowo_task_board.task_provider` is now
  `Bridge\TimeTrack\TaskBoardTaskDirectory` (`TaskDirectoryInterface`) and `nowo_task_board.team_context_provider`
  `Bridge\TimeTrack\TaskBoardTeamDirectory` (`TeamDirectoryInterface`): TimeTrack asks them with a `TimeTrackUserRef`
  instead of the Symfony user, with the same answers. The billable default and the period lock of manual entries ask
  TimeTrack's scope port through whichever interface the installed TimeTrack serves (`TimesheetScopeProviderInterface`
  in 1.x, `TimesheetScopePolicyInterface` once the 1.x one is gone), so TaskBoard works with
  `nowo-tech/time-track-bundle` `^1.23 || ^2.0`. Composer now refuses TimeTrack below 1.23 (`conflict`).
- Tests: `TaskBoardHostFlushProbeTest` (which flush is TaskBoard's, resets), `HostFlushProbeTest` (one notice per class
  and unit of work on a real manager, none for an application flush, every request of a kept-alive worker with kernel
  reset off starts afresh, no probe with the private manager), `PrivateEntityManagerConfigTest` (unset gives the notice
  and the probe, `true` neither), `TimeTrackTwinBridgeTest` (the twins through TimeTrack's gates answer as the 1.x
  providers), `SyncFailedPageTest` (WA-8).

### Changed

- Requires `nowo-tech/transaction-doctrine` `^1.9.1` (was `^1.6`): the host-flush probe.

### Deprecated

- **Not setting `database.private_entity_manager`.** Once per container build (the notice is raised while the container
  is compiled, so it appears in the build or cache-warmup deprecation log, not on every request):
  "Not setting "nowo_task_board.database.private_entity_manager" is deprecated: every TaskBoard write then flushes your
  entity manager "default", including what your application left pending in it. In 3.0 the option is removed and the
  private entity manager is the only mode (as if true) [...]". An explicit `false` keeps its 2.15 notice. See UPGRADING
  "To 2.28.0".
- `Bridge\TimeTrack\TaskBoardTaskProvider` and `Bridge\TimeTrack\TaskBoardTeamContextProvider` (TimeTrack's 1.x ports):
  still registered under their class while TimeTrack has the 1.x interfaces, removed in 3.0. Point TimeTrack at
  `nowo_task_board.task_provider` / `nowo_task_board.team_context_provider` (the twins).

### Fixed

- **A failed sync page no longer leaves its TaskBoard rows for the next flush** (audit WA-8). A page that failed before
  its flush (or at its commit) rolled back its transaction but left the application's entity manager open with the
  TaskBoard rows it had created or changed still scheduled; the run's own status write, or the application's next
  flush, then wrote them after the rollback. They now leave the manager as after a dry run (`BundleEntityDetacher`; the
  application's entities and their pending changes stay, and so do the TaskBoard rows an application entity
  references, read again).
- **No more Doctrine ORM sort-direction deprecations in queries** (https://github.com/doctrine/orm/issues/11313). The
  query builders' `orderBy()` / `addOrderBy()` calls (task API, header search, SearchKit groups, sync, questions,
  recurrence, erasure, moves, row locks) passed the strings `'ASC'` / `'DESC'`; they pass `SortDirection` values now,
  as the rest of the bundle does since 1.5.7 (the `TaskQuestion` mapping was fixed in 2.27.1). Same SQL.

## [2.27.1] - 2026-11-21

### Fixed

- No more ORM deprecation (doctrine/orm issue 11313): the `options`, `recipients` and `answers` associations of `TaskQuestion` declared their `#[ORM\OrderBy]` direction as the string `'ASC'`; they now pass `SortDirection::Ascending`, as the other ordered associations of the bundle already do. The XML mapping already produced the enum, so both mappings load without a deprecation and keep the same order. A test loads the question metadata through both drivers and asserts no deprecation and the order.

## [2.27.0] - 2026-11-20

### Fixed

- **A remote sync and the number backfill no longer clear the application's entity manager** (REQ-RUNTIME-003 rule 2).
  Without `database.private_entity_manager`, they write through `database.entity_manager`, which is the application's
  manager. Up to 2.26.1 they called `clear()` on it after each sync page, after a dry-run rollback and after each
  backfill batch. That detached every application entity, so the application's later edits to them were silently not
  written, and it dropped the changes the application had left pending on them.
  - They now detach only the TaskBoard rows that no managed application entity references (new internal
    `Doctrine\BundleEntityDetacher`). A TaskBoard row an application entity holds stays managed, together with the
    TaskBoard rows it reaches (a kept task keeps its board and column), so the run finishes and the application's next
    flush works. If those rows cannot be worked out, nothing is detached for that batch and a warning is logged.
  - After a dry-run rollback, the kept TaskBoard rows are read again. Application rows the rolled-back page wrote (for
    example from an application `onFlush` listener) leave the manager when they were inserted, or are read again when
    they were updated.
  - The application entities the sync loads (assignee users, for example) now stay in the manager after a page.
  - The private manager is still cleared as before (it is the bundle's own).
  - Not changed: changes the application left pending on **TaskBoard** rows are still dropped by the backfill and by a
    sync page, unless an application entity references those rows. A TaskBoard row that no application entity references
    is still detached after a page: load it again by id.
- **A task the application added to a collection it had not loaded stays managed** (audit WA-6). `add()` and `set()`
  do not load a many-to-many collection, so the TaskBoard rows added to it were not seen as referenced and were detached
  by a sync page or a backfill batch on the application's entity manager; the application's next flush then failed with
  an `ORMInvalidArgumentException`. The elements added to an unloaded collection are now kept too, read without any
  database access.
- **A dry run also forgets the application rows written through a decorated entity manager** (audit WA-7). The rows a
  rolled-back dry-run page wrote were recorded only when the event's manager was the same object as the sync's manager,
  so with an application `EntityManagerDecorator` they stayed managed. The managers are now matched by their unit of
  work.

### Documentation

- `docs/CONCURRENCY.md`: the remote sync, import and number-backfill writes (transactions, run lock, conflicts), the
  application's entity manager, and the accepted residual risks.

## [2.26.1] - 2026-11-20

### Fixed

- Configuration tree split so the bundle compiles on PHP 8.3+ thread stacks of 512 KiB (FrankenPHP Alpine images): `Configuration::getConfigTreeBuilder()` was one fluent chain that needed more than 512 KiB of stack to compile ("Maximum call stack size ... reached during compilation"). It is now built by one private method per section, with the same builder calls in the same order, so the tree, its defaults, validation and reference dumps are unchanged. A test compiles the sources and builds the tree under a 512 KiB stack.

## [2.26.0] - 2026-11-20

### Added

- **Header search finds a task by number, key or external id** (the `tasks` group and `TaskHeaderSearch`). A query of
  one token also matches `#123` / `123` (the task number), `DEV-123` (the board's numbering prefix and the number, any
  case) and an external id an import or a provider sync stored on the task (a task link with an import source, e.g. a
  ClickUp id): exact matches on bound parameters, within the same visible boards and access checks. Number and key
  matches come first (`TaskSearchDefinition::NUMBER_MATCH_SCORE` in the SearchKit group). New `Search\Header\TaskReference`
  and `TaskTextMatch`.
- **Richer task rows.** `SearchHit` carries the column name (`$status`), `$done` and the assignee initials
  (`$assignees`), loaded once per search for the shown rows (`Search\Header\TaskSearchExtras`). The SearchKit `tasks`
  group shows "Done" (tone `success`) or the column name as the badge and the initials in the subtitle, batched in
  `prepareItems()` (SearchKit >= 1.10). The subtitle shows a prefixed number as `DEV-12`, like the task pages.

### Changed

- **Description matching is bounded.** Query words shorter than `search_kit.description_min_length` (new option,
  default 3) match task titles only, never descriptions. With `search.fulltext` on MySQL / MariaDB, longer description
  words use the existing FULLTEXT index (`NOWO_TB_FULLTEXT`, `+word*` of letters and digits); PostgreSQL and SQLite keep
  an escaped `LIKE`. Titles match as before.
  **Hosts with `search.fulltext: true`:** description matching changes from a substring `LIKE` to a word-prefix match
  (`+word*` in boolean mode): `port` no longer finds `support`, and words shorter than the server's
  `innodb_ft_min_token_size` / `ft_min_word_len`, or InnoDB stopwords, never match descriptions (titles still use `LIKE`).
  To keep the substring behaviour, set `search.fulltext: false` (this also turns FULLTEXT off for the Task API search);
  raising `description_min_length` only narrows which words reach descriptions.

## [2.25.1] - 2026-11-20

### Fixed

- **Header search: every team of the viewer counts** (audit VL2-1). Without a BOARD_ACCESS_CHECK listener the default
  rule filters boards in SQL, and only the first 500 team ids reached it: boards of further teams were left out silently.
  The team ids now go in IN lists of at most 500 ids each, up to 5,000 (`SearchBoardScope::MAX_TEAMS`); past that the
  search is partial and logs a warning (`TaskBoard header search team list cut`).

- **The SearchKit groups report a bounded search as partial** (audit VL-1 (d), SearchKit >= 1.11): when the board scan
  stops at `search_kit.max_boards` / `max_scanned_boards` or at the team cap, `candidateQuery()` calls
  `SearchCandidateContext::markPartial()`, so the group's total is no longer claimed exact.

### Changed

- **SearchKit `^1.11`** is the suggested and CI-tested version of the optional SearchKit groups (1.9 and 1.10 still work,
  without the partial flag).

## [2.25.0] - 2026-11-19

### Added

- **Header search services for tasks and boards.** `Search\Header\TaskHeaderSearch` (title and description) and
  `Search\Header\BoardHeaderSearch` (board name) find what the viewer may open, for a site-wide search box such as a SearchKit
  provider. The scope (tenants, boards, archived rows, words) is applied in SQL before the cut; each board passes the view
  check (`BOARD_ACCESS_CHECK`) and each task `TASK_ACCESS_CHECK`; the total counts only visible rows, and a refusal looks
  like no match. Words reach only escaped `LIKE`. The number of queries does not grow with boards or tasks. See
  [USAGE](USAGE.md#header-search-since-225).
- **SearchKit groups `tasks` and `boards`** (with `nowo-tech/search-kit-bundle` >= 1.9, a `suggest`; PHP >= 8.3).
  `Bridge\SearchKit\TaskSearchDefinition` and `BoardSearchDefinition` are SearchKit `EntitySearchDefinition`s on top of the
  header search services: the signed-in viewer only, the boards in SQL before the cut, TASK_ACCESS_CHECK batched per page,
  SearchKit's contract (tenant, feature gate, scopes, escaped LIKE, bounded limit, visible total, host event, recents by
  id). New options `search_kit.*` ([CONFIGURATION](CONFIGURATION.md#header-search-and-searchkit-groups-since-225)) and the
  labels `task_board.search.group.tasks` / `.boards` in the seven locales. The `tasks` group is sensitive by default
  (`search_kit.tasks.sensitive`). Boards the viewer cannot open never push out the ones they can: boards are read in
  batches up to `search_kit.max_scanned_boards`, the default-visible ones first (filtered in SQL when no
  BOARD_ACCESS_CHECK listener may grant), and a search that stops at a bound is partial, also when it found nothing.
  BOARD_LIST_QUERY overrides bound the search as they bound the index. The host's tenant resolver is asked once per
  tenant key and viewer within a request.
- **`TaskBoardEvents::SEARCH_SCOPE` (`SearchScopeEvent`).** A host narrows the boards and tenants searched for a viewer
  (`onlyTenants()`, `excludeTenants()`, `onlyBoards()`, `excludeBoards()`, `deny()`), for instance to leave out projects whose
  task feature is off. It never grants. With tenancy and no answer, only the request's tenant is searched. The bundle's own
  scopes are `board:<id>` (as `onlyBoards()`) and `tenant:<key>`, which is intersected with the allowed tenants and never
  widens them. A host scope needs a listener that calls `acceptScope()`, else nothing is found.
- **`TaskBoardResourceAccessChecker::boardViewDecider()` and `taskViewDecider()`.** `canViewBoard()` and `canViewTask()` for
  many boards and tasks at once: the viewer's teams and manage roles are read once, then one event per board or task.

### Fixed

- **Calendar event move: a lock conflict while the event is read again is always `CONFLICT_001`** (audit UW2-1). Nothing is
  written before `reschedule()`, so a conflict thrown by `events()` during the re-read answers `CONFLICT_001` with
  `Retry-After`, even when the exception reports a partial commit; only the `reschedule()` call reads that from the chain.
- **Calendar event ids and versions refuse every format character; titles lose them** (audits UW2-2, VL-5): `\p{Cf}` (the
  Arabic letter mark U+061C, the soft hyphen U+00AD, tag characters, besides the bidirectional and zero-width ones), the
  line and paragraph separators U+2028 / U+2029 and the Hangul fillers U+115F, U+1160, U+3164 and U+FFA0 are refused in
  ids and versions and removed from titles (`CalendarEvent::cleanTitle()`; tabs and line breaks become spaces). Any other
  control character in a title is still refused.
- **Reschedule domain codes may not be `CONFLICT` or start with `CONFLICT_`** (audit UW2-3), not only `CONFLICT_<digits>`.
- **The move re-read finds an event behind other days** (audit UW2-4): there, events outside the requested day do not count
  toward the drop cap (the pulled cap still bounds the read). The docs ask sources to filter by `CalendarEventRange`.
- **A target day outside the calendar's years answers 400 before the source is read** (audit UW2-5), and the docs say that a
  non-conflict exception from `events()` during the move re-read is not caught (500).

## [2.24.0] - 2026-11-19

### Added

- **Calendar event sources: timed events of other parts of the application on a board's calendar.** A service implementing
  `Calendar\CalendarEventSourceInterface` (autoconfigured, tag `nowo_task_board.calendar_event_source`) returns
  `CalendarEvent` values (id, title, start and end as instants, all-day flag, optional URL, colour, category, read-only flag,
  version and tenant key) for the viewer and the page's days, once per page. The month and week grids and the list draw them
  above the tasks of each day, in a style of their own, with their times in `calendar.events.timezone` (the PHP default when
  not set), "Event:" for screen readers, three a day in the month grid and the rest in "+n more". The source decides what the
  viewer sees; the bundle also drops values that are not events, events of another tenant (byte for byte), events outside the
  page and repeated ids, caps each source at `calendar.events.max_per_source` (500; at most four times that many values
  are read), and leaves out (and logs, the exception class at warning level) a source that throws or has an invalid or
  repeated key. Ids, titles and versions refuse control, bidirectional and zero-width characters.
- **Moving an event.** A source that also implements `Calendar\CalendarEventReschedulerInterface` lets the viewer drag its
  events that are not read-only to another day (month and week grids, mouse or pen) or move them with the Move event dialog
  (keyboard, touch, every mode), with Undo. The new route `calendar_event_reschedule` (form-encoded POST with CSRF, JSON answer, with
  `calendar.enabled`) keeps the time of day and the duration (an all-day event its days), across daylight-saving changes, and
  asks the source with the expected start, end and version (optimistic concurrency). The browser's values are only
  compared: the route reads the event again through the source for the viewer, refuses a read-only event (403) and a start,
  end, all-day flag or version other than what the page showed (409), and computes the move from the stored event. Answers: 200; 409 with `X-Error-Code`
  (`CALENDAR_EVENT_CHANGED` by default) when the event changed meanwhile; 409 (or the shared `conflict_response` status) with
  `X-Conflict-Code: CONFLICT_001` and `Retry-After`, or `CONFLICT_002` without it after a partial commit, for a lock conflict
  returned or thrown (REQ-RUNTIME-003 rule 6); 403 `CALENDAR_EVENT_FORBIDDEN`; 404 `CALENDAR_EVENT_NOT_FOUND` (also for an
  unknown or read-only source); 400 `CALENDAR_EVENT_INVALID`.
- Options `calendar.events.timezone`, `calendar.events.max_per_source` and `routes.calendar_event_reschedule`; translations of
  the event texts in the seven locales.

### Changed

- **`nowo-tech/transaction-doctrine` requirement raised from `^1.3` to `^1.6`.** The calendar event move answers lock
  conflicts with `ConflictResponsePolicy::CODE_HEADER` (`X-Conflict-Code`), which transaction-doctrine defines since 1.6.0.

## [2.23.1] - 2026-11-19

### Fixed

- **MySQL 9: the question recipients table could not be created or read.** `EXTERNAL` is a reserved word in MySQL 9.x,
  and `task_board_task_question_recipients.external` was not quoted, so `CREATE TABLE` and every query on recipients
  failed there. The column is now quoted in the mapping (attributes and XML: `` `external` ``) and in the documented DDL
  and the demo migration. Its name does not change on any platform (lowercase, so PostgreSQL's quoted identifier is the
  same column; SQLite and MariaDB alike): tables created on MySQL 8.x, MariaDB or PostgreSQL keep working and need no
  migration. A host on MySQL 9 whose 2.23.0 migration failed creates the table with the reference SQL in UPGRADING.
  No other column of the bundle is a MySQL 9 reserved word (checked against `information_schema.KEYWORDS` of 9.7).
  CI runs the functional suite on MySQL 9.7 too.

### Security

- **My open questions under tenancy: an unresolved tenant no longer widens to every board.** On a tenant copy of the
  page (e.g. `/projects/{uuid}/tasks/questions`) whose `{tenantSlug}` the tenant resolver does not resolve for the
  viewer (unknown, or a tenant they are not a member of), 2.23.0 read the request as "no tenant" and listed the open
  questions addressed to or asked by the viewer on every board the access checks let through; with a host whose
  `TASK_ACCESS_CHECK` listener grants view access by its own rules, a non-member got a 200 with questions of boards they
  cannot open. Now (deny by default):
  - the tenant page answers 404 when the tenant does not resolve for the viewer; a host widget
    (`nowo_task_board_my_questions()`) on such a request shows no rows. A tenant that resolves lists its rows the viewer
    may see; the board-list decision (`canListBoards()`) is not asked, so a sharee of one board in a tenant whose board
    list they may not see keeps their questions (audit UG-1);
  - outside a tenant URL with tenancy on, a row counts only when its board's tenant is one the resolver opens to the
    viewer by key (`tenantOfKey()`) and `canViewTask()` allows it — the Task API's rule; a board without a tenant never
    counts there;
  - `TASK_QUESTION_ACCESS_CHECK` decides the question actions only, never a list;
  - the Questions section (`nowo_task_board_questions()`) is empty for a viewer who may not see the task or, with
    tenancy, open its tenant (UG-3), whoever renders it.
  The Task API (`GET /v2/user/question`) already checked each board's tenant and is unchanged. Affected: 2.23.0 only,
  with `task_questions.enabled` and `tenancy.enabled`. New `TaskBoardTenantContext::isTenantRequest()`;
  `tenantOfKey()` answers null when the resolver throws `InvalidArgumentException` for the key, as for a slug (UG-2).

## [2.23.0] - 2026-11-19

### Added

- **Questions on tasks for the business to answer** (Beacon spec 242, owner decision D-20261117-23;
  `task_questions.enabled`, **off by default**: no table mapping, service, route, Twig output, API route or menu entry
  without it). A question has a text, optional Markdown context, 0 or 2–4 options (at most one *recommended*), single or
  multiple choice, an optional *Other* free text, 1–`max_recipients` recipients (opaque subject ids from the host) and an
  optional due date. A recipient answers; a later answer supersedes the one in force and both are kept; the asker or a
  board manager withdraws it with a reason. New namespace `Nowo\TaskBoardBundle\Question\`, four tables
  (`task_board_task_questions`, `…_question_options`, `…_question_recipients`, `…_question_answers`, see UPGRADING).
  - `Question\TaskQuestionManager` (public): `ask()`, `answer()`, `answerAsSubject()` (an external answer through the
    host's signed link), `withdraw()`, `publish()`, `detachUser()` and `forgetSubject()` (erasure). Each write checks its
    input and permission before it opens one `TaskApiTransaction` (a savepoint inside a host's transaction or a
    transaction-doctrine write unit), locks the question row, compares its `version` column, and dispatches its events
    after the outermost commit. A racing second answer gets `TaskQuestionConflictException` (Task API: 409
    `CONFLICT_002` with `current_version`, never replayed blindly).
  - Host ports, framework-free value objects only: `TaskQuestionRecipientResolverInterface`
    (`task_questions.recipient_resolver`; default: the task's mention candidates as `user:<id>`, without the asker),
    `TaskQuestionExternalAnswerInterface` (`external_answers`: the host-signed answer URL, offered as *Copy answer link*
    to the asker and board managers, never stored or logged) and `TaskQuestionDecisionPublisherInterface`
    (`decision_publisher`: *Publish decision*, called outside the bundle's transaction).
  - Permissions through `TaskBoardResourceAccessChecker`: new actions `ask_question`, `answer_question` and
    `withdraw_question`, `TaskAccessCheckEvent::getQuestionId()`. Defaults: asking as commenting (never on an archived
    task), answering for recipients only, withdrawing for the asker or a board manager. On `TASK_ACCESS_CHECK` these
    actions honour `deny()` only, so a listener that grants every action never widens them (audit TE-M2); the new
    `TaskBoardEvents::TASK_QUESTION_ACCESS_CHECK` may `grant()` on purpose.
  - Concurrency (audit TE, REQ-RUNTIME-003): inside a host's REPEATABLE READ transaction a write never acts on a stale
    copy (TE-M1); `max_open_per_task` and the 50-answer cap are counted again under the task's and the question's lock
    (TE-L1); every question write locks the task's row first, then the question, then its answers, so an ask and an
    answer on one task never deadlock (TE-2); see the new `docs/CONCURRENCY.md`.
  - Events `TaskBoardEvents::TASK_QUESTION_ASKED`, `TASK_QUESTION_ANSWERED`, `TASK_QUESTION_WITHDRAWN` (values only)
    for the host's notifications and reminders; immutable activity entries `question_asked`, `question_answered`,
    `question_withdrawn`, and `TaskChangeRecorder::recordAs()` for an actor without a user object.
  - Web UI: a *Questions* section before the comments on the task page and drawer (ask form in a disclosure, question
    cards with the answer, withdraw and publish forms), a *Waiting for answer* badge on board cards and list rows, a
    *Waiting for answer* list filter, *My open questions* (`my_questions` route, tabs *To answer* / *Asked by me*, and the
    `nowo_task_board_my_questions()` component), *Ask a question…* in the task menu (kebab and right-click). UiKit
    tokens only, no inline style or script, a phone layout. Texts in the 7 locales.
  - Task API (with `api.enabled`, **Not in ClickUp's API**): `GET|POST /v2/task/{id}/question`,
    `POST /v2/question/{id}/answer`, `POST /v2/question/{id}/withdraw`, `GET /v2/list/{id}/question` (answered
    questions, keyset-paginated) and `GET /v2/user/question`; errors `QUESTION_001`…`QUESTION_005`.
  - `Question\TaskQuestionQuery::answeredOnBoard()` for a host's *Decisions* view and export.
- The task's status never changes through a question: no column move, completion, archive, status event or revision bump.

### Changed

- CI: new `deps-floor` job (as in BreadcrumbKit). It checks that the demo lock installs every nowo-tech requirement of the bundle (`.scripts/check-demo-lock.py`), then downgrades nowo-tech/transaction-* to the lowest versions composer.json allows (`composer update 'nowo-tech/transaction-*' --prefer-lowest`) and runs PHPStan and the tests there, so a call to a newer API than the constraint allows fails the pull request.

### Fixed

- **Attachment replay (audit SU2-I1).** A write unit's replay of `POST /v2/task/{id}/attachment` reuses the host's
  stored file only when `store()` moved transaction-doctrine's commit ledger (its work is committed); otherwise it calls
  `store()` again. A host whose store writes its record in the same entity manager (Beacon) no longer risks answering 200
  with a record the rollback removed. `TaskApiTaskOperations::addAttachment()` returns a third element (whether the store
  committed) and `TaskApiCommitWatermark::count()` is new.
- **Stale task copy in a host transaction (audit TE-M1, since 2.16.0).** `TaskApiTransaction::lockedRevision()` no longer
  returns the locked revision with a task the refresh read from an outer REPEATABLE READ snapshot (MySQL / MariaDB): it
  answers 409 `TASK_409` with `current_revision`, so a `base_revision` write never undoes another writer's change.
- **Tag filter on MariaDB (audit TE-I6).** `tags[]` on the Task API's task lists matched no tag with a slash or a
  non-ASCII letter on MariaDB (its JSON is text kept as Doctrine wrote it); CI now runs the functional suite on
  MariaDB 11.4 too.
- **Lock-conflict answer (audit SU2-I3).** The Task API reads the request's commit watermark before it logs the
  conflict, so a host log handler that writes to the database no longer turns `CONFLICT_001` into `CONFLICT_002`.
- **Docs (audits SU2-I2, SU2-I4).** SECURITY and UPGRADING say the commit ledger sees only DBAL writes on DoctrineBundle
  connections (Messenger to other transports, HTTP, mail or raw PDO still answer `CONFLICT_001`); `TASK_ERASED` is
  documented as dispatched inside the delete's transaction (it may still roll back: act after the commit).

### Documentation

- [ROADMAP.md](ROADMAP.md): new roadmap from a feature gap review (current state by area, then Next, Later, Considering and Decided), linked from the README.
- USAGE, CONFIGURATION, the spec-driven development goal and the comments of the Twig templates, CSS, a Stimulus controller and an enum describe the views and options in their own words instead of comparing them with another tool (the USAGE anchor `#look-and-feel-views-theming-and-icons-since-112` replaces the old one).

## [2.22.0] - 2026-11-18

### Added

- **Context menus on the board cards, list rows and column headers** (owner request via Beacon; UiKit 2.54 context menus). Every card and list row has a «⋮» menu (UiKit's `menu` partial): Open, Edit, Assign (Assign to me, Remove me, Other people…), Status (the board's other columns), Priority, Due date (Today, Tomorrow, In a week, No due date), Tags…, Start timer (only with the TimeTrack integration), Copy link, Duplicate… and Move to… (`move.enabled`), Archive, Delete. Column headers have Rename, Add task and Hide / collapse (folded per board in this browser, `localStorage`). With the context menus on, a right-click, Shift+F10 / the ContextMenu key or a long press on the card, row or header opens the same items (UiKit mirrors the kebab: one list of items). Cards, rows and headers are focusable; the kebab toggle is reachable with Tab. See [USAGE — Task and column menus](USAGE.md#task-and-column-menus).
  - Each entry is printed only when the user may use it (`Menu\TaskMenuBuilder`: `canEditTask()`, `canEditBoard()`, `canManageBoard()` for Delete, `canManageColumns()` for Rename, `canTrackTime()` for the timer), with the board's decision taken once per page (`TaskBoardResourceAccessChecker::taskEditDecider()`, no query per card).
  - The writes go through one new route, `task_menu` (`POST /tools/task-board/menu/task`, `Controller\TaskMenuController`): CSRF token `task_board_task_menu`, same origin only (`Sec-Fetch-Site`, else `Origin`), and every right checked again on the server (an entry the menu hides answers 403 when posted anyway). It reuses `TaskManager` (status with the 2.21 ordered locking, priority, due date, archive), `TaskMemberAssigner`, `TaskBoardEraserInterface` (board managers) and TimeTrack's `TimerService`. The page prints one CSRF-only form (`nowo-task-menu-form`, REQ-TWIG-005) whose submit buttons are the entries, and the Status / Priority / Due date lists once (`<template id="nowo-task-menu-shared">`, `manage/_task_menu_shared.html.twig`): task-board.js copies them into a card's or row's menu (with its task id, without its own column and priority) before the menu or its context menu opens, so a 500-card board weighs about what it did.
  - New option `web_ui.context_menus` (`null` default: follow UiKit's `theme.context_menus`; `true` / `false` force it on or off for TaskBoard's pages; `true` also loads UiKit's `nowo-ui-context-menu.js` on the board and list pages).
  - New Twig functions `nowo_task_board_menu_context()`, `nowo_task_board_task_menu()`, `nowo_task_board_context_menus()`, `nowo_task_board_menu_form()`; templates `manage/_task_menu.html.twig`, `manage/_column_menu.html.twig`; texts `task_board.menu.*` in the 7 locales.
- **Focus mode toggle** (UiKit 2.55) on the board, list, calendar and task pages (`manage/_focus_mode_toggle.html.twig`, area `tasks`, block `nowo_task_board_focus_mode`). It renders nothing while the host has not turned on `nowo_ui_kit.theme.focus_mode`.
- **`TaskApiReadOperations::boardsOfTeam()`** (Beacon): the boards of every space of a team in one batch — the spaces (one host call), the active boards of their tenants with their columns (one query) and the task counts (one query) — instead of `spaces()` then `boards()` per space (about three queries per space, plus the columns of each board). `TaskApiGuard::visibleBoardsOfSpaces()` makes the same decisions as `lists()` / `visibleBoards()`.
- **`Api\Security\TaskApiConflictResponseFormatter`**, a `ConflictResponseFormatterInterface` of nowo-tech/transaction-doctrine 1.3 (registered with `api.enabled` only when the interface exists): a host that lists Task API routes in `nowo_transaction_doctrine.controller_routes` gets the API's `{"err", "ECODE"}` shape (`CONFLICT_001`, or `CONFLICT_002` after a partial commit) instead of `{"error": "concurrency_conflict"}`. It recognises the API's requests by their route flag, so a host needs no route-prefix matching.

### Changed

- **Lock conflicts in the Task API answer 409 + `Retry-After`** (owner decision, transaction-doctrine 1.3 `ConflictResponsePolicy`). A deadlock or lock wait timeout anywhere in a failure's chain (a DBAL `RetryableException`, PostgreSQL `55P03`, a `TransientStorageFailure`, any `LockConflictExceptionInterface`, a write unit's `ConcurrencyConflict`) answered 500 `SERVER_001` from the bundle (503 from the host's own conflict responder with transaction-doctrine 1.2); it now answers the shared policy's status (409 by default; `nowo_transaction_doctrine.conflict_response.status: 503` keeps 503) with `Retry-After` and `{"err", "ECODE": "CONFLICT_001"}`. A conflict after the request already committed part of its work is `CONFLICT_002` with no `Retry-After` (read the task again first) and its idempotency key keeps that answer (audit SU-L1): the request is compared with nowo-tech/transaction-doctrine's commit ledger (its DBAL middleware, registered on the connections; that bundle's own ledger when its `commit_detection` is on), a write unit's `committed` flag and a MySQL lost savepoint (1305) without a deadlock (audit SU-I1). MariaDB 1020 counts as a lock conflict (audit SU-I2). Task API creates (task and assignees) and deletes are now one transaction, their events dispatched after the commit. New `TaskApiRefusal::lockConflict()`, constants `CONFLICT`, `CONFLICT_PARTIAL`, and an optional `$headers` argument. See [UPGRADING](UPGRADING.md#to-2220).
- Requires `nowo-tech/transaction-doctrine ^1.3` and `nowo-tech/ui-kit-bundle ^2.55`.
- Calendar on phones (Beacon): the calendar is the positioned ancestor of its screen-reader text and clips sideways overflow, so it never widens the page; its toolbar wraps (Previous / Today / Next, the period and the Month / Week / List tabs on one line, the tabs without their row margin). Beacon's host CSS for this can go.
- Composer `config.process-timeout: 0` (audit SF4-I1): `composer igor` and the long suites are not cut at 300 s.

### Fixed

- **Task API writes survive a replay of a transaction-doctrine write unit** (Beacon spec 241 T020). The principal built at `kernel.request` kept the user object it loaded; a write unit clears or resets the entity manager between attempts, after which that object was detached and writing it as a task's creator, a comment's author or a history actor gave a 500 (`ORMInvalidArgumentException`) or wrote nothing — latent on `nowo_task_board_api_task_update`, which Beacon runs as a write unit. The write and management controllers now ask `Api\Security\TaskApiActors` for the principal per attempt: its user as the bundle's entity manager manages it (found again by its identifier; a plain object or an unmapped class is kept). `TaskApiPrincipal::withUser()` is new. The API path keeps no other entity between attempts (the guard and the operations load per call).
- `POST /v2/task/{id}/attachment` asks the host's store once per request: a replayed attempt of the same request reuses the attachment it stored (same task, same content) instead of storing a second file.

### Security

- User HTML (task descriptions, comment bodies, Markdown board descriptions) goes through `Text\ReservedAttributeStripper` after the host's text renderer: UiKit's `data-nowo-ui-context-menu*` attributes and `data-nowo-ui-card` are removed from every tag, then renamed anywhere they are left (fail closed, as ChatKit 1.33), so a user's content cannot open another element's kebab items on right-click (UiKit 2.54 SECURITY).

### Tests

- `HostRoutingControllersTest` also runs with every feature that adds routes or controllers turned on (API, sync, calendar, task numbers, move, recurrence, multi-board, templates; audit SF4-I2).
- Vitest coverage includes `column-collapse.ts` and `task-menu-shared.ts` (100%, audit SU-I6); the demo's `PLAYWRIGHT_IMAGE` is `v1.65.0-jammy`, as `@playwright/test` (audit SU-I8).
- Task API: a TASK_CREATED listener that deadlocks after a create never leads to a second task with the same `Idempotency-Key`; a conflict after a commit of the same request is `CONFLICT_002` and its key replays it (audit SU-L1).

## [2.21.1] - 2026-11-17

### Fixed

- Audit SF3-L1: three paths answered 500 instead of a refusal when they met the 2.21.0 "changed meanwhile" conflict (`TaskTreeRefusedException`, reason `conflict`); nothing was written in any of them, and that stays so.
  - The task edit form, when its column change finds the task changed meanwhile: the "The task changed meanwhile" flash, as a move on the board.
  - Column delete and column update (a retype) in the board UI: the new flash `task_board.flash.column_changed_meanwhile` ("The column's tasks changed meanwhile: nothing was saved. Try again.", 7 locales).
  - `PUT` and `DELETE /v2/list/{id}/status/{status_id}` in the Task API: 409 with the new ECODE `STATUS_409` (`TaskApiRefusal::STATUS_STALE`; a status has no revision, so no `current_revision`). See [API — Errors](API.md#errors).
- REQ-DI-001: `SyncTaskWriter` reads the time from the injected clock (`Psr\Clock\ClockInterface`, autowired to the framework's `clock` service; a `NativeClock` when built by hand): the remote archive date of a task and the "not in the future" bound of a source's creation date. Before, a bare `new DateTimeImmutable()` / `time()`.

### Changed

- Routes are declared with `#[Route]` attributes on the controllers (REQ-SF-004; owner approval 2026-11-17). The `type: nowo_task_board` route loader now reads those attributes (through an internal `ControllerAttributeRouteLoader`, so a host decorating `routing.loader.attribute` cannot change the bundle routes) and applies the configured names and paths, `route_prefix`, `multi_board.path`, `api.prefix`, the feature switches and the tenant copies, as before. Every route keeps its name, path, methods, requirements, defaults, options, host, schemes, condition and order: `tests/Integration/Routing/RouteCollectionFixtureTest.php` pins the collection against a dump of 2.21.0 (default configuration, every optional feature, custom prefix / names / paths with tenant copies, a multi-board list at the root, the Task API at its default and a custom prefix). The controller classes are now router cache resources (a changed controller refreshes the routes in debug). No host change: keep the route import as it is. See [UPGRADING](UPGRADING.md#to-2211).
- The controller services are no longer autoconfigured (REQ-SF-004 rule 7): they are tagged `controller.service_arguments` explicitly, plus `container.service_subscriber` for the `AbstractController` ones, so the host's `routing.controllers` import on Symfony >= 7.3 does not load the attribute routes.

## [2.21.0] - 2026-11-17

### Fixed

- Beacon spec 239, block B, FR-013: the multi-row writes take their locks in one fixed order before the first write: the board columns, then the tasks, each by ascending id (`SELECT … ORDER BY id FOR UPDATE`; a no-op on SQLite). Two of them no longer take rows in crossing order and deadlock (MySQL 1213, PostgreSQL 40P01). Before, `TaskManager::move()` saved the renumbered siblings and the moved task in whatever order the unit of work issued them, and `BoardColumnManager::reorder()` saved the columns in identity-map order.
  - Every write that puts a task in a column (`move()`, `moveToPreviousColumn()` / `moveToNextColumn()` / `moveToDone()` / `moveToColumn()`, an `update()` that changes the column) first locks that column's row. Every write that changes the column's tasks waits there. It then reads the column's tasks and the task itself as committed, with a locking read on the column's index (refreshing out-of-date copies). Positions are computed from that read.
  - `BoardColumnManager::reorder()` locks every column. `delete()` locks every column, then reads the deleted and the target column's tasks the same way. A retyping `update()` locks every column, then reads the column's tasks.
  - The Task API's locked updates (a bulk update, an update with a base revision or a parent) lock the columns their `status` fields enter before their tasks' rows (audit SF-M1). Before, they locked the task first, the reverse order, and could deadlock against a renumbering move or a column delete or retype.
  - A subtask created with `max_subtask_depth` set locks the column it enters before the parent's rows (audit SF-D1). It takes its position from the column as committed. Before this fix, a renumbering move in that column could deadlock against it: the move holds the column and waits on the parent. Beacon's configuration (`max_subtask_depth: 7`) takes this path for every subtask.
  - The tree locks of a cross-board move (`TaskMover`, `TaskBoardRestructurer`) and the subtree height check (`DoctrineOrmTaskTreeStore::lockedHeight()`) read each level by id.
- Positions of concurrent moves and column deletes (also in 2.20 and earlier; contention only, no GHSA). Every path above computes positions from the column as committed after its lock. A move that waited for a concurrent one never writes positions read before that one committed.
  - Concurrent moves into or within one column, `moveTo*()` and a column-changing `update()` included, end with unique positions in that column. A renumbering move also leaves them contiguous (0..n-1) (audit SF-L3: `moveTo*()` took the next free position before the lock).
  - A column delete moves the tasks the column holds when its lock is granted. A task that entered the column while the deletion waited moves too, and the column transition policy is asked for it, instead of losing its column (audit SF-L4).
  - Positions written by other paths (a new task, an import, a provider sync) are not covered.
- A move whose task changed meanwhile is refused (also in 2.20 and earlier; no GHSA, audit SF-L1). A move or a column-changing `update()` checks the task (column transition policy, reopen limit, the history's from-column) before the lock. When the locked read finds another board, column, archive or completion state, nothing is written and `TaskTreeRefusedException` (`conflict`) is thrown. The Task API answers 409 `TASK_409` with `current_revision`, as for a stale base revision (in a bulk update, the item's entry in `BULK_001` `failures`); re-parent and subtask conflicts keep `PARENT_004`. The board shows "The task changed meanwhile" and the drag reloads on 409. Before, the move went ahead and its history and events named a column the task had already left.
- Unsaved changes are never dropped by the locked read (audit SF-L2). A task copy that is out of date and holds changes not yet saved is not refreshed: the write is refused as the same `conflict`.
- Lock conflicts reach the caller as the driver's deadlock or lock-wait-timeout exception (audit SF-L5). These writes run in one transaction of their own, or join the caller's. At the outermost level, a deadlock that MySQL reported inside the flush's savepoint used to surface as the failed `ROLLBACK TO SAVEPOINT` (1305), with the 1213 only in the exception chain. It now reaches the caller as `Doctrine\DBAL\Exception\DeadlockException` (`LockWaitTimeoutException` for 1205), so a host that retries those keeps working. Inside a caller's transaction the failure reaches the caller as it is.
- New internal SPI `Service\OrderedRowLockInterface`, with the Doctrine implementation `Repository\DoctrineOrmOrderedRowLock` on the bundle's entity manager. A `TaskManager`, `BoardColumnManager` or `TaskApiTaskOperations` built without one writes as before. Stateless (FrankenPHP worker mode, kernel reset false). See [UPGRADING — To 2.21.0](UPGRADING.md#to-2210).
- Known limits, in `docs/SECURITY.md` ("Concurrency: fixed lock order"): a caller that holds task rows in its own transaction before calling these writes, and the import batches and provider sync writers (file or remote order), can still cross a concurrent move. The database then rolls one of the two back for its caller to retry.

### Tests

- `make test-with-db` / `make test-coverage-with-db`: the functional suite on real MySQL 8.4 and PostgreSQL 16 containers (root `docker-compose.yml`, compose profile `db`); the dev image gains `pdo_mysql` and `pdo_pgsql` (REQ-TEST-005).
- PHP 8.4 / 8.5: `DelimitedTableParser::parseStream()` passes the `fgetcsv()` escape argument explicitly (`'\\'`, the value the calls always used), which removes the two deprecations the suite reported (REQ-SF-005). CI shows deprecations (`--display-deprecations`).

### Demo

- The demo is built on UiKit and FormKit (REQ-DEMO-014 / REQ-DEMO-015): `templates/base.html.twig` is UiKit's admin layout with its default theme and a masthead (the dead Tabler-CDN base template, the CDN Bootstrap Icons stylesheet, `admin.html.twig` and `demo.css` are gone), `nowo_ui_kit` uses `css_framework: custom` with `icon_set: svg_inline`, the Twig, TagInput and Tiptap form themes are UiKit's `nowo_ui_layout`, and `nowo_form_kit.css_framework` is `none`. `nowo-tech/ui-kit-bundle` is required by the demo (`^2.52`, `form-kit-bundle` `^2.23`). The icon e2e test checks that no stylesheet comes from a foreign host instead of the Bootstrap Icons font. WebP screenshots (`make -C demo/symfony8 demo-screenshots`) added to the README (REQ-DEMO-013). No bundle runtime change.

### Documentation

- Spec Kit baseline maps all 939 tracked `src/` files (1.23–2.20 additions) and `spec.md` gains the semantic FRs of the API, provider sync, ports, numbers, calendar, recurrence, move / duplicate, multi-board, custom fields, folders, templates, transitions, search and task tree (REQ-SPECKIT-001/003).
- README: own demo section (`make -C demo up-symfony8`, `test-e2e`), coverage figures from CI on 2.20.0 (PHPUnit 11, PHP 22312/22312 statements, TS 201/201 lines) and a `Coverage 100%` badge (REQ-TEST-007, REQ-DOCS-004, REQ-DEMO-013).
- `docs/CONFIGURATION.md`: timeout hierarchy of the provider sync (operation < PHP < server); `docs/DEMO-FRANKENPHP.md`: Timeouts note and the missing "Demo smoke" heading (REQ-RUNTIME-001).
- `docs/PSR.md`: PSR-18 and PSR-14 rows re-justified, PSR-3 / PSR-20 call sites updated (REQ-CS-007).
- Complete tables of contents in USAGE, sync, CONFIGURATION, API, FRANKENPHP-WORKER-AUDIT, CONTRIBUTING and the import guides (REQ-DOCS-005).

### Changed (tooling)

- Dependabot: npm updates for the root and demo e2e manifests (REQ-GH-002); demo `.gitignore` ignores `/.pnpm-store` (REQ-GITIGNORE-003).

## [2.20.0] - 2026-11-15

Target 2.20.0 (minor). No schema change; one new option (`max_subtask_depth`, default unlimited), see
[UPGRADING](UPGRADING.md#to-2200).

### Added

- **Changing a task's parent through the Task API** (Beacon spec 234, T004; MCP `task_update` `parent`): `PUT /v2/task/{id}`
  takes `parent`, a task of the same board to move the task (with its subtasks) under, or `null` to detach it to the top
  level. Tasks level and the edit right on both tasks, as `parent` on create (a parent the task already has is not
  asked again). Refusal codes: 400 `PARENT_001` (another board), 400 `PARENT_002` (the task itself), 409 `PARENT_003`
  (one of its subtasks, at any depth), 409 `PARENT_004` (a concurrent tree change held the rows), 409 `PARENT_005`
  (deeper than `max_subtask_depth`). Every other check of the update runs first; the parent change is its first write,
  and the whole update is one transaction. See [API](API.md#changing-a-tasks-parent-since-220).
- **`Tree\TaskReparenterInterface`**, a framework-free port (ids in, `TaskReparentResult` out,
  `TaskTreeRefusedException` with a stable `reason`), aliased to the domain service `Tree\TaskReparenter`. It locks the
  task's row and the new parent's path to the root and checks on the committed rows, inside one transaction (its own, or
  the caller's: no savepoint). The Task API, imports and provider syncs all change parents through it. One history row
  of the new type `TaskChangeType::Parent` (also between two parents with the same title) with the write provenance, a
  new revision, and `TASK_UPDATED` with the changed field `parent` after the commit.
- **`max_subtask_depth`** (int ≥ 1, default null = no limit): the most ancestors a task may have. Enforced on every
  write that changes depth: create with a parent (Task API, checklist items, board UI, `TaskManager::create()`), a
  parent change (counting the moved subtree's height, measured level by level under lock), copies and recurring
  occurrences (`TaskCopyRefusedException` `too_deep`), imports and provider syncs (the row goes under its deepest allowed
  ancestor, or a parent change is skipped, with a warning / `parent_too_deep`). Trees already deeper stay readable,
  editable and movable up. `Tree\TaskTreeLimits` holds the rule and the bounded walks.
- `TaskEventDeferral` is a public service: a host that calls a port inside its own transaction wraps it in `defer()`, so
  the events wait for its commit.
- **Column maps ask the column transition policy** (audit PW-D2-L1): `FolderStatusSets::setStatusSet()`,
  `BoardConfigurationApplier::apply()` / `applyById()` take an optional `?ColumnTransitionVia $via` (none: `web`,
  operation `columns`); joining a folder that shares its statuses asks too, with `web` through the unchanged
  `TaskBoardRestructureInterface::moveBoardToFolder()` or with the caller's channel through the new companion port
  `Folder\TaskBoardRestructureViaInterface::moveBoardToFolderVia()`. Every
  live task the column map moves to another status is asked of the policy before the transaction; the first refusal
  (`ColumnTransitionRefusedException`) changes nothing. 2.19.0 moved them without asking.

### Changed

- `PUT /v2/task/{id}` reads `parent` instead of answering it as a `not_supported` warning. A bulk update still refuses it.
- Imports and provider syncs change a matched task's parent through the port (locked, committed rows) instead of
  checking the loaded tree: a parent change committed meanwhile (by the API or another run) can no longer close a cycle
  (audit PX-M2). The change is now recorded in the history and dispatches `TASK_UPDATED`, as any other parent change.
- Every tree walk is iterative, remembers what it saw and stops at `TaskTreeLimits::SAFETY_CAP` (10,000) levels, with or
  without `max_subtask_depth` (audit PX-M2 / PX-L4): subtask progress, the task tree, the Gantt order, the subtask tree of
  the task page (at most 64 nested levels shown; deeper subtasks still count), move and copy subtrees, the move's locks and
  snapshot, erasure. A loop already in the data no longer crashes a page or a worker: reads stop, a move, copy or
  recurrence through it is refused (`tree_loop`), a parent change through it is `PARENT_003`, and a detach repairs it.
  2.19's restructure (`moveTasks()`) walks the same way: a loop or a tree past the cap is refused with the new
  `TaskBoardRestructureRefusedException` reasons `tree_loop` / `too_deep`, nothing written.
- `TaskMover`'s lock-conflict detection moved to the internal `Doctrine\LockConflict` (same behaviour).

### Fixed

- **Task API transactions after a MySQL / MariaDB deadlock** (audit PX-M1; affected 2.16.0 to 2.19.x in FrankenPHP worker
  mode on MySQL / MariaDB): when InnoDB had ended the transaction, the second rollback threw inside the clean-up, so the
  connection kept a DBAL nesting level of 2 and every later write of the worker was saved but answered 500. The rollback
  now closes the connection when it fails at the outermost level, and the clean-up always runs.
- **Imports, provider sync pages, provider unlinks, and 2.19's folder, restructure and custom field writes after a MySQL /
  MariaDB deadlock** (audit PX-L6): the same pattern
  (a rollback that throws because the server already ended the transaction) skipped the clean-up and left the
  connection's nesting level behind. They now roll back through the shared `Doctrine\TransactionRollback`, as the Task
  API, the board move and the re-parent do: back to the level they entered at, closing the connection only when that
  fails at the outermost level.
## [2.19.0] - 2026-11-15

Target 2.19.0 (minor). Schema change (see UPGRADING "To 2.19.0").

### Added

- **Folders and the restructure service (2.19.0, Beacon spec 234 FR-031 / FR-045).** A tenant's boards can be grouped in
  folders (`Entity\TaskBoardFolder`: name, Markdown description, order; `task_board_boards.folder_id`).
  `Folder\TaskBoardRestructureInterface` (public, framework-free: ids in, VOs out) creates, updates, lists and deletes
  folders (only an empty one), moves a board into or out of a folder, and moves tasks between the boards of one tenant
  (`moveTasks()`): each task with its subtree, keeping id, number (tenant scope), comments, time entries (TimeTrack keeps
  the task id), tags, documents, links and history; the column is mapped by an explicit map (source column id or name =>
  target column id or name), else by name, else the target's first open column (a completed task: its last column). One
  transaction; another tenant's folder, board or task is `not_found`; the entity manager is reset when a failure closed
  it (worker mode, kernel reset off); `TASK_BOARD_CHANGED` after the commit. A dependency is kept when both boards are
  in the same folder (`Folder\TaskBoardDependencyScope`), else removed with a history row.
- **Column types (FR-033).** `BoardColumn` gains a type (`Enum\ColumnType`: `open`, `custom`, `done`, `closed`;
  column `task_board_columns.column_type`). A task in a `done` or `closed` column is completed, so a board may have two
  closed columns (*hecho*, *cancelada*; at most two). A board without types keeps its meaning by position (first `open`,
  last `closed`, the rest `custom`), exactly as before; the first type set on a column writes the position types of the
  others (`Support\ColumnTypes`). Completion, *Done*, reopening limits, column deletion, imports, moves, duplicates and the
  sync's checklist items follow the type. Task API: `status.type` is the column's type (`done` is new); `type` is read on
  `POST/PUT /v2/list/{id}/status…` (before: warned as not supported).
- **Column types meet the 2.16 column transition policy.** `ValueObject\BoardColumnSnapshot` gains `type` (the column's
  type, read among the board's columns; a new trailing constructor argument, null by default) and
  `TaskStatusChangedEvent::$toType` is filled (it was always null in 2.16 and 2.17). The Task API's *humans only* guard
  of the completion column (audit PC-M1) follows the types: on a typed board an `api` / `mcp` caller may not add a
  `done` or `closed` column, or retype a column into or out of them, while one of the board's done columns is flagged;
  reordering a typed board no longer moves the completion, so it is allowed. Reopen limits of `PUT /v2/task/{id}` and
  the bulk update count a task leaving the done columns (before: leaving the last column, read from an unsorted list).
- **Audit PW, column changes in a sharing folder.** A column edit (add, update, reorder, delete, humans-only flag) on a
  board whose folder shares its statuses changes every board of the folder, so `BoardColumnManager` now asks, with an
  actor, the folder right and the restructure right on every board of the folder (`FolderStatusSets::assertMayChangeColumns()`)
  and refuses `TaskBoardRestructureRefusedException` (`not_allowed`) before anything changes: a flash in the board UI,
  403 `ACCESS_002` on the Task API (PW-H1). `propagateFrom()` takes the actor (the column events carry it, new optional
  `AbstractColumnEvent::$actor`) and never rewrites a board it may not restructure. The tasks a retype, a status set or
  its propagation moves or completes get a `column` / `completed` history row and TASK_STATUS_CHANGED (operation
  `columns`), TASK_COMPLETED or TASK_REOPENED after the commit (PW-L5). A dependency between two tasks of one board of a
  folder is checked for cycles across the folder's boards (PW-L3). Audit delta PW-1: joining a folder that shares its
  statuses needs the restructure right on every board already in it (D1-L1); applying a saved column set to a board of
  such a folder goes through the same rights (`ColumnSetManager::applyToBoard()` takes the actor) and carries the new
  columns to the other boards (D1-L2); a column deletion asks the column transition policy, through the caller's
  channel, for the tasks it moves on the other boards too, all or none before anything is written (D1-L3); the
  follow-up events take the channel of the host's write provenance (D1-I1); the propagation resolves its actor as an
  entity of the bundle's manager (D1-I3).
- **Dependencies across the boards of a folder (FR-032).** `TaskDependencyManager` accepts two tasks of two boards of the
  same folder (cycles checked across the folder); any other pair is still `other_board` (`LINK_002`).
- **Shared status sets (FR-034).** `Folder\FolderStatusSets::setStatusSet()` / `shareFrom()` give every board of a folder
  the same columns (name, order, type; `task_board_folders.status_set`), in one transaction, never orphaning a task: a
  column that holds tasks and is dropped needs a column map (`columns_in_use` otherwise). A board moved into the folder
  takes the set; a column edit on one board is carried to the others after it is saved (a sibling that would orphan
  tasks is logged and left as it is). `Configuration\BoardColumnSpec` / `BoardColumnsApplier` are the data and the
  applier; a spec carries the column's 2.16 *humans only* flag too (`humansOnly`, false when an older array has none).
- **Native custom fields (FR-028).** `Entity\TaskCustomField` (text, number, dropdown with coloured options; per tenant or
  per board) and `TaskCustomFieldValue` (one per task and field). `Field\TaskCustomFieldManager`: `define()`,
  `update()`, `delete()` (under the restructure policy), `setField()` (history row `custom_field`), `valuesOf()` and the
  operator filters (`=`, `≠`, `<`, `>`, is set, is not set, in). Task API: `GET /v2/list/{id}/field` lists the native
  fields first, `POST /v2/task/{id}/field/{field_id}` writes a native field (a provider's keeps 409 `FIELD_001`), task
  lists take `custom_fields`, and a task's `custom_fields` carries the native values. UI: a row per field on the task
  form and a column per field plus an operator filter on the list view. `valuesOf()` gives each task's values in the
  fields' order (the order of `fieldsFor()`) on every database; a tenant field's `tenant_key` is a key column
  (REQ-SEC-006: binary NO PAD collation on MySQL / MariaDB). Audit PW: a number whose integer part is above PHP_INT_MAX
  is refused (`invalid`) instead of being answered saturated by the Task API (PW-L1); a task moved to another board takes
  its old board's field values to the target's field of the same name and type, or loses them with a history row
  (`TaskBoardMoveResult::$droppedFieldValues`), and `hasValues()` of a board's field counts only tasks still on it (PW-L6).
- A folder's `tenant_key` is a key column (REQ-SEC-006): binary NO PAD collation on MySQL / MariaDB, as the boards'.
- Demo: migrations `Version20261115100000` (folders), `Version20261115110000` (column types, status sets),
  `Version20261115120000` (custom fields), `Version20261115130000` (numbering prefix).
- **Board configuration as data (Beacon block W, work method presets).** `Configuration\BoardConfiguration` — a
  framework-free VO, serialisable to and from an array or JSON — holds a board's columns (order, name, type, colour,
  icon), its own custom fields (options and colours), its task templates (through
  `BoardTemplatesConfigurationInterface`; the default `NoBoardTemplates` has none: the bundle's 2.16 task templates
  are not wired to it yet, so a host aliases its own) and its numbering prefix.
  `BoardConfigurationExporter::export(board)` reads it; `BoardConfigurationApplier::apply(actor, board, configuration,
  columnMap)` replaces the board's configuration in one transaction, under the restructure policy, never orphaning a
  task (`columns_in_use` without a column map) and never dropping field values silently (`fields_in_use` unless
  `dropFieldValues`); `applyById()` / `exportById()` are tenant-checked. Every refusal known in advance (columns in use,
  fields with values, an invalid prefix and, since audit PW-M2, field definitions: two fields of one name, more than 200
  options, a duplicate or empty option name, a colour that is not hex) is checked before the transaction opens, so a
  refused apply leaves the entity manager and the caller's board as they were (worker mode, kernel reset off). The
  tasks an apply moves or completes get their history rows and events (audit PW-L5).
- **Numbering prefix.** `TaskBoard::numberPrefix` (`AIF` shows task 12 as `AIF-12` instead of `#12`); the Task API's
  `custom_id` is `AIF-12` when the board has a prefix and the task a number.
- **Restructure policy port** `Folder\TaskBoardRestructurePolicyInterface` (`restructure.policy`; default
  `ManageRightRestructurePolicy`: the create-board decision for folders, `canManageBoard()` for a board).
- **Task API folders**: `GET/POST /v2/space/{id}/folder` (before: always empty), `GET/PUT/DELETE /v2/folder/{id}`
  (409 `FOLDER_001` while lists are in it), `GET/POST /v2/folder/{id}/list`. A list's and a task's `folder` is its real
  folder (`hidden: false`) when it has one.

### Changed

- Task API: `GET /v2/space/{id}/list` lists the folderless boards only, as ClickUp does; a board in a folder is listed
  by `GET /v2/folder/{id}/list` and `GET /v2/space/{id}/folder`, or with `include_folders=true` (default:
  `api.lists_include_folders`, false). Nothing changes until a folder is used.
- `moveTasks()` asks the host's column transition policy (`column_transition_policy`, 2.16.0) for every task that changes
  board, as it enters its column on the target (operation `ColumnTransitionVia::OP_BOARD_MOVE`, `board_move`), before
  anything changes; the new optional `$via` carries the caller's channel (null: the `write_provenance_provider`'s channel, else `web`), so an MCP server that passes
  `mcp` cannot reach a *humans only* column through a move. A refusal is `ColumnTransitionRefusedException`.
- `moveTasks()` keeps each task's completion consistent with its column (audit PW-M1): a column map or a same-name
  column is used only when it fits (an open task never lands in a done column, a completed one never in an open column);
  otherwise the move rule decides, as for a move from the board UI. `TaskBoardMoveResult::$columnMapIgnored` lists the
  moved tasks whose map entry was not used (audit PW-D1-I2).
- `moveTasks()` refuses `stale` (`TaskBoardRestructureRefusedException::STALE`) when a moved tree changed between its
  read and its row locks (audit PW-L2): nothing is changed, the caller retries.
- `moveBoardToFolder()` with a folder needs the folder right of its tenant (`mayManageFolders()`) besides the board's
  (audit PW-H1); leaving a folder keeps the board's existing dependencies on the folder's boards (PW-I4).
- `folder()` / `folders()` do not check who asks: the host scopes the ids and tenants it passes (PW-I3).
- `moveTasks()` returns `formerParents` (moved task id => its parent before the move) and writes `parent:<id>` as the
  context of the `board_moved` history row, so a host can archive the emptied story.

## [2.18.0] - 2026-11-14

Target 2.18.0 (minor). Additive; one schema change (nullable columns), see [UPGRADING](UPGRADING.md#to-2180).

### Added

- **Member badges (Beacon spec 234, D-20261114-05).** `member_badge_provider`: a framework-free port
  (`Member\MemberBadgeProviderInterface::badgesFor()` / `badgesForMany()`, `ValueObject\TaskBoardUserRef` in,
  `Member\MemberBadge` out) for a pill next to a member's name in the history, the comments and the assignee / watcher
  chips (Beacon: *Agent* for service accounts). Plain-text values with an allow-listed variant (`neutral`, `info`,
  `success`, `warning`, `agent`), printed escaped; asked once per task page and memoised per request only
  (`Member\MemberBadges`, reset at every boundary). The `member_label` macro takes `badges = true` where it shows them,
  and `manage/_member_label_suffix.html.twig` has a `member_label_suffix` block for presentation overrides. Without a
  provider nothing is asked and the output is byte-identical.
- **Write provenance (Beacon spec 234).** `write_provenance_provider`: a framework-free port
  (`Provenance\WriteProvenanceProviderInterface::current(): ?WriteProvenance`, `WriteChannel` `web|app|api|mcp`, actor
  label) asked at every task write that records history and every comment added or edited. Stored on history rows
  (`channel`, `actor_label`) and, as the last write, on tasks and comments (`updated_by_id`, `channel`, `actor_label`).
  The actor label is plain text, cut to 120 characters when stored (never refused), printed escaped. The history and
  comments show "via API · label"; the Task API answers of tasks and comments gain `created_by`, `updated_by`,
  `channel` and `token_name`. Without a provider the provenance columns stay `NULL`.
- The account erasure (`TaskSyncPeopleReassigner::detachUser()`) drops the person from `updated_by_id` and, with
  `$anonymise`, clears the actor labels of the rows they wrote.

- Audit PS (before the tag): `token_name` only when the host shows the writer to the viewer (PS-M1); the three
  last-write columns are written together (PS-L1); an unknown `channel` in the database reads as null (PS-I2); the
  task page without providers is byte-identical to 2.17 (PS-I1); UPGRADING gives SQLite `ADD COLUMN` statements
  instead of a table rebuild (PS-M2).

### Changed

- `Task` and `TaskComment` keep their last writer (`updated_by_id`) from now on, with or without a provider. A change of
  `updatedBy`, `channel` or `actorLabel` alone is no new task revision.

## [2.17.0] - 2026-11-14

Target 2.17.0 (minor). No schema change, no migration, no configuration change.

### Fixed

- **Task revisions are incremented by the database (audit PC-L4, spec 234 FR-018).** Until 2.16.0 the revision was
  computed in PHP and written as a value, so a writer that does not lock the row (the board UI, `PUT /v2/task/{id}`
  without `If-Match` / `base_revision`, a sync, a recurrence) and loaded the task before a locked write committed saved
  the same number for different content, and a later `If-Match` passed on stale data. `Doctrine\TaskRevisionListener`
  now only marks the changed tasks in `onFlush`; inside the flush's own transaction, after the task's (or its member's)
  row is written, it runs `UPDATE … SET revision = revision + 1 WHERE id = ?` and puts the value written into the
  object (`Doctrine\TaskRevisionIncrement`: `RETURNING` on PostgreSQL / SQLite, `LAST_INSERT_ID(revision + 1)` and the
  connection's insert id on MySQL / MariaDB, so no read is added; UPDATE then SELECT on any other platform).
  The row stays locked by that transaction until the commit, so every write gets the next number after the last
  committed one; a rolled-back write takes its 1 with it. The column is mapped `updatable: false` (attributes and XML),
  so no flush writes a revision from PHP any more. What counts as a revision is unchanged: once per flush, never for a
  position, total time or `updatedAt` change alone, also for an assignee or watcher added or removed. Tested with two
  entity managers on two connections (one in-memory SQLite connection by default; MySQL 8.4 and PostgreSQL 16 in CI).
- **A task deleted during a write (audit PG-L1).** The increment answers "row gone" the same way on every platform
  (no row from `RETURNING`, 0 affected rows on MySQL / MariaDB and elsewhere): the flush succeeds as in 2.16 and the
  object keeps its revision, instead of a 500 (`NoIdentityValue`) on MySQL / MariaDB or revision 0 on PostgreSQL /
  SQLite. A mark a failed flush left on a task is dropped by its next flush (audit PG-I1).
- **Column deletion order (audit PG-L2).** `BoardColumnManager::delete()` asks the column transition policy and moves
  the tasks in the column's order (position, then id) instead of the board collection's undefined order: the refusal
  reported and the order of the moved cards no longer depend on the database (MySQL loaded them by primary key).

### Changed

- `Task::bumpRevision()` (`@internal`, called only by the bundle's listener) is replaced by the `@internal`
  `markRevisionPending()` / `takeRevisionPending()`. `TaskRevisionListener` (`@internal`) also listens to
  `postUpdate`, `postPersist` and `postRemove`.

## [2.16.0] - 2026-11-13

Target 2.16.0 (minor; Symfony Beacon spec 234 "AI Flow on Beacon tasks", steps 2–6). Additive: with an unchanged
configuration every existing answer and behaviour stays, except that the Task API answers gain `revision`,
`humans_only` and an `ETag`, and `/v2/team` lists members once `api.hooks.members` is set. **Schema change for every
host** (three columns, one optional index) and one more table with the opt-in task templates: see
[UPGRADING](UPGRADING.md#to-2160).

### Added

- **Column transition policy** (FR-014 – FR-017). `Transition\ColumnTransitionPolicyInterface::decide(ColumnTransition):
  ColumnTransitionDecision` (framework-free: board, task and column snapshots, the task's tags, the actor and a
  `ColumnTransitionVia` channel `web` / `api` / `mcp` / host label and operation `create` / `move` / `bulk` /
  `checklist`). Asked before anything changes by every move of `TaskManager` (`move()`, previous / next / done,
  `moveToColumn()`, a column change in `update()`, a create in a column), board UI included, and by every Task API
  operation that sets a status (create, update, bulk, checklist items) with the principal's own channel (an MCP
  call reads `mcp`, never `web`). A refusal carries a code and a message: the Task API answers 403 with that code
  (`STATUS_HUMANS_ONLY`, a host's `WIP_LIMIT`, `BLOCK_REASON_REQUIRED`, …; `STATUS_REFUSED` by default) and message;
  the board shows the message as a flash and the dragged card goes back (409 on the drag). Option
  `column_transition_policy` (default `AllowAllColumnTransitionPolicy`); the bundled opt-in
  `HumansOnlyColumnTransitionPolicy` refuses `api` and `mcp` into a *humans only* column, checklist items included
  (strict; `humans_only_policy.allow_checklist: true` lets them tick checklist items).
  `TaskManager` methods gain an optional trailing `?ColumnTransitionVia $via` (null = `web`) and
  `assertCanEnter()`; `ColumnTransitionRefusedException` (with the decision) is new.
- **`humansOnly` column flag** (`task_board_columns.humans_only`, default false): `BoardColumn::isHumansOnly()` /
  `setHumansOnly()`, `BoardColumnFormData::$humansOnly`, `BoardColumnManager::setHumansOnly()` (the domain setter a
  board configuration copier uses; COLUMN_UPDATED with field `humansOnly`), a toggle in the add / edit column dialogs
  (`board.column_humans_only_field`, shown by default only with a `column_transition_policy`), a tag in the column
  header, and `humans_only` on every API status (read, and written by `POST` / `PUT /v2/list/{id}/status…`).
- **Optimistic locking** (FR-018). `Task::getRevision()` (`task_board_tasks.revision`, 1 for a new task) is bumped once
  per flush that changes the task (its position, total time and `updatedAt` aside) or its assignees / watchers
  (`Doctrine\TaskRevisionListener`). The Task API returns `revision` on every task and `ETag: "n"` on
  `GET` / `PUT /v2/task/{id}`; `PUT /v2/task/{id}` honours `If-Match` (`"n"`, `n`, `W/"n"`, `*`) or `base_revision`: the
  row is locked, a stale value answers 409 `TASK_409` with `current_revision` and nothing is written.
- **Atomic bulk update** (FR-021): `POST /v2/task/bulk` with `{"tasks": [{"id", "base_revision"?, "description" |
  "markdown_content", "status", "tags", "priority", "due_date", "start_date", "assignees": {"add", "rem"}}]}`, at most
  50 tasks of one space (`BULK_003`, `BULK_002`), one transaction (rows locked in id order). Any refusal writes nothing
  and answers 409 `BULK_001` with every failing item in `failures` (index, id, its own status and ECODE, err,
  `current_revision`); a
  field a bulk item does not take is refused. After the commit, one `API_WRITE` per task (`task.bulk_update`) and one
  `TaskBoardEvents::API_BULK_WRITE` (`TaskApiBulkWriteEvent`, with `$count`), so a host counts N writes. Worker mode:
  refusals are checked before the first write; a failed write rolls back, resets a closed manager and reloads the
  touched tasks (`Api\Operation\TaskApiTransaction`). The one-space rule compares the tenant keys byte for byte
  (2.15.1, REQ-SEC-006): a look-alike tenant is another space.
- **Text search** (FR-026): `query` on `GET /v2/team/{id}/task` and `GET /v2/list/{id}/task`, through
  `Search\TaskTextSearchInterface` (option `search.provider`), default `DoctrineTaskTextSearch`: every word in the title
  or description (and, with `search.comments`, a comment that is not deleted); MySQL FULLTEXT with `search.fulltext`
  (index mapped on MySQL only, `search.min_token_length`), `LIKE` with escaping elsewhere and for short words; user text
  never reaches the server as boolean-mode operators. Matches are taken only within the boards the token reaches,
  before any page or limit, then every other filter and *My tasks* apply in SQL; more than `search.max_matches`
  (default 500) answers 400 `SEARCH_001`.
- **Team members** (FR-025): `Api\Hook\TaskApiMembersInterface` (`api.hooks.members`, default empty) with
  `Api\Value\TaskApiMember` (id, name, `isServiceAccount()`, e-mail, colour, picture). `/v2/team` lists them as
  ClickUp's `members[].user` plus `service_account`; the e-mail is kept only on the viewer's own row whatever the host
  returns. `GET /v2/team/{id}/member` (all) and `?name=` (prefix of the name or a word of it, case and accents aside;
  id, username and service-account flag only; at most 20). A team the viewer's workspace hook does not list is 404
  before the host is asked.
- **Comment edit**: `PUT /v2/comment/{id}` (`comment_text`, ClickUp's shape, answers `{}`), for a token that may comment
  on the comment's task, then `api.hooks.comment_edit_policy` (`TaskApiCommentEditPolicyInterface`, default
  `AuthorOnlyTaskApiCommentEditPolicy`). Missing, deleted, out of reach or not editable: 404 alike.
- **`TASK_003` names the task (Beacon spec 234).** The 409 a task that cannot be numbered answers (its scope's counter
  belongs to a look-alike scope, 2.15.1) now carries `task_id` and `scope`, so a client that writes many tasks at once
  does not bisect its batch to find the offending one. `scope` is the key the caller's **own** board asks for, never the
  look-alike key stored for another tenant, and nothing else of the task is exposed. It stays a request-level refusal,
  never an entry of a bulk update's `failures`: the write is all or none.
  `Exception\TaskNumberScopeConflictException` carries `$scopeKey` and `$taskId` (no number: the conflict is raised
  before one is reserved).
- **`TaskBoardEvents::TASK_STATUS_CHANGED`** (`TaskStatusChangedEvent`): after every column change of a task, whatever
  the channel: task and column snapshots, actor id, channel / operation, and `$toType` (always null until column types
  arrive in 2.17).
- **Dependents**: `TaskDependencyManager::dependentsOf(Task)` and `Repository\TaskDependentsLookupInterface`
  (implemented by `DoctrineOrmTaskDependencyRepository`): the tasks blocked by a task, of its tenant only.
- **Task templates** (Beacon spec 234, FR-061; opt-in `task_templates.enabled`). A template belongs to one board or one tenant and holds a name, a Markdown description body, default tags and a default column (board templates: a column id of the board; tenant templates: `default_column_name`, applied only on an exact `===` match on the board, else the board's first column).
  - Table `task_board_task_templates` (attribute and XML mapping, additive), `Template\TaskTemplateManager` (create, update, delete, list, `usableOn()`, `usable()`, `prefill()`).
  - Host port `Template\TaskTemplatePermissionInterface` (`canManage` / `canUse`, framework-free VOs `TaskTemplateScope` and `TaskTemplateSnapshot`), option `task_templates.permission`; the default `DefaultTaskTemplatePermission` falls back to the existing rights (manage board / `security.manage_roles` / add tasks).
  - Add-task dialog: a *Template* picker (`TaskTemplatePickerType`) that pre-fills the description, the tags and the column, all still editable.
  - A template's default column reaches `TaskManager::create()` through the same `TaskFormData::columnId` an explicit `status` uses, so the column transition policy decides on it too: a template pointing at a *humans only* column is refused with that policy's code and message, byte for byte the answer that `status` would give (`ApiTemplateTransitionPolicyTest`).
  - Task API: `GET /v2/list/{id}/taskTemplate`, and `template_id` on `POST /v2/list/{id}/task` (body fields win over the template; any template the board does not offer is the same 400). `TaskApiTemplateOperations` for in-process (MCP) callers.
  - Templates as data for configuration presets (Beacon block W, TaskBoard 2.17 board configuration): `TaskTemplateManager::export()` / `replaceAll()`, `TaskTemplateSnapshot::toArray()`, `TaskTemplateData::fromArray()`.
  - `TaskBoardResourceAccessChecker::canManageTenantTemplates()`.

### Security (audit PC, before the 2.16.0 tag)

- **PC-M1 — the *humans only* gate can no longer be lifted through the column endpoints.** An `api` / `mcp` caller
  (`HumansOnlyColumnTransitionPolicy::MACHINE_CHANNELS`) with a Full token and the manage-columns right could clear a
  column's `humans_only`, move a task in and set it back; delete a column so that its tasks landed in a humans-only one
  (the policy was never asked); or reorder / add columns so that a humans-only last column (the completion column) was
  no longer last. Now, before anything changes, `PUT /v2/list/{id}/status/{status_id}` with another `humans_only`
  value, `POST /v2/list/{id}/status` with `humans_only: true` or while the last column is humans-only,
  `DELETE /v2/list/{id}/status/{status_id}` of a humans-only column and `PUT /v2/list/{id}/status/order` that moves a
  humans-only last column away from the end answer **403 `STATUS_HUMANS_ONLY`**, byte for byte the answer a refused
  `status` gets (`TaskApiRefusal::humansOnly()`, `HumansOnlyColumnTransitionPolicy::MESSAGE`). Sending a column's
  current `humans_only` value is accepted; a host's own channel label and the board UI are not affected.
  `BoardColumnManager::delete()` now asks the column transition policy for **every task it moves** (new operation
  `ColumnTransitionVia::OP_COLUMN_DELETE`), all or none: one refusal keeps the column and every task
  (`ColumnTransitionRefusedException`; the API answers the policy's 403, the board UI shows its message). It gains an
  optional trailing `?ColumnTransitionVia $via` (null: `web`) and an optional `?ColumnTransitionPolicyInterface`
  constructor argument (autowired); without an actor (a worker) the policy is not asked, as for an import.
- **PC-L1 — a refusal decided while a bulk update writes is `BULK_001`.** A stateful host rule (a WIP limit that counts
  the items already written in the same transaction) refusing the second item used to answer a plain 403; it now
  answers 409 `BULK_001` with that item in `failures` (its own status and ECODE), and every write of the request is
  still rolled back.
- **PC-L2 — tag changes are asked to the column transition policy.** When the tags of a task that stays in its column
  change (`TaskManager::update()`, `TaskManager::addTag()`, `POST` / `DELETE /v2/task/{id}/tag/{name}`, a bulk item's
  `tags`, a checklist rename), the policy is asked with the new operation `ColumnTransitionVia::OP_RETAG` (`from` and
  `to` are the same column, `tags` the new ones), so a rule keyed on `repo:` tags cannot be bypassed by moving a task
  untagged and tagging it afterwards. The bundled humans-only rule allows a retag (it is not an entry).
  `TaskManager::addTag()` gains an optional trailing `?ColumnTransitionVia $via`. A checklist rename retags every item
  in one transaction (all or none); `TaskApiChecklistOperations` gains an optional trailing `?TaskApiTransaction`.
- **PC-L3 — tenant templates and the tenant.** `DefaultTaskTemplatePermission` also asks the host's own tenant-aware
  access checker (`security.access_checker` implementing `TenantAwareTaskBoardAccessCheckerInterface`) whether the
  person may list the boards of the template's tenant before letting them manage that tenant's templates. The bundled
  checkers ignore the tenant and change nothing.
- **PC-L4 — docs.** UPGRADING now says the schema change runs **before** the deploy, and documents that a writer without
  `If-Match` / `base_revision` racing a locked write may produce the same revision number (see UPGRADING).
- REQ-SEC-006: template ids and tenant keys are matched exactly (`Support\ExactKey` on every row read back, before any cap); a tenant key with edge whitespace, control or format characters is refused on entry, and `task_board_task_templates.tenant_key` gets the binary NO PAD collation of the other key columns (2.15.1).

## [2.15.1] - 2026-11-13

Target 2.15.1 (patch). See [UPGRADING](UPGRADING.md#to-2151): MySQL / MariaDB hosts change the collation of the key
columns.

### Security

- **Tenant keys, board slugs, import external ids and task-number scopes are matched byte for byte (REQ-SEC-006, audit
  F5, Info/Low).** On a MySQL / MariaDB `*_ci` or PAD SPACE collation `acme` also matched `Acme`, `acmé` and `acme `:
  a look-alike tenant's board names showed in a tenant's board lists (`findActiveByTenant`),
  `findOneByTenant` could pick a look-alike's older board, an import treated a look-alike tenant's links as "already
  imported elsewhere", and `TaskNumberLedger::purgeScope('acme')` also deleted `Acme`'s ledger and counter. Serving a
  board was never affected (`TaskBoardTenantContext::owns()` compares with `===`).
  - The key columns get a binary NO PAD collation from the mapping listener (`tenant_key` and `slug` of the boards,
    `external_id` / `import_source` of the task links, `scope_key` of the task numbers, counters and column sets, and
    `external_id` / `scope_key` / `workspace_id` of the sync tables): `utf8mb4_0900_bin` on MySQL 8.0.17+,
    `utf8mb4_nopad_bin` on MariaDB, `utf8mb4_bin` on older MySQL. The unique `(tenant_key, slug)` key no longer folds.
  - Every lookup and list keeps only the rows whose key is `===` the one asked (`DoctrineOrmTaskBoardRepository`,
    `DoctrineTaskImportLinkLookup`, `findImportedByExternalIds`, `TaskNumberLedger::find*()`, `findByScope`, the sync
    item and directory lookups), and the first board of a tenant is chosen after the exact match, not before.
  - `purgeScope()` selects the ledger and counter rows first, keeps the exact ones and deletes them by primary key; a
    task-number reservation whose counter row turns out to be a look-alike scope's fails closed (rolled back).
  - Keys that cannot be matched exactly (edge whitespace or NBSP, control or format characters, invalid UTF-8, more
    than 191 characters) are refused where they enter: `TaskBoardTenant`, `TaskBoard::setTenantKey()`, `ColumnSet`,
    the board creator, `purgeScope()`; the default tenant resolver answers 404 for such a slug.
  - Writes on a column that still folds (before the UPGRADING ALTER) never hit a unique key and close the entity
    manager (audit OM): a provider task whose sync item exists only as a look-alike (`T1` for `t1`) is skipped and
    reported (`external_id_look_alike`), and so is a look-alike workspace's people directory (`workspace_look_alike`);
    the board creator counts a look-alike tenant's slug as taken and suffixes it; a task whose number counter is a
    look-alike scope's is refused before it is scheduled (`TaskNumberScopeConflictException`, 409 on the pages,
    `TASK_003` on the API). A sync run that still fails reopens the closed manager.
  - The request's tenant (`TaskBoardTenantContext`) answers 404 for a `{tenantSlug}` that cannot be matched exactly, for
    a resolver that refuses the tenant's key, and for a tenant whose slug is not exactly the one in the URL.
  - The calendar day annotations a host returns (`calendar.day_annotation_provider`, `assigneeDays()`) are read by the
    exact assignee id asked: the answer is re-keyed in PHP and a key that is not byte for byte one of the ids the bundle
    asked for annotates nobody, instead of being reached through PHP's array-key juggling. Hardening, in line with the
    other id lookups; the ids asked are the bundle's own (`TaskMember` of the page's tasks) and the viewer and tenant
    are passed to the provider, so no annotation crossed a tenant before.

### Fixed

- **`server_version` without a patch number is logged (REQ-SEC-006 item 8).** A MySQL `server_version` of `8.0` or `8`
  cannot select `utf8mb4_0900_bin`; the key and user-id columns then fall back to the PAD SPACE `utf8mb4_bin` and the
  bundle logs a warning. The user-id columns of `user_reference: id` also honour a MySQL older than 8.0.17 now.
- **Id-mode erasure and filters stay under the database's parameter limit (audit OC, Low).** `detachUser()` of
  `TaskTimeEntrySnapshotPurger` and `TaskSyncPeopleReassigner` update the exact rows 500 primary keys at a time, and
  the API task list and the multi-board assignee filter keep their candidates in SQL and drop only the tasks matched
  through a look-alike id, instead of binding every task id of the user (PostgreSQL accepts 65,535 parameters).

### Added

- **`SyncActorProviderInterface` is autowirable (Beacon request).** The default `ConnectionCreatorActorResolver` also
  implements the framework-free twin (same answers for a `TaskBoardSnapshot` as for the entity) and is aliased, public,
  under `Sync\Hook\SyncActorProviderInterface`, so a host moves off the deprecated `SyncActorResolverInterface` without
  copying its logic. The deprecated path is unchanged. When `sync.actor_resolver` names a service that implements the
  twin, that service takes the alias instead (audit OM TB-I1), so autowiring never hands out the bundle's default in
  place of a host's stricter resolver. See [UPGRADING](UPGRADING.md#sync-actor-resolver-the-framework-free-twin-is-autowirable).

### Tests

- `ScopeKeyLookAlikeTest`: `Bob`, `bób`, `bob `, `bob\n`, NBSP and ZWSP tenants side by side on the bundle's mapping
  (MySQL / MariaDB NO PAD, SQLite, PostgreSQL), and on key columns recreated with a folding collation (SQLite NOCASE,
  MySQL / MariaDB `utf8mb4_general_ci`) every lookup, the import lookup, the ledger, `purgeScope()` and the counter
  drop the look-alikes' rows. `ExactKeyTest`, `KeyCollationTest`, `SyncActorProviderAliasTest`,
  `DddHostEraseChunksTest` (an id-mode erasure of 66,000 rows). `TaskBoardPortsPassTest` also covers which service the
  public `SyncActorProviderInterface` alias ends up on.

### Documentation

- `docs/SECURITY.md`: record the latest AI security audits (Appendices NN, NI, KO, JY) with dates and grade (REQ-SEC-004).

## [2.15.0] - 2026-11-13

Target 2.15.0 (minor; REQ-ARCH-001 / REQ-RUNTIME-002). Every change is additive: with an unchanged configuration and
unchanged host services TaskBoard behaves exactly as 2.14.1 (the whole functional suite also runs through the new
ports, see Tests). See [UPGRADING](UPGRADING.md#to-2150).

### Added

- **Framework-free host ports (REQ-ARCH-001 rules 1 and 3).** Each host port typed with a bundle entity, the HTTP
  `Request` or an `UploadedFile` has a 2.15 twin that takes and returns only bundle value objects, scalars and the
  host's own user object:

  | Deprecated (removed in 3.0) | 2.15 twin |
  |---|---|
  | `Api\Hook\TaskApiAuthenticatorInterface` (`Request`) | `Api\Hook\TaskApiRequestAuthenticatorInterface` (`Api\Value\TaskApiRequestContext`) |
  | `Api\Hook\TaskApiAttachmentsInterface` (`Task`, `UploadedFile`) | `Api\Hook\TaskApiAttachmentStoreInterface` (`TaskSnapshot`, `Api\Value\TaskApiUpload`) |
  | `Api\Hook\TaskApiTimeEntriesInterface` | `Api\Hook\TaskApiTimeStoreInterface` |
  | `Assignee\TaskAssigneeProviderInterface` | `Assignee\TaskAssigneePolicyInterface` |
  | `Comment\TaskCommentCauseLabelerInterface` | `Comment\TaskCommentCauseTextInterface` |
  | `Comment\TaskMentionCandidatesResolverInterface` | `Comment\TaskMentionCandidatesProviderInterface` |
  | `History\TaskChangeCauseLabelerInterface` | `History\TaskChangeCauseTextInterface` |
  | `Import\BoardAwareTaskImportUserResolverInterface` | `Import\BoardScopedTaskImportUserResolverInterface` |
  | `Import\TaskImportLinkLookupInterface` | `Import\TaskImportLinkFinderInterface` |
  | `Move\TaskBoardTargetsInterface` | `Move\TaskBoardTargetIdsInterface` (board ids) |
  | `View\TaskBoardDefaultViewResolverInterface` | `View\TaskBoardDefaultViewPolicyInterface` |
  | `Tenancy\FirstBoardProvisionerInterface` | `Tenancy\FirstBoardProvisioningInterface` (the new board's id) |
  | `Sync\Hook\AttributionOnlyResolverInterface` | `Sync\Hook\AttributionOnlyPolicyInterface` |
  | `Sync\Hook\ImportedTimeEntrySinkInterface` / `OwnerlessTimeEntrySinkInterface` | `Sync\Hook\ImportedTimeEntryReceiverInterface` / `OwnerlessTimeEntryReceiverInterface` |
  | `Sync\Hook\InlineImageRewriterInterface` | `Sync\Hook\SyncedImageRewriterInterface` |
  | `Sync\Hook\PeopleInviterInterface` | `Sync\Hook\PeopleInvitationInterface` |
  | `Sync\Hook\ProviderCredentialResolverInterface` | `Sync\Hook\ProviderCredentialSourceInterface` |
  | `Sync\Hook\SyncActorResolverInterface` | `Sync\Hook\SyncActorProviderInterface` |
  | `Sync\Hook\SyncLimitCheckerInterface` | `Sync\Hook\SyncQuotaPolicyInterface` |
  | `Sync\Hook\SyncPersonResolverInterface` | `Sync\Hook\SyncPersonDirectoryInterface` |
  | `Sync\Hook\TaskAttachmentStorageInterface` | `Sync\Hook\SyncedFileStorageInterface` |

  Entities travel as snapshots copied when the port is called (`ValueObject\TaskBoardSnapshot`, `TaskSnapshot`,
  `TaskCommentSnapshot`, `TaskChangeSnapshot`, `TaskSyncDirectorySnapshot`: ids, names, dates, the creator's id; no
  entity, collection or user object). The HTTP request travels as `Api\Value\TaskApiRequestContext` (method, path,
  route, client IP, the `Authorization` credential and the headers; never a cookie), an upload as
  `Api\Value\TaskApiUpload` (temporary path, client name and client-supplied type, size, `open()`). Audit OC-I1: the
  request context never copies credential headers (Authorization, Proxy-Authorization, PHP-Auth-*, Cookie, X-Api-Key),
  so a host may log it; the credential reaches the host only as `$credential`.
- **Selection rule.** A service implementing the deprecated interface is asked exactly as in 2.14, also when it
  implements the twin too. A service implementing only the twin is asked through an internal gate (`Port\*Gate`). The
  same configuration keys take either (`api.hooks.*`, `assignee_provider`, `comments.*`, `history.cause_labeler`,
  `move.targets`, `board.default_view_resolver`, `tenancy.first_board_provisioner`, `sync.*`); the
  `TaskImportLinkLookupInterface` and `TaskImportUserResolverInterface` aliases too.
- `DependencyInjection\Compiler\TaskBoardPortsPass`: the build fails when a configured port service implements neither
  interface, naming the configuration key; a service whose class cannot be known before compilation (a factory) is
  checked when it is built and fails closed (`LogicException`).
- **Framework-free event accessors (REQ-ARCH-001 rules 1 and 4).** Every event that carried a bundle entity also answers
  with ids and snapshots, built on call: `getBoardId()`, `getTenantKey()`, `getBoardSnapshot()` and `getSubjectId()` on
  `BoardAccessCheckEvent`; `getTaskId()`, `getBoardId()`, `getTenantKey()`, `getTaskSnapshot()`, `getSubjectId()` on
  `TaskAccessCheckEvent`; `getColumnSetId()`, `getColumnSetScopeKey()`, `getColumnSetCreatorId()`, `getSubjectId()` on
  `ColumnSetAccessCheckEvent`; `getBoardId()`, `getBoardSnapshot()`, `getSubjectId()` on `ColumnSetQueryEvent`;
  `getBoardId()`, `getBoardSnapshot()`, `getActorId()` on `TaskBoardQuotaCheckEvent`; `getBoardSnapshot()` on
  `BoardCreatedEvent` / `BoardUpdatedEvent`; `getBoardId()`, `getTenantKey()`, `getBoardSnapshot()` (and
  `getActorId()` where there is an actor) on `BoardConnectionEvent`, `SyncStartedEvent`, `SyncPageDoneEvent`,
  `SyncFinishedEvent`, `SyncFailedEvent`; `getTaskId()`, `getBoardId()`, `getTenantKey()`, `getTaskSnapshot()` on
  `TaskRemoteArchivedEvent` / `TaskRemoteRestoredEvent`; `getTaskSnapshot()` on every task event;
  `getCommentSnapshot()` on `TaskCommentEvent` / `TaskMentionEvent`.
- `Sync\Time\ImportedTimeEntryCandidate::personId()`, `personProviderUserId()`, `taskId()`, `boardId()`;
  `Api\TaskApiWhere::reachesBoardOf(string $boardId, ?string $tenantKey)`.

- **XML mapping (opt-in, REQ-ARCH-001 rule 2).** `nowo_task_board.database.mapping_type: xml` maps the 28 TaskBoard
  entities from `src/Resources/config/doctrine-xml/<group>/*.orm.xml` (core, sync, api, recurrence, number; same
  tables, columns, indexes, constraints and enum types; the groups are still mapped only with their feature on). The files
  are generated from the attributes by `scripts/generate-xml-mapping.php`, leave implicit names implicit (same metadata
  under any naming strategy) and live deliberately outside `Resources/config/doctrine`, so DoctrineBundle's auto_mapping
  keeps the attributes by default. `XmlMappingParityTest` compares every entity's metadata and the generated schema.
- **User references by id (opt-in, REQ-ARCH-001 rule 2).** `nowo_task_board.database.user_reference: id` replaces the
  `ManyToOne` relations of the TaskBoard rows to `user_class` (creator, author, member, time entry, history, team member,
  column set, sync people, ... 18 fields) by the user's id in a string column of the same name
  (`Doctrine\Type\TaskBoardUserRefType`, 128 characters, indexed; `utf8mb4_bin` on MySQL / MariaDB): `user_class` no
  longer needs to be a Doctrine entity. A row read back holds a `ValueObject\TaskBoardUserRef` (its `getId()`); a host
  user object written to a field is stored by its `getId()`. The host port `User\TaskBoardUserDirectoryInterface`
  (`user_directory`, required in this mode) finds a user by id when the bundle needs more than the id (labels, avatars,
  a queued sync run's actor, the multi-board people, a picker's choice); every answer is re-checked byte for byte in PHP.
  `User\TaskBoardUsers` (per unit of work, cleared at every boundary) keeps the bundle's queries mode-aware (the column
  itself instead of `IDENTITY()`, the id as the parameter). The member picker offers the assignee policy's users by id.
  Twig: `nowo_task_board_user(user)` (the host user behind a reference; used by the member label and avatar partials).
  Audit OC (before release): the id columns compare in binary **NO PAD** (`utf8mb4_0900_bin` on MySQL 8,
  `utf8mb4_nopad_bin` on MariaDB; `utf8mb4_bin` is PAD SPACE, so `"u "` matched `"u"`); an id with whitespace at an
  edge, a control or format character (ZWSP, BOM, bidi marks), invalid UTF-8 or more than 128 characters is refused by
  `TaskBoardUserRef` and by the column type before any write (also on SQLite); every lookup by user id (trackable tasks,
  the API's owner and assignee filters, the multi-board assignee filter, the API time entries and their billable
  change, the people mapped to a user) keeps only the rows whose id is equal byte for byte in PHP; the erasure ports
  (`TaskTimeEntrySnapshotPurger::detachUser()`, `TaskSyncPeopleReassigner::detachUser()`) refuse an id that cannot
  be matched exactly, select the rows, keep the exact ones and update them by primary key, and
  `TaskRecurrenceManager::forgetAuthor()` keeps only the exact author's series.

- **Private entity manager for the TaskBoard rows (opt-in, REQ-ARCH-001 rule 6).**
  `nowo_task_board.database.private_entity_manager: true` makes every bundle service read and write through
  `Doctrine\TaskBoardEntityManager`, a private manager created on the connection, mapping, caches, proxies and event
  manager of `database.entity_manager` (where 2.14 wrote; the tables do not move, the bundle's and the host's Doctrine
  listeners still run). A TaskBoard write then never flushes a change the application left pending in its own manager,
  never clears it, and a failed TaskBoard write closes only the private manager (created again on the next call). Adapted
  from AuthKitBundle 1.46.0 (audits NV, NJ-2, NJV-1, NF-2, NF2-2, NF3-2, NF-7):
  - `PrivateEntityManagerReferencesPass` moves every bundle service (inline definitions, iterators, method calls and
    properties included) from the source manager, the manager `EntityManagerInterface` autowires and the `doctrine`
    registry onto the private manager and `Doctrine\TaskBoardManagerRegistry`; host services are never touched.
  - Dropped at every outermost unit-of-work boundary (main request start and `kernel.terminate`, Messenger message
    received / handled / failed, outermost console command; through `TaskBoardRequestBoundarySubscriber`, after the
    request memos) and at `kernel.reset`: the manager is dropped FIRST, then its pending changes are inspected (logged as
    a warning by entity class and count, never a value) and cleared, each step guarded.
  - Recreated when closed, when the connection changed, or when a rollback undid rows it wrote (DBAL 4 middleware
    `PrivateEntityManagerMiddleware`, attached only to the source manager's connection); the source manager's SQL filters
    are mirrored on every call.
  - Bundle-owned repository factory (audit NZ's corrected pattern, `Doctrine\PrivateManagerRepositoryFactory`): service
    repositories (`ServiceEntityRepositoryInterface`, e.g. a host entity a host listener loads through the private
    manager) come from the source factory; every other repository is built and kept per manager, so a replaced manager
    is collected.
  - Host objects on TaskBoard rows (the `user_class` creator, author, member, ...) that the private manager does not hold,
    such as the security user, are adopted before each flush as the private manager's reference to the same id; the
    application's instance is never written.
  - Users read back from TaskBoard rows are the private manager's instances: host hooks and listeners compare users by
    id, never with `===` (audit OC-L1; UPGRADING).
  - Audit OC-I2: the worker-mode refreshes before an access decision or a time total (`TaskAccessGuard`, the time
    aggregators) use the manager that holds the task (`Doctrine\ManagerOf`), not only the one `getManagerForClass()`
    names (DoctrineBundle 3.4 with a dedicated `database.entity_manager` named the default one and the refresh was
    skipped). This also applies without the option.
  - `Doctrine\TaskBoardSavepoint`: a TaskBoard DBAL / bulk DQL write inside an open transaction runs in a savepoint
    (`nowo_task_board_*`) with the option on; when rolling back to it fails too, the ORIGINAL exception is rethrown.

### Deprecated

- The 21 port interfaces above (`@deprecated`; Symfony's DebugClassLoader reports an application class implementing
  one in debug mode). They keep working unchanged until 3.0.
- The entity members of the events (`getTask()`, `getBoard()`, `getComment()`, `getMember()`, `getColumnSet()`,
  `getFromColumn()` / `getToColumn()`, the public `$board` / `$task` properties), of `ImportedTimeEntryCandidate`
  (`$person`, `$task`) and `TaskApiWhere::reachesBoard(TaskBoard)`; removed in 3.0. No runtime deprecation is triggered.
- `nowo_task_board.database.private_entity_manager: false` (explicit) is deprecated: the private entity manager becomes
  the only mode in 3.0. The default (`null`, not set) keeps the 2.14 behaviour without a deprecation.

### Changed

- The prepended Doctrine mappings of the sync, API, recurrence and task-number entities no longer set `alias`
  (deprecated by DoctrineBundle 3.4, whose deprecation failed the Symfony 8.1 cells). Nothing in the bundle used the
  `TaskBoardSync:Entity` short names; a host that did writes the class name instead.
- `Board\BoardScopeField::$formType` is documented as a plain `class-string` (the value object no longer names the
  Symfony Form component); the New board form narrows it. Same value, same behaviour.
- The bundle injects the comment and history cause labelers, the first-board provisioner, the people inviter and the
  time-entry sink through `nowo_task_board.port.<name>` aliases of the configured services (the gates when needed).

### Tests

- `PortsTest` (the selection rule of all 21 ports: deprecated, both, twin only, neither), `PortGatesTest` (every gate
  passes snapshots, values and answers through), `SnapshotsTest`, `TaskBoardPortsPassTest`,
  `FrameworkFreeEventAccessorsTest`, `TaskApiFrameworkFreeValuesTest`.
- `PortEquivalenceTest`: the decisions 2.15 routes through `Port\Ports` equal the LITERAL v2.14.1 code
  (`tests/Support/Legacy/Legacy2141PortDecisions.php`) for every service 2.14 could have, and a twin-only service gives
  the answer of its 2.14 equivalent.
- Private entity manager: `PrivateEntityManagerKernelTest` (board, task, comment, time and update writes leave a pending
  application insert unflushed; the security user is adopted; a failing write closes only the private manager),
  `LegacyEntityManagerKernelTest` (the default flushes it, as 2.14), `PrivateEntityManagerPartsTest` (rollback
  middleware, replacement rules, boundary drop that cannot be poisoned, logged changes by class only, filters,
  repositories, registry, savepoints with the original exception rethrown, build pass), `PrivateEntityManagerConfigTest`
  (the option, the deprecation, the references pass on bundle and host services).
- `PrivateEntityManagerWorkerTest` (REQ-RUNTIME-002): one kernel driven through `http_kernel->handle()` / `terminate()`
  (no services resetter), 300 iterations of two users writing (task moves) and reading their boards: no cross-user
  data, the private manager dropped after every request, a pending application change never flushed, memory within
  4 MiB after the warm-up.
- **Private-manager replay** (`phpunit.private-em.xml.dist`, a CI job): the functional suite runs with the option on and
  the fixtures written through the private manager (774 of the 874 functional test cases; the 13 classes left out keep entity objects across a
  request boundary, mix the application's manager with the bundle's, or assert the application's manager is closed after
  a failure, which the private manager deliberately changes).
- `DddHostKernelTest` (REQ-ARCH-001, the DDD host): users that are plain PHP objects (no Doctrine entity, an in-memory
  security provider), XML mapping, the private entity manager, user references by id and host ports through their twins
  only — board, columns, tasks, comments, members and time through the ports, the board and task pages with the names the
  directory gives, an HTTP write, a look-alike id in another case kept apart. `XmlMappingParityTest`,
  `TaskBoardUserRefTypeTest`, `TaskBoardUsersTest`, `UserReferenceConfigTest`.
- **Twin replay** (`TASK_BOARD_TEST_PORTS=twin`, a CI job): the whole functional suite runs with every host stub of the
  test kernels behind an adapter that implements ONLY the 2.15 twin (`tests/Support/TwinPorts`): 870 tests, same results.

## [2.14.1] - 2026-11-12

### Fixed

- **Console boundary counter could leak in a long-lived process (audit NM / NL2-v, REQ-RUNTIME-002).**
  `TaskBoardRequestBoundarySubscriber` (avatar URLs, repeat icons, synced people, change cause, held task events)
  counted running console commands with `++` on `console.command` (4096) and `--` on `console.terminate` (-4096). A
  terminate listener in between that threw or stopped the propagation, or a `console.error` listener that threw
  (Symfony then skips `console.terminate`), left the count above zero forever. In a kept-alive worker that ran a command
  in-process, the memos were then never cleared between HTTP requests again (another user's avatar URLs, synced people
  or held task events could outlive their request). A `console.command` listener above 4096 that stopped the propagation
  skipped the `++` while the `--` still ran, so a nested command cleared the outer unit mid-run (an open
  `TaskEventDeferral::defer()` lost its held events).
  Every unit-of-work state change now happens at `PHP_INT_MAX` (new internal `EventListener\UnitOfWorkFrames`): each
  console run is a frame keyed by its command and its input, saving the message flag and the main-request depth when
  pushed and restoring them when removed; `console.terminate` removes only its own frame (and the frames above it);
  `console.error` marks the frame, and a marked frame whose terminate never came is dropped at the next main request,
  received message, command or worker stop; the end of a main request or a message drops the frames started inside it.
  Main requests are counted, so a main request handled in-process inside another one no longer clears or ends the outer
  unit. A top-level `kernel.terminate` (nothing else running) resets the main-request count, so a request whose `kernel.finish_request` never came (a throwing `kernel.exception` listener) does not stop the next clears (audit NR-b M1). The clears keep their priorities. `WorkerMessageSkipEvent` (dispatched by `messenger:failed:retry`) ends the
  in-flight message.
- **A failing calendar day annotation provider no longer breaks the calendar (audit NN-L1).** An exception from
  `calendar.day_annotation_provider` is caught: the page renders without annotations (the 2.13 page) and a warning is
  logged with the exception.
- **A drag that snaps back onto the same dates writes nothing (audit NN-L2).** With `skip_non_working_days`, a bar dropped
  on a non-working day that snaps back to its own dates goes back without a request, a "moved" toast or an Undo
  (`movedDates()` in `calendar-utils.ts`; `task-board.js` rebuilt).
- **The calendar's assignee filter has a stable order (audit NN-I2).** `DoctrineOrmTaskRepository::findCalendarAssignees()`
  sorts the people by label, then id, so the filter lists them in the same order on SQLite, MySQL and PostgreSQL.

### Documentation

- USAGE: the calendar query does not apply the per-task `TASK_ACCESS_CHECK` (since 2.1); hosts that deny single tasks
  apply the same rule in their annotation provider (audit NN-I1).

### Tests

- `tests/Functional/ConsoleBoundaryCounterTest.php`: a real console `Application` and a real `HttpKernel` sharing one
  event dispatcher, no services resetter: throwing `console.terminate` / `console.error` listeners (also at
  `PHP_INT_MIN`), a self-recursive command whose inner run fails with a throwing error listener, an unknown nested
  command, a nested command whose `console.command` propagation is stopped above 4096, a throwing
  `WorkerMessageReceivedEvent` listener inside an in-process consume command, a nested main request, a failed command
  inside a failed message followed by a worker stop, and the unchanged clears. The calendar markup equivalence test
  compares the whole page again (the assignee filter is no longer masked).

## [2.14.0] - 2026-11-12

Target 2.14.0 (minor; Beacon spec 204). Opt-in (`calendar.day_annotation_provider`); without a provider the calendar markup is the 2.13
markup. No schema change, see [UPGRADING](UPGRADING.md#to-2140).

### Added

- **Calendar day annotations.** Host port `Calendar\CalendarDayAnnotationProviderInterface` with bundle-owned value
  objects only (`CalendarViewer`, `CalendarDateRange`, `CalendarDayAnnotation`: date, `nonWorking`, label, `CalendarDayKind`
  holiday / weekend / absent / other, `CalendarDayAnnotations`). `viewerDays()` shades and labels the viewer's days
  (`is-non-working`, `is-day-<kind>`, `data-non-working`); `assigneeDays()` is asked once for every assignee of the page,
  and a task whose assignee is off on its due date, its start or a day between (within the page) carries a warning badge
  with the host's label (`has-off-day`, `_calendar_off_day.html.twig`). One query for the page's assignees.
- `calendar.skip_non_working_days` (default `false`): with a provider, a dragged task (body or edge) lands on the next
  working day of the viewer.
- The bundle renders only the host's label, escaped in Twig; the JavaScript never writes a label. Hosts must not pass
  medical or other special category reasons (use "Absent").
- `TaskCalendarBuilder::build()` takes an optional `CalendarAnnotations`; `TaskCalendarDay::$annotation` and
  `TaskCalendarEntry::$warnings` (optional, at the end of the constructors).

## [2.13.0] - 2026-11-12

Target 2.13.0 (minor; Beacon D-20261112-01, "All tasks" of an organisation). Opt-in (`multi_board.enabled`); no schema
change. New runtime requirements `nowo-tech/controller-kit-bundle` `^2.3` and `ext-zlib`, see
[UPGRADING](UPGRADING.md#to-2130).

### Added

- **Multi-board task list** (`multi_board.enabled`, route `nowo_task_board_tasks` at `multi_board.path`, default
  `/tools/task-board/tasks`): the tasks of every board a host lets the viewer read, on UiKit's list scaffold, with a
  Board / Project column, filters (board / project, assignee or *Unassigned*, column, status, priority, due range,
  overdue, label, search by title or `#number`), server-side sort and pagination (10 / 25 / 50 / 100 per page), and
  `?view=people`: the workload per assignee (open, overdue, done, estimate of the open tasks, time logged).
- **Export** (route `nowo_task_board_tasks_export`, `<path>/export.csv` and `.xlsx`): the filtered, sorted set, streamed
  in batches of 500 and capped by `multi_board.export.max_rows` (default 5000; above it the header
  `X-Task-Board-Export-Truncated`). `Cache-Control: no-store`. Every text cell is guarded against formula injection
  (ControllerKit's `CsvSafeWriter`: a leading `=`, `+`, `-`, `@`, tab or CR gets a `'`); the XLSX writes inline strings
  only (never a formula) through a streaming writer of the bundle, without a spreadsheet library.
- **Host port** `MultiBoard\MultiBoardScopeProviderInterface` (`multi_board.scope_provider`) with bundle-owned value
  objects only (`MultiBoardViewer`: user id and the route variables of the page; `MultiBoardScope` /
  `MultiBoardScopeEntry`: board id, optional label and tenant slug). **Deny by default**: no provider or an empty scope
  shows an empty list and the export answers 404. Every board of the scope is re-checked with
  `TaskBoardResourceAccessChecker::canViewBoard()` (and its BOARD_ACCESS_CHECK listeners), so the provider can narrow
  access, never widen it; a crafted board or assignee filter only narrows the checked set.
- **Read port** `MultiBoard\MultiBoardTaskListInterface` (`boards()`, `page()`, `workload()`, `export()`): values in,
  read models out (`MultiBoardTaskRow`, `MultiBoardWorkloadRow`, ...), for a DDD host that calls it by ids. Unlike the
  command ports it checks access itself on every call (manage roles only for the signed-in viewer; with tenancy, the
  board's tenant must resolve for the viewer). `TaskBoardResourceAccessChecker::canViewBoard()` gains an optional
  `$manageRoles` argument (default `true`).
- Audit NI (before the tag): an `assignee` filter without a task on the readable boards is ignored (text for an integer
  id no longer reaches the database: no 500 on PostgreSQL); a label export cut by `scan_max_rows` sends
  `X-Task-Board-Export-Partial: 1`; each joined assignee and label, and text behind leading whitespace, is guarded
  against formula injection; `scan_max_rows` is capped at 50000.
- One bounded query per page over the IN-list of checked board ids, plus one for the page's assignees and one for their
  names (no N+1); the label filter compares the JSON tags in PHP over at most `multi_board.scan_max_rows` tasks (the page
  says when the result is partial).
- Options `multi_board.*` and `web_ui.templates.tasks` (`@NowoTaskBoardBundle/manage/tasks.html.twig`,
  `_multi_task_row.html.twig`, `_multi_workload_row.html.twig`); translations in the seven locales.

### Changed

- `nowo-tech/controller-kit-bundle` `^2.3` (CSV writer and download headers) and `ext-zlib` (XLSX) are required.

## [2.12.0] - 2026-11-12

Target 2.12.0 (minor; Beacon D-20261111-12, request 2026-11-11 *billable time entries*). One nullable column
(`task_board_task_time_entries.billable`), see [UPGRADING](UPGRADING.md#to-2120).

### Added

- **Billable manual entries.** `TaskTimeEntry::getBillable()` (nullable: rows before 2.12 are "not set") and a
  *Billable* switch in *Log time* (FormKit's `switch` checkbox, preset to the host default). Each entry shows a
  *Billable* / *Not billable* badge, and its author or a board manager gets a *Mark billable* / *Mark not billable*
  button (route `task_time_billable`, POST + CSRF).
- **`Service\TaskTimeBillableService`** (public): the authorised, audited setter. Refused
  (`Exception\TaskTimeBillableRefusedException`) for an unknown entry, a deleted user's entry (never changes), an actor
  who is neither its author nor a board manager with the edit right (`TaskBoardResourceAccessChecker::canEditTimeEntry()`,
  the rule of `canRemoveTimeEntry()`), and a locked or submitted period. Each change is a history row
  (`TaskChangeType::TimeBillable`: old and new value, the entry's day) and `TASK_TIME_BILLABLE_CHANGED`
  (`TaskTimeBillableChangedEvent`: ids, old and new value, cause) after the save.
- **Ports** `Service\TaskTimeBillableDefaultProviderInterface` (default of a new entry; `NullTaskTimeBillableDefaultProvider`)
  and `Service\TaskTimePeriodLockInterface` (`NoTaskTimePeriodLock`), with no framework type (REQ-ARCH-001). With
  TimeTrackBundle installed (optional dependency) they are bridged: the default is TimeTrack 1.21's
  `TimeEntryBillableDefaultProviderInterface`, the lock TimeTrack's timesheet `PeriodLockGuard` (>= 1.13).
- **Task API:** `billable` on `POST /v2/team/{team_id}/time_entries` (no longer listed as not supported), the real flag in
  every time entry answer (`false` when not set, as before), and `PUT /v2/team/{team_id}/time_entries/{timer_id}` with
  `billable` for the token's own entries (`Api\Hook\TaskApiTimeEntryBillableInterface`, implemented by
  `ManualTaskApiTimeEntries`; 409 `TIME_004` in a locked period, 403 `TIME_003` for a store without it). Deleting time
  through the API is still refused (403 `TIME_002`, spec 213).
- `TaskTimeLogger::log()` takes a trailing `?bool $billable` (null = the host default).
- Demo migration `Version20261112120000`.
- **Audit MV (before the tag):** the TimeTrack lock bridge compares the entry's calendar day with each timesheet's
  `periodStart` / `periodEnd` instead of noon in the PHP time zone, which checked the wrong day for UTC+13/+14 timesheets
  (MV-B-L1); the lock check and the save run in one transaction of the bundle's entity manager, and the guarding
  timesheets are read with TimeTrack's locking read when the store has it (MV-B-L2); the API docs say PUT is own entries
  only (the board-manager path is the task page) and `TIME_004` means a locked period (MV-B-L3); the API audit row of
  a billable change names the board (MV-B-I2).

### Changed

- `nowo-tech/form-kit-bundle` requirement raised to `^2.22` (the `switch` checkbox option).
- Dev dependency `nowo-tech/time-track-bundle` raised to `^1.21` (also in the CI install scripts), so the tests and
  PHPStan run against TimeTrack's real billable default port. The optional runtime integration still works with older
  TimeTrack: the billable bridge is registered only when the port exists.

## [2.11.1] - 2026-11-12

Target 2.11.1 (patch).

### Fixed

- **Request memos cleared at every boundary, also without the services resetter (REQ-RUNTIME-002).** The avatar URLs
  (`TaskMemberAvatars`), the repeat icons (`TaskRecurrenceView`), the synced people rows (`SyncPeopleViewProvider`),
  the change cause (`TaskChangeContext`) and the held task events (`TaskEventDeferral`) were cleared only by
  `kernel.reset`. **Precondition:** with the stock Symfony kernel the services resetter still runs before every request
  (also with `FRANKENPHP_RESET_KERNEL=false`), so nothing leaked there. It leaked only where the resetter does not run:
  a host that removes, replaces or bypasses `services_resetter` (or drives `http_kernel` directly), Messenger consumers
  started with `--no-reset`, and long-running console commands. There, a page or message could show an avatar URL, a
  repeat icon or a synced task row resolved during an earlier request, possibly another viewer's (the memos are keyed by
  user, board or task; board access is still checked per request, so no board of another tenant was shown), the memos
  grew with every board viewed, a change cause left by a crashed write could label later history rows, and a write that
  died between `TaskEventDeferral::begin()` and its rollback held, and never dispatched, every later task event of that
  worker. The new
  `EventListener\TaskBoardRequestBoundarySubscriber` clears them on the main `kernel.request` and `kernel.terminate`
  (outside a Messenger message and a console command: a page rendered in-process by a handler or a command, e.g. a PDF
  or an e-mail, keeps the outer unit and its open `defer()`), on
  Messenger message received / handled / failed, and on the start and end of the outermost console command (a command
  run in-process from another command, a message handler or a controller does not clear the state of the unit that
  runs it). The services keep `ResetInterface`; the subscriber gets them as `IGNORE_ON_UNINITIALIZED` references and
  never builds one. Test: `WorkerStateTest` (one kernel, no resetter, alice and bob over 500 iterations: 1,500
  requests and 1,000 messages, memory within 4 MiB) and `TaskBoardRequestBoundarySubscriberTest`.
  **Affected:** 1.23.0 to 2.11.0 (`TaskMemberAvatars` from 1.23.0, `SyncPeopleViewProvider` from 1.25.0,
  `TaskRecurrenceView` / `TaskChangeContext` / `TaskEventDeferral` from 2.3.0), only under the precondition above: the
  services resetter removed, replaced or bypassed (or `http_kernel` driven directly), `messenger:consume --no-reset`, or
  a long-running console command.
- **Dev dependency:** `symfony/messenger` (worker test only; the bundle does not require it).

### Changed

- **Igor worker-state audit in CI.** A standalone `igor` job runs `composer igor` (igor-php, REQ-CS-008) on every push
  and pull request (with `COMPOSER_PROCESS_TIMEOUT=0`: the audit of the 537 service files takes about 8 minutes). The
  ten KO igor reported are false positives, each justified inline with `// @igor-ignore` and recorded in
  [FRANKENPHP-WORKER-AUDIT](FRANKENPHP-WORKER-AUDIT.md#igor-findings-2026-11-11): calls on stateless `readonly`
  services, responses and query builders built per call, transaction closures run at once, a per-request input value
  object, a DQL function node and the host rate limiter's failed-token counter. No behaviour change.

## [2.11.0] - 2026-11-10

Target 2.11.0 (minor). DDD / hexagonal P2 round (audit 2026-11-09, G3 and G4 leftovers). No schema change; see [UPGRADING](UPGRADING.md#to-2110).

### Added

- **Id-only events of time entries, dependencies, links and member removal (DDD audit G3).** Dispatched after the write is saved, through `TaskEventDeferral` like the 2.10 events (after the commit of a deferred write, a sync page or an import; dropped on a rollback or a dry run; a listener failure after a committed sync page or import is logged): `TASK_TIME_LOGGED` / `TASK_TIME_REMOVED` (`TaskTimeLoggedEvent` / `TaskTimeRemovedEvent`: `entryId`, `taskId`, `boardId`, `tenantKey`, `userId`, `minutes`, `loggedOn`, `actorId`, `cause`), `TASK_DEPENDENCY_ADDED` / `TASK_DEPENDENCY_REMOVED` (`dependencyId`, `taskId`, `sourceTaskId`, `targetTaskId`, `type`, `boardId`, `tenantKey`, `actorId`, `cause`), `TASK_LINK_ADDED` / `TASK_LINK_UPDATED` / `TASK_LINK_REMOVED` (`linkId`, `taskId`, `boardId`, `tenantKey`, `linkType`, `objectType`, `objectId`, `actorId`, `cause`; host object links included, no URL or label) and `TASK_MEMBER_REMOVED` (`TaskMemberRemovedEvent`: `memberId`, `taskId`, `boardId`, `tenantKey`, `userId`, `role`, `actorId`, `cause`).
- **Where they come from (audit KO-T-L1):** the board and API actions only (the four services above); a provider sync, the people sync, the import updater and the cross-board move change members, links and dependencies without them, and erase dispatches only `TASK_ERASED` / `BOARD_*`. Documented in USAGE and UPGRADING.
- **`TaskEventDeferral::dispatchSaved()` (audit KO-T-L2):** the new events go through it: held inside a deferred write, otherwise dispatched at once with a listener's failure logged as an error instead of failing the saved write (as 2.10.1 does for copies and occurrences). The older events are unchanged.
- **Ports of the move and the eraser (DDD audit G4):** `Move\TaskMoverInterface` and `Service\TaskBoardEraserInterface`, implemented by the bundle's classes and aliased to them (public). `TaskMoverInterface` checks no access (like the 2.10 ports); `TaskBoardEraserInterface` keeps the eraser's own `canManageBoard()` check and signed cursors, and its docblock asks every implementation to keep them. The bundle's controllers and API keep calling the classes.

### Changed

- `TaskTimeLogger`, `TaskDependencyManager` and `TaskLinkAttacher` take an optional last `?EventDispatcherInterface $eventDispatcher` (wired to `TaskEventDeferral`); `TaskMemberAssigner` uses its existing one for the removal too. Hand-built instances without it dispatch nothing, as before.

## [2.10.1] - 2026-11-10

Target 2.10.1 (patch). No schema change; see [UPGRADING](UPGRADING.md#to-2101).

### Fixed

- **Calendar list mode `data-testid` (Symfony Beacon).** The Reschedule button of a list-mode row (and of a week on a phone, `_calendar_row.html.twig`) now carries `data-testid="nowo-task-cal-reschedule"`, like the chip's button. The other list-mode controls already matched the month: `nowo-task-cal-add` on each day's `+`, and the shared `nowo-task-cal-reschedule-dialog` / `nowo-task-cal-add-dialog`.
- **A failing listener no longer fails a saved copy or occurrence (audit JY-I6).** `TaskCopier::copy()` / `copyChecked()` and `TaskRecurrenceManager::createOccurrence()` dispatched their held events after the commit and then rethrew the first listener failure, so a host listener throwing on a copy's `TASK_CREATED` reported a saved copy as failed (an error page), and a retry created a second copy. They now use the non-throwing path of the 2.10.0 import and sync fix (JY-L1): every held event is still sent, and a listener's failure is logged as an error (`TaskBoard: a listener failed after the write was committed`). `TaskEventDeferral::defer()` gains an optional `bool $rethrow = true` for this; the default is unchanged.

## [2.10.0] - 2026-11-10

Target 2.10.0 (minor). For Symfony Beacon 1.144: spec 214 (calendar) and spec 216 (automations). Additive: one nullable column and one index; see [UPGRADING](UPGRADING.md#to-2100).

### Added

- **Task numbers in the Task API (spec 214).** Every task body carries `number` (the readable `#123`, null with `task_numbers` off). `GET /v2/task/{number}?custom_task_ids=true` finds a task by its number, ClickUp's parameter for custom task ids, within `space_id` (numbers per tenant) or `list_id` (any scope); `123` and `#123` are accepted and `team_id` is accepted and ignored. A number a moved task left behind is not found. Access is checked as for `GET /v2/task/{id}`.
- **Index `idx_task_board_sync_items_board_custom` (spec 214)** on `task_board_sync_items (board_id, custom_id)`, for a host's search by a provider's custom id (`DEV-123`).
- **Calendar `data-testid`s (spec 214):** `nowo-task-cal-chip`, `nowo-task-cal-reschedule` (the chip's button), `nowo-task-cal-reschedule-dialog`, `nowo-task-cal-add` (the per-day `+`) and `nowo-task-cal-add-dialog` (the add-task dialog of the calendar).
- **A comment's cause (spec 216, FR-014).** `TaskComment::getCause()` (column `cause`, nullable): a comment added inside `TaskChangeContext::run('rule:42', …)` keeps that cause, like the history rows. `comments.cause_labeler` (a `Comment\TaskCommentCauseLabelerInterface`) prints it next to the author, e.g. "(rule: Review goes to Luis)" (`data-testid="nowo-task-comment-cause"`); without a labeler nothing is shown.
- **Warnings before deleting a column (spec 216, FR-010).** `TaskBoardEvents::COLUMN_DELETE_CHECK` (`ColumnDeleteCheckEvent`, once per board page for a person who may manage the columns): `addWarning($columnId, $text)` adds plain-text lines that the edit-column dialog shows above *Delete column* (`data-testid="nowo-task-column-delete-warning"`) and repeats in the confirmation. It never refuses the deletion.
- **Id-only events (spec 216, DDD audit G2/G3)**, dispatched after the write is saved, through `TaskEventDeferral` (so after the commit of a deferred write, a sync page or an import, and dropped on a rollback or a dry run): `TASK_ARCHIVED` / `TASK_RESTORED` (`TaskArchivedEvent` / `TaskRestoredEvent`: `taskId`, `boardId`, `tenantKey`, `number`, `actorId`, `cause`), `TASK_COMMENT_DELETED` (`TaskCommentDeletedEvent`), `COLUMN_CREATED`, `COLUMN_UPDATED` (`changedFields`, `previousName`, `isRenamed()`), `COLUMN_DELETED` (`targetColumnId`, `movedTaskIds`) and `COLUMNS_REORDERED` (`columnIds`). `cause` is `TaskChangeContext::current()` at the write.
- **Scalar getters on the existing events (DDD audit G2).** Every task event (`AbstractTaskEvent`) has `getTaskId()`, `getBoardId()`, `getTenantKey()`, `getTaskNumber()` and `getActorId()`, taken when the event is made; `TaskMovedEvent::getFromColumnId()` / `getToColumnId()`, `TaskCommentEvent::getCommentId()`, `TaskMentionEvent::getCommentId()` / `getMentionedUserIds()`, `TaskMemberAddedEvent::getMemberId()` / `getUserId()` / `getRole()`, `BoardCreatedEvent` and `BoardUpdatedEvent::getBoardId()` / `getTenantKey()` / `getActorId()`. The entity getters stay.
- **Ports of the command services (DDD audit G4):** `TaskManagerInterface`, `TaskBoardCreatorInterface`, `TaskBoardEditorInterface`, `TaskCommentManagerInterface`, `TaskTimeLoggerInterface` and `BoardColumnManagerInterface` (namespace `Service`), implemented by the bundle's classes and aliased to them (public), for a host's application layer to depend on, double and decorate.
- `TaskEventDeferral::begin()` / `commit()` / `rollBack()`, for a write that opens its own transaction; `TaskChangeRecorder::currentCause()`; `Support\ActorId::of()`.

### Fixed (audit JY, before the tag)

- **JY-L1:** a sync page and an import dispatch their held events after the commit, outside their `try`: a host listener that throws no longer reports saved rows as failed (it is logged as an error). `TaskEventDeferral::commit()` dispatches every held event even when one listener throws, then rethrows the first failure (`commit(false)`: logs it instead).
- **JY-L2:** the six ports and USAGE say that they check nothing: the host checks access, tenant, plan, comment rights, `activeTaskRefusal()` and CSRF before calling them.
- **JY-L3:** `ActorId::of()` keeps a `Stringable` id (a Symfony `Uuid` / `Ulid`) and gives null for `''`, floats and booleans, so `actorId`, `getUserId()` and `getMentionedUserIds()` work for Uuid users.
- **JY-I1 / JY-I5:** a task number lookup answers only to the task's current number (a number it left behind is 404 even after it moved back), and `123\n` is not a number.

### Changed

- `BoardColumnManager::add()`, `update()`, `reorder()`, `delete()` and `TaskCommentManager::delete()` take an optional last `?object $actor` (who made the change, for the events). The bundle's controllers, the API, the sync and the import pass it. Existing calls keep working; their events carry `actorId: null`.
- `BoardColumnManager` and `TaskCommentManager` dispatch through `TaskEventDeferral` (same behaviour outside a deferred write).

### Deprecated

- `TaskBoardEvents::BOARD_LIST_RESULT`, `TASK_LIST_QUERY`, `TASK_LIST_RESULT`, `TASK_READ_ONLY_RESOLVE` and `MEMBER_LIST_QUERY` (DDD audit G5): never dispatched; removed in 3.0.

## [2.9.1] - 2026-11-09

Target 2.9.1 (patch). See [UPGRADING](UPGRADING.md#to-291).

### Fixed

- **A column with a legacy icon can be renamed again (audit JM-I7).** A column whose stored icon is no longer storable (written straight to the database, a pre-2.9.0 `default_columns` value such as `fa fa-bug`, or an icon with tag text stored before JM-I3) refused a plain rename with the icon flash ("The column was not saved…"), because the dialog posted that value back and the grid did not accept it. The grid now accepts the edited column's own current icon whatever it is (`BoardColumnManager::update()` still drops a value that is not storable), and the edit button carries `data-column-icon-storable="0"` for such an icon so the dialog opens it as "No icon", with the grid and with a host widget (`board.column_icon_form_type`) alike. Saving the dialog drops the icon, as UPGRADING already said. New Twig function `nowo_task_board_column_icon_storable(icon)`; new exported helper `dialogIcon()` in `edit-column-modal-controller.ts`.
- **A legacy bare current icon no longer shadows an offered icon (audit JM-I8).** The grid's choices are keyed by label; the edited column's own icon now has its own label key (`BoardColumnFormType::CURRENT_ICON_LABEL_PREFIX`, `current: <icon>`), so a bare name such as `bug` next to an offered `tabler:bug` (label `bug`) no longer replaces that choice: both stay valid for that column.

### Documentation

- USAGE: new section "Using it from a DDD / hexagonal application" (where the bundle sits in a hexagonal host, the ports, events and DTOs to build an anti-corruption layer on, and the known limitations).

## [2.9.0] - 2026-11-09

Target 2.9.0. Emoji column icons (host Symfony Beacon, owner 2026-11-09: default columns with emojis).

### Added

- **A column icon may be one emoji.** `board.column_icon_form_type` / `board.column_icon_form_options` (new, default `null` / `{}` = the Tabler grid of `board.column_icons`, as before) set the widget of the column icon in the add / edit column dialogs, e.g. `Nowo\UiKitBundle\Form\EmojiPickerType` as for `board.icon_form_type`. `manage/_column_icon.html.twig` prints a value that is not an icon id as escaped text in `<span class="nowo-task-column__icon nowo-task-column__icon--emoji" aria-hidden="true">`, with any icon set (`none` included); the column name stays the accessible text. Icon ids render byte for byte as in 2.8.0.
- **`board.default_columns[].icon` takes an emoji** (📝 To do, 🚧 In progress, 👀 Review, ✅ Done) for new boards; the name stays the name.
- **`nowo:task-board:apply-default-column-icons [--board=ID] [--tenant=KEY] [--dry-run]`.** Gives the columns of existing boards that have *no* icon the icon of their `board.default_columns` entry. Columns keep no key of the entry they were made from, so they are matched by exact name (case and spaces included); a renamed column, or one with an icon, is left alone. Fill only and idempotent; prints a table of what it changed (or would change) and logs a `column_update` write per column, as the dialog does. Every active board by default, one tenant with `--tenant` (an empty `--tenant` is refused, JM-I1), one board with `--board` (refused when it is not of `--tenant`; an archived board is skipped unless `--include-archived` is given, JM-I2).
- **Task API.** A status (column) carries `icon` (one emoji, an icon id, or null) in every answer; `POST /v2/list/{id}/status` and `PUT /v2/list/{id}/status/{status_id}` take `icon` (`null` or `""` removes it). OpenAPI and *Differences from ClickUp* list it.

### Fixed

- **JI-L3 — icons under `icon_set: bootstrap-icons`.** The Gantt legend's *Dependency* key is a CSS swatch (`span.nowo-task-gantt__legend-dependency`, a dashed line in the dependency colour) like the other three keys, so it no longer depends on any icon set (it printed `bi bi-line-dashed`, which Bootstrap Icons lacks). With `bootstrap-icons`, the bundle's Tabler names that Bootstrap Icons does not have are printed as their Bootstrap Icons 1.13 names (`Support\IconNames::BOOTSTRAP`, e.g. `device-floppy` → `floppy`, `circle-check` → `check-circle`, `layout-kanban` → `kanban`) in `manage/_icon.html.twig`, the column icons of `tabler:` ids and the page header actions and tabs. Only names Bootstrap Icons does not have are mapped, so a host's Bootstrap name is never changed; `tabler-icons`, `ux_icon` and the other sets get the same names as before. The demo's admin layout loads the Bootstrap Icons stylesheet of the set it configures.
- **JM-L1 — the default grid keeps an emoji it does not offer.** Editing a column whose icon is not in `board.column_icons` (an emoji from `board.default_columns`, the fill command or the API) no longer removes it: the edit dialog adds the current icon to the grid's `<select>` and shows it in the grid as the selected choice (as text), the server accepts that value for that column, and an edit that posts no `icon` at all keeps the stored one. *No icon* still removes it.
- **JM-I3 — no hidden tag text in icons.** Board and column icons refuse Unicode tag characters (U+E0020–E007F) except in a subdivision flag (🏴 + 1–6 tag letters or digits + U+E007F); `✅` followed by tag characters is no longer accepted.
- **JI-I1.** `TaskBoardFormatTest` uses `#[DataProvider]` instead of the deprecated `@dataProvider` doc-comment.

### Security

- **Column icons are validated on every write path.** One emoji (as the board icon: at most 16 bytes, one emoji, a ZWJ sequence, flag or keycap) or an id of `board.column_icons` / `board.default_columns` (`<set>:<name>`), whatever the form type (`TaskConstraints::columnIcon()`, form and API: 400 `INPUT_002`); `board.default_columns[].icon` is checked when the container is built. `BoardColumnManager`, `ColumnSetManager::applyToBoard()` and `TaskBoardCreator` store no other value (`ColumnIcon::normalize()`: anything else becomes no icon). No free text and no markup is stored; every place that prints an icon escapes it (Twig autoescape in the header, the list groups and `data-column-icon`; JSON in the API).

## [2.8.1] - 2026-11-09

Target 2.8.1. Phone Gantt legend (audit JD-L4): CSS inside the `@media (max-width: 640px)` block of `task-board.css` only, wider windows unchanged. The Gantt and Calendar tab navs get their own accessible name and a single class attribute (requires `nowo-tech/ui-kit-bundle` `^2.42.1`).

### Fixed

- **JD-L4 — the phone Gantt legend no longer hides items behind a hidden scrollbar.** 2.8.0 kept the legend on one row that scrolled sideways with no visible scrollbar: in Spanish and German the last item ("Por encima de lo estimado" / "Über der Schätzung") was cut by about 70–80 px at 390 px (English from 360 px down) with no sign that more followed, Chromium made the list an unlabelled Tab stop, and WebKit could not scroll it from the keyboard (WCAG 2.1.1, 1.4.1). On a phone the legend now wraps (`flex-wrap: wrap`, 0.25rem gaps, 12px text, 0.35rem item padding) to at most two rows in en, es and de at 390, 360 and 320 px — still one row fewer than 2.7.0 — so every item is fully visible and nothing is focusable. The `overflow-x`, `scrollbar-width` and `::-webkit-scrollbar` rules are gone. The demo now picks its locale from the browser language (`set_locale_from_accept_language`, `de` enabled) so `phone-layout.spec.ts` checks the legend in en, es and de, in Chromium and WebKit.
- **Gantt scale tabs and Calendar mode tabs are named by their own label.** `manage/gantt.html.twig` and `manage/calendar.html.twig` passed the label to UiKit's `tabs` partial as `label`, which the partial does not read, so both `<nav>`s were announced as UiKit's default "Sections". They now pass `aria_label`: the navs are named "Scale" and "Calendar mode" (translated).
- **The Gantt scale `<nav>` and the Calendar mode `<nav>` have one `class` attribute.** UiKit's `tabs` partial printed the bundle's `attr.class` as a second `class` attribute, which browsers drop, so `nowo-task-gantt__scales` and `nowo-task-cal__modes` never reached the page. `nowo-tech/ui-kit-bundle` is now `^2.42.1`, which merges `attr.class` into the nav's class list; the existing `.nowo-task-gantt__scales { flex: 0 0 auto; }` rule now applies, with no visible change at 1280, 768 or 390 px in Chromium and WebKit.

## [2.8.0] - 2026-11-09

Target 2.8.0. Phone layout from the host mobile UX audit (2026-11-09): CSS in a `@media (max-width: 640px)` block at the end of `task-board.css`. Wider windows and the markup are unchanged.

### Changed

- **MUX-70 — Gantt on a phone.** The title column is 6rem (96px, was 10rem / 160px), with a smaller depth step (0.5rem); the full title stays in the link's `title` and beside the bar. The legend is one compact row that scrolls sideways instead of wrapping to three rows. Month and weekday labels are 12px.
- **MUX-73 — subtask indent on a phone.** A nested level indents by 0.75rem without repeating its parent row's 1.25rem side padding (about 36px less per level), first-level rows take 0.75rem side padding, and the empty leading column (UiKit's tree spacer) is dropped when no first-level subtask has subtasks of its own.
- **MUX-74 — meta texts on a phone.** The board's column count and empty-column count, the "+n" avatar, and the task status badge are 12px (0.75rem) at least, from 11px.

## [2.7.0] - 2026-11-09

Beacon override reduction (TB-15b). New include parameters only; the New board footer gains two icons and one testid.

### Added

- **TB-15b — host testids and icons on the New board form.** `manage/_board_create_form.html.twig` takes `step_testid_prefix` (default `nowo-task-board-create`: the `-scopes`, `-next`, `-details`, `-advanced` and in-dialog `-back` testids), `form_class` (extra classes of the form) and `back_icon` / `cancel_icon` / `create_icon`. `manage/_board_create_actions.html.twig` takes `back_testid` (default `<step_testid_prefix>-back`), `step_testid_prefix` and the same three icon parameters. An icon is a Tabler name for the bundle's `_icon.html.twig`, or `false` for none.

### Changed

- **Back and Cancel of the New board form carry their verb icons** (`arrow-left`, `x`), like Create's `plus`, in both partials (one action, one icon). Back gets `data-testid="nowo-task-board-create-back"`. Hosts on `ux_icon` already import both icons (USAGE "Icons").

## [2.6.0] - 2026-11-08

Beacon override reduction (TB-18, TB-19). A host that changes nothing keeps today's behaviour; the task panel root gains one attribute.

### Added

- **TB-18 — `open_single_board` per tenant path.** `tenancy.tenant_paths[].open_single_board` (`true` / `false`, not set by default) wins over the global `tenancy.open_single_board` for the indexes of that path, chosen by the route the index was reached by (`<name_prefix><routes.index.name>`). An entry without it follows the global switch, so `open_single_board: true|false` keeps working. E.g. project indexes open their only board while personal (`user-…`) and organization indexes keep the list. `?boards=1` and `tenancy.first_board_provisioner` are unchanged.
- **TB-19 — edit hook and drag hint without the toolbars.** The task panel root (`[data-nowo-task-panel]`) carries `data-nowo-task-can-edit="true|false"`: the server's `canEditTask()` for this user and task, printed whatever `task_panel.toolbar` says, and `"false"` when a host template renders the panel without `canEditTask`. With `board.toolbar: false` the board keeps the reorder hint for screen readers (`<p class="nowo-task-sr-only" id="nowo-task-board-reorder-hint">`, referenced by `aria-describedby` on `.nowo-task-board`), for whoever may manage columns. With the toolbar on, the board markup is unchanged.

## [2.5.0] - 2026-11-08

Beacon override reduction (TB-11b, TB-12, TB-13 column management decision, TB-14 to TB-17), audited in Appendix IM (Pass; IM-L1, IM-I2, IM-I3, IM-I9, IM-I11, IM-I12 addressed). A host that changes nothing keeps today's output, except the People page, which now draws UiKit's tabs and avatar instead of Bootstrap classes.

### Added

- **TB-13 — column management decision.** `BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS` (`manage_columns`) and `TaskBoardResourceAccessChecker::canManageColumns()`: the edit decision plus the host's answer, granted by default (as before). It guards the seven column write routes (`column_create`, `column_update`, `column_reorder`, `column_delete`, `column_set_create`, `column_set_apply`, `column_set_delete`: 403), the Task API's status paths (create, update, reorder, delete: 403 `ACCESS_002`), a file import that would add missing columns (the status is reported instead), and a provider sync (`__create` columns of the link or of a new map, missing status columns: `status_without_column`; `unmatchedColumns: delete`: `unmatched_columns_denied`). The board page gets `canManageColumns`; when it is false, *Add column*, the column pencil, the grip and drag handle, the reorder hint and the column-set controls and dialogs are not rendered. A `deny()` sticks against a later `grant()`, as `ACTION_TRACK_TIME`, and `markReadOnly()` on that event refuses it too. A denied board page carries no reorder URL or token. `TaskBoardSyncService::updateStatusColumnMap()` without an actor creates no `__create` column (warning logged). Reads stay on the view decision. Audited in Appendix IM (#84 Pass-Low; IM-L1, IM-I1 to IM-I3 addressed).
- **TB-14 — a moved task on its old address.** The task page of a task whose board is now in another tenant redirects (302) to the task's page in that tenant, as the `#number` alias already did, for whoever may read the task there (`canViewTask()`); `HEAD` answers as `GET`. Anyone else, a task now outside any tenant, a panel fetch and a POST keep the 404, so the task's existence is not told.
- **TB-15 — the New board form on a page without a tenant.** `manage/_board_create_form.html.twig` takes `action` (default: the current tenant's `board_create` route), `form_id` and `testid`. New `manage/_board_create_actions.html.twig` draws the dialog footer (Back on the scope step, Cancel, Create bound to `form_id`; `no_cancel`, `close_attribute` (a `data-*` name, else the kit's close), `testid`); the index dialog uses it.
- **TB-16 — `sync.badge.style: badge|strip`** (default `badge`, today's output). `strip` draws the connection as one UiKit notice (`flash_info`) with provider · list and the status on the left, UiKit's `progress` partial while a run is going (with `sync.badge.progress`, determinate and polled for managers; otherwise and for readers, indeterminate and never polled), and *Refresh* / *Connection* on the right (`manage/_connection_strip.html.twig`).
- **TB-11b — public navigation hooks.** Each group of the previous / next navigation carries `data-nowo-task-nav="view|subtasks"`, its position text `data-nowo-task-nav-position`, the `<nav>` `data-nowo-task-nav-context="panel|page"`, and the task edit form `data-nowo-task-edit-form`. The classes `nowo-task-nav--panel`, `nowo-task-nav__position` and the id `nowo-task-edit-form` stay.
- **TB-17 — `import.help_link.url_resolver`**: the service id of an `ImportHelpLinkUrlResolverInterface` that gets the `url` / `route` URL (or null) and returns the URL to link, or null for no link (e.g. a manual in the app or on a public site). With it, `url` and `route` are optional.

### Changed

- **TB-12 — People page on UiKit.** `manage/connection_people.html.twig` draws the filter with UiKit's `tabs` partial (`level: secondary`), the initials with UiKit's `avatar` partial, the table caption with `nowo-task-sr-only`, and no Bootstrap classes (`nav nav-pills`, `nav-link`, `avatar avatar-sm`, `visually-hidden`, `mt-3`).

## [2.4.0] - 2026-11-08

Task API time logs ask a host time-tracking decision (`TaskAccessCheckEvent::ACTION_TRACK_TIME`, `canTrackTime()`) instead of the edit right, and the API principal carries a `channel` (`api` / `mcp`) for the audit. Audited in Appendix II (Pass / Info).

Spec 219 (Beacon's MCP): the API principal names its channel, for the audit. Spec 213, owner decision D-20261108-13 (Beacon): logging time through the Task API follows the time-tracking right, not the task's edit right. A host that does not answer the new decision keeps today's behaviour.

### Added

- **`TaskAccessCheckEvent::ACTION_TRACK_TIME` (`track_time`) and `TaskBoardResourceAccessChecker::canTrackTime()`.** `TASK_ACCESS_CHECK` now carries an action (`getAction()`, `ACTION_VIEW` by default, as before). For `track_time`, `grant()` lets a person who may view the task log time on it without the edit right, and `deny()` refuses it even to an editor; a `track_time` deny sticks against a later listener's `grant()` (for `view` the last call still wins). With no answer, or a grant marked read-only, the edit right decides (`canEditTask()`), so a listener that ignores the action answers as before. Viewing the task is always required.
- **`TaskApiPrincipal::$channel` (spec 219, MCP).** An optional trailing constructor argument, `TaskApiPrincipal::CHANNEL_API` (`api`, the default) or `CHANNEL_MCP` (`mcp`), so a host marks calls from its MCP server; `TaskApiWriteEvent::$channel` carries it to the audit (`API_WRITE`). It must match `[a-z][a-z0-9_]{0,31}` (else `InvalidArgumentException`) and changes no access decision. An authenticator built for 2.2 keeps working and reports `api`. Modelled on WikiBundle 1.24's `WikiApiPrincipal`.
- **`TaskApiGuard::taskToTrackTime()`.** Reach and level as before (*My tasks*: its own tasks only; *Read*: 403 `TOKEN_001`), then `canTrackTime()`.

### Changed

- **`POST /v2/team/{team_id}/time_entries` with a `tid`** asks `canTrackTime()` instead of `canEditTask()`: a project member who may track time but not edit the task is no longer refused 403 `ACCESS_002` before the host's time hook runs, when the host grants `track_time`. Listing time (`GET …/time_entries`, read level) and deleting time (always 403 `TIME_002`) are unchanged; the API has no time update route. The task page's *Log time* form (the bundle's manual entries) still needs the edit right.

### Security

- Audit status: Appendix II (Pass / Low at `d4c61ee`). Fixed since: II-L1 (a `track_time` deny sticks), II-I4 (channel format); documented: II-I1, II-I2, II-I3; tests added: II-I5.

## [2.3.1] - 2026-11-08

Every lock conflict of a board move ends as "changed since" (`stale`) when the move owns the transaction, and the entity manager is closed after a failed apply (audit IC-I9r, IG).

### Fixed

- **Move: every lock conflict is "changed since"** (audit IC-I9r a, b). PostgreSQL's `lock_timeout` (SQLSTATE `55P03`, not mapped by Doctrine DBAL) and a MySQL deadlock raised during the flush (whose `ROLLBACK TO SAVEPOINT` fails with 1305 because InnoDB already rolled back) are answered as `stale` instead of a 500; nothing is written. In the second case the connection is closed to reset DBAL's transaction nesting level. Other driver errors still reach the caller. Only a move that owns the whole transaction maps a lock conflict to `stale`: called inside a transaction the caller opened, the move rolls back its own levels, never closes the connection, and rethrows the driver error, since a MySQL deadlock has also rolled back the caller's earlier writes (audit IG-L1).
- **Move: no half-applied move after a failure** (audit IC-I9r c). Once the move has started to change the entities, any failure closes the entity manager, so a later `flush()` in the same request cannot write part of the move outside the rolled-back transaction. A refusal before that keeps it open. The audit of this release is Appendix IG.

### Documentation

- SECURITY and UPGRADING ("To 2.3.1", "Locks"): the lock conflicts above, and the residuals of audit IC-I8r (a *Fields* document from before 1.28 never synced since stays visible on the target; with sync off and no `detached_task_id` column the source board's erasure does not find a moved task's document).

## [2.3.0] - 2026-11-08

Specs 217 (move and duplicate tasks between boards), 215 (recurring tasks) and 216 FR-013 (why a change happens). **Schema change for every host:** the nullable column `task_board_task_change_history.cause` (see UPGRADING). Opt-in: with `move.enabled: false` and `recurrence.enabled: false` (the defaults) there is no new route, panel section or action, mapping or table, and the pages' output does not change.

### Added

- **`Copy\TaskCopier`** (specs 215 and 217): copies a task with no `Request`, for the duplicate and for a host's worker. Copies title, description, priority, tags, colour, estimate and documents; by option dates, members still assignable and the subtask tree (open, at their depth). Never comments, tracked time, history, dependencies, links, sync rows, completion, archive state or number: one test per item. Asks `QUOTA_CHECK` (`task_create`, every task it creates) before writing, writes in one transaction through `TaskManager::create()` and `TaskMemberAssigner::assign()`, and refuses with `TaskCopyRefusedException`. `preview()` returns what does not carry over and a fingerprint.
- **Move to another board** (`Move\TaskMovePlanner`, `Move\TaskMover`): the task and its whole subtree change board in one transaction, exactly as the plan said (columns by the sync's name rule, completed tasks to the last column, members not assignable and dependencies with tasks that stay removed, a subtask moved alone becomes top-level). Tracked time is never deleted: manual entries take the new board as their snapshot. A synced task is detached for good (its sync item becomes a tombstone), and a move waits for a running sync. `QUOTA_CHECK` gets the new action `task_move` for the open tasks that arrive. New event `TASK_BOARD_CHANGED` (`TaskBoardChangedEvent`, with every task id) after the commit; `TASK_MOVED` is not dispatched.
- **Pages** with `move.enabled`: `task_move_board` and `task_duplicate` (GET choices, POST confirmation with a per-form CSRF token and the preview's fingerprint; a stale preview is shown again with a notice). Both work without JavaScript. The task panel shows *Move to another board* and *Duplicate* only to who may edit the task and its board. `move.targets`: a host's `TaskBoardTargetsInterface` decides the boards offered; any other target answers 404.
- **Recurring tasks** (`recurrence.enabled`, spec 215): `Recurrence\TaskRecurrenceManager` with the series (`task_board_task_recurrences`) and occurrence ledger (`task_board_task_occurrences`, unique per series and key). Fixed dates (days, weeks on weekdays, months on a day or the last day, years; end never, on a date or after N) with an option *next on completion*, or a period after completion. No scheduler: the host asks `dueSeries()` / `dueKey()` or `completionKey()` and calls `createOccurrence()`, idempotent (the row and the copy in one transaction). Older missed dates are recorded, not created. Pause, resume (the resumer becomes the author), skip and undo, stop. A synced task cannot repeat. Occurrences are `TaskCopier` copies of the latest one, as the author, with the context `recurring`. `forgetAuthor()` for account erasure; a series follows its latest occurrence on a move. *Repeat* section in the task panel (block `nowo_task_repeat`), the `task_recurrence` page and actions, and a repeat icon on cards and list rows (one query per board).
- **Why a change happens** (spec 216, FR-013): `Service\TaskChangeContext::run($cause, $write)` writes `$cause` (e.g. `rule:42`) on every history row recorded inside the call (`TaskChangeHistory::getCause()`), and the listeners of the events dispatched inside it read `current()`. `TaskUpdatedEvent` carries the old values (`getPreviousValue()`, `getAddedTags()`, `getRemovedTags()`). `TaskManager::addTag()`, with the task form's rules (a tag of at most 64 characters, at most 20 tags, `TaskConstraints::TAGS_MAX`; audit IC-L3). `history.cause_labeler` (`History\TaskChangeCauseLabelerInterface`) shows the cause in the task's history; without it nothing changes.
- **Audit IC on spec 215.** `createOccurrence()` asks every refusal before its transaction (`TaskCopier::copyChecked()`), so a quota refusal leaves the entity manager open for `block()`, and dispatches the new tasks' events after the commit (IC-I3). A `done:` key whose task is not an occurrence of the series creates nothing (IC-I6).
- `TaskManager::create()` takes an optional `$context`, kept on the "created" history row (spec 215's request).
- **Audit IC fixes (spec 217).** A move needs edit access on every task of the subtree and names the one that blocks it (IC-L1); a duplicate leaves out what the user cannot view. Inside its transaction the move locks the task and re-reads the tree's facts from the database, refusing as `stale` when anything changed (IC-L2). A host's targets are narrowed to boards the user may edit (IC-I1). Items are tombstoned whenever the sync tables exist (IC-I5), and the tombstone keeps the task in `detached_task_id`, so the panel still shows its provider data read-only; the preview names the imported fields that stay on the task, hidden on the target board: the panel, the list search and the Task API show only the fields of a task's own board (IC-I4, owner decision 4). The move locks every task row of the tree before its re-read (IC-L2r), and with sync off it still tombstones the rows of an earlier sync through DBAL (IC-I5). The sync's "Fields" document is hidden on the target board as well and erased with the source board (IC-I8). A deadlock or a lock-wait timeout during a move is the "changed since" refusal, not a 500 (IC-I9). **Schema change with sync tables:** `task_board_sync_items.detached_task_id`. A copy's `TASK_CREATED` and `TASK_MEMBER_ADDED` are dispatched after its commit and dropped when it fails (`Service\TaskEventDeferral`, the dispatcher of `TaskManager` and `TaskMemberAssigner`, which passes events straight on outside a copy; IC-I3).
- `TaskChangeType::BoardMoved`, `Duplicated`, `MemberNotCopied`; `Task::changeBoard()` (internal); `TaskMemberAssigner::canBeAssigned()`.

## [2.2.1] - 2026-11-08

Target: 2.2.1. Audit IB (2026-11-08): Pass (good) / Low at `0d4f804` (Appendix IB; audited at `4539b80`, IB-L1 fixed in `0d4f804`).

### Fixed

- **A column change through the task's edit form is a move.** `TaskManager::update()` changed the column without the completion sync, the reopen limit or the completed / reopened events of `moveToColumn()`: an edit form posting another column (a host template that shows the column field, or a page left open while someone else moved the task) reopened a completed task past the host's limit of active tasks, left a task in the done column open, and fired no `TASK_COMPLETED` / `TASK_REOPENED`. It now asks the limit before anything changes (`TaskReopenRefusedException`: the edit form shows the board's "not moved" flash, logs `task_reopen_limit` and saves nothing of the form), puts the task at the end of its new column, syncs the completion with its history, and fires `TASK_COMPLETED` / `TASK_REOPENED` after `TASK_UPDATED` and `TASK_MOVED`. Callers that move first (the Task API) pass the current column, so nothing fires twice. Import and provider sync do not use this path and keep their rules.
- **A stale task page no longer moves the task back.** The edit form posts the column it was rendered with (`columnIdShown`, new opt-in `TaskFormType` option `shown_column`, on for the edit form); the column changes only when the posted column differs from it, so a page left open while the task moved keeps the task where it is now. A host template that does not post the field (a `form_end` without `render_rest`) gets the posted column, as before.
- **An unknown column is refused.** `TaskManager::update()` with a `columnId` that is not the board's left the task without a column; it now throws `ColumnNotFoundException` before anything changes, and the edit form shows the column's validation error next to the status (it is no longer bubbled to the form, where the task page did not show it).
- **A write of fields never moves a task (audit IB-L1).** `TaskFormData::fromTask()` now sets `keepsColumn`: a null column then keeps the task's own, even none, instead of choosing the first column, so a Task API rename, tag or checklist write of a completed task without a column no longer became a reopening move. Every Task API write that the host's limit refuses after the first check (the limit changed in between) answers 403 `PLAN_002`, not 500. The edit form, which builds its own data, still sends a column-less task to the first column when it posts no column.

## [2.2.0] - 2026-11-08

Target: 2.2.0, spec 213 (Task API). Audit IA (2026-11-08): Pass-Low at `637494e`. Opt-in: with `api.enabled: false` (the default) no route, service, listener, parameter or table changes, and the UI's output stays as it was. See [API](API.md).

### Added

- **Task API, contract and docs.** `ApiClickUpContractTest` compares every endpoint's answer with the shape of ClickUp's published response examples (`tests/Fixtures/clickup/shapes.json`: names and types, not live recordings) and pins 40 documented differences. `docs/openapi.yaml` (OpenAPI 3.1), kept in step with the routes by `ApiOpenApiTest`. `docs/API.md` rewritten: turning it on, hooks, access, endpoints, idempotency, errors, differences from ClickUp, material for a host's manual.
- **Task API, management (Full).** Create, rename and delete boards (deleting erases the tasks with time kept, in slices answered 202; a provider-linked board is 409 `LIST_002`), and columns as statuses on four paths of this API's own (`/v2/list/{id}/status…`). Needs the board's manage decision, or the create check and the board plan limit.
- **Task API, files and time.** `POST /v2/task/{id}/attachment` through the host's `TaskApiAttachmentsInterface`; `POST /v2/team/{id}/time_entries` through `TaskApiTimeEntriesInterface`, for the token's own person; `DELETE` of a time entry always 403 `TIME_002`. `Api\Hook\ManualTaskApiTimeEntries` as a time store over the bundle's manual entries.
- **Task API, write endpoints.** Tasks (create, update, delete with time kept), comments, tags, dependencies, links and checklists, through the UI's services. Read writes nothing; My tasks works only on its own tasks and their checklists; custom fields answer 409 `FIELD_001`; a task that follows a provider is not deleted (409 `TASK_002`). Writes need an `API_WRITE` listener (503 `AUDIT_001`) and, for creates, a `QUOTA_CHECK` listener (403 `PLAN_002`). `Idempotency-Key` on every write, 24 hours per token, in `task_board_api_idempotency` or the host's store; `nowo:task-board:api:purge-idempotency`.
- **Task API, read endpoints.** Spaces, folders (none), lists, tasks with ClickUp's filters and 100 per page, a task, comments, members, tags, imported custom fields and time entries (through the host's time hook). Lists hold and count only what the token may read; each list answers in a fixed number of queries. See [API](API.md).
- **Task API, skeleton (`api.*`).** `GET /v2/user`, `GET /v2/team` under `api.prefix`; the request pipeline (failed-token limit, authenticator, security user, rate limit), `Api\Security\TaskApiGuard` (level ∩ access ∩ where), `Api\TaskApiCapability`, one `{err, ECODE}` shape. Hooks in `Api\Hook`, where every default denies; event `TaskBoardEvents::API_WRITE`. The build refuses `security.allow_unauthenticated` and, without `api.host_decides_access`, `security.resource_scoping: false`.
- `Service\TaskManager::restore()` and `archive()`, with their history; `restore()` asks the host's limit and throws `TaskReopenRefusedException` when it refuses.
- `Service\TaskBoardEraser::eraseTask()`: one task and its subtasks, leaf-first through Doctrine, tracked time kept and detached. Needs the board's manage decision; a task that follows a provider, or has a subtask that does, is refused with `TaskLinkedToProviderException`. The files a sync stored for the subtree, kept after an unlink, are named in each `TaskErasedEvent` and their rows removed, so the host can delete them (audit IA-M1).
- `Service\TaskBoardEditor::update()`: name and description of a board, the slug unchanged, `TaskBoardEvents::BOARD_UPDATED` (`BoardUpdatedEvent`).
- `Service\TaskCommentPolicy`: who may write, edit and delete a comment.
- `Validation\TaskConstraints`: the rules of the fields a write takes.
- `Service\TaskDependencyManager::findBetween()`, `Dto\TaskFormData::fromTask()`.

### Fixed

- `api.enabled: true` in one config file and `false` in a later one (a `when@prod` override) no longer maps the idempotency table or registers `NOWO_TB_JSON_TEXT`: `prepend()` follows the last value set, as the merged configuration does, and so does `api.hooks.idempotency_store` (audit IA-L8).

### Deprecated

- `sync` and `task_numbers` still map their tables when any config file enables them, even if a later override disables them (2.1 behaviour, kept so a layered config never drops tables holding data). Deprecated: 3.0 follows the merged value.

### Changed

- `TaskBoardManageController` asks `TaskCommentPolicy` and `TaskManager::restore()`, and the write forms take their rules from `TaskConstraints`. Their output does not change: `tests/Functional/Characterization` pins it. Its `$syncLimits` argument stays in place but is deprecated and ignored: `TaskManager` holds the same limit (audit IA-I1).

## [2.1.1] - 2026-11-07

Target: 2.1.1. Reported by Beacon on 2.0.2. No schema, configuration or permission change. Audit HZ (2026-11-07): Pass (good) / Low. See [UPGRADING](UPGRADING.md#to-211).

### Fixed

- The board index drew two New board buttons when there were no boards. There is now one: in the header when there are boards, otherwise in the empty state. The empty state takes the same check as the header did, so a list emptied by the list check or by board access keeps the button.
- New board is primary whatever the host's `nowo_ui_kit.action_variants.create` says. It is the page's main action, and an explicit variant is how UiKit keeps one (`Action::create()` does the same).
- The Board / List / Gantt buttons of the index end under their Views heading. On a phone, where cards replace the table, they stay at the start beside their label.

### Documentation

- `BoardScopeProviderInterface::scopes()` and `docs/CONFIGURATION.md` state what the code already does: any scope shows New board, so a provider returns `[]` on a tenant's page where the user may not create, and `canCreateBoard()` then decides. `[]` is not a denial: access stays the checker's (audit HZ-L2).
- The board index's block table in `docs/USAGE.md` lists the 2.0 blocks; it still named the 1.x ones.

## [2.1.0] - 2026-11-07

Target: 2.1.0, spec 214. Audit HY (2026-11-07): Pass (good) / Low at `3c105a1`. Opt-in: with `task_numbers.enabled` and `calendar.enabled` off (the defaults) no route, service, table or output changes, except the one column below. See [UPGRADING](UPGRADING.md#to-210).

### Changed

- A synced task with no start date keeps none, instead of storing its creation date as the start (audit HY-L3). The Gantt draws it as before. Tasks already synced keep what they have: see [UPGRADING](UPGRADING.md#to-210).

### Added

- **Task numbers** (`task_numbers.enabled`, `task_numbers.scope`): a readable `#123` per task, per tenant by default or per board. Assigned at persistence by a Doctrine listener, so the manager, the importers, the sync and its checklists all get one. Numbers come from a counter (`task_board_number_counters`) and a ledger (`task_board_task_numbers`): never reused, a deleted task's number retires, a task moved to another scope gets a new number and keeps the old one as an alias. The reservation commits in a short transaction of its own, on a second connection when the caller is in a transaction, so a sync page never holds a counter. `Task::getNumber()`, for the spec 213 serializers.
- `nowo:task-board:numbers-backfill`: numbers older tasks per scope in creation order. Resumable, and a no-op once none is left.
- `TaskNumberLedger`: `find()`, `findInScopes()` for a host's search, `purgeScope()` for a destroyed tenant, refused while its tasks still carry numbers (audit HY-L2).
- Route `task_by_number` (`/n/{number}` under each tenant path; `?board=` where no tenant names the scope). Unknown, retired and unreadable answer the same 404.
- The number on the card, the panel and task page (with *Copy*), the list (column, *Sort*, search), the subtask tree and the Gantt tooltip. Twig: `nowo_task_board_number()`.
- **Calendar view** (`calendar.enabled`, route `calendar`, `web_ui.templates.calendar`): month, week and list modes, the week start of `WeekStartResolverInterface`, everything in the URL (`mode`, `date`, `assignee`, `priority`, `tag`, `column`, `completed`, `subtasks`), a query bounded by the visible days and capped by `board.max_tasks`, and a count of undated tasks. On a phone it opens in list mode. `calendar` is a valid answer of `board.default_view_resolver`.
- **Reschedule**: route `task_schedule` and `TaskManager::reschedule()`, with the history and `TaskUpdatedEvent` of the task form. Drag the body (UiKit's `sortable`), drag an edge, or use the *Reschedule* dialog; arrow keys move between the days; a move shows *Undo*. No drag on a phone or a touch screen. A time of day is kept. Only years 1970 to 2200 are accepted, those the calendar shows (audit HY-L1). `task_create` comes back to the calendar with `?calendar=1` and `_target_path`.

## [2.0.2] - 2026-11-07

Target: 2.0.2. Audit HY (2026-11-07): Pass (good) / Low at `a510f4f`.

### Fixed

- The board index and the list page no longer answer 500 on a host with `nowo_ui_kit.icon_set: ux_icon` that imports Tabler only (`Icon "bi:plus" not found`, then `Icon "bi:chevron-up" not found`). The New board action asks for `tabler:plus` and the filter fold for `tabler:chevron-up` and `tabler:chevron-down` there. Output on a webfont host does not change.
- The all-digit checklist item fix of 2.0.1 survives `rector process`: the parent check reads the id from the item instead of casting the array key, a cast rector removes as useless. An all-digit item that names itself as parent stays on the list.
- `nowo_ui_kit.action_icons.create` now sets the icon of New board, whatever the icon set; `chevron_up` and `chevron_down` keep setting the filter fold's. The bundle's own `plus` used to win over the host's map.

### Documentation

- The list of Tabler icons to import on `ux_icon` (`docs/USAGE.md`) adds the ones it was missing.

## [2.0.1] - 2026-11-07

Target: 2.0.1. Audit HY (2026-11-07): Pass (good) / Low at `f2fa0d4`. Both bugs are from audit HY, and neither is a security issue.

### Fixed

- The board link and buttons on a phone: a long description no longer widens the card, whose label caught taps over them.
- A sync no longer fails on a remote task whose id is all digits. All-digit attachment ids and checklist item ids are handled the same way.

### Changed

- The sync's error logs add `at`, the file and line of an unexpected failure, beside its class. Never its message.

## [2.0.0] - 2026-11-07

Target: 2.0.0. Audit HX (2026-11-07): Pass (good) / Low at `08e51a4`. See [UPGRADING](UPGRADING.md#to-200-uikit-page-contract).

### Changed

- **BREAKING. UiKit page contract (T1-T7).** Requires UiKit `^2.37`. The pages fill the canonical blocks. The index, import, connection and task pages use the kit's list, form and show scaffolds; the rest are declared unique pages in [TEMPLATES](TEMPLATES.md). `web_ui.layout_template` and `web_ui.templates.<page>` replace `templates.layout` and `templates.<page>`, which stay deprecated; a pre-2.0 layout goes through a bridge until 3.0. `templates.css_framework` is ignored and `nowo_ui_kit` is no longer seeded.
- **BREAKING. `TenantAwareTaskBoardAccessCheckerInterface::canListBoards($user, $tenantKey)` (TB-8).** With a tenant, a refusal answers 404.
- All 15 dialogs use the kit's `dialog` partial and overlay registry. The five `window.confirm` calls use `nowoUiAskConfirm`. Alerts, avatars, the header, the Markdown description's fold (`show_more`) and the subtask tree (`tree`, every group open) come from the kit.
- `--nowo-task-*` tokens fall back to `--nowo-ui-*` instead of `--tblr-*`. Framework classes leave the markup, through theme slots.
- Flashes are translated when added.
- **BREAKING. Board, list and Gantt chrome (T6).** The views are header tabs, the Gantt scale is the kit's `tabs`, each list group is the kit's `table`, and the filters fold on UiKit's markup with a bundle controller that needs no host peer (`nowo-task-board-filter-fold`, replacing `nowo-task-board-filter-collapse`). A filter restored on Back or reload opens the fold.

### Added

- `TaskBoardEvents::QUOTA_CHECK` (`TaskBoardQuotaCheckEvent`), asked before a board, task, subtask or import writes (TB-9).
- `tenancy.open_single_board` and `tenancy.first_board_provisioner` (`FirstBoardProvisionerInterface`), TB-7.
- `import.help_link`, translated and permission-checked (TB-2).
- `templates.page_header`, `board.toolbar`, `task_panel.toolbar`, `data-nowo-task-board-open` (TB-10).
- `templates.task_time_before` (TB-3). Public hooks `data-nowo-task-title`, `data-nowo-task-column`, `data-nowo-task-panel` (TB-11).

### Fixed

- The import form printed FormKit's convention keys, such as `task_import_form.file.help`, as text with the seeded profile.
- The subtask fold threw on a task with no subtasks. A drop whose request does not finish reloads the board.

### Removed

- `layout.html.twig`, `layout_integrate_host.html.twig` and the Tabler CDN, `manage/_page_header`, `manage/_flashes`, the dead `task_board/index` and `assets/src/task-board.css`. Controllers and helpers `dialog-controller`, `modal-toggle`, `avatar-fallback`, `board-description-controller`, `filter-collapse-controller`.
- The `.modal` Bootstrap branch of the dialog controllers, kept for template overrides since 1.14.

### Not in this step

- Drag and drop moves to UiKit's `sortable` after the owner's test on a real device. TB-5, the `task_panel.mode: drawer` part of TB-11 and `multi-select` in the dependency picker move to 2.1.

## [1.30.0] - 2026-11-07

### Added

- **New board, generic parts of spec 211.** All opt-in under `board.*`:
  - `icon` (`TaskBoard::$icon`): one emoji of at most 16 bytes, stored apart from the name, shown before it in the header, lists and breadcrumbs. `icon_form_type` swaps the input for a picker; the constraints stay. A long joined emoji is refused with a message saying why.
  - `description_format: markdown` (`TaskBoard::$descriptionFormat`): rendered through the host's `TaskTextRendererInterface`, folded after three lines with *Show more*. Existing boards stay plain text.
  - `description_form_type` replaces the description editor with no Twig override.
  - `advanced_slug` folds the slug under *Advanced* and transliterates it.
  - `scope_provider`, `BoardScopeProviderInterface`: a scope step in the create form. The bundle draws the steps; the host supplies scopes and fields and resolves the tenant. The create check runs on the resolved tenant, and the redirect uses its slug.
  - `tenant_label_provider`, `BoardTenantLabelProviderInterface`: the tenant label and icon in board lists, one call per list. `TaskBoardTenant` gains `$icon`.
- `TaskBoardEvents::BOARD_CREATED` (`BoardCreatedEvent`), for every create. Twig `nowo_task_board_description()`, `nowo_task_board_label()`, `nowo_task_board_tenant_labels()`, partial `_board_title.html.twig`.

### Changed

- **Slugs are unique per tenant**, not globally. A global suffix told one tenant that another tenant had that slug. Schema change, see UPGRADING.
- `symfony/string` is a direct requirement, for transliteration.
- Audit HS (2026-11-07): Pass (good) / Low at `2515e98`. Open residuals are listed in [SECURITY](SECURITY.md#new-board-scope-step-since-130).

## [1.29.0] - 2026-11-07

### Added

- **`nowo:task-board:sync --time-entries`.** A command run can read tracked time (`SyncOptions::timeEntries`), which only code could ask for. It needs `sync.time_entries.sink`.
- **`SyncFieldValueEraser::eraseField($task, $fieldName)`.** Erases one field of one task without the value, for an erasure log that keeps none. After changing `kernel.secret`, run a full sync, then repeat it: before the sync there is no value to erase and it returns 0.
- **`TaskChangeRecorder::recordMember()`.** A member row names its member by id in `context` (`assignee user:7`).

### Changed

- **"Former person".** The labels of `task_board.time.former_user`, `task_board.history.former_user` and `task_board.sync.people.former_user` use the owner's term in all 7 locales. The keys stay.
- **The bulk *former* button** uses the `btn_secondary` slot, not a fixed class.

### Fixed

- **Quota on restore.** A completed task adds nothing to active tasks, so restoring it asks the limit for none: by hand, by the sync's scan, and by a page when the provider also says it is done. A task the provider reopens still counts.
- **Saving *Not mapped*** is a decision: the person leaves the summary's "not mapped yet" count and stays free to match by e-mail later. The bulk action still reaches them (`TaskSyncPersonRepository::unmappedCount()`).
- **Audit residuals.** The edited mark keeps `*`, `_` and `~` inside a link or image target. A value-alone suppression record ignores case, and records written by 1.28.0 still hold. The e-mail path's memo is skipped for a user with no id. `anonymise: true` clears member rows by the member's id; only rows from before 1.29 go by label (HId-L4).
- **Reopening asks the limit (audit HN-M1).** A move or a provider status that reopens a completed task asks `SyncLimitCheckerInterface` for one active task; a refused move stays where it was, and the sync's page is refused. `POST .../move` answers 409 to a fetch. Deleting a column that would reopen completed tasks asks too, and a refusal keeps the column (audit HNd-L2). File imports and a provider's checklist item stay free, as documented.
- `--time-entries` warns when it cannot run. Member rows are cleared by exact context, not `LIKE` (audit HN-L1). The edited mark also compares every address as a set (audit HN-L3). A changed e-mail makes a reviewed person due again (audit HN-L4).
- Audit HN (2026-11-07): Pass (good) / Low at `cc80289`. Open residuals are listed in [SECURITY](SECURITY.md#personal-data-in-synced-tasks-rgpd--lopdgdd).

## [1.28.0] - 2026-11-06

### Fixed

- **Sync writes by e-mail (audit HI-M2).** With no people session or no person reference, a match by e-mail or name is written as member or comment author only if it can view the board and is not attribution only. From 1.23.0 to 1.27.0 that path did not ask, and a member row gives the task. See [SECURITY](SECURITY.md#sync-writes-by-e-mail-fixed-in-1280) for what a host can do before upgrading.
- **Unmatched columns lock (audit HI-M1).** `SELECT … FOR UPDATE` on the column row. CI gains a PostgreSQL job for the functional suite.
- **Fields document (audits HI-L2, HI-L3).** Marked when the sync writes it (`task_board_task_documents.sync_fields`, schema change). Erased lines do not return on a re-sync, and the exports read the lines.
- **History values (audit HI-L4).** `anonymise: true` also clears `member_added` and `member_removed` values equal to the user's current label.
- **Edited mark (audits HI-L5, HId-L1).** A comment whose text, link targets and numbers did not change is rewritten without the mark.
- Tag colours use `data-nowo-task-vars` instead of a `style` attribute (audit HI-I3).
- Audit HI (2026-11-06): Pass (good) / Low at `532dbaa`. Open residuals are listed in [SECURITY](SECURITY.md#personal-data-in-synced-tasks-rgpd--lopdgdd).
- **ClickUp comments keep their style (TB-SYNC-4).** `Sync\Provider\ClickUp\ClickUpCommentRenderer` replaces the private
  `segmentsToMarkdown()`: lists (bullet, ordered, checked, unchecked, toggled) nested by `indent`, fenced code blocks,
  `strike`, `link_mention`, `task_mention`, `emoticon`, and other typed segments with a target. ClickUp documents a Quill
  delta (block attributes on the line feed); the attribute on the text and flat values are read too, since live data has
  not been checked. `underline`, `color` and `background-color` keep the text, not the style: the host escapes raw HTML.
  Every link and image goes through `RemoteContentSanitizer::isSafeUrl()`; a refused target leaves the label as text.
  A comment whose segments give no text falls back to `comment_text`.
- **Open questions on ClickUp, handled both ways.** A task whose `GET task/{id}` has no `attachments` key no longer stays *Not read* forever (audit
  GWf-I1): it stays so on the first read, a full sync asks again, and a second answer without the key counts as no files (ClickUp documents the key for tasks with files only). No stored file is touched. An already read version still reads a thread whose
  `reply_count` is above the replies kept here, so a reply that does not move `date_updated` arrives on a full sync (audit GWf-I2).
  `sync.full_sync_rereads_details` (default `false`) does the same for files, at the cost of the detail budget.
- **Audit residuals.** GWf-L1: `TaskChangeHistory.user` is `ON DELETE SET NULL` with a `user_name` snapshot, so a history row, `time_removed` included, outlives its
  author's account; `detachUser()` detaches it, and with `anonymise: true` forgets the name. GWd-L4: `eraseByValue()` and `eraseBoard()` also remove the lines of the *Fields* document
  in `text` and `both` modes, recognised by its shape, so a document somebody wrote is untouched. I6: `exportPerson()` adds `tasksCreated`, `commentsWritten` and `taskRoles`.
  *UPGRADING* no longer tells hosts to call TimeTrack's `removeForUser()` during account erasure, which deletes time.
- **`.nowo-task-btn-danger` no longer sets `color` and `border-color`.** They went over the `btn_danger` slot, giving red on red with a solid slot. The slot alone decides the colours; the
  class stays for hosts that hook on it.

### Added

- **Former people's hours (TB-SYNC-4).** `Sync\Hook\OwnerlessTimeEntrySinkInterface`: a sink implementing it also receives the
  entries of people with no host user. `ImportedTimeEntryCandidate::user()` is null, `isOwnerless()` true, and
  `$person` and `personName()` say whose they are. A sink that only implements `ImportedTimeEntrySinkInterface` behaves as
  before; its skipped entries now appear in the completeness report with their hours (`time_entries_unmapped`).
- **Bulk former people.** `sync.people_bulk_former` (default `false`) adds *Mark every unmapped person as a former person*
  to the People page and the POST route `board_connection_people_former`, with its own CSRF id. Mapping `external`, a human
  decision the sync never overrides, changeable person by person. Dispatches `PeopleMappingChangedEvent`.
- **Attribution only.** `Sync\Hook\AttributionOnlyResolverInterface`, optional on the host's person resolver, flags a candidate
  such as a suspended member. A person mapped to them shows the user's label (`SyncPersonView::$attributionOnly`) and the
  sink gets the user, but they are never written as creator, author or member, whatever the board access check says.
- **Columns no status uses (TB-SYNC-4).** `ConnectionLinkFormType::unmatchedColumns`, `keep` (default) or `delete`, accepted when
  posted; `sync.unmatched_columns_choice` (default `false`) draws it on the bundle's link page. `delete` acts once per connection,
  marked on the connection, at the end of the first import when every slice completed without error. Only empty columns go: any task
  row counts, and check and delete share a transaction. A column holding tasks stays and is listed in the run report; a board keeps one
  column; tasks never move; later syncs never delete a column; same permission as *Delete column*, logged as `column_delete` with
  `origin: sync_unmatched_columns`. New event `TaskBoardEvents::SYNC_UNMATCHED_COLUMNS_RESOLVED`. Counted in
  `columns.unmatchedDeleted` and `columns.unmatchedKept`.
- **Everything possible from ClickUp (TB-SYNC-3 addendum).** Each checked against ClickUp's published API reference, not a live
  workspace. Task types: `custom_item_id` and the workspace's names (`GET team/{id}/custom_item`, one call per run, optional
  `TaskTypeProviderInterface`). All of a task's lists (`locations`), and `sync.include_multi_list_tasks` (default `false`) sends
  `include_timl` on list sources and on the deletion scan. Tag colours in the task panel. Status colours and order on the columns the
  connection created, once, at the end of the first import. The list's description on the connection page. New
  `ProviderApiGapsInterface`: reminders, sprints, goal links, folder and space descriptions are reported as *not exposed by the API* on every
  run, comment `assigned_by` and `reactions` as not supported; none is marked imported. Subtasks at any depth, closed ones too, are covered by a test.

## [1.27.0] - 2026-11-06

### Added

- **Typed custom fields (TB-SYNC-3).** Board-level definitions (`task_board_sync_fields`) and typed values per task
  (`task_board_sync_field_values`) for text, number, money, date (with time), dropdown, labels, checkbox, URL, e-mail,
  phone, rating, progress, people and relationship; unknown types and values that do not fit are kept as text, never
  dropped. Shown in the task panel (`_task_sync_fields.html.twig`, Twig `task_board_sync_fields()`) and found by the
  list search (`data-search-extra`, Twig `task_board_sync_search_texts(tasks)`). `sync.custom_fields.mode`
  (`typed` default, `text`, `both`): the 1.23 "Fields" document is kept as an option. New
  `Sync\Provider\RemoteCustomField`, `RemoteTask::$customFields`, `Sync\Field\SyncFieldType`,
  `Sync\Provider\ClickUp\ClickUpCustomFieldParser`, `Sync\Field\SyncCustomFieldWriter`.
- **Comments in full (TB-SYNC-3).** Threaded replies, the files of each comment (copied with the attachment rules and
  linked under the comment), assigned comments with their resolved state, and the remote edit date
  (`RemoteComment::$parentId`, `$attachments`, `$assignee`, `$resolved`, `$updatedAt`; Twig
  `task_board_sync_comment_meta()`). Reactions are not imported.
- **Time entries**: `ImportedTimeEntryCandidate::user()` (the mapped host user). Imported time is never deleted.
- **The rest of a ClickUp task (TB-SYNC-3).** Custom task id (searchable), points, done / closed dates (the done date
  is the completion date), start / due time flags, location (folder, list), estimate per assignee, recurrence and the
  time in status (`Sync\Provider\StatusHistoryProviderInterface`, `sync.status_history.max_calls_per_run`), kept
  read-only in `task_board_sync_items.remote_meta` and shown in the task panel (`_task_sync_details.html.twig`, Twig
  `task_board_sync_details()`). Linked tasks become `related` relations (also in file imports). Archived tasks are
  imported archived (`sync.import_archived`, default `true`; ClickUp reads an archived pass). New
  `RemoteTaskDetails`, `RemoteStatusTime`, `RemoteTask::$details` / `$presentKeys`, `RemoteTaskPage::$passEnded`,
  `Task::markCompleted(?$at)`. A lasting error of the time in status (`statusHistory.failed`) keeps the last one and
  never fails a run; a passing one defers the task.
- **People in read-only data (TB-SYNC-3).** Estimates per assignee and `people` custom fields store references
  (`Sync\People\PersonToken`: `person:<id>`, or `ref:<provider user id>` without a directory), never a name or an
  e-mail; names are read from `task_board_sync_people`, so `anonymise()` also covers them. New
  `SyncPeopleViewProvider::personLabel()`.
- **Completeness report (TB-SYNC-3).** After each run the connection page lists every key of the answers of the tasks
  it read (written or not, at most 200 keys per run) with a value: imported, skipped (reason) or *Not imported yet*
  (`Sync\Provider\FieldCoverageProviderInterface`, `_connection_completeness.html.twig`).
- **Schema change with `sync.enabled` only**: two new tables, four nullable columns on `task_board_sync_comments` and `task_board_sync_items.remote_meta`
  (DDL for MySQL, PostgreSQL and SQLite in [UPGRADING](UPGRADING.md#to-1270)).

- **People page and step (TB-SYNC-2).** Routes `board_connection_people` / `board_connection_people_save`, templates
  `connection_people` / `connection_people_summary`, form `ConnectionPeopleFormType`, service
  `Sync\People\PeopleMappingService`: every remote person of the connection with a host-user select fed by the host's
  candidates (`SyncPersonResolverInterface`), pre-filled by e-mail; a same-name candidate is only suggested beside an unselected select (deny by default: only a
  save maps). Saving re-applies the change to the tasks already imported (creator, assignees, watchers, comment
  authors, checklist items; the host moves time on `SYNC_PERSON_REASSIGNED`) within `sync.people.reapply_seconds`; the
  rest continues on the next save and after every sync. `sync.people.step` (default `false`) puts the page between
  linking and the first import. Optional `sync.people.inviter` (`Sync\Hook\PeopleInviterInterface`) adds *Invite by
  e-mail*. New event `SYNC_PEOPLE_MAPPING_CHANGED` (`PeopleMappingChangedEvent`, ids only). The connection page shows
  mapped / not mapped people with a link; the progress JSON gains `unmappedPeople`. Config `sync.people.step`,
  `inviter`, `page_size`, `candidate_limit`, `reapply_seconds`. `TaskSyncPersonRepository::pendingReassigns()`.
  No schema change.

### Fixed

Audit GW (2026-11-06): Pass (good) / Low, re-verified at `0009885`. Open residuals are listed in [SECURITY](SECURITY.md#personal-data-in-synced-tasks-rgpd--lopdgdd).

- **Deleting a user keeps their manual time (owner rule, GWd-M2).** `task_board_task_time_entries.user_id` is nullable,
  `ON DELETE SET NULL`, with a name snapshot (`user_name`). `TaskTimeEntry::getUser()` may return null. `detachUser()` of
  the people reassigner and the new `TaskTimeEntrySnapshotPurger::detachUser()` forget the name on request.
- **Removing a manual time entry (GWd-M2).** Only its author or a manager of the board; when the author no longer exists, a
  manager only. **Behaviour change**, see UPGRADING.
- **Files after an unlink (GWd-M1, also in 1.26.3).** The rows that track stored files stay through an unlink, so a later
  deletion of the task or board names the files to the host.
- **A lasting error on a task's detail (GWd-L1)** no longer stops the board: later tasks continue, the watermark moves,
  and the report shows `task_detail` as *Unavailable*.
- **Suppression record (GWd-L2).** Keyed with a subkey of `kernel.secret`, over the stored value
  (`Sync\Field\SyncFieldSuppression`). `people` and `checkbox` values no longer stay erased after a remote change.
- **Unread state (GWd-L3).** `task_board_sync_items.pending_reads` keeps what each task has unread, so the report no longer
  depends on the latest run. Read markers per version let repeated full syncs reach the next tasks, for threads and for
  details, whatever the rows lack.
- **"Fields" document (GWd-L4).** A `users` value holds names only, no e-mails.
- **`TaskSyncPersonRepository::exportPerson()` (I6):** one person's estimates, comment assignments and people fields.
- **`SyncFieldValueEraser::eraseByValue()` / `exportByValue()`** take the board explicitly: `null` crosses every tenant.
- **Release note (GW-L2):** boards synced by 1.26 and earlier that had a failed run may be missing comments, files and
  fields. One full sync repairs them.

- **List memory (GW-M1).** The list reads custom fields only for the rows drawn and never reads `remote_meta`: the custom
  id has its own column, `task_board_sync_items.custom_id`. Twig `task_board_sync_search_texts(tasks)`.
- **Comment files (GW-M2).** They are tracked in `task_board_sync_attachments`, so erasure names them, an unchanged file
  is reused, and a replaced or removed one leaves the storage. Nothing is downloaded for a comment in conflict.
- **Personal data in field values (GW-M3).** `sync.custom_fields.exclude_types` (default: none, everything is imported),
  `Sync\Field\SyncFieldValueEraser` (`eraseByValue()`, `eraseBoard()`, `exportByValue()`, `exportBoard()`). A malformed
  people value is no longer kept as text.
- **Rejected URLs (GW-L1).** A value that does not fit its type never redefines the board's field, and the view
  re-checks it before drawing a link.
- **Lost tasks after a provider error (GW-L2, also in 1.26.3).** Every task of the page not finished is read again by the
  next run, not only the one that failed.
- **People page.** A same-name candidate is no longer selected (GW-L3), and a row absent from the POST stays as it is
  (GW-L4).
- **Completion date (GW-L5).** A remote done date applies only to a task the sync completed, or whose date has not
  changed since (`details.completionKept`).
- **Budgets and bounds.** `sync.comments.max_reply_calls_per_run` (GW-L6); a reply 404 no longer fails the run (GW-I9);
  dates outside 2000-2100 and people ids over 64 characters are refused (GW-L7); restoring a task asks the host's limit
  (GW-L8); the `mailto:` value is encoded and `?` or `&` in an e-mail is refused (GW-L9).
- **Task files on list rows.** ClickUp list rows have no `attachments`: the task's detail is read, within
  `sync.watchers.max_detail_calls_per_run`. The tasks left are reported as not read, not as imported
  (`RemoteTask::$attachmentsKnown`, `attachments.unread`).
- **Time in status refused (403).** The requests stop for the run after the first refusal, and the report says
  *Unavailable*.

## [1.26.3] - 2026-11-06

The connection badge data carries the running sync's progress (`activeRunId`, `progressUrl` for managers, `total`, `processed`); opt-in `sync.badge.progress` draws a determinate bar in the bundle's badge.

### Added

- **The running run in the header badge (TB-SYNC-1).** `nowo_task_board_connection(board)` (the board, list and Gantt
  header badge) also returns `activeRunId`, `progressUrl` (route `board_connection_progress`, only for users who may
  manage the connection), the run's `total` / `processed` and `pollInterval`, so a host badge can drive the
  `nowo-task-board-sync-progress` controller: a determinate bar, a polite live region (at most one update every 5 s) and
  *Show the result* when the run ends, without reloading. New option `sync.badge.progress` (default `false`): `true`
  renders that bar in the bundle's own badge; the default output is unchanged. `SyncReport::processed()` (written +
  skipped) is the bar's numerator, also used by the progress endpoint.

## [1.26.2] - 2026-11-06

The Import subtasks dialog follows the import permission (ACTION_IMPORT_TASKS), as the import action already did.

### Fixed

- **The task panel's "Import subtasks" dialog now follows the import decision.** The task view built
  `subtaskImportForm` from `canEditTask()` instead of `canImportIntoTask()`, so an editor denied
  `BoardAccessCheckEvent::ACTION_IMPORT_TASKS` (Beacon's `project.tasks.import`) still saw the dialog. It is now
  offered only when `canImportIntoTask()` allows it. UI-only: the `importIntoTask` action already enforced
  `canImportIntoTask()` and answered 403, so no import ran without the permission.

## [1.26.1] - 2026-11-06

Manual and calendar entries from TimeTrack 1.14 (`TIME_ENTRY_CREATED`) now add to the task's time spent, like timer stops.

### Fixed

- **Manual and calendar time now reaches the task total** (TimeTrack contract §9.3). With TimeTrackBundle ≥ 1.14,
  `TimeSpentAggregatorListener` also listens to `TimeTrackEvents::TIME_ENTRY_CREATED` (`TimeEntryCreatedEvent`,
  origin `manual` or `calendar`: `POST entries` and accepted calendar suggestions) and adds the entry's duration to
  `Task::$totalTimeSeconds`, reusing the `TIMER_STOP` path (refresh under a kept-alive worker, then add). The tag is
  added by the extension only when the event class and constant exist, so TimeTrack 1.10–1.13 and hosts without
  TimeTrack behave as before. TimeTrack dispatches each entry through exactly one of `TIMER_STOP` and
  `TIME_ENTRY_CREATED`, so nothing is counted twice. Entries on tasks that are not TaskBoard tasks, and zero-length
  entries, are ignored without a query or an error.

## [1.26.0] - 2026-11-06

Dialog rule v2: all 15 native dialogs get a header with ×, a footer outside the body and one primary, with kit size tokens; footer buttons use UiKit theme classes when available.

Every dialog follows the owner's dialog rule v2: header with ×, a body that alone scrolls, the footer outside it with
one primary, the kits' two widths and a content height.

### Changed

- **Dialog anatomy (visual change).** The actions of every native dialog moved out of the scrolling form into a
  tinted footer (`nowo-task-dialog__footer nowo-task-dialog__actions`), the last child of the `<dialog>`: the submit
  buttons name their form with `form="…"`, so header and footer stay in view and only the body scrolls. New form ids:
  `nowo-task-board-create-form`, `nowo-task-board-add-task-form`, `nowo-task-board-add-column-form`,
  `nowo-task-board-edit-column-form`, `nowo-task-board-column-delete-form`, `nowo-task-board-priority-form-<task>`,
  `nowo-task-column-set-save-form`, `nowo-task-column-set-apply-form`, `nowo-task-dependency-form-<task>`,
  `nowo-task-time-form-<task>`, `nowo-task-subtask-import-form-<task>`, `nowo-task-sync-unlink-form`,
  `nowo-task-sync-mass-archive-form`. Dialogs: New board, Add task, Add / Edit column, Save columns as set, Add columns
  from set, People, Priority, Add / edit link, Add dependency, Log time, Import subtasks, Import help, Unlink, Archive
  anyway. Existing ids, `data-testid`s, Stimulus targets and form field names are unchanged.
- **Edit column has one primary.** *Delete column* is no longer a second block with its own button under the form: it
  is a danger-outline button on the left of the footer, bound to the (now hidden) delete form, which keeps its
  confirmation; the help sentence moved into the body (`aria-describedby`).
- **Add columns from set** has Cancel and *Add columns* in the footer (Close only when there are no sets); the apply
  form's submit left the body.
- **Sizes from the kits' tokens.** `dialog.nowo-task-dialog--native` is `--nowo-dialog-width-md` wide
  (`nowo-task-dialog--wide`: `--nowo-dialog-width-wide`), its height follows the content capped at
  `--nowo-dialog-height-md` / `-wide` and the viewport minus 2rem (UiKit's defaults as fallbacks). The bundle's own
  sizes are gone: 32rem / 40rem widths and the import help body's `max-height: min(70vh, 40rem)`. Header and footer
  are tinted (`--nowo-task-surface-muted`) with a divider.
- **Footer buttons from the theme.** Cancel / Close, the primary and the danger actions read the UiKit theme slots
  `btn_secondary`, `btn_primary`, `btn_danger`, `btn_danger_solid` of the theme bundle `NowoTaskBoardBundle` (new Twig
  function `nowo_task_board_btn_class(slot)`); without UiKit's theme extension the 1.25 Bootstrap classes stay.
  With UiKit 2's theme extension the buttons carry UiKit's classes (`nowo-ui-btn nowo-ui-btn--secondary` … next to
  the Bootstrap defaults, or only the host's theme classes with `framework_defaults: false`): a host that does not
  load UiKit's CSS (`nowo-ui.css`) may see the footer buttons change. A slot the theme cannot resolve falls back to
  the 1.25 classes and logs a warning (`logger`, when available).
- **CSS:** the `.nowo-task-dialog__danger` rules are removed (no template renders the class since Edit column's
  Delete moved to the footer); `.nowo-task-dialog__danger-help` stays.

### Added

- `manage/_board_create_form.html.twig`: `with_actions` (default `true`) and the form id
  `<id_prefix>nowo-task-board-create-form`; with `in_dialog` the action row carries `data-nowo-ui-dialog-actions` (a
  host's UiKit remote dialog moves it into its footer).

## [1.25.2] - 2026-11-05

Option `sync.badge.connect_link` to hide the connect link of an unlinked board.

### Added

- **`sync.badge.connect_link`** (bool, default `true`): `false` hides the connection badge of an **unlinked** board on
  the board, list and Gantt headers — no *Connect provider* link and no empty strip — without overriding
  `templates.connection_badge`. A linked board keeps its badge (provider · list, last sync, *Refresh*, *Connection*).
  Exposed to Twig as the global `nowo_task_board_sync_badge_connect_link`. The default output is byte-identical to
  1.25.1.

## [1.25.1] - 2026-11-05

Patch release. See [UPGRADING](UPGRADING.md#to-1251).

### Added

- Task page: stable task-page hook for integrations — `manage/task.html.twig` wraps its body in
  `<div class="nowo-task-page" data-task-id="…">` (the panel fragment keeps its own `.nowo-task-panel-fragment` hook).
  No layout or CSS change.

## [1.25.0] - 2026-11-05

ClickUp full import for provider sync (`sync.enabled` only; contract v1.0 with Beacon spec 208): people, creator and
creation date, assignees and watchers, checklists, comment authors, status types, tracked time through a host sink, and
re-association. Hosts without `sync.enabled` see no schema or behaviour change except the new `import_tasks` access
decision (granted by default).

Also in 1.25.0 (contract v1.0 §15.6 / §10.3, and the 1.23.2 / 1.24.0 audit follow-ups): the board eraser and the
imported-time task totals. **Owner rule: deleting tasks or boards keeps all tracked time.** See
[UPGRADING](UPGRADING.md#to-1250).

### Added

- **People directory** (`Sync\People\TaskSyncPeopleDirectoryService`, tables `task_board_sync_directories` /
  `task_board_sync_people` / `task_board_sync_members`): one row per remote person per (host scope, provider,
  workspace), shared by every board of the scope. Mapping states `unmatched`, `suggested`, `auto`, `manual`, `external`;
  `applyMapping()`, `markReviewed()`, `anonymise()` ("Former <provider> user #n"), `pruneDirectory()` on the last
  unlink. Many remote identities may map to one user; one identity never maps to two.
- **Host hook `sync.people.resolver`** (`Sync\Hook\SyncPersonResolverInterface`: `directoryScope()`, `candidates()`,
  `isCandidate()`, `autoMatch()`, `candidateById()`). Without it, `DefaultSyncPersonResolver` keeps 1.23 e-mail
  matching with one directory per board. `autoMatch($board, $person, ?string $normalizedEmail = null)`: the bundle
  passes the normalised e-mail; without it the resolver derives it from the person.
- **Automatic e-mail matching** only creates a mapping for a person no human decided: a verified account → `auto`, an
  unverified one → `suggested` (needs a confirmation). A changed e-mail never re-maps automatically.
- **Projection rule:** a mapped user who cannot view the board is never written as creator, member or comment author
  (a mapping never grants access); the person stays a reference shown with a *no access to this board* badge.
- **Creator and original creation date** of synced tasks (`Task` / `TaskComment` take an optional `createdAt`); tasks
  written by 1.23 are back-filled once on their next fetch (`task_board_sync_items.backfill_level`).
- **Assignees and watchers** through the directory. Members the sync adds are tracked in `task_board_sync_members`;
  only those are ever removed. Unprojected people are listed per task (`unmatched_people`, *Also assigned in ClickUp*).
- **Checklists** become subtasks (`<task>#<item>`, tag `checklist:<name>`, nested items flattened in tree order); the
  deletions scan never archives them, a checklist that drops an item does.
- **Comment authors** as person references (`task_board_sync_comments.author_person_id`) and the ClickUp comment date.
  `TaskSyncCommentLegacyAuthorMigrator::migrate()` strips the 1.23 "**name** (ClickUp):" line once and returns a
  `MigrateReport` (`connectionId`, `directoryId`, `migrated`, `skipped`, `lastId`, `done`).
- **Status types decide "done"** (`closed` / `done`); the last-column rule is only a fallback without types. A
  done → not-done change reopens the task.
- **Status → column map** on the connection (`TaskBoardSyncService::link(..., $statusColumnMap)`,
  `updateStatusColumnMap()`): a column id, `__create` (created when the link is confirmed) or `__skip` (not
  imported, counted `skipStatus`). Unmapped statuses follow the 1.23 rules with the warning `unmapped_status`.
- **Folder and space sources** (`f:<id>` / `s:<id>`, `Sync\Provider\SourceProviderInterface`), `resolveListFromUrl()`
  (app.clickup.com list links, no network call) and `searchLists()` (≤ 40 calls, optional PSR-6 cache
  `sync.lookup.cache_pool`, keyed by a hash of the connection reference). `sync.list_as_tag` adds `list:<name>`.
- **Task detail fallback (E5)** `Sync\Provider\TaskDetailProviderInterface`: rows without watchers or checklists are
  completed by `GET task/{id}` for tasks created or changed in the run (`sync.watchers.max_detail_calls_per_run`).
- **Tracked time through a host sink** (`sync.time_entries.sink`, `Sync\Hook\ImportedTimeEntrySinkInterface`): a
  `time_entries` phase reads 30-day windows (halved down to one hour above `max_entries_per_window`), per assignee chunk
  with an admin token, the token user's own entries with a member token (warning `time_member_mode`), and the legacy
  per-task intervals only on request (`SyncOptions::$timeFallbackPerTask`). Running timers and task-less entries are
  counted, not delivered. The bundle never writes TimeTrack data.
- **Typed run counters:** `SyncReport::$people` (`PeopleCounts`: `seen`, `created`, `autoMatched`, `suggested`,
  `unmatchedNew`, `changedEmail`, `autoUnmatched`) and `SyncReport::$time` (`TimeCounts`: `mode`, `windows`,
  `windowsSplit`, `entries`, `skippedRunning`, `skippedTaskless`, `fallbackTasks`); `SyncReport::$stats` keeps only the
  other counters (`checklist.*`, `detail.calls`, `skipStatus`).
- **Per-run options** `SyncOptions::$watchers` / `$checklists` (default `true`, on top of `sync.watchers.enabled` /
  `sync.checklists.enabled`).
- **Pre-scans for the connection dialog:** `TaskSyncPeopleScanner::scan()` (members, first task pages, first comments,
  one time window; ≤ 15 calls) and `TaskSyncSourceScanner::scan()` (source, workspace, statuses with types, people with
  `boardAccess`, time mode).
- **Re-association:** `TaskSyncPeopleReassigner::reassign()` / `cancelReassign()` / `detachUser()` (account erasure)
  and `TaskSyncPeopleProjector::reprojectForUser()` (called by the host when someone gains board access). Batched,
  resumable with a cursor, under each board's sync lock, no notification.
- **Events** `SYNC_PERSON_MAPPED`, `SYNC_PERSON_REASSIGNED`, `SYNC_PERSON_ANONYMISED`, `SYNC_PEOPLE_REVIEWED`,
  `SYNC_PEOPLE_REPROJECTED` (ids only) and the history type `sync_person_reassociated` (`person:` / `user:` tokens
  rendered at display time).
- **View models and Twig functions** `task_board_sync_creator(task)`, `task_board_sync_comment_author(comment)`,
  `task_board_sync_unmatched(task, role)`, `task_board_sync_token(token)`; the task panel and comments show them.
- **Export helpers** `TaskSyncPersonRepository::exportFor($user)` / `exportDirectory($directory)`.
- **People page filter** `Sync\People\PersonFilter` for `TaskSyncPersonRepository::forDirectory()`: mapping states, `q`
  (name or e-mail), `changed` and `changedSince` (e-mail changed in the provider).
- **Import access decision:** `BoardAccessCheckEvent::ACTION_IMPORT_TASKS` (`import_tasks`, granted by default),
  `TaskBoardResourceAccessChecker::canImportTasks()` / `canImportIntoTask()`; file imports and
  `canManageBoardConnection()` ask it.
- Config: `sync.people.*`, `sync.watchers.*`, `sync.checklists.enabled`, `sync.time_entries.*`, `sync.list_as_tag`,
  `sync.lookup.cache_pool` ([CONFIGURATION](CONFIGURATION.md#provider-sync-since-123)).
- `Service\TaskBoardEraser::emptyBoard()` / `deleteBoard()`: empty or delete a board in resumable slices (`EraseCursor`,
  `EraseProgress`). The provider connection is unlinked first, tasks go leaf-first in flushed batches (default 200, time
  budget 20 s), then `deleteBoard()` removes the columns and the board. Manual time entries are detached (never deleted)
  and TimeTrack entries are never touched. Authorised by the new
  `TaskBoardResourceAccessChecker::canManageBoard()` (board creator or `security.manage_roles`, then
  `BOARD_ACCESS_CHECK` action `manage`); `AccessDeniedException` otherwise.
- Events `TASK_ERASED` (`TaskErasedEvent`: task id, board id, title, the storage refs of the files a sync stored, the
  number of manual time entries) before each batch is flushed, and `BOARD_EMPTIED` / `BOARD_DELETED`
  (`BoardErasedEvent`: board id, counts, actor id) once at the end.
- `Bridge\TimeTrack\ImportedTimeAggregatorListener`: with TimeTrack ≥ 1.11 the task total follows imported entries
  (`TIME_ENTRY_IMPORTED` adds `duration − previousDuration`, moves between tasks; `TIME_ENTRIES_REMOVED` subtracts per
  task). Not registered with TimeTrack 1.10. New `@internal Task::subtractTimeSeconds()` (clamped at 0).
- `Service\TaskTimeEntrySnapshotPurger` (audit FA-L2 / EX-D2): count and clear the task title / external id snapshots
  of detached manual time entries (per board, logged before a date); the time itself stays.
- Index `task_board_tasks_board_open_due_idx` `(board_id, completed_at, due_at)` for due-date scans of open tasks
  (KIT-74; DDL in [UPGRADING](UPGRADING.md#schema-change-for-every-host-task-creator-and-comment-author-audit-fp-m1)).
  The other KIT-74 item, `help_link.anchor_from: source` on the import help link (board import and the subtask
  import of `_task_subtask_import`), already shipped in 1.24.0.

### Changed

- With `sync.enabled`: new comments have no author prefix line; synced tasks keep the provider's creation date; with
  `sync.people.require_verified_email: true` (default) e-mail matches of users without `isVerified()` are only
  suggested; non-viewers are no longer made assignees. See [UPGRADING](UPGRADING.md#to-1250).
- `ProviderHttpClient` maps HTTP 410 to `not_found` (like 404).
- `TaskBoard::$tasks` no longer uses `orphanRemoval` (audit FA-L1): removing a task from the collection inside a flush
  skipped the `PreRemove` time detach. Delete tasks with `EntityManager::remove()` or the eraser.
- The connection page's link, refresh and progress actions refuse (403, logged `actor_id_missing`) a logged-in user whose
  id cannot be read, instead of running the sync as the board's linker (audit EX-D1).
- `require-dev` `nowo-tech/time-track-bundle` `^1.11` (the bundle still works with TimeTrack 1.10: `suggest` only).

### Fixed

- PostgreSQL: `TaskRepositoryInterface::findTrackableForUser()` and `findByHostObject()` failed with *could not
  identify an equality operator for type json* (`SELECT DISTINCT` over the task row and its json `tags`); they now
  filter by an id subquery.
- `templates.connection_badge` is used by the board, list and Gantt pages (they included the bundle's partial by a
  fixed path, so the option had no effect there). New Twig global `nowo_task_board_connection_badge_template`.
- `TaskBoardSyncService::run()` hands the access check, its `BOARD_ACCESS_CHECK` listeners and `SYNC_STARTED` the
  managed actor when the caller passes one detached by an earlier `EntityManager::clear()`. With Doctrine ORM 3 native
  lazy objects (PHP 8.4+), a listener reading a detached, uninitialised user proxy threw
  `EntityIdentityCollisionException`.

### Deviations from contract clickup-import-1.24 v1.0 (accepted by the owner)

- `TaskSyncPeopleReassigner` / `TaskSyncPeopleProjector` return `ReassignReport` / take `ReassignCursor` (no separate
  `ProjectionReport` / `ProjectionCursor`).
- `SyncPersonResolverInterface::autoMatch()` has a third, optional `?string $normalizedEmail = null`; the contract's
  two-argument call works.
- There is no separate `people` phase: the workspace members are refreshed at the start of the tasks phase.
- Folder sources read the folder's lists with ClickUp `project_ids[]`.

### Security

- A mapping never grants access (projection rule); automatic matching needs a verified e-mail from the host and is
  scoped to its candidates; re-association is explicit, re-checked per board and audited by events.
- Every provider call stays `GET` to the constant ClickUp base URI; no token, avatar URL or time-entry description is
  stored or logged by the bundle; person names and e-mails stay in the person rows and are never logged.
- **Erasing an account never deletes boards, tasks, documents or comments** (audits FP-M1, FP-L7).
  `task_board_boards.creator_id`, `task_board_tasks.creator_id`, `task_board_task_documents.creator_id` and
  `task_board_task_comments.author_id` are nullable `ON DELETE SET NULL` with a name snapshot (`creator_name` /
  `author_name`); memberships, the user's history entries and their own manual time still go with the account;
  **schema change for every host** (on SQLite run the rebuild with foreign keys off, FP-L6), SQL in [UPGRADING](UPGRADING.md#schema-change-for-every-host-task-creator-and-comment-author-audit-fp-m1).
  `TaskBoard::getCreator()`, `Task::getCreator()`, `TaskDocument::getCreator()` / `TaskComment::getAuthor()` return
  `?object`; new `getCreatorName()` / `getAuthorName()`. `TaskSyncPeopleReassigner::detachUser()` also detaches every
  board, task, document and comment of the user (new `ReassignReport::$boards` / `$documents`); before, an unlinked
  board's imported tasks with their subtree, or a creator's whole board, were deleted with the user. A user deleted
  without `detachUser(anonymise: true)` keeps their name in the snapshots (FP-I11).
- **Checklist subtasks go through the host's quota** (audit FP-L1): `sync.limit_checker` and the new
  `sync.checklists.max_items_per_run` (default 2000); held-back items come with a later run.
- **LIKE searches escape with `!` everywhere** (audits FP-L2, FP-I12): `PersonFilter::$q`, the checklist prefix
  queries and the "my tasks" title search (`findTrackableForUser()`) use `ESCAPE '!'` on MySQL, PostgreSQL and SQLite; `first_last@…`, `%` and `!` match literally.
- **The time phase has a call budget** (audit FP-L4): `sync.time_entries.max_calls_per_run` (default 500); a dense
  window is delivered split by split and the cursor keeps the split position, so the budget, a deadline or a rate
  limit resume from the last delivered split instead of the start of the window.
- **`unlink()` takes the sync lock and is one transaction** (audit FP-L5): a running sync refuses it
  (`SyncBusyException`; the page says *Another sync is running*); loaded sync rows can no longer leave a half-done
  unlink (connection gone, directory not pruned, no `BOARD_CONNECTION_UNLINKED`).
- **Only mapped people's time reaches the sink** (audit FP-I2); the others are counted in
  `SyncReport::$time->skippedUnmapped`. FP-I1 / I3 / I4 / I5 / I6 are documented in [SECURITY](SECURITY.md).
- **The erase cursor is signed** (audit FP-L3). `EraseCursor` gains an optional `signature` (round-tripped by
  `toArray()` / `fromArray()`): an HMAC-SHA256 (label `nowo_task_board.erase_cursor.v1`, keyed by `%kernel.secret%`
  through the new optional `TaskBoardEraser` argument `$cursorSecret`) bound to the board id, the actor id and the
  operation (empty or delete) and covering the phase, both counts and the attachment refs. On resume the eraser checks
  it with `hash_equals()` and throws the new `Exception\InvalidEraseCursorException` (an `InvalidArgumentException`)
  before touching anything when the cursor is unsigned, altered, or belongs to another board, actor or operation. A
  host that round-tripped the cursor through a browser let the user inject storage refs into `TASK_ERASED`, skip the
  unlink and `TASK_ERASED` with `phase=board`, loop `emptyBoard()` forever with `phase=columns`, or forge the counts of
  `BoardErasedEvent`. Also: refs are kept only for task ids still on the board, `emptyBoard()` resumes a column phase as
  the board phase, and a phase past the tasks is refused while the board still has tasks or pending refs.
- **Erase cursor run id, expiry and derived key** (audits FP-I9, FP-I10). The cursor also carries (signed) a random
  `runId` created by the first call and kept by every slice, its `issuedAt` (the eraser's clock) and an `anchorTaskId`
  (a task still on the board when it was issued). `TaskBoardEraser` gains the optional `$cursorTtlSeconds` (default
  3600): an older cursor is refused (`InvalidEraseCursorException::expired()`). A cursor of a finished run is refused
  (`finished()`): no unfinished cursor is returned for an empty board and the anchor of a finished run is gone, so a
  replay can no longer add its old counts to a new run's `BoardErasedEvent` (which gains an optional `runId`). The HMAC
  key is now a subkey `hash_hmac('sha256', 'nowo_task_board.erase_cursor', $secret, true)`, not the raw
  `kernel.secret`.

## [1.24.0] - 2026-11-05

Beacon's v1.122.0 audit (KIT-67, KIT-74, DATA-TASK-TOKEN-ERASURE): hosts no longer need request listeners or template copies for the board
index, the create check, an invalid create, the default view or the import help anchor. New API, backwards
compatible. See [UPGRADING](UPGRADING.md#to-1240).

### Added

- **Tenant on the create check:** `Security\TenantAwareTaskBoardAccessCheckerInterface` with
  `canCreateBoard(object $user, ?string $tenantKey = null)`; the index and the create action pass the tenant of the
  request. The bundle's checkers implement it and ignore the tenant; a 1.x checker is asked without it.
- **Default view per user:** `board.default_view_resolver` (`View\TaskBoardDefaultViewResolverInterface`, default
  `NullTaskBoardDefaultViewResolver`): the plain board route redirects to the list or Gantt route, except with
  `?view=board`, XHR or a same-origin `Referer` from the same board. The Board links of the index, list and Gantt pages
  carry `?view=board`.
- **Board index as a list page:** header actions with *New board* (only for whoever may create a board here), one
  panel with the boards or an empty state, a **New board** dialog and a `<noscript>` copy of the form; blocks
  `index_actions`, `index_board_item`, `index_empty`; partials `manage/_board_list.html.twig`,
  `manage/_board_list_item.html.twig` (Board / List / Gantt with icons and `aria-label`) and
  `manage/_board_create_form.html.twig`. New template variables `canCreateBoard`, `boardFormFallback`,
  `openCreateBoard`; `?new=1` opens the dialog.
- `board.create_dialog_header`: an invalid create from a host dialog answers `422` with only the create form.
- **Import help anchor:** `help_link.anchor_from: source` (also on the `nowo_task_board_import_help_link` global) — the
  link's `#anchor` follows the selected import source (`taskboard_json` → `#taskboard-json`), rendered server-side and
  kept up to date by the `nowo-task-board-select-anchor` Stimulus controller.
- `nowo-task-board-dialog`: a dialog with `data-open-on-connect` opens when it connects.
- Strings `task_board.index.new_board`, `.empty_hint`, `.views_of`, `.open_board`, `.open_list`, `.open_gantt` and
  `task_board.flash.board_invalid` in the 7 locales.

### Changed

- **Invalid New board:** the create action answers `422` with the index page, the dialog open and the submitted values
  and errors (plus an error flash), instead of a redirect to the index that lost them. A POST without the form still
  redirects to the index. `TaskBoardManageController::createBoard()` now returns `Response`.
- The index no longer shows the create form to users the create check refuses.

### Security

- **A sync never runs as a disabled or erased user** (Beacon audit DATA-TASK-TOKEN-ERASURE): the default
  `ConnectionCreatorActorResolver` refuses (null, the `no_actor` path) a user whose `isEnabled()` answers false, or that
  the new `sync.actor_checker` (a Symfony `UserCheckerInterface` service id, run with `checkPreAuth()`) refuses; any
  error of the checks refuses too. A refused named user is not replaced by the user who linked the board. Scheduled,
  queued and console runs (`nowo:task-board:sync` exits with an error) stop instead of acting with that person's token.
  A host `sync.actor_resolver` still replaces the default resolver. A named actor id that no longer resolves (deleted
  or erased) or whose lookup fails is refused as well: the 1.23 fallback to the linker is gone for named actors
  (audit EX-L2). `docs/sync.md` shows a Messenger handler resolving the actor and stopping on `null` (EX-L3).
- **Default-view redirect** (audit EX-L1): the query is appended to the generated list / Gantt path without route
  variables (`boardId`, `tenantSlug`…) or `_`-prefixed keys (`_fragment`, `_locale`…), so it cannot retarget the
  route; a route the router cannot build keeps the board view instead of answering 500.
- **422 answers** of an invalid create are `no-store, private`, with `Vary` on `board.create_dialog_header` in both
  modes (EX-I1).
- **Single-board tenancy** creates the tenant's first board only for a user `canCreateBoard()` accepts (EX-I2).

## [1.23.2] - 2026-11-05

Patch release — data-loss fix, **schema change** (see [UPGRADING](UPGRADING.md#to-1232)).

### Fixed

- **Deleting a task deleted its tracked time** (since 1.15): `Task::$timeEntries` was mapped with
  `cascade: ['persist', 'remove']` and `orphanRemoval: true`, and `task_board_task_time_entries.task_id` was
  `NOT NULL … ON DELETE CASCADE`, so removing a task (directly, through its board, its parent task or a bulk delete)
  removed every manual `TaskTimeEntry` logged on it. Deleting a task now never deletes tracked time:
  - `TaskTimeEntry.task` is nullable with `ON DELETE SET NULL`; `Task::$timeEntries` keeps `persist` only (no
    `remove` cascade, no orphan removal). Before a task is removed through the ORM (`Task` `#[PreRemove]`, also on the
    board's `remove` cascade) its entries are detached with fresh snapshots; deletes that bypass the ORM (DQL / SQL,
    the database cascades of `parent_id` and `board_id`) keep the entries through `ON DELETE SET NULL`.
  - New nullable snapshot columns on `task_board_task_time_entries`: `task_title_snapshot`, `board_id_snapshot`,
    `task_external_id` — filled when the entry is created, refreshed when the task is renamed (`Task::setTitle()`,
    so the edit form, imports and provider syncs) and right before the task is removed. Read a detached entry with
    `TaskTimeEntry::getTaskTitle()` / `getBoardId()` / `getTaskExternalId()` (live values while the task exists,
    snapshots after); `isDetached()` tells them apart. `TaskTimeEntry::getTask()` now returns `?Task`.
  - Removing one entry from the task detail still deletes it, now explicitly:
    `TaskTimeEntryRepositoryInterface::remove()` (new method) called by `TaskTimeLogger::remove()`, which takes the
    repository as a third constructor argument (autowired).
  - Provider syncs never deleted tasks (a task gone remotely is archived, unlinking removes only the sync state);
    tests now pin that the time stays through archive, rename and unlink.

## [1.23.1] - 2026-11-04

### Fixed

- **Native dialogs on iOS Safari** (found by symfony-beacon on iPhone): `.nowo-task-dialog--native` adds
  `max-height: calc(100dvh - 2rem)` after its `100vh` fallback, so the dialog fits the visible viewport.

## [1.23.0] - 2026-11-04

Provider connections and sync (ClickUp first). See [sync.md](sync.md) and [UPGRADING](UPGRADING.md#to-1230) —
**schema change**.

### Added

- **Provider sync (opt-in, `sync.enabled`):** link a board to a remote list and keep it up to date — an idempotent
  upsert keyed by the same (import scope, external id) the file imports use, per-field conflict detection (the local
  value wins and one note lists the provider's values), remote deletions archived and restored behind a mass-archive
  guard, comments, attachments and inline images copied through the host's storage, resumable runs (time slices, rate
  limits) with a run history, `nowo:task-board:sync <boardId> [--full] [--dry-run]`.
- `TaskProviderInterface` and the ClickUp API v2 adapter (`ClickUpTaskProvider`: fixed base URI, no redirects, 429 /
  `Retry-After` back-off, response caps), `ProviderCredential`, `TaskBoardSyncService`, `SyncReport`, `SyncCursor`, the
  host hooks (`ProviderCredentialResolverInterface`, `TaskAttachmentStorageInterface`, `InlineImageRewriterInterface`,
  `SyncLimitCheckerInterface`, `SyncRunnerInterface`, `SyncActorResolverInterface`) and the events `SYNC_STARTED`,
  `SYNC_PAGE_DONE`, `SYNC_FINISHED`, `SYNC_FAILED`, `TASK_REMOTE_ARCHIVED`, `TASK_REMOTE_RESTORED`,
  `BOARD_CONNECTION_LINKED`, `BOARD_CONNECTION_UNLINKED`.
- `RemoteFileFetcher` (SSRF-safe downloads) and `RemoteContentSanitizer` (Markdown without raw HTML or unsafe links).
- The connection page, the container browser (disclosure pattern + radio group, works without script), the progress
  display (polite live region) and the header badge; strings in the 7 locales.
- `Sync\Testing\InMemoryTaskProvider`, a scriptable provider for tests and demos; the demo uses it and its Playwright
  suite checks the flow with axe.
- **Archived tasks (every host):** `Task::archive()` / `restore()` / `isArchived()`, hidden from the board, list, Gantt and
  counts; an "Archived tasks" section with *Restore* in the list view (route `task_restore`).
- `TaskBoardResourceAccessChecker::canManageBoardConnection()` and `BoardAccessCheckEvent::getAction()`
  (`ACTION_VIEW`, `ACTION_MANAGE_CONNECTION`).
- `ImportedTaskDto::$assigneeEmails` (every assignee e-mail), `BoardAwareTaskImportUserResolverInterface`,
  `ImportedTaskUpdater::apply(…, ?Closure $mayWrite)`, `ArchiveAwareTaskRepositoryInterface`, `TaskLinkType::Attachment`,
  `TaskChangeType::SyncConflict` / `Archived` / `Restored`, `Import\ClickUp\ClickUpTaskMapper` (shared by the ClickUp
  JSON import and the sync).
- **Task member pictures:** `Avatar\TaskMemberAvatarResolverInterface` (`urlFor()` / `urlsFor()`, keyed by
  `TaskMemberKey::of()`, size 32; default `NullTaskMemberAvatarResolver` by alias), resolved once per page after the
  access checks (board, list: the 3 chips each card shows; task page / panel: members, comment authors, history users).
  The overridable partial `manage/_task_member_avatar.html.twig` and `nowo_task_board_member_avatar_url()` draw the chips
  of cards, the list, the task members, the members dialog, comments and history (classes unchanged). URLs must be
  `https://` without user info or a same-origin path (`AvatarUrlPolicy`); a broken picture falls back to the initial
  through one capturing `error` listener in `task-board.js` (no inline handler). Without a resolver the markup is
  unchanged.
- `scripts/record-clickup-fixtures.php` / `make record-clickup-fixtures`: records the ClickUp API fixtures, redacted.

### Changed

- `symfony/http-client` is now required. `symfony/html-sanitizer`, `nowo-tech/outbound-url-guard-bundle` and
  `symfony/mercure` are suggested.
- `findByBoard()`, `findByBoardWithin()`, `countByBoard()` and the TimeTrack task list leave archived tasks out.
- The test fixtures moved from `tests/Fixtures/clickup` to `tests/Fixtures/ClickUp`.

### Fixed

- Task tags keep a WCAG AA text contrast on Tabler: the framework's `text-purple` utility (4:1 on the soft
  background) no longer overrides the bundle's tag colour (found by the new demo axe run). The new connection badge
  gets the same treatment (`--nowo-task-sync-badge-color`).
- A sync run's lock is shown as free as soon as the run ends, also on a connection already loaded in the request.

### Known unconfirmed ClickUp behaviour

The ClickUp adapter was built from the API v2 documentation; its request shapes are unconfirmed against the live API
(owner decision 2026-11-04) and validated by Beacon after deploy. The adapter is defensive on each point:

- **Order of the task pages** (`order_by=updated&reverse=true`, meant to list the oldest update first): the run does
  not depend on it — the watermark is the newest date of all pages read, and the next run's overlap window re-reads the
  edge.
- **Attachments in the list answer and their fields:** only `id` and `url` are required; `title` / `name`, `size`,
  `mimetype` and `date` are read when present, extra fields are ignored, and a task without an `attachments` list has
  no files synced (no extra call).
- **`last_page`:** used when the answer has it; otherwise paging goes on until an empty page (a short page is not
  trusted to be the last), always within the run's page caps (`max_pages_per_run`).
- **Comment paging:** the documented `start` / `start_id` of the oldest comment; it stops on a page shorter than 25,
  an empty page, a cursor that does not move, or the comment caps.

Unexpected answer shapes are logged at debug level with their keys only, never a value. The recording script
(`make record-clickup-fixtures`) stays for a later confirmation.

### Security (1.23 audit, Appendix EG)

- **EG-L1:** the run lock is no longer re-entrant: a second request into a running run (a slice of the same run too)
  gets Busy and writes nothing.
- **EG-L2:** a slice reads at most `ceil(max_tasks_per_run / 100) + 1` task pages, and a run at most
  `sync.max_pages_per_run` (new, default 1000) over all its slices; past either cap the run fails with
  `response_too_large` and its cursor is cleared. No cap is derived from the list's task count (EG-L7: ClickUp's
  `task_count` may leave out the subtasks and closed tasks the pages hold).
  The task counter carries over the slices. A page that brings no new task ends the list (`paging_stopped`; the
  watermark is then not moved, EG-I11), and ClickUp comments are paged by raw rows, at most
  `ceil(max_comments_per_task / 25) + 1` pages, stopping when the cursor does not move.
- **EG-L3:** `RemoteContentSanitizer` keeps only fenced code blocks that start at column 0 as code (CommonMark finds
  exactly these); everything else, inline code spans included (their extent depends on the block structure), is
  escaped instead of deleted: every `<`, the `(` of an unsafe or empty link or image target whatever its label looks
  like, and the `:` of every `]:` with an unsafe target (also in a list item, a quote or after a code-span label); it
  sanitizes again until the text no longer changes. A `<` inside an inline code span therefore shows a backslash. Tested by
  rendering with league/commonmark (raw HTML and unsafe links allowed): the auditor's 40 cases and a differential
  fuzz (3 000 inputs in the suite; 3 × 100 000 locally) find nothing.
- **EG-L4:** the bundle's HTTP clients are not autoconfigured, so they never get the application logger (which logs
  URLs with their query); the private-network client keeps an explicit `kernel.reset` tag.
- **EG-L5:** a GET of the connection page reads the provider's top level only (cached); the opened levels of the
  browser without script are rendered by its CSRF-protected POST, never by a redirect to a GET.
- **EG-L6:** a row resolves at most 50 assignees (keyed, each e-mail once), and unresolved assignees are listed up to
  10 then counted (file import and sync).
- **EG-I1:** the avatar URL policy refuses invalid UTF-8, Unicode separators and control / format characters, and a
  port with a leading zero (PHP and JS, shared table).
- **EG-I3:** a replaced or removed attachment leaves the host's storage after the page is flushed.
- **EG-I8:** provider responses are weighed with the import JSON budget before `json_decode()`.
- **EG-I9:** attachment host patterns must name a host of two labels at least (`*.com` is refused).
- **EG-I10:** the host's credential page link is shown only for an `https://` URL or a same-origin path.
- Documented in SECURITY: serving stored files (EG-I2), the heartbeat window (EG-I4), the actor's roles (EG-I5), the
  outbound guard defaults (EG-I6) and the progress poll (EG-I7).

## [1.22.2] - 2026-11-04

### Fixed

- **Imports keep a flat memory (audit EB-L7).** The import orchestrator writes its tasks in batches of 200 (flush,
  then they leave the entity manager) inside one database transaction, so a failure anywhere still keeps nothing. At a
  128 MB `memory_limit` 5 000 CSV rows, 5 000 Trello cards (an export without actions) and 5 000 tasks of the
  bundle's JSON now import, and a ClickUp API export of about 2 700 tasks. 1.22.1 could not import 5 000 rows at
  128 MB from any source (about 26 KB per task; its "about 40 KB per task" was measured with query logging on).
- **`import.max_json_nodes` default 1 800 000 → 4 000 000**, calibrated through the import controller on a
  production kernel: every hostile JSON shape the audits tried stays under +70 MB at 128 MB. A 5 000-task ClickUp API
  export needs `max_json_nodes: 7500000` and 256 MB, a 5 000-card Trello export with its actions
  `max_json_nodes: 4500000` (see UPGRADING); hosts with a request baseline above about 55 MB should lower it.

## [1.22.1] - 2026-11-04

Import limits: CSV/JSON caps hardened, memory-aware JSON budget

### Security

- **Bounded imports (audits DL-L6, EB).** A wide CSV, a single line of 20 MB of commas, a grid of empty cells or a
  JSON file with millions of items could exhaust the memory of the request before the 1.22 row cap was checked. Every
  limit is now checked before anything is built:
  - CSV: one pass over the raw bytes (records, quotes and leading blanks found exactly as `fgetcsv()` finds them: a
    lone `\r` is part of a cell, `\v` / `\f` before a quote open it; audit EB-L4) refuses a header or a row with more than
    `import.max_columns` (default 512) columns, more than `import.max_cells` (default 1 000 000) cells — columns ×
    rows, empty cells included —, more than `import.max_rows` rows (blank lines count) and a cell longer than
    `import.max_cell_length`, before `fgetcsv()` splits a record; each record `fgetcsv()` builds is checked again (columns, cell length)
    before it is kept;
  - JSON (ClickUp, Trello, the own format): the text is weighed before `json_decode()` against
    `import.max_json_nodes` (default 1 800 000: strings by their length, list and object tables counted at their doubled size, as PHP grows them; about 16 bytes of decoded memory per unit;
    audits EB-L5, EB-I7, EB-L6), decoded with a depth
    limit of 64, and the items (nested subtasks of the own format included) are counted against `import.max_rows` before they are
    mapped to tasks;
  - `nowo:task-board:import` refuses a file over the upload form's 20 MB before reading it.

  Measured end to end at a 128 MB `memory_limit`, every hostile JSON shape is refused or imported cleanly, and about
  1 200 realistic tasks import from any source (the import costs about 40 KB per task). See UPGRADING for the
  settings of 5 000-task imports (`memory_limit` 256 MB for CSV, 512 MB and `max_json_nodes: 7500000` for JSON).

  The audit's memory PoCs (files just under 20 MB) are regression tests that run with `memory_limit=128M`.
- **Import help link:** a `help_link` URL with white space, a control character or a backslash renders `#` (browsers
  drop tabs and line breaks, so `/\t/evil.test` would become `//evil.test`).

### Added

- **Host help under the import source select:** an empty `import_help` block on the board import page and the
  Import subtasks dialog, and an optional escaped link `{url, label}` in both (the `help_link` include parameter or the
  Twig global `nowo_task_board_import_help_link`), so a host adds "Format and examples" without copying the templates.
  See [USAGE](USAGE.md#import-tasks-from-clickup-jira-or-trello).

### Changed

- Import limit errors (`max_rows`, `max_cell_length`, `max_columns`, `max_cells`, `max_json_nodes`) are now shown in the user's language:
  new keys `task_board.import.error.*` in the 7 locales. The English text and the console output are unchanged.
  `TaskImportResult` gained `errorTranslations` (the translation of an error, by its index in `errors`), and the
  parser throws `Nowo\TaskBoardBundle\Exception\ImportLimitExceededException` (an `InvalidArgumentException`).
- JSON import errors read `Invalid ClickUp JSON: <reason>`, `Invalid Trello JSON: <reason>` and
  `The file is not valid JSON: <reason>`; a valid document of the wrong kind (a number, a string) says what is
  expected.

## [1.22.0] - 2026-11-03

Idempotent import from every source

Idempotent task import from every source. See [UPGRADING](UPGRADING.md#unreleased) — **schema change**.

### Added

- Every import (ClickUp CSV / JSON, Jira CSV, Trello JSON, the bundle's CSV / JSON) is an idempotent upsert: rows are
  matched on (import scope, source id) stored on the task link (`task_board_task_links.import_source`, new, with index
  `idx_task_board_task_links_import`) and update their task; the same file twice is a no-op. The source wins for every
  field it has a value for, empty fields keep the application's value (`ImportedTaskUpdater`).
- Rows without an id are matched by a deterministic fingerprint (scope, parent, normalized title, creation date), with
  a warning; a fingerprint already imported into another board of the tenant is skipped like an id.
- A new task without a start date starts on the source's creation date (ClickUp `Date Created`, Jira `Created`); on
  create only.
- Cross-board rule: a source id already imported into another board of the tenant is skipped with a warning
  (`TaskImportLinkLookupInterface`, `DoctrineTaskImportLinkLookup`).
- `TaskImportResult::$updated` / `$unchanged` (+ withers); the flash messages, the command and the import log report
  created / updated / unchanged / skipped.
- ClickUp CSV: `Start Date` (Gantt), `Date Created`, `Dependencies` / `Waiting On` / `Blocking`; ClickUp JSON:
  `start_date`, `date_created`, `dependencies`; Jira: start date, `Created`, "Blocks" issue links; Trello: `start`.
  Dependencies resolve within the file and against tasks imported before.
- Assignees given by name (ClickUp, Jira, Trello members, own format) resolve through `assignee_provider` when exactly
  one assignable user has that display name (`ImportAssigneeResolver`); otherwise one warning per name.
- `ImportFieldMapper::parseDate()` (millisecond / second timestamps, ISO, day-first and month-first numeric dates, Jira
  and ClickUp text dates), `parseNames()`, `parseIdList()`, `mapDependencies()`; `Task::setParent()`;
  `TaskImportSource::provider()`, `scope()`, `hasGlobalIds()`, `fromLegacyLabel()`.

### Changed

- Only links an import wrote (`import_source`) are matched; links from before 1.22 are not (one-off backfill SQL in
  UPGRADING), and the link form can no longer change the external id of an import link (audit DL-L2).
- A re-import moves a task under its source parent row when that changes (never under its own descendant); a row
  without a parent keeps its task where it is.
- An existing dependency met again on re-import is silently kept (it was a "duplicate or cycle" warning); a refused
  one says why.
- Dates without a time are midnight instead of the import time; 10-digit numbers are seconds timestamps.
- CSV parsing drops a UTF-8 BOM (the first header was lost), keeps quoted multi-line cells, and joins repeated headers.
- Jira `Time Spent` is no longer read as an estimate. The import form's help and the source descriptions mention the
  new columns (7 locales).
- The import form no longer renders the **Skip tasks that were already imported** checkbox.

### Security (1.22 audit, Appendix DL)

- An import only updates, moves, re-assigns or links tasks the importer may edit (`canEditTask`, so
  `TASK_ACCESS_CHECK` / `markReadOnly()` apply); other matched rows are skipped and counted, never echoed (DL-M2).
- **Import subtasks** matches only the tasks earlier imports put under that same task (`<provider>@<task id>` for every
  source): the rights on one task no longer reach the rest of the board (DL-M1).
- Cross-board and read-only warnings give counts only; an unknown and a non-assignable e-mail read the same, and
  e-mails respect `assignee_provider::canBeAssigned()` (DL-L1, DL-L3).
- `import.max_rows` (5000) and `import.max_cell_length` (65536), linear de-duplication, iterative parent ordering, an
  exact ancestor check on moves, and dates bounded to 1970-2200 without relative input (DL-L4, DL-L5, DL-I2).

### Deprecated

- `TaskImportOptions::$skipExisting`, `TaskImportFormData::$skipExisting` and `nowo:task-board:import --force`: ignored
  since every import is an upsert.

## [1.21.0] - 2026-11-03

Bounded board pages, injected clock and logger, repository hygiene. See [UPGRADING](UPGRADING.md#to-1210).

### Added

- `board.max_tasks` (default **500**, REQ-PERF-001): the board, list, Gantt and task pages load at most that many tasks
  per board (the first cards of every column) with their members and users in one extra query, and say "Showing N of
  M tasks" (`manage/_task_window_notice.html.twig`, Twig variable `taskWindow`) when a board has more.
- `Repository\BoundedTaskRepositoryInterface` (implemented by the Doctrine task repository): `findByBoardWithin()`,
  `countByBoard()` and `findForDetail()` — the task page and panel fetch the task's relations in a fixed number of
  queries instead of one query per member / history entry.
- REQ-OBS-001: the manage controller logs every successful write (`info`, action + object ids) and every refused CSRF
  token (`warning`); `TaskImportOrchestrator` logs the start, result and failure of every import. No user data, text,
  file names or tokens are logged (docs/CONFIGURATION.md, Logging).
- REQ-DI-001: `TaskGanttBuilder` and the manage controller take a `Psr\Clock\ClockInterface` (default `NativeClock`).
- Demo: a PHPUnit kernel test (routes imported, bundle templates compile); `release-check` runs `update-bundle`, the
  demo tests and the healthcheck (REQ-DEMO-007).
- Root `make assets` (pnpm build) and `make test-ts` prints the global TS % (REQ-MAKE-001, REQ-TEST-009);
  `validate-translations` checks the key parity of the 7 locales (REQ-MAKE-004).
- `.cursor/` versioned: rules pack, `mcp.json` (Engram) and the Spec Kit skills (REQ-IDE-001/003/004, REQ-DOCS-008,
  REQ-GIT-001, REQ-SPECKIT-001).

### Fixed

- Adding a member crashed (500) when the host user class keeps `email` / `username` in a private property:
  `TaskMemberAssigner` now reads the getter (or a public property) for the history label.
- A submission without (or with an empty) board name, column name, column set name, task title, link URL, task
  priority or link type was a 500 (TypeError on the form DTO); it is now a validation error, or the default
  priority / link type.
- The import form's file type check needs `symfony/mime`, which is now a requirement (it was only installed
  transitively).

### Tests

- REQ-TEST-003: no more coverage exclusions for `src/Controller`, `src/Repository`, `src/Doctrine` and `src/Form`
  (100%, 4831/4831). New `functional` suite: `FunctionalKernel` (SQLite in memory, or `TASK_BOARD_TEST_DATABASE_URL`)
  renders every manage page, drives the writes over HTTP and runs every Doctrine repository query; the CI coverage
  job enforces the 100% gate and a `mysql` job runs the functional suite on MySQL 8.4.

### Changed

- Composer: `psr/clock`, `psr/log` and `symfony/clock` are explicit requirements (already installed through
  FrameworkBundle); `composer test` runs with `memory_limit=512M`.
- The demo web port is published on `127.0.0.1` only.
- `ImportFieldMapper` builds dates from Unix timestamps without reading the current time.
- Spec Kit baseline: inventory of all 262 production files of `src/` and the requirements of releases 1.10–1.21.
- docs: DEMO-FRANKENPHP (dev / prod start, troubleshooting), the REQ-SF-004 route loader exemption, query budget and
  logging (CONFIGURATION), logging and personal data (SECURITY), README coverage figures.

## [1.20.1] - 2026-10-30

Every manage form is a FormKit Type (REQ-TWIG-005 rule 11). See [UPGRADING](UPGRADING.md#to-1201).

### Changed

- **FormKit Types**: `TaskPriorityFormType`, `CsrfActionType`, `TaskTimeEntryFormType`, `TaskDependencyFormType`,
  `TaskCommentFormType` and `TaskListFilterType` carry `#[FormKitConfig('task_board')]` + `FormOptionsTrait` like the
  other manage forms, so every page form of the bundle is on the `nowo_form_kit.profiles.task_board` profile. Their
  fields keep their explicit options: same form names, field names, ids, classes and Stimulus attributes.
- **Docs**: CONFIGURATION documents the `task_board` FormKit profile and how a host overrides it.

## [1.20.0] - 2026-10-30

### Added

- **Previous / next task** on the task page (`manage/_task_navigation.html.twig`, block `nowo_task_navigation`): in the
  board order (columns left to right, each column's cards top to bottom, so the end of a column goes on to the next
  one; top-level cards only with `board.top_level_only`) with the position (*3/14 · In progress*); `?from=list` follows
  the list's order instead (the list's title links carry it) and every step keeps it. A subtask also steps through its
  parent's subtasks (*Subtask 2/5*, with a link back up to the parent); a task with subtasks offers *First subtask*.
  The ends render as disabled steps. Alt+← / Alt+→ (outside a multi-line text) and K / J (outside any field) step; the
  `nowo-task-board-task-nav` controller asks before leaving unsaved edits of the task form.
- The task **panel** shows the subtask steps only, their links carrying `data-task-panel-url` (a drawer opens them in
  place; the host's drawer walks its own view). Subtask titles in the panel's tree carry it too.
- `Nowo\TaskBoardBundle\Support\TaskNavigator`, `Dto\TaskNavigation`, `Dto\TaskPosition`; view variable
  `taskNavigation` on the task page and panel.
- Board cards carry `data-title` (the task title alone, for a drawer's heading and accessible name) and
  `data-column-name`; list rows and Gantt bars too.
- The **estimate is a duration**: the field shows *24 h*, *1 h 30 min* and reads *90* (minutes, as before), *45 min*,
  *2 h*, *1.5h*, *1h30*… (`Form\DataTransformer\MinutesToDurationTransformer`); anything else is a form error. The
  model still holds minutes.

### Changed

- The task attributes are a **stacked list**, one field per row (People, Dates, Time tracking, Tags, Colour), the label
  in a narrow column: start and due date share one row (side by side, wrapping on a phone), the people chips are
  followed by their add button, tags and colours take the row's width.
- Beside the time spent, the remaining time is worded — *24 h left* (neutral) or *Over by 2 h* (danger colour) — with
  the signed deviation in the tooltip, instead of a green *−24 h (−100 %)*.
- Board cards show the estimate as a duration (*24 h*, not *1440m*).
- Subtasks: the title, its counter, a themed progress bar and the fold toggle (an icon button) sit together in the
  header; each row has the title on the left and the column and tags as badges in a right-hand column (the bundle's
  own `.nowo-task-badge` / `.nowo-task-tag` pills, sentence case, no host `badge` classes needed).
- Colour swatches stay round: the picked one gets a ring and a check (it no longer grows into a square).
- Section headings read alike: *Description* is sentence case like *Subtasks* and *Time tracking*.

## [1.19.1] - 2026-10-30

### Fixed

- Task page: the history card's activity filter, stream and comment box touched the card's edges; they keep its
  inner padding now.

## [1.19.0] - 2026-10-30

### Added

- **Host text renderer** `Nowo\TaskBoardBundle\Text\TaskTextRendererInterface` (`render(string $text): string`, safe
  HTML): comment bodies and plain-text descriptions go through it. The default `PlainTaskTextRenderer` keeps them plain
  (escaped, line breaks); alias the interface to render Markdown or your own markup. @mention chips survive any renderer.
- A plain-text description (no rich editor) is **shown rendered** on the task page and panel; editors open the field
  under it with *Edit description* (readers only see the text). Twig function `nowo_task_board_text(text)`.

### Changed

- `TaskBoardTwigExtension::commentBody()` takes an optional renderer (default plain: same output as before).

## [1.18.1] - 2026-10-30

### Changed

- Compact task attributes (task page and panel): rows at the height of their fields (no 2.75rem minimum), compact
  inputs and selects, one line above and one below the grid (the last row draws none of its own), less padding around
  it and between the detail sections.

## [1.18.0] - 2026-10-30

### Added

- **Import subtasks into a task** (route `task_import`, POST, editors only): the task page and panel offer *Import
  subtasks*; the file's rows without a parent become subtasks of the task, the others hang from their parent row, and
  their Gantt relations are created. `TaskImportOrchestrator::import()` takes an optional `parentTask`.
- **The bundle's own import format**, `taskboard_csv` / `taskboard_json` ([docs/import/taskboard.md](import/taskboard.md)):
  `id`, `parent` (or nested `subtasks` in JSON), `title`, `description`, `status`, `priority`, `assignee`, `start`,
  `due`, `estimate`, `tags` and `depends_on` (Gantt relations, `ID` or `ID:type`). Relations to rows outside the file,
  duplicates and cycles are skipped with a warning; `TaskImportResult::$dependenciesCreated` counts the rest.
  `ImportedTaskDto` gains `startAt` and `dependsOn`.
- **Import help modal** (`manage/_import_help.html.twig`) on the import page and in *Import subtasks*: what each format
  imports (ClickUp, Jira, Trello, the own format), the own format's columns and examples (7 locales).

## [1.17.1] - 2026-10-30

### Fixed

- 1.17.0 bound the two new template arguments (`$filtersCollapse`, `$filtersFormClass`) to the route loader instead of
  the Twig extension: the container did not compile ("has no argument named $filtersCollapse"). An integration test now
  resolves the named arguments of every bundle service.

## [1.17.0] - 2026-10-30

### Added

- `templates.filters_collapse` (Twig global `nowo_task_board_filters_collapse`): a host partial that folds the list
  view filters, e.g. UiKit's `partials/_filters_collapse.html.twig` (corner tab on the right, "N active filters" while
  folded) or the host's wrapper of it, so the list folds like the host's other filter cards. It is included as the
  first child of the filter form with `key` / `fold_key` (`nowo-task-board-list-<board id>`) and `form` /
  `filter_form`. Null (default) keeps the bundle's own "Filters" toggle.
- `templates.filters_form_class` (Twig global `nowo_task_board_filters_form_class`): extra classes on the list view
  filter form (the host's filter card, e.g. `issue-filters panel`).

## [1.16.1] - 2026-10-29

Fixes from a host UX audit (phone layouts, contrast, tap targets). No schema change, no API change.

### Fixed

- **Gantt**: the grid is as wide as its timeline (`width: max-content`), so the sticky title column stays in view once
  the chart opens on today (it only measured the visible width and scrolled away). A completed task's title cell
  loses its `opacity: 0.75` — the bars no longer show through the sticky cell; the title is already dimmed.
- **List filters**: the label rules (`.nowo-task-board-list-filters label`, the checkbox label `display: inline`) are
  wrapped in `:where()` (no specificity), so a host form theme's checkbox label keeps its box beside its text.
- **Task detail**: the attributes stack (label above value) when the attribute grid is narrower than 30rem — a
  container query (`container: nowo-task-attrs`), so a drawer on a phone no longer lets the estimate input overflow.
  A deviation duration ("0 min") stays on one line.
- **List groups**: the column name reads in the text colour on a lightly tinted chip with a column-colour dot
  (WCAG AA whatever the column colour; light colours as text fell to 3.3:1).
- **Tap targets on phones** (≤ 640px): column edit button, a tag's remove button in the task detail and the dialog
  close button are at least 32×32px; dialog footer buttons are at least 32px high everywhere.
- **People dialog**: the person picker shows the person's name with the e-mail after it ("Ada Lovelace
  (ada@example.com)", `UserLabel::option()`; the `user_choice_label` option now defaults to `null` = that label, a
  property path or callable still overrides it), and Close / Add member share the dialog footer like the other
  dialogs (the submit button names the add form with `form="nowo-task-members-add-<task id>"`).

## [1.16.0] - 2026-10-29

Task comments with @mentions (ClickUp-like activity), and titles / labels cut to their column at the service level.
**Schema change**: one new table (see UPGRADING).

### Added

- **Comments** (`TaskComment`, table `task_board_task_comments`: task, author, plain-text body with line breaks,
  created / edited / deleted dates, the mentions): a comment box closes the activity stream of the task detail and
  panel; comments are interleaved with the history in time order, with a **All activity / Comments** toggle.
  Authors edit their comments in place; the author or an editor of the task deletes one (soft delete: "Comment
  deleted" keeps its place). Routes `task_comment`, `task_comment_edit`, `task_comment_delete` (CSRF, length 5000,
  `TASK_ACCESS_CHECK`); the authors are fetched with the comments (`TaskCommentRepositoryInterface::findByTask()`).
- **Readers may comment**: `nowo_task_board.comments.readers_can_comment` (default **true**, like ClickUp guests with
  comment rights): someone who may read a task but not edit it (a read-only board) still comments; `false` keeps
  comments to editors.
- **@mentions**: typing `@` in a comment lists the people who can read the task (↑ ↓, Enter / Tab, Escape;
  `role="combobox"` with `aria-activedescendant`, the `nowo-task-board-mention` controller). The mentions are stored
  structured (ids and names of valid candidates still named in the text; anything else stays plain text), shown as
  chips, and a comment that mentions the viewer is highlighted. Who can be mentioned comes from
  `TaskMentionCandidatesResolverInterface` (`comments.mention_resolver`; default: the board's assignable users, else
  its creator and task members).
- **Events** after flush: `TaskBoardEvents::TASK_COMMENT` (`TaskCommentEvent`, created / edited) and
  `TASK_MENTION` (`TaskMentionEvent`: the task, the comment and the people mentioned — on an edit only the ones it
  adds; never the author).
- **Counts**: the comment count on the board cards and in the list rows (`commentCounts`, one query per page).
- Tokens `--nowo-task-mention-bg`, `--nowo-task-mention-ink`, `--nowo-task-mention-me`; Twig function
  `nowo_task_board_comment_body(comment, viewerId)`.

### Fixed

- A label or a title longer than its column given by code (`TaskLinkAttacher::attachObject()`,
  `TaskLink::forHostObject()`, `new TaskLink()`, `new Task()` / `setTitle()`, board and column names) was a
  "Data too long" 500: the entities cut them to the column (`Support\Text::cut()`).

## [1.15.0] - 2026-10-29

Dependencies edited in the task detail, time tracking with the deviation, list time columns, sorting and folding
filters, Gantt scales and week start, a task start date. **Schema change**: one nullable column (see UPGRADING).

### Added

- **Dependencies**: *Add dependency* in the task detail and panel (a native dialog with the relation — blocks,
  blocked by, related to, duplicates — and a searchable list of the board's other tasks), both directions listed with
  a remove button. `TaskDependencyManager` refuses the task itself, another board, duplicates and cycles of "blocks"
  links with a flash message; the changes are recorded in the activity (`TaskChangeType::DependencyAdded` /
  `DependencyRemoved`). Routes `task_dependency`, `task_dependency_remove`; `TaskDependencyFormType`,
  `TaskDependencyType::relation()`, `Task::addOutgoingDependency()` / `removeDependency()`.
- **Time tracking and deviation**: a *Time tracking* section with the estimate, the time spent, the difference in time
  and % coloured on track / over / under (`Support\TaskDeviation`), the subtasks' sum beside the task's own, the
  manual time entries and *Log time* (minutes, day, note; `TaskTimeLogger`, `TaskTimeEntryFormType`, routes
  `task_time`, `task_time_remove`, `TaskChangeType::TimeLogged` / `TimeRemoved`). Twig filter
  `nowo_task_board_duration` ("1 h 30 min") and function `nowo_task_board_deviation(task)`.
- **List**: optional Estimate, Spent and Deviation columns (*Show time*, remembered per board) with the totals of the
  shown rows, and an *Over estimate* filter.
- **Gantt scales**: Hours, Days, Weeks and Months (`?scale=`, remembered per board), each between a minimum and a
  maximum number of columns — a longer plan is clamped to a window around now and the chart says so. The bars show the
  time spent against the estimate (fill and over-run marker) and the numbers in their tooltip. `GanttScale`,
  `TaskGanttSlot`, `TaskGanttTimeline::$slots` / `$scale` / `$weekStart` / `$clamped` / `$todayIndex`, more
  `TaskGanttItem` fields.
- **Week start**: `nowo_task_board.gantt.week_start` (monday | sunday) and `gantt.week_start_resolver`, a
  `WeekStartResolverInterface` service the host answers per request (e.g. a user preference).
- **Start date**: `Task::$startAt` (column `task_board_tasks.start_at`, nullable), edited next to the due date in the
  task detail and the *Add task* dialog (a start after the due date is a form error); the Gantt starts the bar there
  (`Task::getPlannedStart()`: the start date, else the creation), in every scale. Recorded as
  `TaskChangeType::StartDate`; `TaskUpdatedEvent` lists `startAt`.
- **Parent path**: a subtask's detail and panel open with its parents ("Epic › Story › this task"), Twig function
  `nowo_task_board_ancestors(task)`.
- **List sorting**: a *Sort* select (title, priority, due date, column; board order by default) orders the rows of
  every group.
- **Tall board columns** may scroll inside themselves: tokens `--nowo-task-column-max-height` and
  `--nowo-task-column-overflow` (defaults none / visible).
- Stimulus controllers `nowo-task-board-option-filter` and `nowo-task-board-filter-collapse`; tokens
  `--nowo-task-gantt-spent`, `--nowo-task-overrun`, `--nowo-task-on-track`, `--nowo-task-under`.

### Fixed

- A task title over 255 characters gave a 500 (MySQL "Data too long"): the title, the board name and slug, the column
  name and the link fields have a `Length` constraint and a `maxlength`; a refused inline task says why in a flash.
- The task detail listed only the outgoing dependencies: the incoming ones ("blocked by", "duplicated by") show too.

### Changed

- **List filters** fold behind a *Filters* toggle (disclosure chevron, `aria-expanded`, state per board in
  localStorage, open while a filter is active).
- **Collapsibles** of the task detail and panel (Documentation, Activity, subtask children) use the platform
  disclosure toggle (UiKit `_disclosure_icon` with its morph icon, `_disclosure.html.twig`) instead of the native
  marker.
- The task detail's time spent reads as a duration ("2 h 5 min") with the deviation beside it.
- `TaskGanttBuilder::build()` takes the scale, the week start and the current time (all optional; the days scale is
  the default and keeps the 1.13 range rules); `TaskGanttItem` indexes are columns of the scale.

## [1.14.1] - 2026-10-29

### Fixed

- **New board without a slug**: submitting the board form with the optional *Slug* empty gave a 500 (`null` into the
  string slug); the empty field now submits `''` and the slug is derived from the name, as documented.
- **Task detail accessibility**: the due date, estimate, tags and description fields (drawn without a visible label
  next to their row title) now carry an `aria-label`, so screen readers name them (axe rule *label*).

## [1.14.0] - 2026-10-28

Task colour and the last Bootstrap modals as native dialogs. **Schema change**: one nullable column (see UPGRADING).

### Added

- **Task colour**: `Task::$color` (`#rrggbb` or null, column `task_board_tasks.color`), chosen in the task detail
  ("Colour" row) and in the *Add task* dialog with the column dialogs' palette, a custom colour and *No colour*. The
  Gantt bar of a coloured task takes its colour (border and a tinted background, `--nowo-task-bar-color`); without one
  the priority colours stay. Board cards show it on their left edge (`nowo-task-card--colored`). A change is recorded
  in the activity (`TaskChangeType::Color`, shown as swatches) and listed as `color` in `TaskUpdatedEvent`.
- `TaskFormData::$color`, `TaskFormType` fields `color` (hidden, `#rrggbb` only) and `customColor` (unmapped
  `ColorType`) on the full form; `TaskGanttItem::$color`.
- `_colour_picker.html.twig`: the palette partial shared by the column dialogs and the task colour; the
  `nowo-task-board-picker` controller gains an optional `custom` target (a colour input beside a hidden field).

### Changed

- **Add task**, **Manage people**, **Change priority** and **Add / edit link** are native `<dialog>` elements styled by
  `task-board.css` (top layer, Escape and the focus trap from the browser, the `--nowo-task-overlay` backdrop), without
  Bootstrap layout utilities. Their Stimulus controllers share one helper (`modal-toggle.ts`) and keep the legacy
  `.modal` branch for template overrides.
- **Manage people**: the members as a list (avatar initial, name, role, remove button on one line) and the add form
  as one row (person, role, *Add member*); one column on phones.
- **Change priority**: the picked option is highlighted at once.

### Fixed

- The add task dialog's Escape handler was not bound (a method instead of an arrow function) and could not be removed.
- Activity avatars showed a blank initial (the member label's leading whitespace).

## [1.13.1] - 2026-10-28

### Changed

- **List filters** read as one filter bar in a panel: the fields show placeholders ("Search tasks…", "Any priority",
  "Any column") and keep their labels for screen readers; the priorities are translated.
- The native dialogs' backdrop reads `--nowo-task-overlay` / `--nowo-task-overlay-blur`, so a host gives them the same
  backdrop as its own modals.

### Fixed

- The list filter form no longer uses an inline `onsubmit` handler (blocked by a strict CSP): the list filter
  controller stops the submit.

## [1.13.0] - 2026-10-28

Column editor, dialogs and Gantt on the host-neutral look of 1.12. No schema change.

### Added

- **Column editor** (add / edit column): a colour palette with a custom colour and the icons as a grid
  (`_column_fields.html.twig`, `nowo-task-board-picker` controller over the real form fields).
- **List groups fold** with UiKit's `collapse-panel` peer and the `_disclosure_icon` chevron (state per board and
  column in localStorage); without the peer registered they stay open.
- **Gantt**: at least three weeks drawn (`TaskGanttBuilder::MIN_RANGE_DAYS`), localised weekday initials and month
  names, one-line titles with the status, the task title beside its bar, a toolbar with the legend, and the chart opens
  scrolled to today.

### Changed

- The add / edit column dialogs are native `<dialog>` elements styled by `task-board.css` (top layer, Escape and the
  focus trap from the browser); the column-set dialogs get the same styles, so a host CSS reset no longer misplaces
  them. The legacy `.modal` markup still works with the controllers.
- Board toolbar in one quiet row (hint and column-set buttons), card titles at reading size (three lines at most), a
  neutral status pill for columns without a colour.

## [1.12.0] - 2026-10-28

ClickUp-like views on a host-neutral look (see [USAGE](USAGE.md#look-and-feel-views-theming-and-icons-since-112)).
No schema change.

### Added

- **Design tokens** `--nowo-task-*` (surface, border, ink, muted, accent, radius, success / danger / warning / info /
  purple and their soft variants): every colour of `task-board.css` reads them first, then the Tabler variables, so a
  host themes the board, list, Gantt, task page and panel without overriding rules.
- **Inline "+ New task"** at the foot of every board column and list group (`inlineTaskForms`, `task_create?inline=1`
  with the compact form, back to `_target_path`).
- **Task detail**: status pill in the column's colour, title edited in place, one attribute grid (people, due date,
  time, tags), subtasks as a checklist with an inline *Add subtask*, sections for links, dependencies, documentation
  and the activity stream (now last).
- **Board cards**: priority flag (not repeated for *normal*), due date (late dates highlighted), assignee avatars.
- **List**: grouped by column (colour, icon, count, collapsible), people and priority columns.
- Member names prefer `displayName` / `fullName` over the e-mail.

### Changed

- Icons go through the UiKit icon set (`components/_icon.html.twig`): no Tabler webfont is required; `ux_icon` hosts
  import the icons listed in USAGE.
- The detail, card, list, links, subtasks and activity templates lay out with the bundle's own classes instead of CSS
  framework utilities (`d-flex`, `row` / `col`, spacing, `card`, `list-group`); hidden parts use the `hidden`
  attribute instead of `d-none`.

### Fixed

- The task page under a strict CSP: the link removal confirmation and the external-link button no longer use inline
  event handlers (and no link sits inside a button any more).
- Hosts without Bootstrap utilities no longer see the hidden column / priority selects and empty icon boxes.

## [1.11.1] - 2026-10-28

### Fixed

- **A board without columns** (all its columns deleted, or created empty by a host): the board page and the task page
  answered 500 — the templates rendered the task form's column field, which `TaskFormType` only adds when the board has
  columns.

## [1.11.0] - 2026-10-28

Columns, column sets and a task panel for side drawers (spec 171 block E of Symfony Beacon). All opt-in or backward
compatible. **Schema change:** a nullable column on the board columns and a new table `task_board_column_sets`. See
[UPGRADING](UPGRADING.md#to-1110).

### Added

- **Column icon:** `BoardColumn::$icon` (`getIcon()` / `setIcon()`, e.g. `tabler:bug`), `BoardColumnFormData::$icon`,
  `BoardColumnFormType` option `icon_choices`, config `board.column_icons` (30 curated Tabler icons by default,
  `Configuration::DEFAULT_COLUMN_ICONS`; `[]` hides the field) and `board.default_columns[].icon`. The column header
  renders it through `manage/_column_icon.html.twig` → UiKit `components/_icon` (`ux_icon()` with `icon_set: ux_icon`).
- **Delete a column:** route `column_delete` (POST, CSRF `task_board_column_delete`), `BoardColumnManager::delete()`
  (tasks move to the end of the first remaining column, completed / reopened as that column is or is not the last
  one; the last column of a board is kept), `TaskBoard::removeColumn()`, a delete button in the edit column dialog.
- **Column sets:** entity `ColumnSet` (name, `createdBy`, `createdAt`, `scopeKey`, ordered `items` `{name, color,
  icon}`; `ColumnSet::fromBoard()`), `ColumnSetRepositoryInterface` / `DoctrineOrmColumnSetRepository`,
  `ColumnSetManager` (`available()`, `find()`, `saveFromBoard()`, `applyToBoard()`, `delete()`), routes
  `column_set_create`, `column_set_apply`, `column_set_delete`, forms `ColumnSetFormType` / `ColumnSetApplyFormType`,
  the board dialogs **Save columns as set** / **Add columns from set** (`_column_sets_dialogs.html.twig`) and the
  optional set of a new board (`TaskBoardFormData::$columnSetId`, `TaskBoardFormType` option `column_set_choices`,
  `TaskBoardCreator::create(..., ?ColumnSet $columnSet)`).
- **Hooks:** `TaskBoardEvents::COLUMN_SET_QUERY` (`ColumnSetQueryEvent`: scope of the listed and saved sets, default
  the board's tenant key; `setScopeKey()`, `overrideList()`), `TaskBoardEvents::COLUMN_SET_ACCESS_CHECK`
  (`ColumnSetAccessCheckEvent`: who may delete a set, default its creator or a `security.manage_roles` role) and
  `TaskBoardResourceAccessChecker::canDeleteColumnSet()`; `BoardListQueryEvent::getTenantKey()` (the tenant of the
  index being listed).
- **Task panel:** route `task_panel` (GET `…/task/{taskId}/panel`) and template `templates.task_panel`
  (`manage/task_panel.html.twig`, no layout): the task page's blocks for side drawers. Its forms post to the usual
  routes with `_target_path` and come back to it (local paths only); a write sent with fetch (`X-Requested-With:
  XMLHttpRequest` or `Turbo-Frame`) answers the refreshed panel (422 for an invalid edit), and so does the task page.
  Board cards, list rows and Gantt bars carry `data-task-panel-url`.
- `nowo-task-board-dialog` Stimulus controller (native `<dialog>`), `data-nowo-task-vars` (CSS custom properties set
  by `task-board.js`), translations (7 locales) for the new controls and flashes.

### Changed

- **No inline `style=""` in the templates** (column colour, column dots, Gantt grid / bars / depth, subtask progress):
  CSS custom properties from `data-nowo-task-vars` and a native `<progress>`; more semantic `nowo-task-*` classes,
  empty states (column without tasks, no column sets), `scope="col"` on the list headers, labelled column sections.
- `manage/task.html.twig` takes its blocks from `manage/_task_blocks.html.twig` (`{% use %}`), shared with the panel;
  the edit form posts to an explicit `task` route URL. The task write actions return `Response` (a redirect, or the
  panel for a fetch) instead of `RedirectResponse`.
- The add / edit column and add task dialogs are only rendered for board editors.
- `TaskBoardManageController` takes the optional trailing arguments `$columnSetManager` and `$columnIcons`;
  `TaskBoardResourceAccessChecker::filterBoards()` takes an optional tenant key.

## [1.10.1] - 2026-10-28

### Fixed

- **Task page with an assignee provider** (`assignee_provider`): it answered 500 — `TaskMemberFormType` set the allowed
  types of `user_choices` before declaring the option ("The option user_choices does not exist").
- **Add a subtask** (`POST …/task/{taskId}/subtask`): it answered 500 — the handler rebuilt the full task form while the
  page posts the compact one (title and the hidden column), so the priority was missing.

## [1.10.0] - 2026-10-28

Host integration for multi-tenant apps (all opt-in; without the new options the bundle behaves as in 1.9). **Schema
change:** two nullable columns on the boards and two on the task links. See [UPGRADING](UPGRADING.md#to-1100).

### Added

- **Boards per tenant (`tenancy`):** `TaskBoard::$tenantKey` (nullable, indexed), `TaskBoardRepositoryInterface::findActiveByTenant()` / `findOneByTenant()`, `tenancy.enabled`, `tenancy.tenant_paths` (`path`, `name_prefix`, `slug_prefix`, `slug_requirement`: every manage route copied as `<name_prefix><route>` under the host's own URL, e.g. `/projects/{tenantSlug}/tasks`), `tenancy.single_board` (the tenant index opens its board, created on the first visit) and `tenancy.resolver` (`TaskBoardTenantResolverInterface` → `TaskBoardTenant`; default: the slug is the tenant). `TenantPathUrlGenerator` decorates the router (only with tenancy on) so `nowo_task_board_*` links go to the tenant copy and reuse the `{tenantSlug}` of the current tenant page; `TenantPaths::bundleRoute()` maps a copy back. A board or task of another tenant answers 404.
- `board.default_columns` (columns of a new board) and `board.top_level_only` (Kanban shows top-level tasks with a subtask counter).
- **Host object links:** `TaskLinkType::HostObject`, `TaskLink::$objectType` / `$objectId`, `TaskLink::forHostObject()`, `TaskLinkAttacher::attachObject()` / `detachObject()`, `TaskRepositoryInterface::findByHostObject()`, and `TaskObjectLinkResolverInterface` (`supports`, `label`, `url`, `badge` → `TaskObjectBadge`; autoconfigured, tag `nowo_task_board.object_link_resolver`) rendered on the task page and through the Twig functions `nowo_task_board_link_label()` / `_url()` / `_badge()`.
- **Assignee provider:** `assignee_provider` (`TaskAssigneeProviderInterface::assignableUsers()` / `canBeAssigned()`) limits the member picker (`TaskMemberFormType` option `user_choices`) and `TaskMemberAssigner::assign()` (`UnassignableUserException`, flash `task_board.flash.member_not_assignable`).
- **Events after writes** (`TaskBoardEvents::TASK_CREATED`, `TASK_UPDATED` with the changed field names, `TASK_MOVED` with the from / to column, `TASK_COMPLETED`, `TASK_REOPENED`, `TASK_MEMBER_ADDED`), dispatched by `TaskManager` and `TaskMemberAssigner` after the flush.
- **Templates:** blocks per region (`nowo_task_board_toolbar`, `nowo_task_board_columns`, `nowo_task_board_column`, `nowo_task_board_list`, `nowo_task_panel`, `nowo_task_toolbar`, `nowo_task_subtasks`, `nowo_task_relations`), partials `_board_column`, `_task_card` (subtask done / total) and `_subtask_tree` (recursive, any depth, done / total per node, `<details>` expand / collapse), semantic `nowo-task-*` classes; `TaskTree` (subtree and progress from the board's tasks in one query), `SubtaskProgress` and the Twig function `nowo_task_board_subtask_progress()`.
- Translations (7 locales): `task_board.link.host_object`, `task_board.flash.member_not_assignable`, `task_board.board.subtasks_count`.

### Changed

- The task page counts subtasks at any depth (done / total of the whole subtree) and renders the nested levels through `_subtask_tree.html.twig`; the task, board and list pages receive `taskTree`.
- The link form no longer offers a link type for host objects (`TaskLinkType::userChoices()`).
- `TaskManager`, `TaskMemberAssigner`, `TaskBoardCreator`, `TaskBoardTwigExtension` and `TaskBoardManageController` take new optional trailing constructor arguments (event dispatcher, assignee provider, default columns, link resolver, tenant context, `top_level_only`).

### Security

- **Board writes need edit access, not view access.** Adding, renaming or reordering columns, creating tasks and importing (`createColumn`, `updateColumn`, `reorderColumns`, `createTask`, `importBoard`) used to check only `canViewBoard()`, so a user granted read access through `BOARD_ACCESS_CHECK` could still change the board. They now require the new `TaskBoardResourceAccessChecker::canEditBoard()` (view access that no listener marked read-only) and answer 403 otherwise. A listener marks read-only access with the new `BoardAccessCheckEvent::markReadOnly()` / `isReadOnly()`. The tasks of a read-only board are read-only too (`canEditTask()`), participants included, unless a `TASK_ACCESS_CHECK` listener grants the task explicitly. The board and task pages receive `canEditBoard` / `canEditTask` and hide the write controls (import, add / edit column, add task, save, add subtask) for read-only users.
- **No `|raw` in the page header.** `manage/_page_header.html.twig` printed `headerActions` with `|raw` (an HTML string built from `path()` and translations). `headerActions` is now a list of `{href, label, icon, class}` rendered with auto-escaping; a string from an older override is printed escaped.

## [1.9.0] - 2026-10-26

Forms in the bundle views are Symfony Form Types rendered with form_start / child loop / form_end, no raw form controls (REQ-TWIG-005). See [UPGRADING](UPGRADING.md#to-190).

### Added

- `make check-no-raw-html-form` (`.scripts/check-no-raw-html-form.sh`) fails on raw `<form>` / `<input>` / `<textarea>` / `<select>` in bundle views and demo templates, and runs in `release-check` (REQ-TWIG-005).

### Changed

- Manage UI (REQ-TWIG-005): the list filters (`TaskListFilterType`, unmapped, client-side), the task advance form, link remove form, member remove buttons (`CsrfActionType`) and the priority modal (`TaskPriorityFormType`) are Symfony Forms rendered with `form_start` / child loop / `form_end` instead of raw `<form>` / `<select>` / hand-rolled `_token` inputs. The controller validates them with `handleRequest` + `isSubmitted()` / `isValid()` and always passes the new form variables. Same routes, field names and CSRF ids; see [UPGRADING](UPGRADING.md#unreleased).

## [1.8.4] - 2026-10-25

Reproducible JS bundle: the build stamp is a hash of the sources instead of the build time. See [UPGRADING](UPGRADING.md#to-184).

### Changed

- **Assets:** reproducible bundle build. `__TASK_BOARD_BUILD_TIME__` now holds a build id (a hash of the TypeScript/CSS sources and `pnpm-lock.yaml`) instead of the build time, so rebuilding unchanged sources (`make assets`, `make release-check`) no longer rewrites the committed JS (`<html data-task-board-build>` carries the id).
- Developer tooling: `make release-check` runs the full REQ-MAKE-002 chain with `ensure-up` first, then the Cursor co-author, open-PR and Twig `extra` gates, composer-sync, the new `cs-fix` step, cs-check, rector-dry, phpstan, igor, translations, the 100% coverage gate (`test-coverage-100` instead of plain `test`), the demo release-check and test-ts. `check-no-raw-html-form` (REQ-TWIG-005) is wired once the remaining raw form markup is migrated.
- Internal: applied the pending Rector suggestions in `TaskBoardResourceAccessChecker` (private static helpers made non-static, nullable checks as `instanceof`) and its unit test; no behaviour change. `make rector-dry` is clean again.
- Developer tooling: the PHP container now ships Node.js and pnpm 10, and `make test-ts` runs `pnpm install --frozen-lockfile` + `pnpm run test:coverage` and fails the build on errors (it used to print a hint and succeed when pnpm was missing, so `release-check` never ran the TypeScript tests).

## [1.8.3] - 2026-10-24

Bundle views render form bodies through the child loop (REQ-TWIG-003). See [UPGRADING](UPGRADING.md#to-183).

### Changed

- Views: the board create (`manage/index.html.twig`) and import (`manage/import.html.twig`) forms render their body
  through the child loop (`{% for child in form %}` + `not child.rendered` + `form_row(child)`), per REQ-TWIG-003.
  The forms with an intentional custom layout (task detail and subtask forms in `manage/task.html.twig`, the add
  task / add column / edit column / task links / task members modals) keep their explicit children (grid columns,
  Stimulus targets; rule 3) and now end with the same loop, so fields added to the FormType are rendered
  automatically.

## [1.8.2] - 2026-10-21

Dependency refresh (bundle and demos), php-cs-fixer ParallelConfig(2). See [UPGRADING](UPGRADING.md#to-182).

### Changed

- Dependencies refreshed (Composer and pnpm/npm lock files of the bundle and its demos, campaign 2026-10-19); shipped assets rebuilt.
- `.php-cs-fixer.dist.php`: `new ParallelConfig(2)` (REQ-CS-001).
- Documentation: wave-1 REQ compliance — README documentation list order, canonical issue templates, CONTRIBUTING Cursor Agent settings (REQ-IDE-006), tables of contents, committed demo `.env.test` (REQ-DEMO-003), Spec Kit inventory refresh (155/155, FR-SEC-005).

## [1.8.1] - 2026-10-18

Allows nowo-tech/ui-kit-bundle 2.x (^1.4 || ^2.2) so hosts can move to UiKit 2.2. See [UPGRADING](UPGRADING.md#to-181).

### Changed

- Allows nowo-tech/ui-kit-bundle 2.x (`^1.4 || ^2.2`); dev and demo installs now resolve UiKit 2.2.0 (no committed lock). Templates are unchanged (compatibility release). With UiKit 2.x `nowo-ui.css` ships in `@layer nowo-ui`, so unlayered host/framework CSS wins equal-specificity conflicts with kit rules on the board and manage pages; to keep the 1.x cascade, override the page `stylesheets` blocks and link `css/nowo-ui.unlayered.css` (UiKit 2.x only).

## [1.8.0] - 2026-10-13

### Fixed

- **Tiptap:** the task form no longer fails with `Unknown Tiptap config profile "task"` when `nowo-tech/tiptap-editor-bundle` is installed but the app did not define that profile. TaskBoardBundle now prepends a `nowo_tiptap_editor.profiles.task` profile (simple variant, toolbar, 220px; reuses the host default profile's `form_theme`) unless the host already defines `task`. Documented in CONFIGURATION.md / INSTALLATION.md; the demo now only configures its default profile.

## [1.7.2] - 2026-10-13

### Fixed

- **Task detail page returned HTTP 500** (since 1.0.0): `manage/task.html.twig` rendered `task.loggedMinutes`, which the `Task` entity did not expose. Added `Task::getLoggedMinutes()`: whole minutes from TimeTrack timers (`total_time_seconds`, 0 without TimeTrackBundle) plus manual `TaskTimeEntry` rows.
- **Task history section failed to compile** (since 1.0.0): `_task_history_section.html.twig` used a non-existent `json_decode` Twig filter for tag changes. It now uses the new `nowo_task_board_tag_list` filter, which decodes the stored JSON list (invalid or empty values give an empty list).
- Test coverage: the index, board, import and task detail manage pages are now rendered with real entities and `strict_variables` so missing entity properties or filters fail in CI.

## [1.7.1] - 2026-10-13

### Changed

- `docs/CONFIGURATION.md`: boards without a team are visible to their creator and `security.manage_roles` only; task members reach their tasks, not the board (the doc listed task members as board viewers).

## [1.7.0] - 2026-10-13

### Fixed

- **Translations:** 48 keys used by the templates/controller were missing from all 7 locales (`task_board.gantt.*`, `task_board.flash.column_updated|link_updated|link_removed|member_removed`, `task_board.task.*_modal_*`, `task_board.history.completed_*`, `task_board.history.type.*`, `task_board.priority.*`, …) and rendered as raw keys; added real EN/ES/DE/FR/IT/NL/PT translations. New `TranslationKeysTest` fails when a literal or enum-driven key is missing from any locale or locales drift apart.
- **Renamed routes:** manage templates hard-coded ~48 `nowo_task_board_*` route names, so changing `routes.<key>.name` broke every page. Templates now resolve names via the new Twig function `nowo_task_board_route('<key>')`, fed from the `routes` config (covered by a rendering test with renamed routes).
- **Add-task modal default column:** the board page pre-selected the first column *name* instead of its id, so the default column never matched.
- **Duplicate column names:** column choices were keyed by name, so columns sharing a name disappeared from the task form; duplicates are now labelled `Name (2)`, `Name (3)`…
- **Drag & drop positions:** the client sends the target column's card count as position, which collided with existing (gapped) positions. `TaskManager::move()` now inserts the task at that index and renumbers the target column `0..n-1`.
- **List and Gantt views** hid completed (last-column) tasks although the Gantt draws completed bars and the list filters by column; both now include them, and Gantt subtasks whose parent is not on the timeline are shown at root level instead of disappearing.
- `services.yaml` no longer registers entities, DTOs, events, enums, exceptions and value objects as autowired services.
- Docs: routes table now lists `task_link_update`, `task_link_remove` and `task_member_remove`; documented that `TaskBoard::team` is assigned programmatically (no UI picker).

### Security (1.22 audit, Appendix DL)

- An import only updates, moves, re-assigns or links tasks the importer may edit (`canEditTask`, so
  `TASK_ACCESS_CHECK` / `markReadOnly()` apply); other matched rows are skipped and counted, never echoed (DL-M2).
- **Import subtasks** matches only the tasks earlier imports put under that same task (`<provider>@<task id>` for every
  source): the rights on one task no longer reach the rest of the board (DL-M1).
- Cross-board and read-only warnings give counts only; an unknown and a non-assignable e-mail read the same, and
  e-mails respect `assignee_provider::canBeAssigned()` (DL-L1, DL-L3).
- `import.max_rows` (5000) and `import.max_cell_length` (65536), linear de-duplication, iterative parent ordering, an
  exact ancestor check on moves, and dates bounded to 1970-2200 without relative input (DL-L4, DL-L5, DL-I2).

### Deprecated

- `nowo_task_board.firewall` was never read by the bundle; setting it now triggers a deprecation. Protect the manage routes with your own `security.yaml` firewall/`access_control`.

### Changed

- Dev tooling: vitest/`@vitest/coverage-v8` `^4.1.11` (from `^3.0.0`), jsdom `^30.1.2`; CI TypeScript job runs on Node 22.
- Test suite now covers importers (ClickUp JSON, Jira CSV, Trello JSON, parser/mapper helpers), the import command and the extension prepend logic; the 100% coverage gate passes again. Dead branches in `DelimitedTableParser::parse()` were removed.

## [1.6.0] - 2026-10-13

### Security

- **IDOR fix:** boards, tasks, columns, links and members are now authorized per resource. Only the board creator, members of the board's team, users attached to a task and holders of `security.manage_roles` (default `ROLE_ADMIN`) can open or modify them (403 otherwise); the board index lists accessible boards only. New options `security.resource_scoping` (default `true`) and `security.manage_roles`.
- Task link URLs must be `http`/`https` (`javascript:`, `data:`… rejected); links are also guarded at render time.
- Column colours must be hex colours (`#rgb`, `#rgba`, `#rrggbb`, `#rrggbbaa`); non-hex values stored earlier are not rendered into `style`.

### Fixed

- `TaskFormType` no longer fails with "Could not load type" when the optional `nowo-tech/tiptap-editor-bundle` / `nowo-tech/tag-input-bundle` are not installed: it falls back to a textarea and a comma-separated tags field.
- Moving a task to a column of another board (or an unknown column) now returns 400 instead of silently detaching the task from every column.
- Nested `columnOrder[]` input on column reorder now returns 400 instead of a 500 `TypeError`.

### Changed

- `BOARD_LIST_QUERY`, `BOARD_ACCESS_CHECK` (new `BoardAccessCheckEvent`) and `TASK_ACCESS_CHECK` are now dispatched; `TaskAccessCheckEvent::markReadOnly()` blocks mutations. The other `TaskBoardEvents` constants are documented as reserved (not dispatched).
- Repository: `.twig-cs-fixer.cache` is now git-ignored.

## [1.5.8] - 2026-10-09

### Changed

- **Doctrine ORM SortDirection:** replace string `'ASC'`/`'DESC'` in `#[ORM\OrderBy]` and QueryBuilder `orderBy`/`addOrderBy` with `SortDirection::Ascending`/`Descending` (doctrine/orm deprecation, https://github.com/doctrine/orm/issues/11313); require `doctrine/orm` `^3.7` where applicable.

### Dependencies

- `doctrine/orm` constraint raised to `^3.7` (drops ORM 2.x; required by `SortDirection`).
- Dev: `igor-php/igor-php` `^0.10.0`.
- Demo (`demo/symfony8`): regenerated `config/reference.php` for Symfony 8.1.8.

## [1.5.7] - 2026-09-27

### Added

- **REQ-CS-008:** `igor-php/igor-php` (require-dev only), root `igor.json`, Composer/`Makefile` `igor` target, and `release-check` wiring for FrankenPHP worker-state audit.

### Changed

- **Worker safety (Igor):** justified `// @igor-ignore` annotations and/or `ResetInterface` / request-scoped fixes so `make igor` passes on package `src/`.

[1.5.7]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.7

## [1.5.6] - 2026-09-25

### Fixed

- **FrankenPHP worker mode (no kernel reset):** a failed `flush()` (unique slug, duplicate member, deadlock) no longer leaves the EntityManager closed for the rest of the worker's life: repositories and `TaskImportOrchestrator` reset the closed manager through `ManagerRegistry` before rethrowing (`Doctrine\RecoveringFlusher`).
- `TaskBoardCreator` appends a numeric suffix (`-2`, `-3`, …) when the board slug is already taken instead of hitting the unique index.
- `TaskMemberAssigner::assign()` returns the existing member when the same user already has that role on the task (no duplicate insert).
- `TaskAccessGuard::canTrack()` refreshes the task and its board before deciding, so a stale identity map in a long-running worker cannot grant or deny time tracking on outdated assignee/team data.
- `TimeSpentAggregatorListener` refreshes a managed task before adding timer duration (avoids overwriting concurrent `total_time_seconds` under worker mode).
- `TaskBoardRouteLoader` can be loaded more than once per process (the "routes already loaded" guard broke router cache rebuilds in debug workers).
- Imports compute task positions with one query per import instead of one per row; imported tasks in the same column now get consecutive positions.
- `DelimitedTableParser` no longer uses `strtok()` (global state kept the last upload in memory).

### Added

- **Docs:** [FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md) (scenario B audit + remediation); host checklist in [DEMO-FRANKENPHP.md](DEMO-FRANKENPHP.md); README links.

### Notes

- New optional constructor arguments (`?ManagerRegistry`) on the Doctrine repositories that flush, `TaskImportOrchestrator`, `TaskAccessGuard`, and `TimeSpentAggregatorListener`; wired automatically. No configuration changes.
- Under `reset_kernel: false`, hosts should still clear the Doctrine identity map between requests (or keep `services_resetter`) for rendered page freshness and memory — see the audit.

## [1.5.5] - 2026-08-24

### Changed

- **Demos:** MySQL env policy in FrankenPHP stack (REQ-DEMO-011).
- **Docs:** PHP-FIG PSR evaluation (REQ-CS-007).
- **Dependencies:** routine Composer/npm bumps (Dependabot).

### Notes

- **No API or configuration changes** for integrators unless noted above.

[1.5.5]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.5

## [1.5.4] - 2026-08-19

### Security

- **Flex recipe:** ship `security_nowo_task_board.yaml` access rules (REQ-SEC-004). Prefer **`^1.5.4`** over `v1.5.3`.

## [1.5.3] - 2026-08-19

### Security

- **Flex recipe:** `security.access_control` for task board routes (REQ-SEC-004) — release notes only; recipe files ship in **1.5.4**.

## [1.5.2] - 2026-08-18

### Changed

- **Demos:** pin `nowo-tech/hot-reload-bundle` to `^1.4` with FrankenPHP Mercure/`hot_reload` (`dev`/`test` only).

[1.5.2]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.2

## [1.5.1] - 2026-08-07

### Fixed

- **CI:** correct indentation in `src/Resources/config/services_timetrack.yaml` (YAML parse error broke container boot / PHPUnit).

[1.5.1]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.1

## [1.5.0] - 2026-08-04

### Changed

- **FormKitBundle:** depend on [`nowo-tech/form-kit-bundle`](https://github.com/nowo-tech/FormKitBundle) ^2.0. Admin form types use `FormOptionsTrait` + profile `task_board` (`#[FormKitConfig]`). Extension prepends that profile when missing; form types are tagged `form.type` so `FormOptionsMerger` is injected.

### Added
- **REQ-TWIG-004:** require `twig/extra-bundle` + `twig/string-extra`; `make check-twig-extra` in `release-check`; demos register `TwigExtraBundle`.
- **Twig-CS-Fixer:** `vincentlanglet/twig-cs-fixer`, `.twig-cs-fixer.php`, `composer twig:lint` / `twig:fix`.

### Changed

- **REQ-UI-001-kit:** Requires `nowo-tech/ui-kit-bundle` `^1.4`. Layout/manage Twig load `asset('css/nowo-ui.css', 'nowo_ui_kit')` and import `@NowoUiKitBundle/macros/ui.html.twig` (domain macros `_task_member_label` / `_task_priority_tag` unchanged). Extension seeds `nowo_ui_kit` from `templates.css_framework` when the host has not configured UiKit. Demo registers `NowoUiKitBundle` + `nowo_ui_kit.yaml`.

[1.5.0]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.0

## [1.4.0] - 2026-08-03

### Added

- **REQ-UI-002** — `security.allow_unauthenticated` (default `false`) and `AllowAllTaskBoardAccessChecker` for trusted demos/dev only.
- Compile-time guard: when `allow_unauthenticated` is `false`, `symfony/security-bundle` is required (`LogicException` otherwise).
- GitHub hygiene workflows: Dependabot, stale issues/PRs (`actions/stale` v11), semantic PR title lint, Copilot instructions.

### Changed

- CI / local Compose no longer clone or path-mount sibling TimeTrack / TagInput / TipTap repos; TimeTrack comes from Packagist (`^1.0`).
- Demo `composer.json` pins `nowo-tech/twig-inspector-bundle` to `^1.0`.
- Docs: CONFIGURATION / SECURITY document `allow_unauthenticated` and the SecurityBundle requirement.

### Compatibility

- PHP `>=8.2`, `<8.6`; Symfony `^7.4 || ^8.0`.
- Manage UI with default security settings requires **SecurityBundle** (or set `allow_unauthenticated: true` for trusted local demos).

## [1.3.1] - 2026-07-30

### Security

- **REQ-SEC-005** — CSRF on bare manage POSTs that previously lacked tokens: column reorder, task move (kanban drag), task advance, priority update, remove link, remove member. Invalid/missing `_token` → access denied (fail-closed). Bundle Twig and board Stimulus `fetch` now send matching tokens.

## [1.3.0] - 2026-07-30

### Added

- **REQ-UI-001 layout wiring** — `templates.layout` is exposed as Twig global `nowo_task_board_layout` via `TaskBoardTwigExtension`. Manage pages `{% extends nowo_task_board_layout %}` and stack CSS/JS with `{{ parent() }}`. Demo `layout.html.twig` keeps Tabler CDN; hosts set `templates.layout` to the project layout or a bridge (`layout_integrate_host.html.twig`). Documented in CONFIGURATION.md / USAGE.md / UPGRADING.md.
- **REQ-UI-001 `templates.css_framework`** — enum (`tabler` default, matching demo CDN; also `bootstrap5` / `bootstrap` / `bootstrap4` / `tailwind` / `foundation` / `custom` / `none`). Container parameter `nowo_task_board.templates.css_framework` and Twig global `nowo_task_board_css_framework`. Invalid values rejected.

## [1.2.4] - 2026-07-29

### Added

- FrankenPHP-friendly banner + `docs/DEMO-FRANKENPHP.md`; `make demo-smoke` / `verify` + `.github/workflows/demo-smoke.yml` (REQ-DEMO-008/002, DOCS-017, TEST-011).
- `make validate-translations`, `make check-open-prs`, `make down-dev` (REQ-MAKE-004 / REL-003 / MAKE-007).
- PHPStan stubs for optional TipTap / TagInput form types; empty `ignoreErrors: []` (REQ-CS-006).
- **REQ-CS-005:** `nowo-tech/phpstan-frankenphp` in `require-dev` with classic + worker rulesets.
- GitHub About Website + Topics (REQ-DOCS-018).

### Changed

- `demo/symfony8` image: `dunglas/frankenphp:1-php8.5-bookworm`; `FRANKENPHP_MODE=worker` (REQ-DEMO-010).
- PHPUnit / CI: `SYMFONY_DEPRECATIONS_HELPER=max[direct]=0` (REQ-SF-005).
- Composer keywords: `php`, `frankenphp` (REQ-PKG-004).
- README Documentation order; TOC on long docs (REQ-DOCS-002 / DOCS-005).
- Entities: drop unused `repositoryClass`; host user via `\App\Entity\User::class`; `getCreatedAt()` where needed.
- Demo `access_control` path aligned to `/tools/task-board`.
- Removed `phpstan-baseline.neon` (findings fixed or stubbed).

### Fixed

- TaskGanttBuilder null-safe date range for PHPStan level 8.
- Layout: do not link TimeTrack route when TimeTrack is not installed (demo smoke HTTP 500).
- Demo: register DataFixtures services; recreate schema on `make up`.

## [1.2.3] - 2026-07-16

### Added

- **REQ-GIT-001** — reject Cursor `Co-authored-by` trailers: `.scripts/check-no-cursor-coauthor.sh`, `.githooks/commit-msg`, CI job `git-hygiene`, and `make setup-hooks` / `make check-no-cursor-coauthor` / `make strip-cursor-coauthor-from-history`.
- **Code of Conduct** — [Contributor Covenant](../CODE_OF_CONDUCT.md); linked from README and CONTRIBUTING.
- **CI docs** — [GITHUB_CI.md](GITHUB_CI.md) documents the no-Cursor-co-author audit for nowo-tech bundles.
- **Translations** — import UI strings for DE, ES, FR, IT, NL, and PT (previously only EN/ES had full import coverage in some locales).

### Fixed

- **English translations** — replace German leftovers in `NowoTaskBoardBundle.en.yaml` (back to board, dates, description, assignees, subtasks, edit task).
- **Locale placeholders** — translate `task_board.board.task_placeholder` (and ES `task.edit`) instead of leaving English/German stubs.

### Changed

- **Release process** — `make release-check` includes `check-no-cursor-coauthor`; RELEASE.md reminds to re-check after the release commit (REQ-GIT-001).

## [1.2.2] - 2026-07-13

### Changed

- **Development** — `make test-coverage` writes `coverage-php.txt` and prints the PHP Lines % via `.scripts/php-coverage-percent.sh` (REQ-TEST-008 contract).
- **Docker** — named volume `coverage-data` for `/app/coverage` in `docker-compose.yml` (avoids host permission issues).
- **`.gitignore`** — ignore `.cursor/sandbox.json` and `coverage-php.txt`.

### Added

- **`.cursorignore`** — excludes vendor, caches, build outputs, and heavy binaries from Cursor indexing.
- **PHP CS Fixer** — exclude auto-generated `demo/symfony8/config/reference.php` from the finder.

## [1.2.1] - 2026-07-08

### Added

- **Import export guides** — English manuals under `docs/import/` for exporting boards from [ClickUp](import/clickup.md), [Jira](import/jira.md), and [Trello](import/trello.md) (field mapping, CLI examples, and import tips).
- **GitHub Spec Kit** — `.specify/` workflows, templates, and [SPEC-KIT.md](SPEC-KIT.md) for spec-driven development in this repository (maintainer tooling; no runtime change for bundle consumers).

### Changed

- **Documentation** — README, USAGE, CONFIGURATION, and SPEC-DRIVEN-DEVELOPMENT link to the new import guides and Spec Kit docs.

## [1.2.0] - 2026-07-07

### Added

- **Task import** — upload CSV/JSON exports from **ClickUp**, **Jira**, and **Trello** into an existing board (`board_import` route, manage UI, and `nowo:task-board:import` console command).
- **Extensible importers** — `TaskImporterInterface` with tagged services (`nowo_task_board.task_importer`) for adding more sources.
- **ClickUp** — CSV and JSON importers; maps status, priority, description, assignee, due date, time estimate, tags, parent ID, and task URL; auto-creates missing status columns.
- **Jira CSV** — maps Summary, Status, Priority, Description, Assignee, Due Date, and Issue key.
- **Trello JSON** — maps board export cards (name, list/status, description, due date, labels, short URL).
- **Idempotent re-import** — skips tasks whose external ID was already imported (stored on `TaskLink.externalId`).
- **Assignee mapping** — optional `TaskImportUserResolverInterface` service alias to resolve import emails to application users.
- **Translations** — import UI strings in English and Spanish.

## [1.1.1] - 2026-07-07

### Fixed

- **Doctrine repository stubs** — inject `EntityManagerInterface` in `DoctrineOrmTaskDependencyRepository`, `DoctrineOrmTaskDocumentRepository`, `DoctrineOrmTaskMemberRepository`, and `DoctrineOrmTaskTimeEntryRepository` so Symfony can wire services registered by `TaskBoardExtension` (fixes DI errors when running demos with path-mounted bundles).
- **Asset package path** — correct `nowo_task_board` base path to `/bundles/taskboard` (Symfony `assets:install` output for `TaskBoardBundle`).
- **Form translations** — set `translation_domain` to `TaskBoardBundle::TRANSLATION_DOMAIN` on all manage form types so labels resolve from `NowoTaskBoardBundle` translations.

## [1.1.0] - 2026-07-06

### Changed

- **TimeTrack is optional** — `nowo-tech/time-track-bundle` is no longer a runtime dependency. Bridge services (`TaskBoardTaskProvider`, `TaskBoardTeamContextProvider`) and `TimeSpentAggregatorListener` load only when TimeTrack is installed (`interface_exists` check). Install TimeTrack explicitly and wire `nowo_task_board.task_provider` / `nowo_task_board.team_context_provider` for timer integration.
- **`composer.json`** — TimeTrack moved to `require-dev`; added `suggest` entry; removed local path repository from the published manifest.
- **CI** — TimeTrack installed via `require-dev` in `.github/ci/composer-install*.sh` (path repo clone unchanged).
- **Documentation** — README, INSTALLATION, CONFIGURATION, USAGE, SECURITY, UPGRADING, and Flex `post-install.txt` describe TimeTrack as optional.
- **Development** — Makefile generates gitignored `composer.dev.json` when `../TimeTrackBundle` is present (path repo for local integration tests).

## [1.0.1] - 2026-07-06

### Fixed

- **`DoctrineOrmTaskLinkRepository`** — inject `EntityManagerInterface` so Symfony can autowire the repository.
- **CI** — install dependencies without `composer.lock` via `.github/ci/composer-install.sh` (jq + full `composer update`).
- **CI** — clone TimeTrackBundle by tag `v1.0.0` (matches `^1.0` constraint).
- **CI** — stop PHP CS Fixer from reformatting `composer.json` (exclude from finder; code-style job commits `src/` and `tests/` only).

### Changed

- **CI matrix** — Symfony **7.4**, **8.0**, and **8.1** (PHP 8.2–8.5; Symfony 8 requires PHP ≥ 8.4).

## [1.0.0] - 2026-07-06

First stable release of **TaskBoard Bundle**.

### Added

- **Task boards** — boards with configurable columns, slug, description, optional team, and archive support.
- **Tasks** — kanban columns, priorities, statuses, subtasks, assignees, due dates, and change history.
- **Teams** — teams and team members with manager/member roles.
- **Task links** — external links (including GitLab merge request URL parsing).
- **Task dependencies** — blocking relationships for Gantt view.
- **Web UI** — manage routes at `/tools/task-board` (index, kanban board, list, Gantt, task detail).
- **TimeTrack integration** — `TaskBoardTaskProvider` and `TaskBoardTeamContextProvider` bridges; `TimeSpentAggregatorListener` updates `task.total_time_seconds` on timer stop.
- **Access control** — `TaskBoardAccessCheckerInterface`, `TaskAccessGuard`, and extensibility events (`BoardListQueryEvent`, `TaskAccessCheckEvent`, etc.).
- **Configuration** — `user_class`, `table_prefix`, routes, templates, security roles, and optional `team_membership_resolver`.
- **Persistence** — Doctrine ORM entities and repositories (`task_board_*` tables).
- **TypeScript / Stimulus** — Vite + pnpm assets (`task_board.js`, package `nowo_task_board`).
- **Translations** — `NowoTaskBoardBundle` domain (EN, ES, DE, FR, IT, NL, PT).
- **Symfony Flex recipe** — `1.0.0` with default config and routes.
- **Demo** — Symfony 8.1 + FrankenPHP + MySQL (`demo/symfony8/`).
- **Tooling** — PHPUnit, Vitest, PHP-CS-Fixer, Rector, PHPStan, GitHub Actions CI.

### Requirements

- PHP >= 8.2, < 8.6
- Symfony ^7.4 || ^8.0
- Doctrine ORM ^2.15 || ^3.0
- `nowo-tech/time-track-bundle` ^1.0 (required in 1.0.x; optional from 1.1.0)

[Unreleased]: https://github.com/nowo-tech/TaskBoardBundle/compare/v3.35.1...HEAD
[1.9.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.8.4...v1.9.0
[1.8.4]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.8.3...v1.8.4
[1.8.3]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.8.2...v1.8.3
[1.8.2]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.8.1...v1.8.2
[1.8.1]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.8.0...v1.8.1
[1.8.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.7.2...v1.8.0
[1.7.2]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.7.1...v1.7.2
[1.7.1]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.5.8...v1.6.0
[1.5.8]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.5.7...v1.5.8
[1.5.6]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.6
[1.5.5]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.5.5
[1.4.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.2.4...v1.3.0
[1.2.4]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.2.3...v1.2.4
[1.2.3]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.0.1...v1.1.0
[1.0.1]: https://github.com/nowo-tech/TaskBoardBundle/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/nowo-tech/TaskBoardBundle/releases/tag/v1.0.0
