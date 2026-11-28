#!/bin/sh
set -eu

# --- ожидание базы данных (Postgres в соседнем контейнере) ---
# порт/хост можно переопределить через env: DATABASE_URL уже есть в Symfony
wait_for_db() {
    echo "Waiting for database..."
    i=0
    until php -r '
        $u = parse_url(getenv("DATABASE_URL") ?: "");
        $host = $u["host"] ?? "db";
        $port = $u["port"] ?? 5432;
        exit((bool) @fsockopen($host, (int)$port, $e, $s, 2) ? 0 : 1);
    ' 2>/dev/null; do
        i=$((i+1))
        if [ "$i" -ge 30 ]; then
            echo "Database is not reachable after 30 attempts, giving up." >&2
            exit 1
        fi
        sleep 1
    done
    echo "Database is up."
}

# --- миграции: только в dev или по явному флагу ---
run_migrations() {
    if [ "${RUN_MIGRATIONS:-}" = "1" ] || [ "${APP_ENV:-}" = "dev" ]; then
        echo "Running migrations..."
        php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
    fi
}

# --- прогрев кэша и права (актуально для dev, где volume затирает владельца) ---
warm_cache() {
    php bin/console cache:warmup --env="${APP_ENV:-dev}" 2>/dev/null || true
}

case "${1:-}" in
    web|fpm) ;;            # основной сценарий
    *)                     # любая другая команда (sh, composer, phpunit) — без подготовки
        exec "$@"
        ;;
esac

wait_for_db
run_migrations
warm_cache

# exec — обязательно: процесс PHP-FPM/Apache становится PID 1 и
# корректно принимает SIGTERM от docker compose stop
exec "$@"
