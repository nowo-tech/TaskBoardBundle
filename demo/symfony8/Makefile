# Prefer Compose V2; absolute docker path avoids shadowing by local docker/ when PATH has "." (REQ-MAKE-010).
DOCKER_BIN := $(shell PATH="/usr/local/bin:/usr/bin:/bin:$$PATH" command -v docker 2>/dev/null)
ifeq ($(DOCKER_BIN),)
COMPOSE ?= docker-compose
else
COMPOSE ?= $(shell $(DOCKER_BIN) compose version >/dev/null 2>&1 && echo "$(DOCKER_BIN) compose" || echo "docker-compose")
endif
DC := :; $(COMPOSE)
SERVICE_PHP = php

.PHONY: help ensure-env up down composer-install build install database database-empty shell test update-bundle fixtures verify release-check test-e2e demo-screenshots

help:
	@echo "TaskBoard Bundle — Symfony 8.2 Demo"
	@echo ""
	@echo "  up             Start demo (FrankenPHP, port from .env)"
	@echo "  down           Stop containers"
	@echo "  update-bundle  Sync the bundle code (dump-autoload, assets:install, cache clear)"
	@echo "  test           update-bundle + demo PHPUnit suite"
	@echo "  verify         REQ-TEST-011: HTTP 200 on /tools/task-board"
	@echo "  release-check  up + update-bundle + test + verify (REQ-DEMO-007)"
	@echo "  demo-screenshots Refresh docs/images/demo/*.webp (REQ-DEMO-013, demo must be up)"
	@echo "  test-e2e       Playwright + axe: the provider connection flow (demo must be up)"

ensure-env:
	@test -f .env || (cp .env.example .env && echo "Created .env from .env.example")
	@rm -f .env.dev

composer-install:
	@echo "Installing Composer dependencies (ephemeral container)..."
	$(DC) run --rm --no-deps --entrypoint "" -e COMPOSER_MEMORY_LIMIT=-1 $(SERVICE_PHP) \
		composer install --no-interaction --no-scripts

