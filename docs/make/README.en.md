# `Makefile` Command Reference

[Русская версия](README.md)

A complete reference of available `make` targets for managing the environment, Docker containers, database, backups, and testing.

## Initial Setup
* [`make env-init`](env-init.en.md) — create `.env.local` with auto-generated secrets and an available port
* [`make admin-init`](admin-init.en.md) — create the administrator account using `.env` credentials
* [`make env-setup`](env-setup.en.md) — full one-command project setup from scratch

## Application Commands
* [`make app-admin-create`](app-admin-create.en.md) — create a new administrator account (`app:create-admin`)
* [`make app-pac-generate`](app-pac-generate.en.md) — generate the PAC file (`app:pac:generate`, defaults to `--dry-run`)

## Docker Management
* [`make up`](up.en.md) — start containers in detached mode
* [`make build`](build.en.md) — rebuild images and start containers
* [`make deploy`](deploy.en.md) — pull code, resolves the APP_VERSION from Git tags to rebuild images and start containers
* [`make update-images`](update-images.en.md) — update Docker images to rebuild images and start containers
* [`make down`](down.en.md) — stop and remove containers while keeping volumes intact
* [`make down-volumes`](down-volumes.en.md) — stop containers and permanently delete volumes and database data
* [`make restart`](restart.en.md) — restart all project containers
* [`make ps`](ps.en.md) — list project containers and their status
* [`make logs`](logs.en.md) — follow container logs
* [`make shell`](shell.en.md) — open an interactive shell (`sh`) inside the PHP container

## Symfony & Composer
* [`make php`](php.en.md) — run PHP inside the container with arbitrary arguments
* [`make sf`](sf.en.md) — run Symfony console commands (`bin/console`)
* [`make cc`](cc.en.md) — clear the Symfony application cache (`cache:clear`)
* [`make composer`](composer.en.md) — run Composer commands inside the container
* [`make install`](install.en.md) — install PHP dependencies (`composer install`)

## Database
* [`make migrate`](migrate.en.md) — apply pending Doctrine migrations
* [`make diff`](diff.en.md) — generate a new Doctrine migration from entity changes
* [`make status`](status.en.md) — display Doctrine migration status
* [`make fixtures`](fixtures.en.md) — load database fixtures
* [`make db-reset`](db-reset.en.md) — drop, recreate, migrate, and seed the database from scratch

## Backup & Restore
* [`make db-backup`](db-backup.en.md) — create a compressed database dump and rotate old backups
* [`make db-backups`](db-backups.en.md) — list available database backups
* [`make db-restore`](db-restore.en.md) — restore the database from a compressed dump

## Health & Diagnostics
* [`make health`](health.en.md) — verify container status, ports, and local HTTP response

## Testing & Code Quality
* [`make tests`](tests.en.md) — run PHPUnit test suite
* [`make tests-dox`](tests-dox.en.md) — run PHPUnit tests in `--testdox` format
* [`make ti`](ti.en.md) — interactive PHPUnit test runner loop (`tests/interactive.sh`)
* [`make stan`](stan.en.md) — run PHPStan static analysis
* [`make cs-fix`](cs-fix.en.md) — auto-format code using PHP CS Fixer

## Help
* [`make help`](help.en.md) — display all available targets with localized descriptions
