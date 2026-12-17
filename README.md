# TaskBoard Bundle

[![CI](https://github.com/nowo-tech/TaskBoardBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/TaskBoardBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/task-board-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/task-board-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/task-board-bundle.svg)](https://packagist.org/packages/nowo-tech/task-board-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%20LTS%20%7C%208.1%2B-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/TaskBoardBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/TaskBoardBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** Give it a **star** on [GitHub](https://github.com/nowo-tech/TaskBoardBundle) so more developers can find it.

Symfony bundle for **task boards, teams, and managers** (kanban, list, Gantt). Optional integration with [TimeTrackBundle](https://github.com/nowo-tech/TimeTrackBundle) for timers and time aggregation.

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly** (worker mode with kernel not reset between requests — see [FRANKENPHP-WORKER-AUDIT.md](docs/FRANKENPHP-WORKER-AUDIT.md)).

## Features

- Boards, columns, tasks, teams, and team members (manager/member roles)
- **Task import** from ClickUp, Jira, and Trello (CSV/JSON) via manage UI or `nowo:task-board:import`
- Web UI at `/tools/task-board` (kanban, list, Gantt, task detail)
- Vite + Stimulus assets for board interactions
- **Multi-tenant hosts (1.10, opt-in):** boards per tenant under the host's own URLs (`tenancy.tenant_paths`), links from tasks to host objects (issues, orders…) with a resolver, an assignee provider, events after every task write, and template blocks / partials with a recursive subtask tree — see [Usage](docs/USAGE.md#multi-tenant-hosts-since-110); since 2.6 each tenant path may say whether its index opens a single board (`tenant_paths[].open_single_board`)
- **Columns and task panel (1.11):** column icons, rename / colour / delete, reusable column sets (save a board's columns, apply them to a new or existing board), and a task panel fragment for side drawers (`data-task-panel-url` on cards, list rows and Gantt bars; since 2.6 the panel root carries `data-nowo-task-can-edit`); no inline styles in the templates — see [Usage](docs/USAGE.md#columns-column-sets-and-the-task-panel-since-111)
- **Comments and @mentions (1.16):** comments interleaved with the task activity, @mentions of the people who can read the task (host resolver), events to notify them — see [Usage](docs/USAGE.md#comments-and-mentions-since-116)
- **Dependencies, time and Gantt scales (1.15):** add / remove dependencies with cycle checks, time tracking with the estimate deviation, list time columns, Gantt in hours / days / weeks / months with a configurable week start — see [Usage](docs/USAGE.md#dependencies-time-and-gantt-scales-since-115)
- **Provider sync with ClickUp (1.23, opt-in; full import 1.25):** follow a ClickUp list, folder or space; since 1.25 people are mapped through a per-tenant directory (verified e-mails, a mapping never grants access), with creator and creation date, assignees, watchers, checklists, comment authors, status types and tracked time handed to the host — see [sync.md](docs/sync.md). The bundle only reads ClickUp (`GET`) and never stores a token. *ClickUp returns other people's tracked time only to workspace owners and admins*: with a member token only the token user's own time is imported.
- **Provider sync with Jira Cloud (3.12, opt-in):** follow a Jira project or board with an API token (site + account e-mail + token, the site guarded to `https://<name>.atlassian.net`): issues, sub-tasks, statuses by category, priority, due date, labels, rich text as safe Markdown, links, estimates, people, watchers, comments, attachments and worklogs, read only — see [sync.md](docs/sync.md#jira-cloud-since-3120).
- **Provider sync with Trello (3.19, opt-in):** follow a Trello list or board with an API key and token (sent in the `Authorization` header only, never in an address): cards with the list as column, labels, members, checklists as sub-tasks, comments and files, read only — see [sync.md](docs/sync.md#trello-since-3190).
- **Guided import from ClickUp (3.2, opt-in):** several ClickUp lists of one workspace into boards in one resumable background job — connect (OAuth or a token), choose, map statuses, fields and people, preview with a duration estimate, run, summary; re-import never duplicates; a shared request budget per token — see [sync.md](docs/sync.md#guided-import-from-clickup-import-plans-since-320).
- **Native fields from the import and a Custom fields page (3.3):** ClickUp text, number and drop-down fields can land on editable native fields (found again by their origin, a value changed here is never overwritten), and each board has a page to add, edit and delete its fields — see [sync.md](docs/sync.md#native-fields-from-the-import-since-330) and [USAGE](docs/USAGE.md#custom-fields-page-since-330).
- **Edit and delete boards, quick add of several tasks (3.11):** *Edit board* (name, icon, description, slug) and *Delete board* (type the name; tasks erased, tracked time kept) from the board headers and every board list row, as on-demand dialogs for whoever may manage the board; a column's *New task* box takes one task per line, and the add task dialog chooses a parent — see [USAGE](docs/USAGE.md#edit-and-delete-boards-since-311).
- **Client API v1 for Beacon Desktop (3.4, opt-in):** a stateless, versioned API at `/api/task-board/v1` over the Task API's rules — contexts, cursors, My tasks buckets, tokens/1 text filtered per reader, `If-Match` and idempotent creates — see [CLIENT-API](docs/CLIENT-API.md); also a personal-data export (UserKit section `task_board`) and "Forget this person" on the People page (3.4) — see [Usage](docs/USAGE.md#personal-data-export-since-340)
- **Multi-board task list (2.13, opt-in):** "All tasks" over the boards a host lets the viewer read (deny by default, every board re-checked), with a Board / Project column, filters, server-side pagination, the workload per person and a formula-safe CSV / XLSX export — see [Usage](docs/USAGE.md#multi-board-task-list-since-213)
- **Standard Symfony and DDD hosts (2.15; 3.0):** framework-free host ports (the entity-, request- and upload-typed 2.14 interfaces were removed in 3.0), id and snapshot accessors on the events, and a private entity manager that never flushes your own (the only mode since 3.0) — see [Architecture](docs/ARCHITECTURE.md)
- **Calendar working days, holidays and leave (2.14, opt-in):** a host provider shades the viewer's non-working days, warns on a task whose assignee is off, and can make a drag snap to the next working day — see [Usage](docs/USAGE.md#calendar-working-days-holidays-and-leave-since-214)
- **Calendar event sources (2.24):** timed events of other parts of the application (meetings, calls, bookings) on a board's calendar next to its tasks, tenant-scoped and filtered by the source per viewer, with drag or keyboard moves to another day and optimistic concurrency — see [Usage](docs/USAGE.md#calendar-events-of-other-sources-since-224)
- **Optional TimeTrack integration** — task provider, team context, and automatic `total_time_seconds` aggregation when TimeTrack is installed

## Installation

```bash
composer require nowo-tech/task-board-bundle
```

For time tracking, also install TimeTrack and wire the providers:

```bash
composer require nowo-tech/time-track-bundle
```

```yaml
# config/packages/nowo_time_track.yaml
nowo_time_track:
    task_provider: nowo_task_board.task_provider
    team_context_provider: nowo_task_board.team_context_provider
```

See [Installation](docs/INSTALLATION.md).

## Demo

The bundle ships its own FrankenPHP demo (`demo/symfony8`, Symfony 8.2, MySQL, UiKit shell). The demo signs you in
automatically as `demo@example.com`.

```bash
make -C demo up-symfony8          # http://localhost:8024
make -C demo/symfony8 test-e2e    # Playwright + axe (demo must be up)
make -C demo down-symfony8
```

![Boards list](docs/images/demo/board-index.webp)

![Kanban board](docs/images/demo/board.webp)

![List view](docs/images/demo/board-list.webp)

Refresh the screenshots with `make -C demo/symfony8 demo-screenshots` (demo up).

See [DEMO-FRANKENPHP.md](docs/DEMO-FRANKENPHP.md) for classic / worker mode. TimeTrackBundle's demo also embeds the
board next to the timer when you want to try both bundles together.

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)
- [Roadmap](docs/ROADMAP.md)

### Additional documentation

- [Client API v1](docs/CLIENT-API.md)
- [PSR evaluation (REQ-CS-007)](docs/PSR.md)
- [GitHub Actions CI requirements](docs/GITHUB_CI.md)
- [Demo notes](docs/DEMO-FRANKENPHP.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Import export guides](docs/import/README.md) (ClickUp, Jira, Trello)

## Tests and coverage

```bash
make test
make test-coverage
make test-ts
make release-check
```

| Language | Suite | Coverage | Gate |
| --- | --- | --- | --- |
| PHP | PHPUnit 11: `unit` + `functional` (HTTP pages and writes, Doctrine repositories on SQLite; MySQL in CI), `make test-coverage` | **100%** (36393/36393 statements, 41808/41808 elements) | `make test-coverage-100` / `scripts/check-coverage.php` (100%, CI coverage job) |
| TS/JS | Vitest + v8, `make test-ts` (prints the global % with `.scripts/ts-coverage-percent.sh`) | **100%** (min of statements / branches / functions / lines; 787/787 lines, 740/740 branches) | `vitest.config.ts` thresholds (100%) |
| Python | — | N/A | — |

Figures from CI (`ci.yml`, Code Coverage job) on `main` at 3.22.0 (`6490d69`, 2026-12-17). Only `src/Resources` (Twig,
translations, config, built assets) is outside the PHP measure; see [CONTRIBUTING](docs/CONTRIBUTING.md#test-suites-req-test-003).

## License

MIT — see [LICENSE](LICENSE).
