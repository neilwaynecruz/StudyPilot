#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Bind Apache dynamically to Render's assigned $PORT
printf 'Listen %s\n' "${PORT}" > /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure writable runtime directories exist (ephemeral container filesystem)
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Cache runtime configuration from Render environment variables (routes & views are pre-cached in image)
php artisan config:cache --no-interaction

# Run pending database migrations with brief retries for serverless DB cold starts (set RUN_MIGRATIONS=false once migrated for faster boots)
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    attempt=1
    until php artisan migrate --force --no-interaction; do
        if [ "$attempt" -ge 3 ]; then
            echo "Database migration failed after 3 attempts." >&2
            exit 1
        fi
        echo "Migration attempt ${attempt} failed; retrying in 3s..."
        attempt=$((attempt + 1))
        sleep 3
    done
fi

exec "$@"
