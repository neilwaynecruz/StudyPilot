# StudyPilot — Deployment Guide

## 1. Requirements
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

## 4. Scheduler (Required for Ephemeral Demo Cleanup)
```cron
* * * * * cd /path/to/StudyPilot && php artisan schedule:run >> /dev/null 2>&1
```

## 5. Post-Deploy Smoke Checks
- `GET /up` returns `200`.
- `/` Landing, `/login`, ephemeral Demo button (`POST /api/demo/start`), `/dashboard`, `/study-plan`, `/flashcards`, `/scenarios`, `/weekly-review`, `/settings`.
- Verify `X-Content-Type-Options: nosniff`, `Strict-Transport-Security` (over HTTPS), and `APP_DEBUG=false` (no stack traces on errors).
