# syntax=docker/dockerfile:1.7
# chronos-web (Chronos) — Laravel Octane on Swoole. One image for every role (app, horizon,
# scheduler, reverb); the role is chosen by the container command.
# Used by the SBX stack (docker-compose.sbx.yml). Local development keeps using
# Sail (docker-compose.yml).

ARG PHP_VERSION=8.5
ARG NODE_VERSION=24

FROM composer:2 AS composer-bin
FROM mlocati/php-extension-installer:2 AS ext-installer
FROM node:${NODE_VERSION}-trixie-slim AS node-bin

# ---------------------------------------------------------------------------
# PHP runtime with the extensions the app needs (official php image)
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-cli-trixie AS php-base

COPY --from=ext-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git unzip; \
    install-php-extensions pdo_mysql zip intl bcmath pcntl sockets gd exif redis swoole opentelemetry; \
    rm -rf /var/lib/apt/lists/*

COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --from=composer-bin /usr/bin/composer /usr/bin/composer

# ---------------------------------------------------------------------------
# PHP dependencies (no dev packages)
# ---------------------------------------------------------------------------
FROM php-base AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
        --no-interaction --no-progress

# ---------------------------------------------------------------------------
# Front-end build (Vite). Needs PHP too: the Wayfinder plugin runs
# `php artisan wayfinder:generate` to build the typed routes. Reverb's public
# address is compiled into the bundle, so it comes in as build arguments
# (see docker-compose.sbx.yml). The release version is read from the .git
# directory of the build context (nearest `vX.Y.Z` tag); without .git or a tag
# the build still succeeds and the sidebar shows no version.
# ---------------------------------------------------------------------------
FROM php-base AS assets
COPY --from=node-bin /usr/local/bin/node /usr/local/bin/node
COPY --from=node-bin /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN set -eux; \
    ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm; \
    ln -s /usr/local/lib/node_modules/corepack/dist/corepack.js /usr/local/bin/corepack; \
    corepack enable --install-directory /usr/local/bin pnpm
WORKDIR /app
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile --ignore-scripts
COPY . .
COPY --from=vendor /app/vendor ./vendor
ARG VITE_APP_NAME=Chronos
ARG VITE_REVERB_APP_KEY=""
ARG VITE_REVERB_HOST=""
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
RUN set -eux; \
    mkdir -p storage/framework/cache/data storage/framework/views storage/logs bootstrap/cache; \
    composer dump-autoload --no-dev --no-scripts; \
    APP_KEY=base64:$(head -c 32 /dev/urandom | base64) DB_CONNECTION=sqlite DB_DATABASE=:memory: \
        CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=null \
        pnpm run build

# ---------------------------------------------------------------------------
# Application source without .git: the runtime image must not carry the
# repository history, which only the assets stage needs.
# ---------------------------------------------------------------------------
FROM php-base AS source
WORKDIR /src
COPY . .
RUN rm -rf .git

# ---------------------------------------------------------------------------
# Runtime image
# ---------------------------------------------------------------------------
FROM php-base AS runtime

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY --from=source /src ./
COPY --from=assets /app/public/build ./public/build
COPY docker/app/entrypoint.sh /usr/local/bin/app-entrypoint

# public/ stays root-owned, so the public/storage link is made here, not at start.
RUN set -eux; \
    composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts; \
    mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
             storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; \
    ln -s ../storage/app/public public/storage; \
    chown -R www-data:www-data storage bootstrap/cache; \
    chmod +x /usr/local/bin/app-entrypoint

# Tracing stays off unless the environment turns it on (OTEL_SDK_DISABLED=false
# and OTEL_PHP_AUTOLOAD_ENABLED=true).
ENV APP_ENV=production \
    LOG_CHANNEL=stderr \
    OCTANE_SERVER=swoole \
    OTEL_SDK_DISABLED=true

USER www-data
EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=3s --start-period=30s --retries=5 \
    CMD php -r 'exit(@fsockopen("127.0.0.1", 8000) ? 0 : 1);'

ENTRYPOINT ["app-entrypoint"]
# Swoole sizes its pools from the host's CPU count (it ignores cgroup limits), so
# on a 72-thread host it would start 72 workers + 72 task workers. Size explicitly.
ENV OCTANE_WORKERS=2 \
    OCTANE_TASK_WORKERS=1 \
    OCTANE_MAX_REQUESTS=500
CMD ["sh", "-c", "exec php artisan octane:start --server=swoole --host=0.0.0.0 --port=8000 --workers=${OCTANE_WORKERS} --task-workers=${OCTANE_TASK_WORKERS} --max-requests=${OCTANE_MAX_REQUESTS}"]
