# `make db-restore`

[English version](db-restore.en.md)

Восстанавливает базу данных из сжатого дампа (`.sql.gz`).

> **Защита:** Заблокировано в `APP_ENV=prod` и требует подтверждения (`y`).

## Использование
```bash
make db-restore
make db-restore var/backups/postgres_20260501_120000.sql.gz
```
