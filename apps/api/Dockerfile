# syntax=docker/dockerfile:1

FROM dunglas/frankenphp:1-php8.4-alpine AS base
RUN install-php-extensions pdo_pgsql intl opcache pcntl zip bcmath
WORKDIR /app
ENV SERVER_NAME=:8000 \
    SERVER_ROOT=/app/public \
    CADDY_GLOBAL_OPTIONS="admin off"

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
COPY --from=shared gamejam.json legal.json ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && php artisan package:discover --ansi \
 && rm -f .env

FROM base AS dev
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-gamejam.ini
RUN echo "opcache.validate_timestamps=1" > $PHP_INI_DIR/conf.d/zz-dev.ini
CMD ["php", "artisan", "test"]

FROM base AS runner
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-gamejam.ini
COPY --from=vendor /app /app
RUN adduser -D -H -u 1001 app \
 && setcap -r /usr/local/bin/frankenphp \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R app:app storage bootstrap/cache /config/caddy /data/caddy
USER app
EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
  CMD wget -qO- http://127.0.0.1:8000/api/health >/dev/null || exit 1
