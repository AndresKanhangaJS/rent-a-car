# syntax=docker/dockerfile:1
FROM php:8.4-fpm-bookworm AS base

ARG UID=1000
ARG GID=1000

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql redis intl bcmath gd zip pcntl opcache exif \
    && apt-get update && apt-get install -y --no-install-recommends git unzip default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN groupmod -o -g ${GID} www-data && usermod -o -u ${UID} -g www-data www-data

WORKDIR /var/www/html

FROM node:22-bookworm-slim AS node

FROM base AS dev
# Node no mesmo contentor: o plugin Wayfinder (Vite) executa `php artisan` durante build/dev/testes.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
RUN install-php-extensions xdebug
COPY docker/php/php-dev.ini /usr/local/etc/php/conf.d/zz-app.ini
USER www-data
