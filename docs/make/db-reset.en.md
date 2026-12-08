# `make db-reset`

[Русская версия](db-reset.md)

Completely recreates the database from scratch: drops the database, creates a new one, runs migrations, and loads fixtures.

> **Protection:** Blocked in `APP_ENV=prod` and requires manual confirmation (`y`).

## Usage
```bash
make db-reset
```
