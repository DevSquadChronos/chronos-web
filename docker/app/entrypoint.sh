#!/bin/sh
# Shared entrypoint for every role (app / horizon / scheduler / reverb).
set -eu
cd /var/www/html

# A named volume on storage/ may start empty: recreate the skeleton.
mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
         storage/framework/sessions storage/framework/views storage/logs

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --isolated

    # Passport keys live in the storage volume, so they survive deploys. Only
    # generated when the environment does not provide PASSPORT_*_KEY.
    if [ -z "${PASSPORT_PRIVATE_KEY:-}" ] && [ ! -f storage/oauth-private.key ]; then
        php artisan passport:keys --no-interaction
    fi
fi

# Caches are built at start so they see the runtime environment variables.
php artisan optimize

exec "$@"
