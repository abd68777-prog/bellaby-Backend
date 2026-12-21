#!/bin/sh
set -e

cd /var/www/html

if [ -z "${APP_KEY:-}" ] && ! grep -qsE '^APP_KEY=.+' .env; then
    echo 'APP_KEY is empty. Put this in .env: APP_KEY=base64:$(openssl rand -base64 32)' >&2
    exit 1
fi

# `storage` is a named volume: recreate Laravel's folders when it is new.
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Set on the "app" service only, so migrations run once per start.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"
