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

# --- пустая ли база? exit 0 = пустая, 1 = не пустая ---
db_is_empty() {
    if output=$(php bin/console dbal:run-sql --sql="SELECT count(*) FROM migration_versions" 2>&1); then
        # последняя строка вывода — число строк в таблице миграций
        count=$(printf '%s' "$output" | grep -o '[0-9][0-9]*' | tail -n 1)
        count=${count:-0}
        [ "$count" -gt 0 ] && return 1
        return 0
    fi

    # запрос упал: соединение уже проверено в wait_for_db, значит скорее всего
    # таблицы migration_versions просто нет (свежая база). Но на всякий случай
    # отличаем «нет таблицы» от другой ошибки:
    case "$output" in
        *"no such table"* | *"does not exist"* | *"Unknown table"* | *"not found"*)
            return 0   # таблицы миграций нет — база считается пустой
            ;;
        *)
            echo "Unexpected DB error during emptiness check:" >&2
            echo "$output" >&2
            return 1
            ;;
    esac
}

# --- миграции: только в dev или по явному флагу ---
run_migrations() {
    if [ "${RUN_MIGRATIONS:-}" != "1" ] && [ "${APP_ENV:-}" != "dev" ]; then
        return
    fi
    echo "Running migrations..."
    php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
}

# автосоздание пользователя
create_admin() {
    if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
        echo "Creating admin.."
        php bin/console app:create-admin "$ADMIN_EMAIL" "$ADMIN_PASSWORD"
    fi
}

# --- прогрев кэша и права (актуально для dev, где volume затирает владельца) ---
warm_cache() {
    php bin/console cache:warmup --env="${APP_ENV:-dev}" 2>/dev/null || true
}

case "${1:-}" in
    php-fpm|web|fpm) ;;    # основной сценарий
    *)                     # любая другая команда (sh, composer, phpunit) — без подготовки
        exec "$@"
        ;;
esac

wait_for_db

if db_is_empty; then 
    run_migrations
    create_admin 
fi

warm_cache

# exec — обязательно: процесс PHP-FPM/Apache становится PID 1 и
# корректно принимает SIGTERM от docker compose stop
exec "$@"
