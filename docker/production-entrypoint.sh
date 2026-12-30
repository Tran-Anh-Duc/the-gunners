#!/bin/sh
set -eu

cd /var/www/html

: "${APP_KEY:?APP_KEY must be provided by the production environment}"
: "${JWT_SECRET:?JWT_SECRET must be provided by the production environment}"
: "${DB_CONNECTION:?DB_CONNECTION must be provided by the production environment}"
: "${DB_HOST:?DB_HOST must be provided by the production environment}"
: "${DB_DATABASE:?DB_DATABASE must be provided by the production environment}"
: "${DB_USERNAME:?DB_USERNAME must be provided by the production environment}"
: "${QUEUE_CONNECTION:?QUEUE_CONNECTION must be provided by the production environment}"
: "${REDIS_HOST:?REDIS_HOST must be provided by the production environment}"

if [ "${APP_ENV:-}" != "production" ]; then
    echo "APP_ENV must be production" >&2
    exit 1
fi

if [ "${APP_DEBUG:-true}" != "false" ]; then
    echo "APP_DEBUG must be false in production" >&2
    exit 1
fi

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

if [ ! -L public/storage ]; then
    php artisan storage:link --no-interaction >/dev/null 2>&1 || true
fi

exec "$@"
