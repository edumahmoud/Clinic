# PHP 8.4 + Apache for a local run of ClinicFlow.
#
# This is not the deployment image: production is served by Vercel through
# api/index.php, and docker/Dockerfile stays the CLI image the deploy uses.
# This one exists so `docker compose up -d` serves the web screens on port 8080
# with the document root the app needs (public/), rewrite on, and the extensions
# composer.json requires.
FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libsodium-dev libxml2-dev libcurl4-openssl-dev libonig-dev \
    && docker-php-ext-install -j"$(nproc)" intl zip pdo_mysql bcmath sodium xml dom curl \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Apache serves public/, never the repository root: the .env file, storage and
# vendor must not be reachable over HTTP.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/local-entrypoint.sh /usr/local/bin/local-entrypoint.sh
RUN chmod +x /usr/local/bin/local-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/local-entrypoint.sh"]
CMD ["apache2-foreground"]
