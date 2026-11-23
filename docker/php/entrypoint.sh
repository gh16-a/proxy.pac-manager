#!/bin/sh
set -e

echo "Ждём базу..."
until php -r '
    $u = parse_url(getenv("DATABASE_URL") ?: "");
    if (!isset($u["host"], $u["user"])) { exit(1); }
    try {
        new PDO(sprintf(
            "pgsql:host=%s;port=%d;dbname=%s",
            $u["host"],
            $u["port"] ?? 5432,
            ltrim($u["path"] ?? "", "/")
        ), urldecode($u["user"]), urldecode($u["pass"] ?? ""), [PDO::ATTR_TIMEOUT => 2]);
        exit(0);
    } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
    sleep 2
done

echo "Накатываем схему..."
php bin/console doctrine:database:create --if-not-exists || true
php bin/console doctrine:migrations:migrate --no-interaction --allow-all-migrations || \
    php bin/console doctrine:schema:update --force || true

if [ -n "$ADMIN_EMAIL" ] && [ -n "$ADMIN_PASSWORD" ]; then
    php bin/console app:create-admin "$ADMIN_EMAIL" "$ADMIN_PASSWORD" || true
fi

exec "$@"
