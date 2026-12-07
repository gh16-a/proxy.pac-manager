# `make down-volumes`

[Русская версия](down-volumes.md)

Stops containers and **permanently deletes all data**, including Docker volumes and the PostgreSQL data directory (`POSTGRES_DATA_DIR`).

> **Protection:** Blocked in `APP_ENV=prod` and requires manual confirmation (`y`).

## Usage
```bash
make down-volumes
```
