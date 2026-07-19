# syntax=docker/dockerfile:1
# Multi-stage build (DEPLOYMENT.md §3): composer deps -> asset build -> runtime.

# --- Stage 1: PHP dependencies -------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
      --no-dev \
      --no-scripts \
      --no-autoloader \
      --prefer-dist \
      --no-interaction

# --- Stage 2: front-end assets -------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- Stage 3: runtime ----------------------------------------------------------
FROM php:8.3-fpm-alpine AS runtime

# System deps + PHP extensions required by Laravel + Postgres + Redis.
RUN apk add --no-cache \
        postgresql-dev \
        libzip-dev \
        icu-dev \
        oniguruma-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        bcmath \
        intl \
        zip \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

WORKDIR /var/www/html

# Application code
COPY . .
# Vendored dependencies and built assets from earlier stages
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Regenerate optimized autoloader now that app code is present
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative || true

# Permissions: run as non-root (DEPLOYMENT.md §2 — all containers non-root).
RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data

EXPOSE 9000
CMD ["php-fpm"]
