# `make db-backup`

[Русская версия](db-backup.md)

Creates a compressed database dump (`.sql.gz`) in `var/backups` and rotates old backup files.

## Details
* Automatically detects the database engine via `DB_TYPE` (`postgres`, `mysql`, or `sqlite`).
* Deletes backups older than `BACKUP_KEEP_DAYS` (default: `10` days) while always keeping at least `BACKUP_MIN_KEEP` (default: `3`) recent backups.

## Usage
```bash
make db-backup
```
