#!/bin/sh
set -eu

case "${1:-}" in
    php-fpm|web|fpm) ;;    # основной сценарий
    *)                     # любая другая команда (sh, composer, phpunit) — без подготовки
        exec "$@"
        ;;
esac

# exec — обязательно: процесс PHP-FPM/Apache становится PID 1 и
# корректно принимает SIGTERM от docker compose stop
exec "$@"
