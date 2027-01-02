# ClinicFlow — the API and the web screens in one PHP 8.4 image.
#
# Serves through php-fpm behind nginx: the built-in `artisan serve` development
# server handles one request at a time, which made concurrent console requests
# queue for seconds. Workers are sized for a 1 GB instance.
FROM php:8.4-fpm

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=production \
    APP_DEBUG=false

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip git nginx \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql opcache \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/nginx-app.conf.template /etc/nginx/conf.d/app.conf.template

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies first so a code change does not rebuild them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && rm -f /etc/nginx/sites-enabled/default

EXPOSE 8080

CMD ["sh", "docker/start.sh"]