up: ensure-env
	@if [ ! -f .env ]; then cp .env.example .env; fi
	@rm -f .env.dev
	@$(MAKE) composer-install
	@$(DC) up -d
	@echo "Waiting for FrankenPHP to stay up..."
	@ok=0; \
	for i in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15; do \
		if $(COMPOSE) exec -T $(SERVICE_PHP) true 2>/dev/null; then ok=1; break; fi; \
		sleep 2; \
	done; \
	if [ "$$ok" != "1" ]; then \
		echo "Demo php container failed to stay up. Recent logs:"; \
		$(COMPOSE) logs --tail=100 $(SERVICE_PHP) || true; \
		exit 1; \
	fi
	@$(COMPOSE) exec -T $(SERVICE_PHP) rm -rf var/cache/* 2>/dev/null || true
	@rm -f .env.dev
	@$(COMPOSE) exec -T $(SERVICE_PHP) test -f bin/console && $(COMPOSE) exec -T $(SERVICE_PHP) composer run-script post-install-cmd || true
	@echo "Waiting for MySQL from PHP container..."
	@i=0; \
	while [ $$i -lt 30 ]; do \
		if $(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:database:drop --force --if-exists 2>/dev/null \
		   && $(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:database:create --if-not-exists 2>/dev/null; then \
			break; \
		fi; \
		i=$$((i+1)); \
		sleep 2; \
	done; \
	if [ $$i -ge 30 ]; then \
		echo "MySQL not reachable from demo PHP container"; \
		$(COMPOSE) logs --tail=50 mysql $(SERVICE_PHP) || true; \
		exit 1; \
	fi
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:schema:create --no-interaction || \
		$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:migrations:migrate --no-interaction
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:fixtures:load --no-interaction || true
	@PORT=$$(grep "^PORT=" .env 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	[ -z "$$PORT" ] && PORT=$$(grep "^PORT=" .env.example 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	echo "Demo started at: http://localhost:$$PORT"

down:
	@$(COMPOSE) down

build:
	@$(COMPOSE) build

install:
	@$(COMPOSE) exec -T $(SERVICE_PHP) composer install

database:
	@$(COMPOSE) exec -T $(SERVICE_PHP) composer database

# Since TaskBoard 3.9.0 (audit ZFT-L5): the schema from the mapping, then every migration marked as run (as `install`
# does); replaying the chain on an empty MySQL database stopped at Version20261101120000 (FK collation mismatch).
database-empty:
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:database:drop --force --if-exists
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:database:create --if-not-exists
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:schema:create --no-interaction
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:migrations:sync-metadata-storage --no-interaction
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:migrations:version --add --all --no-interaction
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:fixtures:load --no-interaction
	@echo "Database emptied and fixtures reloaded."

fixtures:
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console doctrine:fixtures:load --no-interaction --append

shell:
	@$(COMPOSE) exec $(SERVICE_PHP) sh

# Demo PHPUnit suite (APP_ENV=test): the kernel boots with the bundle under test and imports its routes.
test: update-bundle
	@$(COMPOSE) exec -T $(SERVICE_PHP) vendor/bin/phpunit

update-bundle:
	@$(COMPOSE) exec -T $(SERVICE_PHP) composer dump-autoload
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console assets:install public --symlink
	@$(COMPOSE) exec -T $(SERVICE_PHP) php bin/console cache:clear --env=dev --no-warmup || true

verify:
	@if [ ! -f .env ]; then cp .env.example .env 2>/dev/null || true; fi
	@port=$$(grep '^PORT=' .env 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	[ -z "$$port" ] && port=$$(grep '^PORT=' .env.example 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	[ -z "$$port" ] && port=8024; \
	$(COMPOSE) up -d 2>/dev/null; sleep 8; \
	code=$$(curl -s -o /dev/null -w "%{http_code}" "http://127.0.0.1:$$port/tools/task-board" 2>/dev/null || echo "000"); \
	if [ "$$code" = "200" ]; then echo "OK (HTTP $$code)"; else echo "Failed (HTTP $$code)"; exit 1; fi

# REQ-DEMO-007: sync the bundle code before the demo tests and the final healthcheck.
release-check: up
	@$(MAKE) --no-print-directory update-bundle
	@$(MAKE) --no-print-directory test
	@$(MAKE) --no-print-directory verify

# Since 1.23: Playwright e2e with axe (the official Playwright image; the demo must be up).
# The image tag always follows the exact @playwright/test version pinned in e2e/package.json (browsers ship with the image).
PLAYWRIGHT_VERSION := $(shell sed -n 's/.*"@playwright\/test": "\([0-9.]*\)".*/\1/p' e2e/package.json)
PLAYWRIGHT_IMAGE ?= mcr.microsoft.com/playwright:v$(PLAYWRIGHT_VERSION)-jammy

test-e2e:
	@mkdir -p e2e/node_modules
	@PORT=$$(grep "^PORT=" .env 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	[ -z "$$PORT" ] && PORT=$$(grep "^PORT=" .env.example 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	docker run --rm --network host --ipc=host \
		-v "$(CURDIR)/e2e:/e2e" -w /e2e \
		-e DEMO_BASE_URL=http://127.0.0.1:$$PORT \
		$(PLAYWRIGHT_IMAGE) \
		bash -lc 'npm ci --no-fund --no-audit && npx playwright test $(PW_ARGS)'

# REQ-DEMO-013: README screenshots (Playwright PNG, converted to WebP with sharp; the demo must be up).
demo-screenshots:
	@mkdir -p ../../docs/images/demo e2e/node_modules
	@PORT=$$(grep "^PORT=" .env 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	[ -z "$$PORT" ] && PORT=$$(grep "^PORT=" .env.example 2>/dev/null | cut -d= -f2 | tr -d '\r'); \
	docker run --rm --network host --ipc=host \
		-v "$(CURDIR)/e2e:/e2e" \
		-v "$(CURDIR)/../../docs/images/demo:/screenshots" \
		-w /e2e \
		-e DEMO_BASE_URL=http://127.0.0.1:$$PORT \
		-e SCREENSHOT_DIR=/screenshots \
		$(PLAYWRIGHT_IMAGE) \
		bash -lc 'npm ci --no-fund --no-audit && npx playwright test --project=screenshots && node scripts/to-webp.mjs /screenshots'
	@echo "Screenshots written under docs/images/demo/ (WebP)"
