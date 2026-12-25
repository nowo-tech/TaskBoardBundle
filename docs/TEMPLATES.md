# Templates (UiKit page contract)

Since **2.0.0** every page fills the UiKit canonical blocks (REQ-UI-003). The host themes the layouts and slots once (`nowo_ui_kit.layouts`, `nowo_ui_kit.theme`).

## Table of contents

- [Pages](#pages)
- [Unique pages](#unique-pages)
- [Fragments](#fragments)
- [Header actions slot (since 3.20.0)](#header-actions-slot-since-3200)
- [Board index (since 3.20.0)](#board-index-since-3200)
- [Import plan wizard (unreleased)](#import-plan-wizard-unreleased)
- [Layout](#layout)
- [Public hooks](#public-hooks)

## Pages

| Page id (`web_ui.templates.<id>`) | Template | Scaffold | View model (`page`) |
| --- | --- | --- | --- |
| `index` | `manage/index.html.twig` | `page/list` | `ListPage`: boards as rows, `EmptyState`, New board |
| `import` | `manage/import.html.twig` | `page/form` | `FormPage` |
| `connection` | `manage/connection.html.twig` | `page/show` | `ShowPage`: both states in `nowo_ui_show_sections` |
| `task` | `manage/task.html.twig` | `page/show` | `ShowPage`: the body in `nowo_ui_show_after`, an empty scaffold header (the title is a field) |

## Unique pages

These extend `nowo_task_board_page_layout() ?? nowo_ui_layout.admin` and fill the canonical blocks.

| Page id | Template | Why |
| --- | --- | --- |
| `board` | `manage/board.html.twig` | Kanban. Its drag and drop moves to `sortable` after the test on a real device |
| `list` | `manage/list.html.twig` | One `table` per column, with client filters and totals, so no single list scaffold fits |
| `gantt` | `manage/gantt.html.twig` | The chart |
| `calendar` | `manage/calendar.html.twig` | A grid of days with bars across them, or days as a list. Since 2.1, with `calendar.enabled` |
| `task_recurrence` | `manage/task_recurrence.html.twig` | The Repeat page: rule, what is copied (folded), pause, skip, stop. Since 2.3, with `recurrence.enabled`; the panel's section is the block `nowo_task_repeat` |
| `task_move`, `task_duplicate` | `manage/task_move.html.twig`, `manage/task_duplicate.html.twig` | Choices, preview and confirmation of a move or a duplicate. Since 2.3, with `move.enabled` |
| `connection_people` | `manage/connection_people.html.twig` | A long form of one row per person, with pills and a pager. Every part uses slots |

## Fragments

No layout: `task_panel`, `import_dialog` (since 3.24.0: the content of the Import dialog, `web_ui.templates.import_dialog`; context `board`, `importForm`, `action`, `help_link`, `help_id`, `actions_order`, `dialog` — see [USAGE](USAGE.md#your-own-import-dialog-since-3240)), `_board_create_form` (dialog answer; since 2.5.0 `action`, `form_id`, `testid` for a page outside a tenant; since 2.7.0 `step_testid_prefix`, `form_class`, `back_icon`, `cancel_icon`, `create_icon`) and `_board_create_actions` (its dialog footer, since 2.5.0; since 2.7.0 `back_testid`, `step_testid_prefix` and the three icons; Back `arrow-left`, Cancel `x`, Create `plus`, `false` for none), `_connection_strip` (since 2.5.0, `sync.badge.style: strip`), `_connection_containers`, `_connection_badge`, `_connection_progress`, `_connection_history`, `_connection_people_summary`.

## Header actions slot (since 3.20.0)

UiKit 2.84's header slot: a host's `HeaderActionsProviderInterface` actions for subject `TaskBoardHeaderSubjects::BOARD`
(`task_board`, board id) are appended to the board, list, Gantt and calendar page actions (`TaskBoardPages::header()`
key `slot_actions`); the task page and panel render `manage/_header_slot.html.twig` for `TaskBoardHeaderSubjects::TASK`
(`task`, task id) in their actions row, in the block `nowo_task_header_actions` of `_task_blocks.html.twig` (override it
empty to remove it). The viewer is the signed-in user; UiKit drops hidden and unsafe actions.

## Board index (since 3.20.0)

`manage/index.html.twig` gets `boardCardActions` (Trash (N) of the list's card header, the same definition as the page
action; New board is the page's `cardPrimary` action, drawn again in the card by UiKit 2.86 with the test id
`nowo-task-board-new-card`; the header, in the block `nowo_ui_list_card_header`, is `manage/_board_list_card_header.html.twig`,
variables `actions`, `primary`, `bundle` and, since 3.23.0, `title`: `web_ui.index.card_title`; the template gets it as `boardIndexCardTitle`, and draws no header at all when it would be empty — over an empty list the empty state carries New board, test id `nowo-task-board-new-empty`), `boardSummaries` (`View\BoardIndexSummary` by board id: open / total tasks, last
activity, people, the default view) and `trashCount`. Rows: `_board_row` → `_board_item_main` (with `row_link`,
`summary`), `_board_item_meta`, `_board_item_views` (`icons_only`, `current`), `_board_manage_actions` (`kebab`).

## Import plan wizard (unreleased)

`manage/import_plan.html.twig` (the guided import, with `sync.plans.enabled`) is one shell for every step: the stepper
`manage/_import_plan_steps.html.twig` (vars `stepItems` — UiKit `steps` items — and `stepCompact`, the narrow-screen
summary), the step's card, and the sticky footer `manage/_import_plan_actions.html.twig` (UiKit `form_actions`,
`cancel_first`: Back, then the primary; vars `back`, `submit` (false = none), `label`, `extra_actions`). The page sets
`nowo_ui_chrome: 'compact'`. The Lists step renders `manage/_import_plan_tree.html.twig` per level (vars `tree`,
`parent`, `depth`, `form`; block `nowo-task-plan-tree__*`), which is also the fragment the script fetches
(`fragment=level`); a provider failure answers `manage/_import_plan_tree_error.html.twig` (var `error`). Step blocks:
`nowo_task_board_import_plan_<step>`. Test ids: `nowo-task-plan-steps`, `nowo-task-plan-back`, `nowo-task-plan-next`,
`nowo-task-plan-node`, `nowo-task-plan-node-open`, `nowo-task-plan-node-check`, `nowo-task-plan-tree-summary`,
`nowo-task-plan-tree-errors`, `nowo-task-plan-lists-as-tags`, `nowo-task-plan-board-single`,
`nowo-task-plan-field-type`, `nowo-task-plan-run-hint`. Every option's description is a translation key
`task_board.import_plan.<area>.<option>_help` (host-overridable); `people.match_rule_help` and `connect.storage_help` are
empty host slots.

## Layout

`web_ui.layout_template`: null = `nowo_ui_kit.layouts.admin`. Since 3.0.0 a layout without `nowo_ui_page_header` (a pre-2.0 layout) fails when a page is rendered: the 2.x bridge `manage/_legacy_layout.html.twig` was removed. See [UPGRADING](UPGRADING.md#templates-twig-and-layout).

## Public hooks

Stable across minors: `data-nowo-task-title`, `data-nowo-task-column` (cards, list rows, Gantt bars, subtasks, calendar chips and rows), `data-nowo-task-panel` (panel fragment), since 2.6.0 `data-nowo-task-can-edit` on it (`true` / `false`, the server's edit decision), since 2.5.0 `data-nowo-task-nav` (`view` / `subtasks`), `data-nowo-task-nav-position`, `data-nowo-task-nav-context` (`panel` / `page`) and `data-nowo-task-edit-form`, `data-task-id`, `data-task-panel-url`, the classes in [UPGRADING](UPGRADING.md#to-200-uikit-page-contract), and the page roots `nowo-task-page`, `nowo-task-panel-fragment`.
