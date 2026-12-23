# syntax=docker/dockerfile:1

# ---------- 1. PHP dependencies (Composer) ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# ---------- 2. Frontend assets (Vite + Tailwind) ----------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------- 3. PHP-FPM runtime ----------
FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache postgresql-client \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev \
 && docker-php-ext-install pdo_pgsql pgsql opcache bcmath pcntl \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && apk del .build-deps
COPY docker/php/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod 755 /usr/local/bin/entrypoint
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p /var/lib/app \
 && chown -R www-data:www-data storage bootstrap/cache /var/lib/app
USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- 4. Nginx (serves public/ from the build stage) ----------
FROM nginx:alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /app/public /var/www/public

# ---------- 5. Development (dev dependencies + tests) ----------
FROM composer:2 AS vendor-dev
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader \
 && composer dump-autoload --optimize --no-scripts

FROM app AS dev
# In development we run as root: volumes mounted from Windows do not
# respect the POSIX permissions of www-data.
USER root
# Composer in the development container so we can run `composer check`
# (Pint + Larastan + tests) without PHP on the host.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=vendor-dev /app/vendor /var/www/html/vendor
