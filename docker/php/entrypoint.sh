#!/bin/sh
set -e

# # Парсим DATABASE_URL из окружения контейнера.
# # Если переменной нет — берём запасные значения (должны совпадать с .env).
# DB_HOST=$(php -r 'echo parse_url(getenv("DATABASE_URL") ?: "postgresql://pac:changeme@postgres:5432/pac", PHP_URL_HOST) ?: "postgres";')
# DB_PORT=$(php -r 'echo parse_url(getenv("DATABASE_URL") ?: "postgresql://pac:changeme@postgres:5432/pac", PHP_URL_PORT) ?: 5432;')
# DB_USER=$(php -r 'echo parse_url(getenv("DATABASE_URL") ?: "postgresql://pac:changeme@postgres:5432/pac", PHP_URL_USER) ?: "pac";')
# DB_NAME=$(php -r 'echo parse_url(getenv("DATABASE_URL") ?: "postgresql://pac:changeme@postgres:5432/pac", PHP_URL_PATH) ? ltrim(parse_url(getenv("DATABASE_URL") ?: "postgresql://pac:changeme@postgres:5432/pac", PHP_URL_PATH), "/") : "pac";')
# DB_PASS=$(php -r 'echo parse_url(getenv("DATABASE_URL") ?: "postgresql://pac:changeme@postgres:5432/pac", PHP_URL_PASS) ?: "";')

# echo "Ждём базу: ${DB_USER}@${DB_HOST}:${DB_PORT}/${DB_NAME}"

# i=0
# until PGPASSWORD="$DB_PASS" pg_isready -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" >/dev/null 2>&1; do
#     i=$((i+1))
#     if [ "$i" -ge 60 ]; then
#         echo "База не отвечает за 60 попыток — выходим с ошибкой." >&2
#         exit 1
#     fi
#     sleep 2
# done

# echo "Накатываем схему..."
# php bin/console doctrine:database:create --if-not-exists || true
# php bin/console doctrine:migrations:migrate --no-interaction --allow-all-migrations || \
#     php bin/console doctrine:schema:update --force || true

# if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
#     php bin/console app:create-admin "$ADMIN_EMAIL" "$ADMIN_PASSWORD" || true
# fi

echo "Запускаем php-fpm"
exec php-fpm -F
