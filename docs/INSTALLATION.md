# Installation

## Table of contents

- [Requirements](#requirements)
- [Composer](#composer)
- [Symfony Flex recipe](#symfony-flex-recipe)
- [TimeTrack integration (optional)](#timetrack-integration-optional)
- [Doctrine schema](#doctrine-schema)
- [Security firewall](#security-firewall)
- [Translations](#translations)
- [Assets](#assets)
- [Demo](#demo)
- [Twig Extra Bundle (REQ-TWIG-004)](#twig-extra-bundle-req-twig-004)

## Requirements

- **FormKitBundle** (`nowo-tech/form-kit-bundle` ^2.0) — dashboard/admin Symfony forms (`FormOptionsTrait`, profile `task_board`). Register `NowoFormKitBundle` in `config/bundles.php` (Flex / demo). Optional host YAML: `config/packages/nowo_form_kit.yaml`.

- PHP 8.2+ (< 8.7)
- Symfony 7.4+ or 8.x
- Doctrine ORM 3.7+
- Doctrine Bundle 2.10+ (Symfony 7.x) or 3.0+ (Symfony 8.x)

**Recommended** (installed by the Flex recipe for rich task descriptions):

- `nowo-tech/tiptap-editor-bundle`
- `nowo-tech/tag-input-bundle`

Both are optional: without them the task form falls back to a plain `<textarea>` description and a comma-separated tags text field. With the Tiptap bundle installed, the `task` editor profile used by the task form is seeded automatically (see [CONFIGURATION.md](CONFIGURATION.md#rich-description-editor-tiptap-profile-task)); you do not need to define it.

**Optional** (time tracking integration):

- [TimeTrack Bundle](https://github.com/nowo-tech/TimeTrackBundle) ^1.0 — task provider, team context, and automatic `total_time_seconds` aggregation

## Composer

```bash
composer require nowo-tech/task-board-bundle
```

TaskBoard works standalone. To enable TimeTrack integration:

```bash
composer require nowo-tech/time-track-bundle
```

## Symfony Flex recipe

When using Flex, the recipe registers:

- `config/packages/nowo_task_board.yaml`
- `config/routes/nowo_task_board.yaml`

Manual install:

```php
// config/bundles.php
Nowo\TaskBoardBundle\TaskBoardBundle::class => ['all' => true],
```

```yaml
# config/routes/nowo_task_board.yaml
nowo_task_board:
    resource: .
    type: nowo_task_board
```

## TimeTrack integration (optional)

When TimeTrack is installed, TaskBoard registers `nowo_task_board.task_provider` and `nowo_task_board.team_context_provider` automatically. Wire them in your TimeTrack config:

```yaml
# config/packages/nowo_time_track.yaml
nowo_time_track:
    task_provider: nowo_task_board.task_provider
    team_context_provider: nowo_task_board.team_context_provider
```

Without TimeTrack, the bundle runs normally; time-tracking bridges and `TimeSpentAggregatorListener` are not loaded.

## Doctrine schema

Configure `user_class` and `table_prefix`, then update schema:

```bash
php bin/console doctrine:schema:update --force
# or create a migration
```

Tables use the prefix `task_board_` by default (e.g. `task_board_boards`, `task_board_tasks`, `task_board_teams`).

Provider sync (`sync.enabled`) maps extra tables; their DDL is in [UPGRADING](UPGRADING.md) (sync tables in *To
1.23.0*, the people directory and the 1.25 columns in [*To 1.25.0*](UPGRADING.md#schema-change-with-syncenabled-true-only)).
Hosts without the sync get no sync table.

## Security firewall

Manage routes require authentication:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/tools/task-board, roles: ROLE_USER }
        # Since 3.35: the search of the task pickers, called by the board pages (routes.task_choices)
        - { path: ^/api/taskboard/v1/board/, roles: ROLE_USER }
```

The pickers' route needs the **session** firewall of the board pages. When a stateless or token firewall covers `^/api`,
move it: `nowo_task_board.routes.task_choices.path: /tools/task-board/board/{boardId}/task-choices`.

See [Configuration](CONFIGURATION.md) for `TaskBoardAccessCheckerInterface`, team membership resolver, and access events.

## Translations

The bundle ships **EN**, **ES**, **DE**, **FR**, **IT**, **NL**, and **PT** under the `NowoTaskBoardBundle` domain. Override in `translations/bundles/NowoTaskBoardBundle/` or your app's `translations/` folder.

## Assets

Install bundle public assets:

```bash
php bin/console assets:install
```

Templates load `asset('js/task-board.js', 'nowo_task_board')`. After upgrading to 1.1.1+, run `php bin/console assets:install`. Rebuild with `pnpm run build` in the bundle repo if you fork it.

## Demo

Combined demo with TimeTrack:

```bash
make -C TimeTrackBundle/demo up-symfony8
# http://localhost:8024/tools/task-board
# http://localhost:8024/tools/time-track
```

Login: `demo@example.com` / `demo`

## Twig Extra Bundle (REQ-TWIG-004)

This package ships Twig templates. Host applications **must** install and enable Twig Extra:

```bash
composer require twig/extra-bundle twig/string-extra
```

Register `Twig\Extra\TwigExtraBundle\TwigExtraBundle` in `config/bundles.php` (Flex usually does this). Demos already include the same stack. The package `release-check` runs `make check-twig-extra` to guard this contract.
