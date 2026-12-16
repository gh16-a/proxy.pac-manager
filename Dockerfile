FROM php:8.3-fpm-alpine

RUN apk add --no-cache icu-dev libzip-dev postgresql-dev oniguruma-dev git unzip \
    && docker-php-ext-install intl zip pdo_pgsql opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-interaction --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p var \
    && chown -R www-data:www-data var public

COPY docker/php/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

COPY docker/php/conf.d/security.ini /usr/local/etc/php/conf.d/security.ini

ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]
