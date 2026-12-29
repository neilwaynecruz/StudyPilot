#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"
export APP_ENV=production APP_DEBUG=false
: "${APP_KEY:?Set a persistent APP_KEY in the service secrets}"

# Run this entrypoint with "migrate-only" and separate DB credentials in a release job.
if [ "${1:-}" = "migrate-only" ]; then
    exec php artisan migrate --force --no-interaction
fi

# Bind Apache dynamically to Render's assigned $PORT
printf 'Listen %s\n' "${PORT}" > /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure writable runtime directories exist (ephemeral container filesystem)
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Cache runtime configuration from Render environment variables (routes & views are pre-cached in image)
php artisan config:cache --no-interaction

# Use a single release migration job and RUN_MIGRATIONS=false on web replicas when available.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"
