# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

FROM node:${NODE_VERSION}-alpine AS node
FROM composer:2 AS composer

FROM php:${PHP_VERSION}-fpm-alpine AS php-base

RUN apk add --no-cache \
        icu-data-full \
        icu-libs \
        libpq \
        libzip \
        supervisor \
    && apk add --no-cache --virtual .build-dependencies \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        linux-headers \
        libpq-dev \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        pcntl \
        pdo_pgsql \
        opcache \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-dependencies \
    && rm -rf /tmp/pear

WORKDIR /var/www/html

FROM php-base AS build

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN apk add --no-cache libstdc++ \
    && ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-autoloader \
    --no-scripts \
    --prefer-dist

COPY package.json package-lock.json ./

RUN npm ci

COPY . .

RUN composer dump-autoload \
        --classmap-authoritative \
        --no-dev \
        --no-interaction \
        --no-scripts \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules

FROM php-base AS app

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-production.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/php-fpm/www.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/supervisor/supervisord.conf /etc/supervisord.conf
COPY docker/scripts/app-entrypoint.sh /usr/local/bin/app-entrypoint
COPY docker/scripts/initialize-environment.sh /usr/local/bin/initialize-environment
COPY docker/scripts/export-runtime-secrets.php /usr/local/bin/export-runtime-secrets
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html

RUN chmod +x \
        /usr/local/bin/app-entrypoint \
        /usr/local/bin/initialize-environment \
    && mkdir -p \
        bootstrap/cache \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/cache/locks \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage

EXPOSE 9000

ENTRYPOINT ["app-entrypoint"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]

FROM nginx:1.29-alpine AS nginx

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/html/public /var/www/html/public

RUN mkdir -p /var/www/html/storage/app/public \
    && ln -s /var/www/html/storage/app/public /var/www/html/public/storage

EXPOSE 80

