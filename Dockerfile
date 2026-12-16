# syntax=docker/dockerfile:1.7

# -----------------------------------------------------------------------------
# Stage 1: Build frontend assets (Vite)
# -----------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json ./
COPY package-lock.json* ./
COPY vite.config.js* ./
COPY resources ./resources
COPY public ./public

RUN if [ -f vite.config.js ] && [ -f package.json ]; then \
        if [ -f package-lock.json ]; then \
            npm ci --no-audit --no-fund; \
        else \
            npm install --no-audit --no-fund; \
        fi && \
        npm run build; \
    else \
        mkdir -p public/build; \
    fi

# -----------------------------------------------------------------------------
# Stage 2: Install PHP production dependencies & RoadRunner binary
# -----------------------------------------------------------------------------
FROM php:8.5-cli-bookworm AS vendor

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN install-php-extensions \
    pdo_mysql \
    bcmath \
    gd \
    intl \
    zip \
    sockets \
    pcntl \
    redis

WORKDIR /app

COPY composer.json ./
COPY composer.lock* ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --optimize-autoloader

# Copy application source and compiled frontend assets
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && php ./vendor/bin/rr get-binary -n --no-config \
    && chmod +x ./rr \
    && APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
       php artisan package:discover --ansi \
    && if composer show idei/usim >/dev/null 2>&1; then \
        APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        php artisan vendor:publish --tag=usim-assets --force --no-interaction && \
        APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        php artisan vendor:publish --tag=usim-icons --force --no-interaction; \
    fi \
    && if php artisan usim:discover --help 2>/dev/null | grep -q -- '--manifest-only'; then \
        APP_ENV=production APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        php artisan usim:discover --force --manifest-only --no-interaction; \
    fi

# -----------------------------------------------------------------------------
# Stage 3: Lean PHP 8.5 production runtime (Laravel Octane + RoadRunner)
# -----------------------------------------------------------------------------
FROM php:8.5-cli-bookworm AS runtime

ENV TZ=UTC \
    APP_ENV=production \
    APP_DEBUG=false \
    OCTANE_SERVER=roadrunner

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl ca-certificates tzdata \
    && ln -snf "/usr/share/zoneinfo/${TZ}" /etc/localtime \
    && echo "${TZ}" > /etc/timezone \
    && install-php-extensions \
        pdo_mysql \
        bcmath \
        gd \
        intl \
        zip \
        sockets \
        pcntl \
        redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY deploy/php.ini /usr/local/etc/php/conf.d/99-production.ini
COPY deploy/entrypoint.sh /usr/local/bin/usim-entrypoint
RUN chmod +x /usr/local/bin/usim-entrypoint

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /app /var/www/html

RUN mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/app/usim \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage \
    && chown -R www-data:www-data storage bootstrap/cache public/storage \
    && chmod -R 775 storage bootstrap/cache

USER www-data

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["usim-entrypoint"]
CMD ["php", "artisan", "octane:start", "--server=roadrunner", "--host=0.0.0.0", "--port=8000", "--workers=auto", "--max-requests=500"]
