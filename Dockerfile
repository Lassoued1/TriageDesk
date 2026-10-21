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
COPY app ./app
COPY lang ./lang
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# --- Stage 3: runtime ----------------------------------------------------------
FROM php:8.3-fpm-alpine AS php-build

# System deps + PHP extensions required by Laravel + Postgres + Redis.
RUN apk add --no-cache \
        postgresql-dev \
        libzip-dev \
        icu-dev \
        oniguruma-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        mbstring \
        pcntl \
        pgsql \
        bcmath \
        intl \
        zip \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

FROM php:8.3-fpm-alpine AS runtime
RUN apk add --no-cache libpq libzip icu-libs oniguruma
COPY --from=php-build /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=php-build /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d

WORKDIR /var/www/html

COPY --from=vendor /usr/bin/composer /usr/local/bin/composer

# Application code
COPY . .
# Vendored dependencies and built assets from earlier stages
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Regenerate optimized autoloader now that app code is present
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# PHP runs as non-root; infrastructure images keep their upstream defaults.
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data

EXPOSE 9000
CMD ["php-fpm"]

# Caddy and PHP receive the same public files, including the Vite build.
FROM caddy:2-alpine AS web
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY --from=runtime /var/www/html/public /var/www/html/public
