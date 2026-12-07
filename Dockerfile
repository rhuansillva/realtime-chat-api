# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.3

FROM dunglas/frankenphp:1-php${PHP_VERSION}-alpine AS base
RUN install-php-extensions pdo_pgsql redis pcntl sockets opcache intl zip \
    && apk add --no-cache curl
WORKDIR /app
COPY docker/php/app.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

FROM base AS deps
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

FROM base AS test
COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize && php artisan package:discover --ansi
CMD ["php", "artisan", "test"]

FROM base AS app
COPY --from=deps /app/vendor ./vendor
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/frankenphp-worker.php \
    && rm /usr/bin/composer \
    && adduser -D -u 1000 app \
    && mkdir -p storage/framework/cache storage/framework/views storage/logs bootstrap/cache \
    && chown -R app:app storage bootstrap/cache /data/caddy /config/caddy

COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/entrypoint
USER app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    OCTANE_SERVER=frankenphp

EXPOSE 8000 8080
STOPSIGNAL SIGTERM
ENTRYPOINT ["entrypoint"]
CMD ["api"]
