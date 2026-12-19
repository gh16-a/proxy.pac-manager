# `make update-images`

[English version](update-images.en.md)

Скачивает свежие версии готовых образов Docker (`docker compose pull --ignore-pull-failures`), пересобирает образ приложения с актуальным базовым образом без кэша (`--pull --no-cache`), перезапускает контейнеры (`make build up`) и удаляет устаревшие неиспользуемые образы (`docker image prune -f`). Используется для получения обновлений безопасности для PHP, Nginx и PostgreSQL без обновления кода из Git.

## Использование
```bash
make update-images
```
