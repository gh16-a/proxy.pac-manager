FROM php:8.3-fpm-alpine AS base

RUN apk add --no-cache \
        icu-libs \
        libzip \
        libpq \
    && apk add --no-cache --virtual .build-deps \
        icu-dev \
        libzip-dev \
        postgresql-dev \
    && docker-php-ext-install -j$(nproc) \
        intl \
        zip \
        pdo_pgsql \
        opcache \
    && apk del .build-deps

WORKDIR /var/www

COPY docker/php/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

COPY docker/php/conf.d/security.ini "$PHP_INI_DIR/conf.d/security.ini"

ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]


# ====== DEV =========
FROM base AS dev

RUN [ -f "$PHP_INI_DIR/php.ini-development" ] && mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" || true

RUN apk add --no-cache \
        git \
        unzip \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        linux-headers \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && apk del .build-deps \
    && rm -rf /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
#COPY docker/php/conf.d/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini
COPY docker/php/conf.d/*.ini "$PHP_INI_DIR/conf.d/"

# composer install запускать вручную !
#COPY composer.json composer.lock symfony.lock ./
#RUN composer install --no-scripts --no-interaction --no-autoloader --prefer-dist

RUN mkdir -p var \
    && chown -R www-data:www-data var

ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION}

# ====== PROD =========
FROM base AS prod

# Явно задаем боевое окружение для корректной работы bin/console при сборке
ENV APP_ENV=prod \
    APP_DEBUG=0

RUN [ -f "$PHP_INI_DIR/php.ini-production" ] && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" || true

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN apk add --no-cache --virtual .composer-deps unzip

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --no-autoloader --prefer-dist \
    && rm -rf /root/.composer

COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative \
    && rm /usr/bin/composer \
    && apk del .composer-deps

ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION}

RUN php bin/console cache:clear --no-warmup \
    && php bin/console cache:warmup \
    && chown -R www-data:www-data var public
