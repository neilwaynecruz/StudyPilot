# Stage 1: Build Vue 3 + Tailwind CSS v4 production assets
FROM node:22-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public

# Optional Render build args for uploading hidden Vue source maps (never persisted into final image)
ARG RENDER_GIT_COMMIT=""
RUN --mount=type=secret,id=SENTRY_AUTH_TOKEN \
    SENTRY_AUTH_TOKEN="$(cat /run/secrets/SENTRY_AUTH_TOKEN 2>/dev/null || true)" npm run build

# Stage 2: Production PHP 8.4 + Apache runtime for Render
FROM php:8.4-apache AS production

WORKDIR /var/www/html

# Install system libraries, CA certificates (required for TiDB Cloud TLS), and PHP extensions
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        git \
        unzip \
        libzip-dev \
        libpng-dev libjpeg62-turbo-dev libwebp-dev \
        libonig-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        gd \
        pdo_mysql \
        bcmath \
        zip \
        opcache \
    && update-ca-certificates \
    && a2enmod rewrite headers deflate expires \
    && rm -rf /var/lib/apt/lists/*

# Tune Apache mpm_prefork to stay well inside Render Free tier's 512 MB RAM
RUN printf '<IfModule mpm_prefork_module>\n\
    StartServers             2\n\
    MinSpareServers          2\n\
    MaxSpareServers          4\n\
    MaxRequestWorkers       15\n\
    MaxConnectionsPerChild 500\n\
</IfModule>\n' > /etc/apache2/mods-available/mpm_prefork.conf

# Install Composer from official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install production PHP dependencies first for better layer caching
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --no-interaction \
    --no-progress

# Copy application source and compiled Vite assets
COPY . .
COPY --from=frontend /app/public/build ./public/build

# Finalize optimized Composer autoloader and pre-build static caches (routes, views, storage link)
RUN rm -f bootstrap/cache/*.php \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public \
    && php artisan storage:link --no-interaction \
    && php artisan route:cache --no-interaction \
    && php artisan view:cache --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Configure Apache vhost, production PHP/OPcache INI, and startup entrypoint
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php-prod.ini /usr/local/etc/php/conf.d/99-studypilot.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

ENV PORT=10000
EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["apache2-foreground"]
