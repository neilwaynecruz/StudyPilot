# StudyPilot — Deployment Guide

## 1. Hosting Recommendation & Comparison (Laravel 13 + MySQL 8.4)
| Option | Typical Cost | MySQL 8 | Scheduler / Cron | Pros / Fit |
| --- | --- | --- | --- | --- |
| **Laravel Cloud** *(Recommended for fastest zero-ops)* | Usage / Sandbox tier | Managed MySQL / Postgres | Native scheduled tasks | First-party Laravel builds, zero Nginx/PHP-FPM config, TLS automatic |
| **DigitalOcean / Hetzner VPS + Laravel Forge (or manual Nginx)** | ~$5–$12/mo | Local or Managed MySQL 8 | System `crontab` | Full control, predictable flat cost, easy `mysqldump` backups |
| **Railway / Render** | ~$5–$15/mo | Managed MySQL plugin | Cron / worker service | Fast GitHub deploys, Docker/Nixpacks |

*Note: No paid hosting account or public domain has been provisioned automatically — choose one option above and authorize deployment when ready.*

## 2. Requirements
- PHP `8.4` (`mbstring`, `pdo_mysql`, `bcmath`, `curl`, `xml`, `zip`)
- MySQL `8.0+` (tested on `8.4.3`)
- Composer `2.x` & Node.js `20/22`
- HTTPS reverse proxy / web server with document root pointing to `public/`

## 2. Production Environment Variables
```env
APP_NAME=StudyPilot
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
APP_TIMEZONE=Asia/Manila
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=studypilot
DB_USERNAME=<dedicated_user>
DB_PASSWORD=<strong_password>
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_EXPIRATION=10080
```

## 3. Build & Deploy Sequence
```bash
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
php artisan key:generate --force   # first deploy only
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Run migrations once per release. If the hosting platform provides a release job, use `php artisan migrate --force --no-interaction` there and set `RUN_MIGRATIONS=false` on the web service. If the web entrypoint handles migrations, use a single migration runner.

For local resets, point Laravel at a disposable local database and run `php artisan config:clear` after changing `.env`. Verify the target with `php artisan migrate:status` before running `php artisan migrate:fresh --seed`. The application blocks table resets against remote databases and in production.

If TiDB reports a missing migration table or an existing table for a pending migration, stop concurrent migration jobs and take a backup before attempting repair. Compare `php artisan migrate:status` and TiDB's `SHOW CREATE TABLE` output with the expected schema. If the migration is already recorded and the table matches, leave both in place. If they disagree, reconcile the schema and migration history from a verified backup before running a forward migration.

## 4. Scheduler (Required for Ephemeral Demo Cleanup)
```cron
* * * * * cd /path/to/StudyPilot && php artisan schedule:run >> /dev/null 2>&1
```

## 5. Post-Deploy Smoke Checks
- `GET /up` returns `200`.
- `/` Landing, `/login`, ephemeral Demo button (`POST /api/demo/start`), `/dashboard`, `/study-plan`, `/flashcards`, `/scenarios`, `/weekly-review`, `/settings`.
- Verify `X-Content-Type-Options: nosniff`, `Strict-Transport-Security` (over HTTPS), and `APP_DEBUG=false` (no stack traces on errors).
