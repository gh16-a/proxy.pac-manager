# `make db-restore`

[Русская версия](db-restore.md)

Restores the database from a compressed SQL dump (`.sql.gz`).

> **Protection:** Blocked in `APP_ENV=prod` and requires manual confirmation (`y`).

## Usage
```bash
make db-restore
make db-restore var/backups/postgres_20260501_120000.sql.gz
```
