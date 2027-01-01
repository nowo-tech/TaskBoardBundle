# Upgrading

This document describes how to upgrade between versions of TaskBoard Bundle.

## Table of contents

- [Unreleased](#unreleased)
- [To 3.35.1](#to-3351)
- [To 3.35.0](#to-3350)
- [To 3.34.1](#to-3341)
- [To 3.34.0](#to-3340)
- [To 3.33.0](#to-3330)
- [To 3.32.0](#to-3320)
- [To 3.31.1](#to-3311)
- [To 3.31.0](#to-3310)
  - [ClickUp complete import: backlog, raw archive, read port](#clickup-complete-import-backlog-raw-archive-read-port)
  - [Schema change when you turn the backlog on](#schema-change-when-you-turn-the-backlog-on)
- [To 3.30.0](#to-3300)
- [To 3.29.0](#to-3290)
  - [Task hierarchy in the multi-board list](#task-hierarchy-in-the-multi-board-list)
- [To 3.28.1](#to-3281)
- [To 3.28.0](#to-3280)
  - [Sync diagnostics (ClickUp P0)](#sync-diagnostics-clickup-p0)
  - [Schema change when you turn diagnostics on](#schema-change-when-you-turn-diagnostics-on)
- [To 3.27.0](#to-3270)
  - [From 3.26](#from-326)
- [To 3.26.1](#to-3261)
- [To 3.26.0](#to-3260)
- [To 3.25.1](#to-3251)
- [To 3.25.0](#to-3250)
- [To 3.24.1](#to-3241)
- [To 3.24.0](#to-3240)
- [To 3.23.0](#to-3230)
- [To 3.22.0](#to-3220)
- [To 3.21.0](#to-3210)
- [To 3.20.1](#to-3201)
- [To 3.20.0](#to-3200)
  - [Client API webUrl](#client-api-weburl)
  - [Header actions slot](#header-actions-slot)
  - [Your boards list](#your-boards-list)
- [To 3.18.0](#to-3180)
  - [Beacon adoption (TB-JIRA-OAUTH)](#beacon-adoption-tb-jira-oauth)
- [To 3.17.0](#to-3170)
  - [Schema change when you turn question reminders on](#schema-change-when-you-turn-question-reminders-on)
  - [Beacon adoption (TB-MODAL-ONLY, TB-TRASH-BATCH, spec 242)](#beacon-adoption-tb-modal-only-tb-trash-batch-spec-242)
- [To 3.16.0](#to-3160)
  - [Beacon adoption (TB-GANTT-FOLD, TB-SYNC-CREATOR, TB-DRAWER-STAY)](#beacon-adoption-tb-gantt-fold-tb-sync-creator-tb-drawer-stay)
- [To 3.15.0](#to-3150)
  - [Schema change when you turn the trash on](#schema-change-when-you-turn-the-trash-on)
  - [Turning the trash on (opt-in)](#turning-the-trash-on-opt-in)
  - [Beacon adoption (spec 274)](#beacon-adoption-spec-274)
- [To 3.14.0](#to-3140)
  - [Schema change: the column width](#schema-change-the-column-width)
  - [Board that fits the screen, pan, column width, humans-only icon](#board-that-fits-the-screen-pan-column-width-humans-only-icon)
- [To 3.13.0](#to-3130)
  - [Log time and the period lock (every host)](#log-time-and-the-period-lock-every-host)
  - [Log time into a host store (optional)](#log-time-into-a-host-store-optional)
- [To 3.19.0](#to-3190)
  - [Trello provider (Beacon spec 195 T012)](#trello-provider-beacon-spec-195-t012)
- [To 3.12.0](#to-3120)
  - [Jira Cloud provider (Beacon spec 195 T012)](#jira-cloud-provider-beacon-spec-195-t012)
- [To 3.11.1](#to-3111)
  - [Client API question recipients](#client-api-question-recipients)
- [To 3.11.0](#to-3110)
  - [Board management UI (Beacon request 2026-12-01)](#board-management-ui-beacon-request-2026-12-01)
  - [Realtime changes (audit ZGI)](#realtime-changes-audit-zgi)
- [To 3.10.0](#to-3100)
  - [Clock and time zone (every host)](#clock-and-time-zone-every-host)
  - [Client API: what changes for a client](#client-api-what-changes-for-a-client)
  - [Beacon Desktop BD-4 (optional ports)](#beacon-desktop-bd-4-optional-ports)
  - [Humans only: agents may raise a gate](#humans-only-agents-may-raise-a-gate)
- [To 3.9.2](#to-392)
- [To 3.9.1](#to-391)
- [To 3.9.0](#to-390)
  - [Schema change for every host: voids and the TimeTrack ledger](#schema-change-for-every-host-voids-and-the-timetrack-ledger)
  - [BC: time entries are voided, never deleted](#bc-time-entries-are-voided-never-deleted)
  - [TimeTrack hosts: TaskBoard owns the task totals](#timetrack-hosts-taskboard-owns-the-task-totals)
  - [Host routes under the client API prefix](#host-routes-under-the-client-api-prefix)
- [To 3.8.1](#to-381)
- [To 3.8.0](#to-380)
- [To 3.7.0](#to-370)
- [To 3.6.0](#to-360)
- [To 3.5.0](#to-350)
- [To 3.4.1](#to-341)
  - [To 3.4.1](#to-341-1)
- [To 3.4.0](#to-340)
  - [Schema change: two indexes](#schema-change-two-indexes)
  - [Personal-data export (UserKit section `task_board`)](#personal-data-export-userkit-section-task_board)
  - [The token page's way back (optional)](#the-token-pages-way-back-optional)
  - ["Forget this person" (optional)](#forget-this-person-optional)
  - [Client API v1 (optional)](#client-api-v1-optional)
  - [Beacon adoption](#beacon-adoption)
- [To 3.3.0](#to-330)
  - [Schema change: custom field provenance and version](#schema-change-custom-field-provenance-and-version)
  - [Native fields from the ClickUp import](#native-fields-from-the-clickup-import)
  - [Custom fields page](#custom-fields-page)
  - [Personal data, search and export](#personal-data-search-and-export)
- [To 3.2.0](#to-320)
  - [Schema change for hosts with sync: import plans](#schema-change-for-hosts-with-sync-import-plans)
  - [Import plans: what a host does (opt-in)](#import-plans-what-a-host-does-opt-in)
  - [Shared request budget per token](#shared-request-budget-per-token)
- [To 3.1.0](#to-310)
  - [ClickUp OAuth (additive)](#clickup-oauth-additive)
- [To 3.0.0](#to-300)
  - [Before you upgrade](#before-you-upgrade)
  - [Default flips](#default-flips)
  - [Private manager only](#private-manager-only)
  - [Host port interfaces](#host-port-interfaces)
  - [Event members](#event-members)
  - [Templates, Twig and layout](#templates-twig-and-layout)
  - [Configuration](#configuration)
  - [TimeTrack bridge](#timetrack-bridge)
  - [Kept in 3.0, changing later](#kept-in-30-changing-later)
  - [2.x support](#2x-support)
- [To 2.31.0](#to-2310)
  - [Dialogs load on demand](#dialogs-load-on-demand)
- [To 2.29.0](#to-2290)
  - [Role rules judge the given user (fix)](#role-rules-judge-the-given-user-fix)
  - [Host ports by id (additive)](#host-ports-by-id-additive)
- [To 2.28.0](#to-2280)
  - [Unset `private_entity_manager`](#unset-private_entity_manager)
  - [The host-flush probe: your migration list](#the-host-flush-probe-your-migration-list)
  - [TimeTrack: the 1.23 twins](#timetrack-the-123-twins)
- [To 2.26.0](#to-2260)
- [To 2.25.0](#to-2250)
  - [Header search (additive)](#header-search-additive)
  - [Calendar event follow-ups](#calendar-event-follow-ups)
- [To 2.24.0](#to-2240)
  - [Calendar event sources (additive)](#calendar-event-sources-additive)
- [To 2.23.1](#to-2231)
  - [MySQL 9: the recipients table](#mysql-9-the-recipients-table)
  - [My open questions under tenancy](#my-open-questions-under-tenancy)
- [To 2.23.0](#to-2230)
  - [Questions on tasks (opt-in)](#questions-on-tasks-opt-in)
  - [API conflicts and replays (audit SU-2)](#api-conflicts-and-replays-audit-su-2)
- [To 2.22.0](#to-2220)
  - [Lock conflicts: 409 + Retry-After (was 500 / 503)](#lock-conflicts-409--retry-after-was-500--503)
  - [Write units (transaction-doctrine)](#write-units-transaction-doctrine)
  - [Task and column menus, focus mode](#task-and-column-menus-focus-mode)
- [To 2.21.1](#to-2211)
- [To 2.21.0](#to-2210)
- [To 2.20.0](#to-2200)
- [To 2.19.0](#to-2190)
  - [Schema change for every host: folders](#schema-change-for-every-host-folders)
  - [Folders and restructure: what a host does](#folders-and-restructure-what-a-host-does)
  - [Schema change for every host: column types and status sets](#schema-change-for-every-host-column-types-and-status-sets)
  - [Schema change for every host: native custom fields](#schema-change-for-every-host-native-custom-fields)
  - [Schema change for every host: numbering prefix; board configuration](#schema-change-for-every-host-numbering-prefix-board-configuration)
- [To 2.18.0](#to-2180)
  - [Schema change for every host: provenance columns](#schema-change-for-every-host-provenance-columns)
- [To 2.17.0](#to-2170)
- [To 2.16.0](#to-2160)
  - [Schema change for every host: humans-only columns and task revisions](#schema-change-for-every-host-humans-only-columns-and-task-revisions)
  - [AI Flow features: what a host does](#ai-flow-features-what-a-host-does)
  - [Task templates: what a host does](#task-templates-what-a-host-does)
- [To 2.15.1](#to-2151)
  - [Keys the bundle refuses](#keys-the-bundle-refuses)
  - [Schema change on MySQL / MariaDB: key columns compare byte for byte](#schema-change-on-mysql--mariadb-key-columns-compare-byte-for-byte)
  - [Sync actor resolver: the framework-free twin is autowirable](#sync-actor-resolver-the-framework-free-twin-is-autowirable)
- [To 2.15.0](#to-2150)
  - [Framework-free host ports](#framework-free-host-ports)
  - [Private entity manager (opt-in)](#private-entity-manager-opt-in)
  - [DDD host: XML mapping and user references by id (opt-in)](#ddd-host-xml-mapping-and-user-references-by-id-opt-in)
- [To 2.14.1](#to-2141)
- [To 2.14.0](#to-2140)
- [To 2.13.0](#to-2130)
  - [Multi-board task list: what a host does](#multi-board-task-list-what-a-host-does)
- [To 2.12.0](#to-2120)
  - [Schema change for every host: billable manual entries](#schema-change-for-every-host-billable-manual-entries)
  - [Billable: what a host does](#billable-what-a-host-does)
- [To 2.11.1](#to-2111)
- [To 2.11.0](#to-2110)
- [To 2.10.1](#to-2101)
- [To 2.10.0](#to-2100)
  - [Schema change for every host: a comment's cause](#schema-change-for-every-host-a-comments-cause)
  - [Schema change with the sync tables mapped: custom id index](#schema-change-with-the-sync-tables-mapped-custom-id-index)
  - [Beacon hooks: what a host does](#beacon-hooks-what-a-host-does)
- [To 2.9.1](#to-291)
- [To 2.9.0](#to-290)
- [To 2.8.1](#to-281)
- [To 2.8.0](#to-280)
- [To 2.7.0](#to-270)
- [To 2.6.0](#to-260)
- [To 2.5.0](#to-250)
- [To 2.4.0](#to-240)
- [To 2.3.1](#to-231)
- [To 2.3.0](#to-230)
  - [Schema change for every host: the cause of a history row](#schema-change-for-every-host-the-cause-of-a-history-row)
  - [Move and duplicate: what a host does](#move-and-duplicate-what-a-host-does)
  - [Recurring tasks: what a host does](#recurring-tasks-what-a-host-does)
- [To 2.2.1](#to-221)
- [To 2.2.0](#to-220)
  - [Turning the Task API on](#turning-the-task-api-on)
- [To 2.1.1](#to-211)
- [To 2.1.0](#to-210)
  - [Schema change for every host: `task_board_tasks.number`](#schema-change-for-every-host-task_board_tasksnumber)
  - [Schema change with `task_numbers.enabled: true` only](#schema-change-with-task_numbersenabled-true-only)
  - [Task numbers: what a host does](#task-numbers-what-a-host-does)
  - [Calendar: what a host does](#calendar-what-a-host-does)
- [To 2.0.2](#to-202)
- [To 2.0.1](#to-201)
- [To 2.0.0](#to-200)
  - [To 2.0.0: UiKit page contract](#to-200-uikit-page-contract)
- [To 1.30.0](#to-1300)
  - [Schema change for every host: board icon, description format, slugs per tenant](#schema-change-for-every-host-board-icon-description-format-slugs-per-tenant)
  - [New board, spec 211](#new-board-spec-211)
- [To 1.29.0](#to-1290)
  - [1.29.0 for hosts](#1290-for-hosts)
- [To 1.28.0](#to-1280)
  - [ClickUp comments (TB-SYNC-4)](#clickup-comments-tb-sync-4)
  - [Former people (TB-SYNC-4)](#former-people-tb-sync-4)
  - [Columns no status uses (TB-SYNC-4)](#columns-no-status-uses-tb-sync-4)
  - [Everything possible from ClickUp (TB-SYNC-3 addendum)](#everything-possible-from-clickup-tb-sync-3-addendum)
  - [Schema change for every host: the sync's *Fields* document (audits HI-L2, HI-L3)](#schema-change-for-every-host-the-syncs-fields-document-audits-hi-l2-hi-l3)
  - [Schema change for every host: task history outlives its user (audit GWf-L1)](#schema-change-for-every-host-task-history-outlives-its-user-audit-gwf-l1)
  - [Danger buttons](#danger-buttons)
- [To 1.27.0](#to-1270)
  - [Schema change for every host: manual time outlives its user](#schema-change-for-every-host-manual-time-outlives-its-user)
  - [Schema change with `sync.enabled: true` only (TB-SYNC-3)](#schema-change-with-syncenabled-true-only-tb-sync-3)
- [To 1.26.3](#to-1263)
- [To 1.26.2](#to-1262)
- [To 1.26.1](#to-1261)
- [To 1.26.0](#to-1260)
- [To 1.25.2](#to-1252)
- [To 1.25.1](#to-1251)
- [To 1.25.0](#to-1250)
  - [Behaviour changes for sync hosts](#behaviour-changes-for-sync-hosts)
  - [Import access decision (every host)](#import-access-decision-every-host)
  - [Schema change for every host: task creator and comment author (audit FP-M1)](#schema-change-for-every-host-task-creator-and-comment-author-audit-fp-m1)
  - [Schema change with `sync.enabled: true` only](#schema-change-with-syncenabled-true-only)
  - [After the update (sync hosts)](#after-the-update-sync-hosts)
  - [Board eraser, imported-time totals and audit fixes (every host)](#board-eraser-imported-time-totals-and-audit-fixes-every-host)
- [To 1.24.0](#to-1240)
- [To 1.23.2](#to-1232)
  - [Time entries survive their task](#time-entries-survive-their-task)
- [To 1.23.1](#to-1231)
- [To 1.23.0](#to-1230)
  - [Schema change for every host: archived tasks](#schema-change-for-every-host-archived-tasks)
  - [Schema change with `sync.enabled: true` only: the sync tables](#schema-change-with-syncenabled-true-only-the-sync-tables)
  - [Provider sync (opt-in)](#provider-sync-opt-in)
  - [Known unconfirmed ClickUp behaviour](#known-unconfirmed-clickup-behaviour)
  - [Task member pictures (opt-in)](#task-member-pictures-opt-in)
- [To 1.22.2](#to-1222)
- [To 1.22.1](#to-1221)
- [To 1.22.0](#to-1220)
- [To 1.21.0](#to-1210)
- [To 1.20.1](#to-1201)
- [To 1.20.0](#to-1200)
- [To 1.19.1](#to-1191)
- [To 1.19.0](#to-1190)
- [To 1.18.1](#to-1181)
- [To 1.18.0](#to-1180)
- [To 1.17.1](#to-1171)
- [To 1.17.0](#to-1170)
- [To 1.16.1](#to-1161)
- [To 1.16.0](#to-1160)
- [To 1.15.0](#to-1150)
- [To 1.14.1](#to-1141)
- [To 1.14.0](#to-1140)
- [To 1.13.1](#to-1131)
- [To 1.13.0](#to-1130)
- [To 1.12.0](#to-1120)
- [To 1.11.1](#to-1111)
- [To 1.11.0](#to-1110)
- [To 1.10.1](#to-1101)
- [To 1.10.0](#to-1100)
- [To 1.9.0](#to-190)
- [To 1.8.4](#to-184)
- [To 1.8.3](#to-183)
- [To 1.8.2](#to-182)
- [To 1.8.1](#to-181)
- [To 1.8.0](#to-180)
- [To 1.7.2](#to-172)
- [To 1.7.1](#to-171)
- [To 1.7.0](#to-170)
- [To 1.6.0](#to-160)
- [To 1.5.8](#to-158)
- [To 1.5.7](#to-157)
- [From 1.5.5 to 1.5.6](#from-155-to-156)
- [To 1.5.4](#to-154)
- [To 1.5.3](#to-153)
- [To 1.5.2](#to-152)
- [To 1.5.1](#to-151)
- [To 1.5.0](#to-150)
  - [Twig Extra Bundle (REQ-TWIG-004)](#twig-extra-bundle-req-twig-004)
  - [Twig-CS-Fixer (maintainers)](#twig-cs-fixer-maintainers)
- [1.4.0 (2026-08-03)](#140-2026-08-03)
  - [Install / update](#install--update)
  - [REQ-UI-002 allow_unauthenticated](#req-ui-002-allow_unauthenticated)
  - [Breaking changes](#breaking-changes)
- [1.3.1 (2026-07-30)](#131-2026-07-30)
  - [CSRF on kanban / bare POSTs (REQ-SEC-005)](#csrf-on-kanban--bare-posts-req-sec-005)
- [1.3.0 (2026-07-30)](#130-2026-07-30)
  - [Layout integration (REQ-UI-001)](#layout-integration-req-ui-001)
- [1.2.4 (2026-07-29)](#124-2026-07-29)
  - [Notes](#notes)
- [1.2.3 (2026-07-16)](#123-2026-07-16)
  - [Notes](#notes-1)
- [1.2.2 (2026-07-13)](#122-2026-07-13)
  - [Notes](#notes-2)
- [1.2.1 (2026-07-08)](#121-2026-07-08)
  - [Notes](#notes-3)
- [1.2.0 (2026-07-07)](#120-2026-07-07)
  - [New: task import](#new-task-import)
- [1.1.1 (2026-07-07)](#111-2026-07-07)
  - [Notes](#notes-4)
- [1.1.0 (2026-07-06)](#110-2026-07-06)
  - [If you use time tracking](#if-you-use-time-tracking)
  - [If you only use TaskBoard](#if-you-only-use-taskboard)
  - [Notes](#notes-5)
- [1.0.1 (2026-07-06)](#101-2026-07-06)
  - [Notes](#notes-6)
- [1.0.0 (2026-07-06)](#100-2026-07-06)
  - [Requirements](#requirements)
  - [Install](#install)
- [Future 1.x releases](#future-1x-releases)
  - [FormKitBundle (admin forms)](#formkitbundle-admin-forms)

## Unreleased

## To 3.35.1

From **3.35.0**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.35.0**: no schema change, no new configuration.

- **`SyncStatus::isTerminal()` is `true` for `Refused`**, and so is `terminal` in the JSON of
  `…/connection/progress/{runId}`. A host that reads `terminal` stops polling a refused run, as it should: nothing happens
  until someone resumes it. `isResumable()` is still `true`: to know that a run is over for good, ask
  `isTerminal() && !isResumable()`.
- **A sync with a time budget may stay `paused` for longer** when `sync.backlog.enabled` is on: the tasks are in and
  `lastSuccessAt` and the watermark are set, and the run goes on with the details left. Whoever chains the slices (the
  bundle's message handler and import plans do; a host's own loop on `SyncOptions::$timeBudgetSeconds`, as it already
  must) goes on until the report is not resumable. `SyncReport::completingDetails()` tells that state.
  - While it reads details, **a sync asked for goes on with that run**: `full`, `timeFrom` and the other options of a run's start
    have no effect, and tasks deleted at the source are archived by the next run. Cancel the run first if you need them now.
  - **A cancel does not take back a slice already queued** in your transport: handled later, it starts a new incremental run (a
    `SyncRequest` names a board, not a run). As before; the time in which it can happen is longer now.
  - **The default runner (`InlineSyncRunner`) sets no time budget**, so its runs end as before, with *Still pending* when details
    are left, and the next sync goes on. Import plans, and a `sync.runner` of your own that sets
    `SyncOptions::$timeBudgetSeconds`, read them to the end.
- **An adapter of your own that reads comment threads** (`ThreadedCommentProviderInterface`): `ReplyBudget::wants()` now also
  answers `false` for a thread an earlier read of the same version finished; ask it for each thread, and read first those of
  `ReplyBudget::misses()`. Without asking, a task with more threads than `sync.comments.max_reply_calls_per_run` counts an attempt
  per read that stores nothing new (`no_progress`), also after the task changed, and is left as unavailable after `sync.backlog.max_attempts`.
- **JSON of `…/connection/progress/{runId}`**: new keys `state`, `phase`, `phaseLabel`, `line`, `bar`, `totalKind`, `details`, `lastProgress` and
  `lastProgressAt`; the ones it had are the same. **`ConnectionBadgeProvider`** adds `view` and `refusal` to its data.
- **Import wizard**: a ticked space or folder together with one of its own lists now counts as one source (the space or folder)
  instead of being refused.
- **Reports**: new keys `progress` (`phase`, `left`, `at`), and `drainStalls`, `drainLeast`, `drainStored` and `caughtUp` in the cursor, new counters `backlog.due`,
  `backlog.dueUnits`, `backlog.units`, `backlog.since`, `backlog.until`, and `processed()` leaves out the tasks of the page whose
  files and comments are still being read.
- **Backlog rows of time in status** no longer carry `invalid_response`: the codes are `unexpected_status`,
  `unreadable_answer`, `nothing_asked_for` and `bad_request`.
- **Overridden templates keep working.** `_connection_progress`, `_connection_strip`, `_connection_badge` and
  `_import_plan_run` of a host that copied them show the numbers as before, and the link at the end instead of the new
  notices. To get them, wrap the content in `data-nowo-task-sync-region="…"` with its announcer and pass the `state` value (see
  `manage/connection.html.twig`). A copy of `_import_plan_preview` keeps its texts (`import_plan.preview.eta`, `total` and
  `confirm` are still there; the bundle's own template uses new keys with plural forms).
- **Overridden templates and the notices of a run that ended or is queued.** A host's copy keeps working, without them:
  - `connection`: new variables `queued` (bool: asked for, no worker started it yet) and `outcome` (`{status, text}` of a run
    that failed or was stopped, or null). While `queued` is true `refusal` is null, so a copy shows the message of the
    answer (*The refresh is queued.*) until the page is reloaded; to follow it, copy the element with
    `data-controller="nowo-task-board-sync-queued"`.
  - `connection_badge`: `sync.outcome` (`{status, text}` or null; the reason is there for managers only). A copy inside no
    `data-nowo-task-sync-region="…"` shows how the run ended in its status text, with the link to the page.
  - `_import_plan_run`: `progress.items` has each board's `created`, `updated` and `skipped`, and the sentence is their sum: a copy
    whose table reads `item.report` may show other numbers while a board is being read. `pendingItems` is new.
  - The tables have the classes `nowo-ui-table--cards` and `nowo-task-sync-table`, `data-nowo-ui-responsive="cards"` on their
    wrapper and `data-label` on their cells: a copy keeps its table as it was.
- **JSON**: `…/connection/progress/{runId}` has `outcome` (text or null), and `line` is how the run ended once `terminal` is true.
  The plan's progress JSON has `created`, `updated` and `skipped` per item.
- **`TaskBoardSyncService::run()` and `runLinked()` answer `rate_limited`, with `retryAfterSeconds`, also when the provider's limit
  is met at the first request**: it was `failed`, or a `RateLimitedException` from `run()` on a board not linked yet. A loop that
  goes on while `isResumable()` needs no change. `sync.error.rate_limited` now says to try again in a few minutes.
- **The sync history has a `failed` row for a run refused before it started** (or that code on the run it would have resumed, unless the refusal is about the user who asked). The
  report and the events are the same as before.
- **With the default runner a poll of the progress goes on with a run the provider asked to wait**, once the wait is over. Not with
  the run of a board an import plan is at, and not with one that was already waiting before this version: a sync of
  yours or the plan goes on with that one; or cancel it.
- **A run keeps *Add new only* and tracked time until it ends** (`createOnly`, `timeEntries`, `timeFrom`, `timeFallbackPerTask`, in the
  stored cursor): a sync that goes on with it ends it as it was started. For other options end it first with
  `TaskBoardSyncService::requestCancel()` (the connection page has *Cancel* while the run waits, not after it failed). An import
  with *Update changed* does that itself: it cancels an unfinished *Add new only* run and starts its own.
- **What *Add new only* leaves comes with the next sync that updates.** Before, the changes such a run skipped were read again only
  when the task changed once more. The first run that updates now reads once from where the first of those runs started (see
  [sync.md](sync.md#how-a-run-works)). **What earlier versions skipped is not known**: a board that was imported with *Add new only*
  needs one full refresh. The mark is the key `updatesLeftSince` of the connection's `options`; 3.35.0 ignores it.
- **A run reads the connection again once it holds the board's lock**: flush your own changes to a `TaskBoardConnection` before you
  call `run()` or `runLinked()`; what is not flushed is dropped.
- **An adapter of your own whose list has several passes**, each oldest update first, may say so with `RemoteTaskPage::$morePasses`
  (default `false`).
- **The answer of *Refresh* on a host with a worker** redirects to the connection page with `?queued=…` (a mark of that page,
  no right depends on it).
- **Overridden translations**: `import_plan.progress.summary` and `sync.error.backlog_pending` have plural forms on `%count%`; a
  text of your own without forms still works.

## To 3.35.0

From **3.34.1**:

```bash
composer update nowo-tech/task-board-bundle
```

**`security.allow_unauthenticated` as an environment variable** (`%env(bool:NAME)%`), directly or through a parameter: the
build now stops with `"nowo_task_board.security.allow_unauthenticated" must be a literal true or false`. The option counted as
`true` whatever the variable said, which turns off `security.access_checker`, `security.access_roles` and
`security.resource_scoping`. Remove the option, or write the value in the environment that needs it:

```yaml
when@dev:
    nowo_task_board:
        security:
            allow_unauthenticated: true # local demos only
```

**From now on users see only the boards they may reach, and get 403 elsewhere:** access follows `security.access_checker` or
`security.access_roles`, and `security.resource_scoping` (`true` by default) limits boards and tasks to their creator, members,
teams and `security.manage_roles`. Check the members of your boards before you deploy, and clear and warm up the cache of each
environment. Nothing to do when the option is unset, a literal or a `%parameter%` that holds a literal.

**No schema change** (no DDL on any platform): the new queries use the existing indexes (the time entries' and the
dependencies' task foreign keys, the parent foreign key and the 3.34 live-order indexes). No new required configuration.

What changes by default (`board.views.query: auto`, see [CONFIGURATION.md](CONFIGURATION.md)):

- The **Add task** dialog's parent and the **Add dependency** dialog's task are searched as the user types (UiKit
  combobox, `js/nowo-ui-combobox.js`, which the bundle's pages now load) on the new route `nowo_task_board_task_choices`
  (`routes.task_choices`, default `/api/taskboard/v1/board/{boardId}/task-choices`, session user, GET). The forms post
  `task_form[parentId]` / `task_dependency[taskId]` as hidden ids and `task_form[parentQuery]` / `task_dependency[search]`
  as text; the controller checks the pick again (same board, active, edit or view access). A host that overrides
  `manage/_add_task_modal.html.twig` or `manage/_task_dependency_dialog.html.twig` keeps the 3.34 lists (`pickers: auto`);
  set `board.views.pickers: remote` after updating the override (include `manage/_task_remote_picker.html.twig` when the
  form has `parentQuery`), or `choices` to keep the lists. A host page that embeds the task panel or these dialogs must
  load that script itself (`asset('js/nowo-ui-combobox.js', 'nowo_ui_kit')`); without it the field is plain text.
- **Check your firewalls for the new path.** The browser calls it with the session of the board pages:
  - a firewall or `access_control` rule that covers `/tools/task-board` only must cover it too;
  - a stateless or token firewall on `^/api` answers it with 401, and the picker shows that the search failed. Move the
    path under the board's (the tenant copies follow), or set `board.views.pickers: choices`:

    ```yaml
    nowo_task_board:
        routes:
            task_choices:
                path: /tools/task-board/board/{boardId}/task-choices
    ```
- **Your own `TaskRepositoryInterface`** (an alias or a decorator) keeps the 3.34 queries and lists by itself, unless it
  implements the new read ports: see [CONFIGURATION.md](CONFIGURATION.md#your-own-task-repository-since-335).
- With `board.cards.menu` resolved to `shared`, the **List's rows** print only their ⋮ toggle (as the board cards since
  3.34); a host override of `manage/_list_row_cells.html.twig` that prints `_task_menu.html.twig` keeps working.
- The **Gantt** day grid is a CSS background of each row (`--gantt-grid-marks`) instead of one cell per day and task:
  `.nowo-task-gantt__cell` is gone from the rows (the header keeps its day cells). Tokens
  `--nowo-task-gantt-day-line`, `-week-line`, `-today-bg`, `-weekend-bg`.
- **The List hides columns by the room each group has**, not by the window. Below 56rem of the group's width the *Tags*
  column is not shown, below 40rem *People* is not either; the other columns stay, and what does not fit scrolls inside
  the card. So a host application with a side panel may lose *Tags* also on a wide window, and on a phone *Priority*, the
  custom fields and the ⋮ menu, hidden before, are now reached by scrolling. To keep a column, set its token to
  `table-cell` (the title's least width is a token too):

  ```css
  :root {
      --nowo-task-list-tags-narrow: table-cell;
      --nowo-task-list-people-narrow: table-cell;
      --nowo-task-list-title-min-width: 16rem;
  }
  ```

  The same holds on paper: an upright A4 page is narrower than 56rem, so a printed List has no *Tags* column unless its
  token keeps it.

  Host CSS or tests that count cells of the totals row: its label no longer spans every column up to the times. A host
  copy of `manage/_list_row_cells.html.twig` keeps every column until its cells have the classes of the bundle's
  (`nowo-task-list__title-col`, `__people-col`, `__due-col`, `__priority-col`, `__tags-col`); a copy of
  `manage/list.html.twig` hides none.
- The BOARD_ACCESS_CHECK `view` verdict is asked **once per request** per user and board (dropped after each flush and
  on a new token; asked every time while a transaction is open on a connection of DoctrineBundle). When the answer changes inside
  one request without a flush (a membership written with DBAL or bulk DQL), call `TaskBoardAccessVerdicts::forget()` after
  the write, once its transaction has ended. The manage, column, import
  and connection events are still dispatched every time, after that kept view verdict.
- The Task API decides the parents, subtasks and dependencies of a page together: the reach of each board once, and one
  TASK_ACCESS_CHECK per task (before: one per relation).

**Custom field values left by earlier moves.** The default targets offer boards of the same tenant only, so this concerns a
host with its own `TaskBoardTargetsInterface`, or one that calls `TaskMoverInterface` itself. A task moved to another tenant
before 3.35.0 kept the values of the first tenant's shared fields. They stay in the table, and the lists, search, exports
and the Task API no longer read them; the personal data export and erasure (`TaskCustomFieldPersonalData`) still do. They
are read again if the task goes back to a board of that tenant (a value set meanwhile in the field of the same name and
type wins), and go with the task or the field. Nothing to run.

The activity travels with the task, as before: rows written before the move still show the values they recorded. Only the
rows of the values the move itself drops are without a value.

**UiKit.** The constraint stays `^2.86`; **2.95.0 is recommended**: the ⋮ menus now open in the browser's top layer, and
that version places an open panel again when it grows (a submenu that unfolds near the bottom of the window). With an older
one the panel keeps the place it opened in.

**Who may read what** is the rule of 3.34.1, also in the new queries: the previous / next steps, their totals and the
subtask counters and the pickers cover the tasks the person may read. The Gantt draws every task of a board the person may
open, as in 3.34.1, and links only tasks it draws. With a TASK_ACCESS_CHECK
listener, implement `security.access_batch`: else a task page loads the board's tasks to ask it about each one (as 3.34.1
did). The hook is not asked about a board the person may not view; there each task goes through its events. With the hook
configured the titles stored in old activity rows follow UPGRADING, To 3.34.1, as with a listener.

New, optional: `TaskBoardAccessBatchInterface` (`security.access_batch`), `TaskTimeTotalsInterface`,
`TaskDependencyLinksInterface`, `TaskPageTreeInterface`, `TaskChoiceSearchInterface` (Doctrine defaults), and
`board.views.list.progressive`. `board.views.query: legacy` restores the 3.34 queries of the List, the
Gantt and the task page, and the 3.34 pickers; the @mention candidates (one query), the request's board verdicts and the
List's shared menu (`board.cards.menu: inline` turns it off) stay. Above `board.max_tasks` the subtask tree of a task page
now holds every subtask, also those 3.34 left out.

## To 3.34.1

From **3.34.0**:

```bash
composer update nowo-tech/task-board-bundle
```

**Schema.** None: the existing `context` column of the task history is used. No new configuration.

**The activity.** From this version a row that names another task (a dependency added or removed, a new parent, the
source of a copy) keeps that task's id, and shows its current title to a person who may read the task and "another task"
to anybody else, and when the task was deleted or is in the trash.

**Rows written before** hold only a title:

| Row | Shown as |
| --- | --- |
| Dependency added | The title, when the task still has exactly one dependency with that relation, title and moment, and the person may read its task; else "another task" |
| Dependency removed | "another task" |
| New parent | The new parent as above (its id was already stored); the previous parent as "another task" |
| Duplicated from | As above (the id was already stored) |

When nothing hides a board or task from the person (no tenancy, no listener of `BOARD_ACCESS_CHECK` or
`TASK_ACCESS_CHECK`, and every board open to them) the stored titles are shown as before. No row is rewritten.

**The task page.** The previous / next and subtask steps, the parents above the title, the subtask tree, its counters and
the subtasks' sum of time are those of the tasks the person may read. A subtask they may not read is left out with its
branch; a parent they may not read is left out of the path, and there are no subtask steps under it. Nobody who may read
the whole board sees a difference.

**Task API v2.** `parent` is null for a parent the token may not open (before: its id), so a *My tasks* token gets null
when the parent is not one of its own tasks. A client that rebuilds a tree from `parent` treats such a task as a top-level
one. Sending that null back changes nothing while the token may not open the parent: the task
stays under it. Once the token may open the parent, or with another token that may, the same null detaches the task: send
`parent` only to change it. The id of such a parent in an update is
answered as an unknown id (404 `ACCESS_001`). To detach the task, use a token that may open the parent.

**Templates.** No variable is removed. The task page and panel get two new ones, `taskRelations` (the dependencies and
history references this person may read) and `taskAncestors` (the parents they may read), and `taskTree`, `taskNavigation`,
`subtaskTotal`, `subtaskDone`, `subtaskProgress` and `subtaskDeviation` now cover the tasks this person may read. A
template that walks `task.parent`, `task.subtasks`, `task.outgoingDependencies`, `task.incomingDependencies` or
`task.changeHistory` itself applies no access rule: use the variables, or `nowo_task_board_ancestors(task)`,
`nowo_task_board_subtask_nodes(task.subtasks)` and `nowo_task_board_task_relations(task)`, which do.
`nowo_task_board_subtask_progress(task)` still counts every stored subtask.

A host application that keeps a full copy of one of these takes the new version over: `manage/_task_blocks.html.twig`, `manage/_task_dependencies_section.html.twig`,
`manage/_task_history_section.html.twig` and `manage/task_move.html.twig`. **A full copy of the old history section prints
`entry.context`, which now holds the other task's id**: in a dependency row it is `<relation> task:<id>`, so read
`relation` from the row's reference (`taskRelations.history[entry.id]`, or
`nowo_task_board_task_relations(task).history[entry.id]`). A template that wraps or extends them needs no change.

**A dependency service built by hand.** Give `TaskDependencyManager` its new last argument, `TaskRelationAccess`; without
it a cycle is always told as one. The exception has a new `reason`, `invalid`.

**Code that reads the history.** The `context` of `dependency_added` and `dependency_removed` rows starts with the
relation, followed by ` task:<id>`; that of `parent` rows may end with ` from:<id>`. `Support\TaskReferenceContext` reads
both the old and the new form. A `history.cause_labeler` and a direct reader of the table receive the stored values: apply
your own access rules before showing them.

**Code that previews a copy.** `TaskCopier::preview()` counts, with an actor, only the dependencies that person may read:
give `preview()` the same actor as `copy()` when you pass its fingerprint on.

## To 3.34.0

From **3.33.0**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.33.0** (planned 3.34.0: board cards and member e-mail privacy):

**Schema.** Generate and run a migration for the new indexes on `task_board_tasks` (`doctrine:migrations:diff`), or
write it by hand with the DDL below: `task_board_tasks_board_live_order_idx` and `task_board_tasks_column_live_order_idx`
everywhere, and on PostgreSQL only the partial `task_board_tasks_column_live_order_pg_idx`. The bundle maps the partial
index's predicate exactly as PostgreSQL reports it back, so a hand-written migration must use that text too (DBAL compares
it as text: any other spelling is dropped and created again on every diff). MySQL, MariaDB and SQLite get no partial
index. `task_board_tasks_board_idx` and `task_board_tasks_board_archived_idx` stay in 3.x and are dropped in 4.0 (they
are prefixes of the new board index). No new required configuration. (The table name is `table_names.tasks`.)

With the trash on (`trash.enabled: true`):

```sql
-- MySQL / MariaDB
CREATE INDEX task_board_tasks_board_live_order_idx ON task_board_tasks (board_id, archived_at, trashed_at, position, created_at, id);
CREATE INDEX task_board_tasks_column_live_order_idx ON task_board_tasks (column_id, archived_at, trashed_at, position, created_at, id);
-- PostgreSQL
CREATE INDEX task_board_tasks_board_live_order_idx ON task_board_tasks (board_id, archived_at, trashed_at, position, created_at, id);
CREATE INDEX task_board_tasks_column_live_order_idx ON task_board_tasks (column_id, archived_at, trashed_at, position, created_at, id);
CREATE INDEX task_board_tasks_column_live_order_pg_idx ON task_board_tasks (column_id, position, created_at, id) WHERE ((archived_at IS NULL) AND (trashed_at IS NULL));
```

With the trash off (the default):

```sql
-- MySQL / MariaDB
CREATE INDEX task_board_tasks_board_live_order_idx ON task_board_tasks (board_id, archived_at, position, created_at, id);
CREATE INDEX task_board_tasks_column_live_order_idx ON task_board_tasks (column_id, archived_at, position, created_at, id);
-- PostgreSQL
CREATE INDEX task_board_tasks_board_live_order_idx ON task_board_tasks (board_id, archived_at, position, created_at, id);
CREATE INDEX task_board_tasks_column_live_order_idx ON task_board_tasks (column_id, archived_at, position, created_at, id);
CREATE INDEX task_board_tasks_column_live_order_pg_idx ON task_board_tasks (column_id, position, created_at, id) WHERE (archived_at IS NULL);
```

Turning the trash on later changes the three indexes: drop them and create the trash-on versions in the same migration
that adds `trashed_at`.

**Foreign-key index order (MySQL 9.x).** MySQL 9.x with foreign keys checked in the SQL layer
(`innodb_native_foreign_keys=OFF`) checks a child row through the first index led by the key's column, and skips the
check when that index is composite and the row has NULL in one of its later columns. MySQL lists every unique index
ahead of the plain ones. So 3.34.0:

- names the foreign-key index of `task_board_tasks.column_id` (`task_board_tasks_column_idx`) and lists it ahead of
  the live-order index. `doctrine:migrations:diff` renames the index Doctrine had generated for `column_id`
  (`IDX_B4902F8EBE8E8ED5` with the default table name; another hash with another `table_names.tasks`). A hand-written
  migration of a new table must list `task_board_tasks_column_idx` before `task_board_tasks_column_live_order_idx`
  in `CREATE TABLE`, or create it first with `CREATE INDEX`.
- turns the unique index of the custom fields around: `uniq_task_board_custom_fields_source` is now
  `(source_ref, board_id)`, no longer `(board_id, source_ref)`. Since 3.3.0, on MySQL 9.x, a field without a
  `source_ref` (every field created on the Custom fields page) could keep a `board_id` whose board was gone.

Check for such fields first, and delete them (a field of a deleted board is deleted with it: `ON DELETE CASCADE`;
their values go with them):

```sql
-- every platform
SELECT id, board_id FROM task_board_custom_fields
 WHERE board_id IS NOT NULL AND board_id NOT IN (SELECT id FROM task_board_boards);
DELETE FROM task_board_custom_fields
 WHERE board_id IS NOT NULL AND board_id NOT IN (SELECT id FROM task_board_boards);
```

Then, by hand if you do not generate the migration:

```sql
-- MySQL / MariaDB (keep the board_id foreign-key index, IDX_E928CA7DE7EC5785 with the default names)
ALTER TABLE task_board_tasks RENAME INDEX IDX_B4902F8EBE8E8ED5 TO task_board_tasks_column_idx;
ALTER TABLE task_board_custom_fields DROP INDEX uniq_task_board_custom_fields_source,
  ADD UNIQUE INDEX uniq_task_board_custom_fields_source (source_ref, board_id);
-- PostgreSQL
ALTER INDEX idx_b4902f8ebe8e8ed5 RENAME TO task_board_tasks_column_idx;
DROP INDEX uniq_task_board_custom_fields_source;
CREATE UNIQUE INDEX uniq_task_board_custom_fields_source ON task_board_custom_fields (source_ref, board_id);
-- SQLite
DROP INDEX IDX_B4902F8EBE8E8ED5;
CREATE INDEX task_board_tasks_column_idx ON task_board_tasks (column_id);
DROP INDEX uniq_task_board_custom_fields_source;
CREATE UNIQUE INDEX uniq_task_board_custom_fields_source ON task_board_custom_fields (source_ref, board_id);
```

A host's own tables on MySQL 9.x: keep the single-column foreign-key index first, and do not lead a unique index with a
foreign-key column followed by a nullable one.

**Board cards.**

- The board page loads every top-level card up to `board.cards.max` (5000), no longer `board.max_tasks` (list, Gantt
  and task pages keep it). `board.cards.query: legacy` restores the 3.33 board.
- `board.cards.model: auto` reads the cards as views (`BoardCardView`) unless the host overrides
  `manage/board`, `_board_column`, `_task_card`, `_task_member_avatar`, `_task_member_label` or `_task_menu`
  (in `templates/bundles/NowoTaskBoardBundle` or a Twig path of the `NowoTaskBoardBundle` namespace), sets
  `templates.board`, or turns on `sync.creator.on_cards`; then it keeps entities. A template override that reads
  entity-only methods on `task` (description, comments, documents, `getMembers()` collection methods, `getCreator()`)
  must either keep `model: entity` or switch to the view getters. In view mode `task.description` is `null` (with a
  deprecation) and an unnamed member reads "Unnamed member" to others; the signed-in person still sees their own e-mail
  (read from the session's user, not from the `MemberCard`, which carries none). Since audit ZRO-L4 a `user_class` that
  maps neither `displayName` nor `fullName` (a name from a computed getter) has its people shown on the board hydrated
  and named by `UserLabel::name()`, as in entity mode; implement `member_card_directory` to avoid loading them.
- A host that decorates `TaskRepositoryInterface` with its own repository that does not implement
  `BoardCardRepositoryInterface` keeps the entity board (legacy path) automatically. To get read-model cards, implement
  that interface (or delegate to `DoctrineOrmTaskRepository`).
- On the board page `TaskAccessCheckEvent::getTaskSnapshot()` can be built from a `BoardCardView` (no task entity is
  loaded): listeners that only read `getBoardId()`, `getTenantKey()`, `getSubject()`, `getTaskId()` and `getAction()`
  need no change; with a view, `getTaskSnapshot()->externalId` is `null`.
- `member_card_directory`: a service id of a `MemberCardDirectoryInterface` when the host's people are not the
  `user_class` entity (it must never read credential columns).
- `board.cards.menu: auto` prints the menu once per page (`shared`) unless the host overrides `_task_menu` or
  `_task_card`. Scripts or tests that read card menu entries from the server HTML must build the menu first (hover,
  focus or right-click the card) or set `board.cards.menu: inline`. `shared` calls the task, task_move, task_duplicate
  and task_move_board routes with `taskId: '__TASK__'`. With `auto` (the default) a host that remaps one of them with a
  `taskId` requirement that refuses `__TASK__` (digits or UUID; an exception with `strict_requirements: true`, an
  empty path with `false`) gets `inline` automatically (audit ZRO-v-L2); with an explicit `shared` such a host must
  switch to `inline` itself. The move URL needs nothing: when the `task_move` route refuses `__TASK__` the board prints no
  `data-nowo-task-board-move-url-template` and every card its own `data-move-url`, in either mode (audit ZRO-L3). An
  overridden card that wants `shared` includes `_task_menu_toggle.html.twig` when
  `nowo_task_board_ui.board_cards.menu == 'shared'`, and prints `data-move-url` when
  `nowo_task_board_task_path_template_refused('task_move')`. Readers of `data-move-url` use the board's
  `data-nowo-task-board-move-url-template` (falling back to the card's).
- A host test that asserts the exact redirect after creating a task from the board now sees `#nowo-task-card-<id>`.
  A host's own move client may send `placement=end`.
- A host that overrides `_board_column.html.twig` and wants progressive loading keeps the controller attributes, the
  targets (`list`, `more`, `status`, `error`), the `-more-label-value` / `-loading-label-value` values and
  `id="nowo-task-card-<id>"` on cards.
- Rebuild or republish the bundle assets (`task-board.js`, `task-board.css`).

**Task query port.** `findTasks()` / `findTasksByIds()` return what the database holds: a change to a loaded task that
has not been flushed is not reflected. `TaskView` gains a trailing `descriptionLoaded` argument (hosts that build
`TaskView` need no change). `TaskCriteria::withoutDescription()` is for callers that never show the description.

**Privacy (behaviour change).** Labels, pickers, activity and the API no longer show another member's e-mail.

- A member without a display or full name reads "Unnamed member" in the UI and `#<id>` in stored activity and
  snapshots; pickers no longer append "(email)"; header search initials of an unnamed member are "?". Tests or host
  code that compared labels or snapshots to e-mails compare to the name.
- Task API `email` is `null` except on the viewer's own profile (the key stays).
- `TaskTimeEntrySnapshotPurger::forgetUserName()` takes the user object (read before the account is deleted) and then
  clears both the 3.34 name and the label stored before 3.34 (the e-mail of a user without a name). Called with a
  string it clears that name only: pass the stored name (`UserLabel::display($user)`), and the old e-mail in a second
  call for rows written before 3.34.
- Host listeners and ports: a name or member history value stored as an e-mail before 3.34 is `null` in the snapshots
  (`TaskSnapshot::$creatorName`, `TaskCommentSnapshot::$authorName`, `TaskChangeSnapshot::$userName` / member
  `oldValue` / `newValue`, `TaskQuestionSnapshot::$askedByName` / `$withdrawnByName`,
  `TaskQuestionAnswerSnapshot::$answeredByName`, `TaskBoardSnapshot::$creatorName`), in the AuditKit timeline
  (`actor_name`, member `from` / `to`) and in the API's `asked_by.name` / `answered_by.name` / `withdrawn.by.name`;
  the ids stay. Run `nowo:task-board:redact-member-emails` to replace them with names at rest.
- Host code that used `UserLabel::of()` or `option()` for output uses `UserLabel::display()`; `option()` is now the
  name only. `of()` is for matching only.
- Names stored as e-mails before 3.34 are masked on render (`nowo_task_board_safe_label`); run
  `bin/console nowo:task-board:redact-member-emails` once to rewrite them at rest.
- Exception (owner Q8): the remote provider person's e-mail stays on the sync People mapping page for board managers.

**Beacon adoption (3.34.0).**

1. Migration for the three indexes; deploy the rebuilt assets.
2. `deploy-prod.sh`: run `bin/console nowo:task-board:redact-member-emails` once after the migrations (idempotent;
   `--dry-run` previews; after an interruption rerun with `--after=<last cursor printed>`).
3. `BeaconTaskApiMembers`: pass each member's e-mail only for the viewer (the bundle masks it already; this fixes the
   source). `GeneralBoardShareForm` co-member labels: display name only, " (#n)" for duplicates.
   `TaskApiTokenNotifier` `%actor%`: display name.
4. `TopLevelBoardTaskRepository` (decorates `DoctrineOrmTaskRepository`, no `BoardCardRepositoryInterface`) keeps the
   board on the legacy path, so Beacon's stopgap behaves as today. On adoption delete the decorator, `BoardPage`,
   `BoardSubtaskCounts`, `BoardCardProgress` and its extension, the `_task_card` wrapper and their `services.yaml`
   entry; then `board.cards.progressive: true` is available (Beacon's `first_batch` maps to
   `board.cards.first_batch`). Optionally `BeaconMemberCards` as `member_card_directory`.
5. `DuePassedAutomations::overdue()`: add `->withoutDescription()`, and stop its `do … while` loop when
   `count($page) < TaskCriteria::MAX_LIMIT` (saves an empty `findTasks()` plus `countTasks()` per run).
6. Optional: `board.cards.progressive: true` (and `prefetch`); long columns can opt in to
   `--nowo-task-card-content-visibility: auto` where no non-top-layer card UI would be clipped. Update any test that
   pins the create redirect. Measure the board HTML before and after (`curl … | wc -c`) and check the drawer still
   opens from `data-task-panel-url` and the right-click / Shift+F10 / long-press menus show the same entries.

## To 3.33.0

From **3.32.0**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema change and no new required configuration; UiKit stays `^2.86`. Every new option (`web_ui.add_task.*`,
`board.add_column_display`, `board.description_lines`, `board.description_placement`) defaults to the 3.32 output. What
changes for everyone:

- **Column label.** `task_board.form.task.column` reads *Column* (*Columna*, *Spalte*, *Colonne*, *Colonna*, *Kolom*,
  *Coluna*). A host override of the key still wins; tests that assert "Column ID" must be updated.
- **Edit column title.** `task_board.board.edit_column_title` and `task_board.board.edit_column_named` quote the name
  (`Edit column “%column%”`). Drop your own override if it only added the quotes.
- **Quick add into a column that requires fields** (with `column_transition_requirements` only). Enter or the button
  opens the Add task dialog with the first line (the other lines stay in the box); the hint is
  `task_board.quick_add.requires_fields`. A post of such a quick add answers `303` to
  `task_new?column=<id>&taskTitle=<first line>` instead of flashing "fields required" and going back.
- **Edit column dialog markup** (`_column_fields.html.twig`, `_edit_column_modal.html.twig`). The delete help moved from
  the body into the footer, inside `.nowo-task-column-delete` (`data-testid="nowo-task-column-delete"`) with the button
  `data-testid="nowo-task-column-delete-button"`; the button is `btn_secondary` + `nowo-task-btn--danger-outline` (no
  longer `btn_danger` + `nowo-task-btn-danger`). *People only* is wrapped in `.nowo-task-field__check` with its own
  `<label>`. Forks of these templates can be removed; e2e selectors move to the new test ids.
- **Dialog page without JavaScript** (`manage/dialog/page.html.twig`). The dialog rules apply to
  `.nowo-task-dialog-page` too (`:is(.nowo-task-dialog--native, .nowo-task-dialog-page) …`); *Back*'s paragraph has
  `nowo-task-dialog-page__back`; the Add task footer's Cancel is the shared `dialog/_cancel.html.twig` (a link back on
  the page, the close button in the dialog).
- **CSS.** `.nowo-task-dialog__danger-help` is `flex: none` (was `flex: 1 1 14rem`); the custom colour input of a picker
  is round (`.nowo-task-picker .nowo-task-picker__custom`). A host rule that relied on the old shapes may need a look.

Beacon adoption: set `web_ui.add_task.layout: grouped`, `board.add_column_display: icon_text`,
`board.description_lines: 2`, `board.description_placement: content` as wanted, then remove the `_tasks.scss` blocks,
the column-label override, the `::after { content: attr(aria-label) }` of Add column, the plain-text description copy in
`tasks/layout.html.twig`, the forks of `_column_fields` / `_edit_column_modal`, the `edit_column_title` overrides and
`.beacon-column-humans-only`, `.beacon-column-delete*`, `.beacon-btn-danger-outline`. With UiKit 2.93,
`nowo_ui_kit.theme.pages.list.card_primary_action: never` removes `nowo-task-board-new-card` (Trash (N) and the empty
state's button stay).

## To 3.32.0

From **3.31.1**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.31.1**: no BC break.

```bash
composer update nowo-tech/task-board-bundle
```

- **Multi-board label facet.** New port `MultiBoardLabelFacetInterface` (extends `MultiBoardTaskHierarchyInterface`,
  autowirable alias of the bundle's `MultiBoardTaskList`) with `labelFacet()`, which returns `MultiBoardLabelFacet`
  (`labels`, `partial`, `scanned`). `labels()` keeps its signature and output. A host that implements the tree port
  itself needs no change; implement the new port only to offer the facet.
- **Sub-task counts in a flat page.** `page()` without `topLevelOnly` now fills `MultiBoardTaskRow::$subtaskCount`
  (one more grouped query per page) and the new `MultiBoardTaskRow::$hierarchyFilled` (default false; false in the
  export). Code that read `subtaskCount` as always 0 outside tree mode should read `hierarchyFilled` first.
- **Task API: field definitions.** `GET /v2/list/{id}/field` (`TaskApiReadOperations::allBoardFields()`) now asks the
  level of `GET /v2/list/{id}` (*My tasks* and up) instead of *Read*. It still answers only for a board within reach
  (404 otherwise) and returns definitions only, never a task's value. Hosts that relied on *My tasks* tokens getting
  403 `TOKEN_001` there should expect 200. *My tasks* tokens now receive the field definitions of every board they can
  view, including every option name of native and synced dropdown/labels fields, even fields none of their own tasks
  carry; hosts handing *My tasks* tokens to guests should take that into account. `TaskApiReadOperations::boardFields()`
  is deprecated in favour of `allBoardFields()` (its level is unchanged).
- **Sync backlog.** When both halves of a refused bulk status-history chunk are refused, the task asked alone in each
  half is now drawn at random (it was the first task). Nothing to change.

## To 3.31.1

From **3.31.0**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 3.31.0

From **3.30.0**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.30.0**: no BC break; one opt-in table (below). Aiming at the next minor.

### ClickUp complete import: backlog, raw archive, read port

- **`sync.backlog`** (off by default). Off, nothing changes: no table mapping, no drain, no "Still pending" section. On,
  the per-run caps (`watchers.max_detail_calls_per_run`, `comments.max_reply_calls_per_run`, `max_comments_per_task`,
  `checklists.max_items_per_run`, `status_history.max_calls_per_run`, `time_entries.fallback_max_tasks_per_run`) become
  budgets: the rest goes to `task_board_sync_backlog` and every run drains it (`max_items_per_run`, `max_attempts`,
  `retry_seconds`). With ClickUp, time in status is then read 100 tasks per request at the end of the run. Create the
  table (below) **before** turning it on. See [sync](sync.md#backlog-since-3310).
- **`sync.raw_archive.service`** (none by default): a `SyncRawArchiveInterface` service that keeps descriptions and
  comment bodies over the size limits whole; it must delete everything of a connection in `forgetConnection()`. See
  [sync](sync.md#raw-archive-since-3310).
- **`ClickUpReadInterface`**: a new public service (GET-only reads on a tenant's ClickUp connection, on the shared
  budget). See [sync](sync.md#clickup-read-port-since-3310).
- A provider adapter that implemented `StatusHistoryProviderInterface` keeps working; the new
  `BulkStatusHistoryProviderInterface` (one request for up to 100 tasks) is optional. `ProviderHttpClient` now throws
  `ProviderBadRequestException` (a subclass of `ProviderException`, still `invalid_response`) for a `400`.

### Schema change when you turn the backlog on

Only with `sync.enabled` and `sync.backlog.enabled`. A new table; nothing else changes.

```sql
-- MySQL / MariaDB
CREATE TABLE task_board_sync_backlog (id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, item_id VARCHAR(128) NOT NULL, scope_key VARCHAR(128) NOT NULL, cursor_value VARCHAR(255) DEFAULT NULL, remote_marker VARCHAR(64) DEFAULT NULL, state VARCHAR(16) NOT NULL, attempts INT NOT NULL, last_error_code VARCHAR(32) DEFAULT NULL, next_attempt_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_backlog_due (connection_id, state, created_at), UNIQUE INDEX uniq_task_board_sync_backlog_item (connection_id, kind, item_id, scope_key), INDEX IDX_CA1F59CCDD03F01 (connection_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_sync_backlog ADD CONSTRAINT FK_CA1F59CCDD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE;
-- PostgreSQL
CREATE TABLE task_board_sync_backlog (id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, item_id VARCHAR(128) NOT NULL, scope_key VARCHAR(128) NOT NULL, cursor_value VARCHAR(255) DEFAULT NULL, remote_marker VARCHAR(64) DEFAULT NULL, state VARCHAR(16) NOT NULL, attempts INT NOT NULL, last_error_code VARCHAR(32) DEFAULT NULL, next_attempt_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, connection_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_backlog_due ON task_board_sync_backlog (connection_id, state, created_at);
CREATE UNIQUE INDEX uniq_task_board_sync_backlog_item ON task_board_sync_backlog (connection_id, kind, item_id, scope_key);
CREATE INDEX IDX_CA1F59CCDD03F01 ON task_board_sync_backlog (connection_id);
ALTER TABLE task_board_sync_backlog ADD CONSTRAINT FK_CA1F59CCDD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE NOT DEFERRABLE;
-- SQLite
CREATE TABLE task_board_sync_backlog (id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, item_id VARCHAR(128) NOT NULL, scope_key VARCHAR(128) NOT NULL, cursor_value VARCHAR(255) DEFAULT NULL, remote_marker VARCHAR(64) DEFAULT NULL, state VARCHAR(16) NOT NULL, attempts INTEGER NOT NULL, last_error_code VARCHAR(32) DEFAULT NULL, next_attempt_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_CA1F59CCDD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE INDEX idx_task_board_sync_backlog_due ON task_board_sync_backlog (connection_id, state, created_at);
CREATE UNIQUE INDEX uniq_task_board_sync_backlog_item ON task_board_sync_backlog (connection_id, kind, item_id, scope_key);
CREATE INDEX IDX_CA1F59CCDD03F01 ON task_board_sync_backlog (connection_id);
```

## To 3.30.0

From **3.29.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Aiming at **3.30.0** (from **3.29.0**: `composer update nowo-tech/task-board-bundle`). No schema change; no
configuration change is required.

- **Client API: `descriptionSource`.** Every TaskDetail gains the key `descriptionSource` (`string|null`): the stored
  Markdown for a call with `task-board:write` whose person may edit the task, else `null`; `GET me` has
  `features.descriptionSource: true`. Additive: `description` (tokens/1) and the lists are unchanged. A host whose
  `TASK_ACCESS_CHECK` listener marks tasks read-only already withholds it. See
  [CLIENT-API](CLIENT-API.md#descriptionsource-since-3300) and [SECURITY](SECURITY.md#client-api-descriptionsource-since-3300).
- **Multi-board tree.** `MultiBoardTaskHierarchyInterface` (3.29.0) gains `childrenPage()`, which returns
  `MultiBoardTaskChildren` (`rows`, `capped`). The bundle's `MultiBoardTaskList` implements it; a host that implements
  the interface itself adds the method (it may return `new MultiBoardTaskChildren($this->children(...))`). The tree
  page's `partial` is now also true when a match lies deeper than the tree follows (a client that showed `partial` as
  "counts may be short" needs no change). Tree calls make one more query (the boards that hold a cross-board parent)
  and one more for the deep-match check, and bind far fewer parameters when few boards hold a cross-board parent. The
  "keep `multi_board.max_boards` at most 1500 on SQLite" advice of 3.29.0 still holds when many boards of a scope hold
  cross-board parents (the cross-board list is bound once per level: about 33 000 parameters at 2000 boards and depth
  10); otherwise 2000 fits.
- **`routes.my_questions.host_path`** (new, default `null`): set it to move the host-level *My open questions* route
  only; tenant copies keep `routes.my_questions.path`. The route name stays, so links follow; if the old path was
  published, redirect it (301) in the host.

## To 3.29.0

From **3.28.1**:

```bash
composer update nowo-tech/task-board-bundle
```

Aiming at **3.29.0**. No BC break, no schema change.

### Task hierarchy in the multi-board list

Beacon spec 326 §1. New port `MultiBoardTaskHierarchyInterface` (extends `MultiBoardTaskListInterface`, autowirable,
implemented by the bundle's `MultiBoardTaskList`): `page()` with `MultiBoardTaskFilter::withTopLevelOnly()`,
`children()` and `labels()`. Usage and limits: [USAGE](USAGE.md#task-hierarchy-since-329).

- **Values.** New trailing, optional constructor arguments: `MultiBoardTaskFilter` (`topLevelOnly`, `number`),
  `MultiBoardTaskRow` (`subtaskCount`, `subtaskMatchCount`, `matches`, `matchingChildIds`, `columnType`,
  `columnColor`), `MultiBoardTaskPage` (`matchCount`, `total` when omitted) and `MultiBoardBoard` (`numberPrefix`).
  Code that builds them positionally keeps working. `MultiBoardTaskFilter::SORTS` gains `column_type` and `assignee`,
  and `fromQuery()` reads `number` (never `topLevelOnly`, which the host sets).
- **`parentId`.** `MultiBoardTaskRow::$parentId` now follows the same visibility rules as the rows of the list: it is
  null when the parent is archived, trashed or outside the boards the list reads. With `topLevelOnly` such a task is a
  top-level row.
- **Search.** `q=<PREFIX>-<n>` (for example `WEB-42`) also finds task n of the boards of the list whose numbering prefix
  is `WEB`, as `#42` finds number 42.
- **Page.** The bundle's list keeps its flat rows; its Assignees header now sorts (`sort=assignee`), and
  `sort=column_type` is accepted from the URL.
- **Depth.** The tree follows `min(max_subtask_depth ?? 7, 10)` levels; no new option.
- **Internal** (`@internal`): `DoctrineMultiBoardTaskQuery::columnNames()` became `columns()`; the row queries take an
  optional `MultiBoardQueryContext`.

**Schema.** No change: Doctrine's mapping already indexes the `parent_id` foreign key of `task_board_tasks`, which the
sub-task counts use. A hand-written schema without any index on that column needs one (the same statement on MySQL,
MariaDB, PostgreSQL and SQLite):

```sql
CREATE INDEX task_board_tasks_parent_idx ON task_board_tasks (parent_id);
```

## To 3.28.1

From **3.28.0**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 3.28.0

From **3.27.0**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.27.0**: no BC break; one opt-in table (below).

- A host task repository aliased to `TaskRepositoryInterface` may also implement the new
  `Repository\ReloadableTaskRepositoryInterface::reload(Task): ?Task`, so that a refused save from the task panel
  answers the task as stored; without it the panel keeps the loaded copy, as before.

### Sync diagnostics (ClickUp P0)

New opt-in `sync.diagnostics` (`enabled: false`, `mode: shape|redacted`, `samples_per_kind: 5`, `ttl_days: 7`). Off,
nothing changes: no table, no route, no panel. On, a manager may start a **diagnostic run** from the connection page
("Verification" → "Diagnostic run") or with `nowo:task-board:sync <boardId> --diagnose [--format=json]`: a few
read-only provider calls under the board's sync lock, nothing imported, whose answers are kept as shapes (key paths and
types, lower snake case keys only; `redacted` also keeps values with text cut to 40 characters and ids, tokens
(also pasted into a text), secrets, e-mails, people and custom field values other than numbers, dates and option ids
removed; known limit: other text keeps its first 40 characters, so use `shape` where that is not wanted) for
`ttl_days`; a connection keeps only its latest run. The panel shows the checks V1–V13, a JSON download
(`…/connection/diagnostics.json`) and "Delete samples". New routes `routes.board_connection_diagnose`,
`routes.board_connection_diagnostics` and `routes.board_connection_diagnostics_delete`; a host that lists its routes
or overrides `manage/_connection_diagnostics.html.twig` adds the third (variable `diagnostics.deleteForm`).

- `ProviderCredential` takes an optional 4th argument `?ResponseCaptureInterface $capture` (`withCapture()`); a
  host provider may call `$credential->capture?->observe($path, $query, $data)` after each read to feed the panel.
- ClickUp's completeness report lists `time_spent` as "not supported" (it was listed as imported, but no value was
  stored).
- The samples go with the connection (unlink), with every person forgotten from the connection's directory, with
  "Delete samples" and after `ttl_days` (on the next diagnostic or sync run). What is kept, who sees it and when it
  goes: [SECURITY.md](SECURITY.md#sync-diagnostics-3280).

### Schema change when you turn diagnostics on

Only with `sync.enabled` and `sync.diagnostics.enabled`. A new table; nothing else changes.

```sql
-- MySQL / MariaDB
CREATE TABLE task_board_sync_captures (id VARCHAR(36) NOT NULL, run_id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, position SMALLINT NOT NULL, endpoint VARCHAR(191) NOT NULL, mode VARCHAR(16) NOT NULL, payload JSON NOT NULL, truncated TINYINT NOT NULL, created_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_captures_created (created_at), UNIQUE INDEX uniq_task_board_sync_captures_sample (connection_id, run_id, kind, position), INDEX IDX_29976485DD03F01 (connection_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_sync_captures ADD CONSTRAINT FK_29976485DD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE;
-- PostgreSQL
CREATE TABLE task_board_sync_captures (id VARCHAR(36) NOT NULL, run_id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, position SMALLINT NOT NULL, endpoint VARCHAR(191) NOT NULL, mode VARCHAR(16) NOT NULL, payload JSON NOT NULL, truncated BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, connection_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_captures_created ON task_board_sync_captures (created_at);
CREATE UNIQUE INDEX uniq_task_board_sync_captures_sample ON task_board_sync_captures (connection_id, run_id, kind, position);
CREATE INDEX IDX_29976485DD03F01 ON task_board_sync_captures (connection_id);
ALTER TABLE task_board_sync_captures ADD CONSTRAINT FK_29976485DD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE NOT DEFERRABLE;
-- SQLite
CREATE TABLE task_board_sync_captures (id VARCHAR(36) NOT NULL, run_id VARCHAR(36) NOT NULL, kind VARCHAR(32) NOT NULL, position SMALLINT NOT NULL, endpoint VARCHAR(191) NOT NULL, mode VARCHAR(16) NOT NULL, payload CLOB NOT NULL, truncated BOOLEAN NOT NULL, created_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_29976485DD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE INDEX idx_task_board_sync_captures_created ON task_board_sync_captures (created_at);
CREATE UNIQUE INDEX uniq_task_board_sync_captures_sample ON task_board_sync_captures (connection_id, run_id, kind, position);
CREATE INDEX IDX_29976485DD03F01 ON task_board_sync_captures (connection_id);
```

## To 3.27.0

From **3.26.1**:

```bash
composer update nowo-tech/task-board-bundle
```

### From 3.26

No schema change. `composer update nowo-tech/task-board-bundle`.

1. **`WIP_LIMIT` answers 409 (was 403).** A host column transition policy that refuses with `WIP_LIMIT` (through
   `ColumnTransitionDecision::refuse('WIP_LIMIT', …)` or the new `wipLimit($message, $limit)`) now makes the Task API
   answer **409** `{"err", "ECODE": "WIP_LIMIT"}` (with `limit` when the policy gives it) and the client API
   **409 `wip_limit`** (`code`, `message`, `limit`) instead of `403 transition_refused`. Clients that switch on the status
   or on `error` must handle it. Every other policy code stays 403.
2. **The policy is asked twice.** Every move, status change and create asks `ColumnTransitionPolicyInterface::decide()`
   before anything changes (`$transition->locked` false, `toTaskCount` null) and again inside the write's transaction,
   once the column's row is locked (`locked` true, `toTaskCount` the column's tasks as committed). A pure policy needs
   nothing; one with side effects (a log, a counter) should act only when `$transition->locked` is true. A
   work-in-progress limit should decide on `toTaskCount` when it is not null. When the input names fields outside the
   requirements, the policy may be asked once more, always with `locked` false (`toTaskCount` null) and without the
   input, to learn which fields it names (only those are then written).
3. **Required fields (opt-in).** Set `column_transition_requirements: <service id>` to a service implementing
   `Transition\ColumnTransitionRequirementsInterface` (see [CONFIGURATION](CONFIGURATION.md)). Without it nothing
   changes. Stateless: it is asked twice too. A transition's input writes only the fields the requirements (or the
   policy's `fieldsRequired()`) name, each with a value: any other field id, an empty value (a clear) or values sent
   without a status change are refused (Task API 400 `INPUT_002`, client API 400 `invalid_field`,
   `TaskCustomFieldRefusedException` `not_allowed` for PHP callers), and at most 100 values are taken.
   **Writes nobody fills in are refused when a field is required:** checklist items (`$transition->via->operation`
   `checklist`), a column delete (`column_delete`), a board move (`board_move`), and Duplicate and a recurring task's
   next occurrence (both still a `create` on the `web` channel, so a policy keyed on `create` behaves as before, with
   the new `$transition->via->origin` `copy` or `recurrence`; null for a person's or a client's own write). Return `[]`
   from the requirements for what you want to exempt (for example when `$transition->via->origin` is not null, or
   `$transition->via->operation` is `checklist`, `column_delete` or `board_move`); otherwise Duplicate shows why the
   copy was refused and a refused occurrence is not created. `ColumnTransitionVia` gains a last optional constructor
   argument `origin` and `TaskCopyOptions` a last optional `transitionOrigin`; named arguments are unaffected.
4. **Template overrides.** If you override `@NowoTaskBoardBundle/manage/_add_task_modal.html.twig`
   (`web_ui.templates` or a bundle override), render the new rows: the template now gets `transitionFields`, and the
   form may hold `transitionReason` and `cf_<id>` rows (the generic `{% for child in taskForm %}` loop renders them).
   The same template is now also the content of the `task_new` page without JavaScript (`dialog_page: true`), and a
   refused post of the add task dialog answers 422 with it. An override of `_dialog_shells.html.twig` should add the
   `transition` shell (`nowo-task-board-transition-modal`); without it the board's drag opens the "Move task" page.
   New templates: `_task_transition_dialog.html.twig`, `_task_duplicate_dialog.html.twig`, `_task_recurrence_dialog.html.twig`.
5. **Routes.** New `routes.task_transition` (default `/tools/task-board/task/{taskId}/transition`); a host that lists
   its routes by hand adds it (its tenant copy is made as for the others).

## To 3.26.1

From **3.26.0**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.26.0** (next patch):

```bash
composer update nowo-tech/task-board-bundle
```

No BC break; no schema change; no configuration change. The compiled script in `src/Resources/public` ships updated.

- The Lists step's tree script now posts a `path` field (the level's ancestors) with a fragment request. A host that
  overrides `plan-tree.ts` or posts its own fragment requests may send it too; without it the server behaves as before.
- Opening a level past 20 open levels, when every level that could close holds a ticked box, now answers the page with
  422 and a message next to the tree instead of closing one of them. A host translation may override
  `task_board.import_plan.tree.too_many_open` (`%max%`).

## To 3.26.0

From **3.25.1**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema change. `composer update nowo-tech/task-board-bundle`.

1. **Template overrides of the import plan.** `manage/import_plan.html.twig` and its partials changed shape: the page
   has a stepper (`_import_plan_steps.html.twig`, vars `stepItems` and `stepCompact`), a sticky footer
   (`_import_plan_actions.html.twig`; `_import_plan_next.html.twig` now forwards to it — Back first, the primary last),
   cards for the connections, the layouts and the re-import mode (UiKit `option_cards`), and the tree has its own block
   `nowo-task-plan-tree__*` (3.25.1's `nowo-task-browse-tree__*` stays the connection browser's only). The node label no longer contains "(type)":
   the type is a badge. An override of these templates keeps working but shows the old layout; compare it with the
   bundle's copy (see [TEMPLATES](TEMPLATES.md)).
2. **The stepper has eight markers** (Connect … Preview); Run is not a marker. A started plan shows every marker done
   and none as a link.
3. **`nowo_ui_chrome`.** The wizard renders with `nowo_ui_chrome: 'compact'`; a host layout may read it to fold its
   own header. Nothing to do otherwise.
4. **New descriptions, host-overridable.** Every option has a `task_board.import_plan.<area>.<option>_help` key. Override
   any of them in your translations (for example `option.timeEntries_help` when tracked time lands elsewhere). Fill the
   empty slots `task_board.import_plan.people.match_rule_help` and `task_board.import_plan.connect.storage_help` to
   explain your own matching rule or where credentials are kept; empty, they are not rendered.
5. **The tree fragment (script).** The bundle's script opens a tree level with a POST carrying `fragment=level`. A host
   that proxies or caches the plan pages must let that POST through (it is answered `Cache-Control: no-store`).
6. **"Lists become tags" (Q-IU-6).** A per-folder or single-board plan with a folder or space source now asks on the
   Boards step (default on) and stores the answer on the connection (`options.listAsTag`), where it wins over
   `sync.list_as_tag`. Connections made before keep the global flag. `SyncOptions` gains a last optional argument
   `listAsTag` (null = the global flag) and `ConnectionChoice` a last optional `connectedAt`; named arguments are
   unaffected.
7. **Plan choices on the connection (Q-C-2, Q-C-3, Q-C-5).** New plan connections carry `checklists` and `timeEntries`;
   a later Refresh of such a board honours *no checklists*. Inline pictures follow `importAttachments` (off: a picture
   not copied before shows as "[image not copied]"). A People save of
   a board an active plan fills no longer starts an import (`TaskBoardConnectionController` gets an optional
   `$importPlans`; a host that defines the controller itself may pass `ImportPlanStore`).
8. **Tags of tasks synced before (F4).** The `list:<name>` tag now takes part in updates. A task whose tags baseline was
   stored before (no tags baseline, or the provider's tags without the list tag) keeps every local tag on its next
   update: its tags become local plus remote, no conflict note is written, and the new remote value is the baseline.
   So on that first update after upgrading, a provider tag deleted here before the upgrade is added back once. A
   provider tag equal to the list tag is never taken for an old baseline. Nothing to run.
9. **Tree fragment marker.** The fragment answer carries `X-Nowo-Task-Plan-Fragment: level`; a proxy must pass it
   through (without it the script falls back to the plain submit). A level closed again stays in `opened`, in its
   place; the order of `opened` no longer matters, and past 20 levels the one that goes is never above a kept one.
10. **Run page hint.** With the inline plan runner the run page says "Keep this page open"; a template override of
   `_import_plan_run.html.twig` may read the new `advancesOnPoll` variable.

## To 3.25.1

From **3.25.0**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.25.0** (next patch, 3.25.1):

No BC break; no schema change. The import plan tree (`manage/_import_plan_tree.html.twig`) and the connection container
browser (`manage/_connection_containers.html.twig`) now use the BEM block `nowo-task-browse-tree` (`__group`, `__node`,
`__node--list`, `__toggle`, `__children`) instead of `nowo-task-tree__*`, which the tree-fold of the list and gantt views
owns. If your CSS or JS targeted `.nowo-task-tree__*` inside those two trees, rename the selectors; the tree-fold's
classes are unchanged. Hosts that override those two templates should take the new class names too.

## To 3.25.0

From **3.24.1**:

```bash
composer update nowo-tech/task-board-bundle
```

No BC break; no schema change is required. `composer update nowo-tech/task-board-bundle`.

1. **Comment search (opt-in).** Set `nowo_task_board.search_kit.comments: true` to let the header search and the
   SearchKit `tasks` group find a task through its comments (see [CONFIGURATION](CONFIGURATION.md)). Without it nothing
   changes. Indexes, by platform (all optional; the search works without them, as an escaped `LIKE` bounded to the
   boards the viewer may open):

   ```sql
   -- MySQL 8.4 / 9.x and MariaDB 11.x: the comments' FULLTEXT index (also used by the Task API search with
   -- search.comments). The header search uses it only with search.fulltext: true and search.comments: true.
   CREATE FULLTEXT INDEX task_board_comments_text_idx ON task_board_task_comments (body);

   -- PostgreSQL 16: optional trigram index for the LIKE on comment bodies (needs the pg_trgm extension).
   CREATE EXTENSION IF NOT EXISTS pg_trgm;
   CREATE INDEX task_board_comments_body_trgm_idx ON task_board_task_comments USING gin (LOWER(body) gin_trgm_ops);

   -- SQLite: none (LIKE only).
   ```

   A SearchKit row found through a comment shows "Comment: <excerpt>" and links to `#nowo-task-comment-<id>`. A host
   that renders `SearchHit` itself can tell those rows by `commentId !== null`.
2. **Member badges.** Nothing to do: with a `member_badge_provider`, badges now also appear on the board cards'
   assignee chips, in the "Manage people" list, in the @mention list and in the client API's people. A template that
   overrides `_task_card.html.twig`, `_task_members_modal.html.twig` or `_task_comment_box.html.twig` keeps its output;
   add `memberUi.member_badges(user)` (from `_task_member_label.html.twig`) where you want them. `MemberBadge` gains an
   optional fourth argument, `icon` (a Tabler icon name). An override of `_member_label_suffix.html.twig` that does not
   print `badge.icon` simply shows no icon.
3. **Audit events carry before → after (`changes`).** The **promise of `TaskApiWriteEvent` changes**: it used to hold
   "ids and field names, never values"; since this version its new `changes` property holds, for `task.update` and
   `task.bulk_update`, the old and new **values** of the changed task fields (title, priority, column id, dates, tags,
   colour, archived, parent id, estimate). A description is still never there: only `{changed: true, from_len,
   to_len}`. `TaskUpdatedEvent`, `TaskMovedEvent` and `TaskCommentEvent` have `getChanges()` with the same shape. If
   your `API_WRITE` listener stores the whole event (or `get_object_vars()` of it), the stored rows now include titles
   and tag names: treat them as personal data like the rest of your audit log, or drop `changes`. A listener that reads
   only the old properties is unaffected.

## To 3.24.1

From **3.24.0**:

```bash
composer update nowo-tech/task-board-bundle
```

No configuration or schema change, no BC break. `composer update nowo-tech/task-board-bundle`.

**Check your write provenance provider.** The example for `WriteProvenanceProviderInterface` in
[USAGE](USAGE.md) compared `Request::getPathInfo()` as it is. That is the path as the client sent it, while the router
matches it decoded once, so a write through the API or MCP endpoint could be recorded with the channel `web`, without
the token name.
The author was always right. If your host copied the example, correct your copy:

```php
$path = rawurldecode($request->getPathInfo());
```

The same goes for the `path` your ports receive (`TaskClientRequest::$path`): it is the path as sent, so
decode it once before you compare it.

## To 3.24.0

The Import dialog's content becomes a host template, and its button order an option. No schema change, no BC break: both
defaults keep the 3.23 dialog. `composer update nowo-tech/task-board-bundle`.

1. **New template key.** `nowo_task_board.web_ui.templates.import_dialog` (or `templates.import_dialog`; default
   `@NowoTaskBoardBundle/manage/_import_dialog.html.twig`) is what `board_import` answers to a remote dialog request
   (`X-Nowo-Dialog: 1`), after the same checks as before (the board lookup, then `canImportTasks`). The template gets
   `board`, `importForm`, `action`, `help_link` (`null`), `help_id` (`board-<id>`), `actions_order` and `dialog` (`true`).
   The answers are unchanged (`200`, `422` with the form on a refused upload, `204` + `X-Nowo-Redirect` after a done
   import, `Vary: X-Nowo-Dialog`). A host that renders the import form inline on its board or list pages can drop it: point
   a UiKit `remote_form_dialog` shell at `board_import` and set this key to its own content. See
   [USAGE](USAGE.md#your-own-import-dialog-since-3240).
2. **New option.** `nowo_task_board.web_ui.import_dialog.actions_order` (default `primary_first`: *Import*, then *Cancel*).
   `cancel_first` = *Cancel*, then *Import* last, on the right. A host template reads it as `actions_order`.
3. **Template change.** `_import_dialog.html.twig` reads `help_id` (default `board-<id>`, as before) and `actions_order`, and
   its *Cancel* has `data-testid="nowo-task-board-import-cancel"`. An override that copied the 3.23 file keeps working.
4. **Controller.** `TaskBoardManageController` takes `$importDialogActionsOrder` (string, default `primary_first`) after
   `$voteView`; a host that builds it by hand passes it by name.

## To 3.23.0

The boards index card (`/tasks`, a person's boards, a project's boards): one left edge, an illustrated empty state that
carries New board, and an optional card title. No schema change, no BC break; the new option's default keeps the 3.22
header. `composer update nowo-tech/task-board-bundle`.

1. **New option.** `nowo_task_board.web_ui.index.card_title` (default `true`). `false` drops the "Boards" title from the card
   header (a host whose page or tab already says "Boards"); the header then holds only Trash (N) and New board, at the end.
2. **CSS change.** `.nowo-task-board-index__header` no longer has `padding-inline` (it had `1rem`): it sits inside the list
   card, which insets its content already, so the title started 16 px to the right of the rows. Its block padding
   (`.75rem`) and the divider are unchanged, and `.nowo-task-board-index__actions` gets `margin-inline-start: auto`. A host whose
   card does not inset its content while its table cells do (UiKit's demo shell) sets `--nowo-task-board-index-inset` on
   `.nowo-task-board-index` to the cells' inline padding (the demo does). **A host with custom CSS on that header should
   check it** (a rule that added its own inline padding now doubles the card's).
3. **Empty list: header.** While the list is empty the card header has no New board (the empty state carries it, see 4). With
   `card_title: true` (default) the header stays with the title (and Trash (N) when the trash holds something); with
   `card_title: false` it is **not drawn at all** unless the trash holds something, in which case it holds only Trash (N)
   (an empty trash is reached from the page header's Trash). Hosts that styled or tested the empty card's header for New
   board: `nowo-task-board-new-card` exists only while there are boards.
4. **Empty list: empty state.** The state is now UiKit's illustrated layout (a `tabler:layout-kanban` icon in a circle, the
   title "No boards yet.", the hint and a primary New board, with vertical padding) instead of two bare lines. That button is
   `data-testid="nowo-task-board-new-empty"` and opens the same dialog as the page header's New board. A viewer who may not
   create boards sees the icon and the title only (no hint, no button). The strings are the existing
   `task_board.index.no_boards` and `task_board.index.empty_hint` in every shipped locale: nothing to translate.
5. **Test ids.** `nowo-task-board-new-card`, `nowo-task-board-index-header` and `nowo-task-board-index` keep their meaning;
   `nowo-task-board-new-empty` is new. A host test that looked for `nowo-task-board-new-card` on an empty list looks for
   `nowo-task-board-new-empty` there.
6. **Controller.** `TaskBoardManageController` takes `$indexCardTitle` (bool, default `true`) after `$drawerStay`; a host
   that builds it by hand passes it by name. The index template gets `boardIndexCardTitle`, and
   `_board_list_card_header.html.twig` the variable `title`.

## To 3.22.0

Votes on the client API (Beacon Desktop). No schema change, no BC break, no configuration: a host with the client API on
gets the routes. `composer update nowo-tech/task-board-bundle`.

1. **Routes.** `PUT` and `DELETE <client_api.prefix>/v1/tasks/{taskId}/vote` (`nowo_task_board_client_v1_task_vote_put`,
   `nowo_task_board_client_v1_task_vote_delete`), scope `task-board:write`, budget kind `write`. Hosts that mirror the
   client routes in a gateway or an allow-list add them.
2. **Answers.** `200 {ok, votes, voted}`; refusals `404 not_found`, `403 forbidden`, `409 votes_disabled`, `409 task_archived`
   (two new codes: clients with an exhaustive error switch handle them).
3. **Payloads.** Boards gain `votesEnabled`; cards and the detail gain `permissions.canVote` (the detail's `permissions`
   keeps its other keys); `votes` / `voted` were already on the cards (3.21.0) and are on the detail.
4. **List.** `GET boards/{id}/tasks?sort=votes` (alias `order_by=votes`).
5. **Container.** `TaskClientSerializer` takes `TaskCommentPolicy` as a new required constructor argument (the bundle wires
   it); hosts that build the serializer by hand pass it.

## To 3.21.0

Votes on cards. Nothing changes for a board until its `votes_enabled` setting is turned on.

1. **Schema.** Add the boolean column `votes_enabled` (default false) to the board table (the `TaskBoard`
   entity) and create `task_board_task_votes` (`id`, `created_at`, `task_id`, `user_id`; unique `(task_id, user_id)`,
   index on `user_id`, foreign keys to the task and the user with `ON DELETE CASCADE`). Run `doctrine:migrations:diff`,
   or copy `demo/symfony8/migrations/Version20261216100000.php`. Hosts that keep the private entity manager on a
   SQLite test database must enable `PRAGMA foreign_keys` for the cascade to apply.
2. **Settings.** The board settings form has a new `votesEnabled` choice; `TaskBoardFormData::$votesEnabled` null keeps the
   current value (code written before 3.21 is unaffected).
3. **Routes.** The route `nowo_task_board_task_vote` is added by the route loader; hosts that import routes by hand add
   `routes.task_vote` (path `/tools/task-board/task/{taskId}/vote`).
4. **Task API.** `PUT` / `DELETE /v2/task/{id}/vote`, `votes` / `voted` on tasks of voting boards, `order_by=votes`,
   409 `VOTE_001` / `VOTE_002`. Clients that reject unknown keys must accept the two new ones.
5. **Personal data.** The export gains a `votes` section and the erasure a `votes` step (`ReassignReport` has a new
   `votes` count in `toArray()`); hosts that pin those lists add the new entry.
6. **Events and `TaskSort`.** Subscribe to `TaskBoardEvents::TASK_VOTED` / `TASK_UNVOTED` for audit; `TaskSort::VotesDesc`
   is a new case, so an exhaustive `match` over `TaskSort` needs an arm.

## To 3.20.1

From **3.20.0**. A patch release: no action is needed.

## To 3.20.0

No schema change and no BC break. Requires `nowo-tech/ui-kit-bundle` `^2.86` (the floor was `^2.84`): run `composer update nowo-tech/task-board-bundle nowo-tech/ui-kit-bundle`, then `assets:install`.

Two behaviour notes for client API consumers: the task detail's `webUrl` is now null on plain `http://` (https only), and
a `GET tasks/{id}/subtasks` cursor issued by 3.19 or older answers `400 invalid_cursor` once (its order gained
`created_at`): start the list again.

### Client API webUrl

Boards, task cards, the task detail and comments carry `webUrl`. Without configuration it is the bundle's own board or
task page over `https://` (the task detail has had it since 3.4.0; it is now null on plain `http://`). A host whose web
pages live elsewhere (Beacon: its tenant paths) implements the port and names it:

```php
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskBoardWebUrlResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;

final class AppTaskBoardWebUrls implements TaskBoardWebUrlResolverInterface
{
    public function urlFor(TaskBoardWebUrlTarget $target): ?string
    {
        // $target->type (BOARD|TASK), viewerPublicId, boardId, tenantKey, taskId, contextKey: scalars only.
        return null; // an absolute https:// URL, or null
    }
}
```

```yaml
nowo_task_board:
    client_api:
        web_url_resolver: App\TaskBoard\AppTaskBoardWebUrls
```

The bundle asks only for items the reader may open, refuses anything but a safe `https://` URL and appends
`#nowo-task-comment-<id>` for a comment. A template that overrides `manage/_task_comment.html.twig` keeps the anchor by
giving its comment item `id="nowo-task-comment-{{ comment.id }}"`.

### Header actions slot

Tag a service implementing UiKit's `HeaderActionsProviderInterface` (autoconfigured) and answer the subjects
`TaskBoardHeaderSubjects::BOARD` (`task_board`, id = board id) and `TaskBoardHeaderSubjects::TASK` (`task`, id = task id).
Return nothing when the viewer may not use the action: the bundle does not filter by access; UiKit drops hidden and
unsafe actions. A template that overrides `_task_blocks.html.twig` keeps the slot with the block
`nowo_task_header_actions`; overriding that block (empty) removes it.

### Your boards list

The index markup changed (see the CHANGELOG): a host stylesheet or e2e that targeted the old inline buttons should
open the row's kebab (`[data-testid="nowo-task-board-row-menu"] button`) before clicking `nowo-task-board-row-settings`,
`-row-delete` or `-row-empty`; the testids themselves are kept. New board and Trash are in the page header and in the
list's card header (`nowo-task-board-new-card`, `nowo-task-board-trash-link`; page: `nowo-task-board-new`,
`nowo-task-board-trash-action`). New board is the page's action marked `cardPrimary` (UiKit 2.86): the card draws the same
instance again, so its gate and dialog are the page's. The empty list sits inside the card and has no button of its own:
a host or e2e that clicked `nowo-task-board-new-empty` uses `nowo-task-board-new-card`. A host that builds its own index
page keeps its page actions; the card header renders `boardCardActions` (Trash (N)) and the card-primary copies of
`nowo_ui_card_primary_actions(page)`; `boardListActions` is gone.

## To 3.18.0

No BC break, no schema change, no new configuration key. `basic` (API token) Jira credentials, ClickUp OAuth and
personal tokens behave as before. With `sync.providers.jira.enabled`, `JiraOAuthClient` is registered (autowirable).

- `JiraAuthorization::site()` / `header()` now also accept an `oauth` credential with a valid `cloud_id`; an `oauth`
  credential without one is still `unsupported_credential`.
- `OAuthErrorCode` has three new cases (`oauth_refresh_rejected`, `oauth_refresh_failed`, `oauth_site_not_accessible`):
  a host `match` over it without a `default` arm must handle them.
- `JiraOAuthClient` constructor: `$client`, `$sanitizer`, `$allowLoopbackRedirect`, `$clock` (all but the first
  optional).

### Beacon adoption (TB-JIRA-OAUTH)

1. Register an Atlassian *OAuth 2.0 integration* app (owner) with the callback URL and the scopes of
   `JiraOAuthClient::DEFAULT_SCOPES`; keep its client id / secret as instance runtime settings (secret encrypted).
2. Reuse the ClickUp OAuth routes and storage: start → `authorizationUrl()`; callback → state checks, `exchange()`
   (with the same callback URL), `describe()`, the site choice, `resolveSite()`; store the access token, refresh token,
   expiry, site URL and cloud id encrypted. `connectUrl($board, 'jira', $returnTo)` shows *Connect with Jira*.
3. `credentialFor()` returns `new ProviderCredential($access, $ref, ['scheme' => 'oauth', 'site' => $url, 'cloud_id' =>
   $cloudId])`, refreshing first when `expiresWithin()` under a lock per connection with a compare-and-swap write of the
   rotated refresh token (docs/sync.md, "Refreshing Jira tokens"). `oauth_refresh_rejected` → *Connect again*.
4. *Disconnect*: `revoke()` (best effort), delete the tokens, point the user to Atlassian *Connected apps*.
5. Validate against the live API: the revoke endpoint, the Agile granular scopes, the attachment address under OAuth.

## To 3.17.0

No BC break. Every new constructor argument is optional and appended (`TaskBoardManageController`: `$dialogContent`;
`TaskCustomFieldController`: `$remoteDialog`; `TaskApiTrashController`: `$tasks`; `EraseProgress` and
`TaskBoardTrashPurgedEvent`: `$attachments = []`). No schema change unless you turn question reminders on.

- **`web_ui.dialog_direct_get`** (default `true`): with UiKit installed, the bundle prepends
  `nowo_ui_kit.remote_dialog.direct_get.routes` entries for its form dialog routes (each name as configured, and each
  tenant copy). A direct top-level GET of `board_settings`, `board_delete`, `board_empty`, `board_import`,
  `board_field_new`, `board_field_edit` or `board_trash_purge` now answers `302` to its page with `?_dialog[…]`, and
  the page opens the dialog. Links inside the app (`Sec-Fetch-Site: same-origin`), dialog fetches and POSTs are
  unchanged. A host entry for one of these routes replaces the bundle's; set the option to `false` to keep the 3.16
  answers. A host template that overrides `board_fields.html.twig` or `board.html.twig` should render the dialog shell
  (`nowo_ui_modals` block / `_dialog_shells.html.twig` with `import: true`) for the openers to work; without it the
  links still open the form pages.
- **`board_field.html.twig`** now includes `_board_field_fields.html.twig` (the fields of the form), shared with the
  new `_board_field_dialog.html.twig`; an override of the page keeps working.
- **`_import_dialog.html.twig`**: the footer is split (help on the left; *Import* first, then *Cancel*, UiKit
  primary-first) and the help dialog is included.
- **`TaskBoardTrash::trashTasks()`** refuses with `TaskBoardTrashException::alreadyTrashed()` when, under the board's
  lock, one of the tasks is no longer live on the board (before, the others moved). A caller that passed tasks it had
  not re-read may now see the refusal instead of a smaller batch.
- **`TaskBoardTrashPurgedEvent::$attachments`**: a listener that deleted stored files from `TASK_ERASED`'s
  `attachmentRefs` may read them here instead (both carry them).

### Schema change when you turn question reminders on

`task_questions.reminders.enabled: true` maps the table `task_board_task_question_reminders` (id, question_id →
questions ON DELETE CASCADE, kind, due_on, sent_at; unique (question_id, kind, due_on)). Run the migration **before**
the deploy that turns the option on; `doctrine:migrations:diff` writes the same once it is on (replace the table names
if you set `table_prefix`); the XML mapping (`database.mapping: xml`) maps it too.

```sql
-- MySQL 8 / 9 and MariaDB
CREATE TABLE task_board_task_question_reminders (id VARCHAR(36) NOT NULL, kind VARCHAR(10) NOT NULL, due_on DATE NOT NULL, sent_at DATETIME NOT NULL, question_id VARCHAR(36) NOT NULL, UNIQUE INDEX uniq_task_board_task_question_reminders (question_id, kind, due_on), INDEX IDX_4FEB89781E27F6BF (question_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_task_question_reminders ADD CONSTRAINT FK_4FEB89781E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE;
-- PostgreSQL
CREATE TABLE task_board_task_question_reminders (id VARCHAR(36) NOT NULL, kind VARCHAR(10) NOT NULL, due_on DATE NOT NULL, sent_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, question_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_task_question_reminders ON task_board_task_question_reminders (question_id, kind, due_on);
CREATE INDEX IDX_4FEB89781E27F6BF ON task_board_task_question_reminders (question_id);
ALTER TABLE task_board_task_question_reminders ADD CONSTRAINT FK_4FEB89781E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE NOT DEFERRABLE;
-- SQLite
CREATE TABLE task_board_task_question_reminders (id VARCHAR(36) NOT NULL, kind VARCHAR(10) NOT NULL, due_on DATE NOT NULL, sent_at DATETIME NOT NULL, question_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_4FEB89781E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE UNIQUE INDEX uniq_task_board_task_question_reminders ON task_board_task_question_reminders (question_id, kind, due_on);
CREATE INDEX IDX_4FEB89781E27F6BF ON task_board_task_question_reminders (question_id);
```

Down: `DROP TABLE task_board_task_question_reminders`. Then schedule the command (e.g. daily):

```bash
php bin/console nowo:task-board:questions:remind --before=1 --after=1 --lookback=7
```

and listen to `nowo_task_board.question_due` (`TaskQuestionDueEvent`: `kind`, `question` snapshot with its recipients,
`today`) to notify. Each question, kind and due date is announced at most once (a listener failure is logged, not
retried).

### Beacon adoption (TB-MODAL-ONLY, TB-TRASH-BATCH, spec 242)

```yaml
# config/packages/nowo_task_board.yaml
nowo_task_board:
    task_questions:
        reminders:
            enabled: true
```

Then e2e: open *Edit board*, *Delete board*, *Empty board*, *Import* and *Add field* from their buttons (dialogs) and
by pasting their URLs (the page with the dialog open); trash several tasks with `POST /api/tasks/v2/task/trash`;
list decisions with `answeredOnBoards()`.

## To 3.16.0

No BC break, no schema change, no new route. Every new option is off by default, so a host that changes nothing sees
the 3.15 pages; every new constructor argument is optional and appended (`TaskBoardTwigExtension`: `$treeFold`,
`$drawerStay`, `$syncCreatorOnCards`, `$syncCreatorOnList`; `TaskBoardManageController`: `$drawerStay`, `$syncPeople`;
`TaskQuestionController`: `$drawerStay`), `TaskGanttItem` gains an appended `$parentId = null`, and
`TaskListFilterType` an optional `creators` option (null = no *Created by* filter).

- **`web_ui.tree_fold`** (Gantt and List): rows carry `data-tree-parent` and the parents a fold toggle. A host
  template that overrides `gantt.html.twig` or `_list_row_cells.html.twig` keeps working; include
  `manage/_tree_toggle.html.twig` and `_tree_fold_toolbar.html.twig` to offer the fold there. To keep the state on the
  server, set `window.NowoTaskBoardFoldStore = {read(key) {…}, write(key, ids) {…}}` before `task-board.js` connects
  (`key` = `<person key>:<board id>`, `ids` = the folded task ids); without it the browser keeps it.
- **`sync.creator.on_cards` / `sync.creator.on_list`**: one extra query per board or list page (the sync items of the
  page's tasks). `TaskCriteria::createdBy()` also accepts `person:<id>`; a user id that starts with `person:` is read
  as a provider person from now on (no host id looks like that in practice).
- **`web_ui.drawer_stay`**: the panel's URLs carry `_drawer=1`, and a dialog write sent with it answers the page behind
  with `nowo_task` / `nowo_task_section` added to its query. A host drawer that listens to UiKit's
  `nowo-ui:remote-form:saved` itself should let the bundle's listener act first (it cancels the event when it keeps
  the panel). A host page may open its drawer again on `nowo-task-board:drawer-reopen` (`detail.taskId`,
  `detail.section`, `detail.panelUrl`); the bundle removes the two parameters from the URL. That happens only on a
  page marked `data-nowo-task-drawer-stay`: the bundle's pages mark their `task-board.js` script tag with the option on;
  a host layout that loads `task-board.js` itself adds the attribute to its tag. A panel loaded with `_drawer=1` shows
  (and consumes) the pending success / error flashes.
- **`sync.creator.on_list`**: a list row's `data-created-by` is a JSON array of `user:<id>` / `person:<id>` tokens.

### Beacon adoption (TB-GANTT-FOLD, TB-SYNC-CREATOR, TB-DRAWER-STAY)

```yaml
# config/packages/nowo_task_board.yaml
nowo_task_board:
    web_ui:
        tree_fold: true
        drawer_stay: true
    sync:
        creator:
            on_cards: true
            on_list: true
```

Then e2e: fold an epic in the Gantt (its lines move to the epic), reload (still folded), ← / →; an imported card and
row show the external creator and the *Created by* filter lists the person (spec 208 T009); add a dependency from the
drawer over the List (the drawer stays on the task, the *Dependencies* section open with the new row).

## To 3.15.0

No BC break and **no schema change while `trash.enabled` is `false`** (the default): the trash columns are not even
mapped (`TaskBoardMetadataListener` leaves them out, as WikiBundle 2.4 does), no table, route or service is registered,
the reads' trash condition is a no-op (`Trash\TrashedRows`), and every delete stays final. Every new constructor
argument is optional and appended.

**Moves lock the boards (all hosts).** A task move and a board restructure now lock the source and target board rows
(ordered by id) before the task rows, also with `trash.enabled: false`: a move waits for a settings save or an erase of
the same board, and a board deleted meanwhile makes the move `stale` (retry) instead of a foreign-key error.

### Schema change when you turn the trash on

Run the migration **before** the deploy that sets `trash.enabled: true` (the code then selects the columns).
`doctrine:migrations:diff` writes the same once the option is on (replace the table names if you set `table_prefix`);
the XML mapping (`database.mapping: xml`) maps them too. The demo (trash on) ships it as
`demo/symfony8/migrations/Version20261202120000.php`.

```sql
-- MySQL 8 / 9 and MariaDB
ALTER TABLE task_board_boards ADD trashed_at DATETIME DEFAULT NULL, ADD trash_batch_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD trashed_at DATETIME DEFAULT NULL, ADD trash_batch_id VARCHAR(36) DEFAULT NULL;
CREATE INDEX task_board_tasks_trash_batch_idx ON task_board_tasks (trash_batch_id);
-- PostgreSQL
ALTER TABLE task_board_boards ADD trashed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
ALTER TABLE task_board_boards ADD trash_batch_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD trashed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
ALTER TABLE task_board_tasks ADD trash_batch_id VARCHAR(36) DEFAULT NULL;
CREATE INDEX task_board_tasks_trash_batch_idx ON task_board_tasks (trash_batch_id);
-- SQLite
ALTER TABLE task_board_boards ADD COLUMN trashed_at DATETIME DEFAULT NULL;
ALTER TABLE task_board_boards ADD COLUMN trash_batch_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD COLUMN trashed_at DATETIME DEFAULT NULL;
ALTER TABLE task_board_tasks ADD COLUMN trash_batch_id VARCHAR(36) DEFAULT NULL;
CREATE INDEX task_board_tasks_trash_batch_idx ON task_board_tasks (trash_batch_id);
```

And the batches table (the keys compare byte for byte, REQ-SEC-006):

```sql
-- MySQL 8 / 9 (MariaDB: COLLATE `utf8mb4_nopad_bin`)
CREATE TABLE task_board_trash (id VARCHAR(36) NOT NULL, tenant_key VARCHAR(191) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, kind VARCHAR(16) NOT NULL, title VARCHAR(255) NOT NULL, task_count INT NOT NULL, trashed_at DATETIME NOT NULL, channel VARCHAR(8) NOT NULL, root_task_id VARCHAR(36) DEFAULT NULL, trashed_by_id VARCHAR(64) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, board_id VARCHAR(36) NOT NULL, INDEX idx_task_board_trash_tenant (tenant_key, trashed_at), INDEX IDX_E1E0F154E7EC5785 (board_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_trash ADD CONSTRAINT FK_E1E0F154E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE;
-- PostgreSQL
CREATE TABLE task_board_trash (id VARCHAR(36) NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL, kind VARCHAR(16) NOT NULL, title VARCHAR(255) NOT NULL, task_count INT NOT NULL, trashed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, channel VARCHAR(8) NOT NULL, root_task_id VARCHAR(36) DEFAULT NULL, trashed_by_id VARCHAR(64) DEFAULT NULL, board_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_trash_tenant ON task_board_trash (tenant_key, trashed_at);
CREATE INDEX IDX_E1E0F154E7EC5785 ON task_board_trash (board_id);
ALTER TABLE task_board_trash ADD CONSTRAINT FK_E1E0F154E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE;
```

Down: `DROP TABLE task_board_trash; DROP INDEX task_board_tasks_trash_batch_idx` and drop the two columns of both tables.

### Turning the trash on (opt-in)

```yaml
nowo_task_board:
    trash:
        enabled: true
        retention_days: 30            # 1 – 3650
        retention_resolver: null      # a TaskBoardTrashRetentionInterface service id: days per tenant
        purge_permission: null        # a TaskBoardTrashPurgePermissionInterface service id: who may Delete for good
        page: true                    # the bundle's trash page (route board_trash); false: your own page
        show_trashed_page: false      # a trashed board / task URL answers "In the trash" (still 404) instead of 404
```

What changes then:

- *Delete board* is *Move to trash* (no name to type), the task menu's *Delete* moves the task and its subtasks (the next
  page offers *Undo*), and the board menu offers *Empty board* (the name typed). The trash page lists the batches of the
  current tenant with *Restore* and *Delete for good* (the name typed; the purge permission). Templates
  `templates.board_empty`, `templates.board_trash`, `templates.board_trashed`; texts in the 7 locales.
- The Task API's `DELETE /v2/list/{id}` and `DELETE /v2/task/{id}` move to the trash (200 with `trashed`, `batch_id`,
  `purge_on` instead of `{}` / 202), and `POST /v2/list/{id}/empty`, `GET /v2/trash?space_id=…`,
  `POST /v2/trash/{batch_id}/restore` answer. **No purge in the API.** A client that relied on `DELETE` erasing for good
  must know the batch stays restorable until the retention purge.
- `TaskApiBoardOperations::deleteBoard()`, `TaskApiTaskOperations::deleteTask()` and `TaskCommands::deleteTask()` move to the
  trash too.
- Run the retention purge: `bin/console nowo:task-board:trash:purge` from cron (`--dry-run`, `--max-batches=N`), or call
  `TaskBoardTrashInterface::purgeExpired(new DateTimeImmutable(), 50)` from a Messenger handler. Tracked time is detached,
  never deleted; listen to `TaskBoardEvents::PURGED` (per slice: task and document ids) and `TASK_ERASED` to drop your
  files.
- Personal data: `boards` / `tasks_created` rows carry `trashed_at`, and a `trash` section lists the person's batches. Call
  `TaskBoardTrash::forgetActor($user)` with your other erasure helpers before deleting an account.
- Turning it off again unmaps the columns: rows still in the trash would show up again. Empty the trash (restore or
  purge) before turning it off, or keep it on.

- `RESTORE_CHECK` runs before the restore's locks: re-check a hard plan limit after `RESTORED`, or lock in the listener.
- Purging a whole board drops the board's other task batches without their own `PURGED`; their ids are in the board's
  `PURGED` slices.

### Beacon adoption (spec 274)

1. Block A: `trash.enabled: true`; a `TaskBoardTrashRetentionInterface` service answering the project's or organisation's
   days (`trash.retention_resolver`); a `TaskBoardTrashPurgePermissionInterface` for the purge permission
   (`trash.purge_permission`).
2. Listeners: `TRASHED` / `RESTORED` / `PURGED` → the audit log (entry, actor, channel); `RESTORE_CHECK` → the plan limit
   (`$event->refuse('…')`); `PURGED` → drop the stored files of `documentIds` / `taskIds`.
3. Beacon's own direct queries on `task_board_boards` / `task_board_tasks` add `trashed_at IS NULL`.
4. Block C (MCP): `board_delete` / `task_delete` already trash through `deleteBoard()` / `deleteTask()`; new tools on
   `TaskApiBoardOperations::emptyBoard()`, `TaskApiTrashOperations::list()` / `restore()` with a principal of channel `mcp`.
5. Block D: the common Trash page reads `TaskBoardTrashInterface::entries([$projectKey, …])` (exactly those tenant keys),
   restores with `restore($batchId, $user)` and purges with `purge()` (people only), then sets `trash.page: false`.

## To 3.14.0

```bash
composer update nowo-tech/task-board-bundle
```

The three new options (`board.fit_viewport`, `board.pan`, `board.column_resize`) default to `false` and the column width
default is unchanged (`280px`, no growing), so a board looks and behaves as before — except the humans-only mark, which
is an icon now, and the channel icons of the history and the comments (`history.channel_icons`), which are **on by default**. The bundle ships its built assets; clear the cache.

### Schema change: the column width

One nullable column on the boards table (Beacon request 2026-12-01, TB-WIDTH). Run `doctrine:migrations:diff` or the SQL of
your platform (change the table name if you set `table_prefix`); the demo ships it as
`demo/symfony8/migrations/Version20261202100000.php`. Run it **before** the deploy (the new code selects the column):

```sql
ALTER TABLE task_board_boards ADD column_width VARCHAR(8) DEFAULT NULL;
-- down
ALTER TABLE task_board_boards DROP column_width;
```

| What | Column | Migration |
|------|--------|-----------|
| Column width of a board (`narrow`, `normal`, `wide`, or 224 to 480 pixels) | `task_board_boards.column_width` | `Version20261202100000` |

### Board that fits the screen, pan, column width, humans-only icon

```yaml
nowo_task_board:
    board:
        fit_viewport: true            # TB-FIT: the board takes the room left under it, the columns scroll inside
        pan: true                     # TB-PAN: drag the background to scroll sideways; the board is a focusable region
        column_resize: true           # TB-WIDTH: the resize handle on each column header (default false: no handle)
        column_width_preference: App\Tasks\ColumnWidthPreference   # optional, see below
```

- **`board.fit_viewport`** sets `--nowo-task-board-height` on the board (at least `--nowo-task-board-min-height`, `18rem`);
  the 1.15 `--nowo-task-column-max-height` / `--nowo-task-column-overflow` tokens still work when it is off. A host that
  already measures the board (Beacon's `task_board_viewport_controller`) deletes that code and sets the option.
- **`board.pan`** adds `tabindex="0"`, `role="region"` and `aria-label` (`task_board.board.scroller_label`) to the board.
  Cards, links, buttons and fields inside the board are never pan handles; a focusable `<main>` around the board is not a
  blocker. Delete a host-side pan and the `is-pannable` / `is-panning` / scrollbar CSS it carries.
- **Column width.** `--nowo-task-column-width` (default `280px`, as before) is the width of a column and
  `--nowo-task-column-grow` (default `0`) lets columns grow to fill spare room: Beacon sets `19rem` and `1`. (The request's
  "14rem for BC" was a wrong reading of the old fixed 280 px; the default did not change.) A board's own width is the *Column
  width* choice of its settings dialog (`TaskBoard::setColumnWidth()`; the Task API and the board creator do not set it).
  A person's dragged width wins over it and is kept in the browser's local storage under
  `nowo-task-board:column-width:<board id>:<opaque person key>`.
- **`board.column_resize`** (default `false`, so the default render is unchanged) prints a `role="separator"` handle in each
  column header. Only the first handle is a tab stop (the others are `tabindex="-1"`): every handle resizes every column.
  A press that moves nothing, or a cancelled press, saves nothing. A host that styles the header may need room for the
  6 px handle at the header's right edge.
- **Keep the dragged width in your own store (optional).** Implement
  `Nowo\TaskBoardBundle\View\TaskBoardColumnWidthPreferenceInterface` (`columnWidth(object $user, string $boardId): ?int`,
  pixels 224 to 480) and set `board.column_width_preference`. The bundle then reads the width when it draws the board and no
  longer writes local storage; the browser fires a bubbling event on the board for you to save:

  ```js
  document.addEventListener('nowo-task-board:column-width', (event) => {
      const { boardId, width } = event.detail; // width in pixels, null when the person reset it (double-click)
      fetch(`/me/preferences/board-width/${boardId}`, { method: 'PUT', body: JSON.stringify({ width }) });
  });
  ```

  The board's own width and the person's are printed apart: the person's width reaches the browser as
  `data-nowo-task-board-user-width-value` and wins over the board's. The event fires only when the width changed
  (`width: null` = reset). The bundle adds no route for it (the route collection is unchanged); keep the implementation stateless.
- **The humans-only mark** of a column header is an icon now (with `icon_set: none` it stays a visible text pill): `ux_icon` hosts import `tabler:user-check`
  (`php bin/console ux:icons:import tabler:user-check`). CSS that styled `.nowo-task-column__humans-only` as a text pill
  (border, padding, `white-space: nowrap`) no longer finds text: the element holds the icon and a `nowo-task-sr-only` text.
- **Channel icons** (TB-VIA-ICON, `history.channel_icons`, on by default): the channel of a history row and a comment is an
  icon now (the text stays for screen readers, `data-channel` is new). `ux_icon` hosts import the icons once:
  `php bin/console ux:icons:import tabler:browser tabler:device-desktop tabler:api tabler:robot tabler:terminal-2 tabler:circle`
  (add the ones you map yourself). CSS or tests that matched the visible "via MCP" text of `.nowo-task-activity__via`
  should read the `title`, the hidden text or `data-channel`; with `icon_set: none` the text is still visible. Override an
  icon with `history.channel_icons: {mcp: 'tabler:sparkles'}`; a value outside letters, digits, dashes and an optional
  `set:` prefix is refused when the container is built. On `ux_icon` hosts only `tabler:` and `bi:` ids (or a bare Tabler
  name) can be drawn, for the channel icons and the column icons alike: the configuration accepts another prefix (e.g.
  `lucide:`) but rendering it fails. With `svg_inline` (one generic icon for every name) the channel stays visible text.
- **`TaskBoardFormData`** gains `withColumnWidth`, `columnWidth` and `columnWidthPx`; a caller of
  `TaskBoardSettingsEditorInterface::update()` from before 3.14 leaves `withColumnWidth` false and the board's width is not
  touched. `BoardSettingsDigest::ofValues()` takes an optional fifth argument; the digest of a board without a width is the
  one of 3.13.

## To 3.13.0

```bash
composer update nowo-tech/task-board-bundle
```

No schema change, no BC break.

### Log time and the period lock (every host)

- **`TaskTimeLogger::log()` now refuses a locked or submitted period** (`TaskTimePeriodLockInterface`, TimeTrack's
  timesheets when it is installed) with `Exception\TaskTimeLogRefusedException` (`period_locked`). Without a lock port
  (no TimeTrack) nothing changes. A host that calls `TaskTimeLoggerInterface::log()` itself catches the exception (the
  task page shows `task_board.time.error.period_locked`; the Task API answers 409 `TIME_004`).
- **Ownerless entries (TT-6)**: with TimeTrack >= 2.8 the lock of a user without an id is TimeTrack's own rule
  (`PeriodLockGuard::isOwnerlessBlocked()`): no longer locked in a scope without timesheets (the host's policy implements
  `TimesheetScopeActivityInterface`) unless a submitted or locked timesheet of the scope covers the day. Older TimeTrack:
  unchanged (locked).

### Log time into a host store (optional)

- Implement `Service\TaskTimeHostStoreInterface` (framework-free: `TaskSnapshot`, the host user, scalars) and set
  `nowo_task_board.time_entries.host_store` to its service id. The store applies its own rules and refuses with a
  `TaskTimeLogRefusedException` code; `rows()` returns the `TaskTimeHostRow`s the viewer may see.
- A store over TimeTrack must create the entry with the TaskBoard task's id as its TimeTrack `taskId` and dispatch
  TimeTrack's `TIME_ENTRY_CREATED` (TimeTrack's `ManualEntryService` does): the task total follows through TaskBoard's
  ledger, never counted twice.
- Older entries in `task_board_task_time_entries` stay listed and keep their void / billable rules.
- The page, `ManualTaskApiTimeEntries` and `TaskCommandsInterface::logTime()` write into the store. A host that calls
  `TaskTimeLogger` or `TaskTimeLoggerInterface::log()` itself still writes a bundle row: switch those calls to
  `TaskCommandsInterface::logTime()`.
- **`TASK_TIME_LOGGED`**: with a store, `TaskTimeLoggedEvent::$entryId` is the **host's** entry id (not a
  `task_board_task_time_entries` id). A listener that loads the bundle's entry by that id finds none: check the source
  before reading it.
- A host row's `voidUrl` / `billableUrl` are GET routes of the host that answer its dialog; only path-absolute or
  same-origin http(s) URLs are rendered.
- Translations: `task_board.time.locked` and `task_board.time.error.<code>` (override them in your catalogue if needed).

## To 3.19.0

No schema change and no BC break: the Trello provider is off by default, and nothing changes for ClickUp or Jira.

### Trello provider (Beacon spec 195 T012)

1. **Turn it on** (the connect dialog then lists *Trello*; its token step is your `credentialFormUrl($board, 'trello')`):

   ```yaml
   nowo_task_board:
       sync:
           providers:
               trello:
                   enabled: true
                   # attachment_hosts: ['trello.com', 'api.trello.com', 'trello-attachments.s3.amazonaws.com', 'd2k1ftgv7pobq7.cloudfront.net']
   ```

2. **Build Trello credentials** in your credential source for the connections of provider `trello` (connect dialog fields:
   *API key* and *API token*):

   ```php
   new ProviderCredential($userToken, $connectionRef, [
       CredentialScheme::OPTION         => CredentialScheme::KeyToken->value, // 'scheme' => 'key_token'
       CredentialScheme::OPTION_API_KEY => $apiKey,                           // 'api_key'
   ]);
   ```

   A missing or malformed key, a token with other characters than letters, digits, `_` and `-`, or another scheme is
   `unsupported_credential`, before any request. Neither value is ever put in an address (header only).
3. **Container ids** stored on a linked board: a list is its 24-hex id, a whole board is `f:<board id>`; the tree's
   workspaces are their 24-hex ids. Tasks are cards by id; the import scope is `trello` — the scope of the Trello JSON
   import — so a board filled from an export adopts its cards on the first sync.
4. **`CredentialScheme` has a new case, `KeyToken`.** Host code with an exhaustive `match` over `CredentialScheme` (no
   `default` arm) throws `UnhandledMatchError` on a `key_token` credential: add the case. `ConnectionChoice::$kind` may be
   `KeyToken` for a Trello connection. `ProviderCredential::$options` is public: put no secret in it (the API key is
   redacted in debug output only).
5. **Allow-list**: add the hosts your Trello attachments are served from to `sync.providers.trello.attachment_hosts` if
   they differ from the defaults.
6. **e2e suites** replace the adapter with the stand-in: `InMemoryTaskProvider::trello()` as a service tagged
   `nowo_task_board.task_provider`, with `providers: { trello: { enabled: false } }` (see Jira's recipe in *To 3.12.0*).
7. Trello has no change filter on card lists: each run reads the whole list or board; hosts with large boards may raise
   `sync.rate_limit.default_limit` (Trello: 100 requests per 10 s per token).

**Unconfirmed against the live API** (written from the documentation; validated with the owner's test account): the
`Authorization: OAuth …` header, `limit` / `before` on card lists, `before=<action id>` on comments, the redirect of the
attachment download path, the `memberships` answer. See `tests/Fixtures/Trello/README.md`.

## To 3.12.0

No schema change and no BC break: the Jira provider is off by default, and nothing changes for ClickUp.

### Jira Cloud provider (Beacon spec 195 T012)

1. **Turn it on** (the connect dialog then lists *Jira* next to ClickUp; its token step is your
   `credentialFormUrl($board, 'jira')`, like ClickUp's personal token):

   ```yaml
   nowo_task_board:
       sync:
           providers:
               jira:
                   enabled: true
                   # attachment_hosts: ['*.atlassian.net', 'api.media.atlassian.com']   # the default; add hosts if needed
   ```

2. **Build Jira credentials** in your credential source (`credentialFor()` / `tenantCredentialFor()`) for the
   connections of provider `jira`:

   ```php
   new ProviderCredential($apiToken, $connectionRef, [
       CredentialScheme::OPTION       => CredentialScheme::Basic->value, // 'scheme' => 'basic'
       CredentialScheme::OPTION_SITE  => 'https://<name>.atlassian.net',  // 'site': the origin, nothing else
       CredentialScheme::OPTION_EMAIL => $atlassianAccountEmail,          // 'email'
   ]);
   ```

   A site that is not `https://<name>.atlassian.net` is refused (`unsafe_url`) before any request; a missing or invalid
   e-mail, or another scheme, is `unsupported_credential`. A trailing slash and upper case in the site are tolerated.
   `connectionsFor(…, 'jira')` lists the user's Jira connections (`ConnectionChoice` with `kind` `CredentialScheme::Basic`
   or the default; the picker shows the label and the last four characters only).
3. **Container ids** stored on a linked board: a project is its numeric id (`10000`), a board is `board-<id>`; the tree's
   folders are `w:<site name>` and `p:<project id>`. Tasks are issues by numeric id; the key (`DEV-12`) is the task's
   custom id. The people directory's workspace is the site name (`example` for `https://example.atlassian.net`).
   **The import scope names the site** (`TaskLink.import_source` = `jira:<first 16 hex of the SHA-256 of the site
   origin>`, audit ZGV-M1): issue ids repeat across sites (every site starts at 10000), so two sites of one tenant never
   match each other's tasks, a board relinked to another site gets that site's issues as new tasks (the first site's
   tasks stay as they are, never updated from the other site), and relinking back to the first site adopts its tasks
   again. Tasks imported from a **Jira CSV** (scope `jira`, issue keys) are **not adopted** by a sync: a board filled
   from a CSV and then linked gets the issues as new tasks (start from an empty board, or archive the CSV tasks).
4. **e2e suites** replace the adapter with the stand-in (no network):

   ```yaml
   when@test:
       nowo_task_board:
           sync:
               providers: { jira: { enabled: false } }
       services:
           app.fake_jira:
               class: Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider
               factory: ['Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider', 'jira']
               arguments: ['jira_test_token']
               tags: [nowo_task_board.task_provider]
   ```

   It answers id `jira` and checks the credential like the adapter (`basic`, an Atlassian Cloud `site`, an `email`).
5. **`CredentialScheme` has a new case, `Basic`** (audit ZGV-I4). Host code with an exhaustive `match` over
   `CredentialScheme` (no `default` arm) throws `UnhandledMatchError` on a `basic` credential: add the case (ClickUp's
   own `ClickUpAuthorization` refuses it with `unsupported_credential`). `ConnectionChoice::$kind` may be `Basic` for a
   Jira connection.
6. **`ProviderCredential::$options` is public** (audit ZGV-I3): any code that holds the credential reads `site` and
   `email`; only `__debugInfo()` redacts the e-mail. Never put a secret in the options.
7. **Custom providers** whose attachment addresses need the credential may implement the new optional
   `Sync\Provider\AttachmentUrlResolverInterface`; nothing to do otherwise.

**Unconfirmed against the live API** (written from the documentation; validated with the owner's test site): the
attachment redirect to `api.media.atlassian.com`, `search/jql` paging (`nextPageToken` / `isLast`), the time zone of JQL
dates (the adapter widens `updated >=` by 12 hours and `worklogDate` by one day, then filters worklogs by their exact
start), embedded worklogs (`total` above the embedded ones: the worklog endpoint is read), `users/search` short pages, and
boards on sites without Jira Software (403 / 404: no boards). See `tests/Fixtures/Jira/README.md`.

**A site change needs a new connection** (audit ZGW-L1): when the credential of a linked board's connection reference
later names another site (or, for any provider, another import scope), the board's runs are refused before any request
with `foreign_workspace` (translated in the 7 catalogues). Unlink the board and link it again. Hosts may raise
`sync.rate_limit.default_limit` for Jira connections (Jira Cloud's limits are higher than ClickUp's 100 a minute).

**Code inside lists** (audit ZGV-I1): a Jira code block inside a list item, a quote or a panel is indented in the
Markdown, and the sanitizer only trusts fences at the start of a line, so a `<` in that code shows as `\<`. Safe; a
top-level code block keeps its text exactly.

**Time entries**: worklogs are read for the linked project or board, window by window (JQL `worklogDate`, then each
issue's worklogs); the token reads everyone's worklogs it may see (admin mode). A window with more than 2 000 issues with
worklogs, or an issue with more than 20 000 worklogs, fails the time phase (`response_too_large`) rather than look
complete.

## To 3.11.1

No configuration change and no new host port.

### Client API question recipients

- **Clients** read the people they may ask from `GET <prefix>/v1/tasks/{id}/questions/recipients` and send each
  `subjectId` (`user:<public id>`) back unchanged in `POST tasks/{id}/questions` `recipients[]`. An unknown person or one
  the caller may not ask is `422 invalid_recipient` (`field: recipients`), nothing stored. The resolver's own id of a
  candidate (what a 3.10 client may have sent) is still accepted.
- **Question rows** of the client API name people by public id: `recipients[].id` and `answer(s)[].subject_id` are
  `user:<public id>` (or `null` for an external recipient), `asked_by.id`, `answered_by.id` and `withdrawn.by.id` are
  public ids (or `null`). A client that compared these with internal ids compares them with public ids (`GET me` →
  `user.id`) instead. The Task API and MCP are unchanged.
- **Hosts**: the translation uses `Api\Hook\TaskApiUsersInterface::find()` / `apiId()` (already wired for the client
  API) and the question recipient resolver's `subjectIdsOf()`; nothing to add.
- **Delete board**: each eraser batch now holds the board row's write lock in its own transaction (audit ZGN-I8); a host
  that wraps `TaskBoardEraser` calls in its own transaction keeps it (the batches become savepoints). A **resumed** call
  (with a cursor, e.g. a Messenger handler behind `board.delete_continuation`) on a board linked to a provider since the
  run started now throws `TaskLinkedToProviderException` (audit ZGS-L2): log it and stop; the user unlinks the board and
  deletes it again.

## To 3.11.0

```bash
composer update nowo-tech/task-board-bundle
```

No schema change, no BC break. Rebuild nothing: the bundle ships its built assets (`public/js/task-board.js`,
`public/css/task-board.css`); clear the cache so the two new routes load.

### Board management UI (Beacon request 2026-12-01)

- **New routes** `board_settings` (`/tools/task-board/board/{boardId}/settings`) and `board_delete`
  (`…/delete`), GET and POST, with their tenant-path copies. A host that lists its routes in `access_control` keeps
  them under `/tools/task-board`. Override their paths and names under `routes.*` like the others.
- **Who sees *Edit board* / *Delete board***: whoever `canManageBoard()` allows — by default the board's creator and
  `security.manage_roles` holders. A host that decides with its own roles (Beacon: project roles) answers
  `BoardAccessCheckEvent::ACTION_MANAGE` (already used by the eraser, the API's `board_update` / `board_delete`).
- **Host page with a board list** (e.g. an "All boards…" switcher that includes `_board_list.html.twig`): include
  `@NowoTaskBoardBundle/manage/_board_manage_dialogs.html.twig` once on that page, or the rows' Edit / Delete links open
  the full pages instead of the dialogs. Pass `manage_target_path` to come back to that page after a save.
- **Host breadcrumbs**: the full pages (no JavaScript, or a host link) use `breadcrumbsMode: auto`: BreadcrumbKit's
  trail wins when the host has one; `templates.board_settings` / `templates.board_delete` replace the pages.
- **Warnings or a refusal before a deletion**: listen to `TaskBoardEvents::BOARD_DELETE_CHECK`.
- **Big boards**: by default a deletion the request cannot finish goes on after the response (`kernel.terminate`, up to
  15 eraser slices). Under PHP-FPM that needs `fastcgi_finish_request()` (FrankenPHP and Symfony Runtime send the
  response first anyway). A host with a worker sets `board.delete_continuation` to its own
  `TaskBoardDeleteContinuationInterface` (e.g. a Messenger message that resolves the actor and calls
  `TaskBoardEraserInterface::deleteBoard()` with the cursor until `done`).
- **Templates**: `_inline_task_add.html.twig` now renders a `<textarea>` (one task per line) with the
  `nowo-task-board-quick-add` controller, and `_add_task_modal.html.twig` renders the new `parentId` field. A host
  override of either keeps working (the single-line input still posts one task); render `taskForm.parentId` to offer the
  parent.

### Realtime changes (audit ZGI)

With `change_publisher`: a task gets one row per board it changed on (it was one per task), a deleted task keeps only its
`task.deleted` row, and with `events.after_host_commit` a failed Messenger message publishes its changes. Clients that
dedupe by task id see no difference.

## To 3.10.0

```bash
composer update nowo-tech/task-board-bundle
```

No schema change. Every new port is optional; a host that sets none sees one behaviour change only: a client API
`POST tasks` whose `source` the host refuses (see below), and `humans_only` (below).

### Clock and time zone (every host)

The TimeTrack ledger's epoch and TimeTrack's `created_at` are both PHP wall-clock times in the default time zone (audit
ZFT-v4-I2). **The web servers, the console (cron, `recompute-totals`) and every Messenger worker must share the same
`date.timezone`** (set it in `php.ini`, not per entry point) and **an NTP-synchronised clock**. A process whose clock or
zone differs reads an entry's creation against the epoch on the wrong side of it: a total can then be counted twice or
missed until the entry's next event or a recompute.

### Client API: what changes for a client

- Every error answer now carries `request_id` (the host's `Nowo\CorrelationContract\CorrelationIdProviderInterface`,
  else null). Additive.
- A `source` the host's `TaskClientSourceLinkInterface` refuses is now `403 source_forbidden` (Beacon spec 267 contract
  C-6), not `422 source_not_visible`. No task is created, as before. A client that matched `422` must match `403`.
  Beacon Desktop builds against the new code; no other client is known.
- `me.features.realtime` and `me.features.files` are true when the host wired those ports.

### Beacon Desktop BD-4 (optional ports)

```yaml
nowo_task_board:
    change_publisher: App\Tasks\TaskChangePublisher       # Realtime\TaskBoardChangePublisherInterface
    client_api:
        realtime: App\Tasks\DesktopTaskRealtime           # ClientApi\Contract\TaskClientRealtimeInterface
        file_resolver: App\Tasks\DesktopTaskFiles         # now also TaskClientFileUrlResolverInterface
```

- **Budgets per kind:** implement `Api\Hook\TaskApiKindRateLimiterInterface` on your `api.hooks.rate_limiter` service
  (key by person and kind; see [CLIENT-API Budgets](CLIENT-API.md#budgets)). Without it nothing changes.
- **Notifications preview:** keep your host route; add `TaskClientApiListener::ROUTE_BUDGET => ['preview']` to its
  defaults to spend the preview budget.
- **Realtime:** issue a subscribe-only JWT for exactly the topic you are given; the bundle refuses anything wider (`500`).
- **Change publisher:** publish asynchronously (Messenger) to the topics of the people who may read each task **now**;
  keep the payload ids only.

### Humans only: agents may raise a gate

`api` / `mcp` callers may now set `humans_only: true` on a new column and change it from false to true on an existing one
(`API_WRITE` names `humans_only` in `changedFields`). On a board without column types the completion is the last column:
a **new flagged column** is added last and so takes the completion over from the previous last column, even when that
one was a flagged done column (the completion stays behind a gate, now the new column's; audit ZGD-I4). Clearing it, deleting a flagged column or reordering / retyping it
away from the completion stays `403 STATUS_HUMANS_ONLY`. To keep the 3.9 rule (no change at all):

```yaml
nowo_task_board:
    api:
        machine_may_tighten_humans_only: false
```

## To 3.9.2

```bash
composer update nowo-tech/task-board-bundle
```

No schema change, nothing to change. With TimeTrack >= 2.5, an imported entry written after the ledger's epoch whose
"Updated" import is handled before its "Created" import is no longer undercounted (audit ZFT-v2-L1). A total left wrong
by 3.9.0 or 3.9.1 that way stays wrong until the entry's next event or a recompute
(`nowo:task-board:time-track:recompute-totals`, see [To 3.9.1](#to-391)).

- **Drain TaskBoard <= 3.8 workers first.** Stop or drain every worker and message queue still running TaskBoard <= 3.8
  before the first 3.9.x process handles a TimeTrack event. A 3.8 worker moves totals without writing the ledger. An
  entry it counts after the epoch is then taken as not yet counted, and its next import counts it twice. A rolling
  upgrade that mixes both is not supported: if one happened, run the recompute afterwards.
- The recompute now writes the epoch one second after now (audit ZFT-v3-L1), so an entry written in its own second is
  not counted twice. Run it while no time is being tracked, as before.

## To 3.9.1

```bash
composer update nowo-tech/task-board-bundle
```

No schema change. With TimeTrack >= 2.5 the task totals are reconciled with each entry's current state in TimeTrack
(audits ZFT-L1 / ZFT-L2): every void, unvoid, correction, timer stop, creation or import re-reads the entry through
TimeTrack's public read port (`Nowo\TimeTrackBundle\Query\TimeEntryQueryInterface`) under the ledger lock, so events
handled out of order no longer leave a total wrong. Nothing to change in a host that uses the container; one that builds
`TaskTimeTrackTotals` by hand may pass `Bridge\TimeTrack\TimeTrackEntryStateReader` as its third argument (without it,
the 3.9.0 behaviour).

- The ledger (`task_board_time_track_counts`) gets one reserved row, `#nowo-task-board:time-track-ledger:epoch`, on first
  use: entries TimeTrack wrote before it and that the ledger does not know are taken as counted (TaskBoard <= 3.8).
- A total left wrong by 3.9.0 (a void and an unvoid of the same second, or a void handled before its creation event)
  stays wrong until it is recomputed: run `nowo:task-board:time-track:recompute-totals --dry-run`, then without
  `--dry-run`, while no time is being tracked. Since 3.9.1 the command also drops the ledger rows of the tasks it sets and
  moves the epoch to now, so later changes start from the recomputed totals.
- Two known limits, both rare: (a) right after the upgrade, before the epoch row exists, a void handled before the
  creation event of an entry written just before it is taken as counted (the 3.9.0 behaviour), once per host; (b) on
  MySQL / MariaDB `REPEATABLE READ`, a host that calls the listeners inside its own older transaction reads that
  transaction's snapshot of the entry — only when TimeTrack shares TaskBoard's connection. Either drift lasts until
  the entry's next event or a recompute.
- The personal-data export has a new section, `voids_made` (UserKit's `task_board` section lists it as is).

## To 3.9.0

```bash
composer update nowo-tech/task-board-bundle
```

Owner decision D-20261129-21 (tracked time is voided, never deleted) and Beacon D-20261129-07 (task totals follow
TimeTrack 2.5). Run a migration, then read the BC notes.

### Schema change for every host: voids and the TimeTrack ledger

Four nullable columns on `task_board_task_time_entries` and one new table. Existing entries stay as they are (not
voided); the ledger starts empty and fills as TimeTrack changes arrive.

```bash
php bin/console doctrine:migrations:diff   # or make:migration
php bin/console doctrine:migrations:migrate
```

The diff should contain (MySQL shown; PostgreSQL uses `TIMESTAMP(0) WITHOUT TIME ZONE` and `VARCHAR`):

```sql
ALTER TABLE task_board_task_time_entries ADD voided_at DATETIME DEFAULT NULL, ADD voided_by_id VARCHAR(64) DEFAULT NULL,
    ADD voided_by_name VARCHAR(180) DEFAULT NULL, ADD void_reason VARCHAR(500) DEFAULT NULL;
CREATE TABLE task_board_time_track_counts (entry_id VARCHAR(64) NOT NULL, task_id VARCHAR(36) DEFAULT NULL,
    seconds INT NOT NULL, applied_at DATETIME NOT NULL, INDEX idx_task_board_time_track_counts_task (task_id),
    PRIMARY KEY (entry_id));
```

On MySQL / MariaDB `voided_by_id`, `entry_id` and `task_id` get the binary collation of the bundle's other key columns
(REQ-SEC-006, audit ZFT-L4): the diff shows it.

Down: `ALTER TABLE task_board_task_time_entries DROP voided_at, DROP voided_by_id, DROP voided_by_name, DROP void_reason;
DROP TABLE task_board_time_track_counts;`. A host on `database.mapping_type: xml` gets the same columns from the
updated XML files.

### BC: time entries are voided, never deleted

- **Task page.** The trash button of a manual entry is gone; *Void* / *Restore* open a dialog that asks a reason. A
  Twig override of `manage/_task_time_section.html.twig` still gets `timeEntryRemoveForm`, but `removableTimeEntryIds`
  is always `[]`; draw *Void* / *Restore* from the new `voidableTimeEntryIds` (and `entry.voided`, `entry.voidReason`,
  `entry.voidedByName`, `entry.voidedAt`), with links to `nowo_task_board_route('task_time_void')` /
  `('task_time_unvoid')` opened as a remote dialog, as the bundle's template does.
- **`routes.task_time_remove`** stays registered and answers **410 Gone** with a plain-text message; nothing is read or
  deleted. A host link or form that posted to it should post a reason to `task_time_void` instead.
- **Task API.** `DELETE /v2/team/{team_id}/time_entries/{timer_id}` answers **410** `TIME_002` (was 403 `TIME_002`;
  same code). Void with `POST …/time_entries/{timer_id}/void` `{"reason": "…"}`. Time entries carry `voided`,
  `voided_at`, `void_reason`. A host time store (`api.hooks.time_entries`) that can void implements the optional
  `TaskApiTimeEntryVoidInterface`; without it the void routes answer 403 `TIME_003`.
- **Totals.** A voided entry counts in no total. A host that sums `task_board_task_time_entries.minutes` itself adds
  `AND voided_at IS NULL` (or reads `TaskTimeEntry::getCountedMinutes()`).
- **PHP.** `TaskTimeLoggerInterface::remove()` / `TaskTimeLogger::remove()` are deprecated (removed in 4.0); call
  `TaskTimeVoidService::void($task, $entryId, $actor, $reason)`. `TaskApiTimeEntry` gains two optional trailing
  arguments (`voidedAt`, `voidReason`): a host that builds it positionally keeps working.
- **Audit.** Listen to `TaskBoardEvents::TASK_TIME_VOIDED` / `TASK_TIME_UNVOIDED` (post-commit, ids and scalars).
  `TASK_TIME_REMOVED` is no longer dispatched by the bundle's routes.

### TimeTrack hosts: TaskBoard owns the task totals

With TimeTrack >= 2.5, `Task::$totalTimeSeconds` follows `TIME_ENTRY_VOIDED`, `TIME_ENTRY_UNVOIDED` and
`TIME_ENTRY_CORRECTED` from **every** channel. In the same release that adopts 3.9.0, remove anything of yours that moves
the total for those changes, or it moves twice:

- a listener of those events calling `TaskCommandsInterface::adjustTotalTime()` (Beacon:
  `App\TimeTrack\Infrastructure\Kit\TaskTimeFollowsEntryChangesListener`);
- the `adjustTotalTime()` call that follows a `TimeEntryOperationsInterface::correct()` in your own correction page
  (Beacon: `OwnEntryCorrector::moveTaskTotal()`): the bundle follows the `TIME_ENTRY_CORRECTED` that `correct()`
  dispatches, web channel included.

`adjustTotalTime()` itself stays for other adjustments. Entries changed before the upgrade are handled from each event's
"before" values.

**Already on TimeTrack >= 2.5 with TaskBoard <= 3.8 and no bridge of your own** (audit ZFT-I1): your totals still hold
the time of entries voided or corrected back then, and from 3.9.0 on each later change moves them by the difference, so
a first unvoid would count an entry twice. Recompute once, after the migration, while no time is being tracked:

```bash
php bin/console nowo:task-board:time-track:recompute-totals --dry-run   # how many totals differ
php bin/console nowo:task-board:time-track:recompute-totals             # set them (500 tasks a unit; --board <id> for one board)
```

or in SQL (the same rule: a task's tracked total is the sum of its non-voided TimeTrack entries; manual TaskBoard
entries are not part of it, they are added when read and already skip voided ones):

```sql
UPDATE task_board_tasks t
SET total_time_seconds = COALESCE((SELECT SUM(e.duration_seconds) FROM time_track_entries e
                                   WHERE e.task_id = t.id AND e.voided_at IS NULL), 0);
```

Beacon does not need it (its bridge listener kept the totals in step). `TimeSpentAggregatorListener` and `ImportedTimeAggregatorListener` now take `TaskTimeTrackTotals` in
their constructors (a host that built them by hand passes it; through the container nothing changes). With TimeTrack 1.x
nothing changes.

### Host routes under the client API prefix

Nothing to do. If you add routes under `<client_api.prefix>/v1`, set the `TaskClientApiListener::ROUTE_SCOPE` default to
get the client API's checks: see [CLIENT-API](CLIENT-API.md#host-routes-under-the-prefix).

## To 3.8.1

```bash
composer update nowo-tech/task-board-bundle
```

No action. `TaskApiAudit` takes the contracts `EventDispatcherInterface` (a supertype of the component one), so a host
that built it by hand keeps working and a host on Symfony 8.2 no longer logs the autowiring-alias deprecation.

## To 3.8.0

```bash
composer update nowo-tech/task-board-bundle
```

No BC break, no schema change, nothing to do. `templates.task_time_before` keeps working: it is now the first
`before_time` host section (key `task_time_before`), drawn where it was. One difference: like every host section, it is
drawn only for the signed-in user (the token user) who passes the task's view check and, with tenancy, the tenant check.
On the bundle's own task page and panel that is the same people as before. A host that renders `task.html.twig` or
`_task_blocks.html.twig` from its own controller for someone who is not the signed-in user no longer gets the timer
there. What is new, all opt-in:

- **Host sections** of the task page and panel: `templates.task_sections` and tagged `TaskSectionProviderInterface`
  services, at `before_time`, `after_subtasks`, `before_relations` or `after_activity`. A host that grew one wrapper
  template in `task_time_before` (a timer plus more) can split it: keep the timer in `task_time_before` and move the rest
  to `task_sections` or a provider.
- **Host tabs** of the task page: `templates.task_tabs`, each a link to a host page, shown only when a
  `TaskTabVisibilityInterface` service (or a `TaskBoardEvents::TASK_TAB_CHECK` listener) allows it. Without one, no tab is
  drawn.
- A template that overrides `_task_blocks.html.twig` blocks keeps working. A host that overrides `nowo_task_time` and
  includes `nowo_task_board_task_time_before` itself still draws its timer; to also draw the other `before_time`
  sections, include `@NowoTaskBoardBundle/manage/_task_host_sections.html.twig` with
  `{sections: taskHostSections.before_time|default([]), position: 'before_time'}` instead.

See [USAGE](USAGE.md#task-page-sections-and-tabs-since-380).

## To 3.7.0

```bash
composer update nowo-tech/task-board-bundle
```

No BC break: every new constructor argument is optional and appended, every new option is off. It pulls in
`nowo-tech/correlation-contract` ^0.1 (no dependency beyond PHP). What changes:

- **Schema change for every host (Beacon spec 235, FR-004): one nullable column and its index.** Nothing is rewritten.
  Run the migration **before** the deploy (the new code selects the column). The demo ships it as
  `demo/symfony8/migrations/Version20261128120000.php`; `doctrine:migrations:diff` writes the same (replace the table
  name if you use `table_prefix`). The XML mapping (`database.mapping: xml`) maps it too.

  ```sql
  -- MySQL / MariaDB
  ALTER TABLE task_board_task_change_history ADD correlation_id VARCHAR(64) DEFAULT NULL;
  CREATE INDEX task_board_change_history_correlation_idx ON task_board_task_change_history (correlation_id);
  -- PostgreSQL
  ALTER TABLE task_board_task_change_history ADD correlation_id VARCHAR(64) DEFAULT NULL;
  CREATE INDEX task_board_change_history_correlation_idx ON task_board_task_change_history (correlation_id);
  -- SQLite (add the column in place, no table rebuild)
  ALTER TABLE task_board_task_change_history ADD COLUMN correlation_id VARCHAR(64) DEFAULT NULL;
  CREATE INDEX task_board_change_history_correlation_idx ON task_board_task_change_history (correlation_id);
  ```

- **Correlation id.** Register your `Nowo\CorrelationContract\CorrelationIdProviderInterface` (an alias or a service
  with that id; AuditKit's provider in Beacon) and every new history row keeps the id of its request, message or command.
  Without one the column stays `NULL`. No option to set.
- **Channel without a provenance provider.** The `channel` columns of history rows, tasks and comments used to stay
  `NULL` when `write_provenance_provider` was not set (or answered null). They now get the channel the bundle's entry
  point declares: `web` (board pages), `api` (Task API writes), `app` (client API), `cli` (`nowo:task-board:import`,
  `nowo:task-board:sync`). So the Task API's `channel` field and the "via …" line of the history show a value for new
  writes. A host provider that answers keeps winning, whole. A new `WriteChannel::Cli` case (`cli`) exists: a `match`
  over `WriteChannel` in host code needs an arm (or a default) for it; translations `task_board.history.channel.cli` are
  shipped in the 7 locales. Host entry points declare their own channel with `Provenance\WriteChannelScope::run()` or
  `#[Provenance\Attribute\AsWriteChannel]` ([USAGE](USAGE.md#member-badges-and-write-provenance-since-218)).
- **Client API sign-out (Beacon Desktop BDA13-L2).** `POST <prefix>/v1/logout` (route
  `nowo_task_board_client_v1_logout`) answers `204` and, with the new optional `client_api.token_revoker` (a
  `ClientApi\Contract\TaskClientTokenRevokerInterface`), revokes the presented token server-side; `me.features.serverLogout`
  says which. Beacon: implement the revoker over TimeTrack's `ClientFamilyTokenAuthenticator` (`tasks` family, this token
  only, idempotent, committed before it returns) and set the option; Desktop then calls it on "Disconnect" / "Sign out".
  The route sits under the client API's existing stateless firewall: nothing to change in `security.yaml`. Audit it from
  `TaskBoardEvents::CLIENT_API_LOGGED_OUT`. Logout spends `api.hooks.rate_limiter`: `failedTokenState()` /
  `registerFailedToken()` for the IP, and `consume()` with token id `logout:<tokenId>` (a key apart from the token's
  reads). A firewall `user_checker` that refuses a disabled account makes logout `401`: revoke client tokens on disable.
  See [CLIENT-API](CLIENT-API.md#routes).
- **`cli` in the Task API.** The OpenAPI `channel` (tasks, comments) and question `via` enums gain `cli`; a client
  generated with strict enums needs regenerating.
- **AuditKit timeline source (optional).** With nowo-tech/audit-kit-bundle ^2.2 installed, the task changes and comments
  join AuditKit's timeline (`TimelineSubject('task', $taskId)`, source `task_board`), filtered by the signed-in user's
  access to the task. Nothing to configure; without AuditKit nothing is registered
  ([USAGE](USAGE.md#member-badges-and-write-provenance-since-218)).

## To 3.6.0

**Overrides of the board dialogs.** `_add_task_modal.html.twig`, `_add_column_modal.html.twig` and `_edit_column_modal.html.twig`
are now fragments (the content of a remote dialog: body and a `[data-nowo-ui-dialog-actions]` footer), not `<dialog>` markup. A
host that overrides them, or `_board_column.html.twig`, `_column_menu.html.twig` or the calendar partials, takes the new openers
(`_dialog_openers.html.twig`) and shells (`_dialog_shells.html.twig`). A host that renders the board page from its own controller
no longer passes `taskForm`, `columnForm`, `editColumnForm`, `columnDeleteForm` or `columnDeleteWarnings`.

## To 3.5.0

From **3.4.1**:

```bash
composer update nowo-tech/task-board-bundle
```

From **3.4.x**, no code change is required. Beacon Desktop permission parity (spec 262 block B): the client API
(`/task-board/v1`) can now tell a client that the person lost the Tasks permission without signing it out.

- **New host signal.** `Nowo\TaskBoardBundle\ClientApi\Exception\TaskBoardModuleForbiddenException`, thrown with the
  token's `TaskClientPrincipal`, makes the API answer
  `403 {"ok": false, "error": "module_forbidden", "message": "Tasks is not available for this account.", "module": "tasks"}`
  (`Cache-Control: no-store, private`, no `WWW-Authenticate`; audit reason `module_forbidden`). Throw it from
  `TaskClientPrincipalResolverInterface::resolve()` only. Never throw it from `TaskBoardAccessCheckerInterface::canAccess()`:
  that port is shared with the web UI, the personal Task API, SearchKit and commands, which do not catch it.
- **Unchanged.** A missing, unknown, expired or revoked token, a disabled or anonymised account (the resolver returns
  null, or `canAccess()` is false) still gets `401 invalid_token` with `WWW-Authenticate` and audit reason
  `account_inactive`, even if the resolver also throws the signal (the account check always runs). Nothing else
  produces the 403.
- **Beacon.** When Beacon wires the `tasks`-family resolver (planned Beacon v1.183, over TimeTrack's
  `ClientFamilyTokenAuthenticator`), it must map TimeTrack's `ClientCapabilitiesResolver::MODULE_FORBIDDEN` refusal for
  the `tasks` family to `throw new TaskBoardModuleForbiddenException($principal)` (the principal of the valid token)
  instead of returning null, which would give 401 and sign Desktop out; keep returning null for the other refusals. Add
  a functional test then: tasks token, capabilities provider says `tasks: false` gives 403 `module_forbidden` and the
  token is kept.
- **Clients** that treated 401 as "no Tasks access" must handle 403 `module_forbidden` (refresh capabilities, hide Tasks,
  keep the session); 401 now only means the token or the account is no longer valid.
- **Budget order (audit ZDF-L1).** The person's request budget is consumed right after the token resolved, before the
  access, scope and context refusals: a request those checks refuse now spends one request of the budget. For client API calls `consume()` now gets the
  token's principal with an empty `where` (the context is resolved after the budget), so a limiter keyed on tenants
  would see no tenant; one keyed on the token id is unaffected.

## To 3.4.1

From **3.4.0**:

```bash
composer update nowo-tech/task-board-bundle
```

### To 3.4.1

```bash
composer require nowo-tech/task-board-bundle:^3.4.1
```

- **Client API: `kernel.secret` must not be empty** (audit ZCS-v-I4). With `client_api.principal_resolver` set, an
  empty or missing `kernel.secret` fails the container build; when it comes from an env var (`APP_SECRET`) that is empty
  at runtime, the first client API request fails with a `LogicException`. Set `framework.secret` (normally
  `APP_SECRET`) to a long random value. Nothing changes for a host that already has a secret, and cursors already handed
  out stay valid (3.4.0 cursors still decode). A host that ran the client API with an empty secret was exposed: its
  cursors could be read and forged; setting a secret invalidates them (the app reloads its lists).
- **Beacon Desktop**: the board list (`GET boards`) has no `counts`; only `GET boards/{id}` returns `counts.open`
  (audit ZCS-v-I3, accepted deviation from `BEACON_DESKTOP_TASKS.md` §4.2). The board picker must not expect counts.

## To 3.4.0

```bash
composer require nowo-tech/task-board-bundle:^3.4
```

No BC break: every new option is off (or additive), `TenantCredentialSourceInterface` is unchanged, and every new
constructor argument is optional and appended.

### Schema change: two indexes

For the client API's `changes` and `my-tasks` (the same SQL on MySQL 8 / 9, MariaDB, PostgreSQL and SQLite; table prefix
`task_board_`, change it if you set `table_prefix`), or `doctrine:migrations:diff`:

```sql
CREATE INDEX task_board_tasks_board_updated_idx ON task_board_tasks (board_id, updated_at);
CREATE INDEX task_board_member_user_role_idx ON task_board_task_members (user_id, member_role);
```

Nothing reads differently without them; they only keep the two queries cheap.

### Personal-data export (UserKit section `task_board`)

With nowo-tech/user-kit-bundle installed, UserKit's export now has a `task_board` section (registered automatically;
`personal_data.user_kit: false` turns it off when your application calls
`PersonalData\TaskBoardPersonalDataExporterInterface` itself). A DDD host without UserKit calls the interface (public
service) from its own export. It lists ids, dates and metadata — boards and tasks the person created, assignments,
comments, documents, history and member history, last writes, custom field values they set, time entries, questions,
recurring series, import plans and the remote people mapped to them (a person only *suggested* by an unverified e-mail
match by ids only, audit ZCS-L4) — never a secret, a token, a connection reference
or a comment / description body. Your erasure flow does not change (`TaskSyncPeopleReassigner::detachUser()`, then
`TaskRecurrenceManager::forgetAuthor()`); after it, every section an erasure step reaches is empty.

### The token page's way back (optional)

Implement `Sync\Hook\TenantCredentialReturnAwareSourceInterface::tenantCredentialFormUrlWithReturn()` on your
credential source (`sync.credential_resolver`) to send the person back to the import plan's Connect step after they
paste a token: `$returnTo` is a same-origin path the bundle already checked with `OAuthReturnPath::isSafe()`; check it
again when you keep it. Without it the link is `tenantCredentialFormUrl()`, as before.

### "Forget this person" (optional)

`sync.people_forget: true` shows the action on the People page; a listener of
`TaskBoardEvents::SYNC_PERSON_FORGET_CHECK` must call `SyncPersonForgetCheckEvent::allow()` (denied by default; asked
once per page with `personId` null, and again before a forget with the person's id). The person must also manage the
board's connection. Route `board_connection_people_forget` (`POST
/tools/task-board/board/{boardId}/connection/people/{personId}/forget`), CSRF token id
`task_board_connection_people_forget`. A host that overrides `templates.connection_people` adds the per-person button
and `manage/_connection_person_forget_dialog.html.twig` (variable `peopleForgetForms`).

### Client API v1 (optional)

See [CLIENT-API](CLIENT-API.md). Off until `client_api.principal_resolver` is set; it needs `api.enabled` and
`client_api.context_policy` (the build fails with a message otherwise) and a stateless firewall with
`nowo_task_board.client_api.authenticator` on `^%nowo_task_board.client_api.v1_path_prefix%/`, before any firewall that
matches the same prefix.

### Beacon adoption

1. **Config** (`config/packages/nowo_task_board.yaml`):
   ```yaml
   nowo_task_board:
       client_api:
           principal_resolver: App\Tasks\DesktopTasksClient   # over TimeTrack's ClientFamilyTokenAuthenticator, family 'tasks'
           context_policy: App\Tasks\DesktopTasksClient       # personal / org:<uuid>; minus organisations with task_api_allowed = false
           reference_resolver: App\Tasks\DesktopTaskReferences
           link_visibility: App\Tasks\DesktopTaskReferences   # issues, chat messages, wiki pages, monitors
           file_resolver: App\Tasks\DesktopTaskFiles          # beacon-file images (visibility; the signed URL comes in 3.5.0)
           source_link: App\Tasks\DesktopTaskSources          # chat_message sources the person may read now
           file_scheme: beacon-file
           prefix: /api/task-board                             # routes under /api/task-board/v1
           context_header: X-Beacon-Context
       sync:
           people_forget: true
       personal_data:
           user_kit: true                                      # the default
   ```
   `TASK_API_ENABLED` stays host-side (a runtime setting the bundle does not read): to answer "as if off" (`404`, §3.1
   of the design), add a `kernel.request` listener at priority 9 (before the firewall) that returns a `404` under
   `/api/task-board/v1/` while the switch is off; returning null from the resolver instead answers `401 invalid_token`.
   The organisation gate is `taskApiAllowed`: organisations with `task_api_allowed = false` are left out of
   `contextsFor()` and `allows()` (`403 context_forbidden`), and their tenants out of `whereFor()`.
2. **Firewall** (`security.yaml`), before the Task API's `^/api/` firewall:
   `task_board_client: {pattern: ^/api/task-board/v1/, stateless: true, provider: …, custom_authenticators:
   [nowo_task_board.client_api.authenticator], entry_point: nowo_task_board.client_api.authenticator}`.
3. **Scopes** of the `tasks` scope family (`DeviceScopeFamilyProviderInterface`): `task-board:read`,
   `task-board:write` (`tasks:read` stays the `time` family's).
4. **Events**: listen to `nowo_task_board.client_api_denied` (`TaskClientApiDeniedEvent`, audit of refusals with the
   family) and `nowo_task_board.sync_person_forget_check` (`SyncPersonForgetCheckEvent::allow()` for project and
   organisation managers). `nowo_task_board.api_write` already has Beacon's listener (writes arrive with
   `channel: app`).
5. **Channel `app` is a person** (Q-BD-24): `HumansOnlyColumnTransitionPolicy` lets it into *humans only* columns. A
   host transition policy or `API_WRITE` listener that blocks automation by `channel === 'api'` decides for `app` too
   (audit ZCS-I5).
6. **Throttling**: the bundle counts the person's budget only after the token and the context are accepted; keep the
   per-IP limit of the family authenticator in front of it (audit ZCS-I6).
7. **Provenance**: the write provenance provider answers `WriteChannel::App` for paths under `/api/task-board/v1`, with
   the device label as the actor label.
8. **Revocation and erasure** (B-T8): call `TaskApiIdempotencyStoreInterface::forget(hash('sha256',
   'nowo-task-board-api|' . $tokenId))` when a `tasks` token is revoked and for every `tasks` token of an erased user (the
   client API uses the Task API's store and scope).
9. **Routes**: `nowo_task_board_client_v1_*` (19, see the OpenAPI document) and
   `nowo_task_board_board_connection_people_forget`. No template override is needed.
10. **Schema**: the two indexes above.
11. **Cursors** are sealed with `kernel.secret`: rotating it invalidates the cursors the app holds (it reloads).

## To 3.3.0

```bash
composer require nowo-tech/task-board-bundle:^3.3
```

UiKit `^2.74.1` and FormKit `^2.25.1` are required (their latest minors).

### Schema change: custom field provenance and version

`task_board_custom_fields` gets three columns — `source_ref` (where an import created the field, a key column: binary
on MySQL / MariaDB), `source_options` (the provider's option ids) and `version` (REQ-RUNTIME-003) — and a unique index
on (`board_id`, `source_ref`). A new table, `task_board_custom_field_tombstones`, remembers the imported fields deleted
on a board (audit ZCF-L2: a re-import does not create them again). Generate a migration (`doctrine:migrations:diff`) or apply the SQL of your platform
(table prefix `task_board_`; change it if you set `table_prefix`). Existing fields get version 1 and no marker.

MySQL 8 / 9:

```sql
ALTER TABLE task_board_custom_fields ADD source_ref VARCHAR(191) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, ADD source_options JSON DEFAULT NULL, ADD version INT DEFAULT 1 NOT NULL;
CREATE UNIQUE INDEX uniq_task_board_custom_fields_source ON task_board_custom_fields (board_id, source_ref);
CREATE TABLE task_board_custom_field_tombstones (id VARCHAR(36) NOT NULL, deleted_at DATETIME NOT NULL, name VARCHAR(128) NOT NULL, source_ref VARCHAR(191) NOT NULL COLLATE `utf8mb4_0900_bin`, board_id VARCHAR(36) NOT NULL, UNIQUE INDEX uniq_task_board_custom_field_tombstones (board_id, source_ref), INDEX IDX_A7286CF5E7EC5785 (board_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_custom_field_tombstones ADD CONSTRAINT FK_A7286CF5E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE;
```

MariaDB:

```sql
ALTER TABLE task_board_custom_fields ADD source_ref VARCHAR(191) COLLATE `utf8mb4_nopad_bin` DEFAULT NULL, ADD source_options JSON DEFAULT NULL, ADD version INT DEFAULT 1 NOT NULL;
CREATE UNIQUE INDEX uniq_task_board_custom_fields_source ON task_board_custom_fields (board_id, source_ref);
CREATE TABLE task_board_custom_field_tombstones (id VARCHAR(36) NOT NULL, deleted_at DATETIME NOT NULL, name VARCHAR(128) NOT NULL, source_ref VARCHAR(191) NOT NULL COLLATE `utf8mb4_nopad_bin`, board_id VARCHAR(36) NOT NULL, UNIQUE INDEX uniq_task_board_custom_field_tombstones (board_id, source_ref), INDEX IDX_A7286CF5E7EC5785 (board_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_custom_field_tombstones ADD CONSTRAINT FK_A7286CF5E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE;
```

PostgreSQL:

```sql
ALTER TABLE task_board_custom_fields ADD source_ref VARCHAR(191) DEFAULT NULL;
ALTER TABLE task_board_custom_fields ADD source_options JSON DEFAULT NULL;
ALTER TABLE task_board_custom_fields ADD version INT DEFAULT 1 NOT NULL;
CREATE UNIQUE INDEX uniq_task_board_custom_fields_source ON task_board_custom_fields (board_id, source_ref);
CREATE TABLE task_board_custom_field_tombstones (id VARCHAR(36) NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, name VARCHAR(128) NOT NULL, source_ref VARCHAR(191) NOT NULL, board_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_custom_field_tombstones ON task_board_custom_field_tombstones (board_id, source_ref);
CREATE INDEX IDX_A7286CF5E7EC5785 ON task_board_custom_field_tombstones (board_id);
ALTER TABLE task_board_custom_field_tombstones ADD CONSTRAINT FK_A7286CF5E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE;
```

SQLite:

```sql
ALTER TABLE task_board_custom_fields ADD COLUMN source_ref VARCHAR(191) DEFAULT NULL;
ALTER TABLE task_board_custom_fields ADD COLUMN source_options CLOB DEFAULT NULL;
ALTER TABLE task_board_custom_fields ADD COLUMN version INTEGER DEFAULT 1 NOT NULL;
CREATE UNIQUE INDEX uniq_task_board_custom_fields_source ON task_board_custom_fields (board_id, source_ref);
CREATE TABLE task_board_custom_field_tombstones (id VARCHAR(36) NOT NULL, deleted_at DATETIME NOT NULL, name VARCHAR(128) NOT NULL, source_ref VARCHAR(191) NOT NULL, board_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_A7286CF5E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE UNIQUE INDEX uniq_task_board_custom_field_tombstones ON task_board_custom_field_tombstones (board_id, source_ref);
CREATE INDEX IDX_A7286CF5E7EC5785 ON task_board_custom_field_tombstones (board_id);
```

Several fields with no marker (or tenant fields, `board_id` NULL) are allowed on all four engines (NULLs are distinct).
Without this schema every custom field read fails, so apply it before deploying 3.3.

### Native fields from the ClickUp import

Nothing to do for existing connections: a field lands on a native field only when an import plan chose it (Fields
step). The run's actor (the plan's starter) needs the right the Custom fields page asks to **create** a field or to land
values on an **existing** one (audit ZCF-L1; the restructure policy, `restructure.policy`: a board's field needs
`mayRestructureBoard()` — by default the board's manage right —, a tenant field `mayManageFolders()`). Without it the run
warns `native_field_refused`, leaves the definition untouched and keeps those values as synced, read-only fields; the
wizard offers only the fields its user may change. An imported field deleted here (on the page, through the manager or by
applying a board configuration without it) stops being imported: the run warns `native_field_deleted` and imports
neither the field nor its values (not even as synced, read-only fields; audit ZCFv-L1) until *Import it again* on the
page clears its tombstone (route `board_field_reimport`); the next sync then reads every task again (the connection's
watermark is cleared) and brings the field and its values back (audit ZCFv2-L1). While a sync of the board runs it is
refused with the new reason `TaskCustomFieldRefusedException::SYNC_RUNNING` (audit ZCFv3-L1). A host that builds
`TaskCustomFieldManager` by hand passes `SyncNativeFieldReread` for that. A definition edit or option merge made from a transaction
whose snapshot is older than the locked row is refused (`changed`; audit ZCFv-L2); the import then warns
`native_field_changed`, keeps the previous watermark and imports those values at the next run. A drop-down field's
options follow the provider's option ids; an option deleted here is not recreated. There is no overwrite mode: a value
changed here is kept and the provider's value is noted in a comment.

`TaskCustomFieldManager::update()` and `delete()` take an optional `$expectedVersion`. A host form that edits
definitions should send the version it showed (`TaskCustomField::getVersion()`) and handle
`TaskCustomFieldRefusedException::CHANGED`; without it the edit still locks the row and raises the version (last
writer wins, as before). A definition refused for its name or options is refused before any transaction now.

### Custom fields page

A board's *Custom fields* page (routes `board_fields`, `board_field_new`, `board_field_edit`, `board_field_delete`;
templates `board_fields`, `board_field`) is on by default for users the restructure policy allows; the board and list
views show its action to them. A host with its own field screens sets `web_ui.custom_fields_page: false` (no routes, no
action). Check your firewall / access rules if you list TaskBoard paths explicitly (`/tools/task-board/board/{id}/fields…`).

### Personal data, search and export

- Native text values may name a person. Add `Field\TaskCustomFieldPersonalData::exportByValue()` /
  `exportBoard()` to your access request and `eraseByValue()` to your erasure chain (the host authorises the caller),
  next to `SyncFieldValueEraser`. The task history keeps earlier values as text (see SECURITY.md).
- `search_kit.custom_fields: true` lets the header search match native text values (off by default).
- The multi-board export has a new last column, *Custom fields*. A consumer that reads columns by position is not
  affected (it is appended).

## To 3.2.0

```bash
composer require nowo-tech/task-board-bundle:^3.2
```

### Schema change for hosts with sync: import plans

With `sync.enabled` the bundle maps two new tables (whether or not `sync.plans.enabled` is on). Generate a migration
(`doctrine:migrations:diff`) or apply the SQL of your platform (table prefix `task_board_`; change it if you set
`table_prefix`). On MySQL / MariaDB the key columns compare byte for byte, as the other key columns since 2.15.1.

MySQL 8 / 9:

```sql
CREATE TABLE task_board_sync_import_plan_items (id VARCHAR(36) NOT NULL, board_id VARCHAR(36) DEFAULT NULL, create_board TINYINT NOT NULL, status_map JSON NOT NULL, remote_statuses JSON DEFAULT NULL, status VARCHAR(16) NOT NULL, phase VARCHAR(16) NOT NULL, connection_id VARCHAR(36) DEFAULT NULL, run_id VARCHAR(36) DEFAULT NULL, report JSON NOT NULL, error_code VARCHAR(64) DEFAULT NULL, position INT NOT NULL, source_type VARCHAR(8) NOT NULL, source_id VARCHAR(128) COLLATE `utf8mb4_0900_bin` NOT NULL, source_label VARCHAR(255) NOT NULL, source_path JSON NOT NULL, board_name VARCHAR(255) NOT NULL, plan_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_import_plan_items_board (board_id), UNIQUE INDEX uniq_task_board_sync_import_plan_items_source (plan_id, source_type, source_id), INDEX IDX_3CE5A2CFE899029B (plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_sync_import_plans (id VARCHAR(36) NOT NULL, workspace_id VARCHAR(64) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, workspace_name VARCHAR(255) DEFAULT NULL, status VARCHAR(16) NOT NULL, layout VARCHAR(16) NOT NULL, reimport_mode VARCHAR(16) NOT NULL, step VARCHAR(16) NOT NULL, options JSON NOT NULL, field_map JSON NOT NULL, started_by_id VARCHAR(191) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, started_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, heartbeat_at DATETIME DEFAULT NULL, run_token VARCHAR(36) DEFAULT NULL, resume_at DATETIME DEFAULT NULL, report JSON NOT NULL, lock_key VARCHAR(64) DEFAULT NULL, error_code VARCHAR(64) DEFAULT NULL, cancel_requested TINYINT NOT NULL, version INT NOT NULL, tenant_key VARCHAR(191) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, provider VARCHAR(32) NOT NULL, connection_ref VARCHAR(191) NOT NULL, connection_label VARCHAR(255) NOT NULL, created_by_id VARCHAR(191) COLLATE `utf8mb4_0900_bin` DEFAULT NULL, created_at DATETIME NOT NULL, directory_id VARCHAR(36) DEFAULT NULL, INDEX idx_task_board_sync_import_plans_tenant (tenant_key, status), UNIQUE INDEX uniq_task_board_sync_import_plans_lock (lock_key), INDEX IDX_87D435692C94069F (directory_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_sync_import_plan_items ADD CONSTRAINT FK_3CE5A2CFE899029B FOREIGN KEY (plan_id) REFERENCES task_board_sync_import_plans (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_import_plans ADD CONSTRAINT FK_87D435692C94069F FOREIGN KEY (directory_id) REFERENCES task_board_sync_directories (id) ON DELETE SET NULL;
```

MariaDB:

```sql
CREATE TABLE task_board_sync_import_plan_items (id VARCHAR(36) NOT NULL, board_id VARCHAR(36) DEFAULT NULL, create_board TINYINT NOT NULL, status_map JSON NOT NULL, remote_statuses JSON DEFAULT NULL, status VARCHAR(16) NOT NULL, phase VARCHAR(16) NOT NULL, connection_id VARCHAR(36) DEFAULT NULL, run_id VARCHAR(36) DEFAULT NULL, report JSON NOT NULL, error_code VARCHAR(64) DEFAULT NULL, position INT NOT NULL, source_type VARCHAR(8) NOT NULL, source_id VARCHAR(128) COLLATE `utf8mb4_nopad_bin` NOT NULL, source_label VARCHAR(255) NOT NULL, source_path JSON NOT NULL, board_name VARCHAR(255) NOT NULL, plan_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_import_plan_items_board (board_id), UNIQUE INDEX uniq_task_board_sync_import_plan_items_source (plan_id, source_type, source_id), INDEX IDX_3CE5A2CFE899029B (plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_sync_import_plans (id VARCHAR(36) NOT NULL, workspace_id VARCHAR(64) COLLATE `utf8mb4_nopad_bin` DEFAULT NULL, workspace_name VARCHAR(255) DEFAULT NULL, status VARCHAR(16) NOT NULL, layout VARCHAR(16) NOT NULL, reimport_mode VARCHAR(16) NOT NULL, step VARCHAR(16) NOT NULL, options JSON NOT NULL, field_map JSON NOT NULL, started_by_id VARCHAR(191) COLLATE `utf8mb4_nopad_bin` DEFAULT NULL, started_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, heartbeat_at DATETIME DEFAULT NULL, run_token VARCHAR(36) DEFAULT NULL, resume_at DATETIME DEFAULT NULL, report JSON NOT NULL, lock_key VARCHAR(64) DEFAULT NULL, error_code VARCHAR(64) DEFAULT NULL, cancel_requested TINYINT NOT NULL, version INT NOT NULL, tenant_key VARCHAR(191) COLLATE `utf8mb4_nopad_bin` DEFAULT NULL, provider VARCHAR(32) NOT NULL, connection_ref VARCHAR(191) NOT NULL, connection_label VARCHAR(255) NOT NULL, created_by_id VARCHAR(191) COLLATE `utf8mb4_nopad_bin` DEFAULT NULL, created_at DATETIME NOT NULL, directory_id VARCHAR(36) DEFAULT NULL, INDEX idx_task_board_sync_import_plans_tenant (tenant_key, status), UNIQUE INDEX uniq_task_board_sync_import_plans_lock (lock_key), INDEX IDX_87D435692C94069F (directory_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_sync_import_plan_items ADD CONSTRAINT FK_3CE5A2CFE899029B FOREIGN KEY (plan_id) REFERENCES task_board_sync_import_plans (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_import_plans ADD CONSTRAINT FK_87D435692C94069F FOREIGN KEY (directory_id) REFERENCES task_board_sync_directories (id) ON DELETE SET NULL;
```

PostgreSQL:

```sql
CREATE TABLE task_board_sync_import_plan_items (id VARCHAR(36) NOT NULL, board_id VARCHAR(36) DEFAULT NULL, create_board BOOLEAN NOT NULL, status_map JSON NOT NULL, remote_statuses JSON DEFAULT NULL, status VARCHAR(16) NOT NULL, phase VARCHAR(16) NOT NULL, connection_id VARCHAR(36) DEFAULT NULL, run_id VARCHAR(36) DEFAULT NULL, report JSON NOT NULL, error_code VARCHAR(64) DEFAULT NULL, position INT NOT NULL, source_type VARCHAR(8) NOT NULL, source_id VARCHAR(128) NOT NULL, source_label VARCHAR(255) NOT NULL, source_path JSON NOT NULL, board_name VARCHAR(255) NOT NULL, plan_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_import_plan_items_board ON task_board_sync_import_plan_items (board_id);
CREATE UNIQUE INDEX uniq_task_board_sync_import_plan_items_source ON task_board_sync_import_plan_items (plan_id, source_type, source_id);
CREATE INDEX IDX_3CE5A2CFE899029B ON task_board_sync_import_plan_items (plan_id);
CREATE TABLE task_board_sync_import_plans (id VARCHAR(36) NOT NULL, workspace_id VARCHAR(64) DEFAULT NULL, workspace_name VARCHAR(255) DEFAULT NULL, status VARCHAR(16) NOT NULL, layout VARCHAR(16) NOT NULL, reimport_mode VARCHAR(16) NOT NULL, step VARCHAR(16) NOT NULL, options JSON NOT NULL, field_map JSON NOT NULL, started_by_id VARCHAR(191) DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, finished_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, heartbeat_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, run_token VARCHAR(36) DEFAULT NULL, resume_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, report JSON NOT NULL, lock_key VARCHAR(64) DEFAULT NULL, error_code VARCHAR(64) DEFAULT NULL, cancel_requested BOOLEAN NOT NULL, version INT NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL, provider VARCHAR(32) NOT NULL, connection_ref VARCHAR(191) NOT NULL, connection_label VARCHAR(255) NOT NULL, created_by_id VARCHAR(191) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, directory_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_import_plans_tenant ON task_board_sync_import_plans (tenant_key, status);
CREATE UNIQUE INDEX uniq_task_board_sync_import_plans_lock ON task_board_sync_import_plans (lock_key);
CREATE INDEX IDX_87D435692C94069F ON task_board_sync_import_plans (directory_id);
ALTER TABLE task_board_sync_import_plan_items ADD CONSTRAINT FK_3CE5A2CFE899029B FOREIGN KEY (plan_id) REFERENCES task_board_sync_import_plans (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_import_plans ADD CONSTRAINT FK_87D435692C94069F FOREIGN KEY (directory_id) REFERENCES task_board_sync_directories (id) ON DELETE SET NULL NOT DEFERRABLE;
```

SQLite:

```sql
CREATE TABLE task_board_sync_import_plan_items (id VARCHAR(36) NOT NULL, board_id VARCHAR(36) DEFAULT NULL, create_board BOOLEAN NOT NULL, status_map CLOB NOT NULL, remote_statuses CLOB DEFAULT NULL, status VARCHAR(16) NOT NULL, phase VARCHAR(16) NOT NULL, connection_id VARCHAR(36) DEFAULT NULL, run_id VARCHAR(36) DEFAULT NULL, report CLOB NOT NULL, error_code VARCHAR(64) DEFAULT NULL, position INTEGER NOT NULL, source_type VARCHAR(8) NOT NULL, source_id VARCHAR(128) NOT NULL, source_label VARCHAR(255) NOT NULL, source_path CLOB NOT NULL, board_name VARCHAR(255) NOT NULL, plan_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_3CE5A2CFE899029B FOREIGN KEY (plan_id) REFERENCES task_board_sync_import_plans (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE INDEX idx_task_board_sync_import_plan_items_board ON task_board_sync_import_plan_items (board_id);
CREATE UNIQUE INDEX uniq_task_board_sync_import_plan_items_source ON task_board_sync_import_plan_items (plan_id, source_type, source_id);
CREATE INDEX IDX_3CE5A2CFE899029B ON task_board_sync_import_plan_items (plan_id);
CREATE TABLE task_board_sync_import_plans (id VARCHAR(36) NOT NULL, workspace_id VARCHAR(64) DEFAULT NULL, workspace_name VARCHAR(255) DEFAULT NULL, status VARCHAR(16) NOT NULL, layout VARCHAR(16) NOT NULL, reimport_mode VARCHAR(16) NOT NULL, step VARCHAR(16) NOT NULL, options CLOB NOT NULL, field_map CLOB NOT NULL, started_by_id VARCHAR(191) DEFAULT NULL, started_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, heartbeat_at DATETIME DEFAULT NULL, run_token VARCHAR(36) DEFAULT NULL, resume_at DATETIME DEFAULT NULL, report CLOB NOT NULL, lock_key VARCHAR(64) DEFAULT NULL, error_code VARCHAR(64) DEFAULT NULL, cancel_requested BOOLEAN NOT NULL, version INTEGER NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL, provider VARCHAR(32) NOT NULL, connection_ref VARCHAR(191) NOT NULL, connection_label VARCHAR(255) NOT NULL, created_by_id VARCHAR(191) DEFAULT NULL, created_at DATETIME NOT NULL, directory_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_87D435692C94069F FOREIGN KEY (directory_id) REFERENCES task_board_sync_directories (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE INDEX idx_task_board_sync_import_plans_tenant ON task_board_sync_import_plans (tenant_key, status);
CREATE UNIQUE INDEX uniq_task_board_sync_import_plans_lock ON task_board_sync_import_plans (lock_key);
CREATE INDEX IDX_87D435692C94069F ON task_board_sync_import_plans (directory_id);
```

Nothing existing changes. Without this schema the plan pages fail; the rest of the sync keeps working.

### Import plans: what a host does (opt-in)

- Turn the pages on with `sync.plans.enabled: true` (default `false`: no route, no index entry).
- Implement `Sync\Hook\TenantCredentialSourceInterface` on your `credential_resolver` service: the tenant's
  connections, credential, token page and OAuth start (`TenantRef` holds the tenant key). A reference returned here
  must also work in `credentialFor()` for every board of that tenant.
- Grant the tenant action `import_plan` in a `TaskBoardEvents::TENANT_ACCESS_CHECK` listener
  (`TenantAccessCheckEvent::ACTION_IMPORT_PLAN`); by default only `security.manage_roles` holders may import.
- Pick the runner: inline by default (one slice per request, fine for small imports), `sync.plans.messenger.enabled:
  true` (route `Nowo\TaskBoardBundle\Sync\Plan\RunImportPlanSlice` to an async transport), or your own
  `sync.plans.runner` calling `ImportPlanRunner::runSlice()`.
- Optional: notify the actor on `SYNC_IMPORT_PLAN_FINISHED` / `SYNC_IMPORT_PLAN_FAILED`.
- Erasure and export: plan users are string ids with no foreign key, so a database cascade never clears them. Keep
  calling `TaskSyncPeopleReassigner::detachUser()` in your erasure (it clears `created_by_id` / `started_by_id`),
  and add `ImportPlanStore::exportFor($userId)` to your personal-data export. Plans are deleted after
  `sync.plans.keep_days` (90).
- A plan always runs as the user who started it: grant `import_plan` (and the board rights) to that user for as long
  as the import runs; revoking them stops it (`failed`, code `actor`).
- New routes (`routes.import_plan*`) and templates (`templates.import_plans`, `templates.import_plan`) only matter if
  you override names, paths or templates.

### Shared request budget per token

`sync.rate_limit.enabled` is **on by default**, for the existing board syncs too (not only import plans): every
ClickUp request takes from a one-minute budget kept in `cache.app` (or `sync.rate_limit.storage`), waiting inline up to
`sync.http.max_inline_wait`. Points to check:

- **Scope.** The budget is per connection **reference** (an HMAC of `clickup:<ref>`), not per token or tenant. Your
  references must be globally unique across tenants (a tenant-local `1`, `2` makes tenants share a budget); two
  references to one token get two budgets.
- **Storage.** `cache.app` is shared only by the processes of one server (filesystem); it is not shared across
  servers, and an APCu or array pool counts per process. Behind several servers point `storage` at Redis (or another
  shared pool).
- Set `enabled: false` to keep the 3.1 behaviour (only ClickUp's 429 answers slow the sync down).

Code changes that may touch you:

- `ProviderHttpClient::getJson()` takes an optional fourth argument (`?string $budgetKey`) and its constructor an
  optional `?ProviderRateBudget $budget`; both default to the 3.1 behaviour.
- `SyncOptions` gains `createOnly` (default `false`); `InMemoryTaskProvider` implements the new optional
  `CustomFieldListProviderInterface`.
- `TaskBoardConnection` options may hold `excludedFields` (provider field ids, one per line) on connections an import
  plan made.

## To 3.1.0

```bash
composer require nowo-tech/task-board-bundle:^3.1
```

No schema change and no new configuration key: nothing to do unless you want *Connect with ClickUp*.

### ClickUp OAuth (additive)

- Personal tokens keep working: a `ProviderCredential` without `options['scheme']` (or with `personal`) is sent as
  before. For OAuth connections return `new ProviderCredential($token, $ref, ['scheme' => 'oauth'])` from
  `credentialFor()`; the adapter sends `Authorization: Bearer`.
- A `scheme` value other than `personal` / `oauth` is now refused before the request with the new
  `ProviderErrorCode::UnsupportedCredential` (`unsupported_credential`). If your code has an exhaustive `match` on
  `ProviderErrorCode`, add that case.
- To offer the OAuth flow, implement `Sync\Hook\OAuthConnectionStartInterface` on your `credential_resolver` service,
  add the start and callback routes of the recipe in [sync.md](sync.md#host-recipe-start-and-callback-routes) using
  the autowirable `Sync\OAuth\ClickUpOAuthClient`, and store the token encrypted (one connection per tenant, ClickUp
  user and app; reconnecting replaces the token under the same ref). The ClickUp app's client id and secret are
  instance runtime settings (secret encrypted), never in the repository.
- `ConnectionChoice` gains optional constructor arguments `kind` and `workspaceIds` (defaults keep the 1.23 shape).

## To 3.0.0

```bash
composer require nowo-tech/task-board-bundle:^3.0 -W
```

3.0 contains only changes that 2.x announced through deprecation notices: an application that runs the last 2.x
minor without deprecation notices from this bundle upgrades without code changes. After 3.0.0 is released, the 2.x
line receives security fixes for 6 months: fixes rated Moderate and above are backported to the last 2.x minor;
Low ones are fixed in 3.x only.

Unchanged in 3.0: the tables (no schema change, no migration), the routes, the pages, the Task API, the permissions,
the sync, the import, the 409 / `CONFLICT_001` / `CONFLICT_002` answers, the locks and write units, and the PHP,
Symfony and database ranges. TaskBoard 3.0 works with `nowo-tech/time-track-bundle` `^1.23 || ^2.0`.

### Before you upgrade

On the last 2.x, clear every deprecation of this bundle:

1. The container-build notices (in the output or deprecation log of `cache:clear` / `cache:warmup`):
   - > Not setting "nowo_task_board.database.private_entity_manager" is deprecated: every TaskBoard write then flushes
     > your entity manager "default", including what your application left pending in it. In 3.0 the option is removed
     > and the private entity manager is the only mode (as if true) […]
   - > "nowo_task_board.database.private_entity_manager: false" is deprecated: TaskBoard writes then flush the
     > application's entity manager, including its pending changes; the private entity manager becomes the only mode in
     > 3.0. […]
   - the 2.0 notices of `templates.layout` and `templates.css_framework` (`The "nowo_task_board.templates.layout"
     option is deprecated, use "nowo_task_board.web_ui.layout_template" instead.`) and the 1.7 notice of `firewall`.
2. Every host-flush probe line, `Your pending changes to App\X were flushed by NowoTaskBoardBundle; 2.0 no longer
   does.` Each class listed is a change of yours that 3.0 no longer stores for you (see
   [Private manager only](#private-manager-only)); [The host-flush probe: your migration list](#the-host-flush-probe-your-migration-list)
   explains how to read them. Then set `database.private_entity_manager: true` on 2.x and run your suite once more.
3. The runtime notices of the 2.0 layout bridge (`The layout "…" renders no UiKit canonical block: it goes through a
   bridge removed in 3.0.`) and of `nowo_task_board_btn_class()`.
4. What no runtime notice reports (Symfony's DebugClassLoader reports the `@deprecated` interfaces and methods in debug
   mode, not the public properties):
   - a class of yours that implements one of the entity-typed host interfaces of 2.14 ([Host port interfaces](#host-port-interfaces));
   - reads of the entity getters and public entity properties of the events ([Event members](#event-members)): search
     your listeners for `getTask()`, `getBoard()`, `getComment()`, `getMember()`, `getColumnSet()`,
     `getFromColumn()`, `getToColumn()`, `getSubject()` (on `BoardListQueryEvent`), `->board`, `->task`, `->user`
     (on `ColumnDeleteCheckEvent`), `->actor` (on the column events), `->person` / `->task` (on
     `ImportedTimeEntryCandidate`);
   - a host template that passes the 2.30 dialog forms or reads `restoreForms` / `columnSetDeleteForms` /
     `card.answerForm` ([Templates](#templates-twig-and-layout)).

### Default flips

| Option | 2.x | 3.0 |
|---|---|---|
| `database.private_entity_manager` | unset or `false`: every TaskBoard write flushes `database.entity_manager` (your manager); `true`: TaskBoard's private manager | TaskBoard's private manager always. `false` fails the build; `true` is accepted until 4.0 and logs "The "nowo_task_board.database.private_entity_manager" option has no effect since 3.0 (the private entity manager is the only mode); remove it." |

There is no option to keep the 2.x behaviour: flush your own pending changes yourself. The container parameter
`nowo_task_board.database.private_entity_manager` stays and is always `true`. `database.entity_manager` keeps its
meaning: the manager whose connection, mapping and listeners the private manager is created on (no schema change).

`events.after_host_commit` keeps its default (`false`): 2.29 called it "planned as the 3.0 default", but no notice
announced the flip (it stays opt-in, recommended for DDD hosts).

### Private manager only

Every TaskBoard service reads and writes through TaskBoard's private entity manager, as with
`private_entity_manager: true` since 2.15 ([Private entity manager (opt-in)](#private-entity-manager-opt-in) lists what
to check). What breaks in code that worked in 2.x without the option:

- **Your pending changes are no longer flushed by TaskBoard.** A change of yours that was only stored because a
  TaskBoard write flushed your manager is no longer stored: typically in a listener of a TaskBoard event, a port of
  yours (an assignee policy, a sync quota policy, a time-entry receiver, ...), or code that changes an entity and then
  calls a TaskBoard service. Flush it yourself. The 2.28 probe lines are the list.
- **The reverse, which the probe cannot see:** host code that loads a TaskBoard row through TaskBoard's repository
  services (now on the private manager), changes it and flushes its own manager saves nothing. Change TaskBoard rows
  through TaskBoard's services (`TaskManager`, `TaskCommandsInterface`, ...), or through `nowo_task_board.entity_manager`
  (`Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager`) and flush that.
- **A TaskBoard row you loaded through your own manager** (`$em->getRepository(Task::class)` when that is your manager,
  a route `EntityValueResolver`, a query of yours) belongs to your manager:
  - the write services `TaskManager` (create, update, move, reschedule, priority, tags, complete, archive, restore),
    `BoardColumnManager`, `TaskMemberAssigner`, `TaskTimeLogger`, `TaskDependencyManager`, `TaskLinkAttacher`,
    `TaskCommentManager`, `TaskBoardEditor`, `TaskTimeBillableService`, `ColumnSetManager` (applyToBoard, delete),
    `TaskBoardEraser`, `TaskQuestionManager`, `TaskCustomFieldManager`, `TaskRecurrenceManager`, `TaskTemplateManager`,
    `TaskMover`, `TaskBoardFolderManager`, `BoardConfigurationApplier`, `BoardColumnsApplier`, `TaskCopier`,
    `TaskImportOrchestrator` (the board and parent task you pass), the sync service (`TaskBoardSyncService`) and the
    people services (`TaskSyncPeopleDirectoryService`, including `directoryFor()` and `pruneDirectory()`,
    `TaskSyncPeopleReassigner`, `PeopleMappingService`, `SyncFieldValueEraser::eraseField()`) read it again by id at
    their entry and write TaskBoard's own copy: your instance and its collections are never changed (so your next
    `flush()` neither fails on TaskBoard's new row nor writes it), and your instance does not show TaskBoard's change
    until you load it again. A row that no longer exists is refused (`… no longer exists`), one you persisted but did
    not flush too (`… not saved yet. Flush it first …`);
  - a service you build by hand (`new TaskManager(...)` and the like, without the autowired `?TaskBoardEntityManager
    $rows` argument, null by default) keeps the 2.x behaviour: it works on the instances you pass and does not read them
    again;
  - any other TaskBoard service (the sync writers, `ImportedTaskUpdater`, the folder restructurer, ...) works by id or
    on rows TaskBoard loaded itself: pass ids (`TaskCommandsInterface`, `TaskBoardQueryInterface`,
    `TaskBoardRestructurer`) or rows from TaskBoard's repositories. Handed to a write that persists it, your row fails
    with `TaskBoard: the … handed to TaskBoard was loaded through the application's entity manager …` instead of a
    duplicate INSERT; after that exception, `$entityManager->refresh()` or drop the instance before you flush your
    manager (the service may have changed it in memory before the refusal);
  - set on a to-one association of a new TaskBoard row, it is replaced by TaskBoard's reference to the same id;
  - your own changes to it stay pending in your manager and are written by your `flush()`, never by TaskBoard.
- **`TASK_ERASED` after the flush (audit ZAS-V1).** `TaskBoardEraser` now dispatches each `TaskErasedEvent` after the
  flush that deleted its task (2.x: before it), so a failed flush announces nothing. Inside an outer transaction (an API
  delete, a write of yours) the rollback rule of 2.22 (SU2-I4) still holds: delete stored files after the commit.
- **Your users on TaskBoard rows.** The security user (or any user your manager holds) is referenced by id on the rows
  TaskBoard writes, as since 2.15. Since 3.0 a user that is not saved yet (persisted but not flushed, or without an id)
  fails before anything is written: `TaskBoard: the App\Entity\User on … is not saved yet …` — flush it first. Users you
  read from TaskBoard rows (creator, author, member) are TaskBoard's instances: compare them by id, never with `===`.
- **Your entities that point at TaskBoard rows** (a `ManyToOne` to `Task`, `TaskBoard`, ...): take the reference from
  your manager by id, `$order->setTask($entityManager->getReference(Task::class, $taskId))`, and do not cascade persist
  to TaskBoard rows.
- **Your own port implementations commit their own changes.** A host port whose 2.x correctness depended on the
  TaskBoard flush (it changed one of your managed rows and let TaskBoard's flush store it) must flush it itself.
- The private manager is dropped at every request, Messenger message and console command boundary (also in FrankenPHP
  worker mode with the kernel reset off): TaskBoard entities you keep across a boundary are detached.
- Removed with the mode: the host-flush probe (`Doctrine\TaskBoardHostFlushProbe`, internal) and the 2.27 code that
  detached only the unreferenced TaskBoard rows from your manager after a sync page, a dry run or a backfill batch
  (`Doctrine\RolledBackHostRows`, internal): the private manager is cleared instead, as it was with the option on.
  `Number\TaskNumberBackfiller` keeps its `$logger` argument, ignored (deprecated, removed in 4.0).

### Host port interfaces

The entity-typed host interfaces of 2.14 (deprecated since 2.15.0) are removed. Implement the framework-free interface
instead and keep the configuration key as it is; the bundle asks it through its gate.

| Removed (deprecated since 2.15.0) | Implement instead |
|---|---|
| `Api\Hook\TaskApiAuthenticatorInterface` | `Api\Hook\TaskApiRequestAuthenticatorInterface` |
| `Api\Hook\TaskApiAttachmentsInterface` | `Api\Hook\TaskApiAttachmentStoreInterface` |
| `Api\Hook\TaskApiTimeEntriesInterface` | `Api\Hook\TaskApiTimeStoreInterface` (+ `TaskApiTimeEntryBillableInterface`) |
| `Assignee\TaskAssigneeProviderInterface` | `Assignee\TaskAssigneePolicyInterface` |
| `Comment\TaskCommentCauseLabelerInterface` | `Comment\TaskCommentCauseTextInterface` |
| `Comment\TaskMentionCandidatesResolverInterface` | `Comment\TaskMentionCandidatesProviderInterface` |
| `History\TaskChangeCauseLabelerInterface` | `History\TaskChangeCauseTextInterface` |
| `Import\BoardAwareTaskImportUserResolverInterface` | `Import\BoardScopedTaskImportUserResolverInterface` |
| `Import\TaskImportLinkLookupInterface` | `Import\TaskImportLinkFinderInterface` |
| `Move\TaskBoardTargetsInterface` | `Move\TaskBoardTargetIdsInterface` |
| `View\TaskBoardDefaultViewResolverInterface` | `View\TaskBoardDefaultViewPolicyInterface` |
| `Tenancy\FirstBoardProvisionerInterface` | `Tenancy\FirstBoardProvisioningInterface` |
| `Sync\Hook\AttributionOnlyResolverInterface` | `Sync\Hook\AttributionOnlyPolicyInterface` |
| `Sync\Hook\ImportedTimeEntrySinkInterface` | `Sync\Hook\ImportedTimeEntryReceiverInterface` |
| `Sync\Hook\OwnerlessTimeEntrySinkInterface` | `Sync\Hook\OwnerlessTimeEntryReceiverInterface` |
| `Sync\Hook\InlineImageRewriterInterface` | `Sync\Hook\SyncedImageRewriterInterface` |
| `Sync\Hook\PeopleInviterInterface` | `Sync\Hook\PeopleInvitationInterface` |
| `Sync\Hook\ProviderCredentialResolverInterface` | `Sync\Hook\ProviderCredentialSourceInterface` |
| `Sync\Hook\SyncActorResolverInterface` | `Sync\Hook\SyncActorProviderInterface` |
| `Sync\Hook\SyncLimitCheckerInterface` | `Sync\Hook\SyncQuotaPolicyInterface` |
| `Sync\Hook\SyncPersonResolverInterface` | `Sync\Hook\SyncPersonDirectoryInterface` |
| `Sync\Hook\TaskAttachmentStorageInterface` | `Sync\Hook\SyncedFileStorageInterface` |

- A service of yours that still uses a removed interface **fails the container build**, naming the service, the
  interface and its replacement: a service or alias under the removed id, a decorator of it (`#[AsDecorator]`,
  `decorates:`, also with `on_invalid: ignore`), an autodiscovered class that implements it (which Symfony would
  otherwise drop silently), and the service a configuration key names.
- **Decorators:** the removed ids are no longer service ids. To restrict or extend a port, decorate the service your
  configuration key names (your own implementation of the framework-free interface). To restrict the bundle's
  default (for example the assignee rule), configure your own implementation of the framework-free interface under the
  key.
- **The import link lookup** has no configuration key: in 2.x a host aliased `Import\TaskImportLinkLookupInterface`
  (removed) to its service; in 3.0 alias `Import\TaskImportLinkFinderInterface` to it instead
  (`Nowo\TaskBoardBundle\Import\TaskImportLinkFinderInterface: '@App\Import\MyLinkFinder'`).
- **Injecting a port:** code that injected a removed interface to ask it (for example `SyncActorResolverInterface` in
  a sync handler) injects the framework-free one instead: `SyncActorProviderInterface` is a public alias that follows
  `sync.actor_resolver` (also a factory-built or synthetic service since 3.0: it then resolves to that service, or
  fails with a `LogicException` when it does not implement `SyncActorProviderInterface`, never to the default). The framework-free ports take snapshots, not entities: build the board's with
  `ValueObject\TaskBoardSnapshot::of($board)` (new in 3.0, the same mapping the bundle uses):

  ```php
  // 2.x
  public function __construct(private SyncActorResolverInterface $actors) {}
  $actor = $this->actors->actorFor($board, $message->actorId);

  // 3.0
  use Nowo\TaskBoardBundle\Sync\Hook\SyncActorProviderInterface;
  use Nowo\TaskBoardBundle\ValueObject\TaskBoardSnapshot;

  public function __construct(private SyncActorProviderInterface $actors) {}
  $actor = $this->actors->actorFor(TaskBoardSnapshot::of($board), $message->actorId);
  ```
- The bundle keeps internal entity-typed seams for its own defaults and gates (`Port\Internal\*`, `@internal`). They
  are not a host extension point and implementing or decorating them is not supported: a service a configuration key
  names that implements a seam (and not the framework-free interface) fails the build, but a host `#[AsDecorator]` of a
  `Port\Internal\*` id or a class that also implements the attribution-only / ownerless seams is not refused at build
  time. It cannot widen a default either: implement the framework-free interface.

### Event members

| Removed (deprecated since) | Use instead |
|---|---|
| `getTask()` of every task event (`AbstractTaskEvent`: created, updated, moved, completed, reopened, member, comment, mention, ...) and of `TaskAccessCheckEvent` (2.15.0) | `getTaskId()`, `getBoardId()`, `getTenantKey()`, `getTaskNumber()`, `getTaskSnapshot()` |
| `TaskMovedEvent::getFromColumn()` / `getToColumn()` (2.15.0) | `getFromColumnId()` / `getToColumnId()` |
| `TaskMemberAddedEvent::getMember()` (2.15.0) | `getMemberId()`, `getUserId()`, `getRole()` |
| `TaskCommentEvent::getComment()`, `TaskMentionEvent::getComment()` (2.15.0) | `getCommentId()`, `getCommentSnapshot()` |
| `BoardAccessCheckEvent::getBoard()`, `ColumnSetQueryEvent::getBoard()` (2.15.0) | `getBoardId()`, `getTenantKey()`, `getBoardSnapshot()` |
| `ColumnSetAccessCheckEvent::getColumnSet()` (2.15.0) | `getColumnSetId()`, `getColumnSetScopeKey()` |
| `BoardListQueryEvent::getSubject()` (2.29.0) | `getSubjectId()` |
| public `$board` of `BoardCreatedEvent`, `BoardUpdatedEvent`, `TaskBoardQuotaCheckEvent`, `Sync\Event\SyncStartedEvent`, `SyncPageDoneEvent`, `SyncFinishedEvent`, `SyncFailedEvent`, `BoardConnectionEvent` (2.15.0) | `getBoardId()`, `getTenantKey()`, `getBoardSnapshot()` |
| public `$task` of `Sync\Event\TaskRemoteArchivedEvent`, `TaskRemoteRestoredEvent` (2.15.0) | `getTaskId()`, `getBoardId()`, `getTaskSnapshot()` |
| public `$user` of `ColumnDeleteCheckEvent`, public `$actor` of the column events (`AbstractColumnEvent`) (2.29.0) | `getUserId()`, `getActorId()` |
| public `$person` / `$task` of `Sync\Time\ImportedTimeEntryCandidate` (2.15.0) | `personId()`, `personProviderUserId()`, `personName()`, `user()`, `taskId()`, `boardId()` |
| `TaskBoardEvents::BOARD_LIST_RESULT`, `TASK_LIST_QUERY`, `TASK_LIST_RESULT`, `TASK_READ_ONLY_RESOLVE`, `MEMBER_LIST_QUERY` (2.10.0, never dispatched) | nothing (no listener of them ever ran) |
| `Api\TaskApiWhere::reachesBoard(TaskBoard)` (2.15.0) | `reachesBoardOf($boardId, $tenantKey)` |

The properties are private now (the constructors are unchanged: code that creates these events keeps working); reading
them fails with "Cannot access private property".

### Templates, Twig and layout

| Removed (deprecated since) | Replacement |
|---|---|
| A layout without the UiKit canonical blocks (the `manage/_legacy_layout.html.twig` bridge, 2.0.0) | a layout that renders `nowo_ui_page_header`, `nowo_ui_flashes`, `nowo_ui_content` and `nowo_ui_modals` (see [To 2.0.0](#to-200-uikit-page-contract)). Such a layout now fails when a page is rendered, naming the layout. The Twig functions `nowo_task_board_legacy_layout()` / `nowo_task_board_legacy_blocks()` of the bridge are gone. |
| Twig `nowo_task_board_btn_class(slot)` (2.0.0) and its method `TaskBoardTwigExtension::buttonClass()` | `nowo_ui_class(slot, 'NowoTaskBoardBundle')` |
| `Ui\TaskBoardPages::LEGACY_ADMIN_BRIDGE`, `legacyLayout()`, `legacyBlocks()` (the 2.0 bridge's helpers) | none (the bridge is gone) |
| The 2.30 inline dialogs: a host override passing `memberForm`, `linkForm`, `linkRemoveForm`, `priorityForm`, `dependencyForm`, `subtaskImportForm` or `timeEntryForm` to the task page partials, `restoreForms`, `columnSetDeleteForms`, `TaskQuestionView::section(…, withForms: true)` and the cards' `answerForm` / `withdrawForm` / `publishForm` (2.31.0) | the on-demand dialogs ([Dialogs load on demand](#dialogs-load-on-demand)), `restoreForm`, `columnSetDeletable` + `columnSetDeleteForm`, the cards' `answerUrl` / `withdrawUrl` / `publishUrl` |

A host template that still uses them fails when Twig renders the page ("Unknown function", "Key … does not exist"),
not at build time; the partials ignore the 2.30 form variables.

### Configuration

| Removed key (deprecated since) | Replacement |
|---|---|
| `firewall` (1.7, no effect) | your own `firewall` / `access_control` in `security.yaml` |
| `templates.layout` (2.0.0) | `web_ui.layout_template` |
| `templates.css_framework` (2.0.0, ignored) | `nowo_ui_kit.css_framework` |

Each fails the build with `The option "nowo_task_board.<key>" was removed in 3.0: …`. The container parameter
`nowo_task_board.firewall` is gone. The page keys of `templates` (`templates.index`, `templates.task_time_before`,
`templates.page_header`, ...) stay.

### TimeTrack bridge

`Bridge\TimeTrack\TaskBoardTaskProvider` and `Bridge\TimeTrack\TaskBoardTeamContextProvider` (deprecated since 2.28.0)
are removed. Point TimeTrack at the services `nowo_task_board.task_provider` / `nowo_task_board.team_context_provider`
(TimeTrack's 1.23 `TaskDirectoryInterface` / `TeamDirectoryInterface`), as the documented configuration already does.
A TimeTrack configuration that names the removed classes fails the build (unknown service). The billable default and
the period lock of manual entries keep asking TimeTrack's scope port: the 1.x `TimesheetScopeProviderInterface`
service while TimeTrack has it (1.x), else `TimesheetScopePolicyInterface`, which TimeTrack 2.0 serves under that id.
When TimeTrack has a scope port but does not serve that id, the container build fails (`TimeTrack has a timesheet scope
port but does not serve it as …`) instead of resolving the scope to nothing (an over-locking period lock, the billable
default asked for scope `''`); alias the id to your scope policy service or update TimeTrack.

### Kept in 3.0, changing later

- `Dto\TaskMemberFormData::$user` (2.29 said "removed in 3.0" in a docblock only, without a runtime notice): kept in 3.0,
  because the member form and hosts still pass the user object as its first argument. A 3.x minor raises a deprecation
  when a user object is passed; 4.0 removes it in favour of `$userId`.
- `events.after_host_commit` keeps its default `false` in 3.0. A 3.x minor raises a notice when the key is unset; 4.0
  makes `true` the default (`false` stays an explicit option).
- `Import\Dto\TaskImportOptions::$skipExisting`, `Dto\TaskImportFormData::$skipExisting` and the import command's
  `--force` option (`@deprecated since 1.22`, ignored: every import is an idempotent upsert) stay in 3.0 because they
  only had a docblock or a console note, never a runtime deprecation. A 3.x minor raises one; 4.0 removes them.
- Also removed with the deprecation layer: `TaskBoardExtension::unsetPrivateEntityManagerNotice()` (the 2.28 notice
  text) and the extension constants `TIME_TRACK_LEGACY_TASK_PROVIDER` / `TIME_TRACK_LEGACY_TEAM_PROVIDER`.

### 2.x support

After 3.0.0 is released, the 2.x line receives security fixes for 6 months: fixes rated Moderate and above are
backported to the last 2.x minor; Low ones are fixed in 3.x only, with the advice to upgrade. Advisories name both
lines.

## To 2.31.0

From **2.30.x**:

```bash
composer update nowo-tech/task-board-bundle
```

No configuration change, no schema change, no migration.

### Dialogs load on demand

Owner rule 2026-11-23: a page never renders the body or the form of a dialog the user has not opened. The task page
and panel carry one empty UiKit remote dialog; People, Priority, Import subtasks, Log time, Add / edit link and Add
dependency, and the question Answer / Withdraw / Publish, are links to the GET of their write routes (route names and
paths unchanged; they now accept GET). With `X-Nowo-Dialog: 1` the route answers the fragment, otherwise a full page
with the same form; an invalid post from the dialog is `422` in place, a saved one `204` + `X-Nowo-Redirect`.

What a host does:

- **Nothing**, when it uses the bundle's templates. UiKit's `js/nowo-ui-dialog.js` (in the kit's default scripts)
  drives the remote dialog; without it the links open the dialog pages.
- **A host override** of `_task_blocks.html.twig`, `_task_time_section.html.twig`, `_task_dependencies_section.html.twig`,
  `_task_links_section.html.twig`, `_task_subtask_import.html.twig` or `_task_question_card.html.twig`: the page no longer
  passes `memberForm`, `linkForm`, `linkRemoveForm`, `priorityForm`, `dependencyForm`, `subtaskImportForm` and
  `timeEntryForm` (it passes `taskDialogId`, `timeLogging`, `dependencies`, `canImportIntoTask` instead), and a
  question card has `answerUrl` / `withdrawUrl` / `publishUrl` instead of its forms. Replace the inline dialog by a
  link built like the bundle's: `<a href="{{ path(nowo_task_board_route('task_time'), {taskId: task.id}) }}"
  {{ nowo_ui_html_attrs(nowo_ui_remote_form_opener(taskDialogId, 'Log time', false, path(...))) }}>`. An override of
  a dialog partial itself (`_task_members_modal.html.twig`, `_task_priority_modal.html.twig`,
  `_task_links_modal.html.twig`) keeps working: it is now rendered by the dialog route with `dialog_fragment: true`,
  where it prints its body and its actions in `[data-nowo-ui-dialog-actions]` instead of a `<dialog>`.
- **A host override of `list.html.twig`** (archived tasks) or `_column_sets_dialogs.html.twig`: `restoreForms` and
  `columnSetDeleteForms` are empty; post the shared `restoreForm` / `columnSetDeleteForm` with each button's
  `formaction` (see the bundle's templates). Same CSRF token ids as before.
- **Access rules** of a host that lists the bundle's routes by method (a firewall or `access_control` with
  `methods: [POST]`): the GET of those routes is new and checks exactly what the write checks.

## To 2.29.0

From **2.28.x**:

```bash
composer update nowo-tech/task-board-bundle
```

Additive: no configuration change, no schema change, no migration. Defaults are unchanged.

### Role rules judge the given user (fix)

`ConfigurableTaskBoardAccessChecker` (`security.access_roles`, `create_roles`, `list_roles`) and the
`security.manage_roles` bypass of `TaskBoardResourceAccessChecker` now judge the **user they are given**: the signed-in
user by the token, as before; anyone else by their own roles (Symfony's `isGrantedForUser()`, role hierarchy included).
Up to 2.28 the token decided for every user. Check your code if it relied on that:

- a check made for another user while an administrator is signed in no longer inherits the administrator's roles;
- a check without a token (Messenger handler, console command) now grants a user who holds the role (it refused before);
- a host user object that is not a Symfony `UserInterface` is judged on its `getRoles()`; without it, it holds no role.

A checker you build by hand without the new optional `$tokenStorage` argument keeps the old rule.

### Host ports by id (additive)

New public services for hosts that keep TaskBoard entities out of their code (DDD-host checklist B1, B4, B7, B8); see
[USAGE "Host ports by id"](USAGE.md#host-ports-by-id-since-229):

| Service | For |
|---|---|
| `Service\TaskCommandsInterface` | writes by id with a `ValueObject\UserRef`, returning `View\TaskView` or ids |
| `Service\TaskBoardAccessInterface` | access checks by id |
| `Service\TaskBoardQueryInterface` | board and task lists, counts, tag histograms (`Dto\TaskCriteria`, `Dto\BoardCriteria`) |
| `Service\TaskFlowStatsInterface` | created / completed per day, lead time samples, first entry into a column |

Also: `TaskMemberFormData::$userId`; `TaskManager::complete()` (completes on a board without columns too);
`TaskAccessGuard::canTrack()` takes any user object; `BoardListQueryEvent::getSubjectId()`,
`ColumnDeleteCheckEvent::getUserId()`, `AbstractColumnEvent::getActorId()` / `getBoardId()`, and `getOccurredAt()` on
the three. Deprecated (docblock only, removed in 3.0): `BoardListQueryEvent::getSubject()`, `ColumnDeleteCheckEvent::$user`,
`AbstractColumnEvent::$actor`, `TaskMemberFormData::$user`.

Opt-in: `events.after_host_commit: true` (with `database.private_entity_manager: true` and doctrine/dbal 4) holds the
change events until your transaction commits. Recommended for DDD hosts, planned as the 3.0 default.

With the private entity manager, a host entity that points at a TaskBoard row (`ManyToOne` to `Task`, `TaskComment`,
`TaskBoard`, ...) must get it with `$entityManager->getReference(Task::class, $id)` and must not cascade persist to it:
TaskBoard rows are written by TaskBoard only.

## To 2.28.0

From **2.27.x**:

```bash
composer update nowo-tech/task-board-bundle
```

Requires `nowo-tech/transaction-doctrine` ^1.9.1 (Composer updates it) and, when you use TimeTrack,
`nowo-tech/time-track-bundle` ^1.23 (Composer refuses an older one: update it in the same command). Nothing breaks: with
the same configuration the bundle behaves as 2.27, and no migration is needed. What is new is what you see in your
deprecation log (the profiler, `var/log/*.deprecations.log`, or the build log of `cache:clear` / `cache:warmup`).

### Unset `private_entity_manager`

Without `database.private_entity_manager` you now get this notice. It is raised **while the container is built** (once
per build: in the output or deprecation log of `cache:clear` / `cache:warmup`, or of the first request after a cache
clear in debug mode), not on every request:

> Not setting "nowo_task_board.database.private_entity_manager" is deprecated: every TaskBoard write then flushes your
> entity manager "default", including what your application left pending in it. In 3.0 the option is removed and the
> private entity manager is the only mode (as if true): TaskBoard writes never flush, clear or close your manager. Opt
> in now with "nowo_task_board: { database: { private_entity_manager: true } }" once the "were flushed by
> NowoTaskBoardBundle" deprecations are gone (see UPGRADING.md "To 2.28.0").

Opting in needs no schema change and the tables stay where they are; read
[Private entity manager (opt-in)](#private-entity-manager-opt-in) for what to check first:

```yaml
nowo_task_board:
    database:
        private_entity_manager: true
```

### The host-flush probe: your migration list

Until you opt in, every TaskBoard write (the board and task pages, the Task API, a remote sync, an import, the
recurrence and number commands, ...) flushes your entity manager. Right before each of those flushes TaskBoard now lists
the entity classes **outside TaskBoard** with pending changes in your unit of work and triggers, once per class and
unit of work (request, Messenger message or console command):

> Your pending changes to App\Entity\Order were flushed by NowoTaskBoardBundle; 2.0 no longer does.

(The wording is shared by every bundle that has the probe; for TaskBoard the major that drops this mode is 3.0.) Each
entry is a place where your code changed, persisted or removed an `App\Entity\Order` and relied on a TaskBoard write to
save it. In 3.0 (and in 2.28 with `private_entity_manager: true`) TaskBoard writes only its own rows, so that change
would be lost. To migrate:

1. Run the application (or its test suite) on 2.28 and collect the "flushed by NowoTaskBoardBundle" entries: that is
   the exact list of classes.
2. For each class, find the code that changes it before a TaskBoard call and add your own `$entityManager->flush()` (or
   your usual unit of work) after the change.
3. Check where your entities reference TaskBoard rows (a to-one or collection pointing at a `Task`, `TaskBoard`, ...).
   With the private manager, the TaskBoard instances its services return belong to TaskBoard's manager, which yours
   does not know (it would try to insert them): reference the row by id with your manager instead, for example
   `$order->setTask($entityManager->getReference(Task::class, $taskId))`.
4. Turn `private_entity_manager: true` on and check that no new entries appear (with the private manager the probe is
   off: the entries stop because TaskBoard no longer flushes your manager).

A flush your own code runs is never reported, nor one an application listener runs while handling a TaskBoard event:
only the flushes TaskBoard's own code calls. The probe only reads: it never flushes, clears, closes, detaches or resets
anything, it skips TaskBoard's own classes without looking at them, and a failure inside it never stops the write. It
is reset at the start of every main request and at every request, message and command boundary, also in FrankenPHP
worker mode with the kernel reset off.

### TimeTrack: the 1.23 twins

If you wire TimeTrack with the documented services, nothing changes:

```yaml
nowo_time_track:
    task_provider: nowo_task_board.task_provider
    team_context_provider: nowo_task_board.team_context_provider
```

They are now `TaskBoardTaskDirectory` and `TaskBoardTeamDirectory`, which implement TimeTrack's framework-free
`TaskDirectoryInterface` and `TeamDirectoryInterface`; TimeTrack asks them with a `TimeTrackUserRef` and gets the same
answers. If your configuration names the classes `Nowo\TaskBoardBundle\Bridge\TimeTrack\TaskBoardTaskProvider` or
`TaskBoardTeamContextProvider` instead, they still work (deprecated, removed in 3.0): switch to the two service ids
above.

## To 2.26.0

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

A minor release. No schema change.

- **Header search.** A one- or two-letter query word no longer matches task descriptions, only titles
  (`search_kit.description_min_length`, default 3; set 1 for the 2.25 behaviour). A query of one token also finds a task
  by number, board key or stored external id. Task rows carry the column, the done flag and the assignee initials; the
  SearchKit `tasks` group shows them as its badge and in its subtitle (SearchKit >= 1.10 for the initials).
- **FULLTEXT (optional, MySQL / MariaDB).** With `search.fulltext: true` the header search matches description words
  through the FULLTEXT index the Task API search already uses. Hosts that turn the option on create it first (the same
  DDL as for 2.16.0; skip it if it exists):

  ```sql
  CREATE FULLTEXT INDEX task_board_tasks_text_idx ON task_board_tasks (title, description);
  ```

  PostgreSQL and SQLite need nothing: they keep an escaped `LIKE` for description words.

  **Behaviour change with `search.fulltext: true`:** description words are matched as word prefixes (`+word*` in
  boolean mode), no longer as substrings: `port` no longer finds `support`. Words shorter than the server's
  `innodb_ft_min_token_size` (InnoDB) / `ft_min_word_len` (MyISAM), and InnoDB stopwords, never match descriptions;
  titles still use `LIKE`. To keep substring matching in descriptions, set `search.fulltext: false` (which also turns
  FULLTEXT off for the Task API search). Raising `search_kit.description_min_length` does not bring substring matching
  back; it only keeps more words to titles.

## To 2.25.0

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

A minor release. No schema change.

### Header search (additive)

New services for a site-wide search box (`Search\Header\*`), the event `TaskBoardEvents::SEARCH_SCOPE` and, with
`nowo-tech/search-kit-bundle` >= 1.9 installed, the SearchKit groups `tasks` and `boards` (on by default; turn them off with
`search_kit.enabled: false`, or per group with `search_kit.tasks: false` / `search_kit.boards: false`). The `tasks` group is
sensitive (`search_kit.tasks.sensitive: true`): with SearchKit recents kept in the browser without revalidation it stays
off; turn on `nowo_search_kit.recent.revalidate`, or set `sensitive: false` if task titles hold no personal data. A
BOARD_LIST_QUERY listener that overrides the index list also bounds the search. A host that had its own task
search provider can drop it; a host scope chip needs a `SEARCH_SCOPE` listener that calls `acceptScope()`. **With `tenancy.enabled`**, a search outside a tenant page finds nothing unless a
`SEARCH_SCOPE` listener names the viewer's tenants (`onlyTenants()`): add one when the search box is on every page. See
[USAGE](USAGE.md#header-search-since-225).

### Calendar event follow-ups

Three checks of the 2.24 calendar event sources are stricter:

- Event ids and versions refuse every format character (`\p{Cf}`: U+061C, U+00AD, tag characters...), U+2028, U+2029
  and the Hangul fillers U+115F, U+1160, U+3164, U+FFA0: a source that puts one there now throws
  `InvalidArgumentException` when it builds the `CalendarEvent`. Titles are cleaned instead: those characters are removed
  and tabs and line breaks become spaces (`CalendarEvent::cleanTitle()`), so a title with them still shows; any other
  control character in a title is still refused.
- A reschedule result may not use `CONFLICT` or any `CONFLICT_…` code (before: only `CONFLICT_<digits>`). Rename such a domain
  code.
- A lock conflict thrown by `events()` while a move reads the event again always answers `CONFLICT_001` with `Retry-After`.

Sources should filter by `CalendarEventRange` in their query; the move re-read no longer counts events outside the day toward
the drop cap.

## To 2.24.0

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
php bin/console assets:install
```

A minor release. Additive: no schema change, no BC break, nothing changes for a host without a calendar event source.

**Dependency floor.** `nowo-tech/transaction-doctrine` is now required at `^1.6` (was `^1.3`): the calendar event move uses
`ConflictResponsePolicy::CODE_HEADER`, added in 1.6.0. A host on 1.3 to 1.5 updates it together with the bundle:
`composer update nowo-tech/task-board-bundle nowo-tech/transaction-doctrine`.

### Calendar event sources (additive)

- New ports `Calendar\CalendarEventSourceInterface` (timed events of another part of the application on a board's calendar)
  and `Calendar\CalendarEventReschedulerInterface` (move them to another day), with the values `CalendarEvent`,
  `CalendarEventRange`, `CalendarEventReschedule`, `CalendarEventRescheduleResult` and the enum
  `CalendarEventRescheduleStatus`. A service that implements the source interface is tagged
  `nowo_task_board.calendar_event_source` by autoconfiguration. See
  [USAGE](USAGE.md#calendar-events-of-other-sources-since-224).
- New options `calendar.events.timezone` (`null`: the PHP default timezone) and `calendar.events.max_per_source` (`500`),
  and the route `routes.calendar_event_reschedule` (form-encoded POST, JSON answer), registered with `calendar.enabled` like `task_schedule`.
  A host that imports the routes with `type: nowo_task_board` gets it; nothing to do.
- **A service already implementing an interface named like these?** Only a class implementing
  `Nowo\TaskBoardBundle\Calendar\CalendarEventSourceInterface` is picked up; existing services are untouched.
- **Overridden calendar templates.** `manage/calendar.html.twig`, `_calendar_grid.html.twig` and `_calendar_list.html.twig`
  draw the events through the new `_calendar_events.html.twig`, `_calendar_event.html.twig` and
  `_calendar_event_move_dialog.html.twig`. A host that overrides one of the three keeps its own markup and shows no events
  until it includes the new partials (see the bundle's templates). `TaskCalendarDay` has two new properties (`events`,
  `moreEvents`) and `TaskCalendarView` two more (`events`, `anyMovableEvent`), all with defaults; `TaskCalendarBuilder::build()`
  takes an optional last argument `$events`.
- **Assets.** `task-board.js` and `task-board.css` changed (the event list, drag and the Move event dialog): run
  `assets:install` (or your asset pipeline).
- **Worker mode.** The collector is stateless; a source must resolve the viewer and its data per call.

## To 2.23.1

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

A patch for **questions on tasks** (`task_questions.enabled`). Nothing changes with the feature off. No new option.

### MySQL 9: the recipients table

`EXTERNAL` is a reserved word in MySQL 9.x. 2.23.0 mapped `task_board_task_question_recipients.external` without
quotes, so on MySQL 9 the table could not be created and every query on it failed. 2.23.1 quotes the column in the
mapping. Its name stays `external` on every platform.

- **MySQL 8.x, MariaDB, PostgreSQL, SQLite: nothing to do.** The table you created with 2.23.0 is the same, and
  `doctrine:schema:validate` / `doctrine:migrations:diff` show no change.
- **MySQL 9, where the 2.23.0 migration failed.** MySQL does not roll back DDL, so a failed run of the generated
  migration usually left `task_board_task_question_answers` and `task_board_task_question_options` (empty) and created
  neither `task_board_task_question_recipients` nor `task_board_task_questions`. Doctrine Migrations did not record the
  migration as executed. Either:
  1. drop the tables it left (`SHOW TABLES LIKE 'task_board_task_question%'`; they hold no rows), put backticks around
     `external` in your migration's `CREATE TABLE task_board_task_question_recipients` (or delete the migration and
     generate it again with 2.23.1: `doctrine:migrations:diff`), then run `doctrine:migrations:migrate`; or
  2. run the statements that did not run yourself, from the MySQL block in [To 2.23.0](#to-2230) (now quoted), and mark
     the migration as executed (`doctrine:migrations:version --add <version>`). The statement that failed is, for MySQL 9:

```sql
CREATE TABLE task_board_task_question_recipients (id VARCHAR(36) NOT NULL, subject_id VARCHAR(191) NOT NULL COLLATE `utf8mb4_0900_bin`, label VARCHAR(180) NOT NULL, `external` TINYINT NOT NULL, position SMALLINT NOT NULL, question_id VARCHAR(36) NOT NULL, INDEX idx_task_board_task_question_recipients_subject (subject_id), UNIQUE INDEX uniq_task_board_task_question_recipients_subject (question_id, subject_id), INDEX IDX_CB24A4371E27F6BF (question_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_task_question_recipients ADD CONSTRAINT FK_CB24A4371E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE;
```

  (The foreign key needs `task_board_task_questions` first; with `table_prefix` other than `task_board_`, the names
  follow it.) A hand-written query on this table must quote the column too: `` `external` `` on MySQL / MariaDB,
  `"external"` on PostgreSQL (or `$connection->quoteIdentifier('external')`).

### My open questions under tenancy

Security fix (see CHANGELOG). With `tenancy.enabled`, *My open questions* now denies by default:

- a tenant copy of the page (`<tenant path>/questions`) whose `{tenantSlug}` your tenant resolver does not resolve for
  the user answers **404** (2.23.0: a 200 listing every board's questions the access checks let through);
  `nowo_task_board_my_questions()` on such a request returns no rows;
- a tenant that resolves lists that tenant's rows the user may see (`canViewTask()`). Your checker's `canListBoards()`
  is **not** asked there: it decides the board index, and a sharee of one board in a tenant whose board list they may not
  see still sees their questions;
- outside a tenant URL, a row counts only when its board's tenant is one your resolver opens to the user when asked by
  key (`TaskBoardTenantContext::tenantOfKey()`) and `canViewTask()` allows it — the Task API's rule. A board without a
  tenant is never listed there. If your tenants' slugs differ from their keys, the global page lists nothing under
  tenancy (as the Task API's `GET /v2/user/question`): link to the tenant pages instead;
- the Questions section is empty for a user who may not see the task or, with tenancy, open its tenant.

What to check: your resolver returns null for a user who may not open the tenant (that is its contract: it is the
membership check here), and a `TASK_ACCESS_CHECK` listener that grants view access does so only for tasks the user may
really see. `TASK_QUESTION_ACCESS_CHECK` widens the question actions only, never a list. A resolver that throws
`InvalidArgumentException` for a key now means "no tenant" in `tenantOfKey()` too.

## To 2.23.0

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

Nothing changes until you opt in. **Questions on tasks** (Beacon spec 242) are off by default: with
`task_questions.enabled: false` no table is mapped and no service, route, Twig output, API route or menu entry exists.

### Questions on tasks (opt-in)

```yaml
nowo_task_board:
    task_questions:
        enabled: true
        recipient_resolver: null   # service id, Question\TaskQuestionRecipientResolverInterface (default: the task's mention candidates as user:<id>)
        external_answers: null     # service id, Question\TaskQuestionExternalAnswerInterface (host-signed answer links)
        decision_publisher: null   # service id, Question\TaskQuestionDecisionPublisherInterface (Publish decision)
        max_recipients: 20
        max_open_per_task: 20
        my_questions_per_page: 25
```

Then generate and run the migration (`php bin/console doctrine:migrations:diff` and `doctrine:migrations:migrate`). It
adds four tables and changes nothing existing. With `table_prefix` other than `task_board_`, the names follow it, and
`<user table>` is your `user_class` table (with `database.user_reference: id`, the user columns are plain ids without a
foreign key).

MySQL / MariaDB (the subject ids are compared byte for byte, so they get the binary collation, as every key column):

```sql
CREATE TABLE task_board_task_question_answers (id VARCHAR(36) NOT NULL, answered_by_name VARCHAR(180) DEFAULT NULL, superseded_at DATETIME DEFAULT NULL, superseded_by_id VARCHAR(36) DEFAULT NULL, answer_number INT NOT NULL, selected_option_ids JSON NOT NULL, other_text LONGTEXT DEFAULT NULL, answered_by_subject VARCHAR(191) NOT NULL COLLATE `utf8mb4_0900_bin`, via VARCHAR(8) NOT NULL, answered_at DATETIME NOT NULL, question_id VARCHAR(36) NOT NULL, answered_by_id INT DEFAULT NULL, INDEX idx_task_board_task_question_answers_question (question_id, answer_number), INDEX IDX_C7EEDECC1E27F6BF (question_id), INDEX IDX_C7EEDECC2FC55A77 (answered_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_task_question_options (id VARCHAR(36) NOT NULL, position SMALLINT NOT NULL, label VARCHAR(120) NOT NULL, description VARCHAR(500) DEFAULT NULL, recommended TINYINT NOT NULL, question_id VARCHAR(36) NOT NULL, UNIQUE INDEX uniq_task_board_task_question_options_position (question_id, position), INDEX IDX_470BE24D1E27F6BF (question_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_task_question_recipients (id VARCHAR(36) NOT NULL, subject_id VARCHAR(191) NOT NULL COLLATE `utf8mb4_0900_bin`, label VARCHAR(180) NOT NULL, `external` TINYINT NOT NULL, position SMALLINT NOT NULL, question_id VARCHAR(36) NOT NULL, INDEX idx_task_board_task_question_recipients_subject (subject_id), UNIQUE INDEX uniq_task_board_task_question_recipients_subject (question_id, subject_id), INDEX IDX_CB24A4371E27F6BF (question_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_task_questions (id VARCHAR(36) NOT NULL, state VARCHAR(10) NOT NULL, asked_by_name VARCHAR(180) DEFAULT NULL, current_answer_id VARCHAR(36) DEFAULT NULL, answered_at DATETIME DEFAULT NULL, withdrawn_by_name VARCHAR(180) DEFAULT NULL, withdrawn_at DATETIME DEFAULT NULL, withdraw_reason VARCHAR(500) DEFAULT NULL, published_url VARCHAR(2048) DEFAULT NULL, published_label VARCHAR(180) DEFAULT NULL, published_at DATETIME DEFAULT NULL, version INT DEFAULT 1 NOT NULL, question_text VARCHAR(500) NOT NULL, context LONGTEXT DEFAULT NULL, choice_mode VARCHAR(8) NOT NULL, allow_other TINYINT NOT NULL, asked_at DATETIME NOT NULL, due_on DATE DEFAULT NULL, task_id VARCHAR(36) NOT NULL, asked_by_id INT DEFAULT NULL, withdrawn_by_id INT DEFAULT NULL, INDEX idx_task_board_task_questions_task_state (task_id, state), INDEX idx_task_board_task_questions_state_due (state, due_on), INDEX IDX_3FEF3BF38DB60186 (task_id), INDEX IDX_3FEF3BF34F7A72E4 (asked_by_id), INDEX IDX_3FEF3BF389BE4D2E (withdrawn_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_task_question_answers ADD CONSTRAINT FK_C7EEDECC1E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE;
ALTER TABLE task_board_task_question_answers ADD CONSTRAINT FK_C7EEDECC2FC55A77 FOREIGN KEY (answered_by_id) REFERENCES <user table> (id) ON DELETE SET NULL;
ALTER TABLE task_board_task_question_options ADD CONSTRAINT FK_470BE24D1E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE;
ALTER TABLE task_board_task_question_recipients ADD CONSTRAINT FK_CB24A4371E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE;
ALTER TABLE task_board_task_questions ADD CONSTRAINT FK_3FEF3BF38DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE;
ALTER TABLE task_board_task_questions ADD CONSTRAINT FK_3FEF3BF34F7A72E4 FOREIGN KEY (asked_by_id) REFERENCES <user table> (id) ON DELETE SET NULL;
ALTER TABLE task_board_task_questions ADD CONSTRAINT FK_3FEF3BF389BE4D2E FOREIGN KEY (withdrawn_by_id) REFERENCES <user table> (id) ON DELETE SET NULL;
```

PostgreSQL:

```sql
CREATE TABLE task_board_task_question_answers (id VARCHAR(36) NOT NULL, answered_by_name VARCHAR(180) DEFAULT NULL, superseded_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, superseded_by_id VARCHAR(36) DEFAULT NULL, answer_number INT NOT NULL, selected_option_ids JSON NOT NULL, other_text TEXT DEFAULT NULL, answered_by_subject VARCHAR(191) NOT NULL, via VARCHAR(8) NOT NULL, answered_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, question_id VARCHAR(36) NOT NULL, answered_by_id INT DEFAULT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_task_question_answers_question ON task_board_task_question_answers (question_id, answer_number);
CREATE INDEX IDX_C7EEDECC1E27F6BF ON task_board_task_question_answers (question_id);
CREATE INDEX IDX_C7EEDECC2FC55A77 ON task_board_task_question_answers (answered_by_id);
CREATE TABLE task_board_task_question_options (id VARCHAR(36) NOT NULL, position SMALLINT NOT NULL, label VARCHAR(120) NOT NULL, description VARCHAR(500) DEFAULT NULL, recommended BOOLEAN NOT NULL, question_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_task_question_options_position ON task_board_task_question_options (question_id, position);
CREATE INDEX IDX_470BE24D1E27F6BF ON task_board_task_question_options (question_id);
CREATE TABLE task_board_task_question_recipients (id VARCHAR(36) NOT NULL, subject_id VARCHAR(191) NOT NULL, label VARCHAR(180) NOT NULL, "external" BOOLEAN NOT NULL, position SMALLINT NOT NULL, question_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_task_question_recipients_subject ON task_board_task_question_recipients (subject_id);
CREATE UNIQUE INDEX uniq_task_board_task_question_recipients_subject ON task_board_task_question_recipients (question_id, subject_id);
CREATE INDEX IDX_CB24A4371E27F6BF ON task_board_task_question_recipients (question_id);
CREATE TABLE task_board_task_questions (id VARCHAR(36) NOT NULL, state VARCHAR(10) NOT NULL, asked_by_name VARCHAR(180) DEFAULT NULL, current_answer_id VARCHAR(36) DEFAULT NULL, answered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, withdrawn_by_name VARCHAR(180) DEFAULT NULL, withdrawn_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, withdraw_reason VARCHAR(500) DEFAULT NULL, published_url VARCHAR(2048) DEFAULT NULL, published_label VARCHAR(180) DEFAULT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, version INT DEFAULT 1 NOT NULL, question_text VARCHAR(500) NOT NULL, context TEXT DEFAULT NULL, choice_mode VARCHAR(8) NOT NULL, allow_other BOOLEAN NOT NULL, asked_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, due_on DATE DEFAULT NULL, task_id VARCHAR(36) NOT NULL, asked_by_id INT DEFAULT NULL, withdrawn_by_id INT DEFAULT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_task_questions_task_state ON task_board_task_questions (task_id, state);
CREATE INDEX idx_task_board_task_questions_state_due ON task_board_task_questions (state, due_on);
CREATE INDEX IDX_3FEF3BF38DB60186 ON task_board_task_questions (task_id);
CREATE INDEX IDX_3FEF3BF34F7A72E4 ON task_board_task_questions (asked_by_id);
CREATE INDEX IDX_3FEF3BF389BE4D2E ON task_board_task_questions (withdrawn_by_id);
ALTER TABLE task_board_task_question_answers ADD CONSTRAINT FK_C7EEDECC1E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_task_question_answers ADD CONSTRAINT FK_C7EEDECC2FC55A77 FOREIGN KEY (answered_by_id) REFERENCES <user table> (id) ON DELETE SET NULL NOT DEFERRABLE;
ALTER TABLE task_board_task_question_options ADD CONSTRAINT FK_470BE24D1E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_task_question_recipients ADD CONSTRAINT FK_CB24A4371E27F6BF FOREIGN KEY (question_id) REFERENCES task_board_task_questions (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_task_questions ADD CONSTRAINT FK_3FEF3BF38DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_task_questions ADD CONSTRAINT FK_3FEF3BF34F7A72E4 FOREIGN KEY (asked_by_id) REFERENCES <user table> (id) ON DELETE SET NULL NOT DEFERRABLE;
ALTER TABLE task_board_task_questions ADD CONSTRAINT FK_3FEF3BF389BE4D2E FOREIGN KEY (withdrawn_by_id) REFERENCES <user table> (id) ON DELETE SET NULL NOT DEFERRABLE;
```

- The new routes (`task_question_ask`, `task_question_answer`, `task_question_withdraw`, `task_question_publish`,
  `my_questions`) follow `routes` like every manage route; tenant copies too. With `api.enabled` the Task API gains the
  question routes under `{api.prefix}/v2` (see [API.md](API.md)).
- Asking defaults to the comment right, answering to the recipients, withdrawing to the asker or a board manager. A
  `TASK_ACCESS_CHECK` listener can decide `ask_question`, `answer_question` and `withdraw_question` (a `deny()` sticks).
- Notifications, reminders and chat notices are yours: listen to `TaskBoardEvents::TASK_QUESTION_ASKED`, `…_ANSWERED`
  and `…_WITHDRAWN`. The bundle sends none.
- **Host access listeners (audit TE-M2).** On `TASK_ACCESS_CHECK` the question actions honour only `deny()`: a listener
  that calls `grant()` for every action (most written before 2.23) does **not** let anyone answer, withdraw or ask beyond
  the bundle's rules. If your host must widen them (a manager answering on someone's behalf), listen to the new
  `TaskBoardEvents::TASK_QUESTION_ACCESS_CHECK` and `grant()` there, for the actions you mean.
- **External answers (audit TE-I4).** `answerAsSubject()` accepts any recipient of the question, not only those marked
  external: sign answer links only for the subjects you mean to let answer that way.
- **Host transactions (audit TE-M1).** A question write inside your own transaction (a signed-link controller in
  `wrapInTransaction()`, a Messenger handler with `doctrine_transaction`) that meets a newer row than its snapshot is
  refused (`TaskQuestionConflictException` or *withdrawn*); read the question again in a new transaction. The same holds
  for the Task API's `base_revision` writes (`TaskApiTransaction::lockedRevision()`: 409 `TASK_409`).
- Erasure: `TaskSyncPeopleReassigner::detachUser()` detaches the user from the questions too. Without sync, call
  `TaskQuestionManager::detachUser($user, $forgetName)` before deleting a user, and
  `TaskQuestionManager::forgetSubject($subjectId)` for an erased external contact.
- The bundle's CSS adds the question card, badge and *My open questions* styles; republish the assets
  (`php bin/console assets:install`) if you copy them.

### API conflicts and replays (audit SU-2)

- **Attachment replay (SU2-I1).** A write unit's replay of `POST /v2/task/{id}/attachment` reuses the file your
  `TaskApiAttachmentsInterface::store()` returned only when that call committed a write the commit ledger saw (its record
  is saved). A store that writes its record in the request's transaction (as an entity in the same manager) is rolled
  back with it, so the replay calls `store()` again. A store that writes nothing to the database is called again too:
  make it idempotent or clean up unreferenced blobs.
- **What the ledger sees (SU2-I2).** Only DBAL writes on DoctrineBundle connections count as "already committed". A side
  effect through Messenger to a non-Doctrine transport, an HTTP call, a mail or a raw PDO still answers `CONFLICT_001`
  (send again), so keep such side effects after the commit or idempotent.
- **`TASK_ERASED` (SU2-I4).** Since 2.22.0 an API delete is one transaction, and `TASK_ERASED` is dispatched inside it,
  before each level's flush: it may still roll back. Do reversible work in the listener, and anything irreversible
  (deleting stored files) after the commit.

## To 2.22.0

```bash
composer update nowo-tech/task-board-bundle nowo-tech/transaction-doctrine nowo-tech/ui-kit-bundle
```

No schema change. The bundle now requires `nowo-tech/transaction-doctrine ^1.3` and `nowo-tech/ui-kit-bundle ^2.55`.

### Lock conflicts: 409 + Retry-After (was 500 / 503)

Owner platform decision (one lock-conflict status: **409 Conflict + `Retry-After`**, transaction-doctrine 1.3's shared
`ConflictResponsePolicy`). A Task API request whose failure holds a database lock conflict anywhere in its chain — a
deadlock or lock wait timeout (a DBAL `RetryableException`, PostgreSQL `55P03`), a `TransientStorageFailure`, any
`Nowo\TransactionDoctrine\WriteUnit\LockConflictExceptionInterface` (a write unit's `ConcurrencyConflict`) — answered:

- **500 `SERVER_001`** from the bundle's own API listener, or
- **503 + `Retry-After`** where the host's conflict responder of transaction-doctrine 1.2 caught it first (a host that
  listed TaskBoard routes in `nowo_transaction_doctrine.controller_routes`).

It now answers the policy's status, **409** by default, with `Retry-After` and `{"err", "ECODE": "CONFLICT_001"}`, when
nothing of the request was committed: send the same request again. When the request had **already committed** part of
its work, the answer is the same status **without** `Retry-After` and `ECODE: "CONFLICT_002"`: read the task again, never
retry it blindly. The bundle knows it from nowo-tech/transaction-doctrine's commit ledger, which counts every COMMIT and
every write outside a transaction on the connections (a DBAL middleware the bundle registers, `doctrine.middleware`;
transaction-doctrine's own when its bundle has `commit_detection` on), compared with the count when the API's controller
was chosen; from a write unit's `ConcurrencyConflict` with `committed: true`; and from MySQL's lost savepoint (1305) seen
without a deadlock or lock wait timeout. Task creates (with their assignees) and deletes are one transaction, and their
events are dispatched after the commit without failing the request.
Nothing else changes: the API's other 409 codes (`TASK_409`, `STATUS_409`, `PARENT_004`…) stay as they are. The
idempotency key of a `CONFLICT_001` is released, so the same request may be sent again; the key of a `CONFLICT_002` keeps
that answer, so the same key sent again replays it and writes nothing.

- With transaction-doctrine's responder answering first (`controller_routes`), the body says `CONFLICT_002` from the
  same ledger, but the `Retry-After` header is the responder's own decision (its write unit's commit detection).

```yaml
# Keep 503: register Nowo\TransactionDoctrine\Symfony\NowoTransactionDoctrineBundle in config/bundles.php, then
# config/packages/nowo_transaction_doctrine.yaml
nowo_transaction_doctrine:
    conflict_response:
        status: 503        # 409 (default) or 503
        retry_after: 1
```

- **Hosts that do not register `NowoTransactionDoctrineBundle` move to 409 too**: the bundle falls back to
  `new ConflictResponsePolicy()` (409, `Retry-After: 1`). The only way back to 503 is to register that bundle and set
  `conflict_response.status: 503`.
- **Clients** that retry on 503 + `Retry-After` must also retry on 409 + `Retry-After` when `ECODE` is `CONFLICT_001`.
  A client that reads every 409 as "my change lost to another" should tell `CONFLICT_001` (send the same request again)
  from `TASK_409` / `STATUS_409` (read again, then decide).
- **Hosts with `controller_routes`**: with the bundle registered, the new `TaskApiConflictResponseFormatter` answers
  the Task API's routes in the API's shape (it recognises them by the route flag, tenant copies and renamed routes
  included). A host formatter that matched the `nowo_task_board_api_` route prefix (Beacon's
  `App\Tasks\Api\TaskApiConflictResponseFormatter`) can be removed; its codes are the same.
- `TaskApiRefusal` has a new optional last constructor argument, `array $headers = []`, and `lockConflict()`;
  existing callers are unchanged.

### Write units (transaction-doctrine)

- The Task API's write routes may run as transaction-doctrine write units (`controller_routes`): each attempt now writes
  the principal's user as the bundle's entity manager manages it, so a replay no longer fails with
  `ORMInvalidArgumentException` (Beacon spec 241 T020). If your `TaskApiAuthenticatorInterface` returns a principal
  whose user is an entity, nothing changes for you; `TaskApiPrincipal::withUser()` is new.
- **Your attachment store** (`api.hooks.attachments`) is asked once per request: a replay of the same request reuses
  what it returned. A store that fails part-way (it wrote the file, then its record failed) may be asked again by a
  replay: write the file and the record so that a failed call leaves nothing, or under a key the second call overwrites.

### Task and column menus, focus mode

- **Behind a TLS-terminating proxy**, the menu's same-origin check compares `Origin` with this request's scheme, host
  and port for browsers that send no `Sec-Fetch-Site`: set `framework.trusted_proxies` (and the trusted headers), or
  such a browser's menu writes are refused with 403.
- **New route `task_menu`** (`POST /tools/task-board/menu/task`, name `nowo_task_board_task_menu`; configurable under
  `routes.task_menu` like the others, copied under each tenant path). Nothing to do with the documented
  `type: nowo_task_board` import. A host that lists the bundle's routes (an access map, a firewall rule, a CSP
  `form-action`) adds it; it is a same-origin POST with the CSRF token `task_board_task_menu`.
- **Every card and list row gets a «⋮» menu, every column header too.** A host template that overrides
  `manage/_task_card.html.twig`, `_board_column.html.twig`, `_list_row_cells.html.twig`, `board.html.twig` or
  `list.html.twig` keeps working and shows no menu until it includes `manage/_task_menu.html.twig` /
  `_column_menu.html.twig` (see [USAGE](USAGE.md#task-and-column-menus)); the board and list pages print the menu form
  `nowo-task-menu-form` once. The list view has one more column (`actions`) when the menus are on the page.
- **Context menus follow UiKit's `theme.context_menus`.** `nowo_task_board.web_ui.context_menus: true | false` forces
  them on or off for TaskBoard's pages; `true` also loads UiKit's `nowo-ui-context-menu.js` on them.
- **Your text renderer.** The HTML it returns for descriptions and comments no longer keeps `data-nowo-ui-context-menu*`
  or `data-nowo-ui-card` (renamed `data-removed-…` anywhere they are left). Nothing else of it changes.
- **Focus mode.** With `nowo_ui_kit.theme.focus_mode.enabled: true` the board, list, calendar and task pages show the
  focus toggle (area `tasks`). Override `manage/_focus_mode_toggle.html.twig` (or the `nowo_task_board_focus_mode`
  block) to move or drop it.
- **Calendar.** If your host CSS gave `.nowo-task-cal` a positioned ancestor and a wrapping toolbar for phones, the
  bundle does it now; that CSS can go.

## To 2.21.1

No schema change, no new option. What changes for a host:

- **Attribute routes (REQ-SF-004), no action needed.** The routes moved from PHP code in `TaskBoardRouteLoader` to
  `#[Route]` attributes on the controllers. Keep your import as it is:

  ```yaml
  # config/routes/nowo_task_board.yaml (unchanged)
  nowo_task_board:
      resource: .
      type: nowo_task_board
  ```

  The loader still applies `route_prefix`, `routes.*`, `multi_board.path`, `api.prefix`, the feature switches and the
  tenant copies, and the route collection is the 2.21.0 one (names, paths, methods, requirements, defaults, order).
  - Do **not** replace the import with `type: attribute` on the bundle's controllers (or `routing.controllers`): the
    attributes hold the default paths and names only, so that skips your configuration and the feature switches.
  - The controller services are no longer autoconfigured. If you decorate or extend a bundle controller and relied on
    autoconfiguration of that bundle definition, tag your own service explicitly.
  - Routes you declare yourself for single controller actions (`controller: Nowo\TaskBoardBundle\Controller\...::action`)
    keep working: `_controller` values are unchanged.
- **New Task API code `STATUS_409`.** A status delete or retype that meets a task changed meanwhile answered 500; it now
  answers 409 `STATUS_409` (nothing written; read the list again and retry). The board UI shows a flash instead of an
  error page, and the task edit form's column change shows "The task changed meanwhile", as a move does.
- **Clock.** `SyncTaskWriter` takes an optional `Psr\Clock\ClockInterface` (last argument, `NativeClock` by default):
  hand-built instances behave as before.

## To 2.21.0

Beacon spec 239, block B, FR-013. No schema change, no new option. What changes for a host:

- **These writes run in a transaction of their own.** That covers task moves (`move()`, `moveTo*()`), a column-changing `update()`, and column reorder, delete and retype. If the host's transaction is already open, they join it, without a savepoint.
  - The siblings a move renumbers are rolled back with it when its final save fails. Before, they stayed saved.
  - Events are still dispatched after the write, as before. Inside the host's transaction they go out when the write returns, unless the host defers them (`TaskEventDeferral::defer()`).
- **Locks, columns first.** Each of these writes locks the column's row, then the column's tasks, before its first write. A host that calls them inside its own transaction keeps those locks until its commit. If it locks task rows of its own before calling them, it takes them in the reverse order: lock the column first (`SELECT … FOR UPDATE` on `task_board_columns`) or be ready to retry. See [SECURITY — Concurrency](SECURITY.md#concurrency-fixed-lock-order-221).
- **New refusal: the task changed meanwhile.** `TaskManager::move()`, `moveTo*()` and a column-changing `update()` throw `Tree\TaskTreeRefusedException` with reason `conflict` (nothing written) in two cases: the task changed board, column, archive or completion state between the caller's read and the lock, or a stale copy of one of the column's tasks holds unsaved changes. `BoardColumnManager::delete()` and a retype throw it in the second case. Catch it where you catch `ColumnTransitionRefusedException` and offer a retry. The Task API answers 409 `TASK_409` with `current_revision` (read the task again; in a bulk update, in the item's `BULK_001` entry); `PARENT_004` stays for re-parent and subtask conflicts. The board UI shows "The task changed meanwhile" and its drag gets 409.
- **Deadlock exceptions.** When one of these writes owns its transaction, a lock conflict reaches the caller as `Doctrine\DBAL\Exception\DeadlockException` (MySQL 1213, PostgreSQL 40P01) or `LockWaitTimeoutException` (1205), never as the failed `ROLLBACK TO SAVEPOINT` (1305) that hid it before. Inside the host's transaction the driver's failure reaches the host as it is: after a MySQL deadlock the host's transaction is gone too, so retry it as a whole.
- **Positions.** Concurrent moves into one column now get unique positions, contiguous after a renumbering move, and a column delete also moves a task that entered the column meanwhile. Code that compensated for duplicate positions can stay; nothing else changes.
- Hand-built `TaskManager`, `BoardColumnManager` or `TaskApiTaskOperations` instances without the new optional `OrderedRowLockInterface` argument behave as in 2.20.0.
- **DDD / hand-wired hosts: give the lock to `TaskApiTaskOperations` and `TaskManager` together, or to neither.** The Task API locks the columns its `status` fields enter before the task rows, and `TaskManager` then locks them again (it joins the transaction). If only `TaskManager` has the lock, the API locks its tasks first and the column after them. That is the reverse order (audit SF-M1), and it can deadlock against a renumbering move. Services wired by the bundle's container get it everywhere.

## To 2.20.0

Beacon spec 234, T004. No schema change. One new option, `max_subtask_depth` (default null: no limit, as before). What
changes:

- `PUT /v2/task/{id}` reads `parent` (a task id, or `null` to detach). A client that sent `parent` before got a
  `not_supported` warning and nothing changed; now the task moves (or is refused with `PARENT_001` … `PARENT_005`,
  `ACCESS_002`, `TOKEN_001`). A *My tasks* token that sends `parent` is refused with `TOKEN_001` instead of being
  answered with a warning. A client that echoes whole task objects back with the same `parent` changes nothing and needs
  no right on that parent.
- New history type `parent` (`TaskChangeType::Parent`). A host that renders history rows by type, or maps the types to
  its own labels (`history.cause_labeler`, exports, webhooks), adds it; the bundle's pages show it with the translation
  `task_board.history.type.parent`.
- `TASK_UPDATED` can carry the changed field `parent` (`getPreviousValue('parent')`: the old parent task, or null). A
  listener that switches on the changed fields and fails on unknown ones adds it.
- **Imports and provider syncs** now change a matched task's parent through the port: the change is recorded in the
  history, dispatches `TASK_UPDATED`, and a change that would close a cycle with a change committed meanwhile is refused
  (warning, or `parent_cycle`). With `max_subtask_depth` they place too-deep rows under their deepest allowed ancestor
  (warning / `parent_too_deep`).
- **`max_subtask_depth`** (set it to cap the tree, e.g. Beacon `7`): `TaskManager::create()` with a parent may now throw
  `Tree\TaskTreeRefusedException` (`too_deep`), and copies / recurring occurrences may be refused with
  `TaskCopyRefusedException` `too_deep`. Trees already deeper keep working.
- **A loop already in the data** (a task its own ancestor, possible before 2.20 through a racing import or sync, or by
  hand) no longer crashes a page or the worker. Moves, copies and recurrences through it are refused (`tree_loop`); repair
  it by detaching one of its tasks (`PUT /v2/task/{id}` `{"parent": null}`).
- `TaskApiTaskOperations` gained an optional constructor argument (`?TaskReparenterInterface $reparenter`, autowired;
  without it `parent` stays a warning). `Tree\TaskTreeStoreInterface` is `@internal`.
- From code, the new port `Nowo\TaskBoardBundle\Tree\TaskReparenterInterface::reparent($taskId, $parentId, $actor)`
  (see [USAGE](USAGE.md#changing-a-tasks-parent-since-220)). It checks no access: check `canEditTask()` on both tasks
  first. Inside your own transaction, wrap it in `TaskEventDeferral::defer()` (now a public service), or `TASK_UPDATED`
  is dispatched before your commit. `defer()` drops the events only when the closure throws: roll back by throwing.
- **Column maps ask the column transition policy** (audit PW-D2-L1). `TaskBoardRestructureInterface` is unchanged: a
  host class that implements it keeps working. `moveBoardToFolder()` asks the policy with the channel `web`; a caller
  with another channel uses the new companion port `Folder\TaskBoardRestructureViaInterface::moveBoardToFolderVia(…,
  ColumnTransitionVia $via)`, which the bundle's `TaskBoardRestructurer` implements (check `instanceof` when your
  instance may be a decorator). `FolderStatusSets::setStatusSet()`, `BoardConfigurationApplier::apply()` and
  `applyById()` take an optional trailing `?ColumnTransitionVia $via`: these classes are `final` (not meant to be
  extended), so the new argument breaks no subclass. With a column map these calls now ask the policy for every task the
  map moves before writing, and may throw `ColumnTransitionRefusedException`. With the default policy, or with
  `humans_only_policy` and the `web` channel, nothing changes.
- `TaskBoardRestructureRefusedException` has two new reasons, `tree_loop` and `too_deep` (a moved tree holds a loop in
  the data, or is deeper than 10,000 levels).
- **MySQL / MariaDB in worker mode**: the Task API's transaction no longer leaves the connection's nesting level behind
  after a deadlock (fixed since 2.16.0, see the CHANGELOG). Nothing to do.
## To 2.19.0

Additive (Beacon spec 234 parts A–C, block W). **One schema change for every host**, in four parts that one
`doctrine:migrations:diff` writes together; run it **before** the deploy (every part is mapped):

| Part | Tables and columns | Demo migration |
|---|---|---|
| Folders | new `task_board_folders`; `task_board_boards.folder_id` (FK, `ON DELETE SET NULL`) | `Version20261115100000` |
| Column types, status sets | `task_board_columns.column_type`; `task_board_folders.status_set` | `Version20261115110000` |
| Native custom fields | new `task_board_custom_fields`, `task_board_custom_field_values` | `Version20261115120000` |
| Numbering prefix | `task_board_boards.number_prefix` | `Version20261115130000` |

From 2.17 or earlier, apply [To 2.18.0](#to-2180) first (the provenance columns, demo `Version20261114120000`).
Every new column is nullable and every new table starts empty: nothing is rewritten and no data step is needed. The
sections below give the SQL for MySQL / MariaDB and PostgreSQL as Doctrine generates it, and what SQLite needs; the two
new `tenant_key` columns are key columns (REQ-SEC-006) with the binary NO PAD collation on MySQL / MariaDB. The XML
mapping (`database.mapping: xml`) maps the same columns as the attributes.

### Schema change for every host: folders

A new table `task_board_folders` and a nullable `task_board_boards.folder_id` (every board stays folderless); nothing is
rewritten. `doctrine:migrations:diff` writes it (the demo's `Version20261115100000`). By hand, with the default table
prefix `task_board_` and the names Doctrine gives the foreign key and its index:

```sql
-- MySQL 8.0.17+ (MariaDB: COLLATE `utf8mb4_nopad_bin`; MySQL before 8.0.17: `utf8mb4_bin`).
-- The table takes the database's default charset and collation: they must be those of task_board_boards, or the
-- foreign key below fails (MySQL error 3780). Check with SHOW CREATE TABLE task_board_boards and add the same
-- DEFAULT CHARACTER SET … COLLATE … to the CREATE TABLE if the database default differs.
CREATE TABLE task_board_folders (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, name VARCHAR(255) NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL COLLATE `utf8mb4_0900_bin`, description LONGTEXT DEFAULT NULL, position INT NOT NULL, INDEX idx_task_board_folders_tenant (tenant_key), PRIMARY KEY (id));
ALTER TABLE task_board_boards ADD folder_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_boards ADD CONSTRAINT FK_97612D99162CB942 FOREIGN KEY (folder_id) REFERENCES task_board_folders (id) ON DELETE SET NULL;
CREATE INDEX IDX_97612D99162CB942 ON task_board_boards (folder_id);
-- rollback
ALTER TABLE task_board_boards DROP FOREIGN KEY FK_97612D99162CB942;
DROP INDEX IDX_97612D99162CB942 ON task_board_boards;
ALTER TABLE task_board_boards DROP folder_id;
DROP TABLE task_board_folders;
```

```sql
-- PostgreSQL
CREATE TABLE task_board_folders (id VARCHAR(36) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, name VARCHAR(255) NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL, description TEXT DEFAULT NULL, position INT NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_folders_tenant ON task_board_folders (tenant_key);
ALTER TABLE task_board_boards ADD folder_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_boards ADD CONSTRAINT FK_97612D99162CB942 FOREIGN KEY (folder_id) REFERENCES task_board_folders (id) ON DELETE SET NULL NOT DEFERRABLE;
CREATE INDEX IDX_97612D99162CB942 ON task_board_boards (folder_id);
-- rollback
ALTER TABLE task_board_boards DROP CONSTRAINT FK_97612D99162CB942;
DROP INDEX IDX_97612D99162CB942;
ALTER TABLE task_board_boards DROP folder_id;
DROP TABLE task_board_folders;
```

SQLite cannot add a foreign key to an existing table: `doctrine:migrations:diff` copies `task_board_boards` into a new
table with `folder_id` and the foreign key (`CREATE TEMPORARY TABLE … AS SELECT`, `DROP`, `CREATE`, `INSERT … SELECT`,
then its indexes again). Let it generate that migration rather than writing it by hand.

The folder's `tenant_key` is a key column (REQ-SEC-006): the mapping listener gives it the binary NO PAD collation on
MySQL / MariaDB, as the boards' `tenant_key`.

### Folders and restructure: what a host does

Nothing, unless you use folders:

- **Restructure service.** Inject `Nowo\TaskBoardBundle\Folder\TaskBoardRestructureInterface` (public): folders,
  `moveBoardToFolder()` and `moveTasks($actor, $taskIds, $targetBoardId, $columnMap)`. It refuses with
  `Folder\TaskBoardRestructureRefusedException` (`not_found` for another tenant's ids too, `not_allowed`, `not_empty`,
  `invalid`, `board_archived`, `sync_running`, `quota`) before anything is written. A task keeps its number when
  `task_numbers.scope` is `tenant`; with the board scope it gets the target board's next number, as a UI move does.
- **Column transition policy.** `moveTasks()` asks your `column_transition_policy` for every task that changes board
  (operation `board_move`). An MCP server or agent caller passes its channel: `moveTasks($actor, $ids, $target, $map,
  new ColumnTransitionVia(ColumnTransitionVia::MCP))`; without it the move is asked through the channel of your
  `write_provenance_provider` (2.18.0), else as `web` (a person).
- **Who may.** `restructure.policy`: the service id of a `TaskBoardRestructurePolicyInterface`
  (`mayManageFolders($user, $tenantKey)`, `mayRestructureBoard($user, TaskBoardSnapshot)`). The default is the manage
  right the bundle already has.
- **Task API clients.** `GET /v2/space/{id}/list` returns the folderless lists only (ClickUp's shape); read the lists of a
  folder with `GET /v2/folder/{id}/list` or `GET /v2/space/{id}/folder`, or pass `include_folders=true`. A host whose
  clients expect every board sets `api.lists_include_folders: true`.

### Schema change for every host: column types and status sets

Two nullable columns, after the folders above; nothing is rewritten (the demo's `Version20261115110000`):

```sql
-- MySQL / MariaDB
ALTER TABLE task_board_columns ADD column_type VARCHAR(16) DEFAULT NULL;
ALTER TABLE task_board_folders ADD status_set JSON DEFAULT NULL;
-- rollback
ALTER TABLE task_board_columns DROP column_type;
ALTER TABLE task_board_folders DROP status_set;
```

```sql
-- PostgreSQL (SQLite: ALTER TABLE … ADD COLUMN, with CLOB for status_set; DROP COLUMN to roll back)
ALTER TABLE task_board_columns ADD column_type VARCHAR(16) DEFAULT NULL;
ALTER TABLE task_board_folders ADD status_set JSON DEFAULT NULL;
-- rollback
ALTER TABLE task_board_columns DROP column_type;
ALTER TABLE task_board_folders DROP status_set;
```

No data step: a column without a type keeps its meaning by position (first `open`, last `closed`, the rest `custom`;
a board of one column: `closed`), exactly as before. The first type set on one column of a board writes the position
types of its other columns. **Behaviour to know:** a board with types no longer treats "the last column" as done;
*Done* goes to its first `done`/`closed` column, and a task in any `done` or `closed` column is completed. A
`column_transition_policy` reads the type in `BoardColumnSnapshot::$type` (and `TaskStatusChangedEvent::$toType`);
`$last` stays "the last column by position".

### Schema change for every host: native custom fields

Two new tables, after the parts above (the demo's `Version20261115120000`); nothing existing changes:

```sql
-- MySQL 8.0.17+ (MariaDB: COLLATE `utf8mb4_nopad_bin`; MySQL before 8.0.17: `utf8mb4_bin`).
-- As for the folders: the tables take the database's default charset and collation, which must be those of
-- task_board_boards and task_board_tasks for the foreign keys (audit PW-L4).
CREATE TABLE task_board_custom_fields (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, name VARCHAR(128) NOT NULL, options JSON NOT NULL, field_type VARCHAR(16) NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL COLLATE `utf8mb4_0900_bin`, position INT NOT NULL, board_id VARCHAR(36) DEFAULT NULL, INDEX idx_task_board_custom_fields_tenant (tenant_key), INDEX IDX_E928CA7DE7EC5785 (board_id), PRIMARY KEY (id));
CREATE TABLE task_board_custom_field_values (id VARCHAR(36) NOT NULL, updated_at DATETIME NOT NULL, text_value LONGTEXT DEFAULT NULL, number_value NUMERIC(30, 10) DEFAULT NULL, task_id VARCHAR(36) NOT NULL, field_id VARCHAR(36) NOT NULL, INDEX idx_task_board_custom_field_values_field (field_id), UNIQUE INDEX uniq_task_board_custom_field_values (task_id, field_id), INDEX IDX_E5169D958DB60186 (task_id), PRIMARY KEY (id));
ALTER TABLE task_board_custom_fields ADD CONSTRAINT FK_E928CA7DE7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE;
ALTER TABLE task_board_custom_field_values ADD CONSTRAINT FK_E5169D958DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE;
ALTER TABLE task_board_custom_field_values ADD CONSTRAINT FK_E5169D95443707B0 FOREIGN KEY (field_id) REFERENCES task_board_custom_fields (id) ON DELETE CASCADE;
-- rollback
DROP TABLE task_board_custom_field_values;
DROP TABLE task_board_custom_fields;
```

```sql
-- PostgreSQL
CREATE TABLE task_board_custom_fields (id VARCHAR(36) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, name VARCHAR(128) NOT NULL, options JSON NOT NULL, field_type VARCHAR(16) NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL, position INT NOT NULL, board_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_custom_fields_tenant ON task_board_custom_fields (tenant_key);
CREATE INDEX IDX_E928CA7DE7EC5785 ON task_board_custom_fields (board_id);
CREATE TABLE task_board_custom_field_values (id VARCHAR(36) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, text_value TEXT DEFAULT NULL, number_value NUMERIC(30, 10) DEFAULT NULL, task_id VARCHAR(36) NOT NULL, field_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_custom_field_values_field ON task_board_custom_field_values (field_id);
CREATE UNIQUE INDEX uniq_task_board_custom_field_values ON task_board_custom_field_values (task_id, field_id);
CREATE INDEX IDX_E5169D958DB60186 ON task_board_custom_field_values (task_id);
ALTER TABLE task_board_custom_fields ADD CONSTRAINT FK_E928CA7DE7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_custom_field_values ADD CONSTRAINT FK_E5169D958DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_custom_field_values ADD CONSTRAINT FK_E5169D95443707B0 FOREIGN KEY (field_id) REFERENCES task_board_custom_fields (id) ON DELETE CASCADE NOT DEFERRABLE;
-- rollback
DROP TABLE task_board_custom_field_values;
DROP TABLE task_board_custom_fields;
```

SQLite: the same two `CREATE TABLE` as PostgreSQL with `CLOB` for `text_value` and `options`, and the foreign keys inside
the `CREATE TABLE` (SQLite cannot add them afterwards); let `doctrine:migrations:diff` write it. A tenant field's
`tenant_key` is a key column (REQ-SEC-006), with the boards' collation on MySQL / MariaDB.

A number is a `DECIMAL(30, 10)`; its integer part is at most PHP_INT_MAX (`9223372036854775807`), so the Task API
answers exactly the integer written (a larger one is refused, audit PW-L1). SQLite keeps a `DECIMAL` as a floating-point
value: about 15 significant digits there.

A task moved to another board (`moveTasks()`, the board UI's *Move*) takes its old board's field values to the new
board's field of the same name and type, or loses them with a `custom_field` history row (audit PW-L6).

`Field\TaskCustomFieldManager` takes and returns bundle entities (`TaskBoard`, `Task`, `TaskCustomField`): a DDD host
calls it from its infrastructure layer (audit PW-L7, no id-based twin in 2.19.0).

Nothing changes for a host that defines no field. **Task API clients:** `POST /v2/task/{id}/field/{field_id}` now writes
a native field instead of always answering 409; a provider's (synced) field still answers 409 `FIELD_001` (owner
decision Q-O3 of spec 213 stands for them).

### Schema change for every host: numbering prefix; board configuration

One nullable column, after the parts above (the demo's `Version20261115130000`); the same statement on MySQL, MariaDB
and PostgreSQL (SQLite: `ADD COLUMN`):

```sql
ALTER TABLE task_board_boards ADD number_prefix VARCHAR(16) DEFAULT NULL;
-- rollback
ALTER TABLE task_board_boards DROP number_prefix;
```

With every part of 2.19.0 the board table gains `folder_id` and `number_prefix`: a `doctrine:migrations:diff` run once
writes them in one `ALTER TABLE` (one table copy on SQLite).

**Board configuration (presets).** A host that stores presets reads a board with
`Nowo\TaskBoardBundle\Configuration\BoardConfigurationExporter::export($board)` (or `exportById($id, $tenantKey)`),
keeps `$configuration->toArray()` / `toJson()` as it likes, and copies it onto a board with
`BoardConfigurationApplier::apply($actor, $board, BoardConfiguration::fromArray($data), $columnMap)` (or
`applyById($actor, $id, $tenantKey, …)`). The apply is all or nothing; it refuses with
`Folder\TaskBoardRestructureRefusedException` (`not_found`, `not_allowed`, `columns_in_use` — give a column map,
`columns_shared` — the board's folder shares its statuses, `fields_in_use` — pass `dropFieldValues: true` to drop them,
`invalid`, `quota`). Task templates join the configuration through `BoardTemplatesConfigurationInterface`: the default (`NoBoardTemplates`)
has none, and the bundle's own task templates (2.16, `task_templates.enabled`) are not wired to it in 2.19.0, so a host
that wants them in its presets aliases the interface to its own service.

## To 2.18.0

Additive (Beacon spec 234, D-20261114-05): member badges and write provenance. Two new
opt-in ports, `member_badge_provider` and `write_provenance_provider` ([USAGE](USAGE.md#member-badges-and-write-provenance-since-218)).
With an unchanged configuration no badge is shown, the pages render as before, and the provenance columns stay `NULL`.
What changes for every host:

- **One schema change** (below): nullable columns only.
- `tasks.updated_by_id` / `task_comments.updated_by_id` are filled from now on with the actor the bundle already
  receives (the user of the task's newest history row; the comment's author or last editor). Rows written before keep
  `NULL`. A change of these columns alone is no new task revision.
- The Task API answers of tasks and comments gain `created_by`, `updated_by`, `channel` and `token_name`
  ([API](API.md#provenance-fields-since-218)); every other field is unchanged.
- `TaskSyncPeopleReassigner::detachUser()` also drops the erased person from `updated_by_id`, and with `$anonymise` clears
  the actor label of the rows they wrote.
- The `member_label` macro takes an optional second argument (`badges`, default `false`); a host template that calls it
  with one argument renders exactly as before. A host override of `manage/_task_member_label.html.twig` keeps working
  (it shows no badge until it adds the argument and the `_member_label_suffix.html.twig` include).
- `TaskComment::edit()` takes two optional arguments (editor, provenance); `TaskChangeHistory` and `TaskComment` take an
  optional `provenance` constructor argument. Code that calls them as before is unchanged.

### Schema change for every host: provenance columns

Run `php bin/console doctrine:migrations:diff` and compare it with the statements below (replace the table names if you
use `table_prefix`, and `users (id)` / `INT` by your `user_class` table and id type). Every column is nullable: run the
migration **before** the deploy (the new code selects the columns).

```sql
-- MySQL / MariaDB (the demo ships it as demo/symfony8/migrations/Version20261114120000.php)
ALTER TABLE task_board_task_change_history ADD channel VARCHAR(8) DEFAULT NULL, ADD actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD updated_by_id INT DEFAULT NULL, ADD channel VARCHAR(8) DEFAULT NULL, ADD actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD CONSTRAINT FK_B4902F8E896DBBDE FOREIGN KEY (updated_by_id) REFERENCES users (id) ON DELETE SET NULL;
CREATE INDEX IDX_B4902F8E896DBBDE ON task_board_tasks (updated_by_id);
ALTER TABLE task_board_task_comments ADD updated_by_id INT DEFAULT NULL, ADD channel VARCHAR(8) DEFAULT NULL, ADD actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD CONSTRAINT FK_BC3E8197896DBBDE FOREIGN KEY (updated_by_id) REFERENCES users (id) ON DELETE SET NULL;
CREATE INDEX IDX_BC3E8197896DBBDE ON task_board_task_comments (updated_by_id);

-- PostgreSQL
ALTER TABLE task_board_task_change_history ADD channel VARCHAR(8) DEFAULT NULL;
ALTER TABLE task_board_task_change_history ADD actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD updated_by_id INT DEFAULT NULL;
ALTER TABLE task_board_tasks ADD channel VARCHAR(8) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD CONSTRAINT FK_B4902F8E896DBBDE FOREIGN KEY (updated_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
CREATE INDEX IDX_B4902F8E896DBBDE ON task_board_tasks (updated_by_id);
ALTER TABLE task_board_task_comments ADD updated_by_id INT DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD channel VARCHAR(8) DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD CONSTRAINT FK_BC3E8197896DBBDE FOREIGN KEY (updated_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
CREATE INDEX IDX_BC3E8197896DBBDE ON task_board_task_comments (updated_by_id);
```

**SQLite (audit PS-M2): add the columns, never rebuild the tables.** SQLite adds a new nullable column with its
foreign key in place (`ADD COLUMN … DEFAULT NULL REFERENCES …`, with `ON DELETE SET NULL` honoured when the connection
runs `PRAGMA foreign_keys = ON`), so no table rebuild is needed:

```sql
ALTER TABLE task_board_task_change_history ADD COLUMN channel VARCHAR(8) DEFAULT NULL;
ALTER TABLE task_board_task_change_history ADD COLUMN actor_label VARCHAR(120) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD COLUMN updated_by_id INTEGER DEFAULT NULL REFERENCES users (id) ON DELETE SET NULL;
ALTER TABLE task_board_tasks ADD COLUMN channel VARCHAR(8) DEFAULT NULL;
ALTER TABLE task_board_tasks ADD COLUMN actor_label VARCHAR(120) DEFAULT NULL;
CREATE INDEX IDX_B4902F8E896DBBDE ON task_board_tasks (updated_by_id);
ALTER TABLE task_board_task_comments ADD COLUMN updated_by_id INTEGER DEFAULT NULL REFERENCES users (id) ON DELETE SET NULL;
ALTER TABLE task_board_task_comments ADD COLUMN channel VARCHAR(8) DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD COLUMN actor_label VARCHAR(120) DEFAULT NULL;
CREATE INDEX IDX_BC3E8197896DBBDE ON task_board_task_comments (updated_by_id);
```

With `database.user_reference: id` the two `updated_by_id` lines are `ADD COLUMN updated_by_id VARCHAR(128) DEFAULT NULL`
(no `REFERENCES`), each with the same `CREATE INDEX`.

`doctrine:migrations:diff` on SQLite instead writes a **rebuild** of `task_board_tasks` and `task_board_task_comments`
(copy, `DROP TABLE`, rename), in entity and in id mode. Use the statements above. If you run a rebuild anyway (a later
diff that still wants one), **back up the database first and run it with foreign keys off, outside a transaction**
(audit FP-L6): with `PRAGMA foreign_keys = ON` (e.g. DBAL's `EnableForeignKeys` middleware) the `DROP TABLE` fires the
foreign-key actions and **deletes every comment, history row, member, dependency, link and document of the tasks and
detaches all their time**. A `PRAGMA` inside a transaction is ignored, so make that migration non-transactional
(`isTransactional(): false`), wrap it in `PRAGMA foreign_keys = OFF;` … `PRAGMA foreign_keys = ON;`, and check
`PRAGMA foreign_key_check;` returns no row.

**`database.user_reference: id`:** `updated_by_id` is the user's id like the other user columns: `VARCHAR(128) DEFAULT
NULL` with an index and no foreign key, and on MySQL / MariaDB the same binary NO PAD collation as `creator_id`
(`doctrine:migrations:diff` writes it on MySQL, MariaDB and PostgreSQL).

**Other notes.** The `channel` columns are plain strings: a value outside `web`, `app`, `api`, `mcp` (written by another
application or by hand) reads as `null` instead of failing to load the row (audit PS-I2). The three last-write columns of
a task or comment are always written together, so overlapping writes never mix two people's provenance (audit PS-L1).

## To 2.17.0

No schema change, no migration, no configuration change.

- **Task revisions (audit PC-L4; replaces [2.16.0 item 11](#ai-flow-features-what-a-host-does)).** The revision is now
  incremented by the database inside the transaction of the write (`revision = revision + 1`), never written from PHP.
  Every write that changes a task gets a revision no other write has, whether or not it locked the row, so `If-Match`
  catches a write by the board UI, a sync, a recurrence or a `PUT` without `If-Match` that happened in between. Clients
  that rely on FR-018 no longer need `If-Match` on every write to be safe from another writer; they still send it on
  their own writes to be told when they would overwrite someone else's change (409 `TASK_409`).
- The value a write produced is read back into the `Task` object at the flush, as before: `getRevision()` after a flush
  is the saved revision. If your own code changed `revision` with SQL, keep doing it with `revision = revision + 1`;
  the column is mapped `updatable: false` now, so setting the property through reflection is no longer saved.
- Isolation: with the defaults (PostgreSQL `READ COMMITTED`, MySQL / MariaDB InnoDB `REPEATABLE READ`) a second
  writer of the same task waits for the first commit and gets the next number. A PostgreSQL host that runs
  `REPEATABLE READ` / `SERIALIZABLE` by default gets a serialization error (SQLSTATE `40001`) for the second writer
  instead. This is not new: 2.16 already updated the task row on every revision, member-only changes included, and
  that update failed the same way.
- MariaDB 11.6+ with `innodb_snapshot_isolation=ON`: a writer whose transaction read the task before another writer
  committed it gets error 1020 ("Record has changed since last read") on its update, the same class of error as
  PostgreSQL's `40001` above. The flush fails and nothing is saved; retry the request. 2.16 had the same behaviour
  for the same writes. MariaDB 11.4 (and earlier) defaults the option to OFF.
- MySQL / MariaDB (audit PG-I2): the increment is `SET revision = LAST_INSERT_ID(revision + 1)`, so after a task
  write `SELECT LAST_INSERT_ID()` (or `PDO::lastInsertId()`) on that connection returns the revision until the next
  insert with an auto-increment id. Code that reads the insert id must read it right after its own insert, as the
  driver documents. Behind ProxySQL, `LAST_INSERT_ID(expr)` disables multiplexing for that client session (ProxySQL
  keeps it on the same backend connection).
- A task another request deletes while this one writes it (audit PG-L1): the flush succeeds as in 2.16 (the UPDATE of
  a missing row changes nothing), the revision is not incremented and the object keeps the one it had, on every
  database.
- Column deletion (audit PG-L2): the policy is asked, and the tasks are moved, in the column's order (position, then
  id). Until 2.16 the order was the board collection's, which MySQL does not define: the first refusal reported and
  the order of the moved cards in the target column could change from one call to the next.

## To 2.16.0

Additive (Beacon spec 234). With an unchanged configuration every move is allowed as before, `/v2/team` still lists no
members and no search index is mapped; the Task API answers gain `revision` (and `ETag`) on tasks and `humans_only` on
statuses. One schema change for every host.

### Schema change for every host: humans-only columns and task revisions

Run `php bin/console doctrine:migrations:diff` and compare it with the statements below (replace the table names if you
use `table_prefix`); both columns have a default, so existing rows need nothing. Run the migration **before** the
deploy (audit PC-L4): both columns are mapped, so once the 2.16 code runs every query on tasks and columns selects them
and fails until they exist:

```sql
-- MySQL / MariaDB
ALTER TABLE task_board_columns ADD humans_only TINYINT(1) DEFAULT 0 NOT NULL;
ALTER TABLE task_board_tasks ADD revision INT DEFAULT 1 NOT NULL;
-- PostgreSQL / SQLite
ALTER TABLE task_board_columns ADD humans_only BOOLEAN DEFAULT false NOT NULL;
ALTER TABLE task_board_tasks ADD revision INT DEFAULT 1 NOT NULL;
```

The demo ships it as `demo/symfony8/migrations/Version20261113120000.php`.

**Optional, MySQL / MariaDB only (`search.fulltext: true`):** the FULLTEXT indexes of the text search. With the option
the bundle maps them (so `doctrine:migrations:diff` creates them and never drops them); on other platforms nothing is
mapped and the search uses `LIKE`:

```sql
CREATE FULLTEXT INDEX task_board_tasks_text_idx ON task_board_tasks (title, description);
-- with search.comments: true as well
CREATE FULLTEXT INDEX task_board_comments_text_idx ON task_board_task_comments (body);
```

Building a FULLTEXT index on a large table takes time (InnoDB rebuilds it online); create it before turning the option
on. Words shorter than the server's `innodb_ft_min_token_size` (3 by default; `search.min_token_length`) and words with
punctuation (`C-12`) are matched with `LIKE` either way.

### AI Flow features: what a host does

1. **Column transition policy.** Set `column_transition_policy` to a service implementing
   `Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface` (e.g. the bundled
   `Nowo\TaskBoardBundle\Transition\HumansOnlyColumnTransitionPolicy`, or your own that decorates it to add WIP limits
   or "blocked needs a reason"). The bundled one is strict: `api` and `mcp` may not enter a humans-only column by any
   operation, checklist ticks included (`humans_only_policy.allow_checklist: true` relaxes that). It is asked for **every** move, the board UI's included (channel `web`); return
   `ColumnTransitionDecision::refuse('WIP_LIMIT', $translatedMessage)` to refuse: the Task API answers 403 with that
   `ECODE` and message, the board shows the message. An in-process caller (MCP) builds its `TaskApiPrincipal` with
   `channel: 'mcp'`; the policy then sees `mcp`. Imports are not asked.
2. **Humans-only toggle.** Shown in the column dialogs when a policy is set (`board.column_humans_only_field: true|false`
   forces it). A board configuration copier uses `BoardColumnManager::setHumansOnly()`.
3. **Revisions.** Nothing to do. A client sends `If-Match: "<revision>"` (or `base_revision`) on `PUT /v2/task/{id}` to
   get 409 `TASK_409` instead of overwriting a newer write.
4. **Bulk update.** Listen to `TaskBoardEvents::API_BULK_WRITE` to count `$event->count` writes against a budget; each
   task also gets its usual `API_WRITE`.
5. **Members.** Set `api.hooks.members` to a `TaskApiMembersInterface` returning `TaskApiMember` rows (with
   `serviceAccount: true` for agents). The bundle asks it only for teams your workspace hook lists for the viewer and
   drops every e-mail but the viewer's own.
6. **Comment edit.** `PUT /v2/comment/{id}` works out of the box for the comment's author; set
   `api.hooks.comment_edit_policy` to widen or narrow it.
7. **Events.** `TASK_STATUS_CHANGED` follows every column change; its `toType` stays null until 2.17.

8. **Column administration and the *humans only* gate (audit PC-M1).** An `api` / `mcp` caller may not lift the gate
   through the column endpoints: changing a column's `humans_only`, deleting a humans-only column, adding a column
   while the last one is humans-only (a new column goes last and would become the completion column) or reordering so
   that a humans-only last column is no longer last answers 403 `STATUS_HUMANS_ONLY` (the same body as a refused
   `status`). People do it in the board UI; a host's own channel label (e.g. `cli`) is not refused. Deleting a column
   (UI or API) now asks your policy for every task it moves (operation `column_delete`, all or none); a refusal keeps
   the column and the board UI shows the policy's message. A policy that only cares about entering a column needs
   nothing.
9. **Tag changes (audit PC-L2).** Your policy is now also asked when the tags of a task that stays in its column change:
   operation `retag` (`ColumnTransitionVia::OP_RETAG`), `from` and `to` the same column, `tags` the new ones. A WIP
   rule keyed on tags should count the task's new tags there; any other rule allows `retag` (the bundled humans-only
   rule does). A refusal answers 403 with your code on `POST` / `DELETE /v2/task/{id}/tag/{name}`, `BULK_001` in a bulk
   update, and the board shows the message on the task form.
10. **Bulk refusals at write time (audit PC-L1).** A rule that reads the database (counting the tasks already in the
    column) may refuse an item only after the previous ones were written in the same transaction; the answer is still
    409 `BULK_001` with that item in `failures`, and nothing is kept.
11. **Revisions and writers without `If-Match` (audit PC-L4). Fixed in 2.17.0, see [To 2.17.0](#to-2170).** The revision is computed in PHP (`Task::bumpRevision()`)
    and written as a value. A writer that does not lock the row (the board UI, `PUT /v2/task/{id}` without `If-Match` or
    `base_revision`, a sync, a recurrence) and loaded the task before a locked write committed may save the same
    revision number for different content. The window is one request; clients that rely on FR-018 (parallel
    verifiers) send `If-Match` on **every** write so they always take the row lock.
12. **Tenant templates (audit PC-L3).** With the default `task_templates.permission`, a host whose
    `security.access_checker` implements `TenantAwareTaskBoardAccessCheckerInterface` now also decides through its
    `canListBoards($user, $tenantKey)` who manages a tenant's templates. With the bundled checkers (which ignore the
    tenant) a `security.manage_roles` holder still manages every tenant's templates: a multi-tenant host that builds
    its settings screen on `createForTenant($user, $tenantFromRequest)` sets its own `task_templates.permission` or a
    tenant-aware access checker.

Custom `TaskManagerInterface` implementations need nothing: the new `?ColumnTransitionVia $via` parameters are on
`TaskManager` only (the interface gains them in 3.0).

**A host that changes nothing** gets no new table, route, service or output either: task templates are opt-in.

### Task templates: what a host does

Beacon spec 234, FR-061.

1. `task_templates.enabled: true`. Optional `task_templates.permission`: a `Template\TaskTemplatePermissionInterface` service (`canManage(user, TaskTemplateScope)`, `canUse(user, TaskBoardSnapshot, TaskTemplateSnapshot)`). Without it, a board's templates are managed with the right to manage the board, a tenant's with `security.manage_roles`, and a template is used with the right to add tasks.
2. **Schema** (additive, only with the option): one table. Generate it with `doctrine:migrations:diff`, or by hand:

   ```sql
   -- PostgreSQL
   CREATE TABLE task_board_task_templates (id VARCHAR(36) NOT NULL, board_id VARCHAR(36) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, tenant_key VARCHAR(191) DEFAULT NULL, name VARCHAR(120) NOT NULL, body TEXT DEFAULT NULL, default_tags JSON NOT NULL, default_column_id VARCHAR(36) DEFAULT NULL, default_column_name VARCHAR(128) DEFAULT NULL, PRIMARY KEY(id));
   CREATE INDEX idx_task_board_task_templates_tenant ON task_board_task_templates (tenant_key);
   CREATE INDEX IDX_DA1B12A8E7EC5785 ON task_board_task_templates (board_id);
   ALTER TABLE task_board_task_templates ADD CONSTRAINT FK_DA1B12A8E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE;
   -- MySQL / MariaDB: DATETIME, LONGTEXT and JSON (see demo/symfony8/migrations/Version20261113130000.php); SQLite: DATETIME, CLOB.
   ```

   `default_column_name` is a tenant template's default column, by exact name (a board template keeps `default_column_id`). Since 2.15.1 the mapping listener gives `tenant_key` the same binary NO PAD collation as the boards' (`utf8mb4_0900_bin` on MySQL 8.0.17+, `utf8mb4_nopad_bin` on MariaDB, `utf8mb4_bin` on older MySQL), so `doctrine:migrations:diff` writes it into the `CREATE TABLE`; a host that writes the SQL by hand adds `COLLATE` to that column as it did for the boards' `tenant_key` (REQ-SEC-006). The bundle compares every key it reads back byte for byte anyway, so a folding collation never mixes two tenants' templates.
3. **Settings screen.** Build it on `TaskTemplateManager` (FR-062): it has no page of its own. See [USAGE "Task templates"](USAGE.md#task-templates-since-216).
4. **API / MCP.** With `api.enabled`, `GET {api.prefix}/v2/list/{id}/taskTemplate` and `template_id` on `POST …/list/{id}/task` ([API](API.md#task-templates-since-216)). In process: `TaskApiTemplateOperations::snapshots()`. A `column_transition_policy` applies to a template's default column as it does to an explicit `status`: with the bundled humans-only rule, a template pointing at such a column is refused for `api` / `mcp` callers.
5. **Presets.** `TaskTemplateManager::export()` and `replaceAll()` read and write a scope's templates as plain data (`TaskTemplateSnapshot::toArray()`, `TaskTemplateData::fromArray()`), for a configuration exporter.
6. **Assets.** The add-task dialog's controller gained the picker's `applyTemplate` action and the `open-on-connect` value: a host that builds its own copy of the bundle's assets rebuilds them; one that overrides `_add_task_modal.html.twig` adds the picker block (`taskTemplatePicker`) to offer templates.
## To 2.15.1

Patch (REQ-SEC-006, audit F5). Tenant keys, board slugs, import external ids and task-number scopes are now matched
byte for byte: `acme`, `Acme`, `acmé` and `acme ` are four different tenants. Before 2.15.1 a look-alike tenant's board
names could show in a tenant's board lists, and `TaskNumberLedger::purgeScope('acme')` also deleted `Acme`'s numbers.
PostgreSQL and SQLite hosts have nothing to migrate (their columns already compare exactly); MySQL and MariaDB hosts
change the collation of the key columns.

### Keys the bundle refuses

A tenant key, a column-set scope or a task-number scope with whitespace at an edge (NBSP included), a control or format
character (newline, ZWSP, BOM, bidi marks), invalid UTF-8 or more than 191 characters is refused with an
`InvalidArgumentException`: `new TaskBoardTenant()`, `TaskBoard::setTenantKey()`, `new ColumnSet()`,
`TaskBoardCreatorInterface::create()` and `TaskNumberLedger::purgeScope()`. Lookups with such a key find nothing, and
the default tenant resolver answers 404 for such a `{tenantSlug}`. A typed board slug that cannot be matched exactly is
replaced by the slug of the board's name. Rows that already hold such a key stay where they are and are only reached by
that exact key; the detection queries below list them.

### Schema change on MySQL / MariaDB: key columns compare byte for byte

`doctrine:migrations:diff` (or `doctrine:schema:update --dump-sql`) now shows the key columns with a binary NO PAD
collation: `utf8mb4_0900_bin` on MySQL 8.0.17+, `utf8mb4_nopad_bin` on MariaDB, `utf8mb4_bin` on older MySQL. Configure
the **full** server version (`server_version: '8.4.3'`, not `'8.0'` or `'8'`): without the patch number the bundle cannot
tell 8.0.17+ apart, keeps the PAD SPACE `utf8mb4_bin` and logs a warning when the mapping is loaded.

**1. Before the ALTER, look for look-alike keys.** On a `*_ci` collation (`utf8mb4_unicode_ci`, `utf8mb4_0900_ai_ci`,
`utf8mb4_general_ci`, ...) these keys are one value today; after the ALTER they are different keys. Group by the column
under its current collation and count the byte-distinct spellings (do not use `DISTINCT`, `LOWER` or `TRIM` alone:
they fold too). Replace `task_board` with your `table_prefix` for the boards table:

```sql
-- Tenants spelled more than one way (Acme / acme / acmé / "acme ").
SELECT MIN(tenant_key) AS tenant, COUNT(DISTINCT HEX(tenant_key)) AS spellings, GROUP_CONCAT(DISTINCT HEX(tenant_key)) AS hex
FROM task_board_boards WHERE tenant_key IS NOT NULL GROUP BY tenant_key HAVING COUNT(DISTINCT HEX(tenant_key)) > 1;

-- The same for the other key columns.
SELECT MIN(scope_key), COUNT(DISTINCT HEX(scope_key)) FROM task_board_number_counters GROUP BY scope_key HAVING COUNT(DISTINCT HEX(scope_key)) > 1;
SELECT MIN(scope_key), COUNT(DISTINCT HEX(scope_key)) FROM task_board_task_numbers GROUP BY scope_key HAVING COUNT(DISTINCT HEX(scope_key)) > 1;
SELECT MIN(scope_key), COUNT(DISTINCT HEX(scope_key)) FROM task_board_column_sets WHERE scope_key IS NOT NULL GROUP BY scope_key HAVING COUNT(DISTINCT HEX(scope_key)) > 1;
SELECT MIN(external_id), COUNT(DISTINCT HEX(external_id)) FROM task_board_task_links WHERE external_id IS NOT NULL GROUP BY import_source, external_id HAVING COUNT(DISTINCT CAST(external_id AS BINARY)) > 1;

-- Keys the bundle now refuses (edge whitespace, control characters, NBSP, zero-width and bidi characters, BOM,
-- ideographic space): reached only by that exact key. Run it for scope_key of the counters, task numbers and column
-- sets too.
SELECT id, HEX(tenant_key) FROM task_board_boards
WHERE CAST(tenant_key AS BINARY) <> CAST(TRIM(tenant_key) AS BINARY)
   OR HEX(tenant_key) REGEXP '^(..)*(0[0-9A-F]|1[0-9A-F]|7F|C2[89][0-9A-F]|C2A0|C2AD|E2808[B-F]|E280A[8-F]|E281A[0-9A-F]|EFBBBF|E38080)';
```

A tenant spelled two ways belongs, after the ALTER, to whichever host tenant has that exact key: rename the rows of the
spelling no tenant uses (`UPDATE task_board_boards SET tenant_key = 'acme' WHERE CAST(tenant_key AS BINARY) = CAST('Acme' AS BINARY)`)
before the ALTER if they were meant to be the same tenant. `task_board_number_counters` and `task_board_task_numbers`
hold the task-number scope (a tenant key, or a board id): fold their rows the same way, keeping the highest
`last_number`.

**2. Run the ALTER.** It is **required for safety** wherever a unique key or primary key holds a key column: until then
these keys still fold, and the bundle refuses (or skips) the look-alike's row instead of writing it:

- `task_board_boards` (unique `tenant_key, slug`): the board creator gives a look-alike tenant's board a suffixed slug.
  This needs the board repository to implement the optional `Repository\BoardSlugTakenInterface` (the bundle's own
  `DoctrineOrmTaskBoardRepository` does). A host with a custom board repository that does not implement it falls back to
  the now-exact `findBySlug()` / `findBySlugInTenant()`, which no longer sees the look-alike's row, so creating the
  board can still fail on the unique key until the ALTER is run.
- `task_board_number_counters` (primary key `scope_key`) and `task_board_task_numbers` (primary key `scope_key, number`):
  creating a task in `acme` while `Acme` has a counter is refused (409) instead of sharing `Acme`'s sequence.
- `task_board_sync_items` (unique `board_id, external_id`): a provider task whose id differs from an **already synced**
  one only by case, accents or trailing spaces is skipped and reported (`external_id_look_alike`). This covers the
  look-alike a page meets against the rows already in the table. It does **not** cover two ids that fold against each
  other **inside the same page** (the page brings `T1` and `t1` together, whether or not one of them is stored): the
  second write then hits the unique key and the run ends as `status: failed` with `errors: [{code: "internal"}]`, no
  `external_id_look_alike` warning. Run the ALTER and that case disappears too.
- `task_board_sync_directories` (unique `provider, scope_key, workspace_id`): a look-alike workspace's people
  directory is refused (`workspace_look_alike`).

MySQL 8.0.17+ (use `utf8mb4_nopad_bin` on MariaDB):

```sql
ALTER TABLE task_board_boards
    MODIFY tenant_key VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin DEFAULT NULL,
    MODIFY slug VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE task_board_number_counters MODIFY scope_key VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE task_board_task_numbers MODIFY scope_key VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE task_board_column_sets MODIFY scope_key VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin DEFAULT NULL;
ALTER TABLE task_board_task_links
    MODIFY external_id VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin DEFAULT NULL,
    MODIFY import_source VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin DEFAULT NULL;
-- With the sync tables mapped (sync.enabled):
ALTER TABLE task_board_sync_items MODIFY external_id VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
ALTER TABLE task_board_sync_directories
    MODIFY scope_key VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
    MODIFY workspace_id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL;
```

The repositories also keep only exact rows in PHP, so a database not yet altered never hands a look-alike's rows to a
tenant; the ALTER is what lets look-alike tenants live side by side.

### Sync actor resolver: the framework-free twin is autowirable

The default `ConnectionCreatorActorResolver` now implements `Sync\Hook\SyncActorProviderInterface` as well as the
deprecated `SyncActorResolverInterface`, and is registered as a public alias under `SyncActorProviderInterface`. A host
service that called the default resolver (e.g. a queued sync handler) moves to the twin without copying its logic:

```php
public function __construct(private SyncActorProviderInterface $actors) {}

// $board: a ValueObject\TaskBoardSnapshot (the twins' board value object; only its id is read here)
$actor = $this->actors->actorFor($board, $actorId);
```

The answer is the same as through the deprecated interface (named actor, else the user who linked the board; disabled
or refused users never act).

Which service the alias points at follows `sync.actor_resolver`: the configured service when its class implements
`SyncActorProviderInterface`, the bundle's default resolver otherwise (no `sync.actor_resolver`, a service implementing
only the deprecated interface, or a service whose class is built by a factory and so is not known before compilation).
So a host that configured a stricter resolver autowires its own, never the laxer default. The bundle itself keeps
asking the service `sync.actor_resolver` names, as before. Set the alias yourself if you need another service:

```yaml
services:
    Nowo\TaskBoardBundle\Sync\Hook\SyncActorProviderInterface: '@app.sync.actor_resolver'
```

## To 2.15.0

Additive (REQ-ARCH-001 / REQ-RUNTIME-002). Nothing to do: with an unchanged configuration and unchanged host services
2.15 behaves exactly as 2.14.1. No schema change with the defaults (only the opt-in `database.user_reference: id` changes the user columns).

### Framework-free host ports

Each host port typed with a bundle entity, the HTTP `Request` or an `UploadedFile` has a twin that takes bundle value
objects instead (the table is in the [CHANGELOG](CHANGELOG.md#unreleased)). The deprecated interfaces keep working until
**3.0**, where they are removed. To move a service:

1. Implement the twin instead of the deprecated interface. The method names stay; the entity parameters become
   snapshots (`ValueObject\TaskBoardSnapshot`, `TaskSnapshot`, `TaskCommentSnapshot`, `TaskChangeSnapshot`,
   `TaskSyncDirectorySnapshot`), the request a `Api\Value\TaskApiRequestContext` (`$request->credential` is the
   `Authorization` credential `TaskApiCredential::fromRequest()` read), the upload a `Api\Value\TaskApiUpload`.
   `TaskBoardTargetIdsInterface::targetIds()` returns board ids and `FirstBoardProvisioningInterface::provision()` the
   new board's id: the bundle loads the boards.
2. Keep the configuration key as it is (`api.hooks.authenticator`, `assignee_provider`, `sync.people.resolver`, ...).
   The bundle asks a service that implements only the twin through an internal gate; one that still implements the
   deprecated interface is asked through that one.
3. A service that implements neither stops the container build (`nowo_task_board: the service "…" of <key> must
   implement …`). Before 2.15 such a mistake surfaced at run time.

Events: read `getBoardId()` / `getTaskId()` / `getTenantKey()` and the `get*Snapshot()` accessors instead of the
entities; the entity getters and public entity properties are deprecated and removed in 3.0.

### Private entity manager (opt-in)

Up to 2.14 every TaskBoard write flushed `database.entity_manager` (your `default` manager unless configured): it also
wrote whatever your application had left pending there, and a failed TaskBoard write closed your manager. Turn on the
private manager (it becomes the only mode in 3.0; an explicit `false` is deprecated now):

```yaml
nowo_task_board:
    database:
        entity_manager: default          # the source: its connection, mapping, caches and listeners
        private_entity_manager: true
```

- The tables do not move and no migration is needed. The connection is shared: a transaction you open includes the
  TaskBoard rows written inside it (the bundle's own transactions and bulk statements become savepoints).
- Read and write TaskBoard rows through the bundle's services and repository interfaces. A TaskBoard entity you load
  through your own manager belongs to your manager: changing it and calling a TaskBoard service does not save it, and
  your `flush()` does not save TaskBoard rows you load through the bundle.
- Your security user (managed by your manager) can be passed to the bundle as before: before each flush the bundle
  replaces it on its rows by its own reference to the same id. User objects you read from TaskBoard rows (creator,
  author, member) belong to the private manager: look them up again in your manager before you write them.
- **Compare users by id, never by object identity (audit OC-L1).** With the private manager, a user object the bundle
  read from its rows (a creator, an author, a member) is the private manager's instance, while your security user is
  your manager's: `$user === $board->getCreator()` is always false. A host hook or listener that denies on such an
  identity check would never deny. Compare ids (`getId()`, the `*Id` getters of the events, `getSubjectId()`, the
  snapshots' `creatorId`), as the bundle itself does.
- The private manager is dropped at every request, Messenger message and console command boundary (REQ-RUNTIME-002);
  TaskBoard entities you keep across a boundary are detached.
- With doctrine/dbal 3 the rollback middleware is not available: after a rolled-back transaction the private manager is
  replaced at the next boundary instead of at once.

### DDD host: XML mapping and user references by id (opt-in)

Nothing changes unless you set these. For a host that keeps its mapping out of PHP attributes, or whose users are not a
Doctrine entity in the TaskBoard entity manager:

```yaml
nowo_task_board:
    user_class: App\Identity\User          # any class; no Doctrine mapping needed with user_reference: id
    user_directory: app.task_board_users    # a User\TaskBoardUserDirectoryInterface (find(string $id): ?object)
    database:
        mapping_type: xml                   # Resources/config/doctrine-xml instead of the attributes
        user_reference: id                  # the user's id in a string column instead of a relation
        private_entity_manager: true
```

- `mapping_type: xml` maps the same tables (no schema change). Keep DoctrineBundle's `auto_mapping` as it is: the XML
  files are outside `Resources/config/doctrine`.
- `user_reference: id` **changes the schema** of an existing database: each user column (`creator_id`, `user_id`,
  `author_id`, ...) becomes a `VARCHAR(128)` with no foreign key (binary NO PAD collation on MySQL 8 / MariaDB). Ids
  with whitespace at an edge, control or format characters or more than 128 characters are refused. Turn it on for a
  new installation, or migrate the columns yourself (the ids you have stay valid: an integer id becomes its decimal
  text). Without the foreign keys, deleting a user no longer removes their task and team memberships: call
  `TaskSyncPeopleReassigner::detachUser()` and `TaskTimeEntrySnapshotPurger::detachUser()` from your erasure flow, as the
  [DDD section of USAGE](USAGE.md#using-it-from-a-ddd--hexagonal-application) says.
- Your directory returns your user object for an id (a Symfony security user for the web pages); the bundle ignores an
  answer whose `getId()` differs from the asked id byte for byte. Set `assignee_provider` (a `TaskAssigneePolicyInterface`)
  so the member picker has users to offer.
- Templates you override that read a user's properties from a TaskBoard row (`member.user.displayName`) get a
  `TaskBoardUserRef` in this mode: pass it through `nowo_task_board_user(user)` first, as the bundle's partials do.

## To 2.14.1

From **2.14.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.14.1 (patch). **No schema change, no configuration change.**

- The request-memo boundary subscriber now tracks every console run, Messenger message and main request at
  `PHP_INT_MAX` (audit NM): a host `console.terminate` / `console.error` listener that throws or stops the propagation can
  no longer stop the memos from being cleared between requests. Edge case: a main request handled in-process inside
  another main request no longer clears the outer request's memos.
- A calendar day annotation provider that throws no longer fails the page: it renders without annotations and the
  failure is logged as a warning. If you relied on the exception reaching your error page, watch the log instead.
- The built `task-board.js` changes (a drag that snaps back onto its own dates writes nothing); hosts that copy the
  bundle's assets re-run `assets:install`.
- The calendar's assignee filter is sorted by label, then id.
- If a `TASK_ACCESS_CHECK` listener denies single tasks, apply the same rule in your annotation provider: the calendar
  query does not ask it per task ([USAGE](USAGE.md#calendar-working-days-holidays-and-leave-since-214)).

## To 2.14.0

From **2.13.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.14.0 (minor; Beacon spec 204). **No schema change, no configuration change, no output change** without
`calendar.day_annotation_provider`: the calendar markup is the 2.13 markup. The built `task-board.js` changes (the drag can
snap); hosts that copy the bundle's assets re-run `assets:install`.

To show working days, holidays and leave on the calendar, implement
`Nowo\TaskBoardBundle\Calendar\CalendarDayAnnotationProviderInterface` and set:

```yaml
nowo_task_board:
    calendar:
        enabled: true
        day_annotation_provider: App\Leave\TaskCalendarDays
        skip_non_working_days: true   # optional: a drop lands on the next working day
```

Return only labels the viewer may read, and never a medical or other special category reason: "Absent" is enough. A host
overriding `_calendar_grid`, `_calendar_chip`, `_calendar_row` or `_calendar_list` adds the new parts from the bundle's
templates (`_calendar_day_label.html.twig`, `_calendar_off_day.html.twig`) to see them.

## To 2.13.0

From **2.12.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.13.0 (minor; Beacon D-20261112-01). **No schema change, no configuration change, no output change** unless you
turn the new list on. Two new runtime requirements: `nowo-tech/controller-kit-bundle` `^2.3` (its CSV writer and download
headers; a static helper, no service of it is used, so registering its bundle is optional) and the `zlib` extension (the
XLSX export; part of every standard PHP build).

### Multi-board task list: what a host does

Off by default (`multi_board.enabled: false`: no route, no service). To offer "All tasks":

1. Implement `Nowo\TaskBoardBundle\MultiBoard\MultiBoardScopeProviderInterface`: for a `MultiBoardViewer` (the user
   id and the route variables of the page), return the boards that person may already read, as a `MultiBoardScope` of
   `MultiBoardScopeEntry(boardId, label, tenantSlug)`. Return `MultiBoardScope::none()` for anyone else. The bundle
   re-checks every board with `canViewBoard()` (and, with tenancy, the board's tenant for that user), so an entry the
   bundle's rules refuse is dropped. That is not every wrong entry: for a `security.manage_roles` holder, with
   `security.resource_scoping: false`, or with a listener that grants whole tenants, `canViewBoard()` grants every board,
   and the provider is the only filter. Return only boards the viewer may read.
2. Turn it on and point it at your provider:

   ```yaml
   nowo_task_board:
       multi_board:
           enabled: true
           scope_provider: App\Tasks\OrganisationBoardScope
           path: /organisations/{organisation}/tasks   # optional; {organisation} reaches the provider
   ```

3. Protect the path like the other manage routes (`access_control`). It is **not** copied under
   `tenancy.tenant_paths`; with tenancy, give each entry its `tenantSlug` so the task and board links go to the tenant
   copies.
4. Only if you override templates: the page is `web_ui.templates.tasks`.

No migration and no asset rebuild. `TaskBoardResourceAccessChecker::canViewBoard()` gains an optional third argument
(`bool $manageRoles = true`); existing callers are unchanged. A label-filtered export that stopped at
`multi_board.scan_max_rows` carries `X-Task-Board-Export-Partial: 1`.

## To 2.12.0

From **2.11.1**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.12.0 (minor; Beacon D-20261111-12). One nullable column; `nowo-tech/form-kit-bundle` now needs **^2.22** (the
`switch` option of the *Billable* switch). No asset rebuild.

### Schema change for every host: billable manual entries

`task_board_task_time_entries.billable` (nullable boolean, no default). Existing rows stay `NULL` ("not set"); nothing is
rewritten or dropped. Generate it with `doctrine:migrations:diff`, or apply (table prefix `task_board_`):

```sql
-- MySQL / MariaDB / PostgreSQL / SQLite
ALTER TABLE task_board_task_time_entries ADD billable BOOLEAN DEFAULT NULL;
-- rollback
ALTER TABLE task_board_task_time_entries DROP billable;
```

The demo ships it as `demo/symfony8/migrations/Version20261112120000.php`.

### Billable: what a host does

Nothing, unless you want a default or wrote the flag yourself:

- **Default for new manual entries.** With TimeTrackBundle >= 1.21 installed, TaskBoard asks TimeTrack's
  `TimeEntryBillableDefaultProviderInterface` (one provider for both bundles, with the task's TimeTrack scope). Without
  TimeTrack, or for a different answer, alias `Nowo\TaskBoardBundle\Service\TaskTimeBillableDefaultProviderInterface`
  (`defaultFor(object $user, string $taskId, ?string $boardId): ?bool`; null = no default) to your service.
- **Period lock.** With TimeTrackBundle >= 1.13 installed, a manual entry follows TimeTrack's timesheet lock (a locked or
  submitted period of its user refuses the change). Alias `Service\TaskTimePeriodLockInterface` for another source.
- **Changing the flag** goes through `Service\TaskTimeBillableService::change()` (public): its author or a board
  manager with the edit right on the task, never on a deleted user's entry or in a locked period; recorded in the
  task's history (`time_billable`) and dispatched as `TASK_TIME_BILLABLE_CHANGED`. If you wrote the column yourself
  (Beacon override D23), call it instead.
- **Reports** that counted manual entries with a project default can read the column now (`NULL` = not set).
- **Task API.** `billable` is accepted on `POST …/time_entries` and changed with `PUT …/time_entries/{timer_id}`
  (`api.hooks.time_entries` must implement `Api\Hook\TaskApiTimeEntryBillableInterface`; `ManualTaskApiTimeEntries`
  does). A time store of your own keeps working: without the interface the new route answers 403 `TIME_003`. Time is
  still never deleted through the API (403 `TIME_002`).
- `TaskTimeLogger::log()` gains a trailing `?bool $billable = null`; `TaskTimeLoggerInterface` is unchanged.
- Twig overrides of `manage/_task_time_section.html.twig` get `billableTimeEntryIds` and `timeEntryBillableForm`, and
  `timeEntryForm.billable`; an override that renders the form children in a loop shows the switch already.

## To 2.11.1

From **2.11.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.11.1 (patch). No schema change, no configuration change and no asset rebuild. Nothing to change.

- **Worker hosts without the services resetter.** The bundle now clears its own request memos at the request, Messenger
  and console boundaries (`TaskBoardRequestBoundarySubscriber`, registered by the bundle). It does not touch your
  entity manager: a host that removes or bypasses `services_resetter`, or runs `messenger:consume --no-reset`, must
  still clear its own entity managers at every boundary (see
  [FRANKENPHP-WORKER-AUDIT](FRANKENPHP-WORKER-AUDIT.md#usage-recommendations-in-worker-mode)).

## To 2.11.0

From **2.10.x**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.11.0 (minor). No schema change, no configuration change and no asset rebuild. Nothing to change.

- **New events.** `TASK_TIME_LOGGED`, `TASK_TIME_REMOVED`, `TASK_DEPENDENCY_ADDED`, `TASK_DEPENDENCY_REMOVED`, `TASK_LINK_ADDED`, `TASK_LINK_UPDATED`, `TASK_LINK_REMOVED` and `TASK_MEMBER_REMOVED`, with ids and scalars only (see [USAGE](USAGE.md#events-after-writes)). They follow the 2.10 rules: after the write is saved; inside `TaskEventDeferral::defer()`, a sync page or an import, after the commit, and not at all on a rollback or a dry run. A sync page or an import that adds dependencies now holds those events until its commit. Nothing listens to them by default. **They come from the board and API actions only:** a provider sync, the people sync, the import updater and the move to another board change members, links and dependencies without them, and erasing a task or a board dispatches only `TASK_ERASED` / `BOARD_*`; a projection built from them must also rebuild the task on `TASK_REMOTE_*` / `SYNC_*`, `TASK_BOARD_CHANGED` and `TASK_ERASED` (see [USAGE](USAGE.md#events-after-writes)). Outside a deferred write a listener of these new events that throws is logged as an error and the saved write succeeds (`TaskEventDeferral::dispatchSaved()`).
- **DDD hosts.** `Move\TaskMoverInterface` and `Service\TaskBoardEraserInterface` join the 2.10 ports (aliased to the classes, public). The mover's port checks no access: check what `TaskCopyController` checks before calling it. The eraser's port checks `canManageBoard()` and the cursor signature itself, like the class; a decorator or replacement must keep both. The bundle's own controllers and API keep calling the classes, so a decorator never changes their checks.

## To 2.10.1

From **2.10.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.10.1 (patch). No schema change, no configuration change and no asset rebuild (only a Twig template and PHP changed).

- **Calendar tests.** In list mode (and a week on a phone), each row's Reschedule button now has `data-testid="nowo-task-cal-reschedule"`, as on the month's chip: a test can use the same selector in every mode. A template override of `_calendar_row.html.twig` adds the attribute itself.
- **Listeners on a copy or a recurring occurrence (audit JY-I6).** A listener that throws on the events of a copy (Duplicate in the task panel, or `TaskCopier` called by the host) or of a recurring occurrence no longer turns the saved write into an error: the failure is logged as an error by the `logger` service and the other listeners still run. A host that relied on that exception to notice its listener's failure watches the log instead. `TaskEventDeferral::defer()` keeps rethrowing by default; pass `false` as its second argument for a write that has committed its own transaction.

## To 2.10.0

From **2.9.x**:

```bash
composer update nowo-tech/task-board-bundle
```

Specs 214 and 216 (requests of Symfony Beacon 1.144). Additive only: a host that changes nothing gets the same pages, except new `data-testid` attributes on the calendar and one hidden, empty paragraph in the edit-column dialog, and every Task API task body gains `number`.

### Schema change for every host: a comment's cause

`TaskComment::$cause` is mapped whatever the config says. Existing rows keep null.

```sql
-- MySQL / MariaDB
ALTER TABLE task_board_task_comments ADD cause VARCHAR(191) DEFAULT NULL;
-- PostgreSQL
ALTER TABLE task_board_task_comments ADD cause VARCHAR(191) DEFAULT NULL;
-- SQLite
ALTER TABLE task_board_task_comments ADD COLUMN cause VARCHAR(191) DEFAULT NULL;
```

### Schema change with the sync tables mapped: custom id index

With `sync.enabled` (or sync tables mapped by an earlier config), one index; the table keeps its name whatever `table_prefix` says.

```sql
-- MySQL / MariaDB, PostgreSQL and SQLite
CREATE INDEX idx_task_board_sync_items_board_custom ON task_board_sync_items (board_id, custom_id);
```

On a big MySQL table, `ALTER TABLE task_board_sync_items ADD INDEX idx_task_board_sync_items_board_custom (board_id, custom_id), ALGORITHM=INPLACE, LOCK=NONE;` builds it without blocking writes; on PostgreSQL, `CREATE INDEX CONCURRENTLY …` outside a transaction. Doctrine's schema validation then reports nothing.

### Beacon hooks: what a host does

1. **A comment written by a rule.** Run the write inside `TaskChangeContext::run('rule:42', fn () => …)` (as for history rows since 2.3.0); `TaskCommentManager::add()` keeps the cause. To show it, set `comments.cause_labeler` to a service implementing `Nowo\TaskBoardBundle\Comment\TaskCommentCauseLabelerInterface` (`label(string $cause, TaskComment $comment): ?string`, plain text, escaped). One class may implement it and `TaskChangeCauseLabelerInterface` and be set in both keys. A host that overrides `manage/_task_comment.html.twig` prints `nowo_task_board_comment_cause(comment)` itself.
2. **Warnings before deleting a column.** Listen to `TaskBoardEvents::COLUMN_DELETE_CHECK`:

   ```php
   #[AsEventListener(event: TaskBoardEvents::COLUMN_DELETE_CHECK)]
   public function __invoke(ColumnDeleteCheckEvent $event): void
   {
       foreach ($this->rules->countByColumn($event->boardId, $event->columnIds) as $columnId => $count) {
           $event->addWarning($columnId, $this->translator->trans('automation.column_used', ['%count%' => $count]));
       }
   }
   ```

   It runs once per board page, only for a person who may manage the columns of a board with more than one column; answer with one query for all `columnIds`. The lines are plain text, shown escaped in the dialog and added to the confirmation. A host that overrides `manage/_board_column.html.twig` or `manage/_edit_column_modal.html.twig` keeps `data-column-delete-warning` on the pencil (from `columnDeleteWarnings[column.id]`) and the `deleteWarning` target; a host that renders the board page from its own controller passes `columnDeleteWarnings` (else none is shown). The rebuilt `task-board.js` is needed for the dialog to show them.
3. **New events.** `TASK_ARCHIVED`, `TASK_RESTORED`, `TASK_COMMENT_DELETED`, `COLUMN_CREATED`, `COLUMN_UPDATED`, `COLUMN_DELETED`, `COLUMNS_REORDERED`, with ids and scalars only (see [USAGE](USAGE.md#events-after-writes)). They are dispatched after the write is saved; inside `TaskEventDeferral::defer()`, a sync page or an import, after the commit (and not at all on a rollback or a dry run). A provider sync's archive and restore keep dispatching `TASK_REMOTE_ARCHIVED` / `TASK_REMOTE_RESTORED`, not the new ones. `TASK_COMMENT` keeps its two actions. A host calling `BoardColumnManager` or `TaskCommentManager::delete()` itself passes the acting user as the new last argument, or its events carry `actorId: null`.
4. **Task API numbers.** Strict clients must accept `number` in task bodies. To look a task up by number: `GET /v2/task/123?custom_task_ids=true&space_id=…` (with `task_numbers.scope: tenant`) or `&list_id=…` (any scope). Without either it answers 400 `INPUT_002`; a space whose numbers are per list (scope `board`, or a space without a tenant) answers 400 too.
5. **DDD hosts.** Every task and board event has scalar getters (`getTaskId()`, `getBoardId()`, `getTenantKey()`, `getActorId()`, …) beside the entity getters, and the command services have ports (`Service\TaskManagerInterface`, `TaskBoardCreatorInterface`, `TaskBoardEditorInterface`, `TaskCommentManagerInterface`, `TaskTimeLoggerInterface`, `BoardColumnManagerInterface`). Nothing to change; type-hint the interfaces where you want a seam. A class of yours that implements one must follow it when a later minor adds a method (as with any port). `BOARD_LIST_RESULT`, `TASK_LIST_QUERY`, `TASK_LIST_RESULT`, `TASK_READ_ONLY_RESOLVE` and `MEMBER_LIST_QUERY` are deprecated: they were never dispatched, so a listener on them can go.
6. **Calendar tests.** Use the new `data-testid`s instead of classes: `nowo-task-cal-chip`, `nowo-task-cal-reschedule`, `nowo-task-cal-reschedule-dialog`, `nowo-task-cal-add`, `nowo-task-cal-add-dialog`.

## To 2.9.1

From **2.9.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target 2.9.1 (patch), from 2.9.0: `composer update nowo-tech/task-board-bundle`, then rebuild or re-copy the bundle's assets (`assets:install`) so `task-board.js` is current. No schema change and no configuration change.

- **Legacy column icons (JM-I7).** A column whose stored icon is no longer storable (neither one emoji nor an icon id: a direct database write, a pre-2.9.0 `board.default_columns` value such as `fa fa-bug`, an icon with tag text stored before 2.9.0) is now really **dropped on the next edit** of that column: the edit dialog opens it as "No icon" (grid and host widget), and a rename that posts the old value back (a page loaded before the upgrade) is accepted and stores no icon. 2.9.0 refused such a rename with the icon flash. The edit button of such a column only gains `data-column-icon-storable="0"`; every other column's markup is unchanged.
- **Bare names next to offered icons (JM-I8).** A column whose icon is a bare name (`bug`, from a config written before 2.9.0) while `board.column_icons` offers an icon with the same label (`tabler:bug`) can now pick that offered icon. A host that read the edit form's choice labels gets `current: <icon>` for the column's own icon.

## To 2.9.0

No schema change (`task_board_columns.icon` is already `VARCHAR(64)`). **A host that changes nothing keeps the 2.8.1 pages byte for byte** (the Tabler grid, the icons it stores and their markup) except for the Gantt legend's dependency key and, with `icon_set: bootstrap-icons`, the icon names below.

- **Emoji column icons.** Set `board.column_icon_form_type: Nowo\UiKitBundle\Form\EmojiPickerType` (and options under `board.column_icon_form_options`, e.g. `{max_bytes: 16}`) to replace the grid with the emoji picker. The bundle checks the value whatever the widget: one emoji of at most 16 bytes, or one of the `board.column_icons` / `board.default_columns` ids; a refused icon is not saved and the board shows the flash `task_board.flash.column_icon_invalid`. With a text widget, a column that has a Tabler icon opens the edit dialog with an empty icon field (the picker would refuse `tabler:…`), so saving the dialog without picking an emoji **removes** that Tabler icon.
- **Emoji icons with the default grid (JM-L1).** A host that keeps the grid (no `column_icon_form_type`) and gets emojis through `board.default_columns`, the fill command or the API keeps them on an edit: the dialog shows the current emoji as the selected choice of the grid, and an edit that does not post `icon` keeps the stored value. The grid offers no other emoji; for that, set `column_icon_form_type`.
- **Tag characters (JM-I3).** Board and column icons with Unicode tag characters outside a subdivision flag (e.g. `✅` + hidden tags) are refused from now on; values stored before keep showing (escaped) and are dropped on the next edit of that icon.
- **Default columns with emojis.** `board.default_columns[].icon` accepts an emoji. It is now validated: one emoji, `<set>:<name>`, or a bare lowercase name (accepted for configs written before 2.9.0); anything else (text, markup, uppercase) fails the container build. Fix such a value or remove it.
- **Existing boards.** New boards get the configured emojis; for existing ones run `bin/console nowo:task-board:apply-default-column-icons --dry-run`, check the table, then without `--dry-run` (per tenant with `--tenant=KEY`, one board with `--board=ID`; an empty `--tenant` is an error, and an archived board needs `--include-archived`). It only fills columns with no icon whose name is exactly a `default_columns` name.
- **API clients.** Every status object gains `icon` (string or null). A strict client that rejects unknown fields must accept it.
- **Gantt legend markup (JI-L3).** The first legend item starts with `<span class="nowo-task-gantt__legend-dependency" aria-hidden="true"></span>` instead of the bundle's `span.nowo-task-icon` with `line-dashed`. A host on `ux_icon` no longer needs to import `tabler:line-dashed`. The swatch colour follows `--nowo-task-gantt-link` (default `#6366f1`, the dependency lines' colour). It is 0.65rem wide like the other keys, where 2.8.1 had an empty icon: on a phone the legend still wraps in at most two rows with nothing cut (en, es, de at 390, 360 and 320 px, Chromium and WebKit), but English at 390 px in WebKit now takes two rows instead of one.
- **`icon_set: bootstrap-icons` (JI-L3).** The bundle's icons now print Bootstrap Icons names where Tabler's do not exist there (`Support\IconNames::BOOTSTRAP`). A host CSS rule or test that targeted the old, non-existent class (e.g. `.bi-device-floppy`) must use the new one (`.bi-floppy`). Other icon sets are unchanged.
- **Stored values.** A column icon that is neither an emoji nor an icon id (possible only through direct database writes) is dropped on the next update of that column.

## To 2.8.1

No schema change and no configuration change. **Dependency:** `nowo-tech/ui-kit-bundle` `^2.42.1` (was `^2.37`); `composer update nowo-tech/task-board-bundle nowo-tech/ui-kit-bundle`. **Default markup:** the Gantt scale `<nav>` and the Calendar mode `<nav>` now carry `nowo-task-gantt__scales` / `nowo-task-cal__modes` in their (single) `class` attribute; a host rule on those classes starts to apply. They are named `aria-label="Scale"` and `aria-label="Calendar mode"` (translated) instead of UiKit's default "Sections"; a host test that found them by "Sections" uses the new names. **Phones only (≤ 640px):** the Gantt legend (`.nowo-task-gantt__legend`) wraps to at most two compact rows instead of scrolling one row behind a hidden scrollbar (audit JD-L4); its `overflow-x: auto`, `scrollbar-width: none` and `::-webkit-scrollbar { display: none }` rules are removed. A host that added its own fade, scrollbar or `tabindex`/`role="region"` to the 2.8.0 scroller can drop that. A host that wants the single scrolling row back restores those rules in its own `@media (max-width: 640px)` rule, loaded after the bundle's stylesheet, and then also makes the list keyboard-reachable and labelled.

## To 2.8.0

No schema change, no configuration change and no markup change. **Phones only (≤ 640px):** `task-board.css` ends with a phone block for the host mobile UX audit items MUX-70, MUX-73 and MUX-74. Desktop and tablet widths keep the 2.7.0 sizes.

- **Gantt.** `--gantt-label-width` is `6rem` on a phone (was `10rem`); the legend (`.nowo-task-gantt__legend`) stays on one row and scrolls sideways (since 2.8.1 it wraps to at most two rows instead, see above). A host that narrowed the title column or folded the legend with its own CSS can drop that; a host that wants another phone width sets `--gantt-label-width` on `.nowo-task-gantt` inside its own `@media (max-width: 640px)` rule, loaded after the bundle's stylesheet.
- **Subtasks.** In `.nowo-task-subtree`, a nested group (`[role="group"]`) indents by `0.75rem`, nested `.nowo-task-subtree__item` rows inside `.nowo-task-detail__subtask-list` have no side padding and first-level rows `0.75rem`; UiKit's `.nowo-ui-tree__spacer` is hidden on the first level when no first-level subtask has a fold toggle. A host rule that reduced the subtask indent on phones can be deleted.
- **Meta texts.** `.nowo-task-board__column-count`, `.nowo-task-column__empty`, `.nowo-task-avatar--more`, `.nowo-task-detail__status-badge`, `.nowo-task-gantt__month-label` and `.nowo-task-gantt__weekday` are `0.75rem` on a phone. A host floor for these (e.g. a `--font-size-min` rule, MUX-161) is no longer needed for them.

## To 2.7.0

No schema change and no configuration change. **Default markup:** in `manage/_board_create_form.html.twig` (in-dialog action row) and `manage/_board_create_actions.html.twig`, *Back* starts with the `arrow-left` icon and gains `data-testid="nowo-task-board-create-back"`, and *Cancel* starts with the `x` icon (both inside the bundle's `span.nowo-task-icon`, like Create's `plus`). A test that read the exact button text still reads it; a host that hid the missing icons with CSS or copied the partials for them can drop that.

- **Host copy of the New board form (TB-15b).** A host that copied `_board_create_form` only to rename the step testids or add classes can include the bundle's partial with `step_testid_prefix` (e.g. `tasks-board-create` gives `tasks-board-create-scopes` / `-next` / `-details` / `-advanced` / `-back`) and `form_class`, then delete its copy. Same for a host `_board_create_actions`: `step_testid_prefix` or `back_testid`, and `back_icon` / `cancel_icon` / `create_icon` (a Tabler name, or `false`) when its icons differ.

## To 2.6.0

No schema change. **A host that changes nothing keeps today's behaviour.** The task panel root gains `data-nowo-task-can-edit`; the board markup changes only with `board.toolbar: false`.

- **Single board per tenant kind (TB-18).** Set `open_single_board` on a `tenancy.tenant_paths` entry to open the only board of that path's tenants (or not), whatever the global `tenancy.open_single_board` says. A host listener that redirected one kind of tenant index to its only board (Beacon's `ProjectBoardIndex`) can be replaced by `open_single_board: true` on that path plus `tenancy.first_board_provisioner` for the first board, and deleted. The setting follows the tenant path whose index route matched, not the tenant kind: keep slug requirements disjoint between paths (audit IT-I1). `open_single_board: false` on a path does not stop `tenancy.first_board_provisioner` from creating a first board there (IT-I2).
- **May the viewer edit? (TB-19).** Read `[data-nowo-task-panel]`'s `data-nowo-task-can-edit` (`"true"` / `"false"`) instead of looking for `button[form="nowo-task-edit-form"]` in the toolbar; it is there with `task_panel.toolbar: false` too. It reflects the server's decision for display only; every write is still checked on its route. A host CSS rule that hid `.nowo-task-detail__toolbar` can then become `task_panel.toolbar: false`.

## To 2.5.0

No schema change. **A host that changes nothing keeps today's output**, except the People page of a linked board (`connection_people.html.twig`): its filter is UiKit's secondary `tabs` partial and the initials UiKit's `avatar` partial, without Bootstrap classes. A host that restyled `.nav-pills` / `.avatar` there can drop that CSS.

- **A moved task's old address redirects.** `GET` of the task page whose task now belongs to another tenant answers 302 to its page there when `canViewTask()` holds (as the `#number` alias). A host listener that turned that 404 into a redirect (Beacon's `MovedTaskUrlRedirect`) can be deleted.
- **New board form outside a tenant.** Include `@NowoTaskBoardBundle/manage/_board_create_form.html.twig` with `action`, `form_id`, `testid` and `with_actions: false`, and `@NowoTaskBoardBundle/manage/_board_create_actions.html.twig` with the same `form` / `form_id` in the dialog footer (`close_attribute` names your dialog's close attribute; `no_cancel: true` when the dialog has its own close). Host copies of the form can be deleted.
- **Connection strip.** `sync.badge.style: strip` replaces a host `templates.connection_badge` that drew a notice with a progress bar. Remove the template override (the strip is drawn by the bundle's default partial).
- **Navigation hooks.** Prefer `[data-nowo-task-nav="subtasks"]`, `[data-nowo-task-nav-position]`, `[data-nowo-task-nav-context="panel"]` and `[data-nowo-task-edit-form]` over the classes and the id; both keep working.
- **Help link URL from the host.** `import.help_link.url_resolver: <service id>` (an `ImportHelpLinkUrlResolverInterface`).

**Column management (TB-13).** **A host whose `BOARD_ACCESS_CHECK` listeners ignore the action keeps today's behaviour**: whoever may edit a board manages its columns, as before.

**Before upgrading, check listeners that deny actions they do not know** (audit IM-I1). A listener such as `match ($event->getAction()) { …known actions…, default => deny }` (Beacon's `ProjectTaskBoardAccess` on organisation boards) now denies `manage_columns` to everyone, and the deny sticks: columns lock for every user, board managers included. Map `BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS` to your column permission in that listener before you deploy 2.5.0, and only then remove any guard of your own.

**Column management decision (TB-13).** `BOARD_ACCESS_CHECK` is now also dispatched with `BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS` (`manage_columns`), after the edit decision holds. `deny()` refuses column management even to an editor; the deny sticks (a later `grant()` from a lower-priority listener does not lift it). `markReadOnly()` on that event refuses it too (audit IM-I2). It applies to:

- the routes `column_create`, `column_update`, `column_reorder`, `column_delete`, `column_set_create`, `column_set_apply`, `column_set_delete` (403);
- the Task API's `POST|PUT|DELETE /v2/list/{id}/status…` paths (403 `ACCESS_002`);
- a file import with *Create missing columns* (the status is reported as a warning; its tasks go where a status without a column goes);
- a provider sync acting for its actor (`__create` entries of the status map, missing status columns, `unmatchedColumns: delete`). `TaskBoardSyncService::updateStatusColumnMap()` takes an optional `$actor`: **without one it no longer creates `__create` columns** (fail closed, audit IM-L1; a warning is logged and the status stays unresolved). Pass the person who changes the map.

The board page receives `canManageColumns`; with it false the column controls are not rendered (*Add column*, the pencil, the grip and drag handle, the reorder hint, the column-set buttons and dialogs). A host template overriding `manage/board.html.twig` or `_board_column.html.twig` should test `canManageColumns ?? true` the same way.

**Check your `BOARD_ACCESS_CHECK` listeners.** A listener that ignores the action answers `manage_columns` as it answers the view: a `deny()` for the view now also denies columns (no change: the board was not editable anyway), and a blanket `grant()` changes nothing (the default is already granted). To narrow column management to a permission:

```php
#[AsEventListener(event: TaskBoardEvents::BOARD_ACCESS_CHECK)]
public function onBoardAccess(BoardAccessCheckEvent $event): void
{
    if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS && !$this->mayManageColumns($event->getSubject(), $event->getBoard())) {
        $event->deny();
    }
}
```

A host guard that refused the column routes itself and a CSS class that hid the controls (Beacon's `OrganizationColumnGuard` and `.tasks-columns-locked`) can be deleted.

## To 2.4.0

No schema or configuration change. **A host that changes nothing keeps today's behaviour exactly**: logging time on a task through the Task API still needs the edit right, and every audit event reports the `api` channel.

Spec 213 (Beacon decision D-20261108-13): `POST /v2/team/{team_id}/time_entries` with a `tid` now asks `TaskBoardResourceAccessChecker::canTrackTime()`, which dispatches `TASK_ACCESS_CHECK` with `TaskAccessCheckEvent::ACTION_TRACK_TIME` (`track_time`):

- `grant()`: the person may log time on the task without the edit right (for example a project member who may use the timer);
- `deny()`: refused (403 `ACCESS_002`) even to an editor. For `track_time` the deny sticks: a `grant()` from a listener that runs later (lower priority) does not clear it;
- no answer, or `grant()` with `markReadOnly()`: the edit right decides, as before.

The person must still see the task, and the token's level still applies (*My tasks*: its own tasks only; *Read*: refused). Deleting time stays refused.

**MCP channel (spec 219).** `TaskApiPrincipal` takes an optional trailing `channel` argument: `TaskApiPrincipal::CHANNEL_API` (default) or `CHANNEL_MCP`. An authenticator that builds principals as before reports `api`; one serving an in-process MCP caller passes `channel: TaskApiPrincipal::CHANNEL_MCP`, and the `API_WRITE` audit listener reads `$event->channel`. Nothing else changes; access is decided exactly as for `api`. The channel must match `[a-z][a-z0-9_]{0,31}` (else `InvalidArgumentException`). Derive `mcp` from the call path (your in-process MCP server), never from a header, claim or body field the client sends.

**Check your `TASK_ACCESS_CHECK` listeners.** The event is now dispatched a second time for a time log, with `getAction()` returning `track_time`. A listener that ignores the action gives the same answer for both and keeps the old result. A listener that should answer only for viewing must return early when `$event->getAction() !== TaskAccessCheckEvent::ACTION_VIEW`. To let time trackers log time:

```php
#[AsEventListener(event: TaskBoardEvents::TASK_ACCESS_CHECK)]
public function onTaskAccess(TaskAccessCheckEvent $event): void
{
    if ($event->getAction() === TaskAccessCheckEvent::ACTION_TRACK_TIME && $this->mayTrackTime($event->getSubject(), $event->getTask())) {
        $event->grant();
    }
}
```

Two things to know when you write that listener:

- **A `track_time` grant ignores a read-only board**, as any explicit task grant does: a `BOARD_ACCESS_CHECK` `markReadOnly()` (a frozen or closed project) does not stop it. If time must not be logged on such boards, check that in `mayTrackTime()`.
- **A read-only mark from any listener cancels the grant.** `markReadOnly()` cannot be undone, and a `track_time` grant marked read-only falls back to the edit right. A listener that marks tasks read-only (for example "guests are read-only") without looking at the action does so for `track_time` too; make it return early on `TaskAccessCheckEvent::ACTION_TRACK_TIME` if your grant should apply.

## To 2.3.1

No schema or configuration change. A move that hits a lock conflict now always ends as "changed since" (`stale`), never a 500: PostgreSQL's `lock_timeout` (SQLSTATE `55P03`) and a MySQL deadlock raised during the flush are mapped too. A move that fails after it started to change the entities closes the entity manager, so a `flush()` later in the same request (a host listener on the error, for example) throws `EntityManagerClosed` instead of writing part of the move; see "Locks" in [To 2.3.0](#to-230). A host that calls `TaskMover::move()` inside its own transaction gets the driver's lock error (not `stale`): the move rolls back only its own levels and never closes the connection, and the host decides about its transaction (after a MySQL deadlock the server has already rolled it back, so roll it back and retry the whole unit of work). If your own `rollBack()` then fails too (MySQL 1305: the server already ended the transaction), close the connection before reusing it, so a kept-alive worker does not carry a wrong nesting level into the next request.

## To 2.3.0

**A host that changes nothing** gets no new route, panel action or table, and its pages do not change. `TaskCopier`, `TaskMovePlanner` and `TaskMover` are services it may call; `TaskBoardQuotaCheckEvent::ACTION_TASK_MOVE` (`task_move`) is a new action a quota listener that only knows the others lets through.

### Schema change for every host: the cause of a history row

Spec 216 (FR-013) adds a nullable column; existing rows keep null and the pages do not change.

```sql
-- PostgreSQL
ALTER TABLE task_board_task_change_history ADD cause VARCHAR(191) DEFAULT NULL;
-- MySQL / MariaDB
ALTER TABLE task_board_task_change_history ADD cause VARCHAR(191) DEFAULT NULL;
-- SQLite
ALTER TABLE task_board_task_change_history ADD COLUMN cause VARCHAR(191) DEFAULT NULL;
```

To use it: wrap a write in `TaskChangeContext::run('rule:42', fn () => …)`; in a listener of an event dispatched inside, `current()` says why. Set `history.cause_labeler` to show it in the task's history. `TaskUpdatedEvent::getPreviousValue()` and `getAddedTags()` give the old values; `TaskManager::addTag()` adds one tag.

### Move and duplicate: what a host does

1. `move.enabled: true`. Optional `move.max_subtasks` (200) and `move.targets` (a `TaskBoardTargetsInterface`; the default offers the active boards of the task's tenant the user may edit). Narrow the targets to what your plans allow, e.g. boards of the same payer.
2. **Plan limits.** The routes are POST `task_move_board` and `task_duplicate` (and their tenant copies). A duplicate asks `QUOTA_CHECK` `task_create` with the count of tasks it creates; a move asks `task_move` with the count of open tasks that arrive. A host that limits by route adds the duplicate route; a host that calls `TaskCopier` from a worker asks its own limits first, since the event may have no listener there.
3. **Tracked time.** Listen to `TaskBoardEvents::TASK_BOARD_CHANGED`: `TaskBoardChangedEvent::$taskIds` lists every moved task. Update what you keep per task: TimeTrack's `board_id_snapshot` on `TimeEntry` and `ActiveTimer` (see TimeTrack), files bound to the board, audit rows. The bundle's manual entries are already updated, and no row is ever deleted.
4. **Strings and icons.** `task_board.copy.*` in the bundle's 7 locales. A host on `ux_icon` imports `tabler:arrows-move` and `tabler:copy`.
5. **Synced tasks.** A moved synced task is detached for good: its `TaskSyncItem` becomes a tombstone (`task` null) that remembers the task in the new column `detached_task_id`, so the panel still shows its provider data (`remote_meta`, `custom_id`) read-only and the people tools still erase it there. Imported field values stay on the task, hidden on the target board: the panel, the list search and the Task API show only the fields of a task's own board (same response shape, fewer values). Nothing is deleted, and the source board's erasure still reaches them (owner, decision 4). With the sync tables mapped (sync on, or mapped by an earlier config), add the column:

   ```sql
   -- PostgreSQL and MySQL
   ALTER TABLE task_board_sync_items ADD detached_task_id VARCHAR(36) DEFAULT NULL;
   CREATE INDEX idx_task_board_sync_items_detached ON task_board_sync_items (detached_task_id);
   ALTER TABLE task_board_sync_items ADD CONSTRAINT FK_3BD8DF5A4F92A733 FOREIGN KEY (detached_task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL;
   -- The foreign key's name is the one Doctrine generates, so schema validation reports no rename.
   -- SQLite: ALTER TABLE task_board_sync_items ADD COLUMN detached_task_id VARCHAR(36) DEFAULT NULL REFERENCES task_board_tasks (id) ON DELETE SET NULL;
   ```

6. **Locks.** A move locks every task row of the tree (`SELECT … FOR UPDATE`) for its transaction; a lock conflict is answered as "changed since" (`stale`) and nothing is written: a deadlock, a lock-wait timeout (MySQL `innodb_lock_wait_timeout`), PostgreSQL's `lock_timeout` (SQLSTATE `55P03`, since 2.3.1; before, a 500) and a MySQL deadlock raised during the flush (since 2.3.1; before, a 500). PostgreSQL has no `lock_timeout` by default, so a move waits for a concurrent write of its tree to end; you may set one (for example `SET lock_timeout = '5s'`). A failure before the move changes anything in memory leaves the entity manager open (the page shows the new preview); a failure after it started (since 2.3.1, any failure) closes it, as Doctrine does when a flush fails: do not `flush()` the same entity manager after a refused or failed move in that request (Symfony gives the next request a new one). The sync's "Fields" document of a moved task is hidden on the target board, like its field values, and erased with the source board, except a document written before 1.28 and never synced since, which is not marked as the sync's and stays visible (audit IC-I8r). With sync off and a sync table without `detached_task_id`, add the column (item 5) so the source board's erasure still finds a moved task's document.
7. **Access on the subtree (audit IC-L1).** A move needs `canEditTask()` on every task that moves; a refusal names a task the user can see and does not name one they cannot. A duplicate leaves out the subtasks the user cannot view, and its preview counts them. A host's `move.targets` answer is narrowed to active boards passing `canEditBoard()`; the tenant is not checked, since spec 217 lets a host offer boards of other tenants.

### Recurring tasks: what a host does

1. `recurrence.enabled: true` (optional `recurrence.max_subtasks`, 200). A host on `ux_icon` imports `tabler:repeat`.
2. **Schema**, only with the option: two tables. Generate them with `doctrine:migrations:diff`, or by hand:

   ```sql
   -- PostgreSQL
   CREATE TABLE task_board_task_recurrences (id VARCHAR(36) NOT NULL, board_id VARCHAR(36) NOT NULL, latest_task_id VARCHAR(36) DEFAULT NULL, author_id INT DEFAULT NULL, start_column_id VARCHAR(36) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, status VARCHAR(16) NOT NULL, reason VARCHAR(32) DEFAULT NULL, next_date DATE DEFAULT NULL, skipped_dates JSON NOT NULL, skip_next BOOLEAN DEFAULT false NOT NULL, occurrences INT NOT NULL, author_name VARCHAR(180) DEFAULT NULL, mode VARCHAR(16) NOT NULL, unit VARCHAR(8) NOT NULL, interval_count INT NOT NULL, anchor_date DATE NOT NULL, weekdays JSON NOT NULL, month_day SMALLINT DEFAULT NULL, end_date DATE DEFAULT NULL, end_count INT DEFAULT NULL, next_on_completion BOOLEAN DEFAULT false NOT NULL, lead_days SMALLINT NOT NULL, copy_subtasks BOOLEAN DEFAULT true NOT NULL, copy_members BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY(id));
   CREATE INDEX idx_task_board_task_recurrences_due ON task_board_task_recurrences (status, next_date);
   CREATE INDEX idx_task_board_task_recurrences_latest ON task_board_task_recurrences (latest_task_id);
   CREATE TABLE task_board_task_occurrences (id VARCHAR(36) NOT NULL, recurrence_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, occurrence_key VARCHAR(64) NOT NULL, missed BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY(id));
   CREATE UNIQUE INDEX uniq_task_board_task_occurrences_key ON task_board_task_occurrences (recurrence_id, occurrence_key);
   CREATE INDEX idx_task_board_task_occurrences_task ON task_board_task_occurrences (task_id);
   -- Foreign keys: board_id → boards ON DELETE CASCADE; latest_task_id, task_id → tasks ON DELETE SET NULL; author_id → users ON DELETE SET NULL;
   -- start_column_id → columns ON DELETE SET NULL; recurrence_id → task_board_task_recurrences ON DELETE CASCADE.
   ```

   MySQL: the same columns with `DATETIME`, `TINYINT(1)` and `JSON`; SQLite: `DATETIME`, `BOOLEAN` and `CLOB`. `author_id` has the type of your user's id.
3. **Schedule** (the bundle has none): every few minutes, for each of `TaskRecurrenceManager::dueSeries()`, check the plan and the author's access, then `createOccurrence($series, $manager->dueKey($series))` in a worker; on `TASK_COMPLETED`, `completionKey($task)` gives the series and key of an after-completion occurrence. Both are idempotent. On a plan refusal call `block($series)`; an author without access, `pause($series, TaskRecurrence::REASON_AUTHOR)`. `createOccurrence()` asks `QUOTA_CHECK` `task_create` once, before its transaction, as any new task does, and throws `TaskCopyRefusedException` before writing, with the entity manager still open. The events of the new tasks are dispatched after the commit. Pass only keys from `dueKey()` and `completionKey()`.
4. **Erasure:** call `forgetAuthor($user)` from your account erasure: their series pause and forget their name.
5. **History label:** the created row of an occurrence has the context `recurring`.

## To 2.2.1

Not released yet. Audit IB (2026-11-08): Pass (good) / Low at `0d4f804` (Appendix IB; audited at `4539b80`, IB-L1 fixed in `0d4f804`).

```bash
composer update nowo-tech/task-board-bundle
```

**Behaviour change: a column change through the task's edit form is a move.** Nothing to configure. `TaskManager::update()` (the edit form's save) now does what `moveToColumn()` does when the column changes:

- With a host limit (`sync.limit_checker`), moving a completed task out of the done column asks it first. A refusal throws `TaskReopenRefusedException` before anything changes: the edit form shows "The task was not moved…", logs `task_reopen_limit`, and saves **none** of the form's fields. Before, the edit passed and the task reopened over the limit.
- Moving into the done column completes the task (with its history entry) and fires `TASK_COMPLETED`; moving out reopens it and fires `TASK_REOPENED`, after `TASK_UPDATED` and `TASK_MOVED`. The task goes to the end of its new column.

A host that calls `TaskManager::update()` itself with another column catches `TaskReopenRefusedException`, as it does around `move()` and `moveToColumn()`. A host that moves first and then calls `update()` passes the task's current column (as the Task API does): then nothing fires twice. **Stale pages.** The edit form also posts `columnIdShown`, the column the page was rendered with, and the column changes only when the posted column differs from it: a task page left open while someone moved the task no longer moves it back. `_task_blocks.html.twig` renders the field next to the hidden column; a host that overrides that template gets it from `form_end(taskForm)` unless it passes `render_rest: false`. Such a host adds `{% if taskForm.columnIdShown is defined %}{{ form_widget(taskForm.columnIdShown) }}{% endif %}` inside the form; until then its edits keep the posted column, as in 2.2.0 (with the limit and events above). The template also renders `form_errors(taskForm.columnId)`: a column that is not the board's is a validation error on the field (422), and `TaskManager::update()` called with such a column throws `ColumnNotFoundException` instead of leaving the task without a column.

## To 2.2.0

Released 2026-11-08 (`9790f25`). Audit IA (2026-11-08): Pass-Low at `637494e`.

```bash
composer update nowo-tech/task-board-bundle
```

**A host that changes nothing** gets no new route, service, listener, parameter or table: the Task API is off (`api.enabled: false`) and the UI's output stays as it was (`tests/Functional/Characterization` pins it).

**API config overrides.** `api.enabled: true` in a base file and `false` in a later override no longer maps the API idempotency table or registers `NOWO_TB_JSON_TEXT` (audit IA-L8); `api.hooks.idempotency_store` also follows the last value set. `sync` and `task_numbers` keep the 2.1 behaviour: they still map their tables when any config file enables them. That is deprecated and changes in 3.0, so a host that layers them off should plan its migration before then.

**Deprecated.** `TaskBoardManageController`'s `$syncLimits` argument is ignored, kept in its place so positional arguments do not move: a restore asks the limit given to `TaskManager` (`$limits`), which the container wires from the same `sync.limit_checker`. A host that builds either by hand passes the limit to `TaskManager`.

**New services a host may call:** `TaskBoardEraser::eraseTask()` (one task and its subtasks, time kept; it names the files a sync stored in `TaskErasedEvent`), `TaskBoardEditor`, `TaskManager::restore()` / `archive()` / `activeTaskRefusal()`, `TaskCommentPolicy`, `Validation\TaskConstraints`.

### Turning the Task API on

1. **Schema** (with `api.enabled: true` and no `api.hooks.idempotency_store` only): the table `task_board_api_idempotency` (`scope`, `key_hash` as primary key; `fingerprint`, `status`, `body`, `tenant_key`, `board_id`, `created_at`, `expires_at`, indexed). Generate it with `doctrine:migrations:diff`. It holds answers for 24 hours, so it needs no data migration.
2. **Hooks** under `api.hooks`: `authenticator` (required), `rate_limiter`, `plan_gate`, `workspace`, `users`, `time_entries`, `attachments`, optionally `idempotency_store`. Every default denies. Interfaces in `Nowo\TaskBoardBundle\Api\Hook`; see [API](API.md#what-a-host-provides).
3. **Firewall:** a stateless firewall on `api.prefix` whose security user is the token's user; no redirecting `access_control` there. Without it every request answers 500.
4. **Listeners:** `TaskBoardEvents::API_WRITE` (audit; without one, writes answer 503 `AUDIT_001`) and `TaskBoardEvents::QUOTA_CHECK` for task and board creates (without one, 403 `PLAN_002`, unless `api.quota_listener_required: false`).
5. **Access:** with `security.resource_scoping: false`, set `api.host_decides_access: true` once your `BOARD_ACCESS_CHECK` / `TASK_ACCESS_CHECK` listeners deny what a person may not reach; the build refuses otherwise. `security.allow_unauthenticated: true` is refused.
6. **Tenancy:** the guard asks your tenant resolver for each board's tenant by its key; a resolver whose slugs are not the keys opens nothing through the API.
7. **Idempotency upkeep:** schedule `nowo:task-board:api:purge-idempotency`; call `TaskApiIdempotencyStoreInterface::forget(sha256('nowo-task-board-api|' . $tokenId))` when a token is revoked or its person erased.
8. **Board deletes:** `DELETE /v2/list/{id}` erases in slices (202 until done). Two deletes of one board at the same time may both erase the same tasks, so `TASK_ERASED`, with its stored-file refs, and `BOARD_DELETED` can be dispatched twice: make the listeners that delete files or write audit rows idempotent.
9. **Time:** `api.hooks.time_entries` lists and logs only; deleting time is never offered. `Nowo\TaskBoardBundle\Api\Hook\ManualTaskApiTimeEntries` serves the bundle's manual entries for a host without a time store.
10. **Docs for clients:** `docs/openapi.yaml`, and the manual material at the end of [API](API.md#material-for-a-hosts-manual).

## To 2.1.1

From **2.1.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target: 2.1.1. No schema or configuration change. Audit HZ (2026-11-07): Pass (good) / Low.

**New board on the index.**

- With no boards, `[data-testid="nowo-task-board-new"]` is gone and `[data-testid="nowo-task-board-new-empty"]` is the only button: a test or script that clicks the header's button on an empty list must use the other one. With boards nothing changes.
- A host that replaces UiKit's `empty` partial must print `empty.action`, as the kit's does, or an empty list has no button for creating a board. A `templates.index` override that skips `page.empty` is in the same case. Then only `?new=1` and the `<noscript>` form remain, and only if the override keeps the `nowo_ui_modals` and `nowo_ui_list_after` blocks.
- It is now primary on a host with `nowo_ui_kit.action_variants: {create: secondary}`. That map is for actions without an explicit variant.

**Views column.** The buttons end under their heading, through `.nowo-ui-cell--end > .nowo-task-board-list__views`, and stay at the start in a card. A host's own list through `manage/_board_list_item.html.twig` does not change. To keep them at the start, set `justify-content: flex-start` on that selector.

**Scope providers.** Nothing changes, but check yours: any scope shows New board on the index, so a provider that always offers a personal scope shows it to someone who only reads the tenant of the page. Return `[]` from `scopes()` on a tenant's page where the user may not create. `[]` is not a denial: `canCreateBoard()` must refuse that tenant too, or the button shows and the create route creates there without `resolve()`. See [CONFIGURATION](CONFIGURATION.md#new-board-since-130).

## To 2.1.0

From **2.0.2**:

```bash
composer update nowo-tech/task-board-bundle
```

Spec 214, target 2.1.0. Audit HY (2026-11-07): Pass (good) / Low at `3c105a1`.

### Schema change for every host: `task_board_tasks.number`

`Task::$number` is mapped whatever the option says, so every host adds one nullable column and its index. Nothing writes to it with `task_numbers.enabled: false`.

```sql
-- MySQL
ALTER TABLE task_board_tasks ADD number INT DEFAULT NULL;
CREATE INDEX task_board_tasks_number_idx ON task_board_tasks (number);
-- PostgreSQL
ALTER TABLE task_board_tasks ADD number INT DEFAULT NULL;
CREATE INDEX task_board_tasks_number_idx ON task_board_tasks (number);
-- SQLite
ALTER TABLE task_board_tasks ADD COLUMN number INTEGER DEFAULT NULL;
CREATE INDEX task_board_tasks_number_idx ON task_board_tasks (number);
```

Use your `table_prefix` for the tasks table.

### Schema change with `task_numbers.enabled: true` only

The two tables keep these names whatever `table_prefix` says, like the sync tables.

```sql
-- MySQL
CREATE TABLE task_board_number_counters (scope_key VARCHAR(191) NOT NULL, last_number INT NOT NULL, PRIMARY KEY(scope_key));
CREATE TABLE task_board_task_numbers (scope_key VARCHAR(191) NOT NULL, number INT NOT NULL, task_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY(scope_key, number), INDEX idx_task_board_task_numbers_task (task_id), CONSTRAINT fk_task_board_task_numbers_task FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL);
-- PostgreSQL
CREATE TABLE task_board_number_counters (scope_key VARCHAR(191) NOT NULL, last_number INT NOT NULL, PRIMARY KEY(scope_key));
CREATE TABLE task_board_task_numbers (scope_key VARCHAR(191) NOT NULL, number INT NOT NULL, task_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY(scope_key, number), CONSTRAINT fk_task_board_task_numbers_task FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL);
CREATE INDEX idx_task_board_task_numbers_task ON task_board_task_numbers (task_id);
-- SQLite
CREATE TABLE task_board_number_counters (scope_key VARCHAR(191) NOT NULL, last_number INTEGER NOT NULL, PRIMARY KEY(scope_key));
CREATE TABLE task_board_task_numbers (scope_key VARCHAR(191) NOT NULL, number INTEGER NOT NULL, task_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY(scope_key, number), FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL);
CREATE INDEX idx_task_board_task_numbers_task ON task_board_task_numbers (task_id);
```

Then number the existing tasks. The command resumes and is safe on a schedule; once none is left it does nothing.

```bash
bin/console nowo:task-board:numbers-backfill
```

### Task numbers: what a host does

- Set `task_numbers.enabled: true`. Default scope `tenant`: the boards of a tenant share a sequence, and a board with no tenant key uses its own id.
- Allow the new route `task_by_number` wherever your host lists routes (access catalogue, breadcrumbs, one per tenant path). It exists only with the option.
- Destroying a tenant (FR-005): delete its tasks, then call `TaskNumberLedger::purgeScope($tenantKey)` in the same flow. It throws `TaskNumberScopeInUseException` while a task still carries a number in that scope, and an alias of a task moved away does not count. The bundle never purges by itself: deleting tasks or emptying a board keeps the ledger, so numbers are not handed out again. Purge only a key that is never reused.
- An alias of a task moved to another tenant redirects there only when the tenant resolver accepts the task's tenant key as a slug. A host whose slugs differ from its keys answers 404 for it.
- With the reservation inside a caller's transaction the bundle opens a second connection from the same parameters (`Connection::getParams()`) for a moment, with a 2-second lock wait on MySQL and PostgreSQL. Count it in the connection limit of sync workers. If it cannot get the counter (the caller's transaction holds it, as a fixture purge does) the counter joins the caller's transaction, after that wait, once per flush with new tasks: a big fixture load with many flushes after a purge is slower. SQLite always joins the transaction.

### Calendar: what a host does

- Set `calendar.enabled: true`. Being an option, it leaves a host's route lists as they are on upgrade.
- Allow the routes `calendar` and `task_schedule`. The bundle's own headers get the tab; a host drawing its own tabs adds it.
- Its page loads `js/nowo-ui-sortable.js`, `js/nowo-ui-toast.js` and `js/task-board.js` itself. A host with a layout of its own script list must let those through (`nowo_ui_scripts` block).
- A host's own task repository needs `TaskCalendarRepositoryInterface`.
- A chip carries `data-task-panel-url`, like a card, for a host's drawer.
- A date changed on a linked board is a local edit: the provider is not written to, and the sync's per-field rule keeps it.
- A synced task with no start date now keeps none, so it is on the calendar only by its due date, or in the undated count (audit HY-L3). This applies to every sync host, with or without the calendar. The Gantt does not change: `Task::getPlannedStart()` falls back to the creation day. The task form shows an empty start where it showed the creation day.
- Tasks synced before this version keep the creation day as their start, and show from that day on the calendar. Nothing needs doing unless you turn the calendar on and want them cleared:

  ```sql
  UPDATE task_board_tasks SET start_at = NULL
  WHERE start_at = created_at AND id IN (SELECT task_id FROM task_board_sync_items WHERE task_id IS NOT NULL);
  ```

  A start the provider sets later is applied as usual. The exception is a row whose provider start really was the very moment of creation: this clears it too, the sync sees that as a local edit, and a later change at the provider becomes a conflict note.
- `TaskImportOrchestrator:464` keeps the source's creation date as start, so imported tasks show from that day; to change later.

## To 2.0.2

From **2.0.1**:

```bash
composer update nowo-tech/task-board-bundle
```

Target: 2.0.2. No schema or configuration change. Audit HY (2026-11-07): Pass (good) / Low at `a510f4f`.

On `nowo_ui_kit.icon_set: ux_icon`, New board now asks for `tabler:plus` and the list's filter fold for `tabler:chevron-up` and `tabler:chevron-down`: import them (`php bin/console ux:icons:import tabler:plus tabler:chevron-up tabler:chevron-down`), or map `create`, `chevron_up` and `chevron_down` in `nowo_ui_kit.action_icons`. A host that set `action_icons.create` now sees that icon on New board, not the bundle's plus.

A Tabler-only host must also have every icon in `docs/USAGE.md`, including `hourglass` and the icons of `board.column_icons`: a missing one is a 500 on the board and task pages, unless `ux_icons.ignore_not_found` is on.

## To 2.0.1

From **2.0.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target: 2.0.1. No schema or configuration change. A sync that failed on an all-digit remote id imports its page on the next run. Audit HY (2026-11-07): Pass (good) / Low at `f2fa0d4`.

## To 2.0.0

From **1.30.0**:

```bash
composer update nowo-tech/task-board-bundle
```

Target: **2.0.0**. Audit HX (2026-11-07): Pass (good) / Low at `08e51a4`.

### To 2.0.0: UiKit page contract

UiKit is required at `^2.37`. Update it first. Nothing changes in the database in this step.

**Layout.** The bundle no longer ships a layout: `layout.html.twig`, `layout_integrate_host.html.twig`, the Tabler CDN and the global `nowo_task_board_layout` are gone.

| Before | After |
| --- | --- |
| `templates.layout` | `web_ui.layout_template`, null = `nowo_ui_kit.layouts.admin`. The old key still works, deprecated |
| `templates.<page>` | `web_ui.templates.<page>` wins; the old keys still work, deprecated |
| `templates.css_framework`, global `nowo_task_board_css_framework` | Accepted and ignored until 3.0. Set `nowo_ui_kit.css_framework` |
| `nowo_ui_kit` seeded from `templates.css_framework` | No seed. A host with no `nowo_ui_kit.css_framework` or `icon_set` now gets UiKit's defaults (`bootstrap5`), and no Tabler icon font is loaded for it |
| Page blocks `title`, `stylesheets`, `javascripts`, `body`, `container_class` | `nowo_ui_document_title`, `nowo_ui_styles`, `nowo_ui_scripts`, `nowo_ui_page_header`, `nowo_ui_flashes`, `nowo_ui_content`, `nowo_ui_modals` |

A layout that renders `{% block body %}` and has no `nowo_ui_page_header` still works through a bridge (`manage/_legacy_layout.html.twig`), removed in 3.0, and triggers a deprecation. To leave it, add the canonical blocks, or `{% use '@NowoUiKit/layout/_bridge.html.twig' %}`. Page width now comes from your layout or `theme.pages.<type>.classes.page_width`.

**Templates and blocks that go.** `manage/_page_header`, `manage/_flashes`, `task_board/index`. On the index: `nowo_task_board_toolbar`, `index_actions`, `index_empty`, `index_board_item` (now `page.header.actions`, `page.empty`, `nowo_ui_list_row`). `nowo_task_board_flashes` goes on the board. A host template that extends a page and overrides `body` no longer renders: move it to `nowo_ui_content`, or for the index delete it. Kept: `nowo_task_board_toolbar` on the board and list, `nowo_task_board_list`, `nowo_task_board_connection*`, `_columns`, `_column`, `_list`, `_archived`, `nowo_task_body`, `_panel`, `_toolbar`, `_navigation`, `_subtasks`, `_time`, `_relations`, `import_help`.

**Index and import pages** now take a `page` variable (`ListPage`, `FormPage`), as do the connection and task pages (`ShowPage`). A host controller that renders them must pass it. Index rows are table rows; `manage/_board_list_item` stays for a host's own list.

**Flashes.** The controller translates a flash when it adds it, because the layout's flash partial knows no bundle domain. A host's own `flash` handling of the keys `task_board.flash.*` now receives text.

**Access checker.** `TenantAwareTaskBoardAccessCheckerInterface::canListBoards(object $user, ?string $tenantKey = null)`: implementers **must widen the signature**, or PHP refuses the class. With a tenant, a refusal answers 404 on its index and create route. Widening is not enough to narrow a list: return false for a tenant the user may not list.

Beacon: `TasksPlanLimitListener` stays while `issue_task_create` has no other check, because `QUOTA_CHECK` covers the bundle's own routes and imports only. `GeneralBoardOwnerGuard` goes only once the checker compares the tenant. `tasks/index` must go at upgrade. The connection overrides, `TaskConnectionDialogResponse` and `task_connection_controller` stay until TB-5.

**Twig.** `nowo_task_board_btn_class()` is deprecated, use `nowo_ui_class(slot, 'NowoTaskBoardBundle')`.

**Classes and hooks.** All 66 `nowo-task-*` names on Beacon's list were checked one by one against 2.0.0: each is still shipped, as a class in the markup or forms, or as a token in the CSS. That check is by name: it does not prove each class is on the same element or looks the same, so check your own rules on these pages. What goes:

| Goes | Use |
| --- | --- |
| `nowo-task-dialog__header`, `__title`, `__close` | `nowo-ui-dialog__*`. `__footer`, `__actions`, `__body`, `--native`, `--wide` stay |
| `nowo-task-member-avatar*` | `nowo-ui-avatar*`, inside the kept chip class. The avatar URL policy is UiKit's: https or a same-origin path |
| `nowo-task-subtree__row`, `__body`, `__children`, `__summary` | `nowo-ui-tree__*`. `nowo-task-subtree`, `__item`, `__title`, `__check`, `__meta` stay |
| `nowo-task-index*`, `.nowo-task-board-list` on the index | The list scaffold |
| `nowo-task-board-description__text`, the controller `nowo-task-board-description` | `show_more`. `nowo-task-board-description` stays on its root |
| Controllers `nowo-task-board-dialog`, `data-dialog` on an opener, `data-open-on-connect` | `data-nowo-ui-dialog-open="<id>"`, `partials/_open_modal_on_load`. `data-dialog` stays only on the dialogs that had it |
| `data-nowo-task-board-activity-filter#confirm`, `data-confirm-message` | `data-confirm` on a form or submit button |
| `nowo-task-list__filter-panel`, `__filter-toggle`, `__filter-body`, `__filter-count`, `__filter-caret`, the controller `nowo-task-board-filter-collapse` | `nowo-ui-filters-collapse*`, controller `nowo-task-board-filter-fold`. `nowo-task-list__filters`, `nowo-task-board-list-filters` stay |
| `nowo-task-list__table-wrap`, `nowo-task-list__table` | `[data-nowo-ui-region="table"]`, `nowo-ui-table*`. `nowo-task-list__row` and every row `data-*` stay |
| `nowo-task-gantt__scale`, `is-active` on it | The `tabs` partial, `aria-current` on the link. `data-scale` and `nowo-task-gantt__scales` stay |
| Header action links to the other views | Tabs in `[data-nowo-ui-region="area-nav"]` |
| Test ids `nowo-task-board-index-empty`, `nowo-task-board-list` on the index, `nowo-task-board-index-boards` | `[data-nowo-ui-region="empty"]`, `[data-testid="nowo-task-board-index"]` |
| Framework literals in the markup (`btn`, `btn-*`, `card*`, `alert*`, `badge bg-*`, `row`, `col-*`, `mb-*`, `d-flex`, `page-header`, `text-secondary`) | Theme slots of `NowoTaskBoardBundle`, or `nowo-task-*` helpers |

CSS that relied on `.btn`, `.card` or `.page-header` inside task pages must move: on Beacon, `.tasks-views ~ .page-header` and `.page-header:has(~ .nowo-task-sync-people)`. `nowo-task-subtree` is now a `div` with the kit's `ul` inside, so a rule with `.nowo-task-subtree > .nowo-task-subtree__item` stops matching. `nowo-task-dialog__actions` is a `footer` in a dialog. `--tblr-*` no longer reaches these pages: set `--nowo-task-*` or `--nowo-ui-*`, see [THEMING](THEMING.md). `--nowo-task-overlay-blur` now defaults to `0`; it was `2px`.

**Filter fold.** The list's filters fold with the bundle's own controller, on UiKit's markup and its cookie, with no peer to register. A host with the kit's `filters-collapse` peer changes nothing: the peer is only on a host's `templates.filters_collapse`, so the toggle never answers twice. A filter the browser restores on Back or reload is applied and opens the fold, whichever drives it. The count is live; the line is only shown folded. A host that sets `templates.filters_collapse` to a partial with the `filters-collapse` controller must register that peer: without it, that toggle does nothing. The list's groups still use UiKit's `collapse-panel` peer, as since 1.13: without it they stay open.

**People stays a declared unique page.** It is one long form with a row per person, its own filter pills and pager, and it saves everything at once. The form scaffold's body-only mode would add only a wrapper, so the page fills the canonical blocks and takes its parts from slots. See [TEMPLATES](TEMPLATES.md#unique-pages).

**Not in this step.** Drag and drop stays on the board's own controller until UiKit's `sortable` passes a test on a real device. Moved to 2.1: the connection dialog (TB-5), `task_panel.mode: drawer` (TB-11), and `multi-select` for the dependency picker, which needs a Tom Select peer the bundle does not load.

**New, opt-in.** `tenancy.open_single_board`, `tenancy.first_board_provisioner`, `TaskBoardEvents::QUOTA_CHECK`, `import.help_link`, `templates.task_time_before`, `templates.page_header`, `board.toolbar`, `task_panel.toolbar` with `data-nowo-task-board-open`, and the public hooks `data-nowo-task-title`, `data-nowo-task-column`, `data-nowo-task-panel`. See [USAGE](USAGE.md#host-hooks-since-200). `board.icon_form_type` accepts UiKit's `EmojiPickerType`. Add its script, `nowo_ui_script_names()|merge(['emoji-picker'])`; without it the field is a plain text input.

## To 1.30.0

From **1.29.0**:

```bash
composer update nowo-tech/task-board-bundle
```

### Schema change for every host: board icon, description format, slugs per tenant

`task_board_boards` gains `icon` and `description_format`, both nullable, and its slug index moves from `slug` to `tenant_key, slug`. Existing rows need nothing: a null format is plain text as today. The old index name comes from `doctrine:migrations:diff` if yours differs. Replace the table name if you use `table_prefix`.

MySQL 8 / MariaDB:

```sql
ALTER TABLE task_board_boards ADD icon VARCHAR(16) DEFAULT NULL, ADD description_format VARCHAR(16) DEFAULT NULL;
DROP INDEX UNIQ_97612D99989D9B62 ON task_board_boards;
CREATE UNIQUE INDEX uniq_task_board_boards_tenant_slug ON task_board_boards (tenant_key, slug);
```

PostgreSQL:

```sql
ALTER TABLE task_board_boards ADD icon VARCHAR(16) DEFAULT NULL;
ALTER TABLE task_board_boards ADD description_format VARCHAR(16) DEFAULT NULL;
DROP INDEX UNIQ_97612D99989D9B62;
CREATE UNIQUE INDEX uniq_task_board_boards_tenant_slug ON task_board_boards (tenant_key, slug);
```

SQLite:

```sql
ALTER TABLE task_board_boards ADD COLUMN icon VARCHAR(16) DEFAULT NULL;
ALTER TABLE task_board_boards ADD COLUMN description_format VARCHAR(16) DEFAULT NULL;
DROP INDEX UNIQ_97612D99989D9B62;
CREATE UNIQUE INDEX uniq_task_board_boards_tenant_slug ON task_board_boards (tenant_key, slug);
```

Rollback: two tenants may now hold the same slug, and two boards with no tenant may too, so rename those before restoring a global index.

### New board, spec 211

Nothing changes in the form until you set a `board.*` option. See [CONFIGURATION](CONFIGURATION.md#new-board-since-130). Pages with no option set differ from 1.29.0 in whitespace only.

- A host looking boards up by slug alone must add the tenant: slugs are no longer unique across tenants. A custom board repository can implement `TenantBoardSlugLookupInterface`; without it the creator keeps the global lookup.
- **Scope step:** with `scope_provider`, `board_create` checks `canCreateBoard()` on the tenant `resolve()` returns, not on the URL's. The URL's tenant must still resolve for the user: a page with no tenant posts through one the user always has. A refusal from `resolve()` or the check is one form error, 422.
- **Editor in step 2:** Milkdown needs no mounting on reveal; see *New board* in CONFIGURATION.
- **`scopes()` runs on every board index**, because the New board dialog is part of that page. Keep it cheap: an exception there takes the list down too.
- **`BOARD_CREATED`** fires after the board is committed. A listener that throws gives the user an error for a board that exists, and a retry makes a second one: catch your own errors. The same holds for a `TaskBoardTenant` whose slug does not fit the tenant route.
- Give each scope its own text: two scopes with the same label and description show as one, the later.
- **Without tenancy** the database no longer checks slugs: see SECURITY.

## To 1.29.0

From **1.28.0**:

```bash
composer update nowo-tech/task-board-bundle
```

### 1.29.0 for hosts

No schema change.

- **Limit checker:** `check()` is called with 0 new tasks when a restored task is completed, and with 1 when a task is reopened by a move or by the sync. A refused move stays where it was. Deleting a column that would reopen completed tasks asks for how many, and a refusal keeps the column (`BoardColumnManager::delete()` throws `TaskReopenRefusedException`). File imports that reopen a task (`ImportedTaskUpdater`: the host's import check counts rows) and a provider's checklist item (`SyncChecklistWriter`) can still reopen with no check. A provider's reopen refuses the sync's whole page, as new tasks do, even if the same page completes others; a task completed here that the provider still has open asks nothing, because it stays completed. `TaskManager` moves throw `TaskReopenRefusedException` on a refusal; a host calling them directly must catch it. `POST .../move` answers 409 with `{refused, message}` to an `XMLHttpRequest`, and redirects with a flash otherwise.
- **`context` of `member_added` and `member_removed`** is now `<role> user:<id>`. The bundle's history section shows the role; a template override should read the part before the space. Older rows keep the role alone.
- **Summary count:** `unreviewedCount()` leaves out people someone saved as *Not mapped*. `unmappedCount()` gives the earlier number. Saving the page counts every row shown as reviewed, including rows left as they were. A reviewed person whose e-mail changes at the provider counts again.
- **Labels:** text in the three `former_user` keys changed. A host that overrides them or tests the text should check it.
- **`--time-entries`:** a scheduled command that should read hours adds the option. With no sink, no directory or a provider without time it reads nothing and prints a warning.
- **Rotating `kernel.secret`:** run a full sync, then repeat `eraseField()`: before the sync there is no value to erase and it returns 0.

## To 1.28.0

From **1.27.0**:

```bash
composer update nowo-tech/task-board-bundle
```

### ClickUp comments (TB-SYNC-4)

No action. Comments written or edited after the upgrade keep their lists, code blocks and mentions; a full sync rewrites
those already imported. Comment bodies are compared by hash, so the first full sync counts every comment with such formatting as
updated. A comment whose text, link targets and numbers did not change does not show the *edited* mark. One that changed does, including a comment now shown with
an ordered list or a link it did not have. Emphasis characters are ignored even inside a link target or a number, so an edit to those alone shows no mark. Comments edited here are not rewritten; they appear as conflicts in that run's report.

### Former people (TB-SYNC-4)

Nothing changes unless you opt in. TaskBoard does not require TimeTrack.

- **Hours of people with no user:** implement `OwnerlessTimeEntrySinkInterface` on your sink. TimeTrack 1.15 is required for this; a plain user row on an entry that has no owner is refused:

  ```php
  $user = $candidate->user();
  $owner = $user instanceof UserInterface
      ? new ImportedTimeEntryClaim($user, $candidate->person->getId(), $scopeKey)
      : new ImportedTimeEntryPerson($candidate->person->getId(), $candidate->personName(), $scopeKey);
  ```

  If such a person is mapped later, `SYNC_PERSON_REASSIGNED` is your cue to move their entries, as for any re-association.
- **Bulk action:** set `sync.people_bulk_former: true`. A host that overrides `connection_people.html.twig` draws `peopleFormerForm`
  (null when off or when nobody is undecided).
- **Attribution:** implement `AttributionOnlyResolverInterface` on your `SyncPersonResolverInterface` and offer those users as
  candidates. A host that shows `SyncPersonView::$name` needs no change; it can read `$attributionOnly` to add a note.
  Someone already projected keeps what was written until you call `reassign()` again for that person. The flag is read by the sync: keep flagged users out of your assignable
  lists, because file imports and the member UI do not consult it.
- **Writes by e-mail (behaviour change, audit HI-M2).** A sync with no people session or no person reference for a row now writes a matched user as member or comment author only if they can
  view the board and are not attribution only. Anyone else is left out and the comment keeps the name as text. Hosts that relied on assigning people without board access through this path must grant it first.

### Columns no status uses (TB-SYNC-4)

Nothing changes by default and there is no schema change: the choice and its marker live in the connection's `options` JSON. A host that
draws its own columns step posts `task_board_sync_link[unmatchedColumns]`, or passes `unmatchedColumns` to `TaskBoardSyncService::link()`.
Connections linked earlier stay on `keep`. The deletion needs the provider's statuses (`SourceProviderInterface::listStatuses()`): a provider
that cannot list them keeps every column and reports it.

### Everything possible from ClickUp (TB-SYNC-3 addendum)

No schema change: what is new lives in `remote_meta` and the connection's `options` JSON. Run one full sync per linked board to fill it. The first import
makes up to three more requests (task types, list, statuses). Columns the connection creates from now on take their status's colour and the provider's order among themselves; existing columns do not change. The completeness report gains rows for what the API does not give. A template override of `_task_sync_details.html.twig` draws `taskType`, `locations`
and `tagColours` if wanted.

Two options to decide on, both off by default:

- `sync.include_multi_list_tasks`: tasks added to a list from another list join the import. Each appears once with all its lists.
- `sync.full_sync_rereads_details`: if a new file turns out not to move ClickUp's `date_updated`, set it. Each full sync then spends the detail budget from the
  first tasks on, so raise `sync.watchers.max_detail_calls_per_run` above the board's size.

### Schema change for every host: the sync's *Fields* document (audits HI-L2, HI-L3)

`task_board_task_documents.sync_fields` marks the document the sync writes and holds the suppression records of erased lines. Any task written marks its document; run one full sync in `text` or `both` mode before erasing.

MySQL 8 / MariaDB and PostgreSQL:

```sql
ALTER TABLE task_board_task_documents ADD sync_fields JSON DEFAULT NULL;
```

SQLite: `ALTER TABLE task_board_task_documents ADD COLUMN sync_fields CLOB DEFAULT NULL;`

### Schema change for every host: task history outlives its user (audit GWf-L1)

`task_board_task_change_history.user_id` becomes nullable with `ON DELETE SET NULL`, and `user_name` keeps the name. Replace `app_user` with your user table and `INT` with its id
type; the foreign key name comes from `doctrine:migrations:diff`.

MySQL 8 / MariaDB:

```sql
ALTER TABLE task_board_task_change_history DROP FOREIGN KEY FK_45E6EE27A76ED395;
ALTER TABLE task_board_task_change_history ADD user_name VARCHAR(180) DEFAULT NULL, CHANGE user_id user_id INT DEFAULT NULL;
ALTER TABLE task_board_task_change_history ADD CONSTRAINT FK_45E6EE27A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE SET NULL;
```

PostgreSQL:

```sql
ALTER TABLE task_board_task_change_history DROP CONSTRAINT FK_45E6EE27A76ED395;
ALTER TABLE task_board_task_change_history ADD user_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_task_change_history ALTER user_id DROP NOT NULL;
ALTER TABLE task_board_task_change_history ADD CONSTRAINT FK_45E6EE27A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
```

SQLite rebuilds the table; `doctrine:schema:update --dump-sql` gives the statements for yours.

After the DDL, call `TaskTimeEntrySnapshotPurger::backfillUserNames()` until it returns 0, so that older rows also have a name. `TaskChangeHistory::getUser()` now returns `?object`: host code
reading it must handle null and use `getUserName()`. Rollback: put back `NOT NULL` and `CASCADE` after handling the rows with a null user, and drop `user_name`.

### Danger buttons

A host whose `btn_danger` slot relied on `.nowo-task-btn-danger` for its red needs a slot class that sets it; the default `btn btn-outline-danger` does. A host that worked around the old rule (Beacon's
`.btn-danger.nowo-task-btn-danger`) can delete that.

## To 1.27.0

From **1.26.3**:

```bash
composer update nowo-tech/task-board-bundle
```

### Schema change for every host: manual time outlives its user

Owner rule: deleting a task, a board **or a user** keeps all manual time. `task_board_task_time_entries.user_id` becomes
nullable with `ON DELETE SET NULL`, and `user_name` keeps the name the entry was logged with. Replace `app_user` with your
user table and `INT` with its id type; the foreign key name comes from `doctrine:migrations:diff`.

MySQL 8 / MariaDB:

```sql
ALTER TABLE task_board_task_time_entries DROP FOREIGN KEY FK_180A3E3AA76ED395;
ALTER TABLE task_board_task_time_entries ADD user_name VARCHAR(180) DEFAULT NULL, CHANGE user_id user_id INT DEFAULT NULL;
ALTER TABLE task_board_task_time_entries ADD CONSTRAINT FK_180A3E3AA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE SET NULL;
```

PostgreSQL:

```sql
ALTER TABLE task_board_task_time_entries DROP CONSTRAINT FK_180A3E3AA76ED395;
ALTER TABLE task_board_task_time_entries ADD user_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_task_time_entries ALTER user_id DROP NOT NULL;
ALTER TABLE task_board_task_time_entries ADD CONSTRAINT FK_180A3E3AA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE;
```

SQLite (the table is rebuilt: run it with `PRAGMA foreign_keys = OFF`):

```sql
CREATE TEMPORARY TABLE __temp__task_board_task_time_entries AS SELECT id, task_title_snapshot, board_id_snapshot, task_external_id, minutes, logged_at, description, task_id, user_id FROM task_board_task_time_entries;
DROP TABLE task_board_task_time_entries;
CREATE TABLE task_board_task_time_entries (id VARCHAR(36) NOT NULL, task_title_snapshot VARCHAR(255) DEFAULT NULL, board_id_snapshot VARCHAR(36) DEFAULT NULL, task_external_id VARCHAR(128) DEFAULT NULL, minutes INTEGER NOT NULL, logged_at DATETIME NOT NULL, description VARCHAR(512) DEFAULT NULL, task_id VARCHAR(36) DEFAULT NULL, user_id INTEGER DEFAULT NULL, user_name VARCHAR(180) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_180A3E3A8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_180A3E3AA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE);
INSERT INTO task_board_task_time_entries (id, task_title_snapshot, board_id_snapshot, task_external_id, minutes, logged_at, description, task_id, user_id) SELECT id, task_title_snapshot, board_id_snapshot, task_external_id, minutes, logged_at, description, task_id, user_id FROM __temp__task_board_task_time_entries;
DROP TABLE __temp__task_board_task_time_entries;
CREATE INDEX IDX_180A3E3A8DB60186 ON task_board_task_time_entries (task_id);
CREATE INDEX IDX_180A3E3AA76ED395 ON task_board_task_time_entries (user_id);
```

After the DDL, call `TaskTimeEntrySnapshotPurger::backfillUserNames()` until it returns 0, so that older entries also have a
name. Rollback: put back `NOT NULL` and `CASCADE` after handling the rows with a null user, and drop `user_name`.

- `TaskTimeEntry::getUser()` now returns `?object`: **host code that reads it must handle null** and use `getUserName()`
  (null when forgotten; the panel then says *Former user*).
- Erasure: `TaskSyncPeopleReassigner::detachUser($user, $actor, anonymise: true)` clears the name of the user's entries.
  Without sync, or for the entries alone, call `TaskTimeEntrySnapshotPurger::detachUser($user, forgetName: true)` before
  deleting the user. Deleting the user without either keeps the name; `forgetUserName($name)` clears it later.
- **Behaviour change: removing a manual time entry.** Only its author or a manager of the board (`canManageBoard()`) may
  remove it; when the author no longer exists, a manager only. Others get 403 and no button. Without board scoping every
  editor is a manager, so nothing changes there. Hosts with their own panel pass `removableTimeEntryIds` to
  `_task_time_section.html.twig`, or no remove button is drawn.

### Schema change with `sync.enabled: true` only (TB-SYNC-3)

Two new tables (typed custom fields), four nullable columns on `task_board_sync_comments` (thread, action item, edit
date) and three columns on `task_board_sync_items` (`pending_reads`, default 0, what each task has unread; `custom_id`;
and the JSON `remote_meta`: points, done / closed dates, time flags, location, estimates, recurrence, time in status). One
change is not an addition: `task_board_sync_attachments.item_id` becomes nullable with `ON DELETE SET NULL`, so that a later
deletion still names stored files after an unlink. The rest is additive: existing rows need no rewrite; hosts without
`sync.enabled` see no change. Run `php bin/console doctrine:migrations:diff` and compare it with the statements below
(the schema test `SyncSchemaFullImportTest` asserts them). `table_prefix` does not apply to the `task_board_sync_*` tables,
like the rest of the sync tables; the foreign keys to boards and tasks follow it. Rollback: drop the two tables and
the seven columns and restore the foreign key after deleting the rows with a null `item_id` (1.26 ignores them).

MySQL 8 / MariaDB:

```sql
CREATE TABLE task_board_sync_field_values (id VARCHAR(36) NOT NULL, value_text VARCHAR(500) NOT NULL, field_value JSON NOT NULL, updated_at DATETIME NOT NULL, field_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_field_values_field (field_id), UNIQUE INDEX uniq_task_board_sync_field_values_task_field (task_id, field_id), INDEX IDX_4F05C2928DB60186 (task_id), PRIMARY KEY (id));
CREATE TABLE task_board_sync_fields (id VARCHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, field_type VARCHAR(16) NOT NULL, remote_type VARCHAR(32) NOT NULL, choices JSON NOT NULL, config JSON NOT NULL, position INT DEFAULT 0 NOT NULL, provider VARCHAR(32) NOT NULL, remote_id VARCHAR(128) NOT NULL, updated_at DATETIME NOT NULL, board_id VARCHAR(36) NOT NULL, UNIQUE INDEX uniq_task_board_sync_fields_board_remote (board_id, provider, remote_id), INDEX IDX_FDECA079E7EC5785 (board_id), PRIMARY KEY (id));
ALTER TABLE task_board_sync_field_values ADD CONSTRAINT FK_4F05C292443707B0 FOREIGN KEY (field_id) REFERENCES task_board_sync_fields (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_field_values ADD CONSTRAINT FK_4F05C2928DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_fields ADD CONSTRAINT FK_FDECA079E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_items ADD remote_meta JSON DEFAULT NULL, ADD pending_reads SMALLINT DEFAULT 0 NOT NULL, ADD custom_id VARCHAR(64) DEFAULT NULL;
ALTER TABLE task_board_sync_attachments DROP FOREIGN KEY FK_A44E84EF126F525E;
ALTER TABLE task_board_sync_attachments CHANGE item_id item_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EF126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_comments ADD parent_remote_id VARCHAR(128) DEFAULT NULL, ADD resolved TINYINT DEFAULT NULL, ADD remote_updated_at DATETIME DEFAULT NULL, ADD assignee_person_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F59954D125 FOREIGN KEY (assignee_person_id) REFERENCES task_board_sync_people (id) ON DELETE SET NULL;
CREATE INDEX IDX_BDECD5F59954D125 ON task_board_sync_comments (assignee_person_id);
```

PostgreSQL:

```sql
CREATE TABLE task_board_sync_field_values (id VARCHAR(36) NOT NULL, value_text VARCHAR(500) NOT NULL, field_value JSON NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, field_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_field_values_field ON task_board_sync_field_values (field_id);
CREATE UNIQUE INDEX uniq_task_board_sync_field_values_task_field ON task_board_sync_field_values (task_id, field_id);
CREATE INDEX IDX_4F05C2928DB60186 ON task_board_sync_field_values (task_id);
CREATE TABLE task_board_sync_fields (id VARCHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, field_type VARCHAR(16) NOT NULL, remote_type VARCHAR(32) NOT NULL, choices JSON NOT NULL, config JSON NOT NULL, position INT DEFAULT 0 NOT NULL, provider VARCHAR(32) NOT NULL, remote_id VARCHAR(128) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, board_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_sync_fields_board_remote ON task_board_sync_fields (board_id, provider, remote_id);
CREATE INDEX IDX_FDECA079E7EC5785 ON task_board_sync_fields (board_id);
ALTER TABLE task_board_sync_field_values ADD CONSTRAINT FK_4F05C292443707B0 FOREIGN KEY (field_id) REFERENCES task_board_sync_fields (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_field_values ADD CONSTRAINT FK_4F05C2928DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_fields ADD CONSTRAINT FK_FDECA079E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_items ADD remote_meta JSON DEFAULT NULL;
ALTER TABLE task_board_sync_items ADD custom_id VARCHAR(64) DEFAULT NULL;
ALTER TABLE task_board_sync_items ADD pending_reads SMALLINT DEFAULT 0 NOT NULL;
ALTER TABLE task_board_sync_attachments DROP CONSTRAINT FK_A44E84EF126F525E;
ALTER TABLE task_board_sync_attachments ALTER item_id DROP NOT NULL;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EF126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE SET NULL NOT DEFERRABLE;
ALTER TABLE task_board_sync_comments ADD parent_remote_id VARCHAR(128) DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD resolved BOOLEAN DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD remote_updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD assignee_person_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F59954D125 FOREIGN KEY (assignee_person_id) REFERENCES task_board_sync_people (id) ON DELETE SET NULL NOT DEFERRABLE;
CREATE INDEX IDX_BDECD5F59954D125 ON task_board_sync_comments (assignee_person_id);
```

SQLite (the comments table is rebuilt to add the foreign key: run it with `PRAGMA foreign_keys = OFF`):

```sql
CREATE TABLE task_board_sync_field_values (id VARCHAR(36) NOT NULL, value_text VARCHAR(500) NOT NULL, field_value CLOB NOT NULL, updated_at DATETIME NOT NULL, field_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_4F05C292443707B0 FOREIGN KEY (field_id) REFERENCES task_board_sync_fields (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_4F05C2928DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE INDEX idx_task_board_sync_field_values_field ON task_board_sync_field_values (field_id);
CREATE UNIQUE INDEX uniq_task_board_sync_field_values_task_field ON task_board_sync_field_values (task_id, field_id);
CREATE INDEX IDX_4F05C2928DB60186 ON task_board_sync_field_values (task_id);
CREATE TABLE task_board_sync_fields (id VARCHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, field_type VARCHAR(16) NOT NULL, remote_type VARCHAR(32) NOT NULL, choices CLOB NOT NULL, config CLOB NOT NULL, position INTEGER DEFAULT 0 NOT NULL, provider VARCHAR(32) NOT NULL, remote_id VARCHAR(128) NOT NULL, updated_at DATETIME NOT NULL, board_id VARCHAR(36) NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_FDECA079E7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
CREATE UNIQUE INDEX uniq_task_board_sync_fields_board_remote ON task_board_sync_fields (board_id, provider, remote_id);
CREATE INDEX IDX_FDECA079E7EC5785 ON task_board_sync_fields (board_id);
ALTER TABLE task_board_sync_items ADD COLUMN remote_meta CLOB DEFAULT NULL;
ALTER TABLE task_board_sync_items ADD COLUMN custom_id VARCHAR(64) DEFAULT NULL;
ALTER TABLE task_board_sync_items ADD COLUMN pending_reads SMALLINT DEFAULT 0 NOT NULL;
CREATE TEMPORARY TABLE __temp__task_board_sync_attachments AS SELECT id, remote_id, remote_size, remote_updated_at, stored_ref, stored_url, name, mime, size, sha256, item_id, task_id, link_id FROM task_board_sync_attachments;
DROP TABLE task_board_sync_attachments;
CREATE TABLE task_board_sync_attachments (id VARCHAR(36) NOT NULL, remote_id VARCHAR(128) NOT NULL, remote_size BIGINT DEFAULT NULL, remote_updated_at DATETIME DEFAULT NULL, stored_ref VARCHAR(191) NOT NULL, stored_url VARCHAR(2048) NOT NULL, name VARCHAR(255) NOT NULL, mime VARCHAR(127) NOT NULL, size BIGINT NOT NULL, sha256 VARCHAR(64) DEFAULT NULL, item_id VARCHAR(36) DEFAULT NULL, task_id VARCHAR(36) NOT NULL, link_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_A44E84EF8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_A44E84EFADA40271 FOREIGN KEY (link_id) REFERENCES task_board_task_links (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_A44E84EF126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE);
INSERT INTO task_board_sync_attachments (id, remote_id, remote_size, remote_updated_at, stored_ref, stored_url, name, mime, size, sha256, item_id, task_id, link_id) SELECT id, remote_id, remote_size, remote_updated_at, stored_ref, stored_url, name, mime, size, sha256, item_id, task_id, link_id FROM __temp__task_board_sync_attachments;
DROP TABLE __temp__task_board_sync_attachments;
CREATE UNIQUE INDEX uniq_task_board_sync_attachments_task_remote ON task_board_sync_attachments (task_id, remote_id);
CREATE INDEX IDX_A44E84EF126F525E ON task_board_sync_attachments (item_id);
CREATE INDEX IDX_A44E84EF8DB60186 ON task_board_sync_attachments (task_id);
CREATE INDEX IDX_A44E84EFADA40271 ON task_board_sync_attachments (link_id);
CREATE TEMPORARY TABLE __temp__task_board_sync_comments AS SELECT id, remote_id, body_hash, local_hash, item_id, comment_id, author_person_id FROM task_board_sync_comments;
DROP TABLE task_board_sync_comments;
CREATE TABLE task_board_sync_comments (id VARCHAR(36) NOT NULL, remote_id VARCHAR(128) NOT NULL, body_hash VARCHAR(64) NOT NULL, local_hash VARCHAR(64) NOT NULL, item_id VARCHAR(36) NOT NULL, comment_id VARCHAR(36) NOT NULL, author_person_id VARCHAR(36) DEFAULT NULL, parent_remote_id VARCHAR(128) DEFAULT NULL, resolved BOOLEAN DEFAULT NULL, remote_updated_at DATETIME DEFAULT NULL, assignee_person_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_BDECD5F5126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BDECD5F5F8697D13 FOREIGN KEY (comment_id) REFERENCES task_board_task_comments (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BDECD5F59A9F6C6E FOREIGN KEY (author_person_id) REFERENCES task_board_sync_people (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BDECD5F59954D125 FOREIGN KEY (assignee_person_id) REFERENCES task_board_sync_people (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE);
INSERT INTO task_board_sync_comments (id, remote_id, body_hash, local_hash, item_id, comment_id, author_person_id) SELECT id, remote_id, body_hash, local_hash, item_id, comment_id, author_person_id FROM __temp__task_board_sync_comments;
DROP TABLE __temp__task_board_sync_comments;
CREATE UNIQUE INDEX uniq_task_board_sync_comments_item_remote ON task_board_sync_comments (item_id, remote_id);
CREATE INDEX IDX_BDECD5F5126F525E ON task_board_sync_comments (item_id);
CREATE INDEX IDX_BDECD5F5F8697D13 ON task_board_sync_comments (comment_id);
CREATE INDEX IDX_BDECD5F59A9F6C6E ON task_board_sync_comments (author_person_id);
CREATE INDEX IDX_BDECD5F59954D125 ON task_board_sync_comments (assignee_person_id);
```

Behaviour change with `sync.enabled`: **`sync.custom_fields.mode` defaults to `typed`**: custom fields become typed
values shown in the task panel, and the 1.23 "Fields (ClickUp)" task document is no longer updated (existing documents
stay). Set `mode: both` (or `text`) to keep updating it. **`sync.import_archived` defaults to `true`**: archived provider tasks
are read (ClickUp: a second pass with `archived=true`) and imported archived; before, an archived task unknown here was
not created. `false` keeps the 1.26 rule. Each run also asks ClickUp for the *time in status* of the tasks it creates
or changes (`sync.status_history.max_calls_per_run`, default 200; `0` = never).

After the upgrade, **run one full sync per linked board** (`php bin/console nowo:task-board:sync <boardId> --full`, or the full refresh of
the connection page):
runs read only tasks changed since the last one, so without it the existing tasks get their fields, details and archived
siblings when they next change. The time in status budget applies: repeat the full sync, or raise the budget, on boards
with more tasks than the budget.

What the audit fixes change for a host (audit GW):

- **Personal data.** Everything is still imported by default. To leave out types, set `sync.custom_fields.exclude_types`
  (for example `[email, phone]`); what is stored of them goes when the task is next written. Hosts must wire
  `Sync\Field\SyncFieldValueEraser` into their erasure and access flows: [SECURITY](SECURITY.md#personal-data-in-synced-tasks-rgpd--lopdgdd).
- **Completion dates.** A done date applies only to a task the sync completed, or whose date is unchanged since the last
  sync. A task completed by 1.26 keeps its date; the panel still shows the remote one.
- **Restore.** With `sync.enabled`, restoring a task asks `SyncLimitCheckerInterface` for one new active task. A refusal
  leaves it archived, with a message. Archived imports are **not** counted by the limit, which is about active tasks; the
  check moved to the moment they become active. Hosts that want no archived rows set `sync.import_archived: false`.
- **Requests.** List rows have no files, so a run reads one task detail per written task, within
  `sync.watchers.max_detail_calls_per_run` (500). `sync.comments.max_reply_calls_per_run` (500) bounds thread requests. On
  large boards, repeat the full sync: a task version already read spends no request, so each run reaches the next tasks.
  The connection page lists what is still unread, also after later runs. A lasting error on a task's detail (403, too large)
  no longer stops the board; the task is listed as *Unavailable*.
- **Repair (GW-L2).** Boards synced by 1.26 and earlier that had a failed run may be missing comments, files and fields:
  the one full sync above repairs them.
- **Files after an unlink.** They stay tracked: a later deletion of the task or board names them in
  `TaskErasedEvent::$attachmentRefs`. Unlinking still does not delete files.
- **Field value API.** `eraseByValue()` and `exportByValue()` take the board as a required argument; `null` crosses every
  tenant. The suppression record uses `kernel.secret`: changing the secret makes erased values importable again.
- **People page.** A candidate of the same name is suggested and no longer selected: a manager chooses it.
- **Twig.** The list uses `task_board_sync_search_texts(tasks)` (task id => line), once per group of rows.

BC notes: `Task::markCompleted()` gains an optional `?DateTimeImmutable $at`, so a host subclass that overrides it must
add the parameter. `RemoteTaskPage` gains the optional `$passEnded`; a custom provider with several passes sets it on
the last page of a pass, because an empty page otherwise stops the run (`paging_stopped`). A provider whose rows may
leave out the files passes `attachmentsKnown: false` on `RemoteTask` (default `true`) and implements
`TaskDetailProviderInterface`; one that reads threads with a request each can implement
`ThreadedCommentProviderInterface`. Hosts with their own
`templates.connection` include `@NowoTaskBoardBundle/manage/_connection_completeness.html.twig` (variable `completeness`)
to show the report. The rule on tracked time does not change: deleting tasks or boards keeps all of it, manual and
imported, detached.

No schema change. People page (TB-SYNC-2): a linked board's connection page links a People page where managers map
remote people to host users. Hosts with their own `templates.connection` can include
`templates.connection_people_summary` (variable `peopleSummary`) or link `board_connection_people`. To put the page
between linking and the first import, set `sync.people.step: true`; for *Invite by e-mail*, set `sync.people.inviter`.
The candidates are those of `sync.people.resolver` (`SyncPersonResolverInterface::candidates()`): a host without a
resolver gets the board's assignable users. See [sync.md](sync.md#people-page-and-step-since-1270).

## To 1.26.3

From **1.26.2**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema change; the default output is unchanged. The connection badge data gains `activeRunId`, `progressUrl`,
`total`, `processed` and `pollInterval`, and the option `sync.badge.progress` (default `false`) shows a determinate
progress bar in the bundle's badge. A host with its own `templates.connection_badge` can wire the bar itself
([CONFIGURATION](CONFIGURATION.md#provider-sync-since-123)).

## To 1.26.2

From **1.26.1**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.26.1

From **1.26.0**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema or configuration change. With **TimeTrackBundle ≥ 1.14**, manual and calendar time entries
(`TIME_ENTRY_CREATED`) are now added to the task's `total_time_seconds`, like timer stops. Only entries created after
the update are counted: manual or calendar entries recorded with TimeTrack 1.14 before this release are not in the
total. A host that needs them can add the sum of those entries (`source` `manual` / `calendar`) per task once. With
TimeTrack < 1.14 or without TimeTrack nothing changes.

## To 1.26.0

From **1.25.2**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema or configuration change. **Visual and markup change in every dialog** (owner dialog rule v2):

- The action row of each native dialog moved out of the form/body into a footer, the last child of the `<dialog>`
  (`<div class="nowo-task-dialog__footer nowo-task-dialog__actions">`); its submit buttons name their form with
  `form="…"` (new form ids, listed in the CHANGELOG). Ids, `data-testid`s, Stimulus targets / actions and form field
  names did not change, so tests that click `[data-testid="nowo-task-board-create-submit"]`,
  `nowo-task-sync-unlink-confirm` or `nowo-task-sync-mass-archive-confirm` keep working. A selector that looked for
  the buttons **inside** the form (`form .nowo-task-dialog__actions button`) must look in the dialog instead.
- *Edit column*: *Delete column* is a danger-outline button in the footer bound to the hidden delete form
  (`#nowo-task-board-column-delete-form`), not a `.nowo-task-dialog__danger` block under the form.
- Sizes: the dialogs read `--nowo-dialog-width-md` / `--nowo-dialog-width-wide` and `--nowo-dialog-height-md` /
  `-wide` (UiKit's defaults: 40rem / 56rem wide, 36rem / 52rem tall at most) and take their content's height. Medium
  dialogs grow from 32rem to 40rem, wide ones from 40rem to 56rem. A host that sized `nowo-task-dialog--native` from
  outside (e.g. `body dialog.nowo-task-dialog--native { width; max-height; height: fit-content }`) can drop those rules
  and set the tokens once on `:root`.
- Footer buttons read the UiKit theme slots of `nowo_ui_kit.theme.bundles.NowoTaskBoardBundle` (`btn_secondary`,
  `btn_primary`, `btn_danger`, `btn_danger_solid`) **when UiKit's theme extension is registered** (UiKit 2); with
  UiKit 2's Bootstrap defaults the classes gain `nowo-ui-btn nowo-ui-btn--…` next to the former `btn btn-…`, and with
  `framework_defaults: false` only the semantic and host classes remain. **A host that does not load UiKit's CSS
  (`css/nowo-ui.css`) may see a visual change** of these buttons: load it, or map the slots back in the theme, e.g.

  ```yaml
  nowo_ui_kit:
      theme:
          bundles:
              NowoTaskBoardBundle:
                  classes:
                      btn_secondary: 'btn btn-outline-secondary'
  ```

  Without UiKit's theme extension (UiKit 1.x) the 1.25 classes stay. A slot the theme cannot resolve also falls back
  to them and is logged as a warning.
- The `.nowo-task-dialog__danger` CSS is removed; an override that still renders that block loses its tinted strip.
- **Form ids are page-unique per partial.** The new footer buttons find their form by id
  (`nowo-task-board-add-task-form`, `nowo-task-board-add-column-form`, `nowo-task-board-edit-column-form`,
  `nowo-task-board-column-delete-form`, `nowo-task-column-set-save-form`, `nowo-task-column-set-apply-form`,
  `nowo-task-sync-unlink-form`, `nowo-task-sync-mass-archive-form`, `nowo-task-link-form`; the task-scoped ones end
  with the task id). A host page that renders one of these partials **twice** (e.g. the same board dialogs in two
  places, or the same task's panel twice) gets duplicate ids and the second copy's footer would submit the first
  form: render each partial once per page (`_board_create_form` takes `id_prefix` for a second copy).
- **Template overrides** of the dialog partials (`_add_task_modal`, `_add_column_modal`, `_edit_column_modal`,
  `_task_members_modal`, `_task_priority_modal`, `_task_links_modal`, `_column_sets_dialogs`,
  `_task_dependencies_section`, `_task_time_section`, `_task_subtask_import`, `_import_help`,
  `_connection_unlink_dialog`, `_connection_mass_archive`, `index.html.twig`'s New board) keep rendering their old
  markup; with the new CSS their actions inside the body scroll with it. Compare them with the new partials and move
  the actions into the footer.

## To 1.25.2

From **1.25.1**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema change; the default output is unchanged. New option `sync.badge.connect_link` (default `true`): a host that
copied `_connection_badge.html.twig` only to drop the *Connect provider* link of an unlinked board can delete its copy
(and its `templates.connection_badge` setting) and set:

```yaml
nowo_task_board:
    sync:
        badge:
            connect_link: false
```

## To 1.25.1

From **1.25.0**:

```bash
composer update nowo-tech/task-board-bundle
```

No schema or configuration change. The full task page now wraps its content in `<div class="nowo-task-page" data-task-id="…">`, a stable hook for integrations such as the TimeTrack browser extension.

## To 1.25.0

From **1.24.0**: `composer update nowo-tech/task-board-bundle`. **Every host** gets one schema change: the task creator
and the comment author survive the deletion of their account ([below](#schema-change-for-every-host-task-creator-and-comment-author-audit-fp-m1)).
Hosts **without** `sync.enabled` get no other schema change; the new `import_tasks` access decision below also applies
to them.

### Behaviour changes for sync hosts

1. **Original creation date.** A task the sync creates gets the provider's creation date as `Task::createdAt`
   (accepted between 2000-01-01 and now + 5 min, else now). Tasks written by 1.23 / 1.24 get it once, with their
   creator, on their next fetch (back-fill, no conflict note).
2. **No author prefix on new comments.** New imported comments are written without the `**name** (ClickUp):` line; the
   templates render *name (ClickUp)* from the person reference, and the comment keeps the ClickUp date. Run the
   one-off legacy migrator for comments written before (below).
3. **Verified e-mails only (`sync.people.require_verified_email: true`, default).** An e-mail match is applied
   automatically only when the user is verified: the host resolver says so, and `DefaultSyncPersonResolver` reads
   `isVerified()` when the user class has it. **A user class without `isVerified()` now gets *suggested* matches**,
   which need a confirmation (`applyMapping()` with a `PersonMappingDecision::CONFIRM` decision). Set the option to `false` for 1.23 parity.
4. **Projection rule.** A mapped user who cannot view the board (`canViewBoard()`) is no longer written as creator,
   assignee, watcher or comment author: the run's actor is written plus the person reference, and the person is listed
   as *Also assigned in ClickUp*. A mapping never grants access.

### Import access decision (every host)

File imports (into a board or under a task) and `canManageBoardConnection()` now also dispatch `BOARD_ACCESS_CHECK`
with the action `BoardAccessCheckEvent::ACTION_IMPORT_TASKS` (`import_tasks`). It is **granted by default**, so nothing
changes unless a listener denies it. To make importing a narrower power (e.g. Beacon's `project.tasks.import`, Full /
Owner only, on a general board only its owner), deny that action in your listener:

```php
if ($event->getAction() === BoardAccessCheckEvent::ACTION_IMPORT_TASKS && !$this->canImport($event->getSubject(), $event->getBoard())) {
    $event->deny();
}
```

A listener that denies every action without reading `getAction()` already denied imports; one that grants every
action leaves imports granted, as today. Refused file imports answer 403; the connection pages answer 404 as before.

### Schema change for every host: task creator and comment author (audit FP-M1)

`task_board_tasks.creator_id` and `task_board_task_comments.author_id` become **nullable with `ON DELETE SET NULL`**
(they were `NOT NULL … ON DELETE CASCADE`), and each row keeps the name it was written with in `creator_name` /
`author_name` (`VARCHAR(180)`, `UserLabel::of()` of the user). **Deleting a user no longer deletes the tasks they
created (with their subtasks) or their comments**: the reference becomes null and the UI shows the kept name.
`Task::getCreator()` and `TaskComment::getAuthor()` now return `?object`; new `getCreatorName()` / `getAuthorName()`.
Code that reads the creator or author must handle null.

**Boards and task documents too** (audit FP-L7): `task_board_boards.creator_id` and
`task_board_task_documents.creator_id` get the same change (nullable, `ON DELETE SET NULL`, `creator_name`). Deleting
the account of a board's creator no longer deletes the board with everyone's tasks. `TaskBoard::getCreator()` and
`TaskDocument::getCreator()` return `?object`; new `getCreatorName()`. A board without creator is managed by
`security.manage_roles` holders and the `BOARD_ACCESS_CHECK` listeners (the creator default no longer applies).

Run `doctrine:migrations:diff` (or `schema:update --dump-sql`); it must propose only the statements below. Replace
`<user_table>` with the table of `user_class`, add `table_prefix` to the table names when you set one, and keep your
user id type for `creator_id` / `author_id`.

MySQL / MariaDB:

```sql
ALTER TABLE task_board_tasks DROP FOREIGN KEY FK_B4902F8E61220EA6;
ALTER TABLE task_board_tasks ADD creator_name VARCHAR(180) DEFAULT NULL, CHANGE creator_id creator_id INT DEFAULT NULL;
ALTER TABLE task_board_tasks ADD CONSTRAINT FK_B4902F8E61220EA6 FOREIGN KEY (creator_id) REFERENCES <user_table> (id) ON DELETE SET NULL;
ALTER TABLE task_board_task_comments DROP FOREIGN KEY FK_BC3E8197F675F31B;
ALTER TABLE task_board_task_comments ADD author_name VARCHAR(180) DEFAULT NULL, CHANGE author_id author_id INT DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD CONSTRAINT FK_BC3E8197F675F31B FOREIGN KEY (author_id) REFERENCES <user_table> (id) ON DELETE SET NULL;
ALTER TABLE task_board_boards DROP FOREIGN KEY FK_97612D9961220EA6;
ALTER TABLE task_board_boards ADD creator_name VARCHAR(180) DEFAULT NULL, CHANGE creator_id creator_id INT DEFAULT NULL;
ALTER TABLE task_board_boards ADD CONSTRAINT FK_97612D9961220EA6 FOREIGN KEY (creator_id) REFERENCES <user_table> (id) ON DELETE SET NULL;
ALTER TABLE task_board_task_documents DROP FOREIGN KEY FK_17831DAE61220EA6;
ALTER TABLE task_board_task_documents ADD creator_name VARCHAR(180) DEFAULT NULL, CHANGE creator_id creator_id INT DEFAULT NULL;
ALTER TABLE task_board_task_documents ADD CONSTRAINT FK_17831DAE61220EA6 FOREIGN KEY (creator_id) REFERENCES <user_table> (id) ON DELETE SET NULL;
```

PostgreSQL:

```sql
ALTER TABLE task_board_tasks ADD creator_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_tasks ALTER creator_id DROP NOT NULL;
ALTER TABLE task_board_tasks DROP CONSTRAINT FK_B4902F8E61220EA6;
ALTER TABLE task_board_tasks ADD CONSTRAINT FK_B4902F8E61220EA6 FOREIGN KEY (creator_id) REFERENCES <user_table> (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
ALTER TABLE task_board_task_comments ADD author_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_task_comments ALTER author_id DROP NOT NULL;
ALTER TABLE task_board_task_comments DROP CONSTRAINT FK_BC3E8197F675F31B;
ALTER TABLE task_board_task_comments ADD CONSTRAINT FK_BC3E8197F675F31B FOREIGN KEY (author_id) REFERENCES <user_table> (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
ALTER TABLE task_board_boards ADD creator_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_boards ALTER creator_id DROP NOT NULL;
ALTER TABLE task_board_boards DROP CONSTRAINT FK_97612D9961220EA6;
ALTER TABLE task_board_boards ADD CONSTRAINT FK_97612D9961220EA6 FOREIGN KEY (creator_id) REFERENCES <user_table> (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
ALTER TABLE task_board_task_documents ADD creator_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_task_documents ALTER creator_id DROP NOT NULL;
ALTER TABLE task_board_task_documents DROP CONSTRAINT FK_17831DAE61220EA6;
ALTER TABLE task_board_task_documents ADD CONSTRAINT FK_17831DAE61220EA6 FOREIGN KEY (creator_id) REFERENCES <user_table> (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE;
```

SQLite: add the four columns, then let Doctrine rebuild the four tables for the new nullability and foreign key
(SQLite cannot alter a column or a constraint; `doctrine:migrations:diff` generates the copy / drop / rename sequence).
**Back up the database first, and run the rebuild with foreign keys off, outside a transaction** (audit FP-L6): with
`PRAGMA foreign_keys = ON` (e.g. DBAL's `EnableForeignKeys` middleware) the `DROP TABLE` of the rebuild fires the
foreign-key actions and **deletes every comment, member and dependency of the tasks and detaches all their time**. A
`PRAGMA` inside a transaction is ignored, so make that migration non-transactional (`isTransactional(): false`):

```sql
PRAGMA foreign_keys = OFF;
ALTER TABLE task_board_tasks ADD COLUMN creator_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_task_comments ADD COLUMN author_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_boards ADD COLUMN creator_name VARCHAR(180) DEFAULT NULL;
ALTER TABLE task_board_task_documents ADD COLUMN creator_name VARCHAR(180) DEFAULT NULL;
-- then the table rebuild generated by doctrine:migrations:diff (creator_id / author_id NULL, ON DELETE SET NULL)
PRAGMA foreign_keys = ON;
PRAGMA foreign_key_check; -- must return no row
```

The same release adds an index for due-date scans of open tasks (KIT-74), on every platform:

```sql
CREATE INDEX task_board_tasks_board_open_due_idx ON task_board_tasks (board_id, completed_at, due_at);
```

Optional back-fill of the names of existing rows: one portable correlated `UPDATE` per table (MySQL, MariaDB,
PostgreSQL and SQLite; audit FP-I14). Replace `<user_table>` and use your user table's display column instead of
`email` when you have one. `detachUser()` fills a missing name itself before it detaches a user:

```sql
UPDATE task_board_tasks SET creator_name = (SELECT u.email FROM <user_table> u WHERE u.id = task_board_tasks.creator_id) WHERE creator_name IS NULL AND creator_id IS NOT NULL;
UPDATE task_board_task_comments SET author_name = (SELECT u.email FROM <user_table> u WHERE u.id = task_board_task_comments.author_id) WHERE author_name IS NULL AND author_id IS NOT NULL;
UPDATE task_board_boards SET creator_name = (SELECT u.email FROM <user_table> u WHERE u.id = task_board_boards.creator_id) WHERE creator_name IS NULL AND creator_id IS NOT NULL;
UPDATE task_board_task_documents SET creator_name = (SELECT u.email FROM <user_table> u WHERE u.id = task_board_task_documents.creator_id) WHERE creator_name IS NULL AND creator_id IS NOT NULL;
```

The display value is cut to 180 characters by the bundle, not by this SQL: keep the column you copy within that
length (e-mails are).

### Schema change with `sync.enabled: true` only

Run `php bin/console doctrine:migrations:diff` and review it. The diff must contain exactly the statements below
(MySQL 8 / MariaDB, without `table_prefix`; `<users>` / `<user pk>` as in [To 1.23.0](#schema-change-with-syncenabled-true-only-the-sync-tables)).
No data is rewritten at migration time: existing items get `backfill_level = 0` and `item_kind = 'task'`, existing
connections `directory_id = NULL` (the next run attaches a directory) and `source_type = 'list'`.

Reference DDL (MySQL 8 / MariaDB, without `table_prefix`; `<user pk>` is your user key type):

```sql
CREATE TABLE task_board_sync_directories (
  id VARCHAR(36) NOT NULL, provider VARCHAR(32) NOT NULL, scope_key VARCHAR(64) NOT NULL,
  workspace_id VARCHAR(64) NOT NULL, reviewed_at DATETIME DEFAULT NULL, reviewed_by_id <user pk> DEFAULT NULL,
  anonymous_counter INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL,
  UNIQUE INDEX uniq_task_board_sync_directories (provider, scope_key, workspace_id), PRIMARY KEY (id)
);
CREATE TABLE task_board_sync_people (
  id VARCHAR(36) NOT NULL, directory_id VARCHAR(36) NOT NULL, provider_user_id VARCHAR(64) NOT NULL,
  name VARCHAR(120) NOT NULL, email VARCHAR(254) DEFAULT NULL, email_normalized VARCHAR(254) DEFAULT NULL,
  remote_role VARCHAR(16) DEFAULT NULL, mapping VARCHAR(16) NOT NULL,
  mapped_user_id <user pk> DEFAULT NULL, suggested_user_id <user pk> DEFAULT NULL, mapped_by_id <user pk> DEFAULT NULL,
  mapped_at DATETIME DEFAULT NULL, first_seen_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL,
  email_changed_at DATETIME DEFAULT NULL, anonymised_at DATETIME DEFAULT NULL, seen_kinds SMALLINT DEFAULT 0 NOT NULL,
  reassign_id VARCHAR(36) DEFAULT NULL, reassign_to_user_id <user pk> DEFAULT NULL, reassign_external TINYINT(1) DEFAULT 0 NOT NULL,
  UNIQUE INDEX uniq_task_board_sync_people_dir_remote (directory_id, provider_user_id),
  INDEX idx_task_board_sync_people_dir_mapping (directory_id, mapping),
  INDEX idx_task_board_sync_people_mapped (mapped_user_id),
  INDEX idx_task_board_sync_people_dir_email (directory_id, email_normalized), PRIMARY KEY (id)
);
CREATE TABLE task_board_sync_members (
  id VARCHAR(36) NOT NULL, item_id VARCHAR(36) NOT NULL, task_member_id VARCHAR(36) NOT NULL,
  person_id VARCHAR(36) NOT NULL, member_role VARCHAR(32) NOT NULL, created_at DATETIME NOT NULL,
  UNIQUE INDEX uniq_task_board_sync_members_member (task_member_id),
  INDEX idx_task_board_sync_members_person (person_id), PRIMARY KEY (id)
);
ALTER TABLE task_board_connections ADD directory_id VARCHAR(36) DEFAULT NULL,
  ADD source_type VARCHAR(8) DEFAULT 'list' NOT NULL, ADD source_id VARCHAR(128) DEFAULT NULL,
  ADD status_column_map JSON DEFAULT NULL;
ALTER TABLE task_board_sync_items
  ADD creator_person_id VARCHAR(36) DEFAULT NULL, ADD unmatched_people JSON DEFAULT NULL,
  ADD backfill_level SMALLINT DEFAULT 0 NOT NULL, ADD item_kind VARCHAR(16) DEFAULT 'task' NOT NULL;
ALTER TABLE task_board_sync_comments ADD author_person_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_sync_runs ADD time_mode VARCHAR(16) DEFAULT NULL;
-- FKs: people.directory_id → directories ON DELETE CASCADE; members.person_id → people CASCADE;
-- sync_items.creator_person_id / sync_comments.author_person_id → people SET NULL; every user FK SET NULL;
-- connections.directory_id → directories SET NULL; members.item_id → sync_items CASCADE;
-- members.task_member_id → task_board_task_members CASCADE.
```

PostgreSQL / SQLite: the same with `TIMESTAMP(0) WITHOUT TIME ZONE` / `BOOLEAN` / `JSON` (`TEXT` on SQLite). Rollback:
drop the new tables and columns (1.24 ignores them).

The exact diff `doctrine:migrations:diff` produces from 1.24 on MySQL 8 (DBAL 4; `app_user` / `INT` stand for your user
table and key; Doctrine adds its own `IDX_…` / `FK_…` names next to the named indexes; the schema adoption test
`SyncSchemaPeopleTest` asserts it):

```sql
CREATE TABLE task_board_sync_people (id VARCHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, email VARCHAR(254) DEFAULT NULL, email_normalized VARCHAR(254) DEFAULT NULL, remote_role VARCHAR(16) DEFAULT NULL, mapping VARCHAR(16) NOT NULL, mapped_at DATETIME DEFAULT NULL, first_seen_at DATETIME NOT NULL, last_seen_at DATETIME NOT NULL, email_changed_at DATETIME DEFAULT NULL, anonymised_at DATETIME DEFAULT NULL, seen_kinds SMALLINT DEFAULT 0 NOT NULL, reassign_id VARCHAR(36) DEFAULT NULL, reassign_external TINYINT DEFAULT 0 NOT NULL, provider_user_id VARCHAR(64) NOT NULL, directory_id VARCHAR(36) NOT NULL, mapped_user_id INT DEFAULT NULL, suggested_user_id INT DEFAULT NULL, mapped_by_id INT DEFAULT NULL, reassign_to_user_id INT DEFAULT NULL, INDEX idx_task_board_sync_people_dir_mapping (directory_id, mapping), INDEX idx_task_board_sync_people_dir_email (directory_id, email_normalized), INDEX idx_task_board_sync_people_mapped (mapped_user_id), UNIQUE INDEX uniq_task_board_sync_people_dir_remote (directory_id, provider_user_id), INDEX IDX_AB1F29D72C94069F (directory_id), INDEX IDX_AB1F29D7E5678C70 (suggested_user_id), INDEX IDX_AB1F29D72C770F2E (mapped_by_id), INDEX IDX_AB1F29D771DD50E1 (reassign_to_user_id), PRIMARY KEY (id));
CREATE TABLE task_board_sync_directories (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, reviewed_at DATETIME DEFAULT NULL, anonymous_counter INT DEFAULT 0 NOT NULL, provider VARCHAR(32) NOT NULL, scope_key VARCHAR(64) NOT NULL, workspace_id VARCHAR(64) NOT NULL, reviewed_by_id INT DEFAULT NULL, UNIQUE INDEX uniq_task_board_sync_directories (provider, scope_key, workspace_id), INDEX IDX_65959EB6FC6B21F1 (reviewed_by_id), PRIMARY KEY (id));
CREATE TABLE task_board_sync_members (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, member_role VARCHAR(32) NOT NULL, item_id VARCHAR(36) NOT NULL, task_member_id VARCHAR(36) NOT NULL, person_id VARCHAR(36) NOT NULL, INDEX idx_task_board_sync_members_person (person_id), UNIQUE INDEX uniq_task_board_sync_members_member (task_member_id), INDEX IDX_8F991936126F525E (item_id), PRIMARY KEY (id));
ALTER TABLE task_board_sync_people ADD CONSTRAINT FK_AB1F29D72C94069F FOREIGN KEY (directory_id) REFERENCES task_board_sync_directories (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_people ADD CONSTRAINT FK_AB1F29D763D4A474 FOREIGN KEY (mapped_user_id) REFERENCES app_user (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_people ADD CONSTRAINT FK_AB1F29D7E5678C70 FOREIGN KEY (suggested_user_id) REFERENCES app_user (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_people ADD CONSTRAINT FK_AB1F29D72C770F2E FOREIGN KEY (mapped_by_id) REFERENCES app_user (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_people ADD CONSTRAINT FK_AB1F29D771DD50E1 FOREIGN KEY (reassign_to_user_id) REFERENCES app_user (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_directories ADD CONSTRAINT FK_65959EB6FC6B21F1 FOREIGN KEY (reviewed_by_id) REFERENCES app_user (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_members ADD CONSTRAINT FK_8F991936126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_members ADD CONSTRAINT FK_8F991936ABD1EAF FOREIGN KEY (task_member_id) REFERENCES task_board_task_members (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_members ADD CONSTRAINT FK_8F991936217BBB47 FOREIGN KEY (person_id) REFERENCES task_board_sync_people (id) ON DELETE CASCADE;
ALTER TABLE task_board_connections ADD source_type VARCHAR(8) DEFAULT 'list' NOT NULL, ADD source_id VARCHAR(128) DEFAULT NULL, ADD status_column_map JSON DEFAULT NULL, ADD directory_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_connections ADD CONSTRAINT FK_947E513B2C94069F FOREIGN KEY (directory_id) REFERENCES task_board_sync_directories (id) ON DELETE SET NULL;
CREATE INDEX IDX_947E513B2C94069F ON task_board_connections (directory_id);
ALTER TABLE task_board_sync_items ADD unmatched_people JSON DEFAULT NULL, ADD backfill_level SMALLINT DEFAULT 0 NOT NULL, ADD item_kind VARCHAR(16) DEFAULT 'task' NOT NULL, ADD creator_person_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_sync_items ADD CONSTRAINT FK_3BD8DF5AD895820F FOREIGN KEY (creator_person_id) REFERENCES task_board_sync_people (id) ON DELETE SET NULL;
CREATE INDEX IDX_3BD8DF5AD895820F ON task_board_sync_items (creator_person_id);
ALTER TABLE task_board_sync_runs ADD time_mode VARCHAR(16) DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD author_person_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F59A9F6C6E FOREIGN KEY (author_person_id) REFERENCES task_board_sync_people (id) ON DELETE SET NULL;
CREATE INDEX IDX_BDECD5F59A9F6C6E ON task_board_sync_comments (author_person_id);
```

### After the update (sync hosts)

- **Legacy comments (one-off).** Call `TaskSyncCommentLegacyAuthorMigrator::migrate($connection, $batchSize,
  $afterId)` per connection, again with the returned `MigrateReport::$lastId` until `$done`. A comment whose prefix name matches exactly
  one person of the directory loses the line and points at the person; others stay unchanged. Idempotent.
- **People resolver.** Implement `SyncPersonResolverInterface` and set `sync.people.resolver` to share one directory
  per tenant scope and to supply `verified` (see [sync.md](sync.md#people-directory-since-125)).
- **Account erasure: required order.** Since this release the creator of a board, a task and a task document and the
  author of a comment are `ON DELETE SET NULL` with a name snapshot (audits FP-M1 / FP-L7): deleting a user deletes
  no board, task, subtask, document or comment. Still deleted with the user (by `ON DELETE CASCADE`): their task and
  team **memberships** (the rows, not the tasks). Since 1.27.0 their manual time entries stay, and since 1.28.0 their change-history entries stay too. `detachUser()` detaches every board,
  task, document and comment of the user, also on unlinked boards and for content never synced; with
  `anonymise: true` it also clears the name snapshots. **A user deleted without `detachUser()` keeps their name
  (by default the e-mail, from `UserLabel`) in `creator_name` / `author_name`** (audit FP-I11): run `detachUser()`
  with `anonymise: true` first when the name must go, or clear those columns by the old label yourself. Erase in this
  order:
  1. Stop syncs for the user (revoke or unlink their provider tokens) and run `detachUser()` there, so a run in
     progress cannot re-project them.
  2. `TaskSyncPeopleReassigner::detachUser($user, $actor, anonymise: <host policy>)`, repeated with its cursor until
     it is done: creator, comments and sync members move off the user while the user row still exists; then every
     board, task, document and comment of the user is detached (counts in `ReassignReport::$boards`, `$documents`,
     `$creators`, `$comments`). Hosts without `sync.enabled` rely on `ON DELETE SET NULL` (names kept).
  3. TimeTrack ≥ 1.15: `FormerPersonTimeEntries::anonymiseUser($user)` keeps the time and clears the person, or `release($user, $name)` keeps it under a
     name. Never call `ImportedTimeEntryWriter::removeForUser()` here: it deletes tracked time, which the owner rule forbids (corrected in 1.28.0). Below TimeTrack 1.15, leave
     the entries to that bundle's own rule. Then the other TimeTrack erasers.
  4. The host's other erasers.
  5. The user delete last.
  `detachUser()` is idempotent: calling it from both the token eraser and the account chain is safe.
- **Access to imported tasks follows board access.** When a user loses board access, the projected rows stay; they
  stop granting access only if your access checker denies non-members (`BOARD_ACCESS_CHECK` / `TASK_ACCESS_CHECK`).
  The bundle's default participant rule still grants a task's creator and members: a host whose checker does not deny
  non-members should call `reassign($person, null)` (to external) when it wants the content detached. When someone
  gains access, call `TaskSyncPeopleProjector::reprojectForUser($user)` from your membership events.
- **Tracked time.** Nothing is imported until you set `sync.time_entries.sink` and pass `timeEntries: true`; the bundle
  never writes TimeTrack itself. TaskBoard 1.25 works with TimeTrack 1.10; the imported-time total listener needs
  TimeTrack ≥ 1.11.
- **Deleting tasks or boards keeps all time** (owner rule): manual `TaskTimeEntry` rows are detached, TimeTrack
  entries (imported ones included) are untouched. Imported time is deleted only by an explicit manager action
  (spec 208 FR-017), never as a side effect.
- **Only mapped people's time reaches the sink** (audit FP-I2). Entries of people not mapped to a user (`unmatched`,
  `suggested`, `external`, anonymised) are counted in `SyncReport::$time->skippedUnmapped` and never handed to
  `ImportedTimeEntrySinkInterface`. Auto-matching trusts the provider's e-mail: a host that wants imported time only
  for human decisions also checks `$candidate->person->getMapping() === TaskSyncPersonMapping::Manual` in its sink.
- **Unlinking takes the sync lock** (audit FP-L5). `TaskBoardSyncService::unlink()` (and the board eraser, which
  unlinks first) throws `Sync\Exception\SyncBusyException` while a run holds the board's lock; nothing changes. Cancel
  the run (`requestCancel()`) and retry. The connection page shows *Another sync is running*. The unlink is one
  transaction: the connection, its sync rows and the directory prune go together.
- **Checklist subtasks count against your quota** (audit FP-L1). New checklist subtasks go through
  `sync.limit_checker` and `sync.checklists.max_items_per_run` (default 2000). What is held back (warnings
  `checklist_items_capped` / `checklist_items_refused`) is created by a later run.
- **`templates.connection_badge` now applies** to the board, list and Gantt headers (they included the bundle's
  partial by its path). A host that copied `_connection_badge.html.twig` into `templates/bundles/` keeps working; one
  that set the option now gets its template there. Twig global `nowo_task_board_connection_badge_template`.
- **Time phase budget** (audit FP-L4). `sync.time_entries.max_calls_per_run` (default 500) bounds the requests of one
  slice, splits included. A dense window is delivered split by split and the cursor keeps the split position
  (`SyncCursor::$timeSplitStart` / `$timeSplitSeconds`): the budget, a deadline or a rate limit resume from the last
  delivered split (warning `time_paused`). The sink may now get several `accept()` calls for one window and chunk;
  `$windowComplete` is true on the last one.

### Board eraser, imported-time totals and audit fixes (every host)

No schema change and no required configuration for this part.

- **Empty or delete a board without losing time.** `Nowo\TaskBoardBundle\Service\TaskBoardEraser::emptyBoard($board,
  $actor)` / `deleteBoard(...)` return an `EraseProgress`; call again with `$progress->cursor` until `done` (a Messenger
  handler can carry `EraseCursor::toArray()` / `fromArray()`). The actor needs
  `TaskBoardResourceAccessChecker::canManageBoard()`: the board creator or a `security.manage_roles` holder by default;
  a `BOARD_ACCESS_CHECK` listener decides the action `BoardAccessCheckEvent::ACTION_MANAGE` (`'manage'`). A listener
  that grants every action without looking at `getAction()` now also lets those users erase boards.
- **The erase cursor is signed; keep it server-side** (audit FP-L3). Pass back the cursor the eraser returned (or
  `EraseCursor::fromArray($cursor->toArray())`, which keeps the `signature`), for the same board, the same actor and the
  same operation; carry it in a Messenger message or the server session, never through a browser. An unsigned cursor (one
  built with `new EraseCursor(...)`), an altered one, or one of another board, actor or operation is refused with
  `Nowo\TaskBoardBundle\Exception\InvalidEraseCursorException` before anything is touched: start a fresh run with
  `$cursor = null` instead. The container signs with `%kernel.secret%`, so changing the secret invalidates running
  cursors. Code that builds `TaskBoardEraser` by hand should pass `cursorSecret:`; without it a random per-instance key
  is used and cursors resume only through that instance.
- **Erase cursors expire and belong to one run** (audit FP-I9). A cursor older than `$cursorTtlSeconds` (new optional
  `TaskBoardEraser` argument, default 3600 seconds) is refused with `InvalidEraseCursorException` (`expired()`): start
  again with `$cursor = null`; the tasks already erased stay erased. A cursor of a run that already finished, or whose
  anchor task was deleted between slices, is refused the same way. `BoardErasedEvent::$runId` identifies the run in
  your audit row. When the board is empty, the last slice now finishes in the same call instead of returning one more
  cursor.
- **Your `TASK_ERASED` listener must not delete time.** Remove the task's stored files (`attachmentRefs`), mentions or
  search entries; manual entries are detached and TimeTrack entries keep their task id and snapshots. Imported time is
  deleted only by an explicit manager action in TimeTrack (`ImportedTimeEntryWriter::remove*()`), never on a task or
  board delete.
- **Orphan removal is gone on `TaskBoard::$tasks`** (audit FA-L1). Code that deleted a task with
  `$board->getTasks()->removeElement($task)` must call `$entityManager->remove($task)` instead (the board's `remove`
  cascade is unchanged).
- **Erasure of task titles kept on detached time** (audit FA-L2 / EX-D2): since 1.23.2 deleting a task no longer erases
  its title from the manual time entries logged on it. A host that must honour an erasure request calls
  `TaskTimeEntrySnapshotPurger::purge($boardId, $loggedBefore)` (both optional), which clears the title and external id
  snapshots of detached entries and keeps the minutes, date, user and board id.
- **Task totals with imported time.** With TimeTrack ≥ 1.11 `ImportedTimeAggregatorListener` is registered
  automatically and keeps `total_time_seconds` in step with imported entries; with TimeTrack 1.10 nothing changes.
- **Web sync requests need a readable user id** (audit EX-D1): a user class whose `getId()` is missing or not scalar /
  `Stringable` gets 403 on link, refresh and progress instead of a run as the board's linker.

## To 1.24.0

From **1.23.2** (on 1.23.1 or older, apply [To 1.23.2](#to-1232) first, it has a schema
change): `composer update nowo-tech/task-board-bundle`; no schema change, no required configuration.

- **Single-board tenancy (`tenancy.single_board`).** The tenant's first board is created on the index only for a user
  the create check accepts; others see the empty index.
- **Invalid New board answers 422** (`Cache-Control: no-store, private`). A host listener that rewrote the create redirect (e.g. adding `?new=1` and a flash
  to the index redirect) is no longer needed and no longer fires: an invalid form is now a `422` page with the dialog
  open, values and errors kept. Remove such listeners. Tests that expected a redirect for an invalid form expect `422`.
- **Index page.** `manage/index.html.twig` is now a list page with a *New board* dialog. Overrides of the
  `nowo_task_board_toolbar` block keep working; a page that replaced the whole `body` block can drop its copy and fill
  `index_actions`, `index_board_item` or `index_empty` instead. The template gets `canCreateBoard`, `boardFormFallback`
  and `openCreateBoard` (an override that renders `boardForm` itself is unaffected). The create form is no longer
  shown to users the create check refuses.
- **Tenant-aware create check (opt-in).** To decide "may create a board in this tenant", implement
  `Nowo\TaskBoardBundle\Security\TenantAwareTaskBoardAccessCheckerInterface` in the `security.access_checker` service
  and drop any request listener on the create route. Checkers implementing only `TaskBoardAccessCheckerInterface` keep
  working unchanged.
- **Default view (opt-in).** Set `board.default_view_resolver` to a `TaskBoardDefaultViewResolverInterface` service and
  drop any `kernel.request` redirect of the board route. Links that must open the board view add `?view=board`.
- **Dialog header (opt-in).** `board.create_dialog_header: X-…` answers an invalid create from a host dialog with only
  `manage/_board_create_form.html.twig` (`422`).
- **Import help anchor (opt-in).** Add `anchor_from: source` to `help_link` / `nowo_task_board_import_help_link`; a
  template override that only kept the link's anchor on the selected source (e.g. `_task_subtask_import.html.twig`)
  can go.
- **Sync actor (security, `sync.enabled` only).** The default actor resolver now refuses a disabled user
  (`isEnabled()` false) and does not fall back to the board's linker when the named user is refused: such runs end with
  no actor instead of acting as that person. **The 1.23 fallback is gone for named actors:** a request that names an
  actor id that no longer resolves (deleted or erased user) or whose lookup fails is refused too; only runs without an
  actor id (console, schedules that pass none) act as the user who linked the board. A Messenger handler must resolve
  the actor with `SyncActorResolverInterface::actorFor($board, $actorId)` and stop on `null` (see
  [sync.md](sync.md#running-it-in-the-background)); loading the user itself bypasses the refusal. To add the host's own account checks (e.g. anonymised users), set
  `sync.actor_checker` to a `UserCheckerInterface` service (e.g. `security.user_checker.main`); a custom
  `sync.actor_resolver` (such as a host wrapper doing the same) keeps working and can be dropped once the default covers
  its rules.
- `js/task-board.js` and `css/task-board.css` changed: run `assets:install` (or your asset pipeline) after updating.

## To 1.23.2

From **1.23.1**:

```bash
composer update nowo-tech/task-board-bundle
```

### Time entries survive their task

From **1.23.x**. Deleting a task used to delete its manual time entries (`task_board_task_time_entries`); it now
detaches them (`task_id` = NULL) and keeps the task title, board id and external id as snapshots. **Every host must run
a migration** — generate one (`php bin/console doctrine:migrations:diff`, then `doctrine:migrations:migrate`) and add the
backfill below to it, or apply the SQL below. It assumes the default `table_prefix` (`task_board_`); replace the names if
you configured another one. `FK_180A3E3A8DB60186` is the name Doctrine generates for `task_id`; check yours
(`SHOW CREATE TABLE` / `\d`) if the table was created another way.

MySQL / MariaDB:

```sql
ALTER TABLE task_board_task_time_entries DROP FOREIGN KEY FK_180A3E3A8DB60186;
ALTER TABLE task_board_task_time_entries ADD task_title_snapshot VARCHAR(255) DEFAULT NULL, ADD board_id_snapshot VARCHAR(36) DEFAULT NULL, ADD task_external_id VARCHAR(128) DEFAULT NULL, CHANGE task_id task_id VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_task_time_entries ADD CONSTRAINT FK_180A3E3A8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL;

-- Backfill the snapshots of the existing rows.
UPDATE task_board_task_time_entries e
    INNER JOIN task_board_tasks t ON t.id = e.task_id
    SET e.task_title_snapshot = t.title, e.board_id_snapshot = t.board_id
    WHERE e.task_title_snapshot IS NULL;
UPDATE task_board_task_time_entries e
    INNER JOIN (SELECT task_id, MIN(external_id) AS external_id FROM task_board_task_links
                WHERE import_source IS NOT NULL AND external_id IS NOT NULL GROUP BY task_id) l ON l.task_id = e.task_id
    SET e.task_external_id = l.external_id
    WHERE e.task_external_id IS NULL;
```

PostgreSQL:

```sql
ALTER TABLE task_board_task_time_entries DROP CONSTRAINT FK_180A3E3A8DB60186;
ALTER TABLE task_board_task_time_entries ADD task_title_snapshot VARCHAR(255) DEFAULT NULL;
ALTER TABLE task_board_task_time_entries ADD board_id_snapshot VARCHAR(36) DEFAULT NULL;
ALTER TABLE task_board_task_time_entries ADD task_external_id VARCHAR(128) DEFAULT NULL;
ALTER TABLE task_board_task_time_entries ALTER task_id DROP NOT NULL;
ALTER TABLE task_board_task_time_entries ADD CONSTRAINT FK_180A3E3A8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL NOT DEFERRABLE;

-- Backfill the snapshots of the existing rows.
UPDATE task_board_task_time_entries e
    SET task_title_snapshot = t.title, board_id_snapshot = t.board_id
    FROM task_board_tasks t
    WHERE t.id = e.task_id AND e.task_title_snapshot IS NULL;
UPDATE task_board_task_time_entries e
    SET task_external_id = l.external_id
    FROM (SELECT task_id, MIN(external_id) AS external_id FROM task_board_task_links
          WHERE import_source IS NOT NULL AND external_id IS NOT NULL GROUP BY task_id) l
    WHERE l.task_id = e.task_id AND e.task_external_id IS NULL;
```

SQLite (a foreign key cannot be altered: the table is rebuilt; `<users>` is the table of your `user_class`, and
`FK_180A3E3AA76ED395` / `IDX_180A3E3AA76ED395` the generated names for `user_id`):

```sql
PRAGMA foreign_keys = OFF;
BEGIN;
CREATE TABLE task_board_task_time_entries_new (id VARCHAR(36) NOT NULL, task_title_snapshot VARCHAR(255) DEFAULT NULL, board_id_snapshot VARCHAR(36) DEFAULT NULL, task_external_id VARCHAR(128) DEFAULT NULL, minutes INTEGER NOT NULL, logged_at DATETIME NOT NULL, description VARCHAR(512) DEFAULT NULL, task_id VARCHAR(36) DEFAULT NULL, user_id INTEGER NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_180A3E3A8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_180A3E3AA76ED395 FOREIGN KEY (user_id) REFERENCES <users> (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE);
-- Copy the rows and backfill the snapshots in one go.
INSERT INTO task_board_task_time_entries_new (id, task_title_snapshot, board_id_snapshot, task_external_id, minutes, logged_at, description, task_id, user_id)
    SELECT e.id, t.title, t.board_id,
           (SELECT MIN(l.external_id) FROM task_board_task_links l WHERE l.task_id = e.task_id AND l.import_source IS NOT NULL AND l.external_id IS NOT NULL),
           e.minutes, e.logged_at, e.description, e.task_id, e.user_id
    FROM task_board_task_time_entries e LEFT JOIN task_board_tasks t ON t.id = e.task_id;
DROP TABLE task_board_task_time_entries;
ALTER TABLE task_board_task_time_entries_new RENAME TO task_board_task_time_entries;
CREATE INDEX IDX_180A3E3A8DB60186 ON task_board_task_time_entries (task_id);
CREATE INDEX IDX_180A3E3AA76ED395 ON task_board_task_time_entries (user_id);
COMMIT;
PRAGMA foreign_keys = ON;
```

SQLite applies `ON DELETE SET NULL` only with `PRAGMA foreign_keys = ON` on the connection; deletes through the ORM
detach the entries either way.

What changes for host code:

- **Queries over time entries must not inner-join the task.** A detached entry has `task_id` = NULL: a timesheet,
  report or export that does `INNER JOIN task_board_tasks` (DQL `JOIN e.task t`) silently drops it. Use a left join
  (`LEFT JOIN e.task t`) and read the title / board from `TaskTimeEntry::getTaskTitle()` / `getBoardId()` (live values,
  or the snapshots once the task is gone), or the `task_title_snapshot` / `board_id_snapshot` columns in SQL. Filter a
  board's time on `board_id_snapshot` (with `t.board_id` as a fallback for rows you did not backfill) instead of
  `t.board_id` alone.
- `TaskTimeEntry::getTask()` returns `?Task`: guard every `$entry->getTask()->…` (Twig: `entry.task.title` on a
  detached entry renders empty — use `entry.taskTitle`).
- The bundle's own pages read entries only through `task.timeEntries` (the task detail), so they never meet a detached
  entry.
- `TaskTimeEntryRepositoryInterface` gained `remove(TaskTimeEntry $entry): void`, and `TaskTimeLogger` takes it as a
  third constructor argument (autowired; only hosts that build the logger or implement the interface themselves must
  adapt). `Task::removeTimeEntry()` no longer deletes the entry on flush (no orphan removal): delete it with the
  repository.
- Deleting a board (`TaskBoardRepositoryInterface::remove()`) keeps the time of its tasks the same way.
- TimeTrackBundle's `TimeEntry` (timers) already kept `task_title_snapshot` / `board_id_snapshot` and survived the
  task; manual entries now behave the same.

## To 1.23.1

From **1.23.0**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.23.0

From **1.22.x** (run the 1.22.0 migration and backfill first if you come from 1.21 or older):

```bash
composer update nowo-tech/task-board-bundle
```

`symfony/http-client` is now required (Composer installs it). Generate and run a migration
(`php bin/console doctrine:migrations:diff`, then `doctrine:migrations:migrate`), or apply the SQL below. It assumes the
default `table_prefix` (`task_board_`); replace the names if you configured another one.

### Schema change for every host: archived tasks

MySQL / MariaDB:

```sql
ALTER TABLE task_board_tasks ADD archived_at DATETIME DEFAULT NULL, ADD archive_reason VARCHAR(16) DEFAULT NULL;
CREATE INDEX task_board_tasks_board_archived_idx ON task_board_tasks (board_id, archived_at);
```

PostgreSQL:

```sql
ALTER TABLE task_board_tasks ADD archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
ALTER TABLE task_board_tasks ADD archive_reason VARCHAR(16) DEFAULT NULL;
CREATE INDEX task_board_tasks_board_archived_idx ON task_board_tasks (board_id, archived_at);
```

Existing tasks stay active (`archived_at` is NULL). `findByBoard()`, `findByBoardWithin()`, `countByBoard()` and the
TimeTrack task list now leave archived tasks out; a custom `TaskRepositoryInterface` should do the same (and may implement
`ArchiveAwareTaskRepositoryInterface`, which imports and the sync use to see archived tasks).

### Schema change with `sync.enabled: true` only: the sync tables

These tables are mapped only when the sync is enabled. `<users>` is the table of your `user_class`, and its id type must
match (`INT` here).

MySQL / MariaDB:

```sql
CREATE TABLE task_board_connections (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, last_run_at DATETIME DEFAULT NULL, last_success_at DATETIME DEFAULT NULL, watermark DATETIME DEFAULT NULL, sync_cursor JSON DEFAULT NULL, running_run_id VARCHAR(36) DEFAULT NULL, heartbeat_at DATETIME DEFAULT NULL, provider VARCHAR(32) NOT NULL, import_scope VARCHAR(64) NOT NULL, connection_ref VARCHAR(191) NOT NULL, container_id VARCHAR(128) NOT NULL, container_label VARCHAR(255) NOT NULL, container_path JSON NOT NULL, options JSON NOT NULL, board_id VARCHAR(36) NOT NULL, created_by_id INT DEFAULT NULL, UNIQUE INDEX uniq_task_board_connections_board (board_id), INDEX IDX_947E513BB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_sync_items (id VARCHAR(36) NOT NULL, field_hashes JSON NOT NULL, conflict_hashes JSON NOT NULL, remote_archived_at DATETIME DEFAULT NULL, last_seen_run_id VARCHAR(36) DEFAULT NULL, board_id VARCHAR(36) NOT NULL, external_id VARCHAR(128) NOT NULL, remote_updated_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) DEFAULT NULL, INDEX idx_task_board_sync_items_task (task_id), UNIQUE INDEX uniq_task_board_sync_items_board_ext (board_id, external_id), INDEX IDX_3BD8DF5ADD03F01 (connection_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_sync_runs (finished_at DATETIME DEFAULT NULL, heartbeat_at DATETIME DEFAULT NULL, status VARCHAR(16) NOT NULL, cancel_requested TINYINT NOT NULL, report JSON NOT NULL, run_order BIGINT NOT NULL, id VARCHAR(36) NOT NULL, board_id VARCHAR(36) NOT NULL, run_trigger VARCHAR(16) NOT NULL, mode VARCHAR(16) NOT NULL, dry_run TINYINT NOT NULL, started_at DATETIME NOT NULL, connection_id VARCHAR(36) NOT NULL, actor_id INT DEFAULT NULL, INDEX idx_task_board_sync_runs_board (board_id, started_at), INDEX IDX_26B4BC74DD03F01 (connection_id), INDEX IDX_26B4BC7410DAF24A (actor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_sync_comments (id VARCHAR(36) NOT NULL, remote_id VARCHAR(128) NOT NULL, body_hash VARCHAR(64) NOT NULL, local_hash VARCHAR(64) NOT NULL, item_id VARCHAR(36) NOT NULL, comment_id VARCHAR(36) NOT NULL, UNIQUE INDEX uniq_task_board_sync_comments_item_remote (item_id, remote_id), INDEX IDX_BDECD5F5126F525E (item_id), INDEX IDX_BDECD5F5F8697D13 (comment_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
CREATE TABLE task_board_sync_attachments (id VARCHAR(36) NOT NULL, remote_id VARCHAR(128) NOT NULL, remote_size BIGINT DEFAULT NULL, remote_updated_at DATETIME DEFAULT NULL, stored_ref VARCHAR(191) NOT NULL, stored_url VARCHAR(2048) NOT NULL, name VARCHAR(255) NOT NULL, mime VARCHAR(127) NOT NULL, size BIGINT NOT NULL, sha256 VARCHAR(64) DEFAULT NULL, item_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) NOT NULL, link_id VARCHAR(36) DEFAULT NULL, UNIQUE INDEX uniq_task_board_sync_attachments_task_remote (task_id, remote_id), INDEX IDX_A44E84EF126F525E (item_id), INDEX IDX_A44E84EF8DB60186 (task_id), INDEX IDX_A44E84EFADA40271 (link_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_connections ADD CONSTRAINT FK_947E513BE7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE;
ALTER TABLE task_board_connections ADD CONSTRAINT FK_947E513BB03A8386 FOREIGN KEY (created_by_id) REFERENCES <users> (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_items ADD CONSTRAINT FK_3BD8DF5ADD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_items ADD CONSTRAINT FK_3BD8DF5A8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_runs ADD CONSTRAINT FK_26B4BC74DD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_runs ADD CONSTRAINT FK_26B4BC7410DAF24A FOREIGN KEY (actor_id) REFERENCES <users> (id) ON DELETE SET NULL;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F5126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F5F8697D13 FOREIGN KEY (comment_id) REFERENCES task_board_task_comments (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EF126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EF8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EFADA40271 FOREIGN KEY (link_id) REFERENCES task_board_task_links (id) ON DELETE SET NULL;
```

PostgreSQL:

```sql
CREATE TABLE task_board_connections (id VARCHAR(36) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_run_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_success_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, watermark TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, sync_cursor JSON DEFAULT NULL, running_run_id VARCHAR(36) DEFAULT NULL, heartbeat_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, provider VARCHAR(32) NOT NULL, import_scope VARCHAR(64) NOT NULL, connection_ref VARCHAR(191) NOT NULL, container_id VARCHAR(128) NOT NULL, container_label VARCHAR(255) NOT NULL, container_path JSON NOT NULL, options JSON NOT NULL, board_id VARCHAR(36) NOT NULL, created_by_id INT DEFAULT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_connections_board ON task_board_connections (board_id);
CREATE INDEX IDX_947E513BB03A8386 ON task_board_connections (created_by_id);
CREATE TABLE task_board_sync_items (id VARCHAR(36) NOT NULL, field_hashes JSON NOT NULL, conflict_hashes JSON NOT NULL, remote_archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_seen_run_id VARCHAR(36) DEFAULT NULL, board_id VARCHAR(36) NOT NULL, external_id VARCHAR(128) NOT NULL, remote_updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, connection_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_items_task ON task_board_sync_items (task_id);
CREATE UNIQUE INDEX uniq_task_board_sync_items_board_ext ON task_board_sync_items (board_id, external_id);
CREATE INDEX IDX_3BD8DF5ADD03F01 ON task_board_sync_items (connection_id);
CREATE TABLE task_board_sync_runs (finished_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, heartbeat_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, status VARCHAR(16) NOT NULL, cancel_requested BOOLEAN NOT NULL, report JSON NOT NULL, run_order BIGINT NOT NULL, id VARCHAR(36) NOT NULL, board_id VARCHAR(36) NOT NULL, run_trigger VARCHAR(16) NOT NULL, mode VARCHAR(16) NOT NULL, dry_run BOOLEAN NOT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, connection_id VARCHAR(36) NOT NULL, actor_id INT DEFAULT NULL, PRIMARY KEY (id));
CREATE INDEX idx_task_board_sync_runs_board ON task_board_sync_runs (board_id, started_at);
CREATE INDEX IDX_26B4BC74DD03F01 ON task_board_sync_runs (connection_id);
CREATE INDEX IDX_26B4BC7410DAF24A ON task_board_sync_runs (actor_id);
CREATE TABLE task_board_sync_comments (id VARCHAR(36) NOT NULL, remote_id VARCHAR(128) NOT NULL, body_hash VARCHAR(64) NOT NULL, local_hash VARCHAR(64) NOT NULL, item_id VARCHAR(36) NOT NULL, comment_id VARCHAR(36) NOT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_sync_comments_item_remote ON task_board_sync_comments (item_id, remote_id);
CREATE INDEX IDX_BDECD5F5126F525E ON task_board_sync_comments (item_id);
CREATE INDEX IDX_BDECD5F5F8697D13 ON task_board_sync_comments (comment_id);
CREATE TABLE task_board_sync_attachments (id VARCHAR(36) NOT NULL, remote_id VARCHAR(128) NOT NULL, remote_size BIGINT DEFAULT NULL, remote_updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, stored_ref VARCHAR(191) NOT NULL, stored_url VARCHAR(2048) NOT NULL, name VARCHAR(255) NOT NULL, mime VARCHAR(127) NOT NULL, size BIGINT NOT NULL, sha256 VARCHAR(64) DEFAULT NULL, item_id VARCHAR(36) NOT NULL, task_id VARCHAR(36) NOT NULL, link_id VARCHAR(36) DEFAULT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX uniq_task_board_sync_attachments_task_remote ON task_board_sync_attachments (task_id, remote_id);
CREATE INDEX IDX_A44E84EF126F525E ON task_board_sync_attachments (item_id);
CREATE INDEX IDX_A44E84EF8DB60186 ON task_board_sync_attachments (task_id);
CREATE INDEX IDX_A44E84EFADA40271 ON task_board_sync_attachments (link_id);
ALTER TABLE task_board_connections ADD CONSTRAINT FK_947E513BE7EC5785 FOREIGN KEY (board_id) REFERENCES task_board_boards (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_connections ADD CONSTRAINT FK_947E513BB03A8386 FOREIGN KEY (created_by_id) REFERENCES <users> (id) ON DELETE SET NULL NOT DEFERRABLE;
ALTER TABLE task_board_sync_items ADD CONSTRAINT FK_3BD8DF5ADD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_items ADD CONSTRAINT FK_3BD8DF5A8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE SET NULL NOT DEFERRABLE;
ALTER TABLE task_board_sync_runs ADD CONSTRAINT FK_26B4BC74DD03F01 FOREIGN KEY (connection_id) REFERENCES task_board_connections (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_runs ADD CONSTRAINT FK_26B4BC7410DAF24A FOREIGN KEY (actor_id) REFERENCES <users> (id) ON DELETE SET NULL NOT DEFERRABLE;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F5126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_comments ADD CONSTRAINT FK_BDECD5F5F8697D13 FOREIGN KEY (comment_id) REFERENCES task_board_task_comments (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EF126F525E FOREIGN KEY (item_id) REFERENCES task_board_sync_items (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EF8DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE NOT DEFERRABLE;
ALTER TABLE task_board_sync_attachments ADD CONSTRAINT FK_A44E84EFADA40271 FOREIGN KEY (link_id) REFERENCES task_board_task_links (id) ON DELETE SET NULL NOT DEFERRABLE;
```

Boards imported earlier from a ClickUp CSV or JSON file are adopted by their first sync without duplicates, through the
import links of 1.22 (`import_source` = `clickup`).

### Provider sync (opt-in)

Nothing changes until you set `sync.enabled: true` with a `credential_resolver`. See [sync.md](sync.md).

- **Access listeners:** `BoardAccessCheckEvent` has an action (`getAction()`). Your `BOARD_ACCESS_CHECK` listener sees
  `ACTION_MANAGE_CONNECTION` when someone links, refreshes or unlinks a board. A listener that grants every action
  without looking at it lets everyone who can edit the board manage its connection: check the action.
- **New routes** (`board_connection*`, only with the sync) and **`task_restore`** (always). A host that lists its routes
  explicitly or overrides `routes.*` gets the defaults.
- **Templates:** `board.html.twig`, `list.html.twig` and `gantt.html.twig` gained the block `nowo_task_board_connection`
  (renders nothing without the sync), `list.html.twig` the folded "Archived tasks" section (`nowo_task_board_archived`)
  and the task page an "archived" notice. Overrides of these pages should add them.
- **Translations:** new keys `task_board.sync.*`, `task_board.history.type.sync_conflict|archived|restored`,
  `task_board.link.attachment`, `task_board.list.archived`, `task_board.task.archive_reason.*`,
  `task_board.task.archived_notice`, `task_board.task.restore`, `task_board.flash.task_restored` (7 locales).
- **Test fixtures:** `tests/Fixtures/clickup/` moved to `tests/Fixtures/ClickUp/`.
- **Rendering synced text:** if task text is rendered with league/commonmark, set `allow_unsafe_links: false` (and
  `html_input: escape` or `strip`). The sanitizer empties unsafe link targets and removes raw HTML, but the renderer is
  the first line of defence. See [SECURITY](SECURITY.md#provider-sync-host-duties-and-known-limits) for serving stored
  files (`nosniff`, `attachment`), a custom `sync.http.client` (must not log URLs) and the other host duties.
- **Run limits:** a second request into a running run is Busy (also a slice of the same run); a slice reads at most
  `ceil(max_tasks_per_run / 100) + 1` task pages and a run at most `sync.max_pages_per_run` (new, 1000) over all its
  slices, and fails with `response_too_large` beyond; a page that brings no new
  task ends the list (warning `paging_stopped`, the watermark stays). Comments are read up to `max_comments_per_task`
  rows.
- **Synced text:** raw HTML in remote text is now escaped (shown as text) instead of removed, and an unsafe link or
  reference definition stays as plain text.
- **Assignees:** a row resolves at most 50 assignees (file import and sync); unresolved ones are listed up to 10, then
  counted.
- **Attachment hosts:** `sync.providers.clickup.attachment_hosts` refuses a pattern that is not a host of two labels at
  least (`*.com` is refused at container build).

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

### Task member pictures (opt-in)

With the default `NullTaskMemberAvatarResolver` the member chips are unchanged. To show pictures, alias
`Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface` to your service ([USAGE](USAGE.md#task-member-pictures-since-123)).

- The six templates with a member chip (`_task_card`, `list`, `_task_blocks`, `_task_members_modal`, `_task_comment`,
  `_task_history_section`) now include `manage/_task_member_avatar.html.twig`. An override of one of them that copies the
  old chip keeps working without pictures; include the partial to get them.
- URLs must be `https://…` (no user info, no IPv6 literal, port 1–65535) or a same-origin path. `http:`, `data:`, relative
  paths, `//…`, quotes and control characters are dropped (the initial stays).
- Your CSP `img-src` must allow the origins your URLs point or redirect to. Nothing inline is added.
- One more CSS block in `task-board.css` (`.nowo-task-member-avatar*`) and the fallback in `task-board.js`.

## To 1.22.2

From **1.22.1**: `composer update nowo-tech/task-board-bundle`. No schema change.

- **Imports are written in batches (audit EB-L7).** The import orchestrator flushes every 200 rows and lets those
  tasks leave the entity manager, inside **one database transaction**: memory stays flat, and a failure anywhere rolls
  the whole import back (as the single flush of 1.22 did). The board, its columns, the users and the task imported
  into stay managed. A host listening to Doctrine flush events sees one flush per batch.
- **`import.max_json_nodes` default 1 800 000 → 4 000 000.** The 1.22.1 figure of about 40 KB per task (1 200 tasks
  at 128 MB, "lower `max_rows` to 1200") was measured with query logging on. Without it 1.22.1 still cost about 26 KB
  per task and still could not import 5 000 rows at 128 MB from any source: the batches of 1.22.2 are what fixes it.
  Measured through the import controller with a production kernel (no query logging) and an 18 MB request baseline,
  a `memory_limit` of 128 MB now takes:
  - **CSV:** 5 000 rows, the default `max_rows` (peak +32 MB);
  - **Trello JSON:** 5 000 cards with their checklists and no actions (≈ 5.7 MB, weight ≈ 3.1 M; peak +68 MB);
    a board export with its actions (Trello adds the last 1 000 by default) weighs more: 5 000 cards plus 1 000 actions weigh about 4.3 M and are refused cleanly; export without actions, or set `max_json_nodes: 4500000` with a `memory_limit` of 256 MB;
  - **the bundle's JSON:** 5 000 tasks;
  - **ClickUp API JSON:** about 2 700 tasks (≈ 5.7 MB; peak +61 MB). A 5 000-task export (10.5 MB, weight ≈ 7.4 M)
    is refused cleanly by the default weight: decoding it alone needs more than 128 MB. Import it with
    `max_json_nodes: 7500000` and a `memory_limit` of 256 MB.
  
  The default `max_json_nodes` (4 000 000) keeps every hostile JSON shape the audits tried under +70 MB at that
  limit. A host whose requests already use more than about 55 MB before the import should lower `max_json_nodes` (to about 2 500 000) or raise `memory_limit`.
- Two imports into the same board at the same time can each create a task for the same source id (they do not lock the board; this was already so before 1.22.2): import one file at a time.

## To 1.22.1

From **1.22.0**: `composer update nowo-tech/task-board-bundle`. No schema change.

- **New import limits (audits DL-L6, EB), checked before anything is built:**
  - `import.max_columns` (default 512): the columns of a CSV header or row;
  - `import.max_cells` (default 1 000 000): the cells of a CSV file, **columns × rows, empty cells included**;
  - `import.max_rows` (unchanged, 5000) now also counts blank lines of a CSV and the items of a JSON file before they
    are mapped;
  - `import.max_json_nodes` (default 1 800 000): the weight of a JSON file before it is decoded (strings by their
    length, list and object tables counted at their doubled size, as PHP grows them; about 16 bytes of decoded memory per unit); JSON is decoded with a depth limit of 64.

  **Memory.** Measured end to end through the import controller (an 18 MB request baseline included), the defaults keep
  every JSON shape the audits tried, including lists that grow past a power of two, under a `memory_limit` of 128 MB.
  The import itself (tasks, history, links) costs about 40 KB per task whatever the source, so a 128 MB request takes
  **about 1 200 tasks**:
  - **JSON:** the default weight takes a realistic ClickUp API export of about 1 200 tasks (≈ 2.6 MB); a heavier file is
    refused (`json_too_large`). A 5 000-task export weighs about 7.4 M: set `max_json_nodes: 7500000` **and**
    `memory_limit` to 512 MB (it peaks above 230 MB; 256 MB is not enough).
  - **CSV:** `max_rows` stays 5000, but a 128 MB request imports about 1 200–1 500 rows (3 000 rows exhaust it); 5 000 rows
    need a `memory_limit` of 256 MB (peak about 220 MB). Hosts on 128 MB should lower `max_rows` to 1200.
  - **Wide CSV:** 512 columns and 1 000 000 cells (columns × rows, empty cells included). A Jira export with **all
    fields** is wide: about 250–300 columns, so 5 000 rows of it are 1.25–1.5 M cells and are refused
    (`too_many_cells`); a Jira export with more than 512 columns (many custom fields) is refused as
    `too_many_columns`. Export fewer columns, split the file, or raise the limits together with PHP's `memory_limit`
    (a kept cell costs about 70 bytes on top of the tasks).
  
  ```yaml
  nowo_task_board:
      import:
          max_columns: 1024        # very wide Jira exports
          max_cells: 2000000       # e.g. 300 columns × 5 000 rows = 1 500 000; with memory_limit 512M
          max_json_nodes: 7500000  # 5 000-task ClickUp / Trello JSON; with memory_limit 512M
  ```
- **`nowo:task-board:import`** refuses a file larger than the upload form's 20 MB (`TaskBoardImportCommand::MAX_FILE_BYTES`).
- **Translated limit errors:** the limit errors use the new keys `task_board.import.error.too_many_rows`,
  `cell_too_long`, `too_many_columns`, `too_many_cells` and `json_too_large` (parameter `%max%`). A host overriding the
  catalogue should add them; without them the English text is shown.
- **JSON error texts** changed slightly (`Invalid ClickUp JSON: Syntax error`, `The file is not valid JSON: Syntax
  error`); hosts that match them should match the prefix.
- A custom `DelimitedTableParser` service definition should pass `$maxColumns` / `$maxCells`, and a custom JSON
  importer definition the `JsonImportGuard` service, or they keep the defaults.
- **`help_link`** (and the `nowo_task_board_import_help_link` global): a URL with white space, a control character or a
  backslash renders `#`.

## To 1.22.0

From **1.21.0**:

```bash
composer update nowo-tech/task-board-bundle
```

**Schema change (every host):** a nullable import scope on the task links, and an index for the matching key.
Generate and run a migration (`php bin/console doctrine:migrations:diff` then `doctrine:migrations:migrate`), or apply
(MySQL):

```sql
ALTER TABLE task_board_task_links ADD import_source VARCHAR(64) DEFAULT NULL;
CREATE INDEX idx_task_board_task_links_import ON task_board_task_links (import_source, external_id);
```

The demo ships it as `demo/symfony8/migrations/Version20261103120000.php`.

**Imports are idempotent upserts** (every source: ClickUp CSV / JSON, Jira CSV, Trello JSON, the bundle's CSV / JSON).
A row imported before **updates** its task instead of being skipped (or, with `skipExisting: false` / `--force`,
duplicated); importing the same file twice changes nothing. Details: [docs/import/README.md — Re-importing](import/README.md#re-importing-idempotent-upsert-since-122).

- **Matching key:** (import scope, source id) stored on the task link — on a board import `import_source` =
  `clickup` (CSV and JSON share it), `jira`, `trello` or `taskboard`; on an import **into a task** (Import subtasks)
  `<provider>@<task id>` for every source, so it only ever matches the tasks an earlier import put under that task. Rows without an id are matched by a fingerprint (scope, parent, normalized title, source creation date)
  and the import warns that they are.
- **Precedence:** the source wins for every field it has a value for (title, column by status, priority, description,
  start, due, estimate, tags, assignees, parent row); a field the row leaves empty keeps the task's value, so changes
  made in the application survive unless the source sets that field. Assignees from the source replace the task's
  assignees (other member roles are untouched). Dependencies are only added. A row without a parent keeps its task
  where it is (the task you import into only places new tasks).
- **Across boards:** on a board import, a source id already imported into another board of the same tenant is
  skipped (no move, no copy); so is a row without an id whose fingerprint is already on another board of the tenant.
  The warning is a count only ("N row(s) were skipped: already imported elsewhere"): no board, no title. Boards of
  other tenants are not looked at; the own format and imports into a task are board- / task-local.
- **Who may change what (security):** a re-import only updates, moves, re-assigns or links tasks the importing user
  may edit (`TaskBoardResourceAccessChecker::canEditTask()`, so `TASK_ACCESS_CHECK` listeners and `markReadOnly()`
  apply). A row matching a task the user cannot edit is skipped ("N row(s) were skipped: they match tasks you cannot
  edit", without titles); such a task is not used as a parent or a dependency target either. Warnings do not name
  boards or stored titles.
- **Links written before 1.22 are not matched** (a link without `import_source` could have been typed in the link
  form, so it is not trusted, audit DL-L2). A re-import of an older ClickUp / Jira / Trello export therefore creates
  its tasks again, unless you run this one-off backfill **once, right after the upgrade** (MySQL). It only stamps
  links whose label is the one older imports wrote, created within a minute of their task, on tasks whose history
  has no link added or edited by hand:

  ```sql
  UPDATE task_board_task_links l JOIN task_board_tasks t ON t.id = l.task_id
     SET l.import_source = CASE
         WHEN l.label = CONCAT('jira_csv #', l.external_id) THEN 'jira'
         WHEN l.label = CONCAT('trello_json #', l.external_id) THEN 'trello'
         ELSE 'clickup' END
   WHERE l.import_source IS NULL
     AND l.label IN (CONCAT('clickup_csv #', l.external_id), CONCAT('clickup_json #', l.external_id),
                     CONCAT('jira_csv #', l.external_id), CONCAT('trello_json #', l.external_id))
     AND ABS(TIMESTAMPDIFF(SECOND, l.created_at, t.created_at)) <= 60
     AND NOT EXISTS (SELECT 1 FROM task_board_task_change_history h
                      WHERE h.task_id = l.task_id AND h.change_type IN ('link_added', 'link_updated'));
  ```

  The statement is **idempotent and safe to re-run**: it only touches rows with `import_source IS NULL`, and every row
  it stamps leaves that set, so a second run (or a re-run of a migration that holds it) updates 0 rows; the other
  conditions never change between runs either. It is a single `UPDATE`, atomic on InnoDB, so it can run in a
  non-transactional migration right after the `ALTER TABLE` / `CREATE INDEX` above.

  The SQL is for MySQL / MariaDB (`UPDATE … JOIN`, `TIMESTAMPDIFF`); adapt it for other platforms. It names the
  default tables (`task_board_tasks`, `task_board_task_links`, …): replace them if you configured a table prefix. Its
  "edited by hand" exclusion reads the task history, so run it before purging history.

  A task skipped by these conditions is created again by the next re-import (delete the old one if you do not want
  both). **Not recognised at all:** anything imported before 1.22 with the bundle's own format (`taskboard_csv` /
  `taskboard_json`), on a board or into a task — re-importing that file **re-creates** those tasks (the old ones
  stay); delete them first if you do not want both. Since 1.22 the link form can no longer change the external id of
  a link an import wrote.
- **Deprecated, ignored:** `TaskImportOptions::$skipExisting`, `TaskImportFormData::$skipExisting` and the command's
  `--force` (it prints a note). They stay for backward compatibility and will be removed in 2.0. The import form no
  longer has the **Skip tasks that were already imported** checkbox (`task_board.import.form.skip_existing` is kept,
  unused, for host overrides).
- **Result:** `TaskImportResult` gained `updated` and `unchanged` (and `withUpdated()` / `withUnchanged()`);
  `skipped` now counts rows of another board and repeated ids of the file. The flash messages
  `task_board.flash.import_summary` / `subtask_import_summary` gained `%updated%` and `%unchanged%` (host overrides
  with the old placeholders keep working). The `TaskBoard import finished` log line has `updated` / `unchanged`.
- **Start from the creation date:** a new task whose row has no start date starts on the source's creation date
  (ClickUp `Date Created` / `date_created`, Jira `Created`), so its Gantt bar no longer starts on the import day. On
  create only: a re-import never sets the start from the creation date.
- **Assignees:** the source replaces the application's assignees of a matched task when the row names someone who
  resolves (other member roles are untouched); otherwise they are kept. With an `assignee_provider`, an e-mail only
  assigns a user the provider accepts (`canBeAssigned()`, as the member form); an unknown and a non-assignable e-mail
  get the same warning ("cannot be assigned on this board").
- **Limits (new config):** `import.max_rows` (default 5000 rows per file) and `import.max_cell_length` (default 65536
  bytes per CSV cell); a larger file is refused with an error. Parent chains are ordered without recursion and the
  ancestor check of a move walks the whole chain.
- **New mappings:** ClickUp CSV `Start Date`, `Date Created`, `Dependencies` / `Waiting On` / `Blocking`, assignees by
  name, millisecond and text dates; ClickUp JSON `start_date`, `date_created`, `dependencies`, assignee user names;
  Jira start date, `Created`, "Blocks" issue links, display names (and `Time Spent` is no longer read as an estimate);
  Trello `start` and members. Names resolve through `assignee_provider` (unambiguous display-name match only).
- **Dates without a time** are now midnight (they took the time of the import before), and a 10-digit number is a Unix
  timestamp in seconds (only 11+ digits are milliseconds). Relative text ("next monday") and years outside 1970-2200
  are not dates. Tasks imported before keep their dates until a re-import
  sets the source's.
- **Custom importers / services:** `ImportedTaskDto` gained `createdAt`, `assigneeNames` and `hasPriority` (default
  `true`: the row's priority is applied, as before). `TaskImportOrchestrator` gained optional constructor arguments
  (`assigneeProvider`, `linkLookup`, `updater`, `accessChecker`, `maxRows`); without `linkLookup` the cross-board
  rule is not checked and without `accessChecker` per-task rights are not checked (manual instantiation only: the
  container wires both). New service alias `TaskImportLinkLookupInterface` → `DoctrineTaskImportLinkLookup`. New
  `Task::setParent()` and `TaskLink::getImportSource()` / `setImportSource()`.

## To 1.21.0

From **1.20.1**:

```bash
composer update nowo-tech/task-board-bundle
```

From **1.20.1** (proposed 1.21.0):

```bash
composer update nowo-tech/task-board-bundle
```

No configuration change is required. Route names, paths and template paths are unchanged.

- **Task cap (new default):** the board, list, Gantt and task pages load at most `board.max_tasks` tasks per board
  (default **500**: the first cards of every column, in position order) and say "Showing N of M tasks" above the
  view when a board has more. Raise it for very large boards:

  ```yaml
  nowo_task_board:
      board:
          max_tasks: 1000
  ```

- **Template overrides:** `manage/board.html.twig`, `manage/list.html.twig` and `manage/gantt.html.twig` include the
  new `manage/_task_window_notice.html.twig` (variable `taskWindow`) below the page header. An override keeps working;
  add the include to show the notice.
- **Custom task repository:** if you alias `TaskRepositoryInterface` to your own class, it keeps working unbounded
  (1.20 behaviour). Implement `BoundedTaskRepositoryInterface` too to get the cap and the fetch-joined task page.
- **Logging:** the controller and the importer now log through the autowired `Psr\Log\LoggerInterface`; route the
  `TaskBoard write` / `TaskBoard import` lines with Monolog if you want them elsewhere (CONFIGURATION, Logging).

## To 1.20.1

From **1.20.0**: no change needed. The priority, time entry, dependency, comment, list filter and CSRF-only action
forms are now FormKit Types on the `task_board` profile; their markup is unchanged.

## To 1.20.0

From **1.19.1**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. No schema change.

- **Icons**: a host on `ux_icon` imports `tabler:corner-left-up` (the parent step); `chevron-left`, `chevron-right` and
  `subtask` were already used.
- **Estimate field**: `task_form[estimatedMinutes]` is a text field (a duration, e.g. *2 h 30 min*); a bare number is
  still minutes, so scripts posting minutes keep working. Tests reading the rendered value expect *1 h 30 min*, not *90*.
- **Templates**: a host overriding `_task_blocks.html.twig` gets the new block `nowo_task_navigation` after the toolbar;
  the Start and Due rows are one *Dates* row (`.nowo-task-detail__attr--dates`). The subtask tree's column badge lost
  `badge bg-secondary-lt` (now `.nowo-task-badge`); the head's deviation pill is `.nowo-task-remaining--left|--over`.
- **Drawers**: read `data-title` (not the card text) for the heading, and step a subtask through the panel's
  `.nowo-task-nav--panel [data-nav="subtasks"] a[rel=prev|next]` links when it is not one of the view's tasks.
- **Task page links from the list**: `?from=list` keeps the list order; a host linking to the page from its own list
  may add it.

## To 1.19.1

From **1.19.0**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. CSS only: a host
that draws the task panel without card frames resets `.nowo-task-detail__history > :not(summary)` (margin-inline).

## To 1.19.0

From **1.18.1**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. No schema change;
comments and descriptions look the same until you plug a renderer:

```yaml
# config/services.yaml — e.g. Markdown
Nowo\TaskBoardBundle\Text\TaskTextRendererInterface:
    alias: App\Tasks\Text\MarkdownTaskTextRenderer
```

The renderer's HTML is printed raw: escape or sanitize what users typed. A plain-text description now shows rendered
with *Edit description* (a `<details>`) for editors; host templates overriding `nowo_task_panel` keep their own markup.

## To 1.18.1

From **1.18.0**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. CSS only: host
rules that shrank the attribute rows or removed the doubled line under them can go.

## To 1.18.0

From **1.17.1**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. No schema change.

- New route `task_import` (POST): hosts that list or secure the bundle's routes by name add it (task write, like
  `task_subtask`).
- Hosts using `ux_icon` import `tabler:help` (the help buttons).
- A host template overriding `nowo_task_subtasks` gets *Import subtasks* only if it includes
  `@NowoTaskBoardBundle/manage/_task_subtask_import.html.twig`; one overriding `manage/import.html.twig` can include
  `@NowoTaskBoardBundle/manage/_import_help.html.twig` (inside `data-controller="nowo-task-board-dialog"`).

## To 1.17.1

Skip 1.17.0 (its container does not compile): `composer update nowo-tech/task-board-bundle`. Nothing else changes.

## To 1.17.0

From **1.16.1**: `composer update nowo-tech/task-board-bundle`. No schema change, nothing to do unless the host wants
its own filter fold on the list view:

```yaml
nowo_task_board:
    templates:
        filters_collapse: '@NowoUiKitBundle/partials/_filters_collapse.html.twig'   # or the host's wrapper
        filters_form_class: 'my-filter-card'
```

With `filters_collapse` set the bundle's "Filters" toggle (and its localStorage state) is not rendered.

## To 1.16.1

From **1.16.0**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. No schema change.

- Host CSS that patched the Gantt sticky column, the list filter checkbox labels, the task attributes on phones or
  the deviation durations can go: `task-board.css` now does it.
- The list filter label rules have no specificity (`:where()`): a host rule of any specificity on those labels wins.
- The people dialog's person options read the name (then the e-mail). To keep e-mails only, pass
  `user_choice_label: 'email'` to `TaskMemberFormType`. The Add member button moved from the add form row to the
  dialog footer (`form="nowo-task-members-add-<task id>"`); a host override of `_task_members_modal.html.twig` should
  follow.

## To 1.16.0

From **1.15.x**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`.

**Schema change (every host):** the task comments table. Generate and run a migration
(`php bin/console doctrine:migrations:diff` then `doctrine:migrations:migrate`), or apply (MySQL; `user` is your
user table):

```sql
CREATE TABLE task_board_task_comments (id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, edited_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, mentions JSON NOT NULL, body LONGTEXT NOT NULL, task_id VARCHAR(36) NOT NULL, author_id INT NOT NULL, INDEX IDX_BC3E8197F675F31B (author_id), INDEX task_board_task_comments_task_idx (task_id, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
ALTER TABLE task_board_task_comments ADD CONSTRAINT FK_BC3E81978DB60186 FOREIGN KEY (task_id) REFERENCES task_board_tasks (id) ON DELETE CASCADE;
ALTER TABLE task_board_task_comments ADD CONSTRAINT FK_BC3E8197F675F31B FOREIGN KEY (author_id) REFERENCES user (id) ON DELETE CASCADE;
```

The demo ships it as `demo/symfony8/migrations/Version20261101120000.php`.

Then check these if they apply to you:

- **Readers comment by default** (`comments.readers_can_comment: true`): set it to `false` to keep comments to the
  people who may edit the task.
- **Who can be @mentioned**: implement `Nowo\TaskBoardBundle\Comment\TaskMentionCandidatesResolverInterface` (the
  people who can read the task) and set `comments.mention_resolver`; the default offers the board's assignable users.
- **Notifications**: listen to `TaskBoardEvents::TASK_MENTION` / `TASK_COMMENT`; the bundle sends nothing itself.
- **Routes**: three new manage routes (`task_comment`, `task_comment_edit`, `task_comment_delete`).
- **Overrides of `_task_history_section.html.twig`** get `comments`, `commentForm`, `commentEditForms`,
  `commentDeletable`, `commentDeleteForm`, `mentionCandidates` and `viewerId`; the new partials are
  `_task_comment.html.twig` and `_task_comment_box.html.twig`.
- **`ux_icon` hosts** import `tabler:message-circle`.
- **Titles and labels** given by code are now cut to their column instead of failing.

## To 1.15.0

From **1.14.x**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`.

**Schema change (every host):** a nullable start date on the tasks (dependencies and time entries already had their
tables). Generate and run a migration (`php bin/console doctrine:migrations:diff` then `doctrine:migrations:migrate`),
or apply (MySQL):

```sql
ALTER TABLE task_board_tasks ADD start_at DATETIME DEFAULT NULL;
```

Existing tasks keep `NULL`: their Gantt bars start on their creation day, as before. The demo ships it as
`demo/symfony8/migrations/Version20261031120000.php`. Seeds or imports that faked `createdAt` to place a bar should set
`Task::setStartAt()` instead.

Then check these if they apply to you:

- **Routes**: four new manage routes (`task_dependency`, `task_dependency_remove`, `task_time`, `task_time_remove`);
  hosts with `tenancy.tenant_paths` get their tenant copies automatically. A host that lists the routes by hand
  (`routes.*`) gets the defaults.
- **Week start**: the Gantt weeks start on Monday (`gantt.week_start`); set `sunday`, or a
  `gantt.week_start_resolver` service for a per-user choice.
- **`ux_icon` hosts** import three more icons: `tabler:hourglass`, `tabler:filter` and `tabler:calendar-event`.
- **Task titles** (and board / column names, link labels) longer than their column are form errors now (`Length`,
  `maxlength`); a refused inline task shows an error flash (`task_board.flash.task_invalid`) instead of a 500.
- **`TaskFormType`** (full form) has one more field, `startAt`; `TaskFormData::$startAt`; `TaskUpdatedEvent` may list
  `startAt`; `TaskChangeType::StartDate`.
- **`TaskListFilterType`** has a `sort` field (display option).
- **Overrides of `manage/gantt.html.twig`** keep working with `timeline.dayKeys` in the days scale (the default);
  draw `timeline.slots` to support the other scales. `TaskGanttItem::$startIndex` / `$endIndex` are columns of the
  scale.
- **Overrides of `manage/list.html.twig`**: `TaskListFilterType` has two more fields (`overEstimate`, `timeColumns`;
  the remaining-children loop prints them) and the list filter controller reads `data-estimate`, `data-spent` and
  `data-over` on the rows.
- **Overrides of `_task_blocks.html.twig`**: the Dependencies section is now `_task_dependencies_section.html.twig`
  and a new block `nowo_task_time` includes `_task_time_section.html.twig`.
- **Theming** (optional): `--nowo-task-gantt-spent`, `--nowo-task-overrun`, `--nowo-task-on-track`,
  `--nowo-task-under`.
- **Custom `TaskBoardManageController` wiring**: three optional constructor arguments at the end
  (`dependencyManager`, `timeLogger`, `weekStartResolver`); without them the dependency and time forms are not shown
  and the week starts on Monday.

## To 1.14.1

From **1.14.0**: `composer update nowo-tech/task-board-bundle`. Bug fixes only (an empty board slug no longer fails; the task detail fields
have an `aria-label`); no schema or configuration change. A host override of `manage/_task_blocks.html.twig` can add
the same `aria-label`s.

## To 1.14.0

From **1.13.x**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`.

**Schema change (every host):** a nullable colour on the tasks. Generate and run a migration
(`php bin/console doctrine:migrations:diff` then `doctrine:migrations:migrate`), or apply (MySQL):

```sql
ALTER TABLE task_board_tasks ADD color VARCHAR(7) DEFAULT NULL;
```

Existing tasks keep `NULL` (no colour: the Gantt keeps the priority colours). The demo ships it as
`demo/symfony8/migrations/Version20261030120000.php`.

Then check these if they apply to you:

- **`ux_icon` hosts** import one more icon: `tabler:palette`.
- **Overrides of `_add_task_modal.html.twig`, `_task_members_modal.html.twig`, `_task_priority_modal.html.twig` or
  `_task_links_modal.html.twig`** that copied the Bootstrap `.modal` markup keep working (the controllers keep the
  legacy branch); the bundle's dialogs are now `<dialog class="nowo-task-dialog nowo-task-dialog--native">` and use
  no Bootstrap layout utilities. CSS written for the old `.modal-*` structure of these dialogs no longer applies.
- **Own task form templates:** `TaskFormType` (full form) has two more fields, `color` (hidden) and `customColor`
  (unmapped colour input); render them with `_colour_picker.html.twig` or let the "remaining children" loop print them.
- **`TaskUpdatedEvent` listeners** may see `color` in `getChangedFields()`.
- **Theming:** no new token; the task colour reaches CSS as `--nowo-task-bar-color` (Gantt bar) and
  `--nowo-task-card-color` (card edge) through `data-nowo-task-vars`.

## To 1.13.1

From **1.13.0**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. Optional: set
`--nowo-task-overlay` (and `--nowo-task-overlay-blur`) to your modals' backdrop.

## To 1.13.0

From **1.12.x**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. No schema change.

- Overrides of `_add_column_modal.html.twig` / `_edit_column_modal.html.twig` that copied the Bootstrap `.modal`
  markup keep working; the new dialogs are `<dialog class="nowo-task-dialog nowo-task-dialog--native">`.
- For foldable list groups, register UiKit's `collapse-panel` and `disclosure-icon` Stimulus peers in the host app.
- `ux_icon` hosts import one more icon: `tabler:x`.

## To 1.12.0

From **1.11.x**: `composer update nowo-tech/task-board-bundle`, then `php bin/console assets:install`. No schema change.

- **Look**: the task detail, board cards and list changed layout (ClickUp-like) and use the bundle's own classes.
  A host that styled the old Bootstrap structure (`.card`, `.list-group-item`, `.row` inside the task page) moves its
  rules to the new classes, or themes through the `--nowo-task-*` tokens (USAGE, "Theming with design tokens").
- **Icons**: with `nowo_ui_kit.icon_set: ux_icon`, import the Tabler icons listed in USAGE ("Icons"); with the Tabler
  webfont nothing changes.
- **Overridden templates**: the blocks `nowo_task_panel`, `nowo_task_toolbar`, `nowo_task_subtasks`,
  `nowo_task_relations` keep their names; their markup changed, so re-check overrides that copied it. A board / list
  template override that wants the inline *+ New task* includes `@NowoTaskBoardBundle/manage/_inline_task_add.html.twig`
  with `inlineTaskForms[column.id]`.
- **Tests**: assertions on the old classes (`fw-semibold text-truncate`, `text-decoration-line-through`, `mt-2` on the
  progress bar) now read the new ones (`nowo-task-link__label`, `nowo-task-activity__old`, `nowo-task-progress`).

## To 1.11.1

From **1.11.0**: no change needed.

## To 1.11.0

From **1.10.x**:

```bash
composer update nowo-tech/task-board-bundle
```

**Schema change (every host):** a nullable column on the board columns and a new table for the column sets. Generate
and run a migration (`php bin/console doctrine:migrations:diff` then `doctrine:migrations:migrate`), or apply the
equivalent of (MySQL; `created_by_id` has the type of your `user_class` id and references its table):

```sql
ALTER TABLE task_board_columns ADD icon VARCHAR(64) DEFAULT NULL;
CREATE TABLE task_board_column_sets (
    id VARCHAR(36) NOT NULL,
    created_by_id INT DEFAULT NULL,
    name VARCHAR(128) NOT NULL,
    scope_key VARCHAR(191) DEFAULT NULL,
    items JSON NOT NULL,
    created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
    INDEX idx_task_board_column_sets_scope (scope_key),
    INDEX IDX_TASK_BOARD_COLUMN_SET_CREATOR (created_by_id),
    PRIMARY KEY(id),
    CONSTRAINT FK_TASK_BOARD_COLUMN_SET_CREATOR FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE SET NULL
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;
```

Existing columns keep `NULL` (no icon). The demo ships it as `demo/symfony8/migrations/Version20261029120000.php`.

Then check these if they apply to you (see [Columns, column sets and the task panel](USAGE.md#columns-column-sets-and-the-task-panel-since-111)):

- **Column icons with `ux_icon`:** the icons of `board.column_icons` are rendered with `ux_icon('tabler:<name>')`;
  import the ones you offer (`bin/console ux:icons:import tabler:bug …`) or set your own list; `[]` hides the field.
- **Column sets are scoped by tenant by default:** with `tenancy`, a set saved on a tenant's board is only offered on
  that tenant's boards. To share the sets across tenants, listen to `TaskBoardEvents::COLUMN_SET_QUERY` and call
  `setScopeKey(null)`. Who may delete a set: its creator or a `security.manage_roles` role, unless a
  `COLUMN_SET_ACCESS_CHECK` listener decides.
- **Template overrides of `manage/task.html.twig`:** the page now `{% use %}`s `manage/_task_blocks.html.twig`; the
  blocks keep their names (`nowo_task_panel`, `nowo_task_toolbar`, `nowo_task_subtasks`, `nowo_task_relations`, plus
  `nowo_task_body` around them), so overrides in a template extending `task.html.twig` keep working. A full copy of
  the old page keeps working too, but does not get the panel's `_target_path` on its forms.
- **Overrides of `_board_column.html.twig`, `gantt.html.twig` or the task page with inline `style=""`:** the bundle no
  longer prints inline styles; the colours and Gantt positions come from `data-nowo-task-vars`, applied by
  `task-board.js`. A page that does not load `task-board.js` shows no column colour bar and unpositioned Gantt bars.
- **Own `ColumnSetRepositoryInterface`:** new interface; the bundle aliases it to the Doctrine implementation.
- **Controllers or services built by hand** (tests): the new constructor arguments are optional and trailing; the
  task write actions return `Response`.

## To 1.10.1

From **1.10.0**: no change needed.

## To 1.10.0

From **1.9.0**:

```bash
composer update nowo-tech/task-board-bundle
```

**Schema change (every host):** the entities gained nullable columns. Generate and run a migration
(`php bin/console doctrine:migrations:diff` then `doctrine:migrations:migrate`), or apply the equivalent of (MySQL,
default `table_prefix`):

```sql
ALTER TABLE task_board_boards ADD tenant_key VARCHAR(191) DEFAULT NULL;
CREATE INDEX idx_task_board_boards_tenant ON task_board_boards (tenant_key);
ALTER TABLE task_board_task_links ADD object_type VARCHAR(64) DEFAULT NULL, ADD object_id VARCHAR(191) DEFAULT NULL;
CREATE INDEX idx_task_board_task_links_object ON task_board_task_links (object_type, object_id);
```

Existing rows keep `NULL` (boards outside any tenant, ordinary links), so no data migration is needed. The demo ships
it as `demo/symfony8/migrations/Version20261028120000.php`.

Nothing else is required: tenancy, the assignee provider, the board options and the object link resolvers are opt-in
(see [Multi-tenant hosts](USAGE.md#multi-tenant-hosts-since-110)). Check these if they apply to you:

- **Own repository implementations:** `TaskRepositoryInterface` gained `findByHostObject()` and
  `TaskBoardRepositoryInterface` gained `findActiveByTenant()` / `findOneByTenant()`.
- **Template overrides of `manage/task.html.twig`:** the subtask counter is now recursive (`subtaskTotal` /
  `subtaskDone` count the whole subtree) and the controller passes `subtaskProgress` and `taskTree`; the nested
  levels render through `_subtask_tree.html.twig`. The board cards and columns moved to `_task_card.html.twig` /
  `_board_column.html.twig`. Prefer overriding the new blocks over copying pages.
- **Controllers or services built by hand** (tests): the new constructor arguments are optional and trailing.
- **Security — read-only board access (behaviour change):** board writes (columns, new tasks, import) now require
  `TaskBoardResourceAccessChecker::canEditBoard()` instead of view access. Users who can view a board through the
  default rules (creator, team member, `security.manage_roles`, or `security.resource_scoping: false`) keep writing as
  before. A `BOARD_ACCESS_CHECK` listener that should grant read-only access calls `$event->grant()` and
  `$event->markReadOnly()`: those users now get 403 on every board and task write (before 1.10 they could change
  columns, create tasks and import). If you relied on viewers being able to write, do not mark them read-only. To map
  a host permission (e.g. Beacon `project.tasks.view` / `project.tasks.manage`), grant on view and call
  `markReadOnly()` when the manage permission is missing.
- **Template overrides that include `_page_header.html.twig`:** `headerActions` is now a list of
  `{href, label, icon?, class?}` printed with auto-escaping (no `|raw`). An HTML string still passed by an older
  override is printed escaped (visible as text): convert it to the list.
- **Enabling tenancy:** the tenant-less routes (`/tools/task-board/...`) answer 404 while it is on, and the router is
  decorated by `Nowo\TaskBoardBundle\Routing\TenantPathUrlGenerator`. Existing boards have no tenant key: set
  `tenant_key` on the boards a tenant should keep, otherwise `single_board` creates a new board on the first visit.

## To 1.9.0

From **1.8.4**:

```bash
composer update nowo-tech/task-board-bundle
```

- **Template overrides (REQ-TWIG-005):** `manage/list.html.twig`, `manage/task.html.twig`, `_task_links_modal`, `_task_members_modal` and `_task_priority_modal` no longer contain raw `<form>` / `<input>` / `<select>` markup. The controller now always passes `filterForm` (list) and `advanceForm`, `linkRemoveForm`, `memberRemoveForms`, `priorityForm` (task page). If you override those templates, render them with `form_start` / child loop / `form_end` (see [USAGE](USAGE.md#forms-req-twig-005)). Routes, posted field names (`_token`, `priority`, `action`, `columnId`) and CSRF ids are unchanged, so old overrides keep posting correctly until migrated. `updatePriority` now loads the task before validating the CSRF token (an unknown task answers 404 before a bad token answers 403).

## To 1.8.4

From **1.8.3**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.8.3

From **1.8.2**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.8.2

From **1.8.1**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.8.1

From **1.8.0**:

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.8.0

From **1.7.2** — task form works without host Tiptap config (prepended task profile)

```bash
composer update nowo-tech/task-board-bundle
```

- With `nowo-tech/tiptap-editor-bundle` installed, the Tiptap profile `task` is now seeded by the bundle. If you only defined `nowo_tiptap_editor.profiles.task` to make the task form work, you may remove it; keeping it overrides the seeded profile.

## To 1.7.2

From **1.7.1** — task detail page renders again (loggedMinutes, tag history)

```bash
composer update nowo-tech/task-board-bundle
```

- No breaking changes. No application upgrade steps.

## To 1.7.1

From **1.7.0** — CONFIGURATION.md corrected for task-member board visibility.

```bash
composer update nowo-tech/task-board-bundle
```

- No breaking changes. No application upgrade steps.

## To 1.7.0

From **1.6.0** — fixes - complete translations, configurable route names in templates, column ordering, full test coverage.

```bash
composer update nowo-tech/task-board-bundle
```

- **List and Gantt views now include completed tasks** (tasks in the last column). Use the list's column filter to hide them.
- **Task positions are renumbered on drag & drop:** `TaskManager::move($task, $columnId, $position, $user)` treats `$position` as the index inside the target column (clamped to its size) and rewrites the column's positions to `0..n-1`, saving siblings whose position changed. Code relying on arbitrary/gapped positions passed to `move()` should pass an index instead.
- **Overridden templates:** if you renamed `routes.<key>.name`, use `path(nowo_task_board_route('<key>'), …)` in your own template overrides instead of the default `nowo_task_board_*` names.
- **Column choices:** boards with duplicate column names now show `Name (2)`, `Name (3)`… in the task form's column select.
- **Deprecated:** remove `nowo_task_board.firewall` from your configuration (it never had an effect).
- `TaskBoardTwigExtension` gained an optional third constructor argument `$routes`; manual instantiations keep working.

## To 1.6.0

From **1.5.8** — security: per-board authorization, safe link URLs and column colours, optional form types.

```bash
composer update nowo-tech/task-board-bundle
```

- **Per-board authorization (security fix):** boards/tasks are now restricted to the board creator, team members, task members and `security.manage_roles` (default `[ROLE_ADMIN]`). Users who previously opened other people's boards now get 403 and no longer see them on the index. Add team memberships, grant `manage_roles`, or listen to `TaskBoardEvents::BOARD_ACCESS_CHECK`; `security.resource_scoping: false` restores the old behaviour (not recommended).
- Task links must be `http(s)` URLs and column colours hex colours; existing non-conforming values are not rendered as links/styles.

## To 1.5.8

From **1.5.7** — Doctrine ORM `SortDirection` mapping.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

- No breaking changes for hosts already on Doctrine ORM 3. The bundle now requires `doctrine/orm` `^3.7` (ORM 2.x is no longer supported); mappings use the `SortDirection` enum (native on PHP 8.6, polyfilled by `symfony/polyfill-php86` on older PHP).

## To 1.5.7

From **1.5.6** — REQ-CS-008 Igor FrankenPHP worker audit (igor-php require-dev, igor.json, make igor).

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

_(empty)_
- No application upgrade steps for require-dev Igor tooling (REQ-CS-008). Consumers do not pull `igor-php/igor-php` transitively.

## From 1.5.5 to 1.5.6

No breaking changes and no host migration. Behaviour changes to be aware of:

- Creating a board whose slug already exists now stores it as `<slug>-2`, `<slug>-3`, … instead of failing with a unique-constraint error.
- Assigning the same user twice with the same role returns the existing `TaskMember` and does not write a second change-history entry.
- Code that instantiates `TaskAccessGuard`, `TaskImportOrchestrator`, `TimeSpentAggregatorListener` or the flushing `DoctrineOrm*Repository` classes manually keeps working: the new `?ManagerRegistry` argument is optional (without it, a closed EntityManager is not reset and access/timer paths do not refresh entities).

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

Hosting FrankenPHP with **kernel not reset** between requests: see [FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md) and the host checklist in [DEMO-FRANKENPHP.md](DEMO-FRANKENPHP.md) (clear the Doctrine identity map between requests, or keep `services_resetter`).

## To 1.5.4

Review Flex recipe `security_nowo_task_board.yaml` after update.

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.5.3

From **1.5.2** — No application upgrade steps (release notes only; recipe files ship in **1.5.4**).

## To 1.5.2

From **1.5.1** — No application upgrade steps. **Demos only:** Hot Reload Bundle `^1.4` (FrankenPHP Mercure/`hot_reload`, `dev`/`test`).

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.5.1

From **1.5.0** — YAML services_timetrack indentation fix only. No host migration.

```bash
composer update nowo-tech/task-board-bundle
```

## To 1.5.0

From **1.4.0** — Adds FormKit and/or UiKit where applicable, Twig Extra (REQ-TWIG-004), and Twig-CS-Fixer. Register TwigExtraBundle, NowoFormKitBundle, and NowoUiKitBundle if Flex did not. See CHANGELOG.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

### Twig Extra Bundle (REQ-TWIG-004)

Hosts that render this bundle's Twig templates must install:

```bash
composer require twig/extra-bundle twig/string-extra
```

and enable `Twig\Extra\TwigExtraBundle\TwigExtraBundle`. Flex recipes usually register it automatically.

### Twig-CS-Fixer (maintainers)

Package maintainers: `composer twig:lint` / `composer twig:fix` use `.twig-cs-fixer.php` over `src/` (and `templates/` when present).

## 1.4.0 (2026-08-03)

Minor release: REQ-UI-002 `security.allow_unauthenticated` + `AllowAllTaskBoardAccessChecker`, and SecurityBundle compile-time guard. CI/demo no longer path-mount sibling optional bundles.

### Install / update

```bash
composer require nowo-tech/task-board-bundle:^1.4
php bin/console cache:clear
```

### REQ-UI-002 allow_unauthenticated

| Topic | Before | 1.4.0 |
| --- | --- | --- |
| Default | Roles via `access_roles` / custom `access_checker` | Same, plus explicit `allow_unauthenticated: false` |
| Apps without SecurityBundle | Could boot if DI happened to work | Boot fails with `LogicException` unless `allow_unauthenticated: true` |

**Demos / trusted local kernels** without SecurityBundle:

```yaml
nowo_task_board:
    security:
        allow_unauthenticated: true   # never in production
```

**Production** (recommended): keep `allow_unauthenticated: false`, ensure SecurityBundle is installed, and grant at least one of `access_roles` (default `[ROLE_USER]`; hosts may tighten to `ROLE_ADMIN`).

### Breaking changes

Apps that load the manage UI without SecurityBundle must either install/configure SecurityBundle or set `allow_unauthenticated: true` for non-production use.

## 1.3.1 (2026-07-30)

### CSRF on kanban / bare POSTs (REQ-SEC-005)

Session-authenticated POSTs that do **not** go through Symfony Forms now require a CSRF `_token`. If you override manage Twig or call these endpoints from custom JS, send the token:

| Action | Token id (`csrf_token(...)`) |
|--------|------------------------------|
| Column reorder | `task_board_column_reorder` |
| Task move (drag) | `task_board_task_move` |
| Task advance / column jump | `task_board_task_advance` |
| Update priority | `task_board_task_priority` |
| Remove link | `task_board_task_link_remove` |
| Remove member | `task_board_task_member_remove_{memberId}` |

Board Stimulus values: `data-nowo-task-board-reorder-csrf-token-value` and `data-nowo-task-board-move-csrf-token-value`. Rebuild/install assets if you fork the bundle (`pnpm run build` + `assets:install`).

## 1.3.0 (2026-07-30)

Host layout / CSS stack integration without forking manage pages (REQ-UI-001).

```bash
composer require nowo-tech/task-board-bundle:^1.3.0
php bin/console cache:clear
```

### Layout integration (REQ-UI-001)

Manage pages no longer hard-extend `@NowoTaskBoardBundle/layout.html.twig`. They extend the Twig global `nowo_task_board_layout` (`templates.layout`).

To use your project chrome without forking pages:

```yaml
nowo_task_board:
    templates:
        layout: 'base.html.twig'   # or a one-file bridge
        css_framework: bootstrap5  # default tabler; or custom | …
```

`templates.css_framework` (Twig global `nowo_task_board_css_framework`) defaults to **`tabler`**. With `custom`, style semantic `nowo-ui-*` classes from the host.

If you overrode manage Twig templates, switch `{% extends '@NowoTaskBoardBundle/layout.html.twig' %}` to `{% extends nowo_task_board_layout %}` and call `{{ parent() }}` in `stylesheets` / `javascripts`. See [CONFIGURATION.md — Layout integration](CONFIGURATION.md#layout-integration-req-ui-001).

## 1.2.4 (2026-07-29)

Patch release. **No breaking changes** for typical bundle consumers.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

No configuration or schema changes required for existing boards.

### Notes

- FrankenPHP worker mode declared friendly; demo uses PHP **8.5** and path `/tools/task-board`.
- Layout no longer links TimeTrack when the optional bundle is absent (fixes demo HTTP 500).
- Contributors: PHPStan stubs + `phpstan-frankenphp`; baseline removed — run `composer install` before `make phpstan`.
- Entity metadata cleanup (`repositoryClass` removed; host user FQCN `\App\Entity\User::class`) — if you override user class via bundle config, keep your existing mapping.

## 1.2.3 (2026-07-16)

Patch release. **No breaking changes** for bundle consumers.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

No configuration or schema changes required.

### Notes

- Updated translations (import UI in all locales; EN German leftovers fixed). Clear the translation cache if you override `NowoTaskBoardBundle` strings.
- Maintainer-only: REQ-GIT-001 git hygiene (hooks, CI job, `docs/GITHUB_CI.md`) and Code of Conduct — see [CONTRIBUTING.md](CONTRIBUTING.md).

## 1.2.2 (2026-07-13)

Patch release. **No breaking changes** and **no runtime changes** for bundle consumers.

```bash
composer update nowo-tech/task-board-bundle
```

No configuration or schema changes required.

### Notes

- Maintainer-only: improved `make test-coverage` output, Docker coverage volume, and `.cursorignore` (see [CHANGELOG](CHANGELOG.md#122---2026-07-13)).

## 1.2.1 (2026-07-08)

Patch release. **No breaking changes** and **no runtime changes** for bundle consumers.

```bash
composer update nowo-tech/task-board-bundle
```

No configuration, schema, or cache steps required unless you want the updated documentation in your vendor copy.

### Notes

- New **export guides** for task import: [docs/import/README.md](import/README.md) (ClickUp, Jira, Trello).
- **GitHub Spec Kit** (`.specify/`, `docs/SPEC-KIT.md`) is maintainer tooling for this repository only.

## 1.2.0 (2026-07-07)

Minor release. **No breaking changes** for consumers.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

No configuration or schema changes required. The import feature uses the existing `task_board_task_links.external_id` column.

### New: task import

- Manage UI: open a board → **Import tasks** (`/tools/task-board/board/{boardId}/import`).
- CLI: `php bin/console nowo:task-board:import <board-uuid> /path/to/export.csv --source=clickup_csv`

Supported `--source` values: `clickup_csv`, `clickup_json`, `jira_csv`, `trello_json`.

To map assignee emails from exports to your User entity, register a service implementing `TaskImportUserResolverInterface` and alias it:

```yaml
services:
    App\TaskBoard\ImportUserResolver: ~

    Nowo\TaskBoardBundle\Import\TaskImportUserResolverInterface:
        alias: App\TaskBoard\ImportUserResolver
```

See [USAGE.md](USAGE.md) for import options (create missing columns, skip duplicates).

Export step-by-step guides: [import/README.md](import/README.md).

## 1.1.1 (2026-07-07)

Patch release. **No breaking changes** for consumers.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
php bin/console assets:install
```

No configuration or schema changes required.

### Notes

- Fixes Symfony DI for placeholder Doctrine repositories when using path-mounted bundles (e.g. combined TimeTrack demo).
- Corrects the `nowo_task_board` asset package base path; run `assets:install` so CSS/JS load correctly.
- Manage form labels now use the `NowoTaskBoardBundle` translation domain consistently.

## 1.1.0 (2026-07-06)

Minor release. TaskBoard is now **standalone** — TimeTrack is no longer pulled in automatically.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

### If you use time tracking

Ensure TimeTrack remains in your project (it is no longer a transitive dependency of TaskBoard):

```bash
composer require nowo-tech/time-track-bundle
```

No configuration changes are needed if TimeTrack was already installed and wired:

```yaml
# config/packages/nowo_time_track.yaml
nowo_time_track:
    task_provider: nowo_task_board.task_provider
    team_context_provider: nowo_task_board.team_context_provider
```

### If you only use TaskBoard

No action required. You can remove TimeTrack if it was only installed as a dependency of TaskBoard and you do not use timers.

### Notes

- Bridge services and `TimeSpentAggregatorListener` register at runtime only when TimeTrack classes are present.
- No database schema changes in this release.

## 1.0.1 (2026-07-06)

Patch release. **No breaking changes** for consumers.

```bash
composer update nowo-tech/task-board-bundle
php bin/console cache:clear
```

No configuration or schema changes required.

### Notes

- Internal fix: `DoctrineOrmTaskLinkRepository` DI (no action needed unless you extend that class).
- Symfony 8.x requires PHP ≥ 8.4 and `doctrine/doctrine-bundle` ^3.0 (unchanged from 1.0.0).

## 1.0.0 (2026-07-06)

First stable release. No upgrade steps when installing for the first time.

### Requirements

- **PHP:** >= 8.2, < 8.6
- **Symfony:** ^7.4 || ^8.0
- **Doctrine Bundle:** ^2.10 (Symfony 7.x) or ^3.0 (Symfony 8.x)
- **Doctrine ORM:** ^2.15 || ^3.0
- **TimeTrack:** `nowo-tech/time-track-bundle` ^1.0 (required in 1.0.x; optional from 1.1.0)

### Install

```bash
composer require nowo-tech/task-board-bundle
# optional from 1.1.0; required in 1.0.x:
composer require nowo-tech/time-track-bundle
php bin/console assets:install
php bin/console doctrine:schema:update --force
# or create a migration
```

Configure `user_class` and wire TimeTrack providers (when using TimeTrack):

```yaml
# config/packages/nowo_time_track.yaml
nowo_time_track:
    task_provider: nowo_task_board.task_provider
    team_context_provider: nowo_task_board.team_context_provider
```

Secure manage routes (default `/tools/task-board`):

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/tools/task-board, roles: ROLE_USER }
```

See [INSTALLATION.md](INSTALLATION.md) for the full setup.

## Future 1.x releases

Breaking or other notable changes will be documented here.
### FormKitBundle (admin forms)

If you use admin/dashboard Symfony forms, ensure `nowo-tech/form-kit-bundle` ^2.0 is installed (pulled transitively) and `Nowo\FormKitBundle\NowoFormKitBundle` is registered. Form types use profile `task_board` via `#[FormKitConfig]`; the bundle prepends that profile when the host has not defined it.
