# `make down-volumes`

[English version](down-volumes.en.md)

Останавливает контейнеры и **полностью удаляет все данные**, включая Docker volumes и директорию данных PostgreSQL (`POSTGRES_DATA_DIR`).

> **Защита:** Команда заблокирована в окружении `APP_ENV=prod` и требует ручного подтверждения (`y`).

## Использование
```bash
make down-volumes
```
