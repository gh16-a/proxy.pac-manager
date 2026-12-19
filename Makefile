# Default target when running `make` without arguments
.DEFAULT_GOAL := help

# === Load environment variables ===
-include .env
-include .env.local
export


BUILD_FLAGS ?=
# Base variables (can be overridden in .env.local or CLI)
APP_ENV ?= dev
DC ?= docker compose
# Удаляем двойные и одинарные кавычки, если переменная DC была задана в .env.local в кавычках
DC := $(subst ",,$(subst ',,$(DC)))

PHP_CONTAINER ?= php
IS_TEST_ENV = $(if $(filter test,$(APP_ENV)),1,)
EXEC = $(DC) exec -e APP_ENV=$(APP_ENV) $(PHP_CONTAINER) $(if $(IS_TEST_ENV),env -u DATABASE_URL,)
CONSOLE = $(EXEC) bin/console
COMPOSER = $(EXEC) composer

# Web server port
HTTP_PORT ?= 8080

# Web server container name
WEB_CONTAINER ?= nginx
# Recreate test database before running tests (=1)
TESTS_DB_RECREATE ?= 0

# Database container name
DB_CONTAINER ?= db
# Backup storage path
BACKUP_DIR ?= var/backups
# Maximum number of backup days
BACKUP_KEEP_DAYS ?= 10
# Minimum number of backup files
BACKUP_MIN_KEEP ?= 3

# db-backup settings
# DB_TYPE=postgres|mysql|sqlite
DB_TYPE ?= postgres
POSTGRES_USER ?= pac
POSTGRES_DB ?= pac
MYSQL_USER ?= pac
MYSQL_DATABASE ?= pac
SQLITE_PATH ?= var/data.db

# === Localization (.make/lang.en.mk or .make/lang.ru.mk) ===
# Auto-detect from system LANG if not set in .env.local (e.g., MAKE_LANG=en or MAKE_LANG=ru)
MAKE_LANG ?= $(if $(findstring ru,$(LANG)),ru,en)
-include .make/lang.$(MAKE_LANG).mk
export

# === Flexible arguments passing (ARGS or positional via MAKECMDGOALS) ===
ARG_TARGETS := sf logs tests composer php ti stan cs-fix
ARG_TARGETS += app-admin-create app-pac-generate
ARG_TARGETS += db-restore

ifneq ($(filter $(firstword $(MAKECMDGOALS)),$(ARG_TARGETS)),)
  ARGS := $(wordlist 2,$(words $(MAKECMDGOALS)),$(MAKECMDGOALS))
  export ARGS
  ifneq ($(ARGS),)
    %:
	@:
  endif
endif

# --- $(SEC_SETUP) ---

# Prepare .env.local based on .env.local.example
.PHONY: env-init
env-init: ## $(DESC_ENV_INIT)
	@OLD_DB_PASS=""; \
	if [ -f .env.local ]; then \
		printf "\033[33m$(MSG_ENV_CONFIRM_OVERWRITE) \033[0m"; \
		read ans; \
		if [ "$$ans" != "y" ] && [ "$$ans" != "Y" ]; then \
			echo "$(MSG_CANCELLED)"; \
			exit 1; \
		fi; \
		cp .env.local .env.local.bak; \
		echo "\033[36m$(MSG_ENV_BACKUP_CREATED)\033[0m"; \
		EXISTING_PASS=$$(grep -E '^DB_PASSWORD=' .env.local.bak | head -n 1 | cut -d= -f2- | tr -d '"' | tr -d "'"); \
		if [ -n "$$EXISTING_PASS" ] && [ "$$EXISTING_PASS" != "CHANGE_ME_DB_PASSWORD" ]; then \
			printf "\033[33m$(MSG_ENV_KEEP_DB_PASS) \033[0m"; \
			read keep_db; \
			if [ "$$keep_db" != "n" ] && [ "$$keep_db" != "N" ]; then \
				OLD_DB_PASS="$$EXISTING_PASS"; \
			fi; \
		fi; \
	fi; \
	cp .env.local.example .env.local; \
	PORT=8080; \
	while python3 -c "import socket, sys; s = socket.socket(); res = s.connect_ex(('127.0.0.1', $$PORT)); s.close(); sys.exit(0 if res == 0 else 1)" 2>/dev/null; do \
		PORT=$$((PORT + 1)); \
	done; \
	SECRET_APP=$$(openssl rand -hex 16); \
	SECRET_PAC=$$(openssl rand -hex 24); \
	SECRET_ADMIN=$$(openssl rand -hex 12); \
	if [ -n "$$OLD_DB_PASS" ]; then \
		SECRET_DB="$$OLD_DB_PASS"; \
		DB_WARN=0; \
	else \
		SECRET_DB=$$(openssl rand -hex 16); \
		DB_WARN=1; \
	fi; \
	sed -e "s/CHANGE_ME_HTTP_PORT/$$PORT/g" \
	    -e "s/CHANGE_ME_APP_SECRET/$$SECRET_APP/g" \
	    -e "s/CHANGE_ME_PAC_TOKEN/$$SECRET_PAC/g" \
	    -e "s/CHANGE_ME_ADMIN_PASSWORD/$$SECRET_ADMIN/g" \
	    -e "s/CHANGE_ME_DB_PASSWORD/$$SECRET_DB/g" \
	    .env.local > .env.local.tmp && mv .env.local.tmp .env.local; \
	echo "\033[32m$(MSG_ENV_CREATED) (HTTP_PORT=$$PORT)\033[0m"; \
	if [ "$$DB_WARN" = "1" ]; then \
		echo "\033[33m$(MSG_ENV_DB_NEW_PASS_WARN)\033[0m"; \
	else \
		echo "\033[36m$(MSG_ENV_DB_KEPT_PASS_INFO)\033[0m"; \
	fi

# Create admin using env credentials
.PHONY: admin-init
admin-init: ARGS = "${ADMIN_EMAIL}" "${ADMIN_PASSWORD}"
admin-init: app-admin-create

.PHONY: env-setup
env-setup: guard-not-running ## $(DESC_ENV_SETUP)
	@if [ ! -f .env.local ]; then \
		$(MAKE) --no-print-directory guard-env-local && \
		exec $(MAKE) --no-print-directory env-setup; \
	fi
	@$(MAKE) --no-print-directory deploy admin-init health
	@$(MAKE) sf --no-print-directory cache:warmup
	@echo "==== Login with \033[32m$(ADMIN_EMAIL) / \033[32m$(ADMIN_PASSWORD) === "

# --- $(SEC_APP) ---

.PHONY: app-admin-create
app-admin-create: ## $(DESC_APP_ADMIN_CREATE)
	@$(CONSOLE) app:create-admin $(ARGS)

.PHONY: app-pac-generate
app-pac-generate: ## $(DESC_APP_PAC_GENERATE)
	$(CONSOLE) app:pac:generate $(if $(ARGS),$(ARGS),--dry-run)

# --- $(SEC_DOCKER) ---

.PHONY: up
up: guard-env-local ## $(DESC_UP)
	$(DC) --env-file .env.local up -d --remove-orphans
	@$(MAKE) --no-print-directory check-public-port

.PHONY: build
build: guard-env-local ## $(DESC_BUILD)
	@VERSION=$$(git describe --tags --match "v[0-9]*" --always | sed -e 's/^v//' -e 's/-g/-/'); \
	echo "APP_VERSION: $$VERSION"; \
	APP_VERSION=$$VERSION $(DC) --env-file .env.local build $(BUILD_FLAGS)

.PHONY: deploy

deploy: ## $(DESC_DEPLOY)
	git fetch --tags --force
	git pull --ff-only
	$(MAKE) --no-print-directory build up migrate

.PHONY: update-images

update-images: ## $(DESC_UPDATE_IMAGES)
	$(DC) --env-file .env.local pull --ignore-pull-failures
	@$(MAKE) BUILD_FLAGS="--pull --no-cache" --no-print-directory build up
	docker image prune -f

.PHONY: down
down: ## $(DESC_DOWN)
	$(DC) down

.PHONY: down-volumes
down-volumes: guard-not-prod confirm-reset ## $(DESC_DOWN_VOLUMES)
	$(DC) --env-file .env.local down -v
	@if [ -n "$(POSTGRES_DATA_DIR)" ] && [ -d "$(POSTGRES_DATA_DIR)" ]; then \
		echo "\033[33m$(MSG_REMOVING_PG_DIR): $(POSTGRES_DATA_DIR)\033[0m"; \
		docker run --rm -v "$(abspath $(POSTGRES_DATA_DIR)):/pgdata" alpine sh -c "rm -rf /pgdata/* /pgdata/.[!.]* /pgdata/..?* 2>/dev/null || true"; \
		rmdir "$(POSTGRES_DATA_DIR)" 2>/dev/null || true; \
	fi

.PHONY: restart
restart: down up ## $(DESC_RESTART)

.PHONY: ps
ps: ## $(DESC_PS)
	$(DC) ps

.PHONY: logs
logs: ## $(DESC_LOGS)
	$(DC) logs -f $(ARGS)

.PHONY: shell
shell: ## $(DESC_SHELL)
	$(EXEC) sh




.PHONY: php
php: ## $(DESC_PHP)
	@$(EXEC) php $$ARGS

# --- $(SEC_SYMFONY) ---

.PHONY: sf
sf: guard-running
sf: ## $(DESC_SF)
	$(CONSOLE) $(ARGS)

.PHONY: cc
cc: ## $(DESC_CC)
	$(CONSOLE) cache:clear $(ARGS)

.PHONY: composer
composer: ## $(DESC_COMPOSER)
	$(COMPOSER) $(ARGS)

.PHONY: install
install: ## $(DESC_INSTALL)
	$(COMPOSER) install

# --- $(SEC_DB) ---

.PHONY: migrate
migrate: ## $(DESC_MIGRATE)
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

.PHONY: diff
diff: guard-not-prod ## $(DESC_DIFF)
	$(CONSOLE) doctrine:migrations:diff

.PHONY: status
status: ## $(DESC_STATUS)
	$(CONSOLE) doctrine:migrations:status --no-interaction

.PHONY: fixtures
fixtures: guard-not-prod ## $(DESC_FIXTURES)
	$(CONSOLE) doctrine:fixtures:load --no-interaction

.PHONY: db-reset
db-reset: guard-not-prod confirm-reset ## $(DESC_DB_RESET)
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(CONSOLE) doctrine:database:create
	$(CONSOLE) doctrine:migrations:migrate --no-interaction
	$(CONSOLE) doctrine:fixtures:load --no-interaction

# --- $(SEC_BACKUP) ---

.PHONY: db-backup
db-backup: guard-running ## $(DESC_DB_BACKUP)
	@mkdir -p $(BACKUP_DIR)
	$(eval BACKUP_FILE := $(BACKUP_DIR)/$(DB_TYPE)_$(shell date +%Y%m%d_%H%M%S).sql.gz)
ifeq ($(DB_TYPE),postgres)
	$(DC) exec -T $(DB_CONTAINER) pg_dump -U "$(POSTGRES_USER)" -d "$(POSTGRES_DB)" --clean --if-exists | gzip > "$(BACKUP_FILE)"
else ifeq ($(DB_TYPE),mysql)
	$(DC) exec -T -e MYSQL_PWD="$(DB_PASSWORD)" $(DB_CONTAINER) mysqldump -u "$(MYSQL_USER)" --add-drop-table "$(MYSQL_DATABASE)" | gzip > "$(BACKUP_FILE)"
else ifeq ($(DB_TYPE),sqlite)
	$(DC) exec -T $(PHP_CONTAINER) sqlite3 "$(SQLITE_PATH)" .dump | gzip > "$(BACKUP_FILE)"
else
	@echo "\033[31m$(MSG_ERR_UNSUPPORTED_DB_TYPE)\033[0m"
	@exit 1
endif
	@echo "\033[32m$(MSG_BACKUP_SAVED) $(BACKUP_FILE)\033[0m"
	@OLD_BACKUPS=$$(ls -1t $(BACKUP_DIR)/$(DB_TYPE)_*.sql.gz 2>/dev/null | tail -n +$$(( $(BACKUP_MIN_KEEP) + 1 )) | while read f; do \
		find "$$f" -mtime +$(BACKUP_KEEP_DAYS) 2>/dev/null; \
	done); \
	if [ -n "$$OLD_BACKUPS" ]; then \
		echo "$$OLD_BACKUPS" | xargs rm -f; \
		echo "\033[36m$(MSG_BACKUP_ROTATED) ($(BACKUP_KEEP_DAYS) d., min: $(BACKUP_MIN_KEEP))\033[0m"; \
	fi

.PHONY: db-backups
db-backups: ## $(DESC_DB_BACKUPS)
	@FILES=$$(ls -1t $(BACKUP_DIR)/$(DB_TYPE)_*.sql.gz 2>/dev/null); \
	if [ -z "$$FILES" ]; then \
		echo "\033[33m$(MSG_BACKUPS_EMPTY) ($(BACKUP_DIR)/)\033[0m"; \
		exit 0; \
	fi; \
	echo "\033[1m$(MSG_BACKUPS_LIST) ($(BACKUP_DIR)/):\033[0m"; \
	ls -lh -t $(BACKUP_DIR)/$(DB_TYPE)_*.sql.gz | awk '{ printf "  \033[36m%-45s\033[0m %6s  (%s %s %s)\n", $$9, $$5, $$6, $$7, $$8 }'; \
	echo "\n$(MSG_BACKUPS_HINT)"

.PHONY: db-restore
db-restore: guard-running guard-not-prod confirm-reset ## $(DESC_DB_RESTORE)
	$(eval TARGET_RESTORE_FILE := $(or $(FILE),$(ARGS),$(shell ls -1t $(BACKUP_DIR)/$(DB_TYPE)_*.sql.gz 2>/dev/null | head -n 1)))
	@if [ -z "$(TARGET_RESTORE_FILE)" ] || [ ! -f "$(TARGET_RESTORE_FILE)" ]; then \
		echo "\033[31m$(MSG_ERR_NO_BACKUP_FILE) ($(TARGET_RESTORE_FILE))\033[0m"; \
		exit 1; \
	fi
	@echo "\033[36m$(MSG_RESTORE_START) $(TARGET_RESTORE_FILE)...\033[0m"
ifeq ($(DB_TYPE),postgres)
	gunzip -c "$(TARGET_RESTORE_FILE)" | $(DC) exec -T $(DB_CONTAINER) psql -U "$(POSTGRES_USER)" -d "$(POSTGRES_DB)" -v ON_ERROR_STOP=1 >/dev/null
else ifeq ($(DB_TYPE),mysql)
	gunzip -c "$(TARGET_RESTORE_FILE)" | $(DC) exec -T -e MYSQL_PWD="$(DB_PASSWORD)" $(DB_CONTAINER) mysql -u "$(MYSQL_USER)" "$(MYSQL_DATABASE)"
else ifeq ($(DB_TYPE),sqlite)
	gunzip -c "$(TARGET_RESTORE_FILE)" | $(DC) exec -T $(PHP_CONTAINER) sqlite3 "$(SQLITE_PATH)"
else
	@echo "\033[31m$(MSG_ERR_UNSUPPORTED_DB_TYPE)\033[0m"
	@exit 1
endif
	@echo "\033[32m$(MSG_RESTORE_SAVED) ($(TARGET_RESTORE_FILE))\033[0m"

# --- $(SEC_STATE) ---

.PHONY: health
health: check-public-port ## $(DESC_HEALTH)
	@if [ -z "$(IS_PHP_RUNNING)" ]; then \
		echo "\033[31m$(MSG_HEALTH_DOWN)\033[0m"; \
		exit 1; \
	fi
	@LIVE_PORT=$$($(DC) port $(WEB_CONTAINER) 80 2>/dev/null | head -n 1 | cut -d: -f2); \
	if [ -z "$$LIVE_PORT" ]; then \
		echo "\033[33m$(MSG_HEALTH_NO_PORT)\033[0m"; \
		exit 1; \
	fi; \
	HTTP_CODE=$$(curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:$$LIVE_PORT/ || echo "000"); \
	if [ "$$HTTP_CODE" = "000" ]; then \
		echo "\033[33m$(MSG_HEALTH_NO_HTTP) (http://localhost:$$LIVE_PORT)\033[0m"; \
		exit 1; \
	else \
		echo "\033[32m$(MSG_HEALTH_OK) http://localhost:$$LIVE_PORT (HTTP $$HTTP_CODE)\033[0m"; \
	fi

# === Guards & Debug (hidden from make help) ===

.PHONY: guard-not-prod
guard-not-prod:
	@if [ "$(APP_ENV)" = "prod" ]; then \
		echo "\033[31m$(MSG_ERR_PROD_HOST)\033[0m"; \
		exit 1; \
	fi
	@CONTAINER_ENV=$$($(DC) exec -T $(PHP_CONTAINER) printenv APP_ENV 2>/dev/null || echo ""); \
	if [ "$$CONTAINER_ENV" = "prod" ]; then \
		echo "\033[31m$(MSG_ERR_PROD_CONTAINER)\033[0m"; \
		exit 1; \
	fi

.PHONY: confirm-reset
confirm-reset:
	@printf "\033[33m$(MSG_CONFIRM_RESET) \033[0m"; \
	read ans; \
	if [ "$$ans" != "y" ] && [ "$$ans" != "Y" ]; then \
		echo "$(MSG_CANCELLED)"; \
		exit 1; \
	fi

# Возвращает ID контейнера, если он запущен, или пустую строку, если остановлен
IS_PHP_RUNNING = $$($(DC) ps -q $(PHP_CONTAINER) 2>/dev/null)

.PHONY: guard-running
guard-running:
	@if [ -z "$(IS_PHP_RUNNING)" ]; then \
		echo "\033[31m$(MSG_ERR_NOT_RUNNING)\033[0m"; \
		exit 1; \
	fi

.PHONY: guard-not-running
guard-not-running:
	@if [ -n "$(IS_PHP_RUNNING)" ]; then \
		echo "\033[31m$(MSG_ERR_ALREADY_RUNNING)\033[0m"; \
		exit 1; \
	fi

# Скрытая проверка (без '##', не засоряет make help)
.PHONY: check-public-port
check-public-port:
	@PORT_BINDING=$$($(DC) port $(WEB_CONTAINER) 80 2>/dev/null | head -n 1); \
	if echo "$$PORT_BINDING" | grep -Eq '^(0\.0\.0\.0|\[::\]):'; then \
		echo "\033[33m$(MSG_HEALTH_PUBLIC_WARN) ($$PORT_BINDING)\033[0m"; \
	fi

.PHONY: guard-env-local
guard-env-local:
	@if [ ! -f .env.local ]; then \
		printf "\033[33m$(MSG_CONFIRM_CREATE_ENV) \033[0m"; \
		read ans; \
		if [ "$$ans" = "y" ] || [ "$$ans" = "Y" ]; then \
			$(MAKE) --no-print-directory env-init; \
		else \
			echo "\033[31m$(MSG_ERR_NO_ENV_LOCAL)\033[0m"; \
			exit 1; \
		fi; \
	fi

.PHONY: guard-test-env
guard-test-env:
	@if [ "$(IS_TEST_ENV)" != "1" ]; then \
		echo "\033[31m$(MSG_ERR_NOT_TEST_ENV)\033[0m"; \
		exit 1; \
	fi

print-local-%:
	@echo '$* = $($*)'

# --- $(SEC_QA) ---

.PHONY: ti
ti: ## $(DESC_TI)
#	@echo "DEBUG MAKE ARGS: [$(ARGS)]"
	sh tests/interactive.sh $(ARGS)

.PHONY: tests-db-drop
tests-db-drop: guard-test-env guard-running
	@$(CONSOLE) doctrine:database:drop --force --if-exists

.PHONY: tests-db-prepare
tests-db-prepare: guard-test-env guard-running
ifeq ($(TESTS_DB_RECREATE),1)
	@echo "$(MSG_RUN_TESTS_DB_DROP)"
	$(MAKE) --no-print-directory APP_ENV=$(APP_ENV) tests-db-drop
endif
	@$(CONSOLE) doctrine:database:create --if-not-exists
	@$(CONSOLE) doctrine:migrations:migrate --no-interaction

.PHONY: tests-prepare
tests-prepare: guard-test-env guard-running tests-db-prepare

.PHONY: tests
tests: APP_ENV = test
tests: guard-running ## $(DESC_TESTS)
	@$(MAKE) --no-print-directory APP_ENV=$(APP_ENV) tests-prepare
	@$(EXEC) bin/phpunit $(ARGS)

.PHONY: tests-dox
tests-dox: ARGS += --testdox
tests-dox: tests ## $(DESC_TESTS_DOX)

.PHONY: stan
stan:  ## $(DESC_STAN)
	$(EXEC) tools/phpstan/vendor/bin/phpstan $$ARGS

.PHONY: cs-fix
cs-fix: ## $(DESC_CS_FIX)
	$(COMPOSER) cs-fix $$ARGS

# --- $(SEC_HELP) ---

.PHONY: help
help: ## $(DESC_HELP)
	@awk ' \
	function resolve(val) { \
		if (match(val, /^\$$\([A-Za-z0-9_]+\)$$/)) { \
			var_name = substr(val, 3, length(val) - 3); \
			if (var_name in ENVIRON) return ENVIRON[var_name]; \
		} \
		return val; \
	} \
	BEGIN { \
		printf "\n$(HELP_USAGE)\n  make \033[36m$(HELP_CMD)\033[0m\n\n$(HELP_AVAIL)\n" \
	} \
	/^# --- .* ---$$/ { \
		sec = $$0; \
		gsub(/^# --- | ---$$/, "", sec); \
		printf "\n\033[1m%s:\033[0m\n", resolve(sec); \
	} \
	/^[a-zA-Z0-9_-]+:.*?##/ { \
		split($$0, a, ":.*## *"); \
		printf "  \033[36m%-18s\033[0m %s\n", a[1], resolve(a[2]); \
	}' Makefile
